<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Kartu Total Sales Order dan rinciannya per Sales (FR-41 [DSO] [DSS]). SO batal tidak dihitung; status sama dengan menu Sales Order. */
class DashboardSo
{
    public const STATUS = ['open', 'siap', 'invoiced', 'gratis'];

    /** @return list<object> SO berlaku dengan status tampil, urut terbaru. $programs = id Penjualan Program dalam periode; null = semua. */
    public static function orders(?array $programs = null): array
    {
        $orders = DB::table('sales_order')->where('status', '<>', 'batal')->when($programs !== null, fn ($q) => $q->whereIn('id_penjualan', $programs))->orderByDesc('id')->get(['id', 'nomor', 'revisi', 'tanggal', 'status', 'id_quotation', 'id_penjualan']);
        $quotes = DB::table('quotation as q')->join('penjualan_program as p', 'p.id', '=', 'q.id_penjualan')->whereIn('q.id', $orders->pluck('id_quotation'))->get(['q.id', 'q.cara_bayar', 'q.is_gratis', 'p.is_gratis as program_gratis'])->keyBy('id');
        $termin = DB::table('quotation_termin')->whereIn('id_quotation', $orders->pluck('id_quotation'))->selectRaw('id_quotation, COUNT(*) as n')->groupBy('id_quotation')->pluck('n', 'id_quotation');
        $billed = DB::table('invoice')->whereIn('id_sales_order', $orders->pluck('id'))->where('status', 'invoiced')->get(['id_sales_order', 'termin_ke'])->groupBy('id_sales_order');

        return $orders->map(function ($so) use ($quotes, $termin, $billed) {
            $invoices = $billed[$so->id] ?? collect();
            $quote = $quotes[$so->id_quotation];
            $perlu = $quote->cara_bayar === 'top' ? max(1, (int) ($termin[$so->id_quotation] ?? 1)) : 1;
            $selesai = $perlu > 1 ? $invoices->pluck('termin_ke')->unique()->count() >= $perlu : $invoices->isNotEmpty();
            $so->status_tampil = $quote->is_gratis || $quote->program_gratis ? 'gratis' : ($selesai ? 'invoiced' : ($so->status === 'siap' ? 'siap' : 'open'));

            return $so;
        })->all();
    }

    /** @return array<string, int> */
    public static function counts(array $orders): array
    {
        $out = array_fill_keys(self::STATUS, 0);
        foreach ($orders as $so) {
            $out[$so->status_tampil]++;
        }

        return ['total' => count($orders)] + $out;
    }

    /** Per Sales quotation sumber SO: quotation dibuat vs SO terbentuk, status, nilai sebelum PPN, dan daftar SO-nya. */
    public static function bySales(?array $period = null): array
    {
        $orders = self::orders($period);
        $quotes = DB::table('quotation')->whereNotNull('id_sales')->when($period !== null, fn ($q) => $q->whereIn('id_penjualan', $period))->get()->keyBy('id');
        $deal = DB::table('quotation_peserta')->whereIn('id_quotation', array_column($orders, 'id_quotation'))->where('status', 'deal')->selectRaw('id_quotation, COUNT(*) as n')->groupBy('id_quotation')->pluck('n', 'id_quotation');
        $programs = DB::table('penjualan_program')->whereIn('id', array_column($orders, 'id_penjualan'))->get(['id', 'nomor', 'revisi', 'id_master_program'])->keyBy('id');
        $titles = Sales::titles($programs->pluck('id_master_program')->unique()->all());
        $names = DB::table('ms_user_karyawan')->whereIn('id', $quotes->pluck('id_sales')->unique())->pluck('nama', 'id');

        $rows = $quotes->groupBy('id_sales')->map(function ($mine, $sales) use ($orders, $deal, $programs, $titles, $names) {
            $list = [];
            foreach ($orders as $so) {
                $q = $mine->firstWhere('id', $so->id_quotation);
                if (! $q) {
                    continue;
                }
                $p = $programs[$so->id_penjualan] ?? null;
                $list[] = ['id' => $so->id, 'nomor' => Sales::display($so), 'tanggal' => $so->tanggal, 'program' => $p ? Sales::display($p) : '', 'judul' => $p ? ($titles[$p->id_master_program] ?? '') : '',
                    'quotation' => Sales::display($q), 'status' => $so->status_tampil, 'nilai' => (float) Quotation::calculate($q, (int) ($deal[$q->id] ?? 0))['dpp']];
            }
            $status = array_fill_keys(self::STATUS, 0);
            foreach ($list as $so) {
                $status[$so['status']]++;
            }

            return ['id' => (int) $sales, 'nama' => $names[$sales] ?? '—', 'quotation' => $mine->count(), 'so' => count($list), 'nilai' => (float) array_sum(array_column($list, 'nilai')), 'status' => $status, 'daftar' => $list];
        })->values()->all();
        usort($rows, fn ($a, $b) => [$b['so'], $a['nama']] <=> [$a['so'], $b['nama']]);

        return $rows;
    }
}
