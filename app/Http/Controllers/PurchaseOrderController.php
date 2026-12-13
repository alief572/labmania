<?php

namespace App\Http\Controllers;

use App\Support\PurchaseOrder;
use App\Support\PurchaseOrderPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use App\Support\Supplier;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Purchase Order, Approval PO, dan Closed PO (RE purchase_order, approval_po, closed_po Sendigs), USULAN menunggu BA.
 * Izin: purchase_order lihat (daftar, detail, cetak), tambah (buat), ubah (revisi, close); approval_po lihat dan approve; closed_po lihat.
 */
class PurchaseOrderController extends Controller
{
    private const MENU = PurchaseOrder::MENU;

    private const APPROVAL = PurchaseOrder::MENU_APPROVAL;

    private const CLOSED = PurchaseOrder::MENU_CLOSED;

    private function authorizeMenu(string $menu, string $aksi): void
    {
        Gate::authorize('menu', [$menu, $aksi]);
    }

    /** $sort: indeks kolom => kolom SQL yang boleh diurutkan. */
    private function table(Request $r, Builder $q, int $columns, array $sort = [])
    {
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        ServerDataTable::scope($r, $q);
        PurchaseOrder::search($q, $f['q'] ?? null);
        $q->orderByDesc('p.id');
        $page = ServerDataTable::page($r, $q, array_replace(array_fill(0, $columns, null), $sort), 'p.id');
        $rows = PurchaseOrder::rows(collect($page->items()));
        $page->setCollection(collect($rows));

        return ServerDataTable::result($r, $page);
    }

    public function index(Request $r)
    {
        $this->authorizeMenu(self::MENU, 'View');
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);

            return $this->table($r, PurchaseOrder::listQuery()->whereNull('p.closed_date'), 14, [1 => 'p.no_surat', 4 => 'p.tanggal']);
        }

        return Inertia::render('PurchaseOrder/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add']), 'canEdit' => Gate::allows('menu', [self::MENU, 'Manage'])]);
    }

    public function pick(Request $r)
    {
        $this->authorizeMenu(self::MENU, 'Add');
        $jenis = $r->validate(['jenis' => 'nullable|string|in:stok,departemen,asset'])['jenis'] ?? 'stok';

        return Inertia::render('PurchaseOrder/PickPr', ['jenis' => $jenis, 'jenisList' => PurchaseOrder::JENIS, 'rows' => PurchaseOrder::outstanding($jenis)]);
    }

    private function formProps(): array
    {
        return ['suppliers' => Supplier::options(), 'departments' => DB::table('ms_departemen')->orderBy('nama')->get(['id', 'nama']), 'topGroups' => PurchaseOrder::TOP_GROUPS,
            'loiList' => PurchaseOrder::LOI, 'currencies' => PurchaseOrder::CURRENCIES, 'ppnPersen' => (float) PurchaseOrder::ppnPersen(), 'today' => today()->toDateString()];
    }

    public function create(Request $r)
    {
        $this->authorizeMenu(self::MENU, 'Add');
        $f = $r->validate(['jenis' => 'required|string|in:stok,departemen,asset', 'pr' => ['required', 'string', 'regex:/^\d{1,10}(,\d{1,10}){0,199}$/']]);
        $lines = PurchaseOrder::lines($f['jenis'], array_map('intval', explode(',', $f['pr'])));
        if ($lines->isEmpty()) {
            return redirect('/purchase-order/pilih-pr?jenis='.$f['jenis'])->with('error', 'PR yang dipilih sudah tidak memiliki sisa untuk di-PO.');
        }

        return Inertia::render('PurchaseOrder/Form', $this->formProps() + ['jenis' => $f['jenis'], 'jenisLabel' => PurchaseOrder::JENIS[$f['jenis']], 'lines' => $lines, 'po' => null]);
    }

    public function store(Request $r)
    {
        $this->authorizeMenu(self::MENU, 'Add');
        $row = PurchaseOrder::store($r->all());

        return redirect('/purchase-order')->with('success', 'PO '.$row->no_surat.' berhasil disimpan dan menunggu approval.');
    }

    public function show(int $id)
    {
        $this->authorizeMenu(self::MENU, 'View');

        return Inertia::render('PurchaseOrder/Show', ['po' => PurchaseOrder::find($id), 'mode' => 'view', 'back' => '/purchase-order', 'canPrint' => true]);
    }

    public function edit(int $id)
    {
        $this->authorizeMenu(self::MENU, 'Manage');
        $po = PurchaseOrder::editData($id);
        if (! $po['dapat_diubah']) {
            return redirect('/purchase-order')->with('error', 'PO '.$po['no_surat'].' tidak dapat direvisi (sudah ada penerimaan barang atau sudah di-close).');
        }

        return Inertia::render('PurchaseOrder/Form', $this->formProps() + ['jenis' => $po['jenis'], 'jenisLabel' => $po['jenis_label'], 'lines' => [], 'po' => $po]);
    }

    public function update(Request $r, int $id)
    {
        $this->authorizeMenu(self::MENU, 'Manage');
        $row = PurchaseOrder::update($id, $r->all());

        return redirect('/purchase-order')->with('success', 'PO '.$row->no_surat.' berhasil direvisi dan menunggu approval ulang.');
    }

    public function close(Request $r, int $id)
    {
        $this->authorizeMenu(self::MENU, 'Manage');
        $no = PurchaseOrder::close($id, $r->input('alasan'), $r->input('penerimaan'));

        return redirect('/purchase-order')->with('success', 'PO '.$no.' berhasil di-close.');
    }

    public function print(int $id)
    {
        $this->authorizeMenu(self::MENU, 'View');
        $po = PurchaseOrder::find($id);
        $pdf = PurchaseOrderPdf::make($po);
        write_log('Purchase Order', 'Cetak', 'Cetak '.$po['no_surat'], null, 'tr_purchase_order', $po['id'], $po['no_surat']);

        return QuotationPdf::response($pdf, 'PurchaseOrder-'.$po['no_po'].'.pdf');
    }

    // ---- approval ----------------------------------------------------------------------------------------------------------------

    public function approvalIndex(Request $r)
    {
        $this->authorizeMenu(self::APPROVAL, 'View');
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);

            return $this->table($r, PurchaseOrder::listQuery()->whereNull('p.closed_date')->where('p.status', 'menunggu'), 6, [1 => 'p.no_surat', 2 => 'p.tanggal']);
        }

        return Inertia::render('PurchaseOrder/ApprovalIndex');
    }

    public function approvalShow(int $id)
    {
        $this->authorizeMenu(self::APPROVAL, 'View');
        $po = PurchaseOrder::find($id);

        return Inertia::render('PurchaseOrder/Show', ['po' => $po, 'mode' => 'approval', 'back' => '/approval-po', 'canPrint' => false,
            'canDecide' => ! $po['closed'] && $po['status'] === 'menunggu' && Gate::allows('menu', [self::APPROVAL, 'Approve'])]);
    }

    public function decide(Request $r, int $id)
    {
        $this->authorizeMenu(self::APPROVAL, 'Approve');
        $no = PurchaseOrder::decide($id, $r->input('revisi'), (string) $r->input('aksi'), $r->input('alasan'));

        return redirect('/approval-po')->with('success', 'PO '.$no.($r->input('aksi') === 'approve' ? ' disetujui.' : ' ditolak.'));
    }

    // ---- closed ------------------------------------------------------------------------------------------------------------------

    public function closedIndex(Request $r)
    {
        $this->authorizeMenu(self::CLOSED, 'View');
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);

            return $this->table($r, PurchaseOrder::listQuery()->whereNotNull('p.closed_date'), 10, [1 => 'p.no_surat', 4 => 'p.tanggal']);
        }

        return Inertia::render('PurchaseOrder/ClosedIndex');
    }

    public function closedShow(int $id)
    {
        $this->authorizeMenu(self::CLOSED, 'View');
        $po = PurchaseOrder::find($id);
        abort_unless($po['closed'], 404);

        return Inertia::render('PurchaseOrder/Show', ['po' => $po, 'mode' => 'closed', 'back' => '/closed-po', 'canPrint' => false]);
    }
}
