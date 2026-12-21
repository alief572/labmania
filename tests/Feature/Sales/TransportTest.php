<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\TransportInput;
use App\Support\TransportPengajuan;
use App\Support\TransportPengajuanPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Transportasi (RE expense Sendigs, menu Input, Pengajuan, List, dan Approval Transportasi): catatan perjalanan harian, pengajuan gabungan, approval Finance satu tingkat.
 * Kasus yang di Sendigs lolos (approve tanpa hak, status dari URL, menarik catatan orang lain ke pengajuan, nominal negatif, edit pengajuan yang sudah disetujui, hapus catatan yang sudah diajukan)
 * di sini diuji sebagai penolakan.
 */
class TransportTest extends MasterTestCase
{
    private User $root;

    private User $maker;

    private User $other;

    private User $fin;

    private User $lister;

    private User $viewer;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-trp-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_11_090000_coa_expense', '2026_12_26_090000_transport'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '6202-01-01', 'nama' => 'Biaya Transport', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '5103-01-01', 'nama' => 'Biaya Perjalanan', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya Listrik', 'level' => '5']]);
        DB::table('coa_expense')->insert([['jenis_pengeluaran' => 'Transport', 'coa' => '6202-01-01;5103-01-01;9999-99-99'], ['jenis_pengeluaran' => 'Expense', 'coa' => '6101-01-01']]);
        $this->root = $this->admin();
        $this->maker = $this->account('tp_maker');
        $this->other = $this->account('tp_other');
        $this->fin = $this->account('tp_fin');
        $this->lister = $this->account('tp_lister');
        $this->viewer = $this->account('tp_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'transport_input', 'lihat', 'tambah', 'ubah', 'hapus');
            $this->grant($u, 'transport_pengajuan', 'lihat', 'tambah', 'ubah', 'hapus');
        }
        $this->grant($this->viewer, 'transport_input', 'lihat');
        $this->grant($this->viewer, 'transport_pengajuan', 'lihat');
        $this->grant($this->lister, 'transport_list', 'lihat');
        $this->grant($this->fin, 'approval_transport', 'lihat', 'approve');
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

    private function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function inBody(array $o = []): array
    {
        return $o + ['tgl_doc' => '2026-12-19', 'coa' => '6202-01-01', 'nopol' => 'B 1234 XYZ', 'km_awal' => '100', 'km_akhir' => '150', 'rute' => 'Kantor - Klien', 'keperluan' => 'Kunjungan klien',
            'bensin' => '50000', 'tol' => '20000', 'parkir' => '5000', 'lainnya' => '0', 'keterangan' => 'ok', 'bukti' => $this->pdf()];
    }

    private function makeIn(?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/transport', $this->inBody($o))->assertSessionHasNoErrors();

        return (int) DB::table('transport_input')->orderByDesc('id')->value('id');
    }

    private function pjBody(array $ids, array $o = []): array
    {
        return $o + ['tgl_doc' => '2026-12-20', 'date1' => '2026-12-01', 'date2' => '2026-12-20', 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'Budi', 'ids' => $ids];
    }

    private function makePj(array $ids, ?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/transport-pengajuan', $this->pjBody($ids, $o))->assertSessionHasNoErrors();

        return (int) DB::table('transport_pengajuan')->orderByDesc('id')->value('id');
    }

    private function decide(User $by, int $id, string $aksi, array $body = [])
    {
        return $this->login($by)->post("/approval/transport/{$id}/{$aksi}", $body);
    }

    private function phase(int $id): string
    {
        return (string) DB::table('transport_pengajuan')->where('id', $id)->value('phase');
    }

    public function test_migrasi_membuat_tabel_dan_empat_menu_tanpa_hak_otomatis(): void
    {
        foreach (['transport_input', 'transport_pengajuan', 'transport_pengajuan_log'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $menu = fn (string $kode) => DB::table('ms_menu')->where('kode', $kode)->first();
        $this->assertSame([['/transport', 9], ['/transport-pengajuan', 9], ['/transport-pengajuan/semua', 9], ['/approval/transport', 3]], array_map(
            fn ($k) => [$menu($k)->link, (int) $menu($k)->kelompok], ['transport_input', 'transport_pengajuan', 'transport_list', 'approval_transport']));
        $aksi = fn (string $kode) => DB::table('ms_menu_aksi')->where('id_menu', $menu($kode)->id)->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame([['hapus', 'lihat', 'tambah', 'ubah'], ['hapus', 'lihat', 'tambah', 'ubah'], ['lihat'], ['approve', 'lihat']], [$aksi('transport_input'), $aksi('transport_pengajuan'),
            $aksi('transport_list'), $aksi('approval_transport')]);
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2026_12_26_090000_transport.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'transport_input')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $in = $this->makeIn();
        $pj = $this->makePj([$in]);
        $as = $this->login($this->account('tp_nobody'));
        foreach (['/transport', '/transport/data', '/transport/create', '/transport/coa', "/transport/{$in}", "/transport/{$in}/edit", '/transport-pengajuan', '/transport-pengajuan/data', '/transport-pengajuan/semua',
            '/transport-pengajuan/create', '/transport-pengajuan/kandidat?date1=2026-12-01&date2=2026-12-20', "/transport-pengajuan/{$pj}", "/transport-pengajuan/{$pj}/edit", "/transport-pengajuan/{$pj}/print",
            '/approval/transport', '/approval/transport/data'] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/transport', $this->inBody())->assertForbidden();
        $as->post("/transport/{$in}", $this->inBody())->assertForbidden();
        $as->post("/transport/{$in}/hapus")->assertForbidden();
        $as->post('/transport-pengajuan', $this->pjBody([$in]))->assertForbidden();
        $as->post("/transport-pengajuan/{$pj}", $this->pjBody([$in]))->assertForbidden();
        $as->post("/transport-pengajuan/{$pj}/batal", ['alasan' => 'x'])->assertForbidden();
        $as->post("/approval/transport/{$pj}/setuju")->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/transport/create')->assertForbidden();
        $v->post('/transport', $this->inBody())->assertForbidden();
        $v->post("/transport/{$in}/hapus")->assertForbidden();
        $v->post("/transport-pengajuan/{$pj}/batal", ['alasan' => 'x'])->assertForbidden();
        $this->decide($this->maker, $pj, 'setuju')->assertForbidden();
        $this->decide($this->lister, $pj, 'setuju')->assertForbidden();
        $this->assertSame('menunggu_finance', $this->phase($pj));
    }

    public function test_input_total_dihitung_server_dan_nomor_berurutan(): void
    {
        $id = $this->makeIn(null, ['total' => '1', 'id_pengajuan' => 5]);
        $row = DB::table('transport_input')->where('id', $id)->first();
        $this->assertSame(['TD-2026-00001', 75000.0, null, 'Kantor - Klien', '6202-01-01'], [$row->no_doc, (float) $row->total, $row->id_pengajuan, $row->rute, $row->coa]);
        $this->assertSame('Biaya Transport', $row->nm_coa);
        $this->assertSame('TD-2026-00002', DB::table('transport_input')->where('id', $this->makeIn())->value('no_doc'));
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertSame('TD-2027-00001', DB::table('transport_input')->where('id', $this->makeIn(null, ['tgl_doc' => '2027-01-04']))->value('no_doc'));
        // Rute opsional.
        $this->assertSame('', DB::table('transport_input')->where('id', $this->makeIn(null, ['tgl_doc' => '2027-01-04', 'rute' => '']))->value('rute'));
    }

    public function test_validasi_isian_input(): void
    {
        $as = $this->login($this->maker);
        $bad = fn (array $o) => $as->post('/transport', $this->inBody($o))->assertSessionHasErrors();
        $bad(['tgl_doc' => '2026-13-40']);
        $bad(['tgl_doc' => '2026-12-21']); // masa depan
        $bad(['coa' => '']);
        $bad(['coa' => '6101-01-01']); // bukan jenis Transport
        $bad(['coa' => '9999-99-99']); // tidak ada di GL level 5
        $bad(['nopol' => ' ']);
        $bad(['nopol' => str_repeat('A', 16)]);
        $bad(['km_awal' => '-5']);
        $bad(['km_awal' => 'abc']);
        $bad(['km_awal' => '200', 'km_akhir' => '150']);
        $bad(['rute' => str_repeat('A', 151)]);
        $bad(['bensin' => '-1']);
        $bad(['tol' => '1e5']);
        $bad(['parkir' => 'abc']);
        $this->assertSame(0, DB::table('transport_input')->count());
        $this->assertSame(['5103-01-01', '6202-01-01'], array_column($as->getJson('/transport/coa')->assertOk()->json('data'), 'no'));
    }

    public function test_isian_pulang_boleh_kosong_lalu_dilengkapi(): void
    {
        $id = $this->makeIn(null, ['km_akhir' => '', 'keperluan' => '', 'rute' => '', 'bensin' => '', 'tol' => '', 'parkir' => '', 'lainnya' => '', 'keterangan' => '', 'bukti' => null]);
        $row = DB::table('transport_input')->where('id', $id)->first();
        $this->assertSame([0, '', 0.0, '', ''], [(int) $row->km_akhir, $row->keperluan, (float) $row->total, $row->bukti_path, $row->bukti_nama]);
        $view = TransportInput::view($row);
        $this->assertSame([null, 0, null], [$view['km_akhir'], $view['total_km'], $view['bukti']]);
        $this->login($this->maker)->post("/transport/{$id}", $this->inBody())->assertSessionHasNoErrors();
        $this->assertNotSame('', DB::table('transport_input')->where('id', $id)->value('bukti_path'));
        $this->login($this->maker)->post("/transport/{$id}/hapus")->assertSessionHasNoErrors();
    }

    public function test_bukti_divalidasi_dan_dibuang_bila_gagal(): void
    {
        $as = $this->login($this->maker);
        $as->post('/transport', $this->inBody(['bukti' => UploadedFile::fake()->create('shell.php', 1)]))->assertSessionHasErrors('bukti');
        $as->post('/transport', $this->inBody(['bukti' => UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;')]))->assertSessionHasErrors('bukti');
        $as->post('/transport', $this->inBody(['bukti' => $this->pdf(), 'km_awal' => '9', 'km_akhir' => '1']))->assertSessionHasErrors('km_akhir');
        $this->assertSame(0, DB::table('transport_input')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/transport/*') ?: []);
    }

    public function test_edit_dan_hapus_input_hanya_pemilik_dan_terkunci_setelah_diajukan(): void
    {
        $id = $this->makeIn();
        $this->login($this->other)->post("/transport/{$id}", $this->inBody())->assertSessionHasErrors('id');
        $this->login($this->other)->post("/transport/{$id}/hapus")->assertSessionHasErrors('id');
        $this->login($this->other)->get("/transport/{$id}/edit")->assertForbidden();
        $this->login($this->other)->get("/transport/{$id}")->assertForbidden();
        $as = $this->login($this->maker);
        $as->post("/transport/{$id}", $this->inBody(['keperluan' => 'Diubah', 'bensin' => '100000', 'bukti' => null]))->assertSessionHasNoErrors();
        $this->assertSame(['Diubah', 125000.0], [DB::table('transport_input')->where('id', $id)->value('keperluan'), (float) DB::table('transport_input')->where('id', $id)->value('total')]);
        $this->makePj([$id]);
        $as = $this->login($this->maker);
        $as->post("/transport/{$id}", $this->inBody(['keperluan' => 'Diubah diam-diam', 'bukti' => null]))->assertSessionHasErrors('id');
        $as->post("/transport/{$id}/hapus")->assertSessionHasErrors('id');
        $as->get("/transport/{$id}/edit")->assertStatus(422);
        $this->assertSame('Diubah', DB::table('transport_input')->where('id', $id)->value('keperluan'));
        $this->assertSame(1, DB::table('transport_input')->count());
    }

    public function test_hapus_input_membuang_berkas(): void
    {
        $id = $this->makeIn();
        $path = $this->docRoot.'/'.DB::table('transport_input')->where('id', $id)->value('bukti_path');
        $this->assertFileExists($path);
        $this->login($this->maker)->post("/transport/{$id}/hapus")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('transport_input')->count());
        $this->assertFileDoesNotExist($path);
    }

    public function test_status_input_diturunkan_dari_pengajuan(): void
    {
        $id = $this->makeIn();
        $st = fn () => $this->login($this->maker)->getJson('/transport/data')->json('data.0.status');
        $this->assertSame('baru', $st());
        $pj = $this->makePj([$id]);
        $this->assertSame('diajukan', $st());
        $this->decide($this->fin, $pj, 'tolak', ['alasan' => 'Nota buram']);
        $this->assertSame('ditolak', $st());
        $this->decide($this->fin, $pj, 'setuju')->assertSessionHasErrors('id');
        $this->login($this->maker)->post("/transport-pengajuan/{$pj}", $this->pjBody([$id]))->assertSessionHasNoErrors();
        $this->decide($this->fin, $pj, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $st());
    }

    public function test_kandidat_hanya_milik_pengaju_dalam_periode_dan_belum_terikat(): void
    {
        $a = $this->makeIn(null, ['tgl_doc' => '2026-12-05']);
        $b = $this->makeIn(null, ['tgl_doc' => '2026-12-10']);
        $this->makeIn(null, ['tgl_doc' => '2026-11-20']); // di luar periode
        $this->makeIn($this->other, ['tgl_doc' => '2026-12-06']); // milik orang lain
        $terikat = $this->makeIn(null, ['tgl_doc' => '2026-12-08']);
        $this->makePj([$terikat], null, ['date1' => '2026-12-08', 'date2' => '2026-12-08']);
        $ids = fn () => array_column($this->login($this->maker)->getJson('/transport-pengajuan/kandidat?date1=2026-12-01&date2=2026-12-20')->assertOk()->json('data'), 'id');
        $this->assertSame([$a, $b], $ids());
        $this->login($this->maker)->getJson('/transport-pengajuan/kandidat?date1=2026-12-20&date2=2026-12-01')->assertStatus(422);
        $this->login($this->maker)->getJson('/transport-pengajuan/kandidat?date1=bukan&date2=2026-12-01')->assertStatus(422);
    }

    public function test_pengajuan_menghitung_total_di_server_dan_menolak_catatan_yang_tidak_sah(): void
    {
        $a = $this->makeIn(null, ['tgl_doc' => '2026-12-05']);
        $b = $this->makeIn(null, ['tgl_doc' => '2026-12-10', 'bensin' => '10000', 'tol' => '0', 'parkir' => '0']);
        $orang = $this->makeIn($this->other, ['tgl_doc' => '2026-12-06']);
        $luar = $this->makeIn(null, ['tgl_doc' => '2026-11-15']);
        $as = $this->login($this->maker);
        $as->post('/transport-pengajuan', $this->pjBody([$a, $orang]))->assertSessionHasErrors('ids'); // milik orang lain
        $as->post('/transport-pengajuan', $this->pjBody([$a, $luar]))->assertSessionHasErrors('ids'); // di luar periode
        $as->post('/transport-pengajuan', $this->pjBody([$a, 99999]))->assertSessionHasErrors('ids'); // tidak ada
        $as->post('/transport-pengajuan', $this->pjBody([]))->assertSessionHasErrors('ids');
        $as->post('/transport-pengajuan', $this->pjBody(['x']))->assertSessionHasErrors('ids');
        $as->post('/transport-pengajuan', $this->pjBody([$a], ['date1' => '2026-12-20', 'date2' => '2026-12-01']))->assertSessionHasErrors('date2');
        $as->post('/transport-pengajuan', $this->pjBody([$a], ['bank' => '']))->assertSessionHasErrors('bank');
        $this->assertSame(0, DB::table('transport_pengajuan')->count());
        $this->assertSame([null, null], [DB::table('transport_input')->where('id', $a)->value('id_pengajuan'), DB::table('transport_input')->where('id', $orang)->value('id_pengajuan')]);
        $pj = $this->makePj([$a, $b], null, ['total' => '1', 'phase' => 'disetujui']);
        $row = DB::table('transport_pengajuan')->where('id', $pj)->first();
        $this->assertSame(['RQ-2026-00001', 85000.0, 2, 'menunggu_finance'], [$row->no_doc, (float) $row->total, (int) $row->jumlah_input, $row->phase]);
        $this->assertSame([$pj, $pj], [(int) DB::table('transport_input')->where('id', $a)->value('id_pengajuan'), (int) DB::table('transport_input')->where('id', $b)->value('id_pengajuan')]);
        // Catatan yang sudah terikat tidak dapat ditarik pengajuan lain, termasuk oleh Superadmin.
        $this->login($this->maker)->post('/transport-pengajuan', $this->pjBody([$a]))->assertSessionHasErrors('ids');
        $this->assertSame(['ajukan'], DB::table('transport_pengajuan_log')->where('id_pengajuan', $pj)->pluck('aksi')->all());
    }

    public function test_alur_finance_tidak_bisa_diulang_dan_tolak_wajib_alasan(): void
    {
        $in = $this->makeIn();
        $pj = $this->makePj([$in]);
        $this->decide($this->fin, $pj, 'tolak')->assertSessionHasErrors('alasan');
        $this->decide($this->fin, $pj, 'setuju', ['catatan' => 'OK'])->assertSessionHasNoErrors();
        $row = DB::table('transport_pengajuan')->where('id', $pj)->first();
        $this->assertSame(['disetujui', $this->fin->id_user, 'OK'], [$row->phase, (int) $row->app_finance_by, $row->catatan_finance]);
        $this->decide($this->fin, $pj, 'setuju')->assertSessionHasErrors('id');
        $this->decide($this->fin, $pj, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame(['ajukan', 'setuju'], DB::table('transport_pengajuan_log')->where('id_pengajuan', $pj)->orderBy('id')->pluck('aksi')->all());
        $this->decide($this->fin, 99999, 'setuju')->assertSessionHasErrors('id');
        $this->login($this->fin)->post("/approval/transport/{$pj}/lompat")->assertNotFound(); // aksi bebas dari URL tidak diterima
    }

    public function test_tolak_revisi_dan_ajukan_ulang_dengan_riwayat(): void
    {
        $a = $this->makeIn(null, ['tgl_doc' => '2026-12-05']);
        $b = $this->makeIn(null, ['tgl_doc' => '2026-12-10']);
        $pj = $this->makePj([$a, $b]);
        $this->decide($this->fin, $pj, 'tolak', ['alasan' => 'Rute tidak jelas'])->assertSessionHasNoErrors();
        $this->assertSame(['ditolak', 'Rute tidak jelas'], [$this->phase($pj), DB::table('transport_pengajuan')->where('id', $pj)->value('tolak_alasan')]);
        $this->login($this->maker)->post("/transport-pengajuan/{$pj}", $this->pjBody([$a], ['bank' => 'Mandiri']))->assertSessionHasNoErrors();
        $row = DB::table('transport_pengajuan')->where('id', $pj)->first();
        $this->assertSame(['menunggu_finance', 'Mandiri', 1, 75000.0, null, null, 'RQ-2026-00001'], [$row->phase, $row->bank, (int) $row->jumlah_input, (float) $row->total, $row->tolak_alasan, $row->tolak_by, $row->no_doc]);
        $this->assertNull(DB::table('transport_input')->where('id', $b)->value('id_pengajuan'), 'catatan yang dibuang dilepas');
        $this->assertSame(['ajukan', 'tolak', 'ajukan_ulang'], DB::table('transport_pengajuan_log')->where('id_pengajuan', $pj)->orderBy('id')->pluck('aksi')->all());
        $this->assertStringContainsString('Dilepas: TD-2026-00002', (string) DB::table('transport_pengajuan_log')->where('id_pengajuan', $pj)->where('aksi', 'ajukan_ulang')->value('note'));
    }

    public function test_pengaju_tidak_memutuskan_pengajuannya_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('tp_both');
        $this->grant($both, 'transport_input', 'lihat', 'tambah');
        $this->grant($both, 'transport_pengajuan', 'lihat', 'tambah');
        $this->grant($both, 'approval_transport', 'lihat', 'approve');
        $in = $this->makeIn($both);
        $pj = $this->makePj([$in], $both);
        $this->decide($both, $pj, 'setuju')->assertSessionHasErrors('id');
        $this->decide($both, $pj, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame('menunggu_finance', $this->phase($pj));
        $own = $this->makePj([$this->makeIn($this->root)], $this->root);
        $this->decide($this->root, $own, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $this->phase($own));
    }

    public function test_edit_dan_batal_pengajuan_terkunci_setelah_disetujui_dan_hanya_pembuat(): void
    {
        $in = $this->makeIn();
        $pj = $this->makePj([$in]);
        $this->login($this->other)->post("/transport-pengajuan/{$pj}", $this->pjBody([$in]))->assertSessionHasErrors('id');
        $this->login($this->other)->post("/transport-pengajuan/{$pj}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->login($this->other)->get("/transport-pengajuan/{$pj}/edit")->assertForbidden();
        $this->login($this->maker)->post("/transport-pengajuan/{$pj}/batal", [])->assertSessionHasErrors('alasan');
        $this->decide($this->fin, $pj, 'setuju');
        $as = $this->login($this->maker);
        $as->post("/transport-pengajuan/{$pj}", $this->pjBody([$in], ['bank' => 'Diam-diam']))->assertSessionHasErrors('id');
        $as->post("/transport-pengajuan/{$pj}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $as->get("/transport-pengajuan/{$pj}/edit")->assertStatus(422);
        $this->assertSame(['BCA', 'disetujui'], [DB::table('transport_pengajuan')->where('id', $pj)->value('bank'), $this->phase($pj)]);
    }

    public function test_batal_melepas_semua_catatan(): void
    {
        $a = $this->makeIn(null, ['tgl_doc' => '2026-12-05']);
        $b = $this->makeIn(null, ['tgl_doc' => '2026-12-10']);
        $pj = $this->makePj([$a, $b]);
        $this->login($this->maker)->post("/transport-pengajuan/{$pj}/batal", ['alasan' => 'Salah periode'])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', $this->phase($pj));
        $this->assertSame(0, DB::table('transport_input')->whereNotNull('id_pengajuan')->count());
        $this->assertSame(['ajukan', 'batal'], DB::table('transport_pengajuan_log')->where('id_pengajuan', $pj)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame([], $this->login($this->maker)->getJson('/transport-pengajuan/data')->json('data'));
        $again = $this->makePj([$a, $b]);
        $this->assertSame('RQ-2026-00002', DB::table('transport_pengajuan')->where('id', $again)->value('no_doc'));
    }

    public function test_daftar_milik_sendiri_dan_semua_serta_antrean_approval(): void
    {
        $mine = $this->makePj([$this->makeIn()]);
        $theirs = $this->makePj([$this->makeIn($this->other)], $this->other, ['date1' => '2026-12-01']);
        $rows = fn (User $u, string $url) => array_column($this->login($u)->getJson($url)->assertOk()->json('data'), 'id');
        $this->assertSame([$mine], $rows($this->maker, '/transport-pengajuan/data'));
        $this->assertSame([$theirs], $rows($this->other, '/transport-pengajuan/data'));
        $this->assertEqualsCanonicalizing([$mine, $theirs], $rows($this->root, '/transport-pengajuan/data'));
        $this->assertEqualsCanonicalizing([$mine, $theirs], $rows($this->lister, '/transport-pengajuan/semua/data'));
        $this->login($this->maker)->get('/transport-pengajuan/semua')->assertForbidden();
        $this->assertEqualsCanonicalizing([$mine, $theirs], $rows($this->fin, '/approval/transport/data?tab=wait'));
        $this->decide($this->fin, $mine, 'setuju');
        $this->assertSame([$theirs], $rows($this->fin, '/approval/transport/data?tab=wait'));
        $this->assertSame([$mine], $rows($this->fin, '/approval/transport/data?tab=rec'));
        $this->assertSame([$mine], $this->login($this->maker)->getJson('/transport-pengajuan/data?q=RQ-2026-00001')->json('data.*.id'));
        // Input: pemilik hanya miliknya; Superadmin semua.
        $this->assertCount(1, $this->login($this->maker)->getJson('/transport/data')->json('data'));
        $this->assertCount(2, $this->login($this->root)->getJson('/transport/data')->json('data'));
    }

    public function test_datatables_menerima_parameter_kolom_sebanyak_tabel(): void
    {
        $in = $this->makeIn();
        $pj = $this->makePj([$in]);
        $q = fn (int $n) => http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => array_fill(0, $n, ['data' => '', 'searchable' => 'true', 'orderable' => 'false',
            'search' => ['value' => '', 'regex' => 'false']])]);
        $this->assertSame([$in], $this->login($this->maker)->getJson('/transport/data?'.$q(9))->assertOk()->json('data.*.id'));
        $this->assertSame([$pj], $this->login($this->maker)->getJson('/transport-pengajuan/data?'.$q(7))->assertOk()->json('data.*.id'));
        $this->assertSame([$pj], $this->login($this->lister)->getJson('/transport-pengajuan/semua/data?'.$q(8))->assertOk()->json('data.*.id'));
        $this->assertSame([$pj], $this->login($this->fin)->getJson('/approval/transport/data?'.$q(7))->assertOk()->json('data.*.id'));
    }

    public function test_dokumen_bukti_privat_hanya_untuk_yang_berhak(): void
    {
        $in = $this->makeIn();
        $this->makeIn($this->other);
        $this->login($this->maker)->get("/documents/transport/{$in}")->assertOk();
        $this->login($this->root)->get("/documents/transport/{$in}")->assertOk();
        $this->login($this->other)->get("/documents/transport/{$in}")->assertForbidden();
        $this->login($this->account('tp_none'))->get("/documents/transport/{$in}")->assertForbidden();
        // Pembaca List dan approver hanya untuk catatan yang sudah diajukan.
        $this->login($this->lister)->get("/documents/transport/{$in}")->assertForbidden();
        $this->login($this->fin)->get("/documents/transport/{$in}")->assertForbidden();
        $this->makePj([$in]);
        $this->login($this->lister)->get("/documents/transport/{$in}")->assertOk();
        $this->login($this->fin)->get("/documents/transport/{$in}")->assertOk();
        $this->login($this->maker)->get('/documents/transport/99999')->assertNotFound();
    }

    public function test_detail_cetak_dan_halaman_inertia(): void
    {
        $a = $this->makeIn(null, ['tgl_doc' => '2026-12-05']);
        $b = $this->makeIn(null, ['tgl_doc' => '2026-12-10', 'km_awal' => '200', 'km_akhir' => '260']);
        $pj = $this->makePj([$a, $b]);
        $this->decide($this->fin, $pj, 'setuju');
        $as = $this->login($this->maker);
        $as->get("/transport-pengajuan/{$pj}")->assertOk()->assertInertia(fn ($p) => $p->component('Transport/PengajuanShow')->where('pengajuan.no_doc', 'RQ-2026-00001')->where('pengajuan.total', '150000')
            ->where('can.edit', false)->where('can.cancel', false)->where('can.decide', false)->has('pengajuan.inputs', 2)->has('pengajuan.inputs.0.bukti.href'));
        $this->login($this->fin)->get("/transport-pengajuan/{$pj}")->assertOk();
        $this->login($this->other)->get("/transport-pengajuan/{$pj}")->assertForbidden();
        $this->login($this->root);
        $d = TransportPengajuanPdf::data(TransportPengajuan::find($pj));
        $this->assertSame(['PENGAJUAN TRANSPORTASI', '150,000.00', '110', $this->fin->nm_lengkap, 2], [$d['judul'], $d['total'], $d['sum_km'], $d['finance'], count($d['rows'])]);
        $as = $this->login($this->maker);
        $as->get("/transport-pengajuan/{$pj}/print")->assertOk()->assertHeader('content-type', 'application/pdf');
        $as->get('/transport')->assertOk()->assertInertia(fn ($p) => $p->component('Transport/Index')->where('canAdd', true));
        $as->get('/transport/create')->assertOk()->assertInertia(fn ($p) => $p->component('Transport/Form')->where('transport', null));
        $as->get("/transport/{$a}")->assertOk()->assertInertia(fn ($p) => $p->component('Transport/Show')->where('transport.status', 'disetujui')->where('transport.total_km', 50));
        $as->get('/transport-pengajuan')->assertOk()->assertInertia(fn ($p) => $p->component('Transport/PengajuanIndex')->where('mode', 'own'));
        $as->get('/transport-pengajuan/create')->assertOk()->assertInertia(fn ($p) => $p->component('Transport/PengajuanForm')->where('pengajuan', null));
        $this->login($this->lister)->get('/transport-pengajuan/semua')->assertOk()->assertInertia(fn ($p) => $p->where('mode', 'all')->where('canAdd', false));
        $this->login($this->fin)->get('/approval/transport')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalTransport/Index')->where('canApprove', true));
    }

    public function test_panel_keputusan_tampil_hanya_untuk_approver_yang_boleh_memutuskan(): void
    {
        $pj = $this->makePj([$this->makeIn()]);
        $this->login($this->fin)->get("/transport-pengajuan/{$pj}")->assertOk()->assertInertia(fn ($p) => $p->where('can.decide', true));
        $this->login($this->maker)->get("/transport-pengajuan/{$pj}")->assertOk()->assertInertia(fn ($p) => $p->where('can.decide', false)->where('can.edit', true)->where('can.cancel', true));
        $this->decide($this->fin, $pj, 'setuju');
        $this->login($this->fin)->get("/transport-pengajuan/{$pj}")->assertOk()->assertInertia(fn ($p) => $p->where('can.decide', false));
    }

    public function test_nomor_berhenti_di_batas(): void
    {
        DB::table('transport_input')->insert(['no_doc' => 'TD-2026-99999', 'tgl_doc' => '2026-12-01', 'nopol' => 'B', 'km_awal' => 1, 'km_akhir' => 2, 'rute' => 'r', 'keperluan' => 'k', 'total' => 1, 'coa' => '6202-01-01',
            'nm_coa' => 'x', 'bukti_path' => 'uploads/transport/x.pdf', 'bukti_nama' => 'x.pdf', 'created_by' => $this->maker->id_user]);
        $this->login($this->maker)->post('/transport', $this->inBody())->assertSessionHasErrors('nomor');
        $this->assertSame(1, DB::table('transport_input')->count());
    }
}
