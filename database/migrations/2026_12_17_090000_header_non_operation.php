<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Menu utama Non Operation (permintaan pengguna 10-12-2026): header Pembayaran (m_pembayaran) berganti menjadi header Non Operation (m_non_operation).
 * Isinya (Request Payment sampai Record Payment) tetap, kini tampil di sub-menu Pembayaran (label kelompok 1 di config/navigation-groups.php).
 * Hanya baris header yang diubah (kode dan judul); id, anak, dan hak menu tidak berubah. Sub-menu berikutnya ditambahkan dengan kelompok baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (DB::table('ms_menu')->where('kode', 'm_pembayaran')->exists() && ! DB::table('ms_menu')->where('kode', 'm_non_operation')->exists()) {
            DB::table('ms_menu')->where('kode', 'm_pembayaran')->update(['kode' => 'm_non_operation', 'judul' => 'Non Operation']);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        if (DB::table('ms_menu')->where('kode', 'm_non_operation')->exists() && ! DB::table('ms_menu')->where('kode', 'm_pembayaran')->exists()) {
            DB::table('ms_menu')->where('kode', 'm_non_operation')->update(['kode' => 'm_pembayaran', 'judul' => 'Pembayaran']);
        }
    }
};
