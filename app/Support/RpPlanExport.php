<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Export Excel Record Request Payment berformat Plan Cash Flow (Sendigs: Rp_transfer_record::exportPlan, tombol Print per PGJ dan Export Excel Beberapa PGJ).
 * Satu baris per dokumen yang disetujui, dikelompokkan per transfer; Admin dan Jumlah Dibayarkan Bank dicatat sekali per transfer (di dokumen pertamanya).
 * Beda dari Sendigs: tanpa kolom Company (Labmania satu perusahaan) dan tanpa ringkasan saldo per company; sel tidak digabung karena penulis XLSX hanya menulis nilai.
 */
class RpPlanExport
{
    public const STATUS = ['' => 'Semua', 'belum' => 'Belum dibayar', 'dibayar' => 'Sudah dibayar'];

    /**
     * Transfer yang ikut export, urut nomor PGJ lalu urutan transfer. Hanya batch Selesai; transfer Dibatalkan tidak ikut.
     *
     * @param  array{dari?:?string,sampai?:?string,status?:?string,kategori?:?string}  $f  tanggal diputuskan, status bayar ('' semua, belum, dibayar), kategori dokumen
     * @param  ?list<int>  $batchIds  batasi ke PGJ tertentu
     * @return list<array{batch:object,transfer:object,docs:list<object>}>
     */
    public static function groups(array $f, ?array $batchIds = null): array
    {
        $batches = DB::table('rp_pengajuan as b')->where('b.status', 'selesai')
            ->when($f['dari'] ?? null, fn ($q, $v) => $q->whereDate('b.decided_date', '>=', $v))->when($f['sampai'] ?? null, fn ($q, $v) => $q->whereDate('b.decided_date', '<=', $v))
            ->when($batchIds !== null, fn ($q) => $q->whereIn('b.id', $batchIds))->orderBy('b.nomor')->get(['b.id', 'b.nomor', 'b.decided_date']);
        $status = $f['status'] ?? '';
        $kategori = $f['kategori'] ?? '';
        $out = [];
        foreach ($batches as $b) {
            $docs = collect(RequestPayments::items($b->id))->where('keputusan', 'disetujui')->groupBy('id_rp_transfer');
            foreach (RequestPayments::transferRows($b->id) as $t) {
                $list = ($docs[$t->id] ?? collect())->values();
                if (! in_array($t->status, ['disetujui', 'dibayar'], true) || $list->isEmpty()
                    || ($status === 'belum' && $t->status !== 'disetujui') || ($status === 'dibayar' && $t->status !== 'dibayar')
                    || ($kategori !== '' && ! $list->contains(fn ($d) => $d->kategori === $kategori))) {
                    continue;
                }
                $out[] = ['batch' => $b, 'transfer' => $t, 'docs' => $list->all()];
            }
        }

        return $out;
    }

    /**
     * Daftar PGJ untuk modal Export Beberapa PGJ: transfer yang ikut (`count`) dari seluruh transfer PGJ pada periode itu (`all`), berapa yang sudah dibayar, dan total dibayarkan.
     *
     * @return list<array{id:int,nomor:string,decided_date:?string,count:int,all:int,paid:int,net:string}>
     */
    public static function batches(array $f): array
    {
        $live = [];
        foreach (self::groups(['dari' => $f['dari'] ?? null, 'sampai' => $f['sampai'] ?? null]) as $g) {
            $id = (int) $g['batch']->id;
            $live[$id] = $live[$id] ?? ['all' => 0, 'paid' => 0];
            $live[$id]['all']++;
            $live[$id]['paid'] += $g['transfer']->status === 'dibayar' ? 1 : 0;
        }
        $out = [];
        foreach (self::groups($f) as $g) {
            $id = (int) $g['batch']->id;
            $out[$id] = $out[$id] ?? ['id' => $id, 'nomor' => $g['batch']->nomor, 'decided_date' => $g['batch']->decided_date, 'count' => 0, 'net' => '0'] + ($live[$id] ?? ['all' => 0, 'paid' => 0]);
            $out[$id]['count']++;
            $out[$id]['net'] = (string) BigDecimal::of($out[$id]['net'])->plus((string) $g['transfer']->bank_total)->toScale(2);
        }

        return array_values($out);
    }

    /** Admin yang ditanggung dan cara pembayarannya, seperti kolom ADMIN DITANGGUNG Sendigs. */
    private static function bearer(object $t): string
    {
        $admin = (float) $t->admin;
        if (! $admin) {
            return 'Tanpa admin';
        }

        return ($t->bearer === 'company' ? 'Perusahaan' : 'Penerima').' (Rp '.number_format($admin, fmod($admin, 1) ? 2 : 0, ',', '.').($t->bearer === 'recipient' ? ' dipotong dari transfer)' : ' dibayar terpisah)');
    }

    /**
     * Lembar kerja Plan Cash Flow untuk Xlsx::workbook().
     *
     * @param  list<array{batch:object,transfer:object,docs:list<object>}>  $groups
     * @return array{rows:list<list<mixed>>,money:list<int>,bold:list<int>,widths:list<int>}
     */
    public static function sheet(array $groups, string $title, string $subtitle, bool $single): array
    {
        $rows = [[$title], [$subtitle]];
        $head = count($rows);
        $rows[] = ['NO', 'NO. DOKUMEN', 'KATEGORI', 'REQUEST BY', 'KEPERLUAN', 'DPP', 'PPN', 'PPH23', 'PPH21', 'ADMIN', 'DIBAYARKAN', 'JUMLAH DIBAYARKAN BANK', 'NAMA', 'NO. REK', 'NO. PENGAJUAN', 'TRANSFER',
            'ADMIN DITANGGUNG', 'STATUS PEMBAYARAN', 'KETERANGAN PEMBAYARAN'];
        $totals = array_fill(0, 7, 0.0);
        $n = 0;
        foreach ($groups as $g) {
            $t = $g['transfer'];
            $count = count($g['docs']);
            $kategori = implode(' + ', array_unique(array_map(fn ($d) => $d->kategori, $g['docs'])));
            $note = 'Pengajuan '.$kategori.'. '.($count === 1 ? '1 dokumen = 1 payment, transfer ke ' : 'Digabung jadi 1 payment: '.$count.' dokumen ('.implode(', ', array_map(fn ($d) => $d->nomor, $g['docs'])).'), 1x transfer ke ').$t->nama;
            foreach ($g['docs'] as $i => $d) {
                $first = $i === 0;
                $values = [(float) $d->dpp, (float) $d->nilai_ppn, $d->flag_pph23 ? (float) $d->nilai_pph : 0.0, $d->flag_pph21 ? (float) $d->nilai_pph : 0.0,
                    $first ? (float) $t->admin : 0.0, (float) $d->dibayarkan, $first ? (float) $t->bank_total : 0.0];
                $totals = array_map(fn ($sum, $v) => $sum + $v, $totals, $values);
                $rows[] = array_merge([++$n, $d->nomor, $d->kategori, (string) $d->pemohon, $d->keterangan_finance ?: $d->deskripsi], $values, [
                    $first ? $t->nama : '', $first ? trim($t->bank.' - '.$t->no_rek, ' -') : '', $g['batch']->nomor, $first ? 'Transfer '.$t->urutan : '',
                    $first ? self::bearer($t) : '', $first ? ($t->status === 'dibayar' ? 'Sudah dibayar' : 'Belum dibayar') : '', $first ? $note : '']);
            }
        }
        $rows[] = ['', '', '', '', $single ? 'TOTAL' : 'GRAND TOTAL', ...$totals];
        $rows[] = [];
        $rows[] = ['Catatan: DIBAYARKAN = DPP + PPN - PPh per dokumen. ADMIN dan JUMLAH DIBAYARKAN BANK dihitung 1x per transfer, di dokumen pertamanya. JUMLAH DIBAYARKAN BANK = uang keluar bank (ke penerima + admin).'];

        return ['rows' => $rows, 'money' => range(5, 11), 'bold' => [$head], 'widths' => [5, 19, 16, 25, 42, 14, 12, 12, 12, 10, 15, 28, 26, 24, 16, 14, 22, 16, 65]];
    }
}
