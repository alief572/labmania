<?php

namespace App\Http\Controllers;

use App\Support\Payments;
use App\Support\PaymentVoucherPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Record Payment (PAY-FR-13 – PAY-FR-16): riwayat payment dengan perbandingan rencana vs aktual, detail beserta jurnal dan bukti, voucher BBK, dan export Excel.
 * Baca saja; satu hak menu record_payment (Lihat).
 */
class RecordPaymentController extends Controller
{
    private const MENU = 'record_payment';

    private function filtered(Request $r, array $f)
    {
        $q = Payments::recordQuery();
        $tab = $f['tab'] ?? 'semua';
        $columns = ['p.no_payment', 'b.nomor', 't.nama', 't.bank', 't.no_rek', 'p.keterangan', 'p.bbk_no'];
        $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(function ($z) use ($columns, $v) {
            foreach ($columns as $column) {
                $z->orWhere($column, 'like', '%'.$v.'%');
            }
        }))->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('p.tgl_bayar', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('p.tgl_bayar', '<=', $v))
            ->when($tab === 'beda', fn ($w) => $w->where('p.ada_perbedaan', 1))->when($tab === 'sesuai', fn ($w) => $w->where('p.ada_perbedaan', 0))
            ->orderByDesc('p.tgl_bayar')->orderByDesc('p.id');

        return $q;
    }

    private function rules(): array
    {
        return ['tab' => ['nullable', Rule::in(['semua', 'beda', 'sesuai'])], 'q' => 'nullable|string|max:100', 'dari' => 'nullable|date', 'sampai' => 'nullable|date'];
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate($this->rules());
        if ($r->route('datatable')) {
            $q = $this->filtered($r, $f);
            ServerDataTable::scope($r, $q);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'p.id');
            $page->through(function ($row) {
                $plan = Payments::planOf($row);
                $row->plan_transfer = $plan['transfer'];
                $row->plan_bank = $plan['bank'];
                $row->bank_total = (string) BigDecimal::of((string) $row->payment_bank)->plus((string) $row->bank_charge)->toScale(2);
                $row->perbedaan = array_values(array_map(fn ($d) => $d['label'], array_filter(Payments::differences($row, $plan), fn ($d) => $d['beda'])));

                return $row;
            });

            return ServerDataTable::result($r, $page);
        }

        // Filter kosong divalidasi menjadi null; jangan diteruskan ke tabel, karena ServerTable mengirimnya sebagai teks "null" dan ditolak validasi.
        return Inertia::render('Payment/Record', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== '') + ['tab' => $f['tab'] ?? 'semua']]);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $data = Payments::find($id);

        return Inertia::render('Payment/Detail', ['payment' => $data['payment'], 'docs' => $data['docs'], 'jurnal' => $data['jurnal'], 'files' => $data['files'], 'plan' => $data['plan'],
            'differences' => $data['differences']]);
    }

    public function voucher(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $data = Payments::find($id);
        $pdf = PaymentVoucherPdf::make($data);
        write_log('Record Payment', 'Cetak', 'Cetak voucher '.$data['payment']->bbk_no.' ('.$data['payment']->no_payment.')', [], 'rp_payment', $id, $data['payment']->no_payment);

        return QuotationPdf::response($pdf, 'BBK-'.str_replace('/', '-', $data['payment']->bbk_no).'.pdf');
    }

    public function export(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $r->validate($this->rules());
        $rows = (function () use ($r, $f) {
            yield ['#', 'No. Payment', 'No. BBK', 'Tgl Bayar', 'Batch', 'Transfer', 'Penerima', 'Bank Tujuan', 'No. Rekening', 'Dokumen', 'Rencana Admin', 'Rencana Transfer', 'Rencana Keluar Bank',
                'Penanggung Rencana', 'Penanggung Aktual', 'Biaya Bank Aktual', 'Transfer Aktual', 'Keluar Bank Aktual', 'Selisih', 'Perbedaan', 'Keterangan'];
            $n = 0;
            foreach ($this->filtered($r, $f)->cursor() as $row) {
                $plan = Payments::planOf($row);
                $diff = implode('; ', array_map(fn ($d) => $d['label'], array_filter(Payments::differences($row, $plan), fn ($d) => $d['beda'])));
                yield [++$n, $row->no_payment, $row->bbk_no, $row->tgl_bayar, $row->batch, 'Transfer '.$row->urutan, $row->nama, $row->bank_tujuan, $row->no_rek, $row->jumlah_dokumen, $row->admin,
                    $plan['transfer'], $plan['bank'], $row->bearer, $row->actual_bearer, $row->bank_charge, $row->payment_bank, (string) BigDecimal::of((string) $row->payment_bank)->plus((string) $row->bank_charge)->toScale(2),
                    $row->selisih, $diff, $row->keterangan];
            }
        })();
        write_log('Record Payment', 'Export', 'Export Record Payment', ['filters' => $f], 'rp_payment', 0, '');

        return Xlsx::response('Record_Payment_'.now()->format('Y-m-d'), $rows);
    }
}
