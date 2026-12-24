<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Expense Report Kasbon PR mengunci baris pada item kasbon (ESP-FR-27 sampai ESP-FR-29): id item kasbon, spesifikasi, serta qty dan harga kasbon awal per baris.
 * id_kasbon_detail NULL berarti baris bebas (Direct Expense, atau dokumen yang dibuat sebelum kolom ini ada).
 */
return new class extends Migration
{
    private const COLUMNS = ['id_kasbon_detail', 'spesifikasi', 'kasbon_qty', 'kasbon_harga'];

    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('expense_lap_detail') || Schema::hasColumn('expense_lap_detail', 'id_kasbon_detail')) {
            return;
        }
        Schema::table('expense_lap_detail', function (Blueprint $t) {
            $t->unsignedBigInteger('id_kasbon_detail')->nullable();
            $t->string('spesifikasi', 200)->nullable();
            $t->decimal('kasbon_qty', 16, 2)->nullable();
            $t->decimal('kasbon_harga', 20, 2)->nullable();
        });
    }

    /** Data yang sudah memakai kolom ini tidak dihapus. */
    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('expense_lap_detail', 'id_kasbon_detail')) {
            return;
        }
        if (DB::table('expense_lap_detail')->whereNotNull('id_kasbon_detail')->orWhereNotNull('spesifikasi')->exists()) {
            throw new RuntimeException('Sudah ada data item kasbon atau spesifikasi; kolom tidak dihapus.');
        }
        Schema::table('expense_lap_detail', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
