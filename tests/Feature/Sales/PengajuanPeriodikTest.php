<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\BudgetPeriodik;
use App\Support\PengajuanPeriodik;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Pengajuan Pembayaran Periodik (RE pengajuan_rutin Sendigs): batch dan item dari master Budget Periodik, approval satu tingkat per item.
 * Kasus yang di Sendigs lolos (item tanpa keputusan dianggap Approve, periode bebas, lihat batch departemen lain, edit/hapus setelah diproses, setuju sendiri) diuji sebagai penolakan.
 */
class PengajuanPeriodikTest extends MasterTestCase
{
    private int $deptA;

    private int $deptB;

    private int $sewa;

    private int $internet;

    private int $asuransi;

    private User $root;

    private User $maker;

    private User $other;

    private User $nodept;

    private User $approver;

    private User $viewer;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-ppr-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_20_090000_budget_periodik', '2026_12_27_090000_pengajuan_periodik'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $this->deptA = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-A', 'nama' => 'Finance', 'aktif' => 1]);
        $this->deptB = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-B', 'nama' => 'HRD', 'aktif' => 1]);
        $m = fn (array $o) => DB::table('ms_budget_rutin')->insertGetId($o + ['departement' => $this->deptA, 'coa' => '6101-01-01', 'tipe' => 'bulan', 'tanggal' => '5', 'nilai' => 1000000, 'masa_berlaku' => 0,
            'masa_awal' => 0, 'aktif' => 1, 'boleh_ulang_periode' => 0]);
        $this->sewa = $m(['nama' => 'Sewa Kantor']);
        $this->internet = $m(['nama' => 'Internet', 'nilai' => 500000, 'masa_berlaku' => 3, 'masa_awal' => 1]);
        $this->asuransi = $m(['nama' => 'Asuransi', 'tipe' => 'tahun', 'tanggal' => '03/15/2026', 'nilai' => 2000000]);
        $this->root = $this->admin();
        $this->maker = $this->account('pp_maker');
        $this->other = $this->account('pp_other');
        $this->nodept = $this->account('pp_nodept');
        $this->approver = $this->account('pp_app');
        $this->viewer = $this->account('pp_viewer');
        DB::table('users')->where('id_user', $this->maker->id_user)->update(['department_id' => (string) $this->deptA]);
        DB::table('users')->where('id_user', $this->other->id_user)->update(['department_id' => (string) $this->deptB]);
        foreach ([$this->maker, $this->other, $this->nodept] as $u) {
            $this->grant($u, 'pengajuan_periodik', 'lihat', 'tambah', 'ubah', 'hapus');
        }
        $this->grant($this->viewer, 'pengajuan_periodik', 'lihat');
        $this->grant($this->approver, 'approval_pengajuan_periodik', 'lihat', 'approve');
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

    private function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /** Isian satu atau beberapa item: [id master => nilai biaya]. */
    private function body(array $biaya, array $o = []): array
    {
        $ids = array_keys($biaya);
        $per = fn ($v) => array_fill_keys($ids, $v);

        return $o + ['departement' => $this->deptA, 'periode' => '2026-12', 'biaya' => $biaya, 'ket' => $per('catatan'), 'bank' => $per('BCA'), 'no_rekening' => $per('1234567890'), 'nama_rekening' => $per('PT Contoh')];
    }

    private function make(array $biaya, array $o = [], ?User $by = null): int
    {
        $this->login($by ?? $this->maker)->post('/pengajuan-periodik', $this->body($biaya, $o))->assertSessionHasNoErrors();

        return (int) DB::table('tr_pengajuan_rutin')->orderByDesc('id')->value('id');
    }

    private function item(int $batch, int $master): ?object
    {
        return DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $batch)->where('id_budget', $master)->first();
    }

    private function decide(int $batch, array $dec, array $o = [], ?User $by = null)
    {
        return $this->login($by ?? $this->approver)->post("/approval/pengajuan-periodik/{$batch}", $o + ['decisions' => $dec]);
    }

    /** Putuskan semua item batch dengan satu keputusan. */
    private function decideAll(int $batch, string $d, string $note = 'alasan'): void
    {
        $dec = [];
        foreach (DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $batch)->where('item_status', 0)->pluck('id') as $id) {
            $dec[$id] = ['d' => $d, 'note' => $d === 'R' ? $note : ''];
        }
        $this->decide($batch, $dec)->assertSessionHasNoErrors();
    }

    public function test_migrasi_membuat_tabel_dan_dua_menu_tanpa_hak_otomatis(): void
    {
        foreach (['tr_pengajuan_rutin', 'tr_pengajuan_rutin_detail', 'tr_pengajuan_rutin_log'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $menu = fn (string $k) => DB::table('ms_menu')->where('kode', $k)->first();
        $this->assertSame([['/pengajuan-periodik', 10], ['/approval/pengajuan-periodik', 3]], array_map(fn ($k) => [$menu($k)->link, (int) $menu($k)->kelompok], ['pengajuan_periodik', 'approval_pengajuan_periodik']));
        $aksi = fn (string $k) => DB::table('ms_menu_aksi')->where('id_menu', $menu($k)->id)->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame([['hapus', 'lihat', 'tambah', 'ubah'], ['approve', 'lihat']], [$aksi('pengajuan_periodik'), $aksi('approval_pengajuan_periodik')]);
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Pembayaran Periodik', config('navigation-groups.m_non_operation')[10]);
        (require base_path('database/migrations/2026_12_27_090000_pengajuan_periodik.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'pengajuan_periodik')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $b = $this->make([$this->sewa => '900000']);
        $as = $this->login($this->account('pp_nobody'));
        foreach (['/pengajuan-periodik', '/pengajuan-periodik/data', '/pengajuan-periodik/create?dept='.$this->deptA, "/pengajuan-periodik/{$b}/detail", "/pengajuan-periodik/{$b}/edit", '/approval/pengajuan-periodik',
            '/approval/pengajuan-periodik/data', "/approval/pengajuan-periodik/{$b}"] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '1']))->assertForbidden();
        $as->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '1']))->assertForbidden();
        $as->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'x'])->assertForbidden();
        $as->post("/approval/pengajuan-periodik/{$b}", ['decisions' => []])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/pengajuan-periodik/create?dept='.$this->deptA)->assertForbidden();
        $v->post('/pengajuan-periodik', $this->body([$this->sewa => '1']))->assertForbidden();
        $this->decide($b, [1 => ['d' => 'A']], [], $this->maker)->assertForbidden();
        $this->assertSame(0, DB::table('tr_pengajuan_rutin_detail')->where('item_status', '<>', 0)->count());
    }

    public function test_batch_dibuat_dengan_nomor_nilai_dan_keterangan_dari_server(): void
    {
        $b = $this->make([$this->sewa => '900000', $this->internet => '450000'], ['biaya_total' => '1', 'nilai_total' => '1']);
        $h = DB::table('tr_pengajuan_rutin')->where('id', $b)->first();
        $this->assertSame(['BP-2612-001', 'rutin', $this->deptA, '2026-12', 1350000.0, 'aktif'], [$h->no_doc, $h->tipe, (int) $h->departement, $h->periode, (float) $h->nilai_total, $h->phase]);
        $s = $this->item($b, $this->sewa);
        $this->assertSame(['PI-2026-00001', 900000.0, 1000000.0, 'catatan', 0, 'BCA', $this->sewa.':2026-12'], [$s->no_item, (float) $s->nilai, (float) $s->budget, $s->keterangan, (int) $s->item_status, $s->bank, $s->lock_key]);
        $i = $this->item($b, $this->internet);
        $this->assertSame('Pembayaran ke-2 dari 3 - catatan', $i->keterangan); // masa_awal 1 + item ini
        $this->assertSame('BP-2612-002', DB::table('tr_pengajuan_rutin')->where('id', $this->make([$this->asuransi => '1500000']))->value('no_doc'));
        $this->assertSame($this->asuransi.':2026', $this->item((int) DB::table('tr_pengajuan_rutin')->max('id'), $this->asuransi)->lock_key);
        $this->assertSame(['ajukan'], DB::table('tr_pengajuan_rutin_log')->where('id_pengajuan', $b)->pluck('aksi')->all());
        $this->travelTo(now()->setDate(2027, 1, 5));
        $n = $this->make([$this->sewa => '1000000'], ['periode' => '2027-01']);
        $this->assertSame('BP-2701-001', DB::table('tr_pengajuan_rutin')->where('id', $n)->value('no_doc'));
        $this->assertSame('PI-2027-00001', $this->item($n, $this->sewa)->no_item);
    }

    public function test_validasi_isian_periode_biaya_dan_rekening(): void
    {
        $as = $this->login($this->maker);
        $bad = fn (array $biaya, array $o = []) => $as->post('/pengajuan-periodik', $this->body($biaya, $o))->assertSessionHasErrors();
        $bad([$this->sewa => '900000'], ['periode' => '2026-11']); // periode lampau
        $bad([$this->sewa => '900000'], ['periode' => '2027-03']); // lebih dari +2 bulan
        $bad([$this->sewa => '900000'], ['periode' => 'bukan']);
        $bad([$this->sewa => '1000001']); // melebihi master
        $bad([$this->sewa => '-5']);
        $bad([$this->sewa => 'abc']);
        $bad([$this->sewa => '1e5']);
        $bad([$this->sewa => '0']); // tidak ada item terisi
        $bad([], ['biaya' => []]);
        $bad([$this->sewa => '900000'], ['no_rekening' => [$this->sewa => 'abc']]);
        $bad([$this->sewa => '900000'], ['bank' => [$this->sewa => '']]);
        $bad([$this->sewa => '900000'], ['nama_rekening' => [$this->sewa => str_repeat('A', 101)]]);
        $bad([$this->sewa => '900000'], ['ket' => [$this->sewa => str_repeat('K', 401)]]);
        $bad([999999 => '1000'], ['bank' => [999999 => 'BCA'], 'no_rekening' => [999999 => '123456'], 'nama_rekening' => [999999 => 'X'], 'ket' => []]); // master tidak ada
        $bad([$this->sewa => '900000'], ['departement' => $this->deptB]); // departemen lain
        $this->assertSame(0, DB::table('tr_pengajuan_rutin')->count());
        $this->make([$this->sewa => '1000000'], ['periode' => '2027-02']); // bulan ke-2 ke depan boleh
    }

    public function test_departemen_dipaksa_server_dan_pengguna_tanpa_departemen_ditolak(): void
    {
        $b = $this->make([$this->sewa => '900000']);
        $as = $this->login($this->other);
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '900000'], ['departement' => $this->deptA]))->assertSessionHasErrors('departement');
        $as->get("/pengajuan-periodik/{$b}/detail")->assertForbidden();
        $as->get("/pengajuan-periodik/{$b}/edit")->assertForbidden();
        $as->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '1']))->assertSessionHasErrors('departement');
        $as->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'x'])->assertSessionHasErrors('departement');
        $as->get('/pengajuan-periodik/create?dept='.$this->deptA)->assertForbidden();
        $nd = $this->login($this->nodept);
        $nd->post('/pengajuan-periodik', $this->body([$this->sewa => '900000']))->assertSessionHasErrors('departement');
        $nd->get('/pengajuan-periodik/create?dept='.$this->deptA)->assertForbidden();
        $this->assertSame([], $nd->getJson('/pengajuan-periodik/data')->assertOk()->json('data'));
        $this->assertSame([], $nd->getJson('/pengajuan-periodik/data?mode=item')->assertOk()->json('data'));
        $this->assertSame([], $this->login($this->nodept)->get('/pengajuan-periodik')->assertOk()->viewData('page')['props']['departments']);
        $this->login($this->root)->post('/pengajuan-periodik', $this->body([$this->sewa => '900000'], ['periode' => '2027-01']))->assertSessionHasNoErrors(); // Superadmin lintas departemen
    }

    public function test_satu_item_aktif_per_master_dan_periode(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 20)); // jendela Okt-Des: dua periode dalam tahun yang sama untuk master Tahunan
        $this->make([$this->sewa => '900000'], ['periode' => '2026-10']);
        $as = $this->login($this->maker);
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '800000'], ['periode' => '2026-10']))->assertSessionHasErrors('biaya'); // periode sama terkunci
        $this->make([$this->sewa => '800000'], ['periode' => '2026-11']); // periode lain boleh
        $this->make([$this->asuransi => '1500000'], ['periode' => '2026-10']);
        $this->login($this->maker)->post('/pengajuan-periodik', $this->body([$this->asuransi => '1500000'], ['periode' => '2026-11']))->assertSessionHasErrors('biaya'); // tahunan: kunci per tahun
        $this->assertSame(1, DB::table('tr_pengajuan_rutin_detail')->where('id_budget', $this->asuransi)->count());
        // Kunci juga ditegakkan database, bukan hanya aplikasi.
        $this->expectException(QueryException::class);
        DB::table('tr_pengajuan_rutin_detail')->where('id_budget', $this->sewa)->where('lock_key', $this->sewa.':2026-11')->update(['lock_key' => $this->sewa.':2026-10']);
    }

    public function test_boleh_ulang_periode_tidak_mengunci(): void
    {
        DB::table('ms_budget_rutin')->where('id', $this->sewa)->update(['boleh_ulang_periode' => 1]);
        $a = $this->make([$this->sewa => '900000']);
        $b = $this->make([$this->sewa => '800000']);
        $this->assertNull($this->item($a, $this->sewa)->lock_key);
        $this->assertNull($this->item($b, $this->sewa)->lock_key);
    }

    public function test_masa_berlaku_menghitung_pembayaran_ke_dan_menolak_bila_habis_atau_menunggu_terakhir(): void
    {
        // masa_berlaku 3, masa_awal 1: pembayaran ke-2 (Des), ke-3 (Jan, terakhir); sesudah itu terkunci "terakhir menunggu".
        $a = $this->make([$this->internet => '500000']);
        $this->decideAll($a, 'A');
        $b = $this->make([$this->internet => '500000'], ['periode' => '2027-01']);
        $this->assertSame('Pembayaran ke-3 dari 3 - catatan', $this->item($b, $this->internet)->keterangan);
        $this->login($this->maker)->post('/pengajuan-periodik', $this->body([$this->internet => '500000'], ['periode' => '2027-02']))->assertSessionHasErrors('biaya');
        $this->decideAll($b, 'A');
        $this->login($this->maker)->post('/pengajuan-periodik', $this->body([$this->internet => '500000'], ['periode' => '2027-02']))->assertSessionHasErrors('biaya'); // masa habis
        $rows = collect(PengajuanPeriodik::formRows($this->deptA, '2027-02')['rows'])->pluck('id')->all();
        $this->assertNotContains($this->internet, $rows);
    }

    public function test_baris_form_menandai_lock_dan_menyembunyikan_item_tak_berlaku(): void
    {
        DB::table('ms_budget_rutin')->insert(['departement' => $this->deptA, 'coa' => '6101-01-01', 'nama' => 'Nonaktif', 'tipe' => 'bulan', 'tanggal' => '1', 'nilai' => 1, 'masa_berlaku' => 0, 'masa_awal' => 0, 'aktif' => 0, 'boleh_ulang_periode' => 0]);
        $this->make([$this->sewa => '900000']);
        $f = PengajuanPeriodik::formRows($this->deptA, '2026-12');
        $byId = collect($f['rows'])->keyBy('id');
        $this->assertSame('lock', $byId[$this->sewa]['state']);
        $this->assertSame('free', $byId[$this->asuransi]['state']);
        $this->assertSame(1, $f['hidden']);
        $this->assertSame('lock', end($f['rows'])['state'], 'baris terkunci di bawah');
        $this->assertSame('free', collect(PengajuanPeriodik::formRows($this->deptA, '2027-01')['rows'])->keyBy('id')[$this->sewa]['state']);
    }

    public function test_dokumen_divalidasi_privat_dan_dibuang_saat_gagal_diganti_atau_dibatalkan(): void
    {
        $as = $this->login($this->maker);
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '900000'], ['doc' => [$this->sewa => UploadedFile::fake()->create('shell.php', 1)]]))->assertSessionHasErrors('doc');
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '900000'], ['doc' => [$this->sewa => UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;')]]))->assertSessionHasErrors('doc');
        $as->post('/pengajuan-periodik', $this->body([$this->sewa => '2000000'], ['doc' => [$this->sewa => $this->pdf()]]))->assertSessionHasErrors('biaya'); // gagal sesudah unggah
        $this->assertSame(0, DB::table('tr_pengajuan_rutin')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/pengajuan_periodik/*') ?: [], 'berkas dibuang saat gagal');
        $b = $this->make([$this->sewa => '900000'], ['doc' => [$this->sewa => $this->pdf('a.pdf')]]);
        $old = $this->docRoot.'/'.$this->item($b, $this->sewa)->doc_path;
        $this->assertFileExists($old);
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '900000'], ['doc' => [$this->sewa => $this->pdf('b.pdf')]]))->assertSessionHasNoErrors();
        $new = $this->docRoot.'/'.$this->item($b, $this->sewa)->doc_path;
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($new);
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'Salah input'])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist($new);
    }

    public function test_edit_mengubah_menambah_dan_menghapus_item_selama_semua_menunggu(): void
    {
        $b = $this->make([$this->sewa => '900000', $this->asuransi => '1500000']);
        $this->login($this->other)->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '1']))->assertSessionHasErrors('departement');
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '1200000']))->assertSessionHasErrors('biaya'); // melebihi master
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '700000', $this->internet => '400000']))->assertSessionHasNoErrors();
        $this->assertSame([700000.0, 400000.0], [(float) $this->item($b, $this->sewa)->nilai, (float) $this->item($b, $this->internet)->nilai]);
        $this->assertNull($this->item($b, $this->asuransi), 'item yang dikosongkan dihapus');
        $this->assertSame(1100000.0, (float) DB::table('tr_pengajuan_rutin')->where('id', $b)->value('nilai_total'));
        $this->assertSame('Pembayaran ke-2 dari 3 - catatan', $this->item($b, $this->internet)->keterangan);
        $this->assertSame(['ajukan', 'ubah'], DB::table('tr_pengajuan_rutin_log')->where('id_pengajuan', $b)->orderBy('id')->pluck('aksi')->all());
        $this->login($this->maker)->get("/pengajuan-periodik/{$b}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('PengajuanPeriodik/Form')->where('batch.no_doc', 'BP-2612-001'));
        $this->decideAll($b, 'A');
        $as = $this->login($this->maker);
        $as->post("/pengajuan-periodik/{$b}", $this->body([$this->sewa => '1']))->assertSessionHasErrors('id');
        $as->get("/pengajuan-periodik/{$b}/edit")->assertStatus(422);
        $as->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame(700000.0, (float) $this->item($b, $this->sewa)->nilai);
    }

    public function test_batal_melepas_kunci_dan_wajib_alasan(): void
    {
        $b = $this->make([$this->sewa => '900000']);
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}/batal", [])->assertSessionHasErrors('alasan');
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'Salah periode'])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', DB::table('tr_pengajuan_rutin')->where('id', $b)->value('phase'));
        $this->assertNull($this->item($b, $this->sewa)->lock_key);
        $this->assertSame([], $this->login($this->maker)->getJson('/pengajuan-periodik/data')->json('data'));
        $this->make([$this->sewa => '900000']); // periode yang sama kini bebas lagi
        $this->assertSame(['dibatalkan', 'Salah periode'], [DB::table('tr_pengajuan_rutin')->where('id', $b)->value('phase'), DB::table('tr_pengajuan_rutin')->where('id', $b)->value('alasan_close')]);
        $this->login($this->maker)->post("/pengajuan-periodik/{$b}/batal", ['alasan' => 'lagi'])->assertSessionHasErrors('id');
        $this->assertSame(0, (int) BudgetPeriodik::usage([$this->sewa])[$this->sewa]['pend'] - 1);
    }

    public function test_keputusan_wajib_eksplisit_per_item_dan_final(): void
    {
        $b = $this->make([$this->sewa => '900000', $this->asuransi => '1500000']);
        $s = $this->item($b, $this->sewa)->id;
        $a = $this->item($b, $this->asuransi)->id;
        $this->decide($b, [])->assertSessionHasErrors('decisions');
        $this->decide($b, [$s => ['d' => 'A']])->assertSessionHasErrors('decisions'); // item lain tidak diputuskan: tidak dianggap Approve
        $this->decide($b, [$s => ['d' => 'A'], $a => ['d' => 'X']])->assertSessionHasErrors('decisions'); // nilai aneh
        $this->decide($b, [$s => ['d' => 'A'], $a => []])->assertSessionHasErrors('decisions');
        $this->decide($b, [$s => ['d' => 'A'], $a => ['d' => 'R', 'note' => '']])->assertSessionHasErrors('decisions'); // reject wajib alasan
        $this->decide($b, [$s => ['d' => 'A'], 99999 => ['d' => 'A']])->assertSessionHasErrors('decisions'); // item asing
        $this->assertSame(0, DB::table('tr_pengajuan_rutin_detail')->where('item_status', '<>', 0)->count(), 'tidak ada yang berubah bila ada yang tidak valid');
        $this->decide($b, [$s => ['d' => 'A'], $a => ['d' => 'R', 'note' => '']], ['umum' => 'Dokumen kurang'])->assertSessionHasNoErrors(); // alasan umum menggantikan
        $i = $this->item($b, $this->asuransi);
        $this->assertSame([8, 'Dokumen kurang', $this->approver->id_user, null], [(int) $i->item_status, $i->item_reject_ket, (int) $i->item_approved_by, $i->lock_key]);
        $this->assertSame([1, $this->sewa.':2026-12'], [(int) $this->item($b, $this->sewa)->item_status, $this->item($b, $this->sewa)->lock_key]);
        $this->decide($b, [$s => ['d' => 'R', 'note' => 'x']])->assertSessionHasErrors('id'); // tidak ada lagi yang menunggu: final
        $this->assertSame('putus', DB::table('tr_pengajuan_rutin_log')->where('id_pengajuan', $b)->orderByDesc('id')->value('aksi'));
        $this->assertSame('P', $this->login($this->approver)->getJson('/pengajuan-periodik/'.$b.'/detail')->assertOk()->json('status'));
    }

    public function test_pembuat_tidak_memutuskan_batchnya_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('pp_both');
        DB::table('users')->where('id_user', $both->id_user)->update(['department_id' => (string) $this->deptA]);
        $this->grant($both, 'pengajuan_periodik', 'lihat', 'tambah');
        $this->grant($both, 'approval_pengajuan_periodik', 'lihat', 'approve');
        $b = $this->make([$this->sewa => '900000'], [], $both);
        $s = $this->item($b, $this->sewa)->id;
        $this->decide($b, [$s => ['d' => 'A']], [], $both)->assertSessionHasErrors('id');
        $this->assertSame(0, (int) $this->item($b, $this->sewa)->item_status);
        $own = $this->make([$this->asuransi => '1500000'], [], $this->root);
        $this->decide($own, [$this->item($own, $this->asuransi)->id => ['d' => 'A']], [], $this->root)->assertSessionHasNoErrors();
    }

    public function test_batch_ditolak_boleh_diajukan_ulang_dengan_riwayat_dan_ditutup(): void
    {
        $b = $this->make([$this->sewa => '900000']);
        $first = $this->item($b, $this->sewa);
        $this->decideAll($b, 'R', 'Rekening salah');
        $this->assertNull($this->item($b, $this->sewa)->lock_key);
        $state = collect(PengajuanPeriodik::formRows($this->deptA, '2026-12')['rows'])->keyBy('id')[$this->sewa];
        $this->assertSame(['back', $first->no_item, 'Rekening salah'], [$state['state'], $state['back']['no_item'], $state['back']['note']]);
        $r = $this->make([$this->sewa => '900000']);
        $second = $this->item($r, $this->sewa);
        $this->assertSame($first->no_item, $second->revisi_dari);
        $this->assertSame($second->no_item, $this->item($b, $this->sewa)->diajukan_ulang_sebagai);
        $d = $this->login($this->maker)->getJson("/pengajuan-periodik/{$r}/detail")->assertOk()->json('items.0');
        $this->assertSame([['no' => $first->no_item, 'note' => 'Rekening salah']], $d['chain']);
        // Item ditolak yang sudah diajukan ulang tidak dapat ditutup; yang belum dapat, dan tidak muncul lagi di form.
        $this->login($this->maker)->post('/pengajuan-periodik/item/'.$first->id.'/tutup', ['note' => 'x'])->assertSessionHasErrors('id');
        $this->decideAll($r, 'R', 'Masih salah');
        $this->login($this->maker)->post('/pengajuan-periodik/item/'.$second->id.'/tutup', [])->assertSessionHasErrors('note');
        $this->login($this->other)->post('/pengajuan-periodik/item/'.$second->id.'/tutup', ['note' => 'x'])->assertSessionHasErrors('departement');
        $this->login($this->maker)->post('/pengajuan-periodik/item/'.$second->id.'/tutup', ['note' => 'Tidak jadi dibayar'])->assertSessionHasNoErrors();
        $this->assertSame('Tidak jadi dibayar', DB::table('tr_pengajuan_rutin_detail')->where('id', $second->id)->value('closed_note'));
        $this->assertNotContains($this->sewa, collect(PengajuanPeriodik::formRows($this->deptA, '2026-12')['rows'])->pluck('id')->all());
        $this->login($this->maker)->post('/pengajuan-periodik/item/'.$second->id.'/tutup', ['note' => 'lagi'])->assertSessionHasErrors('id');
    }

    public function test_pemakaian_budget_periodik_terisi_dari_pengajuan(): void
    {
        $u = fn () => BudgetPeriodik::usage([$this->sewa, $this->internet]);
        $this->assertSame([0, 0, null], [$u()[$this->sewa]['in_sys'], $u()[$this->sewa]['pend'], $u()[$this->sewa]['rej']]);
        $a = $this->make([$this->sewa => '900000', $this->internet => '500000']);
        $this->assertSame([0, 1], [$u()[$this->sewa]['in_sys'], $u()[$this->sewa]['pend']]);
        $this->decide($a, [$this->item($a, $this->sewa)->id => ['d' => 'A'], $this->item($a, $this->internet)->id => ['d' => 'R', 'note' => 'Kontrak habis']])->assertSessionHasNoErrors();
        $this->assertSame([1, 0, null], [$u()[$this->sewa]['in_sys'], $u()[$this->sewa]['pend'], $u()[$this->sewa]['rej']]);
        $this->assertSame([0, 0], [$u()[$this->internet]['in_sys'], $u()[$this->internet]['pend']]);
        $this->assertSame(['no' => $this->item($a, $this->internet)->no_item, 'note' => 'Kontrak habis'], $u()[$this->internet]['rej']);
        $m = collect(BudgetPeriodik::masters($this->deptA))->keyBy('id');
        $this->assertSame([1, 0], [$m[$this->sewa]['in_sys'], $m[$this->sewa]['pend']]);
        $this->make([$this->internet => '500000'], ['periode' => '2027-01']);
        $this->assertNull($u()[$this->internet]['rej'], 'pengajuan yang lebih baru menggantikan penolakan lama');
    }

    public function test_daftar_menerima_parameter_kolom_dan_membatasi_departemen(): void
    {
        $msB = DB::table('ms_budget_rutin')->insertGetId(['departement' => $this->deptB, 'coa' => '6101-01-01', 'nama' => 'Air', 'tipe' => 'bulan', 'tanggal' => '1', 'nilai' => 300000, 'masa_berlaku' => 0, 'masa_awal' => 0,
            'aktif' => 1, 'boleh_ulang_periode' => 0]);
        $a = $this->make([$this->sewa => '900000']);
        $b = $this->make([$msB => '250000'], ['departement' => $this->deptB], $this->other);
        $q = fn (int $n, array $x = []) => http_build_query($x + ['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => array_fill(0, $n, ['data' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']])]);
        $ids = fn (User $u, string $url) => array_column($this->login($u)->getJson($url)->assertOk()->json('data'), 'id');
        $this->assertSame([$a], $ids($this->maker, '/pengajuan-periodik/data?'.$q(8)));
        $this->assertSame([$b], $ids($this->other, '/pengajuan-periodik/data?'.$q(8)));
        $this->assertEqualsCanonicalizing([$a, $b], $ids($this->root, '/pengajuan-periodik/data?'.$q(8)));
        $this->assertCount(1, $this->login($this->maker)->getJson('/pengajuan-periodik/data?'.$q(7, ['mode' => 'item']))->assertOk()->json('data'));
        $this->assertSame([], $ids($this->maker, '/pengajuan-periodik/data?'.$q(8, ['view' => 'rec'])));
        $this->assertSame([$a], $ids($this->maker, '/pengajuan-periodik/data?'.$q(8, ['q' => 'BP-2612-001'])));
        $this->assertEqualsCanonicalizing([$a, $b], $ids($this->approver, '/approval/pengajuan-periodik/data?'.$q(8)));
        $this->decideAll($a, 'A');
        $this->assertSame([$b], $ids($this->approver, '/approval/pengajuan-periodik/data?'.$q(8)));
        $this->assertCount(1, $this->login($this->approver)->getJson('/approval/pengajuan-periodik/data?'.$q(7, ['tab' => 'rec']))->assertOk()->json('data'));
        $rec = $this->login($this->maker)->getJson('/pengajuan-periodik/data?'.$q(8, ['view' => 'rec', 'filter' => 'A']))->assertOk()->json('data.0');
        $this->assertSame(['A', 'Approved'], [$rec['status'], $rec['status_label']]);
        $this->assertSame([], $ids($this->maker, '/pengajuan-periodik/data?'.$q(8, ['view' => 'rec', 'filter' => 'R'])));
    }

    public function test_detail_dokumen_dan_halaman_inertia(): void
    {
        $b = $this->make([$this->sewa => '900000'], ['doc' => [$this->sewa => $this->pdf('nota.pdf')]]);
        $docId = $this->item($b, $this->sewa)->id;
        $this->login($this->maker)->get("/documents/pengajuan_periodik/{$docId}")->assertOk();
        $this->login($this->approver)->get("/documents/pengajuan_periodik/{$docId}")->assertOk();
        $this->login($this->root)->get("/documents/pengajuan_periodik/{$docId}")->assertOk();
        $this->login($this->other)->get("/documents/pengajuan_periodik/{$docId}")->assertForbidden(); // departemen lain
        $this->login($this->account('pp_none'))->get("/documents/pengajuan_periodik/{$docId}")->assertForbidden();
        $this->login($this->maker)->get('/documents/pengajuan_periodik/99999')->assertNotFound();
        $as = $this->login($this->maker);
        $as->get('/pengajuan-periodik')->assertOk()->assertInertia(fn ($p) => $p->component('PengajuanPeriodik/Index')->where('canAdd', true)->where('waitTotal', 1)->has('departments', 1));
        $as->get('/pengajuan-periodik/create?dept='.$this->deptA.'&periode=2027-01')->assertOk()->assertInertia(fn ($p) => $p->component('PengajuanPeriodik/Form')->where('periode', '2027-01')->has('rows', 3));
        $as->get('/pengajuan-periodik/create?dept='.$this->deptA.'&periode=2020-01')->assertOk()->assertInertia(fn ($p) => $p->where('periode', '2026-12'));
        $as->getJson("/pengajuan-periodik/{$b}/detail")->assertOk()->assertJsonPath('items.0.doc.href', "/documents/pengajuan_periodik/{$docId}")->assertJsonPath('editable', true);
        $this->login($this->approver)->get("/approval/pengajuan-periodik/{$b}")->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalPengajuanPeriodik/Proses')->where('canDecide', true)->has('batch.items', 1));
        $this->login($this->approver)->get('/approval/pengajuan-periodik')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalPengajuanPeriodik/Index')->where('waitTotal', 1)->where('canApprove', true));
        $this->decideAll($b, 'A');
        $this->login($this->approver)->get("/approval/pengajuan-periodik/{$b}")->assertStatus(422);
    }

    public function test_halaman_proses_dapat_dilihat_pemegang_hak_lihat_tetapi_tidak_dapat_memutuskan(): void
    {
        $b = $this->make([$this->sewa => '900000']);
        $reader = $this->account('pp_reader');
        $this->grant($reader, 'approval_pengajuan_periodik', 'lihat');
        $this->login($reader)->get("/approval/pengajuan-periodik/{$b}")->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalPengajuanPeriodik/Proses')->where('canDecide', false)->where('canApprove', false));
        $this->decide($b, [$this->item($b, $this->sewa)->id => ['d' => 'A']], [], $reader)->assertForbidden();
        $this->assertSame(0, (int) $this->item($b, $this->sewa)->item_status);
        $this->login($this->approver)->get('/approval/pengajuan-periodik')->assertOk()->assertInertia(fn ($p) => $p->where('recTotal', 0));
        $this->login($this->maker)->get('/pengajuan-periodik')->assertOk()->assertInertia(fn ($p) => $p->where('recTotal', 0)->where('bulanLabel', 'Desember 2026'));
    }

    public function test_item_ditolak_membawa_nominal_awal_untuk_pengajuan_ulang(): void
    {
        $b = $this->make([$this->sewa => '850000']);
        $this->decideAll($b, 'R', 'Salah rekening');
        $back = collect(PengajuanPeriodik::formRows($this->deptA, '2026-12')['rows'])->keyBy('id')[$this->sewa]['back'];
        $this->assertSame('850000', $back['nilai']);
    }

    public function test_nomor_batch_berhenti_di_batas(): void
    {
        DB::table('tr_pengajuan_rutin')->insert(['no_doc' => 'BP-2612-999', 'departement' => $this->deptA, 'periode' => '2026-12', 'tanggal_doc' => '2026-12-01', 'created_by' => $this->maker->id_user]);
        $this->login($this->maker)->post('/pengajuan-periodik', $this->body([$this->sewa => '900000']))->assertSessionHasErrors('nomor');
        $this->assertSame(1, DB::table('tr_pengajuan_rutin')->count());
    }
}
