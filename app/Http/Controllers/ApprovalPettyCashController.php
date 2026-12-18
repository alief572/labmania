<?php

namespace App\Http\Controllers;

use App\Support\PelaporanPettyCash;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Pelaporan Petty Cash (RE expense_petty_cash approval Sendigs), USULAN menunggu BA: antrean dan riwayat, halaman review, Approve dan Reject.
 * Izin menu approval_petty_cash: lihat dan approve. Approver yang ditunjuk master dipaksa server; pembuat tidak memutuskan pelaporannya sendiri (kecuali Superadmin).
 */
class ApprovalPettyCashController extends Controller
{
    private const MENU = PelaporanPettyCash::APPROVAL_MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
            $q = (($f['tab'] ?? 'wait') === 'rec') ? PelaporanPettyCash::historyQuery() : PelaporanPettyCash::queueQuery();
            ServerDataTable::scope($r, $q);
            PelaporanPettyCash::search($q, $f['q'] ?? null);
            $q->orderByDesc('r.id');
            $approve = Gate::allows('menu', [self::MENU, 'Approve']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'r.id');
            $page->through(fn ($row) => PelaporanPettyCash::rowView($row) + ['can_decide' => $approve && PelaporanPettyCash::mayDecide($row)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('ApprovalPettyCash/Index', ['pendingTotal' => PelaporanPettyCash::queueCount(), 'canApprove' => Gate::allows('menu', [self::MENU, 'Approve'])]);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $p = PelaporanPettyCash::find($id);

        return Inertia::render('ApprovalPettyCash/Show', ['pelaporan' => $p, 'canDecide' => Gate::allows('menu', [self::MENU, 'Approve']) && PelaporanPettyCash::mayDecide($p)]);
    }

    public function approve(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $row = PelaporanPettyCash::approve($id);

        return redirect('/approval/petty-cash')->with('success', 'Pelaporan '.$row->no_pelaporan.' disetujui. Refill '.$row->refill.' menunggu Request Payment.');
    }

    public function reject(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $row = PelaporanPettyCash::reject($id, $r->input('alasan'));

        return redirect('/approval/petty-cash')->with('success', 'Pelaporan '.$row->no_pelaporan.' ditolak. Pencatatan kembali berstatus Draft.');
    }
}
