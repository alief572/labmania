<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Perlakuan PPN peserta personal (FR-16 to be, IVC-FR-04). Kosong = PKP; peserta di bawah Company mengikuti company.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasColumn('ms_peserta', 'ppn_perlakuan')) {
            Schema::table('ms_peserta', fn (Blueprint $t) => $t->string('ppn_perlakuan', 10)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ms_peserta', 'ppn_perlakuan')) {
            Schema::table('ms_peserta', fn (Blueprint $t) => $t->dropColumn('ppn_perlakuan'));
        }
    }
};
