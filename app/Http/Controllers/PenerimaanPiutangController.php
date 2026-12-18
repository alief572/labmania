<?php

namespace App\Http\Controllers;

use App\Support\PenerimaanPiutang;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Penerimaan Piutang (RE modul penerimaan_uang Sendigs), USULAN menunggu BA: daftar Draft (split Alokasi jenis 1), form pelunasan Invoice, Report Penerimaan, detail, Rollback, dan Export Excel.
 * Izin menu penerimaan_piutang: lihat (daftar, report, detail, export), tambah (form, preview, simpan), hapus (Rollback).
 */
class PenerimaanPiutangController extends Controller
{
    private const MENU = PenerimaanPiutang::MENU;

    public function index()
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $years = DB::table('tr_penerimaan_piutang')->selectRaw('distinct '.(DB::getDriverName() === 'sqlite' ? "cast(strftime('%Y', tanggal) as integer)" : 'year(tanggal)').' as y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y)->all();

        return Inertia::render('PenerimaanPiutang/Index', ['banks' => PenerimaanPiutang::banks(), 'years' => $years, 'counts' => PenerimaanPiutang::counts(),
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])]]);
    }

    /** Draft (split Alokasi jenis 1 yang belum diproses), server-side. */
    public function draft(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'bank' => 'nullable|integer|min:1']);
        $q = PenerimaanPiutang::draftQuery();
        ServerDataTable::scope($r, $q);
        PenerimaanPiutang::draftFilter($q, isset($f['bank']) ? (int) $f['bank'] : null, $f['q'] ?? null);
        $q->orderBy('d.tanggal_transaksi')->orderBy('s.id');
        $page = ServerDataTable::page($r, $q, PenerimaanPiutang::draftSort(), 's.id');
        $page->through(fn ($row) => PenerimaanPiutang::draftRow($row));

        return ServerDataTable::result($r, $page, ['counts' => PenerimaanPiutang::counts()]);
    }

    /** Report Penerimaan (penerimaan yang sudah diproses), server-side. */
    public function report(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'year' => 'nullable|integer|min:2000|max:2200', 'month' => 'nullable|integer|min:1|max:12']);
        $q = PenerimaanPiutang::reportQuery();
        ServerDataTable::scope($r, $q);
        PenerimaanPiutang::reportFilter($q, isset($f['year']) ? (int) $f['year'] : null, isset($f['month']) ? (int) $f['month'] : null, $f['q'] ?? null);
        $q->orderByDesc('p.tanggal');
        $summary = PenerimaanPiutang::reportSummary($q);
        $page = ServerDataTable::page($r, $q, PenerimaanPiutang::reportSort(), 'p.id');
        $rows = PenerimaanPiutang::reportRows($page->items());
        $page->setCollection(collect($rows));

        return ServerDataTable::result($r, $page, ['counts' => PenerimaanPiutang::counts(), 'summary' => $summary]);
    }

    public function create(int $split)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('PenerimaanPiutang/Form', ['split' => PenerimaanPiutang::split($split), 'customers' => PenerimaanPiutang::customers()]);
    }

    /** Invoice bersaldo milik satu customer (JSON), dengan PPh bawaan sesuai pilihan Dipotong/Tidak. */
    public function invoices(Request $r, int $split)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $f = $r->validate(['customer' => 'required|string|max:210', 'pph' => 'nullable|in:Y,N']);
        PenerimaanPiutang::split($split);

        return response()->json(['data' => PenerimaanPiutang::invoices($f['customer'], $f['pph'] ?? 'N')]);
    }

    /** Data awal modal preview (JSON): invoice terpilih, akun, uang masuk, dan sidik jari saldo. */
    public function preview(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $f = $r->validate(['id_split' => 'required|integer|min:1', 'pph23_dipotong' => 'required|in:Y,N', 'invoices' => 'required|array|min:1|max:'.PenerimaanPiutang::MAX_INVOICE, 'invoices.*' => 'integer|min:1']);

        return response()->json(PenerimaanPiutang::preview((int) $f['id_split'], $f['pph23_dipotong'], $f['invoices']));
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = PenerimaanPiutang::save($r->only(['id_split', 'pph23_dipotong', 'fingerprint', 'items']));

        return redirect('/penerimaan-piutang/'.$row->id)->with('success', 'Penerimaan piutang '.$row->no_surat.' tersimpan dan jurnal terbentuk.');
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return Inertia::render('PenerimaanPiutang/Show', ['row' => PenerimaanPiutang::find($id), 'can' => ['delete' => Gate::allows('menu', [self::MENU, 'Delete'])]]);
    }

    public function rollback(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        PenerimaanPiutang::rollback($id);

        return redirect('/penerimaan-piutang')->with('success', 'Penerimaan berhasil di-rollback; saldo piutang dan alokasi dipulihkan.');
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'year' => 'nullable|integer|min:2000|max:2200', 'month' => 'nullable|integer|min:1|max:12']);
        write_log('Penerimaan Piutang', 'Export', 'Export Report Penerimaan Piutang', ['filter' => $f], null, null, null);

        return Xlsx::response('Report_Penerimaan_'.now()->format('Ymd_His'), PenerimaanPiutang::exportRows(isset($f['year']) ? (int) $f['year'] : null, isset($f['month']) ? (int) $f['month'] : null, $f['q'] ?? null));
    }
}
