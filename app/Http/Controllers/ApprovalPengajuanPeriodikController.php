<?php

namespace App\Http\Controllers;

use App\Support\PengajuanPeriodik;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Pengajuan Periodik (RE pengajuan_rutin app_list / proses / save_decision Sendigs), USULAN menunggu BA: antrean batch menunggu, record keputusan per item, dan form keputusan per item.
 * Izin menu approval_pengajuan_periodik: lihat dan approve. Satu tingkat; pembuat tidak memutuskan batchnya sendiri (kecuali Superadmin).
 */
class ApprovalPengajuanPeriodikController extends Controller
{
    private const MENU = PengajuanPeriodik::APPROVAL_MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
            if (($f['tab'] ?? 'wait') === 'rec') {
                $q = PengajuanPeriodik::itemList('rec', null, false);
                ServerDataTable::scope($r, $q);
                PengajuanPeriodik::search($q, $f['q'] ?? null, 'item');
                $q->orderByDesc('i.item_approved_date')->orderByDesc('i.id');
                $page = ServerDataTable::page($r, $q, array_fill(0, 7, null), 'i.id');
                $page->through(fn ($row) => PengajuanPeriodik::itemRow($row));

                return ServerDataTable::result($r, $page);
            }
            $q = PengajuanPeriodik::batchList('wait', null, false);
            ServerDataTable::scope($r, $q);
            PengajuanPeriodik::search($q, $f['q'] ?? null, 'batch');
            $q->orderByDesc('p.id');
            $approve = Gate::allows('menu', [self::MENU, 'Approve']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'p.id');
            $items = PengajuanPeriodik::itemsOfBatches($page->pluck('id')->map(fn ($i) => (int) $i)->all());
            $page->through(fn ($row) => PengajuanPeriodik::batchRow($row) + ['items' => $items[(int) $row->id] ?? [], 'can_decide' => $approve && PengajuanPeriodik::mayDecide($row)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('ApprovalPengajuanPeriodik/Index', ['waitTotal' => PengajuanPeriodik::waitCount(false), 'recTotal' => PengajuanPeriodik::recCount(false), 'canApprove' => Gate::allows('menu', [self::MENU, 'Approve'])]);
    }

    public function proses(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $b = PengajuanPeriodik::find($id);
        $waiting = collect($b['items'])->contains(fn ($i) => $i['status'] === 'W');
        abort_unless($b['phase'] === 'aktif' && $waiting, 422, 'Batch ini tidak memiliki item yang menunggu approval.');

        return Inertia::render('ApprovalPengajuanPeriodik/Proses', ['batch' => $b, 'canDecide' => Gate::allows('menu', [self::MENU, 'Approve']) && PengajuanPeriodik::mayDecide($b),
            'canApprove' => Gate::allows('menu', [self::MENU, 'Approve'])]);
    }

    public function decide(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $in = $r->validate(['decisions' => 'required|array', 'umum' => 'nullable|string|max:1000'], ['decisions.required' => 'Putuskan setiap item terlebih dahulu.']);
        $row = PengajuanPeriodik::decide($id, $in['decisions'], $in['umum'] ?? null);

        return redirect('/approval/pengajuan-periodik')->with('success', 'Batch '.$row->no_doc.': '.$row->approved.' item disetujui, '.$row->rejected.' ditolak.');
    }
}
