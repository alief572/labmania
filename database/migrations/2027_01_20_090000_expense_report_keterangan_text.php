<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Keterangan per item Expense Report program menjadi TEXT supaya muat 300 karakter seperti laporan Non Operation (ESP-FR-26, [ESP-17]).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->guard();
        if (Schema::hasColumn('expense_report_detail', 'keterangan')) {
            Schema::table('expense_report_detail', fn (Blueprint $t) => $t->text('keterangan')->nullable()->change());
        }
    }

    /** Kembali ke 255 karakter hanya bila tidak ada isi yang akan terpotong. */
    public function down(): void
    {
        $this->guard();
        if (! Schema::hasColumn('expense_report_detail', 'keterangan')) {
            return;
        }
        if (DB::table('expense_report_detail')->whereRaw('length(keterangan) > 255')->exists()) {
            throw new RuntimeException('Ada keterangan lebih dari 255 karakter; kolom tidak dipersempit.');
        }
        Schema::table('expense_report_detail', fn (Blueprint $t) => $t->string('keterangan', 255)->nullable()->change());
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
