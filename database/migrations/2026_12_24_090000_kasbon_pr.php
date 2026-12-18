<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Kasbon dari PR dan Approval Kasbon Finance/Management (kasbon_pr, kasbon_pr_detail, kasbon_pr_lampiran, kasbon_pr_log), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul expense Sendigs, bagian Kasbon (tr_kasbon + tr_pr_detail_kasbon; PR yang metode pembeliannya '2' dijadikan kasbon). Format nomor KS-YYYY-NNNNN dipertahankan.
 * Pengajuan Biaya Labmania terikat ke Penjualan Program (id_penjualan wajib), jadi kasbon PR berdiri sendiri dan tidak menyentuh modul itu.
 * Beda dari produksi: status eksplisit di kolom phase (menggantikan status + sts_finance + sts_reject*), approver dan waktu per tingkat tercatat, FK fisik ke departemen,
 * nominal dihitung server dari item PR (qty dari PR, harga boleh diisi pengaju), satu PR hanya satu kasbon aktif (aktif_key UNIQUE; Sendigs mengunci PR seumur hidup),
 * riwayat tiap keputusan di kasbon_pr_log, lampiran privat. Tidak dibawa: metode_pembayaran, kolom consultant, id_expense_pett_pr_non_po, jumlah_expense, kurang_bayar.
 * Menu: kasbon_pr dan kasbon_pr_list (sub-menu baru Kasbon, kelompok 7), approval_kasbon_pr_finance dan approval_kasbon_pr_management (sub-menu Approval Non Operation, kelompok 3).
 * Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENUS = [
        ['kasbon_pr', 'Input Kasbon', '/kasbon-pr', 7, 10, ['lihat', 'tambah', 'ubah', 'hapus']],
        ['kasbon_pr_list', 'Kasbon List', '/kasbon-pr/semua', 7, 20, ['lihat']],
        ['approval_kasbon_pr_finance', 'Approval Kasbon Finance', '/approval/kasbon-pr/finance', 3, 80, ['lihat', 'approve']],
        ['approval_kasbon_pr_management', 'Approval Kasbon Management', '/approval/kasbon-pr/management', 3, 90, ['lihat', 'approve']],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('kasbon_pr')) {
            Schema::create('kasbon_pr', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_doc', 20)->unique();
                $t->string('jenis_pr', 12);
                $t->unsignedBigInteger('id_pr');
                $t->string('no_pr', 20);
                $t->unsignedInteger('id_dept')->nullable();
                $t->date('tgl_doc');
                $t->string('keperluan', 255);
                $t->string('keterangan', 500);
                $t->decimal('nominal', 20, 2);
                $t->decimal('nilai_pr', 20, 2);
                $t->string('alasan_lebih', 300)->nullable();
                $t->string('bank', 100);
                $t->string('no_rekening', 50);
                $t->string('nama_rekening', 100);
                $t->string('coa', 45)->nullable();
                $t->string('nm_coa', 255)->nullable();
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
                $t->index(['jenis_pr', 'id_pr']);
                $t->index(['phase', 'created_by']);
                $t->foreign('id_dept')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('kasbon_pr_detail')) {
            Schema::create('kasbon_pr_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_kasbon');
                $t->unsignedBigInteger('ref_detail_id');
                $t->string('nm_barang', 255);
                $t->string('spec', 100)->nullable();
                $t->decimal('qty', 16, 2);
                $t->string('unit', 30)->nullable();
                $t->decimal('harga', 20, 2);
                $t->decimal('total', 20, 2);
                $t->index('id_kasbon');
                $t->foreign('id_kasbon')->references('id')->on('kasbon_pr')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('kasbon_pr_lampiran')) {
            Schema::create('kasbon_pr_lampiran', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_kasbon');
                $t->string('nama_file', 150);
                $t->string('file_path', 255);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('id_kasbon');
                $t->foreign('id_kasbon')->references('id')->on('kasbon_pr')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('kasbon_pr_log')) {
            Schema::create('kasbon_pr_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_kasbon');
                $t->string('aksi', 25);
                $t->integer('actor')->nullable();
                $t->dateTime('date');
                $t->text('note')->nullable();
                $t->index('id_kasbon');
                $t->foreign('id_kasbon')->references('id')->on('kasbon_pr')->restrictOnDelete();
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
        $tables = ['kasbon_pr_log', 'kasbon_pr_lampiran', 'kasbon_pr_detail', 'kasbon_pr'];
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
