<?php

namespace App\Http\Controllers;

use App\Support\RequestPayments;
use App\Support\ServerDataTable;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Record Request Payment (RP-FR-12, RP-FR-13, RP-FR-20): riwayat batch yang sudah diputuskan, per batch, per pengajuan, dan per transfer. Baca saja;
 * nilai pajak dan dibayarkan adalah snapshot saat diajukan, angka transfer dihitung dari pengajuan yang disetujui.
 */
class RecordRequestPaymentController extends Controller
{
    private function batches()
    {
        $count = fn (string $verdict) => fn ($q) => $q->from('rp_pengajuan_detail as x')->whereColumn('x.id_rp_pengajuan', 'b.id')->where('x.keputusan', $verdict)->selectRaw('count(*)');
        $transfers = fn (string $status) => fn ($q) => $q->from('rp_transfer as y')->whereColumn('y.id_rp_pengajuan', 'b.id')->when($status !== '', fn ($w) => $w->where('y.status', $status))->selectRaw('count(*)');

        return DB::table('rp_pengajuan as b')->leftJoin('users as s', 's.id_user', '=', 'b.submitted_by')->leftJoin('users as d', 'd.id_user', '=', 'b.decided_by')->where('b.status', 'selesai')
            ->select(['b.id', 'b.nomor', 'b.jumlah_dokumen', 'b.total_dibayarkan', 'b.submitted_date', 'b.decided_date', 's.nm_lengkap as pengaju', 'd.nm_lengkap as pemutus'])
            ->selectSub($count('disetujui'), 'jumlah_setuju')->selectSub($count('ditolak'), 'jumlah_tolak')
            ->selectSub($transfers(''), 'jumlah_transfer')->selectSub($transfers('disetujui'), 'transfer_setuju');
    }

    private function items()
    {
        return DB::table('rp_pengajuan_detail as d')->join('rp_pengajuan as b', 'b.id', '=', 'd.id_rp_pengajuan')->leftJoin('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan_biaya')
            ->leftJoin('petty_cash_refill as rf', 'rf.id', '=', 'd.id_refill')->leftJoin('ms_petty_cash as pm', 'pm.id', '=', 'rf.id_petty_cash')
            ->leftJoin('users as u', DB::raw('u.id_user'), '=', DB::raw('coalesce(h.request_by, rf.request_by)'))->where('b.status', 'selesai')
            ->select(['d.id', 'b.id as id_batch', 'b.nomor as batch', 'b.decided_date', DB::raw('coalesce(h.nomor, rf.nomor) as nomor'), DB::raw("coalesce(h.jenis, 'refill_petty_cash') as jenis"),
                DB::raw('coalesce(h.deskripsi, pm.nama) as deskripsi'), DB::raw('coalesce(h.paid_date, rf.paid_date) as paid_date'), 'd.dpp', 'd.nilai_ppn', 'd.nilai_pph', 'd.dibayarkan',
                'd.keputusan', 'd.alasan_tolak', 'u.nm_lengkap as pemohon']);
    }

    private function transfers()
    {
        $details = fn (?string $verdict) => fn ($q) => $q->from('rp_pengajuan_detail as x')->whereColumn('x.id_rp_transfer', 't.id')->when($verdict, fn ($w) => $w->where('x.keputusan', $verdict))
            ->selectRaw($verdict ? 'coalesce(sum(x.dibayarkan), 0)' : 'count(*)');

        return DB::table('rp_transfer as t')->join('rp_pengajuan as b', 'b.id', '=', 't.id_rp_pengajuan')->where('b.status', 'selesai')
            ->select(['t.id', 'b.id as id_batch', 'b.nomor as batch', 'b.decided_date', 't.urutan', 't.nama', 't.bank', 't.no_rek', 't.admin', 't.bearer', 't.status'])
            ->selectSub($details(null), 'jumlah_dokumen')->selectSub($details('disetujui'), 'net_disetujui');
    }

    /** Angka transfer dari pengajuan yang disetujui (RP-FR-19): ke penerima = net - admin bila ditanggung Penerima; keluar bank = ke penerima + admin. Transfer dibatalkan = 0. */
    private function figures(object $row): void
    {
        $net = BigDecimal::of((string) $row->net_disetujui);
        $admin = BigDecimal::of((string) $row->admin);
        $approved = $row->status === 'disetujui';
        $transfer = $approved ? ($row->bearer === 'recipient' ? $net->minus($admin) : $net) : BigDecimal::zero();
        $row->net_disetujui = (string) ($approved ? $net : BigDecimal::zero())->toScale(2);
        $row->transfer = (string) $transfer->toScale(2);
        $row->bank_total = (string) ($approved ? $transfer->plus($admin) : BigDecimal::zero())->toScale(2);
    }

    /**
     * Total keluar bank per batch = Σ transfer disetujui: total dibayarkan pengajuan yang disetujui di transfer itu, ditambah admin bila ditanggung Perusahaan
     * (bila ditanggung Penerima, admin sudah ada di dalam total dibayarkan).
     *
     * @param  list<int>  $batchIds
     * @return array<int,string>
     */
    private function bankTotals(array $batchIds): array
    {
        $net = "(select id_rp_transfer, sum(dibayarkan) as net from rp_pengajuan_detail where keputusan = 'disetujui' group by id_rp_transfer)";
        $out = [];
        foreach (DB::table('rp_transfer as t')->leftJoin(DB::raw($net.' as n'), 'n.id_rp_transfer', '=', 't.id')->whereIn('t.id_rp_pengajuan', $batchIds)->where('t.status', 'disetujui')
            ->get(['t.id_rp_pengajuan', 't.admin', 't.bearer', DB::raw('coalesce(n.net, 0) as net')]) as $row) {
            $total = BigDecimal::of((string) $row->net);
            $out[$row->id_rp_pengajuan] = (string) BigDecimal::of($out[$row->id_rp_pengajuan] ?? '0')->plus($row->bearer === 'company' ? $total->plus((string) $row->admin) : $total)->toScale(2);
        }

        return $out;
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['record_request_payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['tab' => ['nullable', Rule::in(['batch', 'pengajuan', 'transfer'])], 'q' => 'nullable|string|max:100', 'keputusan' => ['nullable', Rule::in(['disetujui', 'ditolak'])],
            'status' => ['nullable', Rule::in(['disetujui', 'dibatalkan'])], 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $tab = $f['tab'] ?? 'batch';
        if ($r->route('datatable')) {
            $q = match ($tab) {
                'batch' => $this->batches(),
                'pengajuan' => $this->items(),
                default => $this->transfers(),
            };
            ServerDataTable::scope($r, $q);
            $columns = match ($tab) {
                'batch' => ['b.nomor', 's.nm_lengkap', 'd.nm_lengkap'],
                'pengajuan' => ['h.nomor', 'rf.nomor', 'b.nomor', 'h.deskripsi', 'pm.nama', 'u.nm_lengkap'],
                default => ['t.nama', 't.bank', 't.no_rek', 'b.nomor'],
            };
            $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(function ($z) use ($columns, $v) {
                foreach ($columns as $column) {
                    $z->orWhere($column, 'like', '%'.$v.'%');
                }
            }))->when($tab === 'pengajuan' ? ($f['keputusan'] ?? null) : null, fn ($w, $v) => $w->where('d.keputusan', $v))
                ->when($tab === 'transfer' ? ($f['status'] ?? null) : null, fn ($w, $v) => $w->where('t.status', $v))
                ->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('b.decided_date', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('b.decided_date', '<=', $v))
                ->orderByDesc('b.decided_date')->orderByDesc('b.id');
            if ($tab === 'transfer') {
                $q->orderBy('t.urutan');
            }
            $page = ServerDataTable::page($r, $q, array_fill(0, match ($tab) {
                'batch' => 13,
                'pengajuan' => 13,
                default => 15,
            }, null), $tab === 'batch' ? 'b.id' : ($tab === 'pengajuan' ? 'd.id' : 't.id'));
            if ($tab === 'batch') {
                $totals = $this->bankTotals(array_map(fn ($row) => (int) $row->id, $page->items()));
                $page->through(function ($row) use ($totals) {
                    $row->total_keluar_bank = $totals[$row->id] ?? '0.00';

                    return $row;
                });
            }
            if ($tab === 'transfer') {
                $page->through(function ($row) {
                    $this->figures($row);

                    return $row;
                });
            }

            return ServerDataTable::result($r, $page);
        }

        // Filter kosong divalidasi menjadi null; jangan diteruskan ke tabel, karena ServerTable mengirimnya sebagai teks "null" dan ditolak validasi.
        return Inertia::render('RequestPayment/Record', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== '') + ['tab' => $tab]]);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', ['record_request_payment', 'View']);
        $batch = RequestPayments::batch($id);

        return Inertia::render('RequestPayment/Putusan', ['batch' => $batch, 'items' => RequestPayments::items($id), 'transfers' => RequestPayments::transferRows($id), 'canDecide' => false,
            'back' => ['url' => '/record-request-payment', 'label' => 'Kembali ke Record']]);
    }
}
