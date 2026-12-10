<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 10-12-2026: header Master Data Non Op dilebur ke menu utama Non Operation sebagai sub-menu Master Data Non Op (kelompok 4, label di
 * config/navigation-groups.php). Ketujuh menunya pindah induk dengan urutan tetap; id, judul, dan hak menu tidak berubah. Header m_master_data_non_op dihapus
 * bila sudah tidak punya anak. Prasyarat: header m_non_operation (migrasi 2026_12_17_090000).
 */
return new class extends Migration
{
    private const MENUS = ['master_data.unit' => 10, 'master_data.unit_packing' => 20, 'master_data.stock_category' => 30, 'master_data.stock_master' => 40,
        'master_data.coa_expense' => 50, 'master_data.price_sup' => 60, 'master_data.bank' => 70];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        if (! $target) {
            return;
        }
        $old = DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->value('id');
        foreach (self::MENUS as $kode => $urutan) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $target, 'kelompok' => 4, 'urutan' => $urutan]);
        }
        if ($old && ! DB::table('ms_menu')->where('parent_id', $old)->exists()) {
            DB::table('ms_group_akses')->where('id_menu', $old)->delete();
            DB::table('ms_user_akses')->where('id_menu', $old)->delete();
            DB::table('ms_menu_aksi')->where('id_menu', $old)->delete();
            DB::table('ms_menu')->where('id', $old)->delete();
        }
    }

    /** Header Master Data Non Op dibuat ulang (tanpa hak, header tidak punya aksi) dan ketujuh menu dikembalikan ke dalamnya. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $header = DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->value('id');
        if (! $header) {
            $header = DB::table('ms_menu')->insertGetId(['kode' => 'm_master_data_non_op', 'judul' => 'Master Data Non Op', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 25, 'aktif' => 1, 'sistem' => 0]);
        }
        foreach (array_keys(self::MENUS) as $kode) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $header, 'kelompok' => 1]);
        }
    }
};
