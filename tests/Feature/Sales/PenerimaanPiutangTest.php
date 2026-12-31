<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\Invoice;
use App\Support\PenerimaanPiutang;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Master\MasterTestCase;

/**
 * Penerimaan Piutang (RE modul penerimaan_uang Sendigs, jalur invoice baru): split Alokasi jenis 1 melunasi Invoice satu customer dengan PPh 23, Biaya Admin, dan Sisa Piutang;
 * jurnal draf, lunas otomatis, Rollback, Report, dan Excel. Kasus yang di Sendigs lolos atau diperbaiki lewat tambalan data diuji sebagai penolakan.
 */
class PenerimaanPiutangTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private User $boss;

    private int $bank;

    private int $program;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['quotation_peserta', 'quotation', 'penjualan_program'] as $t) {
            DB::statement('DROP TABLE '.$t);
        }
        DB::unprepared(file_get_contents(__DIR__.'/../../fixtures/sales_base.sql'));
        foreach (['2026_11_13_130000_penjualan_quotation_to_be.php', '2026_11_14_090000_sales_order_invoice.php', '2026_11_14_100000_reschedule_refund.php', '2026_11_14_110000_operasional_biaya.php',
            '2026_12_04_100000_pengajuan_overbudget_menyatu.php', '2026_12_04_110000_expense_report.php', '2026_12_04_120000_monitoring_budget.php', '2026_11_17_090000_quotation_top.php', '2026_11_18_100000_refund_approval.php',
            '2026_11_19_090000_penjualan_batal_dampak.php', '2026_11_19_100000_reschedule_deal_ulang.php', '2026_11_19_110000_penjualan_multi_master.php', '2027_01_25_090000_penjualan_lokasi_target_master.php', '2027_01_25_100000_quotation_cakupan.php', '2027_02_02_090000_program_quotation_gratis.php', '2027_02_03_090000_sales_order_catatan.php', '2026_12_13_090000_master_bank.php', '2026_12_16_110000_tr_jurnal.php',
            '2026_12_30_090000_alokasi.php', '2027_01_04_090000_penerimaan_piutang.php', '2027_01_17_090000_perlakuan_ppn_nonpkp.php'] as $f) {
            (require base_path('database/migrations/'.$f))->up();
        }
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        foreach (['1101-02-01' => 'Bank BCA', '1102-01-01' => 'Piutang Dagang Usaha', '1106-01-02' => 'PPh 23 Dibayar Dimuka', '7201-01-04' => 'Biaya Admin Bank'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5']);
        }
        $bca = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Central Asia']);
        $this->bank = DB::table('ms_bank')->insertGetId(['bank' => (string) $bca, 'rekening' => '1234567', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
        $types = [];
        foreach (['ms_jenis_produk' => 'Training', 'ms_jenis_bidang' => 'K3', 'ms_jenis_sertifikasi' => 'BNSP', 'ms_varian_pelaksanaan' => 'Workshop'] as $t => $name) {
            $types[$t] = DB::table($t)->insertGetId(['kode' => 'PP-'.substr(md5($t), 0, 6), 'nama' => $name, 'aktif' => 1]);
        }
        $k = DB::table('paket_produk')->insertGetId(['nomor' => 'PC-9', 'judul' => 'Program', 'id_jenis_produk' => $types['ms_jenis_produk'], 'id_jenis_bidang' => $types['ms_jenis_bidang'], 'id_jenis_sertifikasi' => $types['ms_jenis_sertifikasi'], 'id_varian_pelaksanaan' => $types['ms_varian_pelaksanaan'], 'aktif' => 1]);
        $m = DB::table('master_program')->insertGetId(['nomor' => 'MP-9', 'id_paket_produk' => $k, 'status' => 'final', 'durasi_hari' => 2, 'target_peserta' => 10, 'harga_jual_peserta' => 100000]);
        $t = DB::table('ms_trainer')->insertGetId(['kode' => 'TR-9', 'nama' => 'Trainer', 'aktif' => 1]);
        $this->maker = $this->account('pp_maker');
        $this->viewer = $this->account('pp_viewer');
        $this->boss = $this->account('pp_boss');
        $s = DB::table('ms_user_karyawan')->insertGetId(['kode' => 'USR-9', 'nama' => 'Sales', 'id_user' => $this->maker->id_user, 'aktif' => 1]);
        $this->program = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-9', 'jenis' => 'public', 'id_master_program' => $m, 'id_trainer' => $t, 'id_asisten' => $s, 'durasi_hari' => 2, 'target_peserta' => 10,
            'tgl_mulai' => '2026-11-10', 'tgl_selesai' => '2026-11-11', 'lokasi' => 'Bekasi', 'status' => 'final']);
        $this->grant($this->maker, 'lihat', 'tambah');
        $this->grant($this->viewer, 'lihat');
        $this->grant($this->boss, 'lihat', 'tambah', 'hapus');
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function grant(User $u, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->value('id'), 'aksi' => $a]);
        }
    }

    /** Invoice: PKP = penjualan + PPN 12% ; WAPU/KB = penjualan. @return int id invoice */
    private function invoice(string $customer, string $name, int $penjualan = 100000, string $ppn = 'PKP'): int
    {
        $n = ++$this->seq;
        $q = DB::table('quotation')->insertGetId(['nomor' => 'QTN-'.$n, 'id_penjualan' => $this->program, 'id_sales' => 1, 'tanggal' => '2026-11-01',
            'berlaku_sampai' => '2026-11-30', 'status' => 'deal', 'kuota_peserta' => 10, 'id_customer' => $customer, 'kepada_nama' => $name]);
        $so = DB::table('sales_order')->insertGetId(['nomor' => 'SO-'.$n, 'id_quotation' => $q, 'id_penjualan' => $this->program, 'tanggal' => '2026-11-01', 'status' => 'siap']);
        $tax = $ppn === 'PKP' ? (int) round($penjualan * 0.12) : 0;

        return DB::table('invoice')->insertGetId(['nomor' => 'INV-'.$n, 'tanggal' => '2026-11-0'.min($n, 9), 'id_sales_order' => $so, 'id_quotation' => $q, 'id_penjualan' => $this->program, 'cara_tagih' => 'satu',
            'perlakuan_ppn' => $ppn, 'penjualan' => $penjualan, 'dpp' => $penjualan, 'ppn' => $tax, 'biaya_lain' => 0, 'total_tagihan' => $penjualan + $tax, 'piutang' => $penjualan + $tax, 'coa_penjualan' => 1,
            'status' => 'invoiced', 'snapshot' => '{}']);
    }

    /** Split Alokasi jenis $jenis senilai $nominal pada tanggal rekening koran 2026-12-15. */
    private function split(string $nominal, int $jenis = 1): int
    {
        $h = DB::table('tr_alokasi')->insertGetId(['no_alokasi' => str_pad((string) (++$this->seq), 3, '0', STR_PAD_LEFT).'/RKN-KRG/XII/26', 'id_bank' => $this->bank, 'status' => 'selesai']);
        $d = DB::table('tr_alokasi_detail')->insertGetId(['id_alokasi' => $h, 'id_bank' => $this->bank, 'tanggal_transaksi' => '2026-12-15', 'keterangan' => 'TRSF E-BANKING CR <b>PT ABC</b>', 'nominal_debit' => $nominal, 'sts' => 1]);

        return DB::table('tr_alokasi_split')->insertGetId(['id_detail' => $d, 'jenis' => $jenis, 'nominal' => $nominal]);
    }

    /** Isian simpan yang valid: tiap invoice diproses penuh (alokasi = saldo, tanpa PPh dan admin). */
    private function body(int $split, array $invoices, string $pph = 'N'): array
    {
        $items = array_map(fn ($id) => ['id' => $id, 'penerimaan' => (string) $this->saldo($id), 'biaya_admin' => '0', 'sisa_piutang' => '0', 'pph' => '0'], $invoices);

        return ['id_split' => $split, 'pph23_dipotong' => $pph, 'fingerprint' => PenerimaanPiutang::preview($split, $pph, $invoices)['fingerprint'], 'items' => $items];
    }

    private function pay(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/penerimaan-piutang', $body);
    }

    private function saldo(int $invoice): float
    {
        $paid = DB::table('tr_penerimaan_piutang_detail')->where('id_invoice', $invoice)->selectRaw('coalesce(sum(saldo_awal - sisa_piutang), 0) as s')->value('s');

        return (float) DB::table('invoice')->where('id', $invoice)->value('piutang') - (float) $paid;
    }

    private function table(array $extra = [], int $n = 9): string
    {
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));

        return http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols, 'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
    }

    public function test_migrasi_menu_tiga_aksi_tanpa_hak_otomatis_dan_idempoten(): void
    {
        $m = DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->first();
        $this->assertSame(['/penerimaan-piutang', 12, 15], [$m->link, (int) $m->kelompok, (int) $m->urutan]);
        $this->assertSame(['hapus', 'lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertTrue(Schema::hasTable('tr_penerimaan_piutang_detail'));
        (require base_path('database/migrations/2027_01_04_090000_penerimaan_piutang.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $inv = $this->invoice('C1', 'PT Alfa');
        $split = $this->split('112000');
        $this->pay($this->body($split, [$inv]), $this->boss)->assertSessionHasNoErrors();
        $id = DB::table('tr_penerimaan_piutang')->value('id');
        $none = $this->login($this->account('pp_nobody'));
        foreach (['/penerimaan-piutang', '/penerimaan-piutang/draft', '/penerimaan-piutang/report', '/penerimaan-piutang/export', "/penerimaan-piutang/proses/{$split}", "/penerimaan-piutang/proses/{$split}/invoice?customer=C1", "/penerimaan-piutang/{$id}"] as $url) {
            $none->get($url)->assertForbidden();
        }
        $none->post('/penerimaan-piutang/preview', ['id_split' => $split])->assertForbidden();
        $none->post('/penerimaan-piutang', [])->assertForbidden();
        $none->post("/penerimaan-piutang/{$id}/rollback")->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/penerimaan-piutang')->assertOk();
        $v->get("/penerimaan-piutang/{$id}")->assertOk();
        $v->get("/penerimaan-piutang/proses/{$split}")->assertForbidden();
        $v->post("/penerimaan-piutang/{$id}/rollback")->assertForbidden();
        $this->login($this->maker)->post("/penerimaan-piutang/{$id}/rollback")->assertForbidden();
        $this->assertSame(1, DB::table('tr_penerimaan_piutang')->count());
    }

    public function test_draft_hanya_split_jenis_satu_yang_belum_diproses(): void
    {
        $inv = $this->invoice('C1', 'PT Alfa');
        $s1 = $this->split('112000');
        $this->split('5000', 3);
        $s3 = $this->split('7000');
        $this->pay($this->body($s1, [$inv]))->assertSessionHasNoErrors();
        $rows = $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table([], 7))->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('meta.counts.draft', 1)->assertJsonPath('meta.counts.report', 1)->json('data');
        $this->assertSame([$s3, '7000.00', '2026-12-15'], [$rows[0]['id'], $rows[0]['nominal'], $rows[0]['tanggal']]);
        $this->assertSame('TRSF E-BANKING CR <b>PT ABC</b>', $rows[0]['keterangan']);
        $this->assertSame(1, $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table(['search' => ['value' => '7000', 'regex' => 'false']], 7))->json('recordsFiltered'));
        $this->assertSame(0, $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table(['bank' => 99999], 7))->json('recordsFiltered'));
        $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table(['order' => [['column' => 9999, 'dir' => 'asc; drop']]], 7))->assertStatus(422);
    }

    public function test_daftar_invoice_customer_bersaldo_dengan_pph_bawaan(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C1', 'PT Alfa', 50000, 'WAPU');
        $this->invoice('C2', 'PT Beta');
        DB::table('invoice')->where('id', $b)->update(['status' => 'batal']);
        $split = $this->split('112000');
        $this->assertSame([['C1', 'PT Alfa'], ['C2', 'PT Beta']], array_map(fn ($c) => [$c['id'], $c['nama']], PenerimaanPiutang::customers()));
        $rows = $this->login($this->maker)->getJson("/penerimaan-piutang/proses/{$split}/invoice?customer=C1&pph=Y")->assertOk()->json('data');
        $this->assertSame([[$a, '112000.00', '2000.00', 'PKP']], array_map(fn ($r) => [$r['id'], $r['saldo'], $r['pph'], $r['tax']], $rows)); // 2% x penjualan 100.000
        $this->assertSame('0.00', $this->login($this->maker)->getJson("/penerimaan-piutang/proses/{$split}/invoice?customer=C1&pph=N")->json('data.0.pph'));
        $this->login($this->maker)->getJson("/penerimaan-piutang/proses/{$split}/invoice")->assertStatus(422);
        $this->login($this->maker)->get('/penerimaan-piutang/proses/'.($split + 99))->assertNotFound();
        $this->login($this->maker)->get("/penerimaan-piutang/proses/{$split}")->assertOk()->assertInertia(fn ($p) => $p->where('split.id', $split)->has('customers', 2));
    }

    public function test_simpan_lunas_membentuk_jurnal_draf_seimbang_dan_menandai_lunas(): void
    {
        $inv = $this->invoice('C1', 'PT Alfa');
        $split = $this->split('108000'); // 112.000 - PPh 2.000 - admin 2.000
        $body = $this->body($split, [$inv], 'Y');
        $body['items'][0]['pph'] = '2000';
        $body['items'][0]['biaya_admin'] = '2000';
        $this->pay($body)->assertSessionHasNoErrors();
        $h = DB::table('tr_penerimaan_piutang')->first();
        $this->assertSame(['00001/RKN-KRG/XII/26', 'PT Alfa', 'C1', 'Y', '2026-12-15', 108000.0], [$h->no_surat, $h->nm_customer, $h->id_customer, $h->pph23_dipotong, $h->tanggal, (float) $h->nominal_penerimaan_bank]);
        $d = DB::table('tr_penerimaan_piutang_detail')->first();
        $this->assertSame([112000.0, 2000.0, 2000.0, 112000.0, 0.0], [(float) $d->saldo_awal, (float) $d->pph23, (float) $d->biaya_admin, (float) $d->penerimaan, (float) $d->sisa_piutang]);
        $j = DB::table('tr_jurnal')->where('no_transaksi', $h->no_surat)->orderBy('id')->get();
        $this->assertSame([['1101-02-01', 108000.0, 0.0], ['1106-01-02', 2000.0, 0.0], ['7201-01-04', 2000.0, 0.0], ['1102-01-01', 0.0, 112000.0]], $j->map(fn ($x) => [$x->coa, (float) $x->debit, (float) $x->kredit])->all());
        $this->assertSame(['0'], $j->pluck('sts')->unique()->values()->all());
        $this->assertSame('Penerimaan Piutang', $j[0]->jenis_transaksi);
        $this->assertSame('Bank BCA - INV-1', $j[0]->keterangan);
        $this->assertSame((float) $j->sum('debit'), (float) $j->sum('kredit'));
        $this->assertSame(0.0, $this->saldo($inv));
        $i = DB::table('invoice')->where('id', $inv)->first();
        $this->assertSame(['2026-12-15', 'Penerimaan 00001/RKN-KRG/XII/26'], [$i->tanggal_bayar, $i->keterangan_bayar]);
        $this->assertSame([], PenerimaanPiutang::customers());
        $this->assertSame(0, $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table([], 7))->json('recordsTotal'));
    }

    public function test_cicilan_dengan_sisa_dua_penerimaan_berurutan_memakai_saldo_terbaru(): void
    {
        $inv = $this->invoice('C1', 'PT Alfa');
        $s1 = $this->split('70000');
        $b1 = $this->body($s1, [$inv]);
        $b1['items'][0]['penerimaan'] = '70000';
        $b1['items'][0]['sisa_piutang'] = '42000';
        $this->pay($b1)->assertSessionHasNoErrors();
        $this->assertSame(42000.0, $this->saldo($inv));
        $this->assertNull(DB::table('invoice')->where('id', $inv)->value('tanggal_bayar'));
        $j = DB::table('tr_jurnal')->orderBy('id')->get();
        $this->assertSame([['1101-02-01', 70000.0, 0.0], ['1102-01-01', 0.0, 112000.0], ['1102-01-01', 42000.0, 0.0]], $j->map(fn ($x) => [$x->coa, (float) $x->debit, (float) $x->kredit])->all());
        $s2 = $this->split('42000');
        $this->assertSame('42000.00', PenerimaanPiutang::preview($s2, 'N', [$inv])['rows'][0]['saldo']);
        $this->pay($this->body($s2, [$inv]))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->saldo($inv));
        $this->assertSame('2026-12-15', DB::table('invoice')->where('id', $inv)->value('tanggal_bayar'));
        $this->assertSame('00002/RKN-KRG/XII/26', DB::table('tr_penerimaan_piutang')->orderByDesc('id')->value('no_surat'));
    }

    public function test_pph_default_nol_untuk_invoice_non_pkp(): void
    {
        $inv = $this->invoice('C1', 'PT Alfa', 100000, 'NONPKP');
        $this->assertSame(['0.00'], array_column(PenerimaanPiutang::preview($this->split('100000'), 'Y', [$inv])['rows'], 'pph'));
    }

    public function test_dua_invoice_satu_customer_dengan_pph_dipotong_sebagian(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C1', 'PT Alfa', 200000, 'KB');
        $split = $this->split('308000');
        $this->assertSame(['2000.00', '4000.00'], array_column(PenerimaanPiutang::preview($split, 'Y', [$a, $b])['rows'], 'pph'));
        $body = $this->body($split, [$a, $b], 'Y');
        $body['items'][0]['pph'] = '1000';
        $body['items'][1]['pph'] = '3000';
        $body['items'][1]['biaya_admin'] = '5000'; // kas = 111.000 + 192.000 = 303.000 != 308.000
        $this->pay($body)->assertSessionHasErrors('items');
        $body['items'][1]['biaya_admin'] = '0'; // kas = 111.000 + 197.000 = 308.000
        $this->pay($body)->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [DB::table('tr_penerimaan_piutang')->count(), DB::table('tr_penerimaan_piutang_detail')->count()]);
        $this->assertSame([], PenerimaanPiutang::invoices('C1', 'Y'));
    }

    public function test_validasi_menolak_tanpa_mengubah_data(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C2', 'PT Beta');
        $split = $this->split('112000');
        $ok = $this->body($split, [$a]);
        $item = fn (array $over) => array_replace($ok, ['items' => [array_replace($ok['items'][0], $over)]]);
        $top = fn (array $over) => array_replace($ok, $over);
        $line = fn (int $id, string $alok) => ['id' => $id, 'penerimaan' => $alok, 'biaya_admin' => '0', 'sisa_piutang' => '0', 'pph' => '0'];
        $bad = [
            $item(['sisa_piutang' => '10']), $item(['penerimaan' => '0', 'sisa_piutang' => '112000']), $item(['penerimaan' => '100000']), $item(['biaya_admin' => '10001']),
            $item(['penerimaan' => '-1']), $item(['penerimaan' => '1e5']), $item(['penerimaan' => '112000.123']), $item(['biaya_admin' => 'abc']),
            $top(['pph23_dipotong' => 'X']), $top(['pph23_dipotong' => '']), $top(['id_split' => 0]), $top(['fingerprint' => str_repeat('a', 64)]), $top(['fingerprint' => '']),
            $top(['items' => [$line($a, '112000'), $line($a, '1')]]), $top(['items' => [$line($b, '112000')]]), $top(['items' => []]),
        ];
        foreach ($bad as $i => $case) {
            $this->pay($case)->assertSessionHasErrors(null, null, 'kasus '.$i);
        }
        $this->pay($top(['id_split' => 99999]))->assertNotFound();
        $this->assertSame([0, 0, 0], [DB::table('tr_penerimaan_piutang')->count(), DB::table('tr_penerimaan_piutang_detail')->count(), DB::table('tr_jurnal')->count()]);
        $this->assertSame(112000.0, $this->saldo($a));
        $mix = $this->split('224000');
        $this->expectException(ValidationException::class); // customer berbeda dalam satu penerimaan
        PenerimaanPiutang::preview($mix, 'N', [$a, $b]);
    }

    public function test_pph_tidak_dipotong_diabaikan_dan_pph_atau_kas_minus_ditolak(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $split = $this->split('112000');
        $body = $this->body($split, [$a], 'N');
        $body['items'][0]['pph'] = '5000'; // diabaikan karena Tidak Dipotong
        $this->pay($body)->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) DB::table('tr_penerimaan_piutang_detail')->value('pph23'));
        $b = $this->invoice('C2', 'PT Beta', 10000, 'KB'); // piutang 10.000
        $s2 = $this->split('3000');
        $over = $this->body($s2, [$b], 'Y');
        $over['items'][0]['pph'] = '10001';
        $this->pay($over)->assertSessionHasErrors('items'); // PPh melebihi saldo
        $over['items'][0]['pph'] = '9000';
        $over['items'][0]['biaya_admin'] = '2000'; // kas = 10.000 - 9.000 - 2.000 = -1.000
        $this->pay($over)->assertSessionHasErrors('items');
    }

    public function test_split_sudah_diproses_atau_bukan_jenis_satu_ditolak(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C2', 'PT Beta');
        $split = $this->split('112000');
        $this->pay($this->body($split, [$a]))->assertSessionHasNoErrors();
        $again = ['id_split' => $split, 'pph23_dipotong' => 'N', 'fingerprint' => 'x', 'items' => [['id' => $b, 'penerimaan' => '112000', 'biaya_admin' => '0', 'sisa_piutang' => '0']]];
        $this->pay($again)->assertSessionHasErrors();
        $this->assertSame(1, DB::table('tr_penerimaan_piutang')->count());
        $other = $this->split('112000', 3);
        $this->login($this->maker)->get("/penerimaan-piutang/proses/{$other}")->assertNotFound();
        $this->login($this->maker)->get("/penerimaan-piutang/proses/{$split}")->assertSessionHasErrors();
    }

    public function test_coa_hilang_menggagalkan_simpan_tanpa_perubahan(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $split = $this->split('112000');
        $body = $this->body($split, [$a]);
        DB::connection('gl_test')->table('coa_master')->where('no_perkiraan', '1102-01-01')->delete();
        $this->pay($body)->assertSessionHasErrors('items');
        DB::connection('gl_test')->table('coa_master')->insert(['no_perkiraan' => '1102-01-01', 'nama' => 'Piutang', 'level' => '5']);
        DB::table('ms_bank')->where('id', $this->bank)->update(['coa_bank' => '']);
        $this->pay($body)->assertSessionHasErrors('items');
        $this->assertSame([0, 0], [DB::table('tr_penerimaan_piutang')->count(), DB::table('tr_jurnal')->count()]);
        $this->assertSame(112000.0, $this->saldo($a));
    }

    public function test_gagal_di_tengah_membatalkan_seluruhnya(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $split = $this->split('112000');
        $body = $this->body($split, [$a]);
        DB::statement('drop table tr_jurnal');
        try {
            $this->pay($body);
        } catch (\Throwable) {
        }
        $this->assertSame([0, 0], [DB::table('tr_penerimaan_piutang')->count(), DB::table('tr_penerimaan_piutang_detail')->count()]);
        $this->assertNull(DB::table('invoice')->where('id', $a)->value('tanggal_bayar'));
    }

    public function test_rollback_memulihkan_saldo_lunas_dan_split_serta_menolak_kasus_berbahaya(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b1 = $this->body($this->split('70000'), [$a]);
        $b1['items'][0]['penerimaan'] = '70000';
        $b1['items'][0]['sisa_piutang'] = '42000';
        $this->pay($b1)->assertSessionHasNoErrors();
        $first = DB::table('tr_penerimaan_piutang')->value('id');
        $this->pay($this->body($this->split('42000'), [$a]))->assertSessionHasNoErrors();
        $second = DB::table('tr_penerimaan_piutang')->orderByDesc('id')->value('id');
        $noSecond = DB::table('tr_penerimaan_piutang')->where('id', $second)->value('no_surat');
        $this->login($this->boss)->post("/penerimaan-piutang/{$first}/rollback")->assertSessionHasErrors('rollback'); // ada penerimaan yang lebih baru
        DB::table('tr_jurnal')->where('no_transaksi', $noSecond)->update(['sts' => '1']);
        $this->login($this->boss)->post("/penerimaan-piutang/{$second}/rollback")->assertSessionHasErrors('rollback'); // jurnal diposting
        DB::table('tr_jurnal')->where('no_transaksi', $noSecond)->update(['sts' => '0']);
        DB::table('tr_jurnal')->where('no_transaksi', $noSecond)->limit(1)->update(['debit' => 1]);
        $this->login($this->boss)->post("/penerimaan-piutang/{$second}/rollback")->assertSessionHasErrors('rollback'); // jurnal berbeda dari snapshot
        DB::table('tr_jurnal')->where('no_transaksi', $noSecond)->where('debit', 1)->update(['debit' => 42000]);
        $this->login($this->boss)->post("/penerimaan-piutang/{$second}/rollback")->assertRedirect('/penerimaan-piutang');
        $this->assertSame(42000.0, $this->saldo($a));
        $this->assertNull(DB::table('invoice')->where('id', $a)->value('tanggal_bayar'));
        $this->assertSame(1, DB::table('tr_penerimaan_piutang')->count());
        $this->assertSame(1, $this->login($this->viewer)->getJson('/penerimaan-piutang/draft?'.$this->table([], 7))->json('recordsTotal'), 'split kembali Draft');
        $this->login($this->boss)->post("/penerimaan-piutang/{$first}/rollback")->assertRedirect('/penerimaan-piutang');
        $this->assertSame([112000.0, 0, 0], [$this->saldo($a), DB::table('tr_penerimaan_piutang')->count(), DB::table('tr_jurnal')->count()]);
        $this->login($this->boss)->post('/penerimaan-piutang/99999/rollback')->assertNotFound();
    }

    public function test_catat_lunas_manual_dan_pembatalan_invoice_ditolak_setelah_ada_penerimaan(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C2', 'PT Beta');
        $this->pay($this->body($this->split('112000'), [$a]))->assertSessionHasNoErrors();
        $this->login($this->boss);
        foreach ([fn () => Invoice::record($a, ['tanggal' => '2026-12-20', 'keterangan' => 'x']), fn () => PenerimaanPiutang::assertNoReceipt($a, 'pembatalan invoice')] as $call) {
            try {
                $call();
                $this->fail('harus ditolak');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('invoice', $e->errors());
            }
        }
        $this->assertFalse(PenerimaanPiutang::hasReceipt($b));
        Invoice::record($b, ['tanggal' => '2026-12-20', 'keterangan' => 'manual']); // tanpa penerimaan tetap boleh
        $this->assertSame('2026-12-20', DB::table('invoice')->where('id', $b)->value('tanggal_bayar'));
    }

    public function test_report_filter_ringkasan_detail_dan_teks_aman(): void
    {
        $a = $this->invoice('C1', 'PT <i>Alfa</i>');
        $b = $this->invoice('C1', 'PT <i>Alfa</i>', 50000, 'WAPU');
        $this->pay($this->body($this->split('162000'), [$a, $b]))->assertSessionHasNoErrors();
        $v = $this->login($this->viewer);
        $res = $v->getJson('/penerimaan-piutang/report?'.$this->table())->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('meta.summary.penerimaan', 1)->assertJsonPath('meta.summary.invoice', 2)
            ->assertJsonPath('meta.summary.total', '162000.00');
        $row = $res->json('data.0');
        $this->assertSame(['00001/RKN-KRG/XII/26', 'PT <i>Alfa</i>', '2026-12-15', 'Tidak potong PPh 23', '162000.00', true, 'Bank Central Asia - 1234567'],
            [$row['no_surat'], $row['customer'], $row['tanggal'], $row['pph'], $row['nominal'], $row['can_rollback'], $row['bank']]);
        $this->assertSame(['INV-1', 'INV-2'], array_column($row['invoices'], 'nomor'));
        $this->assertSame('PKP', $row['invoices'][0]['tax']);
        $this->assertSame(1, $v->getJson('/penerimaan-piutang/report?'.$this->table(['year' => 2026, 'month' => 12]))->json('recordsFiltered'));
        $this->assertSame(0, $v->getJson('/penerimaan-piutang/report?'.$this->table(['year' => 2025]))->json('recordsFiltered'));
        $this->assertSame(0, $v->getJson('/penerimaan-piutang/report?'.$this->table(['month' => 11]))->json('recordsFiltered'));
        $this->assertSame(1, $v->getJson('/penerimaan-piutang/report?'.$this->table(['search' => ['value' => 'INV-2', 'regex' => 'false']]))->json('recordsFiltered'));
        $this->assertSame(0, $v->getJson('/penerimaan-piutang/report?'.$this->table(['search' => ['value' => '100%', 'regex' => 'false']]))->json('recordsFiltered'));
        $v->getJson('/penerimaan-piutang/report?'.$this->table(['month' => 13]))->assertStatus(422);
        $v->getJson('/penerimaan-piutang/report?'.$this->table(['order' => [['column' => 9999, 'dir' => 'asc']]]))->assertStatus(422);
        $v->get('/penerimaan-piutang/'.$row['id'])->assertOk()->assertInertia(fn ($p) => $p->where('row.no_surat', '00001/RKN-KRG/XII/26')->where('row.kontrol', '0.00')->where('row.total_debit', '162000.00')
            ->where('row.total_kredit', '162000.00')->where('row.items.0.lunas', true)->has('row.jurnal', 4));
        $v->get('/penerimaan-piutang/99999')->assertNotFound();
        $v->get('/penerimaan-piutang/abc')->assertNotFound();
    }

    public function test_baris_excel_per_invoice(): void
    {
        $a = $this->invoice('C1', 'PT Alfa');
        $b = $this->invoice('C1', 'PT Alfa', 50000, 'WAPU');
        $this->pay($this->body($this->split('162000'), [$a, $b]))->assertSessionHasNoErrors();
        $rows = iterator_to_array(PenerimaanPiutang::exportRows(2026, 12, null), false);
        $this->assertSame(['No', 'Nomor Penerimaan', 'Tanggal Penerimaan', 'Bank', 'Detail Penerimaan Bank', 'Customer', 'Nomor Invoice', 'TAX Code', 'PPh 23', 'Alokasi Penerimaan', 'Biaya Admin', 'Sisa Piutang', 'Penerimaan Bank'], $rows[0]);
        $this->assertSame([[1, '00001/RKN-KRG/XII/26', 'INV-1', '162000.00'], [2, '00001/RKN-KRG/XII/26', 'INV-2', '']], array_map(fn ($r) => [$r[0], $r[1], $r[6], $r[12]], [$rows[1], $rows[2]]));
        $this->assertCount(1, iterator_to_array(PenerimaanPiutang::exportRows(2025, null, null), false));
        $this->login($this->viewer)->getJson('/penerimaan-piutang/export?month=13')->assertStatus(422);
        if (class_exists(\ZipArchive::class)) {
            $this->login($this->viewer)->get('/penerimaan-piutang/export')->assertOk();
        }
    }
}
