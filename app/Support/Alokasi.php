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
 * Alokasi rekening koran bank (specs/docs-to-be/fr-nfr-alokasi.md, USULAN menunggu BA; asal perilaku: RE modul alokasi Sendigs).
 * Pengguna mengunggah CSV rekening koran (BCA, OCBC, BRI); tiap baris di-split ke jenis alokasi 1-8. Alokasi tidak menjurnal dan tidak punya approval; jenis 1, 2, 8 belum punya modul lanjutan
 * (Penerimaan Piutang, Unlocated, Deposit) dan jenis 3-7 hanya muncul di daftar penampung, seperti Sendigs.
 * Beda dari Sendigs: izin per aksi, query terparameter, bank dan format parser dari master (bukan kiriman klien), preview tidak menyimpan dan simpan membaca ulang berkas di server,
 * nomor dikunci + UNIQUE, split dikunci baris, berkas CSV privat (Sendigs: folder publik, tipe bebas, tidak dibuang), tanpa fitur legacy approve/update/delete pending.
 * Arah dana per jenis dan duplikat upload hanya peringatan (keputusan pengguna 11-12-2026).
 */
class Alokasi
{
    public const MENU = 'alokasi';

    public const HISTORY_MENU = 'historical_alokasi';

    public const FILE_PREFIX = 'uploads/rekening_koran/';

    public const MAX_BYTES = 5242880;

    public const ATTEMPTS = 3;

    public const MAX_SPLIT = 20;

    /** Jenis alokasi: label dan arah dana yang lazim (masuk, keluar, dua) untuk peringatan. */
    public const JENIS = [1 => ['Penerimaan Piutang', 'masuk'], 2 => ['Unlocated Penerimaan', 'masuk'], 3 => ['Pengembalian Kasbon', 'masuk'], 4 => ['Mutasi', 'dua'],
        5 => ['Transaksi Bank', 'dua'], 6 => ['Pembayaran', 'keluar'], 7 => ['Alokasi Kalibrasi', 'masuk'], 8 => ['Deposit', 'masuk']];

    /** Menu penampung per jenis. */
    public const PENAMPUNG = [3 => 'alokasi_pengembalian_kasbon', 4 => 'alokasi_mutasi', 5 => 'alokasi_transaksi_bank', 6 => 'alokasi_pembayaran', 7 => 'alokasi_kalibrasi'];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    public static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    // ---- bank -------------------------------------------------------------------------------------------------------------------

    /** Rekening bank aktif beserta format parser; hanya bank yang dikenali parser yang dapat dipakai upload. */
    public static function banks(): array
    {
        return array_map(function ($b) {
            $b['format'] = RekeningKoranParser::formatFor($b['nama_bank'], DB::table('ms_bank')->where('id', $b['id'])->value('bank'));

            return $b;
        }, MasterBank::active());
    }

    private static function bank(mixed $id): array
    {
        $b = collect(self::banks())->firstWhere('id', is_scalar($id) ? (int) $id : 0) ?? self::fail('id_bank', 'Bank belum dipilih atau tidak ditemukan di Master Bank.');

        return $b;
    }

    // ---- parse dan unggah ---------------------------------------------------------------------------------------------------------

    private static function checkFile(mixed $file): UploadedFile
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            self::fail('file', 'Berkas CSV wajib dipilih.');
        }
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)) {
            self::fail('file', 'Berkas harus berekstensi .csv.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            self::fail('file', 'Ukuran berkas maksimal 5 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! str_starts_with((string) $mime, 'text/') && $mime !== 'application/csv' && $mime !== 'application/octet-stream') {
            self::fail('file', 'Isi berkas bukan teks CSV.');
        }

        return $file;
    }

    /**
     * Baca berkas tanpa menyimpan: baris, galat per baris, dan peringatan duplikat.
     *
     * @return array{bank:array<string,mixed>,header:array<string,mixed>,rows:list<array<string,mixed>>,errors:array<int,string>,warnings:list<string>,recent:list<array<string,mixed>>}
     */
    public static function preview(mixed $file, mixed $idBank): array
    {
        $bank = self::bank($idBank);
        $format = $bank['format'] ?? self::fail('id_bank', 'Format rekening koran untuk bank ini belum didukung (BCA, OCBC, dan BRI).');
        $file = self::checkFile($file);
        $parsed = RekeningKoranParser::parse(RekeningKoranParser::read($file->getRealPath()), $format);
        $warnings = [];
        if (DB::table('tr_alokasi')->where('file_hash', hash_file('sha256', $file->getRealPath()))->exists()) {
            $warnings[] = 'Berkas yang sama persis sudah pernah diunggah.';
        }
        $hashes = array_column($parsed['rows'], 'row_hash');
        $dup = $hashes === [] ? 0 : DB::table('tr_alokasi_detail')->where('id_bank', $bank['id'])->whereIn('row_hash', $hashes)->distinct()->count('row_hash');
        if ($dup > 0) {
            $warnings[] = $dup.' transaksi tampaknya sudah ada di alokasi sebelumnya (tanggal, keterangan, nominal, dan saldo sama).';
        }

        return ['bank' => ['id' => $bank['id'], 'nama' => trim(($bank['nama_bank'] ?? '').' '.$bank['rekening'])] , 'header' => $parsed['header'], 'rows' => $parsed['rows'], 'errors' => $parsed['errors'],
            'warnings' => $warnings, 'recent' => self::recent((int) $bank['id'])];
    }

    /** Tiga transaksi terakhir bank terpilih (pembanding saldo saat unggah). @return list<array<string,mixed>> */
    public static function recent(int $idBank): array
    {
        return DB::table('tr_alokasi_detail')->where('id_bank', $idBank)->orderByDesc('tanggal_transaksi')->orderByDesc('id')->limit(3)
            ->get(['tanggal_transaksi', 'reference_no', 'keterangan', 'nominal_debit', 'nominal_kredit', 'saldo'])->map(fn ($r) => ['tanggal_transaksi' => $r->tanggal_transaksi, 'reference_no' => $r->reference_no,
                'keterangan' => $r->keterangan, 'credit' => self::plain($r->nominal_debit), 'debit' => self::plain($r->nominal_kredit), 'saldo' => self::plain($r->saldo)])->all();
    }

    /** AAA/RKN-KRG/<romawi>/<yy>, reset tahunan, dikunci; dipanggil di dalam transaksi. no_alokasi juga UNIQUE. */
    private static function nextNumber(): string
    {
        $yy = now()->format('y');
        $max = 0;
        foreach (DB::table('tr_alokasi')->where('no_alokasi', 'like', '%/'.$yy)->lockForUpdate()->pluck('no_alokasi') as $code) {
            if (preg_match('#^(\d{3})/RKN-KRG/[IVX]+/'.$yy.'$#', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 999) {
            self::fail('nomor', 'Nomor alokasi tahun ini sudah mencapai batas 999.');
        }

        return str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT).'/RKN-KRG/'.self::ROMAN[(int) now()->format('n')].'/'.$yy;
    }

    private static function log(int $detail, string $aksi, string $desc): void
    {
        DB::table('log_alokasi_history')->insert(['id_detail' => $detail, 'aksi' => $aksi, 'deskripsi' => $desc, 'actor' => Auth::id(), 'date' => now()]);
    }

    private static function insertRow(int $header, int $bank, array $r, string $sumber, mixed $now): int
    {
        return DB::table('tr_alokasi_detail')->insertGetId(['id_alokasi' => $header, 'id_bank' => $bank, 'tanggal_transaksi' => $r['tanggal_transaksi'], 'keterangan' => $r['keterangan'], 'cabang' => $r['cabang'] ?: null,
            'nominal_debit' => number_format((float) $r['nominal_debit'], 2, '.', ''), 'nominal_kredit' => number_format((float) $r['nominal_kredit'], 2, '.', ''), 'saldo' => number_format((float) $r['saldo'], 2, '.', ''),
            'reference_no' => $r['reference_no'] ?: null, 'cheque_no' => $r['cheque_no'] ?: null, 'sts' => 0, 'sumber' => $sumber, 'row_hash' => RekeningKoranParser::hash($r), 'created_by' => Auth::id(), 'created_date' => $now]);
    }

    /**
     * Simpan hasil unggah: berkas dibaca ulang di server (bukan dari pratinjau klien); seluruh baris harus valid. Satu transaksi; berkas dibuang bila gagal.
     */
    public static function import(mixed $file, mixed $idBank): object
    {
        $bank = self::bank($idBank);
        $format = $bank['format'] ?? self::fail('id_bank', 'Format rekening koran untuk bank ini belum didukung (BCA, OCBC, dan BRI).');
        $file = self::checkFile($file);
        $parsed = RekeningKoranParser::parse(RekeningKoranParser::read($file->getRealPath()), $format);
        if ($parsed['errors'] !== []) {
            self::fail('file', 'Berkas masih memuat galat pada '.count($parsed['errors']).' baris; perbaiki lalu unggah ulang.');
        }
        $hash = hash_file('sha256', $file->getRealPath());
        $disk = Storage::build(['driver' => 'local', 'root' => config('labmania.document_root'), 'throw' => true]);
        $path = self::FILE_PREFIX.bin2hex(random_bytes(16)).'.csv';
        $disk->put($path, (string) file_get_contents($file->getRealPath()));
        try {
            return DB::transaction(function () use ($bank, $parsed, $hash, $path, $file) {
                $no = self::nextNumber();
                $h = $parsed['header'];
                $now = now();
                $id = DB::table('tr_alokasi')->insertGetId(['no_alokasi' => $no, 'id_bank' => $bank['id'], 'account_no' => mb_substr((string) $h['account_no'], 0, 50) ?: null, 'tanggal_from' => $h['periode_from'], 'tanggal_to' => $h['periode_to'],
                    'saldo_awal' => number_format((float) $h['saldo_awal'], 2, '.', ''), 'total_debit' => number_format((float) $h['total_debit'], 2, '.', ''), 'total_credit' => number_format((float) $h['total_credit'], 2, '.', ''),
                    'saldo_akhir' => number_format((float) $h['saldo_akhir'], 2, '.', ''), 'status' => 'open', 'file_path' => $path, 'file_nama' => mb_substr(basename($file->getClientOriginalName()), 0, 150), 'file_hash' => $hash,
                    'created_by' => Auth::id(), 'created_date' => $now]);
                foreach ($parsed['rows'] as $r) {
                    $detail = self::insertRow($id, (int) $bank['id'], $r, 'upload', $now);
                    self::log($detail, 'UPLOAD_REKENING', 'Unggah rekening koran '.$no.' (baris '.$r['line'].')');
                }
                write_log('Alokasi', 'Tambah', 'Unggah rekening koran '.$no.' ('.count($parsed['rows']).' transaksi)', ['new' => (array) DB::table('tr_alokasi')->where('id', $id)->first()], 'tr_alokasi', $id, $no);

                return (object) ['id' => $id, 'no_alokasi' => $no, 'jumlah' => count($parsed['rows'])];
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    /** Satu baris alokasi manual (hak tambah): bank dari master, tanggal nyata, debit atau kredit saja. */
    public static function manual(array $in): object
    {
        $bank = self::bank($in['id_bank'] ?? null);
        $num = function (string $k, string $label) use ($in): float {
            $v = trim(str_replace(',', '', (string) ($in[$k] ?? '')));
            if ($v === '') {
                return 0.0;
            }
            if (preg_match('/^\d{1,15}(\.\d{1,2})?$/', $v) !== 1) {
                self::fail($k, $label.' harus angka tidak negatif (maksimal 2 desimal).');
            }

            return (float) $v;
        };
        $tgl = RekeningKoranParser::date($in['tanggal_transaksi'] ?? '') ?? self::fail('tanggal_transaksi', 'Tanggal transaksi tidak valid.');
        $ket = trim((string) ($in['keterangan'] ?? ''));
        if ($ket === '' || mb_strlen($ket) > 255) {
            self::fail('keterangan', 'Keterangan wajib diisi (maksimal 255 karakter).');
        }
        $debit = $num('nominal_debit', 'Debit');
        $kredit = $num('nominal_kredit', 'Kredit');
        if (($debit == 0.0 && $kredit == 0.0) || ($debit > 0 && $kredit > 0)) {
            self::fail('nominal_debit', 'Isi salah satu: Debit atau Kredit (tidak boleh nol semua atau terisi keduanya).');
        }
        $saldo = trim(str_replace(',', '', (string) ($in['saldo'] ?? '')));
        if (preg_match('/^-?\d{1,15}(\.\d{1,2})?$/', $saldo === '' ? '0' : $saldo) !== 1) {
            self::fail('saldo', 'Saldo bukan angka.');
        }
        $row = ['tanggal_transaksi' => $tgl, 'keterangan' => $ket, 'cabang' => '', 'nominal_debit' => $debit, 'nominal_kredit' => $kredit, 'saldo' => (float) ($saldo === '' ? 0 : $saldo),
            'reference_no' => mb_substr(trim((string) ($in['reference_no'] ?? '')), 0, 100), 'cheque_no' => mb_substr(trim((string) ($in['cheque_no'] ?? '')), 0, 100)];

        return DB::transaction(function () use ($bank, $row, $debit, $kredit) {
            $no = self::nextNumber();
            $now = now();
            $id = DB::table('tr_alokasi')->insertGetId(['no_alokasi' => $no, 'id_bank' => $bank['id'], 'tanggal_from' => $row['tanggal_transaksi'], 'tanggal_to' => $row['tanggal_transaksi'], 'total_debit' => $debit, 'total_credit' => $kredit,
                'saldo_akhir' => $row['saldo'], 'status' => 'open', 'created_by' => Auth::id(), 'created_date' => $now]);
            $detail = self::insertRow($id, (int) $bank['id'], $row, 'manual', $now);
            self::log($detail, 'MANUAL_INSERT', 'Alokasi manual '.$no.': '.$row['keterangan']);
            write_log('Alokasi', 'Tambah', 'Alokasi manual '.$no, ['new' => (array) DB::table('tr_alokasi_detail')->where('id', $detail)->first()], 'tr_alokasi_detail', $detail, $no);

            return (object) ['id' => $detail, 'no_alokasi' => $no];
        }, self::ATTEMPTS);
    }

    // ---- daftar -----------------------------------------------------------------------------------------------------------------

    /** Satu baris per transaksi bank beserta total alokasi dan jenis split. */
    public static function listQuery(): Builder
    {
        $used = '(select coalesce(sum(s.nominal), 0) from tr_alokasi_split s where s.id_detail = d.id)';
        $jenis = '(select group_concat(distinct s2.jenis) from tr_alokasi_split s2 where s2.id_detail = d.id)';

        return DB::table('tr_alokasi_detail as d')->join('ms_bank as b', 'b.id', '=', 'd.id_bank')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->join('tr_alokasi as h', 'h.id', '=', 'd.id_alokasi')
            ->select(['d.id', 'h.no_alokasi', 'd.tanggal_transaksi', 'd.keterangan', 'd.reference_no', 'd.nominal_debit', 'd.nominal_kredit', 'd.saldo', 'd.sts', 'l.nama_bank', 'b.rekening', 'b.nama as nama_rekening',
                DB::raw($used.' as terpakai'), DB::raw($jenis.' as jenis_list')]);
    }

    public static function filter(Builder $q, array $f): void
    {
        $q->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('d.tanggal_transaksi', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('d.tanggal_transaksi', '<=', $v))
            ->when($f['bank'] ?? null, fn ($w, $v) => $w->where('d.id_bank', (int) $v))
            ->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('d.keterangan', 'like', '%'.$v.'%')->orWhere('d.reference_no', 'like', '%'.$v.'%')->orWhere('h.no_alokasi', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        $total = self::dec($r->nominal_kredit)->isPositive() ? self::dec($r->nominal_kredit) : self::dec($r->nominal_debit);
        $used = self::dec($r->terpakai);
        $sisa = $total->minus($used);
        $status = $used->isZero() ? 'open' : ($sisa->isGreaterThan('0.01') ? 'sebagian' : 'selesai');
        $jenis = array_values(array_filter(array_map('intval', explode(',', (string) $r->jenis_list))));

        return ['id' => (int) $r->id, 'no_alokasi' => $r->no_alokasi, 'tanggal_transaksi' => $r->tanggal_transaksi, 'bank' => trim(($r->nama_bank ?? '').' '.$r->rekening), 'rekening_nama' => $r->nama_rekening, 'keterangan' => $r->keterangan,
            'reference_no' => $r->reference_no, 'nominal_debit' => self::plain($r->nominal_debit), 'nominal_kredit' => self::plain($r->nominal_kredit), 'saldo' => self::plain($r->saldo), 'status' => $status,
            'sisa' => self::plain($sisa->isNegative() ? 0 : $sisa), 'jenis' => array_map(fn ($j) => ['kode' => $j, 'label' => self::JENIS[$j][0] ?? (string) $j], $jenis)];
    }

    /** Transaksi untuk modal Split: header baca-saja, sisa yang harus dialokasikan, split yang sudah ada. @return array<string,mixed> */
    public static function splitView(int $id): array
    {
        $d = self::listQuery()->where('d.id', $id)->first() ?? abort(404);
        $row = self::rowView($d);
        $splits = DB::table('tr_alokasi_split')->where('id_detail', $id)->orderBy('id')->get(['jenis', 'nominal'])->map(fn ($s) => ['jenis' => (int) $s->jenis, 'label' => self::JENIS[$s->jenis][0] ?? (string) $s->jenis,
            'nominal' => self::plain($s->nominal)])->all();
        $masuk = self::dec($d->nominal_debit)->isPositive();

        return $row + ['arah' => $masuk ? 'masuk' : 'keluar', 'total' => self::plain($masuk ? $d->nominal_debit : $d->nominal_kredit), 'splits' => $splits, 'jenis_options' => array_map(fn ($k, $v) => ['kode' => $k, 'label' => $v[0], 'arah' => $v[1]],
            array_keys(self::JENIS), array_values(self::JENIS))];
    }

    /**
     * Simpan split: jenis 1-8, nominal > 0, total sama dengan sisa (±0,01); baris dikunci sehingga dua permintaan bersamaan hanya satu yang berhasil.
     * Arah dana yang tidak lazim untuk jenisnya hanya mengembalikan peringatan (keputusan pengguna).
     *
     * @return object{id:int,warnings:list<string>}
     */
    public static function saveSplit(int $id, mixed $rows): object
    {
        if (! is_array($rows) || $rows === []) {
            self::fail('splits', 'Tambahkan minimal satu baris alokasi.');
        }
        if (count($rows) > self::MAX_SPLIT) {
            self::fail('splits', 'Maksimal '.self::MAX_SPLIT.' baris alokasi.');
        }

        return DB::transaction(function () use ($id, $rows) {
            $d = DB::table('tr_alokasi_detail')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $masuk = self::dec($d->nominal_debit)->isPositive();
            $total = $masuk ? self::dec($d->nominal_debit) : self::dec($d->nominal_kredit);
            $used = self::dec(DB::table('tr_alokasi_split')->where('id_detail', $id)->sum('nominal'));
            $sisa = $total->minus($used);
            if (! $sisa->isGreaterThan('0.01')) {
                self::fail('splits', 'Transaksi ini sudah dialokasikan seluruhnya.');
            }
            $sum = BigDecimal::zero();
            $out = [];
            $warnings = [];
            foreach (array_values($rows) as $i => $r) {
                $n = $i + 1;
                $jenis = is_array($r) && isset($r['jenis']) && is_scalar($r['jenis']) && ctype_digit((string) $r['jenis']) ? (int) $r['jenis'] : 0;
                if (! isset(self::JENIS[$jenis])) {
                    self::fail('splits', "Baris {$n}: jenis alokasi belum dipilih.");
                }
                $nom = is_array($r) && isset($r['nominal']) && is_scalar($r['nominal']) ? trim(str_replace(',', '', (string) $r['nominal'])) : '';
                if (preg_match('/^\d{1,15}(\.\d{1,2})?$/', $nom) !== 1 || ! self::dec($nom)->isPositive()) {
                    self::fail('splits', "Baris {$n}: nominal harus angka lebih besar dari 0.");
                }
                $sum = $sum->plus($nom);
                $arah = self::JENIS[$jenis][1];
                if ($arah !== 'dua' && (($arah === 'masuk') !== $masuk)) {
                    $warnings[] = 'Baris '.$n.': '.self::JENIS[$jenis][0].' lazimnya untuk dana '.$arah.', transaksi ini dana '.($masuk ? 'masuk' : 'keluar').'.';
                }
                $out[] = ['jenis' => $jenis, 'nominal' => (string) self::dec($nom)->toScale(2)];
            }
            if ($sum->minus($sisa)->abs()->isGreaterThan('0.01')) {
                self::fail('splits', 'Total alokasi ('.self::plain($sum).') harus sama dengan sisa transaksi ('.self::plain($sisa).').');
            }
            $now = now();
            foreach ($out as $r) {
                DB::table('tr_alokasi_split')->insert(['id_detail' => $id, 'jenis' => $r['jenis'], 'nominal' => $r['nominal'], 'created_by' => Auth::id(), 'created_date' => $now]);
            }
            DB::table('tr_alokasi_detail')->where('id', $id)->update(['sts' => 1]);
            if (! DB::table('tr_alokasi_detail')->where('id_alokasi', $d->id_alokasi)->where('sts', 0)->exists()) {
                DB::table('tr_alokasi')->where('id', $d->id_alokasi)->update(['status' => 'selesai']);
            }
            $desc = implode(', ', array_map(fn ($r) => self::JENIS[$r['jenis']][0].' (Rp '.self::plain($r['nominal']).')', $out));
            self::log($id, 'SPLIT_ALOKASI', 'Split alokasi transaksi menjadi: '.$desc);
            write_log('Alokasi', 'Alokasi', 'Split alokasi transaksi #'.$id.': '.$desc, ['new' => $out], 'tr_alokasi_detail', $id, (string) DB::table('tr_alokasi')->where('id', $d->id_alokasi)->value('no_alokasi'));

            return (object) ['id' => $id, 'warnings' => $warnings];
        }, self::ATTEMPTS);
    }

    /** Detail alokasi (modal Detail): header transaksi dan split. */
    public static function detail(int $id): array
    {
        $v = self::splitView($id);
        unset($v['jenis_options']);

        return $v;
    }

    // ---- penampung dan riwayat ----------------------------------------------------------------------------------------------------

    /** Split satu jenis beserta transaksi bank asalnya (penampung 3-7). */
    public static function penampungQuery(int $jenis): Builder
    {
        return DB::table('tr_alokasi_split as s')->join('tr_alokasi_detail as d', 'd.id', '=', 's.id_detail')->join('ms_bank as b', 'b.id', '=', 'd.id_bank')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')
            ->where('s.jenis', $jenis)->select(['s.id', 'd.tanggal_transaksi', 'd.reference_no', 'd.keterangan', 'l.nama_bank', 'b.rekening', 's.nominal']);
    }

    public static function penampungFilter(Builder $q, array $f): void
    {
        $q->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('d.tanggal_transaksi', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('d.tanggal_transaksi', '<=', $v))
            ->when($f['bank'] ?? null, fn ($w, $v) => $w->where('d.id_bank', (int) $v));
    }

    public static function penampungRow(object $r): array
    {
        return ['id' => (int) $r->id, 'tanggal_transaksi' => $r->tanggal_transaksi, 'reference_no' => $r->reference_no, 'bank' => trim(($r->nama_bank ?? '').' '.$r->rekening), 'keterangan' => $r->keterangan, 'nominal' => self::plain($r->nominal)];
    }

    /** Riwayat semua aksi alokasi (Historical Alokasi). */
    public static function historyQuery(): Builder
    {
        return DB::table('log_alokasi_history as g')->join('tr_alokasi_detail as d', 'd.id', '=', 'g.id_detail')->join('tr_alokasi as h', 'h.id', '=', 'd.id_alokasi')->leftJoin('users as u', 'u.id_user', '=', 'g.actor')
            ->select(['g.id', 'g.date', 'g.aksi', 'g.deskripsi', 'h.no_alokasi', 'd.tanggal_transaksi', 'd.keterangan', 'u.nm_lengkap as oleh']);
    }
}
