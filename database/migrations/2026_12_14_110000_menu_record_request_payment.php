<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Request Payment irisan Record (specs/docs-to-be/fr-nfr-request-payment.md RP-FR-12, RP-FR-13, USULAN menunggu BA).
 * Hanya menu: record_request_payment (lihat) di header Pembayaran; halamannya baca saja. Tabel dibuat 2026_12_14_090000_request_payment.
 * Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 */
return new class extends Migration
{
    private const MENU = 'record_request_payment';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $parent = (int) (DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id') ?? 0);
        if (! DB::table('ms_menu')->where('kode', self::MENU)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::MENU, 'judul' => 'Record Request Payment', 'link' => '/record-request-payment', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', self::MENU)->value('id');
        DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => 'lihat']);
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $ids = DB::table('ms_menu')->where('kode', self::MENU)->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
