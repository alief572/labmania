<?php

namespace App\Http\Controllers;

use App\Support\ExpensePdf;
use App\Support\ExpenseReports;
use App\Support\Expenses;
use App\Support\Permissions;
use App\Support\QuotationFiles;
use App\Support\QuotationPdf;
use App\Support\Sales;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ExpenseController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('menu', ['pengajuan_biaya', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['tab' => 'nullable|in:program,pengajuan', 'q' => 'nullable|string|max:100', 'jenis' => 'nullable|in:public,b2b,kasbon,direct_payment', 'status' => 'nullable|in:menunggu,disetujui,paid,ditolak,batal']);
        $base = DB::table('penjualan_program as p')->where('p.status', 'final');
        Expenses::scope($base);
        $counts = ['program' => (clone $base)->count(), 'pengajuan' => (clone $base)->join('pengajuan_biaya as h', 'h.id_penjualan', '=', 'p.id')->count()];
        $done = ($f['tab'] ?? 'program') === 'pengajuan';
        if ($r->route('datatable')) {
            $total = clone $base;
            if ($done) {
                $total->join('pengajuan_biaya as h', 'h.id_penjualan', '=', 'p.id');
            }
            ServerDataTable::scope($r, $total);
        }
        if ($done) {
            $base->join('pengajuan_biaya as h', 'h.id_penjualan', '=', 'p.id')->join('users as u', 'u.id_user', '=', 'h.request_by')->leftJoin('expense_report as er', 'er.id_pengajuan', '=', 'h.id');
            $base->when($f['jenis'] ?? null, fn ($q, $v) => $q->where('h.jenis', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('h.status', $v));
        } else {
            $base->when($f['jenis'] ?? null, fn ($q, $v) => $q->where('p.jenis', $v));
        }
        if (($f['q'] ?? '') !== '') {
            $v = '%'.$f['q'].'%';
            $base->where(function ($w) use ($v, $done) {
                $w->where('p.nomor', 'like', $v)->orWhereExists(fn ($z) => $z->selectRaw('1')->from('master_program as m')->join('paket_produk as k', 'k.id', '=', 'm.id_paket_produk')->whereColumn('m.id', 'p.id_master_program')->where('k.judul', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('master_customer as c')->whereColumn('c.id_customer', 'p.id_customer')->where('c.name_customer', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('quotation as q')->join('ms_user_karyawan as s', 's.id', '=', 'q.id_sales')->whereColumn('q.id_penjualan', 'p.id')->where('q.status', 'deal')->where('s.nama', 'like', $v))
                    ->orWhereExists(fn ($z) => $z->selectRaw('1')->from('ms_trainer as t')->whereColumn('t.id', 'p.id_trainer')->where('t.nama', 'like', $v));
                if ($done) {
                    $w->orWhere('h.nomor', 'like', $v)->orWhere('h.deskripsi', 'like', $v)->orWhere('u.nm_lengkap', 'like', $v);
                }
            });
        }
        $rows = $base->select($done ? ['h.id', 'h.nomor', 'h.id_penjualan', 'h.request_by', 'er.id as id_expense_report', 'er.status as status_expense_report', 'h.jenis', 'h.tipe_biaya', 'h.deskripsi', 'h.total', 'h.nominal_overbudget', 'h.status', 'h.tanggal', 'h.tgl_dibutuhkan', 'u.nm_lengkap as pengaju', 'p.closed_date', 'p.id_master_program', 'p.nomor as program_nomor'] : ['p.*'])
            ->when($done, fn ($q) => $q->orderByDesc('h.id'), fn ($q) => $q->orderBy('p.tgl_mulai'))->pipe(fn ($builder) => ServerDataTable::page($r, $builder, ($done ? [null, 'h.nomor', 'p.nomor', 'h.deskripsi', 'h.total', 'u.nm_lengkap', 'h.status', null] : [null, 'p.nomor', null, null, null, null]), $done ? 'h.id' : 'p.id'));
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());
        $budgets = $done ? [] : Expenses::budgets($rows->pluck('id')->all());
        $rows->through(function ($x) use ($done, $titles, $budgets) {
            $x->judul = $titles[$x->id_master_program] ?? '';
            if ($done) {
                $x->label_expense_report = ExpenseReports::LABEL[$x->status_expense_report] ?? null;
                $x->own = (int) $x->request_by === (int) Auth::id();
                $x->canCancel = $x->own && $x->status === 'menunggu' && Gate::allows('menu', ['pengajuan_biaya', 'Add']);
                $x->canRevise = ! $x->closed_date && Expenses::mayRevise($x);
            }
            if (! $done) {
                $x->nomor = Sales::display($x);
                $x->budget = $budgets[$x->id];
                $x->waiting = DB::table('pengajuan_biaya')->where('id_penjualan', $x->id)->where('status', 'menunggu')->count();
                $x->pengajuan_count = DB::table('pengajuan_biaya')->where('id_penjualan', $x->id)->where('status', '!=', 'batal')->count();
                $x->tim = $this->team($x);
            }

            return $x;
        });

        $props = ['rows' => $rows, 'filters' => $f, 'counts' => $counts, 'tab' => $done ? 'pengajuan' : 'program'];
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $props['rows'], collect($props)->except('rows')->all());
        }

        return Inertia::render('Expenses/Index', $props);
    }

    private function team(object $p): array
    {
        return ['sales' => DB::table('quotation as q')->join('ms_user_karyawan as s', 's.id', '=', 'q.id_sales')->where('q.id_penjualan', $p->id)->where('q.status', 'deal')->distinct()->pluck('s.nama'),
            'trainer' => DB::table('ms_trainer')->where('id', $p->id_trainer)->value('nama'),
            'company' => $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->value('name_customer') : 'Public'];
    }

    public function program(Request $r, int $id)
    {
        $p = Expenses::access($id);
        if ($r->route('datatable')) {
            ServerDataTable::prepare($r);
            $f = $r->validate(['q' => 'nullable|string|max:100', 'kategori' => 'required|in:fixed,variable']);
            $query = DB::table('pengajuan_biaya as h')->join('users as u', 'u.id_user', '=', 'h.request_by')->where('h.id_penjualan', $id)->where('h.tipe_biaya', $f['kategori']);
            ServerDataTable::scope($r, $query);
            if (($f['q'] ?? '') !== '') {
                $like = '%'.$f['q'].'%';
                $query->where(fn ($w) => $w->where('h.nomor', 'like', $like)->orWhere('h.deskripsi', 'like', $like)->orWhere('u.nm_lengkap', 'like', $like));
            }
            $query->select('h.id', 'h.nomor', 'h.request_by', 'h.total', 'h.nominal_overbudget', 'h.status', 'h.tanggal', 'h.tgl_dibutuhkan', 'u.nm_lengkap as pengaju', 'h.deskripsi', 'h.jenis')->orderByDesc('h.id');
            // Gear baris mengikuti mockup rowGear: Batalkan hanya untuk pengaju saat Waiting Approval (aturan sama dengan show()->canCancel).
            $canAdd = Gate::allows('menu', ['pengajuan_biaya', 'Add']);
            $rows = ServerDataTable::page($r, $query, [null, 'h.nomor', 'h.deskripsi', 'h.total', 'h.jenis', 'u.nm_lengkap', 'h.status', 'h.tanggal', 'h.tgl_dibutuhkan', null], 'h.id');
            $rows->through(function ($x) use ($canAdd) {
                $x->canCancel = $canAdd && $x->status === 'menunggu' && (int) $x->request_by === (int) Auth::id();
                $x->canRevise = Expenses::mayRevise($x);
                unset($x->request_by);

                return $x;
            });

            return ServerDataTable::result($r, $rows);
        }
        $p->judul = Sales::title($p->id_master_program);
        $p->nomor = Sales::display($p);
        $p->tim = $this->team($p);
        $category = $r->validate(['kategori' => 'nullable|in:fixed,variable'])['kategori'] ?? 'fixed';
        $creating = $r->validate(['buat' => 'nullable|in:pengajuan'])['buat'] ?? null;
        if ($creating) {
            Expenses::access($id, 'Add');
            Sales::open($p);
        }
        $revision = null;
        $revisionId = $creating ? ($r->validate(['revisi' => 'nullable|integer'])['revisi'] ?? null) : null;
        if ($revisionId) {
            $h = DB::table('pengajuan_biaya')->where('id', $revisionId)->where('id_penjualan', $id)->first() ?? abort(404);
            abort_unless(Expenses::mayRevise($h), 403);
            $category = $h->tipe_biaya;
            $revision = ['header' => $h, 'details' => DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $h->id)->orderBy('id')->get(['id_penjualan_biaya', 'item', 'qty', 'harga']),
                'files' => DB::table('pengajuan_biaya_lampiran')->where('id_pengajuan', $h->id)->get(['id', 'nama_file'])];
        }
        $query = DB::table('penjualan_program as p')->where('p.id', $id);
        Expenses::team($query);
        $inTeam = Expenses::role('Direktur') || $query->exists();
        $lastAccount = DB::table('pengajuan_biaya')->where('request_by', Auth::id())->where('jenis', 'kasbon')->orderByDesc('id')->first(['bank', 'no_rekening', 'nama_rekening']);

        return Inertia::render('Expenses/Program', ['program' => $p, 'category' => $category, 'budget' => Expenses::budget($id, $category), 'budgets' => Expenses::budgets([$id])[$id],
            'canAdd' => ! $p->closed_date && Gate::allows('menu', ['pengajuan_biaya', 'Add']), 'notTeam' => ! $inTeam, 'lastAccount' => $lastAccount, 'creating' => $creating, 'revision' => $revision,
            'requestBy' => $revision ? DB::table('users')->where('id_user', $revision['header']->request_by)->value('nm_lengkap') : Auth::user()->nm_lengkap, 'today' => today()->toDateString()]);
    }

    public function store(Request $r, int $id)
    {
        Expenses::access($id, 'Add');

        return $this->submit($r, $id);
    }

    /** Edit pengajuan Ditolak lalu ajukan ulang untuk approval. */
    public function resubmit(Request $r, int $id)
    {
        $h = DB::table('pengajuan_biaya')->where('id', $id)->first() ?? abort(404);
        Expenses::access($h->id_penjualan, 'Add');

        return $this->submit($r, $h->id_penjualan, $h);
    }

    private function submit(Request $r, int $program, ?object $old = null)
    {
        if ($old) {
            // Jenis dan kategori tidak dapat diganti saat diajukan ulang (nomor tetap).
            $r->merge(['jenis' => $old->jenis, 'tipe_biaya' => $old->tipe_biaya]);
        }
        // Nominal overbudget dihitung server; klien hanya mengirim alasan, yang wajib bila kelebihan ada (PB-FR-12, maks. 300 karakter).
        $data = $r->validate(['tipe_biaya' => 'required|in:fixed,variable', 'items' => 'required|array|min:1|max:100', 'items.*.key' => 'nullable|string|max:30', 'items.*.item' => 'nullable|string|max:150',
            'items.*.qty' => ['required', 'regex:/^[0-9]{1,8}(\.[0-9]{1,2})?$/'], 'items.*.harga' => ['required', 'regex:/^[0-9]{1,13}(\.[0-9]{1,2})?$/'],
            'alasan_overbudget' => 'nullable|string|max:300', 'jenis' => 'required|in:kasbon,direct_payment', 'deskripsi' => 'required|string|max:2000', 'bank' => 'required|string|max:50',
            'no_rekening' => ['required', 'regex:/^[0-9 -]{3,30}$/'], 'nama_rekening' => 'required|string|max:100', 'bukti' => [$old ? 'nullable' : 'required_if:jenis,direct_payment', 'array', 'max:10'], 'bukti.*' => 'file|max:5120|mimes:pdf,jpg,jpeg,png',
            'hapus_lampiran' => 'nullable|array|max:10', 'hapus_lampiran.*' => 'integer', 'tgl_dibutuhkan' => 'required|date_format:Y-m-d|after_or_equal:today'],
            ['tgl_dibutuhkan.required' => 'Tanggal Dibutuhkan wajib diisi.', 'tgl_dibutuhkan.date_format' => 'Tanggal Dibutuhkan tidak valid.', 'tgl_dibutuhkan.after_or_equal' => 'Tanggal Dibutuhkan tidak boleh sebelum hari ini.']);
        unset($data['bukti']);
        $files = [];
        try {
            foreach ($r->file('bukti') ?? [] as $file) {
                $files[] = QuotationFiles::store($file, false, 'uploads/pengajuan_biaya/');
            }
            $newId = Expenses::save($program, $data, $files, $old?->id);
        } catch (\Throwable $e) {
            QuotationFiles::discard($files);
            throw $e;
        }

        // Kembali ke biaya program pada kategori yang diajukan (mockup: go('pbProg') setelah Ajukan).
        $nomor = DB::table('pengajuan_biaya')->where('id', $newId)->value('nomor');

        return redirect('/pengajuan-biaya/program/'.$program.'?kategori='.$data['tipe_biaya'])->with('success', 'Pengajuan '.$nomor.($old ? ' diajukan ulang' : ' tersimpan').', menunggu approval.');
    }

    /** Lihat pengajuan: modal di daftar (?modal=1, JSON) seperti mockup pbView; halaman penuh tetap untuk tautan langsung. */
    public function show(Request $r, int $id)
    {
        $h = DB::table('pengajuan_biaya')->where('id', $id)->first() ?? abort(404);
        // Approver tetap membutuhkan hak lihat Approval serta cakupan program.
        $approvalView = ! Gate::allows('menu', ['pengajuan_biaya', 'View']) && Gate::allows('menu', ['approval_pengajuan_biaya', 'View']);
        $p = Expenses::access($h->id_penjualan, 'View', $approvalView);
        $p->judul = Sales::title($p->id_master_program);
        $h->pengaju = DB::table('users')->where('id_user', $h->request_by)->value('nm_lengkap');

        $props = ['header' => $h, 'program' => $p, 'details' => DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $id)->get(),
            'files' => DB::table('pengajuan_biaya_lampiran')->where('id_pengajuan', $id)->get(['id', 'nama_file']), 'budget' => Expenses::budget($p->id, $h->tipe_biaya),
            'history' => DB::table('logs as l')->leftJoin('users as u', 'u.id_user', '=', 'l.created_by')->where('l.ref_table', 'pengajuan_biaya')->where('l.ref_id', $id)
                ->orderBy('l.id')->get(['l.action', 'l.description', 'l.created_date', 'u.nm_lengkap as oleh']),
            'canApprove' => (Permissions::superadmin(Auth::user()) || Expenses::role('Direktur')) && Gate::allows('menu', ['approval_pengajuan_biaya', 'Approve']) && Expenses::mayProcessOwn((int) $h->request_by),
            'canCancel' => (int) $h->request_by === (int) Auth::id() && Gate::allows('menu', ['pengajuan_biaya', 'Add']), 'canPay' => Gate::allows('menu', ['pengajuan_biaya', 'Manage']) && ! Expenses::paidViaRequestPayment(),
            'canPrint' => in_array($h->status, ['disetujui', 'paid'], true) && Gate::allows('menu', ['pengajuan_biaya', 'View'])];

        return $r->boolean('modal') ? response()->json($props) : Inertia::render('Expenses/Show', $props);
    }

    /** Print Pengajuan (PB-FR-24, PB-NFR-09): hanya pengajuan yang sudah disetujui; hak dan cakupan diperiksa seperti Lihat; setiap cetak dicatat. */
    public function print(int $id)
    {
        $h = DB::table('pengajuan_biaya')->where('id', $id)->first() ?? abort(404);
        // Pengguna Request Payment/Record/Payment boleh mencetak dokumen yang mereka proses, tanpa hak menu Pengajuan Biaya (pola cetak sumber lain).
        if (! \App\Support\RpSources::viewer()) {
            Gate::authorize('menu', ['pengajuan_biaya', 'View']);
            Expenses::access($h->id_penjualan, 'View');
        }
        abort_unless(in_array($h->status, ['disetujui', 'paid'], true), 422, 'Hanya pengajuan yang sudah disetujui yang dapat dicetak.');
        $pdf = ExpensePdf::make($h);
        write_log('Pengajuan Biaya', 'Cetak', 'Cetak '.$h->nomor, ['sub_module' => 'Pengajuan'], 'pengajuan_biaya', $id, $h->nomor);

        return QuotationPdf::response($pdf, 'Pengajuan-'.str_replace('/', '-', $h->nomor).'.pdf');
    }

    public function process(Request $r, int $id, string $action)
    {
        $data = $r->validate(['alasan_tolak' => 'required_if:action,tolak|nullable|string|max:2000', 'paid_date' => 'nullable|date_format:Y-m-d', 'paid_keterangan' => 'nullable|string|max:150', 'bukti' => 'nullable|array|max:10', 'bukti.*' => 'file|max:5120|mimes:pdf,jpg,jpeg,png']);
        if ($action === 'tolak') {
            $data = $r->validate(['alasan_tolak' => 'required|string|max:2000']);
        }
        if ($action === 'paid') {
            $data += $r->validate(['paid_date' => 'required|date_format:Y-m-d']);
        }
        $files = [];
        try {
            if ($action === 'paid') {
                foreach ($r->file('bukti') ?? [] as $f) {
                    $files[] = QuotationFiles::store($f, false, 'uploads/pengajuan_biaya/');
                }
            }
            Expenses::transition($id, $action, $data, $files);
        } catch (\Throwable $e) {
            QuotationFiles::discard($files);
            throw $e;
        }

        return back()->with('success', 'Status pengajuan diperbarui.');
    }

    /** Approval Pengajuan (PB-FR-14): satu daftar pengajuan Menunggu Approval; overbudget ikut bertanda di dalam pengajuan [OBM]. */
    public function approval(Request $r)
    {
        Gate::authorize('menu', ['approval_pengajuan_biaya', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        $q = DB::table('pengajuan_biaya as h')->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')
            ->join('users as u', 'u.id_user', '=', 'h.request_by')->where('h.status', 'menunggu')->where('p.status', 'final');
        Expenses::scope($q);
        $counts = ['pengajuan' => (clone $q)->count()];
        ServerDataTable::scope($r, $q);
        $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('h.nomor', 'like', '%'.$v.'%')->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('h.deskripsi', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
        $canApprove = (Permissions::superadmin(Auth::user()) || Expenses::role('Direktur')) && Gate::allows('menu', ['approval_pengajuan_biaya', 'Approve']);
        $rows = $q->select('h.id', 'h.nomor', 'h.request_by', 'h.total', 'h.nominal_overbudget', 'h.alasan_overbudget', 'h.tanggal', 'h.tgl_dibutuhkan', 'h.tipe_biaya', 'h.deskripsi', 'h.jenis', 'p.id_master_program', 'p.jenis as jenis_program', 'p.nomor as program_nomor', 'u.nm_lengkap as pengaju')
            ->orderByDesc('h.id')->pipe(fn ($builder) => ServerDataTable::page($r, $builder, [null, 'h.nomor', 'p.nomor', 'h.tipe_biaya', 'h.deskripsi', 'h.total', 'u.nm_lengkap', null], 'h.id'));
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());
        $rows->through(function ($row) use ($canApprove, $titles) {
            $row->judul = $titles[$row->id_master_program] ?? '';
            $row->canApprove = $canApprove && Expenses::mayProcessOwn((int) $row->request_by);

            return $row;
        });
        $props = ['rows' => $rows, 'filters' => $f, 'counts' => $counts, 'canApprove' => $canApprove];
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $rows, collect($props)->except('rows')->all());
        }

        return Inertia::render('Expenses/Approval', $props);
    }
}
