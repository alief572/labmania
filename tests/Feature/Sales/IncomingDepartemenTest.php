<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\IncomingDepartemen;
use App\Support\IncomingDepartemenPdf;
use App\Support\PurchaseOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Incoming Departemen (RE incoming_departemen Sendigs): tanda terima dari PO Departemen dan Kasbon PR Departemen.
 * Kasus yang di Sendigs rusak (parsial selalu dihitung dari nol, qty melebihi sisa, PO belum disetujui, tanpa izin) diuji sebagai penolakan atau sisa yang benar.
 */
class IncomingDepartemenTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $supplier;

    private int $unit;

    private int $dept;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_21_090000_asset_planning',
            '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok', '2027_01_08_090000_purchase_order',
            '2027_01_10_090000_incoming_departemen'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::statement('PRAGMA foreign_keys = OFF');
        $this->docRoot = storage_path('framework/testing-ind-'.getmypid());
        config(['labmania.document_root' => $this->docRoot, 'labmania.legacy_document_root' => null]);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'IT', 'nama' => 'IT', 'aktif' => 1]);
        $this->supplier = DB::table('ms_supplier')->insertGetId(['kode' => 'SUP00001', 'nama' => 'PT <b>Sumber</b>', 'aktif' => 'Y']);
        $this->maker = $this->account('ind_maker');
        $this->viewer = $this->account('ind_viewer');
        $this->grant($this->maker, 'incoming_departemen', 'lihat', 'tambah');
        $this->grant($this->maker, 'purchase_order', 'lihat', 'tambah', 'ubah');
        $this->grant($this->viewer, 'incoming_departemen', 'lihat');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    /** PR Departemen disetujui dengan satu barang "Laptop" qty 5. @return array{int,int} id header, id detail */
    private function pr(string $metode = '1'): array
    {
        static $n = 0;
        $n++;
        $h = DB::table('pr_departemen')->insertGetId(['no_pengajuan' => 'PD'.$n, 'no_pr' => 'PRN'.$n, 'id_departemen' => $this->dept, 'project_name' => 'x', 'qty' => 5, 'harga' => 100, 'app_finance_by' => 1, 'app_management_by' => 1,
            'metode_pembelian' => $metode, 'created_by' => 1, 'created_date' => now()]);

        return [$h, DB::table('pr_departemen_detail')->insertGetId(['id_pr_departemen' => $h, 'nm_barang' => 'Laptop', 'spec' => 'i7', 'qty' => 5, 'id_satuan' => $this->unit, 'id_coa' => 1, 'harga' => 1000, 'tanggal' => '2026-12-10'])];
    }

    /** PO Departemen qty 5. @return array{int,int,int} id PO, id baris PO, id header PR */
    private function po(string $status = 'disetujui'): array
    {
        [$h, $d] = $this->pr();
        $this->login($this->maker);
        $id = PurchaseOrder::store(['jenis' => 'departemen', 'id_supplier' => $this->supplier, 'tanggal' => '2026-12-18', 'loi' => 'Lokal', 'mata_uang' => 'IDR', 'items' => [['id_pr_detail' => $d, 'qty' => '5', 'harga' => '1000', 'ppn' => 'N']]])->id;
        DB::table('tr_purchase_order')->where('id', $id)->update(['status' => $status]);

        return [$id, (int) DB::table('tr_purchase_order_detail')->where('id_po', $id)->value('id'), $h];
    }

    /** Kasbon PR departemen satu baris qty 3. @return array{int,int} */
    private function kasbon(string $phase = 'disetujui'): array
    {
        static $k = 0;
        $k++;
        [$h, $d] = $this->pr('2');
        $id = DB::table('kasbon_pr')->insertGetId(['no_doc' => 'KS-'.$k, 'jenis_pr' => 'departemen', 'id_pr' => $h, 'no_pr' => 'PRN-K'.$k, 'id_dept' => $this->dept, 'tgl_doc' => '2026-12-19', 'keperluan' => 'Kasbon alat', 'keterangan' => 'x',
            'nominal' => 3000, 'nilai_pr' => 3000, 'bank' => 'BCA', 'no_rekening' => '1', 'nama_rekening' => 'x', 'phase' => $phase, 'created_by' => 1, 'created_date' => now()]);

        return [$id, DB::table('kasbon_pr_detail')->insertGetId(['id_kasbon' => $id, 'ref_detail_id' => $d, 'nm_barang' => 'Mouse', 'qty' => 3, 'unit' => 'Pcs', 'harga' => 1000, 'total' => 3000])];
    }

    private function body(string $supplier, int $doc, int $line, string $qty, array $o = []): array
    {
        return $o + ['supplier' => $supplier, 'id_dokumen' => $doc, 'tanggal' => '2026-12-20', 'pic' => 'Budi', 'note' => 'ok', 'items' => [['id' => $line, 'qty' => $qty]]];
    }

    private function receive(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/incoming-departemen', $body);
    }

    private function ambil(string $url)
    {
        return $this->login($this->maker)->getJson($url);
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('tr_incoming_departemen'));
        $this->assertTrue(Schema::hasTable('tr_incoming_departemen_detail'));
        $id = DB::table('ms_menu')->where('kode', 'incoming_departemen')->value('id');
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $id)->orderBy('aksi')->pluck('aksi')->all());
        (require base_path('database/migrations/2027_01_10_090000_incoming_departemen.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'incoming_departemen')->count());
    }

    public function test_tanpa_hak_ditolak_dan_view_tidak_bisa_menerima(): void
    {
        [$po, $line] = $this->po();
        $this->receive($this->body((string) $this->supplier, $po, $line, '1'))->assertSessionHasNoErrors();
        $kode = DB::table('tr_incoming_departemen')->value('kode_trans');
        $nobody = $this->login($this->account('ind_nobody'));
        foreach (['/incoming-departemen', '/incoming-departemen/data', '/incoming-departemen/create', '/incoming-departemen/sumber/non-po', "/incoming-departemen/{$kode}", "/incoming-departemen/{$kode}/print", "/incoming-departemen/{$kode}/file"] as $url) {
            $nobody->get($url)->assertForbidden();
        }
        $nobody->post('/incoming-departemen', [])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/incoming-departemen')->assertOk();
        $v->get('/incoming-departemen/create')->assertForbidden();
        $v->post('/incoming-departemen', [])->assertForbidden();
    }

    public function test_dokumen_hanya_yang_disetujui_dan_sesuai_supplier(): void
    {
        [$ok] = $this->po();
        $this->po('menunggu');
        [$closed] = $this->po();
        DB::table('tr_purchase_order')->where('id', $closed)->update(['closed_date' => now()]);
        [$kasbon] = $this->kasbon();
        $this->kasbon('menunggu_finance');
        $this->assertSame([$ok], array_column($this->ambil('/incoming-departemen/sumber/'.$this->supplier)->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->ambil('/incoming-departemen/sumber/999')->json('data'));
        $this->assertSame([[$kasbon, 'NON-PO']], array_map(fn ($d) => [$d['id'], $d['tipe']], $this->ambil('/incoming-departemen/sumber/non-po')->json('data')));
        $line = $this->ambil("/incoming-departemen/sumber/{$this->supplier}/{$ok}")->json('data.0');
        $this->assertSame(['IT', 'Laptop', 'i7', '5', '5'], [$line['departemen'], $line['nama'], $line['spec'], $line['qty'], $line['sisa']]);
    }

    public function test_parsial_dihitung_benar_melebihi_sisa_ditolak_dan_po_bergerak(): void
    {
        [$po, $line, $prHeader] = $this->po();
        $s = (string) $this->supplier;
        $this->receive($this->body($s, $po, $line, '6'))->assertSessionHasErrors('items');
        $this->receive($this->body($s, $po, $line, '2'))->assertSessionHasNoErrors();
        $this->assertSame('3', $this->ambil("/incoming-departemen/sumber/{$s}/{$po}")->json('data.0.sisa'));
        $this->receive($this->body($s, $po, $line, '4'))->assertSessionHasErrors('items');
        $this->assertSame([2 => true], [(int) PurchaseOrder::received([$line])[$line] => true]);
        $this->assertSame('PO sudah ada penerimaan barang.', PurchaseOrder::editBlock(DB::table('tr_purchase_order')->where('id', $po)->first()));
        $row = PurchaseOrder::rows(PurchaseOrder::listQuery()->get())[0];
        $this->assertSame(['Partial', 'TRD26120001', false], [$row['penerimaan'], $row['no_incoming'], $row['dapat_diubah']]);
        $this->assertSame('Barang PO Diterima Sebagian', PurchaseOrder::prStatus('departemen', $prHeader)['text']);

        $this->receive($this->body($s, $po, $line, '3'))->assertSessionHasNoErrors();
        $this->assertSame('Complete', PurchaseOrder::rows(PurchaseOrder::listQuery()->get())[0]['penerimaan']);
        $this->assertSame([], $this->ambil("/incoming-departemen/sumber/{$s}")->json('data'));
        $this->assertSame(['TRD26120001', 'TRD26120002'], DB::table('tr_incoming_departemen')->orderBy('id')->pluck('kode_trans')->all());
    }

    public function test_close_batalkan_sisa_hanya_melepas_yang_belum_diterima(): void
    {
        [$po, $line, $prHeader] = $this->po();
        $this->receive($this->body((string) $this->supplier, $po, $line, '2'))->assertSessionHasNoErrors();
        $this->login($this->maker)->post("/purchase-order/{$po}/close", ['alasan' => 'x', 'penerimaan' => 'batal'])->assertSessionHasNoErrors();
        $this->assertSame('3', PurchaseOrder::lines('departemen', [$prHeader])[0]['sisa']);
        $this->assertSame([], $this->ambil('/incoming-departemen/sumber/'.$this->supplier)->json('data'), 'PO closed tidak bisa diterima lagi');
    }

    public function test_kasbon_non_po_parsial_dan_validasi(): void
    {
        [$k, $line] = $this->kasbon();
        $this->receive($this->body('non-po', $k, $line, '1', ['pic' => '']))->assertSessionHasErrors('pic');
        $this->receive($this->body('non-po', $k, $line, '0'))->assertSessionHasErrors('items');
        $this->receive($this->body('non-po', $k, $line, '1', ['tanggal' => '2026-12-21']))->assertSessionHasErrors('tanggal');
        $this->receive($this->body('non-po', $k, $line + 100, '1'))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('tr_incoming_departemen')->count());
        $this->receive($this->body('non-po', $k, $line, '1'))->assertSessionHasNoErrors();
        $h = DB::table('tr_incoming_departemen')->first();
        $this->assertSame(['kasbon', 'KS-'.substr($h->no_dokumen, 3), 'IT', null], [$h->sumber, $h->no_dokumen, $h->departemen, $h->supplier_nama]);
        $this->assertSame('2', $this->ambil("/incoming-departemen/sumber/non-po/{$k}")->json('data.0.sisa'));
        $this->assertSame(1, DB::table('logs')->where('module', 'Incoming Departemen')->where('action', 'Tambah')->count());
    }

    public function test_upload_unduh_daftar_cetak_dan_xss_sebagai_teks(): void
    {
        [$po, $line] = $this->po();
        $s = (string) $this->supplier;
        $this->receive($this->body($s, $po, $line, '1', ['berkas' => UploadedFile::fake()->createWithContent('x.html', '<script>x</script>')]))->assertSessionHasErrors();
        $this->assertSame(0, DB::table('tr_incoming_departemen')->count());
        $pdf = UploadedFile::fake()->createWithContent('surat jalan.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->receive($this->body($s, $po, $line, '1', ['berkas' => $pdf, 'note' => '<script>alert(1)</script>']))->assertSessionHasNoErrors();
        $kode = DB::table('tr_incoming_departemen')->value('kode_trans');
        $this->login($this->viewer)->get("/incoming-departemen/{$kode}/file")->assertOk()->assertDownload('surat jalan.pdf');
        $list = $this->login($this->viewer)->getJson('/incoming-departemen/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'search' => ['value' => $kode, 'regex' => 'false']]))->assertOk();
        $this->assertSame([1, 'PT <b>Sumber</b>', 'surat jalan.pdf'], [$list->json('recordsFiltered'), $list->json('data.0.supplier'), $list->json('data.0.file_nama')]);
        $html = view('pdf.incoming-departemen', IncomingDepartemenPdf::data(IncomingDepartemen::find($kode)))->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $res = $this->login($this->viewer)->get("/incoming-departemen/{$kode}/print")->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }
}
