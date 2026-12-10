<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Support\PrAsset;
use App\Support\PrDepartemen;
use App\Support\PrMetode;
use App\Support\PrStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Master\MasterTestCase;

/**
 * Metode Pembelian (RE metode_pembelian Sendigs, alur save_rfq): memilih PO, Kasbon, atau Direct Payment untuk PR Departemen, PR Stok, dan PR Asset yang Disetujui.
 * Kasus yang di Sendigs lolos (simpan tanpa hak, menimpa metode yang sudah ada, metode kosong dianggap Cash, PR belum disetujui atau ditutup ikut diproses)
 * di sini diuji sebagai penolakan.
 */
class MetodePembelianTest extends MasterTestCase
{
    private int $dept;

    private int $unit;

    private int $cat;

    private int $itemA;

    private int $itemB;

    private User $root;

    private User $maker;

    private User $buyer;

    private User $viewer;

    private User $boss;

    private string $docRoot;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(9, 0));
        $this->docRoot = storage_path('framework/testing-mp-'.getmypid());
        config(['labmania.document_root' => $this->docRoot]);
        foreach (['2026_12_06_090000_pr_departemen', '2026_12_10_090000_stock_category_master', '2026_12_18_090000_budget_stock', '2026_12_18_100000_pr_stok',
            '2026_12_21_090000_asset_planning', '2026_12_22_090000_pr_asset', '2026_12_23_090000_metode_pembelian', '2026_12_24_090000_kasbon_pr'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $this->dept = DB::table('ms_departemen')->insertGetId(['kode' => 'DP-1', 'nama' => 'Finance', 'aktif' => 1]);
        $this->unit = DB::table('ms_satuan')->insertGetId(['category' => 'unit', 'code' => 'pcs', 'nama' => 'Pcs', 'deleted' => 'N']);
        $box = DB::table('ms_satuan')->insertGetId(['category' => 'packing', 'code' => 'box', 'nama' => 'Box', 'deleted' => 'N']);
        $this->cat = DB::table('accessories_category')->insertGetId(['nm_category' => 'ATK']);
        $mk = fn (string $code, string $name) => DB::table('accessories')->insertGetId(['id_category' => $this->cat, 'id_unit' => $this->unit, 'id_unit_gudang' => $box, 'konversi' => 10, 'status' => '1',
            'price_ref_use' => 1000, 'id_stock' => $code, 'stock_name' => $name]);
        $this->itemA = $mk('ATK-1', 'Kertas A4');
        $this->itemB = $mk('ATK-2', 'Pulpen');
        $this->root = $this->admin();
        $this->maker = $this->account('mp_maker');
        $this->buyer = $this->account('mp_buyer');
        $this->viewer = $this->account('mp_viewer');
        $this->boss = $this->account('mp_boss');
        $this->grant($this->buyer, 'metode_pembelian', 'lihat', 'tambah');
        $this->grant($this->viewer, 'metode_pembelian', 'lihat');
    }

    protected function tearDown(): void
    {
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

    /** PR Departemen Disetujui; $o menimpa kolom untuk membuat kondisi lain (menunggu, ditolak, ditutup). */
    private function dept(array $o = []): int
    {
        $n = $this->n();
        $id = DB::table('pr_departemen')->insertGetId($o + ['no_pengajuan' => 'PLN2612'.$n, 'no_pr' => 'PRN2612'.$n, 'id_departemen' => $this->dept, 'project_name' => 'Proyek '.$n, 'tingkat_pr' => 'normal',
            'qty' => 2, 'harga' => 5000, 'app_finance_by' => $this->boss->id_user, 'app_finance_date' => now(), 'app_management_by' => $this->boss->id_user, 'app_management_date' => now(),
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => $id, 'nm_barang' => 'Kertas '.$n, 'qty' => 2, 'id_satuan' => $this->unit, 'id_coa' => 1, 'harga' => 5000, 'tanggal' => '2026-12-30']);

        return $id;
    }

    private function stok(array $o = []): int
    {
        $n = $this->n();
        $id = DB::table('pr_stok_header')->insertGetId($o + ['no_pengajuan' => 'P2612'.$n, 'no_pr' => 'PR2612'.$n, 'id_category' => $this->cat, 'tgl_pr' => '2026-12-20', 'tgl_dibutuhkan' => '2027-01-20',
            'tingkat_pr' => 'normal', 'qty_propose' => 5, 'nilai_budget' => 1, 'nilai_pengajuan' => 1, 'no_rev' => 0, 'app_by' => $this->boss->id_user, 'app_date' => now(),
            'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_stok_detail')->insert([['id_pr_stok' => $id, 'id_barang' => $this->itemA, 'qty' => 5, 'status_app' => 'Y'], ['id_pr_stok' => $id, 'id_barang' => $this->itemB, 'qty' => 3, 'status_app' => 'D']]);

        return $id;
    }

    private function asset(array $o = []): int
    {
        $n = $this->n();
        $plan = DB::table('asset_planning')->insertGetId(['code_plan' => 'PLA2612'.substr($n, 1), 'id_dept' => $this->dept, 'nama_asset' => 'Laptop', 'tahun' => 2026, 'bulan' => 12, 'coa' => '1501-01-01',
            'nm_coa' => 'Peralatan', 'budget' => 9000000, 'qty' => 3, 'phase' => 'disetujui', 'deleted' => 'N']);
        $id = DB::table('pr_asset_header')->insertGetId($o + ['no_pr' => 'PRA26'.$n, 'id_asset_planning' => $plan, 'code_plan' => 'PLA2612'.substr($n, 1), 'id_dept' => $this->dept, 'tgl_pr' => '2026-12-20',
            'dokumen_path' => 'uploads/pr_asset/dok'.$n.'.pdf', 'dokumen_nama' => 'dok.pdf', 'app_by' => $this->boss->id_user, 'app_date' => now(), 'created_by' => $this->maker->id_user, 'created_date' => now()]);
        DB::table('pr_asset_detail')->insert(['id_pr_asset' => $id, 'id_barang' => 'PLA2612'.substr($n, 1), 'nm_barang' => 'Laptop', 'no_coa' => '1501-01-01', 'nm_coa' => 'Peralatan', 'qty' => 3,
            'nilai_pr' => 9000000, 'tgl_dibutuhkan' => '2026-12-31']);

        return $id;
    }

    private function pick(?User $by, string $metode, array $picks)
    {
        return $this->login($by ?? $this->buyer)->post('/metode-pembelian', ['metode' => $metode, 'picks' => $picks]);
    }

    private function metode(string $table, int $id): mixed
    {
        return DB::table($table)->where('id', $id)->value('metode_pembelian');
    }

    private function ids(string $kategori): array
    {
        return array_column($this->login($this->buyer)->getJson('/metode-pembelian/candidates?kategori='.$kategori)->assertOk()->json('data'), 'id');
    }

    public function test_migrasi_menambah_kolom_dan_menu_sub_menu_purchase_order_tanpa_hak_otomatis(): void
    {
        foreach (['pr_departemen', 'pr_stok_header', 'pr_asset_header'] as $t) {
            $this->assertTrue(Schema::hasColumns($t, ['metode_pembelian', 'metode_by', 'metode_date']), $t);
        }
        $m = DB::table('ms_menu')->where('kode', 'metode_pembelian')->first();
        $this->assertSame(['/metode-pembelian', 6], [$m->link, (int) $m->kelompok]);
        $this->assertSame(['lihat', 'tambah'], DB::table('ms_menu_aksi')->where('id_menu', $m->id)->orderBy('aksi')->pluck('aksi')->all());
        $this->assertSame(0, DB::table('ms_group_akses')->count());
        $this->assertSame('Purchase Order', config('navigation-groups.m_non_operation')[6]);
        (require base_path('database/migrations/2026_12_23_090000_metode_pembelian.php'))->up();
        $this->assertSame(1, DB::table('ms_menu')->where('kode', 'metode_pembelian')->count(), 'migrasi idempoten');
    }

    public function test_tanpa_hak_semua_endpoint_ditolak(): void
    {
        $d = $this->dept();
        $as = $this->login($this->account('mp_nobody'));
        $as->get('/metode-pembelian')->assertForbidden();
        $as->getJson('/metode-pembelian/data')->assertForbidden();
        $as->get('/metode-pembelian/create')->assertForbidden();
        $as->getJson('/metode-pembelian/candidates?kategori=departemen')->assertForbidden();
        $as->post('/metode-pembelian', ['metode' => 'po', 'picks' => ['departemen:'.$d]])->assertForbidden();
        $as->getJson("/metode-pembelian/departemen/{$d}")->assertForbidden();
        // Hak lihat saja membaca riwayat dan detail tetapi tidak membuka Add atau menyimpan.
        $v = $this->login($this->viewer);
        $v->get('/metode-pembelian')->assertOk();
        $v->getJson("/metode-pembelian/departemen/{$d}")->assertOk();
        $v->get('/metode-pembelian/create')->assertForbidden();
        $v->getJson('/metode-pembelian/candidates?kategori=departemen')->assertForbidden();
        $v->post('/metode-pembelian', ['metode' => 'po', 'picks' => ['departemen:'.$d]])->assertForbidden();
        $this->assertNull($this->metode('pr_departemen', $d));
    }

    public function test_antrean_hanya_pr_disetujui_belum_bermetode_dan_belum_ditutup(): void
    {
        $ok = $this->dept();
        $this->dept(['app_management_by' => null, 'app_management_date' => null]);
        $this->dept(['tolak_management_by' => $this->boss->id_user]);
        $this->dept(['app_management_by' => null, 'tolak_finance_by' => $this->boss->id_user]);
        $this->dept(['closed_date' => now()]);
        $this->dept(['metode_pembelian' => 2]);
        $this->assertSame([$ok], $this->ids('departemen'));
        $s = $this->stok();
        $this->stok(['app_by' => null, 'app_date' => null]);
        $this->stok(['tolak_by' => $this->boss->id_user]);
        $this->stok(['closed_date' => now()]);
        $this->stok(['metode_pembelian' => '1']);
        $this->assertSame([$s], $this->ids('stok'));
        $a = $this->asset();
        $this->asset(['app_by' => null, 'app_date' => null]);
        $this->asset(['tolak_by' => $this->boss->id_user]);
        $this->asset(['closed_date' => now()]);
        $this->asset(['metode_pembelian' => '3']);
        $this->assertSame([$a], $this->ids('asset'));
        $this->login($this->buyer)->getJson('/metode-pembelian/candidates?kategori=material')->assertStatus(422);
        $this->login($this->buyer)->getJson('/metode-pembelian/candidates')->assertStatus(422);
        $row = $this->login($this->buyer)->getJson('/metode-pembelian/candidates?kategori=stok')->json('data.0');
        $this->assertSame(['stok:'.$s, [['nama' => 'KERTAS A4', 'qty' => '5']], 'ATK'], [$row['key'], $row['items'], $row['departemen']], 'hanya barang yang disetujui tampil');
        $arow = $this->login($this->buyer)->getJson('/metode-pembelian/candidates?kategori=asset')->json('data.0');
        $this->assertSame([[['name' => 'dok.pdf', 'href' => '/documents/pr_asset/'.$a]], [['nama' => 'LAPTOP', 'qty' => '3']], '2026-12-31'], [$arow['documents'], $arow['items'], $arow['tgl_dibutuhkan']]);
    }

    public function test_pilih_metode_menulis_kode_pelaku_waktu_dan_log_di_tiga_jenis(): void
    {
        $d = $this->dept();
        $s = $this->stok();
        $a = $this->asset();
        $this->pick(null, 'direct_payment', ["departemen:{$d}", "stok:{$s}", "asset:{$a}"])->assertSessionHasNoErrors()->assertRedirect('/metode-pembelian')
            ->assertSessionHas('success', 'Metode Direct Payment dipilih untuk 3 PR.');
        $this->assertSame(3, (int) $this->metode('pr_departemen', $d), 'tinyint pr_departemen');
        $this->assertSame(['3', '3'], [$this->metode('pr_stok_header', $s), $this->metode('pr_asset_header', $a)]);
        foreach ([['pr_departemen', $d], ['pr_stok_header', $s], ['pr_asset_header', $a]] as [$t, $id]) {
            $r = DB::table($t)->find($id);
            $this->assertSame([$this->buyer->id_user, '2026-12-20 09:00:00'], [(int) $r->metode_by, substr((string) $r->metode_date, 0, 19)], $t);
        }
        $this->assertSame(3, DB::table('logs')->where('module', 'Metode Pembelian')->where('action', 'Pilih')->count());
        $this->assertNotNull(DB::table('logs')->where('ref_no', 'PRN2612'.'0001')->where('action', 'Pilih')->first());
        $this->assertSame([[], [], []], [$this->ids('departemen'), $this->ids('stok'), $this->ids('asset')], 'PR bermetode keluar dari antrean');
        foreach (['po' => '1', 'kasbon' => '2'] as $input => $code) {
            $x = $this->stok();
            $this->pick(null, $input, ["stok:{$x}"])->assertSessionHasNoErrors();
            $this->assertSame($code, $this->metode('pr_stok_header', $x));
        }
    }

    public function test_metode_dan_isian_tidak_valid_ditolak_tanpa_mengubah_apa_pun(): void
    {
        $d = $this->dept();
        $msg = 'Metode Pembelian harus dipilih: PO, Kasbon, atau Direct Payment.';
        foreach ([null, '', '0', '3', 'cash', 'PO', 'non po', ['po']] as $v) {
            $this->login($this->buyer)->post('/metode-pembelian', ['metode' => $v, 'picks' => ["departemen:{$d}"]])->assertSessionHasErrors(['metode' => $msg]);
        }
        $this->pick(null, 'po', [])->assertSessionHasErrors(['picks' => 'Pilih minimal satu PR.']);
        $this->login($this->buyer)->post('/metode-pembelian', ['metode' => 'po'])->assertSessionHasErrors('picks');
        $this->login($this->buyer)->post('/metode-pembelian', ['metode' => 'po', 'picks' => "departemen:{$d}"])->assertSessionHasErrors('picks');
        foreach (['departemen', 'departemen:', 'material:1', 'departemen:0', 'departemen:-1', "departemen:{$d};x", 'stok:1.5', ['departemen' => 1]] as $bad) {
            $this->pick(null, 'po', [$bad])->assertSessionHasErrors(['picks' => 'Data PR tidak valid. Muat ulang halaman lalu coba lagi.']);
        }
        $this->pick(null, 'po', array_map(fn ($i) => 'stok:'.($i + 1), range(1, PrMetode::MAX_PICKS + 1)))->assertSessionHasErrors('picks');
        $this->pick(null, 'po', ['stok:99999'])->assertSessionHasErrors(['picks' => 'PR Stok #99999 tidak ditemukan. Tidak ada PR yang diproses.']);
        $this->assertNull($this->metode('pr_departemen', $d));
        $this->assertSame(0, DB::table('logs')->where('module', 'Metode Pembelian')->count());
    }

    public function test_satu_pr_tidak_memenuhi_syarat_membatalkan_seluruh_permintaan(): void
    {
        $ok = $this->dept();
        $waiting = $this->dept(['app_management_by' => null, 'app_management_date' => null, 'no_pr' => null]);
        $closed = $this->stok(['closed_date' => now()]);
        $this->pick(null, 'po', ["departemen:{$ok}", "departemen:{$waiting}", "stok:{$closed}"])
            ->assertSessionHasErrors(['picks' => 'PR PLN26120002 belum berstatus Disetujui atau sudah ditutup. (+1 PR lain tidak memenuhi syarat) Tidak ada PR yang diproses.']);
        $this->assertNull($this->metode('pr_departemen', $ok), 'PR yang layak pun tidak ikut diproses');
        $this->assertNull($this->metode('pr_stok_header', $closed));
        $this->assertSame(0, DB::table('logs')->where('module', 'Metode Pembelian')->count());
    }

    public function test_pilihan_final_tidak_bisa_ditimpa_atau_diulang(): void
    {
        $d = $this->dept();
        $this->pick(null, 'kasbon', ["departemen:{$d}"])->assertSessionHasNoErrors();
        $first = DB::table('pr_departemen')->find($d);
        $this->travelTo(now()->addDay());
        foreach (['po', 'kasbon', 'direct_payment'] as $m) {
            $this->pick($this->root, $m, ["departemen:{$d}"])->assertSessionHasErrors(['picks' => 'PR PRN26120001 sudah memiliki metode pembelian (Kasbon) dan tidak dapat diubah. Tidak ada PR yang diproses.']);
        }
        $now = DB::table('pr_departemen')->find($d);
        $this->assertSame([2, $first->metode_by, $first->metode_date], [(int) $now->metode_pembelian, $now->metode_by, $now->metode_date]);
        $this->assertSame(1, DB::table('logs')->where('module', 'Metode Pembelian')->count());
    }

    public function test_stepper_menampilkan_tahap_sesuai_metode_di_tiga_jenis(): void
    {
        $d = $this->dept();
        $s = $this->stok();
        $a = $this->asset();
        $before = PrStok::progress(DB::table('pr_stok_header')->find($s));
        $this->assertSame([2, 'Menentukan Metode Pembelian', 2], [$before['stage'], $before['text'], count($before['stages'])], 'belum bermetode: seperti sebelumnya');
        $this->pick(null, 'direct_payment', ["departemen:{$d}"]);
        $this->pick(null, 'po', ["stok:{$s}"]);
        $this->pick(null, 'kasbon', ["asset:{$a}"]);
        $pd = PrDepartemen::progress(DB::table('pr_departemen')->find($d));
        $this->assertSame([4, 'active', 'Menunggu Request Payment', 4], [$pd['stage'], $pd['state'], $pd['text'], count($pd['stages'])]);
        $this->assertSame(['done', 'done', 'done', 'active'], array_column($pd['stages'], 'state'));
        $this->assertSame('Request Payment', $pd['stages'][3]['name']);
        $this->assertStringStartsWith('Metode: Direct Payment · dipilih 20 Dec 2026', $pd['meta']);
        $ps = PrStok::progress(DB::table('pr_stok_header')->find($s));
        $this->assertSame([3, 'Menunggu PO', ['done', 'done', 'active']], [$ps['stage'], $ps['text'], array_column($ps['stages'], 'state')]);
        $pa = PrAsset::progress(DB::table('pr_asset_header as h')->join('pr_asset_detail as d', 'd.id_pr_asset', '=', 'h.id')->join('ms_departemen as dp', 'dp.id', '=', 'h.id_dept')
            ->where('h.id', $a)->select(['h.*', 'd.nm_barang', 'd.qty', 'd.nilai_pr', 'd.tgl_dibutuhkan', 'd.no_coa', 'd.nm_coa', 'dp.nama as dept_name'])->first());
        // Kasbon belum dibuat: tetap di tahap Metode Pembelian (aktif) dengan tiga tahap kasbon di belakangnya.
        $this->assertSame([2, 'Menunggu Pembuatan Kasbon', 5, 'Kasbon — Finance'], [$pa['stage'], $pa['text'], count($pa['stages']), $pa['stages'][2]['name']]);
        $this->assertSame(['done', 'active', 'pending', 'pending', 'pending'], array_column($pa['stages'], 'state'));
        // PR yang masih menunggu approval atau ditolak tidak berubah walau kolom metode terisi.
        $w = PrStok::progress((object) ['app_by' => null, 'tolak_by' => null, 'metode_pembelian' => '1', 'metode_date' => null]);
        $this->assertSame([1, 'Menunggu Approval — Direktur', 2], [$w['stage'], $w['text'], count($w['stages'])]);
    }

    public function test_pr_bermetode_tidak_dapat_ditutup(): void
    {
        $d = $this->dept();
        $s = $this->stok();
        $free = $this->stok();
        $this->pick(null, 'po', ["departemen:{$d}", "stok:{$s}"]);
        $this->login($this->root)->post("/pr-departemen/{$d}/close", ['alasan' => 'x'])->assertSessionHasErrors(['status' => 'PR sudah memiliki metode pembelian (PO) sehingga tidak dapat ditutup.']);
        $this->login($this->root)->post("/pr-stok/{$s}/close", ['alasan' => 'x'])->assertSessionHasErrors(['status' => 'PR sudah memiliki metode pembelian (PO) sehingga tidak dapat ditutup.']);
        $this->assertNull(DB::table('pr_departemen')->find($d)->closed_date);
        $this->login($this->root)->post("/pr-stok/{$free}/close", ['alasan' => 'Tidak jadi'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('pr_stok_header')->find($free)->closed_date, 'PR tanpa metode tetap bisa ditutup');
        $this->assertSame([], $this->ids('stok'), 'PR ditutup keluar dari antrean');
    }

    public function test_riwayat_server_side_filter_cari_urut_dan_kolom(): void
    {
        $d = $this->dept();
        $s = $this->stok();
        $a = $this->asset();
        $this->dept();
        $this->pick(null, 'po', ["departemen:{$d}"]);
        $this->travelTo(now()->addMinute());
        $this->pick(null, 'kasbon', ["stok:{$s}"]);
        $this->travelTo(now()->addMinute());
        $this->pick(null, 'direct_payment', ["asset:{$a}"]);
        $cols = http_build_query(['columns' => array_fill(0, 9, ['search' => ['regex' => 'false', 'value' => '']])]);
        $get = fn (string $q = '') => $this->login($this->viewer)->getJson('/metode-pembelian/data?draw=1&start=0&length=25&'.$cols.$q)->assertOk();
        $all = $get()->assertJsonPath('recordsTotal', 3)->json('data');
        $this->assertSame(['asset:'.$a, 'stok:'.$s, 'departemen:'.$d], array_column($all, 'key'), 'terbaru dipilih di atas');
        $this->assertSame(['Direct Payment', 'Kasbon', 'PO'], array_column($all, 'metode_label'));
        $this->assertSame('mp_buyer', $all[0]['metode_oleh']);
        $this->assertSame([['nama' => 'KERTAS A4', 'qty' => '5']], $all[1]['items']);
        $this->assertSame(['stok:'.$s], array_column($get('&kategori=stok')->assertJsonPath('recordsFiltered', 1)->json('data'), 'key'));
        $this->assertSame(['departemen:'.$d], array_column($get('&kategori=departemen')->json('data'), 'key'));
        $this->assertSame(['asset:'.$a], array_column($get('&search[value]=PRA26')->json('data'), 'key'));
        $this->assertSame(['stok:'.$s], array_column($get('&q=ATK')->json('data'), 'key'));
        $this->assertCount(3, $get('&order[0][column]=3&order[0][dir]=asc')->json('data'), 'kolom urut aman');
        $this->login($this->viewer)->getJson('/metode-pembelian/data?draw=1&start=0&length=25&kategori=material')->assertStatus(422);
        $this->login($this->viewer)->getJson('/metode-pembelian/data?draw=1&'.http_build_query(['columns' => array_fill(0, 10, ['search' => ['regex' => 'false', 'value' => '']])]))->assertStatus(422);
        $this->login($this->buyer)->get('/metode-pembelian')->assertOk()->assertInertia(fn ($p) => $p->component('MetodePembelian/Index')->where('canAdd', true)->has('kategori', 3));
        $this->login($this->viewer)->get('/metode-pembelian')->assertOk()->assertInertia(fn ($p) => $p->where('canAdd', false));
        $this->login($this->buyer)->get('/metode-pembelian/create')->assertOk()->assertInertia(fn ($p) => $p->component('MetodePembelian/Create')->where('metode.2.label', 'Cash / Direct Payment')->where('kategori.0.label', 'DEPARTEMEN'));
    }

    public function test_modal_detail_hanya_untuk_pr_yang_tampil(): void
    {
        $d = $this->dept();
        $w = $this->dept(['app_management_by' => null, 'app_management_date' => null]);
        $this->login($this->viewer)->getJson("/metode-pembelian/departemen/{$d}")->assertOk()->assertJsonPath('jenis_label', 'Departemen')->assertJsonPath('no_pr', 'PRN26120001')
            ->assertJsonPath('items.0.qty', '2')->assertJsonPath('tgl_dibutuhkan', '2026-12-30')->assertJsonPath('metode', null);
        $this->login($this->viewer)->getJson("/metode-pembelian/departemen/{$w}")->assertNotFound();
        $this->login($this->viewer)->getJson('/metode-pembelian/departemen/99999')->assertNotFound();
        $this->login($this->viewer)->getJson("/metode-pembelian/material/{$d}")->assertNotFound();
        $this->pick(null, 'po', ["departemen:{$d}"]);
        $this->login($this->viewer)->getJson("/metode-pembelian/departemen/{$d}")->assertOk()->assertJsonPath('metode_label', 'PO');
    }

    public function test_dokumen_pr_dapat_dibuka_pemegang_hak_metode_saja(): void
    {
        $a = $this->asset();
        $d = $this->dept();
        File::ensureDirectoryExists($this->docRoot.'/uploads/pr_asset');
        File::ensureDirectoryExists($this->docRoot.'/uploads/pr_departemen');
        File::put($this->docRoot.'/'.DB::table('pr_asset_header')->where('id', $a)->value('dokumen_path'), "%PDF-1.4\n%%EOF\n");
        File::put($this->docRoot.'/uploads/pr_departemen/lampiran.pdf', "%PDF-1.4\n%%EOF\n");
        $lamp = DB::table('pr_departemen_lampiran')->insertGetId(['id_pr_departemen' => $d, 'nama_file' => 'lampiran.pdf', 'file_path' => 'uploads/pr_departemen/lampiran.pdf']);
        $this->login($this->buyer)->get("/documents/pr_asset/{$a}")->assertOk();
        $this->login($this->buyer)->get("/documents/pr_departemen/{$lamp}")->assertOk();
        $this->login($this->viewer)->get("/documents/pr_asset/{$a}")->assertOk();
        $this->login($this->root)->get("/documents/pr_asset/{$a}")->assertOk();
        $none = $this->login($this->account('mp_none'));
        $none->get("/documents/pr_asset/{$a}")->assertForbidden();
        $none->get("/documents/pr_departemen/{$lamp}")->assertForbidden();
        $this->login($this->buyer)->get('/documents/pr_asset/99999')->assertNotFound();
        $this->login($this->buyer)->get('/documents/pr_departemen/99999')->assertNotFound();
    }
}
