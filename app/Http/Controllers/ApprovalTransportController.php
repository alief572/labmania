<?php

namespace App\Http\Controllers;

use App\Support\ServerDataTable;
use App\Support\TransportPengajuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Transportasi (Finance, satu tingkat) (RE expense transport_req_fin), USULAN menunggu BA. Izin menu approval_transport: lihat dan approve.
 * Pengaju tidak memutuskan pengajuannya sendiri (kecuali Superadmin). Keputusan diambil di halaman detail pengajuan.
 */
class ApprovalTransportController extends Controller
{
    private const MENU = TransportPengajuan::APPROVAL_MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
            $q = (($f['tab'] ?? 'wait') === 'rec') ? TransportPengajuan::historyQuery() : TransportPengajuan::queueQuery();
            ServerDataTable::scope($r, $q);
            TransportPengajuan::search($q, $f['q'] ?? null);
            $q->orderByDesc('p.id');
            $approve = Gate::allows('menu', [self::MENU, 'Approve']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 7, null), 'p.id');
            $page->through(fn ($row) => TransportPengajuan::rowView($row) + ['can_decide' => $approve && TransportPengajuan::mayDecide($row)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('ApprovalTransport/Index', ['pendingTotal' => TransportPengajuan::queueCount(), 'canApprove' => Gate::allows('menu', [self::MENU, 'Approve'])]);
    }

    public function decide(Request $r, int $id, string $aksi)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $in = $r->validate(['catatan' => 'nullable|string|max:1000', 'alasan' => 'nullable|string|max:1000']);
        $row = TransportPengajuan::decide($id, $aksi, ['catatan' => $aksi === 'tolak' ? ($in['alasan'] ?? $in['catatan'] ?? null) : ($in['catatan'] ?? null)]);

        return redirect('/approval/transport')->with('success', 'Pengajuan '.$row->no_doc.($row->setuju ? ' disetujui.' : ' ditolak.'));
    }
}
