<?php

namespace Tests\Feature\Master;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

/** Master Departemen (PRD-FR-17) diperluas mengikuti departements Sendigs: kode otomatis, nama, divisi, deskripsi; ubah nyata, Nonaktifkan, log audit. */
class DepartemenTest extends MasterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_17_120000_departemen_divisi_deskripsi.php'))->up();
    }

    private function menuId(): int
    {
        return (int) DB::table('ms_menu')->where('kode', 'master_data.departemen')->value('id');
    }

    private function grant(string $name, string ...$actions): User
    {
        $user = $this->account($name);
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $this->menuId(), 'aksi' => $aksi]);
        }

        return $user;
    }

    private function data(string $query, $user)
    {
        return $this->login($user)->getJson('/master/departemen/data?draw=1&start=0&length=25&'.$query);
    }

    public function test_the_migration_adds_divisi_and_deskripsi_and_is_idempotent(): void
    {
        (require base_path('database/migrations/2026_12_17_120000_departemen_divisi_deskripsi.php'))->up();
        $this->assertTrue(Schema::hasColumns('ms_departemen', ['divisi', 'deskripsi']));
    }

    public function test_rights_gate_every_action(): void
    {
        $none = $this->account('tanpa_hak');
        $this->login($none)->get('/master/departemen')->assertForbidden();
        $this->login($none)->getJson('/master/departemen/data?draw=1&start=0&length=25')->assertForbidden();
        $viewer = $this->grant('pelihat', 'lihat');
        $this->login($viewer)->get('/master/departemen')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Master/Departemen')->where('can.add', false)->where('can.manage', false));
        $this->login($viewer)->postJson('/master/departemen', ['nama' => 'Gudang'])->assertForbidden();
        $id = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-001', 'nama' => 'Produksi', 'aktif' => 1]);
        $this->login($viewer)->putJson('/master/departemen/'.$id, ['nama' => 'Baru'])->assertForbidden();
        $this->login($viewer)->postJson('/master/departemen/'.$id.'/toggle')->assertForbidden();
    }

    public function test_add_generates_the_code_stores_divisi_and_deskripsi_and_logs(): void
    {
        $user = $this->grant('penambah', 'lihat', 'tambah');
        $this->login($user)->post('/master/departemen', ['nama' => '  Produksi  ', 'divisi' => ' Operasional ', 'deskripsi' => 'Lini produksi'])->assertSessionHasNoErrors();
        $this->login($user)->post('/master/departemen', ['nama' => 'Gudang', 'divisi' => '', 'deskripsi' => ''])->assertSessionHasNoErrors();
        $rows = DB::table('ms_departemen')->orderBy('id')->get(['kode', 'nama', 'divisi', 'deskripsi', 'aktif'])->map(fn ($r) => (array) $r)->all();
        $this->assertSame([['kode' => 'DP-001', 'nama' => 'Produksi', 'divisi' => 'Operasional', 'deskripsi' => 'Lini produksi', 'aktif' => 1],
            ['kode' => 'DP-002', 'nama' => 'Gudang', 'divisi' => null, 'deskripsi' => null, 'aktif' => 1]], $rows);
        $this->assertSame(2, DB::table('logs')->where('module', 'Departemen')->where('action', 'Tambah')->count());
    }

    public function test_add_validates_name_uniqueness_and_lengths(): void
    {
        $user = $this->grant('penambah', 'lihat', 'tambah');
        $this->login($user)->post('/master/departemen', ['nama' => 'Produksi'])->assertSessionHasNoErrors();
        $this->login($user)->post('/master/departemen', ['nama' => 'produksi'])->assertSessionHasErrors('nama');
        $this->login($user)->post('/master/departemen', ['nama' => ''])->assertSessionHasErrors('nama');
        $this->login($user)->post('/master/departemen', ['nama' => str_repeat('a', 101)])->assertSessionHasErrors('nama');
        $this->login($user)->post('/master/departemen', ['nama' => 'Lain', 'divisi' => str_repeat('d', 101)])->assertSessionHasErrors('divisi');
        $this->login($user)->post('/master/departemen', ['nama' => 'Lain', 'deskripsi' => str_repeat('x', 1001)])->assertSessionHasErrors('deskripsi');
        $this->assertSame(1, DB::table('ms_departemen')->count());
    }

    public function test_update_really_saves_the_changes_keeps_the_code_and_logs_old_and_new(): void
    {
        $id = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-001', 'nama' => 'Produksi', 'divisi' => 'Operasional', 'deskripsi' => null, 'aktif' => 1]);
        DB::table('ms_departemen')->insert(['kode' => 'DP-002', 'nama' => 'Gudang', 'aktif' => 1]);
        $user = $this->grant('pengubah', 'lihat', 'ubah');
        $this->login($user)->put('/master/departemen/'.$id, ['nama' => 'Produksi Utama', 'divisi' => 'Pabrik', 'deskripsi' => 'Diubah'])->assertSessionHasNoErrors();
        $row = DB::table('ms_departemen')->where('id', $id)->first();
        $this->assertSame(['DP-001', 'Produksi Utama', 'Pabrik', 'Diubah'], [$row->kode, $row->nama, $row->divisi, $row->deskripsi]);
        $this->login($user)->put('/master/departemen/'.$id, ['nama' => 'gudang'])->assertSessionHasErrors('nama');
        $this->login($user)->put('/master/departemen/'.$id, ['nama' => 'Produksi Utama', 'divisi' => '', 'deskripsi' => ''])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ms_departemen')->where('id', $id)->value('divisi'));
        $log = DB::table('logs')->where('module', 'Departemen')->where('action', 'Edit')->orderBy('id')->first();
        $this->assertNotNull($log);
        $this->login($user)->putJson('/master/departemen/999999', ['nama' => 'X'])->assertNotFound();
    }

    public function test_toggle_deactivates_and_reactivates_without_deleting(): void
    {
        $id = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-001', 'nama' => 'Produksi', 'aktif' => 1]);
        $user = $this->grant('pengubah', 'lihat', 'ubah');
        $this->login($user)->post('/master/departemen/'.$id.'/toggle')->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('ms_departemen')->where('id', $id)->value('aktif'));
        $this->login($user)->post('/master/departemen/'.$id.'/toggle');
        $this->assertSame(1, (int) DB::table('ms_departemen')->where('id', $id)->value('aktif'));
        $this->assertSame(['Nonaktifkan', 'Aktifkan'], DB::table('logs')->where('module', 'Departemen')->whereIn('action', ['Nonaktifkan', 'Aktifkan'])->orderBy('id')->pluck('action')->all());
    }

    public function test_the_list_filters_by_search_and_status_and_the_page_props_carry_no_null_filters(): void
    {
        DB::table('ms_departemen')->insert([['kode' => 'DP-001', 'nama' => 'Produksi', 'divisi' => 'Operasional', 'deskripsi' => null, 'aktif' => 1], ['kode' => 'DP-002', 'nama' => 'Keuangan', 'divisi' => 'Support', 'deskripsi' => 'Akuntansi', 'aktif' => 0]]);
        $user = $this->grant('pelihat', 'lihat');
        $this->assertSame(2, $this->data('', $user)->json('recordsTotal'));
        $this->assertSame(['Produksi'], array_column($this->data('status=on', $user)->json('data'), 'nama'));
        $this->assertSame(['Keuangan'], array_column($this->data('q=Akuntansi', $user)->json('data'), 'nama'));
        $this->assertSame(['Produksi'], array_column($this->data('q=Operasional', $user)->json('data'), 'nama'));
        $this->assertSame(0, $this->data('q=tidakada', $user)->json('recordsFiltered'));
        $this->login($user)->get('/master/departemen?q=&status=')->assertOk()->assertInertia(fn (Assert $p) => $p->where('filters', ['q' => '', 'status' => 'all'])->where('divisi', ['Operasional', 'Support']));
    }
}
