<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Payment dan Record Payment (specs/docs-to-be/fr-nfr-payment.md draf 1, USULAN menunggu BA; asal perilaku: RE Rp_transfer_payment dan Bbk_voucher Sendigs).
 * Satu transfer Request Payment yang disetujui = satu payment: rp_payment (bank pembayar, tanggal, nominal aktual, biaya bank, penanggung, nomor BBK),
 * rp_payment_dokumen (akun beban per dokumen), rp_payment_jurnal (jurnal staging sts=0, belum diposting), rp_payment_file (bukti bayar).
 * rp_transfer.status bertambah nilai dibayar. Jurnal hanya disimpan; pemostingan ke buku besar di luar cakupan.
 */
return new class extends Migration
{
    private const STATUS = "ENUM('menunggu','disetujui','dibatalkan','dibayar') NOT NULL DEFAULT 'menunggu'";

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE rp_transfer MODIFY status '.self::STATUS);
        }
        if (! Schema::hasTable('rp_payment')) {
            Schema::create('rp_payment', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_payment', 20)->unique();
                $t->unsignedInteger('id_rp_transfer')->unique();
                $t->foreign('id_rp_transfer')->references('id')->on('rp_transfer')->restrictOnDelete();
                $t->unsignedInteger('id_bank');
                $t->foreign('id_bank')->references('id')->on('ms_bank')->restrictOnDelete();
                $t->date('tgl_bayar');
                $t->decimal('payment_bank', 20, 2);
                $t->decimal('bank_charge', 20, 2)->default(0);
                $t->enum('actual_bearer', ['company', 'recipient', 'free']);
                $t->decimal('selisih', 20, 2)->default(0);
                $t->boolean('ada_perbedaan')->default(false);
                $t->text('keterangan')->nullable();
                $t->string('bbk_no', 40)->unique();
                $t->char('bbk_periode', 7);
                $t->unsignedSmallInteger('bbk_urut');
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->unique(['bbk_periode', 'bbk_urut'], 'uk_rp_payment_bbk');
                $t->index('tgl_bayar');
            });
        }
        if (! Schema::hasTable('rp_payment_dokumen')) {
            Schema::create('rp_payment_dokumen', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_payment');
                $t->foreign('id_payment')->references('id')->on('rp_payment')->restrictOnDelete();
                $t->unsignedInteger('id_rp_pengajuan_detail')->unique();
                $t->foreign('id_rp_pengajuan_detail')->references('id')->on('rp_pengajuan_detail')->restrictOnDelete();
                $t->string('coa_beban', 20);
            });
        }
        if (! Schema::hasTable('rp_payment_jurnal')) {
            Schema::create('rp_payment_jurnal', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_payment');
                $t->foreign('id_payment')->references('id')->on('rp_payment')->restrictOnDelete();
                $t->unsignedSmallInteger('urutan');
                $t->string('coa', 20);
                $t->string('nm_coa', 150);
                $t->string('keterangan', 255);
                $t->decimal('debit', 20, 2)->default(0);
                $t->decimal('kredit', 20, 2)->default(0);
                $t->unsignedTinyInteger('sts')->default(0);
                $t->unique(['id_payment', 'urutan'], 'uk_rp_payment_jurnal');
            });
        }
        if (! Schema::hasTable('rp_payment_file')) {
            Schema::create('rp_payment_file', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_payment');
                $t->foreign('id_payment')->references('id')->on('rp_payment')->restrictOnDelete();
                $t->string('nama_file', 255);
                $t->string('file_path', 255);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
            });
        }
    }

    /** Tabel dengan data tidak dihapus agar riwayat pembayaran tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('rp_payment') && DB::table('rp_payment')->exists()) {
            throw new RuntimeException('Tabel rp_payment sudah berisi data; hapus manual bila memang diperlukan.');
        }
        Schema::dropIfExists('rp_payment_file');
        Schema::dropIfExists('rp_payment_jurnal');
        Schema::dropIfExists('rp_payment_dokumen');
        Schema::dropIfExists('rp_payment');
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && ! DB::table('rp_transfer')->where('status', 'dibayar')->exists()) {
            DB::statement("ALTER TABLE rp_transfer MODIFY status ENUM('menunggu','disetujui','dibatalkan') NOT NULL DEFAULT 'menunggu'");
        }
    }
};
