<?php

namespace App\Http\Controllers;

use App\Support\Alokasi;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Historical Alokasi (RE historical_alokasi): riwayat aksi alokasi (unggah, manual, split) per transaksi. Baca saja. */
class HistoricalAlokasiController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('menu', [Alokasi::HISTORY_MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
            $q = Alokasi::historyQuery();
            ServerDataTable::scope($r, $q);
            $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('g.deskripsi', 'like', '%'.$v.'%')->orWhere('h.no_alokasi', 'like', '%'.$v.'%')->orWhere('d.keterangan', 'like', '%'.$v.'%')))
                ->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate('g.date', '>=', $v))->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate('g.date', '<=', $v))->orderByDesc('g.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 6, null), 'g.id');
            $page->through(fn ($row) => ['id' => (int) $row->id, 'date' => $row->date, 'aksi' => $row->aksi, 'deskripsi' => $row->deskripsi, 'no_alokasi' => $row->no_alokasi, 'tanggal_transaksi' => $row->tanggal_transaksi,
                'keterangan' => $row->keterangan, 'oleh' => $row->oleh]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('Alokasi/Historical');
    }
}
