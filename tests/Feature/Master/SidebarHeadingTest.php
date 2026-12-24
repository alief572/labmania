<?php

namespace Tests\Feature\Master;

use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

/** Grup judul sidebar Operation / Non Operation (migrasi 2027_01_06_090000 dan 2027_01_07_090000). */
class SidebarHeadingTest extends MasterTestCase
{
    private function menu(string $code, int $parent, int $group, int $order, string $link = '#'): int
    {
        DB::table('ms_menu')->updateOrInsert(['kode' => $code], ['judul' => $code, 'link' => $link, 'parent_id' => $parent, 'kelompok' => $group, 'urutan' => $order, 'aktif' => 1, 'sistem' => 0]);

        return (int) DB::table('ms_menu')->where('kode', $code)->value('id');
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2027_01_06_090000_sidebar_grup_operation.php');
    }

    private function snapshot(): array
    {
        return DB::table('ms_menu')->whereIn('kode', ['payment', 'alokasi', 'jurnal_all', 'm_activity_log', 'm_pengaturan'])
            ->orderBy('id')->get(['id', 'kode', 'parent_id', 'kelompok', 'urutan'])->map(fn ($r) => (array) $r)->all();
    }

    public function test_subgroups_become_modules_under_headings_and_can_be_rolled_back(): void
    {
        $old = $this->menu('m_non_operation', 0, 1, 86);
        $this->menu('payment', $old, 1, 40, '/payment');
        $this->menu('alokasi', $old, 12, 10, '/alokasi');
        $this->menu('jurnal_all', $old, 14, 10, '/jurnal-all');
        $this->menu('activity_log', $this->menu('m_activity_log', 0, 1, 90), 1, 10, '/activity-log');
        $this->menu('pengaturan_uji', $this->menu('m_pengaturan', 0, 1, 100), 1, 10, '/pengaturan/menu');
        // Modul Operation berurutan besar tetap tampil sebelum grup Non Operation.
        $this->menu('quotation_program', $this->menu('m_quotation', 0, 1, 500), 1, 10, '/quotation');
        $this->menu('dashboard', 0, 1, 10, '/');
        DB::table('ms_user_akses')->insert(['id_user' => 1, 'id_menu' => DB::table('ms_menu')->where('kode', 'payment')->value('id'), 'aksi' => 'lihat']);
        $before = $this->snapshot();
        $rights = DB::table('ms_user_akses')->count();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_non_operation')->exists());
        $this->assertSame(14, DB::table('ms_menu')->where('kode', 'like', 'm_non_op_%')->where('kode', '!=', 'm_non_operation')->where('kelompok', 2)->count());
        $this->assertSame($rights, DB::table('ms_user_akses')->count());
        $items = Navigation::items(array_fill_keys(['dashboard', 'payment', 'alokasi', 'jurnal_all', 'activity_log', 'pengaturan_uji', 'quotation_program'], ['View']));
        $this->assertSame([
            ['dashboard', null, ''],
            ['quotation_program', 'm_quotation', 'Operation'],
            ['payment', 'Pembayaran', 'Non Operation'],
            ['alokasi', 'Penerimaan', 'Non Operation'],
            ['jurnal_all', 'Accounting', 'Non Operation'],
            ['activity_log', 'm_activity_log', ''],
            ['pengaturan_uji', 'm_pengaturan', ''],
        ], array_map(fn ($i) => [$i['menu'], $i['group'], $i['heading']], $items));

        $this->migration()->down();
        $restored = $this->snapshot();
        $header = (int) DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        $expected = array_map(fn ($r) => (int) $r['parent_id'] === $old ? ['parent_id' => $header] + $r : $r, $before);
        $this->assertEquals($expected, $restored);
        $this->assertSame(0, DB::table('ms_menu')->where('kode', 'like', 'm_non_op_%')->where('kode', '!=', 'm_non_operation')->count());
    }

    public function test_non_operation_modules_follow_the_reference_order_and_can_be_rolled_back(): void
    {
        $old = $this->menu('m_non_operation', 0, 1, 86);
        foreach ([['payment', 1, 40], ['approval_pr_dept_finance', 3, 10], ['approval_transport', 3, 120], ['master_data.unit', 4, 10], ['master_data.bank', 4, 70],
            ['kasbon_pr', 7, 10], ['kasbon_pr_list', 7, 20], ['expense_lap', 8, 10], ['expense_lap_list', 8, 20], ['jurnal_all', 14, 10]] as [$code, $group, $order]) {
            $this->menu($code, $old, $group, $order, '/'.$code);
        }
        DB::table('ms_user_akses')->insert(['id_user' => 1, 'id_menu' => DB::table('ms_menu')->where('kode', 'expense_lap')->value('id'), 'aksi' => 'lihat']);
        $this->migration()->up();
        $tree = fn () => DB::table('ms_menu as m')->join('ms_menu as p', 'p.id', '=', 'm.parent_id')->where('p.kode', 'like', 'm_non_op_%')
            ->orderBy('p.urutan')->orderBy('m.urutan')->get(['m.id', 'm.kode', 'm.urutan', 'p.kode as induk', 'p.judul', 'p.urutan as posisi'])->map(fn ($r) => (array) $r)->all();
        $before = $tree();
        $rights = DB::table('ms_user_akses')->count();
        $new = require base_path('database/migrations/2027_01_07_090000_susunan_non_operation.php');

        $new->up();
        $new->up();

        $this->assertSame([
            ['Master Data Non Op', 'master_data.bank'], ['Master Inventory', 'master_data.unit'],
            ['Expense & Kasbon', 'kasbon_pr'], ['Expense & Kasbon', 'kasbon_pr_list'], ['Expense & Kasbon', 'expense_lap'], ['Expense & Kasbon', 'expense_lap_list'],
            ['Payment', 'payment'], ['Approval PR', 'approval_pr_dept_finance'], ['Approval Non Op', 'approval_transport'], ['Accounting', 'jurnal_all'],
        ], array_map(fn ($r) => [$r['judul'], $r['kode']], $tree()));
        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_non_op_expense')->exists());
        $this->assertSame($rights, DB::table('ms_user_akses')->count());

        $new->down();
        // Modul Expense dibuat ulang (id baru), sisanya persis seperti sebelum migrasi.
        $this->assertEquals($before, $tree());
    }

    public function test_module_group_is_limited_to_headings_and_moves_stay_inside_the_group(): void
    {
        $this->login($this->admin());
        $this->menu('menu_labmania', 0, 1, 99, 'menu_labmania');
        foreach (['lihat', 'ubah'] as $a) {
            DB::table('ms_menu_aksi')->insert(['id_menu' => DB::table('ms_menu')->where('kode', 'menu_labmania')->value('id'), 'aksi' => $a]);
        }
        $first = $this->menu('m_satu', 0, 2, 10);
        $this->menu('m_dua', 0, 2, 20);
        $this->put('/pengaturan/menu/'.$first, ['judul' => 'm_satu', 'kelompok' => 9])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('ms_menu')->find($first)->kelompok);
        $this->put('/pengaturan/menu/'.$first, ['judul' => 'm_satu', 'kelompok' => 2])->assertSessionHasNoErrors();
        $this->post('/pengaturan/menu/'.$first.'/pindah/up')->assertSessionHasErrors('aktif');
        $this->post('/pengaturan/menu/'.$first.'/pindah/down')->assertSessionHasNoErrors();
        $this->assertSame(['m_dua', 'm_satu'], DB::table('ms_menu')->whereIn('kode', ['m_satu', 'm_dua'])->orderBy('urutan')->pluck('kode')->all());
    }
}
