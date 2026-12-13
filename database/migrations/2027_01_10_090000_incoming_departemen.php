<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Incoming Departemen: tanda terima barang/jasa non-stok dari PO Departemen dan Kasbon PR Departemen, USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul incoming_departemen Sendigs. Tabel sendiri karena warehouse_adjustment mewajibkan gudang dan barang stok. Tanpa jurnal dan stok.
 * Menu incoming_departemen (lihat, tambah) di Purchase Order (PO); hak TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasTable('tr_incoming_departemen')) {
            Schema::create('tr_incoming_departemen', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('kode_trans', 12)->unique();
                $t->date('tanggal');
                $t->string('sumber', 6);
                $t->unsignedInteger('id_dokumen');
                $t->string('no_dokumen', 30);
                $t->string('no_pr', 100)->nullable();
                $t->string('supplier_nama', 150)->nullable();
                $t->string('departemen', 150)->nullable();
                $t->string('pic', 100);
                $t->string('note', 1000)->nullable();
                $t->string('file_path', 255)->nullable();
                $t->string('file_nama', 150)->nullable();
                $t->decimal('jumlah', 20, 2)->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index(['sumber', 'id_dokumen']);
                $t->index('tanggal');
            });
        }
        if (! Schema::hasTable('tr_incoming_departemen_detail')) {
            Schema::create('tr_incoming_departemen_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_incoming');
                $t->unsignedInteger('id_sumber_detail');
                $t->string('nama', 255);
                $t->string('spec', 500)->nullable();
                $t->string('unit', 100)->nullable();
                $t->decimal('qty_order', 16, 2);
                $t->decimal('qty_oke', 16, 2);
                $t->string('keterangan', 255)->nullable();
                $t->foreign('id_incoming')->references('id')->on('tr_incoming_departemen')->restrictOnDelete();
                $t->index('id_sumber_detail');
            });
        }

        if (! DB::table('ms_menu')->where('kode', 'incoming_departemen')->exists()) {
            $parent = DB::table('ms_menu')->where('kode', 'm_non_op_purchase_order')->value('id') ?? DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
            DB::table('ms_menu')->insert(['kode' => 'incoming_departemen', 'judul' => 'Incoming Departemen', 'link' => '/incoming-departemen', 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => 50, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'incoming_departemen')->value('id');
        foreach (['lihat', 'tambah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania', 500, 'Rollback ditolak pada db_labmania.');
        if (Schema::hasTable('tr_incoming_departemen') && DB::table('tr_incoming_departemen')->exists()) {
            throw new RuntimeException('Tabel tr_incoming_departemen sudah berisi data; hapus manual bila memang diperlukan.');
        }
        $id = DB::table('ms_menu')->where('kode', 'incoming_departemen')->value('id');
        foreach (['ms_user_akses', 'ms_group_akses', 'ms_menu_aksi'] as $t) {
            DB::table($t)->where('id_menu', $id)->delete();
        }
        DB::table('ms_menu')->where('id', $id)->delete();
        Schema::dropIfExists('tr_incoming_departemen_detail');
        Schema::dropIfExists('tr_incoming_departemen');
    }
};
