<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\Coa;
use App\Support\KasbonPr;
use App\Support\KasbonPrPdf;
use App\Support\PrAsset;
use App\Support\PrDepartemen;
use App\Support\PrStok;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Kasbon dari PR (RE expense Sendigs, bagian Kasbon): PR Disetujui bermetode Kasbon dijadikan kasbon, Finance memilih COA, lalu Management menyetujui.
 * Kasus yang di Sendigs lolos (approve tanpa hak, lompat level, nominal dari klien, dua kasbon untuk satu PR, PR belum disetujui ikut muncul, upload bebas)
 * di sini diuji sebagai penolakan.
 */
class KasbonPrTest extends MasterTestCase
{
    private int $dept;

    private int $unit;

    private int $cat;

    private int $itemA;

    private int $itemB;

    private User $root;

    private User $maker;

    private User $other;

    private User $fin;

    private User $mgr;

    private User $lister;

    private User $viewer;

    private string $docRoot;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-kpr-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok', '2026_12_11_090000_coa_expense',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        config(['database.connections.gl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'labmania.coa_connection' => 'gl_test']);
        DB::connection('gl_test')->statement('CREATE TABLE coa_master (id INTEGER PRIMARY KEY, no_perkiraan TEXT, nama TEXT, kdcab TEXT, level TEXT)');
        Coa::query()->insert([['id' => 1, 'no_perkiraan' => '1304-01-01', 'nama' => 'Kasbon Operasional', 'level' => '5'], ['id' => 2, 'no_perkiraan' => '1305-01-01', 'nama' => 'Kasbon Proyek', 'level' => '5'],
            ['id' => 3, 'no_perkiraan' => '6101-01-01', 'nama' => 'Biaya Listrik', 'level' => '5']]);
        DB::table('coa_expense')->insert([['jenis_pengeluaran' => 'Kasbon', 'coa' => '1304-01-01;1305-01-01;9999-99-99'], ['jenis_pengeluaran' => 'Expense', 'coa' => '6101-01-01']]);
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Finance', 'aktif' => 1]);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $mk = fn (string $code, string $name) => DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_unit' => $this->unit, 'id_unit_gudang' => $box, 'konversi' => 10, 'status' => '1',
            'price_ref_use' => 1000, 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk('ATK-1', 'Kertas A4');
        $this->itemB = $mk('ATK-2', 'Pulpen');
        $this->root = $this->admin();
        $this->maker = $this->account('kp_maker');
        $this->other = $this->account('kp_other');
        $this->fin = $this->account('kp_fin');
        $this->mgr = $this->account('kp_mgr');
        $this->lister = $this->account('kp_lister');
        $this->viewer = $this->account('kp_viewer');
        foreach ([$this->maker, $this->other] as $u) {
            $this->grant($u, 'kasbon_pr', 'lihat', 'tambah', 'ubah', 'hapus');
        }
        $this->grant($this->viewer, 'kasbon_pr', 'lihat');
        $this->grant($this->lister, 'kasbon_pr_list', 'lihat');
        $this->grant($this->fin, 'approval_kasbon_pr_finance', 'lihat', 'approve');
        $this->grant($this->mgr, 'approval_kasbon_pr_management', 'lihat', 'approve');
    }

    protected function tearDown(): void
    {
        DB::purge('gl_test');
        File::deleteDirectory($this->docRoot);
        parent::tearDown();
    }

    private function grant(User $u, string $menu, string ...$actions): void
    {
        foreach ($actions as $a) {
            DB::table('ms_user_akses')->insert(['id_user' => $u->id_user, 'id_menu' => DB::table('ms_menu')->where('kode', $menu)->value('id'), 'aksi' => $a]);
        }
    }

    private function n(): string
    {
        return str_pad((string) ++$this->seq, 4, '0', STR_PAD_LEFT);
    }

    /** PR Departemen Disetujui bermetode Kasbon: 2 item (qty 2 harga 5.000 dan qty 1 harga 4.000 direvisi menjadi qty 3 harga 3.000). Nilai PR 19.000. */
    private function dept(array $o = []): int
    {
        $n = $this->n();
        $id = DB::table('pr_departemen')->insertGetId($o + ['no_pengajuan' => 'PLN2612'.$n, 'no_pr' => 'PRN2612'.$n, 'id_departemen' => $this->dept, 'project_name' => 'Proyek '.$n, 'tingkat_pr' => 'normal',
            'qty' => 2, 'harga' => 5000, 'app_finance_by' => $this->mgr->id_user, 'app_finance_date' => now(), 'app_management_by' => $this->mgr->id_user, 'app_management_date' => now(),
            'metode_pembelian' => 2, 'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_departemen_detail')->insert([
            ['id_pr_departemen' => $id, 'nm_barang' => 'Kertas '.$n, 'spec' => 'A4', 'qty' => 2, 'id_satuan' => $this->unit, 'id_coa' => 1, 'harga' => 5000, 'qty_rev' => null, 'harga_rev' => null, 'tanggal' => '2026-12-30'],
            ['id_pr_departemen' => $id, 'nm_barang' => 'Map '.$n, 'spec' => null, 'qty' => 1, 'id_satuan' => $this->unit, 'id_coa' => 1, 'harga' => 4000, 'qty_rev' => 3, 'harga_rev' => 3000, 'tanggal' => '2026-12-30'],
        ]);

        return $id;
    }

    /** PR Stok Disetujui bermetode Kasbon: Kertas qty 5 harga 2.000 (disetujui), Pulpen ditolak. Nilai PR 10.000. */
    private function stok(array $o = []): int
    {
        $n = $this->n();
        $id = DB::table('pr_stok_header')->insertGetId($o + ['no_pengajuan' => 'P2612'.$n, 'no_pr' => 'PR2612'.$n, 'id_category' => $this->cat, 'tgl_pr' => '2026-12-20', 'tgl_dibutuhkan' => '2027-01-20',
            'tingkat_pr' => 'normal', 'qty_propose' => 5, 'nilai_budget' => 1, 'nilai_pengajuan' => 1, 'no_rev' => 0, 'app_by' => $this->mgr->id_user, 'app_date' => now(), 'metode_pembelian' => '2',
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_stok_detail')->insert([['id_pr_stok' => $id, 'id_barang' => $this->itemA, 'qty' => 5, 'harga' => 2000, 'status_app' => 'Y'],
            ['id_pr_stok' => $id, 'id_barang' => $this->itemB, 'qty' => 3, 'harga' => 900, 'status_app' => 'D']]);

        return $id;
    }

    /** PR Asset Disetujui bermetode Kasbon: Laptop qty 3, nilai PR 9.000.000 (harga acuan 3.000.000). */
    private function asset(array $o = []): int
    {
        $n = $this->n();
        $plan = DB::table('asset_planning')->insertGetId(['code_plan' => 'PLA2612'.substr($n, 1), 'id_dept' => $this->dept, 'nama_asset' => 'Laptop', 'tahun' => 2026, 'bulan' => 12, 'coa' => '1501-01-01',
            'nm_coa' => 'Peralatan', 'budget' => 9000000, 'qty' => 3, 'phase' => 'disetujui', 'deleted' => 'N']);
        $id = DB::table('pr_asset_header')->insertGetId($o + ['no_pr' => 'PRA26'.$n, 'id_asset_planning' => $plan, 'code_plan' => 'PLA2612'.substr($n, 1), 'id_dept' => $this->dept, 'tgl_pr' => '2026-12-20',
            'dokumen_path' => 'uploads/pr_asset/dok'.$n.'.pdf', 'dokumen_nama' => 'dok.pdf', 'app_by' => $this->mgr->id_user, 'app_date' => now(), 'metode_pembelian' => '2',
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_asset_detail')->insert(['id_pr_asset' => $id, 'id_barang' => 'PLA2612'.substr($n, 1), 'nm_barang' => 'Laptop', 'no_coa' => '1501-01-01', 'nm_coa' => 'Peralatan', 'qty' => 3,
            'nilai_pr' => 9000000, 'tgl_dibutuhkan' => '2026-12-31']);

        return $id;
    }

    private function pdf(string $name = 'a.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /** Isian form: harga memakai harga acuan PR kecuali ditimpa. */
    private function body(string $jenis, int $pr, array $o = []): array
    {
        $harga = [];
        foreach (KasbonPr::prItems($jenis, $pr) as $i) {
            $harga[$i['ref']] = $i['harga'];
        }

        return $o + ['jenis_pr' => $jenis, 'id_pr' => $pr, 'tgl_doc' => '2026-12-20', 'keperluan' => 'Pembelian kebutuhan', 'keterangan' => 'Kasbon pembelian PR', 'bank' => 'BCA',
            'no_rekening' => '1234567890', 'nama_rekening' => 'Budi Santoso', 'harga' => $harga];
    }

    private function make(string $jenis, int $pr, ?User $by = null, array $o = []): int
    {
        $this->login($by ?? $this->maker)->post('/kasbon-pr', $this->body($jenis, $pr, $o))->assertSessionHasNoErrors();

        return (int) DB::table('kasbon_pr')->orderByDesc('id')->value('id');
    }

    private function decide(User $by, string $level, int $id, string $aksi, array $body = [])
    {
        return $this->login($by)->post("/approval/kasbon-pr/{$level}/{$id}/{$aksi}", $body);
    }

    private function phase(int $id): string
    {
        return (string) DB::table('kasbon_pr')->where('id', $id)->value('phase');
    }

    private function ids(string $jenis): array
    {
        return array_column($this->login($this->maker)->getJson('/kasbon-pr/candidates?jenis='.$jenis)->assertOk()->json('data'), 'id');
    }

    private function approveAll(int $id): void
    {
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasNoErrors();
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
    }

    public function test_migrasi_membuat_tabel_dan_empat_menu_tanpa_hak_otomatis(): void
    {
        foreach (['kasbon_pr', 'kasbon_pr_detail', 'kasbon_pr_lampiran', 'kasbon_pr_log'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $menu = fn (string $kode) => DB::table('ms_menu')->where('kode', $kode)->first();
        $this->assertSame([['/kasbon-pr', 7], ['/kasbon-pr/semua', 7], ['/approval/kasbon-pr/finance', 3], ['/approval/kasbon-pr/management', 3]], array_map(
            fn ($k) => [$menu($k)->link, (int) $menu($k)->kelompok], ['kasbon_pr', 'kasbon_pr_list', 'approval_kasbon_pr_finance', 'approval_kasbon_pr_management']));
        $aksi = fn (string $kode) => DB::table('ms_menu_aksi')->where('id_menu', $menu($kode)->id)->orderBy('aksi')->pluck('aksi')->all();
        $this->assertSame([['hapus', 'lihat', 'tambah', 'ubah'], ['lihat'], ['approve', 'lihat'], ['approve', 'lihat']], [$aksi('kasbon_pr'), $aksi('kasbon_pr_list'), $aksi('approval_kasbon_pr_finance'),
            $aksi('approval_kasbon_pr_management')]);
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Kasbon', config('navigation-groups.m_non_operation')[7]);
        (require base_path('database/migrations/2026_12_24_090000_kasbon_pr.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'kasbon_pr')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $pr = $this->asset();
        $id = $this->make('asset', $pr);
        $as = $this->login($this->account('kp_nobody'));
        $as->get('/kasbon-pr')->assertForbidden();
        $as->getJson('/kasbon-pr/data')->assertForbidden();
        $as->get('/kasbon-pr/semua')->assertForbidden();
        $as->get('/kasbon-pr/create')->assertForbidden();
        $as->getJson('/kasbon-pr/candidates?jenis=asset')->assertForbidden();
        $as->getJson("/kasbon-pr/pr/asset/{$pr}")->assertForbidden();
        $as->post('/kasbon-pr', $this->body('asset', $this->asset()))->assertForbidden();
        $as->get("/kasbon-pr/{$id}")->assertForbidden();
        $as->get("/kasbon-pr/{$id}/print")->assertForbidden();
        $as->get("/kasbon-pr/{$id}/edit")->assertForbidden();
        $as->post("/kasbon-pr/{$id}", $this->body('asset', $pr))->assertForbidden();
        $as->post("/kasbon-pr/{$id}/batal", ['alasan' => 'x'])->assertForbidden();
        foreach (['finance', 'management'] as $level) {
            $as->get("/approval/kasbon-pr/{$level}")->assertForbidden();
            $as->getJson("/approval/kasbon-pr/{$level}/data")->assertForbidden();
            $as->post("/approval/kasbon-pr/{$level}/{$id}/setuju")->assertForbidden();
        }
        // Hak lain tidak berlaku: hanya-lihat tidak menambah/mengubah/membatalkan; hak Finance tidak berlaku di Management dan sebaliknya; pemilik hak tambah tidak memutuskan.
        $v = $this->login($this->viewer);
        $v->get('/kasbon-pr/create')->assertForbidden();
        $v->post('/kasbon-pr', $this->body('asset', $this->asset()))->assertForbidden();
        $v->post("/kasbon-pr/{$id}/batal", ['alasan' => 'x'])->assertForbidden();
        $this->decide($this->fin, 'management', $id, 'setuju')->assertForbidden();
        $this->decide($this->mgr, 'finance', $id, 'setuju')->assertForbidden();
        $this->decide($this->maker, 'finance', $id, 'setuju')->assertForbidden();
        $this->login($this->fin)->get('/kasbon-pr/create')->assertForbidden();
        $this->assertSame('menunggu_finance', $this->phase($id));
    }

    public function test_pr_yang_layak_hanya_disetujui_bermetode_kasbon_dan_belum_punya_kasbon_aktif(): void
    {
        $ok = $this->dept();
        $this->dept(['metode_pembelian' => 3]);
        $this->dept(['metode_pembelian' => null]);
        $this->dept(['app_management_by' => null, 'app_management_date' => null]);
        $this->dept(['tolak_management_by' => $this->mgr->id_user]);
        $this->dept(['closed_date' => now()]);
        $this->assertSame([$ok], $this->ids('departemen'));
        $s = $this->stok();
        $this->stok(['metode_pembelian' => '1']);
        $this->stok(['app_by' => null, 'app_date' => null]);
        $this->stok(['closed_date' => now()]);
        $this->assertSame([$s], $this->ids('stok'));
        $a = $this->asset();
        $this->asset(['metode_pembelian' => null]);
        $this->asset(['tolak_by' => $this->mgr->id_user]);
        $this->assertSame([$a], $this->ids('asset'));
        $this->make('asset', $a);
        $this->assertSame([], $this->ids('asset'), 'PR dengan kasbon aktif keluar dari daftar');
        $this->login($this->maker)->getJson('/kasbon-pr/candidates?jenis=material')->assertStatus(422);
        $this->login($this->maker)->getJson('/kasbon-pr/candidates')->assertStatus(422);
        $row = $this->login($this->maker)->getJson('/kasbon-pr/candidates?jenis=stok')->json('data.0');
        $this->assertSame(['stok:'.$s, 'ATK'], [$row['key'], $row['departemen']]);
    }

    public function test_item_dan_harga_acuan_per_jenis_pr(): void
    {
        $d = $this->dept();
        $s = $this->stok();
        $a = $this->asset();
        $p = fn (string $jenis, int $id) => $this->login($this->maker)->getJson("/kasbon-pr/pr/{$jenis}/{$id}")->assertOk()->json();
        $dept = $p('departemen', $d);
        $this->assertSame([['2.00', '5000.00'], ['3.00', '3000.00']], array_map(fn ($i) => [$i['qty'], $i['harga']], $dept['items']), 'item direvisi memakai qty dan harga revisi');
        $this->assertSame(['19000.00', 'pcs'], [$dept['nilai_pr'], $dept['items'][0]['unit']]);
        $stok = $p('stok', $s);
        $this->assertSame([['Kertas A4', '5.00', '2000.00']], array_map(fn ($i) => [$i['nama'], $i['qty'], $i['harga']], $stok['items']), 'hanya barang yang disetujui');
        $this->assertSame('10000.00', $stok['nilai_pr']);
        $asset = $p('asset', $a);
        $this->assertSame([['Laptop', '3.00', '3000000.00']], array_map(fn ($i) => [$i['nama'], $i['qty'], $i['harga']], $asset['items']));
        $this->assertSame([[['name' => 'dok.pdf', 'href' => '/documents/pr_asset/'.$a]], '9000000.00'], [$asset['documents'], $asset['nilai_pr']]);
        $this->login($this->maker)->getJson('/kasbon-pr/pr/departemen/99999')->assertNotFound();
        $this->login($this->maker)->getJson('/kasbon-pr/pr/material/'.$d)->assertNotFound();
        $closed = $this->dept(['closed_date' => now()]);
        $this->login($this->maker)->getJson("/kasbon-pr/pr/departemen/{$closed}")->assertNotFound();
    }

    public function test_buat_kasbon_menghitung_nominal_di_server_bukan_dari_klien(): void
    {
        $pr = $this->dept();
        $this->login($this->maker)->post('/kasbon-pr', $this->body('departemen', $pr, ['nominal' => 1, 'nilai_pr' => 1, 'jumlah_kasbon' => 5, 'phase' => 'disetujui', 'lampiran' => [$this->pdf()]]))
            ->assertSessionHasNoErrors()->assertRedirect('/kasbon-pr');
        $k = DB::table('kasbon_pr')->first();
        $this->assertSame(['KS-2026-00001', 'departemen', $pr, 'PRN26120001', $this->dept, 'menunggu_finance', 19000.0, 19000.0, null, 'departemen:'.$pr, $this->maker->id_user],
            [$k->no_doc, $k->jenis_pr, (int) $k->id_pr, $k->no_pr, (int) $k->id_dept, $k->phase, (float) $k->nominal, (float) $k->nilai_pr, $k->alasan_lebih, $k->aktif_key, (int) $k->created_by]);
        $lines = DB::table('kasbon_pr_detail')->where('id_kasbon', $k->id)->orderBy('id')->get();
        $this->assertSame([[2.0, 5000.0, 10000.0, 'pcs'], [3.0, 3000.0, 9000.0, 'pcs']], $lines->map(fn ($l) => [(float) $l->qty, (float) $l->harga, (float) $l->total, $l->unit])->all(), 'qty dari PR');
        $this->assertSame(['ajukan'], DB::table('kasbon_pr_log')->where('id_kasbon', $k->id)->pluck('aksi')->all());
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'KS-2026-00001')->where('action', 'Tambah')->first());
        $this->assertSame(1, DB::table('kasbon_pr_lampiran')->where('id_kasbon', $k->id)->count());
        $this->assertCount(1, glob($this->docRoot.'/uploads/kasbon_pr/*'));
        // Harga diisi pengaju menentukan nominal; qty tetap dari PR walau klien mencoba mengubahnya.
        $s = $this->stok();
        $ref = KasbonPr::prItems('stok', $s)[0]['ref'];
        $this->login($this->maker)->post('/kasbon-pr', $this->body('stok', $s, ['harga' => [$ref => '1500'], 'qty' => [$ref => 99]]))->assertSessionHasNoErrors();
        $this->assertSame([7500.0, 10000.0], [(float) DB::table('kasbon_pr')->orderByDesc('id')->value('nominal'), (float) DB::table('kasbon_pr')->orderByDesc('id')->value('nilai_pr')]);
        $a = $this->asset();
        $this->make('asset', $a);
        $this->assertSame(9000000.0, (float) DB::table('kasbon_pr')->orderByDesc('id')->value('nominal'));
    }

    public function test_validasi_isian_dan_harga(): void
    {
        $pr = $this->dept();
        $ref = array_column(KasbonPr::prItems('departemen', $pr), 'ref');
        $bad = fn (array $o, array $errors) => $this->login($this->maker)->post('/kasbon-pr', $this->body('departemen', $pr, $o))->assertSessionHasErrors($errors);
        $bad(['tgl_doc' => ''], ['tgl_doc' => 'Tanggal wajib diisi dengan tanggal yang valid.']);
        $bad(['tgl_doc' => '2026-02-30'], ['tgl_doc' => 'Tanggal wajib diisi dengan tanggal yang valid.']);
        $bad(['keperluan' => '  '], ['keperluan' => 'Keperluan tidak boleh kosong.']);
        $bad(['keterangan' => ''], ['keterangan' => 'Keterangan tidak boleh kosong.']);
        $bad(['bank' => ''], ['bank' => 'Bank tidak boleh kosong.']);
        $bad(['no_rekening' => ''], ['no_rekening' => 'Nomor rekening tidak boleh kosong.']);
        $bad(['nama_rekening' => ''], ['nama_rekening' => 'Nama rekening tidak boleh kosong.']);
        $bad(['keperluan' => str_repeat('x', 256)], ['keperluan' => 'Keperluan maksimal 255 karakter.']);
        $msg = 'Harga satuan semua item harus diisi dengan angka lebih besar dari 0 (maksimal 15 digit, 2 desimal).';
        foreach ([[], [$ref[0] => '1000'], [$ref[0] => '0', $ref[1] => '1000'], [$ref[0] => '-5', $ref[1] => '1000'], [$ref[0] => 'abc', $ref[1] => '1000'], [$ref[0] => '1.234', $ref[1] => '1000'],
            [$ref[0] => '1234567890123456', $ref[1] => '1000']] as $h) {
            $bad(['harga' => $h], ['harga' => $msg]);
        }
        $bad(['harga' => 'x'], ['harga' => 'Data harga tidak valid. Muat ulang halaman lalu coba lagi.']);
        $bad(['id_pr' => 0], ['id_pr' => 'No. PR wajib dipilih terlebih dahulu.']);
        $bad(['jenis_pr' => 'material'], ['id_pr' => 'No. PR wajib dipilih terlebih dahulu.']);
        $bad(['id_pr' => 999999], ['id_pr' => 'PR tidak ditemukan.']);
        $bad(['nama_rekening' => ['x']], ['nama_rekening' => 'Nama rekening tidak boleh kosong.']);
        $this->assertSame(0, DB::table('kasbon_pr')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/kasbon_pr/*') ?: [], 'tidak ada berkas tersisa');
        $this->login($this->maker)->post('/kasbon-pr', $this->body('departemen', $pr, ['harga' => [$ref[0] => '1.000.5', $ref[1] => '1']]))->assertSessionHasErrors('harga');
    }

    public function test_nominal_melebihi_nilai_pr_wajib_beralasan(): void
    {
        $pr = $this->stok();
        $ref = KasbonPr::prItems('stok', $pr)[0]['ref'];
        $over = ['harga' => [$ref => '2200']];
        $this->login($this->maker)->post('/kasbon-pr', $this->body('stok', $pr, $over))->assertSessionHasErrors(['alasan_lebih' => 'Nominal kasbon (Rp 11.000) melebihi nilai PR (Rp 10.000); alasan wajib diisi.']);
        $this->login($this->maker)->post('/kasbon-pr', $this->body('stok', $pr, $over + ['alasan_lebih' => str_repeat('x', 301)]))->assertSessionHasErrors('alasan_lebih');
        $this->assertSame(0, DB::table('kasbon_pr')->count());
        $this->login($this->maker)->post('/kasbon-pr', $this->body('stok', $pr, $over + ['alasan_lebih' => 'Harga naik']))->assertSessionHasNoErrors();
        $k = DB::table('kasbon_pr')->first();
        $this->assertSame([11000.0, 10000.0, 'Harga naik'], [(float) $k->nominal, (float) $k->nilai_pr, $k->alasan_lebih]);
        // Di bawah nilai PR tidak perlu alasan, dan alasan yang tidak perlu tidak disimpan.
        $pr2 = $this->stok();
        $ref2 = KasbonPr::prItems('stok', $pr2)[0]['ref'];
        $this->login($this->maker)->post('/kasbon-pr', $this->body('stok', $pr2, ['harga' => [$ref2 => '1000'], 'alasan_lebih' => 'tidak perlu']))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('kasbon_pr')->orderByDesc('id')->value('alasan_lebih'));
    }

    public function test_satu_pr_satu_kasbon_aktif_dan_pembatalan_melepas_pr(): void
    {
        $pr = $this->asset();
        $id = $this->make('asset', $pr);
        $this->login($this->other)->post('/kasbon-pr', $this->body('asset', $pr))->assertSessionHasErrors(['id_pr' => 'PR PRA260001 sudah memiliki kasbon (KS-2026-00001).']);
        $this->assertSame(1, DB::table('kasbon_pr')->count());
        $this->login($this->maker)->post("/kasbon-pr/{$id}/batal", ['alasan' => 'Salah isi'])->assertSessionHasNoErrors()->assertRedirect('/kasbon-pr');
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['dibatalkan', null, 'Salah isi', $this->maker->id_user], [$k->phase, $k->aktif_key, $k->alasan_close, (int) $k->closed_by]);
        $this->assertSame([$pr], $this->ids('asset'), 'PR muncul lagi');
        $new = $this->make('asset', $pr, $this->other);
        $this->assertSame(['KS-2026-00002', 'aktif'], [DB::table('kasbon_pr')->find($new)->no_doc, DB::table('kasbon_pr')->find($new)->aktif_key ? 'aktif' : '-']);
        $this->assertSame(['ajukan', 'batal'], DB::table('kasbon_pr_log')->where('id_kasbon', $id)->orderBy('id')->pluck('aksi')->all());
        // PR belum layak ditolak dengan pesan jelas.
        $w = $this->asset(['app_by' => null, 'app_date' => null]);
        $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $w))->assertSessionHasErrors(['id_pr' => 'PR PRA260002 belum berstatus Disetujui atau sudah ditutup.']);
        $m = $this->asset(['metode_pembelian' => '3']);
        $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $m))->assertSessionHasErrors(['id_pr' => 'PR PRA260003 tidak bermetode pembelian Kasbon.']);
    }

    public function test_nomor_berurutan_reset_tahunan_dan_berhenti_di_99999(): void
    {
        $a = $this->make('asset', $this->asset());
        $b = $this->make('stok', $this->stok());
        $this->assertSame(['KS-2026-00001', 'KS-2026-00002'], DB::table('kasbon_pr')->whereIn('id', [$a, $b])->orderBy('id')->pluck('no_doc')->all());
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->make('asset', $this->asset());
        $this->assertSame('KS-2027-00001', DB::table('kasbon_pr')->orderByDesc('id')->value('no_doc'), 'nomor reset tiap tahun');
        DB::table('kasbon_pr')->insert(['no_doc' => 'KS-2027-99999', 'jenis_pr' => 'asset', 'id_pr' => 99999, 'no_pr' => 'X', 'tgl_doc' => '2027-01-05', 'keperluan' => 'x', 'keterangan' => 'x', 'nominal' => 1,
            'nilai_pr' => 1, 'bank' => 'x', 'no_rekening' => 'x', 'nama_rekening' => 'x']);
        $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $this->asset()))->assertSessionHasErrors(['nomor' => 'Nomor kasbon tahun ini sudah mencapai batas 99999.']);
    }

    public function test_pengaju_mengisi_coa_di_form_dan_finance_dapat_mengubahnya(): void
    {
        $as = $this->login($this->maker);
        $as->getJson('/kasbon-pr/coa')->assertOk();
        $this->assertSame(['1304-01-01', '1305-01-01'], array_column($as->getJson('/kasbon-pr/coa')->json('data'), 'no'));
        $this->login($this->fin)->getJson('/kasbon-pr/coa')->assertForbidden();
        $pr = $this->asset();
        $as = $this->login($this->maker);
        $as->post('/kasbon-pr', $this->body('asset', $pr, ['coa' => '6101-01-01']))->assertSessionHasErrors('coa'); // bukan jenis Kasbon
        $as->post('/kasbon-pr', $this->body('asset', $pr, ['coa' => '9999-99-99']))->assertSessionHasErrors('coa'); // tidak ada di GL level 5
        $id = $this->make('asset', $pr, null, ['coa' => '1304-01-01']);
        $k = DB::table('kasbon_pr')->where('id', $id)->first();
        $this->assertSame(['1304-01-01', 'Kasbon Operasional'], [$k->coa, $k->nm_coa]);
        $as = $this->login($this->maker);
        // COA pengaju terbawa saat revisi; Finance memilih lain dan itulah yang tercatat.
        $as->post("/kasbon-pr/{$id}", $this->body('asset', $pr, ['coa' => '1305-01-01']))->assertSessionHasNoErrors();
        $this->assertSame('1305-01-01', DB::table('kasbon_pr')->where('id', $id)->value('coa'));
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('1304-01-01', DB::table('kasbon_pr')->where('id', $id)->value('coa'));
        // COA tetap opsional bagi pengaju (Sendigs tidak mewajibkannya).
        $this->assertNull(DB::table('kasbon_pr')->where('id', $this->make('asset', $this->asset()))->value('coa'));
    }

    public function test_alur_dua_tingkat_mencatat_approver_coa_dan_riwayat(): void
    {
        $id = $this->make('departemen', $this->dept());
        $this->decide($this->fin, 'finance', $id, 'setuju')->assertSessionHasErrors(['coa' => 'COA kasbon harus dipilih Finance sebelum menyetujui.']);
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '6101-01-01'])->assertSessionHasErrors(['coa' => 'COA harus dipilih dari daftar COA jenis Kasbon (Master COA).']);
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '9999-99-99'])->assertSessionHasErrors(['coa' => 'COA 9999-99-99 tidak ditemukan di daftar COA (GL level 5).']);
        $this->assertSame('menunggu_finance', $this->phase($id));
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1305-01-01', 'catatan' => 'Sesuai'])->assertSessionHasNoErrors()->assertRedirect('/approval/kasbon-pr/finance');
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['menunggu_management', $this->fin->id_user, 'Sesuai', '1305-01-01', 'Kasbon Proyek', null], [$k->phase, (int) $k->app_finance_by, $k->catatan_finance, $k->coa, $k->nm_coa, $k->app_management_by]);
        $this->assertNotNull($k->app_finance_date);
        $this->travelTo(now()->addDay());
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['disetujui', $this->mgr->id_user, '1305-01-01'], [$k->phase, (int) $k->app_management_by, $k->coa], 'COA Finance tidak diubah Management');
        $this->assertNotSame($k->app_finance_date, $k->app_management_date);
        $this->assertSame(['ajukan', 'setuju_finance', 'setuju_management'], DB::table('kasbon_pr_log')->where('id_kasbon', $id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame(2, DB::table('logs')->where('ref_table', 'kasbon_pr')->where('action', 'Approve')->count());
        $this->assertSame('PRN26120001', DB::table('pr_departemen')->value('no_pr'), 'PR tidak berubah');
    }

    public function test_level_tidak_bisa_dilompati_dan_keputusan_final(): void
    {
        $id = $this->make('stok', $this->stok());
        $this->decide($this->mgr, 'management', $id, 'setuju')->assertSessionHasErrors(['id' => 'Kasbon ini tidak sedang menunggu approval Management (status: Waiting Approval Finance).']);
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame('menunggu_finance', $this->phase($id));
        $this->approveAll($id);
        $again = 'Kasbon ini tidak sedang menunggu approval Finance (status: Approved).';
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasErrors(['id' => $again]);
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => 'terlambat'])->assertSessionHasErrors(['id' => $again]);
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'terlambat'])->assertSessionHasErrors('id');
        $this->assertSame('disetujui', $this->phase($id));
        $this->decide($this->fin, 'finance', 99999, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasErrors(['id' => 'Kasbon tidak ditemukan.']);
        $this->login($this->fin)->post("/approval/kasbon-pr/finance/{$id}/lain")->assertNotFound();
        $this->login($this->fin)->post("/approval/kasbon-pr/bebas/{$id}/setuju")->assertNotFound();
        $this->login($this->fin)->getJson('/approval/kasbon-pr/management/coa')->assertNotFound(); // COA hanya dipilih di level Finance
        $this->login($this->mgr)->getJson('/approval/kasbon-pr/finance/coa')->assertForbidden();
    }

    public function test_pengaju_tidak_menyetujui_sendiri_kecuali_superadmin(): void
    {
        $both = $this->account('kp_both');
        $this->grant($both, 'kasbon_pr', 'lihat', 'tambah');
        $this->grant($both, 'approval_kasbon_pr_finance', 'lihat', 'approve');
        $this->grant($both, 'approval_kasbon_pr_management', 'lihat', 'approve');
        $id = $this->make('asset', $this->asset(), $both);
        $this->decide($both, 'finance', $id, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasErrors(['id' => 'Anda tidak dapat memutuskan kasbon yang Anda ajukan sendiri.']);
        $flag = fn (User $u) => collect($this->login($u)->getJson('/approval/kasbon-pr/finance/data?draw=1&tab=wait')->assertOk()->json('data'))->firstWhere('id', $id)['can_decide'];
        $this->assertFalse($flag($both));
        $this->assertTrue($flag($this->fin));
        $this->decide($this->root, 'finance', $id, 'setuju', ['coa' => '1304-01-01'])->assertSessionHasNoErrors();
        $this->decide($both, 'management', $id, 'setuju')->assertSessionHasErrors(['id' => 'Anda tidak dapat memutuskan kasbon yang Anda ajukan sendiri.']);
        $this->decide($this->root, 'management', $id, 'setuju')->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $this->phase($id));
    }

    public function test_tolak_wajib_alasan_lalu_revisi_dan_ajukan_ulang_dari_level_1(): void
    {
        $pr = $this->dept();
        $id = $this->make('departemen', $pr, null, ['lampiran' => [$this->pdf()]]);
        $this->decide($this->fin, 'finance', $id, 'tolak')->assertSessionHasErrors(['alasan' => 'Alasan tolak harus diisi.']);
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => '  '])->assertSessionHasErrors('alasan');
        $this->decide($this->fin, 'finance', $id, 'tolak', ['alasan' => 'Rekening salah'])->assertSessionHasNoErrors();
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['ditolak_finance', 'Rekening salah', $this->fin->id_user], [$k->phase, $k->tolak_alasan, (int) $k->tolak_by]);
        $this->assertNotNull($k->aktif_key, 'PR tetap dipegang kasbon yang ditolak');
        $this->login($this->other)->post("/kasbon-pr/{$id}", $this->body('departemen', $pr))->assertSessionHasErrors(['id' => 'Hanya pembuat kasbon (atau Superadmin) yang dapat mengubahnya.']);
        $this->login($this->maker)->post("/kasbon-pr/{$id}", $this->body('departemen', $pr, ['bank' => 'Mandiri', 'no_rekening' => '999', 'keep_lampiran' => [DB::table('kasbon_pr_lampiran')->value('id')]]))
            ->assertSessionHasNoErrors()->assertRedirect('/kasbon-pr');
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['menunggu_finance', 'Mandiri', '999', null, null, null], [$k->phase, $k->bank, $k->no_rekening, $k->tolak_alasan, $k->tolak_by, $k->coa]);
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01']);
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'Tunda'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak_management', $this->phase($id));
        $this->login($this->maker)->post("/kasbon-pr/{$id}", $this->body('departemen', $pr))->assertSessionHasNoErrors();
        $k = DB::table('kasbon_pr')->find($id);
        $this->assertSame(['menunggu_finance', null, null], [$k->phase, $k->app_finance_by, $k->tolak_alasan], 'ajukan ulang mengulang dari level 1');
        $this->assertNull($k->coa, 'COA hasil Finance tidak terbawa; kosong karena revisi ini tidak mengisi COA');
        $this->assertSame(0, DB::table('kasbon_pr_lampiran')->count(), 'lampiran yang tidak dipertahankan dihapus');
        $this->assertSame([], glob($this->docRoot.'/uploads/kasbon_pr/*') ?: [], 'berkas lama dibuang');
        $this->assertSame(['ajukan', 'tolak_finance', 'ajukan_ulang', 'setuju_finance', 'tolak_management', 'ajukan_ulang'], DB::table('kasbon_pr_log')->where('id_kasbon', $id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame('Rekening salah', DB::table('kasbon_pr_log')->where('aksi', 'tolak_finance')->value('note'));
    }

    public function test_edit_dan_batal_terkunci_setelah_lolos_finance_dan_hanya_pembuat(): void
    {
        $pr = $this->asset();
        $id = $this->make('asset', $pr);
        $this->login($this->other)->post("/kasbon-pr/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors(['id' => 'Hanya pembuat kasbon (atau Superadmin) yang dapat membatalkannya.']);
        $this->login($this->maker)->post("/kasbon-pr/{$id}/batal", [])->assertSessionHasErrors(['alasan' => 'Alasan pembatalan wajib diisi.']);
        $this->login($this->maker)->post("/kasbon-pr/{$id}", $this->body('asset', $pr, ['keperluan' => 'Revisi biasa']))->assertSessionHasNoErrors();
        $this->assertSame(['Revisi biasa', 'menunggu_finance'], [DB::table('kasbon_pr')->find($id)->keperluan, $this->phase($id)]);
        $this->assertSame(['ajukan'], DB::table('kasbon_pr_log')->where('id_kasbon', $id)->pluck('aksi')->all(), 'edit biasa bukan pengajuan ulang');
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01']);
        $locked = 'Kasbon ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa diubah lagi.';
        $this->login($this->maker)->post("/kasbon-pr/{$id}", $this->body('asset', $pr, ['keperluan' => 'Diam-diam']))->assertSessionHasErrors(['id' => $locked]);
        $this->login($this->root)->post("/kasbon-pr/{$id}", $this->body('asset', $pr))->assertSessionHasErrors(['id' => $locked]);
        $this->login($this->maker)->get("/kasbon-pr/{$id}/edit")->assertStatus(422);
        $this->login($this->maker)->post("/kasbon-pr/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors(['id' => 'Kasbon ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa dibatalkan.']);
        $this->decide($this->mgr, 'management', $id, 'setuju');
        $this->login($this->maker)->post("/kasbon-pr/{$id}/batal", ['alasan' => 'x'])->assertSessionHasErrors('id');
        $this->assertSame(['Revisi biasa', 'disetujui'], [DB::table('kasbon_pr')->find($id)->keperluan, $this->phase($id)]);
    }

    public function test_dokumen_divalidasi_maksimal_dua_dan_dibuang_bila_gagal(): void
    {
        $pr = $this->asset();
        $bad = fn (array $files, array $errors) => $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $pr, ['lampiran' => $files]))->assertSessionHasErrors($errors);
        $bad([UploadedFile::fake()->createWithContent('x.exe', 'MZ')], ['lampiran']);
        $bad([UploadedFile::fake()->createWithContent('x.pdf', 'bukan pdf sungguhan')], ['lampiran' => 'Isi berkas tidak sesuai ekstensi.']);
        $bad([$this->pdf('1.pdf'), $this->pdf('2.pdf'), $this->pdf('3.pdf')], ['lampiran' => 'Maksimal 2 dokumen.']);
        $bad([$this->pdf('1.pdf'), UploadedFile::fake()->createWithContent('x.exe', 'MZ')], ['lampiran']);
        $this->assertSame(0, DB::table('kasbon_pr')->count());
        $this->assertSame([], glob($this->docRoot.'/uploads/kasbon_pr/*') ?: [], 'tidak ada berkas tersisa');
        // Transaksi gagal setelah berkas tersimpan: berkas dibuang.
        $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $pr, ['id_pr' => 999999, 'lampiran' => [$this->pdf()]]))->assertSessionHasErrors('id_pr');
        $this->assertSame([], glob($this->docRoot.'/uploads/kasbon_pr/*') ?: []);
        $this->login($this->maker)->post('/kasbon-pr', $this->body('asset', $pr, ['lampiran' => [$this->pdf('1.pdf'), $this->pdf('2.pdf')]]))->assertSessionHasNoErrors();
        $this->assertCount(2, glob($this->docRoot.'/uploads/kasbon_pr/*'));
    }

    public function test_daftar_milik_sendiri_dan_kasbon_list_semua(): void
    {
        $mine = $this->make('asset', $this->asset());
        $theirs = $this->make('stok', $this->stok(), $this->other);
        $cancelled = $this->make('departemen', $this->dept(), $this->maker);
        $this->login($this->maker)->post("/kasbon-pr/{$cancelled}/batal", ['alasan' => 'x']);
        $ids = fn (string $url, User $u) => array_column($this->login($u)->getJson($url.'?draw=1&start=0&length=25')->assertOk()->json('data'), 'id');
        $this->assertSame([$mine], $ids('/kasbon-pr/data', $this->maker));
        $this->assertSame([$theirs, $mine], $ids('/kasbon-pr/data', $this->root), 'Superadmin melihat semua, terbaru dulu; dibatalkan tidak tampil');
        $this->assertSame([$theirs, $mine], $ids('/kasbon-pr/semua/data', $this->lister));
        $this->login($this->lister)->getJson('/kasbon-pr/data')->assertForbidden();
        $this->login($this->maker)->getJson('/kasbon-pr/semua/data')->assertForbidden();
        $row = collect($this->login($this->maker)->getJson('/kasbon-pr/data?draw=1&start=0&length=25')->json('data'))->firstWhere('id', $mine);
        $this->assertSame(['Waiting Approval Finance', 'asset', true, true, '9000000'], [$row['phase_label'], $row['jenis'], $row['can_edit'], $row['can_cancel'], $row['nominal']]);
        $this->decide($this->fin, 'finance', $mine, 'setuju', ['coa' => '1304-01-01']);
        $row = collect($this->login($this->maker)->getJson('/kasbon-pr/data?draw=1&start=0&length=25')->json('data'))->firstWhere('id', $mine);
        $this->assertSame([false, false], [$row['can_edit'], $row['can_cancel']], 'lolos Finance = terkunci');
        $viewerRow = collect($this->login($this->viewer)->getJson('/kasbon-pr/data?draw=1&start=0&length=25')->json('data'));
        $this->assertSame([], $viewerRow->all(), 'hanya-lihat tanpa kasbon sendiri tidak melihat milik orang lain');
        $q = fn (string $s) => array_column($this->login($this->root)->getJson('/kasbon-pr/data?draw=1&start=0&length=25&q='.urlencode($s))->json('data'), 'id');
        $this->assertSame([$mine], $q('KS-2026-00001'));
        $this->assertSame([$theirs], $q('kp_other'));
        $this->login($this->maker)->get('/kasbon-pr')->assertOk()->assertInertia(fn ($p) => $p->component('KasbonPr/Index')->where('mode', 'own')->where('canAdd', true));
        $this->login($this->lister)->get('/kasbon-pr/semua')->assertOk()->assertInertia(fn ($p) => $p->component('KasbonPr/Index')->where('mode', 'all')->where('canAdd', false));
        $this->login($this->maker)->get('/kasbon-pr/create')->assertOk()->assertInertia(fn ($p) => $p->component('KasbonPr/Form')->where('kasbon', null)->has('jenis', 3));
    }

    public function test_antrean_dan_riwayat_approval_per_level(): void
    {
        $a = $this->make('asset', $this->asset());
        $b = $this->make('stok', $this->stok());
        $c = $this->make('departemen', $this->dept());
        $this->decide($this->fin, 'finance', $a, 'setuju', ['coa' => '1304-01-01']);
        $this->decide($this->fin, 'finance', $b, 'tolak', ['alasan' => 'Tidak sesuai']);
        $q = fn (string $level, string $tab, User $u) => array_column($this->login($u)->getJson("/approval/kasbon-pr/{$level}/data?draw=1&start=0&length=25&tab={$tab}")->assertOk()->json('data'), 'id');
        $this->assertSame([$c], $q('finance', 'wait', $this->fin));
        $this->assertEqualsCanonicalizing([$a, $b], $q('finance', 'rec', $this->fin));
        $this->assertSame([$a], $q('management', 'wait', $this->mgr), 'Management hanya melihat yang lolos Finance');
        $this->assertSame([], $q('management', 'rec', $this->mgr));
        $this->decide($this->mgr, 'management', $a, 'setuju');
        $this->assertSame([$a], $q('management', 'rec', $this->mgr));
        $this->assertSame([], $q('management', 'wait', $this->mgr));
        $this->login($this->fin)->get('/approval/kasbon-pr/finance')->assertOk()->assertInertia(fn ($p) => $p->component('ApprovalKasbonPr/Index')->where('level', 'finance')->where('pendingTotal', 1)->where('canApprove', true));
        $this->login($this->mgr)->get('/approval/kasbon-pr/management')->assertOk()->assertInertia(fn ($p) => $p->where('pendingTotal', 0));
        $coa = $this->login($this->fin)->getJson('/approval/kasbon-pr/finance/coa')->assertOk()->json('data');
        $this->assertSame(['1304-01-01', '1305-01-01'], array_column($coa, 'no'), 'hanya COA jenis Kasbon yang ada di GL');
        $this->assertSame(['1305-01-01'], array_column($this->login($this->fin)->getJson('/approval/kasbon-pr/finance/coa?q=proyek')->json('data'), 'no'));
    }

    public function test_detail_cetak_dan_dokumen_privat_dengan_akses_terbatas(): void
    {
        $pr = $this->asset();
        File::ensureDirectoryExists($this->docRoot.'/uploads/pr_asset');
        File::put($this->docRoot.'/'.DB::table('pr_asset_header')->where('id', $pr)->value('dokumen_path'), "%PDF-1.4\n%%EOF\n");
        $id = $this->make('asset', $pr, null, ['lampiran' => [$this->pdf('bukti.pdf')]]);
        $this->approveAll($id);
        $lamp = (int) DB::table('kasbon_pr_lampiran')->value('id');
        $this->login($this->maker)->get("/kasbon-pr/{$id}")->assertOk()->assertInertia(fn ($p) => $p->component('KasbonPr/Show')->where('kasbon.no_doc', 'KS-2026-00001')->where('kasbon.phase', 'disetujui')
            ->where('kasbon.coa', '1304-01-01')->where('can.edit', false)->where('can.cancel', false)->where('can.decide', null)->has('kasbon.log', 3)->has('kasbon.pr_documents', 1));
        $this->login($this->other)->get("/kasbon-pr/{$id}")->assertForbidden();
        $this->login($this->other)->get("/kasbon-pr/{$id}/print")->assertForbidden();
        $this->login($this->lister)->get("/kasbon-pr/{$id}")->assertOk();
        $this->login($this->fin)->get("/kasbon-pr/{$id}")->assertOk();
        $this->login($this->root)->get("/kasbon-pr/{$id}")->assertOk();
        $this->login($this->maker)->get('/kasbon-pr/99999')->assertNotFound();
        $d = KasbonPrPdf::data(KasbonPr::find($id) ?: []);
        $this->assertSame(['PENGAJUAN KASBON', 'KS-2026-00001', 'PRA260001', 'Asset', '9,000,000.00', '20 December 2026'], [$d['judul'], $d['nomor'], $d['no_pr'], $d['jenis'], $d['nominal'], $d['tanggal']]);
        $this->assertSame(['kp_maker', 'kp_fin', 'kp_mgr', '1304-01-01 - Kasbon Operasional'], [$d['pembuat'], $d['finance'], $d['management'], $d['coa']]);
        $this->assertSame(['LAPTOP', '3.00', '3,000,000.00'], [$d['rows'][0]['nama'], $d['rows'][0]['qty'], $d['rows'][0]['harga']]);
        $res = $this->login($this->maker)->get("/kasbon-pr/{$id}/print")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'KS-2026-00001')->where('action', 'Cetak')->first());
        // Dokumen: pemilik, pemegang Kasbon List, dan approver boleh; yang lain tidak. Dokumen PR dapat dibuka staf kasbon.
        $this->login($this->maker)->get("/documents/kasbon_pr/{$lamp}")->assertOk();
        $this->login($this->lister)->get("/documents/kasbon_pr/{$lamp}")->assertOk();
        $this->login($this->mgr)->get("/documents/kasbon_pr/{$lamp}")->assertOk();
        $this->login($this->other)->get("/documents/kasbon_pr/{$lamp}")->assertForbidden();
        $this->login($this->account('kp_none'))->get("/documents/kasbon_pr/{$lamp}")->assertForbidden();
        $this->login($this->maker)->get('/documents/kasbon_pr/99999')->assertNotFound();
        $this->login($this->maker)->get("/documents/pr_asset/{$pr}")->assertOk();
        $this->login($this->fin)->get("/documents/pr_asset/{$pr}")->assertOk();
    }

    public function test_progress_pr_mengikuti_kasbon_aktif(): void
    {
        $pr = $this->dept();
        $row = fn () => DB::table('pr_departemen')->find($pr);
        $p = PrDepartemen::progress($row());
        $this->assertSame([3, 'Menunggu Pembuatan Kasbon', 6, 'Kasbon — Finance'], [$p['stage'], $p['text'], count($p['stages']), $p['stages'][3]['name']]);
        $id = $this->make('departemen', $pr);
        $p = PrDepartemen::progress($row());
        $this->assertSame([4, 'active', 'Menunggu Approval Kasbon — Finance', 'KS-2026-00001'], [$p['stage'], $p['state'], $p['text'], $p['meta']]);
        $this->assertSame(['done', 'done', 'done', 'active', 'pending', 'pending'], array_column($p['stages'], 'state'));
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01']);
        $this->assertSame([5, 'Menunggu Approval Kasbon — Management'], [PrDepartemen::progress($row())['stage'], PrDepartemen::progress($row())['text']]);
        $this->decide($this->mgr, 'management', $id, 'tolak', ['alasan' => 'Anggaran habis']);
        $p = PrDepartemen::progress($row());
        $this->assertSame([5, 'reject', 'Kasbon Ditolak — Management', 'Anggaran habis'], [$p['stage'], $p['state'], $p['text'], $p['reason']]);
        $this->login($this->maker)->post("/kasbon-pr/{$id}", $this->body('departemen', $pr));
        $this->decide($this->fin, 'finance', $id, 'setuju', ['coa' => '1304-01-01']);
        $this->decide($this->mgr, 'management', $id, 'setuju');
        $p = PrDepartemen::progress($row());
        $this->assertSame([6, 'active', 'Menunggu Request Payment', 'KS-2026-00001 · kasbon disetujui'], [$p['stage'], $p['state'], $p['text'], $p['meta']]);
        $this->assertSame(['done', 'done', 'done', 'done', 'done', 'active'], array_column($p['stages'], 'state'));
        // PR Stok dan Asset memakai kasbon aktifnya sendiri; kasbon dibatalkan tidak dihitung.
        $s = $this->stok();
        $k = $this->make('stok', $s);
        $this->assertSame([3, 'Menunggu Approval Kasbon — Finance'], [PrStok::progress(DB::table('pr_stok_header')->find($s))['stage'], PrStok::progress(DB::table('pr_stok_header')->find($s))['text']]);
        $this->login($this->maker)->post("/kasbon-pr/{$k}/batal", ['alasan' => 'x']);
        $this->assertSame('Menunggu Pembuatan Kasbon', PrStok::progress(DB::table('pr_stok_header')->find($s))['text']);
        $a = $this->asset();
        $this->make('asset', $a);
        $pa = PrAsset::find($a);
        $this->assertSame('Menunggu Approval Kasbon — Finance', PrAsset::progress($pa)['text']);
        // Daftar PR membawa kolom kasbon lewat sub-query (tanpa query per baris).
        $list = $this->login($this->root)->getJson('/pr-asset/data?draw=1&start=0&length=25')->assertOk()->json('data.0.progress');
        $this->assertSame('Menunggu Approval Kasbon — Finance', $list['text']);
    }
}
