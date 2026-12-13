<?php

namespace Tests\Feature\Sales;

use App\Support\Coa;
use App\Support\JurnalAll;
use App\Support\PoInvoice;
use App\Support\PurchaseOrder;
use App\Support\RpSources;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receive Invoice PO (RE purchase_order_payment Sendigs): tagihan per termin TOP, jurnal seperti Sendigs, dan pembayaran lewat Request Payment dan Payment.
 * Kasus yang di Sendigs rusak (jurnal tidak balance, termin ganda, bayar gagal bila ada PPN/PPh, PO diubah sesudah ditagih) diuji sebagai penolakan atau jurnal seimbang.
 */
class PoInvoiceTest extends PaymentTestCase
{
    private const UM = '1105-01-07';

    private const PERSEDIAAN = '1104-01-01';

    private const PPN = '1106-01-06';

    private const HUTANG = '2101-01-01';

    private const BELUM = '2103-01-01';

    private int $item;

    private int $wh;

    private int $supplier;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_21_090000_asset_planning',
            '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr', '2026_12_31_090000_incoming_stok', '2027_01_05_090000_jurnal_all',
            '2027_01_08_090000_purchase_order', '2027_01_09_090000_po_invoice'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::statement('PRAGMA foreign_keys = OFF');
        foreach ([self::UM => 'Uang Muka Pembelian', self::PERSEDIAAN => 'Persedian Usaha', self::HUTANG => 'Hutang Dagang', self::BELUM => 'Hutang Masih Harus Dibayar', '6201-01-01' => 'Biaya Peralatan'] as $no => $nama) {
            Coa::query()->insert(['no_perkiraan' => $no, 'nama' => $nama, 'level' => '5']);
        }
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->item = DB::table('accessories')->insertGetId(['id_category' => $cat, 'id_unit' => $this->unit, 'id_unit_gudang' => $this->unit, 'konversi' => 1, 'status' => '1', 'price_ref_use' => 1000, 'id_stock' => 'ATK-1', 'stock_name' => 'Kertas']);
        $this->wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        $this->supplier = DB::table('ms_supplier')->insertGetId(['kode' => 'SUP00001', 'nama' => 'PT Sumber', 'aktif' => 'Y', 'bank' => 'BCA', 'no_rekening' => '12345', 'nama_rekening' => 'PT Sumber']);
        $this->grant($this->finance, 'po_invoice', 'lihat', 'tambah', 'ubah');
        $this->grant($this->finance, 'payment', 'lihat', 'tambah');
        // Jurnal All juga membaca jurnal Invoice penjualan; tabelnya cukup versi kosong di tes ini.
        Schema::create('invoice', function ($t) {
            $t->increments('id');
            $t->string('nomor');
            $t->string('status');
        });
        Schema::create('invoice_jurnal', function ($t) {
            $t->increments('id');
            foreach (['id_invoice', 'jenis', 'tanggal', 'no_coa', 'nama_coa', 'deskripsi', 'debit', 'credit'] as $c) {
                $t->string($c);
            }
        });
        $this->grant($this->finance, 'purchase_order', 'lihat', 'tambah', 'ubah');
        $this->grant($this->finance, 'incoming_stok', 'lihat', 'tambah');
        $this->grant($this->viewer, 'po_invoice', 'lihat');
    }

    /** PO stok qty 10 harga 1.000 PPN 11% (grand 11.100), disetujui. @param list<array{string,int}> $top */
    private function po(array $top = [['DP', 30], ['Pelunasan', 70]], array $over = []): int
    {
        static $n = 0;
        $n++;
        $h = DB::table('pr_stok_header')->insertGetId(['no_pengajuan' => 'PI'.$n, 'no_pr' => 'PRI'.$n, 'id_category' => 1, 'tgl_pr' => '2026-12-10', 'tgl_dibutuhkan' => '2027-01-20', 'tingkat_pr' => 'normal', 'qty_propose' => 10,
            'nilai_budget' => 1, 'nilai_pengajuan' => 1, 'no_rev' => 0, 'app_by' => 1, 'app_date' => now(), 'metode_pembelian' => '1', 'created_by' => 1, 'created_date' => now()]);
        $d = DB::table('pr_stok_detail')->insertGetId(['id_pr_stok' => $h, 'id_barang' => $this->item, 'qty' => 10, 'harga' => 1000, 'status_app' => 'Y']);
        $this->actingFinance();
        $id = PurchaseOrder::store($over + ['jenis' => 'stok', 'id_supplier' => $this->supplier, 'tanggal' => '2026-12-12', 'loi' => 'Lokal', 'mata_uang' => 'IDR', 'biaya_kirim' => '0',
            'top' => array_map(fn ($t) => ['group_top' => $t[0], 'persen' => (string) $t[1]], $top), 'items' => [['id_pr_detail' => $d, 'qty' => '10', 'harga' => '1000', 'ppn' => 'Y']]])->id;
        DB::table('tr_purchase_order')->where('id', $id)->update(['status' => 'disetujui']);

        return $id;
    }

    private function top(int $po, string $group): int
    {
        return (int) (DB::table('tr_purchase_order_top')->where('id_po', $po)->where('group_top', $group)->value('id') ?? 0);
    }

    private function terima(int $po, string $group, array $o = [])
    {
        static $n = 0;
        $n++;

        return $this->login($this->finance)->post('/receive-invoice', $o + ['id_po' => $po, 'id_top' => $this->top($po, $group), 'tgl_terima' => '2026-12-14', 'tgl_invoice' => '2026-12-13', 'no_invoice_supplier' => 'INV-'.$n,
            'bank' => 'BCA', 'no_rekening' => '12345', 'nama_rekening' => 'PT Sumber']);
    }

    private function barang(int $po, int $qty): void
    {
        $line = DB::table('tr_purchase_order_detail')->where('id_po', $po)->value('id');
        $this->login($this->finance)->post('/incoming-stok', ['sumber' => 'po', 'id_dokumen' => $po, 'tanggal' => '2026-12-14', 'id_gudang' => $this->wh, 'pic' => 'Budi', 'items' => [['id' => $line, 'qty' => (string) $qty]]])->assertSessionHasNoErrors();
    }

    private function invoice(): object
    {
        return DB::table('tr_po_invoice')->orderByDesc('id')->first();
    }

    /** Saldo akun (debit − kredit) seluruh jurnal modul PO. */
    private function saldo(string $coa): float
    {
        return (float) DB::table('tr_jurnal')->whereIn('jenis_transaksi', ['Receive Invoice', 'Incoming PO'])->where('coa', $coa)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(kredit), 0) as s')->value('s');
    }

    private function lines(string $no): array
    {
        return DB::table('tr_jurnal')->where('no_transaksi', $no)->orderBy('id')->get()->map(fn ($r) => [$r->coa, (float) $r->debit, (float) $r->kredit])->all();
    }

    public function test_migrasi_membuat_tabel_menu_dan_rekening_supplier(): void
    {
        $this->assertTrue(Schema::hasTable('tr_po_invoice'));
        $this->assertTrue(Schema::hasTable('tr_po_receipt_jurnal'));
        $this->assertTrue(Schema::hasColumn('ms_supplier', 'nama_rekening'));
        $id = DB::table('ms_menu')->where('kode', 'po_invoice')->value('id');
        $this->assertSame(['lihat', 'tambah', 'ubah'], DB::table('ms_menu_aksi')->where('id_menu', $id)->orderBy('aksi')->pluck('aksi')->all());
        (require base_path('database/migrations/2027_01_09_090000_po_invoice.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'po_invoice')->count());
        $this->assertSame(RpSources::PO_INVOICE, RpSources::ALL[7], 'sumber baru di urutan terakhir agar referensi lama tidak bergeser');
    }

    public function test_tanpa_hak_ditolak_dan_view_tidak_bisa_menulis(): void
    {
        $po = $this->po();
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $id = $this->invoice()->id;
        $nobody = $this->login($this->account('pi_nobody'));
        foreach (['/receive-invoice', '/receive-invoice/data?group=DP', "/receive-invoice/create?po={$po}&top=0", "/receive-invoice/{$id}", "/receive-invoice/{$id}/file"] as $url) {
            $nobody->get($url)->assertForbidden();
        }
        $nobody->post('/receive-invoice', [])->assertForbidden();
        $nobody->post("/receive-invoice/{$id}/batal")->assertForbidden();
        $v = $this->login($this->viewer);
        $v->get('/receive-invoice')->assertOk();
        $v->get("/receive-invoice/{$id}")->assertOk();
        $v->get("/receive-invoice/create?po={$po}&top=0")->assertForbidden();
        $v->post("/receive-invoice/{$id}/batal")->assertForbidden();
    }

    public function test_dp_lalu_penerimaan_bertahap_lalu_pelunasan_jurnal_seimbang_dan_saldo_nol(): void
    {
        $po = $this->po();
        $this->login($this->finance)->get("/receive-invoice/create?po={$po}&top=".$this->top($po, 'DP'))->assertOk();
        $this->terima($po, 'Pelunasan')->assertSessionHasErrors('id_top');
        $this->terima($po, 'DP', ['dpp' => '1', 'total' => '1'])->assertSessionHasNoErrors();
        $dp = $this->invoice();
        $this->assertSame(['PI-2026-12-000001', 3000.0, 330.0, 3330.0], [$dp->no_invoice, (float) $dp->dpp, (float) $dp->ppn, (float) $dp->total]);
        $this->assertSame([[self::UM, 3000.0, 0.0], [self::PPN, 330.0, 0.0], [self::HUTANG, 0.0, 3330.0]], $this->lines($dp->no_invoice));

        $this->barang($po, 5);
        $kode = DB::table('warehouse_adjustment')->value('kode_trans');
        $this->assertSame([[self::PERSEDIAAN, 5000.0, 0.0], [self::UM, 0.0, 3000.0], [self::BELUM, 0.0, 2000.0]], $this->lines($kode));
        $this->terima($po, 'Pelunasan')->assertSessionHasErrors('id_top');
        $this->barang($po, 5);
        $this->terima($po, 'Pelunasan')->assertSessionHasNoErrors();
        $inv = $this->invoice();
        $this->assertSame([[self::BELUM, 7000.0, 0.0], [self::PPN, 770.0, 0.0], [self::HUTANG, 0.0, 7770.0]], $this->lines($inv->no_invoice));
        $this->assertSame([0.0, 0.0, 10000.0, 1100.0, -11100.0], [$this->saldo(self::UM), $this->saldo(self::BELUM), $this->saldo(self::PERSEDIAAN), $this->saldo(self::PPN), $this->saldo(self::HUTANG)]);
        $this->terima($po, 'DP')->assertSessionHasErrors('id_top');

        foreach ([[$dp->no_invoice, 'Receive Invoice', 'RIV'], [$kode, 'Incoming PO', 'INC']] as [$no, $jenis, $tab]) {
            $this->assertSame($tab, JurnalAll::tabOf($jenis));
            $this->assertTrue(JurnalAll::detail($no, $jenis)['dapat_diposting'], $jenis);
        }
    }

    public function test_dp_sesudah_barang_diterima_tidak_membuat_saldo_menggantung(): void
    {
        $po = $this->po();
        $this->barang($po, 10);
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $this->assertSame([[self::BELUM, 3000.0, 0.0], [self::PPN, 330.0, 0.0], [self::HUTANG, 0.0, 3330.0]], $this->lines($this->invoice()->no_invoice));
        $this->terima($po, 'Pelunasan')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], [$this->saldo(self::UM), $this->saldo(self::BELUM)]);
    }

    public function test_po_tanpa_top_satu_tagihan_dan_termin_terakhir_mengambil_sisa(): void
    {
        $po = $this->po([]);
        $this->barang($po, 10);
        $this->terima($po, 'Pelunasan')->assertSessionHasNoErrors();
        $this->assertSame(11100.0, (float) $this->invoice()->total);

        $po2 = $this->po([['DP', 33.33], ['Progress', 33.33], ['Pelunasan', 33.34]]);
        $this->barang($po2, 10);
        foreach (['DP', 'Progress', 'Pelunasan'] as $g) {
            $this->terima($po2, $g)->assertSessionHasNoErrors();
        }
        $this->assertSame([11100.0, 1100.0], [(float) DB::table('tr_po_invoice')->where('id_po', $po2)->sum('total'), (float) DB::table('tr_po_invoice')->where('id_po', $po2)->sum('ppn')]);
    }

    public function test_validasi_dan_guard_po(): void
    {
        $usd = $this->po(over: ['mata_uang' => 'USD', 'kurs' => '15000']);
        $this->terima($usd, 'DP')->assertSessionHasErrors('id_top');
        $po = $this->po();
        DB::table('tr_purchase_order')->where('id', $po)->update(['status' => 'menunggu']);
        $this->terima($po, 'DP')->assertSessionHasErrors('id_top');
        DB::table('tr_purchase_order')->where('id', $po)->update(['status' => 'disetujui']);
        $this->terima($po, 'DP', ['no_invoice_supplier' => ''])->assertSessionHasErrors('no_invoice_supplier');
        $this->terima($po, 'DP', ['tgl_invoice' => '2027-01-01'])->assertSessionHasErrors('tgl_invoice');
        $this->terima($po, 'DP', ['bank' => ''])->assertSessionHasErrors();
        $this->terima($po, 'DP', ['no_invoice_supplier' => 'A-1'])->assertSessionHasNoErrors();
        $po2 = $this->po();
        $this->terima($po2, 'DP', ['no_invoice_supplier' => 'a-1'])->assertSessionHasErrors('no_invoice_supplier');

        $this->assertSame('PO sudah memiliki invoice.', PurchaseOrder::editBlock(DB::table('tr_purchase_order')->where('id', $po)->first()));
        $this->login($this->finance)->post("/purchase-order/{$po}/close", ['alasan' => 'x'])->assertSessionHasErrors('alasan');
        $rows = collect(PoInvoice::rows('Pelunasan', null))->keyBy('id_po');
        $this->assertSame(['Waiting', 'Barang PO belum diterima.'], [$rows[$po2]['status'], $rows[$po2]['alasan']]);
        $this->assertArrayNotHasKey($usd, $rows->all(), 'PO valas tidak tampil');
    }

    public function test_batal_menghapus_jurnal_draf_dan_ditolak_bila_sudah_dipakai(): void
    {
        $po = $this->po();
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $inv = $this->invoice();
        $this->login($this->finance)->post("/receive-invoice/{$inv->id}/batal")->assertSessionHasNoErrors();
        $this->assertSame([], $this->lines($inv->no_invoice));
        $this->assertSame(['batal', null], [$this->invoice()->status, $this->invoice()->kunci]);
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $this->barang($po, 10);
        $this->login($this->finance)->post('/receive-invoice/'.$this->invoice()->id.'/batal')->assertSessionHasErrors('batal');
    }

    public function test_request_payment_dan_payment_tanpa_ppn_tambahan_dan_pph_dari_dpp(): void
    {
        $po = $this->po();
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $inv = $this->invoice();
        $ref = RpSources::ref(RpSources::PO_INVOICE, (int) $inv->id);
        $row = collect($this->listing()->json('data'))->firstWhere('id', $ref);
        $this->assertSame([false, '3000', 'Invoice PO'], [$row['ppn_allowed'], (string) (float) $row['pph_base'], $row['kategori']]);

        $trf = $this->approvedTransfer([['id' => $ref, 'ppn' => true, 'pph23' => true]]);
        $d = DB::table('rp_pengajuan_detail')->where('sumber', RpSources::PO_INVOICE)->first();
        $this->assertSame([3330.0, 0.0, 60.0, 3270.0], [(float) $d->dpp, (float) $d->nilai_ppn, (float) $d->nilai_pph, (float) $d->dibayarkan]);
        $this->login($this->finance)->post("/receive-invoice/{$inv->id}/batal")->assertSessionHasErrors('batal');

        $this->login($this->finance)->post("/payment/bayar/{$trf}", $this->input($trf) + ['bukti' => $this->bukti()])->assertSessionHasNoErrors();
        $pay = DB::table('rp_payment')->orderByDesc('id')->first();
        $this->assertSame([[self::HUTANG, '3330.00', '0.00'], ['2104-01-03', '0.00', '60.00'], ['1101-02-01', '0.00', '3270.00']], $this->journalOf((int) $pay->id));
        $state = collect(PoInvoice::rows('DP', null))->firstWhere('id', $inv->id);
        $this->assertSame(['Lunas', $pay->no_payment], [$state['status'], $state['no_payment']]);
        $this->assertFalse(PoInvoice::hasUnpaid($po));
        $this->login($this->finance)->post("/purchase-order/{$po}/close", ['alasan' => 'selesai'])->assertSessionHasNoErrors();
    }

    public function test_po_departemen_dp_lalu_pelunasan_membalik_uang_muka_ke_beban(): void
    {
        $dept = DB::table('ms_departemen')->insertGetId(['kode' => 'IT', 'nama' => 'IT', 'aktif' => 1]);
        $coaId = DB::connection('gl_test')->table('coa_master')->where('no_perkiraan', '6201-01-01')->value('id');
        $h = DB::table('pr_departemen')->insertGetId(['no_pengajuan' => 'PD1', 'no_pr' => 'PRN1', 'id_departemen' => $dept, 'project_name' => 'x', 'qty' => 2, 'harga' => 1000, 'app_finance_by' => 1, 'app_management_by' => 1, 'metode_pembelian' => 1, 'created_by' => 1, 'created_date' => now()]);
        $d = DB::table('pr_departemen_detail')->insertGetId(['id_pr_departemen' => $h, 'nm_barang' => 'Laptop', 'qty' => 2, 'id_satuan' => $this->unit, 'id_coa' => $coaId, 'harga' => 5000, 'tanggal' => '2026-12-10']);
        $this->actingFinance();
        $po = PurchaseOrder::store(['jenis' => 'departemen', 'id_supplier' => $this->supplier, 'tanggal' => '2026-12-12', 'loi' => 'Lokal', 'mata_uang' => 'IDR', 'top' => [['group_top' => 'DP', 'persen' => '50'], ['group_top' => 'Pelunasan', 'persen' => '50']],
            'items' => [['id_pr_detail' => $d, 'qty' => '2', 'harga' => '5000', 'ppn' => 'N']]])->id;
        DB::table('tr_purchase_order')->where('id', $po)->update(['status' => 'disetujui']);
        $this->terima($po, 'DP')->assertSessionHasNoErrors();
        $this->assertSame([[self::UM, 5000.0, 0.0], [self::HUTANG, 0.0, 5000.0]], $this->lines($this->invoice()->no_invoice));
        $this->terima($po, 'Pelunasan')->assertSessionHasNoErrors();
        $this->assertSame([['6201-01-01', 10000.0, 0.0], [self::UM, 0.0, 5000.0], [self::HUTANG, 0.0, 5000.0]], $this->lines($this->invoice()->no_invoice));
        $this->assertSame(0.0, $this->saldo(self::UM));
    }
}
