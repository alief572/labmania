<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Permintaan pengguna 13-12-2026: urutan dan nama modul grup Non Operation mengikuti gambar acuan.
 * Master Inventory dan Approval PR dipecah dari modul lama, Expense digabung ke modul Kasbon.
 * Penerimaan dan Accounting tidak ada di gambar, ditaruh paling bawah. Id dan hak menu tidak berubah.
 */
return new class extends Migration
{
    // kode modul => [judul baru, urutan baru, judul lama, urutan lama]; modul baru dan Expense tidak punya pasangan lama/baru.
    private const MODULES = [
        'm_non_op_master_data' => ['Master Data Non Op', 10, 'Master Data Non Op', 40],
        'm_non_op_warehouse_stock' => ['Warehouse Stock', 30, 'Warehouse Stock', 130],
        'm_non_op_budget' => ['Budgeting', 40, 'Budget', 50],
        'm_non_op_purchase_request' => ['Purchase Request (PR)', 50, 'Purchase Request', 20],
        'm_non_op_purchase_order' => ['Purchase Order (PO)', 60, 'Purchase Order', 60],
        'm_non_op_kasbon' => ['Expense & Kasbon', 70, 'Kasbon', 70],
        'm_non_op_transportasi' => ['Transport', 80, 'Transportasi', 90],
        'm_non_op_periodik' => ['Periodik', 90, 'Pembayaran Periodik', 100],
        'm_non_op_petty_cash' => ['Petty Cash', 100, 'Petty Cash', 110],
        'm_non_op_pembayaran' => ['Payment', 110, 'Pembayaran', 10],
        'm_non_op_approval' => ['Approval Non Op', 130, 'Approval Non Operation', 30],
        'm_non_op_penerimaan' => ['Penerimaan', 140, 'Penerimaan', 120],
        'm_non_op_accounting' => ['Accounting', 150, 'Accounting', 140],
    ];

    // kode modul baru => [judul, urutan, modul asal, menu yang dipindah]
    private const SPLITS = [
        'm_non_op_master_inventory' => ['Master Inventory', 20, 'm_non_op_master_data',
            ['master_data.unit', 'master_data.unit_packing', 'master_data.stock_category', 'master_data.stock_master', 'master_data.warehouse']],
        'm_non_op_approval_pr' => ['Approval PR', 120, 'm_non_op_approval',
            ['approval_pr_dept_finance', 'approval_pr_dept_management', 'approval_pr_stok_management', 'approval_pr_asset_management']],
    ];

    public function up(): void
    {
        $this->guard();
        DB::transaction(function () {
            // Tanpa susunan dari migrasi sidebar_grup_operation tidak ada yang perlu disusun.
            if (! $this->id('m_non_op_master_data')) {
                return;
            }
            foreach (self::MODULES as $code => [$title, $order]) {
                DB::table('ms_menu')->where('kode', $code)->update(['judul' => $title, 'urutan' => $order]);
            }
            foreach (self::SPLITS as $code => [$title, $order, $source, $children]) {
                $id = $this->module($code, $title, $order);
                DB::table('ms_menu')->where('parent_id', $this->id($source))->whereIn('kode', $children)->update(['parent_id' => $id]);
            }
            $expense = $this->id('m_non_op_expense');
            $kasbon = $this->id('m_non_op_kasbon');
            if ($expense && $kasbon) {
                $offset = (int) DB::table('ms_menu')->where('parent_id', $kasbon)->max('urutan');
                foreach (DB::table('ms_menu')->where('parent_id', $expense)->orderBy('urutan')->get(['id', 'urutan']) as $menu) {
                    DB::table('ms_menu')->where('id', $menu->id)->update(['parent_id' => $kasbon, 'urutan' => $menu->urutan + $offset]);
                }
                $this->delete($expense);
            }
        });
    }

    public function down(): void
    {
        $this->guard();
        DB::transaction(function () {
            if (! $this->id('m_non_op_master_data')) {
                return;
            }
            foreach (self::MODULES as $code => [, , $title, $order]) {
                DB::table('ms_menu')->where('kode', $code)->update(['judul' => $title, 'urutan' => $order]);
            }
            foreach (self::SPLITS as $code => [, , $source]) {
                if ($id = $this->id($code)) {
                    DB::table('ms_menu')->where('parent_id', $id)->update(['parent_id' => $this->id($source)]);
                    $this->delete($id);
                }
            }
            $expense = $this->module('m_non_op_expense', 'Expense', 80);
            foreach (['expense_lap' => 10, 'expense_lap_list' => 20] as $code => $order) {
                DB::table('ms_menu')->where('kode', $code)->where('parent_id', $this->id('m_non_op_kasbon'))->update(['parent_id' => $expense, 'urutan' => $order]);
            }
        });
    }

    private function id(string $code): ?int
    {
        return DB::table('ms_menu')->where('kode', $code)->value('id');
    }

    private function module(string $code, string $title, int $order): int
    {
        return $this->id($code)
            ?? DB::table('ms_menu')->insertGetId(['kode' => $code, 'judul' => $title, 'link' => '#', 'parent_id' => 0, 'kelompok' => 2, 'urutan' => $order, 'aktif' => 1, 'sistem' => 0]);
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
