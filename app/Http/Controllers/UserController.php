<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CodeGenerator;
use App\Support\Permissions;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Master User = ms_user_karyawan + akun login (users) + role (user_groups) (FR-36..39, FR-65).
 * Departemen disimpan di users.department_id (dibaca PrDepartemen::userDepartemen), jadi hanya untuk user ber-akun.
 * Override Permission tetap di halaman fase 1; Superadmin (role 1) terkunci. Password tidak pernah masuk log.
 */
class UserController extends Controller
{
    private const MENU = 'master_data.users';

    private const SUPERADMIN = 1;

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $request->validate(['q' => 'nullable|string|max:100', 'role' => 'nullable|integer', 'status' => 'nullable|in:all,on,off']);
        if ($request->route('datatable')) {
            $base = DB::table('ms_user_karyawan as e')
                ->leftJoin('users as u', fn ($j) => $j->on('u.id_user', '=', 'e.id_user')->whereRaw('IFNULL(u.deleted, 0) = 0'))
                ->leftJoin('groups as g', 'g.id_group', '=', 'e.id_group')
                ->leftJoin('ms_departemen as d', 'd.id', '=', 'u.department_id')
                ->orderBy('e.id')->select('e.*', 'u.username', 'g.nm_group', 'd.id as id_departemen', 'd.nama as departemen',DB::raw('(SELECT COUNT(*) FROM ms_user_akses o WHERE o.id_user = e.id_user) AS n_override'), DB::raw("(e.ttd_file IS NOT NULL AND e.ttd_file <> '') AS ada_ttd"));
            $query = (clone $base)
                ->when(($f['status'] ?? 'all') === 'on', fn ($q) => $q->where('e.aktif', 1))
                ->when(($f['status'] ?? 'all') === 'off', fn ($q) => $q->where('e.aktif', 0))
                ->when(($f['role'] ?? null) !== null, fn ($q) => $q->where('e.id_group', (int) $f['role']));

            return ServerDataTable::response($request, $base, $query, [null, 'kode', 'nama', 'nm_group', 'username', 'aktif', null], ['id', 'kode', 'nama', 'nik', 'tmp_lahir', 'tgl_lahir', 'id_group', 'nm_group', 'gender', 'agama', 'telp', 'email', 'alamat', 'npwp', 'tgl_masuk', 'tipe', 'jobdesc', 'aktif', 'id_user', 'username', 'n_override', 'ada_ttd', 'id_departemen', 'departemen'], 'id', ['kode', 'nama', 'nm_group', 'username', 'tipe'], null);
        }
        $actor = $request->user();

        return Inertia::render('Master/User', [
            'filters' => ['q' => $f['q'] ?? '', 'role' => $f['role'] ?? '', 'status' => $f['status'] ?? 'all'],
            'roles' => DB::table('groups')->orderBy('nm_group')->get(['id_group', 'nm_group']), 'superadmin' => self::SUPERADMIN,
            'departments' => DB::table('ms_departemen')->orderBy('nama')->get(['id', 'nama', 'aktif']),
            // Employee ID bawaan di modal Tambah (hanya baca); boleh diganti, kosong = dibuat otomatis saat disimpan.
            'nextKode' => CodeGenerator::next('ms_user_karyawan', 'USR'),
            'options' => config('labmania.user_options'), 'me' => $actor->id_user,
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage'])],
        ]);
    }

    private function data(Request $request, ?object $old, ?int $accountId): array
    {
        $o = config('labmania.user_options');
        $request->merge(['telp' => preg_replace('/[\s-]/', '', (string) $request->input('telp'))]);
        $in = $request->validate([
            'nama' => 'required|string|max:100', 'id_group' => 'required|integer', 'nik' => ['nullable', 'regex:/^\d{16}$/'], 'tmp_lahir' => 'nullable|string|max:50',
            'tgl_lahir' => 'nullable|date_format:Y-m-d', 'tgl_masuk' => 'nullable|date_format:Y-m-d|after_or_equal:tgl_lahir', 'gender' => ['nullable', Rule::in($o['gender'])],
            'agama' => ['nullable', Rule::in($o['agama'])], 'tipe' => ['nullable', Rule::in($o['tipe'])], 'telp' => ['nullable', 'regex:/^\+?\d{9,15}$/'],
            'email' => 'nullable|email|max:100', 'alamat' => 'nullable|string|max:255', 'npwp' => 'nullable|string|max:25', 'jobdesc' => 'nullable|string|max:500',
            'akun' => 'sometimes|boolean', 'username' => ['nullable', 'regex:/^[a-z0-9._]{3,45}$/'], 'password' => 'nullable|string|min:8|max:200|confirmed',
            'override' => 'nullable|array|max:5000', 'override.*' => 'required|string|distinct|max:80',
            'id_departemen' => 'nullable|integer',
            'ttd' => 'nullable|file|mimes:png,jpg,jpeg|max:1024', 'hapus_ttd' => 'sometimes|boolean',
        ], [
            'ttd.mimes' => 'Tanda tangan harus berkas PNG atau JPG.', 'ttd.max' => 'Tanda tangan maksimal 1 MB.', 'ttd.uploaded' => 'Tanda tangan gagal diunggah.',
            'nama.required' => 'Employee Name wajib diisi.', 'id_group.required' => 'Role wajib diisi.', 'nik.regex' => 'NIK 16 digit angka.', 'telp.regex' => 'Nomor telepon hanya angka (boleh diawali +), 9–15 digit.',
            'tgl_masuk.after_or_equal' => 'Join Date sebelum Birth Date.', 'username.regex' => 'Username: huruf kecil, angka, titik, atau garis bawah; 3–45 karakter.',
            'password.min' => 'Password minimal 8 karakter.', 'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);
        if (($in['npwp'] ?? '') !== '' && ! preg_match('/^(\d{15}|\d{16})$/', preg_replace('/[.\-\s]/', '', $in['npwp']))) {
            throw ValidationException::withMessages(['npwp' => 'NPWP 15 atau 16 digit angka.']);
        }
        $group = (int) $in['id_group'];
        $oldGroup = $old ? (int) $old->id_group : 0;
        // Superadmin bawaan sistem: tidak dipilih untuk user lain, dan rolenya tidak dapat diganti.
        if ($oldGroup === self::SUPERADMIN) {
            $group = self::SUPERADMIN;
        } elseif ($group === self::SUPERADMIN) {
            throw ValidationException::withMessages(['id_group' => 'Role Superadmin tidak dapat dipilih.']);
        }
        if (! DB::table('groups')->where('id_group', $group)->exists()) {
            throw ValidationException::withMessages(['id_group' => 'Role tidak ditemukan.']);
        }
        $actor = Auth::user();
        if ($group !== $oldGroup && $old && $old->id_user && (int) $old->id_user === $actor->id_user) {
            throw ValidationException::withMessages(['id_group' => 'Anda tidak dapat mengubah role Anda sendiri.']);
        }
        $withAccount = ! empty($in['akun']) || $accountId !== null;
        if ($withAccount) {
            if (empty($in['username'])) {
                throw ValidationException::withMessages(['username' => 'Username wajib diisi.']);
            }
            $dup = DB::table('users')->whereRaw('LOWER(username) = ?', [mb_strtolower($in['username'])])->when($accountId, fn ($q) => $q->where('id_user', '!=', $accountId))->lockForUpdate()->exists();
            if ($dup) {
                throw ValidationException::withMessages(['username' => 'Username sudah dipakai.']);
            }
            if ($accountId === null && empty($in['password'])) {
                throw ValidationException::withMessages(['password' => 'Password minimal 8 karakter.']);
            }
            // Departemen nonaktif tetap boleh bila memang sudah tersimpan, agar edit data lain tidak terhalang.
            $dept = (int) ($in['id_departemen'] ?? 0);
            if ($dept && $dept !== (int) $this->departmentOf($accountId) && ! DB::table('ms_departemen')->where('id', $dept)->where('aktif', 1)->exists()) {
                throw ValidationException::withMessages(['id_departemen' => 'Departemen tidak ditemukan atau nonaktif.']);
            }
        }
        $n = fn ($k) => ($in[$k] ?? '') !== '' ? trim((string) $in[$k]) : null;
        // Tanda tangan sales (KRL-9): ganti bila ada berkas baru, kosongkan bila diminta; selain itu kolom tidak disentuh.
        $ttd = [];
        if ($request->hasFile('ttd')) {
            $ttd = ['ttd_file' => $this->storeTtd($request->file('ttd'))];
        } elseif (! empty($in['hapus_ttd'])) {
            $ttd = ['ttd_file' => null];
        }

        return [$in, $group, $withAccount, [
            'nama' => trim($in['nama']), 'nik' => $n('nik'), 'tmp_lahir' => $n('tmp_lahir'), 'tgl_lahir' => $n('tgl_lahir'), 'id_group' => $group, 'gender' => $n('gender'), 'agama' => $n('agama'),
            'telp' => $n('telp'), 'email' => $n('email'), 'alamat' => $n('alamat'), 'npwp' => $n('npwp'), 'tgl_masuk' => $n('tgl_masuk'), 'tipe' => $n('tipe'), 'jobdesc' => $n('jobdesc'),
        ] + $ttd];
    }

    private function departmentOf(?int $idUser): ?string
    {
        return $idUser ? DB::table('users')->where('id_user', $idUser)->value('department_id') : null;
    }

    private function ttdDirectory(): string
    {
        $dir = rtrim((string) config('labmania.document_root'), '/\\').DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'user_ttd';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private function storeTtd(UploadedFile $file): string
    {
        $name = bin2hex(random_bytes(16)).'.'.($file->guessExtension() === 'png' ? 'png' : 'jpg');
        $file->move($this->ttdDirectory(), $name);

        return $name;
    }

    /** Hanya berkas di root privat baru yang dihapus; root legacy CI3 tidak disentuh. */
    private function discardTtd(array $names): void
    {
        foreach (array_filter($names) as $name) {
            $path = $this->ttdDirectory().DIRECTORY_SEPARATOR.basename((string) $name);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** Employee ID user baru: boleh diketik (mockup); kosong = dibuat otomatis (USR-nnn). Tidak pernah mengubah ID yang sudah ada. */
    private function employeeCode(Request $request): string
    {
        $in = $request->validate(['kode' => ['nullable', 'regex:/^[A-Za-z0-9._-]{1,20}$/']], ['kode.regex' => 'Employee ID: huruf, angka, titik, strip, atau garis bawah; maksimal 20 karakter.']);
        $kode = trim((string) ($in['kode'] ?? ''));
        if ($kode === '') {
            return CodeGenerator::next('ms_user_karyawan', 'USR');
        }
        if (DB::table('ms_user_karyawan')->whereRaw('LOWER(kode) = ?', [mb_strtolower($kode)])->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['kode' => 'Employee ID sudah dipakai.']);
        }

        return $kode;
    }

    /** Status dari radio Active / Non Active; null = form tidak mengirimnya (status tidak diubah). */
    private function statusInput(Request $request): ?int
    {
        $in = $request->validate(['aktif' => 'sometimes|boolean']);

        return array_key_exists('aktif', $in) ? (int) $in['aktif'] : null;
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $new = null;
        try {
            $kode = $this->create($request, $new);
        } catch (\Throwable $e) {
            $this->discardTtd([$new]);
            throw $e;
        }

        return back()->with('success', 'User '.$kode.' ditambahkan.');
    }

    private function create(Request $request, ?string &$new): string
    {
        return DB::transaction(function () use ($request, &$new) {
            [$in, $group, $withAccount, $emp] = $this->data($request, null, null);
            $new = $emp['ttd_file'] ?? null;
            $kode = $this->employeeCode($request);
            $aktif = $this->statusInput($request) ?? 1;
            $row = ['kode' => $kode] + $emp + ['aktif' => $aktif, 'created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('ms_user_karyawan')->insertGetId($row);
            $log = [];
            if ($withAccount) {
                $idUser = $this->saveAccount(null, $in, $emp, $aktif, $group);
                DB::table('ms_user_karyawan')->where('id', $id)->update(['id_user' => $idUser]);
                $log = ['username' => $in['username'], 'sandi_dibuat' => true, 'id_departemen' => $this->departmentOf($idUser)];
            }
            write_log('Master User', 'Tambah', 'Tambah User '.$kode, $row + $log, 'ms_user_karyawan', $id, $kode);

            return $kode;
        });
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $new = null;
        $replaced = null;
        try {
            $this->save($request, $id, $new, $replaced);
        } catch (\Throwable $e) {
            $this->discardTtd([$new]);
            throw $e;
        }
        $this->discardTtd([$replaced]);

        return back()->with('success', 'User diperbarui.');
    }

    private function save(Request $request, int $id, ?string &$new, ?string &$replaced): void
    {
        DB::transaction(function () use ($request, $id, &$new, &$replaced) {
            $old = DB::table('ms_user_karyawan')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $this->guardSuperadminTarget($old);
            [$in, $group, $withAccount, $emp] = $this->data($request, $old, $old->id_user ? (int) $old->id_user : null);
            $new = $emp['ttd_file'] ?? null;
            $replaced = array_key_exists('ttd_file', $emp) ? $old->ttd_file : null;
            // Status dari radio: sama dengan Aktifkan / Nonaktifkan (akun login ikut), dan tidak boleh menonaktifkan akun sendiri.
            $status = $this->statusInput($request);
            if ($status !== null && $status !== (int) $old->aktif) {
                if ($status === 0 && $old->id_user && (int) $old->id_user === Auth::id()) {
                    throw ValidationException::withMessages(['status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
                }
                $emp['aktif'] = $status;
            }
            $aktifBaru = (int) ($emp['aktif'] ?? $old->aktif);
            $emp += ['updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('ms_user_karyawan')->where('id', $id)->update($emp);
            $log = [];
            $oldDept = $this->departmentOf($old->id_user ? (int) $old->id_user : null);
            if ($withAccount) {
                $idUser = $this->saveAccount($old->id_user ? (int) $old->id_user : null, $in, $emp, $aktifBaru, $group);
                if (! $old->id_user) {
                    DB::table('ms_user_karyawan')->where('id', $id)->update(['id_user' => $idUser]);
                }
                $log = ['username' => $in['username'], 'sandi_diganti' => ! empty($in['password']), 'id_departemen' => $this->departmentOf($idUser)];
                $log += $this->saveOverride($request, $in, $idUser, $group, $old);
            }
            $oldArr = (array) $old + ['id_departemen' => $oldDept];
            write_log('Master User', 'Edit', 'Update User '.$old->kode, ['old' => $oldArr, 'new' => array_merge($oldArr, $emp, $log)], 'ms_user_karyawan', $id, $old->kode);
        });
    }

    /**
     * Override Permission dari form (FR-65). Hanya diproses bila form mengirim `override` (bukan null) dan user bukan Superadmin.
     * Saat Role diganti, hak override yang sudah tercakup role baru dibuang dulu. Override hanya menambah hak.
     * Aktor tidak boleh mengubah override dirinya sendiri (sama seperti /permissions/users/{id}). Panggil di dalam transaksi.
     */
    private function saveOverride(Request $request, array $in, int $idUser, int $group, object $old): array
    {
        // null = klien multipart mengirim override kosong (Inertia menulis undefined sebagai ""): sama dengan tidak mengirim blok override.
        if ($group === self::SUPERADMIN || ($in['override'] ?? null) === null) {
            return [];
        }
        $actor = $request->user();
        $before = DB::table('ms_user_akses')->where('id_user', $idUser)->count();
        $pruned = (int) $old->id_group !== $group ? Permissions::pruneOverride($idUser) : 0;
        // Mengirim himpunan yang sama tetap diterima; hanya perubahan atas override sendiri yang ditolak.
        if ($actor->id_user === $idUser && $this->overrideDiffers($idUser, $in['override'])) {
            throw ValidationException::withMessages(['override' => 'Anda tidak dapat mengubah hak override Anda sendiri.']);
        }
        Permissions::saveGrants('user', $idUser, $in['override'], 'override');

        return ['override_sebelum' => $before, 'override_sesudah' => DB::table('ms_user_akses')->where('id_user', $idUser)->count(), 'override_dibuang_karena_role' => $pruned];
    }

    /** True bila himpunan hak tambahan yang dikirim berbeda dari override tersimpan (hak dari role diabaikan, View ikut). */
    private function overrideDiffers(int $idUser, array $grants): bool
    {
        $menus = DB::table('ms_menu')->where('aktif', 1)->get(['id', 'kode']);
        $roleMap = Permissions::map(User::findOrFail($idUser), false);
        $roleKeys = [];
        foreach ($menus as $menu) {
            foreach ($roleMap[$menu->kode] ?? [] as $action) {
                $roleKeys[$menu->id.':'.$action] = true;
            }
        }
        $wanted = [];
        foreach ($grants as $grant) {
            [$menu, $action] = explode(':', $grant);
            $wanted[$grant] = true;
            if ($action !== 'View') {
                $wanted[$menu.':View'] = true;
            }
        }
        $current = [];
        foreach (DB::table('ms_user_akses')->where('id_user', $idUser)->get(['id_menu', 'aksi']) as $row) {
            foreach (Permissions::ACTIONS as $action => $legacy) {
                if (in_array($row->aksi, $legacy, true)) {
                    $current[$row->id_menu.':'.$action] = true;
                }
            }
        }
        $wanted = array_diff_key($wanted, $roleKeys);
        ksort($wanted);
        ksort($current);

        return array_keys($wanted) !== array_keys($current);
    }

    /** Sinkron akun login dan role. Panggil di dalam transaksi. Kembalikan id_user. */
    private function saveAccount(?int $idUser, array $in, array $emp, int $aktif, int $group): int
    {
        $account = ['username' => $in['username'], 'nm_lengkap' => $emp['nama'], 'email' => $emp['email'], 'hp' => $emp['telp'], 'alamat' => $emp['alamat'], 'st_aktif' => $aktif];
        // Hanya ditulis bila form mengirim field-nya; nilai tersimpan tidak terhapus tanpa sengaja.
        if (array_key_exists('id_departemen', $in)) {
            $account['department_id'] = $in['id_departemen'] ? (string) (int) $in['id_departemen'] : null;
        }
        if (! empty($in['password'])) {
            $account['password'] = password_hash($in['password'], PASSWORD_DEFAULT);
        }
        if ($idUser) {
            DB::table('users')->where('id_user', $idUser)->update($account);
        } else {
            $idUser = (int) DB::table('users')->insertGetId($account + ['created_on' => now(), 'deleted' => 0]);
        }
        DB::table('user_groups')->where('id_user', $idUser)->delete();
        DB::table('user_groups')->insert(['id_user' => $idUser, 'id_group' => $group]);

        return $idUser;
    }

    /** User Superadmin hanya boleh diubah/dinonaktifkan/direset oleh Superadmin; mencegah pengambilalihan akun. */
    private function guardSuperadminTarget(object $row): void
    {
        if ((int) $row->id_group === self::SUPERADMIN && ! Permissions::superadmin(Auth::user())) {
            abort(403);
        }
    }

    public function toggle(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        DB::transaction(function () use ($id) {
            $old = DB::table('ms_user_karyawan')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $this->guardSuperadminTarget($old);
            if ($old->id_user && (int) $old->id_user === Auth::id()) {
                throw ValidationException::withMessages(['status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
            }
            $aktif = $old->aktif ? 0 : 1;
            DB::table('ms_user_karyawan')->where('id', $id)->update(['aktif' => $aktif, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            if ($old->id_user) {
                DB::table('users')->where('id_user', $old->id_user)->update(['st_aktif' => $aktif]);
            }
            $action = $aktif ? 'Aktifkan' : 'Nonaktifkan';
            write_log('Master User', $action, $action.' User '.$old->kode, ['old' => ['aktif' => (int) $old->aktif], 'new' => ['aktif' => $aktif]], 'ms_user_karyawan', $id, $old->kode);
        });

        return back()->with('success', 'Status User diperbarui.');
    }

    public function resetPassword(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $in = $request->validate(['password' => 'required|string|min:8|max:200|confirmed'], ['password.required' => 'Password minimal 8 karakter.', 'password.min' => 'Password minimal 8 karakter.', 'password.confirmed' => 'Konfirmasi password tidak sama.']);
        DB::transaction(function () use ($id, $in) {
            $old = DB::table('ms_user_karyawan')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $this->guardSuperadminTarget($old);
            if (! $old->id_user) {
                throw ValidationException::withMessages(['password' => 'User tidak memiliki akun login.']);
            }
            DB::table('users')->where('id_user', $old->id_user)->update(['password' => password_hash($in['password'], PASSWORD_DEFAULT)]);
            write_log('Master User', 'Reset Password', 'Reset Password User '.$old->kode, null, 'ms_user_karyawan', $id, $old->kode);
        });

        return back()->with('success', 'Password diganti.');
    }
}
