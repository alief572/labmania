<?php

namespace App\Http\Controllers;

use App\Support\RequestPayments;
use App\Support\RpSources;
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
    /** Dokumen semua sumber yang siap diajukan (RpSources::available), alias u. */
    private function base()
    {
        return RequestPayments::available();
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'jenis' => ['nullable', Rule::in(array_keys(RpSources::KATEGORI))], 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        if ($r->route('datatable')) {
            $q = $this->base();
            ServerDataTable::scope($r, $q);
            RequestPayments::filter($q, $f);
            $summary = RequestPayments::summary($q);
            $q->orderByDesc('u.tanggal')->orderByDesc('u.sumber')->orderByDesc('u.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 16, null), 'u.id');
            $page->through(function ($row) {
                $ref = RpSources::ref($row->sumber, (int) $row->id);
                $last = RequestPayments::history($ref)[0] ?? null;

                return (object) ['id' => $ref, 'sumber' => $row->sumber, 'source_id' => (int) $row->id, 'nomor' => $row->nomor, 'jenis' => $row->jenis, 'kategori' => RpSources::kategori($row->jenis), 'tanggal' => $row->tanggal,
                    'deskripsi' => $row->deskripsi, 'total' => $row->total, 'approved_date' => $row->tgl_disetujui, 'tgl_dibutuhkan' => $row->tgl_dibutuhkan, 'bank' => $row->bank, 'no_rekening' => $row->no_rekening, 'nama_rekening' => $row->nama_rekening,
                    'program' => $row->program_nomor === null ? ($row->sumber === RpSources::REFILL ? RequestPayments::REFILL_LABEL : '') : Sales::display(['nomor' => $row->program_nomor, 'revisi' => $row->program_revisi]),
                    'pemohon' => $row->pemohon, 'taxable' => RpSources::taxable($row->sumber), 'ppn_allowed' => RpSources::taxable($row->sumber) && ! RpSources::ppnIncluded($row->sumber), 'pph_base' => RpSources::pphBase($row->sumber, (int) $row->id, (string) $row->total), 'print_url' => RpSources::printUrl($row->sumber, (int) $row->id), 'alasan_tolak_terakhir' => $last->alasan ?? null];
            });

            return ServerDataTable::result($r, $page, ['summary' => $summary]);
        }

        return Inertia::render('RequestPayment/Index', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== ''), 'jenis' => RpSources::KATEGORI, 'canAdd' => Gate::allows('menu', ['request_payment', 'Add'])]);
    }

    /** Export Excel daftar dokumen siap diajukan (filter sama dengan daftar): Kategori, No Dokumen, Pemohon, tanggal, keperluan, DPP (RP-SRC-10). */
    public function export(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'View']);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'jenis' => ['nullable', Rule::in(array_keys(RpSources::KATEGORI))], 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $q = $this->base();
        RequestPayments::filter($q, $f);
        $q->orderByDesc('u.tanggal')->orderByDesc('u.sumber')->orderByDesc('u.id');
        $rows = (function () use ($q) {
            yield ['#', 'Kategori', 'No. Dokumen', 'Pemohon', 'Tanggal', 'Disetujui', 'Tanggal Dibutuhkan', 'Keperluan', 'DPP (Rp)', 'Bank', 'No. Rekening', 'Nama Rekening'];
            $n = 0;
            foreach ($q->cursor() as $row) {
                yield [++$n, RpSources::kategori($row->jenis), $row->nomor, $row->pemohon, $row->tanggal, $row->tgl_disetujui, $row->tgl_dibutuhkan, $row->deskripsi, (float) $row->total, $row->bank, $row->no_rekening, $row->nama_rekening];
            }
        })();
        write_log('Request Payment', 'Export', 'Export daftar Request Payment', ['filters' => $f], 'rp_pengajuan', 0, '');

        return \App\Support\Xlsx::response('Request_Payment_'.now()->format('Y-m-d'), $rows);
    }

    /** Halaman Atur Pembayaran (RP-FR-16): pengajuan yang dicentang beserta pajaknya dibawa lewat alamat, jadi tahan muat ulang. */
    public function atur(Request $r)
    {
        Gate::authorize('menu', ['request_payment', 'Add']);
        $list = ['nullable', 'string', 'max:4000', 'regex:/^\d+(,\d+)*$/'];
        $f = $r->validate(['ids' => ['required', 'string', 'max:4000', 'regex:/^\d+(,\d+)*$/'], 'ppn' => $list, 'pph21' => $list, 'pph23' => $list]);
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

        return Inertia::render('RequestPayment/Atur', ['documents' => $docs, 'banks' => RequestPayments::banks(), 'jenis' => RpSources::KATEGORI]);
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
        [$sumber, $sid] = RpSources::decode($id);
        abort_unless(RpSources::row($sumber, $sid), 404);

        return response()->json(['data' => RequestPayments::history($id)]);
    }
}
