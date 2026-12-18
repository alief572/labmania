<?php

namespace Tests\Feature\Master;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Price Supplier Barang Stok (pengajuan) dan Approval Harga Barang Stok. */
class PriceSupTest extends MasterTestCase
{
    private string $docRoot;

    private int $cat;

    private int $other;

    private int $pen;

    private int $pencil;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 12)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-price-sup-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_10_090000_stock_category_master', '2026_12_12_090000_price_sup_barang_stok'] as $m) {
            (require base_path("database/migrations/$m.php"))->up();
        }
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $this->other = DB::table('accessories_category')->insertGetId(['nm_category' => 'Kebersihan']);
        $this->pen = DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_stock' => 'ATK-1', 'stock_name' => 'Pulpen', 'status' => '1', 'price_ref' => 1000, 'price_ref_high' => 1500]);
        $this->pencil = DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_stock' => 'ATK-2', 'stock_name' => 'Pensil', 'status' => '1']);
        $this->root = $this->admin();
        $this->login($this->root);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function pdf(string $name = 'quote.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function payload(array $over = []): array
    {
        return $over + ['id_category' => $this->cat, 'tanggal_doc' => '2026-12-12', 'note' => 'Penawaran supplier', 'evidence' => [$this->pdf()],
            'items' => [['id_barang' => $this->pen, 'price_ref_new' => '1,200', 'price_ref_high_new' => '1800', 'expired' => 3, 'price_ref_before' => '999999'],
                ['id_barang' => $this->pencil, 'price_ref_new' => '', 'price_ref_high_new' => '', 'expired' => 1]]];
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        $id = (int) DB::table('ms_menu')->where('kode', $menu)->value('id');
        foreach ($actions as $aksi) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => $id, 'aksi' => $aksi]);
        }
    }

    private function submit(?User $as = null, array $over = []): object
    {
        $this->login($as ?? $this->root)->post('/master/price-sup', $this->payload($over))->assertSessionHasNoErrors();

        return DB::table('tr_price_sup_barang_stok_header')->orderByDesc('id')->first();
    }

    private function approver(): User
    {
        $u = $this->account('approver');
        $this->grant($u, 'approval_price_barang_stok', 'lihat', 'approve');

        return $u;
    }

    public function test_tambah_menyimpan_nomor_detail_dari_master_dan_berkas(): void
    {
        $h = $this->submit();
        $this->assertSame(['PRC-STK-2026-0001', '0', '2026-12-12', $this->cat], [$h->no_doc, $h->status, $h->tanggal_doc, (int) $h->id_category]);
        $d = DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $h->no_doc)->get();
        $this->assertCount(1, $d, 'barang tanpa harga baru tidak disimpan');
        $this->assertSame([$this->pen, 1000.0, 1500.0, 1200.0, 1800.0, 1200.0, 1800.0, 3],
            [(int) $d[0]->id_barang, (float) $d[0]->price_ref_before, (float) $d[0]->price_ref_high_before, (float) $d[0]->price_ref_new, (float) $d[0]->price_ref_high_new,
                (float) $d[0]->price_ref_new_usd, (float) $d[0]->price_ref_high_new_usd, (int) $d[0]->expired]);
        $f = DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->first();
        $this->assertSame(['quote.pdf', 'pdf'], [$f->file_name, $f->file_type]);
        $this->assertFileExists($this->docRoot.'/'.$f->file_path);
        $this->assertSame(1, DB::table('logs')->where('ref_no', $h->no_doc)->count());
        $this->assertSame('PRC-STK-2026-0002', $this->submit()->no_doc);
    }

    public function test_validasi_pengajuan(): void
    {
        $cases = [
            [['id_category' => $this->other], 'items'],
            [['items' => [['id_barang' => $this->pen, 'price_ref_new' => '', 'price_ref_high_new' => '', 'expired' => 1]]], 'items'],
            [['items' => [['id_barang' => $this->pen, 'price_ref_new' => '-5', 'price_ref_high_new' => '', 'expired' => 1]]], 'items'],
            [['items' => [['id_barang' => $this->pen, 'price_ref_new' => 'abc', 'price_ref_high_new' => '', 'expired' => 1]]], 'items'],
            [['items' => [['id_barang' => $this->pen, 'price_ref_new' => '10', 'expired' => 2]]], 'items'],
            [['items' => [['id_barang' => $this->pen, 'price_ref_new' => '10', 'expired' => 1], ['id_barang' => $this->pen, 'price_ref_new' => '11', 'expired' => 1]]], 'items'],
            [['evidence' => []], 'evidence'],
            [['evidence' => [UploadedFile::fake()->createWithContent('x.exe', 'MZ')]], 'evidence'],
            [['tanggal_doc' => '2026-13-45'], 'tanggal_doc'],
        ];
        foreach ($cases as [$over, $field]) {
            $this->post('/master/price-sup', $this->payload($over))->assertSessionHasErrors($field);
        }
        DB::table('accessories')->where('id', $this->pen)->update(['status' => '0']);
        $this->post('/master/price-sup', $this->payload())->assertSessionHasErrors('items');
        DB::table('accessories_category')->where('id', $this->cat)->update(['deleted_date' => now()]);
        $this->post('/master/price-sup', $this->payload())->assertSessionHasErrors('id_category');
        $this->assertSame(0, DB::table('tr_price_sup_barang_stok_header')->count());
        $dir = $this->docRoot.'/uploads/price_sup';
        $this->assertSame([], File::isDirectory($dir) ? File::allFiles($dir) : [], 'berkas validasi gagal tidak tertinggal');
    }

    public function test_edit_mengembalikan_waiting_dan_approved_terkunci(): void
    {
        $h = $this->submit();
        DB::table('tr_price_sup_barang_stok_header')->where('id', $h->id)->update(['status' => '2', 'rejected_by' => 9, 'rejected_reason' => 'mahal']);
        $old = DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->value('file_path');
        $this->post("/master/price-sup/{$h->id}", ['tanggal_doc' => '2026-12-13', 'note' => 'revisi', 'evidence' => [$this->pdf('baru.pdf')],
            'items' => [['id_barang' => $this->pencil, 'price_ref_new' => '500', 'price_ref_high_new' => '700', 'expired' => 12]]])->assertSessionHasNoErrors();

        $r = DB::table('tr_price_sup_barang_stok_header')->find($h->id);
        $this->assertSame(['0', null, null, 'revisi', $h->no_doc], [$r->status, $r->rejected_by, $r->rejected_reason, $r->note, $r->no_doc]);
        $this->assertSame([$this->pencil], DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $h->no_doc)->pluck('id_barang')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['baru.pdf'], DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->pluck('file_name')->all());
        $this->assertFileDoesNotExist($this->docRoot.'/'.$old);

        $this->post("/master/price-sup/{$h->id}", ['tanggal_doc' => '2026-12-13', 'items' => [['id_barang' => $this->pen, 'price_ref_new' => '1', 'expired' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->count(), 'tanpa unggahan baru berkas lama dipertahankan');

        DB::table('tr_price_sup_barang_stok_header')->where('id', $h->id)->update(['status' => '1']);
        $this->post("/master/price-sup/{$h->id}", ['tanggal_doc' => '2026-12-13', 'items' => [['id_barang' => $this->pen, 'price_ref_new' => '1', 'expired' => 1]]])->assertSessionHasErrors('status');
        $this->get("/master/price-sup/{$h->id}/edit")->assertRedirect();
    }

    public function test_hapus_waiting_dan_approved_ditolak(): void
    {
        $h = $this->submit();
        $path = DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->value('file_path');
        DB::table('tr_price_history_log')->insert(['no_doc' => $h->no_doc, 'id_category' => $this->cat, 'id_barang' => $this->pen, 'action' => 'rejected', 'processed_date' => now()]);
        $this->delete("/master/price-sup/{$h->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('tr_price_sup_barang_stok_header')->count());
        $this->assertSame(0, DB::table('tr_price_sup_barang_stok_detail')->count());
        $this->assertSame(0, DB::table('tr_price_sup_barang_stok_files')->count());
        $this->assertFileDoesNotExist($this->docRoot.'/'.$path);
        $this->assertSame(1, DB::table('tr_price_history_log')->count(), 'riwayat harga tetap');

        $h2 = $this->submit();
        DB::table('tr_price_sup_barang_stok_header')->where('id', $h2->id)->update(['status' => '1']);
        $this->delete("/master/price-sup/{$h2->id}")->assertSessionHasErrors('status');
        $this->assertSame(1, DB::table('tr_price_sup_barang_stok_header')->count());
    }

    public function test_daftar_detail_evidence_dan_izin(): void
    {
        $h = $this->submit();
        $this->get('/master/price-sup/data')->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.total_item', 1)->assertJsonPath('data.0.total_file', 1);
        $this->get('/master/price-sup/data?q=PRC-STK')->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->get("/master/price-sup/{$h->id}")->assertOk()->assertInertia(fn ($p) => $p->component('Master/PriceSup/Show')->where('mode', 'view')->has('details', 1)->has('files', 1));
        $this->get('/master/price-sup/create?category='.$this->cat)->assertOk()->assertInertia(fn ($p) => $p->component('Master/PriceSup/Form')->has('items', 2));
        $this->get('/master/price-sup/create?category=999')->assertRedirect();
        $file = (int) DB::table('tr_price_sup_barang_stok_files')->value('id');
        $this->get("/documents/price_sup/$file")->assertOk();

        $viewer = $this->account('viewer');
        $this->grant($viewer, 'master_data.price_sup', 'lihat');
        $this->login($viewer);
        $this->get('/master/price-sup')->assertOk();
        $this->get("/documents/price_sup/$file")->assertOk();
        $this->get('/master/price-sup/create?category='.$this->cat)->assertForbidden();
        $this->post('/master/price-sup', $this->payload())->assertForbidden();
        $this->post("/master/price-sup/{$h->id}", $this->payload())->assertForbidden();
        $this->delete("/master/price-sup/{$h->id}")->assertForbidden();

        $this->login($this->account('tamu'));
        $this->get('/master/price-sup')->assertForbidden();
        $this->get("/master/price-sup/{$h->id}")->assertForbidden();
        $this->get("/documents/price_sup/$file")->assertForbidden();
        $this->get('/master/price-sup/history/data')->assertForbidden();
    }

    public function test_approve_menimpa_harga_master_dan_mencatat_riwayat(): void
    {
        $h = $this->submit(null, ['items' => [['id_barang' => $this->pen, 'price_ref_new' => '1200', 'price_ref_high_new' => '1800', 'expired' => 3],
            ['id_barang' => $this->pencil, 'price_ref_new' => '300', 'price_ref_high_new' => '', 'expired' => 6]]]);
        $u = $this->approver();
        $this->login($u)->get('/approval/price-sup/data')->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->login($u)->post("/approval/price-sup/{$h->id}", ['action' => 'approve'])->assertSessionHasNoErrors();

        $r = DB::table('tr_price_sup_barang_stok_header')->find($h->id);
        $this->assertSame(['1', (int) $u->id_user], [$r->status, (int) $r->approved_by]);
        $pen = DB::table('accessories')->find($this->pen);
        $this->assertSame([1200.0, 1800.0, 1800.0, '2026-12-12', 3, 3, '2026-12-12', 'N', (int) $u->id_user],
            [(float) $pen->price_ref, (float) $pen->price_ref_high, (float) $pen->price_ref_use, $pen->price_ref_date, (int) $pen->price_ref_expired,
                (int) $pen->price_ref_expired_use, $pen->price_ref_date_use, $pen->status_app, (int) $pen->app_by]);
        $pencil = DB::table('accessories')->find($this->pencil);
        $this->assertSame([300.0, 0.0, 0.0], [(float) $pencil->price_ref, (float) $pencil->price_ref_high, (float) $pencil->price_ref_use], 'Higher kosong: harga pakai 0 (D-RF-02)');
        $this->assertSame(['1', '1'], DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $h->no_doc)->pluck('status')->all());
        $this->assertSame(2, DB::table('tr_price_history_log')->where('no_doc', $h->no_doc)->where('action', 'approved')->count());
        $this->login($u)->get('/approval/price-sup/data')->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->login($u)->post("/approval/price-sup/{$h->id}", ['action' => 'approve'])->assertSessionHasErrors('status');
        $this->login($this->root)->get('/master/price-sup/history/data?item='.$this->pen)->assertOk()->assertJsonCount(1)->assertJsonPath('0.action', 'approved');
    }

    public function test_approve_memperbarui_harga_dan_total_di_budget_stock(): void
    {
        (require base_path('database/migrations/2026_12_18_090000_budget_stock.php'))->up();
        $wh = DB::table('warehouse')->insertGetId(['nm_gudang' => 'Pusat', 'jenis' => 'stok', 'status' => 'Y']);
        DB::table('budget_rutin_header')->insert(['code_budget' => 'BUD2612001', 'id_warehouse' => $wh, 'rev' => 1]);
        DB::table('budget_rutin_detail')->insert([['code_budget' => 'BUD2612001', 'id_barang' => $this->pen, 'kebutuhan_month' => 10, 'price_reference' => 1000, 'total_price' => 10000],
            ['code_budget' => 'BUD2612001', 'id_barang' => $this->pencil, 'kebutuhan_month' => 4, 'price_reference' => 500, 'total_price' => 2000]]);
        $h = $this->submit(null, ['items' => [['id_barang' => $this->pen, 'price_ref_new' => '1200', 'price_ref_high_new' => '1800', 'expired' => 3]]]);
        $this->login($this->approver())->post("/approval/price-sup/{$h->id}", ['action' => 'approve'])->assertSessionHasNoErrors();
        $rows = DB::table('budget_rutin_detail')->orderBy('id_barang')->get()->keyBy('id_barang');
        $this->assertEquals([1800, 18000], [$rows[$this->pen]->price_reference, $rows[$this->pen]->total_price]);
        $this->assertEquals([500, 2000], [$rows[$this->pencil]->price_reference, $rows[$this->pencil]->total_price], 'barang lain tidak berubah');
    }

    public function test_reject_wajib_alasan_dan_tidak_mengubah_master(): void
    {
        $h = $this->submit();
        $u = $this->approver();
        $this->login($u)->post("/approval/price-sup/{$h->id}", ['action' => 'reject', 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->login($u)->post("/approval/price-sup/{$h->id}", ['action' => 'Approve'])->assertSessionHasErrors('action');
        $this->login($u)->post("/approval/price-sup/{$h->id}", ['action' => 'reject', 'reason' => 'Harga terlalu tinggi'])->assertSessionHasNoErrors();

        $r = DB::table('tr_price_sup_barang_stok_header')->find($h->id);
        $this->assertSame(['2', 'Harga terlalu tinggi'], [$r->status, $r->rejected_reason]);
        $this->assertSame(1000.0, (float) DB::table('accessories')->where('id', $this->pen)->value('price_ref'));
        $this->assertSame(1, DB::table('tr_price_history_log')->where('action', 'rejected')->count());
    }

    public function test_superadmin_boleh_approve_dan_reject_dokumen_sendiri(): void
    {
        $a = $this->submit($this->root);
        $b = $this->submit($this->root, ['items' => [['id_barang' => $this->pencil, 'price_ref_new' => '300', 'price_ref_high_new' => '400', 'expired' => 3]]]);
        $this->login($this->root)->get("/approval/price-sup/{$a->id}")->assertOk()->assertInertia(fn ($p) => $p->where('own', false)->where('can.approve', true));
        $this->login($this->root)->post("/approval/price-sup/{$a->id}", ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->login($this->root)->post("/approval/price-sup/{$b->id}", ['action' => 'reject', 'reason' => 'Salah input'])->assertSessionHasNoErrors();
        $this->assertSame(['1', '2'], [DB::table('tr_price_sup_barang_stok_header')->where('id', $a->id)->value('status'), DB::table('tr_price_sup_barang_stok_header')->where('id', $b->id)->value('status')]);
    }

    public function test_pengaju_tidak_boleh_approve_sendiri_dan_izin_approve(): void
    {
        $u = $this->approver();
        $this->grant($u, 'master_data.price_sup', 'lihat', 'tambah');
        $own = $this->submit($u);
        $this->login($u)->post("/approval/price-sup/{$own->id}", ['action' => 'approve'])->assertSessionHasErrors('status');
        $this->login($u)->get("/approval/price-sup/{$own->id}")->assertOk()->assertInertia(fn ($p) => $p->where('own', true)->where('can.approve', false));
        $this->assertSame('0', DB::table('tr_price_sup_barang_stok_header')->where('id', $own->id)->value('status'));

        $viewer = $this->account('lihat_saja');
        $this->grant($viewer, 'approval_price_barang_stok', 'lihat');
        $this->login($viewer)->get('/approval/price-sup')->assertOk();
        $this->login($viewer)->post("/approval/price-sup/{$own->id}", ['action' => 'approve'])->assertForbidden();
        $this->login($this->account('tamu'))->get('/approval/price-sup')->assertForbidden();
    }
}
