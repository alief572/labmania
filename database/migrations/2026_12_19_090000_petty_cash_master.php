<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Master Petty Cash (ms_petty_cash + ms_petty_cash_detail), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul petty_cash_master Sendigs (specs_non_operation_cloning/docs/modules/petty_cash_master, BR-PCM-01..16).
 * Nama tabel dan kolom mengikuti produksi Sendigs agar modul hilir (expense_petty_cash: pencatatan, budget, jurnal, pelaporan) dan migrasi data nanti tetap cocok.
 * Beda dari produksi: kolom coa_petty_cash ada sejak awal (F-PCM-01), approver nullable (F-PCM-03), created/modified dateTime bukan date (F-PCM-10),
 * hapus lunak (deleted_*), FK fisik detail ke header (F-PCM-05), utf8mb4 untuk semua kolom teks.
 * Menu: master_data.petty_cash di sub-menu Budget (kelompok 5 Non Operation). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('ms_petty_cash')) {
            Schema::create('ms_petty_cash', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('nama', 100);
                $t->string('keterangan', 255);
                $t->string('coa_petty_cash', 20);
                $t->decimal('total_budget', 15, 0)->default(0);
                $t->integer('approver')->nullable();
                foreach (['created', 'updated', 'deleted'] as $p) {
                    $t->integer($p.'_by')->nullable();
                    $t->dateTime($p.'_date')->nullable();
                }
                $t->index('deleted_date');
            });
        }
        if (! Schema::hasTable('ms_petty_cash_detail')) {
            Schema::create('ms_petty_cash_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('petty_cash_id');
                $t->string('coa_code', 20);
                $t->string('jenis_pengeluaran', 255);
                $t->decimal('nominal', 15, 0);
                $t->index('petty_cash_id');
                $t->foreign('petty_cash_id')->references('id')->on('ms_petty_cash')->restrictOnDelete();
            });
        }
        if (! DB::table('ms_menu')->where('kode', 'master_data.petty_cash')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'master_data.petty_cash', 'judul' => 'Master Petty Cash', 'link' => '/master/petty-cash',
                'parent_id' => DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0, 'kelompok' => 5, 'urutan' => 20, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'master_data.petty_cash')->value('id');
        foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    /** Tabel berisi data tidak dihapus agar riwayat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['ms_petty_cash_detail', 'ms_petty_cash'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        Schema::dropIfExists('ms_petty_cash_detail');
        Schema::dropIfExists('ms_petty_cash');
        $ids = DB::table('ms_menu')->where('kode', 'master_data.petty_cash')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
