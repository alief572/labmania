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
 * Laporan Expense (Direct Expense dan Expense Report dari Kasbon PR), Approval Expense Finance dan Approval Expense Management
 * (specs/docs-to-be/fr-nfr-expense-lap.md, USULAN menunggu BA; asal perilaku: RE modul expense Sendigs, halaman expense/index tab Laporan Expense).
 * Pengaju mengisi baris realisasi (COA per baris, bukti per baris), Finance menyetujui, lalu Management. Status disimpan eksplisit di kolom phase.
 * Beda dari Sendigs: semua aksi memeriksa hak, status, dan kepemilikan; total, total kasbon, dan selisih dihitung server (bukan dari klien);
 * level 2 tidak melompati level 1 dan pengaju tidak menyetujui dokumennya sendiri (kecuali Superadmin); satu kasbon hanya satu report aktif;
 * nomor dikunci dan unik; bukti divalidasi dan privat; tanpa SQL mentah dan tanpa endpoint tulis generik. Tanpa jurnal dan tanpa potong budget.
 */
class ExpenseLap
{
    public const PHASE_LABEL = [
        'menunggu_finance' => 'Menunggu Approval Finance',
        'menunggu_management' => 'Menunggu Approval Management',
        'disetujui' => 'Disetujui',
        'ditolak_finance' => 'Ditolak Finance',
        'ditolak_management' => 'Ditolak Management',
        'dibatalkan' => 'Dibatalkan',
    ];

    public const LOG_LABEL = [
        'ajukan' => 'Diajukan', 'ajukan_ulang' => 'Diajukan ulang', 'setuju_finance' => 'Disetujui Finance', 'setuju_management' => 'Disetujui Management',
        'tolak_finance' => 'Ditolak Finance', 'tolak_management' => 'Ditolak Management', 'batal' => 'Dibatalkan',
        'kirim_bukti' => 'Kirim bukti pengembalian', 'verifikasi' => 'Pengembalian diverifikasi', 'tolak_verifikasi' => 'Bukti pengembalian ditolak',
    ];

    public const JENIS_LABEL = ['direct' => 'Direct Expense', 'kasbon' => 'Expense Report'];

    /** Level approval: menu pemilik hak, tahap yang diputuskannya, dan tahap sesudah disetujui. */
    public const LEVELS = [
        'finance' => ['menu' => 'approval_expense_lap_finance', 'label' => 'Finance', 'phase' => 'menunggu_finance', 'next' => 'menunggu_management'],
        'management' => ['menu' => 'approval_expense_lap_management', 'label' => 'Management', 'phase' => 'menunggu_management', 'next' => 'disetujui'],
    ];

    public const FILE_PREFIX = 'uploads/expense_lap/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'doc', 'docx', 'xls', 'xlsx'];

    public const MAX_FILES = 2;

    public const MAX_LINES = 30;

    public const COA_JENIS = 'Expense';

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

    /** Dokumen sendiri, Superadmin, pemegang hak Expense List, atau approver boleh melihat. */
    public static function canView(object|array $row): bool
    {
        $user = Auth::user();

        return self::own($row) || self::superadmin() || ($user && (Permissions::allows($user, 'expense_lap_list', 'View') || Permissions::allows($user, ExpenseLapReturn::VERIFY_MENU, 'View'))) || self::approver() || RpSources::viewer();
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

    // ---- kasbon sumber ------------------------------------------------------------------------------------------------------------

    /** Kasbon PR yang boleh dilaporkan: Approved, milik pengaju (Superadmin semua), belum punya report aktif. */
    public static function kasbonQuery(): Builder
    {
        $q = DB::table('kasbon_pr as k')->where('k.phase', 'disetujui')->whereNotExists(function ($z) {
            $z->select(DB::raw(1))->from('expense_lap as e')->whereColumn('e.id_kasbon', 'k.id')->whereNotNull('e.aktif_key');
        });
        if (self::rpAktif()) {
            // Expense Report hanya dari kasbon yang sudah Dibayar lewat Request Payment dan Payment (Sendigs Expense.php:860-866).
            $q->whereExists(function ($z) {
                $z->select(DB::raw(1))->from('rp_pengajuan_detail as d')->join('rp_payment_dokumen as x', 'x.id_rp_pengajuan_detail', '=', 'd.id')->where('d.sumber', RpSources::KASBON_PR)->whereColumn('d.id_sumber', 'k.id');
            });
        }
        if (! self::superadmin()) {
            $q->where('k.created_by', Auth::id());
        }

        return $q;
    }

    /** Status Request Payment untuk Direct Expense (dibayar penuh) dan Expense Report kurang bayar (reimburse); null bila tidak ada pembayaran. */
    private static function rpState(string $phase, string $jenis, int $id, mixed $selisih): ?array
    {
        $payable = $jenis === 'direct' || self::dec($selisih)->isNegative();

        return $payable ? RpSources::stateFor($jenis === 'direct' ? RpSources::EXPENSE_DIRECT : RpSources::EXPENSE_REIMBURSE, $id, $phase === 'disetujui') : null;
    }

    /** Modul Request Payment dan Payment sudah terpasang: kasbon harus Dibayar dan approval Management menjurnal Expense Report. */
    private static function rpAktif(): bool
    {
        return Schema::hasTable('rp_payment_dokumen') && Schema::hasTable('tr_jurnal');
    }

    /** @return list<array<string,mixed>> */
    public static function kasbonOptions(): array
    {
        return self::kasbonQuery()->orderByDesc('k.id')->limit(self::LIST_LIMIT)->get(['k.id', 'k.no_doc', 'k.no_pr', 'k.keperluan', 'k.keterangan', 'k.nominal', 'k.tgl_doc'])
            ->map(fn ($k) => ['id' => (int) $k->id, 'no_doc' => $k->no_doc, 'no_pr' => $k->no_pr, 'keperluan' => $k->keperluan, 'keterangan' => $k->keterangan, 'nominal' => self::plain($k->nominal), 'tgl_doc' => $k->tgl_doc])->all();
    }

    /**
     * Isi awal form Expense Report: total kasbon dan baris kasbon sebagai usulan realisasi (qty dan harga boleh diubah pengaju). Untuk edit, kasbon milik dokumen itu tetap dilayani.
     *
     * @return array<string,mixed>
     */
    public static function kasbonDetail(int $id, ?int $expenseId = null): array
    {
        $own = $expenseId !== null && DB::table('expense_lap')->where('id', $expenseId)->where('id_kasbon', $id)->exists();
        $k = ($own ? DB::table('kasbon_pr as k')->where('k.id', $id) : self::kasbonQuery()->where('k.id', $id))->first(['k.id', 'k.no_doc', 'k.no_pr', 'k.keperluan', 'k.nominal', 'k.tgl_doc', 'k.bank', 'k.no_rekening', 'k.nama_rekening', 'k.coa', 'k.nm_coa']) ?? abort(404);

        return ['id' => (int) $k->id, 'no_doc' => $k->no_doc, 'no_pr' => $k->no_pr, 'keperluan' => $k->keperluan, 'nominal' => self::plain($k->nominal), 'tgl_doc' => $k->tgl_doc,
            'bank' => $k->bank, 'no_rekening' => $k->no_rekening, 'nama_rekening' => $k->nama_rekening, 'coa' => trim((string) $k->coa), 'nm_coa' => (string) $k->nm_coa,
            'terkunci' => self::terkunciSiap(),
            'lines' => array_map(fn ($l) => ['id_kasbon_detail' => $l['id'], 'deskripsi' => $l['deskripsi'], 'spesifikasi' => $l['spesifikasi'], 'qty' => self::plain($l['qty']), 'harga' => self::plain($l['harga']),
                'coa' => $l['coa'], 'nm_coa' => $l['nm_coa']], self::kasbonLines($id))];
    }

    /** Kolom item kasbon terkunci sudah dimigrasi; sebelum itu form tetap memakai baris bebas. */
    public static function terkunciSiap(): bool
    {
        return Schema::hasColumn('expense_lap_detail', 'id_kasbon_detail');
    }

    /**
     * Item kasbon sebagai baris Expense Report (ESP-FR-28). COA mengikuti Sendigs: COA item PR, lalu COA kasbon, lalu COA cadangan.
     *
     * @return list<array{id:int,deskripsi:string,spesifikasi:?string,qty:string,harga:string,coa:string,nm_coa:string}>
     */
    private static function kasbonLines(int $id): array
    {
        $k = DB::table('kasbon_pr')->where('id', $id)->first(['jenis_pr', 'coa']) ?? abort(404);
        $rows = DB::table('kasbon_pr_detail')->where('id_kasbon', $id)->orderBy('id')->get(['id', 'ref_detail_id', 'nm_barang', 'spec', 'qty', 'harga']);
        $item = self::itemCoa((string) $k->jenis_pr, $rows->pluck('ref_detail_id')->all());
        $cadangan = [trim((string) $k->coa), (string) config('labmania.expense_coa_cadangan', '1304-01-01')];
        $names = PettyCash::coaNames([...array_values($item), ...$cadangan]);

        return $rows->map(function ($l) use ($item, $cadangan, $names) {
            $pilihan = [$item[(int) $l->ref_detail_id] ?? '', ...$cadangan];
            $coa = collect($pilihan)->first(fn ($c) => $c !== '' && isset($names[$c])) ?? $cadangan[1];

            return ['id' => (int) $l->id, 'deskripsi' => (string) $l->nm_barang, 'spesifikasi' => $l->spec, 'qty' => (string) $l->qty, 'harga' => (string) $l->harga, 'coa' => $coa, 'nm_coa' => (string) ($names[$coa] ?? '')];
        })->all();
    }

    /** @param list<mixed> $refs  id baris PR sumber  @return array<int,string> id baris PR => nomor COA */
    private static function itemCoa(string $jenisPr, array $refs): array
    {
        if ($jenisPr === 'departemen' && Schema::hasTable('pr_departemen_detail')) {
            $ids = DB::table('pr_departemen_detail')->whereIn('id', $refs)->pluck('id_coa', 'id')->all();
            try {
                $numbers = Coa::query()->whereIn('id', array_values($ids))->pluck('no_perkiraan', 'id')->all();
            } catch (QueryException $e) {
                report($e);
                self::fail('lines', PettyCash::COA_DOWN);
            }

            return array_map(fn ($i) => trim((string) ($numbers[$i] ?? '')), $ids);
        }
        if ($jenisPr === 'stok' && Schema::hasTable('pr_stok_detail')) {
            return DB::table('pr_stok_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->whereIn('d.id', $refs)->pluck('a.no_coa', 'd.id')->map(fn ($c) => trim((string) $c))->all();
        }
        if ($jenisPr === 'asset' && Schema::hasTable('pr_asset_detail')) {
            return DB::table('pr_asset_detail')->whereIn('id', $refs)->pluck('no_coa', 'id')->map(fn ($c) => trim((string) $c))->all();
        }

        return [];
    }

    // ---- COA --------------------------------------------------------------------------------------------------------------------------

    /**
     * COA yang boleh dipilih pada baris: nomor di Master COA jenis Expense yang ada di GL level 5.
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
            self::fail('lines', 'COA harus dipilih dari daftar COA jenis Expense (Master COA).');
        }
        try {
            $name = Coa::query()->where('no_perkiraan', $coa)->value('nama');
        } catch (QueryException $e) {
            report($e);
            self::fail('lines', PettyCash::COA_DOWN);
        }
        if ($name === null) {
            self::fail('lines', 'COA '.$coa.' tidak ditemukan di daftar COA (GL level 5).');
        }

        return (string) $name;
    }

    // ---- validasi isian ---------------------------------------------------------------------------------------------------------------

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

    private static function validDate(mixed $v): ?string
    {
        $v = is_string($v) ? $v : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
    }

    /** @return array{tgl:string,informasi:string,bank:?string,no_rekening:?string,nama_rekening:?string,ket_selisih:?string} */
    private static function head(array $in): array
    {
        $tgl = self::validDate($in['tgl_doc'] ?? null) ?? self::fail('tgl_doc', 'Tanggal wajib diisi dengan tanggal yang valid.');

        return ['tgl' => $tgl, 'informasi' => self::text($in, 'informasi', 'Informasi', 250, true), 'bank' => self::text($in, 'bank', 'Bank', 100, false),
            'no_rekening' => self::text($in, 'no_rekening', 'Nomor rekening', 50, false), 'nama_rekening' => self::text($in, 'nama_rekening', 'Nama rekening', 100, false),
            'ket_selisih' => self::text($in, 'keterangan_selisih', 'Keterangan selisih', 300, false)];
    }

    /**
     * Baris realisasi dari isian pengaju; total baris dan total expense dihitung server. Baris bebas: COA wajib dari Master COA jenis Expense.
     * $kasbon diisi (hasil kasbonLines) untuk Expense Report yang terkunci: deskripsi, spesifikasi, COA, dan kasbon awal diambil dari server; qty atau harga boleh 0.
     *
     * @return array{lines:list<array<string,mixed>>,total:BigDecimal}
     */
    private static function lines(mixed $raw, ?array $kasbon = null): array
    {
        if (! is_array($raw) || $raw === []) {
            self::fail('lines', 'Minimal satu baris realisasi wajib diisi.');
        }
        if ($kasbon !== null && array_map(fn ($l) => is_array($l) ? (int) ($l['id_kasbon_detail'] ?? 0) : 0, array_values($raw)) !== array_column($kasbon, 'id')) {
            self::fail('lines', 'Baris Expense Report harus mengikuti item kasbon. Muat ulang halaman.');
        }
        if ($kasbon === null && count($raw) > self::MAX_LINES) {
            self::fail('lines', 'Maksimal '.self::MAX_LINES.' baris realisasi.');
        }
        $out = [];
        $total = BigDecimal::zero();
        $names = [];
        foreach (array_values($raw) as $i => $l) {
            $n = $i + 1;
            $l = is_array($l) ? $l : [];
            $tgl = self::validDate($l['tanggal'] ?? null) ?? self::fail('lines', "Baris {$n}: tanggal wajib diisi dengan tanggal yang valid.");
            $item = $kasbon[$i] ?? null;
            $desc = $item['deskripsi'] ?? (is_string($l['deskripsi'] ?? null) ? trim($l['deskripsi']) : '');
            if ($desc === '' || mb_strlen($desc) > 500) {
                self::fail('lines', "Baris {$n}: deskripsi wajib diisi (maksimal 500 karakter).");
            }
            $spek = $item ? $item['spesifikasi'] : (is_string($l['spesifikasi'] ?? null) ? trim($l['spesifikasi']) : null);
            if (! $item && mb_strlen((string) $spek) > 200) {
                self::fail('lines', "Baris {$n}: spesifikasi maksimal 200 karakter.");
            }
            $ket = is_string($l['keterangan'] ?? null) ? trim($l['keterangan']) : '';
            if (mb_strlen($ket) > 300) {
                self::fail('lines', "Baris {$n}: keterangan maksimal 300 karakter.");
            }
            $num = function (string $key, string $label) use ($l, $n, $item): BigDecimal {
                $v = $l[$key] ?? null;
                $v = is_scalar($v) ? trim(str_replace(',', '', (string) $v)) : '';
                if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) !== 1 || (! $item && ! self::dec($v)->isPositive())) {
                    self::fail('lines', "Baris {$n}: {$label} harus angka ".($item ? '0 atau lebih' : 'lebih besar dari 0').' (maksimal 13 digit, 2 desimal).');
                }

                return self::dec($v)->toScale(2, RoundingMode::HalfUp);
            };
            $qty = $num('qty', 'qty');
            $harga = $num('harga', 'harga');
            $sum = $qty->multipliedBy($harga)->toScale(2, RoundingMode::HalfUp);
            if ($item) {
                $coa = $item['coa'];
                $names[$coa] = $item['nm_coa'];
            } else {
                $coa = is_string($l['coa'] ?? null) ? trim($l['coa']) : '';
                if ($coa === '') {
                    self::fail('lines', "Baris {$n}: COA wajib dipilih.");
                }
                $names[$coa] ??= self::coaName($coa);
            }
            $total = $total->plus($sum);
            $keep = is_array($l['keep'] ?? null) ? array_values(array_unique(array_map('intval', array_filter($l['keep'], 'is_scalar')))) : [];
            $out[] = ['tanggal' => $tgl, 'deskripsi' => $desc, 'qty' => (string) $qty, 'harga' => (string) $harga, 'total' => (string) $sum, 'coa' => $coa, 'nm_coa' => $names[$coa],
                'keterangan' => $ket === '' ? null : $ket, 'keep' => $keep, 'spesifikasi' => (string) $spek === '' ? null : $spek,
                'id_kasbon_detail' => $item['id'] ?? null, 'kasbon_qty' => $item['qty'] ?? null, 'kasbon_harga' => $item['harga'] ?? null, 'kena_pph' => filter_var($l['kena_pph'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        }
        if (! $total->isPositive()) {
            self::fail('lines', 'Total realisasi harus lebih dari 0.');
        }
        if ($total->isGreaterThan(BigDecimal::of('9999999999999999.99'))) {
            self::fail('lines', 'Total expense terlalu besar.');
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

    // ---- nomor ------------------------------------------------------------------------------------------------------------------------

    /** ER-YYYY-NNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_doc juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'ER-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('expense_lap')->where('no_doc', 'like', $stem.'%')->lockForUpdate()->pluck('no_doc') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor expense tahun ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------------

    /** Satu baris per dokumen yang belum dibatalkan, dengan nama pemohon dan penyetuju. */
    public static function listQuery(): Builder
    {
        return DB::table('expense_lap as e')->leftJoin('users as u', 'u.id_user', '=', 'e.created_by')->leftJoin('users as am', 'am.id_user', '=', 'e.app_management_by')
            ->leftJoin('users as af', 'af.id_user', '=', 'e.app_finance_by')->where('e.phase', '<>', 'dibatalkan')
            ->select(['e.id', 'e.no_doc', 'e.jenis', 'e.no_kasbon', 'e.tgl_doc', 'e.informasi', 'e.total_expense', 'e.selisih', 'e.phase', 'e.created_by', 'e.created_date', 'e.app_management_date',
                'e.tolak_alasan', 'u.nm_lengkap as nama', 'am.nm_lengkap as approver_management', 'af.nm_lengkap as approver_finance'])
            ->when(ExpenseLapReturn::ready(), fn ($q) => $q->addSelect('e.kembali_status'));
    }

    /** Sub-tab Lebih Expense (ESP-FR-24): status Request Payment diturunkan, sama dengan RpSources::state. */
    public const LEBIH_SUB = ['belum', 'proses', 'selesai'];

    /** Expense Report Kasbon PR disetujui yang expense-nya melebihi kasbon, per tahap pembayaran. */
    public static function lebihQuery(string $sub): Builder
    {
        $q = self::listQuery()->where('e.jenis', 'kasbon')->where('e.phase', 'disetujui')->where('e.selisih', '<', 0);
        if (! Schema::hasTable('rp_pengajuan_detail')) {
            return $sub === 'belum' ? $q : $q->whereRaw('1 = 0');
        }
        $active = fn ($z) => $z->selectRaw('1')->from('rp_pengajuan_detail as d')->whereColumn('d.id_sumber', 'e.id')->where('d.sumber', RpSources::EXPENSE_REIMBURSE)->where('d.keputusan', '<>', 'ditolak');
        if ($sub === 'belum') {
            return $q->whereNotExists($active);
        }
        if (! Schema::hasTable('rp_payment_dokumen')) {
            return $sub === 'proses' ? $q->whereExists($active) : $q->whereRaw('1 = 0');
        }
        $paid = fn ($z) => $active($z)->join('rp_payment_dokumen as x', 'x.id_rp_pengajuan_detail', '=', 'd.id');

        return $sub === 'selesai' ? $q->whereExists($paid) : $q->whereExists($active)->whereNotExists($paid);
    }

    public static function queueQuery(string $level): Builder
    {
        return self::listQuery()->where('e.phase', self::LEVELS[$level]['phase']);
    }

    /** Riwayat satu level: dokumen yang pernah diputuskan di level itu (setuju atau tolak). */
    public static function historyQuery(string $level): Builder
    {
        return self::listQuery()->whereExists(function ($q) use ($level) {
            $q->select(DB::raw(1))->from('expense_lap_log as l')->whereColumn('l.id_expense', 'e.id')->whereIn('l.aksi', ['setuju_'.$level, 'tolak_'.$level]);
        });
    }

    public static function queueCount(string $level): int
    {
        return (int) self::queueQuery($level)->count();
    }

    /** Teks tindak lanjut selisih untuk dokumen yang sudah disetujui. */
    private static function selisihNote(string $phase, mixed $selisih, ?string $kembali = null): ?string
    {
        if ($phase !== 'disetujui') {
            return null;
        }
        $s = self::dec($selisih);

        if ($s->isPositive() && $kembali !== null) {
            return $kembali === 'selesai' ? 'Sudah Dikembalikan' : 'Menunggu Verifikasi Pengembalian';
        }

        return $s->isPositive() ? 'Menunggu Pengembalian' : ($s->isNegative() ? 'Menunggu Reimburse' : null);
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'jenis' => $r->jenis, 'jenis_label' => self::JENIS_LABEL[$r->jenis] ?? $r->jenis, 'no_kasbon' => $r->no_kasbon, 'tgl_doc' => $r->tgl_doc,
            'informasi' => $r->informasi, 'total_expense' => self::plain($r->total_expense), 'selisih' => self::plain($r->selisih), 'phase' => $r->phase,
            'phase_label' => self::PHASE_LABEL[$r->phase] ?? $r->phase, 'selisih_note' => self::selisihNote($r->phase, $r->selisih, $r->kembali_status ?? null), 'rp' => self::rpState($r->phase, $r->jenis, (int) $r->id, $r->selisih), 'nama' => $r->nama,
            'approver' => $r->approver_management ?: $r->approver_finance, 'approval_date' => $r->phase === 'disetujui' ? $r->app_management_date : null, 'tolak_alasan' => $r->tolak_alasan];
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('e.no_doc', 'like', '%'.$v.'%')->orWhere('e.no_kasbon', 'like', '%'.$v.'%')->orWhere('e.informasi', 'like', '%'.$v.'%')
            ->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    /**
     * Satu dokumen lengkap (termasuk yang dibatalkan) untuk detail, edit, dan cetak: header, baris dengan bukti, riwayat, dan nama pelaku.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $e = DB::table('expense_lap as e')->leftJoin('users as u', 'u.id_user', '=', 'e.created_by')->where('e.id', $id)->first(['e.*', 'u.nm_lengkap as nama']) ?? abort(404);
        abort_unless(self::canView($e), 403);
        $ids = array_values(array_filter([$e->created_by, $e->app_finance_by, $e->app_management_by, $e->tolak_by, $e->closed_by]));
        $log = DB::table('expense_lap_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.id_expense', $id)->orderBy('l.id')->get(['l.aksi', 'l.date', 'l.note', 'u.nm_lengkap as by_name'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'label' => self::LOG_LABEL[$l->aksi] ?? $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();
        $files = DB::table('expense_lap_lampiran')->where('id_expense', $id)->orderBy('id')->get(['id', 'id_detail', 'nama_file'])->groupBy('id_detail');
        $lines = DB::table('expense_lap_detail')->where('id_expense', $id)->orderBy('id')->get()->map(fn ($l) => ['id' => (int) $l->id, 'tanggal' => $l->tanggal, 'deskripsi' => $l->deskripsi,
            'qty' => self::plain($l->qty), 'harga' => self::plain($l->harga), 'total' => self::plain($l->total), 'coa' => $l->coa, 'nm_coa' => $l->nm_coa, 'keterangan' => $l->keterangan,
            'kena_pph' => (bool) ($l->kena_pph ?? false), 'nilai_pph' => self::plain($l->nilai_pph ?? 0), 'spesifikasi' => $l->spesifikasi ?? null, 'id_kasbon_detail' => isset($l->id_kasbon_detail) ? (int) $l->id_kasbon_detail : null,
            'kasbon_qty' => isset($l->kasbon_qty) ? self::plain($l->kasbon_qty) : null, 'kasbon_harga' => isset($l->kasbon_harga) ? self::plain($l->kasbon_harga) : null,
            'bukti' => ($files[$l->id] ?? collect())->map(fn ($f) => ['id' => (int) $f->id, 'name' => $f->nama_file, 'href' => '/documents/expense_lap/'.$f->id])->values()->all()])->all();

        return ['id' => (int) $e->id, 'no_doc' => $e->no_doc, 'jenis' => $e->jenis, 'jenis_label' => self::JENIS_LABEL[$e->jenis] ?? $e->jenis, 'id_kasbon' => $e->id_kasbon ? (int) $e->id_kasbon : null,
            'no_kasbon' => $e->no_kasbon, 'tgl_doc' => $e->tgl_doc, 'informasi' => $e->informasi, 'bank' => $e->bank, 'no_rekening' => $e->no_rekening, 'nama_rekening' => $e->nama_rekening,
            'ppn' => self::plain($e->ppn ?? 0), 'pph' => self::plain($e->pph ?? 0), 'pph_jenis' => (string) ($e->pph_jenis ?? '23'), 'total_kasbon' => self::plain($e->total_kasbon), 'total_expense' => self::plain($e->total_expense), 'selisih' => self::plain($e->selisih), 'keterangan_selisih' => $e->keterangan_selisih,
            'selisih_note' => self::selisihNote($e->phase, $e->selisih, $e->kembali_status ?? null), 'rp' => self::rpState($e->phase, $e->jenis, (int) $e->id, $e->selisih), 'phase' => $e->phase, 'phase_label' => self::PHASE_LABEL[$e->phase] ?? $e->phase, 'nama' => $e->nama,
            'created_by' => (int) $e->created_by, 'created_date' => $e->created_date, 'app_finance_by' => $e->app_finance_by, 'app_finance_date' => $e->app_finance_date,
            'catatan_finance' => $e->catatan_finance, 'app_management_by' => $e->app_management_by, 'app_management_date' => $e->app_management_date, 'catatan_management' => $e->catatan_management,
            'tolak_by' => $e->tolak_by, 'tolak_date' => $e->tolak_date, 'tolak_alasan' => $e->tolak_alasan, 'closed_by' => $e->closed_by, 'closed_date' => $e->closed_date,
            'alasan_close' => $e->alasan_close, 'lines' => $lines, 'log' => $log, 'people' => DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user')->all()];
    }

    /** @param array{ppn:BigDecimal,pph:BigDecimal,jenis:string} $p */
    private static function kolomPajak(array $p): array
    {
        return self::pajakSiap() ? ['ppn' => self::money($p['ppn']), 'pph' => self::money($p['pph']), 'pph_jenis' => $p['jenis']] : [];
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('expense_lap_log')->insert(['id_expense' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedRow(int $id): object
    {
        return DB::table('expense_lap')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'Dokumen expense tidak ditemukan.');
    }

    /** Kolom pajak sudah dimigrasi; sebelum itu isian PPN/PPh ditolak, bukan dibuang diam-diam. */
    public static function pajakSiap(): bool
    {
        return Schema::hasColumn('expense_lap', 'ppn');
    }

    /**
     * Pajak dan pembagian PPh ke baris. $lines dilengkapi kena_pph dan nilai_pph.
     *
     * @param  list<array<string,mixed>>  $lines
     * @return array{0:array{ppn:BigDecimal,pph:BigDecimal,jenis:string},1:list<array<string,mixed>>}
     */
    private static function pajak(array $in, array $lines, BigDecimal $total): array
    {
        $p = ExpensePajak::baca($in);
        if (($p['ppn']->isPositive() || $p['pph']->isPositive()) && ! self::pajakSiap()) {
            self::fail('ppn', 'PPN dan PPh belum bisa disimpan: migrasi database belum dijalankan.');
        }
        if ($p['pph']->isGreaterThan($total)) {
            self::fail('pph', 'PPh tidak boleh lebih besar dari total realisasi.');
        }
        $bagi = ExpensePajak::alokasi(array_column($lines, 'total'), array_column($lines, 'kena_pph'), $p['pph']);

        return [$p, array_map(fn ($l, $pph) => $l + ['nilai_pph' => $pph], $lines, $bagi)];
    }

    /** Selisih (kasbon dikurangi expense) dan keterangannya; keterangan wajib bila ada selisih pada Expense Report. */
    private static function selisihOf(string $jenis, BigDecimal $kasbon, BigDecimal $total, ?string $ket): array
    {
        if ($jenis === 'direct') {
            return [BigDecimal::zero(), null];
        }
        $selisih = $kasbon->minus($total);
        if (! $selisih->isZero() && $ket === null) {
            self::fail('keterangan_selisih', $selisih->isPositive() ? 'Keterangan wajib diisi karena ada kelebihan kasbon yang harus dikembalikan.' : 'Keterangan wajib diisi karena expense melebihi kasbon.');
        }

        return [$selisih, $selisih->isZero() ? null : $ket];
    }

    /**
     * Pastikan setiap baris Expense Report memiliki bukti (lama yang dipertahankan atau baru) dan jumlahnya tidak melebihi batas.
     *
     * @param  list<array<string,mixed>>  $lines
     * @param  array<int,list<array<string,mixed>>>  $stored
     */
    private static function checkProof(string $jenis, array $lines, array $stored): void
    {
        foreach ($lines as $i => $l) {
            $count = count($l['keep']) + count($stored[$i] ?? []);
            if ($count > self::MAX_FILES) {
                self::fail('lines', 'Baris '.($i + 1).': maksimal '.self::MAX_FILES.' bukti.');
            }
            if ($jenis === 'kasbon' && $count === 0 && self::dec($l['total'])->isPositive()) {
                self::fail('lines', 'Baris '.($i + 1).': bukti wajib dilampirkan pada Expense Report.');
            }
        }
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------------

    /**
     * Buat dokumen expense. jenis=direct tanpa kasbon; jenis=kasbon dari kasbon PR Approved milik pengaju (dikunci, satu report aktif per kasbon).
     * Server menghitung total, total kasbon, dan selisih. Bukti disimpan lebih dulu dan dibuang bila transaksi gagal.
     *
     * @param  array<int|string,mixed>  $files  indeks baris => berkas bukti
     */
    public static function create(array $in, array $files): object
    {
        $jenis = is_string($in['jenis'] ?? null) ? $in['jenis'] : '';
        if (! isset(self::JENIS_LABEL[$jenis])) {
            self::fail('jenis', 'Jenis expense tidak dikenal.');
        }
        $idKasbon = $jenis === 'kasbon' ? (is_scalar($in['id_kasbon'] ?? null) ? (int) $in['id_kasbon'] : 0) : null;
        if ($jenis === 'kasbon' && $idKasbon < 1) {
            self::fail('id_kasbon', 'No. Kasbon wajib dipilih terlebih dahulu.');
        }
        $head = self::head($in);
        $item = null;
        if ($jenis === 'kasbon' && self::terkunciSiap()) {
            // Kelayakan kasbon tetap diperiksa di dalam transaksi; di sini hanya isi barisnya.
            // Kasbon tanpa rincian item tidak punya baris untuk dikunci, jadi barisnya bebas.
            $item = (DB::table('kasbon_pr')->where('id', $idKasbon)->exists() ? self::kasbonLines($idKasbon) : self::fail('id_kasbon', 'Kasbon tidak ditemukan.')) ?: null;
        }
        $calc = self::lines($in['lines'] ?? null, $item);
        [$pajak, $calc['lines']] = self::pajak($in, $calc['lines'], $calc['total']);
        $stored = self::storeFiles($files, count($calc['lines']));
        try {
            self::checkProof($jenis, $calc['lines'], $stored);

            return DB::transaction(function () use ($jenis, $idKasbon, $head, $calc, $stored, $pajak) {
                $kasbon = null;
                if ($jenis === 'kasbon') {
                    $kasbon = DB::table('kasbon_pr')->where('id', $idKasbon)->lockForUpdate()->first() ?? self::fail('id_kasbon', 'Kasbon tidak ditemukan.');
                    if ($kasbon->phase !== 'disetujui') {
                        self::fail('id_kasbon', 'Kasbon '.$kasbon->no_doc.' belum berstatus Approved.');
                    }
                    if (self::rpAktif() && RpSources::state(RpSources::KASBON_PR, $idKasbon)['state'] !== 'dibayar') {
                        self::fail('id_kasbon', 'Kasbon '.$kasbon->no_doc.' belum dibayar (status Request Payment: '.RpSources::state(RpSources::KASBON_PR, $idKasbon)['label'].').');
                    }
                    if (! (self::own($kasbon) || self::superadmin())) {
                        self::fail('id_kasbon', 'Kasbon '.$kasbon->no_doc.' bukan milik Anda.');
                    }
                    if ($active = DB::table('expense_lap')->where('id_kasbon', $idKasbon)->whereNotNull('aktif_key')->value('no_doc')) {
                        self::fail('id_kasbon', 'Kasbon '.$kasbon->no_doc.' sudah memiliki expense report ('.$active.').');
                    }
                }
                $totalKasbon = $kasbon ? self::dec($kasbon->nominal) : BigDecimal::zero();
                [$selisih, $ket] = self::selisihOf($jenis, $totalKasbon, $calc['total']->plus($pajak['ppn']), $head['ket_selisih']);
                $no = self::nextNumber();
                $now = now();
                $id = DB::table('expense_lap')->insertGetId(['no_doc' => $no, 'jenis' => $jenis, 'id_kasbon' => $idKasbon, 'no_kasbon' => $kasbon?->no_doc, 'tgl_doc' => $head['tgl'], 'informasi' => $head['informasi'],
                    'bank' => $head['bank'], 'no_rekening' => $head['no_rekening'], 'nama_rekening' => $head['nama_rekening'], 'total_kasbon' => self::money($totalKasbon),
                    'total_expense' => self::money($calc['total']), 'selisih' => self::money($selisih), 'keterangan_selisih' => $ket, 'phase' => 'menunggu_finance',
                    'aktif_key' => $jenis === 'kasbon' ? 'kasbon:'.$idKasbon : null, 'created_by' => Auth::id(), 'created_date' => $now] + self::kolomPajak($pajak));
                self::insertLines($id, $calc['lines'], $stored, [], $now);
                self::log($id, 'ajukan');
                write_log('Expense', 'Tambah', 'Ajukan '.strtolower(self::JENIS_LABEL[$jenis]).' '.$no, ['new' => (array) DB::table('expense_lap')->where('id', $id)->first()], 'expense_lap', $id, $no);

                return (object) ['id' => $id, 'no_doc' => $no];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            self::discardAll($stored);
            throw $e;
        }
    }

    /**
     * @param  list<array<string,mixed>>  $lines
     * @param  array<int,list<array<string,mixed>>>  $stored
     * @param  array<int,int>  $keepFiles  id lampiran lama yang boleh dipasang ulang (sudah divalidasi milik dokumen)
     */
    private static function insertLines(int $id, array $lines, array $stored, array $keepFiles, mixed $now): void
    {
        foreach ($lines as $i => $l) {
            $lineId = DB::table('expense_lap_detail')->insertGetId(['id_expense' => $id, 'tanggal' => $l['tanggal'], 'deskripsi' => $l['deskripsi'], 'qty' => $l['qty'], 'harga' => $l['harga'],
                'total' => $l['total'], 'coa' => $l['coa'], 'nm_coa' => $l['nm_coa'], 'keterangan' => $l['keterangan']]
                + (self::terkunciSiap() ? ['spesifikasi' => $l['spesifikasi'], 'id_kasbon_detail' => $l['id_kasbon_detail'], 'kasbon_qty' => $l['kasbon_qty'], 'kasbon_harga' => $l['kasbon_harga']] : [])
                + (self::pajakSiap() ? ['kena_pph' => $l['kena_pph'], 'nilai_pph' => $l['nilai_pph']] : []));
            foreach ($stored[$i] ?? [] as $f) {
                DB::table('expense_lap_lampiran')->insert(['id_expense' => $id, 'id_detail' => $lineId, 'nama_file' => $f['name'], 'file_path' => $f['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
            }
            foreach ($l['keep'] as $fid) {
                if (in_array($fid, $keepFiles, true)) {
                    DB::table('expense_lap_lampiran')->where('id', $fid)->update(['id_detail' => $lineId]);
                }
            }
        }
    }

    /**
     * Ubah dokumen yang masih menunggu Finance atau yang ditolak (hanya pembuat atau Superadmin); jenis dan kasbon tidak dapat diganti. Dokumen ditolak diajukan ulang dari level 1:
     * persetujuan dan alasan tolak dibersihkan dari baris utama dan tetap ada di riwayat. Baris diganti utuh; bukti lama hanya yang dipertahankan.
     *
     * @param  array<int|string,mixed>  $files
     */
    public static function update(int $id, array $in, array $files): object
    {
        $head = self::head($in);
        // Dokumen yang sudah terkunci tetap terkunci; dokumen lama (baris tanpa item kasbon) tetap diedit dengan baris bebas.
        $idKasbon = self::terkunciSiap() ? (int) DB::table('expense_lap as e')->join('expense_lap_detail as d', 'd.id_expense', '=', 'e.id')->where('e.id', $id)->whereNotNull('d.id_kasbon_detail')->value('e.id_kasbon') : 0;
        $calc = self::lines($in['lines'] ?? null, $idKasbon ? self::kasbonLines($idKasbon) : null);
        [$pajak, $calc['lines']] = self::pajak($in, $calc['lines'], $calc['total']);
        $stored = self::storeFiles($files, count($calc['lines']));
        try {
            $result = DB::transaction(function () use ($id, $head, $calc, $stored, $pajak) {
                $old = self::lockedRow($id);
                if (! (self::own($old) || self::superadmin())) {
                    self::fail('id', 'Hanya pembuat dokumen (atau Superadmin) yang dapat mengubahnya.');
                }
                if (! self::editable($old->phase)) {
                    self::fail('id', 'Dokumen ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa diubah lagi.');
                }
                $existing = DB::table('expense_lap_lampiran')->where('id_expense', $id)->lockForUpdate()->get(['id', 'file_path']);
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
                self::checkProof($old->jenis, $calc['lines'], $stored);
                $totalKasbon = self::dec($old->total_kasbon);
                [$selisih, $ket] = self::selisihOf($old->jenis, $totalKasbon, $calc['total']->plus($pajak['ppn']), $head['ket_selisih']);
                $now = now();
                $resubmit = $old->phase !== 'menunggu_finance';
                $set = ['tgl_doc' => $head['tgl'], 'informasi' => $head['informasi'], 'bank' => $head['bank'], 'no_rekening' => $head['no_rekening'], 'nama_rekening' => $head['nama_rekening'],
                    'total_expense' => self::money($calc['total']), 'selisih' => self::money($selisih), 'keterangan_selisih' => $ket, 'updated_by' => Auth::id(), 'updated_date' => $now] + self::kolomPajak($pajak);
                if ($resubmit) {
                    $set += ['phase' => 'menunggu_finance', 'app_finance_by' => null, 'app_finance_date' => null, 'catatan_finance' => null, 'app_management_by' => null,
                        'app_management_date' => null, 'catatan_management' => null, 'tolak_by' => null, 'tolak_date' => null, 'tolak_alasan' => null];
                }
                DB::table('expense_lap')->where('id', $id)->update($set);
                DB::table('expense_lap_lampiran')->where('id_expense', $id)->update(['id_detail' => null]);
                DB::table('expense_lap_detail')->where('id_expense', $id)->delete();
                self::insertLines($id, $calc['lines'], $stored, $keepAll, $now);
                $stale = $existing->filter(fn ($l) => ! in_array((int) $l->id, $keepAll, true));
                DB::table('expense_lap_lampiran')->whereIn('id', $stale->pluck('id'))->delete();
                if ($resubmit) {
                    self::log($id, 'ajukan_ulang');
                }
                write_log('Expense', 'Edit', ($resubmit ? 'Revisi dan ajukan ulang ' : 'Ubah ').strtolower(self::JENIS_LABEL[$old->jenis]).' '.$old->no_doc,
                    ['old' => (array) $old, 'new' => (array) DB::table('expense_lap')->where('id', $id)->first()], 'expense_lap', $id, $old->no_doc);

                return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'resubmit' => $resubmit, 'stale' => $stale->map(fn ($l) => ['path' => $l->file_path])->values()->all()];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            self::discardAll($stored);
            throw $e;
        }
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Batalkan dokumen (alasan wajib) yang masih menunggu Finance atau ditolak; kasbon dilepas sehingga dapat dilaporkan ulang. Hanya pembuat atau Superadmin. */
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
                self::fail('id', 'Hanya pembuat dokumen (atau Superadmin) yang dapat membatalkannya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Dokumen ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa dibatalkan.');
            }
            $now = now();
            DB::table('expense_lap')->where('id', $id)->update(['phase' => 'dibatalkan', 'aktif_key' => null, 'closed_by' => Auth::id(), 'closed_date' => $now, 'alasan_close' => $alasan,
                'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::log($id, 'batal', $alasan);
            write_log('Expense', 'Batal', 'Batalkan '.strtolower(self::JENIS_LABEL[$old->jenis]).' '.$old->no_doc, ['old' => (array) $old, 'alasan' => $alasan], 'expense_lap', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc];
        }, self::ATTEMPTS);
    }

    /**
     * Keputusan satu level. Tolak wajib beralasan. Level 2 hanya untuk dokumen yang sudah lolos level 1; pengaju tidak memutuskan dokumennya sendiri kecuali Superadmin;
     * keputusan final untuk tahap itu.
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
        if ($aksi === 'tolak' && $note === '') {
            self::fail('alasan', 'Alasan tolak harus diisi.');
        }

        return DB::transaction(function () use ($id, $level, $aksi, $cfg, $note) {
            $old = self::lockedRow($id);
            if ($old->phase !== $cfg['phase']) {
                self::fail('id', 'Dokumen ini tidak sedang menunggu approval '.$cfg['label'].' (status: '.(self::PHASE_LABEL[$old->phase] ?? $old->phase).').');
            }
            if ((int) $old->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('id', 'Anda tidak dapat memutuskan dokumen yang Anda ajukan sendiri.');
            }
            $now = now();
            $by = Auth::id();
            if ($aksi === 'setuju') {
                $set = $level === 'finance' ? ['app_finance_by' => $by, 'app_finance_date' => $now, 'catatan_finance' => $note === '' ? null : $note]
                    : ['app_management_by' => $by, 'app_management_date' => $now, 'catatan_management' => $note === '' ? null : $note];
                $set += ['phase' => $cfg['next']];
            } else {
                $set = ['phase' => 'ditolak_'.$level, 'tolak_by' => $by, 'tolak_date' => $now, 'tolak_alasan' => $note];
            }
            DB::table('expense_lap')->where('id', $id)->update($set + ['updated_by' => $by, 'updated_date' => $now]);
            if ($aksi === 'setuju' && $level === 'management' && $old->jenis === 'kasbon' && self::rpAktif()) {
                self::journal($old, $now);
            }
            self::log($id, ($aksi === 'setuju' ? 'setuju_' : 'tolak_').$level, $aksi === 'tolak' ? $note : ($note === '' ? null : $note));
            write_log('Approval Expense '.$cfg['label'], $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').strtolower(self::JENIS_LABEL[$old->jenis]).' '.$old->no_doc.' ('.$cfg['label'].')',
                ['old' => (array) $old, 'new' => (array) DB::table('expense_lap')->where('id', $id)->first()], 'expense_lap', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'phase' => $set['phase'], 'setuju' => $aksi === 'setuju'];
        }, self::ATTEMPTS);
    }

    /**
     * Jurnal Expense Report dari kasbon saat approval Management (satu transaksi dengan keputusan): Dr COA beban per baris realisasi, Cr COA kasbon sebesar yang dipakai
     * (min kasbon, expense), Cr Hutang Reimburse (9999-99-99) sebesar kekurangan. Tanpa COA kasbon atau COA hilang di GL, approval ditolak (jurnal tidak boleh tidak lengkap).
     */
    private static function journal(object $e, mixed $now): void
    {
        $coaKasbon = trim((string) (DB::table('kasbon_pr')->where('id', $e->id_kasbon)->value('coa') ?? ''));
        if ($coaKasbon === '') {
            self::fail('id', 'Kasbon '.$e->no_kasbon.' belum punya COA; Finance harus mengisinya sebelum Expense Report disetujui.');
        }
        $hutang = (string) config('labmania.payment.coa.hutang_reimburse', '9999-99-99');
        $lines = DB::table('expense_lap_detail')->where('id_expense', $e->id)->orderBy('id')->get();
        $ppn = self::dec($e->ppn ?? 0);
        $pph = self::dec($e->pph ?? 0);
        $pajak = array_values(array_filter([$ppn->isPositive() ? ExpensePajak::coaPpn() : null, $pph->isPositive() ? ExpensePajak::coaPph((string) $e->pph_jenis) : null]));
        $pakai = [...$lines->pluck('coa')->all(), ...$pajak, $coaKasbon, $hutang];
        $names = PettyCash::coaNames(array_values(array_unique($pakai)));
        foreach ($pakai as $c) {
            if (! isset($names[$c])) {
                self::fail('coa', 'COA '.$c.' belum tersedia di Master COA GL, jurnal Expense Report tidak dapat dibentuk.');
            }
        }
        // Yang keluar dari kasbon adalah yang dibayar ke vendor: realisasi + PPN.
        $expense = self::dec($e->total_expense)->plus($ppn);
        $kasbon = self::dec($e->total_kasbon);
        $used = $expense->isLessThan($kasbon) ? $expense : $kasbon;
        $short = $expense->minus($used);
        $row = fn (string $coa, string $ket, BigDecimal $dr, BigDecimal $cr) => ['tgl_jurnal' => $now->toDateString(), 'coa' => $coa, 'nm_coa' => mb_substr((string) $names[$coa], 0, 150), 'keterangan' => mb_substr($ket, 0, 255),
            'debit' => self::money($dr), 'kredit' => self::money($cr), 'sts' => '0', 'no_transaksi' => $e->no_doc, 'jenis_transaksi' => 'Expense Report', 'created_by' => (string) Auth::id(), 'created_date' => $now];
        $zero = BigDecimal::zero();
        foreach ($lines->filter(fn ($l) => self::dec($l->total)->isPositive()) as $l) {
            DB::table('tr_jurnal')->insert($row($l->coa, $e->no_doc.' - '.$l->deskripsi, self::dec($l->total)->plus((string) ($l->nilai_pph ?? 0)), $zero));
        }
        if ($ppn->isPositive()) {
            DB::table('tr_jurnal')->insert($row(ExpensePajak::coaPpn(), $e->no_doc.' - PPN', $ppn, $zero));
        }
        if ($pph->isPositive()) {
            DB::table('tr_jurnal')->insert($row(ExpensePajak::coaPph((string) $e->pph_jenis), $e->no_doc.' - PPh '.$e->pph_jenis.' (dipotong)', $zero, $pph));
        }
        if ($used->isPositive()) {
            DB::table('tr_jurnal')->insert($row($coaKasbon, $e->no_doc.' - Pelunasan kasbon '.$e->no_kasbon, $zero, $used));
        }
        if ($short->isPositive()) {
            DB::table('tr_jurnal')->insert($row($hutang, $e->no_doc.' - Hutang reimburse', $zero, $short));
        }
    }
}
