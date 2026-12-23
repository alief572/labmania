<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Monitoring Budget (fr-nfr-monitoring-budget.md MB-FR-01 – MB-FR-09): budget vs pengajuan vs laporan per program, per kasbon, dan riwayat
 * overbudget. Tanpa tabel baru; angka budget memakai Expenses::budgets (fungsi yang sama dengan halaman Pengajuan Biaya, MB-NFR-01) dan seluruh
 * program dalam filter dihitung dengan query ter-batch, bukan per baris (MB-NFR-02).
 */
class MonitoringBudget
{
    /** Terlambat dilaporkan: kasbon Paid yang laporannya belum disetujui lebih dari 7 hari setelah tanggal selesai acara ([USULAN], Q-MB-02). */
    public const LATE_DAYS = 7;

    /** Lewat batas lapor: $saat lebih dari LATE_DAYS hari setelah acara selesai (Q-ER-05, Q-MB-02). Hanya tanda, tidak memblokir. */
    public static function terlambat(?string $selesai, \Carbon\CarbonInterface|string $saat): bool
    {
        return $selesai !== null && \Carbon\Carbon::parse($saat)->startOfDay()->gt(\Carbon\Carbon::parse($selesai)->startOfDay()->addDays(self::LATE_DAYS));
    }

    public const PAGE = 25;

    private const ACTIVE = ['menunggu', 'disetujui', 'paid'];

    /** Label progres pengajuan (mockup PB_PROG). */
    private const PB_LABEL = ['menunggu' => 'Waiting Approval', 'disetujui' => 'Waiting Payment', 'paid' => 'Paid', 'ditolak' => 'Ditolak', 'batal' => 'Batal'];

    /** @return array{tab: string, tahun: ?int, bulan: ?int, program: ?int, kategori: string, status: string, ob_status: string, q: string, page: int} */
    public static function filters(array $in): array
    {
        $month = isset($in['bulan']) && $in['bulan'] !== '' ? (int) $in['bulan'] : null;

        return ['tab' => $in['tab'] ?? 'program', 'tahun' => isset($in['tahun']) && $in['tahun'] !== '' ? (int) $in['tahun'] : null, 'bulan' => $month,
            'program' => isset($in['program']) && $in['program'] !== '' ? (int) $in['program'] : null, 'kategori' => $in['kategori'] ?? 'all', 'status' => $in['status'] ?? '',
            'ob_status' => $in['ob_status'] ?? '', 'q' => trim((string) ($in['q'] ?? '')), 'page' => max(1, (int) ($in['page'] ?? 1))];
    }

    /** Program Final dalam hak data pengguna dan filter periode/program (MB-FR-02, MB-FR-08). */
    public static function programQuery(array $f, bool $search = true)
    {
        $q = DB::table('penjualan_program as p')->where('p.status', 'final');
        if (! ExpenseReports::privileged()) {
            Expenses::team($q);
        }
        if ($f['tahun']) {
            $from = sprintf('%04d-%02d-01', $f['tahun'], $f['bulan'] ?: 1);
            $to = $f['bulan'] ? date('Y-m-t', strtotime($from)) : sprintf('%04d-12-31', $f['tahun']);
            $q->whereBetween('p.tgl_mulai', [$from, $to]);
        } elseif ($f['bulan']) {
            $q->whereMonth('p.tgl_mulai', $f['bulan']);
        }
        if ($f['program']) {
            $q->where('p.id', $f['program']);
        }
        if ($search && $f['q'] !== '') {
            $v = '%'.$f['q'].'%';
            $q->where(function ($w) use ($v) {
                $w->where('p.nomor', 'like', $v)
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('master_program as m')->join('paket_produk as k', 'k.id', '=', 'm.id_paket_produk')->whereColumn('m.id', 'p.id_master_program')->where('k.judul', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('master_customer as c')->whereColumn('c.id_customer', 'p.id_customer')->where('c.name_customer', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('quotation as qq')->join('ms_user_karyawan as s', 's.id', '=', 'qq.id_sales')->whereColumn('qq.id_penjualan', 'p.id')->where('qq.status', 'deal')->where('s.nama', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('ms_trainer as t')->whereColumn('t.id', 'p.id_trainer')->where('t.nama', 'like', $v));
            });
        }

        return $q;
    }

    private static function n(string|int|float|null $v): float
    {
        return BigDecimal::of((string) ($v ?? 0))->toScale(2)->toFloat();
    }

    /**
     * Seluruh data laporan untuk filter ini; tab aktif dipotong per halaman oleh pemanggil.
     *
     * @return array{summary: array<string, mixed>, program: list<array<string, mixed>>, kasbon: list<array<string, mixed>>, riwayat: list<array<string, mixed>>}
     */
    public static function report(array $f): array
    {
        // Tab Per Program: pencarian memotong daftar program. Tab Per Kasbon dan Riwayat Overbudget: pencarian memotong baris tab itu
        // (mockup listMb: kasbon/pemohon/Expense Report, item, alasan/pengaju), bukan daftar program.
        $programs = self::programQuery($f, ! in_array($f['tab'], ['kasbon', 'riwayat'], true))->orderBy('p.id', 'desc')->get(['p.id', 'p.nomor', 'p.jenis', 'p.id_master_program', 'p.id_customer', 'p.tgl_mulai', 'p.tgl_selesai']);
        $ids = $programs->pluck('id')->all();
        $cats = $f['kategori'] === 'all' ? ['fixed', 'variable'] : [$f['kategori']];
        $titles = Sales::titles($programs->pluck('id_master_program')->unique()->all());
        $customers = DB::table('master_customer')->whereIn('id_customer', $programs->pluck('id_customer')->filter()->all())->pluck('name_customer', 'id_customer');
        $info = [];
        foreach ($programs as $p) {
            $info[$p->id] = ['id' => $p->id, 'nomor' => $p->nomor, 'judul' => $titles[$p->id_master_program] ?? '', 'jenis' => $p->jenis, 'tgl_mulai' => $p->tgl_mulai, 'tgl_selesai' => $p->tgl_selesai,
                'customer' => $p->id_customer ? ($customers[$p->id_customer] ?? '—') : 'Public'];
        }
        if (! $ids) {
            return ['summary' => self::summary([], 0), 'program' => [], 'kasbon' => [], 'riwayat' => []];
        }
        $budgets = Expenses::budgets($ids);

        // Pengajuan aktif per program/kategori/jenis/status.
        $agg = DB::table('pengajuan_biaya')->whereIn('id_penjualan', $ids)->whereIn('tipe_biaya', $cats)->whereIn('status', self::ACTIVE)
            ->selectRaw('id_penjualan, jenis, status, SUM(total) as total')->groupBy('id_penjualan', 'jenis', 'status')->get()->groupBy('id_penjualan');

        // Kasbon Paid beserta laporannya (apa pun statusnya).
        $kasbonRows = DB::table('pengajuan_biaya as k')->join('penjualan_program as p', 'p.id', '=', 'k.id_penjualan')->join('users as u', 'u.id_user', '=', 'k.request_by')
            ->leftJoin('expense_report as r', 'r.id_pengajuan', '=', 'k.id')->where('k.jenis', 'kasbon')->where('k.status', 'paid')->whereIn('k.id_penjualan', $ids)->whereIn('k.tipe_biaya', $cats)
            ->orderByDesc('k.paid_date')->orderByDesc('k.id')->get(['k.id', 'k.nomor', 'k.id_penjualan', 'k.tipe_biaya', 'k.deskripsi', 'k.total', 'k.paid_date', 'p.tgl_selesai', 'u.nm_lengkap as pemohon',
                'r.id as id_er', 'r.nomor as nomor_er', 'r.status as status_er', 'r.total_realisasi', 'r.selisih', 'r.tipe as tipe_er']);
        $today = today();
        $kasbon = [];
        $perProgram = [];
        foreach ($kasbonRows as $k) {
            $approved = $k->id_er && in_array($k->status_er, ExpenseReports::APPROVED, true);
            $late = ! $k->id_er && self::terlambat($k->tgl_selesai, $today);
            $row = ['id' => $k->id, 'nomor' => $k->nomor, 'pemohon' => $k->pemohon, 'paid_date' => $k->paid_date, 'id_penjualan' => $k->id_penjualan, 'program' => $info[$k->id_penjualan]['nomor'], 'judul' => $info[$k->id_penjualan]['judul'],
                'kategori' => $k->tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost', 'deskripsi' => $k->deskripsi, 'kasbon' => self::n($k->total), 'realisasi' => $approved ? self::n($k->total_realisasi) : null,
                'selisih' => $approved ? self::n($k->selisih) : null, 'tipe' => $approved ? ($k->tipe_er === 'lebih_kasbon' ? 'Lebih Kasbon' : ($k->tipe_er === 'lebih_expense' ? 'Lebih Expense' : 'Balance')) : null,
                'expense_report' => $k->id_er ? $k->nomor_er : null, 'status_er' => $k->id_er ? ExpenseReports::LABEL[$k->status_er] : 'Belum dilaporkan', 'status_er_kode' => $k->status_er,
                'umur' => $k->paid_date ? (int) \Carbon\Carbon::parse($k->paid_date)->diffInDays($today) : null, 'terlambat' => $late, 'dilaporkan' => $approved];
            $kasbon[] = $row;
            $p = &$perProgram[$k->id_penjualan];
            $p = $p ?? ['realisasi_kasbon' => 0.0, 'belum' => 0, 'belum_nominal' => 0.0, 'terlambat' => 0, 'lebih_kasbon' => 0.0, 'lebih_expense' => 0.0];
            if ($approved) {
                $p['realisasi_kasbon'] += $row['realisasi'];
                $p['lebih_kasbon'] += max(0, $row['selisih']);
                $p['lebih_expense'] += max(0, -$row['selisih']);
            } else {
                $p['belum']++;
                $p['belum_nominal'] += $row['kasbon'];
                $p['terlambat'] += $late ? 1 : 0;
            }
            unset($p);
        }

        // Per Program.
        $program = [];
        foreach ($programs as $pr) {
            $id = $pr->id;
            $sum = fn (string $field) => array_sum(array_map(fn ($c) => self::n($budgets[$id][$c][$field]), $cats));
            $rows = $agg[$id] ?? collect();
            $kasbonAjuan = $rows->where('jenis', 'kasbon')->sum(fn ($x) => self::n($x->total));
            $dpAjuan = $rows->where('jenis', 'direct_payment')->sum(fn ($x) => self::n($x->total));
            $paid = $rows->where('status', 'paid')->sum(fn ($x) => self::n($x->total));
            $dpPaid = $rows->where('jenis', 'direct_payment')->where('status', 'paid')->sum(fn ($x) => self::n($x->total));
            $x = $perProgram[$id] ?? ['realisasi_kasbon' => 0.0, 'belum' => 0, 'belum_nominal' => 0.0, 'terlambat' => 0, 'lebih_kasbon' => 0.0, 'lebih_expense' => 0.0];
            $budget = $sum('budget');
            $aktual = $sum('aktual');
            $sisa = $sum('sisa');
            $program[] = $info[$id] + ['budget' => $budget, 'overbudget_disetujui' => $sum('overbudget_disetujui'), 'overbudget_menunggu' => $sum('overbudget_menunggu'), 'diajukan_kasbon' => $kasbonAjuan, 'diajukan_dp' => $dpAjuan,
                'diajukan' => $kasbonAjuan + $dpAjuan, 'dibayar' => $paid, 'realisasi' => $x['realisasi_kasbon'] + $dpPaid, 'kasbon_belum' => $x['belum'], 'kasbon_belum_nominal' => $x['belum_nominal'], 'kasbon_terlambat' => $x['terlambat'],
                'lebih_kasbon' => $x['lebih_kasbon'], 'lebih_expense' => $x['lebih_expense'], 'aktual' => $aktual, 'sisa' => $sisa, 'serapan' => $budget > 0 ? round($aktual / $budget, 4) : 0.0,
                'sisa_karena_lebih_expense' => $sisa < 0 && $sum('lebih_expense') > 0];
        }

        // Riwayat Overbudget: semua status, terbaru di atas.
        $history = DB::table('pengajuan_biaya as h')->join('users as u', 'u.id_user', '=', 'h.request_by')->leftJoin('users as a', 'a.id_user', '=', 'h.approved_by')->leftJoin('users as c', 'c.id_user', '=', 'h.closed_by')
            ->whereIn('h.id_penjualan', $ids)->whereIn('h.tipe_biaya', $cats)->where('h.nominal_overbudget', '>', 0)
            ->when($f['ob_status'] === 'disetujui', fn ($q) => $q->whereIn('h.status', ['disetujui', 'paid']))->when(in_array($f['ob_status'], ['menunggu', 'ditolak', 'batal'], true), fn ($q) => $q->where('h.status', $f['ob_status']))
            ->orderByDesc('h.id')->get(['h.id', 'h.nomor', 'h.deskripsi', 'h.tanggal', 'h.jenis', 'h.tipe_biaya', 'h.id_penjualan', 'h.total', 'h.nominal_overbudget', 'h.alasan_overbudget', 'h.status', 'h.approved_date', 'h.alasan_tolak', 'h.closed_date', 'u.nm_lengkap as pengaju', 'a.nm_lengkap as approver', 'c.nm_lengkap as pembatal']);
        $riwayat = $history->map(function ($h) use ($info) {
            $decision = match ($h->status) {
                'menunggu' => 'Menunggu Manajemen', 'ditolak' => 'Ditolak oleh '.($h->approver ?? '—').' ('.substr((string) $h->approved_date, 0, 16).'): '.$h->alasan_tolak,
                'batal' => 'Dibatalkan oleh '.($h->pembatal ?? '—').' ('.substr((string) $h->closed_date, 0, 16).')', default => 'Disetujui oleh '.($h->approver ?? '—').' ('.substr((string) $h->approved_date, 0, 16).')',
            };

            return ['key' => 'pb'.$h->id, 'id' => $h->id, 'id_penjualan' => $h->id_penjualan, 'deskripsi' => $h->deskripsi, 'nomor' => $h->nomor, 'tanggal' => $h->tanggal, 'jenis' => $h->jenis === 'kasbon' ? 'Kasbon' : 'Direct Payment', 'program' => $info[$h->id_penjualan]['nomor'], 'judul' => $info[$h->id_penjualan]['judul'],
                'kategori' => $h->tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost', 'pengaju' => $h->pengaju, 'total' => self::n($h->total), 'overbudget' => self::n($h->nominal_overbudget), 'alasan' => $h->alasan_overbudget,
                'dalam_budget' => self::n($h->total) - self::n($h->nominal_overbudget), 'status' => $h->status, 'status_label' => self::PB_LABEL[$h->status] ?? $h->status, 'keputusan' => $decision,
                // Baris kecil di bawah badge (mockup mbObKep).
                'detail' => match ($h->status) {
                    'menunggu' => 'menunggu Manajemen', 'batal' => 'dibatalkan pengaju',
                    'ditolak' => 'oleh '.($h->approver ?? '—').', '.substr((string) $h->approved_date, 0, 16)."
alasan: ".$h->alasan_tolak,
                    default => 'oleh '.($h->approver ?? '—')."
".substr((string) $h->approved_date, 0, 16),
                }];
        })->all();
        // Request Over Budget (dokumen terpisah sejak 21-12-2026) digabung dengan overbudget pada pengajuan lama.
        $riwayat = collect(array_merge($riwayat, self::requests($ids, $cats, $f['ob_status'], $info)))->sortByDesc(fn ($h) => $h['tanggal'].str_pad((string) $h['id'], 10, '0', STR_PAD_LEFT))->values()->all();

        // Pencarian dan filter status khusus tab.
        $v = mb_strtolower($f['q']);
        $has = fn (array $parts) => str_contains(mb_strtolower(implode(' ', array_map('strval', $parts))), $v);
        if ($f['tab'] === 'kasbon' && $v !== '') {
            $kasbon = array_values(array_filter($kasbon, fn ($k) => $has([$k['nomor'], $k['pemohon'], $k['program'], $k['deskripsi'], $k['expense_report']])));
        }
        if ($f['tab'] === 'riwayat' && $v !== '') {
            $riwayat = array_values(array_filter($riwayat, fn ($h) => $has([$h['nomor'], $h['program'], $h['deskripsi'], $h['alasan'], $h['pengaju']])));
        }
        if ($f['status'] !== '') {
            $kasbon = array_values(array_filter($kasbon, fn ($k) => match ($f['status']) {
                'terlambat' => $k['terlambat'], 'belum' => $k['expense_report'] === null, default => $k['status_er_kode'] === $f['status'],
            }));
        }
        // MB-FR-02: pencarian juga berlaku untuk ringkasan. Di tab Per Kasbon / Riwayat, ringkasan dihitung dari program yang punya baris hasil.
        if ($v !== '' && in_array($f['tab'], ['kasbon', 'riwayat'], true)) {
            $found = array_column($f['tab'] === 'kasbon' ? $kasbon : $riwayat, 'id_penjualan');
            $program = array_values(array_filter($program, fn ($p) => in_array($p['id'], $found)));
        }

        return ['summary' => self::summary($program, count($program)), 'program' => $program, 'kasbon' => $kasbon, 'riwayat' => $riwayat];
    }

    /** @return list<array<string, mixed>> baris Riwayat Overbudget dari Request Over Budget; bentuknya sama dengan baris pengajuan lama. */
    private static function requests(array $ids, array $cats, string $status, array $info): array
    {
        $rows = DB::table('pengajuan_ob as h')->join('users as u', 'u.id_user', '=', 'h.request_by')->leftJoin('users as a', 'a.id_user', '=', 'h.approved_by')->leftJoin('users as c', 'c.id_user', '=', 'h.closed_by')
            ->whereIn('h.id_penjualan', $ids)->whereIn('h.tipe_biaya', $cats)->when($status !== '', fn ($q) => $q->where('h.status', $status))
            ->orderByDesc('h.id')->get(['h.*', 'u.nm_lengkap as pengaju', 'a.nm_lengkap as approver', 'c.nm_lengkap as pembatal']);
        $details = DB::table('pengajuan_ob_detail')->whereIn('id_ob', $rows->pluck('id')->all())->orderBy('id')->get(['id_ob', 'item', 'alasan'])->groupBy('id_ob');

        return $rows->map(function ($h) use ($info, $details) {
            $items = $details[$h->id] ?? collect();
            $decided = ' ('.substr((string) $h->approved_date, 0, 16).')';
            $decision = match ($h->status) {
                'menunggu' => 'Menunggu Approval', 'ditolak' => 'Ditolak oleh '.($h->approver ?? '—').$decided.': '.$h->alasan_tolak,
                'batal' => 'Dibatalkan oleh '.($h->pembatal ?? '—').' ('.substr((string) $h->closed_date, 0, 16).')', default => 'Disetujui oleh '.($h->approver ?? '—').$decided,
            };

            return ['key' => 'ro'.$h->id, 'id' => $h->id, 'id_penjualan' => $h->id_penjualan, 'deskripsi' => $items->pluck('item')->implode(', '), 'nomor' => $h->nomor, 'tanggal' => $h->tanggal, 'jenis' => 'Request Over Budget',
                'program' => $info[$h->id_penjualan]['nomor'], 'judul' => $info[$h->id_penjualan]['judul'], 'kategori' => $h->tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost', 'pengaju' => $h->pengaju,
                'total' => self::n($h->total), 'overbudget' => self::n($h->total), 'alasan' => $items->map(fn ($d) => $d->item.': '.$d->alasan)->implode("\n"), 'dalam_budget' => 0.0,
                'status' => $h->status, 'status_label' => ['menunggu' => 'Menunggu Approval', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'batal' => 'Batal'][$h->status], 'keputusan' => $decision, 'detail' => $decision];
        })->all();
    }

    /** @return array<string, mixed> */
    private static function summary(array $program, int $count): array
    {
        $sum = fn (string $f) => (float) array_sum(array_column($program, $f));
        $cnt = fn (string $f) => (int) array_sum(array_column($program, $f));
        $budget = $sum('budget');
        $aktual = $sum('aktual');

        return ['program' => $count, 'budget' => $budget, 'overbudget_disetujui' => $sum('overbudget_disetujui'), 'overbudget_menunggu' => $sum('overbudget_menunggu'), 'diajukan' => $sum('diajukan'), 'diajukan_kasbon' => $sum('diajukan_kasbon'),
            'diajukan_dp' => $sum('diajukan_dp'), 'dibayar' => $sum('dibayar'), 'realisasi' => $sum('realisasi'), 'kasbon_belum' => $cnt('kasbon_belum'), 'kasbon_belum_nominal' => $sum('kasbon_belum_nominal'), 'kasbon_terlambat' => $cnt('kasbon_terlambat'),
            'aktual' => $aktual, 'sisa' => $sum('sisa'), 'serapan' => $budget > 0 ? round($aktual / $budget, 4) : 0.0, 'lebih_expense' => $sum('lebih_expense')];
    }
}
