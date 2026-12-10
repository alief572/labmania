<?php

namespace App\Http\Controllers;

use App\Support\Payments;
use App\Support\ServerDataTable;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Payment (PAY-FR-01 – PAY-FR-12): antrean transfer yang disetujui, form bayar dengan pratinjau jurnal, dan riwayat payment.
 * Hak menu payment: Lihat untuk daftar, Tambah untuk membayar.
 */
class PaymentController extends Controller
{
    private function history()
    {
        $docs = fn () => fn ($q) => $q->from('rp_payment_dokumen as x')->join('rp_pengajuan_detail as xd', 'xd.id', '=', 'x.id_rp_pengajuan_detail')
            ->join('pengajuan_biaya as xh', 'xh.id', '=', 'xd.id_pengajuan_biaya')->whereColumn('x.id_payment', 'p.id')->selectRaw('count(*)');

        return DB::table('rp_payment as p')->join('rp_transfer as t', 't.id', '=', 'p.id_rp_transfer')->join('rp_pengajuan as b', 'b.id', '=', 't.id_rp_pengajuan')
            ->select(['p.id', 'p.no_payment', 'p.tgl_bayar', 'p.payment_bank', 'p.bank_charge', 'p.ada_perbedaan', 'p.keterangan', 'p.bbk_no', 'b.nomor as batch', 't.urutan', 't.nama', 't.bank'])
            ->selectSub($docs(), 'jumlah_dokumen');
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['tab' => ['nullable', Rule::in(['antrean', 'riwayat'])], 'q' => 'nullable|string|max:100', 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $tab = $f['tab'] ?? 'riwayat';
        if ($r->route('datatable')) {
            $queue = $tab === 'antrean';
            $q = $queue ? Payments::queue()->select(Payments::queueColumns()) : $this->history();
            ServerDataTable::scope($r, $q);
            $columns = $queue ? ['t.nama', 't.bank', 't.no_rek', 'b.nomor'] : ['p.no_payment', 'b.nomor', 't.nama', 'p.keterangan'];
            $dateColumn = $queue ? 'b.decided_date' : 'p.tgl_bayar';
            $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(function ($z) use ($columns, $v) {
                foreach ($columns as $column) {
                    $z->orWhere($column, 'like', '%'.$v.'%');
                }
            }))->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate($dateColumn, '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate($dateColumn, '<=', $v));
            $queue ? $q->orderByDesc('b.decided_date')->orderBy('t.id') : $q->orderByDesc('p.tgl_bayar')->orderByDesc('p.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, $queue ? 10 : 7, null), $queue ? 't.id' : 'p.id');
            if ($queue) {
                $page->through(function ($row) {
                    $net = BigDecimal::of((string) $row->net);
                    $transfer = $row->bearer === 'recipient' ? $net->minus((string) $row->admin) : $net;
                    $row->transfer = (string) $transfer->toScale(2);
                    $row->bank_total = (string) $transfer->plus((string) $row->admin)->toScale(2);

                    return $row;
                });
            }

            return ServerDataTable::result($r, $page);
        }

        // Filter kosong divalidasi menjadi null; jangan diteruskan ke tabel, karena ServerTable mengirimnya sebagai teks "null" dan ditolak validasi.
        return Inertia::render('Payment/Index', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== '') + ['tab' => $tab],
            'canPay' => Gate::allows('menu', ['payment', 'Add']), 'canRecord' => Gate::allows('menu', ['record_payment', 'View'])]);
    }

    public function bayar(int $id)
    {
        Gate::authorize('menu', ['payment', 'Add']);
        $data = Payments::transfer($id);
        if ($data['transfer']->status !== 'disetujui' || $data['docs'] === []) {
            return redirect('/payment')->withErrors(['status' => 'Transfer ini tidak berstatus Disetujui atau sudah dibayar.']);
        }
        foreach ($data['docs'] as $doc) {
            $doc->coa_options = Payments::coaOptions($doc->jenis);
        }

        $readiness = array_map(fn ($i) => ['kode' => $i['kode'], 'pesan' => $i['pesan'], 'link' => $i['link'], 'boleh' => $i['menu'] !== null && Gate::allows('menu', [$i['menu'], 'View'])], Payments::readiness($data['docs']));

        return Inertia::render('Payment/Bayar', ['transfer' => $data['transfer'], 'docs' => $data['docs'], 'plan' => $data['plan'], 'banks' => Payments::banks(), 'today' => today()->toDateString(),
            'bearers' => Payments::BEARERS, 'maxFiles' => Payments::MAX_FILES, 'readiness' => $readiness]);
    }

    private function input(Request $r): array
    {
        return $r->validate(['bank' => 'nullable', 'tgl_bayar' => 'nullable|string|max:10', 'payment_bank' => 'nullable', 'bank_charge' => 'nullable', 'actual_bearer' => 'nullable|string|max:20',
            'keterangan' => 'nullable|string|max:2000', 'coa' => 'nullable|array', 'coa.*' => 'nullable|string|max:20']);
    }

    public function preview(Request $r, int $id)
    {
        Gate::authorize('menu', ['payment', 'Add']);

        return response()->json(Payments::preview($id, $this->input($r)));
    }

    public function store(Request $r, int $id)
    {
        Gate::authorize('menu', ['payment', 'Add']);
        $r->validate(['bukti' => 'required|array|min:1|max:'.Payments::MAX_FILES, 'bukti.*' => 'file']);
        $payment = Payments::pay($id, $this->input($r), array_values((array) $r->file('bukti', [])));

        return redirect('/payment?tab=riwayat')->with('success', 'Payment '.$payment->no_payment.' tersimpan (BBK '.$payment->bbk_no.'). Dokumen ditandai Paid.');
    }
}
