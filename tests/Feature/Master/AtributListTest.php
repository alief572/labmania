<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/** Daftar atribut produk: penanda jejak untuk Lihat Riwayat dan pratinjau kode berikutnya di modal Tambah. */
class AtributListTest extends MasterTestCase
{
    public function test_daftar_hanya_membawa_penanda_jejak_untuk_lihat_riwayat(): void
    {
        $admin = $this->admin();
        DB::table('ms_jenis_produk')->insert([
            ['kode' => 'JP-001', 'nama' => 'Pelatihan', 'aktif' => 1, 'created_by' => $admin->id_user, 'created_date' => '2026-11-05 13:11:38'],
            ['kode' => 'JP-002', 'nama' => 'Warisan', 'aktif' => 1, 'created_by' => null, 'created_date' => null],
        ]);

        $rows = $this->login($admin)->getJson('/master/jenis-produk/data')->assertOk()->json('data');

        $this->assertSame('2026-11-05 13:11:38', $rows[0]['created_date']);
        $this->assertNull($rows[1]['created_date']);
        // Tabel ringkas (permintaan BA 12-11-2026): nama pembuat/pengubah tidak ikut dikirim ke daftar.
        $this->assertArrayNotHasKey('created_name', $rows[0]);
        $this->assertArrayNotHasKey('updated_name', $rows[0]);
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
