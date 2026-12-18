<?php

namespace App\Http\Controllers;

use App\Support\IncomingDepartemen;
use App\Support\IncomingDepartemenPdf;
use App\Support\QuotationFiles;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Incoming Departemen (RE modul incoming_departemen Sendigs), USULAN menunggu BA: daftar tanda terima, form penerimaan dari PO Departemen atau Kasbon (NON-PO), detail, cetak, dan berkas.
 * Izin menu incoming_departemen: lihat (daftar, detail, cetak, unduh), tambah (form dan simpan).
 */
class IncomingDepartemenController extends Controller
{
    private const MENU = IncomingDepartemen::MENU;

    private function view(): void
    {
        Gate::authorize('menu', [self::MENU, 'View']);
    }

    private function add(): void
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
    }

    public function index(Request $r)
    {
        $this->view();
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = IncomingDepartemen::listQuery();
            ServerDataTable::scope($r, $q);
            IncomingDepartemen::search($q, $f['q'] ?? null);
            $q->orderByDesc('a.id');
            $page = ServerDataTable::page($r, $q, [null, 'a.kode_trans', 'a.tanggal', null, null, null, null, null, null], 'a.id');
            $page->through(fn ($row) => IncomingDepartemen::rowView($row));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('IncomingDepartemen/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function create()
    {
        $this->add();

        return Inertia::render('IncomingDepartemen/Form', ['suppliers' => DB::table('ms_supplier')->orderBy('nama')->get(['id', 'nama']), 'today' => today()->toDateString(),
            'minDate' => today()->subDays(IncomingDepartemen::MAX_BACKDATE_DAYS)->toDateString()]);
    }

    /** Dokumen yang masih punya sisa untuk satu pilihan supplier (JSON). */
    public function documents(string $supplier)
    {
        $this->add();

        return response()->json(['data' => IncomingDepartemen::documents($supplier)]);
    }

    public function items(string $supplier, int $id)
    {
        $this->add();

        return response()->json(['data' => IncomingDepartemen::items($supplier, $id)]);
    }

    public function store(Request $r)
    {
        $this->add();
        $file = $r->file('berkas') ? QuotationFiles::store($r->file('berkas'), false, IncomingDepartemen::FILE_PREFIX) : null;
        try {
            $row = IncomingDepartemen::receive($r->except('berkas'), $file);
        } catch (\Throwable $e) {
            if ($file) {
                QuotationFiles::discard([$file]);
            }
            throw $e;
        }

        return redirect('/incoming-departemen')->with('success', 'Incoming departemen '.$row->kode_trans.' berhasil disimpan.');
    }

    public function show(string $kode)
    {
        $this->view();

        return response()->json(IncomingDepartemen::find($kode));
    }

    public function print(string $kode)
    {
        $this->view();
        $d = IncomingDepartemen::find($kode);
        $pdf = IncomingDepartemenPdf::make($d);
        write_log('Incoming Departemen', 'Cetak', 'Cetak '.$d['kode_trans'], null, 'tr_incoming_departemen', $d['id'], $d['kode_trans']);

        return QuotationPdf::response($pdf, 'tanda-terima-pembelian-department-'.$d['kode_trans'].'.pdf');
    }

    public function file(string $kode)
    {
        $this->view();
        $i = DB::table('tr_incoming_departemen')->where('kode_trans', $kode)->first() ?? abort(404);
        $relative = (string) $i->file_path;
        abort_unless(str_starts_with($relative, IncomingDepartemen::FILE_PREFIX) && ! str_contains($relative, '..') && ! str_contains($relative, '\\'), 404);
        $base = realpath((string) config('labmania.document_root'));
        $path = $base ? realpath($base.DIRECTORY_SEPARATOR.$relative) : false;
        abort_unless($path && str_starts_with($path, $base.DIRECTORY_SEPARATOR) && is_file($path), 404);
        write_log('Incoming Departemen', 'Unduh', 'Unduh dokumen '.$i->kode_trans, null, 'tr_incoming_departemen', $i->id, $i->kode_trans);

        return response()->download($path, basename((string) $i->file_nama) ?: $i->kode_trans, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }
}
