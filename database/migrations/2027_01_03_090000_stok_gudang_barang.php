<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Stock / Stok Gudang Barang (laporan baca-saja), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul stok_gudang_barang Sendigs. Menampilkan stok barang per gudang stok, riwayat kartu stok, filter kategori dan tanggal lampau, serta unduh Excel.
 * Tidak ada tabel atau kolom baru: membaca accessories, warehouse_stock, dan warehouse_history yang ditulis modul Incoming, Outgoing, dan Adjustment.
 * Migrasi ini hanya mendaftarkan menu stok_gudang_barang (sub-menu Warehouse Stock, kelompok 13) dengan aksi lihat. Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'stok_gudang_barang', 'judul' => 'Stock', 'link' => '/stok-gudang-barang', 'parent_id' => $target, 'kelompok' => 13,
                'urutan' => 40, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->value('id');
        DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => 'lihat']);
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $ids = DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
