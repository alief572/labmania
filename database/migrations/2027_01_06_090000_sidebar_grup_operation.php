<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 12-12-2026: sidebar dibagi dua grup berjudul, Operation dan Non Operation; Activity Log dan Pengaturan paling bawah tanpa judul.
 * Nomor grup disimpan di ms_menu.kelompok baris modul (1 Operation, 2 Non Operation, 3 tanpa judul; label di config/navigation-groups.php 'headings').
 * Ke-14 sub-menu header m_non_operation naik menjadi modul m_non_op_*; menunya pindah induk dengan urutan tetap, id dan hak menu tidak berubah.
 * Header m_non_operation dihapus bila sudah tidak punya anak (anak buatan pengguna di luar 14 kelompok tetap di situ).
 */
return new class extends Migration
{
    // kelompok lama di bawah m_non_operation => [kode modul baru, judul]
    private const MODULES = [
        1 => ['m_non_op_pembayaran', 'Pembayaran'],
        2 => ['m_non_op_purchase_request', 'Purchase Request'],
        3 => ['m_non_op_approval', 'Approval Non Operation'],
        4 => ['m_non_op_master_data', 'Master Data Non Op'],
        5 => ['m_non_op_budget', 'Budget'],
        6 => ['m_non_op_purchase_order', 'Purchase Order'],
        7 => ['m_non_op_kasbon', 'Kasbon'],
        8 => ['m_non_op_expense', 'Expense'],
        9 => ['m_non_op_transportasi', 'Transportasi'],
        10 => ['m_non_op_periodik', 'Pembayaran Periodik'],
        11 => ['m_non_op_petty_cash', 'Petty Cash'],
        12 => ['m_non_op_penerimaan', 'Penerimaan'],
        13 => ['m_non_op_warehouse_stock', 'Warehouse Stock'],
        14 => ['m_non_op_accounting', 'Accounting'],
    ];

    private const NO_HEADING = ['m_activity_log', 'm_pengaturan'];

    public function up(): void
    {
        $this->guard();
        DB::transaction(function () {
            DB::table('ms_menu')->whereIn('kode', self::NO_HEADING)->update(['kelompok' => 3]);
            $old = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
            if (! $old) {
                return;
            }
            foreach (self::MODULES as $group => [$code, $title]) {
                $id = DB::table('ms_menu')->where('kode', $code)->value('id')
                    ?? DB::table('ms_menu')->insertGetId(['kode' => $code, 'judul' => $title, 'link' => '#', 'parent_id' => 0, 'kelompok' => 2, 'urutan' => $group * 10, 'aktif' => 1, 'sistem' => 0]);
                DB::table('ms_menu')->where('parent_id', $old)->where('kelompok', $group)->update(['parent_id' => $id, 'kelompok' => 1]);
            }
            if (DB::table('ms_menu')->where('parent_id', $old)->exists()) {
                DB::table('ms_menu')->where('id', $old)->update(['kelompok' => 2]);
            } else {
                $this->delete($old);
            }
        });
    }

    public function down(): void
    {
        $this->guard();
        DB::transaction(function () {
            $old = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id')
                ?? DB::table('ms_menu')->insertGetId(['kode' => 'm_non_operation', 'judul' => 'Non Operation', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 86, 'aktif' => 1, 'sistem' => 0]);
            DB::table('ms_menu')->where('id', $old)->update(['kelompok' => 1]);
            foreach (self::MODULES as $group => [$code]) {
                if ($id = DB::table('ms_menu')->where('kode', $code)->value('id')) {
                    DB::table('ms_menu')->where('parent_id', $id)->update(['parent_id' => $old, 'kelompok' => $group]);
                    $this->delete($id);
                }
            }
            DB::table('ms_menu')->whereIn('kode', self::NO_HEADING)->update(['kelompok' => 1]);
        });
    }

    private function delete(int $id): void
    {
        foreach (['ms_group_akses', 'ms_user_akses', 'ms_menu_aksi'] as $table) {
            DB::table($table)->where('id_menu', $id)->delete();
        }
        DB::table('ms_menu')->where('id', $id)->delete();
    }

    private function guard(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
    }
};
