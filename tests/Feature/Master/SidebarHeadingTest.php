<?php

namespace Tests\Feature\Master;

use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

/** Grup judul sidebar Operation / Non Operation (migrasi 2027_01_06_090000). */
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
