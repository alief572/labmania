<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Master Departemen diperluas mengikuti modul departements Sendigs (permintaan pengguna 10-12-2026, USULAN menunggu BA): ms_departemen +divisi (teks, saran dari
 * nilai yang ada; Labmania tidak punya master Divisi) dan +deskripsi (descr Sendigs). Company Sendigs tidak dibawa (satu entitas). Baris lama tetap, kolom baru NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('ms_departemen') && ! Schema::hasColumn('ms_departemen', 'divisi')) {
            Schema::table('ms_departemen', function (Blueprint $t) {
                $t->string('divisi', 100)->nullable()->after('nama');
                $t->text('deskripsi')->nullable()->after('divisi');
            });
        }
    }

    /** Kolom berisi data tidak dihapus agar isian pengguna tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasColumn('ms_departemen', 'divisi')) {
            if (DB::table('ms_departemen')->whereNotNull('divisi')->orWhereNotNull('deskripsi')->exists()) {
                throw new RuntimeException('Kolom divisi atau deskripsi ms_departemen sudah berisi data; hapus manual bila memang diperlukan.');
            }
            Schema::table('ms_departemen', fn (Blueprint $t) => $t->dropColumn(['divisi', 'deskripsi']));
        }
    }
};
