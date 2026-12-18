<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 10-12-2026: tiga menu approval non operasional pindah dari header Approval ke menu utama Non Operation, sub-menu Approval Non Operation
 * (kelompok 3, label di config/navigation-groups.php): Approval PR Dept Finance, Approval PR Dept Management, Approval Harga Barang Stok.
 * Hanya induk, kelompok, dan urutan yang berubah; id, judul, dan hak menu tetap. Prasyarat: header m_non_operation (migrasi 2026_12_17_090000).
 */
return new class extends Migration
{
    private const MENUS = ['approval_pr_dept_finance' => 10, 'approval_pr_dept_management' => 20, 'approval_price_barang_stok' => 30];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        if (! $target) {
            return;
        }
        foreach (self::MENUS as $kode => $urutan) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $target, 'kelompok' => 3, 'urutan' => $urutan]);
        }
    }

    /** Mengembalikan ke header Approval (kelompok 1, urutan setelah menu approval lain). */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $approval = DB::table('ms_menu')->where('kode', 'm_approval')->value('id');
        if (! $approval) {
            return;
        }
        $order = (int) DB::table('ms_menu')->where('parent_id', $approval)->max('urutan');
        foreach (array_keys(self::MENUS) as $kode) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $approval, 'kelompok' => 1, 'urutan' => $order += 10]);
        }
    }
};
