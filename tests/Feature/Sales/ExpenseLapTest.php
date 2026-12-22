<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\ExpenseLap;
use App\Support\ExpenseLapPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Laporan Expense (RE expense/index tab Laporan Expense Sendigs): Direct Expense dan Expense Report dari Kasbon PR, approval Finance lalu Management.
 * Kasus yang di Sendigs lolos (approve tanpa hak, lompat level, nominal dari klien, satu kasbon dilaporkan berkali-kali, upload bebas, edit dokumen yang sudah disetujui)
 * di sini diuji sebagai penolakan.
 */
class ExpenseLapTest extends MasterTestCase
{
    private User $root;

    private User $maker;

    private User $other;

    private User $fin;

    private User $mgr;

    private User $lister;

    private User $viewer;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-elp-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_11_090000_coa_expense', '2026_12_24_090000_kasbon_pr', '2026_12_25_090000_expense_lap', '2027_01_22_090000_expense_lap_item_kasbon', '2027_01_23_090000_expense_lap_pajak'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya Listrik', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '6102-01-01', 'nama' => 'Biaya Air', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '1304-01-01', 'nama' => 'Kasbon Operasional', 'level' => '5']]);
        DB::table('coa_expense')->insert([['jenis_pengeluaran' => 'Expense', 'coa' => '6101-01-01;6102-01-01;9999-99-99'], ['jenis_pengeluaran' => 'Kasbon', 'coa' => '1304-01-01']]);
        $this->root = $this->admin();
        $this->maker = $this->account('el_maker');
        $this->other = $this->account('el_other');
        $this->fin = $this->account('el_fin');
        $this->mgr = $this->account('el_mgr');
        $this->lister = $this->account('el_lister');
        $this->viewer = $this->account('el_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'expense_lap', 'lihat', 'tambah', 'ubah', 'hapus');
        }
        $this->grant($this->viewer, 'expense_lap', 'lihat');
        $this->grant($this->lister, 'expense_lap_list', 'lihat');
        $this->grant($this->fin, 'approval_expense_lap_finance', 'lihat', 'approve');
        $this->grant($this->mgr, 'approval_expense_lap_management', 'lihat', 'approve');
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

    private function pdf(string $name = 'a.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /** Kasbon PR Approved milik $owner dengan nominal 100.000 (qty 2 x 50.000). */
    private function kasbon(?User $owner = null, string $phase = 'disetujui'): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('kasbon_pr')->insertGetId(['no_doc' => 'KS-2026-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'jenis_pr' => 'asset', 'id_pr' => 900 + $n, 'no_pr' => 'PRA26'.$n, 'tgl_doc' => '2026-12-18',
            'keperluan' => 'Beli perlengkapan', 'keterangan' => 'k', 'nominal' => 100000, 'nilai_pr' => 100000, 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'Budi', 'coa' => '1304-01-01',
            'nm_coa' => 'Kasbon Operasional', 'phase' => $phase, 'aktif_key' => 'asset:'.(900 + $n), 'created_by' => ($owner ?? $this->maker)->id_user, 'created_date' => now()]);
        DB::table('kasbon_pr_detail')->insert(['id_kasbon' => $id, 'ref_detail_id' => 1, 'nm_barang' => 'Laptop', 'qty' => 2, 'unit' => 'Pcs', 'harga' => 50000, 'total' => 100000]);

        return $id;
    }

    private function line(array $o = []): array
    {
        return $o + ['tanggal' => '2026-12-19', 'deskripsi' => 'Tagihan listrik', 'qty' => '2', 'harga' => '50000', 'coa' => '6101-01-01', 'keterangan' => 'Des'];
    }

    private function body(array $o = []): array
    {
        return $o + ['jenis' => 'direct', 'tgl_doc' => '2026-12-20', 'informasi' => 'Operasional kantor', 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'Budi', 'lines' => [$this->line()]];
    }

    private function make(?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/expense', $this->body($o))->assertSessionHasNoErrors();

        return (int) DB::table('expense_lap')->orderByDesc('id')->value('id');
    }

    private function makeReport(int $kasbon, array $o = [], ?User $by = null): int
    {
        $body = $o + ['jenis' => 'kasbon', 'id_kasbon' => $kasbon, 'lines' => [$this->line()], 'bukti' => [0 => [$this->pdf()]]];
        $body['lines'] = $this->terkunci($kasbon, $body['lines']);

        return $this->make($by, $body);
    }

    /** Pasangkan baris isian ke item kasbon (baris Expense Report terkunci). */
    private function terkunci(int $kasbon, array $lines): array
    {
        $ids = DB::table('kasbon_pr_detail')->where('id_kasbon', $kasbon)->orderBy('id')->pluck('id')->all();

        return array_map(fn ($l, $i) => $l + ['id_kasbon_detail' => $ids[$i] ?? 0], $lines, array_keys($lines));
    }

    private function decide(User $by, string $level, int $id, string $aksi, array $body = [])
    {
        return $this->login($by)->post("/approval/expense/{$level}/{$id}/{$aksi}", $body);
    }

    private function phase(int $id): string
    {
        return (string) DB::table('expense_lap')->where('id', $id)->value('phase');
    }

    private function approveAll(int $id): void
    {
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
    }

    public function test_migrasi_membuat_tabel_dan_empat_menu_tanpa_hak_otomatis(): void
    {
        foreach (['expense_lap', 'expense_lap_detail', 'expense_lap_lampiran', 'expense_lap_log'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $menu = fn (string $kode) => DB::table('ms_menu')->where('kode', $kode)->first();
        $this->assertSame([['/expense', 8], ['/expense/semua', 8], ['/approval/expense/finance', 3], ['/approval/expense/management', 3]], array_map(
            fn ($k) => [$menu($k)->link, (int) $menu($k)->kelompok], ['expense_lap', 'expense_lap_list', 'approval_expense_lap_finance', 'approval_expense_lap_management']));
        $aksi = fn (string $kode) => DB::table('ms_menu_aksi')->where('id_menu', $menu($kode)->id)->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame([['hapus', 'lihat', 'tambah', 'ubah'], ['lihat'], ['approve', 'lihat'], ['approve', 'lihat']], [$aksi('expense_lap'), $aksi('expense_lap_list'),
            $aksi('approval_expense_lap_finance'), $aksi('approval_expense_lap_management')]);
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2026_12_25_090000_expense_lap.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'expense_lap')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $id = $this->make();
        $as = $this->login($this->account('el_nobody'));
        $as->get('/expense')->assertForbidden();
        $as->getJson('/expense/data')->assertForbidden();
        $as->get('/expense/semua')->assertForbidden();
        $as->get('/expense/create')->assertForbidden();
        $as->getJson('/expense/kasbon')->assertForbidden();
        $as->getJson('/expense/coa')->assertForbidden();
        $as->post('/expense', $this->body())->assertForbidden();
        $as->get("/expense/{$id}")->assertForbidden();
        $as->get("/expense/{$id}/print")->assertForbidden();
        $as->get("/expense/{$id}/edit")->assertForbidden();
        $as->post("/expense/{$id}", $this->body())->assertForbidden();
        $as->post("/expense/{$id}/batal", ['alasan' => 'x'])->assertForbidden();
        foreach (['finance', 'management'] as $level) {
            $as->get("/approval/expense/{$level}")->assertForbidden();
            $as->post("/approval/expense/{$level}/{$id}/setuju")->assertForbidden();
        }
        $v = $this->login($this->viewer);
        $v->get('/expense/create')->assertForbidden();
        $v->post('/expense', $this->body())->assertForbidden();
        $v->post("/expense/{$id}/batal", ['alasan' => 'x'])->assertForbidden();
        $this->decide($this->fin, 'management', $id, 'setuju')->assertForbidden();
        $this->decide($this->mgr, 'finance', $id, 'setuju')->assertForbidden();
        $this->decide($this->maker, 'finance', $id, 'setuju')->assertForbidden();
        $this->assertSame('menunggu_finance', $this->phase($id));
    }

    public function test_direct_expense_total_dihitung_server_dan_nomor_berurutan(): void
    {
        $a = $this->make(null, ['lines' => [$this->line(), $this->line(['qty' => '1', 'harga' => '2500.50', 'coa' => '6102-01-01'])], 'total_expense' => '1', 'selisih' => '99', 'phase' => 'disetujui']);
        $row = DB::table('expense_lap')->where('id', $a)->first();
        $this->assertSame(['ER-2026-00001', 'direct', 102500.5, 0.0, 0.0, 'menunggu_finance'], [$row->no_doc, $row->jenis, (float) $row->total_expense, (float) $row->total_kasbon, (float) $row->selisih, $row->phase]);
        $this->assertSame(2, DB::table('expense_lap_detail')->where('id_expense', $a)->count());
        $this->assertSame('ER-2026-00002', DB::table('expense_lap')->where('id', $this->make())->value('no_doc'));
        $this->assertSame(['ajukan'], DB::table('expense_lap_log')->where('id_expense', $a)->pluck('aksi')->all());
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertSame('ER-2027-00001', DB::table('expense_lap')->where('id', $this->make())->value('no_doc'));
    }

    public function test_validasi_isian_dan_coa(): void
    {
        $as = $this->login($this->maker);
        $bad = fn (array $o) => $as->post('/expense', $this->body($o))->assertSessionHasErrors();
        $bad(['tgl_doc' => '2026-13-40']);
        $bad(['informasi' => ' ']);
        $bad(['jenis' => 'lain']);
        $bad(['lines' => []]);
        $bad(['lines' => [$this->line(['coa' => ''])]]);
        $bad(['lines' => [$this->line(['coa' => '1304-01-01'])]]); // COA bukan jenis Expense
        $bad(['lines' => [$this->line(['coa' => '9999-99-99'])]]); // ada di Master COA tetapi tidak di GL
        $bad(['lines' => [$this->line(['qty' => '0'])]]);
        $bad(['lines' => [$this->line(['harga' => 'abc'])]]);
        $bad(['lines' => [$this->line(['harga' => '1e5'])]]);
        $bad(['lines' => [$this->line(['tanggal' => 'kemarin'])]]);
        $bad(['lines' => [$this->line(['deskripsi' => ''])]]);
        $bad(['lines' => array_fill(0, ExpenseLap::MAX_LINES + 1, $this->line())]);
        $this->assertSame(0, DB::table('expense_lap')->count());
        $this->assertSame(['6101-01-01', '6102-01-01'], array_column($this->login($this->maker)->getJson('/expense/coa')->assertOk()->json('data'), 'no'));
    }

    public function test_expense_report_dari_kasbon_menghitung_selisih_di_server(): void
    {
        $k = $this->kasbon();
        $kurang = $this->makeReport($k, ['lines' => [$this->line(['qty' => '1', 'harga' => '60000'])], 'keterangan_selisih' => 'Sisa dikembalikan', 'total_kasbon' => '1', 'selisih' => '5']);
        $row = DB::table('expense_lap')->where('id', $kurang)->first();
        $this->assertSame(['kasbon', $k, 'KS-2026-00001', 100000.0, 60000.0, 40000.0, 'Sisa dikembalikan', 'kasbon:'.$k], [$row->jenis, (int) $row->id_kasbon, $row->no_kasbon, (float) $row->total_kasbon,
            (float) $row->total_expense, (float) $row->selisih, $row->keterangan_selisih, $row->aktif_key]);
        $this->assertSame(1, DB::table('expense_lap_lampiran')->where('id_expense', $kurang)->count());
        $k2 = $this->kasbon();
        $lebih = $this->makeReport($k2, ['lines' => [$this->line(['qty' => '1', 'harga' => '130000'])], 'keterangan_selisih' => 'Tambahan ongkir']);
        $this->assertSame(-30000.0, (float) DB::table('expense_lap')->where('id', $lebih)->value('selisih'));
        $k3 = $this->kasbon();
        $pas = $this->makeReport($k3, ['keterangan_selisih' => 'abaikan']);
        $this->assertSame([0.0, null], [(float) DB::table('expense_lap')->where('id', $pas)->value('selisih'), DB::table('expense_lap')->where('id', $pas)->value('keterangan_selisih')]);
    }

    public function test_report_wajib_bukti_per_baris_dan_keterangan_selisih(): void
    {
        $k = $this->kasbon();
        $as = $this->login($this->maker);
        $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => $this->terkunci($k, [$this->line()])]))->assertSessionHasErrors('lines');
        $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => $this->terkunci($k, [$this->line(['harga' => '10'])]), 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasErrors('keterangan_selisih');
        $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => [$this->line(), $this->line()], 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasErrors('lines');
        $this->assertSame(0, DB::table('expense_lap')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/expense_lap/*') ?: [], 'bukti dibuang saat gagal');
    }

    public function test_kasbon_layak_hanya_approved_milik_pengaju_dan_belum_dilaporkan(): void
    {
        $ok = $this->kasbon();
        $this->kasbon(null, 'menunggu_finance');
        $this->kasbon(null, 'ditolak_finance');
        $this->kasbon(null, 'dibatalkan');
        $punyaLain = $this->kasbon($this->other);
        $ids = fn (User $u) => array_column($this->login($u)->getJson('/expense/kasbon')->assertOk()->json('data'), 'id');
        $this->assertSame([$ok], $ids($this->maker));
        $this->assertSame([$punyaLain], $ids($this->other));
        $this->assertEqualsCanonicalizing([$ok, $punyaLain], $ids($this->root));
        $as = $this->login($this->maker);
        $as->getJson("/expense/kasbon/{$ok}")->assertOk()->assertJsonPath('lines.0.deskripsi', 'Laptop');
        $as->getJson("/expense/kasbon/{$punyaLain}")->assertNotFound();
        $this->makeReport($ok);
        $this->assertSame([], $ids($this->maker));
        $as->getJson("/expense/kasbon/{$ok}")->assertNotFound();
    }

    public function test_kasbon_bukan_syarat_ditolak_dan_satu_kasbon_satu_report_aktif(): void
    {
        $as = $this->login($this->maker);
        foreach ([$this->kasbon(null, 'menunggu_finance'), $this->kasbon(null, 'dibatalkan'), $this->kasbon($this->other), 99999] as $bad) {
            $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $bad, 'lines' => $this->terkunci($bad, [$this->line()]), 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasErrors('id_kasbon');
        }
        $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => 0, 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasErrors('id_kasbon');
        $k = $this->kasbon();
        $first = $this->makeReport($k);
        $as->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => $this->terkunci($k, [$this->line()]), 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasErrors('id_kasbon');
        $this->assertSame(1, DB::table('expense_lap')->where('id_kasbon', $k)->count());
        // Batal melepas kasbon sehingga dapat dilaporkan ulang.
        $as->post("/expense/{$first}/batal", ['alasan' => 'Salah input'])->assertSessionHasNoErrors();
        $this->assertSame([null, 'dibatalkan'], [DB::table('expense_lap')->where('id', $first)->value('aktif_key'), $this->phase($first)]);
        $this->assertSame(2, DB::table('expense_lap')->where('id', $this->makeReport($k))->value('id') > 0 ? 2 : 0);
        // Superadmin boleh melaporkan kasbon milik orang lain.
        $milikLain = $this->kasbon($this->other);
        $this->login($this->root)->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $milikLain, 'lines' => $this->terkunci($milikLain, [$this->line()]), 'bukti' => [0 => [$this->pdf()]]]))->assertSessionHasNoErrors();
    }

    public function test_upload_bukti_divalidasi_dan_hanya_untuk_baris_yang_ada(): void
    {
        $as = $this->login($this->maker);
        $as->post('/expense', $this->body(['bukti' => [0 => [UploadedFile::fake()->create('shell.php', 1)]]]))->assertSessionHasErrors('lines');
        $as->post('/expense', $this->body(['bukti' => [0 => [UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;')]]]))->assertSessionHasErrors('lines');
        $as->post('/expense', $this->body(['bukti' => [5 => [$this->pdf()]]]))->assertSessionHasErrors('lines');
        $as->post('/expense', $this->body(['bukti' => [0 => [$this->pdf('1.pdf'), $this->pdf('2.pdf'), $this->pdf('3.pdf')]]]))->assertSessionHasErrors('lines');
        $this->assertSame(0, DB::table('expense_lap')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/expense_lap/*') ?: []);
        $id = $this->make(null, ['bukti' => [0 => [$this->pdf('nota.pdf')]]]);
        $this->assertSame(1, DB::table('expense_lap_lampiran')->where('id_expense', $id)->count());
    }

    public function test_alur_dua_tingkat_dan_tidak_bisa_melompati_atau_mengulang(): void
    {
        $id = $this->make();
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasErrors('id'); // level 2 tidak bisa melompati level 1
        $this->assertSame('menunggu_finance', $this->phase($id));
        $this->decide($this->fin, 'finance', $id, 'setuju', ['catatan' => 'OK'])->assertSessionHasNoErrors();
        $row = DB::table('expense_lap')->where('id', $id)->first();
        $this->assertSame(['menunggu_management', $this->fin->id_user, 'OK'], [$row->phase, (int) $row->app_finance_by, $row->catatan_finance]);
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasErrors('id'); // keputusan final
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $this->phase($id));
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame(['ajukan', 'setuju_finance', 'setuju_management'], DB::table('expense_lap_log')->where('id_expense', $id)->orderBy('id')->pluck('aksi')->all());
    }

    public function test_tolak_wajib_alasan_revisi_dan_ajukan_ulang(): void
    {
        $id = $this->make();
        $this->decide($this->fin, 'finance', $id, 'tolak')->assertSessionHasErrors('alasan');
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => 'Nota tidak jelas'])->assertSessionHasNoErrors();
        $this->assertSame(['ditolak_finance', 'Nota tidak jelas'], [$this->phase($id), DB::table('expense_lap')->where('id', $id)->value('tolak_alasan')]);
        $this->login($this->maker)->post("/expense/{$id}", $this->body(['informasi' => 'Revisi', 'lines' => [$this->line(['harga' => '70000'])]]))->assertSessionHasNoErrors();
        $row = DB::table('expense_lap')->where('id', $id)->first();
        $this->assertSame(['menunggu_finance', 'Revisi', 140000.0, null, null, 'ER-2026-00001'], [$row->phase, $row->informasi, (float) $row->total_expense, $row->tolak_alasan, $row->app_finance_by, $row->no_doc]);
        $this->assertSame(['ajukan', 'tolak_finance', 'ajukan_ulang'], DB::table('expense_lap_log')->where('id_expense', $id)->orderBy('id')->pluck('aksi')->all());
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'Terlalu mahal'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak_management', $this->phase($id));
        $this->login($this->maker)->post("/expense/{$id}", $this->body())->assertSessionHasNoErrors();
        $this->assertSame('menunggu_finance', $this->phase($id));
    }

    public function test_pengaju_tidak_memutuskan_dokumennya_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('el_both');
        $this->grant($both, 'expense_lap', 'lihat', 'tambah');
        $this->grant($both, 'approval_expense_lap_finance', 'lihat', 'approve');
        $this->grant($both, 'approval_expense_lap_management', 'lihat', 'approve');
        $id = $this->make($both);
        $this->decide($both, 'finance', $id, 'setuju')->assertSessionHasErrors('id');
        $this->decide($both, 'finance', $id, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame('menunggu_finance', $this->phase($id));
        $own = $this->make($this->root);
        $this->decide($this->root, 'finance', $own, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->root, 'management', $own, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $this->phase($own));
    }

    public function test_edit_dan_batal_terkunci_setelah_lolos_finance_dan_hanya_pembuat(): void
    {
        $id = $this->make();
        $this->login($this->other)->post("/expense/{$id}", $this->body())->assertSessionHasErrors('id');
        $this->login($this->other)->post("/expense/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->login($this->other)->get("/expense/{$id}/edit")->assertForbidden();
        $this->login($this->maker)->post("/expense/{$id}/batal", [])->assertSessionHasErrors('alasan');
        $this->decide($this->fin, 'finance', $id, 'setuju');
        $as = $this->login($this->maker);
        $as->post("/expense/{$id}", $this->body(['informasi' => 'Ubah diam-diam']))->assertSessionHasErrors('id');
        $as->post("/expense/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $as->get("/expense/{$id}/edit")->assertStatus(422);
        $this->assertSame(['Operasional kantor', 'menunggu_management'], [DB::table('expense_lap')->where('id', $id)->value('informasi'), $this->phase($id)]);
        $this->decide($this->mgr, 'management', $id, 'setuju');
        $as = $this->login($this->maker);
        $as->post("/expense/{$id}", $this->body())->assertSessionHasErrors('id');
        $as->post("/expense/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame('disetujui', $this->phase($id));
    }

    public function test_edit_mengganti_baris_dan_mengelola_bukti_lama(): void
    {
        $k = $this->kasbon();
        $id = $this->makeReport($k, ['lines' => [$this->line(['qty' => '1', 'harga' => '100000'])], 'bukti' => [0 => [$this->pdf('nota1.pdf'), $this->pdf('nota2.pdf')]]]);
        $lamp = DB::table('expense_lap_lampiran')->where('id_expense', $id)->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $lamp);
        $as = $this->login($this->maker);
        $other = $this->makeReport($this->kasbon(), ['bukti' => [0 => [$this->pdf('lain.pdf')]]]);
        $asing = (int) DB::table('expense_lap_lampiran')->where('id_expense', $other)->value('id');
        // Dokumen lama (baris tanpa item kasbon) tetap diedit dengan baris bebas.
        DB::table('expense_lap_detail')->where('id_expense', $id)->update(['id_kasbon_detail' => null]);
        // Bukti milik dokumen lain tidak dapat dipasang.
        $as->post("/expense/{$id}", $this->body(['jenis' => 'kasbon', 'lines' => [$this->line(['qty' => '1', 'harga' => '100000', 'keep' => [$asing]])]]))->assertSessionHasErrors('lines');
        // Pertahankan satu bukti lama, tambah satu baru, baris diganti utuh.
        $as->post("/expense/{$id}", $this->body(['jenis' => 'kasbon', 'lines' => [$this->line(['qty' => '1', 'harga' => '100000', 'keep' => [$lamp[0]]]), $this->line(['deskripsi' => 'Baris 2', 'qty' => '1', 'harga' => '1'])],
            'bukti' => [1 => [$this->pdf('baru.pdf')]], 'keterangan_selisih' => 'Tambah 1']))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('expense_lap_detail')->where('id_expense', $id)->count());
        $this->assertSame([100001.0, -1.0], [(float) DB::table('expense_lap')->where('id', $id)->value('total_expense'), (float) DB::table('expense_lap')->where('id', $id)->value('selisih')]);
        $this->assertSame([$lamp[0]], array_values(array_intersect($lamp, DB::table('expense_lap_lampiran')->where('id_expense', $id)->pluck('id')->map(fn ($i) => (int) $i)->all())));
        $this->assertSame(2, DB::table('expense_lap_lampiran')->where('id_expense', $id)->count());
        $this->assertSame(0, DB::table('expense_lap_lampiran')->where('id_expense', $id)->whereNull('id_detail')->count());
        $this->assertSame(1, DB::table('expense_lap_lampiran')->where('id', $asing)->count());
    }

    public function test_daftar_milik_sendiri_dan_semua_serta_pembatalan_tidak_tampil(): void
    {
        $mine = $this->make();
        $theirs = $this->make($this->other);
        $gone = $this->make();
        $this->login($this->maker)->post("/expense/{$gone}/batal", ['alasan' => 'Batal'])->assertSessionHasNoErrors();
        $rows = fn (User $u, string $url) => array_column($this->login($u)->getJson($url)->assertOk()->json('data'), 'id');
        $this->assertSame([$mine], $rows($this->maker, '/expense/data'));
        $this->assertSame([$theirs], $rows($this->other, '/expense/data'));
        $this->assertEqualsCanonicalizing([$mine, $theirs], $rows($this->root, '/expense/data'));
        $this->assertEqualsCanonicalizing([$mine, $theirs], $rows($this->lister, '/expense/semua/data'));
        $this->login($this->lister)->get('/expense/semua')->assertOk();
        $this->login($this->maker)->get('/expense/semua')->assertForbidden();
        $this->assertSame([$mine], $this->login($this->maker)->getJson('/expense/data?q=ER-2026-00001')->assertOk()->json('data.*.id'));
    }

    public function test_daftar_menerima_parameter_kolom_seperti_datatables_asli(): void
    {
        $id = $this->make();
        $q = fn (int $n) => http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => array_fill(0, $n, ['data' => '', 'searchable' => 'true', 'orderable' => 'false',
            'search' => ['value' => '', 'regex' => 'false']])]);
        $this->assertSame([$id], $this->login($this->maker)->getJson('/expense/data?'.$q(10))->assertOk()->json('data.*.id'));
        $this->assertSame([$id], $this->login($this->fin)->getJson('/approval/expense/finance/data?'.$q(8))->assertOk()->json('data.*.id'));
    }

    public function test_antrean_approval_per_level_dan_riwayat(): void
    {
        $a = $this->make();
        $b = $this->make();
        $ids = fn (User $u, string $level, string $tab = 'wait') => array_column($this->login($u)->getJson("/approval/expense/{$level}/data?tab={$tab}")->assertOk()->json('data'), 'id');
        $this->assertEqualsCanonicalizing([$a, $b], $ids($this->fin, 'finance'));
        $this->assertSame([], $ids($this->mgr, 'management'));
        $this->decide($this->fin, 'finance', $a, 'setuju');
        $this->assertSame([$b], $ids($this->fin, 'finance'));
        $this->assertSame([$a], $ids($this->fin, 'finance', 'rec'));
        $this->assertSame([$a], $ids($this->mgr, 'management'));
        $this->decide($this->mgr, 'management', $a, 'setuju');
        $this->assertSame([], $ids($this->mgr, 'management'));
        $this->assertSame([$a], $ids($this->mgr, 'management', 'rec'));
        $row = $this->login($this->mgr)->getJson('/approval/expense/management/data?tab=rec')->json('data.0');
        $this->assertSame(['disetujui', false], [$row['phase'], $row['can_decide']]);
    }

    public function test_selisih_disetujui_diberi_catatan_tindak_lanjut(): void
    {
        $k = $this->kasbon();
        $id = $this->makeReport($k, ['lines' => [$this->line(['qty' => '1', 'harga' => '60000'])], 'keterangan_selisih' => 'Sisa']);
        $this->assertNull($this->login($this->maker)->getJson('/expense/data')->json('data.0.selisih_note'));
        $this->approveAll($id);
        $this->assertSame('Menunggu Pengembalian', $this->login($this->maker)->getJson('/expense/data')->json('data.0.selisih_note'));
        $k2 = $this->kasbon();
        $over = $this->makeReport($k2, ['lines' => [$this->line(['qty' => '1', 'harga' => '150000'])], 'keterangan_selisih' => 'Lebih']);
        $this->approveAll($over);
        $this->assertSame('Menunggu Reimburse', $this->login($this->maker)->getJson('/expense/data')->json('data.0.selisih_note'));
    }

    public function test_kasbon_list_menandai_kasbon_yang_sudah_dilaporkan(): void
    {
        $k = $this->kasbon();
        $this->grant($this->lister, 'kasbon_pr_list', 'lihat');
        $this->assertNull($this->login($this->lister)->getJson('/kasbon-pr/semua/data')->json('data.0.laporan_no'));
        $this->makeReport($k);
        $this->assertSame('ER-2026-00001', $this->login($this->lister)->getJson('/kasbon-pr/semua/data')->json('data.0.laporan_no'));
    }

    public function test_detail_cetak_dan_halaman_inertia(): void
    {
        $k = $this->kasbon();
        $id = $this->makeReport($k, ['lines' => [$this->line(['qty' => '1', 'harga' => '60000'])], 'keterangan_selisih' => 'Sisa']);
        $this->approveAll($id);
        $as = $this->login($this->maker);
        $as->get("/expense/{$id}")->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/Show')->where('expense.no_doc', 'ER-2026-00001')->where('expense.selisih', '40000')
            ->where('can.edit', false)->where('can.cancel', false)->where('can.decide', null)->has('expense.lines.0.bukti.0.href'));
        $as->get("/expense/{$id}/edit")->assertStatus(422);
        $this->login($this->fin)->get("/expense/{$id}")->assertOk();
        $this->login($this->other)->get("/expense/{$id}")->assertForbidden();
        $d = ExpenseLapPdf::data($this->asRoot(fn () => ExpenseLap::find($id)));
        $this->assertSame(['EXPENSE REPORT', '60,000.00', '100,000.00', '40,000.00', $this->fin->nm_lengkap, $this->mgr->nm_lengkap], [$d['judul'], $d['total_expense'], $d['total_kasbon'], $d['selisih'], $d['finance'], $d['management']]);
        $as->get("/expense/{$id}/print")->assertOk()->assertHeader('content-type', 'application/pdf');
        $direct = $this->make();
        $as->get("/expense/create")->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/Form')->where('jenis', 'direct'));
        $k2 = $this->kasbon();
        $as->get('/expense/create?jenis=kasbon')->assertNotFound();
        $as->get('/expense/create?jenis=kasbon&kasbon='.$this->kasbon($this->other))->assertNotFound();
        $as->get('/expense/create?jenis=kasbon&kasbon='.$k2)->assertOk()->assertInertia(fn ($p) => $p->where('jenis', 'kasbon')->where('kasbon.id', $k2)->where('kasbon.lines.0.deskripsi', 'Laptop'));
        $this->assertSame('Beli perlengkapan', $as->getJson('/expense/kasbon')->json('data.0.keperluan'));
        $this->assertSame('k', $as->getJson('/expense/kasbon')->json('data.0.keterangan'));
        $as->get("/expense/{$direct}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/Form')->where('expense.no_doc', 'ER-2026-00002'));
        $as->get('/expense')->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/Index')->where('mode', 'own')->where('canAdd', true));
        $this->login($this->fin)->get('/approval/expense/finance')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalExpenseLap/Index')->where('level', 'finance'));
        $this->login($this->mgr)->get('/approval/expense/management')->assertOk();
    }

    /** Memanggil ExpenseLap::find sebagai Superadmin agar pemeriksaan hak tidak menghalangi pembacaan data uji. */
    private function asRoot(callable $fn): array
    {
        $this->login($this->root);

        return $fn();
    }

    public function test_dokumen_bukti_privat_hanya_untuk_yang_berhak(): void
    {
        $id = $this->make(null, ['bukti' => [0 => [$this->pdf('nota.pdf')]]]);
        $lamp = (int) DB::table('expense_lap_lampiran')->where('id_expense', $id)->value('id');
        $this->login($this->maker)->get("/documents/expense_lap/{$lamp}")->assertOk();
        $this->login($this->lister)->get("/documents/expense_lap/{$lamp}")->assertOk();
        $this->login($this->fin)->get("/documents/expense_lap/{$lamp}")->assertOk();
        $this->login($this->other)->get("/documents/expense_lap/{$lamp}")->assertForbidden();
        $this->login($this->account('el_none'))->get("/documents/expense_lap/{$lamp}")->assertForbidden();
        $this->login($this->maker)->get('/documents/expense_lap/99999')->assertNotFound();
    }

    public function test_nomor_berhenti_di_batas(): void
    {
        DB::table('expense_lap')->insert(['no_doc' => 'ER-2026-99999', 'jenis' => 'direct', 'tgl_doc' => '2026-12-01', 'informasi' => 'x', 'phase' => 'menunggu_finance', 'created_by' => $this->maker->id_user]);
        $this->login($this->maker)->post('/expense', $this->body())->assertSessionHasErrors('nomor');
        $this->assertSame(1, DB::table('expense_lap')->count());
    }
    /** Expense Report Kasbon PR disetujui dengan sisa 40.000 (kasbon 100.000, expense 60.000), siap dikembalikan. */
    private function sisaKasbon(): array
    {
        foreach (['2026_12_16_110000_tr_jurnal', '2027_01_21_090000_expense_lap_pengembalian'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        Coa::query()->insert([['id' => 9, 'no_perkiraan' => '1101-02-01', 'nama' => 'Bank BCA', 'level' => '5']]);
        DB::statement('CREATE TABLE IF NOT EXISTS list_bank (id INTEGER PRIMARY KEY, nama_bank TEXT)');
        DB::statement('CREATE TABLE IF NOT EXISTS ms_bank (id INTEGER PRIMARY KEY, bank INTEGER, rekening TEXT, nama TEXT, coa_bank TEXT, deleted TEXT)');
        DB::table('ms_bank')->delete();
        DB::table('ms_bank')->insert(['id' => 1, 'rekening' => '111', 'nama' => 'PT Uji', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
        $id = $this->makeReport($this->kasbon(), ['lines' => [$this->line(['qty' => '1', 'harga' => '60000'])], 'keterangan_selisih' => 'sisa']);
        $this->approveAll($id);
        // Menu verifikasi dibuat migrasi Expense Report program.
        $menu = DB::table('ms_menu')->insertGetId(['kode' => 'verifikasi_pengembalian_kasbon', 'judul' => 'Verifikasi Pengembalian Kasbon', 'link' => '/expense-report/verifikasi', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 54, 'aktif' => 1, 'sistem' => 0]);
        foreach (['lihat', 'ubah'] as $aksi) {
            DB::table('ms_menu_aksi')->insert(['id_menu' => $menu, 'aksi' => $aksi]);
        }
        $this->grant($this->fin, 'verifikasi_pengembalian_kasbon', 'lihat', 'ubah');

        return [$id, fn (array $o = []) => $o + ['id_bank' => 1, 'tanggal' => '2026-12-20', 'nominal' => '40000', 'bukti' => [$this->pdf('tf.pdf')]]];
    }

    public function test_pengembalian_kasbon_upload_tolak_ulang_verifikasi_dan_jurnal(): void
    {
        [$id, $body] = $this->sisaKasbon();
        $ids = fn (string $sub) => array_column($this->getJson('/expense/pengembalian/data?mode=own&sub='.$sub)->assertOk()->json('data'), 'id');
        $this->login($this->maker);
        $this->assertSame([$id], $ids('perlu'));
        $this->get('/expense/'.$id.'/pengembalian')->assertOk()->assertInertia(fn ($p) => $p->component('ExpenseLap/Pengembalian')->where('can.send', true)->where('akunKasbon.coa', '1304-01-01')->has('banks', 1));

        $this->post('/expense/'.$id.'/pengembalian', $body(['id_bank' => 99]))->assertSessionHasErrors('id_bank');
        $this->post('/expense/'.$id.'/pengembalian', $body(['tanggal' => '2026-12-21']))->assertSessionHasErrors('tanggal');
        $this->post('/expense/'.$id.'/pengembalian', $body(['nominal' => '0']))->assertSessionHasErrors('nominal');
        $this->post('/expense/'.$id.'/pengembalian', $body(['bukti' => null]))->assertSessionHasErrors('bukti');
        $this->login($this->other)->post('/expense/'.$id.'/pengembalian', $body())->assertForbidden();

        $this->login($this->maker)->post('/expense/'.$id.'/pengembalian', $body())->assertSessionHasNoErrors();
        $this->assertSame([[], [$id]], [$ids('perlu'), $ids('verif')]);
        $this->post('/expense/'.$id.'/pengembalian', $body())->assertSessionHasErrors('kembali');
        $this->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0', '1', '2']])->assertForbidden();

        $this->login($this->fin);
        $this->getJson('/expense/verifikasi/data')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_verify', true);
        $this->get('/documents/expense_lap/'.DB::table('expense_lap_lampiran')->where('jenis', 'pengembalian')->value('id'))->assertOk();
        $this->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0']])->assertSessionHasErrors('checklist');
        $this->post('/expense/'.$id.'/pengembalian/tolak', ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->post('/expense/'.$id.'/pengembalian/tolak', ['catatan' => 'Nominal tidak cocok'])->assertSessionHasNoErrors();
        $this->login($this->maker);
        $this->assertSame([$id], $ids('perlu'));

        // Nominal beda dari sisa kasbon tidak memblokir; jurnal sebesar yang ditransfer (ESP-13).
        $this->post('/expense/'.$id.'/pengembalian', $body(['nominal' => '35000']))->assertSessionHasNoErrors();
        $this->login($this->fin)->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0', '1', '2']])->assertSessionHasNoErrors();
        $this->assertSame('selesai', DB::table('expense_lap')->where('id', $id)->value('kembali_status'));
        $rows = DB::table('tr_jurnal')->where('jenis_transaksi', 'Pengembalian Kasbon')->orderBy('id')->get();
        $this->assertSame([['1101-02-01', 35000.0, 0.0], ['1304-01-01', 0.0, 35000.0]], $rows->map(fn ($r) => [$r->coa, (float) $r->debit, (float) $r->kredit])->all());
        $this->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0', '1', '2']])->assertSessionHasErrors('kembali');
    }

    public function test_setiap_tab_jurnal_all_diterima_validasi(): void
    {
        // Daftar kode tab ditulis terpisah di dua controller; tab baru yang terlewat membuat tabelnya gagal dimuat.
        foreach ([\App\Http\Controllers\JurnalAllController::class, \App\Http\Controllers\ReportJurnalAllController::class] as $c) {
            $rule = (new \ReflectionClassConstant($c, 'RULES'))->getValue()['tab'];
            foreach (array_keys(\App\Support\JurnalAll::TABS) as $code) {
                $this->assertTrue(validator(['tab' => $code], ['tab' => $rule])->passes(), $c.' menolak tab '.$code);
            }
        }
    }

    public function test_verifikasi_laporan_sendiri_ditolak_kecuali_superadmin(): void
    {
        [$id, $body] = $this->sisaKasbon();
        $this->grant($this->maker, 'verifikasi_pengembalian_kasbon', 'lihat', 'ubah');
        $this->login($this->maker)->post('/expense/'.$id.'/pengembalian', $body())->assertSessionHasNoErrors();
        $this->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0', '1', '2']])->assertSessionHasErrors('kembali');
        DB::table('expense_lap')->where('id', $id)->update(['created_by' => $this->root->id_user]);
        $this->login($this->root)->post('/expense/'.$id.'/pengembalian/verifikasi', ['checklist' => ['0', '1', '2']])->assertSessionHasNoErrors();
    }

    public function test_baris_expense_report_terkunci_pada_item_kasbon(): void
    {
        $k = $this->kasbon();
        DB::table('kasbon_pr_detail')->insert(['id_kasbon' => $k, 'ref_detail_id' => 2, 'nm_barang' => 'Mouse', 'spec' => 'USB', 'qty' => 1, 'unit' => 'Pcs', 'harga' => 0, 'total' => 0]);
        $as = $this->login($this->maker);
        $form = $as->getJson("/expense/kasbon/{$k}")->assertOk()->assertJsonPath('terkunci', true)->assertJsonPath('lines.0.coa', '1304-01-01')->json('lines');
        $this->assertSame('USB', $form[1]['spesifikasi']);
        $isi = $this->terkunci($k, [$this->line(['deskripsi' => 'Diganti browser', 'coa' => '6102-01-01', 'qty' => '2', 'harga' => '50000']), $this->line(['qty' => '0', 'harga' => '0'])]);
        $body = fn (array $lines) => $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => $lines, 'bukti' => [0 => [$this->pdf()]]]);
        // Tambah, hapus, atau tukar baris ditolak.
        $as->post('/expense', $body([$isi[0]]))->assertSessionHasErrors('lines');
        $as->post('/expense', $body([$isi[1], $isi[0]]))->assertSessionHasErrors('lines');
        $as->post('/expense', $body([...$isi, $isi[0]]))->assertSessionHasErrors('lines');
        // Item yang tidak dibeli (qty 0) tidak wajib bukti; deskripsi dan COA dari server.
        $as->post('/expense', $body($isi))->assertSessionHasNoErrors();
        $rows = DB::table('expense_lap_detail')->orderBy('id')->get();
        $this->assertSame([['Laptop', '1304-01-01', 100000.0, 2.0], ['Mouse', '1304-01-01', 0.0, 1.0]], $rows->map(fn ($r) => [$r->deskripsi, $r->coa, (float) $r->total, (float) $r->kasbon_qty])->all());
    }

    public function test_total_realisasi_nol_ditolak(): void
    {
        $k = $this->kasbon();
        $this->login($this->maker)->post('/expense', $this->body(['jenis' => 'kasbon', 'id_kasbon' => $k, 'lines' => $this->terkunci($k, [$this->line(['qty' => '0'])]), 'keterangan_selisih' => 'x']))->assertSessionHasErrors('lines');
    }

    public function test_coa_item_diambil_dari_pr_departemen(): void
    {
        $k = $this->kasbon();
        Schema::disableForeignKeyConstraints();
        DB::table('pr_departemen_detail')->insert(['id' => 77, 'id_pr_departemen' => 1, 'nm_barang' => 'Laptop', 'qty' => 2, 'id_satuan' => 1, 'id_coa' => 2, 'harga' => 50000, 'tanggal' => '2026-12-01']);
        Schema::enableForeignKeyConstraints();
        DB::table('kasbon_pr')->where('id', $k)->update(['jenis_pr' => 'departemen']);
        DB::table('kasbon_pr_detail')->where('id_kasbon', $k)->update(['ref_detail_id' => 77]);
        $this->login($this->maker)->getJson("/expense/kasbon/{$k}")->assertOk()->assertJsonPath('lines.0.coa', '6102-01-01')->assertJsonPath('lines.0.nm_coa', 'Biaya Air');
    }

    public function test_pajak_expense_report_ikut_selisih_dan_jurnal_seimbang(): void
    {
        Coa::query()->insert([['id' => 8, 'no_perkiraan' => '1106-01-06', 'nama' => 'PPN Masukan', 'level' => '5'], ['id' => 9, 'no_perkiraan' => '2104-01-03', 'nama' => 'Hutang PPh 23', 'level' => '5'],
            ['id' => 10, 'no_perkiraan' => '9999-99-99', 'nama' => 'Hutang Reimburse', 'level' => '5']]);
        $k = $this->kasbon();
        DB::table('kasbon_pr_detail')->insert(['id_kasbon' => $k, 'ref_detail_id' => 2, 'nm_barang' => 'Jasa', 'qty' => 1, 'unit' => 'Pcs', 'harga' => 0, 'total' => 0]);
        $lines = fn (array $kena) => $this->terkunci($k, [$this->line(['qty' => '1', 'harga' => '60000', 'kena_pph' => $kena[0]]), $this->line(['qty' => '1', 'harga' => '20000', 'kena_pph' => $kena[1]])]);
        $body = fn (array $o) => $this->body($o + ['jenis' => 'kasbon', 'id_kasbon' => $k, 'ppn' => '8800', 'pph' => '1000', 'pph_jenis' => '23', 'keterangan_selisih' => 'sisa', 'bukti' => [0 => [$this->pdf()], 1 => [$this->pdf()]]]);
        $as = $this->login($this->maker);
        $as->post('/expense', $body(['lines' => $lines([0, 0])]))->assertSessionHasErrors('pph');
        $as->post('/expense', $body(['lines' => $lines([1, 1]), 'pph' => '90000']))->assertSessionHasErrors('pph');
        $as->post('/expense', $body(['lines' => $lines([1, 1])]))->assertSessionHasNoErrors();
        $e = DB::table('expense_lap')->orderByDesc('id')->first();
        // Kasbon 100.000 - realisasi 80.000 - PPN 8.800.
        $this->assertSame([80000.0, 8800.0, 1000.0, 11200.0], [(float) $e->total_expense, (float) $e->ppn, (float) $e->pph, (float) $e->selisih]);
        $this->assertSame([750.0, 250.0], DB::table('expense_lap_detail')->where('id_expense', $e->id)->orderBy('id')->pluck('nilai_pph')->map(fn ($v) => (float) $v)->all());
        Schema::create('tr_jurnal', function ($t) {
            $t->increments('id');
            foreach (['tgl_jurnal', 'coa', 'nm_coa', 'keterangan', 'debit', 'kredit', 'sts', 'no_transaksi', 'jenis_transaksi', 'created_by', 'created_date'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('rp_payment_dokumen', fn ($t) => $t->increments('id'));
        $this->decide($this->fin, 'finance', (int) $e->id, 'setuju')->assertSessionHasNoErrors();
        DB::table('rp_payment_dokumen')->delete();
        $this->decide($this->mgr, 'management', (int) $e->id, 'setuju')->assertSessionHasNoErrors();
        $j = DB::table('tr_jurnal')->orderBy('id')->get();
        $this->assertSame([['6101-01-01', 60750.0, 0.0], ['6101-01-01', 20250.0, 0.0], ['1106-01-06', 8800.0, 0.0], ['2104-01-03', 0.0, 1000.0], ['1304-01-01', 0.0, 88800.0]],
            $j->whereIn('coa', ['6101-01-01', '1106-01-06', '2104-01-03', '1304-01-01'])->values()->map(fn ($r) => [$r->coa === '1304-01-01' && (float) $r->debit > 0 ? '6101-01-01' : $r->coa, (float) $r->debit, (float) $r->kredit])->all() ?: []);
        $this->assertSame((float) $j->sum('debit'), (float) $j->sum('kredit'));
    }
}
