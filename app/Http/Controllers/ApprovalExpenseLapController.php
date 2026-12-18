<?php

namespace App\Http\Controllers;

use App\Support\ExpenseLap;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Expense Finance (level 1) dan Approval Expense Management (level 2) (RE expense approval Finance/Direktur), USULAN menunggu BA.
 * Satu controller untuk dua menu: {level} = finance|management memilih kode menu pemilik hak dan tahap yang diputuskan. Izin per menu: lihat dan approve. Level 2 hanya melihat
 * dokumen yang sudah lolos level 1; pengaju tidak memutuskan dokumennya sendiri (kecuali Superadmin). Keputusan diambil di halaman detail.
 */
class ApprovalExpenseLapController extends Controller
{
    private function menu(string $level): string
    {
        return ExpenseLap::LEVELS[$level]['menu'];
    }

    public function index(Request $r, string $level)
    {
        Gate::authorize('menu', [$this->menu($level), 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
            $q = (($f['tab'] ?? 'wait') === 'rec') ? ExpenseLap::historyQuery($level) : ExpenseLap::queueQuery($level);
            ServerDataTable::scope($r, $q);
            ExpenseLap::search($q, $f['q'] ?? null);
            $q->orderByDesc('e.id');
            $approve = Gate::allows('menu', [$this->menu($level), 'Approve']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'e.id');
            $page->through(fn ($row) => ExpenseLap::rowView($row) + ['can_decide' => $approve && ExpenseLap::mayDecide($row, $level)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('ApprovalExpenseLap/Index', ['level' => $level, 'levelLabel' => ExpenseLap::LEVELS[$level]['label'], 'pendingTotal' => ExpenseLap::queueCount($level),
            'canApprove' => Gate::allows('menu', [$this->menu($level), 'Approve'])]);
    }

    public function decide(Request $r, string $level, int $id, string $aksi)
    {
        Gate::authorize('menu', [$this->menu($level), 'Approve']);
        $in = $r->validate(['catatan' => 'nullable|string|max:1000', 'alasan' => 'nullable|string|max:1000']);
        $row = ExpenseLap::decide($id, $level, $aksi, ['catatan' => $aksi === 'tolak' ? ($in['alasan'] ?? $in['catatan'] ?? null) : ($in['catatan'] ?? null)]);

        return redirect('/approval/expense/'.$level)->with('success', 'Expense '.$row->no_doc.($row->setuju ? ' disetujui ('.ExpenseLap::LEVELS[$level]['label'].').' : ' ditolak ('.ExpenseLap::LEVELS[$level]['label'].').'));
    }
}
