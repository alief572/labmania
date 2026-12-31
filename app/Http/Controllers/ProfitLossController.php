<?php

namespace App\Http\Controllers;

use App\Support\ProfitLoss;
use App\Support\QuotationPdf;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Report › Profit Loss Penjualan (PL-FR-01 – PL-FR-14). Hak View mencakup rincian, cetak, dan Export. */
class ProfitLossController extends Controller
{
    private const MENU = 'report_profit_loss';

    private function filters(Request $r): array
    {
        return ProfitLoss::filters($r->validate(['tahun' => 'nullable|integer|min:2000|max:2100', 'bulan' => 'nullable|integer|min:1|max:12', 'jenis' => 'nullable|in:public,b2b',
            'hasil' => 'nullable|in:untung,rugi', 'q' => 'nullable|string|max:100']));
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $this->filters($r);
        $report = ProfitLoss::report($f);
        $dates = ProfitLoss::programs()->pluck('p.tgl_mulai');

        return Inertia::render('Report/ProfitLoss', ['filters' => $f, 'total' => $report['total'],
            'rows' => array_map(fn ($row) => Arr::except($row, ['items', 'invoices', 'refunds', 'dokumen']), $report['rows']),
            'years' => $dates->filter()->map(fn ($d) => (int) substr((string) $d, 0, 4))->unique()->sortDesc()->values(), 'adaProgram' => $dates->isNotEmpty()]);
    }

    private function program(int $id): array
    {
        // Di luar hak data atau belum Closed = tidak ada.
        return ProfitLoss::report(ProfitLoss::filters([]), $id)['rows'][0] ?? abort(404);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json($this->program($id));
    }

    public function print(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $row = $this->program($id);
        $pdf = QuotationPdf::document('Profit Loss '.$row['nomor'], view('pdf.profit-loss', ['r' => $row, 'pencetak' => Auth::user()->nm_lengkap])->render(),
            'Profit Loss Penjualan · Halaman {PAGENO} dari {nbpg} · Dicetak '.(new QuotationPdf)->tgl(now()->toDateString()).' oleh '.Auth::user()->nm_lengkap);
        write_log('Report', 'Cetak', 'Cetak Profit Loss '.$row['nomor'], ['sub_module' => 'Profit Loss Penjualan'], 'penjualan_program', $id, $row['nomor']);

        return QuotationPdf::response($pdf, 'Profit-Loss-'.$id.'.pdf');
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $this->filters($r);
        ['rows' => $rows, 'total' => $t] = ProfitLoss::report($f);
        $pdf = new QuotationPdf;
        $filter = 'Periode acara: '.($f['tahun'] ?: 'semua tahun').($f['bulan'] ? ', bulan '.$f['bulan'] : '').' · Jenis: '.($f['jenis'] ?: 'Public & B2B').' · Hasil: '.($f['hasil'] ?: 'untung & rugi').($f['q'] !== '' ? ' · Cari: "'.$f['q'].'"' : '');
        // Tiap sheet: judul, keterangan, filter, baris kosong, lalu header tabel di baris 5 (dibekukan).
        $head = fn (string $judul, array $kolom) => [['Profit Loss Penjualan: '.$judul], ['Laba kotor program, belum termasuk biaya manajemen. Diunduh '.$pdf->tgl(now()->toDateString()).' oleh '.Auth::user()->nm_lengkap.'.'], [$filter], [''], $kolom];
        $persen = fn (array $a) => ProfitLoss::margin($a) ?? '';

        $ringkasan = $head('Ringkasan', ['Komponen', 'Plan', 'Aktual', 'Selisih']);
        foreach (['peserta' => 'Peserta', 'pendapatan' => 'Pendapatan (sebelum PPN)', 'refund' => 'Refund', 'bersih' => 'Pendapatan Bersih', 'fixed' => 'Biaya Fixed', 'variable' => 'Biaya Variable', 'biaya' => 'Total Biaya', 'profit' => 'Profit (Rugi)'] as $k => $label) {
            $ringkasan[] = $k === 'refund' ? [$label, '', $t['akt'][$k], ''] : [$label, $t['plan'][$k], $t['akt'][$k], $t['akt'][$k] - $t['plan'][$k]];
        }
        $margin = count($ringkasan);
        $headKet = $margin + 2;
        $ringkasan = [...$ringkasan, ['Margin', $persen($t['plan']), $persen($t['akt']), ''], [''], ['Keterangan selisih pendapatan', '', 'Aktual', 'Selisih'],
            ['Karena jumlah peserta', '', '', $t['akt']['d_peserta']], ['Karena diskon quotation', '', $t['akt']['diskon'], $t['akt']['d_diskon']], ['Karena peserta gratis', '', $t['akt']['n_gratis'], $t['akt']['d_gratis']], ['Harga paket / lainnya', '', '', $t['akt']['d_lain']],
            ['Total selisih pendapatan', '', '', $t['akt']['pendapatan'] - $t['plan']['pendapatan']], [''], ['Jumlah program', $t['program']], ['Untung', $t['program'] - $t['rugi'] - $t['gratis']], ['Rugi', $t['rugi']], ['Gratis', $t['gratis']]];

        $program = $head('Per Program', ['No', 'No. Program', 'Program', 'Jenis', 'Customer', 'Tanggal Acara', 'Tanggal Closed', 'Peserta Plan', 'Peserta Aktual', 'Pendapatan Plan', 'Pendapatan Aktual (sebelum PPN)', 'Diskon Quotation',
            'Selisih karena Peserta', 'Selisih karena Diskon', 'Selisih Lainnya', 'Refund', 'Pendapatan Bersih Aktual', 'Biaya Fixed Plan', 'Biaya Fixed Aktual', 'Biaya Variable Plan', 'Biaya Variable Aktual', 'Total Biaya Plan', 'Total Biaya Aktual',
            'Profit Plan', 'Profit Aktual', 'Selisih Profit', 'Margin Aktual']);
        $angka = fn (array $plan, array $akt) => [$plan['peserta'], $akt['peserta'], $plan['pendapatan'], $akt['pendapatan'], $akt['diskon'], $akt['d_peserta'], $akt['d_diskon'], $akt['d_lain'], $akt['refund'], $akt['bersih'],
            $plan['fixed'], $akt['fixed'], $plan['variable'], $akt['variable'], $plan['biaya'], $akt['biaya'], $plan['profit'], $akt['profit'], $akt['profit'] - $plan['profit'], $persen($akt)];
        $item = $head('Per Item Biaya', ['No. Program', 'Kategori', 'Item', 'Di luar costing', 'Plan', 'Aktual', 'Selisih']);
        $planItem = $aktItem = 0.0;
        // Tanggal pendek seperti mockup: "12 Des 2026".
        $tgl = fn (?string $iso) => $iso ? Carbon::parse($iso)->locale('id')->isoFormat('D MMM YYYY') : '—';
        foreach ($rows as $n => $row) {
            $program[] = [$n + 1, $row['nomor'], $row['judul'], $row['jenis'] === 'b2b' ? 'B2B' : 'Public', $row['customer'], ! $row['tgl_selesai'] || $row['tgl_selesai'] === $row['tgl_mulai'] ? $tgl($row['tgl_mulai']) : $tgl($row['tgl_mulai']).' – '.$tgl($row['tgl_selesai']), $tgl($row['closed_date']), ...$angka($row['plan'], $row['akt'])];
            foreach ($row['items'] as $i) {
                $item[] = [$row['nomor'], $i['kategori'] === 'fixed' ? 'Fixed Cost' : 'Variable Cost', $i['item'], $i['luar'] ? 'Ya' : '', $i['plan'], $i['akt'], $i['akt'] - $i['plan']];
                $planItem += $i['plan'];
                $aktItem += $i['akt'];
            }
        }
        $program[] = ['Total', '', '', '', '', '', '', ...$angka($t['plan'], $t['akt'])];
        $item[] = ['Total', '', '', '', $planItem, $aktItem, $aktItem - $planItem];
        // Baris tebal Ringkasan dicari dari labelnya, supaya tidak bergantung pada nomor baris.
        $tebal = array_keys(array_filter($ringkasan, fn ($b) => in_array($b[0], ['Pendapatan Bersih', 'Total Biaya', 'Profit (Rugi)', 'Total selisih pendapatan', 'Jumlah program'], true)));
        $bulat = array_keys(array_filter($ringkasan, fn ($b) => in_array($b[0], ['Peserta', 'Jumlah program', 'Untung', 'Rugi', 'Gratis'], true)));
        write_log('Report', 'Export', 'Export Excel Profit Loss Penjualan ('.count($rows).' program)', ['sub_module' => 'Profit Loss Penjualan', 'filter' => $f], null, null, null);

        return Xlsx::workbook('Profit_Loss_Penjualan_'.now()->format('Y-m-d'), [
            // Lebar kolom = lebar mockup (pt) / 5,25.
            'Ringkasan' => ['rows' => $ringkasan, 'theme' => true, 'money' => [1, 2, 3], 'percentRows' => [$margin], 'intRows' => $bulat, 'bold' => $tebal, 'header' => 4, 'headers' => [$headKet], 'widths' => [40, 21, 21, 21]],
            'Per Program' => ['rows' => $program, 'theme' => true, 'money' => range(9, 25), 'int' => [0, 7, 8], 'percent1' => [26], 'header' => 4, 'filter' => true, 'bold' => [count($program) - 1],
                'widths' => [6.5, 21, 40, 10.5, 36, 28.5, 16, 11.5, 11.5, 18, 20, 16, 18, 17, 16, 15, 19, 17, 17, 17, 17, 18, 18, 18, 18, 18, 11.5]],
            'Per Item Biaya' => ['rows' => $item, 'theme' => true, 'money' => [4, 5, 6], 'header' => 4, 'filter' => true, 'bold' => [count($item) - 1], 'widths' => [21, 18, 49.5, 15, 19, 19, 19]],
        ]);
    }
}
