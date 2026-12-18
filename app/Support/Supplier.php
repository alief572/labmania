<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Master Supplier (dipakai Purchase Order), USULAN menunggu BA. Data tidak dihapus, hanya dinonaktifkan. */
class Supplier
{
    public const MENU = 'master_data.supplier';

    private const FIELDS = ['nama' => 150, 'kontak' => 100, 'alamat' => 500, 'telepon' => 50, 'email' => 150, 'npwp' => 40, 'bank' => 100, 'no_rekening' => 80, 'nama_rekening' => 160];

    public static function listQuery(): Builder
    {
        $rekening = Schema::hasColumn('ms_supplier', 'bank') ? ['bank', 'no_rekening', 'nama_rekening'] : [];

        return DB::table('ms_supplier')->select(['id', 'kode', 'nama', 'kontak', 'alamat', 'telepon', 'email', 'npwp', 'aktif', ...$rekening]);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, fn ($w, $v) => $w->where(fn ($z) => $z->where('kode', 'like', '%'.$v.'%')->orWhere('nama', 'like', '%'.$v.'%')->orWhere('kontak', 'like', '%'.$v.'%')->orWhere('npwp', 'like', '%'.$v.'%')));
    }

    /** Pilihan untuk form PO: hanya yang aktif. @return list<array{id:int,nama:string,alamat:?string}> */
    public static function options(): array
    {
        return DB::table('ms_supplier')->where('aktif', 'Y')->orderBy('nama')->get(['id', 'nama', 'alamat'])->map(fn ($r) => ['id' => (int) $r->id, 'nama' => $r->nama, 'alamat' => $r->alamat])->all();
    }

    /** @param  array<string,mixed>  $input */
    public static function save(array $input, ?int $id = null): int
    {
        $data = [];
        // Kolom rekening baru ada setelah migrasi Receive Invoice.
        $fields = Schema::hasColumn('ms_supplier', 'bank') ? self::FIELDS : array_diff_key(self::FIELDS, ['bank' => 0, 'no_rekening' => 0, 'nama_rekening' => 0]);
        foreach ($fields as $f => $max) {
            $v = is_string($input[$f] ?? null) ? trim($input[$f]) : '';
            if (mb_strlen($v) > $max) {
                throw ValidationException::withMessages([$f => ucfirst($f).' maksimal '.$max.' karakter.']);
            }
            $data[$f] = $v === '' ? null : $v;
        }
        if ($data['nama'] === null) {
            throw ValidationException::withMessages(['nama' => 'Nama supplier harus diisi.']);
        }
        if ($data['email'] !== null && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Format email tidak valid.']);
        }

        return DB::transaction(function () use ($data, $id) {
            $dup = DB::table('ms_supplier')->whereRaw('lower(nama) = ?', [mb_strtolower($data['nama'])])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
            if ($dup) {
                throw ValidationException::withMessages(['nama' => 'Nama supplier sudah dipakai.']);
            }
            if ($id === null) {
                $last = (string) DB::table('ms_supplier')->orderByDesc('id')->lockForUpdate()->value('kode');
                $kode = 'SUP'.str_pad((string) ((int) substr($last, 3) + 1), 5, '0', STR_PAD_LEFT);
                $id = DB::table('ms_supplier')->insertGetId(['kode' => $kode, ...$data, 'aktif' => 'Y', 'created_by' => Auth::id(), 'created_date' => now()]);
                write_log('Master Supplier', 'Tambah', 'Tambah supplier '.$data['nama'], ['new' => $data], 'ms_supplier', $id, $kode);

                return $id;
            }
            $old = DB::table('ms_supplier')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            DB::table('ms_supplier')->where('id', $id)->update([...$data, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            write_log('Master Supplier', 'Ubah', 'Ubah supplier '.$data['nama'], ['old' => (array) $old, 'new' => $data], 'ms_supplier', $id, $old->kode);

            return $id;
        });
    }

    public static function toggle(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $row = DB::table('ms_supplier')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $aktif = $row->aktif === 'Y' ? 'N' : 'Y';
            DB::table('ms_supplier')->where('id', $id)->update(['aktif' => $aktif, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            write_log('Master Supplier', 'Ubah', ($aktif === 'Y' ? 'Aktifkan' : 'Nonaktifkan').' supplier '.$row->nama, null, 'ms_supplier', $id, $row->kode);

            return $aktif;
        });
    }
}
