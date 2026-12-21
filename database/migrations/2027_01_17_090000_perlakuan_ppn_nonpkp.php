<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Perlakuan PPN Non PKP (IVC-FR-04, keputusan 21-12-2026). ms_peserta.ppn_perlakuan sudah string. */
return new class extends Migration
{
    public function up(): void
    {
        $this->set(['PKP', 'WAPU', 'KB', 'NONPKP']);
    }

    public function down(): void
    {
        foreach (['master_customer', 'invoice'] as $table) {
            abort_if(DB::table($table)->where('perlakuan_ppn', 'NONPKP')->exists(), 500, 'Masih ada data Non PKP di '.$table.'.');
        }
        $this->set(['PKP', 'WAPU', 'KB']);
    }

    private function set(array $values): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        Schema::table('master_customer', fn (Blueprint $t) => $t->enum('perlakuan_ppn', $values)->nullable()->change());
        Schema::table('invoice', fn (Blueprint $t) => $t->enum('perlakuan_ppn', $values)->change());
    }
};
