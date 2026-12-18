<?php

namespace App\Http\Controllers;

use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use App\Support\TransportPengajuan;
use App\Support\TransportPengajuanPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pengajuan Transportasi (pengajuan sendiri, Superadmin semua) dan List Transportasi (semua) (RE expense, menu Pengajuan dan List Transportasi Sendigs), USULAN menunggu BA:
 * form dengan periode dan Generate, detail, batalkan, dan cetak. Izin menu transport_pengajuan: lihat, tambah, ubah, hapus (batalkan); transport_list: lihat.
 * Keputusan ada di Approval Transportasi.
 */
class TransportPengajuanController extends Controller
{
    private const MENU = TransportPengajuan::MENU;

    private const LIST_MENU = TransportPengajuan::LIST_MENU;

    private const FIELDS = ['tgl_doc', 'date1', 'date2', 'bank', 'no_rekening', 'nama_rekening', 'ids'];

    private function listing(Request $r, string $menu, bool $own, string $mode)
    {
        Gate::authorize('menu', [$menu, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = TransportPengajuan::listQuery();
            if ($own && ! TransportPengajuan::superadmin()) {
                $q->where('p.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            TransportPengajuan::search($q, $f['q'] ?? null);
            $q->orderByDesc('p.id');
            $manage = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $page = ServerDataTable::page($r, $q, array_fill(0, $own ? 7 : 8, null), 'p.id');
            $page->through(function ($row) use ($manage, $delete) {
                $mine = (TransportPengajuan::own($row) || TransportPengajuan::superadmin()) && TransportPengajuan::editable($row->phase);

                return TransportPengajuan::rowView($row) + ['can_edit' => $manage && $mine, 'can_cancel' => $delete && $mine];
            });

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('Transport/PengajuanIndex', ['mode' => $mode, 'canAdd' => $mode === 'own' && Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function index(Request $r)
    {
        return $this->listing($r, self::MENU, true, 'own');
    }

    public function all(Request $r)
    {
        return $this->listing($r, self::LIST_MENU, false, 'all');
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('Transport/PengajuanForm', ['pengajuan' => null, 'today' => now()->toDateString(), 'max' => TransportPengajuan::MAX_INPUT]);
    }

    /** Catatan transportasi pada periode untuk tombol Generate (JSON). Untuk edit, pemilik dan catatan milik pengajuan itu yang dipakai. */
    public function kandidat(Request $r)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $in = $r->validate(['date1' => 'required|date_format:Y-m-d', 'date2' => 'required|date_format:Y-m-d', 'id' => 'nullable|integer']);
        $owner = (int) Auth::id();
        $except = null;
        if (! empty($in['id'])) {
            $row = DB::table('transport_pengajuan')->where('id', (int) $in['id'])->first() ?? abort(404);
            abort_unless(TransportPengajuan::own($row) || TransportPengajuan::superadmin(), 403);
            $owner = (int) $row->created_by;
            $except = (int) $row->id;
        }

        return response()->json(['data' => TransportPengajuan::candidates($owner, $in['date1'], $in['date2'], $except)]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = TransportPengajuan::create($r->only(self::FIELDS));

        return redirect('/transport-pengajuan')->with('success', 'Pengajuan '.$row->no_doc.' diajukan dan menunggu approval Finance.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $p = TransportPengajuan::find($id);
        abort_unless(TransportPengajuan::own($p) || TransportPengajuan::superadmin(), 403);
        abort_unless(TransportPengajuan::editable($p['phase']), 422, 'Pengajuan ini sudah disetujui atau dibatalkan sehingga tidak bisa diubah.');

        return Inertia::render('Transport/PengajuanForm', ['pengajuan' => $p, 'today' => now()->toDateString(), 'max' => TransportPengajuan::MAX_INPUT]);
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = TransportPengajuan::update($id, $r->only(self::FIELDS));

        return redirect('/transport-pengajuan')->with('success', $row->resubmit ? 'Pengajuan '.$row->no_doc.' direvisi dan diajukan ulang ke approval Finance.' : 'Pengajuan '.$row->no_doc.' diperbarui.');
    }

    /** Akses detail dan cetak: pemegang hak Pengajuan, List Transportasi, atau approver; data sendiri atau hak lihat-semua diperiksa di TransportPengajuan::find(). */
    private function authorizeView(): void
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', [self::LIST_MENU, 'View']) || TransportPengajuan::approver() || \App\Support\RpSources::viewer(), 403);
    }

    public function show(int $id)
    {
        $this->authorizeView();
        $p = TransportPengajuan::find($id);
        $mine = (TransportPengajuan::own($p) || TransportPengajuan::superadmin()) && TransportPengajuan::editable($p['phase']);

        return Inertia::render('Transport/PengajuanShow', ['pengajuan' => $p, 'can' => ['edit' => Gate::allows('menu', [self::MENU, 'Manage']) && $mine,
            'cancel' => Gate::allows('menu', [self::MENU, 'Delete']) && $mine, 'decide' => Gate::allows('menu', [TransportPengajuan::APPROVAL_MENU, 'Approve']) && TransportPengajuan::mayDecide($p)]]);
    }

    public function cancel(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $in = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);
        $row = TransportPengajuan::cancel($id, $in['alasan']);

        return redirect('/transport-pengajuan')->with('success', 'Pengajuan '.$row->no_doc.' dibatalkan dan catatan transportasi dilepas.');
    }

    public function print(int $id)
    {
        $this->authorizeView();
        $p = TransportPengajuan::find($id);
        $pdf = TransportPengajuanPdf::make($p);
        write_log('Pengajuan Transportasi', 'Cetak', 'Cetak pengajuan transportasi '.$p['no_doc'], null, 'transport_pengajuan', $id, $p['no_doc']);

        return QuotationPdf::response($pdf, 'Transportasi-'.$p['no_doc'].'.pdf');
    }
}
