<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Menu Report › Profit Loss Penjualan (PL-FR-01): modul baru setelah Approval, hak View saja. Tanpa tabel baru.
 * Hak menu TIDAK diberikan otomatis; diatur lewat Role & Permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::transaction(function () {
            $modul = DB::table('ms_menu')->where('kode', 'm_report')->value('id')
                ?: DB::table('ms_menu')->insertGetId(['kode' => 'm_report', 'judul' => 'Report', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 90, 'aktif' => 1, 'sistem' => 0]);
            if (! DB::table('ms_menu')->where('kode', 'report_profit_loss')->exists()) {
                DB::table('ms_menu')->insert(['kode' => 'report_profit_loss', 'judul' => 'Profit Loss Penjualan', 'link' => '/report/profit-loss', 'parent_id' => $modul, 'kelompok' => 1, 'urutan' => 10, 'aktif' => 1, 'sistem' => 0]);
            }
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => (int) DB::table('ms_menu')->where('kode', 'report_profit_loss')->value('id'), 'aksi' => 'lihat']);
        });
    }

    public function down(): void
    {
        $ids = DB::table('ms_menu')->whereIn('kode', ['report_profit_loss', 'm_report'])->pluck('id');
        foreach (['ms_group_akses', 'ms_user_akses', 'ms_menu_aksi'] as $table) {
            DB::table($table)->whereIn('id_menu', $ids)->delete();
        }
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
