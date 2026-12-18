<?php

namespace Tests\Feature\Master;

use App\Support\Coa;
use App\Support\MasterBank;
use Illuminate\Support\Facades\DB;

/** Master Bank (ms_bank + list_bank): validasi server, rekening unik aktif, COA bank 1101-02 level 5, izin per aksi. */
class MasterBankTest extends MasterTestCase
{
    private int $bca;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_13_090000_master_bank.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([
            ['id' => 1, 'no_perkiraan' => '1101-02-01', 'nama' => 'Bank BCA', 'level' => '5'],
            ['id' => 2, 'no_perkiraan' => '1101-02-02', 'nama' => 'Bank Mandiri', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '1101-01-01', 'nama' => 'Kas Besar', 'level' => '5'],
        ]);
        DB::connection('gl_test')->table('coa_master')->insert(['id' => 4, 'no_perkiraan' => '1101-02', 'nama' => 'Header Bank', 'level' => '4']);
        $this->bca = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Central Asia']);
        $this->login($this->admin());
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function payload(array $over = []): array
    {
        return $over + ['bank' => $this->bca, 'rekening' => ' 123-456-7890 ', 'nama' => ' PT LabMania ', 'coa_bank' => '1101-02-01'];
    }

    private function grant($user, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.bank')->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $user->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function test_tambah_menyimpan_rekening_dan_log(): void
    {
        $this->post('/master/bank', $this->payload())->assertSessionHasNoErrors();

        $r = DB::table('ms_bank')->first();
        $this->assertSame([(string) $this->bca, '123-456-7890', 'PT LabMania', '1101-02-01', '0'], [$r->bank, $r->rekening, $r->nama, $r->coa_bank, $r->deleted]);
        $this->assertNotNull($r->created_by);
        $this->assertNotNull($r->created_date);
        $this->assertSame(1, DB::table('logs')->where('ref_table', 'ms_bank')->count());
        $this->assertSame('Bank Central Asia', MasterBank::active()[0]['nama_bank']);
    }

    public function test_validasi_server(): void
    {
        $cases = [[['bank' => 999], 'bank'], [['bank' => ''], 'bank'], [['rekening' => ''], 'rekening'], [['rekening' => 'abc'], 'rekening'],
            [['nama' => ''], 'nama'], [['coa_bank' => ''], 'coa_bank'], [['coa_bank' => '1101-01-01'], 'coa_bank'], [['coa_bank' => '1101-02'], 'coa_bank'],
            [['coa_bank' => '1101-02-99'], 'coa_bank']];
        foreach ($cases as [$over, $field]) {
            $this->post('/master/bank', $this->payload($over))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, DB::table('ms_bank')->count());
    }

    public function test_rekening_unik_di_antara_rekening_aktif(): void
    {
        $this->post('/master/bank', $this->payload())->assertSessionHasNoErrors();
        $this->post('/master/bank', $this->payload(['coa_bank' => '1101-02-02']))->assertSessionHasErrors('rekening');
        DB::table('ms_bank')->update(['deleted' => '1']);
        $this->post('/master/bank', $this->payload())->assertSessionHasNoErrors();
    }

    public function test_ubah_dan_hapus(): void
    {
        $id = DB::table('ms_bank')->insertGetId(['bank' => (string) $this->bca, 'rekening' => '111', 'nama' => 'Lama', 'coa_bank' => '1101-02-01', 'deleted' => '0',
            'created_by' => '7', 'created_date' => '2026-01-01 00:00:00']);
        $this->put("/master/bank/$id", $this->payload(['rekening' => '222', 'coa_bank' => '1101-02-02']))->assertSessionHasNoErrors();
        $r = DB::table('ms_bank')->find($id);
        $this->assertSame(['222', '1101-02-02', '7', '2026-01-01 00:00:00'], [$r->rekening, $r->coa_bank, $r->created_by, $r->created_date]);
        $this->assertNotNull($r->updated_by);

        $this->delete("/master/bank/$id")->assertSessionHasNoErrors();
        $r = DB::table('ms_bank')->find($id);
        $this->assertSame('1', $r->deleted);
        $this->assertNotNull($r->deleted_by);
        $this->assertNotNull($r->deleted_date);
        $this->get('/master/bank/data')->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->put("/master/bank/$id", $this->payload())->assertNotFound();
        $this->delete("/master/bank/$id")->assertNotFound();
        $this->delete('/master/bank/9999')->assertNotFound();
    }

    public function test_daftar_pencarian_dan_label_coa(): void
    {
        $this->post('/master/bank', $this->payload())->assertSessionHasNoErrors();
        $this->post('/master/bank', $this->payload(['rekening' => '999', 'nama' => 'Kas Kecil', 'coa_bank' => '1101-02-02']))->assertSessionHasNoErrors();
        $this->get('/master/bank/data')->assertOk()->assertJsonPath('recordsTotal', 2)->assertJsonPath('data.0.coa_label', '1101-02-01 - Bank BCA')
            ->assertJsonPath('data.0.nama_bank', 'Bank Central Asia');
        $this->get('/master/bank/data?q=kas')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get('/master/bank/data?q=central')->assertOk()->assertJsonPath('recordsFiltered', 2);
        $this->get('/master/bank')->assertOk()->assertInertia(fn ($p) => $p->component('Master/Bank')->has('coa', 2)->has('banks', 1)->where('coaError', null));
    }

    public function test_gl_tidak_terjangkau(): void
    {
        DB::table('ms_bank')->insert(['bank' => (string) $this->bca, 'rekening' => '111', 'nama' => 'X', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
        DB::connection('gl_test')->statement('DROP TABLE coa_master');
        $this->get('/master/bank')->assertOk()->assertInertia(fn ($p) => $p->has('coa', 0)->where('coaError', fn ($v) => is_string($v) && $v !== ''));
        $this->get('/master/bank/data')->assertOk()->assertJsonPath('data.0.coa_label', '1101-02-01');
        $this->post('/master/bank', $this->payload(['rekening' => '222']))->assertSessionHasErrors('coa_bank');
    }

    public function test_kelola_daftar_bank(): void
    {
        $this->post('/master/bank/list', ['nama_bank' => ' Bank Mandiri '])->assertSessionHasNoErrors();
        $this->post('/master/bank/list', ['nama_bank' => 'bank mandiri'])->assertSessionHasErrors('nama_bank');
        $this->post('/master/bank/list', ['nama_bank' => ''])->assertSessionHasErrors('nama_bank');
        $this->put("/master/bank/list/{$this->bca}", ['nama_bank' => 'BCA'])->assertSessionHasNoErrors();
        $this->assertSame(['BCA', 'Bank Mandiri'], DB::table('list_bank')->orderBy('id')->pluck('nama_bank')->all());
        $this->put('/master/bank/list/9999', ['nama_bank' => 'X'])->assertNotFound();
    }

    public function test_izin_per_aksi(): void
    {
        $id = DB::table('ms_bank')->insertGetId(['bank' => (string) $this->bca, 'rekening' => '111', 'nama' => 'X', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
        $viewer = $this->account('viewer');
        $this->grant($viewer, 'lihat');
        $this->login($viewer);
        $this->get('/master/bank')->assertOk()->assertInertia(fn ($p) => $p->where('can.add', false)->where('can.manage', false)->where('can.delete', false));
        $this->get('/master/bank/data')->assertOk();
        $this->post('/master/bank', $this->payload())->assertForbidden();
        $this->put("/master/bank/$id", $this->payload())->assertForbidden();
        $this->delete("/master/bank/$id")->assertForbidden();
        $this->post('/master/bank/list', ['nama_bank' => 'X'])->assertForbidden();
        $this->put("/master/bank/list/{$this->bca}", ['nama_bank' => 'X'])->assertForbidden();
        $this->assertSame('0', DB::table('ms_bank')->find($id)->deleted);

        $this->login($this->account('tamu'));
        $this->get('/master/bank')->assertForbidden();
        $this->get('/master/bank/data')->assertForbidden();
    }
}
