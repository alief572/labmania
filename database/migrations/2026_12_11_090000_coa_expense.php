<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Master COA Expense (coa_expense), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul Sendigs coa_expense (specs_non_operation_cloning/docs/modules/coa_expense).
 * Satu baris per jenis pengeluaran (Expense, PR Department, Kasbon, Asset, Transport); kolom coa = nomor COA GL dipisah ';' (kontrak pembaca Sendigs).
 * Beda dari produksi: utf8mb4 dan jenis_pengeluaran unik (produksi tanpa keunikan, F-C-04).
 * Menu master_data.coa_expense di bawah header m_master_data_non_op. Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENU = 'master_data.coa_expense';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('coa_expense')) {
            Schema::create('coa_expense', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->smallIncrements('id');
                $t->string('jenis_pengeluaran', 50)->nullable()->unique();
                $t->string('keterangan', 255)->nullable();
                $t->text('coa')->nullable();
                $t->string('created_by', 50)->nullable();
                $t->dateTime('created_on')->nullable();
                $t->string('modified_by', 50)->nullable();
                $t->dateTime('modified_on')->nullable();
            });
        }
        $parent = DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', self::MENU)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::MENU, 'judul' => 'Master COA Expense', 'link' => '/master/coa-expense', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => 50, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', self::MENU)->value('id');
        foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('coa_expense') && DB::table('coa_expense')->exists()) {
            throw new RuntimeException('Tabel coa_expense sudah berisi data; hapus manual bila memang diperlukan.');
        }
        Schema::dropIfExists('coa_expense');
        $ids = DB::table('ms_menu')->where('kode', self::MENU)->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
