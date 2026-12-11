<?php

namespace App\Http\Controllers;

use App\Support\ExpensePettyCash;
use App\Support\PelaporanPettyCash;
use App\Support\PettyCashPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pelaporan Petty Cash (RE expense_petty_cash, menu Pelaporan Petty Cash Sendigs), USULAN menunggu BA: daftar, buat dari pencatatan terpilih, konfirmasi dan ajukan, detail, cetak.
 * Izin menu petty_cash_pelaporan: lihat, tambah (buat dan ajukan). Keputusan ada di Approval Pelaporan Petty Cash.
 */
class PelaporanPettyCashController extends Controller
{
    private const MENU = PelaporanPettyCash::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:draft,waiting,approved,reject']);
            $q = PelaporanPettyCash::listQuery();
            ServerDataTable::scope($r, $q);
            PelaporanPettyCash::search($q, $f['q'] ?? null);
            $q->when($f['status'] ?? null, fn ($z, $v) => $z->where('r.status', $v))->orderByDesc('r.id');
            $add = Gate::allows('menu', [self::MENU, 'Add']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'r.id');
            $page->through(fn ($row) => PelaporanPettyCash::rowView($row) + ['can_submit' => $add && $row->status === 'draft' && (PelaporanPettyCash::own($row) || PelaporanPettyCash::superadmin())]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('PelaporanPettyCash/Index');
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $in = $r->validate(['ids' => 'required|array|min:1|max:'.PelaporanPettyCash::MAX_PENCATATAN, 'ids.*' => 'required|integer'], ['ids.required' => 'Pilih minimal satu pencatatan.']);
        $ids = $in['ids'];
        // hanya pencatatan milik sendiri (Superadmin bebas) yang boleh dibundel
        if (! PelaporanPettyCash::superadmin()) {
            $mine = \Illuminate\Support\Facades\DB::table('tr_expense_petty_cash')->whereIn('id', $ids)->where('created_by', \Illuminate\Support\Facades\Auth::id())->count();
            abort_unless($mine === count(array_unique($ids)), 403, 'Hanya pencatatan milik sendiri yang dapat dilaporkan.');
        }
        $row = PelaporanPettyCash::create($ids);

        return redirect('/petty-cash-pelaporan')->with('success', 'Pelaporan '.$row->no_pelaporan.' dibuat. Periksa lalu ajukan dari daftar pelaporan.');
    }

    public function confirm(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $p = PelaporanPettyCash::find($id);
        abort_unless($p['status'] === 'draft', 422, 'Hanya pelaporan berstatus Draft yang dapat diajukan.');
        abort_unless(PelaporanPettyCash::own($p) || PelaporanPettyCash::superadmin(), 403);

        return Inertia::render('PelaporanPettyCash/Confirm', ['pelaporan' => $p]);
    }

    public function submit(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = PelaporanPettyCash::submit($id, $r->only(['saldo_petty_cash', 'alasan_selisih']));

        return redirect('/petty-cash-pelaporan')->with('success', 'Pelaporan '.$row->no_pelaporan.' diajukan dan menunggu approval.');
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return Inertia::render('PelaporanPettyCash/Show', ['pelaporan' => PelaporanPettyCash::find($id)]);
    }

    public function print(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || PelaporanPettyCash::approver() || \App\Support\RpSources::viewer(), 403);
        $p = PelaporanPettyCash::find($id);
        $pdf = PettyCashPdf::make($p);
        write_log('Pelaporan Petty Cash', 'Cetak', 'Cetak pelaporan petty cash '.$p['no_pelaporan'], null, 'tr_pelaporan_petty_cash', $id, $p['no_pelaporan']);

        return QuotationPdf::response($pdf, 'Pelaporan-'.$p['no_pelaporan'].'.pdf');
    }
}
