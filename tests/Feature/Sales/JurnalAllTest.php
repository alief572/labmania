<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\JurnalAll;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Master\MasterTestCase;

/**
 * Jurnal All dan Report Jurnal All (RE modul jurnal_all dan report_jurnal_all Sendigs): antrean tr_jurnal sts 0, Posting ke DB GL (javh/jarh/japh + jurnal), report sts 1.
 * Kasus yang di Sendigs lolos (posting ganda, jurnal tidak balance, tanpa izin Manage, kegagalan di tengah dua database) diuji sebagai penolakan atau kompensasi.
 */
class JurnalAllTest extends MasterTestCase
{
    private User $poster;

    private User $viewer;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        (require base_path('database/migrations/2026_12_16_110000_tr_jurnal.php'))->up();
        (require base_path('database/migrations/2027_01_05_090000_jurnal_all.php'))->up();
        $this->invoiceTables();
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        $gl = DB::connection('gl_test');
        $gl->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        $gl->statement('CREATE TABLE javh (nomor TEXT PRIMARY KEY, tgl TEXT, jml REAL, koreksi_no TEXT, kdcab TEXT, jenis TEXT, keterangan TEXT, bulan INT, tahun INT, user_id TEXT, memo TEXT, tgl_jvkoreksi TEXT, ho_valid TEXT)');
        $gl->statement('CREATE TABLE jarh (nomor TEXT PRIMARY KEY, kd_pembayaran TEXT, tgl TEXT, jml REAL, kdcab TEXT, jenis_reff TEXT, no_reff TEXT, customer TEXT, terima_dari TEXT, jenis_ar TEXT, note TEXT, valid TEXT, tgl_valid TEXT, user_id TEXT, tgl_invoice TEXT, ho_valid TEXT, batal TEXT)');
        $gl->statement('CREATE TABLE japh (nomor TEXT PRIMARY KEY, tgl TEXT, jml REAL, kdcab TEXT, jenis_reff TEXT, no_reff TEXT, customer TEXT, bayar_kepada TEXT, jenis_ap TEXT, note TEXT, valid TEXT, tgl_valid TEXT, user_id TEXT, ho_valid TEXT, batal TEXT, bon TEXT, coa TEXT)');
        $gl->statement('CREATE TABLE jurnal (id INTEGER PRIMARY KEY AUTOINCREMENT, tipe TEXT, nomor TEXT, tanggal TEXT, no_perkiraan TEXT, keterangan TEXT, jenis_trans TEXT, no_reff TEXT, debet REAL, kredit REAL, stspos TEXT, created_on TEXT, created_by TEXT)');
        $gl->statement('CREATE TABLE pastibisa_tb_cabang (nocab TEXT PRIMARY KEY, nomorJC INT DEFAULT 0, nobum INT DEFAULT 0, nobuk INT DEFAULT 0)');
        $gl->statement('CREATE TABLE periode (periode TEXT, stsaktif TEXT, stslock TEXT)');
        $gl->table('pastibisa_tb_cabang')->insert(['nocab' => '101', 'nomorJC' => 0, 'nobum' => 0, 'nobuk' => 0]);
        foreach (['1101-01-01' => 'Kas', '2101-01-01' => 'Hutang Usaha', '6101-01-01' => 'Biaya Listrik', '1103-01-14' => 'Piutang Kasbon'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5']);
        }
        $this->poster = $this->account('ja_poster');
        $this->viewer = $this->account('ja_viewer');
        $this->reporter = $this->account('ja_reporter');
        $this->grant($this->poster, 'jurnal_all', 'lihat', 'ubah');
        $this->grant($this->viewer, 'jurnal_all', 'lihat');
        $this->grant($this->reporter, 'report_jurnal_all', 'lihat');
    }

    /** Tabel invoice dan invoice_jurnal versi minimal (kolom yang dipakai Jurnal All); migrasi aslinya butuh Sales Order dan master lain. */
    private function invoiceTables(): void
    {
        if (! Schema::hasTable('invoice')) {
            Schema::create('invoice', function ($t) {
                $t->increments('id');
                $t->string('nomor', 30)->unique();
                $t->date('tanggal');
                $t->integer('id_sales_order');
                $t->integer('id_quotation');
                $t->integer('id_penjualan');
                $t->string('cara_tagih');
                $t->string('perlakuan_ppn');
                foreach (['penjualan', 'dpp', 'ppn', 'biaya_lain', 'total_tagihan', 'piutang'] as $c) {
                    $t->decimal($c, 18, 0);
                }
                $t->integer('coa_penjualan');
                $t->string('status')->default('invoiced');
                $t->longText('snapshot');
            });
        }
        if (! Schema::hasTable('invoice_jurnal')) {
            Schema::create('invoice_jurnal', function ($t) {
                $t->increments('id');
                $t->unsignedInteger('id_invoice');
                $t->string('jenis');
                $t->integer('urutan');
                $t->date('tanggal');
                $t->string('company', 150);
                $t->integer('coa');
                $t->string('no_coa', 10);
                $t->string('nama_coa', 255);
                $t->string('deskripsi', 500);
                $t->decimal('debit', 18, 0);
                $t->decimal('credit', 18, 0);
            });
        }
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

    private function gl(): \Illuminate\Database\Connection
    {
        return DB::connection('gl_test');
    }

    /** @param list<array{string,float,float}> $lines [coa, debit, kredit] */
    private function jurnal(string $no, string $jenis, array $lines, string $tgl = '2026-12-10', string $sts = '0'): void
    {
        foreach ($lines as [$coa, $d, $k]) {
            DB::table('tr_jurnal')->insert(['tgl_jurnal' => $tgl, 'coa' => $coa, 'nm_coa' => 'Akun '.$coa, 'debit' => $d, 'kredit' => $k, 'keterangan' => 'Ket '.$no, 'sts' => $sts, 'no_transaksi' => $no, 'jenis_transaksi' => $jenis,
                'created_by' => 1, 'created_date' => now()]);
        }
    }

    private function balanced(string $no, string $jenis, float $v = 100000, string $tgl = '2026-12-10'): void
    {
        $this->jurnal($no, $jenis, [['6101-01-01', $v, 0], ['1101-01-01', 0, $v]], $tgl);
    }

    private function posting(string $no, string $jenis, ?User $by = null)
    {
        return $this->login($by ?? $this->poster)->postJson('/jurnal-all/post', ['no' => $no, 'jenis' => $jenis]);
    }

    private function glCounts(): array
    {
        return [$this->gl()->table('javh')->count(), $this->gl()->table('jarh')->count(), $this->gl()->table('japh')->count(), $this->gl()->table('jurnal')->count()];
    }

    private function dt(string $url, array $q = [], int $n = 7): array
    {
        $search = $q['q'] ?? '';
        unset($q['q']);
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));

        return ['url' => $url.'?'.http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $cols, 'order' => [], 'search' => ['value' => $search, 'regex' => 'false']])];
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('tr_jurnal_postings'));
        $m = DB::table('ms_menu')->whereIn('kode', ['jurnal_all', 'report_jurnal_all'])->orderBy('kode')->get();
        $this->assertSame([['/jurnal-all', 14], ['/report-jurnal-all', 14]], $m->map(fn ($r) => [$r->link, (int) $r->kelompok])->all());
        $this->assertSame(['lihat', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', $m[0]->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['lihat'], DB::table('ms_menu_aksi')->where('id_menu', $m[1]->id)->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Accounting', config('navigation-groups.m_non_operation')[14]);
        (require base_path('database/migrations/2027_01_05_090000_jurnal_all.php'))->up();
        $this->assertSame(2, DB::table('ms_menu')->whereIn('kode', ['jurnal_all', 'report_jurnal_all'])->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak_dan_view_tidak_bisa_posting(): void
    {
        $this->balanced('BK-1226-0001', 'payment');
        $nobody = $this->login($this->account('ja_nobody'));
        foreach (['/jurnal-all', '/jurnal-all/data', '/jurnal-all/detail?no=BK-1226-0001&jenis=payment', '/jurnal-all/export', '/report-jurnal-all', '/report-jurnal-all/data', '/report-jurnal-all/detail?no=x&jenis=y', '/report-jurnal-all/export'] as $url) {
            $nobody->get($url)->assertForbidden();
        }
        $nobody->postJson('/jurnal-all/post', ['no' => 'BK-1226-0001', 'jenis' => 'payment'])->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/jurnal-all')->assertOk();
        $v->getJson('/jurnal-all/detail?no=BK-1226-0001&jenis=payment')->assertOk();
        $v->postJson('/jurnal-all/post', ['no' => 'BK-1226-0001', 'jenis' => 'payment'])->assertForbidden();
        $this->login($this->reporter)->get('/jurnal-all')->assertForbidden();
        $this->login($this->poster)->get('/report-jurnal-all')->assertForbidden();
        $this->assertSame([0, 0, 0, 0], $this->glCounts());
        $this->assertSame(0, DB::table('tr_jurnal_postings')->count());
    }

    public function test_antrean_hanya_pending_dengan_tab_filter_dan_kartu(): void
    {
        $this->balanced('BK-1226-0001', 'payment', 100000, '2026-12-10');
        $this->balanced('RC-0001', 'Penerimaan Piutang', 50000, '2026-11-05');
        $this->balanced('EXP-0001', 'Expense Report', 30000, '2026-12-12');
        $this->balanced('PC-0001', 'Petty Cash', 20000, '2026-12-13');
        $this->balanced('LAIN-0001', 'Jenis Baru', 10000, '2026-12-14');
        $this->jurnal('BK-OLD', 'payment', [['6101-01-01', 5, 0], ['1101-01-01', 0, 5]], '2026-12-01', '1');
        $a = $this->login($this->poster);
        $all = $a->getJson(...array_values($this->dt('/jurnal-all/data')))->assertOk()->assertJsonPath('recordsTotal', 5);
        $this->assertSame(5, count($all->json('data')));
        $this->assertSame('100000.00', collect($all->json('data'))->firstWhere('no_transaksi', 'BK-1226-0001')['debit']);
        $this->assertSame(['LAIN-0001'], array_column($a->getJson(...array_values($this->dt('/jurnal-all/data', ['tab' => 'LAIN'])))->json('data'), 'no_transaksi'));
        $this->assertSame(['RC-0001'], array_column($a->getJson(...array_values($this->dt('/jurnal-all/data', ['tab' => 'RCV'])))->json('data'), 'no_transaksi'));
        $this->assertSame(['RC-0001'], array_column($a->getJson(...array_values($this->dt('/jurnal-all/data', ['year' => 2026, 'month' => 11])))->json('data'), 'no_transaksi'));
        $this->assertSame(['EXP-0001'], array_column($a->getJson(...array_values($this->dt('/jurnal-all/data', ['q' => 'exp-0001'])))->json('data'), 'no_transaksi'));
        $cards = collect($all->json('meta.summary'))->keyBy('code');
        $this->assertSame([1, '100000.00', '2026-12-10', 10], [$cards['PAY']['jumlah'], $cards['PAY']['debit'], $cards['PAY']['tertua'], $cards['PAY']['umur_hari']]);
        $this->assertSame(1, $cards['LAIN']['jumlah']);
        $row = collect($all->json('data'))->firstWhere('no_transaksi', 'LAIN-0001');
        $this->assertSame([false, 'Jenis ini belum dapat diposting.'], [$row['dapat_diposting'], $row['alasan']]);
        $a->getJson('/jurnal-all/data?tab=XYZ')->assertStatus(422);
    }

    public function test_posting_per_jenis_menulis_gl_dan_menandai_antrean(): void
    {
        $this->balanced('BK-1226-0001', 'payment', 100000);
        $this->balanced('RC-0001', 'Penerimaan Piutang', 50000);
        $this->balanced('EXP-0001', 'Expense Report', 30000);
        $this->balanced('PC-0001', 'Petty Cash', 20000, '2027-01-05');
        $this->posting('BK-1226-0001', 'payment')->assertSessionHasNoErrors();
        $this->posting('RC-0001', 'Penerimaan Piutang')->assertSessionHasNoErrors();
        $this->posting('EXP-0001', 'Expense Report')->assertSessionHasNoErrors();
        $this->posting('PC-0001', 'Petty Cash')->assertSessionHasNoErrors();
        $this->assertSame('101BK2600001', $this->gl()->table('japh')->value('nomor'));
        $this->assertSame(['BUK', 'BK-1226-0001'], [$this->gl()->table('japh')->value('jenis_reff'), $this->gl()->table('japh')->value('no_reff')]);
        $this->assertSame('101BM2600001', $this->gl()->table('jarh')->value('nomor'));
        $this->assertSame(['101-AJV2600001', '101-AJV2700002'], $this->gl()->table('javh')->orderBy('nomor')->pluck('nomor')->all()); // tahun dari tanggal; counter nomorJC global (Q-JAL-02)
        $jv = $this->gl()->table('javh')->where('nomor', '101-AJV2600001')->first();
        $this->assertSame(['JV', '101', '-', 12, 2026, 30000.0], [$jv->jenis, $jv->kdcab, $jv->koreksi_no, $jv->bulan, $jv->tahun, (float) $jv->jml]);
        $lines = $this->gl()->table('jurnal')->where('nomor', '101BK2600001')->orderBy('id')->get();
        $this->assertSame([['BUK', '6101-01-01', 100000.0, 0.0, 'BK-1226-0001', '1'], ['BUK', '1101-01-01', 0.0, 100000.0, 'BK-1226-0001', '1']],
            $lines->map(fn ($l) => [$l->tipe, $l->no_perkiraan, (float) $l->debet, (float) $l->kredit, $l->no_reff, $l->stspos])->all());
        $cab = $this->gl()->table('pastibisa_tb_cabang')->first();
        $this->assertSame([2, 1, 1], [(int) $cab->nomorJC, (int) $cab->nobum, (int) $cab->nobuk]);
        $this->assertSame(4, DB::table('tr_jurnal_postings')->count());
        $this->assertSame(0, DB::table('tr_jurnal')->where('sts', '0')->count());
        $row = DB::table('tr_jurnal')->where('no_transaksi', 'BK-1226-0001')->first();
        $this->assertSame(['1', '101BK2600001', $this->poster->id_user], [$row->sts, $row->no_jurnal, (int) $row->posted_by]);
        $this->assertNotNull($row->tgl_posting);
        $this->assertSame(1, DB::table('logs')->where('module', 'Jurnal All')->where('action', 'Posting')->where('ref_no', 'BK-1226-0001')->count());
    }

    public function test_posting_ditolak_tanpa_mengubah_data(): void
    {
        $this->jurnal('TIDAK-BALANCE', 'payment', [['6101-01-01', 100, 0], ['1101-01-01', 0, 90]]);
        $this->jurnal('NOL', 'payment', [['6101-01-01', 0, 0], ['1101-01-01', 0, 0]]);
        $this->jurnal('NEGATIF', 'payment', [['6101-01-01', -100, 0], ['1101-01-01', 0, -100]]);
        $this->jurnal('COA-HILANG', 'payment', [['9999-00-00', 100, 0], ['1101-01-01', 0, 100]]);
        $this->jurnal('COA-PANJANG', 'payment', [['12345678901', 100, 0], ['1101-01-01', 0, 100]]);
        $this->balanced('JENIS-LAIN', 'Jenis Baru');
        $this->balanced('NO-INI-SANGAT-PANJANG-MELEBIHI-25-KARAKTER', 'payment');
        $this->balanced('PERIODE', 'payment', 100, '2026-10-05');
        $this->gl()->table('periode')->insert(['periode' => '10-2026', 'stsaktif' => 'C', 'stslock' => '0']);
        foreach ([['TIDAK-BALANCE', 'payment'], ['NOL', 'payment'], ['NEGATIF', 'payment'], ['COA-HILANG', 'payment'], ['COA-PANJANG', 'payment'], ['JENIS-LAIN', 'Jenis Baru'],
            ['NO-INI-SANGAT-PANJANG-MELEBIHI-25-KARAKTER', 'payment'], ['PERIODE', 'payment']] as $i => [$no, $jenis]) {
            $this->posting($no, $jenis)->assertStatus(422, 'kasus '.$no);
        }
        $this->assertSame([0, 0, 0, 0], $this->glCounts());
        $this->assertSame(0, (int) $this->gl()->table('pastibisa_tb_cabang')->value('nobuk'));
        $this->assertSame(0, DB::table('tr_jurnal')->where('sts', '1')->count());
        $this->assertSame(0, DB::table('tr_jurnal_postings')->count());
        $this->posting('TIDAK-ADA', 'payment')->assertNotFound();
        $this->login($this->poster)->postJson('/jurnal-all/post', ['no' => '', 'jenis' => 'payment'])->assertStatus(422);
    }

    public function test_posting_kedua_ditolak_dan_counter_belum_disiapkan(): void
    {
        $this->balanced('BK-1226-0001', 'payment');
        $this->posting('BK-1226-0001', 'payment')->assertSessionHasNoErrors();
        $this->posting('BK-1226-0001', 'payment')->assertStatus(422);
        $this->assertSame([0, 0, 1, 2], $this->glCounts());
        $this->balanced('BK-1226-0002', 'payment');
        $this->gl()->table('pastibisa_tb_cabang')->delete();
        $this->posting('BK-1226-0002', 'payment')->assertStatus(422)->assertJsonValidationErrors('jurnal');
        $this->assertSame('0', DB::table('tr_jurnal')->where('no_transaksi', 'BK-1226-0002')->first()->sts);
        // sisa jejak di GL (no_reff sama) menahan posting ulang
        $this->gl()->table('pastibisa_tb_cabang')->insert(['nocab' => '101', 'nomorJC' => 0, 'nobum' => 0, 'nobuk' => 1]);
        $this->gl()->table('jurnal')->insert(['tipe' => 'BUK', 'nomor' => '101BK2600099', 'no_reff' => 'BK-1226-0002', 'debet' => 1, 'kredit' => 0]);
        $this->posting('BK-1226-0002', 'payment')->assertStatus(422);
        $this->assertSame(1, $this->gl()->table('jurnal')->where('no_reff', 'BK-1226-0002')->count());
    }

    public function test_kegagalan_sesudah_gl_tertulis_dikompensasi(): void
    {
        $this->balanced('BK-1226-0001', 'payment');
        DB::statement("CREATE TRIGGER gagal BEFORE UPDATE ON tr_jurnal BEGIN SELECT RAISE(ABORT, 'boom'); END");
        try {
            $this->login($this->poster);
            JurnalAll::post('BK-1226-0001', 'payment');
            $this->fail('seharusnya gagal');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(ValidationException::class, $e);
        }
        DB::statement('DROP TRIGGER gagal');
        $this->assertSame([0, 0, 0, 0], $this->glCounts());
        $this->assertSame(0, (int) $this->gl()->table('pastibisa_tb_cabang')->value('nobuk'));
        $this->assertSame('0', DB::table('tr_jurnal')->first()->sts);
        $this->assertSame(0, DB::table('tr_jurnal_postings')->count());
        $this->posting('BK-1226-0001', 'payment')->assertSessionHasNoErrors();
        $this->assertSame('101BK2600001', $this->gl()->table('japh')->value('nomor'));
    }

    public function test_report_hanya_terposting_dengan_total_detail_dan_teks_aman(): void
    {
        $this->balanced('BK-1226-0001', 'payment', 100000);
        $this->jurnal('EXP-XSS', 'Expense Report', [['6101-01-01', 30000, 0], ['1101-01-01', 0, 30000]]);
        DB::table('tr_jurnal')->where('no_transaksi', 'EXP-XSS')->update(['keterangan' => '<script>1</script>']);
        $this->posting('BK-1226-0001', 'payment')->assertSessionHasNoErrors();
        $this->posting('EXP-XSS', 'Expense Report')->assertSessionHasNoErrors();
        $this->balanced('PENDING-1', 'payment', 5);
        $r = $this->login($this->reporter);
        $res = $r->getJson(...array_values($this->dt('/report-jurnal-all/data', [], 9)))->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->assertSame(['130000.00', '130000.00', 2], [$res->json('meta.summary.debit'), $res->json('meta.summary.kredit'), $res->json('meta.summary.transaksi')]);
        $row = collect($res->json('data'))->firstWhere('no_transaksi', 'BK-1226-0001');
        $this->assertSame(['101BK2600001', '2026-12-20', 'ja_poster'], [$row['no_accounting'], $row['tgl_posting'], $row['posted_by']]);
        $this->assertSame('<script>1</script>', collect($res->json('data'))->firstWhere('no_transaksi', 'EXP-XSS')['keterangan']);
        $this->assertSame(['BK-1226-0001'], array_column($r->getJson(...array_values($this->dt('/report-jurnal-all/data', ['tab' => 'PAY'], 9)))->json('data'), 'no_transaksi'));
        $d = $r->getJson('/report-jurnal-all/detail?no=BK-1226-0001&jenis=payment')->assertOk()->json();
        $this->assertSame([true, true, '101BK2600001', 2], [$d['posted'], $d['balance'], $d['no_accounting'], count($d['baris'])]);
        $r->getJson('/report-jurnal-all/detail?no=TIDAK&jenis=payment')->assertNotFound();
        $r->getJson('/report-jurnal-all/detail?no=&jenis=payment')->assertStatus(422);
        $detail = $this->login($this->poster)->getJson('/jurnal-all/detail?no=PENDING-1&jenis=payment')->assertOk()->json();
        $this->assertSame([false, true, []], [$detail['posted'], $detail['dapat_diposting'], $detail['alasan']]);
    }

    public function test_export_izin_dan_isi(): void
    {
        $this->balanced('BK-1226-0001', 'payment');
        if (class_exists(\ZipArchive::class)) {
            $this->login($this->viewer)->get('/jurnal-all/export')->assertOk();
        }
        $this->login($this->reporter)->get('/jurnal-all/export')->assertForbidden();
        $rows = JurnalAll::exportRows(false, null, null, null, null);
        $this->assertSame(['Status', 'Jenis Jurnal', 'Tgl Jurnal', 'No. Transaksi', 'No. COA', 'Nama COA', 'Keterangan', 'Debit', 'Kredit'], $rows[0]);
        $this->assertSame(['Belum posting', 'Pembayaran', '2026-12-10', 'BK-1226-0001', '6101-01-01', 'Akun 6101-01-01', 'Ket BK-1226-0001', 100000.0, 0.0], $rows[1]);
        $this->assertSame(3, count($rows));
        $this->assertSame(1, count(JurnalAll::exportRows(true, null, null, null, null)), 'report tanpa data terposting hanya berisi header');
    }

    /** Invoice minimal dengan jurnal Invoice (Piutang/Penjualan); jurnal Bukti Setor WAPU ikut dibuat bila diminta untuk membuktikan tidak masuk antrean. */
    private function invoice(string $nomor, bool $buktiSetor = false, string $status = 'invoiced'): int
    {
        $id = DB::table('invoice')->insertGetId(['nomor' => $nomor, 'tanggal' => '2026-12-10', 'id_sales_order' => 1, 'id_quotation' => 1, 'id_penjualan' => 1, 'cara_tagih' => 'satu', 'perlakuan_ppn' => 'WAPU',
            'penjualan' => 100000, 'dpp' => 100000, 'ppn' => 11000, 'biaya_lain' => 0, 'total_tagihan' => 100000, 'piutang' => 100000, 'coa_penjualan' => 1, 'status' => $status, 'snapshot' => '{}']);
        $rows = [['invoice', 1, '1103-01-14', 100000, 0], ['invoice', 2, '6101-01-01', 0, 100000]];
        if ($buktiSetor) {
            $rows = [...$rows, ['bukti_setor', 1, '2101-01-01', 11000, 0], ['bukti_setor', 2, '1101-01-01', 0, 11000]];
        }
        foreach ($rows as [$jenis, $urutan, $coa, $d, $k]) {
            DB::table('invoice_jurnal')->insert(['id_invoice' => $id, 'jenis' => $jenis, 'urutan' => $urutan, 'tanggal' => '2026-12-10', 'company' => 'LMI', 'coa' => 1, 'no_coa' => $coa, 'nama_coa' => 'Akun '.$coa,
                'deskripsi' => 'Jurnal '.$nomor, 'debit' => $d, 'credit' => $k]);
        }

        return $id;
    }

    public function test_invoice_masuk_antrean_diposting_sebagai_jv_dan_tabel_invoice_tidak_berubah_bukti_setor_tidak_ikut(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        $this->invoice('INV-1226-0001', true);
        $this->invoice('INV-1226-0002', false, 'batal');
        $a = $this->login($this->poster);
        $q = $a->getJson(...array_values($this->dt('/jurnal-all/data')))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->assertSame([['INV-1226-0001', 'Invoice', 'INV']], collect($q->json('data'))->map(fn ($r) => [$r['no_transaksi'], $r['jenis_transaksi'], $r['tab']])->all(), 'invoice batal dan Bukti Setor WAPU tidak masuk antrean');
        $a->getJson('/jurnal-all/data?tab=BST')->assertStatus(422);
        $cards = collect($q->json('meta.summary'))->keyBy('code');
        $this->assertSame([1, '100000.00', false], [$cards['INV']['jumlah'], $cards['INV']['debit'], $cards->has('BST')]);
        $d = $a->getJson('/jurnal-all/detail?no=INV-1226-0001&jenis=Invoice')->assertOk();
        $this->assertSame([true, true, 'JV', 2], [$d->json('balance'), $d->json('dapat_diposting'), $d->json('tipe'), count($d->json('baris'))]);

        $before = DB::table('invoice_jurnal')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->posting('INV-1226-0001', 'Invoice')->assertSessionHasNoErrors();
        $this->posting('INV-1226-0001', 'Bukti Setor')->assertStatus(422)->assertJsonValidationErrors('jurnal');
        $this->assertSame(['101-AJV2600001'], $this->gl()->table('javh')->pluck('nomor')->all());
        $this->assertSame('INV-1226-0001', $this->gl()->table('jurnal')->where('nomor', '101-AJV2600001')->value('no_reff'));
        $this->assertSame($before, DB::table('invoice_jurnal')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'invoice_jurnal tidak diubah');
        $this->assertSame(1, DB::table('tr_jurnal_postings')->count());
        $this->assertSame(0, DB::table('tr_jurnal')->count());
        $a->getJson(...array_values($this->dt('/jurnal-all/data')))->assertJsonPath('recordsTotal', 0);

        $r = $this->login($this->reporter)->getJson(...array_values($this->dt('/report-jurnal-all/data', ['tab' => 'INV'], 9)))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->assertSame(['INV-1226-0001', '101-AJV2600001'], [$r->json('data.0.no_transaksi'), $r->json('data.0.no_accounting')]);
        $this->assertSame('Sudah diposting', $this->login($this->reporter)->getJson('/report-jurnal-all/detail?no=INV-1226-0001&jenis=Invoice')->assertOk()->json('status'));
        $this->assertSame(3, count(JurnalAll::exportRows(true, 'INV', null, null, null)), 'export Invoice terposting berisi 2 baris + header');

        $this->posting('INV-1226-0001', 'Invoice')->assertStatus(422)->assertJsonValidationErrors('jurnal');
        $this->assertSame(1, $this->gl()->table('javh')->count(), 'posting ulang tidak menulis GL');
    }

    public function test_invoice_batal_atau_tidak_balance_atau_tanpa_jurnal_ditolak(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        $id = $this->invoice('INV-1226-0003');
        DB::table('invoice_jurnal')->where('id_invoice', $id)->where('urutan', 2)->update(['credit' => 90000]);
        $this->invoice('INV-1226-0004');
        DB::table('invoice')->where('nomor', 'INV-1226-0004')->update(['status' => 'batal']);
        $row = collect($this->login($this->poster)->getJson(...array_values($this->dt('/jurnal-all/data')))->json('data'))->firstWhere('no_transaksi', 'INV-1226-0003');
        $this->assertSame([false, 'Jurnal tidak balance.'], [$row['dapat_diposting'], $row['alasan']]);
        $this->posting('INV-1226-0003', 'Invoice')->assertStatus(422)->assertJsonValidationErrors('jurnal');
        $this->posting('INV-1226-0004', 'Invoice')->assertStatus(422)->assertJsonValidationErrors('jurnal');
        $this->posting('INV-TIDAK-ADA', 'Invoice')->assertNotFound();
        $this->assertSame([0, 0, 0, 0], $this->glCounts());
        $this->assertSame(0, DB::table('tr_jurnal_postings')->count());
    }
}
