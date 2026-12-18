<?php

namespace Tests\Mysql;

use App\Models\User;
use App\Support\Coa;
use App\Support\Payments;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Payment pada MySQL/MariaDB sesungguhnya (skema Pengajuan Biaya asli, sesi strict): alur lengkap lewat HTTP, batasan unik/FK/enum rp_payment*, dan nomor payment
 * serta BBK antar proses. Hal yang tidak bisa dibuktikan SQLite. Lihat tests/Mysql/README.md.
 */
class PaymentMysqlTest extends MysqlTestCase
{
    private User $finance;

    private int $program;

    private int $bank;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_14_090000_request_payment', '2026_12_15_090000_request_payment_transfer', '2026_12_14_100000_menu_approval_request_payment', '2026_12_13_090000_master_bank',
            '2026_12_11_090000_coa_expense', '2026_12_16_090000_payment', '2026_12_16_100000_menu_payment', '2026_12_16_110000_tr_jurnal'] as $migration) {
            (require base_path('database/migrations/'.$migration.'.php'))->up();
        }
        $this->root = storage_path('framework/testing-pay-mysql-'.getmypid());
        config(['labmania.document_root' => $this->root]);
        $this->finance = User::forceCreate(['username' => 'finance_pay', 'nm_lengkap' => 'finance_pay', 'password' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), 'st_aktif' => 1, 'deleted' => 0, 'ga_secret' => 'JBSWY3DPEHPK3PXP']);
        foreach (['lihat', 'tambah'] as $a) {
            foreach (['payment', 'request_payment'] as $menu) {
                DB::table('ms_user_akses')->insert(['id_user' => $this->finance->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
            }
        }
        DB::table('ms_user_akses')->insert(['id_user' => $this->finance->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'record_payment')->value('id'), 'aksi' => 'lihat']);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->program = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-2612-001', 'id_master_program' => 1, 'jenis' => 'public', 'status' => 'final']);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        foreach (['1101-02-01' => 'Bank BCA', '1106-01-06' => 'PPN Masukan', '2104-01-02' => 'Hutang PPh 21', '2104-01-03' => 'Hutang PPh 23', '7201-01-04' => 'Biaya Transfer', '1301-01-01' => 'Piutang Kasbon'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5', 'kdcab' => '000']);
        }
        DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'Kasbon', 'coa' => '1301-01-01']);
        $list = DB::table('list_bank')->insertGetId(['nama_bank' => 'Bank Central Asia']);
        $this->bank = DB::table('ms_bank')->insertGetId(['bank' => (string) $list, 'rekening' => '1234567', 'nama' => 'PT LabMania', 'coa_bank' => '1101-02-01', 'deleted' => '0']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function approvedTransfers(int $count, array $trf = []): array
    {
        $out = [];
        for ($i = 1; $i <= $count; $i++) {
            $doc = DB::table('pengajuan_biaya')->insertGetId(['nomor' => 'KS-2612-'.str_pad((string) (DB::table('pengajuan_biaya')->count() + 1), 3, '0', STR_PAD_LEFT), 'id_penjualan' => $this->program, 'tipe_biaya' => 'fixed',
                'jenis' => 'kasbon', 'tanggal' => now()->toDateString(), 'deskripsi' => 'Uji '.$i, 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'Vendor', 'total' => '1000000.00', 'status' => 'disetujui', 'request_by' => $this->finance->id_user]);
            $this->loginAs($this->finance)->post('/request-payment', ['items' => [['id' => $doc, 'ppn' => true]], 'transfers' => [['docs' => [$doc]] + $trf + ['bank' => 'BCA', 'no_rek' => '123456', 'nama' => 'PT Vendor', 'admin' => '2500', 'bearer' => 'company']]])->assertSessionHasNoErrors();
            $batch = DB::table('rp_pengajuan')->orderByDesc('id')->first();
            DB::table('rp_pengajuan')->where('id', $batch->id)->update(['status' => 'selesai', 'decided_by' => $this->finance->id_user, 'decided_date' => now()]);
            DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batch->id)->update(['keputusan' => 'disetujui']);
            DB::table('rp_transfer')->where('id_rp_pengajuan', $batch->id)->update(['status' => 'disetujui']);
            $out[] = (int) DB::table('rp_transfer')->where('id_rp_pengajuan', $batch->id)->value('id');
        }

        return $out;
    }

    private function input(int $transfer): array
    {
        $detail = DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $transfer)->first();

        return ['bank' => $this->bank, 'tgl_bayar' => now()->toDateString(), 'payment_bank' => '1110000', 'bank_charge' => '2500', 'actual_bearer' => 'company', 'keterangan' => '', 'coa' => [$detail->id => '1301-01-01']];
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public function test_the_full_flow_through_http_on_the_real_schema(): void
    {
        [$t] = $this->approvedTransfers(1);
        $this->loginAs($this->finance)->getJson('/payment/data?tab=antrean&draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->loginAs($this->finance)->postJson('/payment/bayar/'.$t.'/preview', $this->input($t))->assertOk()->assertJsonCount(5, 'rows');
        $this->loginAs($this->finance)->post('/payment/bayar/'.$t, $this->input($t) + ['bukti' => [$this->pdf()]])->assertSessionHasNoErrors()->assertRedirect('/payment?tab=riwayat');
        $payment = DB::table('rp_payment')->first();
        $this->assertSame([now()->format('my'), '1110000.00', '2500.00'], [substr($payment->no_payment, 3, 4), (string) $payment->payment_bank, (string) $payment->bank_charge]);
        $doc = DB::table('pengajuan_biaya')->first();
        $this->assertSame('paid', $doc->status);
        $this->assertSame('dibayar', DB::table('rp_transfer')->where('id', $t)->value('status'));
        $journal = DB::table('tr_jurnal')->where('jenis_transaksi', 'payment')->where('no_transaksi', $payment->no_payment)->get();
        $this->assertSame((string) $journal->sum('debit'), (string) $journal->sum('kredit'));
        $this->assertSame(1, $this->loginAs($this->finance)->getJson('/payment/data?tab=riwayat&draw=1&start=0&length=25')->json('recordsFiltered'));
        $this->assertSame(1, $this->loginAs($this->finance)->getJson('/record-payment/data?draw=1&start=0&length=25&tab=semua')->json('recordsFiltered'));
        $this->loginAs($this->finance)->get('/record-payment/'.$payment->id)->assertOk();
        $this->loginAs($this->finance)->get('/record-payment/'.$payment->id.'/voucher')->assertOk();
    }

    public function test_constraints_on_the_payment_tables(): void
    {
        [$t, $u] = $this->approvedTransfers(2);
        Auth::login($this->finance);
        $first = Payments::pay($t, $this->input($t), [$this->pdf()]);
        $code = function (callable $run): int {
            try {
                $run();
            } catch (QueryException $e) {
                return (int) $e->errorInfo[1];
            }

            return 0;
        };
        $row = (array) $first;
        unset($row['id']);
        $this->assertSame(1062, $code(fn () => DB::table('rp_payment')->insert(['no_payment' => 'BK-0000-0001', 'bbk_no' => 'X/1'] + $row)), 'Satu transfer hanya satu payment');
        $this->assertSame(1062, $code(fn () => DB::table('rp_payment')->insert(['id_rp_transfer' => $u, 'no_payment' => $first->no_payment] + $row)), 'Nomor payment unik');
        $this->assertSame(1062, $code(fn () => DB::table('rp_payment')->insert(['id_rp_transfer' => $u, 'no_payment' => 'BK-0000-0002'] + $row)), 'BBK unik');
        $this->assertSame(1452, $code(fn () => DB::table('rp_payment')->insert(['id_rp_transfer' => 999999, 'no_payment' => 'BK-0000-0003', 'bbk_no' => 'X/3', 'bbk_urut' => 3] + $row)), 'Transfer harus ada');
        $this->assertSame(1265, $code(fn () => DB::table('rp_payment')->where('id', $first->id)->update(['actual_bearer' => 'bank'])), 'Enum penanggung aktual');
        $this->assertSame(1451, $code(fn () => DB::table('rp_transfer')->where('id', $t)->delete()), 'Transfer berpayment tidak dapat dihapus');
        $this->assertSame(1451, $code(fn () => DB::table('rp_payment')->where('id', $first->id)->delete()), 'Payment berjurnal tidak dapat dihapus');
        $this->assertSame(1264, $code(fn () => DB::table('rp_payment')->where('id', $first->id)->update(['payment_bank' => '1e30'])), 'Nilai di luar decimal ditolak');
        $this->assertSame(0, $code(fn () => DB::table('rp_transfer')->where('id', $u)->update(['status' => 'dibayar'])), 'Enum dibayar tersedia');
    }

    public function test_concurrent_payments_get_distinct_consecutive_numbers(): void
    {
        $transfers = $this->approvedTransfers(6);
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$in = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['database.default' => 'mysql', 'database.connections.mysql' => $in['database'], 'labmania.document_root' => $in['root'], 'labmania.coa_connection' => 'mysql']);
Illuminate\Support\Facades\DB::purge('mysql');
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'labmania_laravel_test') exit(2);
Illuminate\Support\Facades\Auth::loginUsingId($in['actor']);
while (microtime(true) < $in['at']) usleep(1000);
$ok = []; $errors = [];
foreach ($in['jobs'] as $job) {
    $file = new Illuminate\Http\UploadedFile($in['file'], 'bukti.pdf', 'application/pdf', null, true);
    try { $ok[] = App\Support\Payments::pay($job['transfer'], $job['input'], [$file])->no_payment; }
    catch (Throwable $e) { $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 120); }
}
echo "\nRESULT ".json_encode(['ok' => $ok, 'errors' => $errors]);
PHP;
        $proof = $this->root.'/seed-bukti.pdf';
        File::ensureDirectoryExists($this->root);
        File::put($proof, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $at = microtime(true) + 4;
        $workers = [];
        foreach ([array_slice($transfers, 0, 2), array_slice($transfers, 2, 2), array_slice($transfers, 4, 2)] as $slice) {
            $worker = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'labmania_laravel_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
            $worker->setInput(json_encode(['database' => config('database.connections.mysql'), 'root' => $this->root, 'actor' => $this->finance->id_user, 'at' => $at, 'file' => $proof,
                'jobs' => array_map(fn ($t) => ['transfer' => $t, 'input' => $this->input($t)], $slice)], JSON_THROW_ON_ERROR));
            $worker->setTimeout(120);
            $worker->start();
            $workers[] = $worker;
        }
        $numbers = [];
        $errors = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertStringContainsString('RESULT', $worker->getOutput(), $worker->getErrorOutput());
            $result = json_decode(trim(substr($worker->getOutput(), strrpos($worker->getOutput(), 'RESULT ') + 7)), true, flags: JSON_THROW_ON_ERROR);
            $numbers = array_merge($numbers, $result['ok']);
            $errors = array_merge($errors, $result['errors']);
        }
        $this->assertSame([], $errors);
        sort($numbers);
        $stem = 'BK-'.now()->format('my').'-';
        $this->assertSame(array_map(fn ($n) => $stem.str_pad((string) $n, 4, '0', STR_PAD_LEFT), range(1, 6)), $numbers);
        $this->assertSame(range(1, 6), DB::table('rp_payment')->orderBy('bbk_urut')->pluck('bbk_urut')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(6, DB::table('pengajuan_biaya')->where('status', 'paid')->count());
    }

    public function test_the_same_transfer_paid_by_concurrent_processes_is_saved_once(): void
    {
        [$t] = $this->approvedTransfers(1);
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$in = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['database.default' => 'mysql', 'database.connections.mysql' => $in['database'], 'labmania.document_root' => $in['root'], 'labmania.coa_connection' => 'mysql']);
Illuminate\Support\Facades\DB::purge('mysql');
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'labmania_laravel_test') exit(2);
Illuminate\Support\Facades\Auth::loginUsingId($in['actor']);
while (microtime(true) < $in['at']) usleep(1000);
$file = new Illuminate\Http\UploadedFile($in['file'], 'bukti.pdf', 'application/pdf', null, true);
$ok = []; $errors = [];
try { $ok[] = App\Support\Payments::pay($in['transfer'], $in['input'], [$file])->no_payment; }
catch (Throwable $e) { $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 120); }
echo "\nRESULT ".json_encode(['ok' => $ok, 'errors' => $errors]);
PHP;
        $proof = $this->root.'/seed-bukti.pdf';
        File::ensureDirectoryExists($this->root);
        File::put($proof, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $at = microtime(true) + 4;
        $workers = [];
        for ($i = 0; $i < 3; $i++) {
            $worker = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'labmania_laravel_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
            $worker->setInput(json_encode(['database' => config('database.connections.mysql'), 'root' => $this->root, 'actor' => $this->finance->id_user, 'at' => $at, 'file' => $proof, 'transfer' => $t, 'input' => $this->input($t)], JSON_THROW_ON_ERROR));
            $worker->setTimeout(120);
            $worker->start();
            $workers[] = $worker;
        }
        $ok = 0;
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertStringContainsString('RESULT', $worker->getOutput(), $worker->getErrorOutput());
            $ok += count(json_decode(trim(substr($worker->getOutput(), strrpos($worker->getOutput(), 'RESULT ') + 7)), true, flags: JSON_THROW_ON_ERROR)['ok']);
        }
        $this->assertSame(1, $ok, 'Hanya satu proses yang menyimpan payment');
        $this->assertSame(1, DB::table('rp_payment')->count());
        $this->assertSame(1, DB::table('logs')->where('module', 'Pengajuan Biaya')->where('action', 'Tandai Paid')->count());
    }
}
