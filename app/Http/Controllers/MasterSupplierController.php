<?php

namespace App\Http\Controllers;

use App\Support\ServerDataTable;
use App\Support\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Master Supplier (dipakai Purchase Order), USULAN menunggu BA. Izin menu master_data.supplier: lihat, tambah, ubah (termasuk aktif/nonaktif). */
class MasterSupplierController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('menu', [Supplier::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = Supplier::listQuery();
            ServerDataTable::scope($r, $q);
            Supplier::search($q, $f['q'] ?? null);
            $q->orderBy('nama');
            $page = ServerDataTable::page($r, $q, [null, 'kode', 'nama', null, null, null, 'aktif', null], 'id');

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('PurchaseOrder/Supplier', ['canAdd' => Gate::allows('menu', [Supplier::MENU, 'Add']), 'canEdit' => Gate::allows('menu', [Supplier::MENU, 'Manage'])]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [Supplier::MENU, 'Add']);
        Supplier::save($r->all());

        return redirect('/master-supplier')->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [Supplier::MENU, 'Manage']);
        Supplier::save($r->all(), $id);

        return redirect('/master-supplier')->with('success', 'Supplier berhasil diubah.');
    }

    public function status(int $id)
    {
        Gate::authorize('menu', [Supplier::MENU, 'Manage']);
        $aktif = Supplier::toggle($id);

        return redirect('/master-supplier')->with('success', 'Supplier '.($aktif === 'Y' ? 'diaktifkan.' : 'dinonaktifkan.'));
    }
}
