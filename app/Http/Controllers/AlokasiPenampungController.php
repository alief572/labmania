<?php

namespace App\Http\Controllers;

use App\Support\Alokasi;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Penampung alokasi (RE alokasi_pengembalian_kasbon, alokasi_mutasi, alokasi_transaksi_bank, alokasi_pembayaran, alokasi_kalibrasi): daftar split per jenis, baca saja. Jenis dari route. */
class AlokasiPenampungController extends Controller
{
    public function index(Request $r, int $jenis)
    {
        $menu = Alokasi::PENAMPUNG[$jenis] ?? abort(404);
        Gate::authorize('menu', [$menu, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date', 'bank' => 'nullable|integer']);
            $q = Alokasi::penampungQuery($jenis);
            ServerDataTable::scope($r, $q);
            Alokasi::penampungFilter($q, $f);
            $q->orderByDesc('d.tanggal_transaksi')->orderByDesc('s.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 6, null), 's.id');
            $page->through(fn ($row) => Alokasi::penampungRow($row));

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('Alokasi/Penampung', ['jenis' => $jenis, 'judul' => 'Alokasi '.Alokasi::JENIS[$jenis][0], 'base' => $r->path(), 'banks' => array_map(fn ($b) => ['id' => $b['id'],
            'label' => trim(($b['nama_bank'] ?? '').' '.$b['rekening'].' '.$b['nama'])], Alokasi::banks())]);
    }
}
