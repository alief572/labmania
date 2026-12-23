<?php

namespace App\Http\Controllers;

use App\Support\QuotationFiles;
use App\Support\QuotationPdf;
use App\Support\Reschedule;
use App\Support\Sales;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

class RescheduleController extends Controller
{
    public function show(int $id)
    {
        Gate::authorize('menu', ['penjualan_program', 'View']);
        $p = Sales::program($id);
        $quotes = DB::table('quotation')->where('id_penjualan', $id)->where('status', '!=', 'batal')->pluck('id');
        $history = DB::table('penjualan_program_reschedule as r')->leftJoin('users as u', 'u.id_user', '=', 'r.created_by')->where('r.id_penjualan', $id)->orderByDesc('r.id')
            ->get(['r.id', 'r.tgl_mulai_lama', 'r.tgl_selesai_lama', 'r.tgl_mulai_baru', 'r.tgl_selesai_baru', 'r.id_trainer_lama', 'r.id_trainer_baru', 'r.id_asisten_lama', 'r.id_asisten_baru', 'r.alasan', 'r.created_date', 'u.nm_lengkap']);
        foreach ($history as $h) {
            $h->evidence = DB::table('penjualan_program_reschedule_evidence')->where('id_reschedule', $h->id)->get(['id', 'nama_file']);
            $h->revisions = DB::table('quotation_revisi')->where('id_reschedule', $h->id)->get(['id', 'id_quotation', 'revisi']);
            $snap = json_decode(DB::table('penjualan_program_reschedule')->where('id', $h->id)->value('snapshot'), true, 512, JSON_THROW_ON_ERROR);
            $h->surat_lama = $snap['surat_lama'] ?? null;
            $h->surat_baru = $snap['surat_baru'] ?? null;
            $h->team = $snap['team'] ?? null;
            // Riwayat per Master Program yang berubah (PJ-FR-34); kosong untuk reschedule sebelum fitur ini.
            $h->rincian = DB::table('penjualan_program_reschedule_detail as d')->join('master_program as m', 'm.id', '=', 'd.id_master_program')
                ->leftJoin('ms_trainer as tl', 'tl.id', '=', 'd.id_trainer_lama')->leftJoin('ms_trainer as tb', 'tb.id', '=', 'd.id_trainer_baru')
                ->leftJoin('ms_user_karyawan as al', 'al.id', '=', 'd.id_asisten_lama')->leftJoin('ms_user_karyawan as ab', 'ab.id', '=', 'd.id_asisten_baru')
                ->where('d.id_reschedule', $h->id)->orderBy('d.urutan')
                ->get(['d.id_master_program', 'm.nomor as master_nomor', 'd.tgl_mulai_lama', 'd.tgl_selesai_lama', 'd.tgl_mulai_baru', 'd.tgl_selesai_baru', 'tl.nama as trainer_lama', 'tb.nama as trainer_baru', 'al.nama as asisten_lama', 'ab.nama as asisten_baru']);
        }
        // Satu baris per Master Program dengan status kunci H-7 (PJ-FR-34); klien menampilkan isian hanya untuk yang terbuka.
        $rows = array_map(fn ($m) => ['id_master_program' => (int) $m['id_master_program'], 'nomor' => DB::table('master_program')->where('id', $m['id_master_program'])->value('nomor'),
            'judul' => Sales::title((int) $m['id_master_program']), 'tgl_mulai' => $m['tgl_mulai'], 'tgl_selesai' => $m['tgl_selesai'], 'durasi_hari' => (int) $m['durasi_hari'],
            'id_trainer' => (int) $m['id_trainer'], 'id_asisten' => (int) $m['id_asisten'], 'terbuka' => Reschedule::openRow($m)], Sales::masters($p));

        return Inertia::render('Sales/Reschedule', ['program' => $p, 'history' => $history, 'version' => Reschedule::version($p), 'requestId' => (string) Str::uuid(),
            'rows' => $rows, 'reason' => Reschedule::reason($p), 'canManage' => Gate::allows('menu', ['penjualan_program', 'Manage']),
            'minimum' => today()->addDays(7)->toDateString(), 'trainers' => DB::table('ms_trainer')->where('aktif', 1)->get(['id', 'nama']),
            'assistants' => DB::table('ms_user_karyawan')->where('aktif', 1)->get(['id', 'nama']),
            'impact' => ['per_program' => DB::table('quotation')->whereIn('id', $quotes)->whereNotNull('id_penjualan_master')->count(), 'quotation' => $quotes->count(), 'deal' => DB::table('quotation')->whereIn('id', $quotes)->where('status', 'deal')->count(), 'invoice' => DB::table('invoice')->where('id_penjualan', $id)->where('status', 'invoiced')->count(), 'peserta' => DB::table('quotation_peserta')->whereIn('id_quotation', $quotes)->whereIn('status', ['deal', 'menunggu'])->count(),
                'so' => DB::table('sales_order')->where('id_penjualan', $id)->where('status', '!=', 'batal')->count(), 'surat' => DB::table('surat_kerja_trainer')->where('id_penjualan', $id)->where('status', 'berlaku')->count(),
                'lunas' => DB::table('invoice_peserta as x')->join('invoice as i', 'i.id', '=', 'x.id_invoice')->where('i.id_penjualan', $id)->where('i.status', 'invoiced')->whereNotNull('i.tanggal_bayar')->count()]]);
    }

    public function store(Request $r, int $id)
    {
        Gate::authorize('menu', ['penjualan_program', 'Manage']);
        // Payload baru memakai masters[] (satu baris per Master Program yang diubah); payload lama (satu Master Program) tetap diterima.
        $multi = $r->has('masters');
        $input = $r->validate(['request_id' => 'required|uuid', 'version' => 'required|string|size:64',
            'tgl_mulai' => ($multi ? 'nullable' : 'required').'|date_format:Y-m-d|after_or_equal:'.today()->addDays(7)->toDateString(),
            'id_trainer' => ($multi ? 'nullable' : 'required').'|integer|exists:ms_trainer,id,aktif,1', 'id_asisten' => ($multi ? 'nullable' : 'required').'|integer|exists:ms_user_karyawan,id,aktif,1',
            'masters' => 'nullable|array|min:1|max:50', 'masters.*.id_master_program' => 'required|integer', 'masters.*.tgl_mulai' => 'required|date_format:Y-m-d',
            'masters.*.id_trainer' => 'required|integer|exists:ms_trainer,id,aktif,1', 'masters.*.id_asisten' => 'required|integer|exists:ms_user_karyawan,id,aktif,1',
            'alasan' => 'required|string|max:500', 'evidence' => 'required|array|min:1', 'evidence.*' => 'required|file|max:5120|mimes:pdf,jpg,jpeg,png,doc,docx']);
        unset($input['evidence']);
        $files = [];
        try {
            foreach ($r->file('evidence') as $file) {
                $files[] = QuotationFiles::store($file, true, 'uploads/penjualan_program_reschedule/');
            }
            $rid = Reschedule::save($id, $input, $files);
        } catch (\Throwable $e) {
            QuotationFiles::discard($files);
            throw $e;
        }
        $used = DB::table('penjualan_program_reschedule_evidence')->where('id_reschedule', $rid)->pluck('path_file')->all();
        QuotationFiles::discard(array_values(array_filter($files, fn ($f) => ! in_array($f['path'], $used, true))));

        return redirect('/penjualan-program/'.$id.'/reschedule')->with('success', 'Reschedule dan seluruh dokumen terkait tersimpan. Kirim ulang PDF dan link kepada customer.');
    }

    /**
     * Ubah jadwal langsung sebelum ada quotation (KRL-1, PJ-FR-36). Mockup memakai modal (qtUbahJadwal), jadi data dikirim sebagai JSON
     * lewat ?modal=1; tanpa modal diarahkan ke detail program yang punya tombol Ubah jadwal.
     */
    public function directShow(Request $r, int $id)
    {
        Gate::authorize('menu', ['penjualan_program', 'View']);
        if (! $r->boolean('modal')) {
            return redirect('/penjualan-program/'.$id);
        }
        $p = Sales::program($id);
        $masters = Sales::masters($p);
        $rows = array_map(fn ($m) => ['id_master_program' => (int) $m['id_master_program'], 'nomor' => DB::table('master_program')->where('id', $m['id_master_program'])->value('nomor'),
            'judul' => Sales::title((int) $m['id_master_program']), 'tgl_mulai' => $m['tgl_mulai'], 'tgl_selesai' => $m['tgl_selesai'], 'durasi_hari' => (int) $m['durasi_hari'],
            'id_trainer' => (int) $m['id_trainer'], 'id_asisten' => (int) $m['id_asisten']], $masters);
        // Pilihan: yang aktif, ditambah petugas saat ini walau sudah nonaktif (mockup: x.aktif || x.id === nilai sekarang).
        $trainerIds = array_column($rows, 'id_trainer');
        $assistantIds = array_column($rows, 'id_asisten');

        return response()->json(['program' => ['id' => $p->id, 'nomor' => Sales::display($p)], 'rows' => $rows, 'reason' => Reschedule::directReason($p),
            'canManage' => Gate::allows('menu', ['penjualan_program', 'Manage']), 'minimum' => today()->toDateString(),
            'trainers' => DB::table('ms_trainer')->where(fn ($w) => $w->where('aktif', 1)->orWhereIn('id', $trainerIds))->orderBy('nama')->get(['id', 'nama', 'aktif']),
            'assistants' => DB::table('ms_user_karyawan')->where(fn ($w) => $w->where('aktif', 1)->orWhereIn('id', $assistantIds))->orderBy('nama')->get(['id', 'nama', 'aktif'])]);
    }

    public function directStore(Request $r, int $id)
    {
        Gate::authorize('menu', ['penjualan_program', 'Manage']);
        // Tanggal lampau dan petugas nonaktif hanya ditolak bila memang diubah (dicek di Reschedule::direct), seperti mockup.
        $input = $r->validate(['masters' => 'required|array|min:1|max:50', 'masters.*.id_master_program' => 'required|integer', 'masters.*.tgl_mulai' => 'required|date_format:Y-m-d',
            'masters.*.id_trainer' => 'required|integer|exists:ms_trainer,id', 'masters.*.id_asisten' => 'required|integer|exists:ms_user_karyawan,id']);
        Reschedule::direct($id, $input);
        $p = Sales::program($id);
        $tgl = fn (?string $d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : '—';
        $range = $p->tgl_mulai === $p->tgl_selesai || ! $p->tgl_selesai ? $tgl($p->tgl_mulai) : $tgl($p->tgl_mulai).' – '.$tgl($p->tgl_selesai);

        return back()->with('success', 'Jadwal '.Sales::display($p).' diubah ke '.$range.'.');
    }

    public function historyPdf(int $id, int $history)
    {
        Gate::authorize('menu', ['penjualan_program', 'View']);
        $row = DB::table('penjualan_program_reschedule')->where('id', $history)->where('id_penjualan', $id)->first() ?? abort(404);
        $snapshot = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
        write_log('Penjualan Program', 'Cetak', 'Cetak versi lama program #'.$id, ['reschedule_id' => $history], 'penjualan_program', $id, null);

        return QuotationPdf::response(base64_decode($snapshot['pdf_program'], true), 'Program-riwayat-'.$history.'.pdf');
    }

    public function revision(int $id, int $revision, string $kind)
    {
        Gate::authorize('menu', [$kind === 'so' ? 'sales_order' : 'quotation_program', 'View']);
        abort_unless(in_array($kind, ['so', 'quotation'], true), 404);
        $row = DB::table('quotation_revisi')->where('id_quotation', $id)->where('revisi', $revision)->first() ?? abort(404);
        $snapshot = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
        abort_unless(isset($snapshot['pdf_'.$kind]), 404);
        write_log('Quotation', 'Cetak', 'Cetak revisi lama quotation #'.$id, ['revisi' => $revision], 'quotation', $id, null);

        return QuotationPdf::response(base64_decode($snapshot['pdf_'.$kind], true), 'Riwayat-'.$kind.'-'.$revision.'.pdf');
    }
}
