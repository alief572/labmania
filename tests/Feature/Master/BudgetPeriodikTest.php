<?php

namespace Tests\Feature\Master;

use App\Models\User;
use App\Support\BudgetPeriodik;
use App\Support\Coa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Budget Periodik + Approval Perubahan Budget (RE budget_periodik / approval_perubahan_budget): logika murni (port Budget_logic), izin per endpoint, siklus
 * ajukan BG lalu putusan per baris, Proses Budget yang menjumlahkan dengan benar. Kasus yang di Sendigs lolos (COA 0, keputusan bebas, pemutus sendiri,
 * Proses Budget menimpa total) di sini diuji sebagai penolakan atau perilaku yang benar.
 */
class BudgetPeriodikTest extends MasterTestCase
{
    private int $dept;

    private int $dept2;

    private User $root;

    private User $maker;

    private User $viewer;

    private User $boss;

    private User $proc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_20_090000_budget_periodik.php'))->up();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya Listrik', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '6102-01-01', 'nama' => 'Biaya Sewa', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6103-01-01', 'nama' => 'Biaya Internet', 'level' => '5']]);
        DB::connection('gl_test')->table('coa_master')->insert(['id' => 4, 'no_perkiraan' => '6100', 'nama' => 'Header', 'level' => '4']);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Finance', 'aktif' => 1]);
        $this->dept2 = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-2', 'nama' => 'Produksi', 'aktif' => 1]);
        DB::table('ms_departemen')->insert(['kode' => 'DP-3', 'nama' => 'Lama', 'aktif' => 0]);
        $this->root = $this->admin();
        $this->maker = $this->account('bp_maker');
        $this->viewer = $this->account('bp_viewer');
        $this->boss = $this->account('bp_boss');
        $this->proc = $this->account('bp_proc');
        $this->grant($this->maker, 'budget_periodik', 'lihat', 'tambah');
        $this->grant($this->viewer, 'budget_periodik', 'lihat');
        $this->grant($this->proc, 'budget_periodik', 'lihat', 'ubah');
        $this->grant($this->boss, 'approval_perubahan_budget', 'lihat', 'approve');
        $this->grant($this->maker, 'approval_perubahan_budget', 'lihat');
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

    private function row(array $o = []): array
    {
        return $o + ['id' => null, 'coa' => '6101-01-01', 'nama' => 'Listrik Kantor', 'tipe' => 'bulan', 'tanggal' => '5', 'nilai' => '1000000', 'masa_berlaku' => 0, 'masa_awal' => 0, 'aktif' => 1];
    }

    private function submit(User $by, array $rows, ?int $dept = null)
    {
        return $this->login($by)->post('/budget-periodik/'.($dept ?? $this->dept), ['rows' => $rows]);
    }

    /** Buat master langsung lewat siklus ajukan + setujui semua oleh Superadmin; mengembalikan id master. */
    private function approved(array $rows, ?int $dept = null): array
    {
        $this->submit($this->maker, $rows, $dept)->assertSessionHasNoErrors();
        $bg = DB::table('tr_budget_bg')->orderByDesc('id')->first();
        $dec = DB::table('tr_budget_bg_line')->where('no_bg', $bg->no_bg)->pluck('id')->mapWithKeys(fn ($i) => [(int) $i => 'A'])->all();
        $this->login($this->boss)->post("/approval/perubahan-budget/{$bg->no_bg}", ['decision' => $dec])->assertSessionHasNoErrors();

        return DB::table('ms_budget_rutin')->where('departement', $dept ?? $this->dept)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        foreach (['ms_budget_rutin', 'tr_budget_bg', 'tr_budget_bg_line', 'ms_budget'] as $t) {
            $this->assertTrue(Schema::hasTable($t));
        }
        $bp = DB::table('ms_menu')->where('kode', 'budget_periodik')->first();
        $ap = DB::table('ms_menu')->where('kode', 'approval_perubahan_budget')->first();
        $this->assertSame([5, '/budget-periodik', 3, '/approval/perubahan-budget'], [(int) $bp->kelompok, $bp->link, (int) $ap->kelompok, $ap->link]);
        $this->assertSame(['lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', $bp->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['approve', 'lihat'], DB::table('ms_menu_aksi')->where('id_menu', $ap->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
    }

    public function test_logika_murni_normalize_validate_diff_summary(): void
    {
        $n = BudgetPeriodik::normalize(['id' => '7', 'nama' => ' X ', 'tipe' => 'aneh', 'nilai' => '1,500.50', 'masa_berlaku' => '-3', 'aktif' => '0']);
        $this->assertSame([7, 'X', 'bulan', 1500.5, 0, 0], [$n['id'], $n['nama'], $n['tipe'], $n['nilai'], $n['masa_berlaku'], $n['aktif']]);
        $this->assertTrue(BudgetPeriodik::isBlankNew(['nama' => '', 'nilai' => 0]));
        $this->assertFalse(BudgetPeriodik::isBlankNew(['id' => 3, 'nama' => '', 'nilai' => 0]));
        $v = fn (array $rows, array $inSys = [], array $master = []) => BudgetPeriodik::validate($rows, $inSys, $master);
        $this->assertSame('Isi minimal satu item budget sebelum mengajukan.', $v([]));
        $this->assertSame('Isi minimal satu item budget sebelum mengajukan.', $v([['nama' => '', 'nilai' => 0]]));
        $this->assertSame('Nama barang / jasa wajib diisi.', $v([$this->row(['nama' => '', 'nilai' => 5])]));
        $this->assertSame('Perkiraan biaya "Listrik Kantor" harus lebih dari 0.', $v([$this->row(['nilai' => 0])]));
        $this->assertSame('Masa berlaku "Listrik Kantor" tidak boleh kurang dari 4 kali.', $v([$this->row(['id' => 1, 'masa_berlaku' => 3, 'masa_awal' => 1])], [1 => 3], [$this->row(['id' => 1])]));
        $this->assertSame('Post pengeluaran "Listrik Kantor" wajib dipilih.', $v([$this->row(['coa' => ''])]));
        $this->assertSame('Jadwal pembayaran "Listrik Kantor" tidak valid.', $v([$this->row(['tanggal' => '32'])]));
        $this->assertSame('Jadwal pembayaran "Listrik Kantor" tidak valid.', $v([$this->row(['tipe' => 'tahun', 'tanggal' => '13/01/2026'])]));
        $this->assertNull($v([$this->row(['tipe' => 'tahun', 'tanggal' => '03/15/2026'])]));
        // Jadwal lama yang bentuknya tak lazim tidak menghalangi perubahan lain.
        $this->assertNull($v([$this->row(['id' => 1, 'tanggal' => 'akhir bulan', 'nilai' => 2000000])], [], [$this->row(['id' => 1, 'tanggal' => 'akhir bulan'])]));
        $master = [$this->row(['id' => 1]), $this->row(['id' => 2, 'nama' => 'Sewa', 'coa' => '6102-01-01', 'aktif' => 1])];
        $d = BudgetPeriodik::diff($master, [$this->row(['id' => 1, 'aktif' => 0]), $this->row(['id' => 2, 'nilai' => '1500000', 'nama' => 'Sewa Gedung', 'coa' => '6102-01-01']), $this->row(['nama' => 'Baru']), ['nama' => '', 'nilai' => 0], $this->row(['id' => 99])]);
        $this->assertSame(['off', 'edit', 'new'], array_column($d, 'kind'));
        $this->assertSame(['nama', 'nilai'], $d[1]['fields']);
        $this->assertSame([], BudgetPeriodik::diff($master, [$this->row(['id' => 1, 'nilai' => '1000000.004'])]), 'toleransi 0,005');
        $this->assertSame('on', BudgetPeriodik::diff([$this->row(['id' => 1, 'aktif' => 0])], [$this->row(['id' => 1, 'aktif' => 1])])[0]['kind']);
        $s = BudgetPeriodik::summary([$this->row(['id' => 1]), $this->row(['id' => 2, 'tipe' => 'tahun', 'nilai' => 12000000, 'tanggal' => '03/05/2026']), $this->row(['id' => 3, 'aktif' => 0]),
            $this->row(['id' => 4, 'masa_berlaku' => 3, 'masa_awal' => 1])], [4 => 2]);
        $this->assertEquals(['n' => 4, 'act' => 2, 'bln' => 1000000, 'thn' => 12000000], $s, 'nonaktif dan Selesai tidak dihitung');
        $this->assertSame(['Tgl 5', '15 Mar', 'xx'], [BudgetPeriodik::scheduleText('bulan', '5'), BudgetPeriodik::scheduleText('tahun', '03/15/2026'), BudgetPeriodik::scheduleText('tahun', 'xx')]);
        $this->assertSame([3, 1, 1], [BudgetPeriodik::yearlyMonth('03/15/2026'), BudgetPeriodik::yearlyMonth('2026-05-01'), BudgetPeriodik::yearlyMonth('13/01/2026')]);
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $nobody = $this->account('bp_nobody');
        foreach (['/budget-periodik', '/budget-periodik/data', "/budget-periodik/{$this->dept}", "/budget-periodik/{$this->dept}/edit", '/budget-periodik/coa', '/approval/perubahan-budget',
            '/approval/perubahan-budget/data', '/approval/perubahan-budget/BG-2612-001', '/approval/perubahan-budget/BG-2612-001/proses'] as $url) {
            $this->login($nobody)->get($url)->assertForbidden();
        }
        $this->submit($nobody, [$this->row()])->assertForbidden();
        $this->submit($this->viewer, [$this->row()])->assertForbidden();
        $this->login($this->viewer)->get("/budget-periodik/{$this->dept}/edit")->assertForbidden();
        $this->login($this->viewer)->post('/budget-periodik/proses')->assertForbidden();
        $this->login($this->maker)->post('/budget-periodik/proses')->assertForbidden();
        $this->login($nobody)->post('/approval/perubahan-budget/BG-2612-001', ['decision' => [1 => 'A']])->assertForbidden();
        $this->login($this->viewer)->get("/budget-periodik/{$this->dept}")->assertOk();
        $this->assertSame(0, DB::table('tr_budget_bg')->count());
    }

    public function test_ajukan_validasi_berurutan_kepemilikan_dan_coa(): void
    {
        $bad = fn (array $rows, string $msg) => $this->submit($this->maker, $rows)->assertSessionHasErrors(['rows' => $msg]);
        $bad([], 'Isi minimal satu item budget sebelum mengajukan.');
        $bad([$this->row(['nama' => ''])], 'Nama barang / jasa wajib diisi.');
        $bad([$this->row(['nilai' => '0'])], 'Perkiraan biaya "Listrik Kantor" harus lebih dari 0.');
        $bad([$this->row(['coa' => '0'])], 'Post pengeluaran "Listrik Kantor" (0) tidak ditemukan di daftar COA (GL level 5).');
        $bad([$this->row(['coa' => '6100'])], 'Post pengeluaran "Listrik Kantor" (6100) tidak ditemukan di daftar COA (GL level 5).');
        $bad([$this->row(['id' => 999])], 'Data budget tidak sesuai dengan departemen ini. Muat ulang halaman lalu coba lagi.');
        $bad([$this->row(['tanggal' => '40'])], 'Jadwal pembayaran "Listrik Kantor" tidak valid.');
        $this->login($this->maker)->post("/budget-periodik/{$this->dept}", [])->assertSessionHasErrors('rows');
        $this->login($this->maker)->post('/budget-periodik/9999', ['rows' => [$this->row()]])->assertNotFound();
        $this->assertSame(0, DB::table('tr_budget_bg')->count());
    }

    public function test_ajukan_membuat_bg_pending_terkunci_dan_diff_kosong_ditolak(): void
    {
        $this->submit($this->maker, [$this->row(), $this->row(['nama' => 'Sewa', 'coa' => '6102-01-01', 'tipe' => 'tahun', 'tanggal' => '03/15/2026', 'nilai' => '12000000', 'masa_berlaku' => 3]), ['nama' => '', 'nilai' => 0]])
            ->assertSessionHasNoErrors()->assertRedirect('/budget-periodik');
        $bg = DB::table('tr_budget_bg')->first();
        $this->assertSame(['BG-2612-001', 'pending', $this->dept, $this->maker->id_user], [$bg->no_bg, $bg->status, (int) $bg->departement, (int) $bg->created_by]);
        $lines = DB::table('tr_budget_bg_line')->orderBy('id')->get();
        $this->assertSame(['new', 'new'], $lines->pluck('kind')->all());
        $this->assertSame('Listrik Kantor', json_decode($lines[0]->after_json, true)['nama']);
        $this->assertNull($lines[0]->before_json);
        $this->assertSame(0, DB::table('ms_budget_rutin')->count(), 'master tidak berubah sebelum disetujui');
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'BG-2612-001')->where('action', 'Tambah')->first());
        // BG pending kedua untuk departemen yang sama ditolak; departemen lain boleh dan nomor berurutan.
        $this->submit($this->maker, [$this->row(['nama' => 'Lain'])])->assertSessionHasErrors(['rows' => 'Masih ada perubahan BG-2612-001 yang menunggu Approval Perubahan Budget untuk departemen ini.']);
        $this->submit($this->maker, [$this->row()], $this->dept2)->assertSessionHasNoErrors();
        $this->assertSame('BG-2612-002', DB::table('tr_budget_bg')->orderByDesc('id')->value('no_bg'));
        $this->login($this->maker)->get("/budget-periodik/{$this->dept}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('BudgetPeriodik/Form')->where('pending.no', 'BG-2612-001')->where('nextBg', 'BG-2612-003'));
    }

    public function test_siklus_setujui_semua_menerapkan_ke_master_lalu_edit_dan_nonaktifkan(): void
    {
        $ids = $this->approved([$this->row(), $this->row(['nama' => 'Sewa', 'coa' => '6102-01-01', 'nilai' => '2500000'])]);
        $this->assertCount(2, $ids);
        $m = DB::table('ms_budget_rutin')->find($ids[0]);
        $this->assertEquals(['Listrik Kantor', '6101-01-01', 1000000, 'bulan', '5', 1, $this->maker->id_user, $this->boss->id_user], [$m->nama, $m->coa, $m->nilai, $m->tipe, $m->tanggal, $m->aktif, $m->created_by, $m->updated_by]);
        $this->assertSame('done', DB::table('tr_budget_bg')->value('status'));
        $this->assertSame([$ids[0], $ids[1]], DB::table('tr_budget_bg_line')->orderBy('id')->pluck('id_budget')->map(fn ($i) => (int) $i)->all(), 'id master diisi ke baris BG');
        // Edit nilai dan nonaktifkan: hanya field berubah yang ditulis.
        $this->submit($this->maker, [$this->row(['id' => $ids[0], 'nilai' => '1200000']), $this->row(['id' => $ids[1], 'nama' => 'Sewa', 'coa' => '6102-01-01', 'nilai' => '2500000', 'aktif' => 0])])->assertSessionHasNoErrors();
        $this->assertSame(['edit', 'off'], DB::table('tr_budget_bg_line')->where('no_bg', 'BG-2612-002')->orderBy('id')->pluck('kind')->all());
        $lines = DB::table('tr_budget_bg_line')->where('no_bg', 'BG-2612-002')->orderBy('id')->pluck('id');
        $this->login($this->boss)->post('/approval/perubahan-budget/BG-2612-002', ['decision' => [$lines[0] => 'A', $lines[1] => 'A']])->assertSessionHasNoErrors();
        $this->assertEquals([1200000, 'Listrik Kantor', 0], [DB::table('ms_budget_rutin')->find($ids[0])->nilai, DB::table('ms_budget_rutin')->find($ids[0])->nama, DB::table('ms_budget_rutin')->find($ids[1])->aktif]);
        // Tidak ada perubahan lagi: ditolak.
        $this->submit($this->maker, [$this->row(['id' => $ids[0], 'nilai' => '1200000'])])->assertSessionHasErrors(['rows' => 'Tidak ada perubahan untuk disimpan.']);
    }

    public function test_putusan_per_baris_setuju_tolak_dan_aturan_keputusan(): void
    {
        $this->submit($this->maker, [$this->row(), $this->row(['nama' => 'Sewa', 'coa' => '6102-01-01'])])->assertSessionHasNoErrors();
        $l = DB::table('tr_budget_bg_line')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $post = fn (array $body, ?User $by = null) => $this->login($by ?? $this->boss)->post('/approval/perubahan-budget/BG-2612-001', $body);
        $post(['decision' => [$l[0] => 'A']])->assertSessionHasErrors(['decision' => 'Keputusan belum lengkap untuk semua perubahan.']);
        $post(['decision' => [$l[0] => 'A', $l[1] => 'X']])->assertSessionHasErrors(['decision' => 'Keputusan harus Setuju (A) atau Tolak (R).']);
        $post(['decision' => [$l[0] => 'A', $l[1] => 'R'], 'note' => [$l[1] => '  ']])->assertSessionHasErrors(['decision' => 'Ada perubahan yang di-reject tanpa alasan.']);
        $post([])->assertSessionHasErrors('decision');
        $this->login($this->maker)->post('/approval/perubahan-budget/BG-2612-001', ['decision' => [$l[0] => 'A', $l[1] => 'A']])->assertForbidden();
        $this->assertSame('pending', DB::table('tr_budget_bg')->value('status'));
        $post(['decision' => [$l[0] => 'A', $l[1] => 'R'], 'note' => [$l[1] => 'Tidak sesuai anggaran']])->assertSessionHasNoErrors()->assertRedirect('/approval/perubahan-budget');
        $this->assertSame(['Listrik Kantor'], DB::table('ms_budget_rutin')->pluck('nama')->all());
        $rows = DB::table('tr_budget_bg_line')->orderBy('id')->get();
        $this->assertSame([['A', null], ['R', 'Tidak sesuai anggaran']], [[$rows[0]->decision, $rows[0]->note], [$rows[1]->decision, $rows[1]->note]]);
        $this->assertSame([$this->boss->id_user, 'done'], [(int) $rows[0]->decided_by, DB::table('tr_budget_bg')->value('status')]);
        $post(['decision' => [$l[0] => 'A', $l[1] => 'A']])->assertSessionHasErrors(['no_bg' => 'Keputusan perubahan ini sudah disimpan dan tidak bisa diubah.']);
        $this->login($this->boss)->post('/approval/perubahan-budget/BG-9999-999', ['decision' => [1 => 'A']])->assertSessionHasErrors(['no_bg' => 'Perubahan budget tidak ditemukan.']);
        $this->assertSame(2, DB::table('logs')->where('ref_table', 'tr_budget_bg')->count());
    }

    public function test_pengaju_tidak_boleh_memutuskan_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('bp_both');
        $this->grant($both, 'budget_periodik', 'lihat', 'tambah');
        $this->grant($both, 'approval_perubahan_budget', 'lihat', 'approve');
        $this->submit($both, [$this->row()])->assertSessionHasNoErrors();
        $id = (int) DB::table('tr_budget_bg_line')->value('id');
        $this->login($both)->post('/approval/perubahan-budget/BG-2612-001', ['decision' => [$id => 'A']])->assertSessionHasErrors(['no_bg' => 'Anda tidak dapat memutuskan perubahan budget yang Anda ajukan sendiri.']);
        $this->login($both)->get('/approval/perubahan-budget/BG-2612-001')->assertOk()->assertJsonPath('can_approve', false);
        $this->login($this->root)->get('/approval/perubahan-budget/BG-2612-001')->assertOk()->assertJsonPath('can_approve', true);
        $this->login($this->root)->post('/approval/perubahan-budget/BG-2612-001', ['decision' => [$id => 'A']])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ms_budget_rutin')->count());
    }

    public function test_masa_berlaku_kurang_dari_terpakai_membatalkan_seluruh_keputusan(): void
    {
        $ids = $this->approved([$this->row(['masa_berlaku' => 12, 'masa_awal' => 0])]);
        $this->submit($this->maker, [$this->row(['id' => $ids[0], 'masa_berlaku' => 1, 'masa_awal' => 0])])->assertSessionHasNoErrors();
        DB::table('ms_budget_rutin')->where('id', $ids[0])->update(['masa_awal' => 3]);
        $line = (int) DB::table('tr_budget_bg_line')->where('no_bg', 'BG-2612-002')->value('id');
        $this->login($this->boss)->post('/approval/perubahan-budget/BG-2612-002', ['decision' => [$line => 'A']])->assertSessionHasErrors(['decision' => 'Masa berlaku "Listrik Kantor" tidak boleh kurang dari 3 kali (sudah terpakai).']);
        $this->assertSame(['pending', 12], [DB::table('tr_budget_bg')->where('no_bg', 'BG-2612-002')->value('status'), (int) DB::table('ms_budget_rutin')->find($ids[0])->masa_berlaku]);
    }

    public function test_daftar_ringkasan_pending_cari_urut_dan_kolom(): void
    {
        $this->approved([$this->row(), $this->row(['nama' => 'Sewa', 'coa' => '6102-01-01', 'tipe' => 'tahun', 'tanggal' => '03/15/2026', 'nilai' => '12000000']), $this->row(['nama' => 'Lama', 'aktif' => 0, 'nilai' => '999'])]);
        $this->submit($this->maker, [$this->row(['nama' => 'Internet', 'coa' => '6103-01-01', 'nilai' => '300000'])], $this->dept2)->assertSessionHasNoErrors();
        $cols = http_build_query(['columns' => array_fill(0, 7, ['search' => ['regex' => 'false', 'value' => '']])]);
        $get = fn (string $q = '') => $this->login($this->viewer)->getJson('/budget-periodik/data?draw=1&start=0&length=25&'.$cols.$q)->assertOk();
        $rows = $get()->assertJsonPath('recordsTotal', 2)->json('data');
        $byName = collect($rows)->keyBy('nama');
        $this->assertEquals([2, 3, 1000000, 12000000, null, 'BG-2612-001'], [$byName['Finance']['aktif'], $byName['Finance']['total_item'], $byName['Finance']['bulan'], $byName['Finance']['tahun'], $byName['Finance']['pending_no'], $byName['Finance']['last_no']]);
        $this->assertEquals([1, 300000, 'BG-2612-002', 1, false], [$byName['Produksi']['aktif'], $byName['Produksi']['bulan'], $byName['Produksi']['pending_no'], $byName['Produksi']['pending_count'], $byName['Produksi']['can_edit']]);
        $this->assertSame(['Produksi', 'Finance'], array_column($get('&order[0][column]=5&order[0][dir]=asc')->json('data'), 'nama'), 'menunggu approval dulu');
        $this->assertSame(['Produksi', 'Finance'], array_column($get('&order[0][column]=1&order[0][dir]=desc')->json('data'), 'nama'));
        $this->assertSame(['Finance'], array_column($get('&search[value]=BG-2612-001')->assertJsonPath('recordsFiltered', 1)->json('data'), 'nama'));
        $this->assertSame(['Produksi'], array_column($get('&q=menunggu')->json('data'), 'nama'));
        $this->login($this->viewer)->getJson('/budget-periodik/data?draw=1&'.http_build_query(['columns' => array_fill(0, 8, ['search' => ['regex' => 'false', 'value' => '']])]))->assertStatus(422);
        $this->login($this->maker)->get('/budget-periodik')->assertOk()->assertInertia(fn ($p) => $p->component('BudgetPeriodik/Index')->where('can.add', true)->where('can.proses', false)
            ->where('departments', fn ($d) => collect($d)->pluck('name')->all() === ['Finance', 'Produksi'] && collect($d)->firstWhere('name', 'Produksi')['locked'] === true));
    }

    public function test_modal_lihat_menampilkan_master_status_dan_riwayat(): void
    {
        $this->approved([$this->row(), $this->row(['nama' => 'Sewa', 'coa' => '6102-01-01', 'masa_berlaku' => 2, 'masa_awal' => 2])]);
        $r = $this->login($this->viewer)->getJson("/budget-periodik/{$this->dept}")->assertOk()->assertJsonPath('nama', 'Finance')->assertJsonPath('can_edit', false)->assertJsonPath('sum.act', 1)->json();
        $this->assertSame([['Listrik Kantor', 'aktif', 'Tgl 5', 'Selalu'], ['Sewa', 'selesai', 'Tgl 5', '2 / 2 kali']], array_map(fn ($x) => [$x['nama'], $x['status'], $x['jadwal'], $x['masa']], $r['rows']));
        $this->assertSame(['BG-2612-001', 'done', 2], [$r['riwayat'][0]['no'], $r['riwayat'][0]['status'], count($r['riwayat'][0]['lines'])]);
        $this->assertSame('A', $r['riwayat'][0]['lines'][0]['decision']);
        $this->login($this->maker)->getJson("/budget-periodik/{$this->dept}")->assertJsonPath('can_edit', true);
        $this->login($this->viewer)->getJson('/budget-periodik/9999')->assertNotFound();
    }

    public function test_antrean_approval_menunggu_riwayat_dan_modal(): void
    {
        $ids = $this->approved([$this->row()]);
        $this->submit($this->maker, [$this->row(['id' => $ids[0], 'nilai' => '1500000']), $this->row(['nama' => 'Internet', 'coa' => '6103-01-01'])])->assertSessionHasNoErrors();
        $cols = fn (int $n) => http_build_query(['columns' => array_fill(0, $n, ['search' => ['regex' => 'false', 'value' => '']])]);
        $wait = $this->login($this->boss)->getJson('/approval/perubahan-budget/data?tab=wait&draw=1&start=0&length=25&'.$cols(6))->assertOk()->assertJsonPath('recordsTotal', 1)->json('data');
        $this->assertSame(['BG-2612-002', 'Finance', ['Ubah', 'Item baru']], [$wait[0]['bg'], $wait[0]['dept_name'], array_column($wait[0]['perubahan'], 'kind_label')]);
        $rec = $this->login($this->boss)->getJson('/approval/perubahan-budget/data?tab=rec&draw=1&start=0&length=25&'.$cols(8))->assertOk()->assertJsonPath('recordsTotal', 1)->json('data');
        $this->assertSame(['BG-2612-001', 'Listrik Kantor', 'A', 'Item baru'], [$rec[0]['bg'], $rec[0]['line']['nama'], $rec[0]['line']['decision'], $rec[0]['line']['kind_label']]);
        $this->login($this->boss)->getJson('/approval/perubahan-budget/data?tab=rec&search[value]=approved&'.$cols(8))->assertJsonPath('recordsFiltered', 1);
        $this->login($this->boss)->getJson('/approval/perubahan-budget/data?tab=rec&search[value]=rejected&'.$cols(8))->assertJsonPath('recordsFiltered', 0);
        $m = $this->login($this->boss)->getJson('/approval/perubahan-budget/BG-2612-002')->assertOk()->assertJsonPath('can_approve', true)->json();
        $this->assertSame([['Perkiraan biaya', '1.000.000', '1.500.000']], array_map(fn ($c) => [$c['label'], $c['before'], $c['after']], $m['lines'][0]['changes']));
        $this->login($this->boss)->get('/approval/perubahan-budget')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalPerubahanBudget/Index')->where('pendingTotal', 1)->where('canApprove', true));
        $this->login($this->boss)->get('/approval/perubahan-budget/BG-2612-002/proses')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalPerubahanBudget/Keputusan')->where('own', false)->has('bg.lines', 2));
        $this->login($this->boss)->get('/approval/perubahan-budget/BG-2612-001/proses')->assertRedirect('/approval/perubahan-budget');
        $this->login($this->boss)->get('/approval/perubahan-budget/BG-2612-009/proses')->assertRedirect('/approval/perubahan-budget');
        $this->login($this->boss)->getJson('/approval/perubahan-budget/BG-2612-009')->assertNotFound();
    }

    public function test_proses_budget_menjumlahkan_bulanan_tahunan_dan_upsert(): void
    {
        // Dua item bulanan satu COA, satu tahunan (Maret) di COA yang sama, satu tahunan di Agustus; nonaktif dan Selesai tidak ikut; departemen lain ikut.
        $this->approved([$this->row(['nilai' => '1000000']), $this->row(['nama' => 'Listrik Gudang', 'nilai' => '480000']), $this->row(['nama' => 'Pajak', 'tipe' => 'tahun', 'tanggal' => '03/15/2026', 'nilai' => '6000000']),
            $this->row(['nama' => 'Mati', 'aktif' => 0, 'nilai' => '777']), $this->row(['nama' => 'Selesai', 'masa_berlaku' => 1, 'masa_awal' => 1, 'nilai' => '555'])]);
        $this->approved([$this->row(['nama' => 'Sewa', 'coa' => '6102-01-01', 'tipe' => 'tahun', 'tanggal' => '08/01/2026', 'nilai' => '24000000'])], $this->dept2);
        DB::table('ms_budget')->insert(['tahun' => 2026, 'coa' => '6103-01-01', 'kategori' => 'PEMBAYARAN PERIODIK', 'bulan_1' => 5, 'total' => 5]);
        DB::table('ms_budget')->insert(['tahun' => 2026, 'coa' => '6101-01-01', 'kategori' => 'LAIN', 'bulan_1' => 9, 'total' => 9]);
        $this->login($this->proc)->post('/budget-periodik/proses')->assertSessionHasNoErrors();
        $b = DB::table('ms_budget')->where('tahun', 2026)->where('kategori', 'PEMBAYARAN PERIODIK')->orderBy('coa')->get()->keyBy('coa');
        $this->assertEquals([1480000, 1480000, 7480000, 1480000, 17760000 + 6000000], [$b['6101-01-01']->bulan_1, $b['6101-01-01']->bulan_2, $b['6101-01-01']->bulan_3, $b['6101-01-01']->bulan_12, $b['6101-01-01']->total],
            'total = jumlah 12 bulan, bukan hanya item bulanan terakhir; tahunan masuk bulan Maret');
        $this->assertEquals([0, 24000000, 24000000], [$b['6102-01-01']->bulan_1, $b['6102-01-01']->bulan_8, $b['6102-01-01']->total], 'baris COA baru dibuat (upsert); tahunan masuk bulan 8');
        $this->assertEquals([0, 0], [$b['6103-01-01']->bulan_1, $b['6103-01-01']->total], 'baris lama tanpa item dinolkan');
        $this->assertEquals(9, DB::table('ms_budget')->where('kategori', 'LAIN')->value('bulan_1'), 'kategori lain tidak disentuh');
        $log = json_decode(DB::table('logs')->where('action', 'Proses')->value('data'), true);
        $this->assertSame([2, 4], [$log['coa'], $log['item']]);
        // Jalankan ulang tidak menggandakan.
        $this->login($this->proc)->post('/budget-periodik/proses')->assertSessionHasNoErrors();
        $this->assertEquals(7480000, DB::table('ms_budget')->where('coa', '6101-01-01')->where('kategori', 'PEMBAYARAN PERIODIK')->value('bulan_3'));
        $this->assertSame(3, DB::table('ms_budget')->where('kategori', 'PEMBAYARAN PERIODIK')->count());
    }

    public function test_form_departemen_tanpa_master_dan_coa_pencarian(): void
    {
        $this->login($this->maker)->get("/budget-periodik/{$this->dept}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('BudgetPeriodik/Form')->where('deptName', 'Finance')->where('rows', [])->where('pending', null)
            ->where('nextBg', 'BG-2612-001'));
        $this->login($this->maker)->getJson('/budget-periodik/coa?q='.rawurlencode('biaya sewa'))->assertOk()->assertJsonPath('data.0.no', '6102-01-01')->assertJsonCount(1, 'data');
        $this->assertSame(['6101-01-01', '6102-01-01', '6103-01-01'], array_column($this->login($this->maker)->getJson('/budget-periodik/coa')->json('data'), 'no'));
        DB::connection('gl_test')->statement('DROP TABLE coa_master');
        $this->login($this->maker)->getJson('/budget-periodik/coa?q=6')->assertOk()->assertJsonStructure(['error', 'data']);
        $this->submit($this->maker, [$this->row()])->assertSessionHasErrors('coa');
        $this->assertSame(0, DB::table('tr_budget_bg')->count());
    }
}
