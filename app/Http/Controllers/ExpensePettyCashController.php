<?php

namespace App\Http\Controllers;

use App\Support\ExpensePettyCash;
use App\Support\PettyCash;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Transaksi Petty Cash (RE expense_petty_cash, menu Transaksi Petty Cash Sendigs), USULAN menunggu BA: daftar pencatatan, form tambah/ubah, detail, hapus.
 * Izin menu petty_cash_transaksi: lihat, tambah, ubah, hapus. Pelaporan dan approval ada di controller lain.
 */
class ExpensePettyCashController extends Controller
{
    private const MENU = ExpensePettyCash::MENU;

    private const FIELDS = ['id_petty_cash', 'tanggal', 'request_by', 'keterangan', 'lines'];

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:draft,waiting,approved']);
            $q = ExpensePettyCash::listQuery();
            ServerDataTable::scope($r, $q);
            ExpensePettyCash::search($q, $f['q'] ?? null);
            $q->when($f['status'] ?? null, fn ($z, $v) => $z->where('p.status', $v))->orderByDesc('p.id');
            $manage = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $addReport = Gate::allows('menu', [\App\Support\PelaporanPettyCash::MENU, 'Add']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 10, null), 'p.id');
            $page->through(function ($row) use ($manage, $delete, $addReport) {
                $mine = (ExpensePettyCash::own($row) || ExpensePettyCash::superadmin()) && ExpensePettyCash::editable($row);

                return ExpensePettyCash::rowView($row) + ['can_edit' => $manage && $mine, 'can_delete' => $delete && $mine, 'can_select' => $addReport && $mine];
            });

            return ServerDataTable::result($r, $page);
        }

        $add = Gate::allows('menu', [self::MENU, 'Add']);

        return Inertia::render('ExpensePettyCash/Index', ['canAdd' => $add, 'canReport' => Gate::allows('menu', [\App\Support\PelaporanPettyCash::MENU, 'Add']),
            'masters' => $add ? ExpensePettyCash::masters() : []]);
    }

    public function create(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $id = (int) $r->query('master');
        $master = PettyCash::base()->where('id', $id)->first() ?? abort(404);
        $coa = ExpensePettyCash::coaOf($id);
        abort_if($coa === [], 422, 'Master petty cash ini belum punya detail COA.');

        return Inertia::render('ExpensePettyCash/Form', $this->formProps($master, $coa, null));
    }

    private function formProps(object $master, array $coa, ?array $row): array
    {
        return ['master' => ['id' => (int) $master->id, 'nama' => $master->nama, 'keterangan' => $master->keterangan, 'coa_kas' => $master->coa_petty_cash] + ExpensePettyCash::budgetInfo((int) $master->id, $row['id'] ?? null),
            'coaOptions' => $coa, 'pencatatan' => $row, 'today' => today()->toDateString(), 'minDate' => today()->startOfMonth()->toDateString(), 'maxLines' => ExpensePettyCash::MAX_LINES,
            'maxFiles' => ExpensePettyCash::MAX_FILES, 'maxJumlah' => ExpensePettyCash::MAX_JUMLAH];
    }

    /** Bukti per baris: field `bukti[<indeks baris>][]`. @return array<int|string,mixed> */
    private function files(Request $r): array
    {
        $f = $r->file('bukti');

        return is_array($f) ? $f : [];
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = ExpensePettyCash::create($r->only(self::FIELDS), $this->files($r));

        return redirect('/petty-cash')->with('success', 'Pencatatan '.$row->no_pencatatan.' disimpan sebagai draft.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $p = ExpensePettyCash::find($id);
        abort_unless(ExpensePettyCash::own($p) || ExpensePettyCash::superadmin(), 403);
        abort_unless(ExpensePettyCash::editable($p), 422, 'Pencatatan ini sudah masuk pelaporan sehingga tidak bisa diubah.');
        $master = PettyCash::base()->where('id', $p['id_petty_cash'])->first() ?? abort(404, 'Master petty cash sudah dihapus.');

        return Inertia::render('ExpensePettyCash/Form', $this->formProps($master, ExpensePettyCash::coaOf((int) $master->id), $p));
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = ExpensePettyCash::update($id, $r->only(self::FIELDS), $this->files($r));

        return redirect('/petty-cash')->with('success', 'Pencatatan '.$row->no_pencatatan.' diperbarui.');
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $p = ExpensePettyCash::find($id);
        $p['jurnal'] = ExpensePettyCash::jurnalPreview($p['lines'], (int) $p['id_petty_cash']);

        return Inertia::render('ExpensePettyCash/Show', ['pencatatan' => $p]);
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $row = ExpensePettyCash::delete($id);

        return redirect('/petty-cash')->with('success', 'Pencatatan '.$row->no_pencatatan.' dihapus.');
    }
}
