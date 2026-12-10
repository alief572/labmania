<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\PrAsset;
use App\Support\PrAssetPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * PR Asset + Approval PR Asset Management (RE pr_asset Sendigs): PR dibuat dari rencana asset Disetujui, satu tingkat approval, ditolak atau dibatalkan melepas rencana.
 * Kasus yang di Sendigs lolos (approve/hapus tanpa hak, dua PR dari satu rencana, qty dan nilai dari klien, upload bebas, reject tanpa alasan) diuji sebagai penolakan.
 */
class PrAssetTest extends MasterTestCase
{
    private int $dept;

    private User $root;

    private User $maker;

    private User $other;

    private User $boss;

    private User $viewer;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-pra-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_21_090000_asset_planning.php'))->up();
        (require base_path('database/migrations/2026_12_22_090000_pr_asset.php'))->up();
        (require base_path('database/migrations/2026_12_23_090000_metode_pembelian.php'))->up();
        (require base_path('database/migrations/2026_12_24_090000_kasbon_pr.php'))->up();
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Finance', 'aktif' => 1]);
        $this->root = $this->admin();
        $this->maker = $this->account('pa_maker');
        $this->other = $this->account('pa_other');
        $this->boss = $this->account('pa_boss');
        $this->viewer = $this->account('pa_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'pr_asset', 'lihat', 'tambah', 'hapus');
        }
        $this->grant($this->viewer, 'pr_asset', 'lihat');
        $this->grant($this->boss, 'approval_pr_asset_management', 'lihat', 'approve');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    /** Rencana asset; default sudah Disetujui dan belum ber-PR. */
    private function plan(array $o = []): int
    {
        static $n = 0;
        $n++;

        return DB::table('asset_planning')->insertGetId($o + ['code_plan' => 'PLA2612'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'id_dept' => $this->dept, 'nama_asset' => 'Laptop Staf', 'tahun' => 2026, 'bulan' => 12,
            'coa' => '1501-01-01', 'nm_coa' => 'Peralatan Kantor', 'budget' => 15000000, 'qty' => 3, 'keterangan' => 'Pengganti', 'phase' => 'disetujui', 'deleted' => 'N', 'created_by' => $this->maker->id_user]);
    }

    private function pdf(string $name = 'a.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function body(int $plan, array $o = []): array
    {
        return $o + ['id_plan' => $plan, 'tgl_dibutuhkan' => '2026-12-30', 'dokumen' => $this->pdf()];
    }

    private function make(int $plan, ?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/pr-asset', $this->body($plan, $o))->assertSessionHasNoErrors();

        return (int) DB::table('pr_asset_header')->orderByDesc('id')->value('id');
    }

    private function decide(User $by, int $id, string $aksi, array $body = [])
    {
        return $this->login($by)->post("/pr-asset/approval/{$id}/{$aksi}", $body);
    }

    private function statusOf(int $id): string
    {
        return PrAsset::status(DB::table('pr_asset_header')->where('id', $id)->first());
    }

    private function files(): array
    {
        return glob($this->docRoot.'/uploads/pr_asset/*') ?: [];
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('pr_asset_header') && Schema::hasTable('pr_asset_detail'));
        $pr = DB::table('ms_menu')->where('kode', 'pr_asset')->first();
        $ap = DB::table('ms_menu')->where('kode', 'approval_pr_asset_management')->first();
        $this->assertSame([2, '/pr-asset', 3, '/pr-asset/approval'], [(int) $pr->kelompok, $pr->link, (int) $ap->kelompok, $ap->link]);
        $this->assertSame(['hapus', 'lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $pr->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['approve', 'lihat'], DB::table('ms_menu_aksi')->where('id_menu', $ap->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $plan = $this->plan();
        $id = $this->make($plan);
        $as = $this->login($this->account('pa_nobody'));
        $as->get('/pr-asset')->assertForbidden();
        $as->getJson('/pr-asset/data')->assertForbidden();
        $as->get('/pr-asset/create')->assertForbidden();
        $as->post('/pr-asset', $this->body($this->plan()))->assertForbidden();
        $as->get("/pr-asset/{$id}")->assertForbidden();
        $as->get("/pr-asset/{$id}/print")->assertForbidden();
        $as->post("/pr-asset/{$id}/close", ['alasan' => 'x'])->assertForbidden();
        $as->get('/pr-asset/approval')->assertForbidden();
        $as->getJson('/pr-asset/approval/data')->assertForbidden();
        $as->post("/pr-asset/approval/{$id}/setuju")->assertForbidden();
        // Hak lain tidak berlaku: hanya-lihat tidak menambah/membatalkan; pemilik hak tambah tidak memutuskan; approver tidak menambah.
        $this->login($this->viewer)->post('/pr-asset', $this->body($this->plan()))->assertForbidden();
        $this->login($this->viewer)->post("/pr-asset/{$id}/close", ['alasan' => 'x'])->assertForbidden();
        $this->decide($this->maker, $id, 'setuju')->assertForbidden();
        $this->login($this->boss)->post('/pr-asset', $this->body($this->plan()))->assertForbidden();
        $this->assertSame('menunggu_management', $this->statusOf($id));
        $this->assertSame(1, DB::table('pr_asset_header')->count());
    }

    public function test_buat_pr_memakai_data_rencana_bukan_isian_klien(): void
    {
        $plan = $this->plan();
        $this->login($this->maker)->post('/pr-asset', $this->body($plan, ['qty' => 999, 'nilai_pr' => 1, 'nm_barang' => 'Dipalsukan', 'budget' => 5]))->assertSessionHasNoErrors()->assertRedirect('/pr-asset');
        $h = DB::table('pr_asset_header')->first();
        $d = DB::table('pr_asset_detail')->first();
        $this->assertSame(['PRA260001', 'PLA2612'.substr($h->code_plan, -3), $this->dept, '2026-12-20', $this->maker->id_user], [$h->no_pr, $h->code_plan, (int) $h->id_dept, $h->tgl_pr, (int) $h->created_by]);
        $this->assertSame([$h->code_plan, 'Laptop Staf', '1501-01-01', 'Peralatan Kantor', 3, 15000000.0, '2026-12-30'], [$d->id_barang, $d->nm_barang, $d->no_coa, $d->nm_coa, (int) $d->qty, (float) $d->nilai_pr, $d->tgl_dibutuhkan]);
        $this->assertSame('PRA260001', DB::table('asset_planning')->find($plan)->no_pr, 'rencana terkunci oleh no_pr');
        $this->assertSame(['pr_dibuat'], DB::table('asset_planning_log')->where('asset_planning_id', $plan)->pluck('aksi')->all());
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'PRA260001')->where('action', 'Tambah')->first());
        $this->assertCount(1, $this->files(), 'dokumen tersimpan privat');
        $this->assertStringStartsWith('uploads/pr_asset/', $h->dokumen_path);
        $this->assertSame('a.pdf', $h->dokumen_nama);
        $this->assertSame('menunggu_management', $this->statusOf((int) $h->id));
    }

    public function test_hanya_rencana_disetujui_belum_ber_pr_dan_belum_dihapus(): void
    {
        $err = fn (int $plan, string $msg) => $this->login($this->maker)->post('/pr-asset', $this->body($plan))->assertSessionHasErrors(['id_plan' => $msg]);
        $err($this->plan(['phase' => 'menunggu_finance', 'code_plan' => 'PLA2612801']), 'Rencana asset PLA2612801 belum disetujui sehingga belum dapat dibuatkan PR.');
        $err($this->plan(['phase' => 'ditolak_management', 'code_plan' => 'PLA2612802']), 'Rencana asset PLA2612802 belum disetujui sehingga belum dapat dibuatkan PR.');
        $err($this->plan(['deleted' => 'Y', 'code_plan' => 'PLA2612803']), 'Rencana asset tidak ditemukan.');
        $err($this->plan(['no_pr' => 'PRA250001', 'code_plan' => 'PLA2612804']), 'Rencana asset PLA2612804 sudah memiliki PR (PRA250001).');
        $err(999999, 'Rencana asset tidak ditemukan.');
        $this->login($this->maker)->post('/pr-asset', ['tgl_dibutuhkan' => '2026-12-30', 'dokumen' => $this->pdf()])->assertSessionHasErrors('id_plan');
        $this->login($this->maker)->post('/pr-asset', $this->body(0, ['id_plan' => ['x']]))->assertSessionHasErrors('id_plan');
        $this->assertSame(0, DB::table('pr_asset_header')->count());
        $this->assertSame([], $this->files(), 'berkas dibuang bila PR gagal dibuat');
    }

    public function test_dua_pr_dari_satu_rencana_tidak_mungkin(): void
    {
        $plan = $this->plan();
        $this->make($plan);
        $this->login($this->other)->post('/pr-asset', $this->body($plan))->assertSessionHasErrors(['id_plan' => 'Rencana asset '.DB::table('asset_planning')->find($plan)->code_plan.' sudah memiliki PR (PRA260001).']);
        $this->assertSame(1, DB::table('pr_asset_header')->count());
        $this->assertCount(1, $this->files(), 'berkas percobaan kedua tidak tertinggal');
        $this->assertSame([], array_column($this->login($this->maker)->get('/pr-asset/create')->assertOk()->viewData('page')['props']['plans'], 'id'));
    }

    public function test_dokumen_dan_tanggal_wajib_valid(): void
    {
        $plan = $this->plan();
        $bad = fn (array $body, array $errors) => $this->login($this->maker)->post('/pr-asset', $body)->assertSessionHasErrors($errors);
        $bad(['id_plan' => $plan, 'tgl_dibutuhkan' => '2026-12-30'], ['dokumen' => 'Dokumen pendukung wajib diunggah.']);
        $bad($this->body($plan, ['dokumen' => UploadedFile::fake()->createWithContent('x.exe', 'MZ')]), ['dokumen']);
        $bad($this->body($plan, ['dokumen' => UploadedFile::fake()->createWithContent('x.pdf', 'bukan pdf sungguhan')]), ['dokumen' => 'Isi berkas tidak sesuai ekstensi.']);
        $bad($this->body($plan, ['dokumen' => [$this->pdf(), $this->pdf('b.pdf')]]), ['dokumen']);
        foreach (['', '30-12-2026', '2026-02-30', 'abc'] as $v) {
            $bad($this->body($plan, ['tgl_dibutuhkan' => $v]), ['tgl_dibutuhkan' => 'Tanggal dibutuhkan wajib diisi dengan tanggal yang valid.']);
        }
        $bad($this->body($plan, ['tgl_dibutuhkan' => '2026-12-19']), ['tgl_dibutuhkan' => 'Tanggal dibutuhkan tidak boleh sebelum hari ini.']);
        $this->assertSame(0, DB::table('pr_asset_header')->count());
        $this->assertSame([], $this->files());
        $this->login($this->maker)->post('/pr-asset', $this->body($plan, ['tgl_dibutuhkan' => '2026-12-20']))->assertSessionHasNoErrors();
    }

    public function test_nomor_berurutan_reset_tahunan_dan_berhenti_di_9999(): void
    {
        $a = $this->make($this->plan());
        $b = $this->make($this->plan());
        $this->assertSame(['PRA260001', 'PRA260002'], DB::table('pr_asset_header')->whereIn('id', [$a, $b])->orderBy('id')->pluck('no_pr')->all());
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->login($this->maker)->post('/pr-asset', $this->body($this->plan(), ['tgl_dibutuhkan' => '2027-01-30']))->assertSessionHasNoErrors();
        $this->assertSame('PRA270001', DB::table('pr_asset_header')->orderByDesc('id')->value('no_pr'), 'nomor reset tiap tahun');
        $p = $this->plan();
        DB::table('pr_asset_header')->insert(['no_pr' => 'PRA279999', 'id_asset_planning' => $p, 'code_plan' => 'X', 'id_dept' => $this->dept, 'tgl_pr' => '2027-01-05', 'dokumen_path' => 'x', 'dokumen_nama' => 'x']);
        $this->login($this->maker)->post('/pr-asset', $this->body($this->plan(), ['tgl_dibutuhkan' => '2027-01-30']))->assertSessionHasErrors(['nomor' => 'Nomor PR Asset tahun ini sudah mencapai batas 9999.']);
    }

    public function test_approve_satu_level_mencatat_penyetuju_dan_final(): void
    {
        $plan = $this->plan();
        $id = $this->make($plan);
        $this->decide($this->boss, $id, 'setuju', ['alasan' => 'Sesuai anggaran'])->assertSessionHasNoErrors()->assertRedirect('/pr-asset/approval');
        $h = DB::table('pr_asset_header')->find($id);
        $this->assertSame(['disetujui', $this->boss->id_user, 'Sesuai anggaran'], [PrAsset::status($h), (int) $h->app_by, $h->catatan_app]);
        $this->assertNotNull($h->app_date);
        $this->assertSame('PRA260001', DB::table('asset_planning')->find($plan)->no_pr, 'PR disetujui tetap memegang rencana');
        $this->assertSame(2, PrAsset::progress($h)['stage']);
        $this->assertSame('Menentukan Metode Pembelian', PrAsset::progress($h)['text']);
        $again = 'PR PRA260001 berstatus Disetujui; tidak berada pada tahap Management.';
        $this->decide($this->boss, $id, 'setuju')->assertSessionHasErrors(['id' => $again]);
        $this->decide($this->boss, $id, 'tolak', ['alasan' => 'terlambat'])->assertSessionHasErrors(['id' => $again]);
        $this->decide($this->boss, 99999, 'setuju')->assertSessionHasErrors(['id' => 'PR Asset tidak ditemukan.']);
        $this->login($this->boss)->post("/pr-asset/approval/{$id}/lain")->assertNotFound();
        $this->assertSame(1, DB::table('logs')->where('ref_table', 'pr_asset_header')->where('action', 'Approve')->count());
    }

    public function test_tolak_wajib_beralasan_melepas_rencana_dan_bisa_dibuatkan_pr_baru(): void
    {
        $plan = $this->plan();
        $id = $this->make($plan);
        $this->decide($this->boss, $id, 'tolak')->assertSessionHasErrors(['alasan' => 'Alasan reject wajib diisi.']);
        $this->decide($this->boss, $id, 'tolak', ['alasan' => '   '])->assertSessionHasErrors('alasan');
        $this->assertSame(['menunggu_management', 'PRA260001'], [$this->statusOf($id), DB::table('asset_planning')->find($plan)->no_pr]);
        $this->decide($this->boss, $id, 'tolak', ['alasan' => 'Anggaran belum tersedia'])->assertSessionHasNoErrors();
        $h = DB::table('pr_asset_header')->find($id);
        $this->assertSame(['ditolak', 'Anggaran belum tersedia', $this->boss->id_user], [PrAsset::status($h), $h->alasan_tolak, (int) $h->tolak_by]);
        $this->assertNull(DB::table('asset_planning')->find($plan)->no_pr, 'rencana dilepas');
        $this->assertSame(['pr_dibuat', 'pr_dilepas'], DB::table('asset_planning_log')->where('asset_planning_id', $plan)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame('Ditolak — Management', PrAsset::progress($h)['text']);
        // PR ditolak tetap ada sebagai riwayat; rencana yang sama dapat dibuatkan PR baru dengan nomor baru.
        $this->assertSame([$id], array_column($this->login($this->root)->getJson('/pr-asset/data?draw=1&start=0&length=25')->assertOk()->json('data'), 'id'));
        $new = $this->make($plan);
        $this->assertSame(['PRA260002', 'PRA260002'], [DB::table('pr_asset_header')->find($new)->no_pr, DB::table('asset_planning')->find($plan)->no_pr]);
        $this->assertSame('menunggu_management', $this->statusOf($new));
        $this->assertSame('ditolak', $this->statusOf($id), 'PR lama tidak berubah');
    }

    public function test_pembuat_tidak_memproses_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('pa_both');
        $this->grant($both, 'pr_asset', 'lihat', 'tambah');
        $this->grant($both, 'approval_pr_asset_management', 'lihat', 'approve');
        $id = $this->make($this->plan(), $both);
        $this->decide($both, $id, 'setuju')->assertSessionHasErrors(['id' => 'Anda tidak dapat memproses PR yang Anda buat sendiri.']);
        $this->assertSame('menunggu_management', $this->statusOf($id));
        $flags = fn (User $u) => collect($this->login($u)->getJson('/pr-asset/approval/data?tab=wait')->assertOk()->json('data'))->firstWhere('id', $id)['can_decide'];
        $this->assertFalse($flags($both));
        $this->assertTrue($flags($this->boss));
        $own = $this->make($this->plan(), $this->root);
        $this->decide($this->root, $own, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $this->statusOf($own));
    }

    public function test_batalkan_hanya_pembuat_saat_menunggu_dan_melepas_rencana(): void
    {
        $plan = $this->plan();
        $id = $this->make($plan);
        $this->login($this->other)->post("/pr-asset/{$id}/close", ['alasan' => 'x'])->assertForbidden();
        $this->login($this->maker)->post("/pr-asset/{$id}/close", [])->assertSessionHasErrors(['alasan' => 'Alasan pembatalan wajib diisi.']);
        $this->assertSame('menunggu_management', $this->statusOf($id));
        $this->login($this->maker)->post("/pr-asset/{$id}/close", ['alasan' => 'Salah pilih tanggal'])->assertSessionHasNoErrors()->assertRedirect('/pr-asset');
        $h = DB::table('pr_asset_header')->find($id);
        $this->assertSame(['dibatalkan', 'Salah pilih tanggal', $this->maker->id_user], [PrAsset::status($h), $h->alasan_close, (int) $h->closed_by]);
        $this->assertNull(DB::table('asset_planning')->find($plan)->no_pr);
        $this->assertSame([], array_column($this->login($this->root)->getJson('/pr-asset/data?draw=1&start=0&length=25')->assertOk()->json('data'), 'id'), 'PR dibatalkan hilang dari daftar');
        $this->assertSame([], $this->login($this->boss)->getJson('/pr-asset/approval/data?tab=wait')->json('data'));
        $this->login($this->maker)->post("/pr-asset/{$id}/close", ['alasan' => 'lagi'])->assertSessionHasErrors('id');
        $this->decide($this->boss, $id, 'setuju')->assertSessionHasErrors('id');
        // PR yang sudah disetujui tidak dapat dibatalkan (modul hilir belum ada, jadi tidak ada jalur kembali).
        $ok = $this->make($plan);
        $this->decide($this->boss, $ok, 'setuju');
        $this->login($this->maker)->post("/pr-asset/{$ok}/close", ['alasan' => 'x'])->assertSessionHasErrors(['id' => 'Hanya PR yang masih menunggu approval yang dapat dibatalkan (status: Disetujui).']);
        $this->login($this->root)->post("/pr-asset/{$id}/close", ['alasan' => 'x'])->assertSessionHasErrors('id');
    }

    public function test_daftar_hanya_milik_sendiri_dan_detail_dibatasi(): void
    {
        $mine = $this->make($this->plan());
        $theirs = $this->make($this->plan(), $this->other);
        $ids = fn (User $u) => array_column($this->login($u)->getJson('/pr-asset/data?draw=1&start=0&length=25')->assertOk()->json('data'), 'id');
        $this->assertSame([$mine], $ids($this->maker));
        $this->assertSame([$theirs, $mine], $ids($this->root), 'Superadmin melihat semua, terbaru dulu');
        $this->login($this->maker)->get("/pr-asset/{$mine}")->assertOk()->assertInertia(fn ($p) => $p->component('PrAsset/Show')->where('pr.no_pr', 'PRA260001')->where('can.cancel', true)->where('plan.periode', 'Desember 2026'));
        $this->login($this->maker)->get("/pr-asset/{$theirs}")->assertForbidden();
        $this->login($this->maker)->get("/pr-asset/{$theirs}/print")->assertForbidden();
        $this->login($this->boss)->get("/pr-asset/{$theirs}")->assertOk()->assertInertia(fn ($p) => $p->where('can.cancel', false));
        $this->login($this->maker)->get('/pr-asset/99999')->assertNotFound();
        $q = fn (string $s) => array_column($this->login($this->root)->getJson('/pr-asset/data?draw=1&start=0&length=25&q='.urlencode($s))->json('data'), 'id');
        $this->assertSame([$mine], $q('PRA260001'));
        $this->assertSame([$theirs], $q('pa_other'));
        $this->login($this->maker)->get('/pr-asset')->assertOk()->assertInertia(fn ($p) => $p->component('PrAsset/Index')->where('canAdd', true));
    }

    public function test_antrean_dan_riwayat_approval(): void
    {
        $a = $this->make($this->plan());
        $b = $this->make($this->plan());
        $c = $this->make($this->plan());
        $this->decide($this->boss, $a, 'setuju');
        $this->decide($this->boss, $b, 'tolak', ['alasan' => 'Tidak sesuai']);
        $wait = $this->login($this->boss)->getJson('/pr-asset/approval/data?tab=wait')->assertOk()->json('data');
        $this->assertSame([$c], array_column($wait, 'id'));
        $this->assertSame(['Waiting Approval Management', 15000000, 3], [$wait[0]['status_label'], (int) $wait[0]['nilai_pr'], $wait[0]['qty']]);
        $rec = $this->login($this->boss)->getJson('/pr-asset/approval/data?draw=1&start=0&length=25&tab=rec')->assertOk()->assertJsonPath('recordsTotal', 2)->json('data');
        $this->assertEqualsCanonicalizing([$a, $b], array_column($rec, 'id'));
        $this->assertSame(['disetujui', 'ditolak'], collect($rec)->sortBy('id')->pluck('status')->values()->all());
        $this->login($this->boss)->get('/pr-asset/approval')->assertOk()->assertInertia(fn ($p) => $p->component('PrAsset/Antrean')->where('canApprove', true));
        $this->login($this->viewer)->getJson('/pr-asset/approval/data?tab=wait')->assertForbidden();
    }

    public function test_dokumen_privat_hanya_untuk_yang_berhak(): void
    {
        $id = $this->make($this->plan());
        $this->login($this->maker)->get("/documents/pr_asset/{$id}")->assertOk();
        $this->login($this->boss)->get("/documents/pr_asset/{$id}")->assertOk();
        $this->login($this->root)->get("/documents/pr_asset/{$id}")->assertOk();
        $this->login($this->other)->get("/documents/pr_asset/{$id}")->assertForbidden();
        $this->login($this->account('pa_none'))->get("/documents/pr_asset/{$id}")->assertForbidden();
        $this->login($this->maker)->get('/documents/pr_asset/99999')->assertNotFound();
    }

    public function test_cetak_membawa_nilai_total_dan_per_unit_serta_penanda_tangan_sebenarnya(): void
    {
        $id = $this->make($this->plan());
        $this->decide($this->boss, $id, 'setuju');
        $d = PrAssetPdf::data(PrAsset::find($id) ?: null);
        $this->assertSame(['PR ASSET', 'PRA260001', '20 December 2026', 'Disetujui', 'FINANCE'], [$d['judul'], $d['nomor'], $d['tanggal'], $d['status'], $d['departemen']]);
        $this->assertSame(['LAPTOP STAF', '3 Pcs', '15,000,000.00', '5,000,000.00', '30 December 2026'], [$d['rows'][0]['nama'], $d['rows'][0]['qty'], $d['rows'][0]['total'], $d['rows'][0]['unit'], $d['rows'][0]['dibutuhkan']]);
        $this->assertSame(['pa_maker', 'pa_boss'], [$d['pembuat'], $d['penyetuju']]);
        $res = $this->login($this->maker)->get("/pr-asset/{$id}/print")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'PRA260001')->where('action', 'Cetak')->first());
    }
}
