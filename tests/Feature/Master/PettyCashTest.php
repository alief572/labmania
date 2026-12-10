<?php

namespace Tests\Feature\Master;

use App\Models\User;
use App\Support\Coa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Master Petty Cash (RE petty_cash_master): izin per endpoint, validasi berurutan, COA GL level 5, total dari server, ganti-semua-detail, hapus lunak. */
class PettyCashTest extends MasterTestCase
{
    private User $mgr;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 19)->setTime(9, 0));
        (require base_path('database/migrations/2026_12_19_090000_petty_cash_master.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([
            ['id' => 1, 'no_perkiraan' => '1101-01-02', 'nama' => 'Kas Kecil', 'level' => '5'],
            ['id' => 2, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya ATK', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6102-01-01', 'nama' => 'Biaya Kebersihan', 'level' => '5'],
        ]);
        DB::connection('gl_test')->table('coa_master')->insert(['id' => 4, 'no_perkiraan' => '6100', 'nama' => 'Header Biaya', 'level' => '4']);
        $this->mgr = $this->account('pc_mgr');
        $this->viewer = $this->account('pc_viewer');
        $this->grant($this->mgr, 'lihat', 'tambah', 'ubah', 'hapus');
        $this->grant($this->viewer, 'lihat');
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function grant(User $u, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.petty_cash')->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    private function payload(array $over = []): array
    {
        return $over + ['nama' => 'Petty Cash Kantor', 'keterangan' => 'Operasional kantor', 'coa_petty_cash' => '1101-01-02',
            'detail' => [['coa_code' => '6101-01-01', 'jenis_pengeluaran' => 'ATK', 'nominal' => '1500000'], ['coa_code' => '6102-01-01', 'jenis_pengeluaran' => 'Kebersihan', 'nominal' => '2.500.000']]];
    }

    private function make(array $over = []): object
    {
        $this->login($this->mgr)->post('/master/petty-cash', $this->payload($over))->assertSessionHasNoErrors();

        return DB::table('ms_petty_cash')->orderByDesc('id')->first();
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('ms_petty_cash') && Schema::hasTable('ms_petty_cash_detail'));
        $menu = DB::table('ms_menu')->where('kode', 'master_data.petty_cash')->first();
        $this->assertSame([5, '/master/petty-cash'], [(int) $menu->kelompok, $menu->link]);
        $this->assertSame(['hapus', 'lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', $menu->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak_termasuk_data_dan_simpan(): void
    {
        $pc = $this->make();
        $nobody = $this->account('pc_nobody');
        foreach (['/master/petty-cash', '/master/petty-cash/data', "/master/petty-cash/{$pc->id}", '/master/petty-cash/coa?q=6'] as $url) {
            $this->login($nobody)->get($url)->assertForbidden();
        }
        $this->login($nobody)->post('/master/petty-cash', $this->payload(['nama' => 'X']))->assertForbidden();
        $this->login($nobody)->put("/master/petty-cash/{$pc->id}", $this->payload())->assertForbidden();
        $this->login($nobody)->delete("/master/petty-cash/{$pc->id}")->assertForbidden();
        $this->login($this->viewer)->post('/master/petty-cash', $this->payload(['nama' => 'X']))->assertForbidden();
        $this->login($this->viewer)->put("/master/petty-cash/{$pc->id}", $this->payload())->assertForbidden();
        $this->login($this->viewer)->delete("/master/petty-cash/{$pc->id}")->assertForbidden();
        $this->login($this->viewer)->get('/master/petty-cash/coa?q=6')->assertForbidden();
        $this->login($this->viewer)->get("/master/petty-cash/{$pc->id}")->assertOk();
        $this->assertSame(1, DB::table('ms_petty_cash')->count());
    }

    public function test_tambah_menghitung_total_dari_server_dan_menyimpan_detail(): void
    {
        $pc = $this->make(['total_budget' => '1']);
        $this->assertSame(['Petty Cash Kantor', 'Operasional kantor', '1101-01-02', 4000000, null], [$pc->nama, $pc->keterangan, $pc->coa_petty_cash, (int) $pc->total_budget, $pc->approver]);
        $this->assertSame([1500000, 2500000], DB::table('ms_petty_cash_detail')->where('petty_cash_id', $pc->id)->orderBy('id')->pluck('nominal')->map(fn ($v) => (int) $v)->all());
        $this->assertNotNull($pc->created_date);
        $log = json_decode(DB::table('logs')->where('ref_table', 'ms_petty_cash')->where('action', 'Tambah')->value('data'), true);
        $this->assertSame('Petty Cash Kantor', $log['new']['nama']);
    }

    public function test_validasi_berurutan_dan_pesan(): void
    {
        $bad = fn (array $over, string $field, string $msg) => $this->login($this->mgr)->post('/master/petty-cash', $this->payload($over))->assertSessionHasErrors([$field => $msg]);
        $bad(['nama' => '  '], 'nama', 'Nama petty cash harus diisi.');
        $bad(['nama' => str_repeat('a', 101)], 'nama', 'Nama petty cash maksimal 100 karakter.');
        $bad(['keterangan' => ''], 'keterangan', 'Keterangan harus diisi.');
        $bad(['coa_petty_cash' => ''], 'coa_petty_cash', 'COA Petty Cash harus dipilih.');
        $bad(['coa_petty_cash' => '9999-99-99'], 'coa_petty_cash', 'COA Petty Cash tidak ditemukan di daftar COA (GL level 5).');
        $bad(['coa_petty_cash' => '6100'], 'coa_petty_cash', 'COA Petty Cash tidak ditemukan di daftar COA (GL level 5).');
        $bad(['detail' => []], 'detail', 'Detail COA harus diisi minimal 1 baris.');
        $d = fn (array $row) => ['detail' => [['coa_code' => '6101-01-01', 'jenis_pengeluaran' => 'ATK', 'nominal' => '1000'], $row + ['coa_code' => '6101-01-01', 'jenis_pengeluaran' => 'ATK', 'nominal' => '1000']]];
        $bad($d(['coa_code' => '']), 'detail', 'COA pada baris 2 harus dipilih.');
        $bad($d(['coa_code' => '6100']), 'detail', 'COA pada baris 2 (6100) tidak ditemukan di daftar COA (GL level 5).');
        $bad($d(['jenis_pengeluaran' => ' ']), 'detail', 'Jenis pengeluaran pada baris 2 harus diisi.');
        foreach (['0', '-5', '1e3', '1.500,75', '12.5', 'abc', '', '1234567890123456'] as $nominal) {
            $this->login($this->mgr)->post('/master/petty-cash', $this->payload($d(['nominal' => $nominal])))->assertSessionHasErrors('detail');
        }
        $this->assertSame(0, DB::table('ms_petty_cash')->count());
        $this->assertSame(0, DB::table('ms_petty_cash_detail')->count());
    }

    public function test_nama_unik_di_antara_master_aktif(): void
    {
        $this->make();
        $this->login($this->mgr)->post('/master/petty-cash', $this->payload(['nama' => 'petty cash kantor']))->assertSessionHasErrors('nama');
        $other = $this->make(['nama' => 'Petty Cash Cabang']);
        $this->login($this->mgr)->put("/master/petty-cash/{$other->id}", $this->payload(['nama' => 'PETTY CASH KANTOR']))->assertSessionHasErrors('nama');
        $this->login($this->mgr)->put("/master/petty-cash/{$other->id}", $this->payload(['nama' => 'Petty Cash Cabang']))->assertSessionHasNoErrors();
    }

    public function test_ubah_mengganti_seluruh_detail_dan_mencatat_pengubah(): void
    {
        $pc = $this->make();
        $oldIds = DB::table('ms_petty_cash_detail')->where('petty_cash_id', $pc->id)->pluck('id')->all();
        $this->login($this->mgr)->put("/master/petty-cash/{$pc->id}", $this->payload(['nama' => 'Petty Cash Baru', 'detail' => [['coa_code' => '6102-01-01', 'jenis_pengeluaran' => 'Sabun', 'nominal' => '750000']]]))->assertSessionHasNoErrors();
        $fresh = DB::table('ms_petty_cash')->find($pc->id);
        $this->assertSame(['Petty Cash Baru', 750000, $this->mgr->id_user], [$fresh->nama, (int) $fresh->total_budget, (int) $fresh->updated_by]);
        $rows = DB::table('ms_petty_cash_detail')->where('petty_cash_id', $pc->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Sabun', $rows[0]->jenis_pengeluaran);
        $this->assertNotContains((int) $rows[0]->id, array_map('intval', $oldIds), 'id detail baru');
        $this->assertSame(1, DB::table('ms_petty_cash')->count());
        $this->login($this->mgr)->put('/master/petty-cash/9999', $this->payload())->assertNotFound();
        $this->assertSame(0, DB::table('ms_petty_cash_detail')->where('petty_cash_id', 9999)->count(), 'tanpa detail yatim');
    }

    public function test_lihat_mengembalikan_label_coa_dan_404_untuk_id_tidak_ada_atau_terhapus(): void
    {
        $pc = $this->make();
        $this->login($this->viewer)->getJson("/master/petty-cash/{$pc->id}")->assertOk()->assertJsonPath('coa_label', '1101-01-02 - Kas Kecil')->assertJsonPath('total_budget', '4000000')
            ->assertJsonPath('detail.0.coa_label', '6101-01-01 - Biaya ATK')->assertJsonPath('detail.1.nominal', '2500000');
        $this->login($this->viewer)->getJson('/master/petty-cash/9999')->assertNotFound();
        $this->login($this->mgr)->delete("/master/petty-cash/{$pc->id}")->assertSessionHasNoErrors();
        $this->login($this->viewer)->getJson("/master/petty-cash/{$pc->id}")->assertNotFound();
    }

    public function test_hapus_lunak_tercatat_dan_nama_bisa_dipakai_lagi(): void
    {
        $pc = $this->make();
        $this->login($this->mgr)->delete("/master/petty-cash/{$pc->id}")->assertSessionHasNoErrors();
        $row = DB::table('ms_petty_cash')->find($pc->id);
        $this->assertSame([$this->mgr->id_user], [(int) $row->deleted_by]);
        $this->assertNotNull($row->deleted_date);
        $this->assertSame(2, DB::table('ms_petty_cash_detail')->where('petty_cash_id', $pc->id)->count(), 'detail tetap tersimpan');
        $this->assertNotNull(DB::table('logs')->where('ref_table', 'ms_petty_cash')->where('action', 'Hapus')->first());
        $this->assertSame([], $this->ids($this->mgr));
        $this->login($this->mgr)->delete("/master/petty-cash/{$pc->id}")->assertNotFound();
        $this->make();
    }

    private function ids(User $by, string $query = ''): array
    {
        $cols = array_fill(0, 5, ['search' => ['regex' => 'false', 'value' => '']]);

        return array_map('intval', array_column($this->login($by)->getJson('/master/petty-cash/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $cols]).$query)->assertOk()->json('data'), 'id'));
    }

    public function test_daftar_label_coa_pencarian_dan_jumlah_kolom(): void
    {
        $a = $this->make();
        $b = $this->make(['nama' => 'Petty Cash Gudang', 'keterangan' => 'Gudang belakang', 'coa_petty_cash' => '6101-01-01']);
        $rows = $this->login($this->viewer)->getJson('/master/petty-cash/data?draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsTotal', 2)->json('data');
        $this->assertSame(['1101-01-02 - Kas Kecil', '6101-01-01 - Biaya ATK'], array_column($rows, 'coa_label'));
        $this->assertSame([(int) $a->id], $this->ids($this->viewer, '&q=Kantor'));
        $this->assertSame([(int) $b->id], $this->ids($this->viewer, '&q=Gudang%20belakang'));
        $this->assertSame([(int) $b->id], $this->ids($this->viewer, '&q=6101'));
        $this->login($this->viewer)->getJson('/master/petty-cash/data?draw=1&start=0&length=25&q=6101')->assertJsonPath('recordsFiltered', 1)->assertJsonPath('recordsTotal', 2);
    }

    public function test_pencarian_coa_level_5_dan_gl_tidak_terjangkau(): void
    {
        $res = $this->login($this->mgr)->getJson('/master/petty-cash/coa?q=61')->assertOk()->json('data');
        $this->assertSame(['6101-01-01', '6102-01-01'], array_column($res, 'no'));
        $this->login($this->mgr)->getJson('/master/petty-cash/coa?q=Header')->assertOk()->assertJsonPath('data', []);
        // Beberapa kata: semuanya harus cocok, urutan kata bebas.
        DB::connection('gl_test')->table('coa_master')->insert([['id' => 90, 'no_perkiraan' => '1101-01-01', 'nama' => 'Kas Besar', 'level' => '5'], ['id' => 91, 'no_perkiraan' => '1103-01-15', 'nama' => 'Piutang Kelebihan Kasbon', 'level' => '5']]);
        $this->assertSame(['1101-01-02'], array_column($this->login($this->mgr)->getJson('/master/petty-cash/coa?q='.rawurlencode('kas kecil'))->json('data'), 'no'));
        $this->assertSame(['1101-01-02'], array_column($this->login($this->mgr)->getJson('/master/petty-cash/coa?q='.rawurlencode('  kecil   KAS '))->json('data'), 'no'));
        $this->assertSame(['1101-01-01', '1101-01-02', '1103-01-15'], array_column($this->login($this->mgr)->getJson('/master/petty-cash/coa?q=kas')->json('data'), 'no'));
        $this->assertSame(['1101-01-01'], array_column($this->login($this->mgr)->getJson('/master/petty-cash/coa?q='.rawurlencode('1101 besar'))->json('data'), 'no'));
        $this->assertSame([], $this->login($this->mgr)->getJson('/master/petty-cash/coa?q='.rawurlencode('kas xyz'))->json('data'));
        // Tanpa kata kunci: semua akun level 5 (3 awal + 2 uji kata + 30 ini; tidak dibatasi 20), akun level 4 tidak ikut.
        for ($i = 1; $i <= 30; $i++) {
            DB::connection('gl_test')->table('coa_master')->insert(['id' => 100 + $i, 'no_perkiraan' => sprintf('7000-%02d-01', $i), 'nama' => "Akun {$i}", 'level' => '5']);
        }
        $all = $this->login($this->mgr)->getJson('/master/petty-cash/coa')->assertOk()->json('data');
        $this->assertCount(35, $all);
        $this->assertNotContains('6100', array_column($all, 'no'));
        DB::connection('gl_test')->statement('DROP TABLE coa_master');
        $this->login($this->mgr)->getJson('/master/petty-cash/coa?q=6')->assertOk()->assertJsonStructure(['error', 'data']);
        $this->login($this->mgr)->post('/master/petty-cash', $this->payload(['nama' => 'GL mati']))->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('ms_petty_cash')->where('nama', 'GL mati')->count());
    }

    public function test_halaman_menyajikan_hak_per_aksi(): void
    {
        $this->login($this->viewer)->get('/master/petty-cash')->assertOk()->assertInertia(fn ($p) => $p->component('Master/PettyCash')->where('can.add', false)->where('can.manage', false)->where('can.delete', false));
        $this->login($this->mgr)->get('/master/petty-cash')->assertOk()->assertInertia(fn ($p) => $p->where('can.add', true)->where('can.manage', true)->where('can.delete', true));
    }
}
