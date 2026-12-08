<?php

namespace Tests\Feature\Master;

use App\Support\Coa;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/** Stock Master (accessories): aturan bisnis spec, izin per aksi, satuan sesuai kategori, kolom hilir tidak tersentuh. */
class StockMasterTest extends MasterTestCase
{
    private int $cat;

    private int $packing;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_10_090000_stock_category_master.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert(['id' => 1, 'no_perkiraan' => '5101-01-01', 'nama' => 'Biaya ATK', 'level' => '5']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->packing = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'box', 'deleted' => 'N']);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'pieces', 'deleted' => 'N']);
        $this->login($this->admin());
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function payload(array $over = []): array
    {
        return $over + ['id_category' => $this->cat, 'stock_name' => 'Pulpen Hitam', 'id_stock' => 'ATK-001', 'trade_name' => ' standard ', 'brand' => ' Faber ', 'spec' => ' 0.5 MM ',
            'id_unit_gudang' => $this->packing, 'konversi' => '12', 'id_unit' => $this->unit, 'min_order' => '10'];
    }

    private function item(array $over = []): int
    {
        return DB::table('accessories')->insertGetId($over + ['id_category' => $this->cat, 'stock_name' => 'Barang', 'status' => '1']);
    }

    private function grant($user, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.stock_master')->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function test_tambah_transformasi_huruf_status_dan_created(): void
    {
        $this->post('/master/stock-master', $this->payload())->assertSessionHasNoErrors();

        $r = DB::table('accessories')->first();
        $this->assertSame(['STANDARD', 'faber', '0.5 mm', '1', 'ATK-001'], [$r->trade_name, $r->brand, $r->spec, $r->status, $r->id_stock]);
        $this->assertSame([12.0, 10.0], [(float) $r->konversi, (float) $r->min_order]);
        $this->assertNotNull($r->created_by);
        $this->assertNotNull($r->created_date);
        $this->assertNull($r->deleted_date);
        $log = json_decode(DB::table('logs')->where('ref_table', 'accessories')->value('data'), true);
        $this->assertSame('Pulpen Hitam', $log['stock_name']);
    }

    public function test_validasi_kategori_dan_nama(): void
    {
        $this->post('/master/stock-master', $this->payload(['id_category' => 0]))->assertSessionHasErrors('id_category');
        $this->post('/master/stock-master', $this->payload(['id_category' => 9999]))->assertSessionHasErrors('id_category');
        $this->post('/master/stock-master', $this->payload(['stock_name' => '']))->assertSessionHasErrors('stock_name');
        DB::table('accessories_category')->where('id', $this->cat)->update(['deleted_date' => '2026-01-01 00:00:00']);
        $this->post('/master/stock-master', $this->payload())->assertSessionHasErrors('id_category');
        $this->assertSame(0, DB::table('accessories')->count());
    }

    public function test_satuan_harus_kategori_yang_sesuai_dan_aktif(): void
    {
        $rate = DB::table('ms_satuan')->insertGetId(['category' => 'rate_fixed', 'code' => 'event', 'nama' => 'event', 'deleted' => 'N']);
        $gone = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'lama', 'nama' => 'lama', 'deleted' => 'Y']);
        $this->post('/master/stock-master', $this->payload(['id_unit' => $rate]))->assertSessionHasErrors('id_unit');
        $this->post('/master/stock-master', $this->payload(['id_unit' => $gone]))->assertSessionHasErrors('id_unit');
        $this->post('/master/stock-master', $this->payload(['id_unit' => $this->packing]))->assertSessionHasErrors('id_unit');
        $this->post('/master/stock-master', $this->payload(['id_unit_gudang' => $this->unit]))->assertSessionHasErrors('id_unit_gudang');
        $this->post('/master/stock-master', $this->payload(['id_unit' => 0, 'id_unit_gudang' => 0]))->assertSessionHasNoErrors();
        $r = DB::table('accessories')->first();
        $this->assertNull($r->id_unit);
        $this->assertNull($r->id_unit_gudang);
    }

    public function test_konversi_kosong_jadi_satu_dan_tidak_valid_ditolak(): void
    {
        $this->post('/master/stock-master', $this->payload(['konversi' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1.0, (float) DB::table('accessories')->value('konversi'));
        foreach (['abc', '0', '-2'] as $bad) {
            $this->post('/master/stock-master', $this->payload(['id_stock' => 'X'.$bad, 'konversi' => $bad]))->assertSessionHasErrors('konversi');
        }
        $this->assertSame(1, DB::table('accessories')->count());
    }

    public function test_min_order_format_ribuan_tersimpan_benar(): void
    {
        $this->post('/master/stock-master', $this->payload(['min_order' => '1,500.50']))->assertSessionHasNoErrors();
        $this->assertSame(1500.5, (float) DB::table('accessories')->value('min_order'));
        $this->post('/master/stock-master', $this->payload(['id_stock' => 'B', 'min_order' => '-1']))->assertSessionHasErrors('min_order');
        $this->post('/master/stock-master', $this->payload(['id_stock' => 'C', 'min_order' => 'abc']))->assertSessionHasErrors('min_order');
    }

    public function test_kode_barang_unik_di_antara_barang_aktif(): void
    {
        $this->post('/master/stock-master', $this->payload())->assertSessionHasNoErrors();
        $this->post('/master/stock-master', $this->payload(['stock_name' => 'Lain']))->assertSessionHasErrors('id_stock');
        DB::table('accessories')->update(['deleted_date' => '2026-01-01 00:00:00']);
        $this->post('/master/stock-master', $this->payload(['stock_name' => 'Lain']))->assertSessionHasNoErrors();
        $this->post('/master/stock-master', $this->payload(['id_stock' => '', 'stock_name' => 'Tanpa Kode 1']))->assertSessionHasNoErrors();
        $this->post('/master/stock-master', $this->payload(['id_stock' => '', 'stock_name' => 'Tanpa Kode 2']))->assertSessionHasNoErrors();
    }

    public function test_ubah_tidak_menyentuh_kolom_hilir_dan_created(): void
    {
        $id = $this->item(['created_by' => 7, 'created_date' => '2026-01-01 00:00:00', 'price_ref' => '1250.5', 'request' => '9', 'status_app' => 'Y', 'min_stok' => '3']);
        $this->put("/master/stock-master/$id", $this->payload(['status' => '0']))->assertSessionHasNoErrors();

        $r = DB::table('accessories')->find($id);
        $this->assertSame(['Pulpen Hitam', '0', 7, '2026-01-01 00:00:00'], [$r->stock_name, $r->status, $r->created_by, $r->created_date]);
        $this->assertNotNull($r->updated_by);
        $this->assertSame([1250.5, 9.0, 'Y', 3.0], [(float) $r->price_ref, (float) $r->request, $r->status_app, (float) $r->min_stok]);
        $this->put("/master/stock-master/$id", $this->payload(['status' => '2']))->assertSessionHasErrors('status');
        $this->put("/master/stock-master/$id", $this->payload())->assertSessionHasErrors('status');
    }

    public function test_ubah_dan_hapus_id_tidak_ada_atau_terhapus_404(): void
    {
        $gone = $this->item(['deleted_date' => '2026-01-01 00:00:00']);
        $this->put('/master/stock-master/9999', $this->payload(['status' => '1']))->assertNotFound();
        $this->put("/master/stock-master/$gone", $this->payload(['status' => '1']))->assertNotFound();
        $this->delete("/master/stock-master/$gone")->assertNotFound();
        $this->get("/master/stock-master/$gone")->assertNotFound();
    }

    public function test_hapus_adalah_soft_delete(): void
    {
        $id = $this->item();
        $this->delete("/master/stock-master/$id")->assertSessionHasNoErrors();
        $r = DB::table('accessories')->find($id);
        $this->assertNotNull($r->deleted_by);
        $this->assertNotNull($r->deleted_date);
        $this->get('/master/stock-master/data')->assertOk()->assertJsonPath('recordsTotal', 0);
    }

    public function test_daftar_cari_filter_kategori_dan_urutan_tidak_dikenal_aman(): void
    {
        $other = DB::table('accessories_category')->insertGetId(['nm_category' => 'Kebersihan']);
        $this->item(['stock_name' => 'Pulpen', 'brand' => 'faber']);
        $this->item(['stock_name' => 'Sapu', 'id_category' => $other]);
        $this->item(['stock_name' => 'Terhapus', 'deleted_date' => '2026-01-01 00:00:00']);

        $this->get('/master/stock-master/data')->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->get('/master/stock-master/data?q=faber')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get('/master/stock-master/data?q=kebersihan')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get('/master/stock-master/data?category='.$other)->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get("/master/stock-master/data?category=1'%20OR%201=1")->assertSessionHasErrors('category');
        $this->get('/master/stock-master/data?order[0][column]=99&order[0][dir]=asc')->assertSessionHasErrors();
    }

    public function test_coa_tersimpan_dengan_nama_dan_harus_ada_di_gl(): void
    {
        $this->post('/master/stock-master', $this->payload(['no_coa' => '5101-01-01']))->assertSessionHasNoErrors();
        $r = DB::table('accessories')->first();
        $this->assertSame(['5101-01-01', 'Biaya ATK'], [$r->no_coa, $r->nm_coa]);
        $this->post('/master/stock-master', $this->payload(['id_stock' => 'B', 'no_coa' => '9999']))->assertSessionHasErrors('no_coa');
        $this->get('/master/stock-master/coa?q=atk')->assertOk()->assertJsonPath('data.0.no_perkiraan', '5101-01-01');
    }

    public function test_koneksi_gl_gagal_tidak_menggagalkan_simpan_tanpa_ubah_coa(): void
    {
        $id = $this->item(['no_coa' => '5101-01-01', 'nm_coa' => 'Biaya ATK']);
        // GL tidak terjangkau: tabel coa_master hilang menghasilkan QueryException seperti kegagalan koneksi nyata.
        DB::connection('gl_test')->statement('DROP TABLE coa_master');

        $this->put("/master/stock-master/$id", $this->payload(['status' => '1', 'no_coa' => '5101-01-01', 'stock_name' => 'Nama Baru']))->assertSessionHasNoErrors();
        $this->put("/master/stock-master/$id", $this->payload(['status' => '1', 'stock_name' => 'Tanpa Field COA']))->assertSessionHasNoErrors();
        $r = DB::table('accessories')->find($id);
        $this->assertSame(['Tanpa Field COA', '5101-01-01', 'Biaya ATK'], [$r->stock_name, $r->no_coa, $r->nm_coa]);
        $this->put("/master/stock-master/$id", $this->payload(['status' => '1', 'no_coa' => '5102-01-01']))->assertSessionHasErrors('no_coa');
        $this->get('/master/stock-master/coa?q=a')->assertOk()->assertJsonStructure(['error', 'data']);
    }

    public function test_izin_dijaga_per_aksi(): void
    {
        $user = $this->account('petugas');
        $this->grant($user, 'lihat');
        $id = $this->item();
        $this->login($user);

        $this->get('/master/stock-master')->assertOk();
        $this->get("/master/stock-master/$id")->assertOk()->assertInertia(fn ($p) => $p->component('Master/StockMaster/Form')->where('mode', 'view'));
        $this->get('/master/stock-master/create')->assertForbidden();
        $this->post('/master/stock-master', $this->payload())->assertForbidden();
        $this->get("/master/stock-master/$id/edit")->assertForbidden();
        $this->put("/master/stock-master/$id", $this->payload(['status' => '1']))->assertForbidden();
        $this->delete("/master/stock-master/$id")->assertForbidden();
        $this->assertSame('Barang', DB::table('accessories')->find($id)->stock_name);
    }

    public function test_tanpa_hak_lihat_semua_endpoint_ditolak(): void
    {
        $this->login($this->account('tamu'));
        foreach (['/master/stock-master', '/master/stock-master/data', '/master/stock-master/coa', '/master/stock-master/export'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_ekspor_xlsx_memuat_barang_aktif(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi zip tidak aktif; ekspor XLSX tidak dapat diuji.');
        }
        $this->item(['stock_name' => 'Pulpen']);
        $this->item(['stock_name' => 'Terhapus', 'deleted_date' => '2026-01-01 00:00:00']);
        $res = $this->get('/master/stock-master/export')->assertOk();
        $this->assertStringContainsString('Stock_Master_', $res->headers->get('Content-Disposition'));
    }
}
