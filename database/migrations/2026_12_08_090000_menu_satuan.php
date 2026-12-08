<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Master Unit dan Master Unit Packing (spec unit, modul CI3 unit dan unit_packing).
 * Tidak ada perubahan skema: ms_satuan sudah ada dan kategori unit/packing sudah termasuk enum category.
 * Hanya menu dan aksinya. Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 */
return new class extends Migration
{
    private const MENUS = [
        ['master_data.unit', 'Master Unit', '/master/unit'],
        ['master_data.unit_packing', 'Master Unit Packing', '/master/unit-packing'],
    ];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $master = DB::table('ms_menu')->where('kode', 'm_master_data')->value('id') ?? 0;
        foreach (self::MENUS as [$kode, $judul, $link]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $master, 'kelompok' => 2,
                    'urutan' => (int) DB::table('ms_menu')->where('parent_id', $master)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach (['lihat', 'tambah', 'ubah', 'hapus'] as $aksi) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
    }

    /** Hanya menu yang dihapus; data ms_satuan tidak disentuh karena dipakai modul lain. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $ids = DB::table('ms_menu')->whereIn('kode', array_column(self::MENUS, 0))->pluck('id');
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
