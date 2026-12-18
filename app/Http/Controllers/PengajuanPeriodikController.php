<?php

namespace App\Http\Controllers;

use App\Support\PengajuanPeriodik;
use App\Support\QuotationPdf;
use App\Support\RpDocPdf;
use App\Support\RpSources;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pengajuan Pembayaran Periodik (RE pengajuan_rutin Sendigs), USULAN menunggu BA: daftar batch/item per departemen, form dari master Budget Periodik, edit, batalkan, tutup item, dan detail.
 * Izin menu pengajuan_periodik: lihat, tambah (buat), ubah (edit), hapus (batalkan). Keputusan ada di Approval Pengajuan Periodik.
 */
class PengajuanPeriodikController extends Controller
{
    private const MENU = PengajuanPeriodik::MENU;

    private const FIELDS = ['biaya', 'ket', 'bank', 'no_rekening', 'nama_rekening'];

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'view' => 'nullable|in:wait,rec', 'mode' => 'nullable|in:batch,item', 'filter' => 'nullable|in:all,A,P,R']);
            $view = $f['view'] ?? 'wait';
            $mode = $f['mode'] ?? 'batch';
            $filter = ($f['filter'] ?? 'all') === 'all' ? null : $f['filter'];
            $edit = Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']);
            $delete = Gate::allows('menu', [self::MENU, 'Delete']);
            if ($mode === 'item') {
                $q = PengajuanPeriodik::itemList($view, $filter, true);
                ServerDataTable::scope($r, $q);
                PengajuanPeriodik::search($q, $f['q'] ?? null, 'item');
                $q->orderByDesc('i.id');
                $page = ServerDataTable::page($r, $q, array_fill(0, 7, null), 'i.id');
                $page->through(fn ($row) => PengajuanPeriodik::itemRow($row));

                return ServerDataTable::result($r, $page);
            }
            $q = PengajuanPeriodik::batchList($view, $filter, true);
            ServerDataTable::scope($r, $q);
            PengajuanPeriodik::search($q, $f['q'] ?? null, 'batch');
            $q->orderByDesc('p.id');
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'p.id');
            $items = PengajuanPeriodik::itemsOfBatches($page->pluck('id')->map(fn ($i) => (int) $i)->all());
            $page->through(function ($row) use ($items, $edit, $delete) {
                $v = PengajuanPeriodik::batchRow($row);

                return $v + ['items' => $items[(int) $row->id] ?? [], 'can_edit' => $edit && $v['editable'], 'can_cancel' => $delete && $v['editable']];
            });

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('PengajuanPeriodik/Index', ['departments' => PengajuanPeriodik::departmentChoices(), 'canAdd' => Gate::allows('menu', [self::MENU, 'Add']),
            'waitTotal' => PengajuanPeriodik::waitCount(true), 'recTotal' => PengajuanPeriodik::recCount(true), 'bulanLabel' => PengajuanPeriodik::periodLabel(now()->format('Y-m'))]);
    }

    /** Form batch baru untuk satu departemen dan periode (periode diganti lewat query ?periode=). */
    public function create(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $dept = (int) $r->query('dept');
        abort_unless($dept > 0 && PengajuanPeriodik::mayDept($dept), 403);
        $name = DB::table('ms_departemen')->where('id', $dept)->value('nama') ?? abort(404);
        $periods = PengajuanPeriodik::periodOptions();
        $periode = collect($periods)->pluck('value')->contains($r->query('periode')) ? (string) $r->query('periode') : $periods[0]['value'];
        $form = PengajuanPeriodik::formRows($dept, $periode);

        return Inertia::render('PengajuanPeriodik/Form', ['batch' => null, 'dept' => ['id' => $dept, 'nama' => $name], 'periode' => $periode, 'periods' => $periods, 'rows' => $form['rows'], 'hidden' => $form['hidden'],
            'today' => now()->toDateString()]);
    }

    private function files(Request $r): array
    {
        $f = $r->file('doc');

        return is_array($f) ? $f : [];
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $row = PengajuanPeriodik::create((int) $r->input('departement'), $r->input('periode'), $r->only(self::FIELDS), $this->files($r));

        return redirect('/pengajuan-periodik')->with('success', 'Batch '.$row->no_doc.' diajukan ('.$row->count.' item) dan menunggu approval.');
    }

    public function edit(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $b = PengajuanPeriodik::find($id);
        abort_unless(PengajuanPeriodik::mayDept($b['departement']), 403);
        abort_unless($b['editable'], 422, 'Batch ini sudah diproses approval atau dibatalkan sehingga tidak bisa diubah.');
        $form = PengajuanPeriodik::formRows($b['departement'], $b['periode'], $id);

        return Inertia::render('PengajuanPeriodik/Form', ['batch' => ['id' => $b['id'], 'no_doc' => $b['no_doc'], 'tanggal_doc' => $b['tanggal_doc']], 'dept' => ['id' => $b['departement'], 'nama' => $b['dept_name']],
            'periode' => $b['periode'], 'periods' => [], 'rows' => $form['rows'], 'hidden' => $form['hidden'], 'today' => now()->toDateString()]);
    }

    public function update(Request $r, int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $row = PengajuanPeriodik::update($id, $r->only(self::FIELDS), $this->files($r));

        return redirect('/pengajuan-periodik')->with('success', 'Batch '.$row->no_doc.' diperbarui.');
    }

    /** Detail batch untuk modal Lihat (JSON). */
    public function detail(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || PengajuanPeriodik::approver(), 403);

        return response()->json(PengajuanPeriodik::find($id));
    }

    /** Cetak satu item Periodik; dibuka juga dari Request Payment/Record/Payment (RpSources::viewer). */
    public function print(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || PengajuanPeriodik::approver() || RpSources::viewer(), 403);
        $data = RpDocPdf::dataPeriodik($id) ?? abort(404);
        write_log('Pengajuan Periodik', 'Cetak', 'Cetak item '.$data['nomor'], null, 'tr_pengajuan_rutin_detail', $id, $data['nomor']);

        return QuotationPdf::response(RpDocPdf::make($data), 'Periodik-'.str_replace('/', '-', $data['nomor']).'.pdf');
    }

    public function cancel(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $in = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);
        $row = PengajuanPeriodik::cancel($id, $in['alasan']);

        return redirect('/pengajuan-periodik')->with('success', 'Batch '.$row->no_doc.' dibatalkan.');
    }

    public function closeItem(Request $r, int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'Add']) || Gate::allows('menu', [self::MENU, 'Manage']), 403);
        $in = $r->validate(['note' => 'required|string|max:500'], ['note.required' => 'Alasan wajib diisi.']);
        $row = PengajuanPeriodik::closeItem($id, $in['note']);

        return back()->with('success', 'Item '.$row->no_item.' ditutup dan tidak akan diajukan ulang.');
    }
}
