<?php

namespace App\Http\Controllers;

use App\Support\KasbonPr;
use App\Support\PrMetode;
use App\Support\PrStok;
use App\Support\PrStokPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** PR Stok dan Approval PR Stok Management (PRS-FR-01 – PRS-FR-16): daftar, form Re-Order Point, detail, edit, antrean approval, Close, cetak. */
class PrStokController extends Controller
{
    private const SELECT = ['h.id', 'h.no_pengajuan', 'h.no_pr', 'h.tgl_dibutuhkan', 'h.tingkat_pr', 'h.created_by', 'h.created_date', 'h.app_by', 'h.tolak_by', 'h.alasan_tolak', 'h.closed_date', 'h.metode_pembelian', 'h.metode_date'];

    private function base()
    {
        return DB::table('pr_stok_header as h')->join('accessories_category as c', 'c.id', '=', 'h.id_category')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
            ->whereNull('h.closed_date')->select([...self::SELECT, ...KasbonPr::phaseSelect('stok'), 'c.nm_category as kategori', 'u.nm_lengkap as pembuat']);
    }

    private function search($query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('h.no_pengajuan', 'like', '%'.$v.'%')->orWhere('h.no_pr', 'like', '%'.$v.'%')
            ->orWhere('c.nm_category', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    /** Urgent dulu, lalu menunggu, ditolak, disetujui; terbaru. Urutan tetap, parameter order DataTables diabaikan. */
    private function order($query): void
    {
        $query->orderByRaw("CASE WHEN h.tingkat_pr = 'urgent' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN h.tolak_by IS NOT NULL THEN 1 WHEN h.app_by IS NOT NULL THEN 2 ELSE 0 END')->orderByDesc('h.id');
    }

    private function decorate($rows)
    {
        $manage = Gate::allows('menu', ['pr_stok', 'Manage']);
        $close = Gate::allows('menu', ['pr_stok', 'Delete']);
        $names = DB::table('pr_stok_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('ms_satuan as p', 'p.id', '=', 'a.id_unit_gudang')
            ->whereIn('d.id_pr_stok', $rows->getCollection()->pluck('id'))->orderBy('d.id')->get(['d.id_pr_stok', 'a.stock_name', 'd.qty_pack', 'p.code as packing'])->groupBy('id_pr_stok');
        $rows->through(function ($r) use ($manage, $close, $names) {
            $r->status = PrStok::status($r);
            $r->status_label = PrStok::LABEL[$r->status];
            $r->progress = PrStok::progress($r);
            $r->own = PrStok::own($r);
            $r->items = ($names[$r->id] ?? collect())->map(fn ($n) => strtoupper($n->stock_name).' — '.rtrim(rtrim((string) $n->qty_pack, '0'), '.').' '.strtoupper((string) $n->packing))->values();
            $r->can_edit = $manage && PrStok::editable($r) && ($r->own || PrStok::superadmin());
            $r->can_close = $close && ($r->own || PrStok::superadmin()) && PrMetode::code($r->metode_pembelian) === null;

            return $r;
        });

        return $rows;
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['pr_stok', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = $this->base();
            if (! PrStok::superadmin()) {
                $q->where('h.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            $this->search($q, $f['q'] ?? null);
            $this->order($q);

            return ServerDataTable::result($r, $this->decorate(ServerDataTable::page($r, $q, array_fill(0, 10, null), 'h.id')));
        }

        return Inertia::render('PrStok/Index', ['filters' => $f, 'canAdd' => Gate::allows('menu', ['pr_stok', 'Add'])]);
    }

    /** Antrean Approval Management: PR yang menunggu keputusan (belum disetujui, ditolak, atau ditutup). */
    public function queue(Request $r)
    {
        Gate::authorize('menu', ['approval_pr_stok_management', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = $this->base()->whereNull('h.tolak_by')->whereNull('h.app_by');
            ServerDataTable::scope($r, $q);
            $this->search($q, $f['q'] ?? null);
            $this->order($q);

            return ServerDataTable::result($r, $this->decorate(ServerDataTable::page($r, $q, array_fill(0, 9, null), 'h.id')));
        }

        return Inertia::render('PrStok/Antrean', ['filters' => $f, 'canApprove' => Gate::allows('menu', ['approval_pr_stok_management', 'Approve'])]);
    }

    private function nextMonth20(): string
    {
        return now()->addMonthNoOverflow()->startOfMonth()->addDays(19)->toDateString();
    }

    public function create()
    {
        Gate::authorize('menu', ['pr_stok', 'Add']);

        return Inertia::render('PrStok/Form', ['categories' => PrStok::categories(), 'pr' => null, 'saved' => [], 'defaultDate' => $this->nextMonth20()]);
    }

    /** Data Re-Order Point satu kategori untuk form (kebutuhan, stok, Max, default propose). */
    public function reorder(int $category, Request $r)
    {
        abort_unless(Gate::allows('menu', ['pr_stok', 'Add']) || Gate::allows('menu', ['pr_stok', 'Manage']), 403);
        $include = array_map('intval', array_filter((array) $r->query('include', []), 'is_numeric'));

        return response()->json(['items' => PrStok::reorder($category, $include)]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', ['pr_stok', 'Add']);
        $row = PrStok::create($r->only(['id_category', 'tingkat_pr', 'tgl_dibutuhkan', 'items']));

        return redirect('/pr-stok')->with('success', 'PR Stok '.$row->no_pr.' dibuat dan menunggu approval Management.');
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', ['pr_stok', 'Manage']);
        $pr = PrStok::find($id);
        abort_unless(PrStok::own($pr) || PrStok::superadmin(), 403);
        abort_unless(PrStok::editable($pr), 422, 'PR dengan status '.PrStok::LABEL[PrStok::status($pr)].' tidak dapat diedit.');
        $saved = PrStok::items($id)->map(fn ($i) => ['id_barang' => (int) $i->id_barang, 'qty' => rtrim(rtrim((string) $i->qty, '0'), '.'), 'note' => $i->note])->all();

        return Inertia::render('PrStok/Form', ['categories' => PrStok::categories(), 'pr' => $pr, 'saved' => $saved, 'defaultDate' => $this->nextMonth20()]);
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', ['pr_stok', 'Manage']);
        $row = PrStok::update($id, $r->only(['tingkat_pr', 'tgl_dibutuhkan', 'items']));

        return redirect('/pr-stok')->with('success', 'PR Stok '.$row->no_pr.' diperbarui (revisi '.$row->no_rev.') dan menunggu approval Management.');
    }

    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', ['pr_stok', 'View']) || PrStok::approver(), 403);
        $pr = PrStok::find($id);
        $status = PrStok::status($pr);
        $own = PrStok::own($pr);
        $ids = array_values(array_filter([$pr->created_by, $pr->app_by, $pr->tolak_by, $pr->closed_by]));
        $pr->kategori = DB::table('accessories_category')->where('id', $pr->id_category)->value('nm_category');

        return Inertia::render('PrStok/Show', [
            'pr' => $pr, 'items' => PrStok::items($id), 'status' => $status, 'statusLabel' => PrStok::LABEL[$status], 'progress' => PrStok::progress($pr),
            'people' => DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user'),
            'can' => ['edit' => Gate::allows('menu', ['pr_stok', 'Manage']) && PrStok::editable($pr) && ($own || PrStok::superadmin()),
                'close' => Gate::allows('menu', ['pr_stok', 'Delete']) && $status !== 'ditutup' && ($own || PrStok::superadmin()) && PrMetode::code($pr->metode_pembelian ?? null) === null,
                'decide' => $status === 'menunggu_management' && Gate::allows('menu', ['approval_pr_stok_management', 'Approve']) && (! $own || PrStok::superadmin())],
        ]);
    }

    public function decide(Request $r, int $id, string $aksi)
    {
        Gate::authorize('menu', ['approval_pr_stok_management', 'Approve']);
        $in = $r->validate(['setuju' => 'nullable|array|max:500', 'setuju.*' => 'integer', 'catatan' => 'nullable|string|max:2000', 'alasan' => 'nullable|string|max:2000']);
        $row = PrStok::decide($id, $aksi, $in);

        return redirect('/pr-stok/approval')->with('success', $aksi === 'setuju' ? 'PR Stok '.$row->no_pr.' disetujui.' : 'PR Stok '.$row->no_pr.' ditolak.');
    }

    public function close(Request $r, int $id)
    {
        Gate::authorize('menu', ['pr_stok', 'Delete']);
        $data = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan closing wajib diisi.']);
        $row = PrStok::close($id, $data['alasan']);

        return redirect('/pr-stok')->with('success', 'PR Stok '.$row->no_pr.' ditutup.');
    }

    public function print(int $id)
    {
        abort_unless(Gate::allows('menu', ['pr_stok', 'View']) || PrStok::approver(), 403);
        $pr = PrStok::find($id);
        $pdf = PrStokPdf::make($pr);
        write_log('PR Stok', 'Cetak', 'Cetak PR Stok '.$pr->no_pr, null, 'pr_stok_header', $id, $pr->no_pr);

        return QuotationPdf::response($pdf, 'PR-Stok-'.$pr->no_pr.'.pdf');
    }
}
