<?php

namespace App\Http\Controllers;

use App\Support\PriceSup;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Harga Barang Stok (spec price_ref_barang_stok BR-RF-01..26): antrean Waiting Approval, Approve atau Reject.
 * Beda dari spec: izin Approve (bukan Manage), action hanya approve/reject (BR-RF-20), pengaju tidak boleh memproses dokumennya sendiri (BR-RF-21).
 */
class PriceRefController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('menu', [PriceSup::APPROVAL, 'View']);
        if ($request->route('datatable')) {
            $base = PriceSup::headers()->where('h.status', '0')->orderByDesc('h.id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'no_doc', 'nm_category', 'tanggal_doc', null, 'pembuat', null, null],
                ['id', 'no_doc', 'nm_category', 'tanggal_doc', 'total_item', 'total_file', 'pembuat', 'note'], 'id', ['no_doc', 'nm_category', 'tanggal_doc', 'note'], null);
        }

        return Inertia::render('Approval/PriceSup', ['canApprove' => Gate::allows('menu', [PriceSup::APPROVAL, 'Approve'])]);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [PriceSup::APPROVAL, 'View']);
        $detail = PriceSupController::detail($id);
        // 'own' = pengaju yang dilarang memproses sendiri; Superadmin dikecualikan.
        $own = (int) $detail['header']['created_by'] === (int) Auth::id() && ! PriceSup::superadmin();

        return Inertia::render('Master/PriceSup/Show', $detail + ['mode' => 'approval', 'own' => $own,
            'can' => ['add' => false, 'manage' => false, 'delete' => false, 'approve' => Gate::allows('menu', [PriceSup::APPROVAL, 'Approve']) && ! $own]]);
    }

    public function decide(Request $request, int $id)
    {
        Gate::authorize('menu', [PriceSup::APPROVAL, 'Approve']);
        $in = $request->validate(['action' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:1000'],
            ['action.in' => 'Aksi approval tidak valid.', 'action.required' => 'Aksi approval tidak valid.']);
        $row = PriceSup::decide($id, $in['action'], $in['reason'] ?? null);

        return redirect(url('/approval/price-sup'))->with('success', 'Pengajuan '.$row->no_doc.($in['action'] === 'approve' ? ' disetujui. Harga referensi barang diperbarui.' : ' ditolak.'));
    }
}
