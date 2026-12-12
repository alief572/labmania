<?php

namespace App\Http\Controllers;

use App\Support\JurnalAll;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Report Jurnal All (RE modul report_jurnal_all Sendigs), USULAN menunggu BA: jurnal yang sudah diposting (tr_jurnal sts 1), read-only. Izin menu report_jurnal_all: lihat. */
class ReportJurnalAllController extends Controller
{
    private const MENU = JurnalAll::MENU_REPORT;

    private const RULES = ['tab' => 'nullable|string|in:ALL,PAY,RCV,EXP,PCS,LAIN', 'q' => 'nullable|string|max:100', 'year' => 'nullable|integer|min:2000|max:2200', 'month' => 'nullable|integer|min:1|max:12'];

    private function args(array $f): array
    {
        $tab = ($f['tab'] ?? 'ALL') === 'ALL' ? null : ($f['tab'] ?? null);

        return [$tab, isset($f['year']) ? (int) $f['year'] : null, isset($f['month']) ? (int) $f['month'] : null, $f['q'] ?? null];
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(self::RULES);
            $q = JurnalAll::groupQuery(true);
            JurnalAll::filter($q, ...$this->args($f));
            ServerDataTable::scope($r, $q);
            $q->orderByDesc('tgl_posting')->orderByDesc('j.no_transaksi');
            $summary = JurnalAll::reportSummary($q);
            $page = ServerDataTable::page($r, $q, JurnalAll::sortReport(), 'j.no_transaksi');
            $names = JurnalAll::userNames($page->items());
            $page->through(fn ($row) => JurnalAll::row($row, $names));

            return ServerDataTable::result($r, $page, ['summary' => $summary]);
        }
        $years = DB::table('tr_jurnal')->where('sts', '1')->whereNotNull('tgl_jurnal')->pluck('tgl_jurnal')->map(fn ($d) => (int) substr((string) $d, 0, 4))->unique()->sortDesc()->values()->all();

        return Inertia::render('JurnalAll/Report', ['tabs' => JurnalAll::tabList(), 'years' => $years]);
    }

    public function show(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(['no' => 'required|string|max:50', 'jenis' => 'required|string|max:50']);

        return response()->json(JurnalAll::detail($f['no'], $f['jenis']));
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(self::RULES);
        write_log('Jurnal All', 'Export', 'Export Report Jurnal All', ['filter' => $f], null, null, null);
        $rows = JurnalAll::exportRows(true, ...$this->args($f));

        return Xlsx::workbook('Report_Jurnal_All_'.now()->format('Ymd_His'), ['Report Jurnal All' => ['rows' => $rows, 'money' => [9, 10]]]);
    }
}
