<?php

namespace App\Http\Controllers;

use App\Support\RequestPayments;
use App\Support\Sales;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Request Payment (RP-FR-01 – RP-FR-06, RP-FR-11): daftar Pengajuan Biaya siap bayar, ajukan batch PGJ, riwayat penolakan. */
class RequestPaymentController extends Controller
{
    private function base()
    {
        return RequestPayments::available()->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')->leftJoin('users as u', 'u.id_user', '=', 'h.request_by')
            ->select(['h.id', 'h.nomor', 'h.jenis', 'h.tanggal', 'h.deskripsi', 'h.total', 'h.approved_date', 'h.bank', 'h.no_rekening', 'h.nama_rekening',
                'p.nomor as program_nomor', 'p.revisi as program_revisi', 'u.nm_lengkap as pemohon'])
            ->selectSub(fn ($q) => $q->from('rp_reject_log as l')->whereColumn('l.id_pengajuan_biaya', 'h.id')->orderByDesc('l.id')->limit(1)->select('l.alasan'), 'alasan_tolak_terakhir');
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'jenis' => ['nullable', Rule::in(array_keys(RequestPayments::JENIS))], 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        if ($r->route('datatable')) {
            $q = $this->base();
            ServerDataTable::scope($r, $q);
            RequestPayments::filter($q, $f);
            $summary = RequestPayments::summary($q);
            $q->orderByDesc('h.tanggal')->orderByDesc('h.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 16, null), 'h.id');
            $page->through(function ($row) {
                $row->program = Sales::display(['nomor' => $row->program_nomor, 'revisi' => $row->program_revisi]);

                return $row;
            });

            return ServerDataTable::result($r, $page, ['summary' => $summary]);
        }

        return Inertia::render('RequestPayment/Index', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== ''), 'jenis' => RequestPayments::JENIS, 'canAdd' => Gate::allows('menu', ['request_payment', 'Add']),
            'refills' => RequestPayments::refills(), 'banks' => RequestPayments::banks()]);
    }

    /** Ajukan refill Petty Cash terpilih sebagai satu batch PGJ dengan satu transfer; rekening tujuan diisi Finance di sini (master Petty Cash tidak menyimpan rekening). */
    public function storeRefill(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'Add']);
        $d = $r->validate(['ids' => 'required|array|min:1|max:'.RequestPayments::MAX_DOCS, 'ids.*' => 'integer', 'bank' => 'required|string|max:100', 'no_rek' => 'required|string|max:80', 'nama' => 'required|string|max:160',
            'admin' => 'nullable', 'bearer' => 'required|string|max:20', 'keterangan' => 'nullable|string|max:500'], ['ids.required' => 'Pilih minimal 1 refill.', 'ids.min' => 'Pilih minimal 1 refill.']);
        $batch = RequestPayments::submitRefill($d['ids'], ['bank' => $d['bank'], 'no_rek' => $d['no_rek'], 'nama' => $d['nama']], $d['admin'] ?? '', $d['bearer'], $d['keterangan'] ?? null);

        return redirect('/request-payment')->with('success', 'Request Payment '.$batch->nomor.' diajukan ('.$batch->jumlah_dokumen.' refill petty cash) dan menunggu keputusan approver.');
    }

    /** Halaman Atur Pembayaran (RP-FR-16): pengajuan yang dicentang beserta pajaknya dibawa lewat alamat, jadi tahan muat ulang. */
    public function atur(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'Add']);
        $list = ['nullable', 'string', 'max:2500', 'regex:/^\d+(,\d+)*$/'];
        $f = $r->validate(['ids' => ['required', 'string', 'max:2500', 'regex:/^\d+(,\d+)*$/'], 'ppn' => $list, 'pph21' => $list, 'pph23' => $list]);
        $ids = array_values(array_unique(array_map('intval', explode(',', $f['ids']))));
        abort_if(count($ids) > RequestPayments::MAX_DOCS, 422, 'Maksimal '.RequestPayments::MAX_DOCS.' pengajuan per batch.');
        $docs = RequestPayments::atur($ids);
        if ($docs === null) {
            return redirect('/request-payment')->withErrors(['items' => 'Sebagian pengajuan sudah tidak tersedia (sudah diajukan atau bukan Waiting Payment). Muat ulang daftar.']);
        }
        $flag = fn (string $key) => array_map('intval', array_filter(explode(',', (string) ($f[$key] ?? '')), 'strlen'));
        [$ppn, $pph21, $pph23] = [$flag('ppn'), $flag('pph21'), $flag('pph23')];
        foreach ($docs as $doc) {
            $doc->ppn = in_array((int) $doc->id, $ppn, true);
            $doc->pph21 = in_array((int) $doc->id, $pph21, true);
            $doc->pph23 = ! $doc->pph21 && in_array((int) $doc->id, $pph23, true);
        }

        return Inertia::render('RequestPayment/Atur', ['documents' => $docs, 'banks' => RequestPayments::banks(), 'jenis' => RequestPayments::JENIS]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'Add']);
        $data = $r->validate([
            'items' => 'required|array|min:1|max:'.RequestPayments::MAX_DOCS, 'items.*.id' => 'required|integer', 'items.*.ppn' => 'nullable|boolean',
            'items.*.pph21' => 'nullable|boolean', 'items.*.pph23' => 'nullable|boolean', 'items.*.keterangan_finance' => 'nullable|string|max:500',
            'items.*.lampiran' => 'nullable|array|max:'.RequestPayments::MAX_FILES, 'items.*.lampiran.*' => 'file',
            'transfers' => 'nullable|array|max:'.RequestPayments::MAX_DOCS,
        ], ['items.required' => 'Pilih minimal 1 pengajuan.', 'items.min' => 'Pilih minimal 1 pengajuan.']);
        $files = [];
        foreach (array_keys($data['items']) as $position => $key) {
            $list = $r->file('items.'.$key.'.lampiran');
            if ($list) {
                $files[$position] = array_values((array) $list);
            }
        }
        $batch = RequestPayments::submit($data['items'], $files, $data['transfers'] ?? null);

        return redirect('/request-payment')->with('success', 'Request Payment '.$batch->nomor.' diajukan ('.$batch->jumlah_dokumen.' pengajuan) dan menunggu keputusan approver.');
    }

    /** Riwayat penolakan satu pengajuan biaya (JSON untuk dialog). */
    public function history(int $id)
    {
        Gate::authorize('menu', ['request_payment', 'View']);
        abort_unless(DB::table('pengajuan_biaya')->where('id', $id)->exists(), 404);

        return response()->json(['data' => RequestPayments::history($id)]);
    }
}
