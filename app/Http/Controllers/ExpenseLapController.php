<?php

namespace App\Http\Controllers;

use App\Support\ExpenseLap;
use App\Support\ExpenseLapPdf;
use App\Support\ExpenseLapReturn;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Laporan Expense (RE expense, halaman expense/index tab Laporan Expense Sendigs), USULAN menunggu BA: Input Expense (dokumen sendiri), Expense List (semua),
 * form Direct Expense dan Expense Report dari kasbon PR, detail, batalkan, dan cetak.
 * Izin menu expense_lap: lihat, tambah, ubah (edit/revisi), hapus (batalkan); expense_lap_list: lihat. Keputusan ada di Approval Expense Finance/Management.
 */
class ExpenseLapController extends Controller
{
    private const MENU = 'expense_lap';

    private const LIST_MENU = 'expense_lap_list';

    private const FIELDS = ['jenis', 'id_kasbon', 'tgl_doc', 'informasi', 'bank', 'no_rekening', 'nama_rekening', 'keterangan_selisih', 'lines'];

    /** Daftar server-side bersama untuk Input Expense (dokumen sendiri; Superadmin semua) dan Expense List (semua). */
    private function listing(Request $r, string $menu, bool $own, string $mode)
    {
        Gate::authorize('menu', [$menu, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = ExpenseLap::listQuery();
            if ($own && ! ExpenseLap::superadmin()) {
                $q->where('e.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            ExpenseLap::search($q, $f['q'] ?? null);
            $q->orderByDesc('e.id');
            $manage = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 10, null), 'e.id');
            $page->through(function ($row) use ($manage, $delete) {
                $mine = (ExpenseLap::own($row) || ExpenseLap::superadmin()) && ExpenseLap::editable($row->phase);

                return ExpenseLap::rowView($row) + ['can_edit' => $manage && $mine, 'can_cancel' => $delete && $mine];
            });

            return ServerDataTable::result($r, $page);
        }

        $mine = $mode === 'own' && ! ExpenseLap::superadmin();
        $count = fn (array $subs) => collect($subs)->mapWithKeys(fn ($s) => [$s => ExpenseLap::lebihQuery($s)->when($mine, fn ($q) => $q->where('e.created_by', Auth::id()))->count()])->all();
        $own = $mode === 'own';

        return Inertia::render('ExpenseLap/Index', ['mode' => $mode, 'canAdd' => $own && Gate::allows('menu', [self::MENU, 'Add']),
            'canReport' => $own && Gate::allows('menu', ['expense_report', 'Add']),
            'lebih' => $count(ExpenseLap::LEBIH_SUB),
            'kembali' => ExpenseLapReturn::ready() ? collect(ExpenseLapReturn::SUB)->mapWithKeys(fn ($s) => [$s => ExpenseLapReturn::query($s)->when($mine, fn ($q) => $q->where('e.created_by', Auth::id()))->count()])->all() : null,
            'awal' => ['tab' => $r->query('tab'), 'sub' => $r->query('sub')],
            'laporan' => $own && Gate::allows('menu', ['expense_report', 'View']) ? session('laporan_program') : null]);
    }

    /** Daftar tab Lebih Expense; mode all memerlukan hak Expense List. */
    public function selisih(Request $r)
    {
        $in = $r->validate(['mode' => 'required|in:own,all', 'sub' => 'required|in:'.implode(',', ExpenseLap::LEBIH_SUB), 'q' => 'nullable|string|max:100']);
        Gate::authorize('menu', [$in['mode'] === 'own' ? self::MENU : self::LIST_MENU, 'View']);
        ServerDataTable::prepare($r);
        $q = ExpenseLap::lebihQuery($in['sub']);
        if ($in['mode'] === 'own' && ! ExpenseLap::superadmin()) {
            $q->where('e.created_by', Auth::id());
        }
        ExpenseLap::search($q, $in['q'] ?? null);
        $q->orderByDesc('e.app_management_date')->orderByDesc('e.id');
        $page = ServerDataTable::page($r, $q, array_fill(0, 7, null), 'e.id');
        $page->through(fn ($row) => ExpenseLap::rowView($row));

        return ServerDataTable::result($r, $page);
    }

    public function index(Request $r)
    {
        return $this->listing($r, self::MENU, true, 'own');
    }

    public function all(Request $r)
    {
        return $this->listing($r, self::LIST_MENU, false, 'all');
    }

    public function create(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $jenis = $r->query('jenis') === 'kasbon' ? 'kasbon' : 'direct';
        // Expense Report dibuka dari modal pilih kasbon di Input Expense; tanpa kasbon yang layak halaman ini tidak berarti (kasbon dicek server: Approved, milik pengaju, belum dilaporkan).
        $kasbon = $jenis === 'kasbon' ? ExpenseLap::kasbonDetail((int) $r->query('kasbon')) : null;

        return Inertia::render('ExpenseLap/Form', ['jurnal' => $this->jurnalProps(), 'expense' => null, 'jenis' => $jenis, 'kasbon' => $kasbon, 'today' => now()->toDateString(), 'maxLines' => ExpenseLap::MAX_LINES, 'maxFiles' => ExpenseLap::MAX_FILES]);
    }

    /** Nama company dan akun hutang untuk preview jurnal form; nilainya sama dengan ExpenseLap::journal. */
    private function jurnalProps(): array
    {
        return ['company' => config('labmania.expense_coa.company'), 'hutang' => (string) config('labmania.payment.coa.hutang_reimburse', '9999-99-99')];
    }

    /** Kasbon PR Approved milik pengaju yang belum dilaporkan (JSON untuk dropdown No. Kasbon). */
    public function kasbon()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(['data' => ExpenseLap::kasbonOptions()]);
    }

    /** Total dan baris kasbon terpilih sebagai usulan realisasi (JSON untuk form). */
    public function kasbonDetail(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(ExpenseLap::kasbonDetail($id));
    }

    /** Pilihan COA Master COA jenis Expense untuk baris realisasi (JSON untuk CoaPicker). */
    public function coa(Request $r)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $q = trim((string) ($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => ExpenseLap::coaOptions($q)]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => \App\Support\PettyCash::COA_DOWN, 'data' => []]);
        }
    }

    /** Isian form: hanya kolom yang dikenal. */
    private function input(Request $r): array
    {
        return $r->only(self::FIELDS);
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
        $row = ExpenseLap::create($this->input($r), $this->files($r));

        return redirect('/expense')->with('success', 'Expense '.$row->no_doc.' diajukan dan menunggu approval Finance.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $e = ExpenseLap::find($id);
        abort_unless(ExpenseLap::own($e) || ExpenseLap::superadmin(), 403);
        abort_unless(ExpenseLap::editable($e['phase']), 422, 'Dokumen ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa diubah lagi.');

        return Inertia::render('ExpenseLap/Form', ['jurnal' => $this->jurnalProps(), 'expense' => $e, 'jenis' => $e['jenis'], 'kasbon' => $e['id_kasbon'] ? ExpenseLap::kasbonDetail($e['id_kasbon'], $id) : null,
            'today' => now()->toDateString(), 'maxLines' => ExpenseLap::MAX_LINES, 'maxFiles' => ExpenseLap::MAX_FILES]);
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = ExpenseLap::update($id, $this->input($r), $this->files($r));

        return redirect('/expense')->with('success', $row->resubmit ? 'Expense '.$row->no_doc.' direvisi dan diajukan ulang ke approval Finance.' : 'Expense '.$row->no_doc.' diperbarui.');
    }

    /** Akses detail dan cetak: pemegang hak Input Expense, Expense List, atau approver; data dokumen sendiri atau hak lihat-semua diperiksa di ExpenseLap::find(). */
    private function authorizeView(): void
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', [self::LIST_MENU, 'View']) || ExpenseLap::approver() || \App\Support\RpSources::viewer(), 403);
    }

    public function show(int $id)
    {
        $this->authorizeView();
        $e = ExpenseLap::find($id);
        $mine = (ExpenseLap::own($e) || ExpenseLap::superadmin()) && ExpenseLap::editable($e['phase']);
        $decide = null;
        foreach (ExpenseLap::LEVELS as $level => $cfg) {
            if (Gate::allows('menu', [$cfg['menu'], 'Approve']) && ExpenseLap::mayDecide($e, $level)) {
                $decide = $level;
            }
        }

        return Inertia::render('ExpenseLap/Show', ['expense' => $e, 'can' => ['edit' => Gate::allows('menu', [self::MENU, 'Manage']) && $mine, 'cancel' => Gate::allows('menu', [self::MENU, 'Delete']) && $mine,
            'decide' => $decide]]);
    }

    public function cancel(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $in = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);
        $row = ExpenseLap::cancel($id, $in['alasan']);

        return redirect('/expense')->with('success', 'Expense '.$row->no_doc.' dibatalkan.');
    }

    public function print(int $id)
    {
        $this->authorizeView();
        $e = ExpenseLap::find($id);
        $pdf = ExpenseLapPdf::make($e);
        write_log('Expense', 'Cetak', 'Cetak expense '.$e['no_doc'], null, 'expense_lap', $id, $e['no_doc']);

        return QuotationPdf::response($pdf, 'Expense-'.$e['no_doc'].'.pdf');
    }
}
