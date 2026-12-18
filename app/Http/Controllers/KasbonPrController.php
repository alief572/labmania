<?php

namespace App\Http\Controllers;

use App\Support\KasbonPr;
use App\Support\KasbonPrPdf;
use App\Support\PrMetode;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Kasbon dari PR (RE expense, bagian Kasbon Sendigs), USULAN menunggu BA: Input Kasbon (kasbon sendiri), Kasbon List (semua), form tambah/ubah, detail, batalkan, dan cetak.
 * Izin menu kasbon_pr: lihat, tambah, ubah (edit/revisi), hapus (batalkan); kasbon_pr_list: lihat. Keputusan ada di Approval Kasbon Finance/Management.
 */
class KasbonPrController extends Controller
{
    private const MENU = 'kasbon_pr';

    private const LIST_MENU = 'kasbon_pr_list';

    private const FIELDS = ['jenis_pr', 'id_pr', 'tgl_doc', 'keperluan', 'keterangan', 'bank', 'no_rekening', 'nama_rekening', 'coa', 'alasan_lebih', 'harga'];

    /** Daftar server-side bersama untuk Input Kasbon (kasbon sendiri; Superadmin semua) dan Kasbon List (semua). */
    private function listing(Request $r, string $menu, bool $own, string $mode)
    {
        Gate::authorize('menu', [$menu, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = KasbonPr::listQuery();
            if ($own && ! KasbonPr::superadmin()) {
                $q->where('k.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            KasbonPr::search($q, $f['q'] ?? null);
            $q->orderByDesc('k.id');
            $manage = Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'k.id');
            $page->through(function ($row) use ($manage, $delete) {
                $mine = (KasbonPr::own($row) || KasbonPr::superadmin()) && KasbonPr::editable($row->phase);

                return KasbonPr::rowView($row) + ['can_edit' => $manage && $mine, 'can_cancel' => $delete && $mine];
            });

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('KasbonPr/Index', ['mode' => $mode, 'canAdd' => $mode === 'own' && Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function index(Request $r)
    {
        return $this->listing($r, self::MENU, true, 'own');
    }

    public function all(Request $r)
    {
        return $this->listing($r, self::LIST_MENU, false, 'all');
    }

    private function jenisOptions(): array
    {
        return collect(PrMetode::JENIS)->map(fn ($j, $k) => ['value' => $k, 'label' => mb_strtoupper($j['label'])])->values()->all();
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('KasbonPr/Form', ['kasbon' => null, 'pr' => null, 'jenis' => $this->jenisOptions(), 'today' => now()->toDateString(), 'limit' => KasbonPr::LIST_LIMIT]);
    }

    /** Daftar PR yang dapat dijadikan kasbon untuk satu jenis (JSON untuk dropdown No. PR). */
    public function candidates(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $in = $r->validate(['jenis' => 'required|in:'.implode(',', array_keys(PrMetode::JENIS))]);

        return response()->json(['data' => KasbonPr::candidates($in['jenis'])]);
    }

    /** Pilihan COA kasbon (Master COA jenis Kasbon di GL level 5) untuk kolom COA di form pengaju (JSON untuk CoaPicker). */
    public function coa(Request $r)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $q = trim((string) ($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            return response()->json(['data' => KasbonPr::coaOptions($q)]);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return response()->json(['error' => \App\Support\PettyCash::COA_DOWN, 'data' => []]);
        }
    }

    /** Item PR terpilih beserta harga acuan, nilai PR, dan dokumen PR (JSON untuk form). */
    public function prDetail(string $jenis, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(KasbonPr::prDetail($jenis, $id));
    }

    /** Isian form: hanya kolom yang dikenal. */
    private function input(Request $r): array
    {
        return $r->only(self::FIELDS);
    }

    /** @return list<mixed> */
    private function files(Request $r): array
    {
        $f = $r->file('lampiran');

        return is_array($f) ? array_values($f) : ($f ? [$f] : []);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = KasbonPr::create($this->input($r), $this->files($r));

        return redirect('/kasbon-pr')->with('success', 'Kasbon '.$row->no_doc.' diajukan dan menunggu approval Finance.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $k = KasbonPr::find($id);
        abort_unless(KasbonPr::own($k) || KasbonPr::superadmin(), 403);
        abort_unless(KasbonPr::editable($k['phase']), 422, 'Kasbon ini sudah lolos Finance atau sudah dibatalkan sehingga tidak bisa diubah lagi.');

        return Inertia::render('KasbonPr/Form', ['kasbon' => $k, 'pr' => KasbonPr::prDetail($k['jenis'], $k['id_pr'], $id), 'jenis' => $this->jenisOptions(), 'today' => now()->toDateString(),
            'limit' => KasbonPr::LIST_LIMIT]);
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $row = KasbonPr::update($id, $this->input($r), $this->files($r), (array) $r->input('keep_lampiran', []));

        return redirect('/kasbon-pr')->with('success', $row->resubmit ? 'Kasbon '.$row->no_doc.' direvisi dan diajukan ulang ke approval Finance.' : 'Kasbon '.$row->no_doc.' diperbarui.');
    }

    /** Akses detail dan cetak: pemegang hak Input Kasbon, Kasbon List, atau approver; data kasbon sendiri atau hak lihat-semua diperiksa di KasbonPr::find(). */
    private function authorizeView(): void
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', [self::LIST_MENU, 'View']) || KasbonPr::approver() || \App\Support\RpSources::viewer(), 403);
    }

    public function show(int $id)
    {
        $this->authorizeView();
        $k = KasbonPr::find($id);
        $mine = (KasbonPr::own($k) || KasbonPr::superadmin()) && KasbonPr::editable($k['phase']);
        $decide = null;
        foreach (KasbonPr::LEVELS as $level => $cfg) {
            if (Gate::allows('menu', [$cfg['menu'], 'Approve']) && KasbonPr::mayDecide($k, $level)) {
                $decide = $level;
            }
        }

        return Inertia::render('KasbonPr/Show', ['kasbon' => $k, 'can' => ['edit' => Gate::allows('menu', [self::MENU, 'Manage']) && $mine, 'cancel' => Gate::allows('menu', [self::MENU, 'Delete']) && $mine,
            'decide' => $decide]]);
    }

    public function cancel(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $in = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);
        $row = KasbonPr::cancel($id, $in['alasan']);

        return redirect('/kasbon-pr')->with('success', 'Kasbon '.$row->no_doc.' dibatalkan dan PR dapat dibuatkan kasbon baru.');
    }

    public function print(int $id)
    {
        $this->authorizeView();
        $k = KasbonPr::find($id);
        $pdf = KasbonPrPdf::make($k);
        write_log('Kasbon PR', 'Cetak', 'Cetak kasbon '.$k['no_doc'], null, 'kasbon_pr', $id, $k['no_doc']);

        return QuotationPdf::response($pdf, 'Kasbon-'.$k['no_doc'].'.pdf');
    }
}
