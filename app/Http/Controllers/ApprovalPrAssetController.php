<?php

namespace App\Http\Controllers;

use App\Support\PrAsset;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval PR Asset Management (RE pr_asset approval_management, satu tingkat), USULAN menunggu BA. Tab Menunggu approval (daftar kecil dengan baris keputusan Approve/Reject
 * per PR seperti Sendigs) dan Riwayat keputusan (server-side). Izin: lihat dan approve. Pembuat tidak memproses PR sendiri (kecuali Superadmin); Reject wajib beralasan
 * dan melepas rencana asset supaya dapat dibuatkan PR baru.
 */
class ApprovalPrAssetController extends Controller
{
    private const MENU = 'approval_pr_asset_management';

    private const WAIT_LIMIT = 200;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
        if ($r->route('datatable')) {
            $canApprove = Gate::allows('menu', [self::MENU, 'Approve']);
            $q = PrAsset::listQuery();
            if (($f['tab'] ?? 'wait') === 'wait') {
                $q->whereNull('h.tolak_by')->whereNull('h.app_by');
                PrAsset::search($q, $f['q'] ?? null);
                $rows = $q->orderBy('h.id')->limit(self::WAIT_LIMIT)->get()->map(fn ($row) => PrAsset::rowView($row) + ['can_decide' => $canApprove && PrAsset::mayDecide($row)])->all();

                return response()->json(['data' => $rows]);
            }
            $q->where(fn ($z) => $z->whereNotNull('h.tolak_by')->orWhereNotNull('h.app_by'));
            ServerDataTable::scope($r, $q);
            PrAsset::search($q, $f['q'] ?? null);
            $q->orderByDesc('h.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'h.id');
            $page->through(fn ($row) => PrAsset::rowView($row) + ['can_decide' => false, 'keputusan_by' => $row->app_by ?: $row->tolak_by, 'keputusan_date' => $row->app_date ?: $row->tolak_date]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('PrAsset/Antrean', ['canApprove' => Gate::allows('menu', [self::MENU, 'Approve']), 'filters' => $f]);
    }

    public function decide(Request $r, int $id, string $aksi)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $in = $r->validate(['alasan' => 'nullable|string|max:1000']);
        $row = PrAsset::decide($id, $aksi, $in['alasan'] ?? null);

        return redirect('/pr-asset/approval')->with('success', $aksi === 'setuju' ? 'PR Asset '.$row->no_pr.' disetujui.' : 'PR Asset '.$row->no_pr.' ditolak dan rencana asset dilepas.');
    }
}
