<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\PurchaseOrder;
use App\Support\PurchaseOrderPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Purchase Order, Approval PO, Closed PO, dan Master Supplier (RE purchase_order Sendigs), serta penerimaan PO di Incoming Stok.
 * Kasus yang di Sendigs lolos (total dipercaya dari browser, over-order, nomor berulang, izin hilang, PO ditolak tetap bisa disetujui) diuji sebagai penolakan.
 */
class PurchaseOrderTest extends MasterTestCase
{
    private User $maker;

    private User $approver;

    private User $viewer;

    private int $cat;

    private int $item;

    private int $wh;

    private int $supplier;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_11_090000_coa_expense',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok', '2027_01_08_090000_purchase_order'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::statement('PRAGMA foreign_keys = OFF');
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->item = DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_unit' => $this->unit, 'id_unit_gudang' => $box, 'konversi' => 10, 'status' => '1', 'price_ref_use' => 1000, 'id_stock' => 'ATK-1', 'stock_name' => 'Kertas A4']);
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $this->supplier = DB::table('ms_supplier')->insertGetId(['kode' => 'SUP00001', 'nama' => 'PT Sumber <b>Makmur</b>', 'aktif' => 'Y']);
        $this->maker = $this->account('po_maker');
        $this->approver = $this->account('po_approver');
        $this->viewer = $this->account('po_viewer');
        $this->grant($this->maker, 'purchase_order', 'lihat', 'tambah', 'ubah');
        $this->grant($this->maker, 'closed_po', 'lihat');
        $this->grant($this->maker, 'incoming_stok', 'lihat', 'tambah');
        $this->grant($this->approver, 'approval_po', 'lihat', 'approve');
        $this->grant($this->viewer, 'purchase_order', 'lihat');
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    /** PR Stok disetujui bermetode PO, satu barang qty $qty harga 2.000. @return array{int,int} id header, id detail */
    private function prStok(float $qty = 10, string $metode = '1', array $o = []): array
    {
        static $n = 0;
        $n++;
        $id = DB::table('pr_stok_header')->insertGetId($o + ['no_pengajuan' => 'PP'.$n, 'no_pr' => 'PRS'.$n, 'id_category' => $this->cat, 'tgl_pr' => '2026-12-18', 'tgl_dibutuhkan' => '2027-01-20', 'tingkat_pr' => 'normal',
            'qty_propose' => $qty, 'nilai_budget' => 1, 'nilai_pengajuan' => 1, 'no_rev' => 0, 'app_by' => 1, 'app_date' => now(), 'metode_pembelian' => $metode, 'created_by' => 1, 'created_date' => now()]);

        return [$id, DB::table('pr_stok_detail')->insertGetId(['id_pr_stok' => $id, 'id_barang' => $this->item, 'qty' => $qty, 'harga' => 2000, 'status_app' => 'Y'])];
    }

    /** @return array<string,mixed> */
    private function body(int $detail, array $o = [], array $item = []): array
    {
        return $o + ['jenis' => 'stok', 'id_supplier' => $this->supplier, 'tanggal' => '2026-12-20', 'loi' => 'Lokal', 'mata_uang' => 'IDR', 'biaya_kirim' => '500', 'keterangan' => 'ket', 'top' => [],
            'items' => [$item + ['id_pr_detail' => $detail, 'qty' => '10', 'harga' => '2000', 'ppn' => 'Y', 'disc_mode' => 'persen', 'disc_persen' => '10']]];
    }

    private function create(array $body, ?User $by = null)
    {
        return $this->login($by ?? $this->maker)->postJson('/purchase-order', $body);
    }

    private function po(): object
    {
        return DB::table('tr_purchase_order')->orderByDesc('id')->first();
    }

    private function approve(int $id, int $revisi = 0, string $aksi = 'approve', ?string $alasan = null)
    {
        return $this->login($this->approver)->postJson("/approval-po/{$id}", ['aksi' => $aksi, 'revisi' => $revisi, 'alasan' => $alasan]);
    }

    private function dt(string $url, int $n, array $q = []): array
    {
        $search = $q['q'] ?? '';
        unset($q['q']);
        $cols = array_map(fn ($i) => ['data' => $i, 'name' => '', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, $n - 1));

        return [$url.'?'.http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $cols, 'order' => [], 'search' => ['value' => $search, 'regex' => 'false']])];
    }

    public function test_migrasi_membuat_tabel_dan_menu_tanpa_hak_otomatis(): void
    {
        foreach (['ms_supplier', 'tr_purchase_order', 'tr_purchase_order_detail', 'tr_purchase_order_top'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertSame(['lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'purchase_order')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(['approve', 'lihat'], DB::table('ms_menu_aksi')->where('id_menu', DB::table('ms_menu')->where('kode', 'approval_po')->value('id'))->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        (require base_path('database/migrations/2027_01_08_090000_purchase_order.php'))->up();
        $this->assertSame(4, DB::table('ms_menu')->whereIn('kode', ['master_data.supplier', 'purchase_order', 'closed_po', 'approval_po'])->count());
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        [, $d] = $this->prStok();
        $this->create($this->body($d))->assertRedirect();
        $id = $this->po()->id;
        $nobody = $this->login($this->account('po_nobody'));
        foreach (['/purchase-order', '/purchase-order/data', '/purchase-order/pilih-pr', '/purchase-order/create?jenis=stok&pr=1', "/purchase-order/{$id}", "/purchase-order/{$id}/edit", "/purchase-order/{$id}/print",
            '/approval-po', '/approval-po/data', "/approval-po/{$id}", '/closed-po', '/closed-po/data', "/closed-po/{$id}", '/master-supplier', '/master-supplier/data'] as $url) {
            $nobody->get($url)->assertForbidden();
        }
        foreach (['/purchase-order', "/purchase-order/{$id}", "/purchase-order/{$id}/close", "/approval-po/{$id}", '/master-supplier', "/master-supplier/{$this->supplier}", "/master-supplier/{$this->supplier}/status"] as $url) {
            $nobody->postJson($url, [])->assertForbidden();
        }
        $v = $this->login($this->viewer);
        $v->get('/purchase-order')->assertOk();
        $v->get("/purchase-order/{$id}")->assertOk();
        $v->postJson("/purchase-order/{$id}/close", ['alasan' => 'x'])->assertForbidden();
        $v->get("/purchase-order/{$id}/edit")->assertForbidden();
        $this->login($this->maker)->postJson("/approval-po/{$id}", ['aksi' => 'approve', 'revisi' => 0])->assertForbidden();
        $this->assertSame('menunggu', $this->po()->status);
    }

    public function test_master_supplier_tambah_ubah_dan_nama_unik(): void
    {
        $u = $this->account('po_master');
        $this->grant($u, 'master_data.supplier', 'lihat', 'tambah', 'ubah');
        $a = $this->login($u);
        $a->postJson('/master-supplier', ['nama' => 'CV Maju', 'email' => 'a@b.co'])->assertRedirect();
        $row = DB::table('ms_supplier')->where('nama', 'CV Maju')->first();
        $this->assertSame('SUP00002', $row->kode);
        $a->postJson('/master-supplier', ['nama' => 'cv maju'])->assertStatus(422)->assertJsonValidationErrors('nama');
        $a->postJson('/master-supplier', ['nama' => 'X', 'email' => 'bukan-email'])->assertStatus(422)->assertJsonValidationErrors('email');
        $a->postJson("/master-supplier/{$row->id}/status")->assertRedirect();
        $this->assertSame('N', DB::table('ms_supplier')->where('id', $row->id)->value('aktif'));
        [, $d] = $this->prStok();
        $this->create($this->body($d, ['id_supplier' => $row->id]))->assertStatus(422)->assertJsonValidationErrors('id_supplier');
        $this->assertSame(1, $this->login($u)->getJson(...$this->dt('/master-supplier/data', 8, ['q' => 'maju']))->assertOk()->json('recordsFiltered'));
    }

    public function test_hanya_pr_disetujui_bermetode_po_yang_bisa_dipilih_dan_sisa_dihitung(): void
    {
        [$h1] = $this->prStok(10, '1');
        $this->prStok(10, '2');
        $this->prStok(10, '1', ['app_by' => null]);
        $this->prStok(10, '1', ['closed_date' => now()]);
        $this->assertSame([$h1], array_column(PurchaseOrder::outstanding('stok'), 'id'));
        $this->assertSame('Outstanding', PurchaseOrder::outstanding('stok')[0]['status']);
        $this->login($this->maker)->get('/purchase-order/create?jenis=stok&pr='.$h1)->assertOk();
    }

    public function test_total_dihitung_server_nomor_unik_dan_over_order_ditolak(): void
    {
        [$h, $d] = $this->prStok(10);
        $body = $this->body($d, ['grand_total' => '1', 'top' => [['group_top' => 'DP', 'persen' => '30']]], ['qty' => '4', 'total' => '1']);
        $this->create($body)->assertRedirect();
        $po = $this->po();
        // gross 8.000, diskon 10% = 800, PPN 11% dari 7.200 = 792, kirim 500
        $this->assertSame([8000.0, 800.0, 792.0, 500.0, 8492.0], [(float) $po->subtotal, (float) $po->total_diskon, (float) $po->total_ppn, (float) $po->biaya_kirim, (float) $po->grand_total]);
        $this->assertSame('P2600001', $po->no_po);
        $this->assertSame('PO-001/MP/12/2026', $po->no_surat);
        $this->assertSame(2547.6, (float) DB::table('tr_purchase_order_top')->value('nilai'));
        $this->assertSame(1800.0, (float) DB::table('tr_purchase_order_detail')->value('harga_hpp'));
        $this->assertSame('6', PurchaseOrder::lines('stok', [$h])[0]['sisa']);
        $this->assertSame('Partial', PurchaseOrder::outstanding('stok')[0]['status']);

        $this->create($this->body($d, [], ['qty' => '7']))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->create($this->body($d, [], ['qty' => '6', 'harga' => '0']))->assertStatus(422);
        $this->create($this->body($d, [], ['qty' => '6', 'disc_persen' => '101']))->assertStatus(422);
        $this->create($this->body($d, ['top' => [['group_top' => 'DP', 'persen' => '60'], ['group_top' => 'Pelunasan', 'persen' => '50']]], ['qty' => '6']))->assertStatus(422)->assertJsonValidationErrors('top');
        $this->create($this->body($d, ['mata_uang' => 'USD'], ['qty' => '6']))->assertStatus(422)->assertJsonValidationErrors('kurs');
        $this->assertSame(1, DB::table('tr_purchase_order')->count());

        $this->create($this->body($d, ['mata_uang' => 'USD', 'kurs' => '15000'], ['qty' => '6', 'ppn' => 'N', 'disc_persen' => '0', 'harga' => '1']))->assertRedirect();
        $this->assertSame(['P2600002', 'PO-002/MP/12/2026'], [$this->po()->no_po, $this->po()->no_surat]);
        $this->assertSame(15000.0, (float) DB::table('tr_purchase_order_detail')->orderByDesc('id')->value('harga_hpp'));
        $this->assertCount(0, PurchaseOrder::outstanding('stok'));
        $this->create($this->body($d, [], ['qty' => '1']))->assertStatus(422);
    }

    public function test_nomor_tidak_berulang_setelah_99(): void
    {
        [, $d] = $this->prStok(200);
        DB::table('tr_purchase_order')->insert(['no_po' => 'P2600100', 'no_surat' => 'PO-100/MP/12/2026', 'tanggal' => '2026-12-01', 'jenis' => 'stok', 'id_supplier' => $this->supplier, 'supplier_nama' => 'x', 'loi' => 'Lokal', 'mata_uang' => 'IDR']);
        $this->create($this->body($d, [], ['qty' => '1']))->assertRedirect();
        $this->assertSame(['P2600101', 'PO-101/MP/12/2026'], [$this->po()->no_po, $this->po()->no_surat]);
    }

    public function test_approval_revisi_dan_penolakan(): void
    {
        [, $d] = $this->prStok(10);
        $this->create($this->body($d))->assertRedirect();
        $id = $this->po()->id;
        $this->approve($id, 0, 'reject')->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->approve($id, 0, 'reject', 'harga mahal')->assertRedirect();
        $this->assertSame(['ditolak', 'harga mahal'], [$this->po()->status, $this->po()->alasan_tolak]);
        $this->approve($id)->assertStatus(422);

        $body = $this->body($d, ['revisi' => 0], ['qty' => '5', 'note' => 'n', 'deskripsi' => 'D']);
        $this->login($this->maker)->postJson("/purchase-order/{$id}", ['items' => []] + $body)->assertStatus(422);
        $this->login($this->maker)->postJson("/purchase-order/{$id}", $body)->assertRedirect();
        $po = $this->po();
        $this->assertSame(['menunggu', 1, null, null], [$po->status, (int) $po->revisi, $po->tolak_by, $po->alasan_tolak]);
        $this->assertSame(['D', 'n'], [DB::table('tr_purchase_order_detail')->value('deskripsi'), DB::table('tr_purchase_order_detail')->value('note')]);
        $this->login($this->maker)->postJson("/purchase-order/{$id}", $body)->assertStatus(422);
        $this->approve($id, 0)->assertStatus(422);
        $this->approve($id, 1)->assertRedirect();
        $this->assertSame('disetujui', $this->po()->status);
        $this->assertSame($this->approver->id_user, (int) $this->po()->app_by);
        $this->approve($id, 1)->assertStatus(422);
    }

    public function test_incoming_dari_po_menambah_stok_dan_hpp_dan_mengunci_revisi(): void
    {
        [$h, $d] = $this->prStok(10);
        $this->create($this->body($d))->assertRedirect();
        $id = $this->po()->id;
        $a = $this->login($this->maker);
        $this->assertSame([], $a->getJson('/incoming-stok/sumber/po')->assertOk()->json('data'), 'belum disetujui');
        $this->approve($id)->assertRedirect();
        $this->assertSame($id, $this->login($this->maker)->getJson('/incoming-stok/sumber/po')->json('data.0.id'));
        $line = $this->login($this->maker)->getJson("/incoming-stok/sumber/po/{$id}")->json('data.0');
        $this->assertSame(['10', '1800', '10'], [$line['sisa'], $line['harga'], $line['konversi']]);

        $receive = fn (string $qty) => $this->login($this->maker)->postJson('/incoming-stok', ['sumber' => 'po', 'id_dokumen' => $id, 'tanggal' => '2026-12-20', 'id_gudang' => $this->wh, 'pic' => 'Budi', 'items' => [['id' => $line['id'], 'qty' => $qty]]]);
        $receive('11')->assertStatus(422);
        $receive('4')->assertRedirect();
        $this->assertSame(40.0, (float) DB::table('warehouse_stock')->where('id_material', $this->item)->value('qty_stock'));
        $this->assertSame([7200.0, 180.0], [(float) DB::table('tr_cost_book')->value('value_transaksi'), (float) DB::table('tr_cost_book')->value('costbook')]);
        $this->assertSame('PRS', substr((string) DB::table('warehouse_adjustment')->value('no_pr'), 0, 3));

        $row = $this->login($this->maker)->getJson(...$this->dt('/purchase-order/data', 14))->assertOk()->json('data.0');
        $this->assertSame(['Approved', 'Partial', false], [$row['progress'], $row['penerimaan'], $row['dapat_diubah']]);
        $this->assertStringStartsWith('TRA', $row['no_incoming']);
        $this->login($this->maker)->postJson("/purchase-order/{$id}", $this->body($d, ['revisi' => 0]))->assertStatus(422);
        $this->assertSame('Barang PO Diterima Sebagian', PurchaseOrder::prStatus('stok', $h)['text']);
        $receive('6')->assertRedirect();
        $this->assertSame('Complete', $this->login($this->maker)->getJson(...$this->dt('/purchase-order/data', 14))->json('data.0.penerimaan'));
    }

    public function test_close_po_stok_melepas_sisa_dan_tidak_bisa_diterima_lagi(): void
    {
        [$h, $d] = $this->prStok(10);
        $this->create($this->body($d))->assertRedirect();
        $id = $this->po()->id;
        $this->approve($id);
        $this->login($this->maker)->postJson('/incoming-stok', ['sumber' => 'po', 'id_dokumen' => $id, 'tanggal' => '2026-12-20', 'id_gudang' => $this->wh, 'pic' => 'B',
            'items' => [['id' => DB::table('tr_purchase_order_detail')->value('id'), 'qty' => '3']]])->assertRedirect();
        $this->assertCount(0, PurchaseOrder::outstanding('stok'));
        $this->login($this->maker)->postJson("/purchase-order/{$id}/close", [])->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->login($this->maker)->postJson("/purchase-order/{$id}/close", ['alasan' => 'supplier habis'])->assertRedirect();
        $this->assertSame('7', PurchaseOrder::lines('stok', [$h])[0]['sisa']);
        $this->assertSame([], $this->login($this->maker)->getJson('/incoming-stok/sumber/po')->json('data'));
        $this->login($this->maker)->postJson("/purchase-order/{$id}/close", ['alasan' => 'x'])->assertStatus(422);
        $this->assertSame(0, $this->login($this->maker)->getJson(...$this->dt('/purchase-order/data', 14))->json('recordsTotal'));
        $this->assertSame('Closed', $this->login($this->maker)->getJson(...$this->dt('/closed-po/data', 10))->json('data.0.progress'));
        $this->login($this->maker)->get("/closed-po/{$id}")->assertOk();
    }

    public function test_po_departemen_close_memilih_diterima_atau_batal(): void
    {
        $dept = DB::table('ms_departemen')->insertGetId(['kode' => 'IT', 'nama' => 'IT']);
        $h = DB::table('pr_departemen')->insertGetId(['no_pengajuan' => 'PD1', 'no_pr' => 'PRN1', 'id_departemen' => $dept, 'project_name' => 'x', 'qty' => 5, 'harga' => 500, 'app_finance_by' => 1, 'app_management_by' => 1, 'metode_pembelian' => 1, 'created_by' => 1, 'created_date' => now()]);
        $d = DB::table('pr_departemen_detail')->insertGetId(['id_pr_departemen' => $h, 'nm_barang' => 'Laptop', 'spec' => 'i7', 'qty' => 5, 'id_satuan' => $this->unit, 'id_coa' => 1, 'harga' => 100, 'qty_rev' => 3, 'harga_rev' => 90, 'tanggal' => '2026-12-20']);
        $line = PurchaseOrder::lines('departemen', [$h])[0];
        $this->assertSame(['3', '90', 'i7'], [$line['sisa'], $line['harga_acuan'], $line['deskripsi']]);
        $this->create($this->body($d, ['jenis' => 'departemen', 'departemen' => [$dept]], ['qty' => '3', 'harga' => '90']))->assertRedirect();
        $id = $this->po()->id;
        $this->assertSame('IT', $this->po()->departemen);
        $this->login($this->maker)->postJson("/purchase-order/{$id}/close", ['alasan' => 'x'])->assertStatus(422)->assertJsonValidationErrors('penerimaan');
        $this->login($this->maker)->postJson("/purchase-order/{$id}/close", ['alasan' => 'x', 'penerimaan' => 'diterima'])->assertRedirect();
        $this->assertCount(0, PurchaseOrder::outstanding('departemen'));
        DB::table('tr_purchase_order')->where('id', $id)->update(['sisa_dilepas' => true]);
        $this->assertSame('3', PurchaseOrder::lines('departemen', [$h])[0]['sisa']);
    }

    public function test_po_asset_dan_data_cetak_serta_xss_sebagai_teks(): void
    {
        $h = DB::table('pr_asset_header')->insertGetId(['no_pr' => 'PRA1', 'id_asset_planning' => 1, 'code_plan' => 'AP1', 'id_dept' => 1, 'tgl_pr' => '2026-12-18', 'dokumen_path' => 'x', 'dokumen_nama' => 'x', 'metode_pembelian' => '1', 'app_by' => 1, 'created_by' => 1, 'created_date' => now()]);
        $d = DB::table('pr_asset_detail')->insertGetId(['id_pr_asset' => $h, 'id_barang' => 'AP1', 'nm_barang' => '<script>x</script>', 'no_coa' => '1', 'nm_coa' => 'c', 'qty' => 2, 'nilai_pr' => 1000, 'tgl_dibutuhkan' => '2027-01-01']);
        // Harga satuan acuan = nilai PR (total) dibagi qty, dibulatkan 2 desimal agar lolos validasi Unit Price.
        $this->assertSame('500', PurchaseOrder::lines('asset', [$h])[0]['harga_acuan']);
        DB::table('pr_asset_detail')->where('id', $d)->update(['qty' => 3]);
        $this->assertSame('333.33', PurchaseOrder::lines('asset', [$h])[0]['harga_acuan']);
        DB::table('pr_asset_detail')->where('id', $d)->update(['qty' => 2]);
        $this->create($this->body($d, ['jenis' => 'asset'], ['qty' => '2', 'harga' => '500', 'ppn' => 'N', 'disc_persen' => '0']))->assertRedirect();
        $data = PurchaseOrderPdf::data(PurchaseOrder::find((int) $this->po()->id));
        $this->assertSame(['1,500.00', 'PRA1'], [$data['grand'], $data['pr']]);
        $html = view('pdf.purchase-order', $data)->render();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>Makmur</b>', $html);
        $pdf = $this->login($this->maker)->get('/purchase-order/'.$this->po()->id.'/print')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame(1, DB::table('logs')->where('module', 'Purchase Order')->where('action', 'Cetak')->count());
    }

    public function test_progress_pr_menampilkan_status_po(): void
    {
        [$h, $d] = $this->prStok(10);
        $this->assertNull(PurchaseOrder::prStatus('stok', $h));
        $this->create($this->body($d))->assertRedirect();
        $this->assertSame('Menunggu Approval PO', PurchaseOrder::prStatus('stok', $h)['text']);
        $this->approve((int) $this->po()->id, 0, 'reject', 'salah supplier');
        $this->assertSame(['reject', 'PO Ditolak', 'salah supplier'], [PurchaseOrder::prStatus('stok', $h)['state'], PurchaseOrder::prStatus('stok', $h)['text'], PurchaseOrder::prStatus('stok', $h)['alasan']]);
        $r = (object) ['id' => $h, 'metode_pembelian' => '1', 'metode_date' => now()];
        $p = \App\Support\PrMetode::progress(['stage' => 2, 'state' => 'active', 'text' => 'x', 'meta' => '', 'reason' => null, 'stages' => [['no' => 1, 'name' => 'a', 'state' => 'done'], ['no' => 2, 'name' => 'b', 'state' => 'active']]], $r, 'stok');
        $this->assertSame(['PO Ditolak', 3, 'PO'], [$p['text'], $p['stage'], $p['stages'][2]['name']]);
    }
}
