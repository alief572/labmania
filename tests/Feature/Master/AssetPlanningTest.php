<?php

namespace Tests\Feature\Master;

use App\Models\User;
use App\Support\Coa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asset Planning (RE asset_planning Sendigs): rencana pembelian asset, approval Finance (level 1) dan Management (level 2). Kasus yang di Sendigs lolos
 * (approve tanpa hak, lompat level, edit setelah lolos Finance, nm_coa dari klien, nomor ganda) di sini diuji sebagai penolakan.
 */
class AssetPlanningTest extends MasterTestCase
{
    private int $dept;

    private User $root;

    private User $maker;

    private User $other;

    private User $fin;

    private User $mgr;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_11_090000_coa_expense.php'))->up();
        (require base_path('database/migrations/2026_12_21_090000_asset_planning.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '1501-01-01', 'nama' => 'Peralatan Kantor', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '1502-01-01', 'nama' => 'Kendaraan', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya Listrik', 'level' => '5']]);
        DB::table('coa_expense')->insert([['jenis_pengeluaran' => 'Asset', 'coa' => '1501-01-01;1502-01-01;9999-99-99'], ['jenis_pengeluaran' => 'Expense', 'coa' => '6101-01-01']]);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Finance', 'aktif' => 1]);
        DB::table('ms_departemen')->insert(['kode' => 'DP-2', 'nama' => 'Lama', 'aktif' => 0]);
        $this->root = $this->admin();
        $this->maker = $this->account('ap_maker');
        $this->other = $this->account('ap_other');
        $this->fin = $this->account('ap_fin');
        $this->mgr = $this->account('ap_mgr');
        $this->viewer = $this->account('ap_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'asset_planning', 'lihat', 'tambah', 'ubah', 'hapus');
        }
        $this->grant($this->viewer, 'asset_planning', 'lihat');
        $this->grant($this->fin, 'approval_asset_planning_finance', 'lihat', 'approve');
        $this->grant($this->mgr, 'approval_asset_planning_management', 'lihat', 'approve');
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function body(array $o = []): array
    {
        return $o + ['id_dept' => $this->dept, 'nama_asset' => 'Laptop Staf', 'tahun' => 2026, 'bulan' => 12, 'coa' => '1501-01-01', 'budget' => '15000000', 'qty' => '3', 'keterangan' => 'Pengganti unit lama'];
    }

    private function create(?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/asset-planning', $this->body($o))->assertSessionHasNoErrors();

        return (int) DB::table('asset_planning')->orderByDesc('id')->value('id');
    }

    private function decide(User $by, string $level, int $id, string $aksi, array $body = [])
    {
        return $this->login($by)->post("/approval/asset-planning/{$level}/{$id}/{$aksi}", $body);
    }

    private function phase(int $id): string
    {
        return (string) DB::table('asset_planning')->where('id', $id)->value('phase');
    }

    public function test_migrasi_membuat_tabel_dan_tiga_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('asset_planning') && Schema::hasTable('asset_planning_log'));
        $menus = DB::table('ms_menu')->whereIn('kode', ['asset_planning', 'approval_asset_planning_finance', 'approval_asset_planning_management'])->orderBy('urutan')->get();
        $this->assertSame(['/asset-planning', '/approval/asset-planning/finance', '/approval/asset-planning/management'], $menus->pluck('link')->all());
        $this->assertSame([5, 5, 5], $menus->pluck('kelompok')->map(fn ($k) => (int) $k)->all());
        $this->assertSame(['hapus', 'lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', $menus[0]->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['approve', 'lihat'], DB::table('ms_menu_aksi')->where('id_menu', $menus[1]->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $id = $this->create();
        $nobody = $this->account('ap_nobody');
        $as = $this->login($nobody);
        $as->get('/asset-planning')->assertForbidden();
        $as->getJson('/asset-planning/data')->assertForbidden();
        $as->getJson("/asset-planning/{$id}")->assertForbidden();
        $as->post('/asset-planning', $this->body())->assertForbidden();
        $as->put("/asset-planning/{$id}", $this->body())->assertForbidden();
        $as->delete("/asset-planning/{$id}")->assertForbidden();
        $as->getJson('/asset-planning/coa')->assertForbidden();
        foreach (['finance', 'management'] as $level) {
            $as->get("/approval/asset-planning/{$level}")->assertForbidden();
            $as->getJson("/approval/asset-planning/{$level}/{$id}")->assertForbidden();
            $as->post("/approval/asset-planning/{$level}/{$id}/setuju")->assertForbidden();
        }
        // Hak level lain tidak berlaku: Finance tidak boleh memutuskan di Management dan sebaliknya; hanya-lihat tidak boleh menambah/approve.
        $this->decide($this->fin, 'management', $id, 'setuju')->assertForbidden();
        $this->decide($this->mgr, 'finance', $id, 'setuju')->assertForbidden();
        $this->login($this->viewer)->post('/asset-planning', $this->body())->assertForbidden();
        $this->assertSame('menunggu_finance', $this->phase($id));
    }

    public function test_tambah_menghasilkan_kode_berurutan_log_dan_nama_coa_dari_server(): void
    {
        $id = $this->create(null, ['nm_coa' => 'Nama Palsu dari Klien']);
        $row = DB::table('asset_planning')->find($id);
        $this->assertSame(['PLA2612001', 'menunggu_finance', 'Peralatan Kantor', 'Laptop Staf', 15000000.0, 3, $this->maker->id_user, 'N'],
            [$row->code_plan, $row->phase, $row->nm_coa, $row->nama_asset, (float) $row->budget, (int) $row->qty, (int) $row->created_by, $row->deleted]);
        $this->assertSame('PLA2612002', DB::table('asset_planning')->find($this->create())->code_plan);
        $this->assertSame(['ajukan'], DB::table('asset_planning_log')->where('asset_planning_id', $id)->pluck('aksi')->all());
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'PLA2612001')->where('action', 'Tambah')->first());
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertSame('PLA2701001', DB::table('asset_planning')->find($this->create(null, ['tahun' => 2027, 'bulan' => 2]))->code_plan, 'nomor reset tiap bulan');
    }

    public function test_nomor_bulanan_berhenti_di_999(): void
    {
        DB::table('asset_planning')->insert(['code_plan' => 'PLA2612999', 'id_dept' => $this->dept, 'nama_asset' => 'X', 'tahun' => 2026, 'bulan' => 12, 'coa' => '1501-01-01', 'nm_coa' => 'X', 'budget' => 1, 'qty' => 1]);
        $this->login($this->maker)->post('/asset-planning', $this->body())->assertSessionHasErrors(['nomor' => 'Nomor rencana asset bulan ini sudah mencapai batas 999.']);
        $this->assertSame(1, DB::table('asset_planning')->count());
    }

    public function test_validasi_isian_dan_coa_harus_jenis_asset(): void
    {
        $bad = fn (array $o, array $errors) => $this->login($this->maker)->post('/asset-planning', $this->body($o))->assertSessionHasErrors($errors);
        $bad(['nama_asset' => '  '], ['nama_asset' => 'Nama asset harus diisi.']);
        $bad(['id_dept' => 9999], ['id_dept' => 'Departemen harus dipilih dari daftar departemen aktif.']);
        $bad(['id_dept' => DB::table('ms_departemen')->where('kode', 'DP-2')->value('id')], ['id_dept' => 'Departemen harus dipilih dari daftar departemen aktif.']);
        $bad(['tahun' => 2018], ['tahun' => 'Tahun harus antara 2019 dan 2027.']);
        $bad(['tahun' => 2028], ['tahun' => 'Tahun harus antara 2019 dan 2027.']);
        $bad(['bulan' => 13], ['bulan' => 'Bulan harus dipilih.']);
        $bad(['bulan' => ''], ['bulan' => 'Bulan harus dipilih.']);
        $bad(['coa' => ''], ['coa' => 'COA harus dipilih.']);
        $bad(['coa' => '6101-01-01'], ['coa' => 'COA harus dipilih dari daftar COA jenis Asset (Master COA).']);
        $bad(['coa' => '9999-99-99'], ['coa' => 'COA 9999-99-99 tidak ditemukan di daftar COA (GL level 5).']);
        foreach (['0', '-5', '1.5', 'abc', '1234567890123456'] as $v) {
            $bad(['budget' => $v], ['budget' => 'Budget harus berupa bilangan bulat lebih besar dari 0 (maksimal 15 digit).']);
        }
        foreach (['0', '-1', '2,5', '1234567'] as $v) {
            $bad(['qty' => $v], ['qty' => 'Qty harus berupa bilangan bulat lebih besar dari 0 (maksimal 6 digit).']);
        }
        $bad(['keterangan' => str_repeat('x', 256)], ['keterangan' => 'Keterangan maksimal 255 karakter.']);
        $bad(['nama_asset' => ['x']], ['nama_asset' => 'Isian tidak valid.']);
        $this->login($this->maker)->post('/asset-planning', $this->body(['budget' => '15.000.000', 'keterangan' => '']))->assertSessionHasNoErrors();
        $this->assertSame([15000000.0, null], [(float) DB::table('asset_planning')->value('budget'), DB::table('asset_planning')->value('keterangan')]);
        $this->assertSame(1, DB::table('asset_planning')->count(), 'isian yang ditolak tidak menyimpan apa pun');
    }

    public function test_pilihan_coa_hanya_jenis_asset(): void
    {
        $get = fn (string $q = '') => $this->login($this->maker)->getJson('/asset-planning/coa'.$q)->assertOk()->json('data');
        $this->assertSame(['1501-01-01', '1502-01-01'], array_column($get(), 'no'));
        $this->assertSame(['1502-01-01'], array_column($get('?q=kendaraan'), 'no'));
        DB::table('coa_expense')->where('jenis_pengeluaran', 'Asset')->delete();
        $this->assertSame([], $get());
    }

    public function test_alur_dua_level_mencatat_approver_waktu_dan_riwayat(): void
    {
        $id = $this->create();
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors()->assertRedirect('/approval/asset-planning/finance');
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['menunggu_management', $this->fin->id_user, null], [$r->phase, (int) $r->app_finance_by, $r->app_mgmt_by]);
        $this->assertNotNull($r->app_finance_date);
        $financeDate = $r->app_finance_date;
        $this->travelTo(now()->addDay());
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['disetujui', $this->fin->id_user, $this->mgr->id_user, 'Peralatan Kantor'], [$r->phase, (int) $r->app_finance_by, (int) $r->app_mgmt_by, $r->nm_coa]);
        $this->assertSame($financeDate, $r->app_finance_date, 'waktu approve Finance tidak ditimpa Management');
        $this->assertNotSame($financeDate, $r->app_mgmt_date);
        $this->assertSame(['ajukan', 'setuju_finance', 'setuju_management'], DB::table('asset_planning_log')->where('asset_planning_id', $id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame(2, DB::table('logs')->where('ref_table', 'asset_planning')->where('action', 'Approve')->count());
    }

    public function test_level_tidak_bisa_dilompati_dan_keputusan_tidak_bisa_diulang(): void
    {
        $id = $this->create();
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasErrors(['id' => 'Rencana ini tidak sedang menunggu approval Management (status: Waiting Approval Finance).']);
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame('menunggu_finance', $this->phase($id));
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasErrors(['id' => 'Rencana ini tidak sedang menunggu approval Finance (status: Waiting Approval Management).']);
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasErrors('id');
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'terlambat'])->assertSessionHasErrors('id');
        $this->assertSame('disetujui', $this->phase($id));
        $this->decide($this->fin, 'finance', 99999, 'setuju')->assertSessionHasErrors(['id' => 'Rencana asset tidak ditemukan.']);
        $this->login($this->fin)->post("/approval/asset-planning/finance/{$id}/lain")->assertNotFound();
        $this->login($this->fin)->post("/approval/asset-planning/bebas/{$id}/setuju")->assertNotFound();
    }

    public function test_pembuat_tidak_boleh_memutuskan_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('ap_both');
        $this->grant($both, 'asset_planning', 'lihat', 'tambah');
        $this->grant($both, 'approval_asset_planning_finance', 'lihat', 'approve');
        $id = $this->create($both);
        $this->decide($both, 'finance', $id, 'setuju')->assertSessionHasErrors(['id' => 'Anda tidak dapat memutuskan rencana asset yang Anda ajukan sendiri.']);
        $this->login($both)->getJson("/approval/asset-planning/finance/{$id}")->assertOk()->assertJsonPath('can_decide', false);
        $this->login($this->fin)->getJson("/approval/asset-planning/finance/{$id}")->assertOk()->assertJsonPath('can_decide', true);
        $this->decide($this->root, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('menunggu_management', $this->phase($id));
    }

    public function test_tolak_wajib_beralasan_lalu_revisi_dan_ajukan_ulang_dari_level_1(): void
    {
        $id = $this->create();
        $this->decide($this->fin, 'finance', $id, 'tolak')->assertSessionHasErrors(['alasan' => 'Alasan tolak harus diisi.']);
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => '   '])->assertSessionHasErrors('alasan');
        $this->assertSame('menunggu_finance', $this->phase($id));
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => 'Budget terlalu besar'])->assertSessionHasNoErrors();
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['ditolak_finance', 'Budget terlalu besar', $this->fin->id_user], [$r->phase, $r->tolak_alasan, (int) $r->tolak_by]);
        // Ditolak bukan akhir: pengaju merevisi, rencana kembali menunggu Finance, jejak lama bersih di baris utama tetapi tetap ada di riwayat.
        $this->login($this->maker)->put("/asset-planning/{$id}", $this->body(['budget' => '12000000']))->assertSessionHasNoErrors()->assertRedirect('/asset-planning');
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['menunggu_finance', 12000000.0, null, null, null], [$r->phase, (float) $r->budget, $r->tolak_alasan, $r->tolak_by, $r->app_finance_by]);
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'Tunda ke kuartal depan'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak_management', $this->phase($id));
        $this->login($this->maker)->put("/asset-planning/{$id}", $this->body(['bulan' => 3, 'tahun' => 2027]))->assertSessionHasNoErrors();
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['menunggu_finance', null, null], [$r->phase, $r->app_finance_by, $r->app_mgmt_by], 'ajukan ulang mengulang dari level 1');
        $this->assertSame(['ajukan', 'tolak_finance', 'ajukan_ulang', 'setuju_finance', 'tolak_management', 'ajukan_ulang'], DB::table('asset_planning_log')->where('asset_planning_id', $id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame('Budget terlalu besar', DB::table('asset_planning_log')->where('aksi', 'tolak_finance')->value('note'));
    }

    public function test_edit_dan_hapus_terkunci_setelah_lolos_finance_dan_hanya_pembuat(): void
    {
        $id = $this->create();
        $this->login($this->other)->put("/asset-planning/{$id}", $this->body(['nama_asset' => 'Dibajak']))->assertSessionHasErrors(['id' => 'Hanya pembuat rencana (atau Superadmin) yang dapat mengubahnya.']);
        $this->login($this->other)->delete("/asset-planning/{$id}")->assertSessionHasErrors(['id' => 'Hanya pembuat rencana (atau Superadmin) yang dapat menghapusnya.']);
        $this->assertSame('Laptop Staf', DB::table('asset_planning')->find($id)->nama_asset);
        $this->login($this->maker)->put("/asset-planning/{$id}", $this->body(['nama_asset' => 'Laptop Dosen']))->assertSessionHasNoErrors();
        $this->assertSame(['Laptop Dosen', 'menunggu_finance'], [DB::table('asset_planning')->find($id)->nama_asset, $this->phase($id)]);
        $this->assertSame(['ajukan'], DB::table('asset_planning_log')->where('asset_planning_id', $id)->pluck('aksi')->all(), 'edit biasa bukan pengajuan ulang');
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $locked = 'Rencana ini sudah lolos Finance sehingga tidak bisa diubah lagi.';
        $this->login($this->maker)->put("/asset-planning/{$id}", $this->body(['nama_asset' => 'Ubah Diam-diam']))->assertSessionHasErrors(['id' => $locked]);
        $this->login($this->root)->put("/asset-planning/{$id}", $this->body())->assertSessionHasErrors(['id' => $locked]);
        $this->login($this->maker)->delete("/asset-planning/{$id}")->assertSessionHasErrors(['id' => 'Rencana ini sudah lolos Finance sehingga tidak bisa dihapus.']);
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $this->login($this->maker)->delete("/asset-planning/{$id}")->assertSessionHasErrors('id');
        $this->assertSame(['Laptop Dosen', 'disetujui', 'N'], [DB::table('asset_planning')->find($id)->nama_asset, $this->phase($id), DB::table('asset_planning')->find($id)->deleted]);
    }

    public function test_hapus_lunak_menghilangkan_dari_daftar_dan_antrean_serta_menolak_aksi_lanjutan(): void
    {
        $id = $this->create();
        $keep = $this->create();
        $this->login($this->maker)->delete("/asset-planning/{$id}")->assertSessionHasNoErrors()->assertRedirect('/asset-planning');
        $r = DB::table('asset_planning')->find($id);
        $this->assertSame(['Y', $this->maker->id_user], [$r->deleted, (int) $r->deleted_by]);
        $this->assertNotNull(DB::table('logs')->where('ref_no', $r->code_plan)->where('action', 'Hapus')->first());
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasErrors(['id' => 'Rencana asset tidak ditemukan.']);
        $this->login($this->maker)->put("/asset-planning/{$id}", $this->body())->assertSessionHasErrors(['id' => 'Rencana asset tidak ditemukan.']);
        $this->login($this->viewer)->getJson("/asset-planning/{$id}")->assertNotFound();
        $this->assertSame([$keep], array_column($this->login($this->viewer)->getJson('/asset-planning/data?draw=1&start=0&length=25')->assertOk()->json('data'), 'id'));
        $this->assertSame([$keep], array_column($this->login($this->fin)->getJson('/approval/asset-planning/finance/data?draw=1&tab=wait')->assertOk()->json('data'), 'id'));
    }

    public function test_daftar_menampilkan_semua_status_cari_urut_dan_hak_aksi(): void
    {
        $a = $this->create(null, ['nama_asset' => 'Laptop Staf']);
        $b = $this->create(null, ['nama_asset' => 'Mobil Operasional', 'coa' => '1502-01-01', 'budget' => '250000000', 'qty' => '1']);
        $this->decide($this->fin, 'finance', $b, 'setuju');
        $cols = http_build_query(['columns' => array_fill(0, 9, ['search' => ['regex' => 'false', 'value' => '']])]);
        $get = fn (User $u, string $q = '') => $this->login($u)->getJson('/asset-planning/data?draw=1&start=0&length=25&'.$cols.$q)->assertOk();
        $rows = collect($get($this->maker)->assertJsonPath('recordsTotal', 2)->json('data'))->keyBy('id');
        $this->assertSame([$b, $a], array_column($get($this->maker)->json('data'), 'id'), 'terbaru di atas');
        $this->assertSame(['Waiting Approval Finance', 'Waiting Approval Management', 'Desember 2026', '250000000'], [$rows[$a]['phase_label'], $rows[$b]['phase_label'], $rows[$a]['periode'], $rows[$b]['budget']]);
        $this->assertSame([true, true, false, false], [$rows[$a]['can_edit'], $rows[$a]['can_delete'], $rows[$b]['can_edit'], $rows[$b]['can_delete']], 'lolos Finance = terkunci');
        $viewerRows = collect($get($this->viewer)->json('data'))->keyBy('id');
        $this->assertSame([false, false], [$viewerRows[$a]['can_edit'], $viewerRows[$a]['can_delete']]);
        $this->assertSame([$b], array_column($get($this->maker, '&search[value]=mobil')->assertJsonPath('recordsFiltered', 1)->json('data'), 'id'));
        $this->assertSame([$a], array_column($get($this->maker, '&q=PLA2612001')->json('data'), 'id'));
        $this->assertSame([$a, $b], array_column($get($this->maker, '&order[0][column]=5&order[0][dir]=asc')->json('data'), 'id'), 'urut budget naik');
        $this->login($this->maker)->get('/asset-planning')->assertOk()->assertInertia(fn ($p) => $p->component('AssetPlanning/Index')->where('can.add', true)->where('tahun', 2026)
            ->where('departments', fn ($d) => collect($d)->pluck('name')->all() === ['Finance']));
    }

    public function test_antrean_dan_riwayat_per_level(): void
    {
        $a = $this->create();
        $b = $this->create();
        $c = $this->create();
        $this->decide($this->fin, 'finance', $a, 'setuju');
        $this->decide($this->fin, 'finance', $b, 'tolak', ['alasan' => 'Tidak sesuai']);
        $q = fn (string $level, string $tab, User $u) => array_column($this->login($u)->getJson("/approval/asset-planning/{$level}/data?draw=1&start=0&length=25&tab={$tab}")->assertOk()->json('data'), 'id');
        $this->assertSame([$c], $q('finance', 'wait', $this->fin));
        $this->assertEqualsCanonicalizing([$a, $b], $q('finance', 'rec', $this->fin));
        $this->assertSame([$a], $q('management', 'wait', $this->mgr), 'Management hanya melihat yang lolos Finance');
        $this->assertSame([], $q('management', 'rec', $this->mgr));
        $this->decide($this->mgr, 'management', $a, 'setuju');
        $this->assertSame([$a], $q('management', 'rec', $this->mgr));
        $this->assertSame([], $q('management', 'wait', $this->mgr));
        $this->login($this->fin)->get('/approval/asset-planning/finance')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalAssetPlanning/Index')->where('level', 'finance')->where('pendingTotal', 1)->where('canApprove', true));
        $this->login($this->mgr)->get('/approval/asset-planning/management')->assertOk()->assertInertia(fn ($p) => $p->where('pendingTotal', 0));
        $detail = $this->login($this->fin)->getJson("/approval/asset-planning/finance/{$b}")->assertOk()->assertJsonPath('phase', 'ditolak_finance')->assertJsonPath('can_decide', false)->json();
        $this->assertSame(['Diajukan', 'Ditolak Finance'], array_column($detail['log'], 'label'));
    }

    public function test_dua_keputusan_beruntun_pada_rencana_sama_hanya_satu_berhasil(): void
    {
        $id = $this->create();
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasNoErrors();
        $second = $this->account('ap_fin2');
        $this->grant($second, 'approval_asset_planning_finance', 'lihat', 'approve');
        $this->decide($second, 'finance', $id, 'tolak', ['alasan' => 'terlambat'])->assertSessionHasErrors('id');
        $this->assertSame([$this->fin->id_user, 'menunggu_management', 1], [(int) DB::table('asset_planning')->find($id)->app_finance_by, $this->phase($id),
            DB::table('asset_planning_log')->where('asset_planning_id', $id)->where('aksi', 'like', '%finance')->count()]);
    }
}
