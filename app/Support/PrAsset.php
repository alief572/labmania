<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR Asset dan Approval PR Asset Management (specs/docs-to-be/fr-nfr-pr-asset.md, USULAN menunggu BA; asal perilaku: RE modul pr_asset Sendigs).
 * Satu PR = satu rencana asset (Asset Planning berstatus Disetujui) = satu barang. Status tidak disimpan, diturunkan dari kolom closed/tolak/app. Satu tingkat approval: Management.
 * Rencana yang dibuatkan PR terkunci lewat asset_planning.no_pr; ditolak atau dibatalkan melepasnya lagi (Sendigs: terkunci selamanya). Tahap sesudah Disetujui
 * (Metode Pembelian, PO, Kasbon, Direct Payment, Request Payment) belum ada di Labmania, jadi PR berhenti di Disetujui.
 * Beda dari Sendigs: semua aksi memeriksa hak, status, dan kepemilikan; qty dan nilai dibaca server dari rencana; rencana dikunci baris saat PR dibuat (tidak ada dua PR dari
 * satu rencana); nomor dikunci dan unik; dokumen divalidasi dan atomik dengan PR; alasan reject wajib; pembuat tidak memproses PR sendiri; tanpa SQL mentah.
 */
class PrAsset
{
    public const LABEL = ['menunggu_management' => 'Waiting Approval Management', 'ditolak' => 'Ditolak Management', 'disetujui' => 'Disetujui', 'dibatalkan' => 'Dibatalkan'];

    /** Dua tahap yang tampil di Progress PR; tahap 2 hanya informasi (modul Metode Pembelian belum ada). */
    public const STAGES = ['PR — Management', 'Metode Pembelian'];

    public const DOC_PREFIX = 'uploads/pr_asset/';

    public const DOC_TYPES = ['pdf', 'jpg', 'png', 'doc', 'docx', 'xls', 'xlsx'];

    public const MAX_PLANS = 500;

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function status(object $r): string
    {
        return match (true) {
            filled($r->closed_date ?? null) => 'dibatalkan',
            filled($r->tolak_by ?? null) => 'ditolak',
            filled($r->app_by ?? null) => 'disetujui',
            default => 'menunggu_management',
        };
    }

    /** @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>} */
    public static function progress(object $r): array
    {
        [$stage, $state, $text, $meta, $reason] = match (self::status($r)) {
            'dibatalkan' => [1, 'reject', 'Dibatalkan', '', trim((string) ($r->alasan_close ?? '')) ?: 'PR dibatalkan'],
            'ditolak' => [1, 'reject', 'Ditolak — Management', '', trim((string) ($r->alasan_tolak ?? '')) ?: 'Pengajuan ditolak'],
            'menunggu_management' => [1, 'active', 'Menunggu Approval — Management', 'Belum masuk metode pembelian', null],
            'disetujui' => [2, 'active', 'Menentukan Metode Pembelian', 'Belum masuk metode pembelian', null],
        };
        $stages = [];
        foreach (self::STAGES as $i => $name) {
            $no = $i + 1;
            $stages[] = ['no' => $no, 'name' => $name, 'state' => $no < $stage ? 'done' : ($no === $stage ? $state : 'pending')];
        }

        return PrMetode::progress(['stage' => $stage, 'state' => $state, 'text' => $text, 'meta' => $meta, 'reason' => $reason, 'stages' => $stages], $r, 'asset');
    }

    // ---- akses -----------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && Permissions::allows($user, 'approval_pr_asset_management', 'View');
    }

    public static function own(object $r): bool
    {
        return (int) $r->created_by === (int) Auth::id();
    }

    public static function canView(object $r): bool
    {
        return self::own($r) || self::superadmin() || self::approver();
    }

    /** Boleh tidaknya pengguna sekarang memutuskan (tanpa memeriksa hak menu Approve, yang dijaga controller). */
    public static function mayDecide(object $r): bool
    {
        return self::status($r) === 'menunggu_management' && (! self::own($r) || self::superadmin());
    }

    /** Boleh tidaknya pengguna sekarang membatalkan (tanpa memeriksa hak menu Hapus). */
    public static function mayCancel(object $r): bool
    {
        return self::status($r) === 'menunggu_management' && (self::own($r) || self::superadmin());
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    /** Satu baris per PR yang belum dibatalkan: header + barang + departemen + pembuat. */
    public static function listQuery(): Builder
    {
        return DB::table('pr_asset_header as h')->join('pr_asset_detail as d', 'd.id_pr_asset', '=', 'h.id')->join('ms_departemen as dp', 'dp.id', '=', 'h.id_dept')
            ->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')->whereNull('h.closed_date')->select(self::columns());
    }

    /** @return list<string> */
    private static function columns(): array
    {
        return ['h.id', 'h.no_pr', 'h.code_plan', 'h.id_asset_planning', 'h.id_dept', 'h.tgl_pr', 'h.dokumen_nama', 'h.app_by', 'h.app_date', 'h.catatan_app', 'h.tolak_by', 'h.tolak_date',
            'h.alasan_tolak', 'h.closed_by', 'h.closed_date', 'h.alasan_close', 'h.created_by', 'h.created_date', 'd.nm_barang', 'd.qty', 'd.nilai_pr', 'd.tgl_dibutuhkan', 'd.no_coa', 'd.nm_coa',
            'h.metode_pembelian', 'h.metode_date', ...KasbonPr::phaseSelect('asset'), 'dp.nama as dept_name', 'u.nm_lengkap as pembuat'];
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('h.no_pr', 'like', '%'.$v.'%')->orWhere('d.nm_barang', 'like', '%'.$v.'%')
            ->orWhere('dp.nama', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    /** Bentuk baris untuk layar (daftar, antrean, detail). */
    public static function rowView(object $r): array
    {
        $status = self::status($r);

        return ['id' => (int) $r->id, 'no_pr' => $r->no_pr, 'code_plan' => $r->code_plan, 'nm_barang' => $r->nm_barang, 'dept_name' => $r->dept_name, 'pembuat' => $r->pembuat,
            'tgl_pr' => $r->tgl_pr, 'created_date' => $r->created_date, 'tgl_dibutuhkan' => $r->tgl_dibutuhkan, 'qty' => (int) $r->qty, 'nilai_pr' => (string) (int) round((float) $r->nilai_pr),
            'no_coa' => $r->no_coa, 'nm_coa' => $r->nm_coa, 'dokumen_nama' => $r->dokumen_nama, 'status' => $status, 'status_label' => self::LABEL[$status],
            'progress' => self::progress($r), 'alasan_tolak' => $r->alasan_tolak, 'catatan_app' => $r->catatan_app];
    }

    /** Satu PR (termasuk yang dibatalkan) untuk detail dan cetak; 404 bila tidak ada, 403 bila pengguna tidak boleh melihat. */
    public static function find(int $id): object
    {
        $row = DB::table('pr_asset_header as h')->join('pr_asset_detail as d', 'd.id_pr_asset', '=', 'h.id')->join('ms_departemen as dp', 'dp.id', '=', 'h.id_dept')
            ->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')->where('h.id', $id)->select(self::columns())->first() ?? abort(404);
        abort_unless(self::canView($row), 403);

        return $row;
    }

    /**
     * Rencana asset yang dapat dibuatkan PR: Disetujui, belum dihapus, belum ber-PR. Terbaru dulu.
     *
     * @return list<array<string,mixed>>
     */
    public static function eligiblePlans(): array
    {
        return DB::table('asset_planning as a')->join('ms_departemen as d', 'd.id', '=', 'a.id_dept')->leftJoin('users as u', 'u.id_user', '=', 'a.app_mgmt_by')
            ->where('a.deleted', 'N')->where('a.phase', 'disetujui')->whereNull('a.no_pr')->orderByDesc('a.id')->limit(self::MAX_PLANS)
            ->get(['a.id', 'a.code_plan', 'a.nama_asset', 'd.nama as dept_name', 'a.tahun', 'a.bulan', 'a.coa', 'a.nm_coa', 'a.budget', 'a.qty', 'a.keterangan', 'u.nm_lengkap as approver', 'a.app_mgmt_date'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'code_plan' => $p->code_plan, 'nama_asset' => $p->nama_asset, 'dept_name' => $p->dept_name, 'periode' => AssetPlanning::BULAN[(int) $p->bulan - 1].' '.$p->tahun,
                'coa' => $p->coa, 'nm_coa' => $p->nm_coa, 'budget' => (string) (int) round((float) $p->budget), 'qty' => (int) $p->qty, 'keterangan' => (string) $p->keterangan,
                'approver' => $p->approver, 'approved_at' => $p->app_mgmt_date])->all();
    }

    // ---- penomoran --------------------------------------------------------------------------------------------------------------

    /** PRAyyNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_pr juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'PRA'.now()->format('y');
        $max = 0;
        foreach (DB::table('pr_asset_header')->where('no_pr', 'like', $stem.'%')->lockForUpdate()->pluck('no_pr') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 9999) {
            self::fail('nomor', 'Nomor PR Asset tahun ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    private static function tanggal(mixed $value): string
    {
        $tgl = (string) $value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) !== 1 || ! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
            self::fail('tgl_dibutuhkan', 'Tanggal dibutuhkan wajib diisi dengan tanggal yang valid.');
        }
        if ($tgl < now()->toDateString()) {
            self::fail('tgl_dibutuhkan', 'Tanggal dibutuhkan tidak boleh sebelum hari ini.');
        }

        return $tgl;
    }

    /** Simpan dokumen pendukung (wajib, satu berkas) di penyimpanan privat; pesan galat memakai kunci `dokumen`. */
    private static function storeDocument(mixed $file): array
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            self::fail('dokumen', 'Dokumen pendukung wajib diunggah.');
        }
        try {
            return QuotationFiles::store($file, false, self::DOC_PREFIX, self::DOC_TYPES);
        } catch (ValidationException $e) {
            self::fail('dokumen', (string) ($e->errors()['file'][0] ?? 'Dokumen pendukung tidak valid.'));
        }
    }

    /**
     * Buat PR dari satu rencana asset. Qty dan nilai dibaca dari rencana (bukan dari klien). Rencana dikunci baris dan diberi no_pr; dokumen disimpan lebih dulu
     * dan dibuang bila transaksi gagal.
     */
    public static function create(int $planId, mixed $tglDibutuhkan, mixed $file): object
    {
        $tgl = self::tanggal($tglDibutuhkan);
        $stored = self::storeDocument($file);
        try {
            return DB::transaction(function () use ($planId, $tgl, $stored) {
                $plan = DB::table('asset_planning')->where('id', $planId)->lockForUpdate()->first();
                if (! $plan || $plan->deleted === 'Y') {
                    self::fail('id_plan', 'Rencana asset tidak ditemukan.');
                }
                if ($plan->phase !== 'disetujui') {
                    self::fail('id_plan', 'Rencana asset '.$plan->code_plan.' belum disetujui sehingga belum dapat dibuatkan PR.');
                }
                if ($plan->no_pr !== null && $plan->no_pr !== '') {
                    self::fail('id_plan', 'Rencana asset '.$plan->code_plan.' sudah memiliki PR ('.$plan->no_pr.').');
                }
                $no = self::nextNumber();
                $now = now();
                $id = DB::table('pr_asset_header')->insertGetId(['no_pr' => $no, 'id_asset_planning' => $plan->id, 'code_plan' => $plan->code_plan, 'id_dept' => $plan->id_dept, 'tgl_pr' => $now->toDateString(),
                    'dokumen_path' => $stored['path'], 'dokumen_nama' => $stored['name'], 'created_by' => Auth::id(), 'created_date' => $now]);
                DB::table('pr_asset_detail')->insert(['id_pr_asset' => $id, 'id_barang' => $plan->code_plan, 'nm_barang' => $plan->nama_asset, 'no_coa' => $plan->coa, 'nm_coa' => $plan->nm_coa,
                    'qty' => $plan->qty, 'nilai_pr' => $plan->budget, 'tgl_dibutuhkan' => $tgl]);
                DB::table('asset_planning')->where('id', $plan->id)->update(['no_pr' => $no, 'updated_by' => Auth::id(), 'updated_date' => $now]);
                DB::table('asset_planning_log')->insert(['asset_planning_id' => $plan->id, 'aksi' => 'pr_dibuat', 'actor' => Auth::id(), 'date' => $now, 'note' => $no]);
                write_log('PR Asset', 'Tambah', 'Buat PR Asset '.$no.' dari rencana '.$plan->code_plan.' ('.$plan->nama_asset.')', ['new' => (array) DB::table('pr_asset_header')->where('id', $id)->first()], 'pr_asset_header', $id, $no);

                return (object) ['id' => $id, 'no_pr' => $no];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard([$stored]);
            throw $e;
        }
    }

    /** Lepas rencana dari PR (ditolak atau dibatalkan) supaya dapat dibuatkan PR lagi; dipanggil di dalam transaksi. */
    private static function releasePlan(object $header, string $note): void
    {
        $plan = DB::table('asset_planning')->where('id', $header->id_asset_planning)->lockForUpdate()->first();
        if ($plan && $plan->no_pr === $header->no_pr) {
            DB::table('asset_planning')->where('id', $plan->id)->update(['no_pr' => null, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            DB::table('asset_planning_log')->insert(['asset_planning_id' => $plan->id, 'aksi' => 'pr_dilepas', 'actor' => Auth::id(), 'date' => now(), 'note' => $header->no_pr.' — '.$note]);
        }
    }

    /** Keputusan Management. Setuju: PR Disetujui. Tolak: alasan wajib, rencana dilepas. Final; hanya saat menunggu, tidak oleh pembuat (kecuali Superadmin). */
    public static function decide(int $id, string $aksi, ?string $catatan): object
    {
        $catatan = trim((string) $catatan);
        if ($aksi === 'tolak' && $catatan === '') {
            self::fail('alasan', 'Alasan reject wajib diisi.');
        }
        if (mb_strlen($catatan) > 1000) {
            self::fail('alasan', 'Alasan maksimal 1000 karakter.');
        }

        return DB::transaction(function () use ($id, $aksi, $catatan) {
            $old = DB::table('pr_asset_header')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'PR Asset tidak ditemukan.');
            if (self::status($old) !== 'menunggu_management') {
                self::fail('id', 'PR '.$old->no_pr.' berstatus '.self::LABEL[self::status($old)].'; tidak berada pada tahap Management.');
            }
            if (self::own($old) && ! self::superadmin()) {
                self::fail('id', 'Anda tidak dapat memproses PR yang Anda buat sendiri.');
            }
            $now = now();
            $new = $aksi === 'setuju' ? ['app_by' => Auth::id(), 'app_date' => $now, 'catatan_app' => $catatan === '' ? null : $catatan]
                : ['tolak_by' => Auth::id(), 'tolak_date' => $now, 'alasan_tolak' => $catatan];
            DB::table('pr_asset_header')->where('id', $id)->update($new + ['updated_by' => Auth::id(), 'updated_date' => $now]);
            if ($aksi === 'tolak') {
                self::releasePlan($old, 'ditolak: '.$catatan);
            }
            $fresh = DB::table('pr_asset_header')->where('id', $id)->first();
            write_log('PR Asset', $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').'PR Asset '.$old->no_pr, ['old' => (array) $old, 'new' => (array) $fresh], 'pr_asset_header', $id, $old->no_pr);

            return $fresh;
        }, self::ATTEMPTS);
    }

    /** Batalkan PR yang masih menunggu approval (alasan wajib); rencana dilepas. Hanya pembuat atau Superadmin. */
    public static function cancel(int $id, ?string $alasan): object
    {
        $alasan = trim((string) $alasan);
        if ($alasan === '') {
            self::fail('alasan', 'Alasan pembatalan wajib diisi.');
        }
        if (mb_strlen($alasan) > 1000) {
            self::fail('alasan', 'Alasan maksimal 1000 karakter.');
        }

        return DB::transaction(function () use ($id, $alasan) {
            $old = DB::table('pr_asset_header')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'PR Asset tidak ditemukan.');
            abort_unless(self::own($old) || self::superadmin(), 403);
            if (self::status($old) !== 'menunggu_management') {
                self::fail('id', 'Hanya PR yang masih menunggu approval yang dapat dibatalkan (status: '.self::LABEL[self::status($old)].').');
            }
            $now = now();
            DB::table('pr_asset_header')->where('id', $id)->update(['closed_by' => Auth::id(), 'closed_date' => $now, 'alasan_close' => $alasan, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::releasePlan($old, 'dibatalkan: '.$alasan);
            write_log('PR Asset', 'Batal', 'Batalkan PR Asset '.$old->no_pr, ['old' => (array) $old, 'alasan' => $alasan], 'pr_asset_header', $id, $old->no_pr);

            return DB::table('pr_asset_header')->where('id', $id)->first();
        }, self::ATTEMPTS);
    }
}
