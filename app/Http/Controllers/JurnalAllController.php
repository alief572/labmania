<?php

namespace App\Http\Controllers;

use App\Support\JurnalAll;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Jurnal All (RE modul jurnal_all Sendigs), USULAN menunggu BA: antrean jurnal staging (tr_jurnal sts 0), detail, dan Posting ke DB GL.
 * Izin menu jurnal_all: lihat (halaman, data, detail, export), ubah = Posting.
 */
class JurnalAllController extends Controller
{
    private const MENU = JurnalAll::MENU_POSTING;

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
            $q = JurnalAll::groupQuery(false);
            JurnalAll::filter($q, ...$this->args($f));
            ServerDataTable::scope($r, $q);
            $q->orderBy('tgl')->orderBy('j.no_transaksi');
            $page = ServerDataTable::page($r, $q, JurnalAll::sortQueue(), 'j.no_transaksi');
            $page->through(fn ($row) => JurnalAll::row($row));

            return ServerDataTable::result($r, $page, ['summary' => JurnalAll::summary()]);
        }

        return Inertia::render('JurnalAll/Index', ['tabs' => JurnalAll::tabList(), 'canPost' => Gate::allows('menu', [self::MENU, 'Manage']), 'canExport' => true, 'years' => $this->years(false)]);
    }

    /** Tahun yang punya jurnal (untuk filter). @return list<int> */
    private function years(bool $posted): array
    {
        return \Illuminate\Support\Facades\DB::table('tr_jurnal')->where('sts', $posted ? '1' : '0')->whereNotNull('tgl_jurnal')->pluck('tgl_jurnal')->map(fn ($d) => (int) substr((string) $d, 0, 4))->unique()->sortDesc()->values()->all();
    }

    public function show(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(['no' => 'required|string|max:50', 'jenis' => 'required|string|max:50']);

        return response()->json(JurnalAll::detail($f['no'], $f['jenis']));
    }

    public function post(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $f = $r->validate(['no' => 'required|string|max:50', 'jenis' => 'required|string|max:50']);
        $row = JurnalAll::post($f['no'], $f['jenis']);

        return back()->with('success', 'Jurnal '.$f['no'].' berhasil diposting ke accounting dengan nomor '.$row->nomor.'.');
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(self::RULES);
        write_log('Jurnal All', 'Export', 'Export Jurnal All (antrean)', ['filter' => $f], null, null, null);
        $rows = JurnalAll::exportRows(false, ...$this->args($f));

        return Xlsx::workbook('Jurnal_All_'.now()->format('Ymd_His'), ['Jurnal All' => ['rows' => $rows, 'money' => [7, 8]]]);
    }
}
