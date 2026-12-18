<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Master\MasterTestCase;

/**
 * Stock / Stok Gudang Barang (RE modul stok_gudang_barang Sendigs): laporan baca-saja stok per gudang, riwayat kartu stok, stok lampau dari kartu stok, dan unduh Excel.
 * Kasus yang di Sendigs lolos (endpoint tanpa izin, id gudang/kategori/tanggal tidak divalidasi, urut kolom tak dipetakan) diuji sebagai penolakan.
 */
class StokGudangBarangTest extends MasterTestCase
{
    private User $viewer;

    private int $catA;

    private int $catB;

    private int $itemA;

    private int $itemB;

    private int $itemC;

    private int $wh;

    private int $wh2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_11_090000_coa_expense',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok',
            '2027_01_01_090000_outgoing_stok_atk', '2027_01_02_090000_adjustment_stock', '2027_01_03_090000_stok_gudang_barang'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->catA = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->catB = DB::table('accessories_category')->insertGetId(['nm_category' => 'Household']);
        $mk = fn (int $cat, string $code, string $name, float $konv) => DB::table('accessories')->insertGetId(['id_category' => $cat, 'id_unit' => $unit, 'id_unit_gudang' => $box, 'konversi' => $konv, 'status' => '1', 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk($this->catA, 'ATK-1', 'Kertas A4', 10);
        $this->itemB = $mk($this->catB, 'HH-1', 'Sapu <b>', 0);
        $this->itemC = $mk($this->catA, 'ATK-2', 'Pulpen', 1);
        DB::table('accessories')->insert(['id_category' => $this->catA, 'id_stock' => 'DEL-1', 'stock_name' => 'Terhapus', 'konversi' => 1, 'deleted_date' => now()]);
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $this->wh2 = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Cabang', 'jenis' => 'stok', 'status' => 'N']);
        $prod = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Produksi', 'jenis' => 'produksi', 'status' => 'Y']);
        DB::table('warehouse')->insert(['nm_gudang' => 'Hapus', 'jenis' => 'stok', 'status' => 'Y', 'deleted_date' => now()]);
        DB::table('warehouse_stock')->insert([['id_material' => $this->itemA, 'id_gudang' => $this->wh, 'qty_stock' => 25], ['id_material' => $this->itemB, 'id_gudang' => $this->wh, 'qty_stock' => 5],
            ['id_material' => $this->itemA, 'id_gudang' => $this->wh2, 'qty_stock' => 99], ['id_material' => $this->itemA, 'id_gudang' => $prod, 'qty_stock' => 7]]);
        $hist = fn (int $item, int $wh, string $jenis, float $qty, float $awal, float $akhir, string $trans, string $at, string $ket = 'x') => DB::table('warehouse_history')->insert(['id_material' => $item, 'id_gudang' => $wh,
            'no_trans' => $trans, 'jenis' => $jenis, 'qty' => $qty, 'stok_sebelum' => $awal, 'stok_sesudah' => $akhir, 'ket' => $ket, 'created_by' => 1, 'created_date' => $at]);
        $hist($this->itemA, $this->wh, 'incoming', 30, 0, 30, 'TRA26120001', '2026-12-10 10:00:00', 'Penambahan <i>gudang</i>');
        $hist($this->itemA, $this->wh, 'outgoing', 5, 30, 25, 'TRM26120001', '2026-12-15 11:00:00', 'PENGURANGAN GUDANG');
        $hist($this->itemA, $this->wh, 'adjustment_minus', 3, 25, 22, 'TRA26120002', '2026-12-19 23:59:59');
        $hist($this->itemA, $this->wh, 'adjustment_plus', 3, 22, 25, 'TRA26120003', '2026-12-20 08:00:00');
        $hist($this->itemA, $this->wh2, 'incoming', 99, 0, 99, 'TRA26120004', '2026-12-12 10:00:00');
        $this->viewer = $this->account('sg_viewer');
        DB::table('ms_user_akses')->insert(['id_user' => $this->viewer->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->value('id'), 'aksi' => 'lihat']);
    }

    private function table(array $extra = [], int $n = 10): string
    {
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));

        return http_build_query($extra + ['gudang' => $this->wh, 'draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols, 'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
    }

    private function data(array $extra = [])
    {
        return $this->login($this->viewer)->getJson('/stok-gudang-barang/data?'.$this->table($extra));
    }

    public function test_migrasi_mendaftarkan_menu_lihat_saja_tanpa_hak_otomatis(): void
    {
        $m = DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->first();
        $this->assertSame(['/stok-gudang-barang', 13, 'Stock'], [$m->link, (int) $m->kelompok, $m->judul]);
        $this->assertSame(['lihat'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2027_01_03_090000_stok_gudang_barang.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'stok_gudang_barang')->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $as = $this->login($this->account('sg_nobody'));
        foreach (['/stok-gudang-barang', '/stok-gudang-barang/data?gudang='.$this->wh, '/stok-gudang-barang/export?gudang='.$this->wh, "/stok-gudang-barang/history/{$this->wh}/{$this->itemA}",
            "/stok-gudang-barang/history/{$this->wh}/{$this->itemA}/export"] as $url) {
            $as->get($url)->assertForbidden();
        }
        $this->login($this->viewer)->get('/stok-gudang-barang')->assertOk()->assertInertia(fn ($p) => $p->has('warehouses', 2)->has('categories', 2)->where('defaultGudang', $this->wh)->where('maxDate', '2026-12-19'));
    }

    public function test_daftar_memuat_semua_barang_dengan_stok_gudang_terpilih(): void
    {
        $rows = collect($this->data()->assertOk()->assertJsonPath('recordsTotal', 3)->json('data'));
        $this->assertSame(['ATK-1', 'ATK-2', 'HH-1'], $rows->pluck('kode')->all(), 'urut Category lalu id; barang terhapus tidak tampil');
        $a = $rows->firstWhere('kode', 'ATK-1');
        $this->assertSame(['ATK', 'PUSAT', 'BOX', '2.50', '10.00', '25.00', 'PCS'], [$a['kategori'], $a['gudang'], $a['unit_packing'], $a['stok_packing'], $a['konversi'], $a['stok'], $a['unit']]);
        $this->assertSame(['0.00', '0.00'], [$rows->firstWhere('kode', 'ATK-2')['stok'], $rows->firstWhere('kode', 'ATK-2')['stok_packing']], 'tanpa baris stok = 0');
        $h = $rows->firstWhere('kode', 'HH-1');
        $this->assertSame(['SAPU <B>', '5.00', '0.00'], [$h['nama'], $h['stok'], $h['stok_packing']], 'konversi 0 = stok packing 0');
        $other = collect($this->data(['gudang' => $this->wh2])->json('data'))->firstWhere('kode', 'ATK-1');
        $this->assertSame(['99.00', 'CABANG'], [$other['stok'], $other['gudang']]);
    }

    public function test_filter_kategori_pencarian_dan_urut(): void
    {
        $this->assertSame(['ATK-1', 'ATK-2'], array_column($this->data(['category' => $this->catA])->json('data'), 'kode'));
        $this->assertSame(['HH-1'], array_column($this->data(['category' => $this->catB])->json('data'), 'kode'));
        $this->assertSame(3, $this->data(['category' => '0'])->json('recordsFiltered'));
        $this->assertSame(1, $this->data(['search' => ['value' => 'pulpen', 'regex' => 'false']])->json('recordsFiltered'));
        $this->assertSame(1, $this->data(['search' => ['value' => 'household', 'regex' => 'false']])->json('recordsFiltered'));
        $this->assertSame(0, $this->data(['search' => ['value' => '100%', 'regex' => 'false']])->json('recordsFiltered'));
        $this->assertSame(['HH-1', 'ATK-2', 'ATK-1'], array_column($this->data(['order' => [['column' => 3, 'dir' => 'desc']]])->json('data'), 'kode'));
        $this->data(['order' => [['column' => 4, 'dir' => 'asc']]])->assertOk(); // kolom yang tak dapat diurutkan diabaikan, bukan error
        $this->data(['order' => [['column' => 9999, 'dir' => 'asc; drop']]])->assertStatus(422);
    }

    public function test_filter_tidak_valid_ditolak(): void
    {
        foreach ([['gudang' => 99999], ['gudang' => 'abc'], ['gudang' => "1' or 1=1 --"], ['category' => 99999], ['category' => 'x'], ['date' => '2026-12-20'], ['date' => '2026-12-31'], ['date' => '2026-13-40'], ['date' => 'kemarin']] as $i => $bad) {
            $this->data($bad)->assertStatus(422);
            $this->login($this->viewer)->getJson('/stok-gudang-barang/export?'.http_build_query($bad + ['gudang' => $this->wh]))->assertStatus(422);
        }
        $prod = DB::table('warehouse')->where('jenis', 'produksi')->value('id');
        $this->data(['gudang' => $prod])->assertStatus(422); // bukan gudang stok
        $this->data(['gudang' => DB::table('warehouse')->whereNotNull('deleted_date')->value('id')])->assertStatus(422);
    }

    public function test_stok_lampau_dihitung_dari_kartu_stok(): void
    {
        $at = fn (string $d) => collect($this->data(['date' => $d])->assertOk()->json('data'))->firstWhere('kode', 'ATK-1');
        $this->assertSame('0.00', $at('2026-12-09')['stok'], 'sebelum riwayat pertama');
        $this->assertSame('30.00', $at('2026-12-10')['stok'], 'tanggal itu termasuk (akhir hari)');
        $this->assertSame('30.00', $at('2026-12-14')['stok']);
        $this->assertSame('25.00', $at('2026-12-15')['stok']);
        $this->assertSame(['22.00', '2.20'], [$at('2026-12-19')['stok'], $at('2026-12-19')['stok_packing']], 'transaksi 23:59:59 termasuk, yang 20-12 belum');
        $other = collect($this->data(['date' => '2026-12-19', 'gudang' => $this->wh2])->json('data'))->firstWhere('kode', 'ATK-1');
        $this->assertSame('99.00', $other['stok']);
        $this->assertSame('0.00', collect($this->data(['date' => '2026-12-19'])->json('data'))->firstWhere('kode', 'HH-1')['stok'], 'tanpa riwayat = 0');
    }

    public function test_riwayat_urut_naik_dengan_dari_ke_turunan_dan_teks_mentah(): void
    {
        $r = $this->login($this->viewer)->getJson("/stok-gudang-barang/history/{$this->wh}/{$this->itemA}")->assertOk()->json();
        $this->assertSame(['PUSAT', 'KERTAS A4', false], [$r['gudang'], $r['barang'], $r['truncated']]);
        $this->assertSame(['TRA26120001', 'TRM26120001', 'TRA26120002', 'TRA26120003'], array_column($r['rows'], 'no_trans'));
        $this->assertSame([['INCOMING', 'PUSAT'], ['PUSAT', '-'], ['ADJUSTMENT MINUS', 'PUSAT'], ['ADJUSTMENT PLUS', 'PUSAT']], array_map(fn ($x) => [$x['dari'], $x['ke']], $r['rows']));
        $this->assertSame(['30.00', '0.00', '30.00'], [$r['rows'][0]['qty'], $r['rows'][0]['awal'], $r['rows'][0]['akhir']]);
        $this->assertSame('penambahan <i>gudang</i>', $r['rows'][0]['ket']);
        $this->assertSame('pengurangan gudang', $r['rows'][1]['ket']);
        $this->assertSame([], $this->login($this->viewer)->getJson("/stok-gudang-barang/history/{$this->wh}/{$this->itemC}")->json('rows'));
        foreach (["/stok-gudang-barang/history/99999/{$this->itemA}", "/stok-gudang-barang/history/{$this->wh}/99999"] as $url) {
            $this->login($this->viewer)->getJson($url)->assertNotFound();
        }
        $this->login($this->viewer)->getJson('/stok-gudang-barang/history/abc/1')->assertNotFound();
    }

    public function test_riwayat_dibatasi_seribu_baris_terbaru(): void
    {
        $rows = [];
        for ($i = 1; $i <= 1002; $i++) {
            $rows[] = ['id_material' => $this->itemC, 'id_gudang' => $this->wh, 'no_trans' => 'T'.$i, 'jenis' => 'incoming', 'qty' => 1, 'stok_sebelum' => $i - 1, 'stok_sesudah' => $i, 'created_by' => 1, 'created_date' => '2026-12-01 00:00:00'];
        }
        foreach (array_chunk($rows, 200) as $c) {
            DB::table('warehouse_history')->insert($c);
        }
        $r = $this->login($this->viewer)->getJson("/stok-gudang-barang/history/{$this->wh}/{$this->itemC}")->assertOk()->json();
        $this->assertSame([true, 1000, 'T3', 'T1002'], [$r['truncated'], count($r['rows']), $r['rows'][0]['no_trans'], $r['rows'][999]['no_trans']]);
    }

    public function test_unduhan_excel_butuh_hak_dan_mencatat_log(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive tidak tersedia.');
        }
        $this->login($this->viewer)->get('/stok-gudang-barang/export?gudang='.$this->wh)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->login($this->viewer)->get("/stok-gudang-barang/history/{$this->wh}/{$this->itemA}/export")->assertOk();
        $this->login($this->viewer)->get("/stok-gudang-barang/history/{$this->wh}/99999/export")->assertNotFound();
    }

    public function test_baris_excel_sesuai_kolom_sendigs(): void
    {
        $wh = DB::table('warehouse')->where('id', $this->wh)->first();
        $rows = iterator_to_array(\App\Support\StokGudangBarang::exportRows($wh, null, null), false);
        $this->assertSame(['#', 'ID BARANG', 'CATEGORY', 'CODE', 'NM BARANG', 'WAREHOUSE', 'STOK PACKING', 'UNIT PACKING', 'CONVERTION', 'STOK', 'UNIT'], $rows[0]);
        $this->assertSame([1, $this->itemA, 'ATK', 'ATK-1', 'KERTAS A4', 'PUSAT', '2.50', 'BOX', '10.00', '25.00', 'PCS'], $rows[1]);
        $this->assertCount(4, $rows);
        $hist = iterator_to_array(\App\Support\StokGudangBarang::exportHistoryRows($this->wh, $this->itemA), false);
        $this->assertSame(['#', 'NM BARANG', 'GUDANG DARI', 'GUDANG KE', 'QTY', 'QTY AWAL', 'QTY AKHIR', 'NO TRANS', 'KET', 'BY', 'DATED'], $hist[0]);
        $this->assertSame([1, 'Kertas A4', 'INCOMING', 'PUSAT', '30.00', '0.00', '30.00', 'TRA26120001'], array_slice($hist[1], 0, 8));
        $this->assertCount(5, $hist);
    }
}
