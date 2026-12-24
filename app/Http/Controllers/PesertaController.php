<?php

namespace App\Http\Controllers;

use App\Support\CodeGenerator;
use App\Support\Invoice;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Master Peserta (FR-15..17). Hapus = soft delete (deleted_date) dan diblokir bila peserta sudah Deal. */
class PesertaController extends Controller
{
    private const MENU = 'master_data.peserta';

    /** Field wajib (kolom => label, FR-16 [MWN]); peserta di bawah Company tanpa Alamat [JAP]. Peserta dari Deal boleh belum lengkap. */
    public const WAJIB = ['nama' => 'Nama Peserta', 'alamat' => 'Alamat'];

    private function belumSql(): string
    {
        return "(p.nama IS NULL OR TRIM(p.nama) = '' OR ((p.id_customer IS NULL OR p.id_customer = '') AND (p.alamat IS NULL OR TRIM(p.alamat) = '')))";
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $request->validate(['q' => 'nullable|string|max:100', 'kelengkapan' => 'nullable|in:all,lengkap,belum']);
        if ($request->route('datatable')) {
            $base = DB::table('ms_peserta as p')->leftJoin('ms_jenis_bidang as jb', 'jb.id', '=', 'p.id_jenis_bidang')->whereNull('p.deleted_date')
                ->orderBy('p.id')
                ->select('p.*', 'jb.nama as nama_bidang', DB::raw('(SELECT q.nomor FROM quotation_peserta qp JOIN quotation q ON q.id = qp.id_quotation WHERE qp.id_peserta = p.id ORDER BY qp.id LIMIT 1) AS asal_deal'));
            $query = (clone $base)
                ->when(($f['kelengkapan'] ?? 'all') === 'belum', fn ($q) => $q->whereRaw($this->belumSql()))
                ->when(($f['kelengkapan'] ?? 'all') === 'lengkap', fn ($q) => $q->whereRaw('NOT '.$this->belumSql()));

            return ServerDataTable::response($request, $base, $query, [null, 'kode', 'nama', 'nama_bidang', 'kabupaten', null], ['id', 'kode', 'nama', 'alamat', 'gender', 'instansi', 'id_jenis_bidang', 'nama_bidang', 'id_prov', 'provinsi', 'id_kab', 'kabupaten', 'no_telp', 'email', 'nik', 'npwp_instansi', 'id_customer', 'ppn_perlakuan', 'asal_deal', 'kurang'], 'id', ['kode', 'nama', 'instansi', 'nik', 'nama_bidang', 'kabupaten', 'provinsi'], function ($r) {
                $r->kurang = array_values(array_filter(self::WAJIB, fn ($label, $k) => ! ($k === 'alamat' && ! empty($r->id_customer)) && trim((string) ($r->$k ?? '')) === '', ARRAY_FILTER_USE_BOTH));

                return $r;
            });
        }

        return Inertia::render('Master/Peserta', [
            'filters' => ['q' => $f['q'] ?? '', 'kelengkapan' => $f['kelengkapan'] ?? 'all'],
            'bidang' => DB::table('ms_jenis_bidang')->where('aktif', 1)->orderBy('nama')->get(['id', 'nama']),
            'companies' => $this->activeCompanies(),
            // Pratinjau kode berikutnya di modal Tambah (hanya baca); kode asli dibuat saat disimpan.
            'nextKode' => CodeGenerator::next('ms_peserta', config('labmania.code_prefix.peserta')),
            'can' => ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])],
        ]);
    }

    private function activeCompanies()
    {
        return DB::table('master_customer')->whereNull('deleted_date')
            ->where(fn ($q) => $q->whereNull('activation')->orWhereNotIn('activation', ['nonaktif', 'inactive']))
            ->orderBy('id_customer')->get(['id_customer', 'name_customer', 'npwp', 'perlakuan_ppn']);
    }

    private function data(Request $request): array
    {
        // Spasi dan tanda hubung dibuang sebelum validasi (sama dengan CI3): "0812-3456-7890" sah.
        $request->merge(['no_telp' => preg_replace('/[\s-]/', '', (string) $request->input('no_telp'))]);
        $in = $request->validate([
            'nama' => 'required|string|max:100', 'alamat' => [Rule::requiredIf(! $request->filled('id_customer')), 'nullable', 'string', 'max:255'], 'gender' => ['nullable', Rule::in(['L', 'P'])], 'instansi' => 'nullable|string|max:150',
            'bidang' => ['nullable', 'integer', Rule::exists('ms_jenis_bidang', 'id')], 'id_prov' => 'nullable|string|max:20', 'provinsi' => 'nullable|string|max:100',
            'id_kab' => 'nullable|string|max:20', 'kabupaten' => 'nullable|string|max:100',
            'no_telp' => ['nullable', 'regex:/^\+?\d{9,15}$/'], 'email' => 'nullable|email|max:150', 'nik' => 'nullable|string|max:20',
            'npwp_instansi' => 'nullable|string|max:30', 'id_customer' => 'nullable|string|max:20',
            'ppn_perlakuan' => ['nullable', Rule::in(Invoice::PERLAKUAN)],
        ], [
            'nama.required' => 'Nama Peserta wajib diisi.', 'alamat.required' => 'Alamat wajib diisi.', 'gender.in' => 'Gender tidak valid.',
            'no_telp.regex' => 'Nomor hanya angka, 9–15 digit.', 'email.email' => 'Format email tidak valid.', 'nik.max' => 'NIK maksimal 20 karakter.',
        ]);
        $instansi = trim((string) ($in['instansi'] ?? ''));
        $npwp = trim((string) ($in['npwp_instansi'] ?? ''));
        // Company dipilih: Instansi dan NPWP Instansi mengikuti Company (FR-16); server yang menentukan.
        if (! empty($in['id_customer'])) {
            $co = DB::table('master_customer')->where('id_customer', $in['id_customer'])->whereNull('deleted_date')->first();
            if (! $co) {
                throw ValidationException::withMessages(['id_customer' => 'Company tidak ditemukan.']);
            }
            $instansi = $co->name_customer;
            $npwp = (string) $co->npwp;
        }
        $opt = fn (string $k): ?string => ($v = trim((string) ($in[$k] ?? ''))) !== '' ? $v : null;

        return [
            'nama' => trim($in['nama']), 'alamat' => empty($in['id_customer']) ? $opt('alamat') : null, 'gender' => $opt('gender'), 'instansi' => $instansi !== '' ? $instansi : null,
            'id_jenis_bidang' => $opt('bidang') !== null ? (int) $in['bidang'] : null,
            'id_prov' => $opt('id_prov'), 'provinsi' => $opt('provinsi'), 'id_kab' => $opt('id_kab'), 'kabupaten' => $opt('kabupaten'),
            'no_telp' => $opt('no_telp'), 'email' => $opt('email'), 'npwp_instansi' => $npwp !== '' ? $npwp : null,
            'nik' => trim((string) ($in['nik'] ?? '')) !== '' ? trim($in['nik']) : null, 'id_customer' => $in['id_customer'] ?? null,
            // Peserta di bawah Company mengikuti Perlakuan PPN company (FR-16).
            'ppn_perlakuan' => empty($in['id_customer']) ? ($opt('ppn_perlakuan') ?? 'PKP') : null,
        ];
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $data = $this->data($request);
        $kode = DB::transaction(function () use ($data) {
            $kode = CodeGenerator::next('ms_peserta', config('labmania.code_prefix.peserta'));
            $row = ['kode' => $kode] + $data + ['aktif' => 1, 'created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('ms_peserta')->insertGetId($row);
            write_log('Master Peserta', 'Tambah', 'Tambah Peserta '.$kode, $row, 'ms_peserta', $id, $kode);

            return $kode;
        });

        return back()->with('success', 'Peserta '.$kode.' ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $data = $this->data($request);
        DB::transaction(function () use ($data, $id) {
            $old = (array) (DB::table('ms_peserta')->where('id', $id)->whereNull('deleted_date')->lockForUpdate()->first() ?? abort(404));
            $data += ['updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('ms_peserta')->where('id', $id)->update($data);
            write_log('Master Peserta', 'Edit', 'Update Peserta '.$old['kode'], ['old' => $old, 'new' => array_merge($old, $data)], 'ms_peserta', $id, $old['kode']);
        });

        return back()->with('success', 'Peserta diperbarui.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) (DB::table('ms_peserta')->where('id', $id)->whereNull('deleted_date')->lockForUpdate()->first() ?? abort(404));
            $used = DB::table('quotation_peserta as qp')->leftJoin('quotation as q', 'q.id', '=', 'qp.id_quotation')->where('qp.id_peserta', $id)->value('q.nomor');
            if ($used !== null || DB::table('quotation_peserta')->where('id_peserta', $id)->exists()) {
                throw ValidationException::withMessages(['hapus' => 'Peserta '.$old['kode'].' sudah Deal di Quotation '.($used ?? '—').', tidak dapat dihapus.']);
            }
            DB::table('ms_peserta')->where('id', $id)->update(['deleted_by' => Auth::id(), 'deleted_date' => now()]);
            write_log('Master Peserta', 'Hapus', 'Hapus Peserta '.$old['kode'], $old, 'ms_peserta', $id, $old['kode']);
        });

        return back()->with('success', 'Peserta dihapus.');
    }
}
