<?php

namespace App\Http\Controllers;

use App\Support\IncomingAsset;
use App\Support\IncomingAssetPdf;
use App\Support\QuotationFiles;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Incoming Asset (RE incoming_asset/asset Sendigs), USULAN menunggu BA: daftar tanda terima aset, form penerimaan dari PO Asset, detail, cetak, dan berkas.
 * Izin menu incoming_asset: lihat (daftar, detail, cetak, unduh), tambah (form dan simpan).
 */
class IncomingAssetController extends Controller
{
    private const MENU = IncomingAsset::MENU;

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
            $q = IncomingAsset::listQuery();
            ServerDataTable::scope($r, $q);
            IncomingAsset::search($q, $f['q'] ?? null);
            $q->orderByDesc('a.id');
            $page = ServerDataTable::page($r, $q, [null, 'a.kode_trans', 'a.tanggal', null, null, null, null, null, null, null, null], 'a.id');
            $page->through(fn ($row) => IncomingAsset::rowView($row));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('IncomingAsset/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    public function create()
    {
        $this->add();

        return Inertia::render('IncomingAsset/Form', ['documents' => IncomingAsset::documents(), 'departments' => DB::table('ms_departemen')->orderBy('nama')->get(['id', 'nama']),
            'today' => today()->toDateString(), 'minDate' => today()->subDays(IncomingAsset::MAX_BACKDATE_DAYS)->toDateString()]);
    }

    public function items(int $id)
    {
        $this->add();

        return response()->json(['data' => IncomingAsset::items($id)]);
    }

    public function store(Request $r)
    {
        $this->add();
        $file = $r->file('berkas') ? QuotationFiles::store($r->file('berkas'), false, IncomingAsset::FILE_PREFIX) : null;
        try {
            $row = IncomingAsset::receive($r->except('berkas'), $file);
        } catch (\Throwable $e) {
            if ($file) {
                QuotationFiles::discard([$file]);
            }
            throw $e;
        }

        return redirect('/incoming-asset')->with('success', 'Incoming asset '.$row->kode_trans.' berhasil disimpan.');
    }

    public function show(string $kode)
    {
        $this->view();

        return response()->json(IncomingAsset::find($kode));
    }

    public function print(string $kode)
    {
        $this->view();
        $d = IncomingAsset::find($kode);
        $pdf = IncomingAssetPdf::make($d);
        write_log('Incoming Asset', 'Cetak', 'Cetak '.$d['kode_trans'], null, 'tr_incoming_asset', $d['id'], $d['kode_trans']);

        return QuotationPdf::response($pdf, 'tanda-terima-asset-'.$d['kode_trans'].'.pdf');
    }

    public function file(string $kode)
    {
        $this->view();
        $i = DB::table('tr_incoming_asset')->where('kode_trans', $kode)->first() ?? abort(404);
        $relative = (string) $i->file_path;
        abort_unless(str_starts_with($relative, IncomingAsset::FILE_PREFIX) && ! str_contains($relative, '..') && ! str_contains($relative, '\\'), 404);
        $base = realpath((string) config('labmania.document_root'));
        $path = $base ? realpath($base.DIRECTORY_SEPARATOR.$relative) : false;
        abort_unless($path && str_starts_with($path, $base.DIRECTORY_SEPARATOR) && is_file($path), 404);
        write_log('Incoming Asset', 'Unduh', 'Unduh dokumen '.$i->kode_trans, null, 'tr_incoming_asset', $i->id, $i->kode_trans);

        return response()->download($path, basename((string) $i->file_nama) ?: $i->kode_trans, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }
}
