<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
     * Ajukan batch (RP-FR-03). Satu transaksi: gagal sebagian membatalkan seluruhnya dan berkas yang sudah tersimpan dihapus.
     *
     * @param  list<array{id:int,ppn?:mixed,pph21?:mixed,pph23?:mixed,keterangan_finance?:?string}>  $items
     * @param  array<int,list<UploadedFile>>  $files  lampiran per indeks item
     */
    public static function submit(array $items, array $files = []): object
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

            return DB::transaction(function () use ($items, $ids, $stored) {
                // Baris dikunci berurutan menurut id agar dua batch yang beririsan tidak saling menunggu (deadlock).
                $rows = DB::table('pengajuan_biaya')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $locked = DB::table('rp_pengajuan_detail')->whereIn('id_pengajuan_biaya', $ids)->where('kunci', 1)->pluck('id_pengajuan_biaya')->map(fn ($v) => (int) $v)->all();
                $number = self::nextNumber();
                $now = now();
                $batch = DB::table('rp_pengajuan')->insertGetId(['nomor' => $number, 'status' => 'menunggu', 'jumlah_dokumen' => count($items), 'total_dibayarkan' => 0,
                    'submitted_by' => Auth::id(), 'submitted_date' => $now, 'created_by' => Auth::id(), 'created_date' => $now]);
                $total = BigDecimal::zero();
                $logged = [];
                foreach ($items as $index => $item) {
                    $row = $rows->get($ids[$index]) ?? self::fail('items', 'Pengajuan #'.$ids[$index].' tidak ditemukan.');
                    if ($row->status !== 'disetujui') {
                        self::fail('items', 'Pengajuan '.$row->nomor.' tidak berstatus Waiting Payment.');
                    }
                    if (in_array((int) $row->id, $locked, true)) {
                        self::fail('items', 'Pengajuan '.$row->nomor.' sudah berada di batch Request Payment lain.');
                    }
                    $ppn = filter_var($item['ppn'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $tax = self::taxes((string) $row->total, $ppn, filter_var($item['pph21'] ?? false, FILTER_VALIDATE_BOOLEAN), filter_var($item['pph23'] ?? false, FILTER_VALIDATE_BOOLEAN));
                    $note = trim((string) ($item['keterangan_finance'] ?? ''));
                    $detail = DB::table('rp_pengajuan_detail')->insertGetId(['id_rp_pengajuan' => $batch, 'id_pengajuan_biaya' => $row->id, 'dpp' => (string) BigDecimal::of((string) $row->total)->toScale(2),
                        'flag_ppn' => (int) $ppn, 'flag_pph21' => $tax['flag_pph21'], 'flag_pph23' => $tax['flag_pph23'], 'nilai_ppn' => $tax['nilai_ppn'], 'nilai_pph' => $tax['nilai_pph'],
                        'dibayarkan' => $tax['dibayarkan'], 'keterangan_finance' => $note === '' ? null : mb_substr($note, 0, 500), 'keputusan' => 'menunggu', 'kunci' => 1,
                        'created_by' => Auth::id(), 'created_date' => $now]);
                    foreach ($stored[$index] ?? [] as $file) {
                        DB::table('rp_pengajuan_lampiran')->insert(['id_rp_pengajuan_detail' => $detail, 'nama_file' => $file['name'], 'file_path' => $file['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
                    }
                    $total = $total->plus($tax['dibayarkan']);
                    $logged[] = $row->nomor.' | dpp '.$row->total.' | dibayarkan '.$tax['dibayarkan'];
                }
                DB::table('rp_pengajuan')->where('id', $batch)->update(['total_dibayarkan' => (string) $total->toScale(2, RoundingMode::HalfUp)]);
                $new = DB::table('rp_pengajuan')->where('id', $batch)->first();
                write_log('Request Payment', 'Ajukan', 'Ajukan Request Payment '.$number.' ('.count($items).' pengajuan)', ['old' => [], 'new' => (array) $new,
                    'detail_changes' => ['Pengajuan' => ['old' => [], 'new' => $logged]]], 'rp_pengajuan', $batch, $number);

                return $new;
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard(array_merge(...array_values($stored ?: [[]])));
            throw $e;
        }
    }

    public static function discardPaths(array $paths): void
    {
        $disk = Storage::build(['driver' => 'local', 'root' => config('labmania.document_root')]);
        foreach ($paths as $path) {
            $disk->delete($path);
        }
    }
}
