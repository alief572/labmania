<?php

namespace App\Http\Controllers;

use App\Support\PrMetode;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Metode Pembelian (RE metode_pembelian Sendigs, alur save_rfq), USULAN menunggu BA: riwayat PR bermetode, halaman Add (pilih metode untuk beberapa PR Disetujui sekaligus)
 * dan modal detail. Izin: lihat (riwayat, detail) dan tambah (Add). Pemegang hak melihat semua PR karena perannya staf pembelian. Pilihan final dan atomik.
 */
class MetodePembelianController extends Controller
{
    private const MENU = 'metode_pembelian';

    /** Kategori hanya dari daftar jenis PR; selain itu abort 422 lewat validasi. */
    private function kategori(Request $r, bool $required): ?string
    {
        $in = $r->validate(['kategori' => ($required ? 'required' : 'nullable').'|in:'.implode(',', array_keys(PrMetode::JENIS))]);

        return $in['kategori'] ?? null;
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100']);
            $q = PrMetode::history($this->kategori($r, false));
            ServerDataTable::scope($r, $q);
            PrMetode::search($q, $f['q'] ?? null);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'id');
            $rows = PrMetode::decorate($page->items());
            $page->setCollection(collect($rows));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('MetodePembelian/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add']),
            'kategori' => collect(PrMetode::JENIS)->map(fn ($j, $k) => ['value' => $k, 'label' => $j['label']])->values()->all()]);
    }

    /** Halaman Add ("Add Group PR"): pilih metode dan kategori, lalu centang PR yang menunggu. */
    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('MetodePembelian/Create', [
            'metode' => collect(PrMetode::INPUT)->map(fn ($code, $key) => ['value' => $key, 'label' => $key === 'direct_payment' ? 'Cash / Direct Payment' : PrMetode::METODE[$code]])->values()->all(),
            'kategori' => collect(PrMetode::JENIS)->map(fn ($j, $k) => ['value' => $k, 'label' => mb_strtoupper($j['label'])])->values()->all(),
            'limit' => PrMetode::LIST_LIMIT,
        ]);
    }

    /** PR yang menunggu pemilihan untuk satu kategori (JSON untuk halaman Add). */
    public function candidates(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $jenis = $this->kategori($r, true);

        return response()->json(['data' => PrMetode::candidates($jenis)]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = PrMetode::assign($r->input('metode'), $r->input('picks'));

        return redirect('/metode-pembelian')->with('success', 'Metode '.$row->metode.' dipilih untuk '.$row->count.' PR.');
    }

    /** Modal detail satu PR (barang, qty, tanggal dibutuhkan, dokumen, metode). */
    public function show(string $jenis, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json(PrMetode::detail($jenis, $id));
    }
}
