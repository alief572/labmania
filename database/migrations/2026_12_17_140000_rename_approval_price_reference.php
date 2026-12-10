<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 10-12-2026: menu "Approval Harga Barang Stok" di sidebar berganti nama menjadi "Approval Price Reference".
 * Hanya kolom judul ms_menu yang berubah; kode, URL, hak menu, dan urutan tetap.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('Approval Price Reference');
    }

    public function down(): void
    {
        $this->rename('Approval Harga Barang Stok');
    }

    private function rename(string $name): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::table('ms_menu')->where('kode', 'approval_price_barang_stok')->update(['judul' => $name]);
    }
};
