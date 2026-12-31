<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Program gratis (PJ-FR-41) dan Quotation gratis di program Public berbayar (QTN-FR-52).
 * db_labmania hanya diizinkan dengan ALLOW_DB_LABMANIA_MIGRATION=1 pada proses ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        foreach (['penjualan_program', 'quotation'] as $table) {
            if (! Schema::hasColumn($table, 'is_gratis')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('is_gratis')->default(false);
                    $t->string('alasan_gratis', 150)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        $this->guard();
        foreach (['penjualan_program', 'quotation'] as $table) {
            abort_if(DB::table($table)->where('is_gratis', 1)->exists(), 500, 'Masih ada data gratis di '.$table.'; kolom tidak dihapus.');
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['is_gratis', 'alasan_gratis']));
        }
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
