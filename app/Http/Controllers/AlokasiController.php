<?php

namespace App\Http\Controllers;

use App\Support\Alokasi;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Alokasi rekening koran (RE modul alokasi Sendigs), USULAN menunggu BA: daftar transaksi bank, pratinjau dan unggah CSV, alokasi manual, split, dan detail.
 * Izin menu alokasi: lihat (daftar, detail), tambah (unggah, manual, split), ubah (cadangan). Penampung dan Historical ada di controller lain.
 */
class AlokasiController extends Controller
{
    private const MENU = Alokasi::MENU;

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'dari' => 'nullable|date', 'sampai' => 'nullable|date', 'bank' => 'nullable|integer']);
            $q = Alokasi::listQuery();
            ServerDataTable::scope($r, $q);
            Alokasi::filter($q, $f);
            $q->orderByDesc('d.tanggal_transaksi')->orderByDesc('d.id');
            $add = Gate::allows('menu', [self::MENU, 'Add']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'd.id');
            $page->through(fn ($row) => Alokasi::rowView($row) + ['can_split' => $add]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('Alokasi/Index', ['canAdd' => Gate::allows('menu', [self::MENU, 'Add']), 'banks' => array_map(fn ($b) => ['id' => $b['id'], 'label' => trim(($b['nama_bank'] ?? '').' '.$b['rekening'].' '.$b['nama']),
            'supported' => $b['format'] !== null], Alokasi::banks()), 'jenis' => array_map(fn ($k, $v) => ['kode' => $k, 'label' => $v[0]], array_keys(Alokasi::JENIS), array_values(Alokasi::JENIS))]);
    }

    /** Pratinjau berkas tanpa menyimpan (JSON). */
    public function preview(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $r->validate(['id_bank' => 'required|integer', 'file' => 'required|file']);

        return response()->json(Alokasi::preview($r->file('file'), $r->input('id_bank')));
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $r->validate(['id_bank' => 'required|integer', 'file' => 'required|file']);
        $row = Alokasi::import($r->file('file'), $r->input('id_bank'));

        return redirect('/alokasi')->with('success', 'Rekening koran '.$row->no_alokasi.' diunggah ('.$row->jumlah.' transaksi).');
    }

    public function manual(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = Alokasi::manual($r->only(['id_bank', 'tanggal_transaksi', 'keterangan', 'reference_no', 'cheque_no', 'nominal_debit', 'nominal_kredit', 'saldo']));

        return redirect('/alokasi')->with('success', 'Alokasi manual '.$row->no_alokasi.' ditambahkan dengan status Open.');
    }

    /** Data modal Split (JSON). */
    public function split(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return response()->json(Alokasi::splitView($id));
    }

    public function saveSplit(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $res = Alokasi::saveSplit($id, $r->input('splits'));

        return redirect('/alokasi')->with('success', 'Alokasi transaksi disimpan.'.($res->warnings ? ' Perhatian: '.implode(' ', $res->warnings) : ''));
    }

    /** Data modal Detail (JSON). */
    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return response()->json(Alokasi::detail($id));
    }
}
