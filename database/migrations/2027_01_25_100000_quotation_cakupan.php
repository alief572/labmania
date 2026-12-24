<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Cakupan quotation (QTN-FR-48, [CQP]): kosong = Paket event, terisi = Per program (penjualan_program_master.id). */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (Schema::hasTable('quotation') && ! Schema::hasColumn('quotation', 'id_penjualan_master')) {
            Schema::table('quotation', fn (Blueprint $t) => $t->unsignedInteger('id_penjualan_master')->nullable());
        }
    }

    public function down(): void
    {
        $this->guard();
        if (Schema::hasColumn('quotation', 'id_penjualan_master')) {
            Schema::table('quotation', fn (Blueprint $t) => $t->dropColumn('id_penjualan_master'));
        }
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
