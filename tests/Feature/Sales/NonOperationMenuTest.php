<?php

namespace Tests\Feature\Sales;

use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

/** Menu utama Non Operation > sub-menu Pembayaran (Request Payment sampai Record Payment). */
class NonOperationMenuTest extends PaymentTestCase
{
    private const KODE = ['request_payment', 'approval_request_payment', 'record_request_payment', 'payment', 'record_payment'];

    private function migrate(): void
    {
        if (! DB::table('ms_menu')->where('kode', 'record_request_payment')->exists()) {
            (require base_path('database/migrations/2026_12_14_110000_menu_record_request_payment.php'))->up();
        }
        (require base_path('database/migrations/2026_12_17_090000_header_non_operation.php'))->up();
    }

    public function test_the_payment_header_becomes_non_operation_and_keeps_its_children_and_rights(): void
    {
        $this->grant($this->finance, 'payment', 'lihat');
        $id = (int) DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id');
        $rights = DB::table('ms_user_akses')->count();
        $this->migrate();
        $this->migrate();
        $header = DB::table('ms_menu')->where('id', $id)->first();
        $this->assertSame(['m_non_operation', 'Non Operation', 0, '#'], [$header->kode, $header->judul, (int) $header->parent_id, $header->link]);
        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_pembayaran')->exists());
        $children = DB::table('ms_menu')->where('parent_id', $id)->pluck('kode')->all();
        sort($children);
        $expected = self::KODE;
        sort($expected);
        $this->assertSame($expected, $children);
        $this->assertSame($rights, DB::table('ms_user_akses')->count());
    }

    public function test_navigation_shows_the_five_items_under_the_pembayaran_subgroup_of_non_operation(): void
    {
        $this->migrate();
        $items = Navigation::items(array_fill_keys(self::KODE, ['View']));
        $this->assertCount(5, $items);
        foreach ($items as $item) {
            $this->assertSame(['Non Operation', 'Pembayaran', '1'], [$item['group'], $item['subgroupLabel'], $item['subgroupKey']], $item['menu']);
        }
        $menus = array_column($items, 'menu');
        sort($menus);
        $expected = self::KODE;
        sort($expected);
        $this->assertSame($expected, $menus);
    }

    public function test_pr_departemen_moves_into_non_operation_as_the_purchase_request_subgroup(): void
    {
        (require base_path('database/migrations/2026_12_06_090000_pr_departemen.php'))->up();
        $this->grant($this->finance, 'pr_departemen', 'lihat');
        $rights = DB::table('ms_user_akses')->count();
        $id = (int) DB::table('ms_menu')->where('kode', 'pr_departemen')->value('id');
        $this->migrate();
        $migration = require base_path('database/migrations/2026_12_17_100000_pr_departemen_ke_non_operation.php');
        $migration->up();
        $migration->up();
        $menu = DB::table('ms_menu')->where('id', $id)->first();
        $this->assertSame([DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id'), 2, 'PR Departemen'], [$menu->parent_id, (int) $menu->kelompok, $menu->judul]);
        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_procurement')->exists());
        $this->assertSame($rights, DB::table('ms_user_akses')->count());
        $item = collect(Navigation::items(['pr_departemen' => ['View']]))->firstWhere('menu', 'pr_departemen');
        $this->assertSame(['Non Operation', 'Purchase Request', '2'], [$item['group'], $item['subgroupLabel'], $item['subgroupKey']]);
    }

    public function test_the_three_non_operation_approvals_move_into_non_operation(): void
    {
        $codes = ['approval_pr_dept_finance', 'approval_pr_dept_management', 'approval_price_barang_stok'];
        $approval = DB::table('ms_menu')->insertGetId(['kode' => 'm_approval', 'judul' => 'Approval', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 90, 'aktif' => 1, 'sistem' => 0]);
        foreach ($codes as $i => $code) {
            DB::table('ms_menu')->insert(['kode' => $code, 'judul' => $code, 'link' => '/x/'.$code, 'parent_id' => $approval, 'kelompok' => 1, 'urutan' => ($i + 1) * 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $this->migrate();
        $migration = require base_path('database/migrations/2026_12_17_110000_approval_non_operation.php');
        $migration->up();
        $migration->up();
        $target = DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        $this->assertSame([$target, $target, $target], DB::table('ms_menu')->whereIn('kode', $codes)->orderBy('urutan')->pluck('parent_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($codes, DB::table('ms_menu')->whereIn('kode', $codes)->orderBy('urutan')->pluck('kode')->all());
        $this->assertSame([3, 3, 3], DB::table('ms_menu')->whereIn('kode', $codes)->pluck('kelompok')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('Approval Non Operation', config('navigation-groups')['m_non_operation'][3]);
    }

    public function test_master_data_non_op_moves_into_non_operation_and_keeps_ids_and_rights(): void
    {
        $codes = ['master_data.unit', 'master_data.unit_packing', 'master_data.stock_category', 'master_data.stock_master', 'master_data.coa_expense', 'master_data.price_sup', 'master_data.bank'];
        $header = DB::table('ms_menu')->insertGetId(['kode' => 'm_master_data_non_op', 'judul' => 'Master Data Non Op', 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => 25, 'aktif' => 1, 'sistem' => 0]);
        $ids = [];
        foreach ($codes as $i => $code) {
            $row = ['kode' => $code, 'judul' => $code, 'link' => '/m/'.$code, 'parent_id' => $header, 'kelompok' => 1, 'urutan' => ($i + 1) * 10, 'aktif' => 1, 'sistem' => 0];
            $existing = DB::table('ms_menu')->where('kode', $code)->value('id');
            $existing ? DB::table('ms_menu')->where('id', $existing)->update(['parent_id' => $header, 'kelompok' => 1, 'urutan' => ($i + 1) * 10]) : DB::table('ms_menu')->insert($row);
            $ids[$code] = (int) DB::table('ms_menu')->where('kode', $code)->value('id');
        }
        DB::table('ms_user_akses')->insert(['id_user' => $this->finance->id_user, 'id_menu' => $ids['master_data.bank'], 'aksi' => 'lihat']);
        $this->migrate();
        $migration = require base_path('database/migrations/2026_12_17_130000_master_data_non_op_ke_non_operation.php');
        $migration->up();
        $migration->up();
        $target = (int) DB::table('ms_menu')->where('kode', 'm_non_operation')->value('id');
        $rows = DB::table('ms_menu')->whereIn('kode', $codes)->orderBy('urutan')->get();
        $this->assertSame($codes, $rows->pluck('kode')->all());
        $this->assertSame([$target], $rows->pluck('parent_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([4], $rows->pluck('kelompok')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame(array_values($ids), $rows->pluck('id')->all());
        $this->assertFalse(DB::table('ms_menu')->where('kode', 'm_master_data_non_op')->exists());
        $this->assertSame(1, DB::table('ms_user_akses')->where('id_menu', $ids['master_data.bank'])->count());
        $this->assertSame('Master Data Non Op', config('navigation-groups')['m_non_operation'][4]);
    }
}
