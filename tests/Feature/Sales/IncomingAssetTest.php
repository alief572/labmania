<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\IncomingAsset;
use App\Support\IncomingAssetPdf;
use App\Support\PurchaseOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Incoming Asset (RE incoming_asset/asset Sendigs): tanda terima aset dari PO Asset, parsial, status YES/NO.
 * Kasus yang di Sendigs lolos (PO belum disetujui, qty dari browser, NO tidak berpengaruh, tanpa izin) diuji sebagai penolakan atau sisa yang benar.
 */
class IncomingAssetTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $supplier;

    private int $dept;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_21_090000_asset_planning',
            '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_31_090000_incoming_stok', '2027_01_08_090000_purchase_order', '2027_01_11_090000_incoming_asset'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::statement('PRAGMA foreign_keys = OFF');
        $this->docRoot = storage_path('framework/testing-ina-'.getmypid());
        config(['labmania.document_root' => $this->docRoot, 'labmania.legacy_document_root' => null]);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'GA', 'nama' => 'GA', 'aktif' => 1]);
        $this->supplier = DB::table('ms_supplier')->insertGetId(['kode' => 'SUP00001', 'nama' => 'PT Aset', 'aktif' => 'Y']);
        $this->maker = $this->account('ina_maker');
        $this->viewer = $this->account('ina_viewer');
        $this->grant($this->maker, 'incoming_asset', 'lihat', 'tambah');
        $this->grant($this->maker, 'purchase_order', 'lihat', 'tambah', 'ubah');
        $this->grant($this->viewer, 'incoming_asset', 'lihat');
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

    /** PO Asset "Meja" qty 5 harga 1.000. @return array{int,int,int} id PO, id baris PO, id header PR */
    private function po(string $status = 'disetujui'): array
    {
        static $n = 0;
        $n++;
        $h = DB::table('pr_asset_header')->insertGetId(['no_pr' => 'PRA'.$n, 'id_asset_planning' => 1, 'code_plan' => 'AP'.$n, 'id_dept' => $this->dept, 'tgl_pr' => '2026-12-10', 'dokumen_path' => 'x', 'dokumen_nama' => 'x',
            'metode_pembelian' => '1', 'app_by' => 1, 'created_by' => 1, 'created_date' => now()]);
        $d = DB::table('pr_asset_detail')->insertGetId(['id_pr_asset' => $h, 'id_barang' => 'AP'.$n, 'nm_barang' => 'Meja', 'no_coa' => '1304-01-01', 'nm_coa' => 'Peralatan', 'qty' => 5, 'nilai_pr' => 5000, 'tgl_dibutuhkan' => '2027-01-01']);
        $this->login($this->maker);
        $id = PurchaseOrder::store(['jenis' => 'asset', 'id_supplier' => $this->supplier, 'tanggal' => '2026-12-18', 'loi' => 'Lokal', 'mata_uang' => 'IDR', 'items' => [['id_pr_detail' => $d, 'qty' => '5', 'harga' => '1000', 'ppn' => 'N']]])->id;
        DB::table('tr_purchase_order')->where('id', $id)->update(['status' => $status]);

        return [$id, (int) DB::table('tr_purchase_order_detail')->where('id_po', $id)->value('id'), $h];
    }

    private function body(int $po, int $line, string $qty, string $status = 'Y', array $o = []): array
    {
        return $o + ['id_po' => $po, 'tanggal' => '2026-12-20', 'pic' => 'Budi', 'id_dept' => $this->dept, 'cost_center' => 'CC-1', 'note' => 'ok', 'items' => [['id' => $line, 'qty' => $qty, 'diterima' => $status, 'catatan' => 'c', 'pemeriksa' => 'Andi']]];
    }

    private function receive(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/incoming-asset', $body);
    }

    private function sisa(int $po): ?int
    {
        return IncomingAsset::items($po)[0]['sisa'] ?? null;
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('tr_incoming_asset'));
        $this->assertTrue(Schema::hasTable('tr_incoming_asset_detail'));
        $id = DB::table('ms_menu')->where('kode', 'incoming_asset')->value('id');
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $id)->orderBy('aksi')->pluck('aksi')->all());
        (require base_path('database/migrations/2027_01_11_090000_incoming_asset.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'incoming_asset')->count());
    }

    public function test_tanpa_hak_ditolak_dan_view_tidak_bisa_menerima(): void
    {
        [$po, $line] = $this->po();
        $this->receive($this->body($po, $line, '1'))->assertSessionHasNoErrors();
        $kode = DB::table('tr_incoming_asset')->value('kode_trans');
        $nobody = $this->login($this->account('ina_nobody'));
        foreach (['/incoming-asset', '/incoming-asset/data', '/incoming-asset/create', "/incoming-asset/sumber/{$po}", "/incoming-asset/{$kode}", "/incoming-asset/{$kode}/print", "/incoming-asset/{$kode}/file"] as $url) {
            $nobody->get($url)->assertForbidden();
        }
        $nobody->post('/incoming-asset', [])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/incoming-asset')->assertOk();
        $v->get('/incoming-asset/create')->assertForbidden();
        $v->post('/incoming-asset', [])->assertForbidden();
    }

    public function test_hanya_po_asset_disetujui_dan_belum_closed(): void
    {
        [$ok, $line] = $this->po();
        [$menunggu, $l2] = $this->po('menunggu');
        [$closed] = $this->po();
        DB::table('tr_purchase_order')->where('id', $closed)->update(['closed_date' => now()]);
        $this->assertSame([$ok], array_column(IncomingAsset::documents(), 'id'));
        $this->assertStringStartsWith('PO - PO-', IncomingAsset::documents()[0]['label']);
        $this->receive($this->body($menunggu, $l2, '1'))->assertSessionHasErrors('items');
        $this->receive($this->body($menunggu, $line, '1'))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('tr_incoming_asset')->count());
        $item = $this->login($this->maker)->getJson("/incoming-asset/sumber/{$ok}")->assertOk()->json('data.0');
        $this->assertSame([$this->dept, 'GA', 'Meja', 5, 5], [$item['id_dept'], $item['departemen'], $item['nama'], $item['qty'], $item['sisa']]);
    }

    public function test_parsial_status_no_tidak_dihitung_dan_po_bergerak(): void
    {
        [$po, $line, $prHeader] = $this->po();
        $this->receive($this->body($po, $line, '6'))->assertSessionHasErrors('items');
        $this->receive($this->body($po, $line, '1.5'))->assertSessionHasErrors('items');
        $this->receive($this->body($po, $line, '2', 'X'))->assertSessionHasErrors('items');
        $this->receive($this->body($po, $line, '2', 'N'))->assertSessionHasNoErrors();
        $this->assertSame(5, $this->sisa($po), 'NO tidak mengurangi sisa');
        $this->assertNull(PurchaseOrder::editBlock(DB::table('tr_purchase_order')->where('id', $po)->first()), 'baris NO bukan penerimaan');
        $this->assertSame('', PurchaseOrder::rows(PurchaseOrder::listQuery()->get())[0]['no_incoming']);

        $this->receive($this->body($po, $line, '2'))->assertSessionHasNoErrors();
        $this->assertSame(3, $this->sisa($po));
        $row = PurchaseOrder::rows(PurchaseOrder::listQuery()->get())[0];
        $this->assertSame(['Partial', 'TAS26120002', false], [$row['penerimaan'], $row['no_incoming'], $row['dapat_diubah']]);
        $this->assertSame('Barang PO Diterima Sebagian', PurchaseOrder::prStatus('asset', $prHeader)['text']);
        $this->receive($this->body($po, $line, '4'))->assertSessionHasErrors('items');
        $this->receive($this->body($po, $line, '3'))->assertSessionHasNoErrors();
        $this->assertSame('Complete', PurchaseOrder::rows(PurchaseOrder::listQuery()->get())[0]['penerimaan']);
        $this->assertSame([], IncomingAsset::documents());
        $this->assertSame([0, 2, 3], DB::table('tr_incoming_asset')->orderBy('id')->pluck('jumlah')->map(fn ($v) => (int) $v)->all());
    }

    public function test_close_batalkan_sisa_hanya_melepas_yang_belum_diterima(): void
    {
        [$po, $line, $prHeader] = $this->po();
        $this->receive($this->body($po, $line, '2'))->assertSessionHasNoErrors();
        $this->login($this->maker)->post("/purchase-order/{$po}/close", ['alasan' => 'x', 'penerimaan' => 'batal'])->assertSessionHasNoErrors();
        $this->assertSame('3', PurchaseOrder::lines('asset', [$prHeader])[0]['sisa']);
        $this->assertSame([], IncomingAsset::documents());
    }

    public function test_validasi_header(): void
    {
        [$po, $line] = $this->po();
        $this->receive($this->body($po, $line, '1', 'Y', ['pic' => '']))->assertSessionHasErrors('pic');
        $this->receive($this->body($po, $line, '1', 'Y', ['id_dept' => 999]))->assertSessionHasErrors('id_dept');
        $this->receive($this->body($po, $line, '1', 'Y', ['tanggal' => '2026-10-01']))->assertSessionHasErrors('tanggal');
        $this->receive($this->body($po, $line, '0'))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('tr_incoming_asset')->count());
    }

    public function test_upload_unduh_daftar_cetak_dan_xss_sebagai_teks(): void
    {
        [$po, $line] = $this->po();
        $this->receive($this->body($po, $line, '1', 'Y', ['berkas' => UploadedFile::fake()->createWithContent('x.html', '<script>x</script>')]))->assertSessionHasErrors();
        $pdf = UploadedFile::fake()->createWithContent('bast.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->receive($this->body($po, $line, '1', 'Y', ['berkas' => $pdf, 'note' => '<script>alert(1)</script>']))->assertSessionHasNoErrors();
        $kode = DB::table('tr_incoming_asset')->value('kode_trans');
        $this->login($this->viewer)->get("/incoming-asset/{$kode}/file")->assertOk()->assertDownload('bast.pdf');
        $list = $this->login($this->viewer)->getJson('/incoming-asset/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'search' => ['value' => 'GA', 'regex' => 'false']]))->assertOk();
        $this->assertSame([1, 'GA', 'bast.pdf'], [$list->json('recordsFiltered'), $list->json('data.0.departemen'), $list->json('data.0.file_nama')]);
        $data = IncomingAssetPdf::data(IncomingAsset::find($kode));
        $this->assertSame(['Andi', '1 Unit'], [$data['items'][0]['pemeriksa'], $data['items'][0]['qty']]);
        $html = view('pdf.incoming-asset', $data)->render();
        $this->assertStringNotContainsString('<script>', $html);
        $res = $this->login($this->viewer)->get("/incoming-asset/{$kode}/print")->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }
}
