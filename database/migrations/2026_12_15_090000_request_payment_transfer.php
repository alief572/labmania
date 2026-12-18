<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Request Payment mode transfer (specs/docs-to-be/fr-nfr-request-payment.md draf 2, RP-FR-16 – RP-FR-20, USULAN menunggu BA; asal perilaku: RE `Rp_transfer` Sendigs).
 * Tabel baru rp_transfer (transfer ke satu rekening tujuan: 1 pengajuan atau gabungan) dan kolom rp_pengajuan_detail.id_rp_transfer.
 * Kolom nullable di database (baris lama tanpa transfer tetap valid); semua pengajuan baru wajib punya transfer (divalidasi di RequestPayments).
 * Total dibayarkan, jumlah ke penerima, dan total keluar bank tidak disimpan: dihitung dari detail dan kolom admin.
 * Status dibayar dipakai modul Payment (fr-nfr-payment.md); di db_labmania nilainya ditambahkan oleh migrasi 2026_12_16_090000_payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('rp_transfer')) {
            Schema::create('rp_transfer', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_rp_pengajuan');
                $t->foreign('id_rp_pengajuan')->references('id')->on('rp_pengajuan')->restrictOnDelete();
                $t->unsignedSmallInteger('urutan');
                $t->string('bank', 100);
                $t->string('no_rek', 80);
                $t->string('nama', 160);
                $t->decimal('admin', 20, 2)->default(0);
                $t->enum('bearer', ['company', 'recipient'])->default('recipient');
                $t->enum('status', ['menunggu', 'disetujui', 'dibatalkan', 'dibayar'])->default('menunggu');
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->unique(['id_rp_pengajuan', 'urutan'], 'uk_rp_transfer_urutan');
            });
        }
        if (! Schema::hasColumn('rp_pengajuan_detail', 'id_rp_transfer')) {
            Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
                $t->unsignedInteger('id_rp_transfer')->nullable()->after('id_pengajuan_biaya');
                $t->foreign('id_rp_transfer')->references('id')->on('rp_transfer')->restrictOnDelete();
            });
        }
    }

    /** Hanya struktur yang dihapus; tabel dengan data tidak dihapus agar riwayat pembayaran tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('rp_transfer') && DB::table('rp_transfer')->exists()) {
            throw new RuntimeException('Tabel rp_transfer sudah berisi data; hapus manual bila memang diperlukan.');
        }
        if (Schema::hasColumn('rp_pengajuan_detail', 'id_rp_transfer')) {
            Schema::table('rp_pengajuan_detail', function (Blueprint $t) {
                $t->dropForeign(['id_rp_transfer']);
                $t->dropColumn('id_rp_transfer');
            });
        }
        Schema::dropIfExists('rp_transfer');
    }
};
