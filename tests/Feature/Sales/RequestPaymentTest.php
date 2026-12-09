<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\RequestPayments;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Master\MasterTestCase;

/**
 * Request Payment (fr-nfr-request-payment.md RP-FR-01 – RP-FR-06, RP-FR-11), irisan Request: sumber hanya Pengajuan Biaya berstatus disetujui.
 * Aturan pajak dan penguncian mengikuti RE modul request_payment Sendigs (BR-RP-11 – BR-RP-14); izin dan status dicek di server.
 */
class RequestPaymentTest extends MasterTestCase
{
    private User $finance;

    private User $viewer;

    private User $staf;

    private string $docRoot;

    private int $program;

    protected function setUp(): void
    {
        parent::setUp();
        // Tabel sumber dibuat minimal (hanya kolom yang dibaca modul ini); skema asli diuji di tests/Mysql/RequestPaymentMysqlTest.
        Schema::dropIfExists('penjualan_program');
        Schema::create('penjualan_program', function (Blueprint $t) {
            $t->integer('id', true);
            $t->string('nomor', 30);
            $t->integer('revisi')->nullable();
        });
        Schema::create('pengajuan_biaya', function (Blueprint $t) {
            $t->integer('id', true);
            $t->string('nomor', 30)->unique();
            $t->integer('id_penjualan');
            $t->enum('jenis', ['kasbon', 'direct_payment']);
            $t->string('bank', 50);
            $t->string('no_rekening', 30);
            $t->string('nama_rekening', 100);
            $t->date('tanggal');
            $t->text('deskripsi');
            $t->decimal('total', 15, 2);
            $t->enum('status', ['menunggu', 'disetujui', 'paid', 'ditolak', 'batal'])->default('menunggu');
            $t->integer('request_by');
            $t->integer('approved_by')->nullable();
            $t->dateTime('approved_date')->nullable();
        });
        (require base_path('database/migrations/2026_12_14_090000_request_payment.php'))->up();
        $this->program = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-2611-001']);
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->docRoot = storage_path('framework/testing-rp-'.getmypid());
        config(['labmania.document_root' => $this->docRoot, 'labmania.legacy_document_root' => null]);
        $this->staf = $this->account('staf_rp');
        $this->finance = $this->account('finance_rp');
        $this->viewer = $this->account('viewer_rp');
        $this->grant($this->finance, 'request_payment', 'lihat', 'tambah');
        $this->grant($this->viewer, 'request_payment', 'lihat');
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

    private function doc(array $over = []): int
    {
        static $n = 0;
        $n++;

        return DB::table('pengajuan_biaya')->insertGetId($over + ['nomor' => 'KS-2612-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'id_penjualan' => $this->program, 'jenis' => 'kasbon',
            'bank' => 'BCA', 'no_rekening' => '1234567890', 'nama_rekening' => 'Vendor A', 'tanggal' => '2026-12-10', 'deskripsi' => 'Biaya trainer '.$n, 'total' => '1000000.00',
            'status' => 'disetujui', 'request_by' => $this->staf->id_user, 'approved_by' => 1, 'approved_date' => '2026-12-11 09:00:00']);
    }

    private function item(int $id, array $over = []): array
    {
        return ['id' => $id] + $over;
    }

    private function submit(array $items, ?User $by = null)
    {
        return $this->login($by ?? $this->finance)->post('/request-payment', ['items' => $items]);
    }

    private function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function listing(array $query = [], ?User $by = null)
    {
        return $this->login($by ?? $this->finance)->getJson('/request-payment/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25] + $query))->assertOk();
    }

    public function test_migration_creates_tables_and_menu_without_granting_access(): void
    {
        foreach (['rp_pengajuan', 'rp_pengajuan_detail', 'rp_reject_log', 'rp_pengajuan_lampiran'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $menu = DB::table('ms_menu')->where('kode', 'request_payment')->first();
        $this->assertNotNull($menu);
        $this->assertSame('/request-payment', $menu->link);
        $this->assertSame('m_pembayaran', DB::table('ms_menu')->where('id', $menu->parent_id)->value('kode'));
        $this->assertEqualsCanonicalizing(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $menu->id)->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->where('id_menu', $menu->id)->count());
        (require base_path('database/migrations/2026_12_14_090000_request_payment.php'))->up(); // idempoten
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'request_payment')->count());
    }

    /** @return array<string,array{0:string,1:bool,2:bool,3:bool,4:string,5:string,6:string}> */
    public static function taxCases(): array
    {
        return [
            'tanpa pajak' => ['1000000.00', false, false, false, '0.00', '0.00', '1000000.00'],
            'PPN 11%' => ['1000000.00', true, false, false, '110000.00', '0.00', '1110000.00'],
            'PPh 21 2,5%' => ['1000000.00', false, true, false, '0.00', '25000.00', '975000.00'],
            'PPh 23 2%' => ['1000000.00', false, false, true, '0.00', '20000.00', '980000.00'],
            'PPh 21 menang bila keduanya' => ['1000000.00', false, true, true, '0.00', '25000.00', '975000.00'],
            'PPN dan PPh 23' => ['1000000.00', true, false, true, '110000.00', '20000.00', '1090000.00'],
            'bulat ke atas ke rupiah penuh' => ['333.00', true, true, false, '37.00', '9.00', '361.00'],
            'DPP berpecahan' => ['1000000.50', true, false, false, '110001.00', '0.00', '1110001.50'],
        ];
    }

    #[DataProvider('taxCases')]
    public function test_taxes_are_rounded_up_to_whole_rupiah_and_pph21_wins(string $dpp, bool $ppn, bool $pph21, bool $pph23, string $vat, string $pph, string $net): void
    {
        $tax = RequestPayments::taxes($dpp, $ppn, $pph21, $pph23);
        $this->assertSame([$vat, $pph, $net], [$tax['nilai_ppn'], $tax['nilai_pph'], $tax['dibayarkan']]);
        $this->assertSame($pph21 ? 0 : (int) $pph23, $tax['flag_pph23']);
    }

    public function test_list_shows_only_waiting_payment_documents_with_summary(): void
    {
        $open = $this->doc();
        $dp = $this->doc(['jenis' => 'direct_payment', 'total' => '500000.00']);
        $this->doc(['status' => 'menunggu']);
        $this->doc(['status' => 'paid']);
        $this->doc(['status' => 'ditolak']);
        $json = $this->listing()->json();
        $this->assertEqualsCanonicalizing([$open, $dp], array_map('intval', array_column($json['data'], 'id')));
        $this->assertSame(2, $json['meta']['summary']['jumlah']);
        $this->assertSame('1500000.00', $json['meta']['summary']['total']);
        $this->assertSame(['jumlah' => 1, 'total' => '500000.00'], $json['meta']['summary']['per_jenis']['direct_payment']);
        $this->assertSame('PJP-2611-001', $json['data'][0]['program']);
        $this->login($this->finance)->get('/request-payment')->assertOk();
    }

    public function test_list_filters_by_type_date_and_search(): void
    {
        $a = $this->doc(['deskripsi' => 'Honor narasumber', 'tanggal' => '2026-12-01']);
        $b = $this->doc(['jenis' => 'direct_payment', 'deskripsi' => 'Sewa ruang', 'tanggal' => '2026-12-12']);
        $ids = fn (array $q) => array_map('intval', array_column($this->listing($q)->json('data'), 'id'));
        $this->assertSame([$b], $ids(['jenis' => 'direct_payment']));
        $this->assertSame([$b], $ids(['dari' => '2026-12-05']));
        $this->assertSame([$a], $ids(['sampai' => '2026-12-05']));
        $this->assertSame([$a], $ids(['q' => 'narasumber']));
        $this->assertSame([], $ids(['q' => 'tidak-ada']));
        $this->login($this->finance)->getJson('/request-payment/data?draw=1&start=0&length=25&jenis=lain')->assertStatus(422);
    }

    public function test_permissions_are_enforced_on_the_server(): void
    {
        $id = $this->doc();
        $this->login($this->staf)->get('/request-payment')->assertForbidden();
        $this->login($this->staf)->getJson('/request-payment/data?draw=1&start=0&length=25')->assertForbidden();
        $this->login($this->staf)->getJson("/request-payment/riwayat/{$id}")->assertForbidden();
        $this->submit([$this->item($id)], $this->viewer)->assertForbidden();
        $this->submit([$this->item($id)], $this->staf)->assertForbidden();
        $this->assertSame(0, DB::table('rp_pengajuan')->count());
        $this->login($this->viewer)->get('/request-payment')->assertOk();
        $this->submit([$this->item($id)])->assertSessionHasNoErrors();
    }

    public function test_submit_creates_a_locked_batch_with_server_side_tax(): void
    {
        $a = $this->doc(['total' => '1000000.00']);
        $b = $this->doc(['jenis' => 'direct_payment', 'total' => '2000000.00']);
        $this->submit([
            $this->item($a, ['ppn' => true, 'pph23' => true, 'keterangan_finance' => '  Tahap 1  ']),
            $this->item($b, ['pph21' => true, 'pph23' => true, 'nilai_ppn' => '999', 'dibayarkan' => '1']),
        ])->assertSessionHasNoErrors()->assertRedirect('/request-payment')->assertSessionHas('success');
        $batch = DB::table('rp_pengajuan')->first();
        $this->assertSame('PGJ2612001', $batch->nomor);
        $this->assertSame('menunggu', $batch->status);
        $this->assertSame(2, (int) $batch->jumlah_dokumen);
        $this->assertSame($this->finance->id_user, (int) $batch->submitted_by);
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->assertEquals(['1000000.00', '110000.00', '20000.00', '1090000.00', 'Tahap 1', 'menunggu', 1], [$details[0]->dpp, $details[0]->nilai_ppn, $details[0]->nilai_pph, $details[0]->dibayarkan, $details[0]->keterangan_finance, $details[0]->keputusan, (int) $details[0]->kunci]);
        $this->assertSame([0, 1, 0], [(int) $details[1]->flag_ppn, (int) $details[1]->flag_pph21, (int) $details[1]->flag_pph23]);
        $this->assertEquals(['0.00', '50000.00', '1950000.00'], [$details[1]->nilai_ppn, $details[1]->nilai_pph, $details[1]->dibayarkan]);
        $this->assertEquals('3040000.00', $batch->total_dibayarkan);
        $this->assertSame(['disetujui', 'disetujui'], DB::table('pengajuan_biaya')->whereIn('id', [$a, $b])->orderBy('id')->pluck('status')->all(), 'status pengajuan belum berubah sebelum keputusan');
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Ajukan')->count());
    }

    public function test_locked_documents_leave_the_list_and_cannot_be_submitted_again(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        $this->submit([$this->item($a)])->assertSessionHasNoErrors();
        $this->assertSame([$b], array_map('intval', array_column($this->listing()->json('data'), 'id')));
        $this->submit([$this->item($a), $this->item($b)])->assertSessionHasErrors('items');
        $this->assertSame(1, DB::table('rp_pengajuan')->count(), 'gagal sebagian membatalkan seluruh batch');
        $this->assertSame(1, DB::table('rp_pengajuan_detail')->count());
    }

    public function test_rejected_document_is_unlocked_and_can_be_submitted_again(): void
    {
        $a = $this->doc();
        $this->submit([$this->item($a)])->assertSessionHasNoErrors();
        $detail = DB::table('rp_pengajuan_detail')->first();
        DB::table('rp_pengajuan_detail')->where('id', $detail->id)->update(['keputusan' => 'ditolak', 'alasan_tolak' => 'Rekening salah', 'kunci' => null]);
        DB::table('rp_pengajuan')->where('id', $detail->id_rp_pengajuan)->update(['status' => 'selesai']);
        DB::table('rp_reject_log')->insert(['id_pengajuan_biaya' => $a, 'id_rp_pengajuan' => $detail->id_rp_pengajuan, 'alasan' => 'Rekening salah', 'oleh' => $this->staf->id_user, 'tanggal' => '2026-12-14 10:00:00']);
        $row = $this->listing()->json('data.0');
        $this->assertSame($a, (int) $row['id']);
        $this->assertSame('Rekening salah', $row['alasan_tolak_terakhir']);
        $this->submit([$this->item($a)])->assertSessionHasNoErrors();
        $this->assertSame('PGJ2612002', DB::table('rp_pengajuan')->orderByDesc('id')->value('nomor'));
        $this->assertSame(1, DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $a)->where('kunci', 1)->count());
    }

    public function test_invalid_selections_are_rejected_without_side_effects(): void
    {
        $ok = $this->doc();
        $waiting = $this->doc(['status' => 'menunggu']);
        $paid = $this->doc(['status' => 'paid']);
        foreach ([[$this->item($waiting)], [$this->item($paid)], [$this->item(999999)], [$this->item($ok), $this->item($ok)], [$this->item($ok), $this->item(0)]] as $items) {
            $this->submit($items)->assertSessionHasErrors('items');
        }
        $this->submit([])->assertSessionHasErrors('items');
        $this->submit(array_map(fn ($i) => $this->item($i + 1), range(1, RequestPayments::MAX_DOCS + 1)))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('rp_pengajuan')->count());
        $this->assertSame(0, DB::table('rp_pengajuan_detail')->count());
        $this->assertSame(0, DB::table('rp_pengajuan_lampiran')->count());
    }

    public function test_batch_numbers_run_per_month_and_stop_at_999(): void
    {
        $this->submit([$this->item($this->doc())])->assertSessionHasNoErrors();
        $this->submit([$this->item($this->doc())])->assertSessionHasNoErrors();
        $this->assertSame(['PGJ2612001', 'PGJ2612002'], DB::table('rp_pengajuan')->orderBy('id')->pluck('nomor')->all());
        $this->travelTo(now()->setDate(2027, 1, 5)->startOfDay());
        $this->submit([$this->item($this->doc())])->assertSessionHasNoErrors();
        $this->assertSame('PGJ2701001', DB::table('rp_pengajuan')->orderByDesc('id')->value('nomor'));
        DB::table('rp_pengajuan')->insert(['nomor' => 'PGJ2701999', 'status' => 'selesai']);
        $doc = $this->doc();
        $this->submit([$this->item($doc)])->assertSessionHasErrors('nomor');
        $this->assertSame(0, DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $doc)->count());
    }

    public function test_attachments_are_stored_privately_per_document_and_rolled_back_on_failure(): void
    {
        $a = $this->doc();
        $b = $this->doc();
        $this->submit([$this->item($a, ['lampiran' => [$this->pdf('satu.pdf'), $this->pdf('dua.pdf')]]), $this->item($b)])->assertSessionHasNoErrors();
        $files = DB::table('rp_pengajuan_lampiran')->orderBy('id')->get();
        $this->assertSame(['satu.pdf', 'dua.pdf'], $files->pluck('nama_file')->all());
        foreach ($files as $file) {
            $this->assertStringStartsWith('uploads/request_payment/', $file->file_path);
            $this->assertFileExists($this->docRoot.'/'.$file->file_path);
        }
        $this->login($this->finance)->get('/documents/request_payment/'.$files[0]->id)->assertOk();
        $this->login($this->staf)->get('/documents/request_payment/'.$files[0]->id)->assertForbidden();
        // Gagal setelah berkas tersimpan: berkas dibersihkan dan tidak ada baris tersisa.
        $c = $this->doc();
        $before = count(File::allFiles($this->docRoot));
        $this->submit([$this->item($c, ['lampiran' => [$this->pdf('tiga.pdf')]]), $this->item(999999)])->assertSessionHasErrors('items');
        $this->assertCount($before, File::allFiles($this->docRoot));
        $this->assertSame(0, DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $c)->count());
        $this->submit([$this->item($c, ['lampiran' => [UploadedFile::fake()->createWithContent('x.exe', 'MZ')]])])->assertSessionHasErrors('file');
    }

    public function test_database_allows_only_one_active_detail_per_pengajuan_biaya(): void
    {
        $a = $this->doc();
        $this->submit([$this->item($a)])->assertSessionHasNoErrors();
        $header = (int) DB::table('rp_pengajuan')->value('id');
        $row = ['id_rp_pengajuan' => $header, 'id_pengajuan_biaya' => $a, 'dpp' => 1, 'dibayarkan' => 1];
        DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => null]);
        DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => null]);
        $this->expectException(QueryException::class);
        DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => 1]);
    }

    public function test_reject_history_lists_newest_first_and_needs_view_access(): void
    {
        $a = $this->doc();
        $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => 'PGJ2612001', 'status' => 'selesai']);
        $second = DB::table('rp_pengajuan')->insertGetId(['nomor' => 'PGJ2612002', 'status' => 'selesai']);
        DB::table('rp_reject_log')->insert([['id_pengajuan_biaya' => $a, 'id_rp_pengajuan' => $batch, 'alasan' => 'Lampiran kurang', 'oleh' => $this->staf->id_user, 'tanggal' => '2026-12-12 10:00:00'],
            ['id_pengajuan_biaya' => $a, 'id_rp_pengajuan' => $second, 'alasan' => 'Nominal tidak sesuai', 'oleh' => $this->staf->id_user, 'tanggal' => '2026-12-13 11:30:00']]);
        $data = $this->login($this->viewer)->getJson("/request-payment/riwayat/{$a}")->assertOk()->json('data');
        $this->assertSame(['Nominal tidak sesuai', 'Lampiran kurang'], array_column($data, 'alasan'));
        $this->assertSame(['PGJ2612002', 'PGJ2612001'], array_column($data, 'batch'));
        $this->login($this->viewer)->getJson('/request-payment/riwayat/999999')->assertNotFound();
        $this->assertSame([], $this->login($this->viewer)->getJson('/request-payment/riwayat/'.$this->doc())->json('data'));
    }
}
