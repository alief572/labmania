<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Transaksi Petty Cash, Pelaporan Petty Cash, dan Approval Pelaporan Petty Cash (tr_expense_petty_cash*, tr_pelaporan_petty_cash*), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul expense_petty_cash Sendigs. Pencatatan = transaksi pengeluaran kas kecil; Pelaporan = bundel pencatatan satu master dalam satu minggu ISO;
 * Approval satu tingkat (approver master atau pemegang hak Approve) membentuk jurnal beban dan dokumen refill (migration petty_cash_refill).
 * Nama tabel mengikuti produksi Sendigs. Beda dari produksi: satu entitas (tanpa company dan jurnal inter-company), nominal decimal(20,2), semua pelaku id_user integer,
 * satu pelaporan aktif per pencatatan ditegakkan database lewat aktif_key UNIQUE di tr_pelaporan_petty_cash_detail, status reject pada pencatatan (tak pernah terisi di Sendigs) dibuang, evidence di penyimpanan privat,
 * jurnal dibentuk atomik saat Approve (tanpa journal_status/retry_journal), pelaku dan waktu reject dicatat. Hak menu TIDAK diberikan otomatis.
 * Menu: petty_cash_transaksi dan petty_cash_pelaporan (sub-menu baru Petty Cash, kelompok 11); approval_petty_cash (Approval Non Operation, kelompok 3).
 */
return new class extends Migration
{
    private const MENUS = [
        ['petty_cash_transaksi', 'Transaksi Petty Cash', '/petty-cash', 11, 10, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['petty_cash_pelaporan', 'Pelaporan Petty Cash', '/petty-cash-pelaporan', 11, 20, ['lihat', 'tambah']],
        ['approval_petty_cash', 'Approval Pelaporan Petty Cash', '/approval/petty-cash', 3, 140, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('tr_expense_petty_cash')) {
            Schema::create('tr_expense_petty_cash', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_pencatatan', 20)->unique();
                $t->date('tanggal');
                $t->unsignedInteger('id_petty_cash');
                $t->string('request_by', 100);
                $t->text('keterangan')->nullable();
                $t->decimal('grand_total', 20, 2)->default(0);
                $t->string('status', 15)->default('draft');
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['id_petty_cash', 'status']);
                $t->index('created_by');
                $t->foreign('id_petty_cash')->references('id')->on('ms_petty_cash')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_expense_petty_cash_detail')) {
            Schema::create('tr_expense_petty_cash_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pencatatan');
                $t->string('coa_code', 20);
                $t->string('nm_coa', 255)->nullable();
                $t->string('pengeluaran', 255);
                $t->string('spesifikasi', 255)->nullable();
                $t->unsignedInteger('jumlah');
                $t->decimal('nominal', 20, 2);
                $t->decimal('total', 20, 2);
                $t->unsignedSmallInteger('urutan')->default(0);
                $t->index('id_pencatatan');
                $t->foreign('id_pencatatan')->references('id')->on('tr_expense_petty_cash')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_expense_petty_cash_evidence')) {
            Schema::create('tr_expense_petty_cash_evidence', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_detail');
                $t->string('nama_asli', 150);
                $t->string('file_path', 255);
                $t->string('file_type', 10);
                $t->unsignedInteger('file_size')->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('id_detail');
                $t->foreign('id_detail')->references('id')->on('tr_expense_petty_cash_detail')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_pelaporan_petty_cash')) {
            Schema::create('tr_pelaporan_petty_cash', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_pelaporan', 20)->unique();
                $t->unsignedInteger('id_petty_cash');
                $t->date('periode_start');
                $t->date('periode_end');
                $t->decimal('grand_total', 20, 2)->default(0);
                $t->decimal('saldo_seharusnya', 20, 2)->nullable();
                $t->decimal('saldo_petty_cash', 20, 2)->nullable();
                $t->decimal('selisih_saldo', 20, 2)->nullable();
                $t->string('alasan_selisih', 500)->nullable();
                $t->string('status', 10)->default('draft');
                $t->integer('approver_id')->nullable();
                $t->text('alasan_reject')->nullable();
                $t->integer('submitted_by')->nullable();
                $t->dateTime('submitted_date')->nullable();
                $t->integer('approved_by')->nullable();
                $t->dateTime('approved_date')->nullable();
                $t->integer('rejected_by')->nullable();
                $t->dateTime('rejected_date')->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['id_petty_cash', 'status']);
                $t->index('status');
                $t->foreign('id_petty_cash')->references('id')->on('ms_petty_cash')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_pelaporan_petty_cash_detail')) {
            Schema::create('tr_pelaporan_petty_cash_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pelaporan');
                $t->unsignedBigInteger('id_pencatatan');
                // 'pc:{id_pencatatan}' selama pelaporan masih aktif (draft, waiting, approved); NULL setelah reject. UNIQUE = satu pencatatan hanya di satu pelaporan aktif.
                $t->string('aktif_key', 30)->nullable()->unique();
                $t->unique(['id_pelaporan', 'id_pencatatan']);
                $t->index('id_pencatatan');
                $t->foreign('id_pelaporan')->references('id')->on('tr_pelaporan_petty_cash')->restrictOnDelete();
                $t->foreign('id_pencatatan')->references('id')->on('tr_expense_petty_cash')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_pelaporan_petty_cash_log')) {
            Schema::create('tr_pelaporan_petty_cash_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_pelaporan');
                $t->string('aksi', 20);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('id_pelaporan');
                $t->foreign('id_pelaporan')->references('id')->on('tr_pelaporan_petty_cash')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('petty_cash_refill')) {
            // Dokumen refill: satu per pelaporan yang di-approve; sumber baru Request Payment dan Payment (migration rp_refill menyesuaikan tabel rp_*).
            Schema::create('petty_cash_refill', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('nomor', 20)->unique();
                $t->unsignedBigInteger('id_pelaporan')->unique();
                $t->unsignedInteger('id_petty_cash');
                $t->decimal('total', 20, 2);
                $t->string('status', 10)->default('disetujui');
                $t->date('tanggal');
                $t->integer('request_by')->nullable();
                $t->date('paid_date')->nullable();
                $t->integer('paid_by')->nullable();
                $t->string('paid_keterangan', 150)->nullable();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['id_petty_cash', 'status']);
                $t->foreign('id_pelaporan')->references('id')->on('tr_pelaporan_petty_cash')->restrictOnDelete();
                $t->foreign('id_petty_cash')->references('id')->on('ms_petty_cash')->restrictOnDelete();
            });
        }
        $this->menus();
    }

    private function menus(): void
    {
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link, $kelompok, $urutan, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $target, 'kelompok' => $kelompok,
                    'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($actions as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    /** Tabel berisi data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $tables = ['petty_cash_refill', 'tr_pelaporan_petty_cash_log', 'tr_pelaporan_petty_cash_detail', 'tr_pelaporan_petty_cash', 'tr_expense_petty_cash_evidence', 'tr_expense_petty_cash_detail', 'tr_expense_petty_cash'];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', array_column(self::MENUS, 0))->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
