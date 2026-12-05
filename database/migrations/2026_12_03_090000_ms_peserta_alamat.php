<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * [MWN]/[JAP] 30-11-2026 (FR-16): satu field Alamat (instansi atau rumah) pada Master Peserta. Kolom nullable,
 * data lama tidak diubah. db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (Schema::hasTable('ms_peserta') && ! Schema::hasColumn('ms_peserta', 'alamat')) {
            Schema::table('ms_peserta', fn (Blueprint $t) => $t->string('alamat', 255)->nullable()->after('nama'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ms_peserta', 'alamat')) {
            Schema::table('ms_peserta', fn (Blueprint $t) => $t->dropColumn('alamat'));
        }
    }
};
