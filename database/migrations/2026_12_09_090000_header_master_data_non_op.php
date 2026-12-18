<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Header sidebar sendiri "Master Data Non Op" untuk Master Unit dan Master Unit Packing.
 * Hanya memindahkan menu dari m_master_data; hak menu per role tidak berubah (hak mengikuti kode menu, bukan induk).
 */
return new class extends Migration
{
    private const HEADER = 'm_master_data_non_op';

    private const CHILDREN = ['master_data.unit' => 10, 'master_data.unit_packing' => 20];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $master = (int) DB::table('ms_menu')->where('kode', 'm_master_data')->value('urutan');
        if (! DB::table('ms_menu')->where('kode', self::HEADER)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::HEADER, 'judul' => 'Master Data Non Op', 'link' => '#', 'parent_id' => 0, 'ikon' => 'database',
                'kelompok' => 1, 'urutan' => $master > 0 ? $master + 5 : 25, 'aktif' => 1, 'sistem' => 0]);
        }
        $header = (int) DB::table('ms_menu')->where('kode', self::HEADER)->value('id');
        foreach (self::CHILDREN as $kode => $urutan) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $header, 'kelompok' => 1, 'urutan' => $urutan]);
        }
    }

    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $master = (int) DB::table('ms_menu')->where('kode', 'm_master_data')->value('id');
        foreach (self::CHILDREN as $kode => $urutan) {
            DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $master, 'kelompok' => 2, 'urutan' => 80 + $urutan]);
        }
        DB::table('ms_menu')->where('kode', self::HEADER)->delete();
    }
};
