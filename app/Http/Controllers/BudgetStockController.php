<?php

namespace App\Http\Controllers;

use App\Support\BudgetStock;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Budget Stock (RE budget_rutin, BR-BR-01..13), USULAN menunggu BA. Beda dari Sendigs: semua halaman dan endpoint tulis memeriksa izin menu
 * (Sendigs hanya menyembunyikan tombol, F-BR-02); lihat/Excel/kompilasi butuh View, simpan butuh Manage.
 */
class BudgetStockController extends Controller
{
    private const MENU = 'budget_stock';

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = BudgetStock::warehouses()->orderBy('w.nm_gudang');

            return ServerDataTable::response($request, $base, clone $base, [null, 'nm_gudang', 'last_update', null], ['id', 'nm_gudang', 'code_budget', 'rev', 'last_update'], 'id', ['nm_gudang', 'code_budget'], null);
        }

        return Inertia::render('BudgetStock/Index', ['can' => ['manage' => Gate::allows('menu', [self::MENU, 'Manage'])]]);
    }

    public function edit(int $warehouse)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $form = BudgetStock::form($warehouse);

        return Inertia::render('BudgetStock/Form', ['warehouse' => $form['warehouse'], 'categories' => $form['categories'], 'grand' => $form['grand']]);
    }

    public function update(Request $request, int $warehouse)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $data = $request->validate(['items' => 'nullable|array|max:5000', 'items.*' => 'nullable']);
        $saved = BudgetStock::save($warehouse, $data['items'] ?? []);

        return redirect('/budget-stock')->with('success', 'Budget Stock '.$saved->code.' disimpan ('.$saved->barang.' barang, revisi '.$saved->rev.').');
    }

    public function excel(int $warehouse)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) BudgetStock::warehouse($warehouse)->nm_gudang);

        return Xlsx::response('Budget_Stock_'.$name.'_'.now()->format('Ymd'), BudgetStock::excelRows($warehouse));
    }

    public function kompilasi()
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return Inertia::render('BudgetStock/Kompilasi', BudgetStock::kompilasi());
    }
}
