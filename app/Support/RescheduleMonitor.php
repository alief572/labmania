<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tab Reschedule Monitoring Peserta (MON-FR-07, MP-NFR-05): satu baris per peserta target konfirmasi ulang pada revisi terakhir quotation.
 * Hanya membaca; semua proses tetap di Quotation.
 */
class RescheduleMonitor
{
    /** Urutan tampil: perlu diproses, belum menjawab (batas terdekat), refund berjalan, selesai. */
    public const KELOMPOK = ['perlu', 'belum', 'refund', 'selesai'];

    private const REFUND = ['menunggu' => 'Menunggu Approval', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'selesai' => 'Selesai'];

    /** @return list<array<string, mixed>> */
    public static function rows(): array
    {
        $answers = DB::table('quotation_peserta_konfirmasi_ulang as a')->join('quotation_peserta as x', 'x.id', '=', 'a.id_quotation_peserta')->join('quotation as q', 'q.id', '=', 'x.id_quotation')
            ->join('penjualan_program as p', 'p.id', '=', 'q.id_penjualan')->leftJoin('ms_user_karyawan as s', 's.id', '=', 'q.id_sales')
            ->whereColumn('a.revisi', 'q.revisi')->where('p.status', 'final')->orderBy('x.id')
            ->get(['a.id', 'a.keputusan', 'a.tgl_isi', 'a.diproses_date', 'x.id as id_peserta', 'x.id_quotation', 'x.nama', 'x.instansi', 'x.no_wa', 'x.status as status_peserta', 'q.id_penjualan', 's.nama as sales']);
        if ($answers->isEmpty()) {
            return [];
        }
        $programs = DB::table('penjualan_program')->whereIn('id', $answers->pluck('id_penjualan')->unique())->get()->keyBy('id');
        $quotes = DB::table('quotation')->whereIn('id', $answers->pluck('id_quotation')->unique())->get()->keyBy('id');
        $titles = Sales::titles($programs->pluck('id_master_program')->unique()->all());
        $jadwal = DB::table('penjualan_program_reschedule')->whereIn('id_penjualan', $programs->keys())->orderBy('id')->get()->groupBy('id_penjualan')
            ->map(fn ($g) => $g->last(fn ($r) => $r->tgl_mulai_lama !== $r->tgl_mulai_baru || $r->tgl_selesai_lama !== $r->tgl_selesai_baru) ?? $g->last());
        $refunds = DB::table('sales_order_refund as r')->join('sales_order as s', 's.id', '=', 'r.id_sales_order')->whereIn('s.id_quotation', $quotes->keys())->where('r.sebab', 'reschedule')
            ->orderBy('r.id')->get(['r.nomor', 'r.status', 'r.revisi', 'r.id_quotation_peserta', 's.id_quotation']);
        $now = Carbon::now('Asia/Jakarta');

        $rows = $answers->map(function ($a) use ($programs, $quotes, $titles, $jadwal, $refunds, $now) {
            $p = $programs[$a->id_penjualan];
            $q = $quotes[$a->id_quotation];
            $b2b = $p->jenis === 'b2b';
            // B2B: satu refund per company (tanpa peserta).
            $refund = $refunds->last(fn ($r) => (int) $r->id_quotation === (int) $q->id && (int) $r->revisi === (int) $q->revisi
                && ($r->id_quotation_peserta === null || (int) $r->id_quotation_peserta === (int) $a->id_peserta));
            $invoice = Reconfirmation::invoice($q, $b2b ? null : (int) $a->id_peserta);
            $deadline = Reconfirmation::deadline($p);
            $selesaiProses = $a->diproses_date !== null;

            if ($refund && $a->keputusan === 'refund') {
                $kelompok = $refund->status === 'selesai' ? 'selesai' : 'refund';
                $status = 'Refund '.$refund->nomor.' · '.self::REFUND[$refund->status];
            } elseif (! $selesaiProses && $a->keputusan === null) {
                $lewat = $now->gt($deadline);
                $sisa = (int) $now->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
                $kelompok = $lewat ? 'perlu' : 'belum';
                $status = $lewat ? 'Lewat hari H, dianggap batal (belum diproses Sales)' : 'Belum menjawab (batas '.(new QuotationPdf)->tgl($deadline->toDateString()).', '.max(0, $sisa).' hari lagi)';
            } elseif (! $selesaiProses) {
                $kelompok = 'perlu';
                $status = match ($a->keputusan) {
                    'batal' => 'Batal ikut, perlu diproses', 'refund' => 'Refund, perlu diproses', 'tidak' => 'Dicoret PIC (B2B)', default => 'Ikut jadwal baru, menunggu Deal ulang',
                };
            } elseif ($a->keputusan === 'pindah_jadwal') {
                $menunggu = Quotation::needsRedeal($q);
                $kelompok = $menunggu ? 'perlu' : 'selesai';
                $status = $menunggu ? 'Ikut jadwal baru, menunggu Deal ulang' : 'Ikut jadwal baru (sudah Deal)';
            } else {
                $kelompok = 'selesai';
                $status = 'Batal, sudah diproses'.(DB::table('invoice')->where('id_quotation', $q->id)->where('status', 'batal')->exists() ? ' (+ invoice dibatalkan)' : '');
            }
            $r = $jadwal[$p->id] ?? null;

            return ['id' => $a->id, 'id_penjualan' => $p->id, 'id_quotation' => $q->id, 'nama' => $a->nama, 'instansi' => $a->instansi, 'no_wa' => $a->no_wa,
                'nomor_program' => Sales::display($p), 'judul' => $titles[$p->id_master_program] ?? '', 'lama' => $r ? [$r->tgl_mulai_lama, $r->tgl_selesai_lama] : null, 'baru' => [$p->tgl_mulai, $p->tgl_selesai],
                'nomor_quotation' => Sales::display($q), 'sales' => $a->sales, 'pembayaran' => $invoice ? ($invoice->tanggal_bayar ? 'Sudah bayar' : 'Belum bayar') : 'Belum ditagih', 'invoice' => $invoice?->nomor,
                'status' => $status, 'kelompok' => $kelompok, 'refund' => $refund?->nomor, 'batas' => $deadline->toDateString()];
        })->all();
        usort($rows, fn ($x, $y) => [array_search($x['kelompok'], self::KELOMPOK), $x['batas'], $x['nama']] <=> [array_search($y['kelompok'], self::KELOMPOK), $y['batas'], $y['nama']]);

        return $rows;
    }
}
