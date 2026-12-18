<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 10-12-2026: header Procurement dilebur ke menu utama Non Operation sebagai sub-menu Purchase Request (kelompok 2, label di
 * config/navigation-groups.php). Menu pr_departemen (judul PR Departemen) pindah induk; id, urutan, dan hak menunya tidak berubah. Header m_procurement
 * dihapus bila sudah tidak punya anak. Prasyarat: header m_non_operation (migrasi 2026_12_17_090000).
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        $menu = DB::table('ms_menu')->where('kode', 'pr_departemen')->first();
        if (! $target || ! $menu) {
            return;
        }
        $old = (int) $menu->parent_id;
        DB::table('ms_menu')->where('id', $menu->id)->update(['parent_id' => $target, 'kelompok' => 2, 'urutan' => 10]);
        $header = DB::table('ms_menu')->where('kode', 'm_procurement')->where('id', $old)->first();
        if ($header && ! DB::table('ms_menu')->where('parent_id', $header->id)->exists()) {
            DB::table('ms_group_akses')->where('id_menu', $header->id)->delete();
            DB::table('ms_user_akses')->where('id_menu', $header->id)->delete();
            DB::table('ms_menu_aksi')->where('id_menu', $header->id)->delete();
            DB::table('ms_menu')->where('id', $header->id)->delete();
        }
    }

    /** Header Procurement dibuat ulang (tanpa hak, karena header tidak punya aksi) dan PR Departemen dikembalikan ke dalamnya. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $menu = DB::table('ms_menu')->where('kode', 'pr_departemen')->first();
        if (! $menu) {
            return;
        }
        $header = DB::table('ms_menu')->where('kode', 'm_procurement')->value('id');
        if (! $header) {
            $header = DB::table('ms_menu')->insertGetId(['kode' => 'm_procurement', 'judul' => 'Procurement', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1,
                'urutan' => (int) DB::table('ms_menu')->where('kode', 'm_non_operation')->value('urutan') - 3, 'aktif' => 1, 'sistem' => 0]);
        }
        DB::table('ms_menu')->where('id', $menu->id)->update(['parent_id' => $header, 'kelompok' => 1]);
    }
};
