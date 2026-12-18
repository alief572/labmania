<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Menu Monitoring Budget (MB-FR-01): sub menu di modul Pengajuan Biaya setelah Expense Report, hak View (termasuk Export).
 * Tanpa tabel baru. Hak menu TIDAK diberikan otomatis; diatur lewat Role & Permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (! in_array(DB::connection()->getDatabaseName(), ['labmania_laravel', 'labmania_laravel_test', 'db_labmania', ':memory:'], true)) {
            throw new RuntimeException('Migration Monitoring Budget hanya untuk salinan Laravel atau database test terisolasi.');
        }
        if (! DB::table('ms_menu')->where('kode', 'monitoring_budget')->exists()) {
            DB::table('ms_menu')->insert(['kode' => 'monitoring_budget', 'judul' => 'Monitoring Budget', 'link' => '/pengajuan-biaya/monitoring', 'parent_id' => DB::table('ms_menu')->where('kode', 'm_pengajuan_biaya')->value('id') ?? 0,
                'kelompok' => 1, 'urutan' => 55, 'aktif' => 1, 'sistem' => 0]);
        }
        DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => (int) DB::table('ms_menu')->where('kode', 'monitoring_budget')->value('id'), 'aksi' => 'lihat']);
    }

    public function down(): void
    {
        $id = DB::table('ms_menu')->where('kode', 'monitoring_budget')->value('id');
        if ($id) {
            DB::table('ms_menu_aksi')->where('id_menu', $id)->delete();
            DB::table('ms_menu')->where('id', $id)->delete();
        }
    }
};
