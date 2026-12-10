<?php

namespace App\Http\Controllers;

use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master Gudang (tabel warehouse), USULAN menunggu BA: tidak ada spec RE di Sendigs, jadi hanya kode, nama, jenis, dan status.
 * Budget Stock membaca gudang berjenis stok yang aktif. Nama unik di antara gudang yang belum dihapus; hapus ditolak bila gudang sudah punya budget.
 */
class WarehouseController extends Controller
{
    private const MENU = 'master_data.warehouse';

    private const LABEL = 'Master Gudang';

    private function base()
    {
        return DB::table('warehouse')->whereNull('deleted_date');
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = $this->base()->orderBy('id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'kd_gudang', 'nm_gudang', 'jenis', 'status', null], ['id', 'kd_gudang', 'nm_gudang', 'jenis', 'status'], 'id', ['kd_gudang', 'nm_gudang', 'jenis'], null);
        }

        return Inertia::render('Master/Warehouse', ['label' => self::LABEL,
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])]]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $v = $this->input($request);
        DB::transaction(function () use ($v) {
            $this->assertUnique($v, null);
            $data = $v + ['created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('warehouse')->insertGetId($data);
            write_log(self::LABEL, 'Tambah', 'Tambah gudang '.$v['nm_gudang'], $data, 'warehouse', $id, (string) $id);
        });

        return back()->with('success', 'Gudang '.$v['nm_gudang'].' ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $v = $this->input($request);
        DB::transaction(function () use ($id, $v) {
            $old = (array) ($this->base()->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $this->assertUnique($v, $id);
            $data = $v + ['updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('warehouse')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Edit', 'Update gudang '.$old['nm_gudang'], ['old' => $old, 'new' => array_merge($old, $data)], 'warehouse', $id, (string) $id);
        });

        return back()->with('success', 'Gudang diperbarui.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) ($this->base()->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            if (DB::table('budget_rutin_header')->where('id_warehouse', $id)->exists()) {
                throw ValidationException::withMessages(['id' => 'Gudang '.$old['nm_gudang'].' sudah punya Budget Stock. Nonaktifkan saja bila tidak dipakai lagi.']);
            }
            $data = ['deleted_by' => Auth::id(), 'deleted_date' => now()];
            DB::table('warehouse')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Hapus', 'Hapus gudang '.$old['nm_gudang'], ['old' => $old, 'new' => array_merge($old, $data)], 'warehouse', $id, (string) $id);
        });

        return back()->with('success', 'Gudang dihapus dari daftar aktif.');
    }

    private function input(Request $request): array
    {
        $v = $request->validate([
            'kd_gudang' => ['nullable', 'string', 'max:10'],
            'nm_gudang' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::in(['stok', 'lainnya'])],
            'status' => ['required', Rule::in(['Y', 'N'])],
        ], ['nm_gudang.required' => 'Masukkan nama gudang.', 'nm_gudang.max' => 'Nama gudang maksimal 100 karakter.', 'kd_gudang.max' => 'Kode gudang maksimal 10 karakter.', 'jenis.in' => 'Jenis gudang tidak dikenal.']);
        $kode = trim((string) ($v['kd_gudang'] ?? ''));

        return ['kd_gudang' => $kode === '' ? null : $kode, 'nm_gudang' => trim($v['nm_gudang']), 'jenis' => $v['jenis'], 'status' => $v['status']];
    }

    private function assertUnique(array $v, ?int $id): void
    {
        $dup = $this->base()->whereRaw('LOWER(nm_gudang) = ?', [mb_strtolower($v['nm_gudang'])])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
        if ($dup) {
            throw ValidationException::withMessages(['nm_gudang' => 'Gudang "'.$v['nm_gudang'].'" sudah ada.']);
        }
        if ($v['kd_gudang'] !== null && $this->base()->whereRaw('LOWER(kd_gudang) = ?', [mb_strtolower($v['kd_gudang'])])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['kd_gudang' => 'Kode gudang "'.$v['kd_gudang'].'" sudah dipakai.']);
        }
    }
}
