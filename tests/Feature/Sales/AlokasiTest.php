<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Alokasi;
use App\Support\RekeningKoranParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Alokasi rekening koran (RE modul alokasi Sendigs): parser BCA/OCBC, pratinjau, unggah atomik, alokasi manual, split, penampung, dan Historical.
 * Kasus yang di Sendigs lolos (endpoint tanpa izin, SQL injection bank, format dari klien, berkas tanpa batas, split tanpa kunci) diuji sebagai penolakan.
 */
class AlokasiTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $bca;

    private int $ocbc;

    private string $docRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-alk-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_13_090000_master_bank', '2026_12_30_090000_alokasi'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $this->maker = $this->account('alk_maker');
        $this->viewer = $this->account('alk_viewer');
        $this->grant($this->maker, 'alokasi', 'lihat', 'tambah', 'ubah');
        $this->grant($this->viewer, 'alokasi', 'lihat');
        foreach (['alokasi_pengembalian_kasbon', 'alokasi_mutasi', 'alokasi_transaksi_bank', 'alokasi_pembayaran', 'alokasi_kalibrasi', 'historical_alokasi'] as $k) {
            $this->grant($this->maker, $k, 'lihat');
        }
        $l1 = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Central Asia']);
        $l2 = DB::table('list_bank')->insertGetId(['nama_bank' => 'OCBC NISP']);
        $l3 = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Lain']);
        $this->bca = DB::table('ms_bank')->insertGetId(['bank' => (string) $l1, 'rekening' => '1234567890', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
        $this->ocbc = DB::table('ms_bank')->insertGetId(['bank' => (string) $l2, 'rekening' => '7770001', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-02', 'deleted' => '0']);
        DB::table('ms_bank')->insert(['bank' => (string) $l3, 'rekening' => '999', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-03', 'deleted' => '0']);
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

    private function bcaCsv(?array $rows = null): string
    {
        $rows ??= [['01/12/2026', 'TRSF E-BANKING CR PT ABC', '0000', '1,000,000.00 CR', '5,000,000.00'], ['02/12/2026', 'BIAYA ADM', '0000', '25,000.00 DB', '4,975,000.00']];
        $lines = ['No. rekening : 1234567890', 'Nama : PT LABMANIA', 'Kode Mata Uang : IDR', 'Periode : 01/12/2026 - 15/12/2026', 'Tanggal,Keterangan,Cabang,Jumlah,Saldo', '', 'x'];
        foreach ($rows as $r) {
            $lines[] = '"'.implode('","', $r).'"';
        }
        $lines[] = '"Saldo Awal : 4,000,000.00"';
        $lines[] = '"Mutasi Debet : 1,000,000.00"';

        return implode("\n", $lines)."\n";
    }

    private function ocbcCsv(): string
    {
        $lines = ['x', 'x,,,,,,,"500,000.00"', 'PERIOD :,01/12/2026 - 10/12/2026', 'ACCOUNT NO :,7770001', 'TOTAL DEBIT :,,"20,000.00"', 'TOTAL CREDIT :,,"200,000.00"', ',,,,,,CLOSING BALANCE :,"680,000.00"', 'h', 'h', 'h',
            '03/12/2026,,\'REF1,CHQ1,SETORAN TUNAI,"0.00","200,000.00","700,000.00"', '04/12/2026,,REF2,,BIAYA,"20,000.00","0.00","680,000.00"'];

        return implode("\n", $lines)."\n";
    }

    private function upload(string $csv, ?int $bank = null, ?User $by = null, string $name = 'rk.csv')
    {
        return $this->login($by ?? $this->maker)->post('/alokasi', ['id_bank' => $bank ?? $this->bca, 'file' => UploadedFile::fake()->createWithContent($name, $csv)]);
    }

    public function test_migrasi_membuat_tabel_dan_tujuh_menu_tanpa_hak_otomatis(): void
    {
        foreach (['tr_alokasi', 'tr_alokasi_detail', 'tr_alokasi_split', 'log_alokasi_history'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertSame(7, DB::table('ms_menu')->where('kelompok', 12)->count());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Penerimaan', config('navigation-groups.m_non_operation')[12]);
        $aksi = DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'alokasi')->value('id'))->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame(['lihat', 'tambah', 'ubah'], $aksi);
        (require base_path('database/migrations/2026_12_30_090000_alokasi.php'))->up();
        $this->assertSame(7, DB::table('ms_menu')->where('kelompok', 12)->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $id = (int) DB::table('tr_alokasi_detail')->value('id');
        $as = $this->login($this->account('alk_nobody'));
        foreach (['/alokasi', '/alokasi/data', "/alokasi/{$id}", "/alokasi/{$id}/split", '/alokasi/mutasi', '/alokasi/mutasi/data', '/alokasi/kalibrasi', '/alokasi/pembayaran', '/alokasi/pengembalian-kasbon', '/alokasi/transaksi-bank',
            '/alokasi/historical', '/alokasi/historical/data'] as $url) {
            $code = $as->get($url)->getStatusCode(); $this->assertSame(403, $code, $url);
        }
        $as->post('/alokasi', ['id_bank' => $this->bca, 'file' => UploadedFile::fake()->createWithContent('a.csv', $this->bcaCsv())])->assertForbidden();
        $as->post('/alokasi/preview', ['id_bank' => $this->bca, 'file' => UploadedFile::fake()->createWithContent('a.csv', $this->bcaCsv())])->assertForbidden();
        $as->post('/alokasi/manual', [])->assertForbidden();
        $as->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 3, 'nominal' => '1000000']]])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/alokasi')->assertOk();
        $v->get("/alokasi/{$id}")->assertOk();
        $v->get("/alokasi/{$id}/split")->assertForbidden();
        $v->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 3, 'nominal' => '1000000']]])->assertForbidden();
        $v->post('/alokasi/manual', [])->assertForbidden();
        $v->get('/alokasi/mutasi')->assertForbidden(); // hak per penampung
    }

    public function test_parser_bca_dan_ocbc_dan_pemisah_titik_koma(): void
    {
        $p = RekeningKoranParser::parse(RekeningKoranParser::read($this->tmp($this->bcaCsv())), RekeningKoranParser::BCA);
        $this->assertSame([], $p['errors']);
        $this->assertSame(['1234567890', '2026-12-01', '2026-12-15', 2], [$p['header']['account_no'], $p['header']['periode_from'], $p['header']['periode_to'], count($p['rows'])]);
        $this->assertSame([1000000.0, 0.0, 0.0, 25000.0], [$p['rows'][0]['nominal_debit'], $p['rows'][0]['nominal_kredit'], $p['rows'][1]['nominal_debit'], $p['rows'][1]['nominal_kredit']]);
        $o = RekeningKoranParser::parse(RekeningKoranParser::read($this->tmp($this->ocbcCsv())), RekeningKoranParser::OCBC);
        $this->assertSame([], $o['errors']);
        $this->assertSame(['7770001', 500000.0, 2, 'REF1'], [$o['header']['account_no'], $o['header']['saldo_awal'], count($o['rows']), $o['rows'][0]['reference_no']]);
        $this->assertSame([200000.0, 0.0, 0.0, 20000.0], [$o['rows'][0]['nominal_debit'], $o['rows'][0]['nominal_kredit'], $o['rows'][1]['nominal_debit'], $o['rows'][1]['nominal_kredit']]);
        $semi = str_replace('","', '";"', $this->bcaCsv());
        $this->assertCount(2, RekeningKoranParser::parse(RekeningKoranParser::read($this->tmp($semi)), RekeningKoranParser::BCA)['rows']);
        $this->assertSame(RekeningKoranParser::BCA, RekeningKoranParser::formatFor('Bank Central Asia', 1));
        $this->assertSame(RekeningKoranParser::OCBC, RekeningKoranParser::formatFor(null, '22'));
        $this->assertNull(RekeningKoranParser::formatFor('Bank Lain', 5));
    }

    private function tmp(string $csv): string
    {
        $f = tempnam(sys_get_temp_dir(), 'alk');
        file_put_contents($f, $csv);

        return $f;
    }

    public function test_parser_melaporkan_baris_bermasalah_tanpa_notice(): void
    {
        $csv = $this->bcaCsv([['31/02/2026', 'X', '0', '1,000.00 CR', '1'], ['PEND', 'Y', '0', '2,000.00 DB', '1'], ['03/12/2026', 'Z', '0', 'abc CR', '1'], ['04/12/2026', 'OK', '0', '5,000.00 CR', '9']]);
        $p = RekeningKoranParser::parse(RekeningKoranParser::read($this->tmp($csv)), RekeningKoranParser::BCA);
        $this->assertCount(1, $p['rows']);
        $this->assertSame([8, 9, 10], array_keys($p['errors']));
        $this->assertStringContainsString('PEND', $p['errors'][9]);
        $short = RekeningKoranParser::parse(RekeningKoranParser::read($this->tmp("a\nb\nc\nd\ne\nf\ng\n\"04/12/2026\"\n")), RekeningKoranParser::BCA);
        $this->assertSame([], $short['rows']);
        $this->assertArrayHasKey(0, $short['errors']);
    }

    public function test_preview_tidak_menyimpan_dan_memberi_peringatan_duplikat(): void
    {
        $post = fn () => $this->login($this->maker)->post('/alokasi/preview', ['id_bank' => $this->bca, 'file' => UploadedFile::fake()->createWithContent('rk.csv', $this->bcaCsv())]);
        $j = $post()->assertOk()->json();
        $this->assertSame([2, [], []], [count($j['rows']), $j['errors'], $j['warnings']]);
        $this->assertSame(0, DB::table('tr_alokasi')->count());
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $w = $post()->assertOk()->json('warnings');
        $this->assertCount(2, $w); // berkas sama + transaksi sama
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors(); // duplikat hanya peringatan, tidak memblokir
        $this->assertSame(2, DB::table('tr_alokasi')->count());
    }

    public function test_unggah_atomik_nomor_berkas_privat_dan_validasi(): void
    {
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $this->upload($this->ocbcCsv(), $this->ocbc)->assertSessionHasNoErrors();
        $h = DB::table('tr_alokasi')->orderBy('id')->get();
        $this->assertSame(['001/RKN-KRG/XII/26', '002/RKN-KRG/XII/26'], $h->pluck('no_alokasi')->all());
        $this->assertSame(['open', 1000000.0, 25000.0], [$h[0]->status, (float) $h[0]->total_debit, (float) $h[0]->total_credit]);
        $this->assertSame(4, DB::table('tr_alokasi_detail')->count());
        $this->assertSame(4, DB::table('log_alokasi_history')->where('aksi', 'UPLOAD_REKENING')->count());
        $this->assertStringStartsWith('uploads/rekening_koran/', $h[0]->file_path);
        $this->assertFileExists($this->docRoot.'/'.$h[0]->file_path);
        $this->assertSame(64, strlen($h[0]->file_hash));
        // format dari master bank, bukan klien: bank tak dikenal parser ditolak, bank salah format memberi galat
        $this->upload($this->bcaCsv(), DB::table('ms_bank')->where('rekening', '999')->value('id'))->assertSessionHasErrors('id_bank');
        $this->upload($this->bcaCsv(), $this->ocbc)->assertSessionHasErrors('file');
        $this->upload($this->bcaCsv([['99/99/2026', 'X', '0', '1.00 CR', '1']]))->assertSessionHasErrors('file');
        $this->upload($this->bcaCsv(), 99999)->assertSessionHasErrors('id_bank');
        $this->upload($this->bcaCsv(), null, null, 'rk.exe')->assertSessionHasErrors('file');
        $this->upload(str_repeat('a', 5300000), null, null, 'besar.csv')->assertSessionHasErrors('file');
        $this->assertSame(2, DB::table('tr_alokasi')->count());
        $this->assertCount(2, File::files($this->docRoot.'/uploads/rekening_koran'));
    }

    public function test_alokasi_manual_butuh_hak_tambah_dan_validasi(): void
    {
        $ok = ['id_bank' => $this->bca, 'tanggal_transaksi' => '2026-12-10', 'keterangan' => 'Setoran manual', 'nominal_debit' => '500,000', 'nominal_kredit' => '', 'saldo' => '1000000'];
        $as = fn () => $this->login($this->maker);
        foreach ([['tanggal_transaksi' => '2026-02-31'], ['keterangan' => ''], ['nominal_debit' => '', 'nominal_kredit' => ''], ['nominal_debit' => '1', 'nominal_kredit' => '1'], ['nominal_debit' => '-5'], ['id_bank' => 99999], ['saldo' => 'abc']] as $bad) {
            $as()->post('/alokasi/manual', $bad + $ok)->assertSessionHasErrors();
        }
        $this->assertSame(0, DB::table('tr_alokasi_detail')->count());
        $as()->post('/alokasi/manual', $ok)->assertSessionHasNoErrors();
        $d = DB::table('tr_alokasi_detail')->first();
        $this->assertSame([500000.0, 0.0, 'manual', 0], [(float) $d->nominal_debit, (float) $d->nominal_kredit, $d->sumber, (int) $d->sts]);
        $this->assertSame(1, DB::table('log_alokasi_history')->where('aksi', 'MANUAL_INSERT')->count());
    }

    private function firstId(string $col = 'nominal_debit'): int
    {
        return (int) DB::table('tr_alokasi_detail')->where($col, '>', 0)->orderBy('id')->value('id');
    }

    public function test_split_total_harus_sama_sisa_dan_tersimpan_atomik(): void
    {
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $id = $this->firstId(); // masuk 1.000.000
        $as = fn () => $this->login($this->maker);
        $as()->get("/alokasi/{$id}/split")->assertOk()->assertJsonPath('sisa', '1000000')->assertJsonPath('arah', 'masuk');
        foreach ([[], 'x', [['jenis' => 9, 'nominal' => '1000000']], [['jenis' => 3, 'nominal' => '0']], [['jenis' => 3, 'nominal' => '999999']], [['jenis' => 3, 'nominal' => '600000'], ['jenis' => 4, 'nominal' => '300000']],
            [['jenis' => 3, 'nominal' => '1e6']], [['nominal' => '1000000']]] as $bad) {
            $as()->post("/alokasi/{$id}/split", ['splits' => $bad])->assertSessionHasErrors('splits');
        }
        $this->assertSame(0, DB::table('tr_alokasi_split')->count());
        $as()->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 3, 'nominal' => '600000'], ['jenis' => 4, 'nominal' => '400000.00']]])->assertSessionHasNoErrors();
        $this->assertSame([3, 4], DB::table('tr_alokasi_split')->orderBy('id')->pluck('jenis')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, (int) DB::table('tr_alokasi_detail')->where('id', $id)->value('sts'));
        $this->assertSame(1, DB::table('log_alokasi_history')->where('aksi', 'SPLIT_ALOKASI')->count());
        $as()->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 3, 'nominal' => '1000000']]])->assertSessionHasErrors('splits'); // sudah selesai: tidak bisa ganda
        $this->assertSame(2, DB::table('tr_alokasi_split')->count());
        $this->assertSame('open', DB::table('tr_alokasi')->value('status')); // baris keluar masih open
        $out = $this->firstId('nominal_kredit');
        $as()->post("/alokasi/{$out}/split", ['splits' => [['jenis' => 6, 'nominal' => '25000']]])->assertSessionHasNoErrors();
        $this->assertSame('selesai', DB::table('tr_alokasi')->value('status'));
    }

    public function test_arah_dana_janggal_hanya_peringatan_dan_tersimpan(): void
    {
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $id = $this->firstId(); // dana masuk, jenis 6 Pembayaran lazimnya keluar
        $res = $this->login($this->maker)->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 6, 'nominal' => '1000000']]]);
        $res->assertSessionHasNoErrors();
        $this->assertStringContainsString('Perhatian', (string) session('success'));
        $this->assertSame(1, DB::table('tr_alokasi_split')->where('jenis', 6)->count());
        $this->assertCount(1, Alokasi::splitView($id)['splits']);
    }

    public function test_daftar_detail_penampung_dan_historical(): void
    {
        $this->upload($this->bcaCsv())->assertSessionHasNoErrors();
        $id = $this->firstId();
        $this->login($this->maker)->post("/alokasi/{$id}/split", ['splits' => [['jenis' => 4, 'nominal' => '1000000']]])->assertSessionHasNoErrors();
        $q = fn (int $n, array $o = []) => http_build_query(['draw' => 1, 'start' => 0, 'length' => 25] + $o + ['columns' => array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1)),
            'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
        $as = fn () => $this->login($this->maker);
        $list = $as()->getJson('/alokasi/data?'.$q(9))->assertOk()->assertJsonPath('recordsTotal', 2)->json('data');
        $row = collect($list)->firstWhere('id', $id);
        $this->assertSame(['selesai', 'Mutasi'], [$row['status'], $row['jenis'][0]['label']]);
        $this->assertSame('open', collect($list)->firstWhere('nominal_kredit', '25000')['status']);
        $as()->getJson('/alokasi/data?'.$q(9, ['bank' => $this->ocbc]))->assertJsonPath('recordsFiltered', 0);
        $as()->getJson('/alokasi/data?'.$q(9, ['search' => ['value' => 'ADM', 'regex' => 'false']]))->assertJsonPath('recordsFiltered', 1);
        $as()->getJson("/alokasi/{$id}")->assertOk()->assertJsonPath('splits.0.label', 'Mutasi');
        $as()->getJson('/alokasi/mutasi/data?'.$q(6))->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.nominal', '1000000');
        $as()->getJson('/alokasi/pembayaran/data?'.$q(6))->assertJsonPath('recordsTotal', 0);
        $as()->getJson('/alokasi/historical/data?'.$q(6))->assertOk()->assertJsonPath('recordsTotal', 3);
        $as()->get('/alokasi')->assertOk()->assertInertia(fn ($p) => $p->where('canAdd', true)->has('banks', 3)->has('jenis', 8));
    }

    public function test_teks_berbahaya_tersimpan_sebagai_data_dan_tidak_ada_sql_injection(): void
    {
        $this->upload($this->bcaCsv([['01/12/2026', '<script>alert(1)</script>', '0', '1,000.00 CR', '1']]))->assertSessionHasNoErrors();
        $this->assertSame('<script>alert(1)</script>', DB::table('tr_alokasi_detail')->value('keterangan'));
        $this->login($this->maker)->getJson('/alokasi/data?draw=1&start=0&length=10&bank='.urlencode("1' OR '1'='1"))->assertStatus(422);
        $this->assertSame(1, DB::table('tr_alokasi_detail')->count());
    }
}
