<?php

namespace Tests\Mysql;

use App\Models\User;
use App\Support\PrDepartemen;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * PR Departemen pada MySQL/MariaDB sesungguhnya (sesi strict): penguncian nomor antar proses, batasan database, dan alur penuh.
 * Hal yang tidak bisa dibuktikan SQLite. Lokal memakai MariaDB 10.11 (lihat tests/Mysql/README.md).
 */
class PrDepartemenMysqlTest extends MysqlTestCase
{
    private int $dept;

    private int $unit;

    private int $coa;

    private User $root;

    private User $staf;

    private User $finance;

    private User $mgmt;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        (require base_path('database/migrations/2026_12_23_090000_metode_pembelian.php'))->up();
        (require base_path('database/migrations/2026_12_24_090000_kasbon_pr.php'))->up();
        (require base_path('database/migrations/2026_12_11_090000_coa_expense.php'))->up();
        (require base_path('database/migrations/2026_12_11_100000_pensiun_pr_departemen_coa.php'))->up();
        config(['labmania.document_root' => storage_path('framework/testing-prd-mysql-'.getmypid())]);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-001', 'nama' => 'Produksi', 'aktif' => 1]);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $this->coa = DB::table('coa_master')->insertGetId(['no_perkiraan' => '6101-01-01', 'nama' => 'Biaya ATK', 'level' => '5']);
        DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'PR Department', 'keterangan' => 'COA PR Departemen', 'coa' => '6101-01-01']);
        $this->root = $this->superadmin();
        $this->staf = $this->user('staf_prd');
        $this->finance = $this->user('finance_prd');
        $this->mgmt = $this->user('mgmt_prd');
        $this->grant($this->staf, 'pr_departemen', 'lihat', 'tambah', 'ubah');
        $this->grant($this->finance, 'approval_pr_dept_finance', 'lihat', 'approve');
        $this->grant($this->mgmt, 'approval_pr_dept_management', 'lihat', 'approve');
        $this->grant($this->staf, 'pr_departemen', 'hapus');
    }

    private function user(string $name): User
    {
        return User::forceCreate(['username' => $name, 'nm_lengkap' => $name, 'password' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), 'st_aktif' => 1, 'deleted' => 0, 'ga_secret' => 'JBSWY3DPEHPK3PXP']);
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function payload(array $over = []): array
    {
        return $over + ['id_departemen' => $this->dept, 'project_name' => 'Pembelian ATK', 'tingkat_pr' => 'normal', 'items' => [
            ['nm_barang' => 'Kertas A4', 'spec' => '80 gsm', 'qty' => '10', 'id_satuan' => $this->unit, 'id_coa' => $this->coa, 'harga' => '50,000', 'tanggal' => '2026-12-20', 'keterangan' => 'Untuk kantor']]];
    }

    /** Proses terpisah dengan koneksi sendiri; mulai bersamaan pada waktu $at agar transaksi benar-benar bertumpang tindih. */
    private function worker(int $count, float $at): Process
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
for ($i = 0; $i < $in['count']; $i++) {
    try { $ok[] = App\Support\PrDepartemen::save($in['payload'], [], [], null)->no_pengajuan; }
    catch (Throwable $e) { $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 120); }
}
echo "\nRESULT ".json_encode(['ok' => $ok, 'errors' => $errors]);
PHP;
        $worker = new Process([PHP_BINARY, '-r', $code], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'labmania_laravel_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
        $worker->setInput(json_encode(['database' => config('database.connections.mysql'), 'actor' => $this->staf->id_user, 'count' => $count, 'at' => $at, 'payload' => $this->payload()], JSON_THROW_ON_ERROR));
        $worker->setTimeout(120);
        $worker->start();

        return $worker;
    }

    public function test_concurrent_processes_receive_distinct_consecutive_pln_numbers(): void
    {
        $at = microtime(true) + 4;
        $workers = [$this->worker(15, $at), $this->worker(15, $at), $this->worker(15, $at)];
        $numbers = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertStringContainsString('RESULT', $worker->getOutput(), $worker->getErrorOutput());
            $result = json_decode(trim(substr($worker->getOutput(), strrpos($worker->getOutput(), 'RESULT ') + 7)), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([], $result['errors'], 'Tanpa galat (deadlock dicoba ulang oleh PrDepartemen::ATTEMPTS)');
            $numbers = array_merge($numbers, $result['ok']);
        }
        $this->assertCount(45, $numbers);
        $this->assertCount(45, array_unique($numbers), 'Tidak ada nomor ganda');
        $stem = substr($numbers[0], 0, 7);
        $suffixes = array_map(fn ($n) => (int) substr($n, 7), $numbers);
        sort($suffixes);
        $this->assertSame(range(1, 45), $suffixes, 'Nomor berurutan tanpa lubang');
        $this->assertSame(45, DB::table('pr_departemen')->where('no_pengajuan', 'like', $stem.'%')->count());
    }

    public function test_database_constraints_hold_under_strict_mode(): void
    {
        $base = ['no_pengajuan' => 'PLN2612001', 'id_departemen' => $this->dept, 'project_name' => 'Uji', 'qty' => 1, 'harga' => 1];
        $id = DB::table('pr_departemen')->insertGetId($base);
        $code = function (callable $run): int {
            try {
                $run();
            } catch (QueryException $e) {
                return (int) $e->errorInfo[1];
            }

            return 0;
        };
        $this->assertSame(1062, $code(fn () => DB::table('pr_departemen')->insert($base)), 'Nomor pengajuan ganda');
        $this->assertSame(1452, $code(fn () => DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => $id, 'nm_barang' => 'x', 'qty' => 1, 'id_satuan' => 999999, 'id_coa' => $this->coa, 'harga' => 1, 'tanggal' => '2026-12-20'])), 'Satuan tidak ada');
        DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => $id, 'nm_barang' => 'x', 'qty' => 1, 'id_satuan' => $this->unit, 'id_coa' => $this->coa, 'harga' => 1, 'tanggal' => '2026-12-20']);
        $this->assertSame(1451, $code(fn () => DB::table('ms_departemen')->where('id', $this->dept)->delete()), 'Departemen yang dipakai tidak dapat dihapus');
        $this->assertSame(1451, $code(fn () => DB::table('pr_departemen')->where('id', $id)->delete()), 'PR yang punya item tidak dapat dihapus');
        $this->assertSame(1264, $code(fn () => DB::table('pr_departemen')->where('id', $id)->update(['harga' => '1e30'])), 'Nilai di luar decimal ditolak, bukan dipotong');
        $this->assertSame(1265, $code(fn () => DB::table('pr_departemen')->where('id', $id)->update(['tingkat_pr' => 'darurat'])), 'Enum tingkat tidak valid ditolak');
        $this->assertSame(1062, $code(fn () => DB::table('coa_expense')->insert(['jenis_pengeluaran' => 'PR Department', 'coa' => '6101-01-01'])), 'Jenis COA Expense ganda');
    }

    private function loginMysql(User $user): static
    {
        return $this->loginAs($user);
    }

    public function test_full_flow_create_approve_print_and_close(): void
    {
        $this->loginMysql($this->staf)->post('/pr-departemen', $this->payload())->assertSessionHasNoErrors()->assertRedirect('/pr-departemen');
        $pr = DB::table('pr_departemen')->first();
        $this->assertSame('menunggu_finance', PrDepartemen::status($pr));
        $this->assertSame('500000.00', (string) $pr->harga);
        $this->loginMysql($this->finance)->post("/pr-departemen/{$pr->id}/finance/setuju")->assertSessionHasNoErrors();
        $this->loginMysql($this->mgmt)->post("/pr-departemen/{$pr->id}/management/setuju")->assertSessionHasNoErrors();
        $pr = DB::table('pr_departemen')->where('id', $pr->id)->first();
        $this->assertSame('disetujui', PrDepartemen::status($pr));
        $this->assertSame('PRN'.now()->format('ym').'0001', $pr->no_pr);
        $pdf = $this->loginMysql($this->staf)->get("/pr-departemen/{$pr->id}/print")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->loginMysql($this->staf)->post("/pr-departemen/{$pr->id}/close", ['alasan' => 'Uji selesai'])->assertSessionHasNoErrors();
        $this->assertSame('ditutup', PrDepartemen::status(DB::table('pr_departemen')->where('id', $pr->id)->first()));
        $this->assertSame(['Tambah', 'Approve', 'Approve', 'Cetak', 'Close'], DB::table('logs')->where('module', 'PR Departemen')->orderBy('id')->pluck('action')->all());
        $this->loginMysql($this->root)->getJson('/pr-departemen/data?draw=1&start=0&length=25')->assertOk()->assertJsonPath('recordsTotal', 0);
    }
}
