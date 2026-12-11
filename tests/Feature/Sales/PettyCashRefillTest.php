<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\ExpensePettyCash;
use App\Support\PettyCash;
use Illuminate\Support\Facades\DB;

/**
 * Refill Petty Cash sebagai sumber Request Payment dan Payment (fr-nfr-expense-petty-cash.md, EPC-FR-RF): dokumen refill dari Approval Pelaporan diajukan Finance sebagai batch PGJ
 * dengan rekening yang diisi Finance, diputuskan approver, dibayar di Payment dengan jurnal Dr kas kecil / Cr bank, lalu menandai refill Paid sehingga budget petty cash terbebas.
 */
class PettyCashRefillTest extends PaymentTestCase
{
    private int $master;

    private int $refill;

    private User $maker;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        Coa::query()->insert(['no_perkiraan' => '1101-01-02', 'nama' => 'Kas Kecil', 'level' => '5']);
        $this->maker = $this->account('rf_maker');
        $this->grant($this->finance, 'payment', 'lihat', 'tambah');
        $this->grant($this->finance, 'record_payment', 'lihat');
        $this->master = (int) DB::table('ms_petty_cash')->insertGetId(['nama' => 'Petty Kantor', 'keterangan' => 'ops', 'coa_petty_cash' => '1101-01-02', 'total_budget' => 5000000, 'created_by' => 1, 'created_date' => now()]);
        $this->refill = $this->makeRefill(300000);
        DB::table('petty_cash_refill')->where('id', $this->refill)->update(['nomor' => 'RFC-2026-0001']);
    }

    /** Refill dari satu pelaporan approved (dibuat langsung; alur approve diuji di ExpensePettyCashTest). */
    private function makeRefill(int $total): int
    {
        static $n = 0;
        $n++;
        $pid = DB::table('tr_expense_petty_cash')->insertGetId(['no_pencatatan' => 'PCP-2026-90'.$n, 'tanggal' => '2026-12-10', 'id_petty_cash' => $this->master, 'request_by' => 'Budi', 'grand_total' => $total, 'status' => 'approved',
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        $rid = DB::table('tr_pelaporan_petty_cash')->insertGetId(['no_pelaporan' => 'RPC-2026-90'.$n, 'id_petty_cash' => $this->master, 'periode_start' => '2026-12-07', 'periode_end' => '2026-12-13', 'grand_total' => $total, 'status' => 'approved',
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('tr_pelaporan_petty_cash_detail')->insert(['id_pelaporan' => $rid, 'id_pencatatan' => $pid, 'aktif_key' => 'pc:'.$pid]);

        return (int) DB::table('petty_cash_refill')->insertGetId(['nomor' => 'RFC-2026-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'id_pelaporan' => $rid, 'id_petty_cash' => $this->master, 'total' => $total, 'status' => 'disetujui',
            'tanggal' => '2026-12-11', 'request_by' => $this->maker->id_user, 'created_by' => 1, 'created_date' => now()]);
    }

    private function body(array $o = []): array
    {
        return $o + ['ids' => [$this->refill], 'bank' => 'BCA', 'no_rek' => '1234567890', 'nama' => 'Kasir Kantor', 'admin' => '', 'bearer' => 'recipient'];
    }

    private function batchId(): int
    {
        return (int) DB::table('rp_pengajuan')->orderByDesc('id')->value('id');
    }

    private function approve(int $batch, array $extra = []): void
    {
        $detail = DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch)->get();
        $keputusan = [];
        foreach ($detail as $d) {
            $keputusan[$d->id] = ['keputusan' => 'setuju'];
        }
        $this->login($this->approver)->post("/approval/request-payment/{$batch}", ['keputusan' => $keputusan] + $extra)->assertSessionHasNoErrors();
    }

    public function test_refill_tampil_di_request_payment_dan_diajukan_tanpa_pajak(): void
    {
        $this->login($this->finance)->get('/request-payment')->assertOk()->assertInertia(fn ($p) => $p->has('refills', 1)->where('refills.0.nomor', 'RFC-2026-0001')->where('refills.0.master', 'Petty Kantor'));
        $this->login($this->finance)->post('/request-payment/refill', $this->body(['admin' => '6500']))->assertSessionHasNoErrors();
        $b = DB::table('rp_pengajuan')->first();
        $this->assertSame([1, 300000.0], [(int) $b->jumlah_dokumen, (float) $b->total_dibayarkan]);
        $d = DB::table('rp_pengajuan_detail')->first();
        $this->assertSame([null, $this->refill, 300000.0, 0.0, 0.0, 300000.0, 1], [$d->id_pengajuan_biaya, (int) $d->id_refill, (float) $d->dpp, (float) $d->nilai_ppn, (float) $d->nilai_pph, (float) $d->dibayarkan, (int) $d->kunci]);
        $t = DB::table('rp_transfer')->first();
        $this->assertSame(['BCA', '1234567890', 'Kasir Kantor', 6500.0, 'recipient'], [$t->bank, $t->no_rek, $t->nama, (float) $t->admin, $t->bearer]);
        $this->login($this->finance)->get('/request-payment')->assertInertia(fn ($p) => $p->has('refills', 0)); // terkunci
    }

    public function test_pengajuan_refill_divalidasi_dan_tidak_bisa_ganda(): void
    {
        $as = fn () => $this->login($this->finance);
        $as()->post('/request-payment/refill', $this->body(['ids' => []]))->assertSessionHasErrors('ids');
        $as()->post('/request-payment/refill', $this->body(['ids' => [99999]]))->assertSessionHasErrors('items');
        $as()->post('/request-payment/refill', $this->body(['bank' => '']))->assertSessionHasErrors('bank');
        $as()->post('/request-payment/refill', $this->body(['no_rek' => 'abc']))->assertSessionHasErrors('transfers');
        $as()->post('/request-payment/refill', $this->body(['bearer' => 'lain']))->assertSessionHasErrors('transfers');
        $as()->post('/request-payment/refill', $this->body(['admin' => '999999999']))->assertSessionHasErrors('transfers'); // admin penerima melebihi nominal
        $this->assertSame(0, DB::table('rp_pengajuan')->count());
        $as()->post('/request-payment/refill', $this->body())->assertSessionHasNoErrors();
        $as()->post('/request-payment/refill', $this->body())->assertSessionHasErrors('items'); // sudah di batch lain
        $this->assertSame(1, DB::table('rp_pengajuan')->count());
        $this->login($this->viewer)->post('/request-payment/refill', $this->body())->assertForbidden();
        $this->login($this->staf)->post('/request-payment/refill', $this->body())->assertForbidden();
    }

    public function test_putusan_menampilkan_refill_dan_pemohon_tidak_memutuskan_sendiri(): void
    {
        $this->login($this->finance)->post('/request-payment/refill', $this->body())->assertSessionHasNoErrors();
        $b = $this->batchId();
        $this->login($this->approver)->get("/approval/request-payment/{$b}")->assertOk()->assertInertia(fn ($p) => $p->where('items.0.jenis', 'refill_petty_cash')->where('items.0.nomor', 'RFC-2026-0001')
            ->where('items.0.program', 'Refill Petty Cash')->where('canDecide', true));
        // pemohon refill (pembuat pelaporan) yang kebetulan pemegang hak approve tidak boleh memutuskan
        $this->grant($this->maker, 'approval_request_payment', 'lihat', 'approve');
        $d = DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->maker)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'setuju']]])->assertSessionHasErrors('pembuat');
        $this->approve($b);
        $this->assertSame(['disetujui', 'selesai', 'disetujui'], [DB::table('rp_pengajuan_detail')->value('keputusan'), DB::table('rp_pengajuan')->value('status'), DB::table('rp_transfer')->value('status')]);
    }

    public function test_tolak_refill_membuka_kunci_dan_mencatat_riwayat(): void
    {
        $this->login($this->finance)->post('/request-payment/refill', $this->body())->assertSessionHasNoErrors();
        $b = $this->batchId();
        $d = DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'tolak', 'alasan' => 'Rekening salah']]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('rp_pengajuan_detail')->value('kunci'));
        $log = DB::table('rp_reject_log')->first();
        $this->assertSame([null, $this->refill, 'Rekening salah'], [$log->id_pengajuan_biaya, (int) $log->id_refill, $log->alasan]);
        $this->login($this->finance)->get('/request-payment')->assertInertia(fn ($p) => $p->has('refills', 1)); // muncul lagi
        $this->login($this->finance)->post('/request-payment/refill', $this->body())->assertSessionHasNoErrors(); // bisa diajukan ulang
    }

    public function test_bayar_refill_jurnal_dr_kas_kecil_cr_bank_dan_budget_terbebas(): void
    {
        $this->login($this->finance)->post('/request-payment/refill', $this->body(['admin' => '6500']))->assertSessionHasNoErrors();
        $b = $this->batchId();
        $this->approve($b);
        $t = (int) DB::table('rp_transfer')->value('id');
        $this->login($this->finance)->get("/payment/bayar/{$t}")->assertOk()->assertInertia(fn ($p) => $p->where('docs.0.jenis', 'refill_petty_cash')->where('docs.0.coa_kas', '1101-01-02')->where('readiness', []));
        $in = ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => '293500', 'bank_charge' => '6500', 'actual_bearer' => 'recipient', 'keterangan' => ''];
        $this->login($this->finance)->post("/payment/bayar/{$t}", $in + ['bukti' => $this->bukti()])->assertSessionHasNoErrors();
        $p = DB::table('rp_payment')->first();
        $this->assertSame([['1101-01-02', '300000.00', '0.00'], ['1101-02-01', '0.00', '293500.00'], ['1101-02-01', '0.00', '6500.00']], $this->journalOf((int) $p->id));
        $r = DB::table('petty_cash_refill')->first();
        $this->assertSame(['paid', '2026-12-14', $p->no_payment], [$r->status, $r->paid_date, $r->paid_keterangan]);
        $this->assertSame('1101-01-02', DB::table('rp_payment_dokumen')->value('coa_beban'));
        // dibayar dua kali ditolak
        $this->login($this->finance)->post("/payment/bayar/{$t}", $in + ['bukti' => $this->bukti()])->assertSessionHasErrors('status');
        $this->login($this->finance)->get("/record-payment/{$p->id}")->assertOk()->assertInertia(fn ($pg) => $pg->where('docs.0.jenis', 'refill_petty_cash')->where('docs.0.nomor', 'RFC-2026-0001'));
        $this->login($this->finance)->getJson('/payment/data?tab=riwayat&draw=1&start=0&length=10')->assertOk();
        $this->login($this->finance)->get("/record-payment/{$p->id}/voucher")->assertOk();
    }

    public function test_budget_terbebas_setelah_refill_dibayar_dan_master_terpakai_tidak_bisa_dihapus(): void
    {
        $this->assertSame('300000', ExpensePettyCash::budgetInfo($this->master)['terpakai']);
        DB::table('petty_cash_refill')->update(['status' => 'paid', 'paid_date' => '2026-12-14']);
        $this->assertSame('0', ExpensePettyCash::budgetInfo($this->master)['terpakai']);
        $this->actingAs($this->account('rf_admin'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        PettyCash::delete($this->master);
    }

    public function test_record_request_payment_dan_record_payment_memuat_refill(): void
    {
        $this->login($this->finance)->post('/request-payment/refill', $this->body())->assertSessionHasNoErrors();
        $b = $this->batchId();
        $this->approve($b);
        $this->grant($this->finance, 'record_request_payment', 'lihat');
        $q = http_build_query(['tab' => 'pengajuan', 'draw' => 1, 'start' => 0, 'length' => 10, 'q' => 'RFC-2026']);
        $this->login($this->finance)->getJson('/record-request-payment/data?'.$q)->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.jenis', 'refill_petty_cash');
        $this->login($this->finance)->get("/approval/request-payment/{$b}")->assertOk();
    }
}
