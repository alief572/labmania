<?php

namespace Tests\Feature\Master;

use Illuminate\Support\Facades\DB;

class SidebarApprovalMigrationTest extends MasterTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_12_05_090000_sidebar_approval_to_be.php');
    }

    /** Kondisi sebelum: approval tersebar di modul Pengajuan Biaya dan Refund, belum ada modul Approval. */
    private function legacyMenus(): array
    {
        DB::table('ms_menu')->delete();
        $add = fn (string $kode, string $judul, string $link, int $parent, int $urutan) => DB::table('ms_menu')->insertGetId(
            ['kode' => $kode, 'judul' => $judul, 'link' => $link, 'parent_id' => $parent, 'kelompok' => 1, 'urutan' => $urutan, 'aktif' => 1, 'sistem' => 0]);
        $refund = $add('m_refund', 'Refund', '#', 0, 60);
        $pengajuan = $add('m_pengajuan_biaya', 'Pengajuan Biaya', '#', 0, 80);
        $add('m_activity_log', 'Activity Log', '#', 0, 90);
        $add('refund_daftar', 'Daftar Refund', '/refund', $refund, 10);
        $add('refund_approval', 'Approval Refund', '/refund/approval', $refund, 20);
        $add('pengajuan_biaya', 'Pengajuan Biaya', '/pengajuan-biaya', $pengajuan, 10);
        $add('approval_pengajuan_biaya', 'Approval Pengajuan', '/pengajuan-biaya/approval', $pengajuan, 20);
        $add('expense_report', 'Expense Report', '/expense-report', $pengajuan, 52);
        $add('approval_expense_report', 'Approval Expense Report', '/expense-report/approval', $pengajuan, 53);
        $add('verifikasi_pengembalian_kasbon', 'Verifikasi Pengembalian Kasbon', '/expense-report/verifikasi', $pengajuan, 54);
        $add('monitoring_budget', 'Monitoring Budget', '/pengajuan-biaya/monitoring', $pengajuan, 55);

        return [$refund, $pengajuan];
    }

    private function children(string $parent): array
    {
        $id = DB::table('ms_menu')->where('kode', $parent)->value('id');

        return DB::table('ms_menu')->where('parent_id', $id)->orderBy('urutan')->pluck('judul', 'kode')->all();
    }

    public function test_menus_follow_mockup_and_migration_is_idempotent_and_reversible(): void
    {
        [$refund, $pengajuan] = $this->legacyMenus();
        $before = DB::table('ms_menu')->count();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(['pengajuan_biaya' => 'Pengajuan Biaya', 'expense_report' => 'Expense Report', 'monitoring_budget' => 'Monitoring Budget'],
            $this->children('m_pengajuan_biaya'));
        $this->assertSame(['approval_pengajuan_biaya' => 'Approval Pengajuan Biaya', 'approval_expense_report' => 'Approval Expense Report',
            'verifikasi_pengembalian_kasbon' => 'Verifikasi Pengembalian Kasbon', 'refund_approval' => 'Approval Refund'], $this->children('m_approval'));
        $this->assertSame(['refund_daftar' => 'Daftar Refund'], $this->children('m_refund'));
        $this->assertSame($before + 1, DB::table('ms_menu')->count());
        $top = DB::table('ms_menu')->where('parent_id', 0)->orderBy('urutan')->pluck('kode')->all();
        $this->assertSame(['m_refund', 'm_pengajuan_biaya', 'm_approval', 'm_activity_log'], $top);

        $this->migration()->down();
        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_approval')->exists());
        $this->assertSame($refund, (int) DB::table('ms_menu')->where('kode', 'refund_approval')->value('parent_id'));
        $this->assertSame($pengajuan, (int) DB::table('ms_menu')->where('kode', 'approval_expense_report')->value('parent_id'));
    }
}
