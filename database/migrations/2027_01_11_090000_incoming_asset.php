<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Incoming Asset: tanda terima barang aset dari PO Asset, USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul incoming_asset/asset Sendigs. Hanya tanda terima: tanpa daftar aset, penyusutan, jurnal, atau stok.
 * Menu incoming_asset (lihat, tambah) di Purchase Order (PO); hak TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');

        if (! Schema::hasTable('tr_incoming_asset')) {
            Schema::create('tr_incoming_asset', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->string('kode_trans', 12)->unique();
                $t->date('tanggal');
                $t->unsignedInteger('id_po')->index();
                $t->string('no_po', 30);
                $t->string('supplier_nama', 150);
                $t->unsignedInteger('id_dept');
                $t->string('departemen', 150);
                $t->string('cost_center', 100)->nullable();
                $t->string('pic', 100);
                $t->string('note', 1000)->nullable();
                $t->string('file_path', 255)->nullable();
                $t->string('file_nama', 150)->nullable();
                $t->unsignedInteger('jumlah')->default(0);
                $t->integer('created_by')->nullable();
                $t->dateTime('created_date')->nullable();
                $t->index('tanggal');
            });
        }
        if (! Schema::hasTable('tr_incoming_asset_detail')) {
            Schema::create('tr_incoming_asset_detail', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->unsignedInteger('id_incoming');
                $t->unsignedInteger('id_po_detail');
                $t->string('nama', 255);
                $t->unsignedInteger('qty_order');
                $t->unsignedInteger('qty_oke');
                // N = tidak diterima: dicatat, tetapi qty tidak mengurangi sisa PO.
                $t->string('diterima', 1)->default('Y');
                $t->string('catatan', 255)->nullable();
                $t->string('pemeriksa', 100)->nullable();
                $t->foreign('id_incoming')->references('id')->on('tr_incoming_asset')->restrictOnDelete();
                $t->index(['id_po_detail', 'diterima']);
            });
        }

        if (! DB::table('ms_menu')->where('kode', 'incoming_asset')->exists()) {
            $parent = DB::table('ms_menu')->where('kode', 'm_non_op_purchase_order')->value('id') ?? DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
            DB::table('ms_menu')->insert(['kode' => 'incoming_asset', 'judul' => 'Incoming Asset', 'link' => '/incoming-asset', 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => 60, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'incoming_asset')->value('id');
        foreach (['lihat', 'tambah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania', 500, 'Rollback ditolak pada db_labmania.');
        if (Schema::hasTable('tr_incoming_asset') && DB::table('tr_incoming_asset')->exists()) {
            throw new RuntimeException('Tabel tr_incoming_asset sudah berisi data; hapus manual bila memang diperlukan.');
        }
        $id = DB::table('ms_menu')->where('kode', 'incoming_asset')->value('id');
        foreach (['ms_user_akses', 'ms_group_akses', 'ms_menu_aksi'] as $t) {
            DB::table($t)->where('id_menu', $id)->delete();
        }
        DB::table('ms_menu')->where('id', $id)->delete();
        Schema::dropIfExists('tr_incoming_asset_detail');
        Schema::dropIfExists('tr_incoming_asset');
    }
};
