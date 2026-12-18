<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transaksi (Pencatatan) Petty Cash (specs/docs-to-be/fr-nfr-expense-petty-cash.md, USULAN menunggu BA; asal perilaku: RE modul expense_petty_cash Sendigs, menu Transaksi Petty Cash).
 * Pencatatan = satu transaksi pengeluaran kas kecil milik satu master Petty Cash, berisi baris pengeluaran (COA dari detail master, bukti per baris). Pencatatan dibundel menjadi
 * Pelaporan mingguan (PelaporanPettyCash) yang di-approve satu tingkat; jurnal beban dibentuk saat approve.
 * Beda dari Sendigs: edit dan hapus hanya pencatatan draft yang belum masuk pelaporan, dikunci baris (Sendigs: save() menimpa pencatatan waiting/approved); COA harus ada di detail master;
 * total dihitung server; bukti privat, divalidasi, dan dibuang bila transaksi gagal (Sendigs: nama berkas dari klien dipakai mentah, folder publik); nomor dikunci dan unik; satu entitas tanpa company.
 */
class ExpensePettyCash
{
    public const MENU = 'petty_cash_transaksi';

    public const STATUS_LABEL = ['draft' => 'Draft', 'waiting' => 'Waiting Approval', 'approved' => 'Approved'];

    public const FILE_PREFIX = 'uploads/petty_cash/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'xls', 'xlsx'];

    public const MAX_FILES = 5;

    public const MAX_LINES = 100;

    public const MAX_JUMLAH = 9999;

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

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HalfUp);
    }

    public static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    // ---- master dan budget ------------------------------------------------------------------------------------------------------

    /** Master Petty Cash yang boleh dipilih: belum dihapus, punya detail COA. */
    public static function masters(): array
    {
        return PettyCash::base()->whereExists(function ($q) {
            $q->select(DB::raw(1))->from('ms_petty_cash_detail as d')->whereColumn('d.petty_cash_id', 'ms_petty_cash.id');
        })->orderBy('nama')->get(['id', 'nama', 'keterangan', 'total_budget'])->map(function ($m) {
            $info = self::budgetInfo((int) $m->id);

            return ['id' => (int) $m->id, 'nama' => $m->nama, 'keterangan' => $m->keterangan] + $info;
        })->all();
    }

    /** Baris detail master untuk pilihan COA pada form: COA, jenis pengeluaran, dan nama COA dari GL (kosong bila GL tak terjangkau). */
    public static function coaOf(int $masterId): array
    {
        $rows = DB::table('ms_petty_cash_detail')->where('petty_cash_id', $masterId)->orderBy('id')->get(['coa_code', 'jenis_pengeluaran']);
        try {
            $names = PettyCash::coaNames($rows->pluck('coa_code')->all());
        } catch (ValidationException) {
            $names = [];
        }

        return $rows->map(fn ($r) => ['coa_code' => $r->coa_code, 'jenis' => $r->jenis_pengeluaran, 'label' => $r->coa_code.' - '.($names[$r->coa_code] ?? $r->jenis_pengeluaran)])->all();
    }

    /**
     * Budget, terpakai, dan sisa master (imprest): terpakai = jumlah pencatatan yang belum ter-refill (refill dibayar). $exceptId dikeluarkan (form edit).
     *
     * @return array{budget:string,terpakai:string,sisa:string}
     */
    public static function budgetInfo(int $masterId, ?int $exceptId = null): array
    {
        $budget = self::dec(PettyCash::base()->where('id', $masterId)->value('total_budget') ?? 0);
        $used = DB::table('tr_expense_petty_cash as p')->where('p.id_petty_cash', $masterId)->when($exceptId, fn ($q, $v) => $q->where('p.id', '<>', $v))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('tr_pelaporan_petty_cash_detail as d')->join('petty_cash_refill as r', 'r.id_pelaporan', '=', 'd.id_pelaporan')
                    ->whereColumn('d.id_pencatatan', 'p.id')->where('r.status', 'paid');
            })->sum('p.grand_total');
        $used = self::dec($used);

        return ['budget' => self::plain($budget), 'terpakai' => self::plain($used), 'sisa' => self::plain($budget->minus($used))];
    }

    // ---- validasi ---------------------------------------------------------------------------------------------------------------

    private static function validDate(mixed $v): ?string
    {
        $v = is_string($v) ? $v : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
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

    /** Tanggal pencatatan: hari ini atau mundur sampai awal bulan berjalan; tanggal lama dokumen yang sedang diubah tetap diterima. */
    private static function tanggal(mixed $v, ?string $existing): string
    {
        $v = self::validDate($v) ?? self::fail('tanggal', 'Tanggal wajib diisi dengan tanggal yang valid.');
        if ($v === $existing) {
            return $v;
        }
        if ($v > today()->toDateString()) {
            self::fail('tanggal', 'Tanggal tidak boleh lebih dari hari ini.');
        }
        if ($v < today()->startOfMonth()->toDateString()) {
            self::fail('tanggal', 'Tanggal tidak boleh sebelum awal bulan berjalan.');
        }

        return $v;
    }

    /**
     * Baris pengeluaran; COA harus ada di detail master, total baris dan grand total dihitung server.
     *
     * @return array{lines:list<array<string,mixed>>,total:BigDecimal}
     */
    private static function lines(mixed $raw, int $masterId): array
    {
        if (! is_array($raw) || $raw === []) {
            self::fail('lines', 'Minimal satu baris pengeluaran wajib diisi.');
        }
        if (count($raw) > self::MAX_LINES) {
            self::fail('lines', 'Maksimal '.self::MAX_LINES.' baris pengeluaran.');
        }
        $allowed = DB::table('ms_petty_cash_detail')->where('petty_cash_id', $masterId)->pluck('coa_code')->map(fn ($c) => (string) $c)->all();
        $names = PettyCash::coaNames($allowed);
        $out = [];
        $total = BigDecimal::zero();
        foreach (array_values($raw) as $i => $l) {
            $n = $i + 1;
            $l = is_array($l) ? $l : [];
            $coa = is_string($l['coa_code'] ?? null) ? trim($l['coa_code']) : '';
            if ($coa === '' || ! in_array($coa, $allowed, true)) {
                self::fail('lines', "Baris {$n}: COA wajib dipilih dari daftar COA master petty cash.");
            }
            $nm = $names[$coa] ?? self::fail('lines', "Baris {$n}: COA {$coa} tidak ditemukan di daftar COA (GL level 5).");
            $pengeluaran = is_string($l['pengeluaran'] ?? null) ? trim($l['pengeluaran']) : '';
            if ($pengeluaran === '' || mb_strlen($pengeluaran) > 255) {
                self::fail('lines', "Baris {$n}: pengeluaran wajib diisi (maksimal 255 karakter).");
            }
            $spec = is_string($l['spesifikasi'] ?? null) ? trim($l['spesifikasi']) : '';
            if (mb_strlen($spec) > 255) {
                self::fail('lines', "Baris {$n}: spesifikasi maksimal 255 karakter.");
            }
            $jumlah = is_scalar($l['jumlah'] ?? null) ? trim((string) $l['jumlah']) : '';
            if (preg_match('/^\d{1,4}$/', $jumlah) !== 1 || (int) $jumlah < 1 || (int) $jumlah > self::MAX_JUMLAH) {
                self::fail('lines', "Baris {$n}: jumlah harus bilangan bulat 1 sampai ".self::MAX_JUMLAH.'.');
            }
            $nominal = is_scalar($l['nominal'] ?? null) ? trim(str_replace(',', '', (string) $l['nominal'])) : '';
            if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $nominal) !== 1 || ! self::dec($nominal)->isPositive()) {
                self::fail('lines', "Baris {$n}: nominal harus angka lebih besar dari 0 (maksimal 999.999.999, 2 desimal).");
            }
            $sum = self::dec($nominal)->toScale(2, RoundingMode::HalfUp)->multipliedBy($jumlah);
            $total = $total->plus($sum);
            $keep = is_array($l['keep'] ?? null) ? array_values(array_unique(array_map('intval', array_filter($l['keep'], 'is_scalar')))) : [];
            $out[] = ['coa_code' => $coa, 'nm_coa' => $nm, 'pengeluaran' => $pengeluaran, 'spesifikasi' => $spec === '' ? null : $spec, 'jumlah' => (int) $jumlah,
                'nominal' => self::money(self::dec($nominal)), 'total' => self::money($sum), 'keep' => $keep];
        }
        if ($total->isGreaterThan(BigDecimal::of('9999999999999999.99'))) {
            self::fail('lines', 'Total pencatatan terlalu besar.');
        }

        return ['lines' => $out, 'total' => $total];
    }

    /**
     * Simpan bukti per baris (maksimal MAX_FILES per baris) di penyimpanan privat; pesan galat memakai kunci `lines`.
     *
     * @param  array<int|string,mixed>  $files  indeks baris => berkas
     * @return array<int,list<array{path:string,name:string,ext:string,size:int}>>
     */
    private static function storeFiles(array $files, int $lineCount): array
    {
        $stored = [];
        try {
            foreach ($files as $idx => $set) {
                $set = is_array($set) ? $set : [$set];
                $set = array_values(array_filter($set, fn ($f) => $f instanceof UploadedFile));
                if ($set === []) {
                    continue;
                }
                if (! is_numeric($idx) || (int) $idx < 0 || (int) $idx >= $lineCount) {
                    self::fail('lines', 'Bukti dikirim untuk baris yang tidak ada.');
                }
                if (count($set) > self::MAX_FILES) {
                    self::fail('lines', 'Baris '.((int) $idx + 1).': maksimal '.self::MAX_FILES.' bukti.');
                }
                foreach ($set as $f) {
                    if (! $f->isValid()) {
                        self::fail('lines', 'Bukti gagal diunggah. Coba lagi.');
                    }
                    $stored[(int) $idx][] = QuotationFiles::store($f, false, self::FILE_PREFIX, self::FILE_TYPES);
                }
            }
        } catch (ValidationException $e) {
            self::discardAll($stored);
            self::fail('lines', (string) ($e->errors()['file'][0] ?? $e->errors()['lines'][0] ?? 'Bukti tidak valid.'));
        }

        return $stored;
    }

    /** @param array<int,list<array<string,mixed>>> $stored */
    private static function discardAll(array $stored): void
    {
        foreach ($stored as $set) {
            QuotationFiles::discard($set);
        }
    }

    /**
     * Setiap baris wajib punya bukti (lama yang dipertahankan atau baru), maksimal MAX_FILES.
     *
     * @param  list<array<string,mixed>>  $lines
     * @param  array<int,list<array<string,mixed>>>  $stored
     */
    private static function checkProof(array $lines, array $stored): void
    {
        foreach ($lines as $i => $l) {
            $count = count($l['keep']) + count($stored[$i] ?? []);
            if ($count === 0) {
                self::fail('lines', 'Baris '.($i + 1).': bukti (evidence) wajib dilampirkan.');
            }
            if ($count > self::MAX_FILES) {
                self::fail('lines', 'Baris '.($i + 1).': maksimal '.self::MAX_FILES.' bukti.');
            }
        }
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------

    /** PCP-YYYY-NNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_pencatatan juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'PCP-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('tr_expense_petty_cash')->where('no_pencatatan', 'like', $stem.'%')->lockForUpdate()->pluck('no_pencatatan') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 9999) {
            self::fail('nomor', 'Nomor pencatatan tahun ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    /** Pelaporan aktif (draft, waiting, approved) milik pencatatan, atau null. */
    private static function pelaporanSub(string $col = 'no_pelaporan'): string
    {
        return '(select pl.'.$col.' from tr_pelaporan_petty_cash_detail pd join tr_pelaporan_petty_cash pl on pl.id = pd.id_pelaporan where pd.id_pencatatan = p.id and pd.aktif_key is not null limit 1)';
    }

    /** Satu baris per pencatatan beserta master, nomor pelaporan aktif, dan penanda "sudah masuk pelaporan". */
    public static function listQuery(): Builder
    {
        return DB::table('tr_expense_petty_cash as p')->join('ms_petty_cash as m', 'm.id', '=', 'p.id_petty_cash')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')
            ->select(['p.id', 'p.no_pencatatan', 'p.tanggal', 'p.id_petty_cash', 'p.request_by', 'p.keterangan', 'p.grand_total', 'p.status', 'p.created_by', 'm.nama as master', 'u.nm_lengkap as nama',
                DB::raw(self::pelaporanSub().' as no_pelaporan'), DB::raw(self::pelaporanSub('id').' as pelaporan_id')]);
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('p.no_pencatatan', 'like', '%'.$v.'%')->orWhere('p.request_by', 'like', '%'.$v.'%')
            ->orWhere('p.keterangan', 'like', '%'.$v.'%')->orWhere('m.nama', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'no_pencatatan' => $r->no_pencatatan, 'no_pelaporan' => $r->no_pelaporan, 'pelaporan_id' => $r->pelaporan_id === null ? null : (int) $r->pelaporan_id, 'tanggal' => $r->tanggal, 'master' => $r->master, 'request_by' => $r->request_by,
            'keterangan' => $r->keterangan, 'grand_total' => self::plain($r->grand_total), 'status' => $r->status, 'status_label' => self::STATUS_LABEL[$r->status] ?? $r->status,
            'id_petty_cash' => (int) $r->id_petty_cash, 'dilaporkan' => $r->no_pelaporan !== null, 'created_by' => (int) $r->created_by];
    }

    /** Boleh diubah atau dihapus: draft dan belum masuk pelaporan aktif. */
    public static function editable(object|array $row): bool
    {
        $status = is_array($row) ? $row['status'] : $row->status;
        $laporan = is_array($row) ? ($row['no_pelaporan'] ?? null) : ($row->no_pelaporan ?? null);

        return $status === 'draft' && $laporan === null;
    }

    /**
     * Satu pencatatan lengkap untuk detail, edit, dan peninjauan: header, baris dengan bukti, pelaporan aktif.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $p = self::listQuery()->addSelect(['p.created_date', 'p.updated_date'])->where('p.id', $id)->first() ?? abort(404);
        $files = DB::table('tr_expense_petty_cash_evidence as e')->join('tr_expense_petty_cash_detail as d', 'd.id', '=', 'e.id_detail')->where('d.id_pencatatan', $id)->orderBy('e.id')
            ->get(['e.id', 'e.id_detail', 'e.nama_asli', 'e.file_type'])->groupBy('id_detail');
        $lines = DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->orderBy('urutan')->orderBy('id')->get()->map(fn ($l) => ['id' => (int) $l->id, 'coa_code' => $l->coa_code,
            'nm_coa' => $l->nm_coa, 'pengeluaran' => $l->pengeluaran, 'spesifikasi' => $l->spesifikasi, 'jumlah' => (int) $l->jumlah, 'nominal' => self::plain($l->nominal), 'total' => self::plain($l->total),
            'bukti' => ($files[$l->id] ?? collect())->map(fn ($f) => ['id' => (int) $f->id, 'name' => $f->nama_asli, 'href' => '/documents/petty_cash/'.$f->id, 'type' => $f->file_type])->values()->all()])->all();

        return self::rowView($p) + ['id_petty_cash' => (int) $p->id_petty_cash, 'nama' => $p->nama, 'created_date' => $p->created_date, 'lines' => $lines, 'budget' => self::budgetInfo((int) $p->id_petty_cash, $id)];
    }

    private static function log(string $aksi, string $desc, int $id, string $no, ?array $old = null, ?array $new = null): void
    {
        write_log('Transaksi Petty Cash', $aksi, $desc, ['old' => $old, 'new' => $new], 'tr_expense_petty_cash', $id, $no);
    }

    /** @param list<array<string,mixed>> $lines @param array<int,list<array<string,mixed>>> $stored @param list<int> $keepFiles */
    private static function insertLines(int $id, array $lines, array $stored, array $keepFiles, mixed $now): void
    {
        foreach ($lines as $i => $l) {
            $lineId = DB::table('tr_expense_petty_cash_detail')->insertGetId(['id_pencatatan' => $id, 'coa_code' => $l['coa_code'], 'nm_coa' => mb_substr($l['nm_coa'], 0, 255), 'pengeluaran' => $l['pengeluaran'],
                'spesifikasi' => $l['spesifikasi'], 'jumlah' => $l['jumlah'], 'nominal' => $l['nominal'], 'total' => $l['total'], 'urutan' => $i + 1]);
            foreach ($stored[$i] ?? [] as $f) {
                DB::table('tr_expense_petty_cash_evidence')->insert(['id_detail' => $lineId, 'nama_asli' => $f['name'], 'file_path' => $f['path'], 'file_type' => $f['ext'], 'file_size' => (int) $f['size'],
                    'created_by' => Auth::id(), 'created_date' => $now]);
            }
            foreach ($l['keep'] as $fid) {
                if (in_array($fid, $keepFiles, true)) {
                    DB::table('tr_expense_petty_cash_evidence')->where('id', $fid)->update(['id_detail' => $lineId]);
                }
            }
        }
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    /**
     * Buat pencatatan draft. Master harus ada; COA tiap baris dari detail master; total dihitung server; bukti disimpan lebih dulu dan dibuang bila transaksi gagal.
     *
     * @param  array<int|string,mixed>  $files  indeks baris => berkas bukti
     */
    public static function create(array $in, array $files): object
    {
        $masterId = is_scalar($in['id_petty_cash'] ?? null) ? (int) $in['id_petty_cash'] : 0;
        if ($masterId < 1 || ! PettyCash::base()->where('id', $masterId)->exists()) {
            self::fail('id_petty_cash', 'Master petty cash tidak ditemukan.');
        }
        $tgl = self::tanggal($in['tanggal'] ?? null, null);
        $by = self::text($in, 'request_by', 'Request By', 100, true);
        $ket = self::text($in, 'keterangan', 'Keterangan', 1000, false);
        $calc = self::lines($in['lines'] ?? null, $masterId);
        $stored = self::storeFiles($files, count($calc['lines']));
        try {
            self::checkProof($calc['lines'], $stored);

            return DB::transaction(function () use ($masterId, $tgl, $by, $ket, $calc, $stored) {
                PettyCash::base()->where('id', $masterId)->lockForUpdate()->first() ?? self::fail('id_petty_cash', 'Master petty cash tidak ditemukan.');
                $no = self::nextNumber();
                $now = now();
                $id = DB::table('tr_expense_petty_cash')->insertGetId(['no_pencatatan' => $no, 'tanggal' => $tgl, 'id_petty_cash' => $masterId, 'request_by' => $by, 'keterangan' => $ket,
                    'grand_total' => self::money($calc['total']), 'status' => 'draft', 'created_by' => Auth::id(), 'created_date' => $now]);
                self::insertLines($id, $calc['lines'], $stored, [], $now);
                self::log('Tambah', 'Tambah pencatatan petty cash '.$no, $id, $no, null, (array) DB::table('tr_expense_petty_cash')->where('id', $id)->first());

                return (object) ['id' => $id, 'no_pencatatan' => $no];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            self::discardAll($stored);
            throw $e;
        }
    }

    private static function lockedDraft(int $id, string $verb): object
    {
        $old = DB::table('tr_expense_petty_cash')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
        if (! (self::own($old) || self::superadmin())) {
            self::fail('id', 'Hanya pembuat pencatatan (atau Superadmin) yang dapat '.$verb.' pencatatan ini.');
        }
        $inReport = DB::table('tr_pelaporan_petty_cash_detail')->where('id_pencatatan', $id)->whereNotNull('aktif_key')->lockForUpdate()->exists();
        if ($old->status !== 'draft' || $inReport) {
            self::fail('id', 'Pencatatan ini sudah masuk pelaporan sehingga tidak bisa di'.($verb === 'mengubah' ? 'ubah' : 'hapus').'.');
        }

        return $old;
    }

    /**
     * Ubah pencatatan draft yang belum masuk pelaporan (hanya pembuat atau Superadmin); master tidak dapat diganti. Baris diganti utuh; bukti lama hanya yang dipertahankan.
     *
     * @param  array<int|string,mixed>  $files
     */
    public static function update(int $id, array $in, array $files): object
    {
        $masterId = (int) (DB::table('tr_expense_petty_cash')->where('id', $id)->value('id_petty_cash') ?? abort(404));
        $by = self::text($in, 'request_by', 'Request By', 100, true);
        $ket = self::text($in, 'keterangan', 'Keterangan', 1000, false);
        $calc = self::lines($in['lines'] ?? null, $masterId);
        $stored = self::storeFiles($files, count($calc['lines']));
        try {
            $result = DB::transaction(function () use ($id, $in, $by, $ket, $calc, $stored) {
                $old = self::lockedDraft($id, 'mengubah');
                $tgl = self::tanggal($in['tanggal'] ?? null, (string) $old->tanggal);
                $existing = DB::table('tr_expense_petty_cash_evidence as e')->join('tr_expense_petty_cash_detail as d', 'd.id', '=', 'e.id_detail')->where('d.id_pencatatan', $id)->lockForUpdate()
                    ->get(['e.id', 'e.file_path']);
                $owned = $existing->pluck('id')->map(fn ($i) => (int) $i)->all();
                $keepAll = [];
                foreach ($calc['lines'] as $i => $l) {
                    foreach ($l['keep'] as $fid) {
                        if (! in_array($fid, $owned, true) || in_array($fid, $keepAll, true)) {
                            self::fail('lines', 'Baris '.($i + 1).': bukti lama tidak valid.');
                        }
                        $keepAll[] = $fid;
                    }
                }
                self::checkProof($calc['lines'], $stored);
                $now = now();
                DB::table('tr_expense_petty_cash')->where('id', $id)->update(['tanggal' => $tgl, 'request_by' => $by, 'keterangan' => $ket, 'grand_total' => self::money($calc['total']),
                    'updated_by' => Auth::id(), 'updated_date' => $now]);
                $stale = $existing->filter(fn ($f) => ! in_array((int) $f->id, $keepAll, true));
                DB::table('tr_expense_petty_cash_evidence')->whereIn('id', $stale->pluck('id'))->delete();
                // bukti yang dipertahankan dipindah ke baris baru, baru baris lama dihapus (FK restrict)
                $detailIds = DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->pluck('id');
                self::insertLines($id, $calc['lines'], $stored, $keepAll, $now);
                DB::table('tr_expense_petty_cash_detail')->whereIn('id', $detailIds)->delete();
                self::log('Edit', 'Ubah pencatatan petty cash '.$old->no_pencatatan, $id, $old->no_pencatatan, (array) $old, (array) DB::table('tr_expense_petty_cash')->where('id', $id)->first());

                return (object) ['id' => $id, 'no_pencatatan' => $old->no_pencatatan, 'stale' => $stale->map(fn ($f) => ['path' => $f->file_path])->values()->all()];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            self::discardAll($stored);
            throw $e;
        }
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Hapus pencatatan draft yang belum pernah masuk pelaporan; bukti fisik dibuang setelah commit. */
    public static function delete(int $id): object
    {
        $result = DB::transaction(function () use ($id) {
            $old = self::lockedDraft($id, 'menghapus');
            if (DB::table('tr_pelaporan_petty_cash_detail')->where('id_pencatatan', $id)->exists()) {
                self::fail('id', 'Pencatatan ini pernah masuk pelaporan sehingga tidak bisa dihapus.');
            }
            $detailIds = DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->pluck('id');
            $files = DB::table('tr_expense_petty_cash_evidence')->whereIn('id_detail', $detailIds)->get(['file_path']);
            DB::table('tr_expense_petty_cash_evidence')->whereIn('id_detail', $detailIds)->delete();
            DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $id)->delete();
            DB::table('tr_expense_petty_cash')->where('id', $id)->delete();
            self::log('Hapus', 'Hapus pencatatan petty cash '.$old->no_pencatatan, $id, $old->no_pencatatan, (array) $old, null);

            return (object) ['no_pencatatan' => $old->no_pencatatan, 'stale' => $files->map(fn ($f) => ['path' => $f->file_path])->all()];
        }, self::ATTEMPTS);
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Pratinjau jurnal beban: Dr COA beban per baris, Cr COA kas kecil master (jurnal sebenarnya dibentuk saat Approve). */
    public static function jurnalPreview(array $lines, int $masterId): array
    {
        $kas = trim((string) (PettyCash::base()->where('id', $masterId)->value('coa_petty_cash') ?? '')) ?: PelaporanPettyCash::KAS_KECIL;
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($lines as $l) {
            $rows[] = ['coa' => $l['coa_code'], 'nm_coa' => $l['nm_coa'], 'debit' => self::plain($l['total']), 'kredit' => '0'];
            $total = $total->plus((string) $l['total']);
        }
        $rows[] = ['coa' => $kas, 'nm_coa' => (string) (PettyCash::coaNames([$kas])[$kas] ?? 'Kas Kecil'), 'debit' => '0', 'kredit' => self::plain($total)];

        return $rows;
    }
}
