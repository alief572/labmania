<?php

namespace App\Http\Controllers;

use App\Support\OutgoingStokAtk;
use App\Support\OutgoingStokAtkPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Outgoing ATK Household (RE modul outgoing_stok_atk Sendigs), USULAN menunggu BA: daftar, form pengeluaran barang stok untuk Department, detail, cetak PDF, dan Export Excel.
 * Izin menu outgoing_stok_atk: lihat (daftar, detail, cetak, export), tambah (form, daftar barang, simpan). Tanpa approval dan tanpa jurnal.
 */
class OutgoingStokAtkController extends Controller
{
    private const MENU = OutgoingStokAtk::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = OutgoingStokAtk::listQuery();
            ServerDataTable::scope($r, $q);
            OutgoingStokAtk::search($q, $f['q'] ?? null);
            $q->orderByDesc('a.id');
            $page = ServerDataTable::page($r, $q, OutgoingStokAtk::sortColumns(), 'a.id');
            $items = OutgoingStokAtk::itemsFor(collect($page->items())->pluck('kode_trans')->all());
            $page->through(fn ($row) => OutgoingStokAtk::rowView($row, $items));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('OutgoingStokAtk/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add']), 'canView' => true]);
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('OutgoingStokAtk/Form', ['departments' => OutgoingStokAtk::departments(), 'today' => today()->toDateString(), 'minDate' => today()->subDays(OutgoingStokAtk::MAX_BACKDATE_DAYS)->toDateString()]);
    }

    /** Daftar Barang Stok (server-side) untuk form: kode, nama, kategori, stok gudang sumber. */
    public function barang(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        $q = OutgoingStokAtk::barangQuery();
        ServerDataTable::scope($r, $q);
        OutgoingStokAtk::barangSearch($q, $f['q'] ?? null);
        $q->orderBy('a.stock_name');
        $page = ServerDataTable::page($r, $q, [null, 'a.id_stock', 'a.stock_name', 'z.nm_category', null, null, null, null, null], 'a.id');
        $page->through(fn ($row) => OutgoingStokAtk::barangRow($row));

        return ServerDataTable::result($r, $page);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = OutgoingStokAtk::issue($r->only(['id_dept', 'tanggal', 'pic', 'note', 'items']));

        return redirect('/outgoing-stok-atk')->with('success', 'Outgoing ATK '.$row->kode_trans.' berhasil disimpan dan stok berkurang.');
    }

    /** Detail untuk modal (JSON). */
    public function show(string $kode)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json(OutgoingStokAtk::find($kode));
    }

    public function print(string $kode)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $d = OutgoingStokAtk::find($kode);
        $pdf = OutgoingStokAtkPdf::make($d);
        write_log('Outgoing ATK', 'Cetak', 'Cetak outgoing ATK '.$d['kode_trans'], null, 'warehouse_adjustment', $d['id'], $d['kode_trans']);

        return QuotationPdf::response($pdf, 'Outgoing-'.$d['kode_trans'].'.pdf');
    }

    /** Export Excel seluruh hasil pencarian (bukan hanya halaman aktif), mengikuti urutan aktif. */
    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(['search' => 'nullable|string|max:100', 'column' => 'nullable|integer|min:0|max:9', 'direction' => 'nullable|in:asc,desc']);

        return Xlsx::response('Outgoing_ATK_'.now()->format('Ymd_His'), OutgoingStokAtk::exportRows($f['search'] ?? null, (int) ($f['column'] ?? 1), $f['direction'] ?? 'desc'));
    }
}
