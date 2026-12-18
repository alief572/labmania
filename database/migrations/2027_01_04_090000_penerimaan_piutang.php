<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Penerimaan Piutang (tr_penerimaan_piutang, tr_penerimaan_piutang_detail), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul penerimaan_uang Sendigs (jalur invoice baru, calculation_version 4). Modul lanjutan Alokasi jenis 1: uang masuk (split jenis 1) melunasi satu atau lebih Invoice
 * satu customer dengan PPh 23, Biaya Admin, dan Sisa Piutang (cicilan); jurnal draf masuk tr_jurnal. Satu split = satu penerimaan (id_split UNIQUE). Tanpa kolom baru di invoice:
 * saldo = piutang - jumlah pelunasan penerimaan aktif. Tidak dibawa: Kwitansi Deposit, Deposit Dipakai, Lebih Bayar, Deposit Customer, Unlocated, bukti potong, UMKM, jalur legacy.
 * Menu penerimaan_piutang (sub-menu Penerimaan, kelompok 12) dengan aksi lihat, tambah, hapus (Rollback). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        abort_unless(Schema::hasTable('tr_alokasi_split') && Schema::hasTable('invoice') && Schema::hasTable('tr_jurnal') && Schema::hasTable('ms_bank'), 500, 'Alokasi, Invoice, tr_jurnal, dan Master Bank harus sudah dimigrasi.');
        if (! Schema::hasTable('tr_penerimaan_piutang')) {
            Schema::create('tr_penerimaan_piutang', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('no_surat', 30)->unique();
                $t->unsignedBigInteger('id_split')->unique();
                $t->string('id_customer', 50)->nullable();
                $t->string('nm_customer', 200);
                $t->string('pph23_dipotong', 1);
                $t->date('tanggal');
                $t->unsignedInteger('id_bank');
                $t->decimal('nominal_penerimaan_bank', 20, 2);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('tanggal');
                $t->foreign('id_split')->references('id')->on('tr_alokasi_split')->restrictOnDelete();
                $t->foreign('id_bank')->references('id')->on('ms_bank')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('tr_penerimaan_piutang_detail')) {
            Schema::create('tr_penerimaan_piutang_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('id_penerimaan');
                $t->unsignedInteger('id_invoice');
                foreach (['penjualan', 'dpp', 'ppn', 'tagihan', 'pph23', 'saldo_awal', 'penerimaan', 'biaya_admin', 'sisa_piutang'] as $c) {
                    $t->decimal($c, 20, 2)->default(0);
                }
                $t->longText('snapshot');
                $t->index('id_invoice');
                $t->foreign('id_penerimaan')->references('id')->on('tr_penerimaan_piutang')->restrictOnDelete();
                $t->foreign('id_invoice')->references('id')->on('invoice')->restrictOnDelete();
            });
        }
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'penerimaan_piutang', 'judul' => 'Penerimaan Piutang', 'link' => '/penerimaan-piutang', 'parent_id' => $target, 'kelompok' => 12,
                'urutan' => 15, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->value('id');
        foreach (['lihat', 'tambah', 'hapus'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    /** Tabel berisi data tidak dihapus agar riwayat penerimaan dan saldo piutang tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (['tr_penerimaan_piutang_detail', 'tr_penerimaan_piutang'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi data; hapus manual bila memang diperlukan.");
            }
        }
        Schema::dropIfExists('tr_penerimaan_piutang_detail');
        Schema::dropIfExists('tr_penerimaan_piutang');
        $ids = DB::table('ms_menu')->where('kode', 'penerimaan_piutang')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
