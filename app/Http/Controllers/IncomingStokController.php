<?php

namespace App\Http\Controllers;

use App\Support\IncomingStok;
use App\Support\IncomingStokPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Incoming Stok (RE modul incoming_stok Sendigs), USULAN menunggu BA: daftar penerimaan, form penerimaan dari Kasbon atau Pembelian Cash (PR stok), detail, dan cetak PDF.
 * Izin menu incoming_stok: lihat (daftar, detail, cetak), tambah (form dan simpan). Tanpa approval dan tanpa jurnal.
 */
class IncomingStokController extends Controller
{
    private const MENU = IncomingStok::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = IncomingStok::listQuery();
            ServerDataTable::scope($r, $q);
            IncomingStok::search($q, $f['q'] ?? null);
            $q->orderByDesc('a.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 11, null), 'a.id');
            $page->through(fn ($row) => IncomingStok::rowView($row));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('IncomingStok/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('IncomingStok/Form', ['sumber' => IncomingStok::SUMBER, 'warehouses' => IncomingStok::warehouses(), 'today' => today()->toDateString(),
            'minDate' => today()->subDays(IncomingStok::MAX_BACKDATE_DAYS)->toDateString()]);
    }

    /** Dokumen yang masih punya sisa untuk satu sumber (JSON). */
    public function documents(string $sumber)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(['data' => IncomingStok::documents($sumber)]);
    }

    /** Baris satu dokumen yang masih punya sisa (JSON). */
    public function items(string $sumber, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(['data' => IncomingStok::items($sumber, $id)]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = IncomingStok::receive($r->only(['sumber', 'id_dokumen', 'tanggal', 'id_gudang', 'pic', 'note', 'items']));

        return redirect('/incoming-stok')->with('success', 'Incoming stok '.$row->kode_trans.' berhasil disimpan dan stok bertambah.');
    }

    /** Detail untuk modal (JSON). */
    public function show(string $kode)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json(IncomingStok::find($kode));
    }

    public function print(string $kode)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $d = IncomingStok::find($kode);
        $pdf = IncomingStokPdf::make($d);
        write_log('Incoming Stok', 'Cetak', 'Cetak incoming stok '.$d['kode_trans'], null, 'warehouse_adjustment', $d['id'], $d['kode_trans']);

        return QuotationPdf::response($pdf, 'Incoming-'.$d['kode_trans'].'.pdf');
    }
}
