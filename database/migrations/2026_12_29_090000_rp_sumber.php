<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Request Payment menerima semua sumber transaksi non operasi (Pengajuan Biaya, Kasbon PR, Expense, Transportasi, Periodik, Refill Petty Cash), USULAN menunggu BA.
 * rp_pengajuan_detail dan rp_reject_log selama ini menunjuk dokumen sumber lewat dua kolom khusus (id_pengajuan_biaya, id_refill). Migration ini menambah pasangan polimorfik
 * (sumber, id_sumber) dan mengisinya dari kolom lama. Kolom lama dan FK-nya dipertahankan dan tetap diisi (RpSources::keys) agar data dan tes lama tetap benar.
 * UNIQUE (sumber, id_sumber, kunci) menegakkan satu batch aktif per dokumen sumber, sama seperti uk_rp_detail_kunci untuk Pengajuan Biaya; tidak ada FK ke sumber baru (integritas lewat kunci baris).
 * Nilai sumber: pengajuan_biaya, kasbon_pr, expense_direct, expense_reimburse, transport, periodik, refill_petty_cash.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            if (! Schema::hasColumn($table, 'sumber')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('sumber', 20)->nullable();
                    $t->unsignedBigInteger('id_sumber')->nullable();
                });
            }
            DB::table($table)->whereNull('sumber')->whereNotNull('id_pengajuan_biaya')->update(['sumber' => 'pengajuan_biaya', 'id_sumber' => DB::raw('id_pengajuan_biaya')]);
            DB::table($table)->whereNull('sumber')->whereNotNull('id_refill')->update(['sumber' => 'refill_petty_cash', 'id_sumber' => DB::raw('id_refill')]);
        }
        Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
            $t->unique(['sumber', 'id_sumber', 'kunci'], 'uk_rp_detail_sumber_kunci');
        });
        Schema::table('rp_reject_log', function (Blueprint $t) {
            $t->index(['sumber', 'id_sumber'], 'ix_rp_reject_sumber');
        });
    }

    /** Menolak bila sudah ada baris dari sumber selain dua sumber lama agar riwayat pembayaran tidak hilang. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            if (Schema::hasColumn($table, 'sumber') && DB::table($table)->whereNotIn('sumber', ['pengajuan_biaya', 'refill_petty_cash'])->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi baris dari sumber baru; hapus manual bila memang diperlukan.");
            }
        }
        Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
            $t->dropUnique('uk_rp_detail_sumber_kunci');
        });
        Schema::table('rp_reject_log', function (Blueprint $t) {
            $t->dropIndex('ix_rp_reject_sumber');
        });
        foreach (['rp_pengajuan_detail', 'rp_reject_log'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['sumber', 'id_sumber']);
            });
        }
    }
};
