<?php

namespace App\Http\Controllers;

use App\Support\RequestPayments;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Approval Request Payment (RP-FR-07 – RP-FR-10): antrean batch menunggu, detail batch, dan simpan keputusan per pengajuan. */
class ApprovalRequestPaymentController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('menu', ['approval_request_payment', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = DB::table('rp_pengajuan as b')->leftJoin('users as s', 's.id_user', '=', 'b.submitted_by')->where('b.status', 'menunggu')
                ->select(['b.id', 'b.nomor', 'b.jumlah_dokumen', 'b.total_dibayarkan', 'b.submitted_date', 's.nm_lengkap as pengaju']);
            ServerDataTable::scope($r, $q);
            $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('b.nomor', 'like', '%'.$v.'%')->orWhere('s.nm_lengkap', 'like', '%'.$v.'%')))
                ->orderBy('b.id');

            return ServerDataTable::result($r, ServerDataTable::page($r, $q, array_fill(0, 7, null), 'b.id'));
        }

        return Inertia::render('RequestPayment/Antrean', ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== ''), 'canApprove' => Gate::allows('menu', ['approval_request_payment', 'Approve'])]);
    }

    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', ['approval_request_payment', 'View']) || Gate::allows('menu', ['request_payment', 'View']), 403);
        $batch = RequestPayments::batch($id);
        $items = RequestPayments::items($id);

        return Inertia::render('RequestPayment/Putusan', ['batch' => $batch, 'items' => $items, 'transfers' => RequestPayments::transferRows($id), 'today' => today()->toDateString(),
            'canDecide' => $batch->status === 'menunggu' && Gate::allows('menu', ['approval_request_payment', 'Approve']) && RequestPayments::mayDecide($batch, array_column($items, 'request_by'))]);
    }

    public function decide(Request $r, int $id)
    {
        Gate::authorize('menu', ['approval_request_payment', 'Approve']);
        $data = $r->validate([
            'keputusan' => 'required|array|min:1', 'keputusan.*.keputusan' => ['required', Rule::in(['setuju', 'tolak'])], 'keputusan.*.alasan' => 'nullable|string|max:1000',
            'tanggal_bayar' => 'nullable|date_format:Y-m-d', 'keterangan_bayar' => 'nullable|string|max:150', 'transfer_accounts' => 'nullable|array', 'transfer_accounts.*' => 'array',
        ], ['keputusan.required' => 'Keputusan harus mencakup seluruh pengajuan dalam batch.', 'keputusan.*.keputusan.required' => 'Setiap pengajuan harus diputuskan Setuju atau Tolak.']);
        $result = RequestPayments::decide($id, $data);

        return redirect('/approval/request-payment')->with('success', 'Keputusan '.$result['batch']->nomor.' tersimpan: '.$result['setuju'].' disetujui (Paid), '.$result['tolak'].' ditolak; '.$result['transfer_setuju'].' transfer disetujui, '.$result['transfer_batal'].' dibatalkan.');
    }
}
