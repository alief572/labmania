<?php

namespace Tests\Feature\Master;

use App\Support\Coa;
use App\Support\CoaExpense;
use Illuminate\Support\Facades\DB;

/** Master COA Expense (coa_expense): satu baris per jenis, nomor COA tervalidasi ke GL level 5, izin per aksi. */
class CoaExpenseTest extends MasterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_11_090000_coa_expense.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([
            ['id' => 1, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya ATK', 'level' => '5'],
            ['id' => 2, 'no_perkiraan' => '6102-01-01', 'nama' => 'Biaya Kebersihan', 'level' => '5'],
        ]);
        DB::connection('gl_test')->table('coa_master')->insert(['id' => 3, 'no_perkiraan' => '6100', 'nama' => 'Header Biaya', 'level' => '4']);
        $this->login($this->admin());
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function payload(array $over = []): array
    {
        return $over + ['jenis_pengeluaran' => 'PR Department', 'keterangan' => 'COA untuk PR Departemen', 'coa' => ['6102-01-01', ' 6101-01-01 ', '6101-01-01']];
    }

    private function grant($user, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.coa_expense')->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function test_tambah_menyimpan_nomor_terurut_tanpa_duplikat_dan_log(): void
    {
        $this->post('/master/coa-expense', $this->payload())->assertSessionHasNoErrors();

        $r = DB::table('coa_expense')->first();
        $this->assertSame(['PR Department', 'COA untuk PR Departemen', '6101-01-01;6102-01-01'], [$r->jenis_pengeluaran, $r->keterangan, $r->coa]);
        $this->assertNotNull($r->created_by);
        $this->assertNotNull($r->created_on);
        $this->assertSame(['6101-01-01', '6102-01-01'], CoaExpense::numbers('PR Department'));
        $this->assertSame([], CoaExpense::numbers('Kasbon'));
        $this->assertSame(1, DB::table('logs')->where('ref_table', 'coa_expense')->count());
    }

    public function test_validasi_jenis_keterangan_dan_coa(): void
    {
        $this->post('/master/coa-expense', $this->payload(['jenis_pengeluaran' => 'Lainnya']))->assertSessionHasErrors('jenis_pengeluaran');
        $this->post('/master/coa-expense', $this->payload(['jenis_pengeluaran' => '']))->assertSessionHasErrors('jenis_pengeluaran');
        $this->post('/master/coa-expense', $this->payload(['keterangan' => '']))->assertSessionHasErrors('keterangan');
        $this->post('/master/coa-expense', $this->payload(['coa' => []]))->assertSessionHasErrors('coa');
        $this->post('/master/coa-expense', $this->payload(['coa' => ['9999-99-99']]))->assertSessionHasErrors('coa');
        $this->post('/master/coa-expense', $this->payload(['coa' => ['6100']]))->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('coa_expense')->count());
    }

    public function test_jenis_unik_satu_baris_per_jenis(): void
    {
        $this->post('/master/coa-expense', $this->payload())->assertSessionHasNoErrors();
        $this->post('/master/coa-expense', $this->payload())->assertSessionHasErrors('jenis_pengeluaran');
        $this->post('/master/coa-expense', $this->payload(['jenis_pengeluaran' => 'Kasbon']))->assertSessionHasNoErrors();
        $kasbon = (int) DB::table('coa_expense')->where('jenis_pengeluaran', 'Kasbon')->value('id');
        $this->put("/master/coa-expense/$kasbon", $this->payload())->assertSessionHasErrors('jenis_pengeluaran');
    }

    public function test_ubah_mengisi_modified_tanpa_mengubah_created(): void
    {
        $id = DB::table('coa_expense')->insertGetId(['jenis_pengeluaran' => 'Asset', 'keterangan' => 'lama', 'coa' => '6101-01-01', 'created_by' => '7', 'created_on' => '2026-01-01 00:00:00']);
        $this->put("/master/coa-expense/$id", $this->payload(['jenis_pengeluaran' => 'Asset', 'keterangan' => 'baru', 'coa' => ['6102-01-01']]))->assertSessionHasNoErrors();

        $r = DB::table('coa_expense')->find($id);
        $this->assertSame(['baru', '6102-01-01', '7', '2026-01-01 00:00:00'], [$r->keterangan, $r->coa, $r->created_by, $r->created_on]);
        $this->assertNotNull($r->modified_by);
        $this->assertNotNull($r->modified_on);
        $this->put('/master/coa-expense/999', $this->payload())->assertNotFound();
    }

    public function test_hapus_fisik_dan_tercatat(): void
    {
        $id = DB::table('coa_expense')->insertGetId(['jenis_pengeluaran' => 'Transport', 'keterangan' => 'x', 'coa' => '6101-01-01']);
        $this->delete("/master/coa-expense/$id")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('coa_expense')->count());
        $this->assertSame(1, DB::table('logs')->where('ref_table', 'coa_expense')->where('ref_id', $id)->count());
        $this->delete("/master/coa-expense/$id")->assertNotFound();
        $this->get("/master/coa-expense/delete/$id")->assertNotFound();
    }

    public function test_gl_tidak_terjangkau_simpan_ditolak_dan_halaman_tetap_tampil(): void
    {
        DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'Expense', 'keterangan' => 'x', 'coa' => '6101-01-01']);
        DB::connection('gl_test')->statement('DROP TABLE coa_master');

        $this->post('/master/coa-expense', $this->payload())->assertSessionHasErrors('coa');
        $this->get('/master/coa-expense')->assertOk()->assertInertia(fn ($p) => $p->component('Master/CoaExpense')
            ->where('rows.0.coa.0.label', '6101-01-01')->where('coaError', fn ($v) => is_string($v) && $v !== ''));
        $this->get('/master/coa-expense/coa?q=6')->assertOk()->assertJsonStructure(['error', 'data']);
    }

    public function test_halaman_dan_pencarian_coa(): void
    {
        DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'Expense', 'keterangan' => 'x', 'coa' => '6101-01-01;6102-01-01']);
        $this->get('/master/coa-expense')->assertOk()->assertInertia(fn ($p) => $p->component('Master/CoaExpense')
            ->has('rows', 1)->where('rows.0.coa.1.label', '6102-01-01 - Biaya Kebersihan')->has('jenis', 5)->where('coaError', null));
        $this->get('/master/coa-expense/coa?q=kebersihan')->assertOk()->assertJsonPath('data.0.no', '6102-01-01')->assertJsonCount(1, 'data');
        $this->get('/master/coa-expense/coa?q=6100')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_izin_dijaga_per_aksi(): void
    {
        $id = DB::table('coa_expense')->insertGetId(['jenis_pengeluaran' => 'Expense', 'keterangan' => 'x', 'coa' => '6101-01-01']);
        $viewer = $this->account('viewer');
        $this->grant($viewer, 'lihat');
        $this->login($viewer);

        $this->get('/master/coa-expense')->assertOk()->assertInertia(fn ($p) => $p->where('can.add', false)->where('can.manage', false)->where('can.delete', false));
        $this->get('/master/coa-expense/coa')->assertForbidden();
        $this->post('/master/coa-expense', $this->payload())->assertForbidden();
        $this->put("/master/coa-expense/$id", $this->payload(['jenis_pengeluaran' => 'Expense']))->assertForbidden();
        $this->delete("/master/coa-expense/$id")->assertForbidden();
        $this->assertSame(1, DB::table('coa_expense')->count());

        $this->login($this->account('tamu'));
        $this->get('/master/coa-expense')->assertForbidden();
    }
}
