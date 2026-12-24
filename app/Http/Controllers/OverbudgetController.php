<?php

namespace App\Http\Controllers;

use App\Support\Expenses;
use App\Support\Overbudget;
use App\Support\Sales;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class OverbudgetController extends Controller
{
    /** Daftar Request Over Budget satu program per kategori (halaman program). */
    public function program(Request $r, int $id)
    {
        Expenses::access($id);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'kategori' => 'required|in:fixed,variable']);
        $query = DB::table('pengajuan_ob as h')->join('users as u', 'u.id_user', '=', 'h.request_by')->where('h.id_penjualan', $id)->where('h.tipe_biaya', $f['kategori']);
        ServerDataTable::scope($r, $query);
        if (($f['q'] ?? '') !== '') {
            $like = '%'.$f['q'].'%';
            $query->where(fn ($w) => $w->where('h.nomor', 'like', $like)->orWhere('u.nm_lengkap', 'like', $like));
        }
        $query->select('h.id', 'h.nomor', 'h.request_by', 'h.total', 'h.status', 'h.tanggal', 'u.nm_lengkap as pengaju')->orderByDesc('h.id');
        $canAdd = Gate::allows('menu', ['pengajuan_biaya', 'Add']);
        $rows = ServerDataTable::page($r, $query, [null, 'h.nomor', 'h.total', 'u.nm_lengkap', 'h.status', 'h.tanggal', null], 'h.id');
        $rows->through(function ($x) use ($canAdd) {
            $x->canCancel = $canAdd && $x->status === 'menunggu' && (int) $x->request_by === (int) Auth::id();
            unset($x->request_by);

            return $x;
        });

        return ServerDataTable::result($r, $rows);
    }

    public function store(Request $r, int $id)
    {
        Expenses::access($id, 'Add');
        $data = $r->validate(['tipe_biaya' => 'required|in:fixed,variable', 'items' => 'required|array|min:1|max:100', 'items.*.key' => 'nullable|string|max:30', 'items.*.item' => 'nullable|string|max:150',
            'items.*.qty' => ['required', 'regex:/^[0-9]{1,8}(\.[0-9]{1,2})?$/'], 'items.*.harga' => ['required', 'regex:/^[0-9]{1,13}(\.[0-9]{1,2})?$/'], 'items.*.alasan' => 'required|string|max:300'],
            ['items.*.alasan.required' => 'Alasan wajib diisi pada setiap item.']);
        $newId = Overbudget::save($id, $data);
        $nomor = DB::table('pengajuan_ob')->where('id', $newId)->value('nomor');

        return redirect('/pengajuan-biaya/program/'.$id.'?kategori='.$data['tipe_biaya'])->with('success', 'Request '.$nomor.' tersimpan, menunggu approval.');
    }

    /** Detail untuk modal (halaman program dan Approval). */
    public function show(int $id)
    {
        $h = DB::table('pengajuan_ob')->where('id', $id)->first() ?? abort(404);
        // Approver tanpa hak lihat Pengajuan Biaya tetap boleh membaca request yang ia putuskan, dalam cakupan programnya.
        if (Gate::allows('menu', ['pengajuan_biaya', 'View'])) {
            $p = Expenses::access($h->id_penjualan);
        } else {
            Gate::authorize('menu', ['approval_overbudget', 'View']);
            $scope = DB::table('penjualan_program as p')->where('p.id', $h->id_penjualan)->where('p.status', 'final');
            Expenses::scope($scope);
            abort_unless($scope->exists(), 403);
            $p = Sales::program($h->id_penjualan);
        }
        $names = DB::table('users')->whereIn('id_user', array_filter([$h->request_by, $h->approved_by]))->pluck('nm_lengkap', 'id_user');
        $h->pengaju = $names[$h->request_by] ?? '—';
        $h->approver = $h->approved_by ? ($names[$h->approved_by] ?? '—') : null;

        return response()->json(['header' => $h, 'program' => ['nomor' => Sales::display($p), 'judul' => Sales::title($p->id_master_program), 'closed' => (bool) $p->closed_date],
            'details' => DB::table('pengajuan_ob_detail')->where('id_ob', $id)->orderBy('id')->get(['id', 'id_penjualan_biaya', 'item', 'qty', 'harga', 'total', 'alasan']),
            'budget' => Expenses::budget($p->id, $h->tipe_biaya),
            'canApprove' => Overbudget::canApprove() && Expenses::mayProcessOwn((int) $h->request_by)]);
    }

    public function process(Request $r, int $id, string $action)
    {
        $data = $r->validate(['alasan_tolak' => ($action === 'tolak' ? 'required' : 'nullable').'|string|max:2000']);
        Overbudget::transition($id, $action, $data['alasan_tolak'] ?? null);

        return back()->with('success', 'Status request over budget diperbarui.');
    }

    public function approval(Request $r)
    {
        Gate::authorize('menu', ['approval_overbudget', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        $q = DB::table('pengajuan_ob as h')->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')
            ->join('users as u', 'u.id_user', '=', 'h.request_by')->where('h.status', 'menunggu')->where('p.status', 'final');
        Expenses::scope($q);
        ServerDataTable::scope($r, $q);
        $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('h.nomor', 'like', '%'.$v.'%')->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
        $canApprove = Overbudget::canApprove();
        $rows = $q->select('h.id', 'h.nomor', 'h.request_by', 'h.total', 'h.tanggal', 'h.tipe_biaya', 'p.id_master_program', 'p.jenis as jenis_program', 'p.nomor as program_nomor', 'u.nm_lengkap as pengaju')
            ->orderByDesc('h.id')->pipe(fn ($builder) => ServerDataTable::page($r, $builder, [null, 'h.nomor', 'p.nomor', 'h.tipe_biaya', 'h.total', 'u.nm_lengkap', null], 'h.id'));
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());
        $rows->through(function ($row) use ($canApprove, $titles) {
            $row->judul = $titles[$row->id_master_program] ?? '';
            $row->canApprove = $canApprove && Expenses::mayProcessOwn((int) $row->request_by);

            return $row;
        });
        $props = ['rows' => $rows, 'filters' => $f, 'canApprove' => $canApprove];
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $rows, collect($props)->except('rows')->all());
        }

        return Inertia::render('Overbudget/Approval', $props);
    }
}
