<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Susunan sidebar Pengajuan Biaya dan Approval sesuai mockup to-be (specs/ui-mockup/produk-to-be/core.js MODULES):
 * - Pengajuan Biaya: Pengajuan Biaya, Expense Report, Monitoring Budget.
 * - Approval (modul utama baru, ER-FR-14): Approval Pengajuan Biaya, Approval Expense Report,
 *   Verifikasi Pengembalian Kasbon, Approval Refund.
 * Hanya memindah induk/urutan/judul menu yang sudah ada; kode, link, aksi dan hak akses tidak diubah.
 * Menu yang belum ada dilewati, sehingga aman dijalankan ulang.
 */
return new class extends Migration
{
    private const PENGAJUAN = ['pengajuan_biaya' => 'Pengajuan Biaya', 'expense_report' => 'Expense Report', 'monitoring_budget' => 'Monitoring Budget'];

    private const APPROVAL = ['approval_pengajuan_biaya' => 'Approval Pengajuan Biaya', 'approval_expense_report' => 'Approval Expense Report',
        'verifikasi_pengembalian_kasbon' => 'Verifikasi Pengembalian Kasbon', 'refund_approval' => 'Approval Refund'];

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::transaction(function () {
            $pengajuan = DB::table('ms_menu')->where('kode', 'm_pengajuan_biaya')->first();
            if (! $pengajuan) {
                return;
            }
            $approval = DB::table('ms_menu')->where('kode', 'm_approval')->value('id');
            if (! $approval) {
                // Tepat setelah modul Pengajuan Biaya, sebelum Activity Log.
                $approval = DB::table('ms_menu')->insertGetId(['kode' => 'm_approval', 'judul' => 'Approval', 'link' => '#', 'parent_id' => 0,
                    'kelompok' => 1, 'urutan' => (int) $pengajuan->urutan + 5, 'aktif' => 1, 'sistem' => 0, 'created_date' => now()]);
            }
            $this->arrange((int) $pengajuan->id, self::PENGAJUAN);
            $this->arrange((int) $approval, self::APPROVAL);
        });
    }

    private function arrange(int $parent, array $members): void
    {
        $order = 0;
        foreach ($members as $kode => $judul) {
            $order += 10;
            DB::table('ms_menu')->where('kode', $kode)->update(['judul' => $judul, 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => $order]);
        }
    }

    /** Kembalikan menu approval ke modul asalnya; modul Approval dihapus bila sudah kosong. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        DB::transaction(function () {
            $pengajuan = DB::table('ms_menu')->where('kode', 'm_pengajuan_biaya')->value('id');
            $refund = DB::table('ms_menu')->where('kode', 'm_refund')->value('id');
            foreach (['approval_pengajuan_biaya' => [$pengajuan, 20], 'approval_expense_report' => [$pengajuan, 53],
                'verifikasi_pengembalian_kasbon' => [$pengajuan, 54], 'refund_approval' => [$refund, 20]] as $kode => [$parent, $urutan]) {
                if ($parent) {
                    DB::table('ms_menu')->where('kode', $kode)->update(['parent_id' => $parent, 'urutan' => $urutan]);
                }
            }
            $approval = DB::table('ms_menu')->where('kode', 'm_approval')->value('id');
            if ($approval && ! DB::table('ms_menu')->where('parent_id', $approval)->exists()) {
                DB::table('ms_menu')->where('id', $approval)->delete();
            }
        });
    }
};
