<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PPN, PPh, rekening, dan tanggal per item pada Expense Report program (ESP-FR-32). Rupiah utuh seperti kolom uang lain di tabel ini.
 * total_realisasi tetap realisasi (dibayar ke vendor sebelum PPN, sudah dipotong PPh); selisih = kasbon - realisasi - PPN.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (! Schema::hasTable('expense_report') || Schema::hasColumn('expense_report', 'ppn')) {
            return;
        }
        Schema::table('expense_report', function (Blueprint $t) {
            $t->decimal('ppn', 18, 0)->default(0);
            $t->decimal('pph', 18, 0)->default(0);
            $t->string('pph_jenis', 2)->default('23');
            $t->string('bank', 100)->nullable();
            $t->string('no_rekening', 50)->nullable();
            $t->string('nama_rekening', 100)->nullable();
        });
        Schema::table('expense_report_detail', function (Blueprint $t) {
            $t->date('tanggal')->nullable();
            $t->boolean('kena_pph')->default(false);
            $t->decimal('nilai_pph', 18, 0)->default(0);
        });
    }

    /** Data berpajak tidak dihapus. */
    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('expense_report', 'ppn')) {
            return;
        }
        if (DB::table('expense_report')->where('ppn', '>', 0)->orWhere('pph', '>', 0)->exists()) {
            throw new RuntimeException('Sudah ada Expense Report berpajak; kolom tidak dihapus.');
        }
        Schema::table('expense_report', fn (Blueprint $t) => $t->dropColumn(['ppn', 'pph', 'pph_jenis', 'bank', 'no_rekening', 'nama_rekening']));
        Schema::table('expense_report_detail', fn (Blueprint $t) => $t->dropColumn(['tanggal', 'kena_pph', 'nilai_pph']));
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
