<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Input Transportasi (specs/docs-to-be/fr-nfr-transport.md, USULAN menunggu BA; asal perilaku: RE modul expense Sendigs, menu Input Transportasi / tr_transport).
 * Catatan perjalanan harian: berangkat (No. Polisi, KM Awal), pulang (keperluan, rute, bensin, tol, parkir, lainnya, KM Akhir, bukti), COA dari Master COA jenis Transport.
 * Catatan yang belum diajukan boleh diubah dan dihapus pemiliknya; setelah terikat ke Pengajuan Transportasi (id_pengajuan) terkunci sampai pengajuan dilepas.
 * Beda dari Sendigs: semua aksi memeriksa hak, pemilik, dan keterikatan; nominal dan KM divalidasi server dan total dihitung server; nomor dikunci dan unik;
 * bukti divalidasi dan privat; tanpa SQL mentah.
 */
class TransportInput
{
    public const STATUS_LABEL = ['baru' => 'Baru', 'diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];

    public const FILE_PREFIX = 'uploads/transport/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png'];

    public const COA_JENIS = 'Transport';

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- akses ------------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    public static function own(object|array $row): bool
    {
        $by = (int) (is_array($row) ? $row['created_by'] : $row->created_by);

        return $by === (int) Auth::id();
    }

    /** Pemilik dan Superadmin selalu; pemegang hak List Transportasi atau approver hanya untuk catatan yang sudah diajukan. */
    public static function canView(object|array $row): bool
    {
        $user = Auth::user();
        $bound = (is_array($row) ? $row['id_pengajuan'] : $row->id_pengajuan) !== null;

        return self::own($row) || self::superadmin() || ($bound && $user && (Permissions::allows($user, 'transport_list', 'View') || TransportPengajuan::approver()));
    }

    public static function editable(object|array $row): bool
    {
        return (is_array($row) ? $row['id_pengajuan'] : $row->id_pengajuan) === null;
    }

    public static function statusOf(?string $phase): string
    {
        return match ($phase) {
            null, 'dibatalkan' => 'baru',
            'disetujui' => 'disetujui',
            'ditolak' => 'ditolak',
            default => 'diajukan',
        };
    }

    // ---- validasi ---------------------------------------------------------------------------------------------------------------

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    private static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function text(array $in, string $key, string $label, int $max, bool $required): ?string
    {
        $v = $in[$key] ?? null;
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') {
            return $required ? self::fail($key, $label.' tidak boleh kosong.') : null;
        }
        if (mb_strlen($v) > $max) {
            self::fail($key, $label.' maksimal '.$max.' karakter.');
        }

        return $v;
    }

    private static function money(array $in, string $key, string $label): BigDecimal
    {
        $v = $in[$key] ?? null;
        $v = is_scalar($v) ? trim(str_replace(',', '', (string) $v)) : '';
        if ($v === '') {
            return BigDecimal::zero()->toScale(2);
        }
        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) !== 1) {
            self::fail($key, $label.' harus angka tidak negatif (maksimal 13 digit, 2 desimal).');
        }

        return self::dec($v)->toScale(2, RoundingMode::HalfUp);
    }

    private static function km(array $in, string $key, string $label): int
    {
        $v = $in[$key] ?? null;
        $v = is_scalar($v) ? trim(str_replace('.', '', (string) $v)) : '';
        if (preg_match('/^\d{1,7}$/', $v) !== 1) {
            self::fail($key, $label.' harus angka bulat tidak negatif (maksimal 7 digit).');
        }

        return (int) $v;
    }

    /**
     * COA yang boleh dipilih: nomor di Master COA jenis Transport yang ada di GL level 5.
     *
     * @return list<array{no:string,label:string}>
     */
    public static function coaOptions(string $q): array
    {
        $numbers = CoaExpense::numbers(self::COA_JENIS);
        if ($numbers === []) {
            return [];
        }
        $query = Coa::query()->whereIn('no_perkiraan', $numbers);
        foreach (preg_split('/\\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(fn ($z) => $z->where('no_perkiraan', 'like', $term.'%')->orWhere('nama', 'like', '%'.$term.'%'));
        }

        return $query->orderBy('no_perkiraan')->get(['no_perkiraan', 'nama'])->map(fn ($c) => ['no' => $c->no_perkiraan, 'label' => $c->no_perkiraan.' - '.$c->nama])->all();
    }

    private static function coaName(string $coa): string
    {
        if (! in_array($coa, CoaExpense::numbers(self::COA_JENIS), true)) {
            self::fail('coa', 'COA harus dipilih dari daftar COA jenis Transport (Master COA).');
        }
        try {
            $name = Coa::query()->where('no_perkiraan', $coa)->value('nama');
        } catch (QueryException $e) {
            report($e);
            self::fail('coa', PettyCash::COA_DOWN);
        }
        if ($name === null) {
            self::fail('coa', 'COA '.$coa.' tidak ditemukan di daftar COA (GL level 5).');
        }

        return (string) $name;
    }

    /** @return array<string,mixed> kolom siap simpan, total dihitung server */
    private static function head(array $in): array
    {
        $tgl = is_string($in['tgl_doc'] ?? null) ? $in['tgl_doc'] : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) !== 1 || ! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
            self::fail('tgl_doc', 'Tanggal wajib diisi dengan tanggal yang valid.');
        }
        if ($tgl > now()->toDateString()) {
            self::fail('tgl_doc', 'Tanggal tidak boleh lebih dari hari ini.');
        }
        $coa = is_string($in['coa'] ?? null) ? trim($in['coa']) : '';
        if ($coa === '') {
            self::fail('coa', 'COA wajib dipilih.');
        }
        $nopol = self::text($in, 'nopol', 'No. Polisi', 15, true);
        $awal = self::km($in, 'km_awal', 'KM Awal');
        // Isian blok Pulang opsional (21-12-2026). Kolomnya NOT NULL: teks kosong disimpan '', KM Akhir kosong disimpan 0.
        $pulang = trim((string) ($in['km_akhir'] ?? '')) !== '';
        $akhir = $pulang ? self::km($in, 'km_akhir', 'KM Akhir') : 0;
        if ($pulang && $akhir < $awal) {
            self::fail('km_akhir', 'KM Akhir tidak boleh lebih kecil dari KM Awal.');
        }
        $bensin = self::money($in, 'bensin', 'Bensin');
        $tol = self::money($in, 'tol', 'Tol');
        $parkir = self::money($in, 'parkir', 'Parkir');
        $lainnya = self::money($in, 'lainnya', 'Transport / Lain-Lain');
        $total = $bensin->plus($tol)->plus($parkir)->plus($lainnya);
        return ['tgl_doc' => $tgl, 'nopol' => $nopol, 'km_awal' => $awal, 'km_akhir' => $akhir,
            'rute' => (string) self::text($in, 'rute', 'Rute', 150, false),
            'keperluan' => (string) self::text($in, 'keperluan', 'Keperluan', 255, false), 'bensin' => (string) $bensin, 'tol' => (string) $tol, 'parkir' => (string) $parkir, 'lainnya' => (string) $lainnya,
            'total' => (string) $total, 'coa' => $coa, 'nm_coa' => self::coaName($coa), 'keterangan' => self::text($in, 'keterangan', 'Keterangan', 250, false)];
    }

    /** @return array{path:string,name:string,ext:string,size:int}|null */
    private static function storeFile(mixed $file): ?array
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }
        if (! $file->isValid()) {
            self::fail('bukti', 'Dokumen gagal diunggah. Coba lagi.');
        }
        try {
            return QuotationFiles::store($file, false, self::FILE_PREFIX, self::FILE_TYPES);
        } catch (ValidationException $e) {
            self::fail('bukti', (string) ($e->errors()['file'][0] ?? $e->errors()['bukti'][0] ?? 'Dokumen tidak valid.'));
        }
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------

    /** TD-YYYY-NNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_doc juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'TD-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('transport_input')->where('no_doc', 'like', $stem.'%')->lockForUpdate()->pluck('no_doc') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor transportasi tahun ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('transport_input as i')->leftJoin('users as u', 'u.id_user', '=', 'i.created_by')->leftJoin('transport_pengajuan as p', 'p.id', '=', 'i.id_pengajuan')
            ->select(['i.id', 'i.no_doc', 'i.tgl_doc', 'i.keperluan', 'i.nopol', 'i.total', 'i.created_by', 'i.id_pengajuan', 'u.nm_lengkap as nama', 'p.phase as p_phase', 'p.no_doc as p_no', 'p.tolak_alasan']);
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('i.no_doc', 'like', '%'.$v.'%')->orWhere('i.nopol', 'like', '%'.$v.'%')->orWhere('i.keperluan', 'like', '%'.$v.'%')
            ->orWhere('i.rute', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        $st = self::statusOf($r->p_phase);

        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'tgl_doc' => $r->tgl_doc, 'nama' => $r->nama, 'keperluan' => $r->keperluan, 'nopol' => $r->nopol, 'total' => self::plain($r->total),
            'status' => $st, 'status_label' => self::STATUS_LABEL[$st], 'pengajuan_no' => $r->p_no, 'tolak_alasan' => $st === 'ditolak' ? $r->tolak_alasan : null];
    }

    /**
     * Satu catatan lengkap untuk detail dan edit.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $r = DB::table('transport_input as i')->leftJoin('users as u', 'u.id_user', '=', 'i.created_by')->leftJoin('transport_pengajuan as p', 'p.id', '=', 'i.id_pengajuan')->where('i.id', $id)
            ->first(['i.*', 'u.nm_lengkap as nama', 'p.phase as p_phase', 'p.no_doc as p_no']) ?? abort(404);
        abort_unless(self::canView($r), 403);

        return self::view($r);
    }

    /** @return array<string,mixed> */
    public static function view(object $r): array
    {
        $st = self::statusOf($r->p_phase ?? null);
        $akhir = (int) $r->km_akhir ?: null; // 0 = belum diisi
        $km = $akhir === null ? 0 : $akhir - (int) $r->km_awal;

        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'tgl_doc' => $r->tgl_doc, 'nopol' => $r->nopol, 'km_awal' => (int) $r->km_awal, 'km_akhir' => $akhir, 'total_km' => $km,
            'rute' => $r->rute, 'keperluan' => $r->keperluan, 'bensin' => self::plain($r->bensin), 'tol' => self::plain($r->tol), 'parkir' => self::plain($r->parkir), 'lainnya' => self::plain($r->lainnya),
            'total' => self::plain($r->total), 'coa' => $r->coa, 'nm_coa' => $r->nm_coa, 'keterangan' => $r->keterangan, 'nama' => $r->nama ?? null, 'created_by' => (int) $r->created_by,
            'id_pengajuan' => $r->id_pengajuan ? (int) $r->id_pengajuan : null, 'pengajuan_no' => $r->p_no ?? null, 'status' => $st, 'status_label' => self::STATUS_LABEL[$st],
            'bukti' => $r->bukti_path === '' ? null : ['name' => $r->bukti_nama, 'href' => '/documents/transport/'.$r->id]];
    }

    private static function lockedRow(int $id): object
    {
        return DB::table('transport_input')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'Catatan transportasi tidak ditemukan.');
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    /** Buat catatan perjalanan. Bukti opsional; disimpan lebih dulu dan dibuang bila transaksi gagal. */
    public static function create(array $in, mixed $file): object
    {
        $data = self::head($in);
        $stored = self::storeFile($file);
        try {
            return DB::transaction(function () use ($data, $stored) {
                $no = self::nextNumber();
                $id = DB::table('transport_input')->insertGetId($data + ['no_doc' => $no, 'bukti_path' => $stored['path'] ?? '', 'bukti_nama' => $stored['name'] ?? '', 'created_by' => Auth::id(), 'created_date' => now()]);
                write_log('Transportasi', 'Tambah', 'Tambah input transportasi '.$no, ['new' => (array) DB::table('transport_input')->where('id', $id)->first()], 'transport_input', $id, $no);

                return (object) ['id' => $id, 'no_doc' => $no];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored ? [$stored] : []);
            throw $e;
        }
    }

    /** Ubah catatan yang belum terikat pengajuan (hanya pemilik atau Superadmin); bukti lama dipertahankan bila tidak ada berkas baru. */
    public static function update(int $id, array $in, mixed $file): object
    {
        $data = self::head($in);
        $stored = self::storeFile($file);
        try {
            $result = DB::transaction(function () use ($id, $data, $stored) {
                $old = self::lockedRow($id);
                if (! (self::own($old) || self::superadmin())) {
                    self::fail('id', 'Hanya pembuat catatan (atau Superadmin) yang dapat mengubahnya.');
                }
                if (! self::editable($old)) {
                    self::fail('id', 'Catatan ini sudah diajukan di Pengajuan Transportasi sehingga tidak bisa diubah.');
                }
                $set = $data + ['updated_by' => Auth::id(), 'updated_date' => now()];
                if ($stored) {
                    $set += ['bukti_path' => $stored['path'], 'bukti_nama' => $stored['name']];
                }
                DB::table('transport_input')->where('id', $id)->update($set);
                write_log('Transportasi', 'Edit', 'Ubah input transportasi '.$old->no_doc, ['old' => (array) $old, 'new' => (array) DB::table('transport_input')->where('id', $id)->first()], 'transport_input', $id, $old->no_doc);

                return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'stale' => $stored && $old->bukti_path !== '' ? [['path' => $old->bukti_path]] : []];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored ? [$stored] : []);
            throw $e;
        }
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Hapus catatan yang belum terikat pengajuan (hanya pemilik atau Superadmin); berkas bukti dibuang. */
    public static function delete(int $id): object
    {
        $result = DB::transaction(function () use ($id) {
            $old = self::lockedRow($id);
            if (! (self::own($old) || self::superadmin())) {
                self::fail('id', 'Hanya pembuat catatan (atau Superadmin) yang dapat menghapusnya.');
            }
            if (! self::editable($old)) {
                self::fail('id', 'Catatan ini sudah diajukan di Pengajuan Transportasi sehingga tidak bisa dihapus.');
            }
            DB::table('transport_input')->where('id', $id)->delete();
            write_log('Transportasi', 'Hapus', 'Hapus input transportasi '.$old->no_doc, ['old' => (array) $old], 'transport_input', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'stale' => $old->bukti_path !== '' ? [['path' => $old->bukti_path]] : []];
        }, self::ATTEMPTS);
        QuotationFiles::discard($result->stale);

        return $result;
    }
}
