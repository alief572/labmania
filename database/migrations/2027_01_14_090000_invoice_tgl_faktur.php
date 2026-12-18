<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Tanggal Faktur untuk aksi Isi / Ubah Nomor Faktur (IVC-FR-17, to be). */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasColumn('invoice', 'tgl_faktur')) {
            Schema::table('invoice', fn (Blueprint $t) => $t->date('tgl_faktur')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoice', 'tgl_faktur')) {
            Schema::table('invoice', fn (Blueprint $t) => $t->dropColumn('tgl_faktur'));
        }
    }
};
