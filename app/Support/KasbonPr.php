<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon dari PR, Approval Kasbon Finance, dan Approval Kasbon Management (specs/docs-to-be/fr-nfr-kasbon-pr.md, USULAN menunggu BA; asal perilaku: RE modul expense Sendigs, bagian Kasbon).
 * PR Departemen, Stok, atau Asset yang berstatus Disetujui dan bermetode Kasbon dijadikan kasbon: pengaju mengisi, Finance menyetujui dan memilih COA, lalu Management menyetujui;
 * kasbon yang disetujui berhenti di "Menunggu Request Payment" (modul hilir belum ada). Status disimpan eksplisit di kolom phase.
 * Beda dari Sendigs: semua aksi memeriksa hak, status, dan kepemilikan; nominal dihitung server dari item PR (qty dari PR, harga boleh diisi pengaju) dan lebih dari nilai PR wajib beralasan;
 * level 2 tidak bisa melompati level 1 dan pengaju tidak menyetujui kasbonnya sendiri (kecuali Superadmin); satu PR hanya satu kasbon aktif (ditolak boleh direvisi, dibatalkan melepas PR);
 * nomor dikunci dan unik; lampiran divalidasi dan privat; tanpa SQL mentah dan tanpa endpoint tulis generik.
 */
class KasbonPr
{
    public const PHASE_LABEL = [
        'menunggu_finance' => 'Waiting Approval Finance',
        'menunggu_management' => 'Waiting Approval Management',
        'disetujui' => 'Approved',
        'ditolak_finance' => 'Reject Finance',
        'ditolak_management' => 'Reject Management',
        'dibatalkan' => 'Dibatalkan',
    ];

    public const LOG_LABEL = [
        'ajukan' => 'Diajukan', 'ajukan_ulang' => 'Diajukan ulang', 'setuju_finance' => 'Disetujui Finance', 'setuju_management' => 'Disetujui Management',
        'tolak_finance' => 'Ditolak Finance', 'tolak_management' => 'Ditolak Management', 'batal' => 'Dibatalkan',
    ];

    /** Level approval: menu pemilik hak, tahap yang diputuskannya, dan tahap sesudah disetujui. */
    public const LEVELS = [
        'finance' => ['menu' => 'approval_kasbon_pr_finance', 'label' => 'Finance', 'phase' => 'menunggu_finance', 'next' => 'menunggu_management'],
        'management' => ['menu' => 'approval_kasbon_pr_management', 'label' => 'Management', 'phase' => 'menunggu_management', 'next' => 'disetujui'],
    ];

    public const FILE_PREFIX = 'uploads/kasbon_pr/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'doc', 'docx', 'xls', 'xlsx'];

    public const MAX_FILES = 2;

    public const COA_JENIS = 'Kasbon';

    public const LIST_LIMIT = 500;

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

    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && (Permissions::allows($user, self::LEVELS['finance']['menu'], 'View') || Permissions::allows($user, self::LEVELS['management']['menu'], 'View'));
    }

    public static function own(object|array $row): bool
    {
        $by = (int) (is_array($row) ? $row['created_by'] : $row->created_by);

        return $by === (int) Auth::id();
    }

    /** Kasbon sendiri, Superadmin, pemegang hak Kasbon List, atau approver boleh melihat. */
    public static function canView(object|array $row): bool
    {
        $user = Auth::user();

        return self::own($row) || self::superadmin() || ($user && Permissions::allows($user, 'kasbon_pr_list', 'View')) || self::approver() || RpSources::viewer();
    }

    public static function editable(string $phase): bool
    {
        return in_array($phase, ['menunggu_finance', 'ditolak_finance', 'ditolak_management'], true);
    }

    /** Boleh tidaknya pengguna sekarang memutuskan di level itu (hak menu Approve dijaga controller). */
    public static function mayDecide(object|array $row, string $level): bool
    {
        $phase = is_array($row) ? $row['phase'] : $row->phase;

        return $phase === self::LEVELS[$level]['phase'] && (! self::own($row) || self::superadmin());
    }

    // ---- sub-query untuk Progress PR ------------------------------------------------------------------------------------------------

    /**
     * Kolom kasbon aktif suatu PR untuk daftar PR (dipakai PrMetode::progress): phase, nomor, dan alasan tolak. Nilai null berarti kasbon belum dibuat.
     *
     * @return list<\Illuminate\Contracts\Database\Query\Expression>
     */
    public static function phaseSelect(string $jenis): array
    {
        abort_unless(isset(PrMetode::JENIS[$jenis]), 500);
        $sub = fn (string $col, string $alias) => DB::raw("(SELECT k.{$col} FROM kasbon_pr k WHERE k.jenis_pr = '{$jenis}' AND k.id_pr = h.id AND k.aktif_key IS NOT NULL LIMIT 1) as {$alias}");

        return [$sub('phase', 'kasbon_phase'), $sub('no_doc', 'kasbon_no'), $sub('tolak_alasan', 'kasbon_alasan')];
    }

    /** @return array{phase:string,no:string,alasan:?string}|null */
    public static function phaseFor(string $jenis, int $id): ?array
    {
        $k = DB::table('kasbon_pr')->where('jenis_pr', $jenis)->where('id_pr', $id)->whereNotNull('aktif_key')->first(['phase', 'no_doc', 'tolak_alasan']);

        return $k ? ['phase' => $k->phase, 'no' => $k->no_doc, 'alasan' => $k->tolak_alasan] : null;
    }

    // ---- PR sumber ------------------------------------------------------------------------------------------------------------------

    /** PR yang boleh dijadikan kasbon: Disetujui, belum ditutup, metode Kasbon, belum punya kasbon aktif. */
    public static function eligible(string $jenis): Builder
    {
        return PrMetode::eligible($jenis)->where('h.metode_pembelian', '2')->whereNotExists(function ($q) use ($jenis) {
            $q->select(DB::raw(1))->from('kasbon_pr as k')->where('k.jenis_pr', $jenis)->whereColumn('k.id_pr', 'h.id')->whereNotNull('k.aktif_key');
        });
    }

    /** Alasan PR tidak dapat dijadikan kasbon, atau null bila layak. Dipanggil setelah baris PR dikunci. */
    private static function ineligible(string $jenis, int $id): ?string
    {
        $row = PrMetode::base($jenis)->where('h.id', $id)->first();
        if (! $row) {
            return 'PR tidak ditemukan.';
        }
        if (! PrMetode::eligible($jenis)->where('h.id', $id)->exists()) {
            return 'PR '.$row->no_pr.' belum berstatus Disetujui atau sudah ditutup.';
        }
        if (PrMetode::code($row->metode_pembelian) !== '2') {
            return 'PR '.$row->no_pr.' tidak bermetode pembelian Kasbon.';
        }
        if ($active = DB::table('kasbon_pr')->where('jenis_pr', $jenis)->where('id_pr', $id)->whereNotNull('aktif_key')->value('no_doc')) {
            return 'PR '.$row->no_pr.' sudah memiliki kasbon ('.$active.').';
        }

        return null;
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HalfUp);
    }

    private static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /**
     * Item PR beserta qty dan harga acuan: Departemen memakai qty/harga revisi bila ada, Stok hanya barang yang disetujui, Asset satu baris (nilai PR dibagi qty).
     *
     * @return list<array{ref:int,nama:string,spec:?string,qty:string,unit:?string,harga:string}>
     */
    public static function prItems(string $jenis, int $id): array
    {
        $out = [];
        if ($jenis === 'departemen') {
            foreach (DB::table('pr_departemen_detail as d')->leftJoin('ms_satuan as s', 's.id', '=', 'd.id_satuan')->where('d.id_pr_departemen', $id)->orderBy('d.id')
                ->get(['d.id', 'd.nm_barang', 'd.spec', 'd.qty', 'd.harga', 'd.qty_rev', 'd.harga_rev', 's.code as unit']) as $r) {
                $out[] = ['ref' => (int) $r->id, 'nama' => (string) $r->nm_barang, 'spec' => $r->spec, 'qty' => self::money(self::dec($r->qty_rev ?? $r->qty)), 'unit' => $r->unit,
                    'harga' => self::money(self::dec($r->harga_rev ?? $r->harga))];
            }
        } elseif ($jenis === 'stok') {
            foreach (DB::table('pr_stok_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')
                ->where('d.id_pr_stok', $id)->where('d.status_app', 'Y')->orderBy('d.id')->get(['d.id', 'a.stock_name', 'a.spec', 'd.qty', 'd.harga', 'u.code as unit']) as $r) {
                $out[] = ['ref' => (int) $r->id, 'nama' => (string) $r->stock_name, 'spec' => $r->spec, 'qty' => self::money(self::dec($r->qty)), 'unit' => $r->unit, 'harga' => self::money(self::dec($r->harga))];
            }
        } else {
            foreach (DB::table('pr_asset_detail')->where('id_pr_asset', $id)->orderBy('id')->get(['id', 'nm_barang', 'qty', 'nilai_pr']) as $r) {
                $qty = self::dec($r->qty);
                $out[] = ['ref' => (int) $r->id, 'nama' => (string) $r->nm_barang, 'spec' => null, 'qty' => self::money($qty), 'unit' => 'Pcs',
                    'harga' => $qty->isPositive() ? (string) self::dec($r->nilai_pr)->dividedBy($qty, 2, RoundingMode::HalfUp) : self::money(self::dec($r->nilai_pr))];
            }
        }

        return $out;
    }

    /** @param list<array{ref:int,nama:string,spec:?string,qty:string,unit:?string,harga:string}> $items */
    private static function prValue(array $items): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($items as $i) {
            $sum = $sum->plus(self::dec($i['qty'])->multipliedBy(self::dec($i['harga']))->toScale(2, RoundingMode::HalfUp));
        }

        return $sum;
    }

    /**
     * PR yang dapat dipilih di form (daftar ringkas; item dimuat saat satu PR dipilih lewat prDetail()).
     *
     * @return list<array<string,mixed>>
     */
    public static function candidates(string $jenis): array
    {
        abort_unless(isset(PrMetode::JENIS[$jenis]), 422);

        return self::eligible($jenis)->orderByDesc('h.id')->limit(self::LIST_LIMIT)->get()
            ->map(fn ($r) => ['jenis' => $jenis, 'id' => (int) $r->id, 'key' => $jenis.':'.$r->id, 'no_pr' => $r->no_pr, 'departemen' => $r->departemen, 'pembuat' => $r->pembuat, 'tgl_pr' => $r->tgl_pr])->all();
    }

    /**
     * Isi form untuk satu PR: ringkasan, item dengan harga acuan, nilai PR, dan dokumen PR. Untuk PR yang sudah punya kasbon aktif milik $kasbonId (edit) tetap dilayani.
     *
     * @return array<string,mixed>
     */
    public static function prDetail(string $jenis, int $id, ?int $kasbonId = null): array
    {
        abort_unless(isset(PrMetode::JENIS[$jenis]), 404);
        $row = PrMetode::base($jenis)->where('h.id', $id)->first() ?? abort(404);
        $own = $kasbonId !== null && DB::table('kasbon_pr')->where('id', $kasbonId)->where('jenis_pr', $jenis)->where('id_pr', $id)->exists();
        abort_unless($own || self::eligible($jenis)->where('h.id', $id)->exists(), 404);
        $items = self::prItems($jenis, $id);

        return ['jenis' => $jenis, 'id' => $id, 'no_pr' => $row->no_pr, 'departemen' => $row->departemen, 'pembuat' => $row->pembuat, 'tgl_pr' => $row->tgl_pr, 'items' => $items,
            'nilai_pr' => self::money(self::prValue($items)), 'documents' => PrMetode::documents($jenis, [$id])[$id] ?? []];
    }

    // ---- validasi isian ---------------------------------------------------------------------------------------------------------------

    /** @return array{coa:?array{0:string,1:string},tgl:string,keperluan:string,keterangan:string,bank:string,no_rekening:string,nama_rekening:string,alasan_lebih:?string,harga:array<int|string,mixed>} */
    private static function head(array $in): array
    {
        $tgl = $in['tgl_doc'] ?? null;
        $tgl = is_string($tgl) ? $tgl : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) !== 1 || ! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
            self::fail('tgl_doc', 'Tanggal wajib diisi dengan tanggal yang valid.');
        }
        $text = function (string $key, string $label, int $max) use ($in): string {
            $v = $in[$key] ?? null;
            $v = is_string($v) ? trim($v) : '';
            if ($v === '') {
                self::fail($key, $label.' tidak boleh kosong.');
            }
            if (mb_strlen($v) > $max) {
                self::fail($key, $label.' maksimal '.$max.' karakter.');
            }

            return $v;
        };
        $lebih = $in['alasan_lebih'] ?? null;
        $lebih = is_string($lebih) ? trim($lebih) : '';
        if (mb_strlen($lebih) > 300) {
            self::fail('alasan_lebih', 'Alasan maksimal 300 karakter.');
        }
        $harga = $in['harga'] ?? [];
        if (! is_array($harga)) {
            self::fail('harga', 'Data harga tidak valid. Muat ulang halaman lalu coba lagi.');
        }

        $coa = is_string($in['coa'] ?? null) ? trim($in['coa']) : '';
        $coa = $coa === '' ? null : [$coa, self::coaName($coa)];

        return ['coa' => $coa, 'tgl' => $tgl, 'keperluan' => $text('keperluan', 'Keperluan', 255), 'keterangan' => $text('keterangan', 'Keterangan', 500), 'bank' => $text('bank', 'Bank', 100),
            'no_rekening' => $text('no_rekening', 'Nomor rekening', 50), 'nama_rekening' => $text('nama_rekening', 'Nama rekening', 100), 'alasan_lebih' => $lebih === '' ? null : $lebih, 'harga' => $harga];
    }

    /**
     * Baris kasbon dari item PR dan harga isian pengaju; qty selalu dari PR. Nominal di atas nilai PR wajib beralasan.
     *
     * @param  list<array{ref:int,nama:string,spec:?string,qty:string,unit:?string,harga:string}>  $items
     * @return array{lines:list<array<string,mixed>>,nominal:string,nilai:string,alasan:?string}
     */
    private static function lines(array $items, array $harga, ?string $alasanLebih): array
    {
        $lines = [];
        $nominal = BigDecimal::zero();
        foreach ($items as $i) {
            $raw = $harga[$i['ref']] ?? null;
            $raw = is_scalar($raw) ? trim(str_replace(',', '', (string) $raw)) : '';
            if (preg_match('/^\d{1,15}(\.\d{1,2})?$/', $raw) !== 1 || ! self::dec($raw)->isPositive()) {
                self::fail('harga', 'Harga satuan semua item harus diisi dengan angka lebih besar dari 0 (maksimal 15 digit, 2 desimal).');
            }
            $h = self::dec($raw)->toScale(2, RoundingMode::HalfUp);
            $total = self::dec($i['qty'])->multipliedBy($h)->toScale(2, RoundingMode::HalfUp);
            $nominal = $nominal->plus($total);
            $lines[] = ['ref_detail_id' => $i['ref'], 'nm_barang' => mb_substr($i['nama'], 0, 255), 'spec' => $i['spec'], 'qty' => $i['qty'], 'unit' => $i['unit'], 'harga' => (string) $h, 'total' => (string) $total];
        }
        $nilai = self::prValue($items);
        if ($nominal->isGreaterThan($nilai) && $alasanLebih === null) {
            self::fail('alasan_lebih', 'Nominal kasbon (Rp '.number_format((float) (string) $nominal, 0, ',', '.').') melebihi nilai PR (Rp '.number_format((float) (string) $nilai, 0, ',', '.').'); alasan wajib diisi.');
        }

        return ['lines' => $lines, 'nominal' => (string) $nominal, 'nilai' => (string) $nilai, 'alasan' => $nominal->isGreaterThan($nilai) ? $alasanLebih : null];
    }

    /**
     * Simpan dokumen kasbon (maksimal MAX_FILES, opsional) di penyimpanan privat; pesan galat memakai kunci `lampiran`.
     *
     * @param  list<mixed>  $files
     * @return list<array{path:string,name:string,ext:string,size:int}>
     */
    private static function storeFiles(array $files): array
    {
        $files = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile));
        if (count($files) > self::MAX_FILES) {
            self::fail('lampiran', 'Maksimal '.self::MAX_FILES.' dokumen.');
        }
        $stored = [];
        try {
            foreach ($files as $f) {
                if (! $f->isValid()) {
                    self::fail('lampiran', 'Dokumen gagal diunggah. Coba lagi.');
                }
                $stored[] = QuotationFiles::store($f, false, self::FILE_PREFIX, self::FILE_TYPES);
            }
        } catch (ValidationException $e) {
            QuotationFiles::discard($stored);
            self::fail('lampiran', (string) ($e->errors()['file'][0] ?? $e->errors()['lampiran'][0] ?? 'Dokumen tidak valid.'));
        }

        return $stored;
    }

    // ---- COA --------------------------------------------------------------------------------------------------------------------------

    /**
     * COA yang boleh dipilih Finance: nomor di Master COA jenis Kasbon yang ada di GL level 5.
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
            self::fail('coa', 'COA harus dipilih dari daftar COA jenis Kasbon (Master COA).');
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

    // ---- nomor ------------------------------------------------------------------------------------------------------------------------

    /** KS-YYYY-NNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_doc juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'KS-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('kasbon_pr')->where('no_doc', 'like', $stem.'%')->lockForUpdate()->pluck('no_doc') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor kasbon tahun ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------------

    /** Satu baris per kasbon yang belum dibatalkan, dengan nama pembuat dan departemen. */
    public static function listQuery(): Builder
    {
        return DB::table('kasbon_pr as k')->leftJoin('users as u', 'u.id_user', '=', 'k.created_by')->leftJoin('ms_departemen as d', 'd.id', '=', 'k.id_dept')
            ->where('k.phase', '<>', 'dibatalkan')
            ->select(['k.id', 'k.no_doc', 'k.jenis_pr', 'k.no_pr', 'k.tgl_doc', 'k.keperluan', 'k.keterangan', 'k.nominal', 'k.phase', 'k.created_by', 'k.created_date', 'k.app_management_date',
                'k.tolak_alasan', 'u.nm_lengkap as nama', 'd.nama as dept_name', self::laporanSelect()]);
    }

    /** Penanda "sudah dilaporkan" (No ER aktif). Tabel expense_lap bisa belum dimigrasi, jadi kolomnya hanya dibaca bila tabelnya ada. */
    private static function laporanSelect(): \Illuminate\Contracts\Database\Query\Expression
    {
        return Schema::hasTable('expense_lap')
            ? DB::raw('(SELECT e.no_doc FROM expense_lap e WHERE e.id_kasbon = k.id AND e.aktif_key IS NOT NULL LIMIT 1) as laporan_no')
            : DB::raw('NULL as laporan_no');
    }

    public static function queueQuery(string $level): Builder
    {
        return self::listQuery()->where('k.phase', self::LEVELS[$level]['phase']);
    }

    /** Riwayat satu level: kasbon yang pernah diputuskan di level itu (setuju atau tolak). */
    public static function historyQuery(string $level): Builder
    {
        return self::listQuery()->whereExists(function ($q) use ($level) {
            $q->select(DB::raw(1))->from('kasbon_pr_log as l')->whereColumn('l.id_kasbon', 'k.id')->whereIn('l.aksi', ['setuju_'.$level, 'tolak_'.$level]);
        });
    }

    public static function queueCount(string $level): int
    {
        return (int) self::queueQuery($level)->count();
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'jenis' => $r->jenis_pr, 'jenis_label' => PrMetode::JENIS[$r->jenis_pr]['label'] ?? $r->jenis_pr, 'no_pr' => $r->no_pr,
            'tgl_doc' => $r->tgl_doc, 'keperluan' => $r->keperluan, 'keterangan' => $r->keterangan, 'nominal' => self::plain($r->nominal), 'phase' => $r->phase,
            'phase_label' => self::PHASE_LABEL[$r->phase] ?? $r->phase, 'nama' => $r->nama, 'dept_name' => $r->dept_name, 'created_date' => $r->created_date,
            'approval_date' => $r->phase === 'disetujui' ? $r->app_management_date : null, 'tolak_alasan' => $r->tolak_alasan, 'laporan_no' => $r->laporan_no ?? null,
            'rp' => RpSources::stateFor(RpSources::KASBON_PR, (int) $r->id, $r->phase === 'disetujui')];
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('k.no_doc', 'like', '%'.$v.'%')->orWhere('k.no_pr', 'like', '%'.$v.'%')->orWhere('k.keperluan', 'like', '%'.$v.'%')
            ->orWhere('k.keterangan', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    /**
     * Satu kasbon lengkap (termasuk yang dibatalkan) untuk detail dan cetak: header, baris, lampiran, dokumen PR, riwayat, dan nama pelaku.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $k = DB::table('kasbon_pr as k')->leftJoin('users as u', 'u.id_user', '=', 'k.created_by')->leftJoin('ms_departemen as d', 'd.id', '=', 'k.id_dept')->where('k.id', $id)
            ->first(['k.*', 'u.nm_lengkap as nama', 'd.nama as dept_name']) ?? abort(404);
        abort_unless(self::canView($k), 403);
        $ids = array_values(array_filter([$k->created_by, $k->app_finance_by, $k->app_management_by, $k->tolak_by, $k->closed_by]));
        $log = DB::table('kasbon_pr_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.id_kasbon', $id)->orderBy('l.id')->get(['l.aksi', 'l.date', 'l.note', 'u.nm_lengkap as by_name'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'label' => self::LOG_LABEL[$l->aksi] ?? $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();

        return ['rp' => RpSources::stateFor(RpSources::KASBON_PR, (int) $k->id, $k->phase === 'disetujui'), 'id' => (int) $k->id, 'no_doc' => $k->no_doc, 'jenis' => $k->jenis_pr, 'jenis_label' => PrMetode::JENIS[$k->jenis_pr]['label'] ?? $k->jenis_pr, 'id_pr' => (int) $k->id_pr, 'no_pr' => $k->no_pr,
            'tgl_doc' => $k->tgl_doc, 'keperluan' => $k->keperluan, 'keterangan' => $k->keterangan, 'nominal' => self::plain($k->nominal), 'nilai_pr' => self::plain($k->nilai_pr),
            'alasan_lebih' => $k->alasan_lebih, 'bank' => $k->bank, 'no_rekening' => $k->no_rekening, 'nama_rekening' => $k->nama_rekening, 'coa' => $k->coa, 'nm_coa' => $k->nm_coa,
            'phase' => $k->phase, 'phase_label' => self::PHASE_LABEL[$k->phase] ?? $k->phase, 'nama' => $k->nama, 'dept_name' => $k->dept_name, 'created_by' => (int) $k->created_by,
            'created_date' => $k->created_date, 'app_finance_by' => $k->app_finance_by, 'app_finance_date' => $k->app_finance_date, 'catatan_finance' => $k->catatan_finance,
            'app_management_by' => $k->app_management_by, 'app_management_date' => $k->app_management_date, 'catatan_management' => $k->catatan_management, 'tolak_by' => $k->tolak_by,
            'tolak_date' => $k->tolak_date, 'tolak_alasan' => $k->tolak_alasan, 'closed_by' => $k->closed_by, 'closed_date' => $k->closed_date, 'alasan_close' => $k->alasan_close,
            'lines' => DB::table('kasbon_pr_detail')->where('id_kasbon', $id)->orderBy('id')->get(['id', 'ref_detail_id', 'nm_barang', 'spec', 'qty', 'unit', 'harga', 'total'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'ref' => (int) $l->ref_detail_id, 'nm_barang' => $l->nm_barang, 'spec' => $l->spec, 'qty' => self::plain($l->qty), 'unit' => $l->unit, 'harga' => self::plain($l->harga), 'total' => self::plain($l->total)])->all(),
            'lampiran' => DB::table('kasbon_pr_lampiran')->where('id_kasbon', $id)->orderBy('id')->get(['id', 'nama_file'])->map(fn ($l) => ['name' => $l->nama_file, 'href' => '/documents/kasbon_pr/'.$l->id, 'id' => (int) $l->id])->all(),
            'pr_documents' => PrMetode::documents($k->jenis_pr, [(int) $k->id_pr])[(int) $k->id_pr] ?? [], 'log' => $log,
            'people' => DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user')->all()];
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('kasbon_pr_log')->insert(['id_kasbon' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedRow(int $id): object
    {
        return DB::table('kasbon_pr')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'Kasbon tidak ditemukan.');
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------------

    /**
     * Buat kasbon dari satu PR. Server menurunkan PR, item, dan nominal; PR dikunci baris dan hanya satu kasbon aktif per PR. Dokumen disimpan lebih dulu dan dibuang bila transaksi gagal.
     *
     * @param  list<mixed>  $files
     */
    public static function create(array $in, array $files): object
    {
        $jenis = is_string($in['jenis_pr'] ?? null) ? $in['jenis_pr'] : '';
        $idPr = is_scalar($in['id_pr'] ?? null) ? (int) $in['id_pr'] : 0;
        if (! isset(PrMetode::JENIS[$jenis]) || $idPr < 1) {
            self::fail('id_pr', 'No. PR wajib dipilih terlebih dahulu.');
        }
        $head = self::head($in);
        $stored = self::storeFiles($files);
        try {
            return DB::transaction(function () use ($jenis, $idPr, $head, $stored) {
                $pr = DB::table(PrMetode::JENIS[$jenis]['table'])->where('id', $idPr)->lockForUpdate()->first() ?? self::fail('id_pr', 'PR tidak ditemukan.');
                if ($why = self::ineligible($jenis, $idPr)) {
                    self::fail('id_pr', $why);
                }
                $items = self::prItems($jenis, $idPr);
                if ($items === []) {
                    self::fail('id_pr', 'PR tidak memiliki item yang dapat dikasbonkan.');
                }
                $calc = self::lines($items, $head['harga'], $head['alasan_lebih']);
                $noPr = (string) PrMetode::base($jenis)->where('h.id', $idPr)->first()->no_pr;
                $dept = match ($jenis) {
                    'departemen' => $pr->id_departemen,
                    'asset' => $pr->id_dept,
                    default => null,
                };
                $no = self::nextNumber();
                $now = now();
                $id = DB::table('kasbon_pr')->insertGetId(['no_doc' => $no, 'jenis_pr' => $jenis, 'id_pr' => $idPr, 'no_pr' => $noPr, 'id_dept' => $dept, 'tgl_doc' => $head['tgl'], 'keperluan' => $head['keperluan'],
                    'keterangan' => $head['keterangan'], 'nominal' => $calc['nominal'], 'nilai_pr' => $calc['nilai'], 'alasan_lebih' => $calc['alasan'], 'bank' => $head['bank'], 'no_rekening' => $head['no_rekening'],
                    'nama_rekening' => $head['nama_rekening'], 'coa' => $head['coa'][0] ?? null, 'nm_coa' => $head['coa'][1] ?? null, 'phase' => 'menunggu_finance', 'aktif_key' => $jenis.':'.$idPr, 'created_by' => Auth::id(), 'created_date' => $now]);
                DB::table('kasbon_pr_detail')->insert(array_map(fn ($l) => ['id_kasbon' => $id] + $l, $calc['lines']));
                foreach ($stored as $f) {
                    DB::table('kasbon_pr_lampiran')->insert(['id_kasbon' => $id, 'nama_file' => $f['name'], 'file_path' => $f['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
                }
                self::log($id, 'ajukan');
                write_log('Kasbon PR', 'Tambah', 'Ajukan kasbon '.$no.' untuk PR '.$noPr, ['new' => (array) DB::table('kasbon_pr')->where('id', $id)->first()], 'kasbon_pr', $id, $no);

                return (object) ['id' => $id, 'no_doc' => $no];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored);
            throw $e;
        }
    }

    /**
     * Ubah kasbon yang masih menunggu Finance atau yang ditolak (hanya pembuat atau Superadmin); PR tidak dapat diganti. Kasbon ditolak diajukan ulang dari level 1:
     * persetujuan dan alasan tolak dibersihkan dari baris utama dan tetap ada di riwayat.
     *
     * @param  list<mixed>  $files
     * @param  list<mixed>  $keep  id lampiran lama yang dipertahankan
     */
    public static function update(int $id, array $in, array $files, array $keep): object
    {
        $head = self::head($in);
        $stored = self::storeFiles($files);
        try {
            $result = DB::transaction(function () use ($id, $head, $stored, $keep) {
                $old = self::lockedRow($id);
                if (! (self::own($old) || self::superadmin())) {
                    self::fail('id', 'Hanya pembuat kasbon (atau Superadmin) yang dapat mengubahnya.');
                }
                if (! self::editable($old->phase)) {
                    self::fail('id', 'Kasbon ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa diubah lagi.');
                }
                $existing = DB::table('kasbon_pr_lampiran')->where('id_kasbon', $id)->lockForUpdate()->get(['id', 'file_path']);
                $keepIds = array_values(array_intersect($existing->pluck('id')->map(fn ($i) => (int) $i)->all(), array_map('intval', array_filter($keep, 'is_scalar'))));
                if (count($keepIds) + count($stored) > self::MAX_FILES) {
                    self::fail('lampiran', 'Maksimal '.self::MAX_FILES.' dokumen.');
                }
                $calc = self::lines(self::prItems($old->jenis_pr, (int) $old->id_pr), $head['harga'], $head['alasan_lebih']);
                $now = now();
                $resubmit = $old->phase !== 'menunggu_finance';
                $set = ['tgl_doc' => $head['tgl'], 'keperluan' => $head['keperluan'], 'keterangan' => $head['keterangan'], 'nominal' => $calc['nominal'], 'nilai_pr' => $calc['nilai'],
                    'alasan_lebih' => $calc['alasan'], 'bank' => $head['bank'], 'no_rekening' => $head['no_rekening'], 'nama_rekening' => $head['nama_rekening'],
                    'coa' => $head['coa'][0] ?? null, 'nm_coa' => $head['coa'][1] ?? null, 'updated_by' => Auth::id(), 'updated_date' => $now];
                if ($resubmit) {
                    $set += ['phase' => 'menunggu_finance', 'app_finance_by' => null, 'app_finance_date' => null, 'catatan_finance' => null, 'app_management_by' => null,
                        'app_management_date' => null, 'catatan_management' => null, 'tolak_by' => null, 'tolak_date' => null, 'tolak_alasan' => null];
                }
                DB::table('kasbon_pr')->where('id', $id)->update($set);
                DB::table('kasbon_pr_detail')->where('id_kasbon', $id)->delete();
                DB::table('kasbon_pr_detail')->insert(array_map(fn ($l) => ['id_kasbon' => $id] + $l, $calc['lines']));
                $stale = $existing->filter(fn ($l) => ! in_array((int) $l->id, $keepIds, true));
                DB::table('kasbon_pr_lampiran')->whereIn('id', $stale->pluck('id'))->delete();
                foreach ($stored as $f) {
                    DB::table('kasbon_pr_lampiran')->insert(['id_kasbon' => $id, 'nama_file' => $f['name'], 'file_path' => $f['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
                }
                if ($resubmit) {
                    self::log($id, 'ajukan_ulang');
                }
                write_log('Kasbon PR', 'Edit', ($resubmit ? 'Revisi dan ajukan ulang ' : 'Ubah ').'kasbon '.$old->no_doc, ['old' => (array) $old, 'new' => (array) DB::table('kasbon_pr')->where('id', $id)->first()], 'kasbon_pr', $id, $old->no_doc);

                return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'resubmit' => $resubmit, 'stale' => $stale->map(fn ($l) => ['path' => $l->file_path])->values()->all()];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored);
            throw $e;
        }
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Batalkan kasbon (alasan wajib) yang masih menunggu Finance atau ditolak; PR dilepas sehingga dapat dibuatkan kasbon baru. Hanya pembuat atau Superadmin. */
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
            $old = self::lockedRow($id);
            if (! (self::own($old) || self::superadmin())) {
                self::fail('id', 'Hanya pembuat kasbon (atau Superadmin) yang dapat membatalkannya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Kasbon ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa dibatalkan.');
            }
            $now = now();
            DB::table('kasbon_pr')->where('id', $id)->update(['phase' => 'dibatalkan', 'aktif_key' => null, 'closed_by' => Auth::id(), 'closed_date' => $now, 'alasan_close' => $alasan,
                'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::log($id, 'batal', $alasan);
            write_log('Kasbon PR', 'Batal', 'Batalkan kasbon '.$old->no_doc, ['old' => (array) $old, 'alasan' => $alasan], 'kasbon_pr', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc];
        }, self::ATTEMPTS);
    }

    /**
     * Keputusan satu level. Setuju Finance wajib memilih COA (Master COA jenis Kasbon); Tolak wajib beralasan. Level 2 hanya untuk kasbon yang sudah lolos level 1;
     * pengaju tidak memutuskan kasbonnya sendiri kecuali Superadmin; keputusan final untuk tahap itu.
     *
     * @param  'setuju'|'tolak'  $aksi
     */
    public static function decide(int $id, string $level, string $aksi, array $in): object
    {
        $cfg = self::LEVELS[$level] ?? self::fail('level', 'Level approval tidak dikenal.');
        $note = is_string($in['catatan'] ?? null) ? trim($in['catatan']) : '';
        if (mb_strlen($note) > 1000) {
            self::fail('catatan', 'Catatan maksimal 1000 karakter.');
        }
        $coa = null;
        if ($aksi === 'tolak' && $note === '') {
            self::fail('alasan', 'Alasan tolak harus diisi.');
        }
        if ($aksi === 'setuju' && $level === 'finance') {
            $c = is_string($in['coa'] ?? null) ? trim($in['coa']) : '';
            if ($c === '') {
                self::fail('coa', 'COA kasbon harus dipilih Finance sebelum menyetujui.');
            }
            $coa = [$c, self::coaName($c)];
        }

        return DB::transaction(function () use ($id, $level, $aksi, $cfg, $note, $coa) {
            $old = self::lockedRow($id);
            if ($old->phase !== $cfg['phase']) {
                self::fail('id', 'Kasbon ini tidak sedang menunggu approval '.$cfg['label'].' (status: '.(self::PHASE_LABEL[$old->phase] ?? $old->phase).').');
            }
            if ((int) $old->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('id', 'Anda tidak dapat memutuskan kasbon yang Anda ajukan sendiri.');
            }
            $now = now();
            $by = Auth::id();
            if ($aksi === 'setuju') {
                $set = $level === 'finance' ? ['app_finance_by' => $by, 'app_finance_date' => $now, 'catatan_finance' => $note === '' ? null : $note, 'coa' => $coa[0], 'nm_coa' => $coa[1]]
                    : ['app_management_by' => $by, 'app_management_date' => $now, 'catatan_management' => $note === '' ? null : $note];
                $set += ['phase' => $cfg['next']];
            } else {
                $set = ['phase' => 'ditolak_'.$level, 'tolak_by' => $by, 'tolak_date' => $now, 'tolak_alasan' => $note];
            }
            DB::table('kasbon_pr')->where('id', $id)->update($set + ['updated_by' => $by, 'updated_date' => $now]);
            self::log($id, ($aksi === 'setuju' ? 'setuju_' : 'tolak_').$level, $aksi === 'tolak' ? $note : ($note === '' ? null : $note));
            write_log('Approval Kasbon '.$cfg['label'], $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').'kasbon '.$old->no_doc.' ('.$cfg['label'].')',
                ['old' => (array) $old, 'new' => (array) DB::table('kasbon_pr')->where('id', $id)->first()], 'kasbon_pr', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'phase' => $set['phase'], 'setuju' => $aksi === 'setuju'];
        }, self::ATTEMPTS);
    }
}
