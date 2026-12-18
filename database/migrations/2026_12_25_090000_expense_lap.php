<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Laporan Expense (Direct Expense dan Expense Report dari Kasbon PR) dengan Approval Finance/Management (expense_lap, expense_lap_detail, expense_lap_lampiran, expense_lap_log),
 * USULAN menunggu BA; belum ada di ERD to-be. Asal perilaku: RE modul expense Sendigs, halaman expense/index tab Laporan Expense (tr_expense + tr_expense_detail + tr_expense_detail_file).
 * Format nomor ER-YYYY-NNNNN dipertahankan. Pengajuan Biaya/Expense Report Labmania terikat ke Penjualan Program (id_penjualan wajib), jadi modul ini berdiri sendiri dan tidak menyentuhnya.
 * Beda dari produksi: status eksplisit di kolom phase (menggantikan status + sts_finance + sts_reject*), approver dan waktu per tingkat tercatat, total/selisih dihitung server,
 * no_doc UNIQUE, satu kasbon hanya satu report aktif (aktif_key UNIQUE), bukti per baris privat, riwayat tiap keputusan di expense_lap_log.
 * Tidak dibawa: jurnal tr_jurnal, pengembalian kasbon, reimburse, petty cash, expense Consultant, kolom PO/PIB.
 * Menu: expense_lap dan expense_lap_list (sub-menu baru Expense, kelompok 8), approval_expense_lap_finance dan approval_expense_lap_management (Approval Non Operation, kelompok 3).
 * Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['expense_lap', 'Input Expense', '/expense', 8, 10, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['expense_lap_list', 'Expense List', '/expense/semua', 8, 20, ['lihat']],
        ['approval_expense_lap_finance', 'Approval Expense Finance', '/approval/expense/finance', 3, 100, ['lihat', 'approve']],
        ['approval_expense_lap_management', 'Approval Expense Management', '/approval/expense/management', 3, 110, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('expense_lap')) {
            Schema::create('expense_lap', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_doc', 20)->unique();
                $t->string('jenis', 10);
                $t->unsignedBigInteger('id_kasbon')->nullable();
                $t->string('no_kasbon', 20)->nullable();
                $t->date('tgl_doc');
                $t->string('informasi', 250);
                $t->string('bank', 100)->nullable();
                $t->string('no_rekening', 50)->nullable();
                $t->string('nama_rekening', 100)->nullable();
                $t->decimal('total_kasbon', 20, 2)->default(0);
                $t->decimal('total_expense', 20, 2)->default(0);
                $t->decimal('selisih', 20, 2)->default(0);
                $t->string('keterangan_selisih', 300)->nullable();
                $t->string('phase', 25)->default('menunggu_finance');
                $t->integer('app_finance_by')->nullable();
                $t->dateTime('app_finance_date')->nullable();
                $t->text('catatan_finance')->nullable();
                $t->integer('app_management_by')->nullable();
                $t->dateTime('app_management_date')->nullable();
                $t->text('catatan_management')->nullable();
                $t->integer('tolak_by')->nullable();
                $t->dateTime('tolak_date')->nullable();
                $t->text('tolak_alasan')->nullable();
                $t->integer('closed_by')->nullable();
                $t->dateTime('closed_date')->nullable();
                $t->text('alasan_close')->nullable();
                $t->string('aktif_key', 30)->nullable()->unique();
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index(['phase', 'created_by']);
                $t->index('id_kasbon');
                $t->foreign('id_kasbon')->references('id')->on('kasbon_pr')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('expense_lap_detail')) {
            Schema::create('expense_lap_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_expense');
                $t->date('tanggal');
                $t->string('deskripsi', 500);
                $t->decimal('qty', 16, 2);
                $t->decimal('harga', 20, 2);
                $t->decimal('total', 20, 2);
                $t->string('coa', 45);
                $t->string('nm_coa', 255);
                $t->string('keterangan', 300)->nullable();
                $t->index('id_expense');
                $t->foreign('id_expense')->references('id')->on('expense_lap')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('expense_lap_lampiran')) {
            Schema::create('expense_lap_lampiran', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_expense');
                $t->unsignedBigInteger('id_detail')->nullable();
                $t->string('nama_file', 150);
                $t->string('file_path', 255);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('id_expense');
                $t->index('id_detail');
                $t->foreign('id_expense')->references('id')->on('expense_lap')->restrictOnDelete();
                $t->foreign('id_detail')->references('id')->on('expense_lap_detail')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('expense_lap_log')) {
            Schema::create('expense_lap_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_expense');
                $t->string('aksi', 25);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('id_expense');
                $t->foreign('id_expense')->references('id')->on('expense_lap')->restrictOnDelete();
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
        $tables = ['expense_lap_log', 'expense_lap_lampiran', 'expense_lap_detail', 'expense_lap'];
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
