<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Adjustment Stock (warehouse_adjustment category 'adjustment stock'), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul adjustment_stock Sendigs. Koreksi stok satu barang di satu gudang (PLUS menambah, MINUS mengurangi) dengan No BA; tanpa cost book, jurnal, dan approval.
 * Berjalan di atas migrasi Incoming Stok dan Outgoing (tabel yang sama): hanya menambah warehouse_adjustment.adjustment_type dan warehouse_adjustment_detail.no_ba, lalu mendaftarkan menu
 * adjustment_stock (sub-menu Warehouse Stock, kelompok 13). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        abort_unless(Schema::hasTable('warehouse_adjustment') && Schema::hasColumn('warehouse_adjustment', 'id_dept'), 500, 'Jalankan migrasi Incoming Stok dan Outgoing lebih dulu.');
        if (! Schema::hasColumn('warehouse_adjustment', 'adjustment_type')) {
            Schema::table('warehouse_adjustment', function (Blueprint $t) {
                $t->string('adjustment_type', 10)->nullable()->after('category');
                $t->index(['category', 'adjustment_type']);
            });
        }
        if (! Schema::hasColumn('warehouse_adjustment_detail', 'no_ba')) {
            Schema::table('warehouse_adjustment_detail', function (Blueprint $t) {
                $t->string('no_ba', 100)->nullable();
            });
        }
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', 'adjustment_stock')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'adjustment_stock', 'judul' => 'Adjustment Stock', 'link' => '/adjustment-stock', 'parent_id' => $target, 'kelompok' => 13,
                'urutan' => 30, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'adjustment_stock')->value('id');
        foreach (['lihat', 'tambah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    /** Kolom tambahan dibiarkan agar riwayat tidak hilang; menu dihapus, dan ditolak bila sudah ada transaksi adjustment. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (Schema::hasTable('warehouse_adjustment') && DB::table('warehouse_adjustment')->where('category', 'adjustment stock')->exists()) {
            throw new RuntimeException('Sudah ada transaksi adjustment stock; hapus manual bila memang diperlukan.');
        }
        $ids = DB::table('ms_menu')->where('kode', 'adjustment_stock')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
