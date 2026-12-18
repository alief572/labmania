<?php

namespace App\Http\Controllers;

use App\Support\ServerDataTable;
use App\Support\StokGudangBarang;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Stock / Stok Gudang Barang (RE modul stok_gudang_barang Sendigs), USULAN menunggu BA: laporan stok barang per gudang, riwayat kartu stok, dan unduh Excel.
 * Satu izin menu stok_gudang_barang: lihat, berlaku untuk daftar, data, riwayat, dan semua unduhan. Baca-saja.
 */
class StokGudangBarangController extends Controller
{
    private const MENU = StokGudangBarang::MENU;

    private const FILTER = ['gudang' => 'required|integer|min:1', 'category' => 'nullable|integer|min:0', 'date' => 'nullable|string|max:10'];

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(self::FILTER + ['q' => 'nullable|string|max:100']);
            $x = StokGudangBarang::resolve($f['gudang'], $f['category'] ?? null, $f['date'] ?? null);
            $q = StokGudangBarang::listQuery((int) $x['gudang']->id, $x['category'], $x['date']);
            ServerDataTable::scope($r, $q);
            StokGudangBarang::search($q, $f['q'] ?? null);
            $q->orderBy('c.nm_category')->orderBy('a.id');
            $page = ServerDataTable::page($r, $q, StokGudangBarang::sortColumns(), 'a.id');
            $page->through(fn ($row) => StokGudangBarang::rowView($row, $x['gudang']->nm_gudang));

            return ServerDataTable::result($r, $page);
        }
        $warehouses = StokGudangBarang::warehouses();

        return Inertia::render('StokGudangBarang/Index', ['warehouses' => $warehouses, 'categories' => StokGudangBarang::categories(), 'maxDate' => StokGudangBarang::maxDate(),
            'defaultGudang' => $warehouses[0]['id'] ?? null]);
    }

    /** Riwayat kartu stok satu barang di satu gudang untuk modal (JSON). */
    public function history(int $gudang, int $material)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json(StokGudangBarang::history($gudang, $material));
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate(self::FILTER);
        $x = StokGudangBarang::resolve($f['gudang'], $f['category'] ?? null, $f['date'] ?? null);
        write_log('Stock', 'Unduh', 'Unduh stok gudang '.$x['gudang']->nm_gudang.($x['date'] ? ' per '.$x['date'] : ''), ['filter' => $f], null, null, null);

        return Xlsx::response('gudang-stok-'.$x['gudang']->nm_gudang, StokGudangBarang::exportRows($x['gudang'], $x['category'], $x['date']));
    }

    public function exportHistory(int $gudang, int $material)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $rows = StokGudangBarang::exportHistoryRows($gudang, $material);
        $rows->current(); // memicu 404 untuk gudang/barang yang tidak ada sebelum unduhan dimulai
        write_log('Stock', 'Unduh', 'Unduh history stok barang '.$material.' gudang '.$gudang, null, null, null, null);

        return Xlsx::response('history-stok-'.$gudang.'-'.$material, $rows);
    }
}
