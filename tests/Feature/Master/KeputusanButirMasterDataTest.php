<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

/**
 * Butir mockup to-be yang menyentuh form: Keterangan Role tidak tertimpa, Employee ID dan Status User dari form,
 * dan Kategori Master Rate di modal Tambah. Semua berjalan di database pengujian terisolasi; tidak ada data lama yang diubah.
 */
class KeputusanButirMasterDataTest extends MasterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_17_120000_departemen_divisi_deskripsi.php'))->up();
    }

    private function user(array $over = []): array
    {
        return $over + ['nama' => 'Budi Uji', 'id_group' => 2, 'akun' => true, 'username' => 'budi.uji', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123', 'telp' => '0812-3456-7890', 'email' => 'budi@uji.test'];
    }

    public function test_keterangan_role_lama_tidak_tertimpa_saat_form_tanpa_ket(): void
    {
        $admin = $this->login($this->admin());
        $admin->post('/master/role', ['nama' => 'Role Uji', 'ket' => 'Keterangan awal'])->assertSessionHasNoErrors();
        $id = DB::table('groups')->where('nm_group', 'Role Uji')->value('id_group');

        // Modal mengikuti mockup: hanya Nama Role. Keterangan yang sudah tersimpan harus utuh.
        $admin->put("/master/role/{$id}", ['nama' => 'Role Uji Baru'])->assertSessionHasNoErrors();
        $this->assertSame('Keterangan awal', DB::table('groups')->where('id_group', $id)->value('ket'));
        $this->assertSame('Role Uji Baru', DB::table('groups')->where('id_group', $id)->value('nm_group'));

        // Klien lama yang masih mengirim ket tetap bisa mengubahnya.
        $admin->put("/master/role/{$id}", ['nama' => 'Role Uji Baru', 'ket' => 'Diubah'])->assertSessionHasNoErrors();
        $this->assertSame('Diubah', DB::table('groups')->where('id_group', $id)->value('ket'));

        // Role baru tanpa ket tersimpan dengan Keterangan kosong, bukan gagal.
        $admin->post('/master/role', ['nama' => 'Role Tanpa Ket'])->assertSessionHasNoErrors();
        $this->assertSame('', (string) DB::table('groups')->where('nm_group', 'Role Tanpa Ket')->value('ket'));
    }

    public function test_employee_id_boleh_diketik_unik_dan_kosong_tetap_otomatis(): void
    {
        $admin = $this->login($this->admin());
        $this->get('/master/user')->assertInertia(fn ($p) => $p->where('nextKode', 'USR-001'));

        $admin->post('/master/user', $this->user(['kode' => 'EMP-777']))->assertSessionHasNoErrors();
        $this->assertSame('EMP-777', DB::table('ms_user_karyawan')->value('kode'));

        // Sama tanpa beda huruf besar kecil: ditolak, tidak ada baris baru.
        $admin->post('/master/user', $this->user(['kode' => 'emp-777', 'username' => 'budi.dua']))->assertSessionHasErrors('kode');
        $admin->post('/master/user', $this->user(['kode' => 'ada spasi', 'username' => 'budi.tiga']))->assertSessionHasErrors('kode');
        $admin->post('/master/user', $this->user(['kode' => str_repeat('A', 21), 'username' => 'budi.empat']))->assertSessionHasErrors('kode');
        $this->assertSame(1, DB::table('ms_user_karyawan')->count());

        // Dikosongkan: kode otomatis seperti sebelumnya.
        $admin->post('/master/user', $this->user(['kode' => '', 'username' => 'budi.lima']))->assertSessionHasNoErrors();
        $this->assertSame('USR-001', DB::table('ms_user_karyawan')->where('nama', 'Budi Uji')->orderByDesc('id')->value('kode'));
    }

    public function test_status_dari_radio_saat_tambah_dan_ubah_mengikuti_akun_login(): void
    {
        $admin = $this->login($this->admin());

        // Tambah sebagai Non Active: karyawan dan akun login sama-sama nonaktif.
        $admin->post('/master/user', $this->user(['aktif' => false]))->assertSessionHasNoErrors();
        $emp = DB::table('ms_user_karyawan')->first();
        $this->assertSame(0, (int) $emp->aktif);
        $this->assertSame(0, (int) DB::table('users')->where('id_user', $emp->id_user)->value('st_aktif'));

        // Form tanpa field status tidak mengubah status.
        $admin->put("/master/user/{$emp->id}", $this->user(['nama' => 'Budi Ganti']))->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('ms_user_karyawan')->where('id', $emp->id)->value('aktif'));

        // Ubah ke Active lewat radio: akun login ikut aktif.
        $admin->put("/master/user/{$emp->id}", $this->user(['aktif' => true]))->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('ms_user_karyawan')->where('id', $emp->id)->value('aktif'));
        $this->assertSame(1, (int) DB::table('users')->where('id_user', $emp->id_user)->value('st_aktif'));

        // Dan kembali ke Non Active.
        $admin->put("/master/user/{$emp->id}", $this->user(['aktif' => false]))->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('users')->where('id_user', $emp->id_user)->value('st_aktif'));
    }

    public function test_radio_status_tidak_bisa_menonaktifkan_akun_sendiri(): void
    {
        $root = $this->admin();
        $id = DB::table('ms_user_karyawan')->insertGetId(['kode' => 'USR-900', 'nama' => 'Root Uji', 'id_group' => 1, 'id_user' => $root->id_user, 'aktif' => 1, 'created_date' => now()]);

        $this->login($root)->put("/master/user/{$id}", $this->user(['nama' => 'Root Uji', 'id_group' => 1, 'username' => $root->username, 'aktif' => false]))
            ->assertSessionHasErrors('status');
        $this->assertSame(1, (int) DB::table('ms_user_karyawan')->where('id', $id)->value('aktif'));
    }

    public function test_halaman_rate_membawa_satuan_dan_kode_kedua_kategori(): void
    {
        $this->login($this->admin());
        $this->get('/master/rate/fixed')->assertOk()->assertInertia(fn ($p) => $p->component('Master/Rate')
            ->where('kodeByTipe.fixed', 'FC-001')->where('kodeByTipe.variable', 'VC-001')->has('satuanByTipe.fixed')->has('satuanByTipe.variable'));
        $this->assertSame(0, DB::table('ms_rate')->count());
    }
}
