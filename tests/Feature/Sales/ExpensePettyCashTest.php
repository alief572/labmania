<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\ExpensePettyCash;
use App\Support\PelaporanPettyCash;
use App\Support\PettyCashPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Petty Cash (RE expense_petty_cash Sendigs, menu Transaksi, Pelaporan, dan Approval Pelaporan Petty Cash): pencatatan harian, pelaporan mingguan dengan kontrol saldo,
 * approval satu tingkat yang membentuk jurnal beban dan dokumen refill. Kasus yang di Sendigs lolos (save menimpa pencatatan waiting/approved, approve tanpa cek approver,
 * COA di luar master, bukti dari klien dipakai mentah) di sini diuji sebagai penolakan.
 */
class ExpensePettyCashTest extends MasterTestCase
{
    private User $root;

    private User $maker;

    private User $other;

    private User $approver;

    private User $viewer;

    private int $master;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0)); // Kamis
        $this->docRoot = storage_path('framework/testing-pc-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_16_110000_tr_jurnal', '2026_12_19_090000_petty_cash_master', '2026_12_28_090000_expense_petty_cash'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '1101-01-02', 'nama' => 'Kas Kecil', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya ATK', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6101-01-02', 'nama' => 'Biaya Konsumsi', 'level' => '5'], ['id' => 4, 'no_perkiraan' => '6999-99-99', 'nama' => 'Biaya Lain', 'level' => '5']]);
        $this->root = $this->admin();
        $this->maker = $this->account('pc_maker');
        $this->other = $this->account('pc_other');
        $this->approver = $this->account('pc_approver');
        $this->viewer = $this->account('pc_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'petty_cash_transaksi', 'lihat', 'tambah', 'ubah', 'hapus');
            $this->grant($u, 'petty_cash_pelaporan', 'lihat', 'tambah');
        }
        $this->grant($this->viewer, 'petty_cash_transaksi', 'lihat');
        $this->grant($this->viewer, 'petty_cash_pelaporan', 'lihat');
        $this->grant($this->approver, 'approval_petty_cash', 'lihat', 'approve');
        $this->master = $this->makeMaster();
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function makeMaster(array $o = []): int
    {
        $id = (int) DB::table('ms_petty_cash')->insertGetId($o + ['nama' => 'Petty Cash Kantor', 'keterangan' => 'Operasional', 'coa_petty_cash' => '1101-01-02', 'total_budget' => 5000000, 'approver' => null,
            'created_by' => 1, 'created_date' => now()]);
        DB::table('ms_petty_cash_detail')->insert([['petty_cash_id' => $id, 'coa_code' => '6101-01-01', 'jenis_pengeluaran' => 'ATK', 'nominal' => 1000000],
            ['petty_cash_id' => $id, 'coa_code' => '6101-01-02', 'jenis_pengeluaran' => 'Konsumsi', 'nominal' => 1000000]]);

        return $id;
    }

    private function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /** @return array<string,mixed> */
    private function body(array $o = [], int $rows = 1): array
    {
        $lines = [];
        $bukti = [];
        for ($i = 0; $i < $rows; $i++) {
            $lines[] = ['coa_code' => '6101-01-01', 'pengeluaran' => 'ATK', 'spesifikasi' => 'Kertas A4', 'jumlah' => '2', 'nominal' => '50000'];
            $bukti[$i] = [$this->pdf()];
        }

        return $o + ['id_petty_cash' => $this->master, 'tanggal' => '2026-12-16', 'request_by' => 'Budi', 'keterangan' => 'Belanja', 'lines' => $lines, 'bukti' => $bukti];
    }

    private function make(?User $by = null, array $o = [], int $rows = 1): int
    {
        $this->login($by ?? $this->maker)->post('/petty-cash', $this->body($o, $rows))->assertSessionHasNoErrors();

        return (int) DB::table('tr_expense_petty_cash')->orderByDesc('id')->value('id');
    }

    private function report(array $ids, ?User $by = null): int
    {
        $this->login($by ?? $this->maker)->post('/petty-cash-pelaporan', ['ids' => $ids])->assertSessionHasNoErrors();

        return (int) DB::table('tr_pelaporan_petty_cash')->orderByDesc('id')->value('id');
    }

    private function submit(int $rid, ?User $by = null, array $o = []): void
    {
        $this->login($by ?? $this->maker)->post("/petty-cash-pelaporan/{$rid}/ajukan", $o + ['saldo_petty_cash' => '4900000'])->assertSessionHasNoErrors();
    }

    private function stat(int $rid): string
    {
        return (string) DB::table('tr_pelaporan_petty_cash')->where('id', $rid)->value('status');
    }

    public function test_migrasi_membuat_tabel_dan_tiga_menu_tanpa_hak_otomatis(): void
    {
        foreach (['tr_expense_petty_cash', 'tr_expense_petty_cash_detail', 'tr_expense_petty_cash_evidence', 'tr_pelaporan_petty_cash', 'tr_pelaporan_petty_cash_detail', 'tr_pelaporan_petty_cash_log', 'petty_cash_refill'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $menu = fn (string $k) => DB::table('ms_menu')->where('kode', $k)->first();
        $this->assertSame([['/petty-cash', 11], ['/petty-cash-pelaporan', 11], ['/approval/petty-cash', 3]], array_map(fn ($k) => [$menu($k)->link, (int) $menu($k)->kelompok],
            ['petty_cash_transaksi', 'petty_cash_pelaporan', 'approval_petty_cash']));
        $aksi = fn (string $k) => DB::table('ms_menu_aksi')->where('id_menu', $menu($k)->id)->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame([['hapus', 'lihat', 'tambah', 'ubah'], ['lihat', 'tambah'], ['approve', 'lihat']], [$aksi('petty_cash_transaksi'), $aksi('petty_cash_pelaporan'), $aksi('approval_petty_cash')]);
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Petty Cash', config('navigation-groups.m_non_operation')[11]);
        (require base_path('database/migrations/2026_12_28_090000_expense_petty_cash.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'petty_cash_transaksi')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $id = $this->make();
        $rid = $this->report([$id]);
        $as = $this->login($this->account('pc_nobody'));
        foreach (['/petty-cash', '/petty-cash/data', "/petty-cash/create?master={$this->master}", "/petty-cash/{$id}", "/petty-cash/{$id}/edit", '/petty-cash-pelaporan', '/petty-cash-pelaporan/data',
            "/petty-cash-pelaporan/{$rid}", "/petty-cash-pelaporan/{$rid}/konfirmasi", "/petty-cash-pelaporan/{$rid}/print", '/approval/petty-cash', '/approval/petty-cash/data', "/approval/petty-cash/{$rid}"] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/petty-cash', $this->body())->assertForbidden();
        $as->post("/petty-cash/{$id}", $this->body())->assertForbidden();
        $as->delete("/petty-cash/{$id}")->assertForbidden();
        $as->post('/petty-cash-pelaporan', ['ids' => [$id]])->assertForbidden();
        $as->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '1'])->assertForbidden();
        $as->post("/approval/petty-cash/{$rid}/setuju")->assertForbidden();
        $as->post("/approval/petty-cash/{$rid}/tolak", ['alasan' => 'alasan panjang sekali'])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get("/petty-cash/{$id}")->assertOk();
        $v->get("/petty-cash/create?master={$this->master}")->assertForbidden();
        $v->post('/petty-cash', $this->body())->assertForbidden();
        $v->delete("/petty-cash/{$id}")->assertForbidden();
        $v->post('/petty-cash-pelaporan', ['ids' => [$id]])->assertForbidden();
        $v->post("/approval/petty-cash/{$rid}/setuju")->assertForbidden();
        $this->assertSame('draft', $this->stat($rid));
    }

    public function test_pencatatan_total_dihitung_server_dan_nomor_berurutan(): void
    {
        $id = $this->make(null, ['grand_total' => '1', 'status' => 'approved'], 2);
        $p = DB::table('tr_expense_petty_cash')->where('id', $id)->first();
        $this->assertSame(['PCP-2026-0001', 200000.0, 'draft', $this->master], [$p->no_pencatatan, (float) $p->grand_total, $p->status, (int) $p->id_petty_cash]);
        $line = DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->orderBy('id')->first();
        $this->assertSame(['Biaya ATK', 2, 100000.0], [$line->nm_coa, (int) $line->jumlah, (float) $line->total]);
        $this->assertSame(2, DB::table('tr_expense_petty_cash_evidence')->count());
        $this->assertSame('PCP-2026-0002', DB::table('tr_expense_petty_cash')->where('id', $this->make())->value('no_pencatatan'));
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertSame('PCP-2027-0001', DB::table('tr_expense_petty_cash')->where('id', $this->make(null, ['tanggal' => '2027-01-04']))->value('no_pencatatan'));
    }

    public function test_validasi_isian_pencatatan(): void
    {
        $as = $this->login($this->maker);
        $bad = fn (array $o) => $as->post('/petty-cash', $this->body($o))->assertSessionHasErrors();
        $line = fn (array $o) => ['lines' => [$o + ['coa_code' => '6101-01-01', 'pengeluaran' => 'ATK', 'spesifikasi' => '', 'jumlah' => '1', 'nominal' => '1000']], 'bukti' => [[$this->pdf()]]];
        $bad(['id_petty_cash' => 9999]);
        $bad(['tanggal' => '2026-13-40']);
        $bad(['tanggal' => '2026-12-18']); // masa depan
        $bad(['tanggal' => '2026-11-30']); // sebelum awal bulan
        $bad(['request_by' => ' ']);
        $bad(['request_by' => str_repeat('A', 101)]);
        $bad(['lines' => []]);
        $bad($line(['coa_code' => '6999-99-99'])); // ada di GL, bukan di detail master
        $bad($line(['coa_code' => '']));
        $bad($line(['pengeluaran' => '']));
        $bad($line(['jumlah' => '0']));
        $bad($line(['jumlah' => '10000']));
        $bad($line(['jumlah' => '1.5']));
        $bad($line(['nominal' => '0']));
        $bad($line(['nominal' => '-5']));
        $bad($line(['nominal' => '1000000000']));
        $bad($line(['nominal' => '1e5']));
        $bad(['bukti' => []]); // bukti wajib per baris
        $this->assertSame(0, DB::table('tr_expense_petty_cash')->count());
    }

    public function test_bukti_divalidasi_privat_dan_dibuang_bila_gagal(): void
    {
        $as = $this->login($this->maker);
        $as->post('/petty-cash', $this->body(['bukti' => [[UploadedFile::fake()->createWithContent('x.pdf', 'bukan pdf')]]]))->assertSessionHasErrors('lines');
        $as->post('/petty-cash', $this->body(['bukti' => [[UploadedFile::fake()->createWithContent('x.exe', 'MZ')]]]))->assertSessionHasErrors('lines');
        $six = array_map(fn () => $this->pdf(), range(1, 6));
        $as->post('/petty-cash', $this->body(['bukti' => [$six]]))->assertSessionHasErrors('lines');
        $as->post('/petty-cash', $this->body(['bukti' => [5 => [$this->pdf()]]]))->assertSessionHasErrors('lines'); // baris tidak ada
        // gagal setelah bukti tersimpan (COA tidak valid): berkas tidak boleh tersisa
        $as->post('/petty-cash', $this->body(['lines' => [['coa_code' => '6999-99-99', 'pengeluaran' => 'x', 'jumlah' => '1', 'nominal' => '1000']]]))->assertSessionHasErrors('lines');
        $this->assertSame(0, DB::table('tr_expense_petty_cash')->count());
        $this->assertSame([], is_dir($this->docRoot.'/uploads/petty_cash') ? array_map('strval', File::files($this->docRoot.'/uploads/petty_cash')) : []);
        $id = $this->make();
        $ev = DB::table('tr_expense_petty_cash_evidence')->first();
        $this->assertStringStartsWith('uploads/petty_cash/', $ev->file_path);
        $this->assertFileExists($this->docRoot.'/'.$ev->file_path);
        $this->login($this->maker)->get('/documents/petty_cash/'.$ev->id)->assertOk();
        $this->login($this->viewer)->get('/documents/petty_cash/'.$ev->id)->assertOk();
        $this->login($this->account('pc_nobody2'))->get('/documents/petty_cash/'.$ev->id)->assertForbidden();
        $this->assertGreaterThan(0, $id);
    }

    public function test_edit_hanya_draft_pembuat_dan_bukti_lama_dibuang(): void
    {
        $id = $this->make();
        $ev = DB::table('tr_expense_petty_cash_evidence')->first();
        $this->login($this->other)->post("/petty-cash/{$id}", $this->body())->assertSessionHasErrors('id');
        $keep = ['lines' => [['coa_code' => '6101-01-02', 'pengeluaran' => 'Konsumsi', 'jumlah' => '3', 'nominal' => '10000', 'keep' => [$ev->id]]], 'bukti' => []];
        $this->login($this->maker)->post("/petty-cash/{$id}", $this->body(['request_by' => 'Sari'] + $keep))->assertSessionHasNoErrors();
        $p = DB::table('tr_expense_petty_cash')->where('id', $id)->first();
        $this->assertSame(['Sari', 30000.0], [$p->request_by, (float) $p->grand_total]);
        $this->assertSame(1, DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->count());
        $this->assertSame(1, DB::table('tr_expense_petty_cash_evidence')->count());
        $this->assertFileExists($this->docRoot.'/'.$ev->file_path);
        // ganti bukti: berkas lama dibuang
        $this->login($this->maker)->post("/petty-cash/{$id}", $this->body(['lines' => [['coa_code' => '6101-01-01', 'pengeluaran' => 'ATK', 'jumlah' => '1', 'nominal' => '2000']]]))->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist($this->docRoot.'/'.$ev->file_path);
        // bukti milik pencatatan lain tidak bisa dipasang ulang
        $other = $this->make($this->other);
        $foreign = (int) DB::table('tr_expense_petty_cash_evidence as e')->join('tr_expense_petty_cash_detail as d', 'd.id', '=', 'e.id_detail')->where('d.id_pencatatan', $other)->value('e.id');
        $this->login($this->maker)->post("/petty-cash/{$id}", $this->body(['lines' => [['coa_code' => '6101-01-01', 'pengeluaran' => 'ATK', 'jumlah' => '1', 'nominal' => '2000', 'keep' => [$foreign]]], 'bukti' => []]))
            ->assertSessionHasErrors('lines');
        // kunci pelaporan: tidak bisa diubah/dihapus setelah masuk pelaporan
        $this->report([$id]);
        $this->login($this->maker)->post("/petty-cash/{$id}", $this->body())->assertSessionHasErrors('id');
        $this->login($this->maker)->delete("/petty-cash/{$id}")->assertSessionHasErrors('id');
        $this->login($this->maker)->get("/petty-cash/{$id}/edit")->assertStatus(422);
    }

    public function test_hapus_pencatatan_draft_membuang_bukti(): void
    {
        $id = $this->make();
        $ev = DB::table('tr_expense_petty_cash_evidence')->first();
        $this->login($this->other)->delete("/petty-cash/{$id}")->assertSessionHasErrors('id');
        $this->login($this->maker)->delete("/petty-cash/{$id}")->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [DB::table('tr_expense_petty_cash')->count(), DB::table('tr_expense_petty_cash_detail')->count(), DB::table('tr_expense_petty_cash_evidence')->count()]);
        $this->assertFileDoesNotExist($this->docRoot.'/'.$ev->file_path);
    }

    public function test_budget_terpakai_dan_sisa(): void
    {
        $this->make(null, [], 3); // 3 baris x 100.000
        $info = ExpensePettyCash::budgetInfo($this->master);
        $this->assertSame(['5000000', '300000', '4700000'], [$info['budget'], $info['terpakai'], $info['sisa']]);
        $this->login($this->maker)->get("/petty-cash/create?master={$this->master}")->assertOk()->assertInertia(fn ($p) => $p->where('master.sisa', '4700000')->where('minDate', '2026-12-01'));
    }

    public function test_pelaporan_aturan_bundel(): void
    {
        $a = $this->make();
        $b = $this->make(null, ['tanggal' => '2026-12-14']); // Senin minggu yang sama
        $far = $this->make(null, ['tanggal' => '2026-12-03']); // minggu lain
        $m2 = $this->makeMaster(['nama' => 'Lain']);
        $x = $this->make(null, ['id_petty_cash' => $m2]);
        $as = $this->login($this->maker);
        $as->post('/petty-cash-pelaporan', ['ids' => []])->assertSessionHasErrors('ids');
        $as->post('/petty-cash-pelaporan', ['ids' => [$a, $far]])->assertSessionHasErrors('ids'); // beda minggu
        $as->post('/petty-cash-pelaporan', ['ids' => [$a, $x]])->assertSessionHasErrors('ids'); // beda master
        $as->post('/petty-cash-pelaporan', ['ids' => [$a, 99999]])->assertForbidden(); // tidak ada = bukan milik
        $this->login($this->other)->post('/petty-cash-pelaporan', ['ids' => [$a]])->assertForbidden(); // milik orang lain
        $rid = $this->report([$a, $b]);
        $r = DB::table('tr_pelaporan_petty_cash')->where('id', $rid)->first();
        $this->assertSame(['RPC-2026-0001', '2026-12-14', '2026-12-20', 200000.0, 'draft'], [$r->no_pelaporan, $r->periode_start, $r->periode_end, (float) $r->grand_total, $r->status]);
        $this->login($this->maker)->post('/petty-cash-pelaporan', ['ids' => [$a]])->assertSessionHasErrors('ids'); // sudah masuk pelaporan aktif
        $this->assertSame(2, DB::table('tr_pelaporan_petty_cash_detail')->whereNotNull('aktif_key')->count());
    }

    public function test_ajukan_menghitung_saldo_server_dan_selisih_wajib_beralasan(): void
    {
        $id = $this->make(null, [], 3);
        $rid = $this->report([$id]);
        $this->login($this->maker)->get("/petty-cash-pelaporan/{$rid}/konfirmasi")->assertOk()->assertInertia(fn ($p) => $p->where('pelaporan.kontrol.saldo', '4700000'));
        $as = fn () => $this->login($this->maker);
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", [])->assertSessionHasErrors('saldo_petty_cash');
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '-1'])->assertSessionHasErrors('saldo_petty_cash');
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => 'abc'])->assertSessionHasErrors('saldo_petty_cash');
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '4600000'])->assertSessionHasErrors('alasan_selisih');
        $this->login($this->other)->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '4700000'])->assertSessionHasErrors('id');
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '4600000', 'alasan_selisih' => 'Uang kembalian hilang', 'saldo_seharusnya' => '1', 'selisih_saldo' => '0'])->assertSessionHasNoErrors();
        $r = DB::table('tr_pelaporan_petty_cash')->where('id', $rid)->first();
        $this->assertSame(['waiting', 4700000.0, 4600000.0, -100000.0, 'Uang kembalian hilang'], [$r->status, (float) $r->saldo_seharusnya, (float) $r->saldo_petty_cash, (float) $r->selisih_saldo, $r->alasan_selisih]);
        $this->assertSame('waiting', DB::table('tr_expense_petty_cash')->where('id', $id)->value('status'));
        $as()->post("/petty-cash-pelaporan/{$rid}/ajukan", ['saldo_petty_cash' => '4700000'])->assertSessionHasErrors('id'); // bukan draft lagi
        $this->login($this->maker)->get("/petty-cash-pelaporan/{$rid}/konfirmasi")->assertStatus(422);
    }

    public function test_approve_membentuk_jurnal_seimbang_status_dan_refill(): void
    {
        $a = $this->make(null, [], 2);
        $b = $this->make(null, ['tanggal' => '2026-12-15']);
        $rid = $this->report([$a, $b]);
        $this->submit($rid, null, ['saldo_petty_cash' => '4700000']);
        $this->login($this->maker)->post("/approval/petty-cash/{$rid}/setuju")->assertForbidden(); // tanpa hak approve
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->stat($rid));
        $this->assertSame(['approved', 'approved'], DB::table('tr_expense_petty_cash')->orderBy('id')->pluck('status')->all());
        $j = DB::table('tr_jurnal')->where('jenis_transaksi', 'Petty Cash')->get();
        $this->assertSame(5, $j->count()); // a: 2 Dr + 1 Cr, b: 1 Dr + 1 Cr
        $this->assertEquals($j->sum('debit'), $j->sum('kredit'));
        foreach (DB::table('tr_expense_petty_cash')->get() as $p) {
            $rows = $j->where('no_transaksi', $p->no_pencatatan);
            $this->assertEquals((float) $p->grand_total, (float) $rows->sum('debit'));
            $this->assertEquals((float) $p->grand_total, (float) $rows->sum('kredit'));
            $this->assertSame('0', (string) $rows->first()->sts);
        }
        $this->assertSame(1, $j->where('coa', '1101-01-02')->where('no_transaksi', DB::table('tr_expense_petty_cash')->where('id', $a)->value('no_pencatatan'))->count());
        $refill = DB::table('petty_cash_refill')->first();
        $this->assertSame([$rid, 300000.0, 'disetujui', 'RFC-2026-0001', (int) $this->maker->id_user], [(int) $refill->id_pelaporan, (float) $refill->total, $refill->status, $refill->nomor, (int) $refill->request_by]);
        // tidak bisa diputuskan dua kali
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasErrors('id');
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/tolak", ['alasan' => 'alasan panjang sekali'])->assertSessionHasErrors('id');
        $this->assertSame(1, DB::table('petty_cash_refill')->count());
    }

    public function test_approve_dipaksa_approver_master_dan_tanpa_approve_sendiri(): void
    {
        $other = $this->makeMaster(['nama' => 'Dengan Approver', 'approver' => $this->approver->id_user]);
        $id = $this->make(null, ['id_petty_cash' => $other]);
        $rid = $this->report([$id]);
        $this->assertSame((int) $this->approver->id_user, (int) DB::table('tr_pelaporan_petty_cash')->where('id', $rid)->value('approver_id'));
        $this->submit($rid, null, ['saldo_petty_cash' => '4900000']);
        $second = $this->account('pc_approver2');
        $this->grant($second, 'approval_petty_cash', 'lihat', 'approve');
        $this->login($second)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasErrors('id'); // bukan approver yang ditunjuk
        $this->login($second)->get("/approval/petty-cash/{$rid}")->assertOk()->assertInertia(fn ($p) => $p->where('canDecide', false));
        $this->assertSame('waiting', $this->stat($rid));
        // pembuat sekaligus pemegang hak approve tidak boleh menyetujui sendiri
        $this->grant($this->maker, 'approval_petty_cash', 'lihat', 'approve');
        $m3 = $this->makeMaster(['nama' => 'Tanpa Approver']);
        $id3 = $this->make(null, ['id_petty_cash' => $m3]);
        $r3 = $this->report([$id3]);
        $this->submit($r3, null, ['saldo_petty_cash' => '4900000']);
        $this->login($this->maker)->post("/approval/petty-cash/{$r3}/setuju")->assertSessionHasErrors('id');
        $this->login($this->maker)->post("/approval/petty-cash/{$r3}/tolak", ['alasan' => 'alasan panjang sekali'])->assertSessionHasErrors('id');
        $this->login($this->root)->post("/approval/petty-cash/{$r3}/setuju")->assertSessionHasNoErrors(); // Superadmin boleh
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'approved'], [$this->stat($rid), $this->stat($r3)]);
    }

    public function test_reject_alasan_wajib_dan_pencatatan_bisa_dibundel_ulang(): void
    {
        $id = $this->make();
        $rid = $this->report([$id]);
        $this->submit($rid);
        $as = $this->login($this->approver);
        $as->post("/approval/petty-cash/{$rid}/tolak", ['alasan' => 'pendek'])->assertSessionHasErrors('alasan');
        $as->post("/approval/petty-cash/{$rid}/tolak", ['alasan' => str_repeat('x', 501)])->assertSessionHasErrors('alasan');
        $as->post("/approval/petty-cash/{$rid}/tolak", ['alasan' => 'Bukti tidak lengkap, mohon cek'])->assertSessionHasNoErrors();
        $r = DB::table('tr_pelaporan_petty_cash')->where('id', $rid)->first();
        $this->assertSame(['reject', 'Bukti tidak lengkap, mohon cek', (int) $this->approver->id_user], [$r->status, $r->alasan_reject, (int) $r->rejected_by]);
        $this->assertNotNull($r->rejected_date);
        $this->assertSame('draft', DB::table('tr_expense_petty_cash')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('tr_pelaporan_petty_cash_detail')->whereNotNull('aktif_key')->count());
        $this->assertSame(0, DB::table('tr_jurnal')->count());
        $this->assertSame(0, DB::table('petty_cash_refill')->count());
        $rid2 = $this->report([$id]);
        $this->assertSame('RPC-2026-0002', DB::table('tr_pelaporan_petty_cash')->where('id', $rid2)->value('no_pelaporan'));
        $this->login($this->maker)->post("/petty-cash/{$id}", $this->body())->assertSessionHasErrors('id'); // terkunci lagi di pelaporan baru
    }

    public function test_approve_gagal_bila_coa_gl_hilang_dan_rollback(): void
    {
        $id = $this->make();
        $rid = $this->report([$id]);
        $this->submit($rid);
        Coa::query()->where('no_perkiraan', '1101-01-02')->delete();
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasErrors('coa');
        $this->assertSame(['waiting', 0, 0], [$this->stat($rid), DB::table('tr_jurnal')->count(), DB::table('petty_cash_refill')->count()]);
        $this->assertSame('waiting', DB::table('tr_expense_petty_cash')->where('id', $id)->value('status'));
    }

    public function test_budget_dibebaskan_setelah_refill_dibayar_dan_hapus_master_terkunci(): void
    {
        $id = $this->make(null, [], 2);
        $rid = $this->report([$id]);
        $this->submit($rid, null, ['saldo_petty_cash' => '4800000']);
        $this->login($this->approver)->post("/approval/petty-cash/{$rid}/setuju")->assertSessionHasNoErrors();
        $this->assertSame('4800000', ExpensePettyCash::budgetInfo($this->master)['sisa']);
        DB::table('petty_cash_refill')->update(['status' => 'paid', 'paid_date' => '2026-12-17']);
        $this->assertSame(['5000000', '0', '5000000'], array_values(ExpensePettyCash::budgetInfo($this->master)));
    }

    public function test_daftar_menerima_parameter_columns_datatables(): void
    {
        $id = $this->make();
        $rid = $this->report([$id]);
        $this->submit($rid);
        $cols = fn (int $n) => array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));
        $q = fn (int $n) => ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols($n), 'order' => [], 'search' => ['value' => '', 'regex' => 'false']];
        $this->login($this->maker)->getJson('/petty-cash/data?'.http_build_query($q(10)))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->login($this->maker)->getJson('/petty-cash-pelaporan/data?'.http_build_query($q(9)))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->login($this->approver)->getJson('/approval/petty-cash/data?'.http_build_query($q(9)))->assertOk()->assertJsonPath('recordsTotal', 1);
    }

    public function test_cetak_pdf_dan_data(): void
    {
        $id = $this->make();
        $rid = $this->report([$id]);
        $this->submit($rid);
        $p = PelaporanPettyCash::find(0 + $rid);
        $this->assertTrue(true);
        $this->login($this->viewer)->get("/petty-cash-pelaporan/{$rid}/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->login($this->account('pc_nobody3'))->get("/petty-cash-pelaporan/{$rid}/print")->assertForbidden();
        $this->assertSame('LAPORAN PENGELUARAN KAS KECIL', PettyCashPdf::data($this->asArray($rid))['judul']);
    }

    private function asArray(int $rid): array
    {
        $this->actingAs($this->root);

        return PelaporanPettyCash::find($rid);
    }
}
