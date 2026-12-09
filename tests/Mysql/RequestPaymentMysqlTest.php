<?php

namespace Tests\Mysql;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Request Payment pada MySQL/MariaDB sesungguhnya (skema Pengajuan Biaya asli, sesi strict): nomor PGJ antar proses, kunci satu pengajuan antar proses,
 * unique (id_pengajuan_biaya, kunci), dan batasan foreign key. Hal yang tidak bisa dibuktikan SQLite. Lihat tests/Mysql/README.md.
 */
class RequestPaymentMysqlTest extends MysqlTestCase
{
    private User $finance;

    private User $approver;

    private int $program;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_14_090000_request_payment.php'))->up();
        (require base_path('database/migrations/2026_12_15_090000_request_payment_transfer.php'))->up();
        (require base_path('database/migrations/2026_12_14_100000_menu_approval_request_payment.php'))->up();
        (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        config(['labmania.document_root' => storage_path('framework/testing-rp-mysql-'.getmypid())]);
        $this->finance = User::forceCreate(['username' => 'finance_rp', 'nm_lengkap' => 'finance_rp', 'password' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), 'st_aktif' => 1, 'deleted' => 0, 'ga_secret' => 'JBSWY3DPEHPK3PXP']);
        foreach (['lihat', 'tambah'] as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $this->finance->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'request_payment')->value('id'), 'aksi' => $a]);
        }
        $this->approver = User::forceCreate(['username' => 'approver_rp', 'nm_lengkap' => 'approver_rp', 'password' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), 'st_aktif' => 1, 'deleted' => 0, 'ga_secret' => 'JBSWY3DPEHPK3PXP']);
        DB::table('ms_user_akses')->insert(['id_user' => $this->approver->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'record_request_payment')->value('id'), 'aksi' => 'lihat']);
        foreach (['lihat', 'approve'] as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $this->approver->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'approval_request_payment')->value('id'), 'aksi' => $a]);
        }
        // Induk (master program, trainer, dst.) tidak relevan untuk modul ini; satu baris penjualan_program dibuat tanpa memeriksa FK induknya.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->program = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-2612-001', 'id_master_program' => 1, 'jenis' => 'public', 'status' => 'final']);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function docs(int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = DB::table('pengajuan_biaya')->insertGetId(['nomor' => 'KS-2612-'.str_pad((string) (DB::table('pengajuan_biaya')->count() + 1), 3, '0', STR_PAD_LEFT), 'id_penjualan' => $this->program, 'tipe_biaya' => 'fixed',
                'jenis' => 'kasbon', 'tanggal' => now()->toDateString(), 'deskripsi' => 'Uji '.$i, 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'Vendor', 'total' => '1000000.00', 'status' => 'disetujui', 'request_by' => $this->finance->id_user]);
        }

        return $ids;
    }

    /** Proses terpisah dengan koneksi sendiri; tiap proses mengajukan satu batch per id, mulai bersamaan pada waktu $at. */
    private function worker(array $ids, float $at): Process
    {
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$in = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['database.default' => 'mysql', 'database.connections.mysql' => $in['database']]);
Illuminate\Support\Facades\DB::purge('mysql');
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'labmania_laravel_test') exit(2);
Illuminate\Support\Facades\Auth::loginUsingId($in['actor']);
while (microtime(true) < $in['at']) usleep(1000);
$ok = []; $errors = [];
foreach ($in['ids'] as $id) {
    try { $ok[] = App\Support\RequestPayments::submit([['id' => $id]])->nomor; }
    catch (Throwable $e) { $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 120); }
}
echo "\nRESULT ".json_encode(['ok' => $ok, 'errors' => $errors]);
PHP;
        $worker = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'labmania_laravel_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
        $worker->setInput(json_encode(['database' => config('database.connections.mysql'), 'actor' => $this->finance->id_user, 'ids' => $ids, 'at' => $at], JSON_THROW_ON_ERROR));
        $worker->setTimeout(120);
        $worker->start();

        return $worker;
    }

    private function outcome(Process $worker): array
    {
        $worker->wait();
        $this->assertStringContainsString('RESULT', $worker->getOutput(), $worker->getErrorOutput());

        return json_decode(trim(substr($worker->getOutput(), strrpos($worker->getOutput(), 'RESULT ') + 7)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_concurrent_processes_receive_distinct_consecutive_pgj_numbers(): void
    {
        $ids = $this->docs(30);
        $at = microtime(true) + 4;
        $workers = [$this->worker(array_slice($ids, 0, 10), $at), $this->worker(array_slice($ids, 10, 10), $at), $this->worker(array_slice($ids, 20, 10), $at)];
        $numbers = [];
        foreach ($workers as $worker) {
            $result = $this->outcome($worker);
            $this->assertSame([], $result['errors'], 'Tanpa galat (deadlock dicoba ulang oleh RequestPayments::ATTEMPTS)');
            $numbers = array_merge($numbers, $result['ok']);
        }
        $this->assertCount(30, array_unique($numbers), 'Tidak ada nomor ganda');
        $suffixes = array_map(fn ($n) => (int) substr($n, 7), $numbers);
        sort($suffixes);
        $this->assertSame(range(1, 30), $suffixes, 'Nomor berurutan tanpa lubang');
        $this->assertSame(30, DB::table('rp_pengajuan_detail')->where('kunci', 1)->count());
    }

    public function test_the_same_document_submitted_by_concurrent_processes_is_locked_once(): void
    {
        [$id] = $this->docs(1);
        $at = microtime(true) + 4;
        $workers = [$this->worker([$id], $at), $this->worker([$id], $at), $this->worker([$id], $at)];
        $ok = 0;
        $errors = 0;
        foreach ($workers as $worker) {
            $result = $this->outcome($worker);
            $ok += count($result['ok']);
            $errors += count($result['errors']);
        }
        $this->assertSame(1, $ok, 'Hanya satu proses yang berhasil mengunci pengajuan');
        $this->assertSame(2, $errors);
        $this->assertSame(1, DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $id)->count());
        $this->assertSame(1, DB::table('rp_pengajuan')->count(), 'Batch milik proses yang gagal dibatalkan');
    }

    public function test_database_constraints_hold_under_strict_mode(): void
    {
        [$id] = $this->docs(1);
        $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => 'PGJ2612001']);
        $code = function (callable $run): int {
            try {
                $run();
            } catch (QueryException $e) {
                return (int) $e->errorInfo[1];
            }

            return 0;
        };
        $row = ['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => $id, 'dpp' => 1, 'dibayarkan' => 1];
        $this->assertSame(1062, $code(fn () => DB::table('rp_pengajuan')->insert(['nomor' => 'PGJ2612001'])), 'Nomor batch ganda');
        $this->assertSame(0, $code(fn () => DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => 1])));
        $this->assertSame(1062, $code(fn () => DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => 1])), 'Dua detail aktif untuk satu pengajuan');
        $this->assertSame(0, $code(fn () => DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => null])));
        $this->assertSame(0, $code(fn () => DB::table('rp_pengajuan_detail')->insert($row + ['kunci' => null])), 'Detail tidak aktif boleh banyak');
        $this->assertSame(1452, $code(fn () => DB::table('rp_pengajuan_detail')->insert(['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => 999999, 'dpp' => 1, 'dibayarkan' => 1])), 'Pengajuan biaya harus ada');
        $this->assertSame(1451, $code(fn () => DB::table('pengajuan_biaya')->where('id', $id)->delete()), 'Pengajuan yang sudah di batch tidak dapat dihapus');
        $this->assertSame(1451, $code(fn () => DB::table('rp_pengajuan')->where('id', $batch)->delete()), 'Batch yang punya detail tidak dapat dihapus');
        $this->assertSame(1265, $code(fn () => DB::table('rp_pengajuan')->where('id', $batch)->update(['status' => 'batal'])), 'Enum status tidak valid ditolak');
        $this->assertSame(1264, $code(fn () => DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $id)->limit(1)->update(['dpp' => '1e30'])), 'Nilai di luar decimal ditolak, bukan dipotong');
    }

    public function test_submit_through_http_locks_the_document_and_writes_the_log(): void
    {
        [$id] = $this->docs(1);
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $id, 'ppn' => true]]])->assertSessionHasNoErrors()->assertRedirect('/request-payment');
        $detail = DB::table('rp_pengajuan_detail')->first();
        $this->assertSame('110000.00', (string) $detail->nilai_ppn);
        $this->assertSame('1110000.00', (string) $detail->dibayarkan);
        $this->assertSame(1, (int) $detail->kunci);
        $this->loginAs($this->finance)->getJson('/request-payment/data?draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsFiltered', 0);
        $this->assertSame(['Ajukan'], DB::table('logs')->where('module', 'Request Payment')->pluck('action')->all());
    }

    public function test_approval_through_http_keeps_documents_waiting_payment_on_the_real_schema_and_logs_rejections(): void
    {
        [$a, $b] = $this->docs(2);
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $a], ['id' => $b, 'pph23' => true]]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->loginAs($this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => [
            $details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => 'Rekening salah']]])->assertSessionHasNoErrors();
        $approved = DB::table('pengajuan_biaya')->where('id', $a)->first();
        $this->assertSame(['disetujui', null], [$approved->status, $approved->paid_by], 'Paid baru ditandai saat payment disimpan');
        $this->assertSame('disetujui', DB::table('rp_pengajuan_detail')->where('id', $details[0]->id)->value('keputusan'));
        $this->assertSame('disetujui', DB::table('pengajuan_biaya')->where('id', $b)->value('status'));
        $this->assertSame('selesai', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'));
        $this->assertSame([null], DB::table('rp_pengajuan_detail')->where('id', $details[1]->id)->pluck('kunci')->all());
        $this->assertSame(1, DB::table('rp_reject_log')->where('id_pengajuan_biaya', $b)->count());
        $this->loginAs($this->finance)->getJson('/request-payment/data?draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsFiltered', 1);
    }

    public function test_the_same_batch_decided_by_concurrent_processes_is_applied_once(): void
    {
        [$id] = $this->docs(1);
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $id]]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $detail = DB::table('rp_pengajuan_detail')->first();
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$in = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['database.default' => 'mysql', 'database.connections.mysql' => $in['database']]);
Illuminate\Support\Facades\DB::purge('mysql');
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'labmania_laravel_test') exit(2);
Illuminate\Support\Facades\Auth::loginUsingId($in['actor']);
while (microtime(true) < $in['at']) usleep(1000);
$ok = []; $errors = [];
try { App\Support\RequestPayments::decide($in['batch'], ['keputusan' => [$in['detail'] => ['keputusan' => 'setuju']], 'tanggal_bayar' => $in['date']]); $ok[] = 1; }
catch (Throwable $e) { $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 120); }
echo "
RESULT ".json_encode(['ok' => $ok, 'errors' => $errors]);
PHP;
        $at = microtime(true) + 4;
        $workers = [];
        for ($i = 0; $i < 3; $i++) {
            $worker = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'labmania_laravel_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
            $worker->setInput(json_encode(['database' => config('database.connections.mysql'), 'actor' => $this->approver->id_user, 'batch' => $batch->id, 'detail' => $detail->id, 'date' => now()->toDateString(), 'at' => $at], JSON_THROW_ON_ERROR));
            $worker->setTimeout(120);
            $worker->start();
            $workers[] = $worker;
        }
        $ok = 0;
        foreach ($workers as $worker) {
            $ok += count($this->outcome($worker)['ok']);
        }
        $this->assertSame(1, $ok, 'Hanya satu proses yang menyimpan keputusan');
        $this->assertSame('disetujui', DB::table('rp_pengajuan_detail')->where('id', $detail->id)->value('keputusan'));
        $this->assertSame(1, DB::table('logs')->where('module', 'Request Payment')->where('action', 'Approve')->count());
    }

    public function test_record_tabs_and_queue_run_under_strict_mode(): void
    {
        [$a, $b] = $this->docs(2);
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $a], ['id' => $b]]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $this->loginAs($this->approver)->getJson('/approval/request-payment/data?draw=1&start=0&length=25&q=PGJ')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $this->loginAs($this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => [
            $details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => 'Tidak sesuai']]])->assertSessionHasNoErrors();
        $rows = $this->loginAs($this->approver)->getJson('/record-request-payment/data?tab=batch&draw=1&start=0&length=25&q=approver')->assertOk()->json('data');
        $this->assertSame([2, 1, 1], [(int) $rows[0]['jumlah_dokumen'], (int) $rows[0]['jumlah_setuju'], (int) $rows[0]['jumlah_tolak']]);
        $this->loginAs($this->approver)->getJson('/record-request-payment/data?tab=pengajuan&keputusan=ditolak&draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.alasan_tolak', 'Tidak sesuai');
        $this->loginAs($this->approver)->get('/record-request-payment/'.$batch->id)->assertOk();
    }

    public function test_transfer_constraints_and_merged_submit_on_the_real_schema(): void
    {
        [$a, $b] = $this->docs(2);
        $this->loginAs($this->finance)->get('/request-payment/atur?ids='.$a.','.$b.'&ppn='.$a)->assertOk();
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $a], ['id' => $b]], 'transfers' => [
            ['docs' => [$a, $b], 'bank' => 'BCA', 'no_rek' => '123456', 'nama' => 'PT Vendor', 'admin' => '2500', 'bearer' => 'recipient']]])->assertSessionHasNoErrors();
        $transfer = DB::table('rp_transfer')->first();
        $this->assertSame(['2500.00', 'recipient', 'menunggu'], [(string) $transfer->admin, $transfer->bearer, $transfer->status]);
        $this->assertSame(2, DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $transfer->id)->count());
        $code = function (callable $run): int {
            try {
                $run();
            } catch (QueryException $e) {
                return (int) $e->errorInfo[1];
            }

            return 0;
        };
        $row = ['id_rp_pengajuan' => $transfer->id_rp_pengajuan, 'urutan' => 2, 'bank' => 'BNI', 'no_rek' => '1', 'nama' => 'X'];
        $this->assertSame(0, $code(fn () => DB::table('rp_transfer')->insert($row)));
        $this->assertSame(1062, $code(fn () => DB::table('rp_transfer')->insert($row)), 'Urutan transfer ganda dalam satu batch');
        $this->assertSame(1452, $code(fn () => DB::table('rp_transfer')->insert(['id_rp_pengajuan' => 999999] + $row)), 'Batch harus ada');
        $this->assertSame(1452, $code(fn () => DB::table('rp_pengajuan_detail')->where('id_pengajuan_biaya', $a)->update(['id_rp_transfer' => 999999])), 'Transfer harus ada');
        $this->assertSame(1451, $code(fn () => DB::table('rp_transfer')->where('id', $transfer->id)->delete()), 'Transfer yang dipakai pengajuan tidak dapat dihapus');
        $this->assertSame(1265, $code(fn () => DB::table('rp_transfer')->where('id', $transfer->id)->update(['bearer' => 'bank'])), 'Enum penanggung tidak valid ditolak');
        $this->assertSame(1265, $code(fn () => DB::table('rp_transfer')->where('id', $transfer->id)->update(['status' => 'paid'])), 'Status paid tidak ada di enum (yang ada: dibayar)');
        $this->assertSame(1264, $code(fn () => DB::table('rp_transfer')->where('id', $transfer->id)->update(['admin' => '1e30'])), 'Nilai di luar decimal ditolak, bukan dipotong');
    }

    public function test_approval_updates_transfers_corrects_accounts_and_rechecks_admin_on_the_real_schema(): void
    {
        [$a, $b, $c] = $this->docs(3);
        $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $a], ['id' => $b], ['id' => $c]], 'transfers' => [
            ['docs' => [$a, $b], 'bank' => 'BCA', 'no_rek' => '123', 'nama' => 'PT Satu', 'admin' => '5000', 'bearer' => 'recipient'],
            ['docs' => [$c], 'bank' => 'BNI', 'no_rek' => '456', 'nama' => 'PT Dua', 'admin' => '', 'bearer' => 'company']]])->assertSessionHasNoErrors();
        $batch = DB::table('rp_pengajuan')->first();
        $details = DB::table('rp_pengajuan_detail')->orderBy('id')->get();
        $transfers = DB::table('rp_transfer')->orderBy('urutan')->get();
        DB::table('rp_pengajuan_detail')->where('id', $details[1]->id)->update(['dibayarkan' => '3000.00']); // total gabungan 1.003.000: admin 5.000 masih muat
        $post = fn (array $verdicts, array $extra = []) => $this->loginAs($this->approver)->post('/approval/request-payment/'.$batch->id, ['keputusan' => $verdicts] + $extra);
        $post([$details[0]->id => ['keputusan' => 'tolak', 'alasan' => 'Salah'], $details[1]->id => ['keputusan' => 'setuju'], $details[2]->id => ['keputusan' => 'tolak', 'alasan' => 'Salah']])
            ->assertSessionHasErrors('transfers'); // 3.000 - admin 5.000 penerima < 0
        $this->assertSame('menunggu', DB::table('rp_pengajuan')->where('id', $batch->id)->value('status'));
        $post([$details[0]->id => ['keputusan' => 'setuju'], $details[1]->id => ['keputusan' => 'tolak', 'alasan' => 'Salah'], $details[2]->id => ['keputusan' => 'tolak', 'alasan' => 'Salah']],
            ['transfer_accounts' => [$transfers[0]->id => ['bank' => 'Mandiri', 'no_rek' => '999', 'nama' => 'PT Koreksi']]])->assertSessionHasNoErrors();
        $rows = DB::table('rp_transfer')->orderBy('urutan')->get();
        $this->assertSame(['Mandiri', '999', 'PT Koreksi', 'disetujui'], [$rows[0]->bank, $rows[0]->no_rek, $rows[0]->nama, $rows[0]->status]);
        $this->assertSame(['BNI', 'dibatalkan'], [$rows[1]->bank, $rows[1]->status]);
        $this->assertSame('disetujui', DB::table('rp_pengajuan_detail')->where('id', $details[0]->id)->value('keputusan'));
        $this->loginAs($this->approver)->get('/record-request-payment/'.$batch->id)->assertOk()->assertInertia(fn ($page) => $page->has('transfers', 2)->where('transfers.0.status', 'disetujui'));
        $rowsBatch = $this->loginAs($this->approver)->getJson('/record-request-payment/data?tab=batch&draw=1&start=0&length=25')->assertOk()->json('data');
        $this->assertSame([2, 1], [(int) $rowsBatch[0]['jumlah_transfer'], (int) $rowsBatch[0]['transfer_setuju']]);
        $this->assertEquals(1000000, $rowsBatch[0]['total_keluar_bank']);
        $rowsTransfer = $this->loginAs($this->approver)->getJson('/record-request-payment/data?tab=transfer&draw=1&start=0&length=25')->assertOk()->json('data');
        $this->assertSame(['disetujui', 'dibatalkan'], array_column($rowsTransfer, 'status'));
        $this->assertEquals([1000000, 995000, 1000000], [$rowsTransfer[0]['net_disetujui'], $rowsTransfer[0]['transfer'], $rowsTransfer[0]['bank_total']]);
        $this->assertEquals([0, 0, 0], [$rowsTransfer[1]['net_disetujui'], $rowsTransfer[1]['transfer'], $rowsTransfer[1]['bank_total']]);
    }
}
