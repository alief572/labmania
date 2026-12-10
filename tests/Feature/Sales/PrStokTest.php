<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\PrStok;
use App\Support\PrStokPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * PR Stok dan Approval PR Stok Management (fr-nfr-pr-stok.md). Perilaku mengikuti RE request_pr_stok / app_pr_stock Sendigs; celah Sendigs yang lolos lewat
 * pemanggilan langsung (izin, kepemilikan, batas propose, nilai dari klien, PR dobel, approval berulang) di sini diuji sebagai penolakan.
 */
class PrStokTest extends MasterTestCase
{
    private int $cat;

    private int $catOther;

    private int $a;

    private int $b;

    private int $noBudget;

    private int $zeroKonversi;

    private int $other;

    private int $wh;

    private User $root;

    private User $staf;

    private User $staf2;

    private User $mgr;

    private User $closer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 18)->startOfDay());
        foreach (['2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->catOther = DB::table('accessories_category')->insertGetId(['nm_category' => 'Kebersihan']);
        $mk = fn (array $o) => DB::table('accessories')->insertGetId($o + ['id_category' => $this->cat, 'id_unit' => $unit, 'id_unit_gudang' => $box, 'konversi' => 10, 'status' => '1', 'price_ref_use' => 1000]);
        $this->a = $mk(['id_stock' => 'ATK-1', 'stock_name' => 'Kertas A4', 'price_ref_use' => 50000, 'no_coa' => '6101-01-01', 'nm_coa' => 'Biaya ATK']);
        $this->b = $mk(['id_stock' => 'ATK-2', 'stock_name' => 'Pulpen', 'price_ref_use' => 2000]);
        $this->noBudget = $mk(['id_stock' => 'ATK-3', 'stock_name' => 'Spidol']);
        $this->zeroKonversi = $mk(['id_stock' => 'ATK-4', 'stock_name' => 'Lakban', 'konversi' => 0]);
        $this->other = $mk(['id_stock' => 'CLN-1', 'stock_name' => 'Sabun', 'id_category' => $this->catOther]);
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $wh2 = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Cabang', 'jenis' => 'stok', 'status' => 'Y']);
        $off = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Mati', 'jenis' => 'stok', 'status' => 'N']);
        // Budget: Kertas A4 dibutuhkan 10 di Pusat + 5 di Cabang (jumlah 15, Max = ceil(22.5) = 23), harga budget 45.000 menimpa harga master; Pulpen 20 (Max 30), harga budget 0 -> harga master.
        foreach ([[$this->wh, 'BUD2612001', [$this->a => [10, 45000], $this->b => [20, 0]]], [$wh2, 'BUD2612002', [$this->a => [5, 45000]]]] as [$w, $code, $items]) {
            DB::table('budget_rutin_header')->insert(['code_budget' => $code, 'id_warehouse' => $w, 'tanggal' => '2026-12-01', 'rev' => 1]);
            foreach ($items as $id => [$qty, $price]) {
                DB::table('budget_rutin_detail')->insert(['code_budget' => $code, 'id_barang' => $id, 'kebutuhan_month' => $qty, 'price_reference' => $price, 'total_price' => $qty * $price]);
            }
        }
        DB::table('warehouse_stock')->insert([['id_material' => $this->a, 'id_gudang' => $this->wh, 'qty_stock' => 4], ['id_material' => $this->a, 'id_gudang' => $wh2, 'qty_stock' => 1],
            ['id_material' => $this->a, 'id_gudang' => $off, 'qty_stock' => 100]]);
        $this->root = $this->admin();
        $this->staf = $this->account('staf_stok');
        $this->staf2 = $this->account('staf_dua');
        $this->mgr = $this->account('mgr_stok');
        $this->closer = $this->account('closer_stok');
        foreach ([$this->staf, $this->staf2] as $u) {
            $this->grant($u, 'pr_stok', 'lihat', 'tambah', 'ubah');
        }
        $this->grant($this->mgr, 'approval_pr_stok_management', 'lihat', 'approve');
        $this->grant($this->closer, 'pr_stok', 'lihat', 'tambah', 'hapus');
        $this->grant($this->staf2, 'pr_stok', 'hapus');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function payload(array $over = []): array
    {
        return $over + ['id_category' => $this->cat, 'tingkat_pr' => 'normal', 'tgl_dibutuhkan' => '2027-01-20', 'items' => [['id_barang' => $this->a, 'qty' => '10', 'note' => 'urgent kantor'], ['id_barang' => $this->b, 'qty' => '5']]];
    }

    private function make(User $by, array $over = []): object
    {
        $this->login($by)->post('/pr-stok', $this->payload($over))->assertSessionHasNoErrors()->assertRedirect('/pr-stok');

        return DB::table('pr_stok_header')->orderByDesc('id')->first();
    }

    private function detail(object $pr, int $barang): object
    {
        return DB::table('pr_stok_detail')->where('id_pr_stok', $pr->id)->where('id_barang', $barang)->first();
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        foreach (['pr_stok_header', 'pr_stok_detail', 'warehouse_stock'] as $t) {
            $this->assertTrue(Schema::hasTable($t));
        }
        $this->assertSame(['approve', 'lihat'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'approval_pr_stok_management')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['hapus', 'lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'pr_stok')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
    }

    public function test_status_dan_progress_diturunkan_dari_kolom(): void
    {
        $row = fn (array $o = []) => (object) ($o + ['closed_date' => null, 'tolak_by' => null, 'app_by' => null, 'alasan_tolak' => null]);
        $this->assertSame('menunggu_management', PrStok::status($row()));
        $this->assertSame('disetujui', PrStok::status($row(['app_by' => 1])));
        $this->assertSame('ditolak', PrStok::status($row(['tolak_by' => 1])));
        $this->assertSame('ditutup', PrStok::status($row(['app_by' => 1, 'closed_date' => '2026-12-18'])));
        $this->assertTrue(PrStok::editable($row(['tolak_by' => 1])));
        $this->assertFalse(PrStok::editable($row(['app_by' => 1])));
        $p = PrStok::progress($row());
        $this->assertSame([1, 'active', 'Menunggu Approval — Direktur'], [$p['stage'], $p['state'], $p['text']]);
        $p = PrStok::progress($row(['tolak_by' => 1, 'alasan_tolak' => 'Tidak perlu']));
        $this->assertSame([1, 'reject', 'Tidak perlu'], [$p['stage'], $p['state'], $p['reason']]);
        $p = PrStok::progress($row(['app_by' => 1]));
        $this->assertSame([2, 'Menentukan Metode Pembelian'], [$p['stage'], $p['text']]);
        $this->assertSame(['done', 'active'], array_column($p['stages'], 'state'));
    }

    public function test_reorder_menghitung_kebutuhan_stok_max_dan_default_dari_server(): void
    {
        $rows = collect($this->login($this->staf)->getJson("/pr-stok/reorder/{$this->cat}")->assertOk()->json('items'))->keyBy('id');
        // Kertas A4: kebutuhan 15, stok 4+1 (gudang nonaktif tidak dihitung), Max ceil(22.5)=23, default ceil(22.5-5)=18.
        $this->assertEquals(['15', '5', '23', '18', '45000.00', 'PCS', 'BOX'], [$rows[$this->a]['kebutuhan'], $rows[$this->a]['stok'], $rows[$this->a]['max'], $rows[$this->a]['default'], $rows[$this->a]['harga'], $rows[$this->a]['satuan'], $rows[$this->a]['packing']]);
        $this->assertEquals(['20', '0', '30', '30', '2000.00'], [$rows[$this->b]['kebutuhan'], $rows[$this->b]['stok'], $rows[$this->b]['max'], $rows[$this->b]['default'], $rows[$this->b]['harga']]);
        $this->assertSame(['0', '0'], [$rows[$this->noBudget]['max'], $rows[$this->noBudget]['default']]);
        $this->assertArrayNotHasKey($this->other, $rows->all());
        $this->login($this->staf)->getJson('/pr-stok/reorder/9999')->assertNotFound();
    }

    public function test_buat_pr_menerbitkan_nomor_dan_menghitung_semua_angka_di_server(): void
    {
        $pr = $this->make($this->staf, ['nilai_budget' => '1', 'nilai_pengajuan' => '1', 'qty_propose' => '1']);
        $this->assertSame(['P261200001', 'PR261200001', 'normal', '2027-01-20', 0], [$pr->no_pengajuan, $pr->no_pr, $pr->tingkat_pr, $pr->tgl_dibutuhkan, (int) $pr->no_rev]);
        // Pengajuan: 10 x 45.000 + 5 x 2.000 = 460.000; Budget: 15 x 45.000 + 20 x 2.000 = 715.000 (Spidol dan Lakban tanpa kebutuhan = 0).
        $this->assertEquals([15, 460000, 715000], [$pr->qty_propose, $pr->nilai_pengajuan, $pr->nilai_budget]);
        $a = $this->detail($pr, $this->a);
        $this->assertEquals([10, 1, 45000, 15, 5, 'N', 'urgent kantor'], [$a->qty, $a->qty_pack, $a->harga, $a->kebutuhan, $a->stok, $a->status_app, $a->note]);
        $this->assertEquals([5, 0.5, 2000], [$this->detail($pr, $this->b)->qty, $this->detail($pr, $this->b)->qty_pack, $this->detail($pr, $this->b)->harga]);
        $this->assertSame(0, DB::table('accessories')->whereNotNull('request')->count(), 'draf tidak ditulis ke master barang');
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'PR261200001')->first());
        $this->assertSame('P261200002', $this->make($this->staf)->no_pengajuan);
    }

    public function test_validasi_propose_batas_max_dan_barang(): void
    {
        $bad = fn (array $items) => tap($this->login($this->staf)->post('/pr-stok', $this->payload(['items' => $items])), fn ($r) => $r->assertSessionHasErrors('items'));
        $bad([['id_barang' => $this->a, 'qty' => '24']]);
        $bad([['id_barang' => $this->noBudget, 'qty' => '1']]);
        $bad([['id_barang' => $this->other, 'qty' => '1']]);
        $bad([['id_barang' => $this->a, 'qty' => '1'], ['id_barang' => $this->a, 'qty' => '2']]);
        $bad([['id_barang' => $this->a, 'qty' => 'abc']]);
        $bad([['id_barang' => $this->a, 'qty' => '-1']]);
        $bad([['id_barang' => $this->a, 'qty' => '0'], ['id_barang' => $this->b, 'qty' => '']]);
        $bad([]);
        DB::table('accessories')->where('id', $this->b)->update(['status' => '0']);
        $bad([['id_barang' => $this->b, 'qty' => '1']]);
        $this->assertSame(0, DB::table('pr_stok_header')->count());
        $this->login($this->staf)->post('/pr-stok', $this->payload(['tingkat_pr' => 'sangat']))->assertSessionHasErrors('tingkat_pr');
        $this->login($this->staf)->post('/pr-stok', $this->payload(['tgl_dibutuhkan' => '2027-02-30']))->assertSessionHasErrors('tgl_dibutuhkan');
        $this->login($this->staf)->post('/pr-stok', $this->payload(['id_category' => 0]))->assertSessionHasErrors('id_category');
        // Batas Max tepat 23 diizinkan; konversi 0 ditolak (HTTP 500 di Sendigs).
        $this->login($this->staf)->post('/pr-stok', $this->payload(['items' => [['id_barang' => $this->a, 'qty' => '23']]]))->assertSessionHasNoErrors();
        DB::table('budget_rutin_detail')->insert(['code_budget' => 'BUD2612001', 'id_barang' => $this->zeroKonversi, 'kebutuhan_month' => 10, 'price_reference' => 0, 'total_price' => 0]);
        $this->login($this->staf)->post('/pr-stok', $this->payload(['items' => [['id_barang' => $this->zeroKonversi, 'qty' => '1']]]))->assertSessionHasErrors('items');
        $this->assertSame(1, DB::table('pr_stok_header')->count());
    }

    public function test_izin_per_endpoint_dan_kepemilikan(): void
    {
        $nobody = $this->account('nobody');
        $pr = $this->make($this->staf);
        foreach (['/pr-stok', '/pr-stok/create', "/pr-stok/{$pr->id}", "/pr-stok/{$pr->id}/edit", "/pr-stok/{$pr->id}/print", '/pr-stok/approval', "/pr-stok/reorder/{$this->cat}"] as $url) {
            $this->login($nobody)->get($url)->assertForbidden();
        }
        $this->login($nobody)->post('/pr-stok', $this->payload())->assertForbidden();
        $this->login($this->mgr)->get('/pr-stok')->assertForbidden();
        $this->login($this->staf2)->get("/pr-stok/{$pr->id}")->assertForbidden();
        $this->login($this->staf2)->get("/pr-stok/{$pr->id}/edit")->assertForbidden();
        $this->login($this->staf2)->put("/pr-stok/{$pr->id}", $this->payload())->assertForbidden();
        $this->login($this->mgr)->get("/pr-stok/{$pr->id}")->assertOk();
        $this->login($this->staf)->post("/pr-stok/{$pr->id}/close", ['alasan' => 'x'])->assertForbidden();
        $this->login($this->staf)->post("/pr-stok/{$pr->id}/setuju")->assertForbidden();
        $this->assertSame(0, DB::table('pr_stok_header')->whereNotNull('closed_date')->count());
    }

    public function test_alur_approve_sebagian_lalu_edit_ditolak_dan_setelah_disetujui(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/setuju", ['setuju' => [$this->a], 'catatan' => 'ok'])->assertSessionHasNoErrors()->assertRedirect('/pr-stok/approval');
        $fresh = DB::table('pr_stok_header')->find($pr->id);
        $this->assertSame([$this->mgr->id_user, 'ok'], [(int) $fresh->app_by, $fresh->catatan_app]);
        $this->assertSame(['Y', 'D'], [$this->detail($pr, $this->a)->status_app, $this->detail($pr, $this->b)->status_app]);
        // Approval berulang dan edit setelah disetujui ditolak.
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/setuju", ['setuju' => [$this->a]])->assertSessionHasErrors('status');
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/tolak", ['alasan' => 'x'])->assertSessionHasErrors('status');
        $this->login($this->staf)->put("/pr-stok/{$pr->id}", $this->payload())->assertSessionHasErrors('status');
        $this->login($this->staf)->get("/pr-stok/{$pr->id}/edit")->assertStatus(422);
        $this->assertNotNull(DB::table('logs')->where('ref_no', $pr->no_pr)->where('action', 'Approve')->first());
    }

    public function test_tolak_butuh_alasan_lalu_pembuat_edit_dan_ajukan_ulang(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/tolak", ['alasan' => '  '])->assertSessionHasErrors('alasan');
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/tolak", ['alasan' => 'Stok masih cukup'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', PrStok::status(DB::table('pr_stok_header')->find($pr->id)));
        $this->assertSame(['N', 'N'], [$this->detail($pr, $this->a)->status_app, $this->detail($pr, $this->b)->status_app]);
        $this->login($this->staf)->get("/pr-stok/{$pr->id}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('PrStok/Form')->where('pr.no_pr', $pr->no_pr)->has('saved', 2));
        $this->login($this->staf)->put("/pr-stok/{$pr->id}", ['tingkat_pr' => 'urgent', 'tgl_dibutuhkan' => '2027-02-01', 'items' => [['id_barang' => $this->a, 'qty' => '3']]])
            ->assertSessionHasNoErrors()->assertRedirect('/pr-stok');
        $fresh = DB::table('pr_stok_header')->find($pr->id);
        $this->assertSame(['menunggu_management', 'urgent', 1, 1, null, null], [PrStok::status($fresh), $fresh->tingkat_pr, (int) $fresh->no_rev, DB::table('pr_stok_detail')->where('id_pr_stok', $pr->id)->count(), $fresh->tolak_by, $fresh->alasan_tolak]);
        $this->assertEquals([3, 135000], [$fresh->qty_propose, $fresh->nilai_pengajuan]);
    }

    public function test_approve_butuh_minimal_satu_barang_valid_dan_pembuat_tidak_boleh_memproses_sendiri(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/setuju", ['setuju' => []])->assertSessionHasErrors('setuju');
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/setuju", ['setuju' => [$this->other]])->assertSessionHasErrors('setuju');
        $this->assertNull(DB::table('pr_stok_header')->where('id', $pr->id)->value('app_by'));
        $self = $this->account('self_mgr');
        $this->grant($self, 'pr_stok', 'lihat', 'tambah');
        $this->grant($self, 'approval_pr_stok_management', 'lihat', 'approve');
        $own = $this->make($self);
        $this->login($self)->post("/pr-stok/{$own->id}/setuju", ['setuju' => [$this->a]])->assertSessionHasErrors('pembuat');
        $this->login($this->root)->post("/pr-stok/{$own->id}/setuju", ['setuju' => [$this->a]])->assertSessionHasNoErrors();
    }

    public function test_barang_di_pr_stok_aktif_tidak_bisa_dihapus_dari_stock_master(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->root)->delete("/master/stock-master/{$this->a}")->assertSessionHasErrors('id');
        $this->assertNull(DB::table('accessories')->where('id', $this->a)->value('deleted_date'));
        $this->login($this->root)->delete("/master/stock-master/{$this->other}")->assertSessionHasNoErrors();
        $this->login($this->root)->post("/pr-stok/{$pr->id}/close", ['alasan' => 'batal'])->assertSessionHasNoErrors();
        $this->login($this->root)->delete("/master/stock-master/{$this->a}")->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('accessories')->where('id', $this->a)->value('deleted_date'));
    }

    public function test_close_butuh_izin_dan_alasan_serta_hilang_dari_daftar(): void
    {
        $pr = $this->make($this->closer);
        $this->login($this->staf2)->post("/pr-stok/{$pr->id}/close", ['alasan' => 'bukan milik'])->assertForbidden();
        $this->login($this->closer)->post("/pr-stok/{$pr->id}/close", ['alasan' => ' '])->assertSessionHasErrors('alasan');
        $this->login($this->closer)->post("/pr-stok/{$pr->id}/close", ['alasan' => 'Salah input'])->assertSessionHasNoErrors()->assertRedirect('/pr-stok');
        $c = DB::table('pr_stok_header')->find($pr->id);
        $this->assertSame(['ditutup', 'Salah input', $this->closer->id_user], [PrStok::status($c), $c->alasan_close, (int) $c->closed_by]);
        $this->login($this->closer)->post("/pr-stok/{$pr->id}/close", ['alasan' => 'lagi'])->assertSessionHasErrors('status');
        $this->assertNotContains($pr->id, $this->ids($this->root, '/pr-stok/data'));
        $this->assertNotContains($pr->id, $this->ids($this->mgr, '/pr-stok/approval/data'));
    }

    private function ids(User $by, string $url): array
    {
        return array_map('intval', array_column($this->login($by)->getJson($url.'?draw=1&start=0&length=25')->assertOk()->json('data'), 'id'));
    }

    public function test_visibilitas_daftar_dan_antrean(): void
    {
        $mine = $this->make($this->staf);
        $theirs = $this->make($this->staf2, ['tingkat_pr' => 'urgent']);
        $this->assertSame([$mine->id], $this->ids($this->staf, '/pr-stok/data'));
        $this->assertSame([$theirs->id, $mine->id], $this->ids($this->root, '/pr-stok/data'), 'Urgent lebih dulu');
        $this->assertSame([$theirs->id, $mine->id], $this->ids($this->mgr, '/pr-stok/approval/data'));
        $this->login($this->mgr)->post("/pr-stok/{$mine->id}/setuju", ['setuju' => [$this->a]])->assertSessionHasNoErrors();
        $this->assertSame([$theirs->id], $this->ids($this->mgr, '/pr-stok/approval/data'));
        $row = $this->login($this->staf)->getJson('/pr-stok/data?draw=1&start=0&length=25')->json('data.0');
        $this->assertSame(['disetujui', 2], [$row['status'], $row['progress']['stage']]);
        $this->assertSame(['KERTAS A4 — 1 BOX', 'PULPEN — 0.5 BOX'], $row['items']);
    }

    /** DataTables mengirim satu entri `columns` per kolom tabel di layar; jumlahnya harus sesuai (daftar 10 kolom, antrean 9). */
    public function test_data_tabel_menerima_jumlah_kolom_yang_dikirim_layar(): void
    {
        $this->make($this->staf);
        $cols = fn (int $n) => array_fill(0, $n, ['search' => ['regex' => 'false', 'value' => '']]);
        $this->login($this->root)->getJson('/pr-stok/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $cols(10)]))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->login($this->mgr)->getJson('/pr-stok/approval/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $cols(9)]))->assertOk()->assertJsonPath('recordsTotal', 1);
    }

    public function test_halaman_detail_dan_data_cetak(): void
    {
        $pr = $this->make($this->staf);
        $this->login($this->mgr)->get("/pr-stok/{$pr->id}")->assertOk()->assertInertia(fn ($p) => $p->component('PrStok/Show')->where('status', 'menunggu_management')->where('can.decide', true)
            ->where('can.edit', false)->has('items', 2)->where('pr.kategori', 'ATK'));
        $this->login($this->staf)->get("/pr-stok/{$pr->id}")->assertOk()->assertInertia(fn ($p) => $p->where('can.decide', false)->where('can.edit', true)->where('can.close', false));
        $this->login($this->mgr)->post("/pr-stok/{$pr->id}/setuju", ['setuju' => [$this->a, $this->b]])->assertSessionHasNoErrors();
        $d = PrStokPdf::data(DB::table('pr_stok_header')->find($pr->id));
        $this->assertSame(['PR STOK', 'PR261200001', 'Normal', 'ATK', '460,000'], [$d['judul'], $d['nomor'], $d['tingkat'], $d['kategori'], $d['total']]);
        $this->assertSame(['KERTAS A4', '5', '15', '10', 'PCS', '1', 'BOX', '45,000', '450,000', 'Approved'], [$d['rows'][0]['nama'], $d['rows'][0]['stok'], $d['rows'][0]['kebutuhan'], $d['rows'][0]['qty'], $d['rows'][0]['satuan'],
            $d['rows'][0]['pack'], $d['rows'][0]['packing'], $d['rows'][0]['harga'], $d['rows'][0]['total'], $d['rows'][0]['status']]);
        $this->assertSame(['staf_stok', 'mgr_stok', '18-Dec-2026'], [$d['pembuat'], $d['penyetuju'], $d['tgl_setuju']]);
    }
}
