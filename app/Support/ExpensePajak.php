<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * PPN dan PPh pada expense (ESP-FR-30, ESP-FR-31; sama dengan Sendigs Expense_tax). Realisasi = dibayar ke vendor sebelum PPN dan sudah dipotong PPh.
 * Biaya = Realisasi + PPh. Dibayar = Realisasi + PPN. PPh dibagi ke item Kena PPh.
 */
class ExpensePajak
{
    /** @return array{ppn:BigDecimal,pph:BigDecimal,jenis:string} */
    public static function baca(array $in): array
    {
        $nominal = function (string $key, string $label) use ($in): BigDecimal {
            $v = $in[$key] ?? null;
            $v = is_scalar($v) ? trim(str_replace(',', '', (string) $v)) : '';
            if ($v === '') {
                return BigDecimal::zero();
            }
            if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) !== 1) {
                throw ValidationException::withMessages([$key => $label.' harus angka 0 atau lebih (maksimal 13 digit, 2 desimal).']);
            }

            return BigDecimal::of($v)->toScale(2, RoundingMode::HalfUp);
        };

        return ['ppn' => $nominal('ppn', 'PPN'), 'pph' => $nominal('pph', 'PPh'), 'jenis' => ($in['pph_jenis'] ?? '') === '21' ? '21' : '23'];
    }

    /**
     * Bagi PPh ke baris yang dicentang dan bernilai, proporsional; sisa pembulatan di baris terakhir.
     *
     * @param  list<string>  $totals  total tiap baris
     * @param  list<bool>  $kena
     * @return list<string> alokasi per baris
     */
    public static function alokasi(array $totals, array $kena, BigDecimal $pph, int $scale = 2): array
    {
        $out = array_fill(0, count($totals), '0');
        if (! $pph->isPositive()) {
            return $out;
        }
        $pilih = array_values(array_filter(array_keys($totals), fn ($i) => ($kena[$i] ?? false) && BigDecimal::of((string) $totals[$i])->isPositive()));
        if ($pilih === []) {
            throw ValidationException::withMessages(['pph' => 'PPh diisi, tetapi belum ada item yang dicentang Kena PPh.']);
        }
        $dasar = array_reduce($pilih, fn (BigDecimal $s, $i) => $s->plus((string) $totals[$i]), BigDecimal::zero());
        $sisa = $pph;
        foreach ($pilih as $n => $i) {
            $bagian = $n === count($pilih) - 1 ? $sisa : $pph->multipliedBy((string) $totals[$i])->dividedBy($dasar, $scale, RoundingMode::Down);
            $out[$i] = (string) $bagian;
            $sisa = $sisa->minus($bagian);
        }

        return $out;
    }

    /** Akun hutang PPh sesuai jenis, sama dengan yang dipakai jurnal Payment. */
    public static function coaPph(string $jenis): string
    {
        return (string) config('labmania.payment.coa.pph'.($jenis === '21' ? '21' : '23'));
    }

    public static function coaPpn(): string
    {
        return (string) config('labmania.payment.coa.ppn');
    }
}
