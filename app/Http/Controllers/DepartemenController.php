<?php

namespace App\Http\Controllers;

use App\Support\CodeGenerator;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master Departemen (PRD-FR-17), diperluas mengikuti modul departements Sendigs: kode otomatis, nama, divisi, deskripsi. Company Sendigs tidak dibawa.
 * Perilaku tetap seperti master Labmania lain: nama unik, ubah nyata, Nonaktifkan (bukan hapus), validasi server, log audit.
 */
class DepartemenController extends Controller
{
    private const MENU = 'master_data.departemen';

    private const TABLE = 'ms_departemen';

    private const LABEL = 'Departemen';

    private function prefix(): string
    {
        return (string) config('labmania.atribut.departemen.prefix', 'DP');
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:all,on,off']);
        if ($request->route('datatable')) {
            $base = DB::table(self::TABLE)->orderBy('id');
            $query = (clone $base)
                ->when(($filters['status'] ?? 'all') === 'on', fn ($q) => $q->where('aktif', 1))
                ->when(($filters['status'] ?? 'all') === 'off', fn ($q) => $q->where('aktif', 0));

            return ServerDataTable::response($request, $base, $query, [null, 'kode', 'nama', 'divisi', null, 'aktif', null], ['id', 'kode', 'nama', 'divisi', 'deskripsi', 'aktif'], 'id', ['kode', 'nama', 'divisi', 'deskripsi'], null);
        }

        return Inertia::render('Master/Departemen', [
            'filters' => ['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? 'all'],
            'divisi' => DB::table(self::TABLE)->whereNotNull('divisi')->distinct()->orderBy('divisi')->pluck('divisi')->all(),
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage'])],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $in = $this->input($request);
        try {
            $kode = DB::transaction(function () use ($in) {
                $this->assertUnique($in['nama'], null);
                $kode = CodeGenerator::next(self::TABLE, $this->prefix());
                $data = ['kode' => $kode, 'aktif' => 1, 'created_by' => Auth::id(), 'created_date' => now()] + $in;
                $id = DB::table(self::TABLE)->insertGetId($data);
                write_log(self::LABEL, 'Tambah', 'Tambah '.self::LABEL.' '.$kode, $data, self::TABLE, $id, $kode);

                return $kode;
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['nama' => 'Nama atau kode bentrok dengan simpanan lain. Ulangi.']);
        }

        return back()->with('success', self::LABEL.' '.$kode.' ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $in = $this->input($request);
        try {
            DB::transaction(function () use ($id, $in) {
                $old = (array) (DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first() ?? abort(404));
                $this->assertUnique($in['nama'], $id);
                $data = $in + ['updated_by' => Auth::id(), 'updated_date' => now()];
                DB::table(self::TABLE)->where('id', $id)->update($data);
                write_log(self::LABEL, 'Edit', 'Update '.self::LABEL.' '.$old['kode'], ['old' => $old, 'new' => array_merge($old, $data)], self::TABLE, $id, $old['kode']);
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['nama' => 'Nama sudah dipakai.']);
        }

        return back()->with('success', self::LABEL.' diperbarui.');
    }

    public function toggle(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        DB::transaction(function () use ($id) {
            $old = (array) (DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $aktif = $old['aktif'] ? 0 : 1;
            DB::table(self::TABLE)->where('id', $id)->update(['aktif' => $aktif, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            $action = $aktif ? 'Aktifkan' : 'Nonaktifkan';
            write_log(self::LABEL, $action, $action.' '.self::LABEL.' '.$old['kode'], ['old' => $old, 'new' => array_merge($old, ['aktif' => $aktif])], self::TABLE, $id, $old['kode']);
        });

        return back()->with('success', 'Status diperbarui.');
    }

    /** @return array{nama:string,divisi:?string,deskripsi:?string} */
    private function input(Request $request): array
    {
        $v = $request->validate(['nama' => 'required|string|max:100', 'divisi' => 'nullable|string|max:100', 'deskripsi' => 'nullable|string|max:1000'], [
            'nama.required' => 'Nama Departemen wajib diisi.', 'divisi.max' => 'Divisi maksimal 100 karakter.', 'deskripsi.max' => 'Deskripsi maksimal 1000 karakter.',
        ]);
        $clean = fn (?string $s) => ($s = trim((string) $s)) === '' ? null : $s;

        return ['nama' => trim($v['nama']), 'divisi' => $clean($v['divisi'] ?? null), 'deskripsi' => $clean($v['deskripsi'] ?? null)];
    }

    private function assertUnique(string $nama, ?int $id): void
    {
        $dup = DB::table(self::TABLE)->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
        if ($dup) {
            throw ValidationException::withMessages(['nama' => self::LABEL.' "'.$nama.'" sudah ada.']);
        }
    }
}
