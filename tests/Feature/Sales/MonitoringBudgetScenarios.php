<?php

namespace Tests\Feature\Sales;

use App\Support\Expenses;
use App\Support\MonitoringBudget;
use App\Support\Xlsx;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/** Monitoring Budget (MB-FR-01 – MB-FR-09): angka per program/kasbon/item, riwayat overbudget, filter, hak data, dan export Excel. */
trait MonitoringBudgetScenarios
{
    private function filters6(array $over = []): array
    {
        return MonitoringBudget::filters($over);
    }

    /**
     * Program 6 (costing Sewa 100.000): A kasbon 50.000 (laporan disetujui, realisasi 30.000), B Direct Payment 20.000 Paid, C kasbon 10.000 Paid
     * belum dilaporkan, D kasbon 55.000 menunggu approval dengan overbudget 15.000 (10.000 melebihi sisa + item Transport 5.000).
     *
     * @return array<string, int>
     */
    private function monitoringData6(): array
    {
        $this->login6($this->root6);
        $make = fn (string $qty, array $over = [], array $files = []) => Expenses::save($this->program6, $this->input6(['items' => [['key' => 'c'.$this->cost6, 'qty' => $qty, 'harga' => '100000']]] + $over), $files);
        $a = $make('0.5');
        $b = $make('0.2', ['jenis' => 'direct_payment'], [$this->nota6('tagihan.png')]);
        $c = $make('0.1');
        $this->login6($this->approver6());
        foreach ([$a, $b, $c] as $id) {
            Expenses::transition($id, 'setujui');
        }
        $this->login6($this->root6);
        foreach ([$a, $b, $c] as $id) {
            Expenses::transition($id, 'paid', ['paid_date' => '2026-11-14']);
        }
        $report = $this->report6($a, '1', '30000');
        $this->login6($this->finance6());
        \App\Support\ExpenseReports::approve($report);
        $this->login6($this->root6);
        $d = Expenses::save($this->program6, $this->input6(['alasan_overbudget' => 'Tambahan kegiatan', 'items' => [['key' => 'c'.$this->cost6, 'qty' => '0.5', 'harga' => '100000'], ['key' => '', 'item' => 'Transport', 'qty' => '1', 'harga' => '5000']]]));

        return compact('a', 'b', 'c', 'd', 'report');
    }

    public function test_monitoring_per_program_numbers_follow_budget_pengajuan_and_laporan(): void
    {
        $this->monitoringData6();
        $r = MonitoringBudget::report($this->filters6());
        $p = $r['program'][0];
        $this->assertSame([100000.0, 100000.0, 0.0, 115000.0, 20000.0, 80000.0, 50000.0], [$p['budget'], $p['aktual'], $p['sisa'], $p['diajukan_kasbon'], $p['diajukan_dp'], $p['dibayar'], $p['realisasi']]);
        $this->assertSame([1, 10000.0, 20000.0, 0.0, 15000.0, 0.0], [$p['kasbon_belum'], $p['kasbon_belum_nominal'], $p['lebih_kasbon'], $p['lebih_expense'], $p['overbudget_menunggu'], $p['overbudget_disetujui']]);
        $this->assertSame(1.0, $p['serapan']);

        // MB-NFR-01: sisa di laporan = sisa di halaman program Pengajuan Biaya.
        $budget = Expenses::budgets([$this->program6])[$this->program6];
        $this->assertSame((float) $budget['fixed']['sisa'] + (float) $budget['variable']['sisa'], $p['sisa']);
        $s = $r['summary'];
        $this->assertSame([1, 100000.0, 135000.0, 80000.0, 50000.0, 1, 0.0, 1.0], [$s['program'], $s['budget'], $s['diajukan'], $s['dibayar'], $s['realisasi'], $s['kasbon_belum'], $s['sisa'], $s['serapan']]);
    }

    public function test_monitoring_per_kasbon_flags_late_and_filters_by_laporan_status(): void
    {
        $this->monitoringData6();
        $rows = collect(MonitoringBudget::report($this->filters6(['tab' => 'kasbon']))['kasbon'])->keyBy('nomor');
        $this->assertCount(2 + 1 - 1, $rows->where('kasbon', '>', 0), 'Hanya kasbon Paid: A dan C');
        $a = $rows->first(fn ($k) => $k['expense_report'] !== null);
        $this->assertSame([50000.0, 30000.0, 20000.0, 'Lebih Kasbon', 'Menunggu Pengembalian', false], [$a['kasbon'], $a['realisasi'], $a['selisih'], $a['tipe'], $a['status_er'], $a['terlambat']]);
        $c = $rows->first(fn ($k) => $k['expense_report'] === null);
        $this->assertSame([10000.0, null, 'Belum dilaporkan', false, 0], [$c['kasbon'], $c['realisasi'], $c['status_er'], $c['terlambat'], $c['umur']]);

        $ids = fn (string $status) => array_column(MonitoringBudget::report($this->filters6(['tab' => 'kasbon', 'status' => $status]))['kasbon'], 'nomor');
        $this->assertSame([], $ids('terlambat'), 'Belum lewat 7 hari setelah tanggal selesai acara');
        $this->travelTo(now()->setDate(2026, 12, 5)->startOfDay());
        $this->assertSame([$c['nomor']], $ids('terlambat'));
        $this->assertSame([$c['nomor']], $ids('belum'));
        $this->assertSame([$a['nomor']], $ids('menunggu_pengembalian'), 'Laporan disetujui, menunggu pengembalian lebih kasbon');
        $this->assertSame([], $ids('selesai'));
        $this->assertSame([], $ids('ditolak'));
        $this->assertSame([$c['nomor']], array_column(MonitoringBudget::report($this->filters6(['tab' => 'kasbon', 'q' => $c['nomor']]))['kasbon'], 'nomor'), 'Pencarian memotong teks kasbon');
        $this->assertSame(1, MonitoringBudget::report($this->filters6())['summary']['kasbon_terlambat']);
    }

    public function test_monitoring_per_item_marks_outside_costing_and_riwayat_follows_status_filter(): void
    {
        $ids = $this->monitoringData6();
        $items = collect(MonitoringBudget::report($this->filters6(['tab' => 'item']))['item']);
        $sewa = $items->firstWhere('item', 'Sewa');
        $this->assertSame([100000.0, 0.0, 130000.0, 50000.0, 0.0, false], [$sewa['budget'], $sewa['overbudget'], $sewa['diajukan'], $sewa['realisasi'], $sewa['sisa'], $sewa['di_luar_costing']]);
        $transport = $items->firstWhere('item', 'Transport');
        $this->assertSame([true, 0.0, 5000.0], [$transport['di_luar_costing'], $transport['budget'], $transport['diajukan']], 'Item di luar costing bertanda; overbudget menunggu belum menambah budget');

        $history = fn (string $status = '') => MonitoringBudget::report($this->filters6(['tab' => 'riwayat', 'ob_status' => $status]))['riwayat'];
        $this->assertCount(1, $history());
        $h = $history()[0];
        $this->assertSame([15000.0, 'Tambahan kegiatan', 'menunggu', 'Menunggu Manajemen'], [$h['overbudget'], $h['alasan'], $h['status'], $h['keputusan']]);
        $this->assertSame(['Waiting Approval', 'menunggu Manajemen'], [$h['status_label'], $h['detail']], 'Badge dan baris keputusan mockup mbObKep');
        $this->assertSame(['Transport'], array_column(MonitoringBudget::report($this->filters6(['tab' => 'item', 'q' => 'transport']))['item'], 'item'), 'Tab Per Item: pencarian memotong item, bukan program');
        $this->assertCount(1, MonitoringBudget::report($this->filters6(['tab' => 'riwayat', 'q' => 'tambahan']))['riwayat'], 'Tab Riwayat: pencarian memotong alasan');
        $this->assertCount(0, MonitoringBudget::report($this->filters6(['tab' => 'riwayat', 'q' => 'tidak-ada']))['riwayat']);
        $this->assertCount(1, $history('menunggu'));
        $this->assertCount(0, $history('disetujui'));

        $this->login6($this->approver6());
        Expenses::transition($ids['d'], 'setujui');
        $this->assertCount(1, $history('disetujui'), 'Disetujui = Waiting Payment / Paid');
        $this->assertCount(0, $history('menunggu'));
        $this->assertStringStartsWith('Disetujui oleh approver_cetak', $history('disetujui')[0]['keputusan']);
        $summary = MonitoringBudget::report($this->filters6())['summary'];
        $this->assertSame([115000.0, 15000.0, 0.0], [$summary['budget'], $summary['overbudget_disetujui'], $summary['overbudget_menunggu']], 'Overbudget disetujui masuk Budget');

        $this->login6($this->root6);
        $other = Expenses::save($this->program6, $this->input6(['items' => [['key' => '', 'item' => 'Konsumsi', 'qty' => '1', 'harga' => '1000']], 'alasan_overbudget' => 'Lain']));
        $this->login6($this->approver6());
        Expenses::transition($other, 'tolak', ['alasan_tolak' => 'Tidak perlu']);
        $rejected = $history('ditolak');
        $this->assertCount(1, $rejected);
        $this->assertStringContainsString('Tidak perlu', $rejected[0]['keputusan']);
        $this->assertCount(2, $history(), 'Semua status, terbaru di atas');
        $this->assertSame('ditolak', $history()[0]['status']);
    }

    public function test_monitoring_filters_period_program_category_and_search(): void
    {
        $this->monitoringData6();
        $count = fn (array $f) => count(MonitoringBudget::report($this->filters6($f))['program']);
        $this->assertSame([1, 1, 0, 0], [$count(['tahun' => 2026, 'bulan' => 11]), $count(['tahun' => 2026]), $count(['tahun' => 2026, 'bulan' => 12]), $count(['tahun' => 2027])]);
        $this->assertSame([1, 0], [$count(['program' => $this->program6]), $count(['program' => $this->program6 + 99])]);
        $this->assertSame([1, 0, 1], [$count(['q' => 'PJP-6']), $count(['q' => 'tidak-ada-yang-cocok']), $count(['q' => 'Program Enam'])]);
        $variable = MonitoringBudget::report($this->filters6(['kategori' => 'variable']));
        $this->assertSame([0.0, 0.0, 0.0], [$variable['summary']['budget'], $variable['summary']['diajukan'], $variable['summary']['realisasi']], 'Kategori Variable tidak punya budget atau pengajuan');
        $this->assertSame([], $variable['kasbon']);
    }

    public function test_monitoring_page_permission_data_scope_and_inertia_props(): void
    {
        $this->monitoringData6();
        $this->get('/pengajuan-biaya/monitoring')->assertOk()->assertInertia(fn ($p) => $p->component('MonitoringBudget/Index')->where('summary.budget', 100000)->where('total', 1)->has('rows', 1)->where('programs.0.nomor', 'PJP-6'));
        $this->get('/pengajuan-biaya/monitoring?tab=kasbon&status=terlambat')->assertOk()->assertInertia(fn ($p) => $p->where('total', 0));
        $this->get('/pengajuan-biaya/monitoring?tab=salah')->assertSessionHasErrors('tab');

        $none = $this->user6('tanpa_monitoring');
        $this->login6($none);
        $this->get('/pengajuan-biaya/monitoring')->assertForbidden();
        $this->get('/pengajuan-biaya/monitoring/export')->assertForbidden();
        $this->grant6($none, 'monitoring_budget', 'lihat');
        // Bukan tim program dan tanpa peran Finance/Manajemen: tidak melihat program mana pun (MB-FR-08).
        $this->get('/pengajuan-biaya/monitoring')->assertOk()->assertInertia(fn ($p) => $p->where('total', 0)->where('summary.program', 0));
        $this->login6($this->finance6());
        $this->grant6($this->finance6(), 'monitoring_budget', 'lihat');
        $this->assertSame(1, MonitoringBudget::report($this->filters6())['summary']['program'], 'Finance (hak approval/verifikasi/manage) melihat semua program');
    }

    public function test_monitoring_export_is_xlsx_with_five_sheets_numeric_cells_and_activity_log(): void
    {
        $this->monitoringData6();
        $response = $this->get('/pengajuan-biaya/monitoring/export?q=PJP-6')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/Monitoring_Budget_\d{4}-\d{2}-\d{2}\.xlsx/', $response->headers->get('Content-Disposition'));
        $file = tempnam(sys_get_temp_dir(), 'mb');
        file_put_contents($file, $response->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $workbook = $zip->getFromName('xl/workbook.xml');
        foreach (['Ringkasan', 'Per Program', 'Per Kasbon', 'Per Item', 'Riwayat Overbudget'] as $name) {
            $this->assertStringContainsString('name="'.$name.'"', $workbook);
        }
        $program = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('<c s="1"><v>100000</v></c>', $program, 'Budget bertipe angka dengan format ribuan [MB-NFR-03]');
        $this->assertStringContainsString('<c s="3"><v>1</v></c>', $program, 'Serapan sebagai persen');
        $this->assertStringContainsString('t="inlineStr"', $program);
        $this->assertStringContainsString('<v>30000</v>', $zip->getFromName('xl/worksheets/sheet3.xml'), 'Sheet Per Kasbon memuat realisasi');
        $this->assertStringContainsString('Tambahan kegiatan', $zip->getFromName('xl/worksheets/sheet5.xml'));
        $zip->close();
        unlink($file);
        $this->assertSame(1, DB::table('logs')->where('action', 'Export')->where('module', 'Pengajuan Biaya')->count());

        // Pencarian tidak memotong sheet Per Kasbon (MB-FR-07): q tanpa hasil mengosongkan program, bukan kasbon.
        $empty = $this->get('/pengajuan-biaya/monitoring/export?q=tidak-ada-yang-cocok')->assertOk();
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'mb'), $empty->getContent());
        $zip = new ZipArchive;
        $zip->open($file);
        $this->assertStringNotContainsString('<v>100000</v>', $zip->getFromName('xl/worksheets/sheet2.xml'));
        $this->assertStringContainsString('<v>30000</v>', $zip->getFromName('xl/worksheets/sheet3.xml'));
        $zip->close();
        unlink($file);
    }

    public function test_xlsx_workbook_writes_numbers_as_numbers_and_text_as_text(): void
    {
        $bytes = Xlsx::build(['Data' => ['rows' => [['Nama', 'Nilai'], ['0012345', 1234.5], ['=1+1', 7]], 'money' => [1]]]);
        $file = tempnam(sys_get_temp_dir(), 'mb');
        file_put_contents($file, $bytes);
        $zip = new ZipArchive;
        $zip->open($file);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<c s="1"><v>1234.5</v></c>', $sheet);
        $this->assertStringContainsString('<t xml:space="preserve">0012345</t>', $sheet, 'Teks tetap teks (angka nol di depan tidak hilang)');
        $this->assertStringContainsString('<t xml:space="preserve">=1+1</t>', $sheet, 'Rumus tidak dieksekusi');
        $this->assertStringContainsString('<c s="2" t="inlineStr">', $sheet, 'Baris judul tebal');
        $this->assertNotFalse($zip->getFromName('xl/styles.xml'));
        $zip->close();
        unlink($file);
    }

    public function test_monitoring_query_count_does_not_grow_with_the_number_of_programs(): void
    {
        $this->monitoringData6();
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            MonitoringBudget::report($this->filters6());
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $one = $count();
        $row = (array) DB::table('penjualan_program')->where('id', $this->program6)->first();
        unset($row['id']);
        for ($i = 0; $i < 40; $i++) {
            $id = DB::table('penjualan_program')->insertGetId(['nomor' => 'PJP-PERF-'.$i] + $row);
            DB::table('penjualan_program_biaya')->insert(['id_penjualan' => $id, 'tipe' => 'fixed', 'item' => 'Sewa', 'harga' => 100000]);
        }
        $this->assertSame(41, MonitoringBudget::report($this->filters6())['summary']['program']);
        $this->assertSame($one, $count(), 'Query ter-batch per laporan, bukan per program [MB-NFR-02]');
    }
}
