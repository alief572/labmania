<?php

namespace App\Http\Controllers;

use App\Support\KasbonPr;
use App\Support\PettyCash;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Kasbon Finance (level 1, memilih COA) dan Approval Kasbon Management (level 2) (RE expense kasbon_fin / kasbon_fin_manage), USULAN menunggu BA.
 * Satu controller untuk dua menu: {level} = finance|management memilih kode menu pemilik hak dan tahap yang diputuskan. Izin per menu: lihat dan approve. Level 2 hanya melihat
 * kasbon yang sudah lolos level 1; pengaju tidak memutuskan kasbonnya sendiri (kecuali Superadmin). Keputusan diambil di halaman detail kasbon.
 */
class ApprovalKasbonPrController extends Controller
{
    private function menu(string $level): string
    {
        return KasbonPr::LEVELS[$level]['menu'];
    }

    public function index(Request $r, string $level)
    {
        Gate::authorize('menu', [$this->menu($level), 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:wait,rec']);
            $q = (($f['tab'] ?? 'wait') === 'rec') ? KasbonPr::historyQuery($level) : KasbonPr::queueQuery($level);
            ServerDataTable::scope($r, $q);
            KasbonPr::search($q, $f['q'] ?? null);
            $q->orderByDesc('k.id');
            $approve = Gate::allows('menu', [$this->menu($level), 'Approve']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'k.id');
            $page->through(fn ($row) => KasbonPr::rowView($row) + ['can_decide' => $approve && KasbonPr::mayDecide($row, $level)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('ApprovalKasbonPr/Index', ['level' => $level, 'levelLabel' => KasbonPr::LEVELS[$level]['label'], 'pendingTotal' => KasbonPr::queueCount($level),
            'canApprove' => Gate::allows('menu', [$this->menu($level), 'Approve'])]);
    }

    /** Pilihan COA kasbon untuk Finance (JSON untuk CoaPicker di halaman detail). */
    public function coa(Request $r, string $level)
    {
        abort_unless($level === 'finance', 404);
        Gate::authorize('menu', [$this->menu($level), 'Approve']);
        $q = trim((string) ($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => KasbonPr::coaOptions($q)]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => PettyCash::COA_DOWN, 'data' => []]);
        }
    }

    public function decide(Request $r, string $level, int $id, string $aksi)
    {
        Gate::authorize('menu', [$this->menu($level), 'Approve']);
        $in = $r->validate(['catatan' => 'nullable|string|max:1000', 'alasan' => 'nullable|string|max:1000', 'coa' => 'nullable|string|max:45']);
        $row = KasbonPr::decide($id, $level, $aksi, ['catatan' => $aksi === 'tolak' ? ($in['alasan'] ?? $in['catatan'] ?? null) : ($in['catatan'] ?? null), 'coa' => $in['coa'] ?? null]);

        return redirect('/approval/kasbon-pr/'.$level)->with('success', 'Kasbon '.$row->no_doc.($row->setuju ? ' disetujui ('.KasbonPr::LEVELS[$level]['label'].').' : ' ditolak ('.KasbonPr::LEVELS[$level]['label'].').'));
    }
}
