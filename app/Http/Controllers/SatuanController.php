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
 * Master Unit dan Master Unit Packing: satu tabel ms_satuan, dibedakan kolom category (spec unit, BR-U-01..19).
 * Baris kategori lain (rate_fixed, rate_variable) milik Master Rate: tidak tampil dan tidak bisa disentuh dari sini.
 */
class SatuanController extends Controller
{
    private function cfg(string $jenis): array
    {
        return config("labmania.satuan.$jenis") ?? abort(404);
    }

    private function base(array $cfg)
    {
        return DB::table('ms_satuan')->where('category', $cfg['category'])->where('deleted', 'N');
    }

    public function index(Request $request, string $jenis)
    {
        $cfg = $this->cfg($jenis);
        Gate::authorize('menu', [$cfg['menu'], 'View']);
        if ($request->route('datatable')) {
            $base = $this->base($cfg)->orderBy('id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'code', 'nama', null], ['id', 'code', 'nama'], 'id', ['code', 'nama'], null);
        }

        return Inertia::render('Master/Satuan', [
            'jenis' => $jenis, 'label' => $cfg['label'], 'noun' => $cfg['noun'],
            'can' => ['add' => Gate::allows('menu', [$cfg['menu'], 'Add']), 'manage' => Gate::allows('menu', [$cfg['menu'], 'Manage']), 'delete' => Gate::allows('menu', [$cfg['menu'], 'Delete'])],
        ]);
    }

    public function store(Request $request, string $jenis)
    {
        $cfg = $this->cfg($jenis);
        Gate::authorize('menu', [$cfg['menu'], 'Add']);
        [$code, $nama] = $this->input($request, $cfg);
        DB::transaction(function () use ($cfg, $code, $nama) {
            $this->assertUnique($cfg, $code, null);
            $data = ['category' => $cfg['category'], 'code' => $code, 'nama' => $nama, 'deleted' => 'N', 'created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('ms_satuan')->insertGetId($data);
            write_log($cfg['label'], 'Tambah', 'Tambah '.$cfg['noun'].' '.strtoupper($code), $data, 'ms_satuan', $id, $code);
        });

        return back()->with('success', ucfirst($cfg['noun']).' '.strtoupper($code).' ditambahkan.');
    }

    public function update(Request $request, string $jenis, int $id)
    {
        $cfg = $this->cfg($jenis);
        Gate::authorize('menu', [$cfg['menu'], 'Manage']);
        [$code, $nama] = $this->input($request, $cfg);
        DB::transaction(function () use ($cfg, $id, $code, $nama) {
            $old = (array) ($this->base($cfg)->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $this->assertUnique($cfg, $code, $id);
            $data = ['code' => $code, 'nama' => $nama, 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('ms_satuan')->where('id', $id)->update($data);
            write_log($cfg['label'], 'Edit', 'Update '.$cfg['noun'].' '.strtoupper($old['code']), ['old' => $old, 'new' => array_merge($old, $data)], 'ms_satuan', $id, $code);
        });

        return back()->with('success', ucfirst($cfg['noun']).' diperbarui.');
    }

    /** Soft delete: deleted dan deleted_date sama-sama terisi karena modul lain memfilter salah satunya (spec 05-interfaces). */
    public function destroy(string $jenis, int $id)
    {
        $cfg = $this->cfg($jenis);
        Gate::authorize('menu', [$cfg['menu'], 'Delete']);
        DB::transaction(function () use ($cfg, $id) {
            $old = (array) ($this->base($cfg)->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $data = ['deleted' => 'Y', 'deleted_by' => Auth::id(), 'deleted_date' => now()];
            DB::table('ms_satuan')->where('id', $id)->update($data);
            write_log($cfg['label'], 'Hapus', 'Hapus '.$cfg['noun'].' '.strtoupper($old['code']), ['old' => $old, 'new' => array_merge($old, $data)], 'ms_satuan', $id, $old['code']);
        });

        return back()->with('success', ucfirst($cfg['noun']).' dihapus dari daftar aktif.');
    }

    /** Kode dan nama disimpan huruf kecil (BR-U-05); kolom varchar(20) latin1, jadi batas 20 dan hanya ASCII. */
    private function input(Request $request, array $cfg): array
    {
        $v = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[\x20-\x7E]+$/'],
            'nama' => ['required', 'string', 'max:20', 'regex:/^[\x20-\x7E]+$/'],
        ], [
            'code.required' => 'Masukkan kode '.$cfg['noun'].' (contoh: '.$cfg['contoh_kode'].').',
            'nama.required' => 'Masukkan nama lengkap '.$cfg['noun'].' (contoh: '.$cfg['contoh_nama'].').',
            'code.max' => 'Kode maksimal 20 karakter.', 'nama.max' => 'Nama maksimal 20 karakter.',
            'code.regex' => 'Kode hanya boleh huruf, angka, dan tanda baca biasa.', 'nama.regex' => 'Nama hanya boleh huruf, angka, dan tanda baca biasa.',
        ]);

        return [strtolower(trim($v['code'])), strtolower(trim($v['nama']))];
    }

    private function assertUnique(array $cfg, string $code, ?int $id): void
    {
        $dup = $this->base($cfg)->where('code', $code)->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
        if ($dup) {
            throw ValidationException::withMessages(['code' => 'Kode "'.strtoupper($code).'" sudah dipakai '.$cfg['noun'].' lain.']);
        }
    }
}
