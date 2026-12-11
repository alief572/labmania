<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Fixture bersama tes Request Payment: tabel sumber minimal (penjualan_program, pengajuan_biaya), migrasi modul, akun bergantung hak menu, dan pembantu HTTP.
 * Skema asli Pengajuan Biaya diuji di tests/Mysql/RequestPaymentMysqlTest.
 */
abstract class RequestPaymentTestCase extends MasterTestCase
{
    protected User $finance;

    protected User $viewer;

    protected User $staf;

    protected User $approver;

    protected string $docRoot;

    protected int $program;

    protected function setUp(): void
    {
        parent::setUp();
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
            $t->integer('paid_by')->nullable();
            $t->date('paid_date')->nullable();
            $t->string('paid_keterangan', 150)->nullable();
            $t->integer('updated_by')->nullable();
            $t->dateTime('updated_date')->nullable();
        });
        (require base_path('database/migrations/2026_12_14_090000_request_payment.php'))->up();
        (require base_path('database/migrations/2026_12_15_090000_request_payment_transfer.php'))->up();
        (require base_path('database/migrations/2026_12_14_100000_menu_approval_request_payment.php'))->up();
        // Skema sumber refill Petty Cash (rp_pengajuan_detail.id_pengajuan_biaya nullable + id_refill) ikut diuji oleh seluruh tes Request Payment dan Payment.
        foreach (['2026_12_19_090000_petty_cash_master', '2026_12_28_090000_expense_petty_cash', '2026_12_28_100000_petty_cash_refill_rp', '2026_12_29_090000_rp_sumber'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $this->program = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-2611-001']);
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $this->docRoot = storage_path('framework/testing-rp-'.getmypid());
        config(['labmania.document_root' => $this->docRoot, 'labmania.legacy_document_root' => null]);
        $this->staf = $this->account('staf_rp');
        $this->finance = $this->account('finance_rp');
        $this->viewer = $this->account('viewer_rp');
        $this->approver = $this->account('approver_rp');
        $this->grant($this->finance, 'request_payment', 'lihat', 'tambah');
        $this->grant($this->viewer, 'request_payment', 'lihat');
        $this->grant($this->approver, 'approval_request_payment', 'lihat', 'approve');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    protected function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    protected function doc(array $over = []): int
    {
        static $n = 0;
        $n++;

        return DB::table('pengajuan_biaya')->insertGetId($over + ['nomor' => 'KS-2612-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'id_penjualan' => $this->program, 'jenis' => 'kasbon',
            'bank' => 'BCA', 'no_rekening' => '1234567890', 'nama_rekening' => 'Vendor A', 'tanggal' => '2026-12-10', 'deskripsi' => 'Biaya trainer '.$n, 'total' => '1000000.00',
            'status' => 'disetujui', 'request_by' => $this->staf->id_user, 'approved_by' => 1, 'approved_date' => '2026-12-11 09:00:00']);
    }

    protected function item(int $id, array $over = []): array
    {
        return ['id' => $id] + $over;
    }

    protected function submit(array $items, ?User $by = null)
    {
        return $this->login($by ?? $this->finance)->post('/request-payment', ['items' => $items]);
    }

    protected function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    protected function listing(array $query = [], ?User $by = null)
    {
        return $this->login($by ?? $this->finance)->getJson('/request-payment/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25] + $query))->assertOk();
    }
}
