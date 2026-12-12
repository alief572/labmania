<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Adjustment Stock (RE modul adjustment_stock Sendigs): koreksi stok PLUS/MINUS satu barang dengan No BA, kartu stok, tanpa cost book.
 * Kasus yang di Sendigs lolos (endpoint tanpa izin, MINUS melebihi stok, tipe/gudang/qty tak valid, stok diubah di luar transaksi, nomor tanpa kunci) diuji sebagai penolakan.
 */
class AdjustmentStockTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $itemA;

    private int $itemB;

    private int $wh;

    private int $whOff;

    private int $whProd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_11_090000_coa_expense',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok',
            '2027_01_01_090000_outgoing_stok_atk', '2027_01_02_090000_adjustment_stock'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $mk = fn (string $code, string $name) => DB::table('accessories')->insertGetId(['id_category' => $cat, 'id_unit' => $unit, 'konversi' => 1, 'status' => '1', 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk('ATK-1', 'Kertas A4');
        $this->itemB = $mk('ATK-2', 'Pulpen <b>');
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $this->whOff = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Mati', 'jenis' => 'stok', 'status' => 'N']);
        $this->whProd = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Produksi', 'jenis' => 'produksi', 'status' => 'Y']);
        DB::table('warehouse_stock')->insert(['id_material' => $this->itemA, 'id_gudang' => $this->wh, 'qty_stock' => 10]);
        $this->maker = $this->account('as_maker');
        $this->viewer = $this->account('as_viewer');
        $this->grant($this->maker, 'adjustment_stock', 'lihat', 'tambah');
        $this->grant($this->viewer, 'adjustment_stock', 'lihat');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function body(array $o = []): array
    {
        return $o + ['adjustment_type' => 'plus', 'id_gudang' => $this->wh, 'id_material' => $this->itemA, 'qty_oke' => '2.5', 'pic' => 'Budi', 'no_ba' => 'BA-001', 'keterangan' => 'koreksi'];
    }

    private function save(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/adjustment-stock', $body);
    }

    private function stock(int $item, ?int $wh = null): float
    {
        return (float) DB::table('warehouse_stock')->where('id_material', $item)->where('id_gudang', $wh ?? $this->wh)->value('qty_stock');
    }

    private function table(array $extra = []): string
    {
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], range(0, 9));

        return http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols, 'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
    }

    public function test_migrasi_menambah_kolom_dan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasColumn('warehouse_adjustment', 'adjustment_type'));
        $this->assertTrue(Schema::hasColumn('warehouse_adjustment_detail', 'no_ba'));
        $m = DB::table('ms_menu')->where('kode', 'adjustment_stock')->first();
        $this->assertSame(['/adjustment-stock', 13, 'Adjustment Stock'], [$m->link, (int) $m->kelompok, $m->judul]);
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2027_01_02_090000_adjustment_stock.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'adjustment_stock')->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $as = $this->login($this->account('as_nobody'));
        foreach (['/adjustment-stock', '/adjustment-stock/data', '/adjustment-stock/create'] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/adjustment-stock', $this->body())->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/adjustment-stock')->assertOk();
        $v->getJson('/adjustment-stock/data?'.$this->table())->assertOk();
        $v->get('/adjustment-stock/create')->assertForbidden();
        $v->post('/adjustment-stock', $this->body())->assertForbidden();
        $this->assertSame(0, DB::table('warehouse_adjustment')->count());
        $this->assertSame(10.0, $this->stock($this->itemA));
    }

    public function test_plus_menambah_stok_dan_menulis_kartu_stok_tanpa_cost_book(): void
    {
        $this->save($this->body())->assertSessionHasNoErrors();
        $h = DB::table('warehouse_adjustment')->first();
        $this->assertSame(['TRA26120001', 'adjustment stock', 'plus', $this->wh, 'Budi', 2.5, '2026-12-20'], [$h->kode_trans, $h->category, $h->adjustment_type, (int) $h->id_gudang_ke, $h->pic, (float) $h->jumlah_mat, $h->tanggal]);
        $d = DB::table('warehouse_adjustment_detail')->first();
        $this->assertSame([$this->itemA, 'Kertas A4', 'BA-001', 2.5, 2.5, 'koreksi'], [(int) $d->id_material, $d->nm_material, $d->no_ba, (float) $d->qty_order, (float) $d->qty_oke, $d->keterangan]);
        $this->assertSame(12.5, $this->stock($this->itemA));
        $hist = DB::table('warehouse_history')->first();
        $this->assertSame(['adjustment_plus', 10.0, 12.5, 'penambahan gudang plus', 'TRA26120001'], [$hist->jenis, (float) $hist->stok_sebelum, (float) $hist->stok_sesudah, $hist->ket, $hist->no_trans]);
        $this->assertSame(0, DB::table('tr_cost_book')->count());
        // barang tanpa baris stok: baris dibuat
        $this->save($this->body(['id_material' => $this->itemB, 'qty_oke' => '4']))->assertSessionHasNoErrors();
        $this->assertSame(4.0, $this->stock($this->itemB));
        $this->assertSame('TRA26120002', DB::table('warehouse_adjustment')->orderByDesc('id')->value('kode_trans'));
    }

    public function test_minus_mengurangi_dan_ditolak_bila_stok_kurang(): void
    {
        $this->save($this->body(['adjustment_type' => 'minus', 'qty_oke' => '3']))->assertSessionHasNoErrors();
        $this->assertSame(7.0, $this->stock($this->itemA));
        $hist = DB::table('warehouse_history')->first();
        $this->assertSame(['adjustment_minus', 10.0, 7.0, 'pengurangan gudang minus'], [$hist->jenis, (float) $hist->stok_sebelum, (float) $hist->stok_sesudah, $hist->ket]);
        $this->save($this->body(['adjustment_type' => 'minus', 'qty_oke' => '7.01']))->assertSessionHasErrors('qty_oke');
        $this->save($this->body(['adjustment_type' => 'minus', 'id_material' => $this->itemB, 'qty_oke' => '1']))->assertSessionHasErrors('qty_oke'); // belum ada stok
        $this->save($this->body(['adjustment_type' => 'minus', 'qty_oke' => '7']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->stock($this->itemA));
        $this->assertSame(2, DB::table('warehouse_adjustment')->count());
    }

    public function test_validasi_menolak_tanpa_mengubah_data(): void
    {
        $bad = [
            $this->body(['adjustment_type' => 'mutasi']), $this->body(['adjustment_type' => '']), $this->body(['adjustment_type' => ['x']]),
            $this->body(['qty_oke' => '0']), $this->body(['qty_oke' => '-1']), $this->body(['qty_oke' => '1e2']), $this->body(['qty_oke' => '1.234']), $this->body(['qty_oke' => '']), $this->body(['qty_oke' => ['1']]),
            $this->body(['id_gudang' => $this->whOff]), $this->body(['id_gudang' => $this->whProd]), $this->body(['id_gudang' => 99999]), $this->body(['id_gudang' => '']),
            $this->body(['id_material' => 99999]), $this->body(['id_material' => '']),
            $this->body(['pic' => ' ']), $this->body(['pic' => str_repeat('a', 101)]), $this->body(['no_ba' => '']), $this->body(['no_ba' => str_repeat('a', 101)]),
            $this->body(['keterangan' => str_repeat('a', 1001)]),
        ];
        foreach ($bad as $i => $b) {
            $this->save($b)->assertSessionHasErrors(null, null, 'kasus '.$i);
        }
        DB::table('accessories')->where('id', $this->itemB)->update(['deleted_date' => now()]);
        $this->save($this->body(['id_material' => $this->itemB]))->assertSessionHasErrors('id_material');
        $this->assertSame([0, 0, 0], [DB::table('warehouse_adjustment')->count(), DB::table('warehouse_adjustment_detail')->count(), DB::table('warehouse_history')->count()]);
        $this->assertSame(10.0, $this->stock($this->itemA));
    }

    public function test_gagal_di_tengah_membatalkan_header_dan_detail(): void
    {
        DB::table('warehouse_adjustment_detail')->truncate();
        DB::statement('drop table warehouse_history');
        try {
            $this->save($this->body())->assertSessionHasErrors();
        } catch (\Throwable) {
        }
        $this->assertSame([0, 0], [DB::table('warehouse_adjustment')->count(), DB::table('warehouse_adjustment_detail')->count()]);
        $this->assertSame(10.0, $this->stock($this->itemA));
    }

    public function test_daftar_filter_pencarian_urut_dan_teks_aman(): void
    {
        $this->save($this->body(['pic' => '<script>1</script>', 'no_ba' => 'BA-<b>1']))->assertSessionHasNoErrors();
        $this->save($this->body(['adjustment_type' => 'minus', 'id_material' => $this->itemA, 'qty_oke' => '1', 'no_ba' => 'BA-2']))->assertSessionHasNoErrors();
        DB::table('warehouse_stock')->insert(['id_material' => $this->itemB, 'id_gudang' => $this->wh, 'qty_stock' => 5]);
        $this->save($this->body(['id_material' => $this->itemB, 'no_ba' => 'BA-3']))->assertSessionHasNoErrors();
        DB::table('warehouse_adjustment')->insert(['kode_trans' => 'TRA26120099', 'tanggal' => '2026-12-10', 'category' => 'incoming stok', 'sumber' => 'cash', 'id_dokumen' => 1, 'no_dokumen' => 'X', 'id_gudang_ke' => $this->wh, 'pic' => 'in', 'jumlah_mat' => 1]);
        $v = $this->login($this->viewer);
        $all = $v->getJson('/adjustment-stock/data?'.$this->table())->assertOk()->assertJsonPath('recordsTotal', 3)->json('data');
        $this->assertSame(['BA-3', 'BA-2', 'BA-<B>1'], array_column($all, 'no_ba'));
        $this->assertSame(['<SCRIPT>1</SCRIPT>', 'PLUS', 'KERTAS A4', '2.5'], [$all[2]['pic'], $all[2]['tipe'], $all[2]['barang'], $all[2]['qty']]);
        $this->assertSame(1, $v->getJson('/adjustment-stock/data?'.$this->table(['type' => 'minus']))->json('recordsFiltered'));
        $this->assertSame(1, $v->getJson('/adjustment-stock/data?'.$this->table(['material' => $this->itemB]))->json('recordsFiltered'));
        $this->assertSame(1, $v->getJson('/adjustment-stock/data?'.$this->table(['search' => ['value' => 'pulpen', 'regex' => 'false']]))->json('recordsFiltered'));
        $this->assertSame(1, $v->getJson('/adjustment-stock/data?'.$this->table(['search' => ['value' => 'BA-2', 'regex' => 'false']]))->json('recordsFiltered'));
        $this->assertSame(0, $v->getJson('/adjustment-stock/data?'.$this->table(['search' => ['value' => '100%', 'regex' => 'false']]))->json('recordsFiltered'));
        $asc = $v->getJson('/adjustment-stock/data?'.$this->table(['order' => [['column' => 6, 'dir' => 'asc']]]))->json('data');
        $this->assertSame(['BA-2', 'BA-3', 'BA-<B>1'], array_column($asc, 'no_ba'));
        $v->getJson('/adjustment-stock/data?'.$this->table(['type' => "x' or 1=1 --"]))->assertStatus(422);
        $v->getJson('/adjustment-stock/data?'.$this->table(['material' => 'abc']))->assertStatus(422);
        $v->getJson('/adjustment-stock/data?'.$this->table(['order' => [['column' => 9999, 'dir' => 'asc; drop']]]))->assertStatus(422);
    }

    public function test_form_menyediakan_gudang_stok_aktif_dan_barang(): void
    {
        DB::table('accessories')->where('id', $this->itemB)->update(['deleted_date' => now()]);
        $this->login($this->maker)->get('/adjustment-stock/create')->assertOk()->assertInertia(fn ($p) => $p->has('warehouses', 1)->where('warehouses.0.nama', 'Pusat')->has('materials', 1)->where('materials.0.nama', 'Kertas A4'));
    }
}
