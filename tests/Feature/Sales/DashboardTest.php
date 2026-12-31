<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Master\MasterTestCase;

/** Dashboard (FR-40..42): angka KPI, jadwal, perlu tindakan, rincian, dan hak menu 'dashboard'. */
class DashboardTest extends MasterTestCase
{
    private int $master;

    private int $trainer;

    private int $unit;

    private int $employee;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['quotation_peserta', 'quotation', 'penjualan_program'] as $t) {
            DB::statement('DROP TABLE '.$t);
        }
        DB::unprepared(file_get_contents(__DIR__.'/../../fixtures/sales_base.sql'));
        (require base_path('database/migrations/2026_11_13_130000_penjualan_quotation_to_be.php'))->up();
        foreach (['2026_11_14_090000_sales_order_invoice.php', '2026_11_14_100000_reschedule_refund.php', '2026_11_17_090000_quotation_top.php', '2026_11_18_100000_refund_approval.php',
            '2026_11_19_090000_penjualan_batal_dampak.php', '2026_11_19_100000_reschedule_deal_ulang.php', '2026_11_19_110000_penjualan_multi_master.php', '2027_01_25_090000_penjualan_lokasi_target_master.php', '2027_01_25_100000_quotation_cakupan.php', '2027_02_02_090000_program_quotation_gratis.php', '2027_02_03_090000_sales_order_catatan.php'] as $migration) {
            (require base_path('database/migrations/'.$migration))->up();
        }
        $this->travelTo(now()->setDate(2026, 11, 13)->startOfDay());
        foreach (['dashboard' => 50, 'penjualan_program' => 41] as $code => $id) {
            DB::table('ms_menu')->insert(['id' => $id, 'kode' => $code, 'judul' => $code, 'link' => '#', 'parent_id' => 0, 'kelompok' => 1, 'urutan' => $id, 'aktif' => 1, 'sistem' => 0]);
            foreach (['lihat', 'tambah', 'ubah', 'aktif', 'hapus', 'approve'] as $aksi) {
                DB::table('ms_menu_aksi')->insert(['id_menu' => $id, 'aksi' => $aksi]);
            }
        }
        foreach (['2026_11_14_110000_operasional_biaya.php', '2026_12_04_100000_pengajuan_overbudget_menyatu.php', '2026_12_04_110000_expense_report.php'] as $migration) {
            (require base_path('database/migrations/'.$migration))->up();
        }
        $ids = $this->seedAttributes();
        $product = DB::table('paket_produk')->insertGetId(['nomor' => 'PC-UJI', 'judul' => 'Program Uji', 'id_jenis_produk' => $ids['ms_jenis_produk'], 'id_jenis_bidang' => $ids['ms_jenis_bidang'], 'id_jenis_sertifikasi' => $ids['ms_jenis_sertifikasi'], 'id_varian_pelaksanaan' => $ids['ms_varian_pelaksanaan'], 'aktif' => 1]);
        $this->master = DB::table('master_program')->insertGetId(['nomor' => 'MP-UJI', 'id_paket_produk' => $product, 'status' => 'final', 'durasi_hari' => 2, 'jam_pembelajaran' => 16, 'target_peserta' => 10, 'harga_jual_peserta' => 1000000]);
        $this->unit = (int) DB::table('ms_satuan')->insertGetId(['category' => 'rate_fixed', 'code' => 'event', 'nama' => 'Event', 'deleted' => '0']);
        $this->trainer = DB::table('ms_trainer')->insertGetId(['kode' => 'TR-UJI', 'nama' => 'Trainer', 'aktif' => 1]);
        $this->employee = DB::table('ms_user_karyawan')->insertGetId(['kode' => 'USR-UJI', 'nama' => 'Asisten Uji', 'aktif' => 1]);
        DB::table('master_customer')->insert(['id_customer' => 'CO-001', 'name_customer' => 'Company Uji', 'activation' => 'aktif', 'pic_name' => 'PIC', 'address_office' => 'Alamat', 'kota' => 'Kota']);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    /** Buat Penjualan Program lewat alur resmi; $harga per peserta, $biaya fixed total. */
    private function sale(string $mulai, string $selesai, bool $b2b, int $harga, int $biaya, bool $final = true): int
    {
        $this->login($this->admin())->post('/penjualan-program', [
            'jenis' => $b2b ? 'b2b' : 'public', 'id_master_program' => $this->master, 'id_customer' => $b2b ? 'CO-001' : null, 'id_trainer' => $this->trainer, 'id_asisten' => $this->employee,
            'tgl_mulai' => $mulai, 'tgl_selesai' => $selesai, 'waktu' => '08.00–16.00', 'lokasi' => 'Lokasi uji', 'jam_pembelajaran' => 16, 'target_peserta' => 10, 'harga_jual_peserta' => (string) $harga, 'target_profit' => 0,
            'biaya' => [['id_rate' => null, 'tipe' => 'fixed', 'item' => 'Biaya uji', 'id_satuan' => $this->unit, 'harga' => $biaya, 'is_manual' => true]],
        ])->assertSessionHasNoErrors();
        $id = (int) DB::table('penjualan_program')->orderByDesc('id')->value('id');
        if ($final) {
            $this->post('/penjualan-program/'.$id.'/finalkan')->assertSessionHasNoErrors();
        }

        return $id;
    }

    public function test_guest_redirected_and_menu_permission_enforced(): void
    {
        $this->get('/')->assertRedirect('/login');
        $staff = $this->account();
        $this->login($staff)->get('/')->assertOk()->assertInertia(fn ($p) => $p->component('Home')->missing('kpi'));
        $this->get('/dashboard/kpi/final')->assertForbidden();
        DB::table('ms_user_akses')->insert(['id_user' => $staff->id_user, 'id_menu' => 50, 'aksi' => 'lihat']);
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->component('Dashboard/Index')->where('can.sales', false));
    }

    public function test_sales_order_card_and_actual_columns(): void
    {
        $id = $this->sale('2026-12-01', '2026-12-02', false, 1000000, 500000);
        $this->login($this->admin());
        $this->get('/')->assertInertia(fn ($p) => $p->where('kpi.so.total', 0));
        $q = DB::table('quotation')->insertGetId(['nomor' => 'QTN-D', 'id_penjualan' => $id, 'id_sales' => $this->employee, 'tanggal' => '2026-11-13', 'berlaku_sampai' => '2026-12-31', 'status' => 'deal', 'kuota_peserta' => 2, 'harga_peserta' => 1000000]);
        DB::table('sales_order')->insert(['nomor' => 'SO-D', 'id_quotation' => $q, 'id_penjualan' => $id, 'tanggal' => '2026-11-13', 'status' => 'siap']);
        $this->get('/')->assertInertia(fn ($p) => $p->where('kpi.so.total', 1)->where('kpi.so.siap', 1)->where('kpi.so.invoiced', 0));
        $this->getJson('/dashboard/kpi/so')->assertOk()->assertJsonPath('sales.0.nama', 'Asisten Uji')->assertJsonPath('sales.0.so', 1)->assertJsonPath('sales.0.daftar.0.status', 'siap');
        $this->getJson('/dashboard/kpi/prof/data')->assertOk()->assertJsonPath('data.0.closed', false)->assertJsonPath('data.0.akt_profit', 0);
    }

    public function test_program_gratis_tidak_diperingatkan_titik_impas(): void
    {
        $id = $this->sale('2026-12-01', '2026-12-02', false, 0, 500000);
        $this->login($this->admin());
        $ada = fn (): bool => str_contains(json_encode($this->get('/')->viewData('page')['props']), 'Titik impas tidak tercapai');
        $this->assertTrue($ada());
        DB::table('penjualan_program')->where('id', $id)->update(['is_gratis' => 1]);
        $this->assertFalse($ada());
    }

    public function test_empty_database_shows_zero_kpi(): void
    {
        $this->login($this->admin())->get('/')->assertInertia(fn ($p) => $p->where('kpi.final', 0)->where('kpi.pendapatan', 0)->where('kpi.margin', 0)->where('kpi.draft', 0)->where('jadwal', [])->where('todoTotal', 0));
    }

    public function test_kpi_schedule_and_todo_follow_final_sales_only(): void
    {
        $this->sale('2026-12-20', '2026-12-21', false, 1000000, 100000);
        $b2bFinal = $this->sale('2026-12-01', '2026-12-02', true, 2000000, 500000);
        $loss = $this->sale('2026-12-10', '2026-12-11', false, 100000, 5000000);
        $this->sale('2026-12-25', '2026-12-26', false, 1000000, 100000, false);
        $past = $this->sale('2026-12-05', '2026-12-06', false, 1000000, 100000);
        DB::table('penjualan_program')->where('id', $past)->update(['tgl_mulai' => '2026-11-01', 'tgl_selesai' => '2026-11-02']);
        DB::table('master_program')->insert(['nomor' => 'MP-DRAFT', 'id_paket_produk' => DB::table('master_program')->where('id', $this->master)->value('id_paket_produk'), 'status' => 'draft', 'durasi_hari' => 1, 'jam_pembelajaran' => 8, 'target_peserta' => 5, 'harga_jual_peserta' => 0]);

        $this->get('/')->assertOk()->assertInertia(function ($p) use ($b2bFinal, $loss) {
            $p->where('kpi.final', 4)->where('kpi.public', 3)->where('kpi.b2b', 1)->where('kpi.peserta', 40)
                ->where('kpi.pendapatan', 10000000 + 20000000 + 1000000 + 10000000)->where('kpi.draft', 2)
                ->has('jadwal', 4)->where('jadwal.3.lewat', true)->where('jadwal.0.id', $b2bFinal)->where('jadwal.0.company', 'Company Uji');
            $todo = $p->toArray()['props']['todo'];
            $this->assertContains($loss, array_column(array_filter($todo, fn ($t) => $t['warn']), 'id'));
        });
        $this->assertSame($past, $this->get('/')->viewData('page')['props']['jadwal'][3]['id']);
    }

    public function test_datatable_pages_searches_and_keeps_full_totals(): void
    {
        $id = $this->sale('2026-12-20', '2026-12-21', false, 1000000, 0);
        $row = (array) DB::table('penjualan_program')->where('id', $id)->first();
        unset($row['id']);
        for ($i = 1; $i < 12; $i++) {
            DB::table('penjualan_program')->insert(array_replace($row, ['nomor' => 'PAGING-'.$i]));
        }
        $first = $this->getJson('/dashboard/kpi/pend/data?draw=7&length=10')->assertOk()
            ->assertJsonPath('draw', 7)->assertJsonPath('recordsTotal', 12)->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.totals.count', 12)->assertJsonPath('meta.totals.target', 120);
        $second = $this->getJson('/dashboard/kpi/pend/data?draw=8&length=10&start=10')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([], array_intersect(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id')));
        $this->assertEquals(120000000, $first->json('meta.totals.pendapatan'));
        $this->getJson('/dashboard/kpi/final/data?q=PAGING-11')->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonCount(1, 'data');
        $this->getJson('/dashboard/kpi/prof/data?length=-1')->assertUnprocessable();
        $this->login($this->account())->getJson('/dashboard/kpi/final/data')->assertForbidden();
    }

    public function test_detail_returns_rows_that_add_up_to_the_kpi_and_rejects_unknown_key(): void
    {
        $this->sale('2026-12-20', '2026-12-21', false, 1000000, 100000);
        $this->sale('2026-12-01', '2026-12-02', true, 2000000, 500000);
        $this->sale('2026-12-25', '2026-12-26', false, 1000000, 100000, false);
        $kpi = $this->get('/')->viewData('page')['props']['kpi'];

        $finals = $this->getJson('/dashboard/kpi/prof')->assertOk()->json('finals');
        $this->assertCount(2, $finals);
        $this->assertEquals($kpi['pendapatan'], array_sum(array_column($finals, 'pendapatan')));
        $this->assertEquals($kpi['profit'], array_sum(array_column($finals, 'profit')));
        foreach ($finals as $f) {
            $this->assertEquals($f['pendapatan'] - $f['fixed'] - $f['variable'], $f['profit']);
        }
        $draft = $this->getJson('/dashboard/kpi/draft')->assertOk()->json();
        $this->assertCount(1, $draft['penjualan']);
        $this->assertCount(0, $draft['master']);
        $this->getJson('/dashboard/kpi/lain')->assertNotFound();
    }

    public function test_satu_filter_periode_berlaku_untuk_seluruh_dashboard(): void
    {
        $des = $this->sale('2026-12-01', '2026-12-02', false, 1000000, 500000);
        $jan = $this->sale('2027-01-05', '2027-01-06', false, 2000000, 500000);
        $this->sale('2027-01-20', '2027-01-21', false, 1000000, 500000, false);
        DB::table('master_program')->insert(['nomor' => 'MP-DRAFT', 'id_paket_produk' => DB::table('paket_produk')->value('id'), 'status' => 'draft', 'created_date' => '2026-11-10 08:00:00']);
        foreach ([$des, $jan] as $i => $id) {
            $q = DB::table('quotation')->insertGetId(['nomor' => 'QTN-'.$i, 'id_penjualan' => $id, 'id_sales' => $this->employee, 'tanggal' => '2026-11-13', 'berlaku_sampai' => '2026-12-31', 'status' => 'deal', 'kuota_peserta' => 2, 'harga_peserta' => 1000000]);
            DB::table('sales_order')->insert(['nomor' => 'SO-'.$i, 'id_quotation' => $q, 'id_penjualan' => $id, 'tanggal' => '2026-11-13', 'status' => 'siap']);
        }
        $this->login($this->admin());

        // Tanpa filter: semua data.
        $this->get('/')->assertInertia(fn ($p) => $p->where('years', [2026, 2027])->where('kpi.final', 2)->where('kpi.pendapatan', 30000000)->where('kpi.draft', 2)->where('kpi.so.total', 2)->where('jadwalTotal', 2));
        // Januari 2027: kartu, jadwal, dan perlu tindakan hanya periode itu; Master Draft (dibuat Nov 2026) tidak ikut.
        $this->get('/?tahun=2027&bulan=1')->assertInertia(fn ($p) => $p->where('periode.tahun', 2027)->where('kpi.final', 1)->where('kpi.pendapatan', 20000000)->where('kpi.draft', 1)
            ->where('kpi.so.total', 1)->where('jadwal.0.id', $jan)->where('jadwalTotal', 1)->where('todo', fn ($todo) => collect($todo)->where('type', 'mp')->isEmpty()));
        // Master Draft memakai tanggal dibuat.
        $this->get('/?tahun=2026&bulan=11')->assertInertia(fn ($p) => $p->where('kpi.final', 0)->where('kpi.draft', 1)->where('todoTotal', 1)->where('years', [2026, 2027]));
        // Jadwal: tanpa filter yang akan datang dulu, lalu yang sudah lewat; dengan filter yang sudah lewat tetap tampil.
        $this->travelTo(now()->setDate(2026, 12, 21));
        $this->get('/')->assertInertia(fn ($p) => $p->where('jadwal.0.id', $jan)->where('jadwal.0.lewat', false)->where('jadwal.1.id', $des)->where('jadwal.1.lewat', true));
        $this->travelTo(now()->setDate(2027, 3, 1));
        $this->get('/')->assertInertia(fn ($p) => $p->where('jadwalTotal', 2)->where('jadwal.0.id', $jan));
        $this->get('/?tahun=2026')->assertInertia(fn ($p) => $p->where('jadwal.0.id', $des));

        // Keempat tabel rincian dan rincian Sales Order ikut periode yang sama.
        foreach (['final', 'pend', 'prof'] as $kpi) {
            $this->getJson('/dashboard/kpi/'.$kpi.'/data?tahun=2027&bulan=1')->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('meta.totals.pendapatan', 20000000);
        }
        $this->getJson('/dashboard/kpi/draft/data?source=master&tahun=2027')->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->getJson('/dashboard/kpi/draft/data?source=penjualan&tahun=2027')->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->getJson('/dashboard/kpi/so?bulan=12')->assertOk()->assertJsonPath('sales.0.so', 1)->assertJsonPath('sales.0.quotation', 1)->assertJsonPath('sales.0.daftar.0.nomor', 'SO-0');
        $this->getJson('/dashboard/kpi/so?tahun=2025')->assertOk()->assertJsonPath('sales', []);
        $this->getJson('/dashboard/kpi/pend/data?bulan=13')->assertStatus(422);
    }
}
