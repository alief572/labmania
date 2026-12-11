<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Request Payment (specs/docs-to-be/fr-nfr-request-payment.md, USULAN menunggu BA; asal perilaku: RE modul request_payment Sendigs).
 * Irisan pertama: sumber hanya Pengajuan Biaya berstatus disetujui (Waiting Payment). Finance mengajukan beberapa pengajuan sebagai satu batch PGJ;
 * pengajuan terkunci (rp_pengajuan_detail.kunci = 1) selama batch menunggu atau disetujui. Pajak dan dibayarkan dihitung server (BigDecimal).
 */
class RequestPayments
{
    public const MAX_DOCS = 200;

    public const MAX_FILES = 5;

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'xlsx', 'docx'];

    public const FILE_PREFIX = 'uploads/request_payment/';

    /** Transaksi yang menerbitkan nomor diulang bila MySQL membatalkannya karena deadlock. */
    public const ATTEMPTS = 3;

    public const JENIS = ['kasbon' => 'Kasbon', 'direct_payment' => 'Direct Payment'];

    /** Sumber kedua: dokumen refill Petty Cash (petty_cash_refill, dari Approval Pelaporan Petty Cash). Dibayar penuh tanpa pajak; jurnal refill: Dr kas kecil, Cr bank. */
    public const REFILL = 'refill_petty_cash';

    public const REFILL_LABEL = 'Refill Petty Cash';

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- sumber dokumen --------------------------------------------------------------------------------------------------------

    /** Pengajuan Biaya yang siap diajukan: Waiting Payment dan belum terkunci di batch lain (BR-RP-04, BR-RP-14). */
    public static function available(): Builder
    {
        return DB::table('pengajuan_biaya as h')->where('h.status', 'disetujui')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rp_pengajuan_detail as d')->whereColumn('d.id_pengajuan_biaya', 'h.id')->where('d.kunci', 1));
    }

    /** Refill Petty Cash yang siap diajukan: disetujui (belum dibayar) dan belum terkunci di batch lain. */
    public static function refillAvailable(): Builder
    {
        return DB::table('petty_cash_refill as r')->join('ms_petty_cash as m', 'm.id', '=', 'r.id_petty_cash')->join('tr_pelaporan_petty_cash as pl', 'pl.id', '=', 'r.id_pelaporan')
            ->leftJoin('users as u', 'u.id_user', '=', 'r.request_by')->where('r.status', 'disetujui')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rp_pengajuan_detail as d')->whereColumn('d.id_refill', 'r.id')->where('d.kunci', 1));
    }

    /** @return list<array<string,mixed>> */
    public static function refills(): array
    {
        return self::refillAvailable()->orderByDesc('r.id')->limit(self::MAX_DOCS)->get(['r.id', 'r.nomor', 'r.tanggal', 'r.total', 'm.nama as master', 'pl.no_pelaporan', 'u.nm_lengkap as pemohon'])
            ->map(fn ($r) => (array) $r)->all();
    }

    /**
     * Ajukan beberapa refill Petty Cash sebagai satu batch PGJ dengan satu transfer ke rekening yang diisi Finance. Tanpa pajak: dibayarkan = total refill.
     * Satu transaksi; refill dikunci berurutan menurut id, harus masih disetujui dan belum berada di batch aktif.
     *
     * @param  list<int|string>  $ids
     * @param  array<string,mixed>  $account  bank, no_rek, nama
     */
    public static function submitRefill(array $ids, array $account, mixed $admin, mixed $bearer, ?string $note = null): object
    {
        $clean = [];
        foreach ($ids as $v) {
            if (! is_scalar($v) || preg_match('/^\d{1,18}$/', (string) $v) !== 1) {
                self::fail('items', 'Daftar refill tidak valid.');
            }
            $clean[(int) $v] = (int) $v;
        }
        $clean = array_values($clean);
        if ($clean === [] || count($clean) > self::MAX_DOCS) {
            self::fail('items', 'Pilih 1 sampai '.self::MAX_DOCS.' refill.');
        }
        if (! is_string($bearer) || ! array_key_exists($bearer, self::BEARERS)) {
            self::fail('transfers', 'Penanggung admin harus Penerima atau Perusahaan.');
        }
        $acc = self::account($account);
        $adminAmount = self::adminAmount($admin);
        $note = trim((string) $note);

        return DB::transaction(function () use ($clean, $acc, $adminAmount, $bearer, $note) {
            $rows = DB::table('petty_cash_refill')->whereIn('id', $clean)->orderBy('id')->lockForUpdate()->get();
            if ($rows->count() !== count($clean)) {
                self::fail('items', 'Ada refill yang tidak ditemukan.');
            }
            $locked = DB::table('rp_pengajuan_detail')->whereIn('id_refill', $clean)->where('kunci', 1)->pluck('id_refill')->map(fn ($v) => (int) $v)->all();
            $net = BigDecimal::zero();
            foreach ($rows as $row) {
                if ($row->status !== 'disetujui') {
                    self::fail('items', 'Refill '.$row->nomor.' sudah tidak berstatus Waiting Payment.');
                }
                if (in_array((int) $row->id, $locked, true)) {
                    self::fail('items', 'Refill '.$row->nomor.' sudah berada di batch Request Payment lain.');
                }
                $net = $net->plus((string) $row->total);
            }
            $sum = self::totals($net, $adminAmount, $bearer);
            $number = self::nextNumber();
            $now = now();
            $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => $number, 'status' => 'menunggu', 'jumlah_dokumen' => count($rows), 'total_dibayarkan' => (string) $net->toScale(2),
                'submitted_by' => Auth::id(), 'submitted_date' => $now, 'created_by' => Auth::id(), 'created_date' => $now]);
            $transfer = DB::table('rp_transfer')->insertGetId(['id_rp_pengajuan' => $batch, 'urutan' => 1, 'bank' => $acc['bank'], 'no_rek' => $acc['no_rek'], 'nama' => $acc['nama'], 'admin' => (string) $adminAmount,
                'bearer' => $bearer, 'status' => 'menunggu', 'created_by' => Auth::id(), 'created_date' => $now]);
            foreach ($rows as $row) {
                DB::table('rp_pengajuan_detail')->insert(['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => null, 'id_refill' => $row->id, 'id_rp_transfer' => $transfer, 'dpp' => (string) BigDecimal::of((string) $row->total)->toScale(2),
                    'flag_ppn' => 0, 'flag_pph21' => 0, 'flag_pph23' => 0, 'nilai_ppn' => '0.00', 'nilai_pph' => '0.00', 'dibayarkan' => (string) BigDecimal::of((string) $row->total)->toScale(2),
                    'keterangan_finance' => $note === '' ? null : mb_substr($note, 0, 500), 'keputusan' => 'menunggu', 'kunci' => 1, 'created_by' => Auth::id(), 'created_date' => $now]);
            }
            $new = DB::table('rp_pengajuan')->where('id', $batch)->first();
            write_log('Request Payment', 'Ajukan', 'Ajukan Request Payment '.$number.' ('.count($rows).' refill petty cash, 1 transfer)', ['old' => [], 'new' => (array) $new,
                'detail_changes' => ['Refill' => ['old' => [], 'new' => $rows->map(fn ($r) => $r->nomor.' | '.$r->total)->all()], 'Transfer' => ['old' => [], 'new' => ['Transfer 1 ke '.$acc['nama'].' ('.$acc['bank'].') | dibayarkan '.$sum['net'].' | keluar bank '.$sum['bank']]]]],
                'rp_pengajuan', $batch, $number);

            return $new;
        }, self::ATTEMPTS);
    }

    /** Penerapan filter daftar: cari, jenis, rentang tanggal pengajuan (BR-RP-06). */
    public static function filter(Builder $query, array $f): void
    {
        $query->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('h.nomor', 'like', '%'.$v.'%')->orWhere('h.deskripsi', 'like', '%'.$v.'%')
            ->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')))
            ->when($f['jenis'] ?? null, fn ($q, $v) => $q->where('h.jenis', $v))
            ->when($f['dari'] ?? null, fn ($q, $v) => $q->whereDate('h.tanggal', '>=', $v))
            ->when($f['sampai'] ?? null, fn ($q, $v) => $q->whereDate('h.tanggal', '<=', $v));
    }

    /** @return array{jumlah:int,total:string,per_jenis:array<string,array{jumlah:int,total:string}>} ringkasan di atas daftar (BR-RP-07) */
    public static function summary(Builder $query): array
    {
        $rows = (clone $query)->reorder()->select('h.jenis')->selectRaw('count(*) as jumlah, sum(h.total) as total')->groupBy('h.jenis')->get();
        $out = ['jumlah' => 0, 'total' => '0.00', 'per_jenis' => []];
        $sum = BigDecimal::zero();
        foreach (array_keys(self::JENIS) as $jenis) {
            $out['per_jenis'][$jenis] = ['jumlah' => 0, 'total' => '0.00'];
        }
        foreach ($rows as $row) {
            $total = BigDecimal::of((string) $row->total)->toScale(2, RoundingMode::HalfUp);
            $out['per_jenis'][$row->jenis] = ['jumlah' => (int) $row->jumlah, 'total' => (string) $total];
            $out['jumlah'] += (int) $row->jumlah;
            $sum = $sum->plus($total);
        }
        $out['total'] = (string) $sum->toScale(2, RoundingMode::HalfUp);

        return $out;
    }

    /** Riwayat penolakan satu pengajuan biaya, terbaru dulu (BR-RP-09). */
    public static function history(int $idPengajuanBiaya): array
    {
        return DB::table('rp_reject_log as l')->join('rp_pengajuan as b', 'b.id', '=', 'l.id_rp_pengajuan')->leftJoin('users as u', 'u.id_user', '=', 'l.oleh')
            ->where('l.id_pengajuan_biaya', $idPengajuanBiaya)->orderByDesc('l.id')->get(['l.alasan', 'l.tanggal', 'b.nomor as batch', 'u.nm_lengkap as oleh'])->all();
    }

    // ---- pajak -----------------------------------------------------------------------------------------------------------------

    /**
     * Pajak per pengajuan (BR-RP-12): PPN 11% ditambahkan; PPh 21 2,5% atau PPh 23 2% dipotong, PPh 21 menang bila keduanya.
     * Tiap pajak dibulatkan ke atas ke rupiah penuh; dibayarkan = DPP + PPN − PPh.
     *
     * @return array{nilai_ppn:string,nilai_pph:string,dibayarkan:string,flag_pph21:int,flag_pph23:int}
     */
    public static function taxes(string|BigDecimal $dpp, bool $ppn, bool $pph21, bool $pph23): array
    {
        $dpp = BigDecimal::of((string) $dpp);
        $vat = $ppn ? $dpp->multipliedBy(11)->dividedBy(100, 0, RoundingMode::Up) : BigDecimal::zero();
        $withholding = match (true) {
            $pph21 => $dpp->multipliedBy(25)->dividedBy(1000, 0, RoundingMode::Up),
            $pph23 => $dpp->multipliedBy(2)->dividedBy(100, 0, RoundingMode::Up),
            default => BigDecimal::zero(),
        };

        return ['nilai_ppn' => (string) $vat->toScale(2), 'nilai_pph' => (string) $withholding->toScale(2),
            'dibayarkan' => (string) $dpp->plus($vat)->minus($withholding)->toScale(2, RoundingMode::HalfUp), 'flag_pph21' => (int) $pph21, 'flag_pph23' => (int) (! $pph21 && $pph23)];
    }

    // ---- transfer --------------------------------------------------------------------------------------------------------------

    /** Batas nilai yang masih muat di decimal(20,2) (RP-FR-19). */
    public const MAX_AMOUNT = '999999999999999.99';

    public const BEARERS = ['company' => 'Perusahaan', 'recipient' => 'Penerima'];

    /** Rekening tujuan (RP-FR-18): bank maks. 100, no. rekening maks. 80 (angka, titik, spasi, strip), nama maks. 160; semuanya wajib dan tanpa karakter kontrol. */
    public static function account(mixed $in): array
    {
        if (! is_array($in)) {
            self::fail('transfers', 'Rekening tujuan belum lengkap.');
        }
        $out = [];
        foreach (['bank' => 100, 'no_rek' => 80, 'nama' => 160] as $key => $limit) {
            $value = $in[$key] ?? null;
            if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                self::fail('transfers', 'Bank, No. Rekening dan Nama Penerima wajib diisi.');
            }
            $out[$key] = trim($value);
        }
        if (! ctype_digit(str_replace(['.', ' ', '-'], '', $out['no_rek']))) {
            self::fail('transfers', 'No. Rekening harus berisi angka.');
        }

        return $out;
    }

    /** Nominal admin (RP-FR-19): kosong = 0; angka tidak negatif dengan maksimal 2 desimal. */
    public static function adminAmount(mixed $value): BigDecimal
    {
        $s = trim((string) ($value ?? ''));
        if ($s === '') {
            return BigDecimal::zero()->toScale(2);
        }
        if (! preg_match('/^\d{1,15}(\.\d{1,2})?$/', $s)) {
            self::fail('transfers', 'Nominal admin tidak valid.');
        }

        return BigDecimal::of($s)->toScale(2);
    }

    /**
     * Angka satu transfer (RP-FR-19): jumlah ke penerima = total dibayarkan − admin bila ditanggung Penerima; total keluar bank = jumlah ke penerima + admin.
     *
     * @return array{net:string,transfer:string,bank:string}
     */
    public static function totals(string|BigDecimal $net, string|BigDecimal $admin, string $bearer): array
    {
        $net = BigDecimal::of((string) $net);
        $admin = BigDecimal::of((string) $admin);
        $transfer = $bearer === 'recipient' ? $net->minus($admin) : $net;
        if ($transfer->isNegative()) {
            self::fail('transfers', 'Admin penerima melebihi nominal transfer.');
        }
        $bank = $transfer->plus($admin);
        if ($bank->isGreaterThan(self::MAX_AMOUNT)) {
            self::fail('transfers', 'Total transfer melebihi batas penyimpanan nominal.');
        }

        return ['net' => (string) $net->toScale(2), 'transfer' => (string) $transfer->toScale(2), 'bank' => (string) $bank->toScale(2)];
    }

    /**
     * Susunan transfer dari klien (RP-FR-17): tiap pengajuan tepat satu transfer, tanpa transfer kosong, tanpa pengajuan ganda atau di luar batch.
     *
     * @param  list<int>  $ids  id pengajuan biaya di batch
     * @return list<array{docs:list<int>,bank:string,no_rek:string,nama:string,admin:string,bearer:string}>
     */
    public static function transfers(mixed $groups, array $ids): array
    {
        if (! is_array($groups) || $groups === [] || count($groups) > count($ids)) {
            self::fail('transfers', 'Susunan transfer tidak valid.');
        }
        $plan = [];
        $used = [];
        foreach (array_values($groups) as $group) {
            if (! is_array($group) || empty($group['docs']) || ! is_array($group['docs'])) {
                self::fail('transfers', 'Setiap transfer harus memuat minimal 1 pengajuan.');
            }
            $bearer = $group['bearer'] ?? 'recipient';
            if (! is_string($bearer) || ! array_key_exists($bearer, self::BEARERS)) {
                self::fail('transfers', 'Penanggung admin harus Penerima atau Perusahaan.');
            }
            $docs = [];
            foreach ($group['docs'] as $doc) {
                $doc = is_int($doc) || (is_string($doc) && ctype_digit($doc)) ? (int) $doc : 0;
                if (! in_array($doc, $ids, true) || isset($used[$doc])) {
                    self::fail('transfers', 'Pengajuan pada transfer tidak sesuai dengan batch.');
                }
                $used[$doc] = true;
                $docs[] = $doc;
            }
            $plan[] = self::account($group) + ['docs' => $docs, 'admin' => (string) self::adminAmount($group['admin'] ?? ''), 'bearer' => $bearer];
        }
        if (count($used) !== count($ids)) {
            self::fail('transfers', 'Setiap pengajuan wajib masuk dalam satu transfer.');
        }

        return $plan;
    }

    /**
     * Susunan bawaan bila klien tidak mengirim transfer (API, tes): 1 pengajuan = 1 transfer dengan rekening dari Pengajuan Biaya, admin kosong.
     *
     * @param  iterable<object>  $rows  baris pengajuan_biaya
     */
    public static function defaultTransfers(iterable $rows): array
    {
        $plan = [];
        foreach ($rows as $row) {
            $plan[] = self::account(['bank' => $row->bank, 'no_rek' => $row->no_rekening, 'nama' => $row->nama_rekening]) + ['docs' => [(int) $row->id], 'admin' => '0.00', 'bearer' => 'recipient'];
        }

        return $plan;
    }

    /**
     * Pengajuan untuk halaman Atur Pembayaran (RP-FR-16), urutan mengikuti $ids. Null bila ada yang sudah tidak tersedia
     * (bukan Waiting Payment atau sudah terkunci di batch lain).
     *
     * @param  list<int>  $ids
     * @return list<object>|null
     */
    public static function atur(array $ids): ?array
    {
        $rows = self::available()->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')->leftJoin('users as u', 'u.id_user', '=', 'h.request_by')->whereIn('h.id', $ids)
            ->get(['h.id', 'h.nomor', 'h.jenis', 'h.tanggal', 'h.deskripsi', 'h.total', 'h.bank', 'h.no_rekening', 'h.nama_rekening', 'p.nomor as program_nomor', 'p.revisi as program_revisi', 'u.nm_lengkap as pemohon'])
            ->keyBy('id');
        $out = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            if (! $row) {
                return null;
            }
            $row->program = Sales::display(['nomor' => $row->program_nomor, 'revisi' => $row->program_revisi]);
            $out[] = $row;
        }

        return $out;
    }

    /** Saran nama bank untuk rekening tujuan: Master Bank (list_bank); kosong bila belum diisi. */
    public static function banks(): array
    {
        if (! Schema::hasTable('list_bank')) {
            return [];
        }

        return DB::table('list_bank')->whereNotNull('nama_bank')->orderBy('nama_bank')->limit(300)->pluck('nama_bank')->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();
    }

    // ---- ajukan ----------------------------------------------------------------------------------------------------------------

    /** Nomor bulanan PGJ + yymm + 3 digit; panggil di dalam transaksi. Melebihi 999 per bulan ditolak, bukan terpotong (RP-FR-04). */
    private static function nextNumber(): string
    {
        $stem = 'PGJ'.now()->format('ym');
        $max = 0;
        foreach (DB::table('rp_pengajuan')->where('nomor', 'like', $stem.'%')->lockForUpdate()->pluck('nomor') as $code) {
            if (preg_match('/^'.$stem.'(\d{3})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max + 1 > 999) {
            self::fail('nomor', 'Nomor PGJ bulan ini sudah mencapai batas 999.');
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Ajukan batch (RP-FR-03, RP-FR-17). Satu transaksi: gagal sebagian membatalkan seluruhnya dan berkas yang sudah tersimpan dihapus.
     *
     * @param  list<array{id:int,ppn?:mixed,pph21?:mixed,pph23?:mixed,keterangan_finance?:?string}>  $items
     * @param  array<int,list<UploadedFile>>  $files  lampiran per indeks item
     * @param  list<array<string,mixed>>|null  $transfers  susunan transfer dari klien; null = 1 pengajuan 1 transfer dengan rekening dari Pengajuan Biaya
     */
    public static function submit(array $items, array $files = [], ?array $transfers = null): object
    {
        $items = array_values($items);
        if ($items === []) {
            self::fail('items', 'Pilih minimal 1 pengajuan.');
        }
        if (count($items) > self::MAX_DOCS) {
            self::fail('items', 'Maksimal '.self::MAX_DOCS.' pengajuan per batch.');
        }
        $ids = array_map(fn ($i) => (int) ($i['id'] ?? 0), $items);
        if (in_array(0, $ids, true) || count(array_unique($ids)) !== count($ids)) {
            self::fail('items', 'Daftar pengajuan tidak valid atau ada pengajuan yang dipilih dua kali.');
        }
        $plan = $transfers === null ? null : self::transfers($transfers, $ids);
        $stored = [];
        try {
            foreach ($files as $index => $list) {
                if (! array_key_exists($index, $items) || count($list) > self::MAX_FILES) {
                    self::fail('items', 'Maksimal '.self::MAX_FILES.' lampiran per pengajuan.');
                }
                foreach ($list as $file) {
                    $stored[$index][] = QuotationFiles::store($file, false, self::FILE_PREFIX, self::FILE_TYPES);
                }
            }

            return DB::transaction(function () use ($items, $ids, $stored, $plan) {
                // Baris dikunci berurutan menurut id agar dua batch yang beririsan tidak saling menunggu (deadlock).
                $rows = DB::table('pengajuan_biaya')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $locked = DB::table('rp_pengajuan_detail')->whereIn('id_pengajuan_biaya', $ids)->where('kunci', 1)->pluck('id_pengajuan_biaya')->map(fn ($v) => (int) $v)->all();
                $calc = [];
                foreach ($items as $index => $item) {
                    $row = $rows->get($ids[$index]) ?? self::fail('items', 'Pengajuan #'.$ids[$index].' tidak ditemukan.');
                    if ($row->status !== 'disetujui') {
                        self::fail('items', 'Pengajuan '.$row->nomor.' tidak berstatus Waiting Payment.');
                    }
                    if (in_array((int) $row->id, $locked, true)) {
                        self::fail('items', 'Pengajuan '.$row->nomor.' sudah berada di batch Request Payment lain.');
                    }
                    $ppn = filter_var($item['ppn'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $calc[$index] = ['row' => $row, 'ppn' => $ppn, 'tax' => self::taxes((string) $row->total, $ppn, filter_var($item['pph21'] ?? false, FILTER_VALIDATE_BOOLEAN), filter_var($item['pph23'] ?? false, FILTER_VALIDATE_BOOLEAN))];
                }
                $plan ??= self::defaultTransfers(array_map(fn ($c) => $c['row'], $calc));
                $netOf = [];
                foreach ($calc as $c) {
                    $netOf[(int) $c['row']->id] = $c['tax']['dibayarkan'];
                }
                $number = self::nextNumber();
                $now = now();
                $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => $number, 'status' => 'menunggu', 'jumlah_dokumen' => count($items), 'total_dibayarkan' => 0,
                    'submitted_by' => Auth::id(), 'submitted_date' => $now, 'created_by' => Auth::id(), 'created_date' => $now]);
                $transferOf = [];
                $loggedTransfers = [];
                foreach ($plan as $order => $transfer) {
                    $net = BigDecimal::zero();
                    foreach ($transfer['docs'] as $doc) {
                        $net = $net->plus($netOf[$doc]);
                    }
                    $sum = self::totals($net, $transfer['admin'], $transfer['bearer']);
                    $transferId = DB::table('rp_transfer')->insertGetId(['id_rp_pengajuan' => $batch, 'urutan' => $order + 1, 'bank' => $transfer['bank'], 'no_rek' => $transfer['no_rek'], 'nama' => $transfer['nama'],
                        'admin' => $transfer['admin'], 'bearer' => $transfer['bearer'], 'status' => 'menunggu', 'created_by' => Auth::id(), 'created_date' => $now]);
                    foreach ($transfer['docs'] as $doc) {
                        $transferOf[$doc] = $transferId;
                    }
                    $loggedTransfers[] = 'Transfer '.($order + 1).' ke '.$transfer['nama'].' ('.$transfer['bank'].') | '.count($transfer['docs']).' pengajuan | dibayarkan '.$sum['net'].' | admin '.$transfer['admin'].' ditanggung '.self::BEARERS[$transfer['bearer']].' | keluar bank '.$sum['bank'];
                }
                $total = BigDecimal::zero();
                $logged = [];
                foreach ($items as $index => $item) {
                    ['row' => $row, 'ppn' => $ppn, 'tax' => $tax] = $calc[$index];
                    $note = trim((string) ($item['keterangan_finance'] ?? ''));
                    $detail = DB::table('rp_pengajuan_detail')->insertGetId(['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => $row->id, 'id_rp_transfer' => $transferOf[(int) $row->id],
                        'dpp' => (string) BigDecimal::of((string) $row->total)->toScale(2), 'flag_ppn' => (int) $ppn, 'flag_pph21' => $tax['flag_pph21'], 'flag_pph23' => $tax['flag_pph23'],
                        'nilai_ppn' => $tax['nilai_ppn'], 'nilai_pph' => $tax['nilai_pph'], 'dibayarkan' => $tax['dibayarkan'], 'keterangan_finance' => $note === '' ? null : mb_substr($note, 0, 500),
                        'keputusan' => 'menunggu', 'kunci' => 1, 'created_by' => Auth::id(), 'created_date' => $now]);
                    foreach ($stored[$index] ?? [] as $file) {
                        DB::table('rp_pengajuan_lampiran')->insert(['id_rp_pengajuan_detail' => $detail, 'nama_file' => $file['name'], 'file_path' => $file['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
                    }
                    $total = $total->plus($tax['dibayarkan']);
                    $logged[] = $row->nomor.' | dpp '.$row->total.' | dibayarkan '.$tax['dibayarkan'];
                }
                DB::table('rp_pengajuan')->where('id', $batch)->update(['total_dibayarkan' => (string) $total->toScale(2, RoundingMode::HalfUp)]);
                $new = DB::table('rp_pengajuan')->where('id', $batch)->first();
                write_log('Request Payment', 'Ajukan', 'Ajukan Request Payment '.$number.' ('.count($items).' pengajuan, '.count($plan).' transfer)', ['old' => [], 'new' => (array) $new,
                    'detail_changes' => ['Pengajuan' => ['old' => [], 'new' => $logged], 'Transfer' => ['old' => [], 'new' => $loggedTransfers]]], 'rp_pengajuan', $batch, $number);

                return $new;
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard(array_merge(...array_values($stored ?: [[]])));
            throw $e;
        }
    }

    // ---- approval --------------------------------------------------------------------------------------------------------------

    /** Batch beserta pengaju dan pemutus; menolak id yang tidak ada. */
    public static function batch(int $id): object
    {
        return DB::table('rp_pengajuan as b')->leftJoin('users as s', 's.id_user', '=', 'b.submitted_by')->leftJoin('users as d', 'd.id_user', '=', 'b.decided_by')
            ->where('b.id', $id)->first(['b.*', 's.nm_lengkap as pengaju', 'd.nm_lengkap as pemutus']) ?? abort(404);
    }

    /**
     * Pengajuan di dalam batch beserta data pengajuan biaya, rekening tujuan, dan lampiran (RP-FR-07).
     *
     * @return list<object>
     */
    public static function items(int $batchId): array
    {
        $rows = DB::table('rp_pengajuan_detail as d')->leftJoin('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan_biaya')->leftJoin('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')
            ->leftJoin('petty_cash_refill as rf', 'rf.id', '=', 'd.id_refill')->leftJoin('ms_petty_cash as pm', 'pm.id', '=', 'rf.id_petty_cash')
            ->leftJoin('users as u', DB::raw('u.id_user'), '=', DB::raw('coalesce(h.request_by, rf.request_by)'))->where('d.id_rp_pengajuan', $batchId)->orderBy('d.id')
            ->get(['d.id', 'd.id_pengajuan_biaya', 'd.id_refill', 'd.id_rp_transfer', 'd.dpp', 'd.flag_ppn', 'd.flag_pph21', 'd.flag_pph23', 'd.nilai_ppn', 'd.nilai_pph', 'd.dibayarkan', 'd.keterangan_finance',
                'd.keputusan', 'd.alasan_tolak', DB::raw('coalesce(h.nomor, rf.nomor) as nomor'), DB::raw("coalesce(h.jenis, '".self::REFILL."') as jenis"), DB::raw('coalesce(h.tanggal, rf.tanggal) as tanggal'),
                DB::raw('coalesce(h.deskripsi, pm.nama) as deskripsi'), DB::raw('coalesce(h.status, rf.status) as status_pengajuan'), 'h.bank', 'h.no_rekening', 'h.nama_rekening',
                DB::raw('coalesce(h.request_by, rf.request_by) as request_by'), 'p.nomor as program_nomor', 'p.revisi as program_revisi', 'u.nm_lengkap as pemohon']);
        $files = DB::table('rp_pengajuan_lampiran')->whereIn('id_rp_pengajuan_detail', $rows->pluck('id'))->orderBy('id')->get(['id', 'id_rp_pengajuan_detail', 'nama_file'])->groupBy('id_rp_pengajuan_detail');
        foreach ($rows as $row) {
            $row->program = $row->program_nomor === null ? ($row->id_refill ? self::REFILL_LABEL : '') : Sales::display(['nomor' => $row->program_nomor, 'revisi' => $row->program_revisi]);
            $row->lampiran = ($files[$row->id] ?? collect())->map(fn ($f) => ['id' => $f->id, 'nama_file' => $f->nama_file])->all();
        }

        return $rows->all();
    }

    /**
     * Transfer di dalam batch beserta angkanya (RP-FR-19): total dibayarkan = jumlah dibayarkan seluruh pengajuan di transfer saat diajukan;
     * jumlah ke penerima dan total keluar bank dihitung dari total itu dan admin.
     *
     * @return list<object>
     */
    public static function transferRows(int $batchId): array
    {
        $rows = DB::table('rp_transfer')->where('id_rp_pengajuan', $batchId)->orderBy('urutan')->get();
        $net = DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $batchId)->whereNotNull('id_rp_transfer')->get(['id_rp_transfer', 'dibayarkan'])
            ->groupBy('id_rp_transfer')->map(fn ($g) => $g->reduce(fn ($sum, $d) => $sum->plus((string) $d->dibayarkan), BigDecimal::zero()));
        foreach ($rows as $row) {
            $total = $net[$row->id] ?? BigDecimal::zero();
            $recipient = $row->bearer === 'recipient';
            $transfer = $recipient ? $total->minus((string) $row->admin) : $total;
            $row->net = (string) $total->toScale(2);
            $row->transfer = (string) $transfer->toScale(2);
            $row->bank_total = (string) $transfer->plus((string) $row->admin)->toScale(2);
        }

        return $rows->all();
    }

    /** Pengaju batch dan pemilik pengajuan tidak boleh memutuskan batch itu, kecuali Superadmin (RP-FR-08 aturan pemroses sendiri, USULAN). */
    public static function mayDecide(object $batch, iterable $requesters): bool
    {
        $user = Auth::user();
        if ($user && Permissions::superadmin($user)) {
            return true;
        }
        if ((int) $batch->submitted_by === (int) Auth::id()) {
            return false;
        }
        foreach ($requesters as $id) {
            if ((int) $id === (int) Auth::id()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Simpan keputusan seluruh pengajuan dalam batch (RP-FR-08 – RP-FR-10), satu transaksi.
     * Setuju: dokumen disetujui dan tetap Waiting Payment; Paid baru ditandai saat transfer dibayar di modul Payment (Payments::pay, fr-nfr-payment.md).
     * Tolak: alasan wajib, kunci dibuka, alasan masuk rp_reject_log; pengajuan biaya tetap Waiting Payment dan muncul lagi di daftar Request.
     *
     * Transfer (RP-FR-20): rekening tiap transfer boleh dikoreksi lewat transfer_accounts; total dibayarkan transfer dihitung ulang dari pengajuan yang disetujui,
     * transfer tanpa pengajuan disetujui menjadi Dibatalkan, dan aturan admin penerima diperiksa pada total baru.
     *
     * @param  array{keputusan:array<int|string,array{keputusan:string,alasan?:?string}>,transfer_accounts?:array<int|string,array<string,mixed>>}  $in
     * @return array{batch:object,setuju:int,tolak:int,transfer_setuju:int,transfer_batal:int}
     */
    public static function decide(int $id, array $in): array
    {
        return DB::transaction(function () use ($id, $in) {
            $old = DB::table('rp_pengajuan')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($old->status !== 'menunggu') {
                self::fail('status', 'Batch '.$old->nomor.' sudah diputuskan.');
            }
            $details = DB::table('rp_pengajuan_detail')->where('id_rp_pengajuan', $id)->orderBy('id')->lockForUpdate()->get();
            $docs = DB::table('pengajuan_biaya')->whereIn('id', $details->pluck('id_pengajuan_biaya')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $refills = DB::table('petty_cash_refill')->whereIn('id', $details->pluck('id_refill')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if (! self::mayDecide($old, $docs->pluck('request_by')->merge($refills->pluck('request_by')))) {
                self::fail('pembuat', 'Anda tidak dapat memutuskan batch yang Anda ajukan atau yang memuat pengajuan Anda sendiri.');
            }
            $given = array_map('intval', array_keys($in['keputusan'] ?? []));
            $expected = $details->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($details->isEmpty() || array_diff($expected, $given) || array_diff($given, $expected)) {
                self::fail('keputusan', 'Keputusan harus mencakup seluruh pengajuan dalam batch.');
            }
            $transfers = DB::table('rp_transfer')->where('id_rp_pengajuan', $id)->orderBy('urutan')->lockForUpdate()->get()->keyBy('id');
            $edits = [];
            foreach ((array) ($in['transfer_accounts'] ?? []) as $transferId => $account) {
                if (! $transfers->has((int) $transferId)) {
                    self::fail('transfers', 'Transfer bukan bagian dari batch ini.');
                }
                $edits[(int) $transferId] = self::account($account);
            }
            $plan = [];
            foreach ($details as $detail) {
                $choice = $in['keputusan'][$detail->id] ?? $in['keputusan'][(string) $detail->id];
                $doc = $detail->id_refill ? $refills->get($detail->id_refill) : $docs->get($detail->id_pengajuan_biaya);
                $verdict = $choice['keputusan'] ?? '';
                if (! in_array($verdict, ['setuju', 'tolak'], true)) {
                    self::fail('keputusan', 'Keputusan pengajuan '.$doc->nomor.' harus Setuju atau Tolak.');
                }
                if ($verdict === 'tolak' && trim((string) ($choice['alasan'] ?? '')) === '') {
                    self::fail('keputusan', 'Alasan tolak wajib diisi untuk pengajuan '.$doc->nomor.'.');
                }
                if ($verdict === 'setuju') {
                    if ($doc->status !== 'disetujui') {
                        self::fail('keputusan', 'Pengajuan '.$doc->nomor.' sudah tidak berstatus Waiting Payment.');
                    }
                }
                $plan[] = [$detail, $doc, $verdict, trim((string) ($choice['alasan'] ?? ''))];
            }
            $approvedNet = [];
            foreach ($plan as [$detail, , $verdict]) {
                if ($verdict === 'setuju' && $detail->id_rp_transfer) {
                    $approvedNet[(int) $detail->id_rp_transfer] = ($approvedNet[(int) $detail->id_rp_transfer] ?? BigDecimal::zero())->plus((string) $detail->dibayarkan);
                }
            }
            foreach ($approvedNet as $transferId => $netApproved) {
                $transfer = $transfers->get($transferId);
                self::totals($netApproved, (string) $transfer->admin, $transfer->bearer);
            }
            $now = now();
            $approved = 0;
            $rejected = 0;
            foreach ($plan as [$detail, $doc, $verdict, $reason]) {
                if ($verdict === 'setuju') {
                    $approved++;
                    DB::table('rp_pengajuan_detail')->where('id', $detail->id)->update(['keputusan' => 'disetujui', 'updated_by' => Auth::id(), 'updated_date' => $now]);
                } else {
                    $rejected++;
                    DB::table('rp_pengajuan_detail')->where('id', $detail->id)->update(['keputusan' => 'ditolak', 'alasan_tolak' => mb_substr($reason, 0, 1000), 'kunci' => null, 'updated_by' => Auth::id(), 'updated_date' => $now]);
                    DB::table('rp_reject_log')->insert(['id_pengajuan_biaya' => $detail->id_refill ? null : $doc->id, 'id_refill' => $detail->id_refill, 'id_rp_pengajuan' => $id, 'alasan' => mb_substr($reason, 0, 1000), 'oleh' => Auth::id(), 'tanggal' => $now]);
                }
            }
            $transferOk = 0;
            $transferCancelled = 0;
            $loggedTransfers = [];
            foreach ($transfers as $transfer) {
                $ok = isset($approvedNet[(int) $transfer->id]);
                $ok ? $transferOk++ : $transferCancelled++;
                DB::table('rp_transfer')->where('id', $transfer->id)->update(($edits[(int) $transfer->id] ?? []) + ['status' => $ok ? 'disetujui' : 'dibatalkan', 'updated_by' => Auth::id(), 'updated_date' => $now]);
                $loggedTransfers[] = 'Transfer '.$transfer->urutan.' '.($ok ? 'disetujui' : 'dibatalkan').(isset($edits[(int) $transfer->id]) ? ' | rekening tujuan dikoreksi' : '');
            }
            DB::table('rp_pengajuan')->where('id', $id)->update(['status' => 'selesai', 'decided_by' => Auth::id(), 'decided_date' => $now, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            $fresh = DB::table('rp_pengajuan')->where('id', $id)->first();
            write_log('Request Payment', $rejected && ! $approved ? 'Reject' : 'Approve', 'Putuskan Request Payment '.$old->nomor.' ('.$approved.' disetujui, '.$rejected.' ditolak)',
                ['old' => (array) $old, 'new' => (array) $fresh, 'detail_changes' => ['Transfer' => ['old' => [], 'new' => $loggedTransfers]]], 'rp_pengajuan', $id, $old->nomor);

            return ['batch' => $fresh, 'setuju' => $approved, 'tolak' => $rejected, 'transfer_setuju' => $transferOk, 'transfer_batal' => $transferCancelled];
        }, self::ATTEMPTS);
    }

    public static function discardPaths(array $paths): void
    {
        $disk = Storage::build(['driver' => 'local', 'root' => config('labmania.document_root')]);
        foreach ($paths as $path) {
            $disk->delete($path);
        }
    }
}
