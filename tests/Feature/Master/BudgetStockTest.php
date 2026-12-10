<?php

namespace Tests\Feature\Master;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Budget Stock (RE budget_rutin) dan Master Gudang: izin per aksi, ganti-semua-detail, harga dari master, kode budget per gudang. */
class BudgetStockTest extends MasterTestCase
{
    private int $wh;

    private int $a;

    private int $b;

    private int $c;

    private User $root;

    private User $viewer;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 18)->startOfDay());
        (require base_path('database/migrations/2026_12_10_090000_stock_category_master.php'))->up();
        (require base_path('database/migrations/2026_12_18_090000_budget_stock.php'))->up();
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $atk = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $cln = DB::table('accessories_category')->insertGetId(['nm_category' => 'Kebersihan']);
        $this->a = DB::table('accessories')->insertGetId(['id_category' => $atk, 'id_stock' => 'ATK-1', 'stock_name' => 'Kertas A4', 'id_unit' => $unit, 'status' => '1', 'price_ref_use' => 50000]);
        $this->b = DB::table('accessories')->insertGetId(['id_category' => $atk, 'id_stock' => 'ATK-2', 'stock_name' => 'Pulpen', 'id_unit' => $unit, 'status' => '1', 'price_ref_use' => 3500.5]);
        $this->c = DB::table('accessories')->insertGetId(['id_category' => $cln, 'id_stock' => 'CLN-1', 'stock_name' => 'Sabun', 'id_unit' => null, 'status' => '1', 'price_ref_use' => null]);
        $this->wh = DB::table('warehouse')->insertGetId(['kd_gudang' => 'GD-1', 'nm_gudang' => 'Sentral Sistem', 'jenis' => 'stok', 'status' => 'Y']);
        $this->root = $this->admin();
        $this->viewer = $this->account('viewer');
        $this->editor = $this->account('editor');
        $this->grant($this->viewer, 'budget_stock', 'lihat');
        $this->grant($this->editor, 'budget_stock', 'lihat', 'ubah');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function save(User $by, array $items, ?int $wh = null)
    {
        return $this->login($by)->put('/budget-stock/'.($wh ?? $this->wh), ['items' => $items]);
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        foreach (['warehouse', 'budget_rutin_header', 'budget_rutin_detail'] as $t) {
            $this->assertTrue(\Schema::hasTable($t));
        }
        $this->assertSame(['lihat', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'budget_stock')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertNotNull(DB::table('ms_menu')->where('kode', 'master_data.warehouse')->first());
        (require base_path('database/migrations/2026_12_18_110000_budget_submenu.php'))->up();
        $this->assertSame([5, 10], array_map('intval', array_values((array) DB::table('ms_menu')->where('kode', 'budget_stock')->first(['kelompok', 'urutan']))));
        $this->assertSame(3, DB::table('ms_user_akses')->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $nobody = $this->account('nobody');
        foreach (['/budget-stock', "/budget-stock/{$this->wh}/edit", "/budget-stock/{$this->wh}/excel", '/budget-stock/kompilasi'] as $url) {
            $this->login($nobody)->get($url)->assertForbidden();
        }
        $this->save($nobody, [$this->a => '5'])->assertForbidden();
        $this->save($this->viewer, [$this->a => '5'])->assertForbidden();
        $this->login($this->viewer)->get("/budget-stock/{$this->wh}/edit")->assertForbidden();
        $this->assertSame(0, DB::table('budget_rutin_header')->count());
    }

    public function test_daftar_hanya_gudang_stok_aktif_belum_dihapus(): void
    {
        DB::table('warehouse')->insert([['nm_gudang' => 'Nonaktif', 'jenis' => 'stok', 'status' => 'N', 'deleted_date' => null], ['nm_gudang' => 'Lainnya', 'jenis' => 'lainnya', 'status' => 'Y', 'deleted_date' => null],
            ['nm_gudang' => 'Dihapus', 'jenis' => 'stok', 'status' => 'Y', 'deleted_date' => '2026-01-01 00:00:00']]);
        $rows = $this->login($this->viewer)->getJson('/budget-stock/data?draw=1&start=0&length=25')->assertOk()->json('data');
        $this->assertSame(['Sentral Sistem'], array_column($rows, 'nm_gudang'));
    }

    public function test_form_menampilkan_semua_barang_per_kategori_dengan_harga_master(): void
    {
        $this->login($this->editor)->get("/budget-stock/{$this->wh}/edit")->assertOk()->assertInertia(function ($page) {
            $page->component('BudgetStock/Form')->where('categories.0.nama', 'ATK')->where('categories.0.items.0.nama', 'Kertas A4')->where('categories.0.items.0.harga', '50000.00')
                ->where('categories.1.items.0.satuan', 'PCS')->where('categories.1.items.0.harga', '0.00')->where('grand', '0.00');
        });
    }

    public function test_simpan_membuat_header_mengganti_detail_dan_membaca_harga_dari_master(): void
    {
        $this->login($this->editor)->put("/budget-stock/{$this->wh}", ['items' => [$this->a => '10', $this->b => '3', $this->c => '0'], 'price_reference' => [$this->a => '999']])->assertRedirect('/budget-stock')->assertSessionHasNoErrors();
        $h = DB::table('budget_rutin_header')->first();
        $this->assertSame(['BUD2612001', $this->wh, 1], [$h->code_budget, (int) $h->id_warehouse, (int) $h->rev]);
        $rows = DB::table('budget_rutin_detail')->orderBy('id_barang')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals([10, 50000, 500000, 'PCS'], [$rows[0]->kebutuhan_month, $rows[0]->price_reference, $rows[0]->total_price, $rows[0]->satuan]);
        $this->assertEquals(10501.5, $rows[1]->total_price);
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'BUD2612001')->first());

        $this->save($this->editor, [$this->b => '1'])->assertSessionHasNoErrors();
        $this->assertSame([$this->b], DB::table('budget_rutin_detail')->pluck('id_barang')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, (int) DB::table('budget_rutin_header')->value('rev'));
        $this->assertSame(1, DB::table('budget_rutin_header')->count());
    }

    public function test_simpan_tanpa_item_mengosongkan_detail(): void
    {
        $this->save($this->editor, [$this->a => '4'])->assertSessionHasNoErrors();
        $this->login($this->editor)->put("/budget-stock/{$this->wh}", [])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('budget_rutin_detail')->count());
        $this->assertSame(2, (int) DB::table('budget_rutin_header')->value('rev'));
    }

    public function test_validasi_kebutuhan_dan_barang(): void
    {
        foreach (['abc', '-1', '1.234', '99999999'] as $bad) {
            $this->save($this->editor, [$this->a => $bad])->assertSessionHasErrors('items');
        }
        $this->save($this->editor, [99999 => '5'])->assertSessionHasErrors('items');
        DB::table('accessories')->where('id', $this->c)->update(['deleted_date' => now()]);
        $this->save($this->editor, [$this->c => '5'])->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('budget_rutin_header')->count());
        $this->login($this->editor)->put('/budget-stock/9999', ['items' => []])->assertNotFound();
    }

    public function test_kode_budget_per_gudang_berurutan(): void
    {
        $other = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Gudang Dua', 'jenis' => 'stok', 'status' => 'Y']);
        $this->save($this->editor, [$this->a => '1'])->assertSessionHasNoErrors();
        $this->save($this->editor, [$this->a => '2'], $other)->assertSessionHasNoErrors();
        $this->assertSame(['BUD2612001', 'BUD2612002'], DB::table('budget_rutin_header')->orderBy('code_budget')->pluck('code_budget')->all());
    }

    public function test_kompilasi_dan_excel(): void
    {
        $other = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Gudang Dua', 'jenis' => 'stok', 'status' => 'Y']);
        $this->save($this->editor, [$this->a => '10', $this->b => '2'])->assertSessionHasNoErrors();
        $this->save($this->editor, [$this->a => '5'], $other)->assertSessionHasNoErrors();
        $this->login($this->viewer)->get('/budget-stock/kompilasi')->assertOk()->assertInertia(function ($page) {
            $page->component('BudgetStock/Kompilasi')->where('columns.0.nama', 'GUDANG DUA')->where('columns.1.nama', 'SENTRAL SISTEM')
                ->where('rows.0.nama', 'Kertas A4')->where('rows.0.cells', ['5', '10'])->where('rows.0.total', '15')->where('rows.1.cells', ['-', '2']);
        });
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi zip tidak aktif; ekspor XLSX tidak dapat diuji.');
        }
        $r = $this->login($this->viewer)->get("/budget-stock/{$this->wh}/excel")->assertOk();
        $this->assertStringContainsString('Budget_Stock_Sentral_Sistem_20261218.xlsx', (string) $r->headers->get('content-disposition'));
    }

    public function test_master_gudang_crud_unik_dan_hapus_ditolak_bila_punya_budget(): void
    {
        $mgr = $this->account('whmgr');
        $this->grant($mgr, 'master_data.warehouse', 'lihat', 'tambah', 'ubah', 'hapus');
        $this->login($mgr)->post('/master/warehouse', ['kd_gudang' => 'GD-2', 'nm_gudang' => ' Gudang Dua ', 'jenis' => 'stok', 'status' => 'Y'])->assertSessionHasNoErrors();
        $this->assertSame('Gudang Dua', DB::table('warehouse')->where('kd_gudang', 'GD-2')->value('nm_gudang'));
        $this->login($mgr)->post('/master/warehouse', ['nm_gudang' => 'gudang dua', 'jenis' => 'stok', 'status' => 'Y'])->assertSessionHasErrors('nm_gudang');
        $this->login($mgr)->post('/master/warehouse', ['kd_gudang' => 'gd-1', 'nm_gudang' => 'Baru', 'jenis' => 'stok', 'status' => 'Y'])->assertSessionHasErrors('kd_gudang');
        $this->login($mgr)->post('/master/warehouse', ['nm_gudang' => 'X', 'jenis' => 'aneh', 'status' => 'Y'])->assertSessionHasErrors('jenis');
        $this->save($this->editor, [$this->a => '1'])->assertSessionHasNoErrors();
        $this->login($mgr)->delete("/master/warehouse/{$this->wh}")->assertSessionHasErrors('id');
        $id = (int) DB::table('warehouse')->where('kd_gudang', 'GD-2')->value('id');
        $this->login($mgr)->delete("/master/warehouse/{$id}")->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('warehouse')->where('id', $id)->value('deleted_date'));
        $this->login($this->viewer)->post('/master/warehouse', ['nm_gudang' => 'Z', 'jenis' => 'stok', 'status' => 'Y'])->assertForbidden();
    }
}
