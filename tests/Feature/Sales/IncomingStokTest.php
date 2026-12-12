<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Incoming Stok (RE modul incoming_stok Sendigs): penerimaan barang stok dari Kasbon dan Pembelian Cash (PR stok), stok bertambah, kartu stok, HPP moving average.
 * Kasus yang di Sendigs lolos (endpoint tanpa izin, qty melebihi sisa, barang dan harga dari klien, stok barang lain dikreditkan, tulis stok tanpa kunci) diuji sebagai penolakan.
 */
class IncomingStokTest extends MasterTestCase
{
    private User $maker;

    private User $viewer;

    private int $cat;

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
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $mk = fn (string $code, string $name, int $konv) => DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_unit' => $unit, 'id_unit_gudang' => $box, 'konversi' => $konv, 'status' => '1',
            'price_ref_use' => 1000, 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk('ATK-1', 'Kertas A4', 10);
        $this->itemB = $mk('ATK-2', 'Pulpen', 1);
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $this->whOff = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Mati', 'jenis' => 'stok', 'status' => 'N']);
        $this->whProd = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Produksi', 'jenis' => 'produksi', 'status' => 'Y']);
        $this->maker = $this->account('is_maker');
        $this->viewer = $this->account('is_viewer');
        $this->grant($this->maker, 'incoming_stok', 'lihat', 'tambah');
        $this->grant($this->viewer, 'incoming_stok', 'lihat');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    /** PR Stok Disetujui; metode 3 = Cash, 2 = Kasbon. Kertas qty 5 harga 2.000, Pulpen qty 3 harga 900 (Pulpen ditolak bila $rejectB). @return array{int,int,int} id header, detail A, detail B */
    private function pr(string $metode, bool $rejectB = false, array $o = []): array
    {
        static $n = 0;
        $n++;
        $id = DB::table('pr_stok_header')->insertGetId($o + ['no_pengajuan' => 'P2612'.$n, 'no_pr' => 'PR2612'.$n, 'id_category' => $this->cat, 'tgl_pr' => '2026-12-18', 'tgl_dibutuhkan' => '2027-01-20', 'tingkat_pr' => 'normal',
            'qty_propose' => 8, 'nilai_budget' => 1, 'nilai_pengajuan' => 1, 'no_rev' => 0, 'app_by' => 1, 'app_date' => now(), 'metode_pembelian' => $metode, 'created_by' => 1, 'created_date' => now()]);
        $a = DB::table('pr_stok_detail')->insertGetId(['id_pr_stok' => $id, 'id_barang' => $this->itemA, 'qty' => 5, 'harga' => 2000, 'status_app' => 'Y']);
        $b = DB::table('pr_stok_detail')->insertGetId(['id_pr_stok' => $id, 'id_barang' => $this->itemB, 'qty' => 3, 'harga' => 900, 'status_app' => $rejectB ? 'D' : 'Y']);

        return [$id, $a, $b];
    }

    /** Kasbon stok Approved dari PR $pr (baris sama dengan PR). @return array{int,int,int} id kasbon, detail A, detail B */
    private function kasbon(array $pr, string $phase = 'disetujui', string $jenis = 'stok'): array
    {
        static $k = 0;
        $k++;
        $id = DB::table('kasbon_pr')->insertGetId(['no_doc' => 'KS-2026-'.str_pad((string) $k, 5, '0', STR_PAD_LEFT), 'jenis_pr' => $jenis, 'id_pr' => $pr[0], 'no_pr' => 'PR', 'tgl_doc' => '2026-12-19', 'keperluan' => 'x', 'keterangan' => 'x',
            'nominal' => 13600, 'nilai_pr' => 13600, 'bank' => 'BCA', 'no_rekening' => '1', 'nama_rekening' => 'x', 'phase' => $phase, 'created_by' => 1, 'created_date' => now()]);
        $a = DB::table('kasbon_pr_detail')->insertGetId(['id_kasbon' => $id, 'ref_detail_id' => $pr[1], 'nm_barang' => 'Kertas A4', 'qty' => 5, 'unit' => 'Pcs', 'harga' => 2000, 'total' => 10000]);
        $b = DB::table('kasbon_pr_detail')->insertGetId(['id_kasbon' => $id, 'ref_detail_id' => $pr[2], 'nm_barang' => 'Pulpen', 'qty' => 3, 'unit' => 'Pcs', 'harga' => 900, 'total' => 2700]);

        return [$id, $a, $b];
    }

    private function body(string $sumber, int $doc, array $items, array $o = []): array
    {
        return $o + ['sumber' => $sumber, 'id_dokumen' => $doc, 'tanggal' => '2026-12-20', 'id_gudang' => $this->wh, 'pic' => 'Budi', 'note' => 'ok', 'items' => $items];
    }

    private function receive(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->post('/incoming-stok', $body);
    }

    private function stock(int $item, ?int $wh = null): float
    {
        return (float) DB::table('warehouse_stock')->where('id_material', $item)->where('id_gudang', $wh ?? $this->wh)->value('qty_stock');
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        foreach (['warehouse_adjustment', 'warehouse_adjustment_detail', 'warehouse_history', 'tr_cost_book'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertTrue(Schema::hasColumn('warehouse_stock', 'incoming'));
        $m = DB::table('ms_menu')->where('kode', 'incoming_stok')->first();
        $this->assertSame(['/incoming-stok', 13], [$m->link, (int) $m->kelompok]);
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Warehouse Stock', config('navigation-groups.m_non_operation')[13]);
        (require base_path('database/migrations/2026_12_31_090000_incoming_stok.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'incoming_stok')->count(), 'idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $pr = $this->pr('3');
        $this->receive($this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1']]))->assertSessionHasNoErrors();
        $kode = DB::table('warehouse_adjustment')->value('kode_trans');
        $as = $this->login($this->account('is_nobody'));
        foreach (['/incoming-stok', '/incoming-stok/data', '/incoming-stok/create', '/incoming-stok/sumber/cash', "/incoming-stok/sumber/cash/{$pr[0]}", "/incoming-stok/{$kode}", "/incoming-stok/{$kode}/print"] as $url) {
            $as->get($url)->assertForbidden();
        }
        $as->post('/incoming-stok', $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1']]))->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/incoming-stok')->assertOk();
        $v->get("/incoming-stok/{$kode}")->assertOk();
        $v->get('/incoming-stok/create')->assertForbidden();
        $v->get('/incoming-stok/sumber/cash')->assertForbidden();
        $v->post('/incoming-stok', $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1']]))->assertForbidden();
        $this->assertSame(1, DB::table('warehouse_adjustment')->count());
    }

    public function test_dokumen_layak_hanya_yang_disetujui_dan_bersisa(): void
    {
        $cash = $this->pr('3');
        $kas = $this->pr('2');
        $this->pr('3', false, ['app_by' => null]); // belum disetujui
        $this->pr('3', false, ['closed_date' => now()]); // ditutup
        $this->pr('1'); // metode PO
        $k = $this->kasbon($kas);
        $this->kasbon($this->pr('2'), 'menunggu_finance');
        $this->kasbon($this->pr('2'), 'disetujui', 'asset');
        $as = fn () => $this->login($this->maker);
        $this->assertSame([$cash[0]], array_column($as()->getJson('/incoming-stok/sumber/cash')->assertOk()->json('data'), 'id'));
        $this->assertSame([$k[0]], array_column($as()->getJson('/incoming-stok/sumber/kasbon')->assertOk()->json('data'), 'id'));
        $as()->getJson('/incoming-stok/sumber/lain')->assertNotFound();
        $lines = $as()->getJson("/incoming-stok/sumber/cash/{$cash[0]}")->json('data');
        $this->assertSame([[$cash[1], '5', '2000'], [$cash[2], '3', '900']], array_map(fn ($l) => [$l['id'], $l['sisa'], $l['harga']], $lines));
        $kl = $as()->getJson("/incoming-stok/sumber/kasbon/{$k[0]}")->json('data');
        $this->assertSame([$k[1], $k[2]], array_column($kl, 'id'));
        // PR dengan baris ditolak: hanya baris disetujui
        $rej = $this->pr('3', true);
        $this->assertSame([$rej[1]], array_column($as()->getJson("/incoming-stok/sumber/cash/{$rej[0]}")->json('data'), 'id'));
    }

    public function test_terima_cash_menambah_stok_kartu_stok_dan_cost_book(): void
    {
        $pr = $this->pr('3');
        $this->receive($this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '2', 'keterangan' => 'dus 1'], ['id' => $pr[2], 'qty' => '3']]))->assertSessionHasNoErrors();
        $h = DB::table('warehouse_adjustment')->first();
        $this->assertSame(['TRA26120001', 'incoming stok', 'cash', $this->wh, 'Budi', 23.0], [$h->kode_trans, $h->category, $h->sumber, (int) $h->id_gudang_ke, $h->pic, (float) $h->jumlah_mat]); // 2x10 + 3x1
        $this->assertSame([20.0, 3.0], [$this->stock($this->itemA), $this->stock($this->itemB)]); // konversi diterapkan sekali
        $hist = DB::table('warehouse_history')->orderBy('id')->get();
        $this->assertSame([[0.0, 20.0], [0.0, 3.0]], $hist->map(fn ($r) => [(float) $r->stok_sebelum, (float) $r->stok_sesudah])->all());
        $cb = DB::table('tr_cost_book')->where('id_material', $this->itemA)->first();
        $this->assertSame(['CBO-2026-12-000001', 4000.0, 200.0, 4000.0], [$cb->no_costbook, (float) $cb->value_transaksi, (float) $cb->costbook, (float) $cb->value_neraca]); // 2 x 2000 / 20
        $this->assertSame(1, DB::table('warehouse_adjustment_detail')->where('keterangan', 'dus 1')->count());
        // penerimaan kedua: moving average
        $this->receive($this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '3']]))->assertSessionHasNoErrors();
        $this->assertSame('TRA26120002', DB::table('warehouse_adjustment')->orderByDesc('id')->value('kode_trans'));
        $this->assertSame(50.0, $this->stock($this->itemA));
        $cb2 = DB::table('tr_cost_book')->where('id_material', $this->itemA)->orderByDesc('id')->first();
        $this->assertSame([10000.0, 200.0], [(float) $cb2->value_neraca, (float) $cb2->costbook]); // (4000 + 6000) / 50
        $left = $this->login($this->maker)->getJson("/incoming-stok/sumber/cash/{$pr[0]}")->json('data');
        $this->assertSame([], $left); // Kertas (2 + 3) dan Pulpen (3) sudah penuh
    }

    public function test_terima_kasbon_dan_dokumen_hilang_setelah_penuh(): void
    {
        $pr = $this->pr('2');
        $k = $this->kasbon($pr);
        $this->receive($this->body('kasbon', $k[0], [['id' => $k[1], 'qty' => '5'], ['id' => $k[2], 'qty' => '3']]))->assertSessionHasNoErrors();
        $this->assertSame([50.0, 3.0], [$this->stock($this->itemA), $this->stock($this->itemB)]);
        $this->assertSame([], $this->login($this->maker)->getJson('/incoming-stok/sumber/kasbon')->json('data'));
        $this->receive($this->body('kasbon', $k[0], [['id' => $k[1], 'qty' => '1']]))->assertSessionHasErrors('items');
    }

    public function test_validasi_menolak_tanpa_mengubah_data(): void
    {
        $pr = $this->pr('3');
        $other = $this->pr('3');
        $ok = [['id' => $pr[1], 'qty' => '1']];
        $bad = [
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '6']]), // melebihi sisa
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '-1']]),
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1e2']]),
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '0']]), // semua nol = tidak ada barang
            $this->body('cash', $pr[0], []),
            $this->body('cash', $pr[0], [['id' => $other[1], 'qty' => '1']]), // barang milik dokumen lain
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1'], ['id' => $pr[1], 'qty' => '1']]),
            $this->body('cash', $pr[0], $ok, ['id_gudang' => $this->whOff]),
            $this->body('cash', $pr[0], $ok, ['id_gudang' => $this->whProd]),
            $this->body('cash', $pr[0], $ok, ['id_gudang' => 99999]),
            $this->body('cash', $pr[0], $ok, ['pic' => ' ']),
            $this->body('cash', $pr[0], $ok, ['tanggal' => '2026-12-21']),
            $this->body('cash', $pr[0], $ok, ['tanggal' => '2026-10-01']),
            $this->body('cash', $pr[0], $ok, ['tanggal' => '2026-13-40']),
            $this->body('cash', 99999, $ok),
            $this->body('lain', $pr[0], $ok),
            $this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1'], ['id' => $pr[2], 'qty' => '4']]), // baris kedua melebihi: seluruhnya batal
        ];
        foreach ($bad as $i => $b) {
            $this->receive($b)->assertSessionHasErrors(null, null, 'kasus '.$i);
        }
        $this->assertSame([0, 0, 0, 0], [DB::table('warehouse_adjustment')->count(), DB::table('warehouse_history')->count(), DB::table('tr_cost_book')->count(), DB::table('warehouse_stock')->count()]);
        // harga dan nama dari klien diabaikan
        $this->receive($this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '1', 'harga' => '1', 'nama' => 'X', 'id_material' => $this->itemB]]))->assertSessionHasNoErrors();
        $this->assertSame([2000.0, 'Kertas A4', $this->itemA], [(float) DB::table('warehouse_adjustment_detail')->value('harga'), DB::table('warehouse_adjustment_detail')->value('nm_material'), (int) DB::table('warehouse_adjustment_detail')->value('id_material')]);
    }

    public function test_dua_baris_material_sama_pada_dua_dokumen_memakai_stok_terbaru(): void
    {
        $p1 = $this->pr('3');
        $p2 = $this->pr('3');
        $this->receive($this->body('cash', $p1[0], [['id' => $p1[1], 'qty' => '5']]))->assertSessionHasNoErrors(); // 50 pcs @ 200
        DB::table('pr_stok_detail')->where('id', $p2[1])->update(['harga' => 3000]);
        $this->receive($this->body('cash', $p2[0], [['id' => $p2[1], 'qty' => '5']]))->assertSessionHasNoErrors();
        $this->assertSame(100.0, $this->stock($this->itemA));
        $cb = DB::table('tr_cost_book')->orderByDesc('id')->first();
        $this->assertSame([25000.0, 250.0], [(float) $cb->value_neraca, (float) $cb->costbook]); // (10000 + 15000) / 100
        $hist = DB::table('warehouse_history')->orderByDesc('id')->first();
        $this->assertSame([50.0, 100.0], [(float) $hist->stok_sebelum, (float) $hist->stok_sesudah]);
    }

    public function test_daftar_detail_cetak_dan_teks_aman(): void
    {
        $pr = $this->pr('3');
        $this->receive($this->body('cash', $pr[0], [['id' => $pr[1], 'qty' => '2', 'keterangan' => '<b>x</b>']], ['pic' => '<script>1</script>']))->assertSessionHasNoErrors();
        $kode = DB::table('warehouse_adjustment')->value('kode_trans');
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, 10));
        $q = http_build_query(['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols, 'order' => [], 'search' => ['value' => '', 'regex' => 'false']]);
        $row = $this->login($this->viewer)->getJson('/incoming-stok/data?'.$q)->assertOk()->assertJsonPath('recordsTotal', 1)->json('data.0');
        $this->assertSame([$kode, '<script>1</script>', 'Pusat', '20'], [$row['kode_trans'], $row['pic'], $row['gudang'], $row['qty']]);
        $this->login($this->viewer)->getJson('/incoming-stok/data?'.str_replace('search%5Bvalue%5D=', 'search%5Bvalue%5D=ZZZ', $q))->assertJsonPath('recordsFiltered', 0);
        $d = $this->login($this->viewer)->getJson("/incoming-stok/{$kode}")->assertOk()->json();
        $this->assertSame([$kode, 'Kertas A4', '2', '<b>x</b>'], [$d['kode_trans'], $d['items'][0]['nama'], $d['items'][0]['qty'], $d['items'][0]['keterangan']]);
        $this->login($this->viewer)->getJson('/incoming-stok/TRA99999999')->assertNotFound();
        $this->login($this->viewer)->get("/incoming-stok/{$kode}/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->login($this->viewer)->get('/incoming-stok/TRA99999999/print')->assertNotFound();
        $this->login($this->maker)->get('/incoming-stok/create')->assertOk()->assertInertia(fn ($p) => $p->has('warehouses', 1)->where('warehouses.0.nama', 'Pusat'));
    }
}
