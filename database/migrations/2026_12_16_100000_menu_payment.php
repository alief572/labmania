<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Payment dan Record Payment (specs/docs-to-be/fr-nfr-payment.md PAY-FR-17, USULAN menunggu BA).
 * Menu payment (lihat, tambah) dan record_payment (lihat) di header Pembayaran. Tabel dibuat 2026_12_16_090000_payment.
 * Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 */
return new class extends Migration
{
    private const MENUS = ['payment' => ['Payment', '/payment', ['lihat', 'tambah']], 'record_payment' => ['Record Payment', '/record-payment', ['lihat']]];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $parent = (int) (DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id') ?? 0);
        foreach (self::MENUS as $kode => [$judul, $link, $aksi]) {
            if (! DB::table('ms_menu')->where('kode', $kode)->exists()) {
                DB::table('ms_menu')->insert(['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1,
                    'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
            }
            $id = (int) DB::table('ms_menu')->where('kode', $kode)->value('id');
            foreach ($aksi as $a) {
                DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $a]);
            }
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $ids = DB::table('ms_menu')->whereIn('kode', array_keys(self::MENUS))->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
