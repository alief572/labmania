<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * [KRL-9] 30-11-2026 (FR-37): tanda tangan sales diunggah sekali per user di Master User dan dipakai di PDF Penawaran.
 * Kolom menyimpan nama berkas acak (PNG/JPG) di uploads/user_ttd/; nullable, data lama tidak diubah.
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (Schema::hasTable('ms_user_karyawan') && ! Schema::hasColumn('ms_user_karyawan', 'ttd_file')) {
            Schema::table('ms_user_karyawan', fn (Blueprint $t) => $t->string('ttd_file', 100)->nullable()->after('jobdesc'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ms_user_karyawan', 'ttd_file')) {
            Schema::table('ms_user_karyawan', fn (Blueprint $t) => $t->dropColumn('ttd_file'));
        }
    }
};
