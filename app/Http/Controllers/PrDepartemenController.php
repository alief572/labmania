<?php

namespace App\Http\Controllers;

use App\Support\KasbonPr;
use App\Support\PrDepartemen;
use App\Support\PrDepartemenPdf;
use App\Support\PrMetode;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** PR Departemen (PRD-FR-01 – PRD-FR-16): daftar, form, approval Finance/Management, Close, dan cetak. */
class PrDepartemenController extends Controller
{
    private const SELECT = ['h.id', 'h.no_pengajuan', 'h.no_pr', 'h.project_name', 'h.tingkat_pr', 'h.created_by', 'h.created_date', 'h.app_finance_by', 'h.tolak_finance_by',
        'h.alasan_tolak_finance', 'h.app_management_by', 'h.tolak_management_by', 'h.alasan_tolak_management', 'h.closed_date', 'h.metode_pembelian', 'h.metode_date'];

    private function base()
    {
        return DB::table('pr_departemen as h')->join('ms_departemen as d', 'd.id', '=', 'h.id_departemen')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
            ->whereNull('h.closed_date')->select([...self::SELECT, ...KasbonPr::phaseSelect('departemen'), 'd.nama as departemen', 'u.nm_lengkap as pembuat']);
    }

    private function search($query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('h.no_pengajuan', 'like', '%'.$v.'%')->orWhere('h.no_pr', 'like', '%'.$v.'%')
            ->orWhere('d.nama', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')->orWhere('h.project_name', 'like', '%'.$v.'%')));
    }

    /** Urgent dulu; menunggu, ditolak, lalu disetujui; yang belum ber-PR; terbaru (urutan tetap, parameter order DataTables diabaikan). */
    private function order($query): void
    {
        $query->orderByRaw("CASE WHEN h.tingkat_pr = 'urgent' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN h.tolak_management_by IS NOT NULL OR h.tolak_finance_by IS NOT NULL THEN 1 WHEN h.app_management_by IS NOT NULL THEN 2 ELSE 0 END')
            ->orderByRaw('CASE WHEN h.no_pr IS NULL THEN 0 ELSE 1 END')->orderByDesc('h.id');
    }

    private function decorate($rows)
    {
        $manage = Gate::allows('menu', ['pr_departemen', 'Manage']);
        $close = Gate::allows('menu', ['pr_departemen', 'Delete']);
        $rows->through(function ($r) use ($manage, $close) {
            $r->status = PrDepartemen::status($r);
            $r->status_label = PrDepartemen::LABEL[$r->status];
            $r->progress = PrDepartemen::progress($r);
            $r->own = PrDepartemen::own($r);
            $r->can_edit = $manage && PrDepartemen::editable($r) && ($r->own || PrDepartemen::superadmin());
            $r->can_close = $close && PrMetode::code($r->metode_pembelian) === null;

            return $r;
        });

        return $rows;
    }

    public function index(Request $r)
    {
        Gate::authorize('menu', ['pr_departemen', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = $this->base();
            if (! PrDepartemen::superadmin()) {
                $q->where('h.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            $this->search($q, $f['q'] ?? null);
            $this->order($q);

            return ServerDataTable::result($r, $this->decorate(ServerDataTable::page($r, $q, array_fill(0, 9, null), 'h.id')));
        }

        return Inertia::render('PrDepartemen/Index', ['filters' => $f, 'canAdd' => Gate::allows('menu', ['pr_departemen', 'Add'])]);
    }

    /** Antrean approval. Finance: belum diproses Finance. Management: sudah disetujui Finance. Keduanya: belum ditolak, belum ber-PR, belum ditutup. */
    public function queue(Request $r, string $tahap)
    {
        Gate::authorize('menu', ["approval_pr_dept_{$tahap}", 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = $this->base()->whereNull('h.tolak_finance_by')->whereNull('h.tolak_management_by')->whereNull('h.no_pr');
            $tahap === 'finance' ? $q->whereNull('h.app_finance_by') : $q->whereNotNull('h.app_finance_by');
            ServerDataTable::scope($r, $q);
            $this->search($q, $f['q'] ?? null);
            $q->orderByRaw("CASE WHEN h.tingkat_pr = 'urgent' THEN 0 ELSE 1 END")->orderByDesc('h.id');

            return ServerDataTable::result($r, $this->decorate(ServerDataTable::page($r, $q, array_fill(0, 9, null), 'h.id')));
        }

        return Inertia::render('PrDepartemen/Antrean', ['tahap' => $tahap, 'filters' => $f, 'canApprove' => Gate::allows('menu', ["approval_pr_dept_{$tahap}", 'Approve'])]);
    }

    private function options(): array
    {
        return ['departemen' => PrDepartemen::departemen(), 'satuan' => PrDepartemen::satuan(), 'coa' => PrDepartemen::coa(),
            'lockedDepartemen' => PrDepartemen::superadmin() ? null : PrDepartemen::userDepartemen(), 'today' => today()->toDateString()];
    }

    public function create()
    {
        Gate::authorize('menu', ['pr_departemen', 'Add']);

        return Inertia::render('PrDepartemen/Form', $this->options() + ['pr' => null, 'items' => [], 'lampiran' => []]);
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', ['pr_departemen', 'Manage']);
        $pr = PrDepartemen::find($id);
        abort_unless(PrDepartemen::own($pr) || PrDepartemen::superadmin(), 403);
        abort_unless(PrDepartemen::editable($pr), 422, 'PR dengan status '.PrDepartemen::LABEL[PrDepartemen::status($pr)].' tidak dapat diedit.');
        $items = DB::table('pr_departemen_detail')->where('id_pr_departemen', $id)->orderBy('id')
            ->get(['nm_barang', 'spec', 'qty', 'id_satuan', 'id_coa', 'harga', 'tanggal', 'keterangan']);

        return Inertia::render('PrDepartemen/Form', $this->options() + ['pr' => $pr, 'items' => $items,
            'lampiran' => DB::table('pr_departemen_lampiran')->where('id_pr_departemen', $id)->orderBy('id')->get(['id', 'nama_file'])]);
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'id_departemen' => 'required|integer', 'project_name' => 'required|string|max:100', 'tingkat_pr' => ['required', Rule::in(['normal', 'urgent'])],
            'bank_name' => 'nullable|string|max:100', 'bank_account_no' => 'nullable|string|max:50', 'bank_account_name' => 'nullable|string|max:100',
            'items' => 'required|array', 'lampiran' => 'nullable|array|max:20', 'keep_lampiran' => 'nullable|array', 'keep_lampiran.*' => 'integer',
        ], ['items.required' => 'Item barang harus diisi minimal 1 item sebelum menyimpan.', 'project_name.required' => 'Keterangan PR wajib diisi.', 'id_departemen.required' => 'Departemen wajib dipilih.']);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', ['pr_departemen', 'Add']);
        $row = PrDepartemen::save($this->validated($r), $r->file('lampiran') ?? [], [], null);

        return redirect('/pr-departemen')->with('success', 'PR Departemen '.$row->no_pengajuan.' tersimpan dan menunggu approval Finance.');
    }

    public function update(Request $r, int $id)
    {
        Gate::authorize('menu', ['pr_departemen', 'Manage']);
        $data = $this->validated($r);
        $row = PrDepartemen::save($data, $r->file('lampiran') ?? [], array_map('intval', $data['keep_lampiran'] ?? []), $id);

        return redirect('/pr-departemen')->with('success', 'PR Departemen '.$row->no_pengajuan.' diperbarui dan kembali menunggu approval Finance.');
    }

    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', ['pr_departemen', 'View']) || PrDepartemen::approver(), 403);
        $pr = PrDepartemen::find($id);
        $items = DB::table('pr_departemen_detail as i')->leftJoin('ms_satuan as s', 's.id', '=', 'i.id_satuan')->where('i.id_pr_departemen', $id)->orderBy('i.id')
            ->get(['i.id', 'i.nm_barang', 'i.spec', 'i.qty', 'i.harga', 'i.qty_rev', 'i.harga_rev', 'i.id_coa', 'i.tanggal', 'i.keterangan', 's.code as satuan']);
        $coa = PrDepartemen::coaLabels($items->pluck('id_coa')->unique()->all());
        $items->transform(function ($i) use ($coa) {
            $i->coa = $coa[(int) $i->id_coa] ?? (string) $i->id_coa;

            return $i;
        });
        $ids = array_values(array_filter([$pr->created_by, $pr->app_finance_by, $pr->tolak_finance_by, $pr->app_management_by, $pr->tolak_management_by, $pr->closed_by]));
        $status = PrDepartemen::status($pr);
        $own = PrDepartemen::own($pr);
        $pr->departemen = DB::table('ms_departemen')->where('id', $pr->id_departemen)->value('nama');

        return Inertia::render('PrDepartemen/Show', [
            'pr' => $pr, 'items' => $items, 'status' => $status, 'statusLabel' => PrDepartemen::LABEL[$status], 'progress' => PrDepartemen::progress($pr),
            'people' => DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user'),
            'lampiran' => DB::table('pr_departemen_lampiran')->where('id_pr_departemen', $id)->orderBy('id')->get(['id', 'nama_file']),
            'can' => ['edit' => Gate::allows('menu', ['pr_departemen', 'Manage']) && PrDepartemen::editable($pr) && ($own || PrDepartemen::superadmin()),
                'close' => Gate::allows('menu', ['pr_departemen', 'Delete']) && $status !== 'ditutup' && PrMetode::code($pr->metode_pembelian ?? null) === null,
                'finance' => $status === 'menunggu_finance' && Gate::allows('menu', ['approval_pr_dept_finance', 'Approve']),
                'management' => $status === 'menunggu_management' && Gate::allows('menu', ['approval_pr_dept_management', 'Approve']) && (! $own || PrDepartemen::superadmin())],
        ]);
    }

    public function decide(Request $r, int $id, string $tahap, string $aksi)
    {
        Gate::authorize('menu', ["approval_pr_dept_{$tahap}", 'Approve']);
        $in = $r->validate(['items' => 'nullable|array', 'items.*.id' => 'required|integer', 'items.*.qty' => 'required', 'items.*.harga' => 'required',
            'catatan' => 'nullable|string|max:2000', 'alasan' => 'nullable|string|max:2000']);
        $row = PrDepartemen::decide($id, $tahap, $aksi, $in);
        $message = $aksi === 'setuju'
            ? ($tahap === 'finance' ? 'PR '.$row->no_pengajuan.' disetujui Finance dan menunggu Management.' : 'PR disetujui. Nomor PR '.$row->no_pr.' terbit.')
            : 'PR '.$row->no_pengajuan.' ditolak.';

        return redirect("/pr-departemen/approval/{$tahap}")->with('success', $message);
    }

    public function close(Request $r, int $id)
    {
        Gate::authorize('menu', ['pr_departemen', 'Delete']);
        $data = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan closing wajib diisi.']);
        $row = PrDepartemen::close($id, $data['alasan']);

        return redirect('/pr-departemen')->with('success', 'PR '.($row->no_pr ?? $row->no_pengajuan).' ditutup.');
    }

    public function print(int $id)
    {
        abort_unless(Gate::allows('menu', ['pr_departemen', 'View']) || PrDepartemen::approver(), 403);
        $pr = PrDepartemen::find($id);
        $pdf = PrDepartemenPdf::make($pr);
        write_log('PR Departemen', 'Cetak', 'Cetak PR Departemen '.($pr->no_pr ?? $pr->no_pengajuan), null, 'pr_departemen', $id, $pr->no_pr ?? $pr->no_pengajuan);

        return QuotationPdf::response($pdf, 'PR-Departemen-'.($pr->no_pr ?? $pr->no_pengajuan).'.pdf');
    }
}
