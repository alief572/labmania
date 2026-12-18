<?php

namespace App\Http\Controllers;

use App\Support\MasterBank;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master Bank (ms_bank + list_bank, spec master_bank BR-MB-01..11).
 * Beda dari spec: izin per aksi di server (F-MB-01), validasi server dan rekening unik di antara yang aktif (F-MB-04),
 * baris terhapus/tidak ada → 404 (F-MB-06), hapus mencatat pelaku dan log (F-MB-09), nama COA dibaca sekali dari GL (F-MB-05).
 * list_bank dikelola di halaman ini (Sendigs tidak punya UI-nya).
 */
class MasterBankController extends Controller
{
    private const LABEL = 'Master Bank';

    private const COA_DOWN = 'Master COA (database GL) tidak dapat diakses, jadi COA bank tidak bisa ditampilkan atau divalidasi. Hubungi admin untuk memeriksa koneksi database COA.';

    private function base()
    {
        return DB::table('ms_bank as b')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->where('b.deleted', '0')
            ->select('b.id', 'b.bank', 'l.nama_bank', 'b.rekening', 'b.nama', 'b.coa_bank');
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'View']);
        $coaError = null;
        try {
            $coa = MasterBank::coaOptions();
        } catch (QueryException $e) {
            report($e);
            $coa = [];
            $coaError = self::COA_DOWN;
        }
        if ($request->route('datatable')) {
            $base = $this->base()->orderBy('b.id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'nama_bank', 'coa_bank', 'rekening', 'nama', null],
                ['id', 'bank', 'nama_bank', 'rekening', 'nama', 'coa_bank', 'coa_label'], 'id', ['nama_bank', 'rekening', 'nama', 'coa_bank'],
                fn ($r) => (array) $r + ['coa_label' => isset($coa[$r->coa_bank]) ? $r->coa_bank.' - '.$coa[$r->coa_bank] : $r->coa_bank]);
        }

        return Inertia::render('Master/Bank', [
            'banks' => DB::table('list_bank')->orderBy('id')->get(['id', 'nama_bank'])->map(fn ($b) => ['id' => (int) $b->id, 'nama' => (string) $b->nama_bank])->all(),
            'coa' => collect($coa)->map(fn ($nama, $no) => ['no' => (string) $no, 'label' => $no.' - '.$nama])->values()->all(),
            'coaError' => $coaError,
            'can' => ['add' => Gate::allows('menu', [MasterBank::MENU, 'Add']), 'manage' => Gate::allows('menu', [MasterBank::MENU, 'Manage']),
                'delete' => Gate::allows('menu', [MasterBank::MENU, 'Delete'])],
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'Add']);
        $data = $this->input($request, null);
        DB::transaction(function () use ($data) {
            $this->assertUnique($data['rekening'], null);
            $row = $data + ['deleted' => '0', 'created_by' => (string) Auth::id(), 'created_date' => now()];
            $id = DB::table('ms_bank')->insertGetId($row);
            write_log(self::LABEL, 'Tambah', 'Tambah rekening bank '.$data['rekening'], $row, 'ms_bank', $id, $data['rekening']);
        });

        return back()->with('success', 'Rekening '.$data['rekening'].' disimpan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'Manage']);
        $data = $this->input($request, $id);
        DB::transaction(function () use ($id, $data) {
            $old = (array) (DB::table('ms_bank')->where('id', $id)->where('deleted', '0')->lockForUpdate()->first() ?? abort(404));
            $this->assertUnique($data['rekening'], $id);
            $new = $data + ['updated_by' => (string) Auth::id(), 'updated_date' => now()];
            DB::table('ms_bank')->where('id', $id)->update($new);
            write_log(self::LABEL, 'Edit', 'Update rekening bank '.$old['rekening'], ['old' => $old, 'new' => array_merge($old, $new)], 'ms_bank', $id, $data['rekening']);
        });

        return back()->with('success', 'Rekening '.$data['rekening'].' diperbarui.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) (DB::table('ms_bank')->where('id', $id)->where('deleted', '0')->lockForUpdate()->first() ?? abort(404));
            $data = ['deleted' => '1', 'deleted_date' => now(), 'deleted_by' => (string) Auth::id()];
            DB::table('ms_bank')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Hapus', 'Hapus rekening bank '.$old['rekening'], ['old' => $old, 'new' => array_merge($old, $data)], 'ms_bank', $id, (string) $old['rekening']);
        });

        return back()->with('success', 'Rekening dihapus dari daftar aktif.');
    }

    /** Tambah nama bank di list_bank. */
    public function storeBank(Request $request)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'Add']);
        $nama = $this->bankName($request, null);
        $id = DB::table('list_bank')->insertGetId(['nama_bank' => $nama]);
        write_log(self::LABEL, 'Tambah', 'Tambah nama bank '.$nama, ['nama_bank' => $nama], 'list_bank', $id, $nama);

        return back()->with('success', 'Bank '.$nama.' ditambahkan.');
    }

    /** Ubah nama bank; rekening yang memakainya ikut menampilkan nama baru (relasi lewat id). */
    public function updateBank(Request $request, int $id)
    {
        Gate::authorize('menu', [MasterBank::MENU, 'Manage']);
        $old = DB::table('list_bank')->where('id', $id)->first() ?? abort(404);
        $nama = $this->bankName($request, $id);
        DB::table('list_bank')->where('id', $id)->update(['nama_bank' => $nama]);
        write_log(self::LABEL, 'Edit', 'Update nama bank '.$old->nama_bank, ['old' => (array) $old, 'new' => ['id' => $id, 'nama_bank' => $nama]], 'list_bank', $id, $nama);

        return back()->with('success', 'Nama bank diperbarui.');
    }

    private function input(Request $request, ?int $id): array
    {
        $v = $request->validate([
            'bank' => ['required', 'integer'], 'rekening' => ['required', 'string', 'max:50', 'regex:/^[0-9][0-9 .\-]*$/'],
            'nama' => ['required', 'string', 'max:100'], 'coa_bank' => ['required', 'string', 'max:20'],
        ], [
            'bank.required' => 'Bank wajib dipilih.', 'rekening.required' => 'No. Rekening wajib diisi.', 'rekening.regex' => 'No. Rekening hanya boleh angka, spasi, titik, atau strip.',
            'rekening.max' => 'No. Rekening maksimal 50 karakter.', 'nama.required' => 'Nama Rekening wajib diisi.', 'nama.max' => 'Nama Rekening maksimal 100 karakter.',
            'coa_bank.required' => 'COA Bank wajib dipilih.',
        ]);
        if (! DB::table('list_bank')->where('id', (int) $v['bank'])->exists()) {
            throw ValidationException::withMessages(['bank' => 'Bank tidak ditemukan di daftar bank.']);
        }
        $coa = trim($v['coa_bank']);
        try {
            $valid = str_starts_with($coa, MasterBank::COA_PREFIX) && array_key_exists($coa, MasterBank::coaOptions());
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['coa_bank' => self::COA_DOWN]);
        }
        if (! $valid) {
            throw ValidationException::withMessages(['coa_bank' => 'COA Bank harus akun bank '.MasterBank::COA_PREFIX.'... level 5 di master GL.']);
        }

        return ['bank' => (string) (int) $v['bank'], 'rekening' => trim($v['rekening']), 'nama' => trim($v['nama']), 'coa_bank' => $coa];
    }

    private function assertUnique(string $rekening, ?int $id): void
    {
        if (DB::table('ms_bank')->where('deleted', '0')->where('rekening', $rekening)->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['rekening' => 'No. Rekening '.$rekening.' sudah terdaftar.']);
        }
    }

    private function bankName(Request $request, ?int $id): string
    {
        $nama = trim($request->validate(['nama_bank' => ['required', 'string', 'max:100']],
            ['nama_bank.required' => 'Nama bank wajib diisi.', 'nama_bank.max' => 'Nama bank maksimal 100 karakter.'])['nama_bank']);
        if (DB::table('list_bank')->whereRaw('LOWER(nama_bank) = ?', [mb_strtolower($nama)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['nama_bank' => 'Bank "'.$nama.'" sudah ada.']);
        }

        return $nama;
    }
}
