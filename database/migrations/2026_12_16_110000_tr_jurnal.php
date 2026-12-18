<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * tr_jurnal: tabel jurnal bersama untuk semua jenis transaksi (USULAN menunggu BA; asal: tr_jurnal Sendigs). Satu baris = satu baris jurnal;
 * transaksi sumber dikenali dari no_transaksi + jenis_transaksi (Payment: no_payment + 'payment'). sts 0 = staging, 1 = sudah diposting
 * (no_jurnal, tgl_posting, posted_by diisi oleh pemostingan, di luar cakupan sekarang). Kolom company dan divisi Sendigs tidak dibawa (satu entitas).
 * Menggantikan rp_payment_jurnal: bila tabel itu ada, isinya disalin ke tr_jurnal lalu tabelnya dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! Schema::hasTable('tr_jurnal')) {
            Schema::create('tr_jurnal', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('no_jurnal', 50)->nullable();
                $t->date('tgl_jurnal')->nullable();
                $t->string('coa', 20)->nullable();
                $t->string('nm_coa', 150)->nullable();
                $t->decimal('debit', 20, 2)->default(0);
                $t->decimal('kredit', 20, 2)->default(0);
                $t->text('keterangan')->nullable();
                $t->enum('sts', ['0', '1'])->default('0');
                $t->dateTime('tgl_posting')->nullable();
                $t->string('posted_by', 50)->nullable();
                $t->string('no_transaksi', 50)->nullable();
                $t->string('jenis_transaksi', 50)->nullable();
                $t->string('created_by', 50)->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['no_transaksi', 'jenis_transaksi', 'coa'], 'idx_tr_jurnal_transaksi_coa');
                $t->index(['jenis_transaksi', 'tgl_jurnal'], 'idx_tr_jurnal_jenis_tgl');
            });
        }
        if (Schema::hasTable('rp_payment_jurnal')) {
            DB::table('rp_payment_jurnal as j')->join('rp_payment as p', 'p.id', '=', 'j.id_payment')->orderBy('j.id_payment')->orderBy('j.urutan')
                ->get(['p.no_payment', 'p.tgl_bayar', 'p.created_by', 'p.created_date', 'j.coa', 'j.nm_coa', 'j.keterangan', 'j.debit', 'j.kredit', 'j.sts'])
                ->each(fn ($r) => DB::table('tr_jurnal')->insert(['tgl_jurnal' => $r->tgl_bayar, 'coa' => $r->coa, 'nm_coa' => $r->nm_coa, 'keterangan' => $r->keterangan, 'debit' => $r->debit,
                    'kredit' => $r->kredit, 'sts' => (string) $r->sts, 'no_transaksi' => $r->no_payment, 'jenis_transaksi' => 'payment', 'created_by' => $r->created_by === null ? null : (string) $r->created_by, 'created_date' => $r->created_date]));
            Schema::drop('rp_payment_jurnal');
        }
    }

    /** Tabel dengan data tidak dihapus agar jurnal tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('tr_jurnal') && DB::table('tr_jurnal')->exists()) {
            throw new RuntimeException('Tabel tr_jurnal sudah berisi data; hapus manual bila memang diperlukan.');
        }
        Schema::dropIfExists('tr_jurnal');
    }
};
