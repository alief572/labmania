<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Laporan Profit Loss Penjualan (fr-nfr-profit-loss-penjualan.md PL-FR-01 – PL-FR-14). Hanya membaca, tanpa tabel baru.
 * Plan = costing Final (Sales::costingOf, satu sumber rumus dengan simulasi). Aktual = Invoice tersimpan - Refund selesai - biaya
 * (Expense Report Selesai + Direct Payment Paid). Semua program dihitung dengan query ter-batch (PL-NFR-05).
 */
class ProfitLoss
{
    private const KUNCI = ['peserta', 'pendapatan', 'diskon', 'refund', 'bersih', 'fixed', 'variable', 'biaya', 'profit', 'd_peserta', 'd_diskon', 'd_gratis', 'd_lain', 'n_gratis'];

    public static function filters(array $in): array
    {
        return ['tahun' => isset($in['tahun']) && $in['tahun'] !== '' ? (int) $in['tahun'] : null, 'bulan' => isset($in['bulan']) && $in['bulan'] !== '' ? (int) $in['bulan'] : null,
            'jenis' => $in['jenis'] ?? '', 'hasil' => $in['hasil'] ?? '', 'q' => trim((string) ($in['q'] ?? ''))];
    }

    /** Program Final yang sudah Closed dalam hak data pengguna (PL-FR-02, PL-FR-12). Program Batal tidak berstatus final. */
    public static function programs()
    {
        $q = DB::table('penjualan_program as p')->where('p.status', 'final')->whereNotNull('p.closed_date');
        if (! ExpenseReports::privileged()) {
            Expenses::team($q);
        }

        return $q;
    }

    /** @return array{rows: list<array<string, mixed>>, total: array<string, mixed>} */
    public static function report(array $f, ?int $only = null): array
    {
        $q = self::programs()->leftJoin('master_customer as c', 'c.id_customer', '=', 'p.id_customer')->leftJoin('users as u', 'u.id_user', '=', 'p.closed_by');
        if ($only) {
            $q->where('p.id', $only);
        }
        if ($f['tahun']) {
            $q->whereYear('p.tgl_mulai', $f['tahun']);
        }
        if ($f['bulan']) {
            $q->whereMonth('p.tgl_mulai', $f['bulan']);
        }
        if ($f['jenis'] !== '') {
            $q->where('p.jenis', $f['jenis']);
        }
        $rows = self::rows($q->orderByDesc('p.tgl_mulai')->orderByDesc('p.id')->get(['p.*', 'c.name_customer', 'u.nm_lengkap as closed_nama']));
        if ($f['q'] !== '') {
            $v = mb_strtolower($f['q']);
            $rows = array_filter($rows, fn ($r) => str_contains(mb_strtolower($r['nomor'].' '.$r['judul'].' '.$r['customer']), $v));
        }
        if ($f['hasil'] !== '') {
            $rows = array_filter($rows, fn ($r) => ($f['hasil'] === 'rugi') === ($r['akt']['profit'] < 0));
        }
        $rows = array_values($rows);
        $total = ['program' => count($rows), 'rugi' => count(array_filter($rows, fn ($r) => ! $r['is_gratis'] && $r['akt']['profit'] < 0)),
            'gratis' => count(array_filter($rows, fn ($r) => $r['is_gratis']))];
        foreach (['plan', 'akt'] as $sisi) {
            foreach (self::KUNCI as $k) {
                $total[$sisi][$k] = (float) array_sum(array_map(fn ($r) => $r[$sisi][$k], $rows));
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** Aktual dan rencana per program (dipakai juga rincian Dashboard); $programs = baris penjualan_program. */
    public static function rows($programs): array
    {
        $ids = $programs->pluck('id')->all();
        if (! $ids) {
            return [];
        }
        $costs = Sales::costsFor($ids);
        $parts = Sales::partsFor($ids);
        $titles = Sales::titles($programs->pluck('id_master_program')->unique()->all());
        $invoices = DB::table('invoice')->whereIn('id_penjualan', $ids)->orderBy('id')->get()->groupBy('id_penjualan');
        $peserta = DB::table('invoice_peserta as ip')->join('invoice as i', 'i.id', '=', 'ip.id_invoice')->whereIn('i.id_penjualan', $ids)->where('i.status', 'invoiced')
            ->join('quotation as qt', 'qt.id', '=', 'i.id_quotation')->get(['ip.id_invoice', 'ip.id_quotation_peserta', 'i.id_penjualan', 'qt.id_penjualan_master'])->groupBy('id_penjualan');
        // Peserta Deal tanpa invoice: program gratis (PL-FR-16) dan quotation gratis di program berbayar (PL-FR-17).
        $gratis = DB::table('quotation_peserta as x')->join('quotation as qt', 'qt.id', '=', 'x.id_quotation')->join('penjualan_program as pg', 'pg.id', '=', 'qt.id_penjualan')
            ->whereIn('qt.id_penjualan', $ids)->where('qt.status', 'deal')->where('x.status', 'deal')->where(fn ($w) => $w->where('qt.is_gratis', 1)->orWhere('pg.is_gratis', 1))
            ->get(['x.id as id_quotation_peserta', 'qt.id_penjualan', 'qt.id_penjualan_master'])->groupBy('id_penjualan');
        $refunds = DB::table('sales_order_refund as r')->join('invoice as i', 'i.id', '=', 'r.id_invoice')->leftJoin('quotation_peserta as x', 'x.id', '=', 'r.id_quotation_peserta')
            ->whereIn('i.id_penjualan', $ids)->where('r.status', 'selesai')->orderBy('r.id')->get(['r.nomor', 'r.nominal_refund', 'x.nama', 'i.nomor as invoice', 'i.id_penjualan'])->groupBy('id_penjualan');
        $pengajuan = DB::table('pengajuan_biaya as h')->leftJoin('expense_report as r', 'r.id_pengajuan', '=', 'h.id')->whereIn('h.id_penjualan', $ids)->where('h.status', 'paid')->orderBy('h.id')
            ->get(['h.id', 'h.nomor', 'h.jenis', 'h.tipe_biaya', 'h.deskripsi', 'h.total', 'h.id_penjualan', 'r.id as id_er', 'r.nomor as nomor_er', 'r.status as status_er']);
        $details = DB::table('pengajuan_biaya_detail as d')->leftJoin('expense_report_detail as ed', 'ed.id_pengajuan_detail', '=', 'd.id')
            ->whereIn('d.id_pengajuan', $pengajuan->pluck('id')->all())->orderBy('d.id')->get(['d.id_pengajuan', 'd.id_penjualan_biaya', 'd.item', 'd.total', 'ed.total as real_total'])->groupBy('id_pengajuan');
        $pengajuan = $pengajuan->groupBy('id_penjualan');

        return $programs->map(function ($p) use ($costs, $parts, $titles, $invoices, $peserta, $gratis, $refunds, $pengajuan, $details) {
            $biaya = collect($costs[$p->id] ?? [])->map(fn ($b) => (array) $b)->all();
            $c = Sales::costingOf($p, $biaya, $parts);

            // Item plan memakai aturan Costing: satuan per hari dikali durasi Master Program asalnya, variable dikali target peserta.
            $items = [];
            foreach ($biaya as $b) {
                $mp = $parts[$b['id_penjualan_master'] ?? 0] ?? null;
                $hari = (int) ($mp->durasi_hari ?? $p->durasi_hari) ?: 1;
                $plan = (float) $b['harga'] * (in_array($b['nama_satuan'] ?? '', ['Day', 'Peserta/Day'], true) ? $hari : 1) * ($b['tipe'] === 'fixed' ? 1 : (int) ($mp->target_peserta ?? $p->target_peserta));
                $items[$b['tipe'].'|c'.$b['id']] = ['kategori' => $b['tipe'], 'item' => $b['item'], 'luar' => false, 'plan' => $plan, 'akt' => 0.0];
            }

            $aktual = ['fixed' => 0.0, 'variable' => 0.0];
            $dokumen = [];
            foreach ($pengajuan[$p->id] ?? [] as $h) {
                // Kasbon tanpa Expense Report Selesai hanya mungkin pada program yang Closed sebelum aturan [PLK].
                $dihitung = $h->jenis !== 'kasbon' || $h->status_er === 'selesai';
                $jumlah = 0.0;
                foreach ($dihitung ? ($details[$h->id] ?? []) : [] as $d) {
                    $nilai = (float) ($h->jenis === 'kasbon' ? $d->real_total : $d->total);
                    $key = $h->tipe_biaya.'|'.($d->id_penjualan_biaya ? 'c'.$d->id_penjualan_biaya : 'x'.$d->item);
                    $items[$key] ??= ['kategori' => $h->tipe_biaya, 'item' => $d->item, 'luar' => true, 'plan' => 0.0, 'akt' => 0.0];
                    $items[$key]['akt'] += $nilai;
                    $jumlah += $nilai;
                }
                $aktual[$h->tipe_biaya] += $jumlah;
                $dokumen[] = ['id' => $h->id, 'nomor' => $h->nomor, 'jenis' => $h->jenis, 'kategori' => $h->tipe_biaya, 'deskripsi' => $h->deskripsi, 'diajukan' => (float) $h->total,
                    'id_er' => $h->id_er, 'nomor_er' => $h->nomor_er, 'status_er' => $h->status_er ? ExpenseReports::LABEL[$h->status_er] : null, 'aktual' => $dihitung ? $jumlah : null];
            }

            $semua = $invoices[$p->id] ?? collect();
            $aktif = $semua->where('status', 'invoiced');
            $orang = $peserta[$p->id] ?? collect();
            // Diskon dihitung sekali per quotation (termin TOP memakai quotation yang sama), dari snapshot invoice [PLD].
            $diskon = (float) $aktif->unique('id_quotation')->sum(function ($i) {
                $s = json_decode($i->snapshot, true);

                return (float) ($s['quotation']['diskon'] ?? 0) * (($s['quotation']['skema_harga'] ?? '') === 'allin' ? 1 : count($s['peserta'] ?? []));
            });
            $target = (int) $p->target_peserta;
            $harga = (float) $p->harga_jual_peserta;
            $bebas = $gratis[$p->id] ?? collect();
            $hadir = $orang->unique('id_quotation_peserta')->concat($bebas);
            $jumlahPeserta = $hadir->count();
            $pendapatan = (float) $aktif->sum('penjualan');
            // PL-FR-15: beberapa Master Program dihitung dalam kursi program; Paket event masuk ke setiap program, Per program ke pilihannya.
            $own = array_values(array_filter($parts, fn ($m) => (int) $m->id_penjualan === (int) $p->id));
            $selisihPeserta = ($jumlahPeserta - $target) * $harga;
            if (count($own) > 1) {
                [$target, $jumlahPeserta, $selisihPeserta] = [0, 0, 0.0];
                foreach ($own as $m) {
                    $plan_i = (int) ($m->target_peserta ?? $p->target_peserta);
                    $kursi = $hadir->filter(fn ($x) => ! $x->id_penjualan_master || (int) $x->id_penjualan_master === (int) $m->id)->count();
                    $target += $plan_i;
                    $jumlahPeserta += $kursi;
                    $selisihPeserta += ($kursi - $plan_i) * (float) $m->harga_jual_peserta;
                }
            }
            // Peserta gratis di program berbayar mengurangi pendapatan sebesar harga cakupan quotation-nya.
            $dGratis = 0.0 - (float) $bebas->sum(fn ($x) => (float) ($x->id_penjualan_master ? ($parts[$x->id_penjualan_master]->harga_jual_peserta ?? 0) : $harga));
            $refund = (float) ($refunds[$p->id] ?? collect())->sum('nominal_refund');
            $bersih = $pendapatan - $refund;
            $total = $aktual['fixed'] + $aktual['variable'];
            $plan = ['peserta' => $target, 'pendapatan' => (float) $c['pendapatan'], 'diskon' => 0.0, 'refund' => 0.0, 'bersih' => (float) $c['pendapatan'],
                'fixed' => (float) $c['total_fixed'], 'variable' => (float) $c['total_var'], 'biaya' => (float) $c['total_hpp'], 'profit' => (float) $c['profit'], 'd_peserta' => 0.0, 'd_diskon' => 0.0, 'd_gratis' => 0.0, 'd_lain' => 0.0, 'n_gratis' => 0];
            $akt = ['peserta' => $jumlahPeserta, 'pendapatan' => $pendapatan, 'diskon' => $diskon, 'refund' => $refund, 'bersih' => $bersih, 'fixed' => $aktual['fixed'], 'variable' => $aktual['variable'],
                'biaya' => $total, 'profit' => $bersih - $total, 'd_peserta' => $selisihPeserta, 'd_diskon' => 0.0 - $diskon, 'd_gratis' => $dGratis, 'd_lain' => ($pendapatan - $plan['pendapatan']) - $selisihPeserta + $diskon - $dGratis, 'n_gratis' => $p->is_gratis ? 0 : $bebas->count()];

            return ['id' => $p->id, 'nomor' => Sales::display($p), 'judul' => $titles[$p->id_master_program] ?? '', 'jenis' => $p->jenis, 'is_gratis' => (bool) $p->is_gratis, 'alasan_gratis' => $p->alasan_gratis, 'customer' => $p->id_customer ? ($p->name_customer ?? '—') : 'Public',
                'tgl_mulai' => $p->tgl_mulai, 'tgl_selesai' => $p->tgl_selesai, 'lokasi' => $p->lokasi, 'closed_date' => $p->closed_date, 'closed_nama' => $p->closed_nama ?? null, 'harga' => $harga,
                'plan' => $plan, 'akt' => $akt, 'items' => collect($items)->filter(fn ($i) => $i['plan'] || $i['akt'])->sortBy('kategori')->values()->all(),
                'invoices' => $semua->map(fn ($i) => ['id' => $i->id, 'nomor' => $i->nomor, 'tanggal' => $i->tanggal, 'status' => $i->status, 'peserta' => $orang->where('id_invoice', $i->id)->count(), 'penjualan' => (float) $i->penjualan,
                    'ppn' => (float) $i->ppn, 'biaya_lain' => (float) $i->biaya_lain, 'total' => (float) $i->total_tagihan, 'tanggal_bayar' => $i->tanggal_bayar])->values()->all(),
                'refunds' => ($refunds[$p->id] ?? collect())->map(fn ($r) => ['nomor' => $r->nomor, 'penerima' => $r->nama ?? 'Company', 'invoice' => $r->invoice, 'nominal' => (float) $r->nominal_refund])->values()->all(),
                'dokumen' => $dokumen];
        })->all();
    }

    public static function margin(array $angka): ?float
    {
        return $angka['bersih'] ? $angka['profit'] / $angka['bersih'] : null;
    }
}
