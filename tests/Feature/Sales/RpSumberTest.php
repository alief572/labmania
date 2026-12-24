<?php

namespace Tests\Feature\Sales;

use App\Support\Coa;
use App\Support\RequestPayments;
use App\Support\RpSources;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/**
 * Request Payment dan Payment untuk semua sumber (fr-nfr-request-payment.md, RP-SRC): Kasbon PR, Expense (direct dan reimburse), Transportasi, Periodik, dan Pengajuan Biaya
 * dalam satu alur batch PGJ, dengan jurnal pokok dari dokumen sumber. Dokumen sumber dibuat langsung di database; alur approval tiap sumber diuji di tes modulnya.
 */
class RpSumberTest extends PaymentTestCase
{
    private int $dept;

    private int $kasbon;

    private int $direct;

    private int $reimburse;

    private int $transport;

    private int $periodik;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_24_090000_kasbon_pr', '2026_12_25_090000_expense_lap', '2027_01_22_090000_expense_lap_item_kasbon', '2027_01_23_090000_expense_lap_pajak', '2026_12_26_090000_transport', '2026_12_20_090000_budget_periodik', '2026_12_27_090000_pengajuan_periodik'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        foreach (['1103-01-14' => 'Piutang Kasbon', '9999-99-99' => 'Hutang Reimburse', '6201-01-01' => 'Biaya Konsumsi', '6202-01-01' => 'Biaya Transport', '6203-01-01' => 'Biaya Sewa'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5']);
        }
        $this->grant($this->finance, 'payment', 'lihat', 'tambah');
        $this->dept = (int) DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Umum', 'aktif' => 1]);
        $u = $this->staf->id_user;
        $this->kasbon = (int) DB::table('kasbon_pr')->insertGetId(['no_doc' => 'KB-2026-00001', 'jenis_pr' => 'departemen', 'id_pr' => 1, 'no_pr' => 'PR-1', 'tgl_doc' => '2026-12-10', 'keperluan' => 'Kasbon survei', 'keterangan' => 'k',
            'nominal' => 2000000, 'nilai_pr' => 2000000, 'bank' => 'BCA', 'no_rekening' => '111222', 'nama_rekening' => 'Staf Satu', 'coa' => '1103-01-14', 'nm_coa' => 'Piutang Kasbon', 'phase' => 'disetujui',
            'app_management_date' => '2026-12-11 10:00:00', 'created_by' => $u, 'created_date' => now()]);
        $this->direct = $this->expense('ER-2026-00001', 'direct', 500000, 0, null);
        DB::table('expense_lap_detail')->insert([['id_expense' => $this->direct, 'tanggal' => '2026-12-09', 'deskripsi' => 'Makan', 'qty' => 1, 'harga' => 300000, 'total' => 300000, 'coa' => '6201-01-01', 'nm_coa' => 'Biaya Konsumsi'],
            ['id_expense' => $this->direct, 'tanggal' => '2026-12-09', 'deskripsi' => 'Parkir', 'qty' => 1, 'harga' => 200000, 'total' => 200000, 'coa' => '6202-01-01', 'nm_coa' => 'Biaya Transport']]);
        $this->reimburse = $this->expense('ER-2026-00002', 'kasbon', 2300000, -300000, $this->kasbon);
        $this->transport = (int) DB::table('transport_pengajuan')->insertGetId(['no_doc' => 'RQ-2026-00001', 'tgl_doc' => '2026-12-10', 'date1' => '2026-12-01', 'date2' => '2026-12-10', 'bank' => 'BNI', 'no_rekening' => '333444',
            'nama_rekening' => 'Staf Satu', 'total' => 150000, 'jumlah_input' => 1, 'phase' => 'disetujui', 'app_finance_date' => '2026-12-11 09:00:00', 'created_by' => $u, 'created_date' => now()]);
        DB::table('transport_input')->insert(['no_doc' => 'TD-2026-00001', 'tgl_doc' => '2026-12-09', 'nopol' => 'B1', 'km_awal' => 1, 'km_akhir' => 2, 'rute' => 'a', 'keperluan' => 'b', 'total' => 150000, 'coa' => '6202-01-01',
            'nm_coa' => 'Biaya Transport', 'bukti_path' => 'x', 'bukti_nama' => 'x', 'id_pengajuan' => $this->transport, 'created_by' => $u, 'created_date' => now()]);
        $budget = (int) DB::table('ms_budget_rutin')->insertGetId(['departement' => $this->dept, 'coa' => '6203-01-01', 'nama' => 'Sewa kantor', 'tanggal' => '10', 'nilai' => 1000000, 'created_by' => 1]);
        $batch = (int) DB::table('tr_pengajuan_rutin')->insertGetId(['no_doc' => 'BP-2612-001', 'departement' => $this->dept, 'periode' => '2026-12', 'tanggal_doc' => '2026-12-10', 'nilai_total' => 1000000, 'phase' => 'aktif', 'created_by' => $u]);
        $this->periodik = (int) DB::table('tr_pengajuan_rutin_detail')->insertGetId(['id_pengajuan' => $batch, 'id_budget' => $budget, 'no_item' => 'PI-2026-00001', 'coa' => '6203-01-01', 'nama' => 'Sewa kantor',
            'budget' => 1000000, 'nilai' => 1000000, 'bank' => 'Mandiri', 'no_rekening' => '555666', 'nama_rekening' => 'Pemilik Gedung', 'item_status' => 1, 'item_approved_date' => '2026-12-11 08:00:00', 'created_by' => $u]);
    }

    private function expense(string $no, string $jenis, float $total, float $selisih, ?int $kasbon): int
    {
        return (int) DB::table('expense_lap')->insertGetId(['no_doc' => $no, 'jenis' => $jenis, 'id_kasbon' => $kasbon, 'no_kasbon' => $kasbon ? 'KB-2026-00001' : null, 'tgl_doc' => '2026-12-10', 'informasi' => 'Perjalanan dinas',
            'bank' => 'BCA', 'no_rekening' => '111222', 'nama_rekening' => 'Staf Satu', 'total_kasbon' => $kasbon ? 2000000 : 0, 'total_expense' => $total, 'selisih' => $selisih, 'phase' => 'disetujui',
            'app_management_date' => '2026-12-11 11:00:00', 'created_by' => $this->staf->id_user, 'created_date' => now()]);
    }

    private function ref(string $sumber, int $id): int
    {
        return RpSources::ref($sumber, $id);
    }

    /** @param list<array{string,int}> $docs */
    private function submitDocs(array $docs, array $tax = [])
    {
        $items = [];
        foreach ($docs as [$s, $i]) {
            $items[] = ['id' => $this->ref($s, $i)] + ($tax[$s] ?? []);
        }

        return $this->login($this->finance)->post('/request-payment', ['items' => $items]);
    }

    public function test_semua_sumber_approved_muncul_dengan_kategori_dan_total_dari_sumber(): void
    {
        $res = $this->listing()->json();
        $byKat = collect($res['data'])->keyBy('jenis');
        $this->assertSame(5, count($res['data']));
        $this->assertEqualsCanonicalizing(['kasbon_pr', 'expense_direct', 'expense_reimburse', 'transport', 'periodik'], $byKat->keys()->all());
        $this->assertSame([2000000.0, 500000.0, 300000.0, 150000.0, 1000000.0], [(float) $byKat['kasbon_pr']['total'], (float) $byKat['expense_direct']['total'], (float) $byKat['expense_reimburse']['total'],
            (float) $byKat['transport']['total'], (float) $byKat['periodik']['total']]);
        $this->assertSame(['Kasbon PR', 'Reimburse Expense', 'PI-2026-00001'], [$byKat['kasbon_pr']['kategori'], $byKat['expense_reimburse']['kategori'], $byKat['periodik']['nomor']]);
        $this->assertSame('/kasbon-pr/'.$this->kasbon.'/print', $byKat['kasbon_pr']['print_url']);
        $this->assertSame(1, $res['meta']['summary']['per_jenis']['kasbon_pr']['jumlah']);
        $this->assertSame(1, $this->listing(['jenis' => 'transport'])->json('recordsFiltered'));
        $this->assertSame(1, $this->listing(['q' => 'PI-2026'])->json('recordsFiltered'));
        // belum Approved atau selisih >= 0 tidak muncul
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['phase' => 'menunggu_management']);
        DB::table('expense_lap')->where('id', $this->reimburse)->update(['selisih' => 100000]);
        DB::table('transport_pengajuan')->where('id', $this->transport)->update(['phase' => 'ditolak']);
        DB::table('tr_pengajuan_rutin_detail')->where('id', $this->periodik)->update(['item_status' => 0]);
        $this->assertSame(['expense_direct'], array_column($this->listing()->json('data'), 'jenis'));
    }

    public function test_campur_sumber_satu_batch_pajak_per_item_dan_kunci(): void
    {
        $this->submitDocs([['kasbon_pr', $this->kasbon], ['expense_direct', $this->direct], ['transport', $this->transport], ['periodik', $this->periodik]], ['kasbon_pr' => ['ppn' => true], 'expense_direct' => ['pph23' => true], 'transport' => ['pph23' => true]])->assertSessionHasNoErrors();
        $d = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->assertSame(['kasbon_pr', 'expense_direct', 'transport', 'periodik'], $d->pluck('sumber')->all());
        // Pajak pembayaran dikunci untuk Kasbon PR dan Direct Expense: PPN/PPh-nya dijurnal dari Expense Report.
        $this->assertSame([2000000.0, 0.0, 2000000.0], [(float) $d[0]->dpp, (float) $d[0]->nilai_ppn, (float) $d[0]->dibayarkan]);
        $this->assertSame([0.0, 0], [(float) $d[1]->nilai_pph, (int) $d[1]->flag_pph23]);
        $this->assertSame([150000.0, 3000.0, 147000.0, 1], [(float) $d[2]->dpp, (float) $d[2]->nilai_pph, (float) $d[2]->dibayarkan, (int) $d[2]->flag_pph23]);
        $this->assertSame(4, DB::table('rp_transfer')->count()); // satu dokumen satu transfer, rekening dari sumber
        $this->assertSame(['BCA', '111222', 'Staf Satu'], [DB::table('rp_transfer')->orderBy('id')->value('bank'), DB::table('rp_transfer')->orderBy('id')->value('no_rek'), DB::table('rp_transfer')->orderBy('id')->value('nama')]);
        $this->assertSame(1, $this->listing()->json('recordsTotal')); // sisa: reimburse
        $this->submitDocs([['kasbon_pr', $this->kasbon]])->assertSessionHasErrors('items'); // sudah terkunci
        $this->assertSame(['kasbon_pr' => 'diajukan'], ['kasbon_pr' => RpSources::state('kasbon_pr', $this->kasbon)['state']]);
    }

    public function test_pajak_refill_dan_sumber_tidak_valid(): void
    {
        $this->submitDocs([['kasbon_pr', 999]])->assertSessionHasErrors('items');
        $this->login($this->finance)->post('/request-payment', ['items' => [['id' => 9 * RpSources::REF_SCALE + 1]]])->assertSessionHasErrors('items');
        $refill = (int) DB::table('petty_cash_refill')->insertGetId(['nomor' => 'RFC-2026-0009', 'id_pelaporan' => $this->makePelaporan(), 'id_petty_cash' => $this->master(), 'total' => 100000, 'status' => 'disetujui',
            'tanggal' => '2026-12-11', 'request_by' => $this->staf->id_user, 'created_by' => 1, 'created_date' => now()]);
        $this->submitDocs([['refill_petty_cash', $refill], ['kasbon_pr', $this->kasbon]])->assertSessionHasErrors('items'); // refill hanya bersama refill
        $this->assertSame(0, DB::table('rp_pengajuan')->count());
    }

    public function test_reject_membuka_kunci_dan_riwayat_per_sumber(): void
    {
        $this->submitDocs([['transport', $this->transport]])->assertSessionHasNoErrors();
        $b = (int) DB::table('rp_pengajuan')->value('id');
        $d = (int) DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'tolak', 'alasan' => 'Rekening salah']]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('rp_pengajuan_detail')->value('kunci'));
        $this->assertSame(['transport', $this->transport], [DB::table('rp_reject_log')->value('sumber'), (int) DB::table('rp_reject_log')->value('id_sumber')]);
        $state = RpSources::state('transport', $this->transport);
        $this->assertSame(['ditolak', 'Rekening salah'], [$state['state'], $state['alasan']]);
        $this->assertSame('Rekening salah', $this->login($this->finance)->getJson('/request-payment/riwayat/'.$this->ref('transport', $this->transport))->json('data.0.alasan'));
        $this->submitDocs([['transport', $this->transport]])->assertSessionHasNoErrors(); // bisa diajukan ulang
    }

    public function test_bayar_semua_sumber_jurnal_pokok_dari_sumber(): void
    {
        $this->submitDocs([['kasbon_pr', $this->kasbon], ['expense_direct', $this->direct], ['expense_reimburse', $this->reimburse], ['transport', $this->transport], ['periodik', $this->periodik]])->assertSessionHasNoErrors();
        $b = (int) DB::table('rp_pengajuan')->value('id');
        $keputusan = [];
        foreach (DB::table('rp_pengajuan_detail')->pluck('id') as $id) {
            $keputusan[$id] = ['keputusan' => 'setuju'];
        }
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => $keputusan])->assertSessionHasNoErrors();
        $expected = [
            'kasbon_pr' => [['1103-01-14', '2000000.00', '0.00']],
            'expense_direct' => [['6201-01-01', '300000.00', '0.00'], ['6202-01-01', '200000.00', '0.00']],
            'expense_reimburse' => [['9999-99-99', '300000.00', '0.00']],
            'transport' => [['6202-01-01', '150000.00', '0.00']],
            'periodik' => [['6203-01-01', '1000000.00', '0.00']],
        ];
        foreach (DB::table('rp_pengajuan_detail as d')->join('rp_transfer as t', 't.id', '=', 'd.id_rp_transfer')->get(['d.sumber', 'd.dibayarkan', 't.id as trf', 't.admin']) as $row) {
            $this->login($this->finance)->get("/payment/bayar/{$row->trf}")->assertOk()->assertInertia(fn ($p) => $p->where('docs.0.sumber', $row->sumber)->where('docs.0.fixed_coa', true)->where('readiness', []));
            $this->login($this->finance)->post("/payment/bayar/{$row->trf}", ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => (string) $row->dibayarkan, 'bank_charge' => '0', 'actual_bearer' => 'recipient',
                'keterangan' => '', 'bukti' => $this->bukti()])->assertSessionHasNoErrors();
            $payment = (int) DB::table('rp_payment')->orderByDesc('id')->value('id');
            $journal = $this->journalOf($payment);
            $this->assertSame($expected[$row->sumber], array_slice($journal, 0, count($expected[$row->sumber])), $row->sumber);
            $this->assertSame(array_sum(array_column($journal, 1)), array_sum(array_column($journal, 2)), 'seimbang '.$row->sumber);
        }
        $this->assertSame(5, DB::table('rp_payment')->count());
        $this->assertSame('dibayar', RpSources::state('kasbon_pr', $this->kasbon)['state']);
        $this->assertSame(0, $this->listing()->json('recordsTotal'));
    }

    public function test_coa_sumber_hilang_di_gl_menggagalkan_bayar(): void
    {
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['coa' => '8888-88-88']);
        $this->submitDocs([['kasbon_pr', $this->kasbon]])->assertSessionHasNoErrors();
        $b = (int) DB::table('rp_pengajuan')->value('id');
        $d = (int) DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'setuju']]])->assertSessionHasNoErrors();
        $t = (int) DB::table('rp_transfer')->value('id');
        $this->login($this->finance)->post("/payment/bayar/{$t}", ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => '2000000', 'bank_charge' => '0', 'actual_bearer' => 'recipient',
            'keterangan' => '', 'bukti' => $this->bukti()])->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('rp_payment')->count());
        $this->assertSame(0, DB::table('tr_jurnal')->count());
    }

    public function test_dokumen_berubah_sejak_diajukan_ditolak_saat_bayar(): void
    {
        $this->submitDocs([['expense_direct', $this->direct]])->assertSessionHasNoErrors();
        $b = (int) DB::table('rp_pengajuan')->value('id');
        $d = (int) DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'setuju']]])->assertSessionHasNoErrors();
        DB::table('expense_lap_detail')->where('id_expense', $this->direct)->where('coa', '6202-01-01')->update(['total' => 100000]); // rincian tidak lagi sama dengan nilai pengajuan
        $t = (int) DB::table('rp_transfer')->value('id');
        $this->login($this->finance)->post("/payment/bayar/{$t}", ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => '500000', 'bank_charge' => '0', 'actual_bearer' => 'recipient',
            'keterangan' => '', 'bukti' => $this->bukti()])->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('rp_payment')->count());
    }

    private function master(): int
    {
        return (int) (DB::table('ms_petty_cash')->value('id') ?: DB::table('ms_petty_cash')->insertGetId(['nama' => 'PC', 'keterangan' => 'k', 'coa_petty_cash' => '1101-01-02', 'total_budget' => 1000000, 'created_by' => 1, 'created_date' => now()]));
    }

    private function makePelaporan(): int
    {
        return (int) DB::table('tr_pelaporan_petty_cash')->insertGetId(['no_pelaporan' => 'RPC-2026-0099', 'id_petty_cash' => $this->master(), 'periode_start' => '2026-12-07', 'periode_end' => '2026-12-13', 'grand_total' => 100000,
            'status' => 'approved', 'created_by' => $this->staf->id_user, 'created_date' => now()]);
    }

    private function managementDecide(int $expense)
    {
        $mgr = $this->account('mgr_rp');
        $this->grant($mgr, 'approval_expense_lap_management', 'lihat', 'approve');

        return $this->login($mgr)->post("/approval/expense/management/{$expense}/setuju");
    }

    private function report(float $total, float $selisih, array $lines): int
    {
        $id = $this->expense('ER-2026-0'.random_int(1000, 9999), 'kasbon', $total, $selisih, $this->kasbon);
        DB::table('expense_lap')->where('id', $id)->update(['phase' => 'menunggu_management', 'app_management_date' => null]);
        foreach ($lines as [$coa, $amount]) {
            DB::table('expense_lap_detail')->insert(['id_expense' => $id, 'tanggal' => '2026-12-09', 'deskripsi' => 'Biaya '.$coa, 'qty' => 1, 'harga' => $amount, 'total' => $amount, 'coa' => $coa, 'nm_coa' => 'x']);
        }

        return $id;
    }

    public function test_approval_management_expense_report_menjurnal_kurang_bayar(): void
    {
        $id = $this->report(2300000, -300000, [['6201-01-01', 1500000], ['6202-01-01', 800000]]);
        $this->managementDecide($id)->assertSessionHasNoErrors();
        $j = DB::table('tr_jurnal')->where('jenis_transaksi', 'Expense Report')->where('no_transaksi', DB::table('expense_lap')->where('id', $id)->value('no_doc'))->orderBy('id')->get();
        $this->assertSame([['6201-01-01', 1500000.0, 0.0], ['6202-01-01', 800000.0, 0.0], ['1103-01-14', 0.0, 2000000.0], ['9999-99-99', 0.0, 300000.0]], $j->map(fn ($r) => [$r->coa, (float) $r->debit, (float) $r->kredit])->all());
        $this->assertSame((float) $j->sum('debit'), (float) $j->sum('kredit'));
    }

    public function test_approval_management_expense_report_lebih_kasbon_dan_direct_tanpa_hutang(): void
    {
        $id = $this->report(1500000, 500000, [['6201-01-01', 1500000]]);
        $this->managementDecide($id)->assertSessionHasNoErrors();
        $j = DB::table('tr_jurnal')->where('no_transaksi', DB::table('expense_lap')->where('id', $id)->value('no_doc'))->orderBy('id')->get();
        $this->assertSame([['6201-01-01', 1500000.0, 0.0], ['1103-01-14', 0.0, 1500000.0]], $j->map(fn ($r) => [$r->coa, (float) $r->debit, (float) $r->kredit])->all());
        // Direct Expense tidak dijurnal saat approval (dijurnal saat Payment)
        $d = $this->expense('ER-2026-09999', 'direct', 100000, 0, null);
        DB::table('expense_lap')->where('id', $d)->update(['phase' => 'menunggu_management']);
        DB::table('expense_lap_detail')->insert(['id_expense' => $d, 'tanggal' => '2026-12-09', 'deskripsi' => 'x', 'qty' => 1, 'harga' => 100000, 'total' => 100000, 'coa' => '6201-01-01', 'nm_coa' => 'x']);
        $before = DB::table('tr_jurnal')->count();
        $this->managementDecide($d)->assertSessionHasNoErrors();
        $this->assertSame($before, DB::table('tr_jurnal')->count());
    }

    public function test_approval_expense_report_gagal_bila_coa_kasbon_kosong_atau_hilang_di_gl(): void
    {
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['coa' => null]);
        $id = $this->report(500000, 1500000, [['6201-01-01', 500000]]);
        $this->managementDecide($id)->assertSessionHasErrors('id');
        $this->assertSame('menunggu_management', DB::table('expense_lap')->where('id', $id)->value('phase'));
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['coa' => '1103-01-14']);
        Coa::query()->where('no_perkiraan', '9999-99-99')->delete();
        $this->managementDecide($this->report(2300000, -300000, [['6201-01-01', 2300000]]))->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('tr_jurnal')->count());
    }

    public function test_expense_report_hanya_dari_kasbon_yang_sudah_dibayar(): void
    {
        $ids = fn () => array_column($this->login($this->staf)->getJson('/expense/kasbon')->json('data') ?? [], 'id');
        $this->grant($this->staf, 'expense_lap', 'lihat', 'tambah');
        $this->assertNotContains($this->kasbon, $ids()); // Approved tapi belum dibayar
        $this->login($this->staf)->post('/expense', ['jenis' => 'kasbon', 'id_kasbon' => $this->kasbon, 'tgl_doc' => '2026-12-14', 'informasi' => 'x', 'lines' => [['tanggal' => '2026-12-12',
            'deskripsi' => 'a', 'qty' => '1', 'harga' => '1000', 'coa' => '6101-01-01']], 'keterangan_selisih' => 'x', 'bukti' => [0 => [$this->pdf()]]])->assertSessionHasErrors('id_kasbon');
        $this->submitDocs([['kasbon_pr', $this->kasbon]])->assertSessionHasNoErrors();
        $b = (int) DB::table('rp_pengajuan')->value('id');
        $d = (int) DB::table('rp_pengajuan_detail')->value('id');
        $this->login($this->approver)->post("/approval/request-payment/{$b}", ['keputusan' => [$d => ['keputusan' => 'setuju']]])->assertSessionHasNoErrors();
        $this->assertNotContains($this->kasbon, $ids()); // disetujui RP, belum dibayar
        $t = (int) DB::table('rp_transfer')->value('id');
        $this->login($this->finance)->post("/payment/bayar/{$t}", ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => '2000000', 'bank_charge' => '0', 'actual_bearer' => 'recipient',
            'keterangan' => '', 'bukti' => $this->bukti()])->assertSessionHasNoErrors();
        $this->assertContains($this->kasbon, $ids());
    }

    public function test_halaman_atur_dan_ekspor_dan_hak(): void
    {
        $refs = implode(',', [$this->ref('kasbon_pr', $this->kasbon), $this->ref('periodik', $this->periodik), $this->ref('expense_reimburse', $this->reimburse)]);
        $this->login($this->finance)->get('/request-payment/atur?ids='.$refs)->assertOk()->assertInertia(fn ($p) => $p->has('documents', 3)->where('documents.0.kategori', 'Kasbon PR')->where('documents.1.taxable', true));
        $this->login($this->finance)->get('/request-payment/atur?ids='.$this->ref('kasbon_pr', 999))->assertRedirect('/request-payment');
        // export Excel butuh ekstensi ZipArchive (tidak ada di semua mesin uji): hak diuji, isi diuji lewat daftar
        $this->login($this->staf)->get('/request-payment/export')->assertForbidden();
        $this->login($this->staf)->get('/record-request-payment/export-item')->assertForbidden();
        $this->login($this->approver)->get('/kasbon-pr/'.$this->kasbon.'/print')->assertOk(); // hak RP/Approval RP boleh membuka cetak sumber
        $this->grant($this->staf, 'transport_pengajuan', 'lihat');
        $this->login($this->staf)->get('/transport-pengajuan/'.$this->transport.'/print')->assertOk(); // milik sendiri
        $this->login($this->account('rp_nobody'))->get('/kasbon-pr/'.$this->kasbon.'/print')->assertForbidden();
    }

    public function test_alamat_cetak_semua_sumber_dan_cetak_periodik(): void
    {
        $this->assertSame('/pengajuan-biaya/pengajuan/7/print', RpSources::printUrl(RpSources::PENGAJUAN_BIAYA, 7));
        $this->assertSame('/pengajuan-periodik/item/7/print', RpSources::printUrl(RpSources::PERIODIK, 7));
        $this->assertSame('/receive-invoice/7/print', RpSources::printUrl(RpSources::PO_INVOICE, 7));
        $byKat = collect($this->listing()->json('data'))->keyBy('jenis');
        $this->assertSame('/pengajuan-periodik/item/'.$this->periodik.'/print', $byKat['periodik']['print_url']);
        foreach ($byKat as $row) {
            $this->assertNotEmpty($row['print_url'], 'sumber '.$row['jenis'].' harus punya cetak');
        }
        $refs = implode(',', [$this->ref('kasbon_pr', $this->kasbon), $this->ref('periodik', $this->periodik)]);
        $this->login($this->finance)->get('/request-payment/atur?ids='.$refs)->assertInertia(fn ($p) => $p->where('documents.0.print_url', '/kasbon-pr/'.$this->kasbon.'/print')->where('documents.1.print_url', '/pengajuan-periodik/item/'.$this->periodik.'/print'));
        $data = \App\Support\RpDocPdf::dataPeriodik($this->periodik);
        $this->assertSame('PI-2026-00001', $data['nomor']);
        $this->assertSame('Sewa kantor', $data['item']['nama']);
        $this->assertSame('pdf.pengajuan-periodik', $data['view']);
        $this->assertStringStartsWith('Rp ', $data['item']['nilai']);
        // Lampiran item ikut tercetak setelah halaman pengajuan.
        config(['labmania.document_root' => storage_path('framework/testing-periodik-'.getmypid())]);
        $path = 'uploads/pengajuan_periodik/uji.png';
        $png = \Illuminate\Http\UploadedFile::fake()->image('uji.png', 300, 200); // disimpan di variabel: berkas sementara hilang bila objek dibuang
        \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => config('labmania.document_root')])->put($path, $png->getContent());
        DB::table('tr_pengajuan_rutin_detail')->where('id', $this->periodik)->update(['doc_path' => $path, 'doc_nama' => 'uji.png']);
        $pdf = \App\Support\RpDocPdf::make(\App\Support\RpDocPdf::dataPeriodik($this->periodik));
        $this->assertSame(2, preg_match_all('#/Type\s*/Page(?![a-z])#', $pdf));
        $this->assertMatchesRegularExpression('#/Subtype\s*/Image#', $pdf); // gambarnya tertanam, bukan halaman "berkas tidak ditemukan"
        \Illuminate\Support\Facades\Storage::build(['driver' => 'local', 'root' => config('labmania.document_root')])->delete($path);
        $this->assertNull(\App\Support\RpDocPdf::dataPeriodik(999999));
        $this->login($this->approver)->get('/pengajuan-periodik/item/'.$this->periodik.'/print')->assertOk(); // hak RP/Approval RP boleh membuka cetak sumber
        $this->login($this->approver)->get('/pengajuan-periodik/item/999999/print')->assertNotFound();
        $this->login($this->account('rp_nobody'))->get('/pengajuan-periodik/item/'.$this->periodik.'/print')->assertForbidden();
    }

    public function test_rp_batch_pdf_menggabungkan_dokumen_sumber(): void
    {
        $this->login($this->approver);
        $items = [(object) ['id' => 1, 'nomor' => 'PI-2026-00001', 'print_url' => '/pengajuan-periodik/item/'.$this->periodik.'/print'],
            (object) ['id' => 2, 'nomor' => 'KB-2026-00001', 'print_url' => '/kasbon-pr/'.$this->kasbon.'/print'],
            (object) ['id' => 3, 'nomor' => 'TANPA-CETAK', 'print_url' => null],
            (object) ['id' => 4, 'nomor' => 'HILANG', 'print_url' => '/pengajuan-periodik/item/999999/print']];
        $single = \App\Support\RpBatchPdf::sourcePdf('/pengajuan-periodik/item/'.$this->periodik.'/print');
        $this->assertStringStartsWith('%PDF', $single);
        $r = \App\Support\RpBatchPdf::make($items);
        $this->assertStringStartsWith('%PDF', $r['pdf']);
        $this->assertCount(2, $r['skipped']); // tanpa cetak dan id tidak ada dilaporkan, tidak menggagalkan berkas
        $this->assertGreaterThanOrEqual(3, preg_match_all('#/Type\s*/Page[^s]#', $r['pdf'])); // 2 dokumen + halaman daftar yang dilewati
        $this->assertNull(\App\Support\RpBatchPdf::make([$items[2]])['pdf']);
    }

    public function test_pdf_invoice_po_dirender(): void
    {
        $inv = ['no_invoice' => 'INV-2026-00001', 'no_po' => 'PO/001', 'supplier' => 'PT Maju', 'group' => 'DP', 'persen' => '30.00', 'mata_uang' => 'IDR', 'tgl_terima' => '2026-12-10', 'tgl_invoice' => '2026-12-09',
            'tgl_faktur_pajak' => null, 'dpp' => '1000000.00', 'ppn' => '110000.00', 'total' => '1110000.00', 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'PT Maju', 'keterangan' => '', 'status' => 'Open'];
        $data = \App\Support\RpDocPdf::dataInvoicePo($inv);
        $this->assertSame('INV-2026-00001', $data['nomor']);
        $this->assertStringStartsWith('%PDF', \App\Support\RpDocPdf::make($data));
    }

    /** Tanggal Dibutuhkan per nomor dokumen pada daftar Request Payment. */
    private function dibutuhkan(): array
    {
        return array_column($this->listing()->json('data'), 'tgl_dibutuhkan', 'jenis');
    }

    public function test_tanggal_dibutuhkan_diambil_dari_pr_asal_dan_sumber_lain_kosong(): void
    {
        Schema::disableForeignKeyConstraints();
        // Kasbon PR Departemen: tanggal per item, dipakai yang paling awal.
        foreach (['2026-12-30', '2026-12-18'] as $tgl) {
            DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => 1, 'nm_barang' => 'Kertas', 'qty' => 1, 'id_satuan' => 1, 'id_coa' => 1, 'harga' => 1000, 'tanggal' => $tgl]);
        }
        $this->assertEquals(['kasbon_pr' => '2026-12-18', 'expense_direct' => null, 'expense_reimburse' => null, 'transport' => null, 'periodik' => null], $this->dibutuhkan());

        // PR Stok menyimpan tanggal di header, PR Asset per item.
        Schema::create('pr_stok_header', function (Blueprint $t) {
            $t->integer('id');
            $t->date('tgl_dibutuhkan');
        });
        Schema::create('pr_asset_detail', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('id_pr_asset');
            $t->date('tgl_dibutuhkan');
        });
        DB::table('pr_stok_header')->insert(['id' => 1, 'tgl_dibutuhkan' => '2026-12-21']);
        DB::table('pr_asset_detail')->insert([['id_pr_asset' => 1, 'tgl_dibutuhkan' => '2026-12-27'], ['id_pr_asset' => 1, 'tgl_dibutuhkan' => '2026-12-23']]);
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['jenis_pr' => 'stok']);
        $this->assertSame('2026-12-21', $this->dibutuhkan()['kasbon_pr']);
        DB::table('kasbon_pr')->where('id', $this->kasbon)->update(['jenis_pr' => 'asset']);
        $this->assertSame('2026-12-23', $this->dibutuhkan()['kasbon_pr']);

        // Invoice PO: hanya item PR yang masuk PO itu, tanggal paling awal.
        Schema::create('tr_purchase_order', function (Blueprint $t) {
            $t->integer('id');
            $t->string('jenis');
            $t->string('supplier_nama');
        });
        Schema::create('tr_purchase_order_detail', function (Blueprint $t) {
            $t->integer('id_po');
            $t->integer('id_pr_header');
            $t->integer('id_pr_detail');
        });
        Schema::create('tr_po_invoice', function (Blueprint $t) {
            $t->integer('id');
            $t->integer('id_po');
            foreach (['no_invoice', 'tgl_terima', 'total', 'created_by', 'bank', 'no_rekening', 'nama_rekening', 'created_date', 'status'] as $c) {
                $t->string($c)->nullable();
            }
        });
        DB::table('tr_purchase_order')->insert(['id' => 1, 'jenis' => 'asset', 'supplier_nama' => 'PT Pemasok']);
        DB::table('tr_purchase_order_detail')->insert(['id_po' => 1, 'id_pr_header' => 1, 'id_pr_detail' => 1]);
        DB::table('tr_po_invoice')->insert(['id' => 1, 'id_po' => 1, 'no_invoice' => 'INV-PO-1', 'tgl_terima' => '2026-12-12', 'total' => 1000, 'status' => 'aktif']);
        $this->assertSame('2026-12-27', $this->dibutuhkan()['po_invoice']);
    }

    public function test_tanggal_dibutuhkan_ikut_ke_atur_approval_record_dan_ekspor(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => 1, 'nm_barang' => 'Kertas', 'qty' => 1, 'id_satuan' => 1, 'id_coa' => 1, 'harga' => 1000, 'tanggal' => '2026-12-18']);
        $this->login($this->finance)->get('/request-payment/atur?ids='.$this->ref('kasbon_pr', $this->kasbon))->assertOk()->assertInertia(fn ($p) => $p->where('documents.0.tgl_dibutuhkan', '2026-12-18'));
        $this->submitDocs([['kasbon_pr', $this->kasbon]])->assertSessionHasNoErrors();
        $batch = (int) DB::table('rp_pengajuan')->value('id');
        $this->login($this->approver)->get('/approval/request-payment/'.$batch)->assertOk()->assertInertia(fn ($p) => $p->where('items.0.tgl_dibutuhkan', '2026-12-18')->where('items.0.dibayar', false));
        DB::table('rp_pengajuan')->where('id', $batch)->update(['status' => 'selesai', 'decided_date' => now()]);
        DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch)->update(['keputusan' => 'disetujui']);
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        $this->grant($this->finance, 'record_request_payment', 'lihat');
        $this->assertSame('2026-12-18', $this->login($this->finance)->getJson('/record-request-payment/data?tab=pengajuan')->assertOk()->json('data.0.tgl_dibutuhkan'));
        $this->get('/request-payment/export')->assertOk();
    }

    public function test_tab_lebih_expense_mengikuti_tahap_request_payment(): void
    {
        $this->grant($this->staf, 'expense_lap', 'lihat');
        $ids = fn (string $sub, string $mode = 'own') => array_column($this->getJson("/expense/selisih/data?mode={$mode}&sub={$sub}")->assertOk()->json('data'), 'id');
        $this->login($this->staf);
        $this->assertSame([$this->reimburse], $ids('belum'));
        $this->assertSame([[], []], [$ids('proses'), $ids('selesai')]);
        $this->getJson('/expense/selisih/data?mode=all&sub=belum')->assertForbidden();

        $this->submitDocs([['expense_reimburse', $this->reimburse]])->assertSessionHasNoErrors();
        $this->login($this->staf);
        $this->assertSame([[], [$this->reimburse], []], [$ids('belum'), $ids('proses'), $ids('selesai')]);

        $detail = DB::table('rp_pengajuan_detail')->first();
        DB::table('rp_pengajuan_detail')->where('id', $detail->id)->update(['keputusan' => 'ditolak']);
        $this->assertSame([[$this->reimburse], [], []], [$ids('belum'), $ids('proses'), $ids('selesai')]);
    }

    public function test_status_rp_tampil_di_modul_sumber(): void
    {
        $show = fn () => $this->login($this->staf)->get('/kasbon-pr/'.$this->kasbon);
        $this->grant($this->staf, 'kasbon_pr', 'lihat');
        $show()->assertInertia(fn ($p) => $p->where('kasbon.rp.state', 'belum'));
        $this->submitDocs([['kasbon_pr', $this->kasbon]])->assertSessionHasNoErrors();
        $show()->assertInertia(fn ($p) => $p->where('kasbon.rp.state', 'diajukan')->where('kasbon.rp.label', 'Diajukan ke Request Payment'));
    }
}
