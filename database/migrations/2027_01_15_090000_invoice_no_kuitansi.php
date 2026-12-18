<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Nomor kuitansi seri LM-I/AM/PAL, diisi saat cetak pertama (IVC-FR-18). */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasColumn('invoice', 'no_kuitansi')) {
            Schema::table('invoice', fn (Blueprint $t) => $t->string('no_kuitansi', 30)->nullable()->unique('uk_invoice_no_kuitansi'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoice', 'no_kuitansi')) {
            Schema::table('invoice', function (Blueprint $t) {
                $t->dropUnique('uk_invoice_no_kuitansi');
                $t->dropColumn('no_kuitansi');
            });
        }
    }
};
