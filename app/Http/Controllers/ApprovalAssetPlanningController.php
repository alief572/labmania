<?php

namespace App\Http\Controllers;

use App\Support\AssetPlanning;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Asset Planning level 1 (Finance) dan level 2 (Management) (RE asset_planning Sendigs), USULAN menunggu BA. Satu controller untuk dua menu:
 * {level} = finance|management memilih kode menu pemilik hak dan tahap yang diputuskan. Izin per menu: lihat dan approve. Level 2 hanya melihat rencana yang sudah
 * lolos level 1; pembuat tidak memutuskan rencananya sendiri (kecuali Superadmin).
 */
class ApprovalAssetPlanningController extends Controller
{
    private function menu(string $level): string
    {
        return AssetPlanning::LEVELS[$level]['menu'];
    }

    public function index(Request $request, string $level)
    {
        Gate::authorize('menu', [$this->menu($level), 'View']);
        if ($request->route('datatable')) {
            $tab = $request->query('tab') === 'rec' ? 'rec' : 'wait';
            $canApprove = Gate::allows('menu', [$this->menu($level), 'Approve']);
            $base = ($tab === 'wait' ? AssetPlanning::queueQuery($level) : AssetPlanning::historyQuery($level))->orderByDesc('a.id');
            $fields = ['id', 'code', 'nama_asset', 'dept_name', 'periode', 'nm_coa', 'coa', 'budget', 'qty', 'keterangan', 'phase', 'phase_label', 'by', 'at', 'tolak_alasan', 'can_decide'];

            return ServerDataTable::response($request, $base, clone $base, [null, 'code_plan', 'dept_name', 'nama_asset', 'tahun', 'budget', 'created_date', 'phase', null], $fields, 'id',
                ['code_plan', 'nama_asset', 'dept_name', 'keterangan', 'nm_coa', 'by_name'],
                fn ($r) => AssetPlanning::rowView($r) + ['can_decide' => $canApprove && AssetPlanning::mayDecide($r, $level)]);
        }

        return Inertia::render('ApprovalAssetPlanning/Index', [
            'level' => $level, 'levelLabel' => AssetPlanning::LEVELS[$level]['label'], 'pendingTotal' => AssetPlanning::queueCount($level),
            'canApprove' => Gate::allows('menu', [$this->menu($level), 'Approve']),
        ]);
    }

    /** Modal Lihat: data rencana dan riwayat keputusan, plus boleh tidaknya memutuskan di level ini. */
    public function show(string $level, int $id)
    {
        Gate::authorize('menu', [$this->menu($level), 'View']);
        $row = AssetPlanning::find($id) ?? abort(404);

        return response()->json($row + ['can_decide' => Gate::allows('menu', [$this->menu($level), 'Approve']) && AssetPlanning::mayDecide($row, $level)]);
    }

    public function decide(Request $request, string $level, int $id, string $aksi)
    {
        Gate::authorize('menu', [$this->menu($level), 'Approve']);
        $in = $request->validate(['alasan' => 'nullable|string|max:1000']);
        $r = AssetPlanning::decide($id, $level, $aksi === 'setuju', $in['alasan'] ?? null);

        return redirect('/approval/asset-planning/'.$level)->with('success', 'Rencana '.$r->code_plan.($r->setuju ? ' disetujui ('.AssetPlanning::LEVELS[$level]['label'].').' : ' ditolak ('.AssetPlanning::LEVELS[$level]['label'].').'));
    }
}
