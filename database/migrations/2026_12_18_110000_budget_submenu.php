<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 10-12-2026: Budget Stock pindah dari sub-menu Purchase Request ke sub-menu baru Budget (kelompok 5 di Non Operation,
 * label di config/navigation-groups.php). Hanya kelompok dan urutan yang berubah; id, judul, link, dan hak menu tetap.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::table('ms_menu')->where('kode', 'budget_stock')->update(['kelompok' => 5, 'urutan' => 10]);
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::table('ms_menu')->where('kode', 'budget_stock')->update(['kelompok' => 2, 'urutan' => 20]);
    }
};
