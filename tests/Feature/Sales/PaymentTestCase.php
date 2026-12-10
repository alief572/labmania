<?php

namespace Tests\Feature\Sales;

use App\Support\Coa;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fixture bersama tes Payment (fr-nfr-payment.md): Master Bank, Master COA Expense, koneksi GL uji dengan coa_master, dan batch Request Payment yang sudah
 * diputuskan (transfer Disetujui) dibuat langsung di database supaya tidak bergantung pada perilaku approval.
 */
abstract class PaymentTestCase extends RequestPaymentTestCase
{
    protected int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_13_090000_master_bank.php'))->up();
        (require base_path('database/migrations/2026_12_11_090000_coa_expense.php'))->up();
        (require base_path('database/migrations/2026_12_16_090000_payment.php'))->up();
        (require base_path('database/migrations/2026_12_16_110000_tr_jurnal.php'))->up();
        (require base_path('database/migrations/2026_12_16_100000_menu_payment.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        foreach (['1101-02-01' => 'Bank BCA', '1106-01-06' => 'PPN Masukan', '2104-01-02' => 'Hutang PPh 21', '2104-01-03' => 'Hutang PPh 23', '7201-01-04' => 'Biaya Transfer',
            '1301-01-01' => 'Piutang Kasbon', '6101-01-01' => 'Beban Jasa', '6101-01-02' => 'Beban Lain'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5']);
        }
        DB::table('coa_expense')->insert([['jenis_pengeluaran' => 'Kasbon', 'coa' => '1301-01-01'], ['jenis_pengeluaran' => 'Expense', 'coa' => '6101-01-01;6101-01-02']]);
        $bca = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Central Asia']);
        $this->bank = DB::table('ms_bank')->insertGetId(['bank' => (string) $bca, 'rekening' => '1234567', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    /**
     * Batch yang sudah diputuskan dengan satu transfer berisi dokumen-dokumen itu; pengajuan biaya tetap Waiting Payment (belum paid).
     *
     * @param  list<array{id:int,ppn?:bool,pph21?:bool,pph23?:bool}>  $items
     */
    protected function approvedTransfer(array $items, array $trf = []): int
    {
        $ids = array_column($items, 'id');
        $this->login($this->finance)->post('/request-payment', ['items' => $items, 'transfers' => [['docs' => $ids] + $trf + ['bank' => 'BCA', 'no_rek' => '9988776655', 'nama' => 'PT Vendor', 'admin' => '', 'bearer' => 'recipient']]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->orderByDesc('id')->first();
        DB::table('rp_pengajuan')->where('id', $batch->id)->update(['status' => 'selesai', 'decided_by' => $this->approver->id_user, 'decided_date' => now()]);
        DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch->id)->update(['keputusan' => 'disetujui']);
        DB::table('rp_transfer')->where('id_rp_pengajuan', $batch->id)->update(['status' => 'disetujui']);

        return (int) DB::table('rp_transfer')->where('id_rp_pengajuan', $batch->id)->value('id');
    }

    /** Isian form bayar yang valid untuk transfer rencana: nominal diterima dan biaya bank mengikuti rencana. */
    protected function input(int $transferId, array $over = []): array
    {
        $trf = DB::table('rp_transfer')->where('id', $transferId)->first();
        $coa = [];
        foreach (DB::table('rp_pengajuan_detail as d')->join('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan_biaya')->where('d.id_rp_transfer', $transferId)->get(['d.id', 'h.jenis']) as $d) {
            $coa[$d->id] = $d->jenis === 'kasbon' ? '1301-01-01' : '6101-01-01';
        }
        $net = (string) DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $transferId)->sum('dibayarkan');
        $received = $trf->bearer === 'recipient' ? bcsub($net, (string) $trf->admin, 2) : $net;

        return $over + ['bank' => $this->bank, 'tgl_bayar' => '2026-12-14', 'payment_bank' => $received, 'bank_charge' => (string) $trf->admin, 'actual_bearer' => $trf->bearer, 'keterangan' => '', 'coa' => $coa];
    }

    protected function bukti(int $count = 1): array
    {
        return array_map(fn ($n) => $this->pdf('bukti-'.$n.'.pdf'), range(1, $count));
    }

    protected function actingFinance(): void
    {
        Auth::login($this->finance);
    }

    /** @return list<array{string,string,string}> coa, debit, kredit */
    protected function journalOf(int $paymentId): array
    {
        return DB::table('tr_jurnal')->where('jenis_transaksi', 'payment')->where('no_transaksi', DB::table('rp_payment')->where('id', $paymentId)->value('no_payment'))->orderBy('id')->get()->map(fn ($r) => [$r->coa, number_format((float) $r->debit, 2, '.', ''), number_format((float) $r->kredit, 2, '.', '')])->all();
    }
}
