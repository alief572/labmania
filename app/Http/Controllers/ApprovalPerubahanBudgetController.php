<?php

namespace App\Http\Controllers;

use App\Support\BudgetPeriodik;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Approval Perubahan Budget (RE approval_perubahan_budget, BR-APB-01..08), USULAN menunggu BA: antrean BG pending dan riwayat keputusan per baris;
 * keputusan Approve/Reject per baris diterapkan atomik ke master. Izin: lihat dan approve. Pengaju tidak memutuskan BG sendiri (kecuali Superadmin).
 */
class ApprovalPerubahanBudgetController extends Controller
{
    private const MENU = 'approval_perubahan_budget';

    private function pendingTotal(): int
    {
        return count(BudgetPeriodik::bgs(null, 'pending'));
    }

    /** Ringkasan teks perubahan satu BG untuk kolom antrean. */
    private function lineSummary(array $bg): array
    {
        return array_map(fn ($l) => ['kind' => $l['kind'], 'kind_label' => BudgetPeriodik::KINDS[$l['kind']][1], 'nama' => $l['after']['nama']], $bg['lines']);
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $tab = $request->query('tab') === 'rec' ? 'rec' : 'wait';
            $canApprove = Gate::allows('menu', [self::MENU, 'Approve']);
            if ($tab === 'wait') {
                $rows = array_values(BudgetPeriodik::bgs(null, 'pending'));
                $sorts = [1 => fn ($b) => mb_strtolower($b['dept_name']), 2 => fn ($b) => $b['no'], 4 => fn ($b) => (string) $b['at']];

                return ServerDataTable::fromArray($request, $rows, 6, fn ($b) => $b['dept_name'].' '.$b['no'].' '.$b['by'].' '.implode(' ', array_column($b['lines'], 'kind')).' '.implode(' ', array_map(fn ($l) => $l['after']['nama'], $b['lines'])),
                    $sorts, fn ($b, $no) => ['no' => $no, 'bg' => $b['no'], 'dept_name' => $b['dept_name'], 'perubahan' => $this->lineSummary($b), 'by' => $b['by'], 'at' => $b['at'], 'can_approve' => $canApprove], 2, 'desc');
            }
            // Riwayat: satu baris per baris BG yang sudah diputuskan.
            $rows = [];
            foreach (BudgetPeriodik::bgs(null, 'done') as $bg) {
                foreach (BudgetPeriodikController::bgView($bg)['lines'] as $l) {
                    $rows[] = ['bg' => $bg['no'], 'dept_name' => $bg['dept_name'], 'line' => $l, 'decided' => $l['decided_date']];
                }
            }
            $sorts = [1 => fn ($r) => (string) $r['decided'], 2 => fn ($r) => $r['bg'], 3 => fn ($r) => mb_strtolower($r['dept_name']), 4 => fn ($r) => mb_strtolower($r['line']['nama']), 6 => fn ($r) => (string) $r['line']['decision']];

            return ServerDataTable::fromArray($request, $rows, 8, fn ($r) => $r['bg'].' '.$r['dept_name'].' '.$r['line']['nama'].' '.$r['line']['note'].' '.($r['line']['decision'] === 'A' ? 'approved' : 'rejected').' '.$r['line']['kind_label'],
                $sorts, fn ($r, $no) => ['no' => $no, 'bg' => $r['bg'], 'dept_name' => $r['dept_name'], 'line' => $r['line']], 1, 'desc');
        }

        return Inertia::render('ApprovalPerubahanBudget/Index', ['pendingTotal' => $this->pendingTotal(), 'canApprove' => Gate::allows('menu', [self::MENU, 'Approve'])]);
    }

    /** Modal Lihat: sebelum dan sesudah satu BG. */
    public function show(string $no)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $bg = BudgetPeriodik::bgs(null, null, $no)[$no] ?? abort(404);

        return response()->json(BudgetPeriodikController::bgView($bg) + ['can_approve' => $bg['status'] === 'pending' && Gate::allows('menu', [self::MENU, 'Approve']) && $this->mayDecide($bg)]);
    }

    private function mayDecide(array $bg): bool
    {
        return $bg['created_by'] !== (int) auth()->id() || BudgetPeriodik::superadmin();
    }

    /** Layar keputusan per baris (BR-APB-03). */
    public function proses(string $no)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $bg = BudgetPeriodik::bgs(null, null, $no)[$no] ?? null;
        if (! $bg) {
            return redirect('/approval/perubahan-budget')->with('error', 'Perubahan budget tidak ditemukan.');
        }
        if ($bg['status'] !== 'pending') {
            return redirect('/approval/perubahan-budget')->with('error', 'Perubahan ini sudah diputuskan dan tidak bisa diubah.');
        }

        return Inertia::render('ApprovalPerubahanBudget/Keputusan', ['bg' => BudgetPeriodikController::bgView($bg), 'own' => ! $this->mayDecide($bg)]);
    }

    public function decide(Request $request, string $no)
    {
        Gate::authorize('menu', [self::MENU, 'Approve']);
        $in = $request->validate(['decision' => 'required|array|max:'.BudgetPeriodik::MAX_ROWS, 'decision.*' => 'nullable|string|max:5', 'note' => 'nullable|array', 'note.*' => 'nullable|string|max:1000'],
            ['decision.required' => 'Keputusan belum lengkap untuk semua perubahan.']);
        $decisions = [];
        foreach ($in['decision'] as $id => $d) {
            $decisions[(int) $id] = ['d' => $d, 'note' => $in['note'][$id] ?? ''];
        }
        $r = BudgetPeriodik::decide($no, $decisions);

        return redirect('/approval/perubahan-budget')->with('success', 'Perubahan '.$r->no_bg.' diputuskan: '.$r->approved.' disetujui, '.$r->rejected.' ditolak.');
    }
}
