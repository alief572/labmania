<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Expense Report Kasbon (fr-nfr-expense-report.md ER-FR-01 – ER-FR-16, ERD "ERD Pengajuan Biaya", struktur-database bagian 7).
 * Tabel: expense_report, expense_report_detail, expense_report_lampiran, expense_report_riwayat. Tipe dan enum mengikuti ERD.
 * Menu baru: expense_report (lihat/tambah/ubah), approval_expense_report (lihat/approve), verifikasi_pengembalian_kasbon (lihat/ubah).
 * Hak menu TIDAK diberikan otomatis; Finance diatur lewat Role & Permission (ER-FR-15).
 * Jurnal (ER-FR-12) hanya tampilan dengan COA placeholder, tidak disimpan di tabel.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! in_array(DB::connection()->getDatabaseName(), ['labmania_laravel', 'labmania_laravel_test', 'db_labmania', ':memory:'], true)) {
            throw new RuntimeException('Migration Expense Report hanya untuk salinan Laravel atau database test terisolasi.');
        }
        if (! Schema::hasTable('expense_report')) {
            Schema::create('expense_report', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('nomor', 30)->unique();
                $t->integer('id_pengajuan')->unique();
                $t->foreign('id_pengajuan')->references('id')->on('pengajuan_biaya')->restrictOnDelete();
                $t->date('tanggal');
                $t->text('keterangan');
                $t->text('alasan_selisih')->nullable();
                $t->decimal('total_kasbon', 18, 0);
                $t->decimal('total_realisasi', 18, 0);
                $t->decimal('selisih', 18, 0);
                $t->enum('tipe', ['lebih_kasbon', 'lebih_expense', 'balance']);
                $t->enum('status', ['menunggu', 'ditolak', 'menunggu_pengembalian', 'menunggu_verifikasi', 'menunggu_reimburse', 'selesai'])->default('menunggu');
                $t->integer('request_by')->index();
                $t->integer('approved_by')->nullable();
                $t->dateTime('approved_date')->nullable();
                $t->text('alasan_tolak')->nullable();
                $t->string('kembali_bank', 100)->nullable();
                $t->date('kembali_tanggal')->nullable();
                $t->dateTime('kembali_upload_date')->nullable();
                $t->integer('verified_by')->nullable();
                $t->dateTime('verified_date')->nullable();
                $t->text('catatan_verifikasi')->nullable();
                $t->integer('reimburse_by')->nullable();
                $t->date('reimburse_date')->nullable();
                $t->string('reimburse_keterangan', 150)->nullable();
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('expense_report_detail')) {
            Schema::create('expense_report_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_expense_report')->index();
                $t->foreign('id_expense_report')->references('id')->on('expense_report')->restrictOnDelete();
                $t->integer('id_pengajuan_detail');
                $t->foreign('id_pengajuan_detail')->references('id')->on('pengajuan_biaya_detail')->restrictOnDelete();
                $t->string('item', 150);
                $t->decimal('qty_kasbon', 10, 2);
                $t->decimal('harga_kasbon', 18, 0);
                $t->decimal('total_kasbon', 18, 0);
                $t->decimal('qty', 10, 2);
                $t->decimal('harga', 18, 0);
                $t->decimal('total', 18, 0);
                $t->string('keterangan', 255)->nullable();
                $t->unique(['id_expense_report', 'id_pengajuan_detail'], 'uk_expense_report_detail');
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('expense_report_lampiran')) {
            Schema::create('expense_report_lampiran', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_expense_report')->index();
                $t->foreign('id_expense_report')->references('id')->on('expense_report')->restrictOnDelete();
                $t->unsignedInteger('id_expense_report_detail')->nullable();
                $t->foreign('id_expense_report_detail')->references('id')->on('expense_report_detail')->restrictOnDelete();
                $t->enum('jenis', ['nota', 'bukti_pengembalian']);
                $t->string('nama_file', 150);
                $t->string('file_path', 255);
                $this->audit($t);
            });
        }
        if (! Schema::hasTable('expense_report_riwayat')) {
            Schema::create('expense_report_riwayat', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_expense_report')->index();
                $t->foreign('id_expense_report')->references('id')->on('expense_report')->restrictOnDelete();
                $t->enum('aksi', ['ajukan', 'revisi', 'setujui', 'tolak', 'kirim_bukti', 'verifikasi', 'tolak_verifikasi', 'reimburse']);
                $t->text('catatan')->nullable();
                $t->integer('oleh');
                $t->dateTime('waktu');
            });
        }
        $this->menus();
    }

    private function audit(Blueprint $t): void
    {
        $t->integer('created_by')->nullable();
        $t->dateTime('created_date')->nullable();
        $t->integer('updated_by')->nullable();
        $t->dateTime('updated_date')->nullable();
    }

    private function menus(): void
    {
        $parent = DB::table('ms_menu')->where('kode', 'm_pengajuan_biaya')->value('id') ?? 0;
        foreach ([['expense_report', 'Expense Report', '/expense-report', 52, ['lihat', 'tambah', 'ubah']],
            ['approval_expense_report', 'Approval Expense Report', '/expense-report/approval', 53, ['lihat', 'approve']],
            ['verifikasi_pengembalian_kasbon', 'Verifikasi Pengembalian Kasbon', '/expense-report/verifikasi', 54, ['lihat', 'ubah']]] as [$kode, $judul, $link, $urutan, $actions]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($actions as $action) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $action]);
            }
        }
    }

    /** Hanya struktur yang dihapus; tabel dengan data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        if (Schema::hasTable('expense_report') && DB::table('expense_report')->exists()) {
            throw new RuntimeException('Expense Report sudah berisi data; hapus manual bila memang diperlukan.');
        }
        foreach (['expense_report_riwayat', 'expense_report_lampiran', 'expense_report_detail', 'expense_report'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('ms_menu')->whereIn('kode', ['expense_report', 'approval_expense_report', 'verifikasi_pengembalian_kasbon'])->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
