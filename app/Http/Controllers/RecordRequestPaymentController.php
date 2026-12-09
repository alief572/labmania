<?php

namespace App\Http\Controllers;

use App\Support\RequestPayments;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Record Request Payment (RP-FR-12, RP-FR-13): riwayat batch yang sudah diputuskan, per batch dan per pengajuan. Baca saja; nilai adalah snapshot saat diajukan. */
class RecordRequestPaymentController extends Controller
{
    private function batches()
    {
        $count = fn (string $verdict) => fn ($q) => $q->from('rp_pengajuan_detail as x')->whereColumn('x.id_rp_pengajuan', 'b.id')->where('x.keputusan', $verdict)->selectRaw('count(*)');
        $q = DB::table('rp_pengajuan as b')->leftJoin('users as s', 's.id_user', '=', 'b.submitted_by')->leftJoin('users as d', 'd.id_user', '=', 'b.decided_by')->where('b.status', 'selesai')
            ->select(['b.id', 'b.nomor', 'b.jumlah_dokumen', 'b.total_dibayarkan', 'b.submitted_date', 'b.decided_date', 's.nm_lengkap as pengaju', 'd.nm_lengkap as pemutus'])
            ->selectSub($count('disetujui'), 'jumlah_setuju')->selectSub($count('ditolak'), 'jumlah_tolak');

        return $q;
    }

    private function items()
    {
        return DB::table('rp_pengajuan_detail as d')->join('rp_pengajuan as b', 'b.id', '=', 'd.id_rp_pengajuan')->join('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan_biaya')
            ->leftJoin('users as u', 'u.id_user', '=', 'h.request_by')->where('b.status', 'selesai')
            ->select(['d.id', 'b.id as id_batch', 'b.nomor as batch', 'b.decided_date', 'h.nomor', 'h.jenis', 'h.deskripsi', 'h.paid_date', 'd.dpp', 'd.nilai_ppn', 'd.nilai_pph', 'd.dibayarkan',
                'd.keputusan', 'd.alasan_tolak', 'u.nm_lengkap as pemohon']);
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['record_request_payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['tab' => ['nullable', Rule::in(['batch', 'pengajuan'])], 'q' => 'nullable|string|max:100', 'keputusan' => ['nullable', Rule::in(['disetujui', 'ditolak'])],
            'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $tab = $f['tab'] ?? 'batch';
        if ($r->route('datatable')) {
            $q = $tab === 'batch' ? $this->batches() : $this->items();
            ServerDataTable::scope($r, $q);
            $term = $f['q'] ?? null;
            $columns = $tab === 'batch' ? ['b.nomor', 's.nm_lengkap', 'd.nm_lengkap'] : ['h.nomor', 'b.nomor', 'h.deskripsi', 'u.nm_lengkap'];
            $q->when($term, fn ($w, $v) => $w->where(function ($z) use ($columns, $v) {
                foreach ($columns as $column) {
                    $z->orWhere($column, 'like', '%'.$v.'%');
                }
            }))->when($tab === 'pengajuan' ? ($f['keputusan'] ?? null) : null, fn ($w, $v) => $w->where('d.keputusan', $v))
                ->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('b.decided_date', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('b.decided_date', '<=', $v))
                ->orderByDesc('b.decided_date')->orderByDesc('b.id');

            return ServerDataTable::result($r, ServerDataTable::page($r, $q, array_fill(0, $tab === 'batch' ? 11 : 13, null), $tab === 'batch' ? 'b.id' : 'd.id'));
        }

        return Inertia::render('RequestPayment/Record', ['filters' => $f + ['tab' => $tab]]);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', ['record_request_payment', 'View']);
        $batch = RequestPayments::batch($id);

        return Inertia::render('RequestPayment/Putusan', ['batch' => $batch, 'items' => RequestPayments::items($id), 'transfers' => RequestPayments::transferRows($id), 'today' => today()->toDateString(), 'canDecide' => false,
            'back' => ['url' => '/record-request-payment', 'label' => 'Kembali ke Record']]);
    }
}
