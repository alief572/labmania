<?php

namespace App\Http\Controllers;

use App\Support\ExpenseGabungan;
use App\Support\ExpenseLap;
use App\Support\ExpenseLapReturn;
use App\Support\QuotationFiles;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Tab Pengembalian Kasbon (pemohon) dan verifikasinya (Finance) untuk Expense Report Kasbon PR (ESP-FR-21 sampai ESP-FR-23). */
class ExpenseLapReturnController extends Controller
{
    /** Daftar tab Pengembalian Kasbon; mode own = dokumen sendiri (Superadmin semua), all = Expense List. Memuat juga laporan program (ESP-FR-13). */
    public function index(Request $r)
    {
        $in = $r->validate(['mode' => 'required|in:own,all', 'sub' => 'required|in:'.implode(',', ExpenseLapReturn::SUB), 'q' => 'nullable|string|max:100']);
        Gate::authorize('menu', [$in['mode'] === 'own' ? 'expense_lap' : 'expense_lap_list', 'View']);
        ServerDataTable::prepare($r);
        $own = $in['mode'] === 'own';
        $page = ServerDataTable::page($r, ExpenseGabungan::kembali($own, $in['sub'], $r->input('q')), array_fill(0, 8, null), 'g.id');
        $page->setCollection(collect(ExpenseGabungan::rows($page->getCollection(), $own)));

        return ServerDataTable::result($r, $page);
    }

    /** Antrean Finance di Approval > Verifikasi Pengembalian Kasbon, bagian Kasbon PR. */
    public function queue(Request $r)
    {
        Gate::authorize('menu', [ExpenseLapReturn::VERIFY_MENU, 'View']);
        $in = $r->validate(['status' => 'nullable|in:verif,selesai', 'q' => 'nullable|string|max:100']);
        ServerDataTable::prepare($r);
        $q = ExpenseLap::listQuery();
        if (ExpenseLapReturn::ready()) {
            $q->whereIn('e.kembali_status', ($in['status'] ?? null) ? [$in['status'] === 'verif' ? 'menunggu_verifikasi' : 'selesai'] : ['menunggu_verifikasi', 'selesai']);
        } else {
            $q->whereRaw('1 = 0');
        }

        return $this->page($r, $q, $in['q'] ?? null);
    }

    private function page(Request $r, $q, ?string $term)
    {
        ExpenseLap::search($q, $term);
        $q->orderByDesc('e.app_management_date')->orderByDesc('e.id');
        $page = ServerDataTable::page($r, $q, array_fill(0, 9, null), 'e.id');
        $page->through(function ($row) {
            $extra = ExpenseLapReturn::ready() ? DB::table('expense_lap')->where('id', $row->id)->first(['jenis', 'phase', 'selisih', 'created_by', 'kembali_status', 'kembali_nominal', 'kembali_upload_date', 'kembali_bank', 'kembali_catatan']) : null;

            return ExpenseLap::rowView($row) + ($extra ? ['kembali_status' => $extra->kembali_status, 'kembali_nominal' => $extra->kembali_nominal, 'kembali_upload_date' => $extra->kembali_upload_date,
                'kembali_bank' => $extra->kembali_bank, 'kembali_catatan' => $extra->kembali_catatan, 'can_send' => ExpenseLapReturn::maySend($extra), 'can_verify' => ExpenseLapReturn::mayVerify($extra)] : []);
        });

        return ServerDataTable::result($r, $page);
    }

    /** Halaman pengembalian satu laporan: form upload bagi pemohon, pemeriksaan bagi Finance, baca-saja untuk yang lain. */
    public function show(Request $r, int $id)
    {
        abort_unless(ExpenseLapReturn::ready(), 404);
        abort_unless(Gate::allows('menu', ['expense_lap', 'View']) || Gate::allows('menu', ['expense_lap_list', 'View']) || Gate::allows('menu', [ExpenseLapReturn::VERIFY_MENU, 'View']), 403);
        $e = ExpenseLap::find($id);
        $row = DB::table('expense_lap')->where('id', $id)->first();
        abort_unless($row->jenis === 'kasbon' && $row->phase === 'disetujui' && $e['selisih'] > 0, 404);
        $files = DB::table('expense_lap_lampiran')->where('id_expense', $id)->where('jenis', 'pengembalian')->when($row->kembali_upload_date, fn ($w) => $w->where('created_date', '>=', $row->kembali_upload_date))
            ->orderBy('id')->get(['id', 'nama_file']);
        $bank = collect(ExpenseLapReturn::banks())->firstWhere('id', (int) $row->kembali_id_bank);

        return Inertia::render('ExpenseLap/Pengembalian', ['expense' => $e, 'from' => $r->query('dari') === 'verifikasi' ? 'verifikasi' : 'expense',
            'kembali' => ['status' => $row->kembali_status, 'id_bank' => $row->kembali_id_bank, 'bank' => $row->kembali_bank, 'coa_bank' => $row->kembali_coa_bank, 'tanggal' => $row->kembali_tanggal,
                'nominal' => $row->kembali_nominal, 'catatan' => $row->kembali_catatan, 'verified_date' => $row->kembali_verifikasi_date, 'bank_lama' => $bank['label'] ?? null,
                'files' => $row->kembali_upload_date ? $files->map(fn ($f) => ['id' => (int) $f->id, 'name' => $f->nama_file, 'href' => '/documents/expense_lap/'.$f->id])->all() : []],
            'banks' => ExpenseLapReturn::banks(), 'akunKasbon' => ExpenseLapReturn::cashAdvanceAccount((int) $row->id_kasbon), 'company' => config('labmania.expense_coa.company'), 'today' => today()->toDateString(),
            'can' => ['send' => ExpenseLapReturn::maySend($row), 'verify' => ExpenseLapReturn::mayVerify($row),
                'own_blocked' => $row->kembali_status === 'menunggu_verifikasi' && Gate::allows('menu', [ExpenseLapReturn::VERIFY_MENU, 'Manage']) && ! ExpenseLapReturn::mayVerify($row)]]);
    }

    public function send(Request $r, int $id)
    {
        abort_unless(ExpenseLapReturn::ready(), 404);
        Gate::authorize('menu', ['expense_lap', 'View']);
        $in = $r->validate(['id_bank' => 'required|integer', 'tanggal' => 'required|date_format:Y-m-d', 'nominal' => ['required', 'regex:/^[0-9]{1,15}(\.[0-9]{1,2})?$/'],
            'bukti' => 'required|array|min:1|max:10', 'bukti.*' => 'file|max:2048|mimes:pdf,jpg,jpeg,png'],
            ['id_bank.required' => 'Pilih bank tujuan transfer.', 'nominal.required' => 'Nominal transfer wajib diisi.', 'nominal.regex' => 'Nominal transfer tidak valid.', 'bukti.required' => 'Bukti transfer balik wajib diunggah.',
                'bukti.max' => 'Bukti maksimal 10 berkas.', 'bukti.*.max' => 'Bukti maksimal 2 MB per berkas.', 'bukti.*.mimes' => 'Bukti harus JPG, PNG, atau PDF.']);
        $files = [];
        try {
            foreach ($r->file('bukti') as $file) {
                $files[] = QuotationFiles::store($file, false, ExpenseLap::FILE_PREFIX);
            }
            $no = ExpenseLapReturn::send($id, (int) $in['id_bank'], $in['tanggal'], $in['nominal'], $files);
        } catch (\Throwable $e) {
            QuotationFiles::discard($files);
            throw $e;
        }

        return redirect('/expense?tab=kembali&sub=verif')->with('success', 'Bukti pengembalian '.$no.' terkirim dan menunggu verifikasi Finance.');
    }

    public function decide(Request $r, int $id, string $action)
    {
        abort_unless(ExpenseLapReturn::ready(), 404);
        Gate::authorize('menu', [ExpenseLapReturn::VERIFY_MENU, 'Manage']);
        if ($action === 'verifikasi') {
            $r->validate(['checklist' => 'required|array|size:3', 'checklist.*' => 'distinct|in:0,1,2'], ['checklist.*' => 'Semua checklist verifikasi harus dicentang.']);
            $no = ExpenseLapReturn::verify($id);
        } else {
            $no = ExpenseLapReturn::reject($id, (string) $r->validate(['catatan' => 'required|string|max:2000'], ['catatan.required' => 'Catatan Finance wajib diisi bila bukti ditolak.'])['catatan']);
        }

        return redirect('/expense-report/verifikasi?sumber=kasbon_pr')->with('success', $action === 'verifikasi' ? $no.' terverifikasi. Jurnal pengembalian disimpan.' : $no.' ditolak. Pemohon diminta upload ulang bukti transfer.');
    }
}
