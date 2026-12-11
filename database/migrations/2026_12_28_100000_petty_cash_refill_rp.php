<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sumber baru Request Payment dan Payment: dokumen refill Petty Cash (petty_cash_refill, dibuat saat Approval Pelaporan Petty Cash).
 * rp_pengajuan_detail dan rp_reject_log selama ini hanya menunjuk pengajuan_biaya (id_pengajuan_biaya NOT NULL). Migration ini membuat id_pengajuan_biaya boleh kosong dan menambah id_refill
 * (FK ke petty_cash_refill); tepat satu dari keduanya terisi. UNIQUE (id_refill, kunci) menegakkan satu batch aktif per refill, sama seperti uk_rp_detail_kunci untuk pengajuan biaya.
 * Tidak mengubah baris yang ada. Hanya dijalankan setelah migration expense_petty_cash (tabel petty_cash_refill) dan request_payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            if (Schema::hasColumn($table, 'id_refill')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropForeign([$table === 'rp_reject_log' ? 'id_pengajuan_biaya' : 'id_pengajuan_biaya']);
            });
            Schema::table($table, function (Blueprint $t) {
                $t->integer('id_pengajuan_biaya')->nullable()->change();
            });
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->foreign('id_pengajuan_biaya')->references('id')->on('pengajuan_biaya')->restrictOnDelete();
                $t->unsignedBigInteger('id_refill')->nullable();
                $t->foreign('id_refill', 'fk_'.$table.'_refill')->references('id')->on('petty_cash_refill')->restrictOnDelete();
            });
        }
        Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
            $t->unique(['id_refill', 'kunci'], 'uk_rp_detail_refill_kunci');
        });
    }

    /** Menolak bila sudah ada baris refill agar riwayat pembayaran tidak hilang. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            if (Schema::hasColumn($table, 'id_refill') && DB::table($table)->whereNotNull('id_refill')->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi baris refill; hapus manual bila memang diperlukan.");
            }
        }
        Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
            $t->dropUnique('uk_rp_detail_refill_kunci');
        });
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropForeign('fk_'.$table.'_refill');
                $t->dropColumn('id_refill');
            });
        }
    }
};
