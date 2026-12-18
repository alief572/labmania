<?php

namespace App\Http\Controllers;

use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Stock Category (tabel accessories_category, spec stock_category BR-SC-01..09).
 * Beda dari spec: izin ditentukan per aksi (bukan per id di URL, F-SC-01), nama divalidasi dan unik di antara kategori aktif (F-SC-02),
 * hapus ditolak bila masih dipakai barang aktif (F-SC-05).
 */
class StockCategoryController extends Controller
{
    private const MENU = 'master_data.stock_category';

    private const LABEL = 'Stock Category';

    private function base()
    {
        return DB::table('accessories_category')->whereNull('deleted_date');
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = $this->base()->orderBy('id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'id', 'nm_category', 'description', null], ['id', 'nm_category', 'description'], 'id', ['nm_category', 'description'], null);
        }

        return Inertia::render('Master/StockCategory', [
            'label' => self::LABEL,
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        [$nama, $deskripsi] = $this->input($request);
        DB::transaction(function () use ($nama, $deskripsi) {
            $this->assertUnique($nama, null);
            $data = ['nm_category' => $nama, 'description' => $deskripsi, 'created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('accessories_category')->insertGetId($data);
            write_log(self::LABEL, 'Tambah', 'Tambah kategori stok '.$nama, $data, 'accessories_category', $id, (string) $id);
        });

        return back()->with('success', 'Kategori '.$nama.' ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        [$nama, $deskripsi] = $this->input($request);
        DB::transaction(function () use ($id, $nama, $deskripsi) {
            $old = (array) ($this->base()->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $this->assertUnique($nama, $id);
            $data = ['nm_category' => $nama, 'description' => $deskripsi, 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('accessories_category')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Edit', 'Update kategori stok '.$old['nm_category'], ['old' => $old, 'new' => array_merge($old, $data)], 'accessories_category', $id, (string) $id);
        });

        return back()->with('success', 'Kategori diperbarui.');
    }

    /** Soft delete (deleted_by + deleted_date). Ditolak bila masih dipakai barang aktif karena pembaca lain tidak menyaring deleted_date (F-SC-05). */
    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) ($this->base()->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $used = DB::table('accessories')->where('id_category', $id)->whereNull('deleted_date')->count();
            if ($used > 0) {
                throw ValidationException::withMessages(['id' => 'Kategori '.$old['nm_category'].' masih dipakai '.$used.' barang stok aktif. Pindahkan atau hapus barangnya dulu.']);
            }
            $data = ['deleted_by' => Auth::id(), 'deleted_date' => now()];
            DB::table('accessories_category')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Hapus', 'Hapus kategori stok '.$old['nm_category'], ['old' => $old, 'new' => array_merge($old, $data)], 'accessories_category', $id, (string) $id);
        });

        return back()->with('success', 'Kategori dihapus dari daftar aktif.');
    }

    private function input(Request $request): array
    {
        $v = $request->validate([
            'nm_category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['nm_category.required' => 'Masukkan nama kategori stok.', 'nm_category.max' => 'Nama kategori maksimal 100 karakter.', 'description.max' => 'Deskripsi maksimal 1000 karakter.']);
        $deskripsi = trim((string) ($v['description'] ?? ''));

        return [trim($v['nm_category']), $deskripsi === '' ? null : $deskripsi];
    }

    private function assertUnique(string $nama, ?int $id): void
    {
        $dup = $this->base()->whereRaw('LOWER(nm_category) = ?', [mb_strtolower($nama)])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
        if ($dup) {
            throw ValidationException::withMessages(['nm_category' => 'Kategori "'.$nama.'" sudah ada.']);
        }
    }
}
