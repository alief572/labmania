<?php

namespace App\Http\Controllers;

use App\Support\Coa;
use App\Support\CoaExpense;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master COA Expense (tabel coa_expense, spec coa_expense BR-C-01..16).
 * Beda dari spec: izin per aksi di server (F-C-01), hapus lewat DELETE dan tercatat (F-C-02), jenis unik dan terbatas lima nilai (F-C-04, F-C-05),
 * tiap nomor COA divalidasi ke GL level 5 (F-C-06). Tabel paling banyak lima baris, jadi daftar dikirim utuh tanpa datatable server.
 */
class CoaExpenseController extends Controller
{
    private const MENU = 'master_data.coa_expense';

    private const LABEL = 'Master COA Expense';

    private const COA_DOWN = 'Master COA (database GL) tidak dapat diakses, jadi COA tidak bisa ditampilkan atau divalidasi. Hubungi admin untuk memeriksa koneksi database COA.';

    public function index()
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $rows = DB::table('coa_expense')->orderBy('id')->get(['id', 'jenis_pengeluaran', 'keterangan', 'coa']);
        $numbers = $rows->flatMap(fn ($r) => CoaExpense::split($r->coa))->unique()->values()->all();
        $coaError = null;
        $names = [];
        if ($numbers !== []) {
            try {
                $names = Coa::query()->whereIn('no_perkiraan', $numbers)->pluck('nama', 'no_perkiraan')->all();
            } catch (QueryException $e) {
                report($e);
                $coaError = self::COA_DOWN;
            }
        }

        return Inertia::render('Master/CoaExpense', [
            'rows' => $rows->map(fn ($r) => ['id' => (int) $r->id, 'jenis' => $r->jenis_pengeluaran, 'keterangan' => $r->keterangan,
                'coa' => array_map(fn ($n) => ['no' => $n, 'label' => isset($names[$n]) ? $n.' - '.$names[$n] : $n], CoaExpense::split($r->coa))])->all(),
            'jenis' => CoaExpense::JENIS, 'coaError' => $coaError,
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $data = $this->input($request, null);
        DB::transaction(function () use ($data) {
            $row = $data + ['created_by' => (string) Auth::id(), 'created_on' => now()];
            $id = DB::table('coa_expense')->insertGetId($row);
            write_log(self::LABEL, 'Tambah', 'Tambah COA Expense '.$data['jenis_pengeluaran'], $row, 'coa_expense', $id, $data['jenis_pengeluaran']);
        });

        return back()->with('success', 'COA untuk '.$data['jenis_pengeluaran'].' disimpan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $data = $this->input($request, $id);
        DB::transaction(function () use ($id, $data) {
            $old = (array) (DB::table('coa_expense')->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $new = $data + ['modified_by' => (string) Auth::id(), 'modified_on' => now()];
            DB::table('coa_expense')->where('id', $id)->update($new);
            write_log(self::LABEL, 'Edit', 'Update COA Expense '.$old['jenis_pengeluaran'], ['old' => $old, 'new' => array_merge($old, $new)], 'coa_expense', $id, $data['jenis_pengeluaran']);
        });

        return back()->with('success', 'COA untuk '.$data['jenis_pengeluaran'].' diperbarui.');
    }

    /** Hapus fisik seperti spec (BR-C-11), tapi dengan izin Delete dan tercatat (F-C-02). */
    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) (DB::table('coa_expense')->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            DB::table('coa_expense')->where('id', $id)->delete();
            write_log(self::LABEL, 'Hapus', 'Hapus COA Expense '.$old['jenis_pengeluaran'], ['old' => $old], 'coa_expense', $id, (string) $old['jenis_pengeluaran']);
        });

        return back()->with('success', 'Pengaturan COA dihapus.');
    }

    /** Pencarian COA level 5 (maksimal 20 hasil) untuk form. */
    public function coa(Request $request)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            $rows = Coa::query()->when($q !== '', fn ($w) => $w->where(fn ($z) => $z->where('no_perkiraan', 'like', $q.'%')->orWhere('nama', 'like', '%'.$q.'%')))
                ->orderBy('no_perkiraan')->limit(20)->get(['no_perkiraan', 'nama'])
                ->map(fn ($c) => ['no' => $c->no_perkiraan, 'label' => $c->no_perkiraan.' - '.$c->nama]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => self::COA_DOWN, 'data' => []]);
        }

        return response()->json(['data' => $rows]);
    }

    private function input(Request $request, ?int $id): array
    {
        $v = $request->validate([
            'jenis_pengeluaran' => ['required', Rule::in(CoaExpense::JENIS), Rule::unique('coa_expense', 'jenis_pengeluaran')->ignore($id)],
            'keterangan' => ['required', 'string', 'max:255'],
            'coa' => ['required', 'array', 'min:1', 'max:200'], 'coa.*' => ['required', 'string', 'max:50'],
        ], [
            'jenis_pengeluaran.required' => 'Jenis Pengeluaran tidak boleh kosong.', 'jenis_pengeluaran.in' => 'Jenis Pengeluaran tidak valid.',
            'jenis_pengeluaran.unique' => 'Jenis Pengeluaran ini sudah diatur. Ubah baris yang ada.',
            'keterangan.required' => 'Keterangan tidak boleh kosong.', 'keterangan.max' => 'Keterangan maksimal 255 karakter.',
            'coa.required' => 'Pilih minimal satu COA.', 'coa.min' => 'Pilih minimal satu COA.',
        ]);
        $numbers = array_values(array_unique(array_map('trim', $v['coa'])));
        sort($numbers);
        try {
            $found = Coa::query()->whereIn('no_perkiraan', $numbers)->pluck('no_perkiraan')->all();
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['coa' => self::COA_DOWN]);
        }
        $missing = array_values(array_diff($numbers, $found));
        if ($missing !== []) {
            throw ValidationException::withMessages(['coa' => 'COA tidak ditemukan di master GL level 5: '.implode(', ', $missing).'.']);
        }

        return ['jenis_pengeluaran' => $v['jenis_pengeluaran'], 'keterangan' => trim($v['keterangan']), 'coa' => implode(';', $numbers)];
    }
}
