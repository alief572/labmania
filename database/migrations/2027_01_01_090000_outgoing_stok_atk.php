<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Outgoing ATK Household (warehouse_adjustment category 'outgoing stok', tr_cost_book, price_book_produksi), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul outgoing_stok_atk Sendigs. Berjalan di atas migrasi Incoming Stok (2026_12_31_090000): tabel yang sama dipakai bersama, sehingga kolom khusus Incoming
 * (sumber, dokumen, gudang tujuan, id sumber detail) dilonggarkan, kolom Outgoing ditambah (id_dept, id_gudang_dari), tr_cost_book diperluas agar menampung baris "In" ke gudang kosong
 * seperti Sendigs, dan price_book_produksi dibuat. Menu: outgoing_stok_atk (sub-menu Warehouse Stock, kelompok 13). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        abort_unless(Schema::hasTable('warehouse_adjustment') && Schema::hasTable('tr_cost_book'), 500, 'Jalankan migrasi 2026_12_31_090000_incoming_stok lebih dulu.');
        if (! Schema::hasColumn('warehouse_adjustment', 'id_dept')) {
            Schema::table('warehouse_adjustment', function (Blueprint $t) {
                $t->string('sumber', 10)->nullable()->change();
                $t->unsignedBigInteger('id_dokumen')->nullable()->change();
                $t->string('no_dokumen', 30)->nullable()->change();
                $t->unsignedInteger('id_gudang_ke')->nullable()->change();
                $t->unsignedInteger('id_dept')->nullable()->after('id_gudang_ke');
                $t->unsignedInteger('id_gudang_dari')->nullable()->after('id_dept');
                $t->foreign('id_dept')->references('id')->on('ms_departemen')->restrictOnDelete();
            });
        }
        if (Schema::hasColumn('warehouse_adjustment_detail', 'id_sumber_detail')) {
            Schema::table('warehouse_adjustment_detail', function (Blueprint $t) {
                $t->unsignedBigInteger('id_sumber_detail')->nullable()->change();
            });
        }
        if (! Schema::hasColumn('tr_cost_book', 'id_gudang_dari')) {
            Schema::table('tr_cost_book', function (Blueprint $t) {
                $t->unsignedInteger('id_gudang')->nullable()->change();
                $t->unsignedInteger('id_gudang_dari')->nullable();
                $t->unsignedInteger('id_gudang_ke')->nullable();
                $t->string('nm_gudang_dari', 100)->nullable();
                $t->string('nm_gudang_ke', 100)->nullable();
            });
        }
        if (! Schema::hasTable('price_book_produksi')) {
            Schema::create('price_book_produksi', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedInteger('id_material');
                $t->decimal('pusat', 20, 4)->default(0);
                $t->decimal('subgudang', 20, 4)->default(0);
                $t->decimal('produksi', 20, 4)->default(0);
                $t->decimal('price_book', 20, 4)->default(0);
                $t->string('status', 1)->default('Y');
                $t->string('kode_trans', 12);
                $t->integer('updated_by')->nullable();
                $t->dateTime('updated_date')->nullable();
                $t->index('id_material');
                $t->index('kode_trans');
                $t->foreign('id_material')->references('id')->on('accessories')->restrictOnDelete();
            });
        }
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', 'outgoing_stok_atk')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'outgoing_stok_atk', 'judul' => 'Outgoing', 'link' => '/outgoing-stok-atk', 'parent_id' => $target, 'kelompok' => 13,
                'urutan' => 20, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'outgoing_stok_atk')->value('id');
        foreach (['lihat', 'tambah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    /** Kolom yang dilonggarkan dibiarkan agar Incoming tetap utuh; tabel/baris Outgoing tidak dihapus bila sudah berisi data. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('price_book_produksi') && DB::table('price_book_produksi')->exists()) {
            throw new RuntimeException('Tabel price_book_produksi sudah berisi data; hapus manual bila memang diperlukan.');
        }
        if (Schema::hasTable('warehouse_adjustment') && DB::table('warehouse_adjustment')->where('category', 'outgoing stok')->exists()) {
            throw new RuntimeException('Sudah ada transaksi outgoing stok; hapus manual bila memang diperlukan.');
        }
        Schema::dropIfExists('price_book_produksi');
        $ids = DB::table('ms_menu')->where('kode', 'outgoing_stok_atk')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
