<?php

namespace App\Http\Controllers;

use App\Support\AssetPlanning;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use App\Support\PettyCash;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Asset Planning, Rencana Pembelian Asset (RE asset_planning Sendigs), USULAN menunggu BA. Satu rencana = satu item asset (departemen, periode bulan/tahun, COA jenis Asset,
 * budget total, qty). Izin: lihat (daftar, modal), tambah (rencana baru), ubah (edit, revisi setelah ditolak), hapus. Keputusan ada di Approval Asset Planning Finance/Management.
 */
class AssetPlanningController extends Controller
{
    private const MENU = 'asset_planning';

    private const FIELDS = ['nama_asset', 'id_dept', 'tahun', 'bulan', 'coa', 'budget', 'qty', 'keterangan'];

    /** Isian form: hanya kolom yang dikenal dan hanya nilai skalar; selebihnya ditolak sebelum masuk aturan bisnis. */
    private function input(Request $request): array
    {
        $in = $request->only(self::FIELDS);
        foreach ($in as $key => $value) {
            if ($value !== null && ! is_scalar($value)) {
                throw ValidationException::withMessages([$key => 'Isian tidak valid.']);
            }
        }

        return $in;
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = AssetPlanning::listQuery()->orderByDesc('a.id');
            $edit = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $fields = ['id', 'code', 'no_pr', 'nama_asset', 'dept_name', 'periode', 'nm_coa', 'coa', 'budget', 'qty', 'phase', 'phase_label', 'by', 'at', 'can_edit', 'can_delete'];

            return ServerDataTable::response($request, $base, clone $base, [null, 'code_plan', 'dept_name', 'nama_asset', 'tahun', 'budget', 'qty', 'phase', null], $fields, 'id',
                ['code_plan', 'nama_asset', 'dept_name', 'keterangan', 'nm_coa', 'by_name'],
                function ($r) use ($edit, $delete) {
                    $v = AssetPlanning::rowView($r);
                    $own = AssetPlanning::mine($r) && AssetPlanning::editable($r->phase);

                    return $v + ['can_edit' => $edit && $own, 'can_delete' => $delete && $own];
                });
        }

        return Inertia::render('AssetPlanning/Index', [
            'departments' => collect(AssetPlanning::departments())->map(fn ($n, $id) => ['id' => (int) $id, 'name' => $n])->values()->all(),
            'bulan' => AssetPlanning::BULAN, 'tahun' => (int) now()->format('Y'), 'minTahun' => AssetPlanning::MIN_TAHUN,
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add'])],
        ]);
    }

    /** Modal Lihat / bahan form Edit: satu rencana beserta riwayat keputusan. */
    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $row = AssetPlanning::find($id) ?? abort(404);

        return response()->json($row + ['can_edit' => Gate::allows('menu', [self::MENU, 'Manage']) && AssetPlanning::mine($row) && AssetPlanning::editable($row['phase'])]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $r = AssetPlanning::create($this->input($request));

        return redirect('/asset-planning')->with('success', 'Rencana '.$r->code_plan.' diajukan dan menunggu approval Finance.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $r = AssetPlanning::update($id, $this->input($request));

        return redirect('/asset-planning')->with('success', $r->resubmit ? 'Rencana '.$r->code_plan.' direvisi dan diajukan ulang ke approval Finance.' : 'Rencana '.$r->code_plan.' diperbarui.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $r = AssetPlanning::delete($id);

        return redirect('/asset-planning')->with('success', 'Rencana '.$r->code_plan.' dihapus.');
    }

    /** Pilihan COA jenis Asset untuk form. */
    public function coa(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => AssetPlanning::coaOptions($q)]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => PettyCash::COA_DOWN, 'data' => []]);
        }
    }
}
