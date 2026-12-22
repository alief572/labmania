<?php

namespace App\Http\Controllers;

use App\Support\ExpenseGabungan;
use App\Support\ExpenseLap;
use App\Support\ExpenseLapPdf;
use App\Support\ExpenseLapReturn;
use App\Support\ExpensePajak;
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

    private const FIELDS = ['jenis', 'id_kasbon', 'tgl_doc', 'informasi', 'bank', 'no_rekening', 'nama_rekening', 'keterangan_selisih', 'ppn', 'pph', 'pph_jenis', 'lines'];

    /** Daftar gabungan untuk Input Expense (dokumen sendiri; Superadmin semua) dan Expense List (semua): laporan Non Operation dan program (ESP-FR-10). */
    private function listing(Request $r, string $menu, bool $own, string $mode)
    {
        Gate::authorize('menu', [$menu, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'jenis' => 'nullable|in:'.implode(',', ExpenseGabungan::JENIS)]);

            return $this->table($r, ExpenseGabungan::laporan($own, $f['jenis'] ?? null, $f['q'] ?? null), $own);
        }
        $count = fn ($q) => $q->reorder()->count();
        $program = ExpenseGabungan::program();

        return Inertia::render('ExpenseLap/Index', ['mode' => $mode, 'canAdd' => $own && Gate::allows('menu', [self::MENU, 'Add']),
            'canReport' => $own && Gate::allows('menu', ['expense_report', 'Add']),
            'program' => $program,
            'lebih' => collect(ExpenseLap::LEBIH_SUB)->mapWithKeys(fn ($s) => [$s => $count(ExpenseGabungan::lebih($own, $s, null))]),
            'kembali' => ExpenseLapReturn::ready() || $program ? collect(ExpenseLapReturn::SUB)->mapWithKeys(fn ($s) => [$s => $count(ExpenseGabungan::kembali($own, $s, null))]) : null,
            'awal' => ['tab' => $r->query('tab'), 'sub' => $r->query('sub')],
            'laporan' => $own && Gate::allows('menu', ['expense_report', 'View']) ? session('laporan_program') : null]);
    }

    private function table(Request $r, $query, bool $own)
    {
        $page = ServerDataTable::page($r, $query, array_fill(0, 10, null), 'g.id');
        $page->setCollection(collect(ExpenseGabungan::rows($page->getCollection(), $own)));

        return ServerDataTable::result($r, $page);
    }

    /** Daftar tab Lebih Expense; mode all memerlukan hak Expense List. */
    public function selisih(Request $r)
    {
        $in = $r->validate(['mode' => 'required|in:own,all', 'sub' => 'required|in:'.implode(',', ExpenseLap::LEBIH_SUB), 'q' => 'nullable|string|max:100']);
        Gate::authorize('menu', [$in['mode'] === 'own' ? self::MENU : self::LIST_MENU, 'View']);
        ServerDataTable::prepare($r);
        $term = $r->input('q');

        return $this->table($r, ExpenseGabungan::lebih($in['mode'] === 'own', $in['sub'], $term), $in['mode'] === 'own');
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

        return Inertia::render('ExpenseLap/Form', ['pajakSiap' => ExpenseLap::pajakSiap(), 'jurnal' => $this->jurnalProps(), 'expense' => null, 'jenis' => $jenis, 'kasbon' => $kasbon, 'today' => now()->toDateString(), 'maxLines' => ExpenseLap::MAX_LINES, 'maxFiles' => ExpenseLap::MAX_FILES]);
    }

    /** Nama company dan akun hutang untuk preview jurnal form; nilainya sama dengan ExpenseLap::journal. */
    private function jurnalProps(): array
    {
        return ['company' => config('labmania.expense_coa.company'), 'hutang' => (string) config('labmania.payment.coa.hutang_reimburse', '9999-99-99'),
            'pajak' => ['ppn' => ExpensePajak::coaPpn(), 'pph21' => ExpensePajak::coaPph('21'), 'pph23' => ExpensePajak::coaPph('23')]];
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

        return Inertia::render('ExpenseLap/Form', ['pajakSiap' => ExpenseLap::pajakSiap(), 'jurnal' => $this->jurnalProps(), 'expense' => $e, 'jenis' => $e['jenis'], 'kasbon' => $e['id_kasbon'] ? ExpenseLap::kasbonDetail($e['id_kasbon'], $id) : null,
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
