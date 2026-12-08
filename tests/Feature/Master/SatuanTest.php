<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/** Master Unit dan Unit Packing (spec unit): aturan bisnis spec, izin per aksi gaya Labmania. */
class SatuanTest extends MasterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['master_data.unit' => 91, 'master_data.unit_packing' => 92] as $code => $id) {
            DB::table('ms_menu')->insert(['id' => $id, 'kode' => $code, 'judul' => $code, 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => $id, 'aktif' => 1, 'sistem' => 0]);
            foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
                DB::table('ms_menu_aksi')->insert(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    private function grant($user, string $menu, string ...$actions): void
    {
        $id = ['master_data.unit' => 91, 'master_data.unit_packing' => 92][$menu];
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    private function row(string $code, string $nama, string $category = 'unit', string $deleted = 'N'): int
    {
        return DB::table('ms_satuan')->insertGetId(['category' => $category, 'code' => $code, 'nama' => $nama, 'deleted' => $deleted]);
    }

    public function test_tambah_simpan_huruf_kecil_kategori_benar_dan_log(): void
    {
        $this->login($this->admin());
        $this->post('/master/unit', ['code' => ' PCS ', 'nama' => 'Pieces'])->assertSessionHasNoErrors();
        $this->post('/master/unit-packing', ['code' => 'BOX', 'nama' => 'Box'])->assertSessionHasNoErrors();

        $unit = DB::table('ms_satuan')->where('code', 'pcs')->first();
        $this->assertSame(['unit', 'pieces', 'N'], [$unit->category, $unit->nama, $unit->deleted]);
        $this->assertNotNull($unit->created_by);
        $this->assertNotNull($unit->created_date);
        $this->assertSame('packing', DB::table('ms_satuan')->where('code', 'box')->value('category'));
        $log = json_decode(DB::table('logs')->where('ref_no', 'pcs')->value('data'), true);
        $this->assertSame('pieces', $log['nama']);
    }

    public function test_kode_unik_per_kategori_dan_kode_terhapus_boleh_dipakai_lagi(): void
    {
        $this->login($this->admin());
        $this->post('/master/unit', ['code' => 'pcs', 'nama' => 'Pieces'])->assertSessionHasNoErrors();
        $this->post('/master/unit', ['code' => 'PCS', 'nama' => 'Lain'])->assertSessionHasErrors('code');
        $this->post('/master/unit-packing', ['code' => 'pcs', 'nama' => 'Pieces'])->assertSessionHasNoErrors();
        $this->row('kg', 'Kilogram', 'unit', 'Y');
        $this->post('/master/unit', ['code' => 'kg', 'nama' => 'Kilogram'])->assertSessionHasNoErrors();
    }

    public function test_validasi_wajib_dan_batas_20_karakter(): void
    {
        $this->login($this->admin());
        $this->post('/master/unit', ['code' => '', 'nama' => ''])->assertSessionHasErrors(['code', 'nama']);
        $this->post('/master/unit', ['code' => str_repeat('a', 21), 'nama' => 'ok'])->assertSessionHasErrors('code');
        $this->post('/master/unit', ['code' => 'ok', 'nama' => str_repeat('b', 21)])->assertSessionHasErrors('nama');
        $this->post('/master/unit', ['code' => 'ok', 'nama' => 'Satuan é'])->assertSessionHasErrors('nama');
        $this->assertSame(0, DB::table('ms_satuan')->count());
    }

    public function test_edit_mengisi_updated_tanpa_mengubah_created_dan_kategori(): void
    {
        $this->login($this->admin());
        $id = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'pieces', 'deleted' => 'N', 'created_by' => '7', 'created_date' => '2026-01-01 00:00:00']);
        $this->put("/master/unit/$id", ['code' => 'PC', 'nama' => 'Piece'])->assertSessionHasNoErrors();

        $r = DB::table('ms_satuan')->find($id);
        $this->assertSame(['pc', 'piece', 'unit', '7', '2026-01-01 00:00:00'], [$r->code, $r->nama, $r->category, $r->created_by, $r->created_date]);
        $this->assertNotNull($r->updated_by);
        $this->assertNotNull($r->updated_date);
        $this->put("/master/unit/$id", ['code' => 'pc', 'nama' => 'Piece'])->assertSessionHasNoErrors();
    }

    public function test_hapus_adalah_soft_delete_dan_hilang_dari_daftar(): void
    {
        $this->login($this->admin());
        $id = $this->row('pcs', 'pieces');
        $this->delete("/master/unit/$id")->assertSessionHasNoErrors();

        $r = DB::table('ms_satuan')->find($id);
        $this->assertSame('Y', $r->deleted);
        $this->assertNotNull($r->deleted_by);
        $this->assertNotNull($r->deleted_date);
        $this->get('/master/unit/data')->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->delete("/master/unit/$id")->assertNotFound();
    }

    public function test_baris_kategori_lain_tidak_tampil_dan_tidak_bisa_disentuh(): void
    {
        $this->login($this->admin());
        $unit = $this->row('pcs', 'pieces');
        $packing = $this->row('box', 'box', 'packing');
        $rate = $this->row('event', 'event', 'rate_fixed');

        $this->get('/master/unit/data')->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->get('/master/unit-packing/data')->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->put("/master/unit/$rate", ['code' => 'x', 'nama' => 'x'])->assertNotFound();
        $this->delete("/master/unit/$rate")->assertNotFound();
        $this->put("/master/unit/$packing", ['code' => 'x', 'nama' => 'x'])->assertNotFound();
        $this->delete("/master/unit-packing/$unit")->assertNotFound();
        $this->assertSame(['event', 'rate_fixed', 'N'], [DB::table('ms_satuan')->find($rate)->code, DB::table('ms_satuan')->find($rate)->category, DB::table('ms_satuan')->find($rate)->deleted]);
    }

    public function test_izin_dijaga_di_endpoint_per_aksi(): void
    {
        $viewer = $this->account('viewer');
        $this->grant($viewer, 'master_data.unit', 'lihat');
        $id = $this->row('pcs', 'pieces');
        $this->login($viewer);

        $this->get('/master/unit')->assertOk();
        $this->post('/master/unit', ['code' => 'kg', 'nama' => 'Kilogram'])->assertForbidden();
        $this->put("/master/unit/$id", ['code' => 'kg', 'nama' => 'Kilogram'])->assertForbidden();
        $this->delete("/master/unit/$id")->assertForbidden();
        $this->get('/master/unit-packing')->assertForbidden();
        $this->assertSame('N', DB::table('ms_satuan')->find($id)->deleted);
    }

    public function test_halaman_inertia_memuat_komponen_dan_hak(): void
    {
        $user = $this->account('petugas');
        $this->grant($user, 'master_data.unit_packing', 'lihat', 'tambah');
        $this->login($user);

        $this->get('/master/unit-packing')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Master/Satuan')->where('jenis', 'unit-packing')->where('label', 'Master Unit Packing')
            ->where('can.add', true)->where('can.manage', false)->where('can.delete', false));
        $this->get('/master/tidak-ada')->assertNotFound();
    }
}
