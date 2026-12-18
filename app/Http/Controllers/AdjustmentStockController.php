<?php

namespace App\Http\Controllers;

use App\Support\AdjustmentStock;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Adjustment Stock (RE modul adjustment_stock Sendigs), USULAN menunggu BA: daftar koreksi stok dan form PLUS/MINUS satu barang dengan No BA.
 * Izin menu adjustment_stock: lihat (daftar), tambah (form dan simpan). Tanpa approval, tanpa jurnal, tanpa cost book.
 */
class AdjustmentStockController extends Controller
{
    private const MENU = AdjustmentStock::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'type' => 'nullable|in:plus,minus', 'material' => 'nullable|integer|min:1']);
            $q = AdjustmentStock::listQuery();
            ServerDataTable::scope($r, $q);
            AdjustmentStock::filter($q, $f['type'] ?? null, isset($f['material']) ? (int) $f['material'] : null);
            AdjustmentStock::search($q, $f['q'] ?? null);
            $q->orderByDesc('a.id');
            $page = ServerDataTable::page($r, $q, AdjustmentStock::sortColumns(), 'a.id');
            $page->through(fn ($row) => AdjustmentStock::rowView($row));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('AdjustmentStock/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add']), 'materials' => AdjustmentStock::materials(), 'tipe' => AdjustmentStock::TIPE]);
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('AdjustmentStock/Form', ['tipe' => AdjustmentStock::TIPE, 'warehouses' => AdjustmentStock::warehouses(), 'materials' => AdjustmentStock::materials()]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = AdjustmentStock::adjust($r->only(['adjustment_type', 'id_gudang', 'id_material', 'qty_oke', 'pic', 'no_ba', 'keterangan']));

        return redirect('/adjustment-stock')->with('success', 'Adjustment '.$row->kode_trans.' berhasil disimpan dan stok diperbarui.');
    }
}
