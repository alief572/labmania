<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Metode Pembelian (pilih cara pembelian untuk PR yang sudah disetujui), USULAN menunggu BA; belum ada di ERD to-be.
 * Asal perilaku: RE modul metode_pembelian Sendigs (save_rfq menulis kolom metode_pembelian di header PR; kode '1' PO, '2' Kasbon, '3' Cash/Direct Payment dipertahankan
 * agar PO, Kasbon, dan dokumen Direct Payment nanti cocok). Labmania hanya mencatat metode; dokumen turunan dikerjakan modul lain.
 * Beda dari Sendigs: pelaku dan waktu pemilihan tersimpan (metode_by, metode_date), pr_stok_header mendapat kolom metode_pembelian yang belum ada, tipe kolom yang sudah ada
 * (pr_departemen tinyint, pr_asset_header string) tidak diubah dan dibaca lewat PrMetode::code().
 * Menu: metode_pembelian (sub-menu baru Purchase Order, kelompok 6). Hak menu TIDAK diberikan otomatis.
 */
return new class extends Migration
{
    private const TABLES = ['pr_departemen', 'pr_stok_header', 'pr_asset_header'];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'metode_pembelian')) {
                    $t->string('metode_pembelian', 5)->nullable();
                }
                if (! Schema::hasColumn($table, 'metode_by')) {
                    $t->integer('metode_by')->nullable();
                }
                if (! Schema::hasColumn($table, 'metode_date')) {
                    $t->dateTime('metode_date')->nullable();
                }
            });
        }
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id') ?? 0;
        if (! DB::table('ms_menu')->where('kode', 'metode_pembelian')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'metode_pembelian', 'judul' => 'Metode Pembelian', 'link' => '/metode-pembelian', 'parent_id' => $target, 'kelompok' => 6,
                'urutan' => 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', 'metode_pembelian')->value('id');
        foreach (['lihat', 'tambah'] as $aksi) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    /** Ditolak bila sudah ada PR bermetode, supaya pilihan yang sudah dibuat tidak hilang tanpa disengaja. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'metode_by') && DB::table($table)->whereNotNull('metode_by')->exists()) {
                throw new RuntimeException("Tabel {$table} sudah berisi PR bermetode; hapus manual bila memang diperlukan.");
            }
        }
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $drop = array_values(array_filter(['metode_by', 'metode_date'], fn ($c) => Schema::hasColumn($table, $c)));
                // metode_pembelian di pr_departemen dan pr_asset_header sudah ada sebelum migrasi ini; hanya pr_stok_header yang menambahnya.
                if ($table === 'pr_stok_header' && Schema::hasColumn($table, 'metode_pembelian')) {
                    $drop[] = 'metode_pembelian';
                }
                if ($drop) {
                    $t->dropColumn($drop);
                }
            });
        }
        $ids = DB::table('ms_menu')->where('kode', 'metode_pembelian')->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
