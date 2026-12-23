<?php

namespace App\Http\Controllers;

use App\Support\ExpenseLap;
use App\Support\ExpenseLapReturn;
use App\Support\ExpensePajak;
use App\Support\ExpenseReports;
use App\Support\Expenses;
use App\Support\Permissions;
use App\Support\QuotationFiles;
use App\Support\MonitoringBudget;
use App\Support\Sales;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Expense Report Kasbon (ER-FR-01 – ER-FR-16): halaman, form, approval Finance, pengembalian, verifikasi, dan reimburse. */
class ExpenseReportController extends Controller
{
    private function base(string $tab = 'laporan')
    {
        $q = DB::table('expense_report as r')->join('pengajuan_biaya as k', 'k.id', '=', 'r.id_pengajuan')->join('penjualan_program as p', 'p.id', '=', 'k.id_penjualan')
            ->join('users as u', 'u.id_user', '=', 'r.request_by')->leftJoin('users as a', 'a.id_user', '=', 'r.approved_by');
        ExpenseReports::scope($q);
        if ($tab === 'pengembalian') {
            $q->where('r.tipe', 'lebih_kasbon')->whereIn('r.status', ['menunggu_pengembalian', 'menunggu_verifikasi', 'selesai']);
        } elseif ($tab === 'reimburse') {
            $q->where('r.tipe', 'lebih_expense')->whereIn('r.status', ['menunggu_reimburse', 'selesai']);
        }

        return $q;
    }

    private function select($q)
    {
        return $q->select('r.id', 'r.id_pengajuan', 'r.nomor', 'r.tanggal', 'r.keterangan', 'r.alasan_tolak', 'r.total_kasbon', 'r.total_realisasi', 'r.selisih', 'r.tipe', 'r.status', 'r.request_by', 'r.approved_date', 'r.catatan_verifikasi',
            'r.kembali_upload_date', 'r.reimburse_date', 'r.reimburse_keterangan', 'k.nomor as nomor_kasbon', 'k.tipe_biaya', 'p.id as id_penjualan', 'p.nomor as program_nomor', 'p.jenis as jenis_program', 'p.id_master_program',
            'u.nm_lengkap as pemohon', 'a.nm_lengkap as approver', 'p.tgl_selesai as program_selesai');
    }

    private function decorate($rows)
    {
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());
        $rows->through(function ($r) use ($titles) {
            $r->judul = $titles[$r->id_master_program] ?? '';
            $r->status_label = ExpenseReports::LABEL[$r->status];
            $r->own = (int) $r->request_by === (int) Auth::id();
            $r->terlambat = MonitoringBudget::terlambat($r->program_selesai, $r->tanggal);

            return $r;
        });

        return $rows;
    }

    public function index(Request $r)
    {
        ExpenseReports::authorizeView();
        ServerDataTable::prepare($r);
        $f = $r->validate(['tab' => 'nullable|in:laporan,pengembalian,reimburse', 'q' => 'nullable|string|max:100', 'status' => 'nullable|in:menunggu,ditolak,menunggu_pengembalian,menunggu_verifikasi,menunggu_reimburse,selesai']);
        $tab = $f['tab'] ?? 'laporan';
        $counts = ['laporan' => $this->base()->count(), 'pengembalian' => (clone $this->base('pengembalian'))->where('r.status', 'menunggu_pengembalian')->count(),
            'reimburse' => (clone $this->base('reimburse'))->where('r.status', 'menunggu_reimburse')->count()];
        // Tab Pengembalian dan Lebih Expense memakai pil status (ER-FR-09, ER-FR-11); pil pertama terpilih bila belum memilih.
        $pills = ['pengembalian' => ['menunggu_pengembalian', 'menunggu_verifikasi', 'selesai'], 'reimburse' => ['menunggu_reimburse', 'selesai']][$tab] ?? [];
        if ($pills) {
            $f['status'] = in_array($f['status'] ?? null, $pills, true) ? $f['status'] : $pills[0];
            $perStatus = $this->base($tab)->groupBy('r.status')->select('r.status', DB::raw('COUNT(*) as n'))->pluck('n', 'status');
            foreach ($pills as $status) {
                $counts[$tab.'_'.$status] = (int) ($perStatus[$status] ?? 0);
            }
        }
        if ($r->route('datatable')) {
            $q = $this->base($tab);
            ServerDataTable::scope($r, $q);
            $q->when($f['status'] ?? null, fn ($w, $v) => $w->where('r.status', $v));
            $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('r.nomor', 'like', '%'.$v.'%')->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('k.nomor', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')->orWhere('r.keterangan', 'like', '%'.$v.'%')));
            $rows = $this->decorate($this->select($q)->orderByDesc('r.id')->pipe(fn ($b) => ServerDataTable::page($r, $b, [null, 'r.nomor', 'r.tanggal', 'p.nomor', 'k.nomor', 'u.nm_lengkap', 'r.total_realisasi', 'a.nm_lengkap', 'r.approved_date', 'r.keterangan', 'r.status', null], 'r.id')));

            return ServerDataTable::result($r, $rows, ['counts' => $counts]);
        }

        return Inertia::render('ExpenseReport/Index', ['tab' => $tab, 'filters' => $f, 'counts' => $counts, 'canAdd' => Gate::allows('menu', ['expense_report', 'Add']), 'canPay' => Gate::allows('menu', ['expense_report', 'Manage'])]);
    }

    /** Kasbon Paid milik pemohon yang belum punya laporan, atau laporannya Ditolak (siap dibuat/direvisi). */
    private function kasbonQuery()
    {
        $q = DB::table('pengajuan_biaya as k')->join('penjualan_program as p', 'p.id', '=', 'k.id_penjualan')->where('k.jenis', 'kasbon')->where('k.status', 'paid')->where('p.status', 'final');
        if (! Permissions::superadmin(Auth::user())) {
            $q->where('k.request_by', Auth::id());
        }

        return $q;
    }

    private function team(object $p): array
    {
        return ['sales' => DB::table('quotation as q')->join('ms_user_karyawan as s', 's.id', '=', 'q.id_sales')->where('q.id_penjualan', $p->id)->where('q.status', 'deal')->distinct()->pluck('s.nama'),
            'trainer' => DB::table('ms_trainer')->where('id', $p->id_trainer)->value('nama'), 'company' => $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->value('name_customer') : 'Public'];
    }

    /** Tambah Expense Report, langkah 1: Pilih Program (ER-FR-03). */
    public function create(Request $r)
    {
        Gate::authorize('menu', ['expense_report', 'Add']);
        ServerDataTable::prepare($r);
        // Semua kolom p ikut GROUP BY: MariaDB menolak kolom di luar GROUP BY (error 1055) walau p.id primary key.
        $cols = ['p.id', 'p.nomor', 'p.jenis', 'p.id_master_program', 'p.id_customer', 'p.id_trainer', 'p.tgl_mulai', 'p.tgl_selesai'];
        $q = $this->kasbonQuery()->leftJoin('expense_report as r', 'r.id_pengajuan', '=', 'k.id')
            ->groupBy($cols)->select([...$cols, DB::raw('SUM(CASE WHEN r.id IS NULL THEN 1 ELSE 0 END) as kasbon_baru')]);
        $q->when($r->input('q'), fn ($w, $v) => $w->where('p.nomor', 'like', '%'.$v.'%'));
        $rows = $q->orderByDesc('p.id')->pipe(fn ($b) => ServerDataTable::page($r, $b, [null, 'p.nomor', null, null, 'p.tgl_mulai', null, null], 'p.id'));
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());
        $rows->through(function ($p) use ($titles) {
            $p->judul = $titles[$p->id_master_program] ?? '';
            $p->tim = $this->team($p);

            return $p;
        });
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $rows);
        }

        return Inertia::render('ExpenseReport/Pilih', ['rows' => $rows]);
    }

    /** Langkah 2: Detail Program Kasbon, satu kartu per kategori dengan Budget, On Process, dan daftar kasbon Paid. */
    public function program(int $id)
    {
        Gate::authorize('menu', ['expense_report', 'Add']);
        $p = Sales::program($id);
        abort_unless($p->status === 'final', 404);
        $kasbon = $this->kasbonQuery()->where('p.id', $id)->leftJoin('expense_report as r', 'r.id_pengajuan', '=', 'k.id')->orderBy('k.id')
            ->get(['k.id', 'k.nomor', 'k.deskripsi', 'k.tanggal', 'k.total', 'k.tipe_biaya', 'r.id as id_report', 'r.nomor as nomor_report', 'r.status as status_report']);
        abort_if($kasbon->isEmpty(), 403);
        $budgets = Expenses::budgets([$id])[$id];
        $cards = [];
        foreach (['fixed', 'variable'] as $cat) {
            $rows = $kasbon->where('tipe_biaya', $cat)->values()->map(function ($k) use ($p) {
                $k->terlambat = ! $k->id_report && MonitoringBudget::terlambat($p->tgl_selesai, today());
                $k->status = ! $k->id_report ? 'New' : ($k->status_report === 'menunggu' ? 'Waiting Approval' : ($k->status_report === 'ditolak' ? 'Rejected' : 'Approved'));

                return $k;
            });
            $cards[$cat] = ['budget' => $budgets[$cat]['budget'], 'on_process' => (string) $rows->where('status', 'Waiting Approval')->sum('total'), 'rows' => $rows];
        }
        $p->judul = Sales::title($p->id_master_program);
        $p->tim = $this->team($p);
        // Mockup erInfo: Lokasi / Alamat ditambah alamat customer B2B.
        $p->alamat_customer = $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->value('address_office') : null;

        return Inertia::render('ExpenseReport/Detail', ['program' => $p, 'cards' => $cards]);
    }

    private function formProps(object $kasbon, ?object $report): array
    {
        $p = Sales::program((int) $kasbon->id_penjualan);
        $p->judul = Sales::title($p->id_master_program);
        $p->tim = $this->team($p);
        $real = $report ? collect(ExpenseReports::details($report->id))->keyBy('id_pengajuan_detail') : collect();
        // Preview jurnal di form memakai akun yang sama dengan jurnal server (ExpenseReports::journal).
        $coa = ExpenseReports::accounts($kasbon);
        $details = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $kasbon->id)->orderBy('id')->get()->map(function ($d) use ($real, $coa) {
            $x = $real->get($d->id);

            return ['id' => $d->id, 'item' => $d->item, 'qty_kasbon' => $d->qty, 'harga_kasbon' => $d->harga, 'total_kasbon' => $d->total,
                'qty' => $x['qty'] ?? $d->qty, 'harga' => $x['harga'] ?? (string) round((float) $d->harga), 'keterangan' => $x['keterangan'] ?? '', 'nota' => $x['nota'] ?? [],
                'tanggal' => $x['tanggal'] ?? null, 'kena_pph' => $x ? (bool) ($x['kena_pph'] ?? false) : null] + $coa['items'][$d->id];
        });
        $kasbon->pengaju = DB::table('users')->where('id_user', $kasbon->request_by)->value('nm_lengkap');

        $p->alamat_customer = $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->value('address_office') : null;
        return ['program' => $p, 'kasbon' => $kasbon, 'details' => $details, 'report' => $report, 'today' => today()->toDateString(), 'coa' => $coa];
    }

    public function form(Request $r, int $kasbonId)
    {
        $kasbon = ExpenseReports::kasbon($kasbonId);
        ExpenseReports::authorizeAuthor($kasbon);
        $report = DB::table('expense_report')->where('id_pengajuan', $kasbonId)->first();
        abort_if($report && $report->status !== 'ditolak', 422, 'Kasbon ini sudah punya Expense Report.');

        // Laporan berpajak hanya dapat direvisi di form yang punya isian PPN/PPh, dari menu mana pun dibuka.
        $pajak = $report && ((float) ($report->ppn ?? 0) > 0 || (float) ($report->pph ?? 0) > 0);

        return Inertia::render($this->fromExpense($r) || $pajak ? 'ExpenseLap/FormProgram' : 'ExpenseReport/Form', $this->formProps($kasbon, $report) + ['pajakSiap' => ExpenseReports::pajakSiap(),
            'akunPajak' => ['ppn' => ExpensePajak::coaPpn(), 'pph21' => ExpensePajak::coaPph('21'), 'pph23' => ExpensePajak::coaPph('23')]]);
    }

    private function fromExpense(Request $r): bool
    {
        return $r->input('asal') === 'expense' && Gate::allows('menu', ['expense_lap', 'View']);
    }

    /** Tab Pengajuan Biaya di popup Tambah Expense Report Input Expense (ESP-FR-02, ESP-FR-03): kasbon Paid yang belum dilaporkan. */
    public function openKasbon()
    {
        Gate::authorize('menu', ['expense_report', 'Add']);
        $rows = $this->kasbonQuery()->leftJoin('users as u', 'u.id_user', '=', 'k.request_by')
            ->whereNotExists(fn ($z) => $z->selectRaw('1')->from('expense_report as r')->whereColumn('r.id_pengajuan', 'k.id'))
            ->orderByDesc('k.tanggal')->orderByDesc('k.id')->limit(ExpenseLap::LIST_LIMIT)
            ->get(['k.id', 'k.nomor', 'k.tanggal', 'k.deskripsi', 'k.total', 'k.tipe_biaya', 'p.nomor as program_nomor', 'p.id_master_program', 'u.nm_lengkap as pengaju']);
        $titles = Sales::titles($rows->pluck('id_master_program')->unique()->all());

        return response()->json(['data' => $rows->map(fn ($k) => ['id' => (int) $k->id, 'nomor' => $k->nomor, 'tanggal' => substr((string) $k->tanggal, 0, 10), 'keperluan' => $k->deskripsi,
            'total' => (string) $k->total, 'program_nomor' => $k->program_nomor, 'program_judul' => $titles[$k->id_master_program] ?? '',
            'kategori' => $k->tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost', 'pengaju' => $k->pengaju])->all()]);
    }

    public function store(Request $r, int $kasbonId)
    {
        $kasbon = ExpenseReports::kasbon($kasbonId);
        ExpenseReports::authorizeAuthor($kasbon);
        $data = $r->validate(['keterangan' => 'required|string|max:2000', 'alasan_selisih' => 'nullable|string|max:2000', 'items' => 'required|array|min:1|max:200', 'items.*.id' => 'required|integer',
            'items.*.qty' => ['required', 'regex:/^[0-9]{1,8}(\.[0-9]{1,2})?$/'], 'items.*.harga' => ['required', 'regex:/^[0-9]{1,15}$/'], 'items.*.keterangan' => 'nullable|string|max:300',
            'ppn' => ['nullable', 'regex:/^[0-9]{1,15}$/'], 'pph' => ['nullable', 'regex:/^[0-9]{1,15}$/'], 'pph_jenis' => 'nullable|in:21,23', 'bank' => 'nullable|string|max:100', 'no_rekening' => 'nullable|string|max:50',
            'nama_rekening' => 'nullable|string|max:100', 'items.*.tanggal' => 'nullable|date_format:Y-m-d', 'items.*.kena_pph' => 'nullable|boolean',
            'bukti' => 'nullable|array|max:200', 'bukti.*' => 'array|max:10', 'bukti.*.*' => 'file|max:2048|mimes:pdf,jpg,jpeg,png'], ['bukti.*.*.max' => 'Bukti nota maksimal 2 MB per berkas.', 'bukti.*.*.mimes' => 'Bukti nota harus JPG, PNG, atau PDF.', 'bukti.*.max' => 'Bukti nota maksimal 10 berkas per item.', 'keterangan.required' => 'Keterangan Laporan wajib diisi.']);
        unset($data['bukti']);
        $files = [];
        try {
            foreach ($r->file('bukti') ?? [] as $detail => $list) {
                foreach ($list as $file) {
                    $files[(int) $detail][] = QuotationFiles::store($file, false, 'uploads/expense_report/');
                }
            }
            $saved = ExpenseReports::save($kasbonId, $data, $files);
        } catch (\Throwable $e) {
            QuotationFiles::discard(collect($files)->flatten(1)->all());
            throw $e;
        }
        QuotationFiles::discard($saved['replaced']);

        $message = 'Laporan tersimpan dan masuk antrean Approval Expense Report (Finance).';
        if ($this->fromExpense($r)) {
            // ESP-FR-07: laporan program belum ada di daftar Input Expense, jadi nomornya dibawa sebagai tautan.
            return redirect('/expense')->with('success', $message)->with('laporan_program', ['id' => $saved['id'], 'nomor' => DB::table('expense_report')->where('id', $saved['id'])->value('nomor')]);
        }

        return redirect('/expense-report')->with('success', $message);
    }

    public function show(int $id)
    {
        ExpenseReports::authorizeView();
        $r = ExpenseReports::find($id);
        $kasbon = DB::table('pengajuan_biaya')->where('id', $r->id_pengajuan)->first();
        $p = Sales::program((int) $kasbon->id_penjualan);
        $p->judul = Sales::title($p->id_master_program);
        $p->tim = $this->team($p);
        $p->alamat_customer = $p->id_customer ? DB::table('master_customer')->where('id_customer', $p->id_customer)->value('address_office') : null;
        $names = DB::table('users')->whereIn('id_user', array_filter([$r->request_by, $r->approved_by, $r->verified_by, $r->reimburse_by]))->pluck('nm_lengkap', 'id_user');
        $r->pemohon = $names[$r->request_by] ?? '';
        $r->approver = $names[$r->approved_by] ?? null;
        $r->verifier = $names[$r->verified_by] ?? null;
        $r->reimburser = $names[$r->reimburse_by] ?? null;
        $own = (int) $r->request_by === (int) Auth::id();
        $history = DB::table('expense_report_riwayat as h')->leftJoin('users as u', 'u.id_user', '=', 'h.oleh')->where('h.id_expense_report', $id)->orderBy('h.id')->get(['h.aksi', 'h.catatan', 'h.waktu', 'u.nm_lengkap as oleh']);
        $return = DB::table('expense_report_lampiran')->where('id_expense_report', $id)->where('jenis', 'bukti_pengembalian')->orderByDesc('id')->get(['id', 'nama_file']);

        return Inertia::render('ExpenseReport/Show', ['report' => $r, 'kasbon' => $kasbon, 'program' => $p, 'details' => ExpenseReports::details($id), 'history' => $history, 'returns' => $return,
            'journal' => ExpenseReports::journal($r, $kasbon), 'labels' => ExpenseReports::LABEL,
            'can' => ['approve' => $r->status === 'menunggu' && ExpenseReports::mayDecideOwn((int) $r->request_by) && Gate::allows('menu', ['approval_expense_report', 'Approve']),
                'revise' => $r->status === 'ditolak' && ($own || Permissions::superadmin(Auth::user())) && Gate::allows('menu', ['expense_report', 'Add']),
                'return' => $r->status === 'menunggu_pengembalian' && ($own || Permissions::superadmin(Auth::user())) && Gate::allows('menu', ['expense_report', 'View']),
                'verify' => $r->status === 'menunggu_verifikasi' && Gate::allows('menu', ['verifikasi_pengembalian_kasbon', 'Manage']),
                'pay' => $r->status === 'menunggu_reimburse' && Gate::allows('menu', ['expense_report', 'Manage'])]]);
    }

    public function decide(Request $r, int $id, string $action)
    {
        if ($action === 'setujui') {
            ExpenseReports::approve($id);
        } else {
            ExpenseReports::reject($id, (string) $r->validate(['alasan_tolak' => 'required|string|max:2000'], ['alasan_tolak.required' => 'Alasan penolakan wajib diisi.'])['alasan_tolak']);
        }
        // Kembali ke daftar Approval dengan pesan sesuai hasil (mockup erDecide: toast lalu go('erAppr')).
        $done = DB::table('expense_report')->where('id', $id)->first(['status', 'selisih']);
        $diff = (float) $done->selisih;
        $rp = fn (float $v) => 'Rp '.number_format(abs($v), 0, ',', '.');
        $message = $done->status === 'ditolak' ? 'Ditolak Finance. Laporan kembali ke pemohon untuk direvisi.'
            : ($diff > 0 ? 'Disetujui Finance. Jurnal disimpan. Piutang '.$rp($diff).' masuk tab Pengembalian Kasbon pemohon.'
            : ($diff < 0 ? 'Disetujui Finance. Hutang expense '.$rp($diff).' masuk tab Lebih Expense.' : 'Disetujui Finance. Jurnal disimpan. Laporan selesai.'));

        return redirect('/expense-report/approval')->with('success', $message);
    }

    /** Halaman Pengembalian Kasbon (pemohon): Harus Dikembalikan, bank tujuan, tanggal, nominal (otomatis), dan bukti transfer balik. */
    public function returnForm(Request $request, int $id)
    {
        Gate::authorize('menu', ['expense_report', 'View']);
        $r = ExpenseReports::find($id);
        abort_unless($r->tipe === 'lebih_kasbon' && $r->status === 'menunggu_pengembalian', 404);
        abort_unless((int) $r->request_by === (int) Auth::id() || Permissions::superadmin(Auth::user()), 403);
        $kasbon = DB::table('pengajuan_biaya')->where('id', $r->id_pengajuan)->first();
        $r->catatan_ditolak = $r->catatan_verifikasi;

        return Inertia::render('ExpenseReport/Pengembalian', ['report' => $r, 'kasbon' => $kasbon, 'program' => Sales::program((int) $kasbon->id_penjualan), 'journal' => ExpenseReports::journal($r, $kasbon), 'today' => today()->toDateString(),
            'banks' => config('labmania.expense_bank'), 'coaPiutang' => ExpenseReports::accounts($kasbon)['piutang_kasbon'], 'company' => config('labmania.expense_coa.company'), 'asal' => $this->fromExpense($request) ? 'expense' : null]);
    }

    public function sendReturn(Request $r, int $id)
    {
        $data = $r->validate(['kembali_bank' => ['required', 'string', Rule::in(array_column(config('labmania.expense_bank'), 'akun'))], 'kembali_tanggal' => 'required|date_format:Y-m-d', 'bukti' => 'required|array|min:1|max:10', 'bukti.*' => 'file|max:2048|mimes:pdf,jpg,jpeg,png'],
            ['bukti.required' => 'Bukti transfer balik wajib diunggah.', 'bukti.max' => 'Bukti maksimal 10 berkas.', 'bukti.*.max' => 'Bukti maksimal 2 MB per berkas.', 'bukti.*.mimes' => 'Bukti harus JPG, PNG, atau PDF.', 'kembali_bank.required' => 'Pilih bank tujuan transfer.', 'kembali_bank.in' => 'Bank tujuan transfer tidak dikenal.']);
        $files = [];
        try {
            foreach ($r->file('bukti') as $file) {
                $files[] = QuotationFiles::store($file, false, 'uploads/expense_report/');
            }
            ExpenseReports::sendReturn($id, $data, $files);
        } catch (\Throwable $e) {
            QuotationFiles::discard($files);
            throw $e;
        }

        return redirect($this->fromExpense($r) ? '/expense?tab=kembali&sub=verif' : '/expense-report?tab=pengembalian')->with('success', 'Bukti terkirim. Jurnal pengembalian terbentuk (draft) dan menunggu verifikasi Finance.');
    }

    public function verify(Request $r, int $id, string $action)
    {
        if ($action === 'verifikasi') {
            $d = $r->validate(['checklist' => 'required|array|size:3', 'checklist.*' => 'accepted', 'catatan' => 'nullable|string|max:2000'], ['checklist.size' => 'Semua checklist verifikasi harus dicentang.', 'checklist.*.accepted' => 'Semua checklist verifikasi harus dicentang.', 'checklist.required' => 'Semua checklist verifikasi harus dicentang.']);
            ExpenseReports::verify($id, true, $d['catatan'] ?? null);
        } else {
            ExpenseReports::rejectReturn($id, (string) $r->validate(['catatan' => 'required|string|max:2000'], ['catatan.required' => 'Catatan Finance wajib diisi bila bukti ditolak.'])['catatan']);
        }

        return redirect('/expense-report/verifikasi')->with('success', $action === 'verifikasi' ? 'Terverifikasi. Jurnal pengembalian disimpan final dan piutang ditutup.' : 'Ditolak. Pemohon diminta upload ulang bukti transfer.');
    }

    /** Halaman Verifikasi satu pengembalian (mockup viewErVfd, ER-FR-10): bukti pemohon, data pencocokan mutasi, checklist, jurnal. */
    public function verifyForm(int $id)
    {
        Gate::authorize('menu', ['verifikasi_pengembalian_kasbon', 'View']);
        $r = ExpenseReports::find($id);
        abort_unless($r->tipe === 'lebih_kasbon' && $r->kembali_upload_date, 404);
        $kasbon = DB::table('pengajuan_biaya')->where('id', $r->id_pengajuan)->first();
        $r->pemohon = DB::table('users')->where('id_user', $r->request_by)->value('nm_lengkap');

        return Inertia::render('ExpenseReport/VerifikasiDetail', ['report' => $r, 'kasbon' => $kasbon, 'program' => Sales::program((int) $kasbon->id_penjualan),
            'files' => DB::table('expense_report_lampiran')->where('id_expense_report', $id)->where('jenis', 'bukti_pengembalian')->orderByDesc('id')->get(['id', 'nama_file']),
            'journal' => ExpenseReports::journal($r, $kasbon), 'today' => today()->toDateString(),
            'canVerify' => $r->status === 'menunggu_verifikasi' && Gate::allows('menu', ['verifikasi_pengembalian_kasbon', 'Manage'])]);
    }

    public function reimburse(Request $r, int $id)
    {
        $d = $r->validate(['reimburse_date' => 'required|date_format:Y-m-d', 'reimburse_keterangan' => 'nullable|string|max:150'], ['reimburse_date.required' => 'Tanggal bayar wajib diisi.']);
        ExpenseReports::reimburse($id, $d['reimburse_date'], $d['reimburse_keterangan'] ?? null);

        return back()->with('success', 'Lebih expense ditandai dibayar.');
    }

    /** Menu Approval › Approval Expense Report: laporan Menunggu Approval Finance. */
    public function approval(Request $r)
    {
        Gate::authorize('menu', ['approval_expense_report', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        $q = $this->base()->where('r.status', 'menunggu');
        $counts = ['menunggu' => (clone $q)->count()];
        ServerDataTable::scope($r, $q);
        $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('r.nomor', 'like', '%'.$v.'%')->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('k.nomor', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')->orWhere('r.keterangan', 'like', '%'.$v.'%')));
        // Kolom mockup listErAppr: No, Nomor Expense / Pengajuan, Program / Customer, Sales / Trainer, Keterangan, Tahap, Selisih, Action.
        $rows = $this->decorate($this->select($q)->addSelect('p.id_trainer', 'p.id_customer')->orderByDesc('r.id')->pipe(fn ($b) => ServerDataTable::page($r, $b, [null, 'r.nomor', 'p.nomor', null, 'r.keterangan', null, 'r.selisih', null], 'r.id')));
        $rows->through(function ($row) {
            $row->tim = $this->team((object) ['id' => $row->id_penjualan, 'id_trainer' => $row->id_trainer, 'id_customer' => $row->id_customer]);

            return $row;
        });
        $props = ['rows' => $rows, 'filters' => $f, 'counts' => $counts, 'canApprove' => Gate::allows('menu', ['approval_expense_report', 'Approve'])];
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $rows, collect($props)->except('rows')->all());
        }

        return Inertia::render('ExpenseReport/Approval', $props);
    }

    /** Menu Approval › Verifikasi Pengembalian Kasbon: pengembalian Menunggu Verifikasi dan yang sudah Terverifikasi. */
    public function verification(Request $r)
    {
        Gate::authorize('menu', ['verifikasi_pengembalian_kasbon', 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:menunggu_verifikasi,selesai']);
        $q = $this->base('pengembalian')->whereIn('r.status', ['menunggu_verifikasi', 'selesai'])->whereNotNull('r.kembali_upload_date');
        $counts = ['menunggu' => (clone $q)->where('r.status', 'menunggu_verifikasi')->count()];
        ServerDataTable::scope($r, $q);
        $q->when($f['status'] ?? null, fn ($w, $v) => $w->where('r.status', $v));
        $q->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($z) => $z->where('r.nomor', 'like', '%'.$v.'%')->orWhere('k.nomor', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
        $rows = $this->decorate($this->select($q)->addSelect('r.kembali_bank', 'r.kembali_tanggal')->orderByDesc('r.id')->pipe(fn ($b) => ServerDataTable::page($r, $b, [null, 'r.nomor', 'r.selisih', 'r.status', 'u.nm_lengkap', 'r.keterangan', 'r.kembali_upload_date', 'r.catatan_verifikasi', null], 'r.id')));
        $counts['kasbon_pr'] = ExpenseLapReturn::ready() ? DB::table('expense_lap')->where('kembali_status', 'menunggu_verifikasi')->count() : null;
        $props = ['rows' => $rows, 'filters' => $f, 'counts' => $counts, 'canVerify' => Gate::allows('menu', ['verifikasi_pengembalian_kasbon', 'Manage']), 'sumber' => $r->query('sumber') === 'kasbon_pr' ? 'kasbon_pr' : 'program'];
        if ($r->route('datatable')) {
            return ServerDataTable::result($r, $rows, collect($props)->except('rows')->all());
        }

        return Inertia::render('ExpenseReport/Verifikasi', $props);
    }
}
