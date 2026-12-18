<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/** Stock Category (accessories_category): aturan bisnis spec, izin per aksi gaya Labmania. */
class StockCategoryTest extends MasterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_10_090000_stock_category_master.php'))->up();
        $this->login($this->admin());
    }

    private function grant($user, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.stock_category')->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    private function category(string $nama = 'ATK', ?string $deleted = null): int
    {
        return DB::table('accessories_category')->insertGetId(['nm_category' => $nama, 'deleted_date' => $deleted]);
    }

    public function test_tambah_mengisi_created_dan_mencatat_log(): void
    {
        $this->post('/master/stock-category', ['nm_category' => ' Alat Tulis ', 'description' => ' Pensil dan pulpen '])->assertSessionHasNoErrors();

        $r = DB::table('accessories_category')->first();
        $this->assertSame(['Alat Tulis', 'Pensil dan pulpen'], [$r->nm_category, $r->description]);
        $this->assertNotNull($r->created_by);
        $this->assertNotNull($r->created_date);
        $this->assertNull($r->deleted_date);
        $log = json_decode(DB::table('logs')->where('ref_table', 'accessories_category')->value('data'), true);
        $this->assertSame('Alat Tulis', $log['nm_category']);
    }

    public function test_deskripsi_kosong_disimpan_null(): void
    {
        $this->post('/master/stock-category', ['nm_category' => 'Kebersihan', 'description' => '  '])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('accessories_category')->value('description'));
    }

    public function test_validasi_nama_wajib_dan_batas_100(): void
    {
        $this->post('/master/stock-category', ['nm_category' => ''])->assertSessionHasErrors('nm_category');
        $this->post('/master/stock-category', ['nm_category' => str_repeat('a', 101)])->assertSessionHasErrors('nm_category');
        $this->assertSame(0, DB::table('accessories_category')->count());
    }

    public function test_nama_unik_di_antara_kategori_aktif_tanpa_beda_huruf(): void
    {
        $this->post('/master/stock-category', ['nm_category' => 'ATK'])->assertSessionHasNoErrors();
        $this->post('/master/stock-category', ['nm_category' => 'atk'])->assertSessionHasErrors('nm_category');
        $this->category('Lama', '2026-01-01 00:00:00');
        $this->post('/master/stock-category', ['nm_category' => 'Lama'])->assertSessionHasNoErrors();
    }

    public function test_ubah_mengisi_updated_tanpa_mengubah_created(): void
    {
        $id = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK', 'created_by' => 7, 'created_date' => '2026-01-01 00:00:00']);
        $this->put("/master/stock-category/$id", ['nm_category' => 'ATK Kantor', 'description' => 'baru'])->assertSessionHasNoErrors();

        $r = DB::table('accessories_category')->find($id);
        $this->assertSame(['ATK Kantor', 'baru', 7, '2026-01-01 00:00:00'], [$r->nm_category, $r->description, $r->created_by, $r->created_date]);
        $this->assertNotNull($r->updated_by);
        $this->assertNotNull($r->updated_date);
        $this->put("/master/stock-category/$id", ['nm_category' => 'ATK Kantor'])->assertSessionHasNoErrors();
    }

    public function test_ubah_dan_hapus_id_tidak_ada_atau_sudah_terhapus_404(): void
    {
        $gone = $this->category('Hilang', '2026-01-01 00:00:00');
        $this->put('/master/stock-category/9999', ['nm_category' => 'x'])->assertNotFound();
        $this->put("/master/stock-category/$gone", ['nm_category' => 'x'])->assertNotFound();
        $this->delete('/master/stock-category/9999')->assertNotFound();
        $this->delete("/master/stock-category/$gone")->assertNotFound();
    }

    public function test_hapus_adalah_soft_delete_dan_hilang_dari_daftar(): void
    {
        $id = $this->category();
        $this->delete("/master/stock-category/$id")->assertSessionHasNoErrors();

        $r = DB::table('accessories_category')->find($id);
        $this->assertNotNull($r->deleted_by);
        $this->assertNotNull($r->deleted_date);
        $this->get('/master/stock-category/data')->assertOk()->assertJsonPath('recordsTotal', 0);
    }

    public function test_hapus_ditolak_bila_masih_dipakai_barang_aktif(): void
    {
        $id = $this->category();
        DB::table('accessories')->insert(['id_category' => $id, 'stock_name' => 'Pulpen']);
        $this->delete("/master/stock-category/$id")->assertSessionHasErrors('id');
        $this->assertNull(DB::table('accessories_category')->find($id)->deleted_date);

        DB::table('accessories')->update(['deleted_date' => '2026-01-01 00:00:00']);
        $this->delete("/master/stock-category/$id")->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('accessories_category')->find($id)->deleted_date);
    }

    public function test_daftar_hanya_kategori_aktif_dan_bisa_dicari(): void
    {
        $this->category('ATK');
        $this->category('Kebersihan');
        $this->category('Terhapus', '2026-01-01 00:00:00');

        $this->get('/master/stock-category/data')->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->get('/master/stock-category/data?q=bersih')->assertOk()->assertJsonPath('recordsFiltered', 1);
    }

    public function test_izin_dijaga_per_aksi_dan_pemegang_add_tidak_bisa_mengubah(): void
    {
        $user = $this->account('petugas');
        $this->grant($user, 'lihat', 'tambah');
        $id = $this->category();
        $this->login($user);

        $this->get('/master/stock-category')->assertOk();
        $this->post('/master/stock-category', ['nm_category' => 'Baru'])->assertSessionHasNoErrors();
        $this->put("/master/stock-category/$id", ['nm_category' => 'Ubah'])->assertForbidden();
        $this->post('/master/stock-category', ['id' => $id, 'nm_category' => 'Ubah'])->assertSessionHasNoErrors();
        $this->assertSame('ATK', DB::table('accessories_category')->find($id)->nm_category);
        $this->delete("/master/stock-category/$id")->assertForbidden();
    }

    public function test_tanpa_hak_lihat_ditolak_dan_halaman_memuat_komponen(): void
    {
        $user = $this->account('tamu');
        $this->login($user);
        $this->get('/master/stock-category')->assertForbidden();

        $this->grant($user, 'lihat', 'ubah');
        $this->get('/master/stock-category')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Master/StockCategory')->where('label', 'Stock Category')
            ->where('can.add', false)->where('can.manage', true)->where('can.delete', false));
    }
}
