<?php

namespace App\Http\Controllers;

use App\Support\MonitoringBudget;
use App\Support\Sales;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Monitoring Budget (MB-FR-01 – MB-FR-09): laporan budget vs pengajuan vs realisasi; hanya membaca, tidak mengubah data apa pun. */
class MonitoringBudgetController extends Controller
{
    private const RULES = ['tab' => 'nullable|in:program,kasbon,item,riwayat', 'tahun' => 'nullable|integer|min:2000|max:2100', 'bulan' => 'nullable|integer|min:1|max:12', 'program' => 'nullable|integer',
        'kategori' => 'nullable|in:all,fixed,variable', 'status' => 'nullable|in:terlambat,belum,menunggu,ditolak,menunggu_pengembalian,menunggu_verifikasi,menunggu_reimburse,selesai',
        'ob_status' => 'nullable|in:menunggu,disetujui,ditolak,batal', 'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1'];

    private function filters(Request $r): array
    {
        return MonitoringBudget::filters($r->validate(self::RULES));
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['monitoring_budget', 'View']);
        $f = $this->filters($r);
        $report = MonitoringBudget::report($f);
        $rows = $report[$f['tab']];
        $total = count($rows);
        $pages = max(1, (int) ceil($total / MonitoringBudget::PAGE));
        $f['page'] = min($f['page'], $pages);
        // Pilihan filter program dan tahun mengikuti hak data pengguna, bukan filter yang sedang aktif.
        $all = MonitoringBudget::programQuery(MonitoringBudget::filters([]), false)->orderByDesc('p.id')->get(['p.id', 'p.nomor', 'p.tgl_mulai', 'p.id_master_program']);
        $titles = Sales::titles($all->pluck('id_master_program')->unique()->all());

        return Inertia::render('MonitoringBudget/Index', ['filters' => $f, 'summary' => $report['summary'], 'rows' => array_slice($rows, ($f['page'] - 1) * MonitoringBudget::PAGE, MonitoringBudget::PAGE),
            'total' => $total, 'pages' => $pages, 'perPage' => MonitoringBudget::PAGE, 'lateDays' => MonitoringBudget::LATE_DAYS,
            'programs' => $all->map(fn ($p) => ['id' => $p->id, 'nomor' => $p->nomor, 'judul' => $titles[$p->id_master_program] ?? ''])->values(), 'years' => $all->map(fn ($p) => (int) substr((string) $p->tgl_mulai, 0, 4))->unique()->sortDesc()->values()]);
    }

    /** Export Excel: satu berkas, sheet per tab, mengikuti filter aktif; pencarian tidak memotong sheet Per Kasbon (MB-FR-07). Tercatat di Activity Log. */
    public function export(Request $r)
    {
        Gate::authorize('menu', ['monitoring_budget', 'View']);
        $f = $this->filters($r);
        $main = MonitoringBudget::report(['tab' => 'program'] + $f);
        $kasbon = MonitoringBudget::report(['tab' => 'kasbon', 'q' => ''] + $f)['kasbon'];
        $yes = fn (bool $v) => $v ? 'Ya' : 'Tidak';
        $num = fn ($v) => $v === null ? '' : $v;
        $s = $main['summary'];
        $cat = ['all' => 'Fixed & Variable', 'fixed' => 'Fixed Cost', 'variable' => 'Variable Cost'][$f['kategori']];
        $summary = [['Keterangan', 'Rp', 'Jumlah', 'Persen'],
            ['Tanggal unduh', now()->format('d-m-Y H:i')], ['Diunduh oleh', Auth::user()->nm_lengkap], ['Periode (tanggal mulai program)', ($f['tahun'] ?: 'Semua tahun').' / '.($f['bulan'] ?: 'Semua bulan')],
            ['Kategori', $cat], ['Pencarian', $f['q'] ?: '—'], ['Status laporan kasbon', $f['status'] ?: 'Semua'], ['Status Riwayat Overbudget', $f['ob_status'] ?: 'Semua'],
            ['Program', '', $s['program']], ['Budget', $s['budget']], ['Overbudget disetujui (termasuk Budget)', $s['overbudget_disetujui']], ['Overbudget menunggu approval', $s['overbudget_menunggu']],
            ['Diajukan (Kasbon + Direct Payment)', $s['diajukan']], ['Diajukan Kasbon', $s['diajukan_kasbon']], ['Diajukan Direct Payment', $s['diajukan_dp']], ['Dibayar', $s['dibayar']], ['Realisasi', $s['realisasi']],
            ['Kasbon belum dilaporkan', $s['kasbon_belum_nominal'], $s['kasbon_belum']], ['Kasbon terlambat dilaporkan', '', $s['kasbon_terlambat']], ['Lebih Expense (bukan overbudget)', $s['lebih_expense']],
            ['Sisa Budget', $s['sisa'], '', $s['serapan']]];
        $program = [['No', 'Nomor Program', 'Program', 'Customer', 'Tanggal', 'Budget', 'Overbudget Disetujui', 'Overbudget Menunggu', 'Diajukan', 'Diajukan Kasbon', 'Diajukan Direct Payment', 'Dibayar', 'Realisasi',
            'Kasbon Belum Dilaporkan (jumlah)', 'Kasbon Belum Dilaporkan (Rp)', 'Lebih Kasbon', 'Lebih Expense', 'Aktual', 'Sisa Budget', 'Serapan']];
        foreach ($main['program'] as $n => $p) {
            $tanggal = $p['tgl_selesai'] && $p['tgl_selesai'] !== $p['tgl_mulai'] ? $p['tgl_mulai'].' s.d. '.$p['tgl_selesai'] : (string) $p['tgl_mulai'];
            $program[] = [$n + 1, $p['nomor'], $p['judul'], $p['customer'], $tanggal, $p['budget'], $p['overbudget_disetujui'], $p['overbudget_menunggu'], $p['diajukan'], $p['diajukan_kasbon'], $p['diajukan_dp'], $p['dibayar'], $p['realisasi'],
                $p['kasbon_belum'], $p['kasbon_belum_nominal'], $p['lebih_kasbon'], $p['lebih_expense'], $p['aktual'], $p['sisa'], $p['serapan']];
        }
        $perKasbon = [['No', 'No Kasbon', 'Pemohon', 'Tanggal Paid', 'Program', 'Kategori', 'Deskripsi', 'Kasbon', 'Realisasi', 'Selisih', 'Tipe Selisih', 'Expense Report', 'Status Laporan', 'Umur (hari)', 'Terlambat']];
        foreach ($kasbon as $n => $k) {
            $perKasbon[] = [$n + 1, $k['nomor'], $k['pemohon'], $k['paid_date'], $k['program'], $k['kategori'], $k['deskripsi'], $k['kasbon'], $num($k['realisasi']), $num($k['selisih']), $k['tipe'] ?? '', $k['expense_report'] ?? '', $k['status_er'], $num($k['umur']), $yes($k['terlambat'])];
        }
        $perItem = [['No', 'Program', 'Kategori', 'Item', 'Di Luar Costing', 'Budget', 'Overbudget Disetujui', 'Diajukan', 'Realisasi', 'Sisa']];
        foreach ($main['item'] as $n => $i) {
            $perItem[] = [$n + 1, $i['program'], $i['kategori'], $i['item'], $yes($i['di_luar_costing']), $i['budget'], $i['overbudget'], $i['diajukan'], $i['realisasi'], $i['sisa']];
        }
        $history = [['No', 'Tanggal', 'No Pengajuan', 'Jenis', 'Program', 'Kategori', 'Pengaju', 'Total Pengajuan', 'Overbudget', 'Dalam Budget', 'Alasan Overbudget', 'Status', 'Keputusan']];
        foreach ($main['riwayat'] as $n => $h) {
            $history[] = [$n + 1, $h['tanggal'], $h['nomor'], $h['jenis'], $h['program'], $h['kategori'], $h['pengaju'], $h['total'], $h['overbudget'], $h['dalam_budget'], $h['alasan'], $h['status_label'], $h['keputusan']];
        }
        write_log('Pengajuan Biaya', 'Export', 'Export Monitoring Budget', ['sub_module' => 'Monitoring Budget', 'filter' => $f], null, null, null);

        return Xlsx::workbook('Monitoring_Budget_'.now()->format('Y-m-d'), [
            'Ringkasan' => ['rows' => $summary, 'money' => [1], 'percent' => [3]],
            'Per Program' => ['rows' => $program, 'money' => [5, 6, 7, 8, 9, 10, 11, 12, 14, 15, 16, 17, 18], 'percent' => [19]],
            'Per Kasbon' => ['rows' => $perKasbon, 'money' => [7, 8, 9]],
            'Per Item' => ['rows' => $perItem, 'money' => [5, 6, 7, 8, 9]],
            'Riwayat Overbudget' => ['rows' => $history, 'money' => [7, 8, 9]],
        ]);
    }
}
