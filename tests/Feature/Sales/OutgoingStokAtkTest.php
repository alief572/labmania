<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Outgoing ATK Household (RE modul outgoing_stok_atk Sendigs): stok gudang 1 berkurang, cost book Out (gudang 21) dan In (gudang kosong), price_book_produksi, kartu stok.
 * Kasus yang di Sendigs lolos (endpoint tanpa izin, stok kurang, department kosong, qty/baris tak valid, stok tidak dikunci) diuji sebagai penolakan.
 */
class OutgoingStokAtkTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $itemA;

    private int $itemB;

    private int $dept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_11_090000_coa_expense',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok', '2027_01_01_090000_outgoing_stok_atk'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $mk = fn (string $code, string $name) => DB::table('accessories')->insertGetId(['id_category' => $cat, 'id_unit' => $unit, 'konversi' => 1, 'status' => '1', 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk('ATK-1', 'Kertas A4');
        $this->itemB = $mk('ATK-2', 'Pulpen <b>');
        DB::table('warehouse')->insert([['id' => 1, 'nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y'], ['id' => 21, 'nm_gudang' => 'Gudang ATK/Household', 'jenis' => 'stok', 'status' => 'Y'],
            ['id' => 30, 'nm_gudang' => 'Produksi', 'jenis' => 'produksi', 'status' => 'Y']]);
        DB::table('warehouse_stock')->insert([['id_material' => $this->itemA, 'id_gudang' => 1, 'qty_stock' => 10], ['id_material' => $this->itemB, 'id_gudang' => 1, 'qty_stock' => 5],
            ['id_material' => $this->itemA, 'id_gudang' => 30, 'qty_stock' => 7]]);
        // HPP gudang 21: baris In pembelian terakhir 250, neraca 25.000 (dari penerimaan Incoming).
        DB::table('tr_cost_book')->insert(['no_costbook' => 'CBO-2026-12-000001', 'id_material' => $this->itemA, 'id_gudang' => 21, 'tgl' => '2026-12-10', 'no_transaksi' => 'TRA26120001', 'jenis_transaksi' => 'In pembelian',
            'qty' => 100, 'nilai_beli' => 250, 'costbook' => 250, 'value_transaksi' => 25000, 'value_neraca' => 25000]);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'FIN', 'nama' => 'Finance', 'aktif' => 1]);
        $this->maker = $this->account('os_maker');
        $this->viewer = $this->account('os_viewer');
        $this->grant($this->maker, 'outgoing_stok_atk', 'lihat', 'tambah');
        $this->grant($this->viewer, 'outgoing_stok_atk', 'lihat');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function body(array $items, array $o = []): array
    {
        return $o + ['id_dept' => $this->dept, 'tanggal' => '2026-12-20', 'pic' => 'Budi', 'note' => 'ok', 'items' => $items];
    }

    private function issue(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/outgoing-stok-atk', $body);
    }

    private function stock(int $item, int $wh = 1): float
    {
        return (float) DB::table('warehouse_stock')->where('id_material', $item)->where('id_gudang', $wh)->value('qty_stock');
    }

    private function table(array $extra = [], int $n = 10): string
    {
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));

        return http_build_query($extra + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols, 'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
    }

    public function test_migrasi_melonggarkan_tabel_incoming_dan_mendaftarkan_menu_tanpa_hak_otomatis(): void
    {
        $this->assertTrue(Schema::hasTable('price_book_produksi'));
        foreach (['id_dept', 'id_gudang_dari'] as $c) {
            $this->assertTrue(Schema::hasColumn('warehouse_adjustment', $c), $c);
        }
        foreach (['id_gudang_dari', 'id_gudang_ke', 'nm_gudang_dari', 'nm_gudang_ke'] as $c) {
            $this->assertTrue(Schema::hasColumn('tr_cost_book', $c), $c);
        }
        $m = DB::table('ms_menu')->where('kode', 'outgoing_stok_atk')->first();
        $this->assertSame(['/outgoing-stok-atk', 13], [$m->link, (int) $m->kelompok]);
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2027_01_01_090000_outgoing_stok_atk.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'outgoing_stok_atk')->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $this->issue($this->body([['id' => $this->itemA, 'qty' => '1']]))->assertSessionHasNoErrors();
        $kode = DB::table('warehouse_adjustment')->value('kode_trans');
        $as = $this->login($this->account('os_nobody'));
        foreach (['/outgoing-stok-atk', '/outgoing-stok-atk/data', '/outgoing-stok-atk/create', '/outgoing-stok-atk/barang', '/outgoing-stok-atk/export', "/outgoing-stok-atk/{$kode}", "/outgoing-stok-atk/{$kode}/print"] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/outgoing-stok-atk', $this->body([['id' => $this->itemA, 'qty' => '1']]))->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/outgoing-stok-atk')->assertOk();
        $v->getJson("/outgoing-stok-atk/{$kode}")->assertOk();
        $v->get("/outgoing-stok-atk/{$kode}/print")->assertOk();
        $v->get('/outgoing-stok-atk/create')->assertForbidden();
        $v->get('/outgoing-stok-atk/barang')->assertForbidden();
        $v->post('/outgoing-stok-atk', $this->body([['id' => $this->itemA, 'qty' => '1']]))->assertForbidden();
        $this->assertSame(1, DB::table('warehouse_adjustment')->count());
    }

    public function test_simpan_mengurangi_stok_dan_menulis_kartu_stok_cost_book_dan_price_book(): void
    {
        $this->issue($this->body([['id' => $this->itemA, 'qty' => '4', 'keterangan' => 'Dus Ke-1'], ['id' => $this->itemB, 'qty' => '5']]))->assertSessionHasNoErrors();
        $h = DB::table('warehouse_adjustment')->first();
        $this->assertSame(['TRM26120001', 'outgoing stok', $this->dept, 1, 9.0, 'Budi'], [$h->kode_trans, $h->category, (int) $h->id_dept, (int) $h->id_gudang_dari, (float) $h->jumlah_mat, $h->pic]);
        $this->assertNull($h->id_gudang_ke);
        $this->assertSame([6.0, 0.0], [$this->stock($this->itemA), $this->stock($this->itemB)]);
        $this->assertSame(7.0, $this->stock($this->itemA, 30), 'gudang lain tidak berubah');
        $this->assertSame(4.0, (float) DB::table('warehouse_stock')->where('id_material', $this->itemA)->where('id_gudang', 1)->value('outgoing'));
        $hist = DB::table('warehouse_history')->where('id_material', $this->itemA)->first();
        $this->assertSame(['outgoing', 10.0, 6.0, 'TRM26120001'], [$hist->jenis, (float) $hist->stok_sebelum, (float) $hist->stok_sesudah, $hist->no_trans]);
        $d = DB::table('warehouse_adjustment_detail')->where('id_material', $this->itemA)->first();
        $this->assertSame(['Dus Ke-1', 4.0, 4.0, 'pcs'], [$d->keterangan, (float) $d->qty_order, (float) $d->qty_oke, $d->unit], 'keterangan tidak diubah huruf kecil');
        $out = DB::table('tr_cost_book')->where('jenis_transaksi', 'Out ke Cost Center')->where('id_material', $this->itemA)->first();
        $this->assertSame([21, 250.0, 1000.0, 24000.0, 'GUDANG ATK/HOUSEHOLD'], [(int) $out->id_gudang, (float) $out->costbook, (float) $out->value_transaksi, (float) $out->value_neraca, $out->nm_gudang_dari]);
        $in = DB::table('tr_cost_book')->where('jenis_transaksi', 'In dari Gd. ATK/Household')->where('id_material', $this->itemA)->first();
        $this->assertNull($in->id_gudang);
        $this->assertSame([250.0, 1000.0, 1000.0], [(float) $in->costbook, (float) $in->value_transaksi, (float) $in->value_neraca]);
        $this->assertSame(['CBO-2026-12-000002', 'CBO-2026-12-000003'], [$out->no_costbook, $in->no_costbook]);
        $pb = DB::table('price_book_produksi')->where('id_material', $this->itemA)->first();
        $this->assertSame([10.0, 0.0, 11.0, 250.0, 'Y', 'TRM26120001'], [(float) $pb->pusat, (float) $pb->subgudang + 0.0 - (float) $pb->subgudang, (float) $pb->produksi, (float) $pb->price_book, $pb->status, $pb->kode_trans]);
        $this->assertSame(0, DB::table('tr_cost_book')->where('id_material', $this->itemB)->where('costbook', '>', 0)->count(), 'barang tanpa HPP gudang 21 dicatat 0 seperti Sendigs');
        $this->issue($this->body([['id' => $this->itemA, 'qty' => '1']]))->assertSessionHasNoErrors();
        $this->assertSame('TRM26120002', DB::table('warehouse_adjustment')->orderByDesc('id')->value('kode_trans'));
        $this->assertSame(5.0, $this->stock($this->itemA));
    }

    public function test_validasi_menolak_tanpa_mengubah_data(): void
    {
        $ok = [['id' => $this->itemA, 'qty' => '1']];
        $bad = [
            $this->body([['id' => $this->itemA, 'qty' => '11']]), // stok kurang
            $this->body([['id' => $this->itemA, 'qty' => '1'], ['id' => $this->itemB, 'qty' => '6']]), // baris kedua kurang: seluruhnya batal
            $this->body([['id' => $this->itemA, 'qty' => '-1']]),
            $this->body([['id' => $this->itemA, 'qty' => '1e1']]),
            $this->body([['id' => $this->itemA, 'qty' => '0']]),
            $this->body([]),
            $this->body([['id' => $this->itemA, 'qty' => '1'], ['id' => $this->itemA, 'qty' => '1']]),
            $this->body([['id' => 99999, 'qty' => '1']]),
            $this->body($ok, ['id_dept' => '']),
            $this->body($ok, ['id_dept' => 99999]),
            $this->body($ok, ['tanggal' => '2026-12-21']),
            $this->body($ok, ['tanggal' => '2026-10-01']),
            $this->body($ok, ['tanggal' => '2026-13-40']),
            $this->body($ok, ['pic' => str_repeat('a', 101)]),
        ];
        foreach ($bad as $i => $b) {
            $this->issue($b)->assertSessionHasErrors(null, null, 'kasus '.$i);
        }
        $this->assertSame([0, 0, 0, 0, 0], [DB::table('warehouse_adjustment')->count(), DB::table('warehouse_history')->count(), DB::table('price_book_produksi')->count(), DB::table('warehouse_adjustment_detail')->count(),
            DB::table('tr_cost_book')->count() - 1]);
        $this->assertSame([10.0, 5.0], [$this->stock($this->itemA), $this->stock($this->itemB)]);
        DB::table('ms_departemen')->where('id', $this->dept)->update(['aktif' => 0]);
        $this->issue($this->body($ok))->assertSessionHasErrors('id_dept');
        DB::table('ms_departemen')->where('id', $this->dept)->update(['aktif' => 1]);
        DB::table('tr_cost_book')->delete();
        DB::table('warehouse')->where('id', 21)->delete();
        $this->issue($this->body($ok))->assertSessionHasErrors('items');
        $this->assertSame(10.0, $this->stock($this->itemA));
    }

    public function test_pic_boleh_kosong_dan_harga_nama_dari_klien_diabaikan(): void
    {
        $this->issue($this->body([['id' => $this->itemA, 'qty' => '1', 'harga' => '1', 'nama' => 'X', 'id_material' => $this->itemB]], ['pic' => '']))->assertSessionHasNoErrors();
        $d = DB::table('warehouse_adjustment_detail')->first();
        $this->assertSame([250.0, 'Kertas A4', $this->itemA], [(float) $d->harga, $d->nm_material, (int) $d->id_material]);
    }

    public function test_daftar_detail_cetak_export_dan_teks_aman(): void
    {
        DB::table('warehouse_adjustment')->insert(['kode_trans' => 'TRA26120001', 'tanggal' => '2026-12-10', 'category' => 'incoming stok', 'sumber' => 'cash', 'id_dokumen' => 1, 'no_dokumen' => 'X', 'id_gudang_ke' => 1, 'pic' => 'in', 'jumlah_mat' => 1]);
        $this->issue($this->body([['id' => $this->itemB, 'qty' => '2', 'keterangan' => '<i>x</i>']], ['pic' => '<script>1</script>', 'note' => "baris1\nbaris2"]))->assertSessionHasNoErrors();
        $kode = DB::table('warehouse_adjustment')->where('category', 'outgoing stok')->value('kode_trans');
        $row = $this->login($this->viewer)->getJson('/outgoing-stok-atk/data?'.$this->table())->assertOk()->assertJsonPath('recordsTotal', 1)->json('data.0');
        $this->assertSame([$kode, 'FINANCE', '<script>1</script>', '2', 'Pulpen <b>'], [$row['kode_trans'], $row['departemen'], $row['pic'], $row['qty'], $row['items'][0]['nama']]);
        $this->assertSame(1, $this->login($this->viewer)->getJson('/outgoing-stok-atk/data?'.$this->table(['search' => ['value' => 'pulpen', 'regex' => 'false']]))->json('recordsFiltered'));
        $this->assertSame(0, $this->login($this->viewer)->getJson('/outgoing-stok-atk/data?'.$this->table(['search' => ['value' => '100%', 'regex' => 'false']]))->json('recordsFiltered'));
        $this->login($this->viewer)->getJson('/outgoing-stok-atk/data?'.$this->table(['order' => [['column' => 9999, 'dir' => 'asc; drop']]]))->assertStatus(422);
        $d = $this->login($this->viewer)->getJson("/outgoing-stok-atk/{$kode}")->assertOk()->json();
        $this->assertSame([$kode, 'FINANCE', "baris1\nbaris2", 'ATK-2', '2', '<i>x</i>'], [$d['kode_trans'], $d['departemen'], $d['note'], $d['items'][0]['kode'], $d['items'][0]['qty'], $d['items'][0]['keterangan']]);
        $this->login($this->viewer)->getJson('/outgoing-stok-atk/TRM99999999')->assertNotFound();
        $this->login($this->viewer)->getJson('/outgoing-stok-atk/TRA26120001')->assertNotFound(); // kode Incoming tidak cocok rute
        $this->login($this->viewer)->get("/outgoing-stok-atk/{$kode}/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->login($this->viewer)->get('/outgoing-stok-atk/TRM99999999/print')->assertNotFound();
        $rows = iterator_to_array(\App\Support\OutgoingStokAtk::exportRows('pulpen', 1, 'desc'), false);
        $this->assertSame(['No', 'No Trans', 'Tanggal', 'Department', 'Nama Barang', 'Qty Barang', 'Satuan', 'PIC', 'By', 'Dated'], $rows[0]);
        $this->assertSame([1, $kode, '20-Dec-2026', 'FINANCE', 'Pulpen <b>', '2', 'PCS', '<script>1</script>'], array_slice($rows[1], 0, 8));
        $this->assertCount(2, $rows);
        $this->assertCount(1, iterator_to_array(\App\Support\OutgoingStokAtk::exportRows('tidak ada', 99, 'x; drop'), false));
        if (class_exists(\ZipArchive::class)) {
            $this->login($this->viewer)->get('/outgoing-stok-atk/export?search=pulpen&column=1&direction=desc')->assertOk();
        }
        $this->login($this->viewer)->get('/outgoing-stok-atk/export?column=abc')->assertSessionHasErrors('column');
    }

    public function test_form_dan_daftar_barang(): void
    {
        DB::table('accessories')->where('id', $this->itemB)->update(['deleted_date' => now()]);
        $this->login($this->maker)->get('/outgoing-stok-atk/create')->assertOk()->assertInertia(fn ($p) => $p->has('departments', 1)->where('departments.0.nama', 'Finance')->where('today', '2026-12-20'));
        $rows = $this->login($this->maker)->getJson('/outgoing-stok-atk/barang?'.$this->table([], 9))->assertOk()->assertJsonPath('recordsTotal', 1)->json('data');
        $this->assertSame([$this->itemA, 'ATK-1', 'KERTAS A4', 'ATK', 'PCS', '10'], [$rows[0]['id'], $rows[0]['kode'], $rows[0]['nama'], $rows[0]['kategori'], $rows[0]['unit'], $rows[0]['stok']]);
        $this->assertSame(1, $this->login($this->maker)->getJson('/outgoing-stok-atk/barang?'.$this->table(['search' => ['value' => 'atk', 'regex' => 'false']], 9))->json('recordsFiltered'));
        $this->assertSame(0, $this->login($this->maker)->getJson('/outgoing-stok-atk/barang?'.$this->table(['search' => ['value' => 'zzz', 'regex' => 'false']], 9))->json('recordsFiltered'));
    }
}
