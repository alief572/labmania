<?php

namespace App\Http\Controllers;

use App\Support\PoInvoice;
use App\Support\QuotationFiles;
use App\Support\QuotationPdf;
use App\Support\RpDocPdf;
use App\Support\RpSources;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Receive Invoice PO (RE purchase_order_payment Sendigs), USULAN menunggu BA. Izin menu po_invoice: lihat (daftar, detail, berkas), tambah (terima invoice), ubah (batal).
 * Pemegang hak Request Payment dan Payment boleh membuka detail dan berkas (dokumen sumber yang sedang diproses), seperti sumber lain.
 */
class PoInvoiceController extends Controller
{
    private const MENU = PoInvoice::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            $f = $r->validate(['group' => 'required|string|in:'.implode(',', array_keys(PoInvoice::GROUPS)), 'supplier' => 'nullable|integer|min:1']);
            $text = fn ($row) => implode(' ', [$row['no_po'], $row['no_invoice'], $row['no_invoice_supplier'], $row['no_payment'], $row['supplier'], $row['keterangan']]);

            return ServerDataTable::fromArray($r, PoInvoice::rows($f['group'], isset($f['supplier']) ? (int) $f['supplier'] : null), 10, $text,
                [1 => fn ($row) => $row['no_po'], 6 => fn ($row) => $row['tanggal_po']], fn ($row) => $row, 1, 'desc');
        }

        return Inertia::render('PoInvoice/Index', ['groups' => PoInvoice::GROUPS, 'suppliers' => DB::table('ms_supplier')->orderBy('nama')->get(['id', 'nama']),
            'canAdd' => Gate::allows('menu', [self::MENU, 'Add']), 'canCancel' => Gate::allows('menu', [self::MENU, 'Manage'])]);
    }

    public function create(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $f = $r->validate(['po' => 'required|integer|min:1', 'top' => 'required|integer|min:0']);

        return Inertia::render('PoInvoice/Form', ['data' => PoInvoice::prepare((int) $f['po'], (int) $f['top']), 'today' => today()->toDateString()]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $file = $r->file('berkas') ? QuotationFiles::store($r->file('berkas'), false, PoInvoice::FILE_PREFIX) : null;
        try {
            $row = PoInvoice::store($r->except('berkas'), $file);
        } catch (\Throwable $e) {
            if ($file) {
                QuotationFiles::discard([$file]);
            }
            throw $e;
        }

        return redirect('/receive-invoice')->with('success', 'Invoice '.$row->no_invoice.' berhasil disimpan.');
    }

    private function authorizeView(): void
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || RpSources::viewer(), 403);
    }

    public function show(int $id)
    {
        $this->authorizeView();

        return Inertia::render('PoInvoice/Show', ['inv' => PoInvoice::find($id)]);
    }

    public function print(int $id)
    {
        $this->authorizeView();
        $inv = PoInvoice::find($id);
        write_log('Receive Invoice PO', 'Cetak', 'Cetak '.$inv['no_invoice'], null, 'tr_po_invoice', $id, $inv['no_invoice']);

        return QuotationPdf::response(RpDocPdf::make(RpDocPdf::dataInvoicePo($inv)), 'Invoice-PO-'.str_replace('/', '-', $inv['no_invoice']).'.pdf');
    }

    public function file(int $id)
    {
        $this->authorizeView();
        $i = DB::table('tr_po_invoice')->where('id', $id)->first() ?? abort(404);
        $relative = (string) $i->file_path;
        abort_unless(str_starts_with($relative, PoInvoice::FILE_PREFIX) && ! str_contains($relative, '..') && ! str_contains($relative, '\\'), 404);
        $base = realpath((string) config('labmania.document_root'));
        $path = $base ? realpath($base.DIRECTORY_SEPARATOR.$relative) : false;
        abort_unless($path && str_starts_with($path, $base.DIRECTORY_SEPARATOR) && is_file($path), 404);
        write_log('Receive Invoice', 'Unduh', 'Unduh berkas '.$i->no_invoice, null, 'tr_po_invoice', $id, $i->no_invoice);

        return response()->download($path, basename((string) $i->file_nama) ?: $i->no_invoice, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }

    public function cancel(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $no = PoInvoice::cancel($id);

        return redirect('/receive-invoice')->with('success', 'Invoice '.$no.' dibatalkan.');
    }
}
