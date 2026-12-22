<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PPN dan PPh pada Direct Expense dan Expense Report Kasbon PR (ESP-FR-30, ESP-FR-31). total_expense tetap realisasi (dibayar ke vendor sebelum PPN, sudah dipotong PPh).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('expense_lap') || Schema::hasColumn('expense_lap', 'ppn')) {
            return;
        }
        Schema::table('expense_lap', function (Blueprint $t) {
            $t->decimal('ppn', 20, 2)->default(0);
            $t->decimal('pph', 20, 2)->default(0);
            $t->string('pph_jenis', 2)->default('23');
        });
        Schema::table('expense_lap_detail', function (Blueprint $t) {
            $t->boolean('kena_pph')->default(false);
            $t->decimal('nilai_pph', 20, 2)->default(0);
        });
    }

    /** Data berpajak tidak dihapus. */
    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('expense_lap', 'ppn')) {
            return;
        }
        if (DB::table('expense_lap')->where('ppn', '>', 0)->orWhere('pph', '>', 0)->exists()) {
            throw new RuntimeException('Sudah ada expense berpajak; kolom tidak dihapus.');
        }
        Schema::table('expense_lap', fn (Blueprint $t) => $t->dropColumn(['ppn', 'pph', 'pph_jenis']));
        Schema::table('expense_lap_detail', fn (Blueprint $t) => $t->dropColumn(['kena_pph', 'nilai_pph']));
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
