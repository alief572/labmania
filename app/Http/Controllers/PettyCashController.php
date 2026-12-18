<?php

namespace App\Http\Controllers;

use App\Support\Coa;
use App\Support\PettyCash;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master Petty Cash (RE petty_cash_master, BR-PCM-01..16), USULAN menunggu BA. Beda dari Sendigs: semua endpoint memeriksa izin menu
 * (Sendigs: get_data dan save tanpa izin, F-PCM-02), hapus lewat DELETE dan lunak.
 */
class PettyCashController extends Controller
{
    private const MENU = 'master_data.petty_cash';

    private function can(): array
    {
        return ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])];
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = PettyCash::base()->orderBy('id');
            // Label COA diambil sekali untuk seluruh master (tabel kecil); bila GL tak terjangkau, kode saja yang tampil.
            try {
                $names = PettyCash::coaNames((clone $base)->pluck('coa_petty_cash')->all());
            } catch (ValidationException) {
                $names = [];
            }

            return ServerDataTable::response($request, $base, clone $base, [null, 'nama', 'keterangan', 'coa_petty_cash', null], ['id', 'nama', 'keterangan', 'coa_petty_cash', 'coa_label', 'total_budget'], 'id',
                ['nama', 'keterangan', 'coa_petty_cash'], function ($row) use ($names) {
                    $row->coa_label = isset($names[$row->coa_petty_cash]) ? $row->coa_petty_cash.' - '.$names[$row->coa_petty_cash] : ($row->coa_petty_cash ?: '-');

                    return $row;
                });
        }

        return Inertia::render('Master/PettyCash', ['label' => 'Master Petty Cash', 'can' => $this->can()]);
    }

    /** Header + detail satu master untuk modal lihat dan ubah. */
    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);

        return response()->json(PettyCash::find($id));
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = PettyCash::save(null, $request->only(['nama', 'keterangan', 'coa_petty_cash', 'detail']));

        return back()->with('success', 'Master petty cash '.$row->nama.' disimpan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = PettyCash::save($id, $request->only(['nama', 'keterangan', 'coa_petty_cash', 'detail']));

        return back()->with('success', 'Master petty cash '.$row->nama.' diperbarui.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $old = PettyCash::delete($id);

        return back()->with('success', 'Master petty cash '.$old->nama.' dihapus dari daftar.');
    }

    /** Daftar COA level 5 untuk pilihan COA di form: semua akun level 5, disaring bila ada kata kunci (nomor atau nama; beberapa kata = semuanya harus cocok). */
    public function coa(Request $request)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            $rows = Coa::search($q);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => PettyCash::COA_DOWN, 'data' => []]);
        }

        return response()->json(['data' => $rows]);
    }
}
