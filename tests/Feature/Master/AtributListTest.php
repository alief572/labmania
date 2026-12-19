<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/** Daftar atribut produk: kolom Dibuat / Diubah (LOG-FR-02) dan pratinjau kode berikutnya di modal Tambah. */
class AtributListTest extends MasterTestCase
{
    public function test_daftar_menyertakan_pembuat_dan_pengubah(): void
    {
        $admin = $this->admin();
        $editor = $this->account('editor', ['nm_lengkap' => 'Siti Editor']);
        DB::table('ms_jenis_produk')->insert([
            ['kode' => 'JP-001', 'nama' => 'Pelatihan', 'aktif' => 1, 'created_by' => $admin->id_user, 'created_date' => '2026-11-05 13:11:38', 'updated_by' => $editor->id_user, 'updated_date' => '2026-11-15 09:19:59'],
            ['kode' => 'JP-002', 'nama' => 'Sertifikasi', 'aktif' => 1, 'created_by' => $admin->id_user, 'created_date' => '2026-11-05 13:11:49', 'updated_by' => null, 'updated_date' => null],
            ['kode' => 'JP-003', 'nama' => 'Warisan', 'aktif' => 1, 'created_by' => null, 'created_date' => null, 'updated_by' => null, 'updated_date' => null],
        ]);

        $rows = $this->login($admin)->getJson('/master/jenis-produk/data')->assertOk()->json('data');

        $this->assertCount(3, $rows);
        $this->assertSame('root', $rows[0]['created_name']);
        $this->assertSame('Siti Editor', $rows[0]['updated_name']);
        $this->assertSame('2026-11-15 09:19:59', $rows[0]['updated_date']);
        $this->assertNull($rows[1]['updated_date']);
        $this->assertNull($rows[1]['updated_name']);
        $this->assertNull($rows[2]['created_date']);
    }

    public function test_daftar_bisa_diurutkan_menurut_dibuat_diubah(): void
    {
        $admin = $this->admin();
        DB::table('ms_jenis_produk')->insert([
            ['kode' => 'JP-001', 'nama' => 'Lama', 'aktif' => 1, 'created_by' => $admin->id_user, 'created_date' => '2026-01-01 08:00:00'],
            ['kode' => 'JP-002', 'nama' => 'Baru', 'aktif' => 1, 'created_by' => $admin->id_user, 'created_date' => '2026-06-01 08:00:00'],
        ]);

        $names = $this->login($admin)->getJson('/master/jenis-produk/data?order[0][column]=4&order[0][dir]=desc')->assertOk()->json('data.*.nama');

        $this->assertSame(['Baru', 'Lama'], $names);
    }

    public function test_modal_tambah_menerima_pratinjau_kode_berikutnya(): void
    {
        $this->login($this->admin());
        $this->get('/master/jenis-produk')->assertOk()->assertInertia(fn ($p) => $p->component('Master/Atribut')->where('nextKode', 'JP-001'));

        $this->post('/master/jenis-produk', ['nama' => 'Pelatihan'])->assertRedirect();
        $this->get('/master/jenis-produk')->assertInertia(fn ($p) => $p->where('nextKode', 'JP-002'));
        $this->get('/master/jenis-bidang')->assertInertia(fn ($p) => $p->where('nextKode', 'JB-001'));
    }
}
