<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Master Bank (ms_bank, list_bank), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul Sendigs master_bank (specs_non_operation_cloning/docs/modules/master_bank).
 * Nama tabel dan kolom mengikuti produksi Sendigs (ms_bank.bank = id list_bank sebagai teks). Tambahan: ms_bank.deleted_by (F-MB-09).
 * list_bank dibuat kosong; nama bank diisi lewat halaman Master Bank. Menu master_data.bank di header m_master_data_non_op.
 * Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const MENU = 'master_data.bank';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('list_bank')) {
            Schema::create('list_bank', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->text('nama_bank')->nullable();
            });
        }
        if (! Schema::hasTable('ms_bank')) {
            Schema::create('ms_bank', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('bank', 50)->nullable();
                $t->string('rekening', 50)->nullable();
                $t->string('nama', 100)->nullable();
                $t->string('coa_bank', 20)->nullable();
                $t->string('created_by', 20)->nullable();
                $t->dateTime('created_date')->nullable();
                $t->string('updated_by', 20)->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->string('deleted', 1)->default('0');
                $t->dateTime('deleted_date')->nullable();
                $t->string('deleted_by', 20)->nullable();
                $t->index('deleted');
            });
        }
        $parent = DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', self::MENU)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::MENU, 'judul' => 'Master Bank', 'link' => '/master/bank', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => 70, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', self::MENU)->value('id');
        foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['ms_bank', 'list_bank'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        Schema::dropIfExists('ms_bank');
        Schema::dropIfExists('list_bank');
        $ids = DB::table('ms_menu')->where('kode', self::MENU)->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
