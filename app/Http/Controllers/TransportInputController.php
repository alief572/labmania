<?php

namespace App\Http\Controllers;

use App\Support\PettyCash;
use App\Support\ServerDataTable;
use App\Support\TransportInput;
use App\Support\TransportPengajuan;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Input Transportasi (RE expense, menu Input Transportasi Sendigs), USULAN menunggu BA: catatan perjalanan harian milik sendiri (Superadmin semua), tambah, ubah, hapus, dan detail.
 * Izin menu transport_input: lihat, tambah, ubah, hapus. Catatan yang sudah diajukan terkunci (dijaga TransportInput).
 */
class TransportInputController extends Controller
{
    private const MENU = 'transport_input';

    private const FIELDS = ['tgl_doc', 'coa', 'nopol', 'km_awal', 'km_akhir', 'rute', 'keperluan', 'bensin', 'tol', 'parkir', 'lainnya', 'keterangan'];

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = TransportInput::listQuery();
            if (! TransportInput::superadmin()) {
                $q->where('i.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            TransportInput::search($q, $f['q'] ?? null);
            $q->orderByDesc('i.id');
            $manage = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'i.id');
            $page->through(function ($row) use ($manage, $delete) {
                $mine = (TransportInput::own($row) || TransportInput::superadmin()) && TransportInput::editable($row);

                return TransportInput::rowView($row) + ['can_edit' => $manage && $mine, 'can_delete' => $delete && $mine];
            });

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('Transport/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('Transport/Form', ['transport' => null, 'today' => now()->toDateString()]);
    }

    /** Pilihan COA Master COA jenis Transport (JSON untuk CoaPicker). */
    public function coa(Request $r)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $q = trim((string) ($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => TransportInput::coaOptions($q)]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => PettyCash::COA_DOWN, 'data' => []]);
        }
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = TransportInput::create($r->only(self::FIELDS), $r->file('bukti'));

        return redirect('/transport')->with('success', 'Transportasi '.$row->no_doc.' disimpan.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $t = TransportInput::find($id);
        abort_unless(TransportInput::own($t) || TransportInput::superadmin(), 403);
        abort_unless($t['id_pengajuan'] === null, 422, 'Catatan ini sudah diajukan di Pengajuan Transportasi sehingga tidak bisa diubah.');

        return Inertia::render('Transport/Form', ['transport' => $t, 'today' => now()->toDateString()]);
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = TransportInput::update($id, $r->only(self::FIELDS), $r->file('bukti'));

        return redirect('/transport')->with('success', 'Transportasi '.$row->no_doc.' diperbarui.');
    }

    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', ['transport_list', 'View']) || TransportPengajuan::approver(), 403);
        $t = TransportInput::find($id);

        return Inertia::render('Transport/Show', ['transport' => $t]);
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $row = TransportInput::delete($id);

        return redirect('/transport')->with('success', 'Transportasi '.$row->no_doc.' dihapus.');
    }
}
