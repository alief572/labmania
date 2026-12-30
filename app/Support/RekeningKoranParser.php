<?php

namespace App\Support;

/**
 * Parser rekening koran CSV per bank (specs/docs-to-be/fr-nfr-alokasi.md, USULAN menunggu BA; asal perilaku: RE Rekening_koran_parser Sendigs).
 * Format BCA (header "No. rekening : ", data mulai baris ke-8, kolom Tanggal, Keterangan, Cabang, Mutasi "1,000.00 CR|DB", Saldo) dan OCBC (header "PERIOD :", data mulai baris ke-11,
 * kolom Tanggal, -, Ref, Cheque, Keterangan, Kredit, Debit, Saldo). Konvensi Sendigs dipertahankan: nominal_debit = uang masuk (CR), nominal_kredit = uang keluar (DB).
 * Format BRI (e-Statement BRImo disimpan sebagai CSV, bukan dari Sendigs): header kolom di baris 1, dibaca menurut nama kolom; lihat bri().
 * Beda dari Sendigs: format dipilih dari master bank (bukan kiriman klien), baris pendek tidak memicu notice, tanggal ketat (d/m/Y, d-m-Y, Y-m-d), baris tanpa tanggal valid dilaporkan
 * sebagai galat (Sendigs menyimpan teks apa adanya), dan baris PEND (transaksi pending) tidak dapat dialokasikan.
 */
class RekeningKoranParser
{
    public const BCA = 'bca';

    public const OCBC = 'ocbc';

    public const BRI = 'bri';

    private const BRI_KOLOM = ['NOREK', 'TGL_TRAN', 'DESK_TRAN', 'SALDO_AWAL_MUTASI', 'MUTASI_DEBET', 'MUTASI_KREDIT', 'SALDO_AKHIR_MUTASI', 'TLBDS1', 'REMARK_CUSTOM'];

    /** Format parser dari baris master bank: dikenali dari nama bank (BCA/Central Asia, OCBC/NISP, BRI/Bank Rakyat Indonesia) atau id list_bank bawaan Sendigs (7 dan 22). */
    public static function formatFor(?string $namaBank, mixed $idBank): ?string
    {
        $n = mb_strtolower((string) $namaBank);
        if (str_contains($n, 'ocbc') || str_contains($n, 'nisp')) {
            return self::OCBC;
        }
        if (str_contains($n, 'bca') || str_contains($n, 'central asia')) {
            return self::BCA;
        }
        if (preg_match('/\bbri\b|\bbank rakyat indonesia\b/', $n) === 1) {
            return self::BRI;
        }

        return match ((string) $idBank) {
            '7' => self::BCA,
            '22' => self::OCBC,
            default => null,
        };
    }

    /** Baca isi CSV jadi baris; pemisah ',' atau ';' dideteksi di luar tanda kutip (nominal BCA "100,000,000.00 CR" berisi koma di dalam kutip). */
    public static function read(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $text = implode("\n", $lines);
        $unquoted = preg_replace('/"[^"]*"/', '', $text) ?? '';
        $delimiter = substr_count($unquoted, ';') > substr_count($unquoted, ',') ? ';' : ',';

        return array_map(fn ($line) => str_getcsv(ltrim($line, "\xEF\xBB\xBF"), $delimiter, '"', '\\'), $lines);
    }

    /** Angka dari sel ("1,000.00", "1,000.00 CR"); null bila bukan angka. */
    private static function num(mixed $v): ?float
    {
        $s = str_replace([',', ' ', 'CR', 'DB', 'cr', 'db'], '', trim((string) $v));
        if ($s === '') {
            return 0.0;
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $s) === 1 ? (float) $s : null;
    }

    /** Tanggal Y-m-d dari d/m/Y, d-m-Y, atau Y-m-d; null bila tidak valid. */
    public static function date(mixed $v): ?string
    {
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) === 1) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $s, $m) === 1) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return $y > 2000 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    private static function periode(string $text): array
    {
        $parts = explode(' - ', trim($text));

        return [self::date($parts[0] ?? ''), self::date($parts[1] ?? '')];
    }

    /**
     * @param  list<list<string>>  $csv
     * @return array{header:array<string,mixed>,rows:list<array<string,mixed>>,errors:array<int,string>}
     */
    public static function parse(array $csv, string $format): array
    {
        $h = ['account_no' => '', 'periode_from' => null, 'periode_to' => null, 'saldo_awal' => null, 'total_debit' => null, 'total_credit' => null, 'saldo_akhir' => null];
        $rows = [];
        $errors = [];
        if ($format === self::BRI) {
            ['header' => $bri, 'rows' => $rows, 'errors' => $errors] = self::bri($csv);
            $h = array_merge($h, $bri);
            $csv = []; // sudah dibaca; lanjut ke hash dan total di bawah
        }
        foreach ($csv as $i => $item) {
            $line = $i + 1;
            $c = fn (int $k) => isset($item[$k]) ? trim((string) $item[$k]) : '';
            if ($format === self::BCA) {
                $first = $c(0);
                foreach (['No. rekening : ' => 'account_no', 'Saldo Awal : ' => 'saldo_awal', 'Mutasi Debet : ' => 'total_debit', 'Mutasi Kredit : ' => 'total_credit', 'Saldo Akhir : ' => 'saldo_akhir'] as $label => $key) {
                    if (str_contains($first, $label) && ($h[$key] === null || $h[$key] === '')) {
                        $raw = trim(str_replace($label, '', $first));
                        $h[$key] = $key === 'account_no' ? $raw : self::num($raw);
                    }
                }
                if (str_contains($first, 'Periode : ') && $h['periode_from'] === null) {
                    [$h['periode_from'], $h['periode_to']] = self::periode(str_replace('Periode : ', '', $first));
                }
                if ($line < 8 || $first === '') {
                    continue;
                }
                $amount = self::num($c(3));
                $in = str_contains(strtoupper($c(3)), 'CR');
                if ($amount === null) {
                    $errors[$line] = 'Mutasi bukan angka ('.$c(3).')';

                    continue;
                }
                if ($amount <= 0) {
                    continue; // baris ringkasan atau tanpa mutasi
                }
                $tgl = self::date($first);
                if ($tgl === null) {
                    $errors[$line] = strtoupper($first) === 'PEND' ? 'Transaksi PEND (pending) belum dapat dialokasikan' : 'Tanggal tidak valid ('.$first.')';

                    continue;
                }
                $rows[] = ['line' => $line, 'tanggal_transaksi' => $tgl, 'keterangan' => $c(1), 'cabang' => $c(2), 'nominal_debit' => $in ? $amount : 0.0, 'nominal_kredit' => $in ? 0.0 : $amount,
                    'saldo' => self::num($c(4)) ?? 0.0, 'reference_no' => '', 'cheque_no' => ''];

                continue;
            }
            // OCBC
            $first = $c(0);
            if ($line === 2) {
                $h['saldo_awal'] = self::num($c(7));
            }
            if (str_contains($first, 'PERIOD :') && $h['periode_from'] === null) {
                [$h['periode_from'], $h['periode_to']] = self::periode(str_replace('/', '-', $c(1)));
            }
            if (str_contains($first, 'ACCOUNT NO :') && $h['account_no'] === '') {
                $h['account_no'] = $c(1);
            }
            if (str_contains($first, 'TOTAL DEBIT :') && $h['total_credit'] === null) {
                $h['total_credit'] = self::num($c(2));
            }
            if (str_contains($first, 'TOTAL CREDIT :') && $h['total_debit'] === null) {
                $h['total_debit'] = self::num($c(2));
            }
            if (str_contains($c(6), 'CLOSING BALANCE :') && $h['saldo_akhir'] === null) {
                $h['saldo_akhir'] = self::num($c(7));
            }
            if ($line < 11 || $first === '') {
                continue;
            }
            $tgl = self::date($first);
            $kredit = self::num($c(5));
            $debit = self::num($c(6));
            if ($tgl === null) {
                if (($debit ?? 0) > 0 || ($kredit ?? 0) > 0) {
                    $errors[$line] = 'Tanggal tidak valid ('.$first.')';
                }

                continue;
            }
            if ($kredit === null || $debit === null) {
                $errors[$line] = 'Debit atau kredit bukan angka';

                continue;
            }
            if ($debit <= 0 && $kredit <= 0) {
                continue;
            }
            $rows[] = ['line' => $line, 'tanggal_transaksi' => $tgl, 'keterangan' => $c(4), 'cabang' => '', 'nominal_debit' => $debit, 'nominal_kredit' => $kredit,
                'saldo' => self::num($c(7)) ?? 0.0, 'reference_no' => str_replace("'", '', $c(2)), 'cheque_no' => $c(3)];
        }
        foreach ($rows as $n => $r) {
            if ($r['nominal_debit'] > 0 && $r['nominal_kredit'] > 0) {
                $errors[$r['line']] = 'Debit dan kredit terisi bersamaan';
            }
            $rows[$n]['row_hash'] = self::hash($r);
        }
        if ($rows === [] && $errors === []) {
            $errors[0] = 'Tidak ada transaksi yang terbaca. Periksa pilihan bank dan format berkas.';
        }
        $h['total_debit'] ??= array_sum(array_column($rows, 'nominal_debit'));
        $h['total_credit'] ??= array_sum(array_column($rows, 'nominal_kredit'));

        return ['header' => $h, 'rows' => $rows, 'errors' => $errors];
    }

    /**
     * BRI: tanggal wajib Y-m-d (jam dibuang) dan angka wajib bertitik desimal tanpa koma, karena Excel dapat menukar tanggal/bulan atau menulis "229761348,63".
     * Saldo tiap baris harus cocok dengan mutasinya dan bersambung dari baris sebelumnya, sehingga baris yang hilang atau berubah ketahuan.
     *
     * @param  list<list<string>>  $csv
     * @return array{header:array<string,mixed>,rows:list<array<string,mixed>>,errors:array<int,string>}
     */
    private static function bri(array $csv): array
    {
        $kolom = array_flip(array_map(fn ($v) => strtoupper(trim((string) $v)), $csv[0] ?? []));
        $hilang = array_filter(self::BRI_KOLOM, fn ($k) => ! isset($kolom[$k]));
        if ($hilang !== []) {
            return ['header' => [], 'rows' => [], 'errors' => [1 => 'Bukan format CSV BRI, kolom tidak ditemukan: '.implode(', ', $hilang)]];
        }
        $h = [];
        $rows = [];
        $errors = [];
        $sen = fn (float $v): int => (int) round($v * 100);
        $saldoSebelum = null;
        foreach (array_slice($csv, 1, null, true) as $i => $item) {
            $line = $i + 1;
            if (trim(implode('', $item)) === '') {
                continue;
            }
            $c = fn (string $k) => trim((string) ($item[$kolom[$k]] ?? ''));
            $angka = [];
            foreach (['SALDO_AWAL_MUTASI', 'MUTASI_DEBET', 'MUTASI_KREDIT', 'SALDO_AKHIR_MUTASI'] as $k) {
                $angka[$k] = preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $c($k)) === 1 ? (float) $c($k) : null;
            }
            [$awal, $keluar, $masuk, $akhir] = array_values($angka);
            $sebelum = $saldoSebelum;
            $saldoSebelum = $akhir;
            $salah = array_keys($angka, null, true);
            if ($salah !== []) {
                $errors[$line] = $salah[0].' bukan angka yang valid ('.$c($salah[0]).'); gunakan titik desimal tanpa pemisah ribuan';

                continue;
            }
            $tgl = preg_match('/^(\d{4}-\d{2}-\d{2})( \d{1,2}:\d{2}(:\d{2})?)?$/', $c('TGL_TRAN'), $m) === 1 ? self::date($m[1]) : null;
            if ($tgl === null) {
                $errors[$line] = 'Tanggal tidak valid ('.$c('TGL_TRAN').'); format BRI harus YYYY-MM-DD';

                continue;
            }
            if ($keluar < 0 || $masuk < 0) {
                $errors[$line] = 'Mutasi tidak boleh minus';

                continue;
            }
            if ($sen($awal) - $sen($keluar) + $sen($masuk) !== $sen($akhir)) {
                $errors[$line] = 'Saldo akhir tidak cocok dengan saldo awal dan mutasi';

                continue;
            }
            if ($sebelum !== null && $sen($sebelum) !== $sen($awal)) {
                $errors[$line] = 'Saldo tidak bersambung dengan baris sebelumnya; mungkin ada transaksi yang hilang';

                continue;
            }
            $h['account_no'] ??= $c('NOREK');
            $h['saldo_awal'] ??= $awal;
            $h['saldo_akhir'] = $akhir;
            $h['periode_from'] = min($h['periode_from'] ?? $tgl, $tgl);
            $h['periode_to'] = max($h['periode_to'] ?? $tgl, $tgl);
            if ($keluar <= 0 && $masuk <= 0) {
                continue;
            }
            $ket = $c('DESK_TRAN');
            $remark = $c('REMARK_CUSTOM');
            if ($remark !== '' && ! str_contains($ket, $remark)) {
                $ket = $ket === '' ? $remark : $ket.' | '.$remark;
            }
            $rows[] = ['line' => $line, 'tanggal_transaksi' => $tgl, 'keterangan' => $ket, 'cabang' => '', 'nominal_debit' => $masuk, 'nominal_kredit' => $keluar,
                'saldo' => $akhir, 'reference_no' => str_starts_with($c('TLBDS1'), 'ESB:') ? $c('TLBDS1') : '', 'cheque_no' => ''];
        }

        return ['header' => $h, 'rows' => $rows, 'errors' => $errors];
    }

    /** Sidik jari satu baris untuk peringatan duplikat: tanggal, keterangan, nominal, saldo, referensi. */
    public static function hash(array $r): string
    {
        return hash('sha256', implode('|', [$r['tanggal_transaksi'], mb_strtolower(trim((string) $r['keterangan'])), number_format((float) $r['nominal_debit'], 2, '.', ''),
            number_format((float) $r['nominal_kredit'], 2, '.', ''), number_format((float) $r['saldo'], 2, '.', ''), (string) $r['reference_no']]));
    }
}
