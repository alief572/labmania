<?php

namespace App\Http\Controllers;

use App\Support\AssetPlanning;
use App\Support\PrAsset;
use App\Support\PrAssetPdf;
use App\Support\QuotationPdf;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * PR Asset (RE pr_asset Sendigs), USULAN menunggu BA: daftar PR (kartu alur + Progress PR), Add PR dari rencana asset Disetujui, detail, cetak, batalkan.
 * Izin menu pr_asset: lihat (daftar, detail, cetak), tambah (Add PR), hapus (Batalkan). Non-Superadmin hanya melihat PR miliknya. Keputusan ada di Approval PR Asset Management.
 */
class PrAssetController extends Controller
{
    private const MENU = 'pr_asset';

    public function index(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        ServerDataTable::prepare($r);
        $f = $r->validate(['q' => 'nullable|string|max:100']);
        if ($r->route('datatable')) {
            $q = PrAsset::listQuery();
            if (! PrAsset::superadmin()) {
                $q->where('h.created_by', Auth::id());
            }
            ServerDataTable::scope($r, $q);
            PrAsset::search($q, $f['q'] ?? null);
            $q->orderByDesc('h.id');
            $cancel = Gate::allows('menu', [self::MENU, 'Delete']);
            $page = ServerDataTable::page($r, $q, array_fill(0, 8, null), 'h.id');
            $page->through(fn ($row) => PrAsset::rowView($row) + ['can_cancel' => $cancel && PrAsset::mayCancel($row)]);

            return ServerDataTable::result($r, $page);
        }

        return Inertia::render('PrAsset/Index', ['filters' => $f, 'canAdd' => Gate::allows('menu', [self::MENU, 'Add'])]);
    }

    /** Add PR: daftar rencana asset yang Disetujui dan belum ber-PR; tiap baris dapat dibuka untuk mengisi Tgl Dibutuhkan dan Dokumen Pendukung. */
    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return Inertia::render('PrAsset/Create', ['plans' => PrAsset::eligiblePlans(), 'today' => now()->toDateString()]);
    }

    public function store(Request $r)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $id = $r->input('id_plan');
        $row = PrAsset::create(is_scalar($id) ? (int) $id : 0, is_scalar($r->input('tgl_dibutuhkan')) ? $r->input('tgl_dibutuhkan') : null, $r->file('dokumen'));

        return redirect('/pr-asset')->with('success', 'PR Asset '.$row->no_pr.' dibuat dan menunggu approval Management.');
    }

    public function show(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || PrAsset::approver(), 403);
        $pr = PrAsset::find($id);
        $plan = DB::table('asset_planning')->where('id', $pr->id_asset_planning)->first(['code_plan', 'tahun', 'bulan', 'budget', 'qty', 'keterangan', 'phase']);
        $ids = array_values(array_filter([$pr->created_by, $pr->app_by, $pr->tolak_by, $pr->closed_by]));
        $view = PrAsset::rowView($pr) + ['app_by' => $pr->app_by, 'app_date' => $pr->app_date, 'catatan_app' => $pr->catatan_app, 'tolak_by' => $pr->tolak_by, 'tolak_date' => $pr->tolak_date,
            'closed_by' => $pr->closed_by, 'closed_date' => $pr->closed_date, 'alasan_close' => $pr->alasan_close, 'created_by' => (int) $pr->created_by];

        return Inertia::render('PrAsset/Show', [
            'pr' => $view, 'people' => DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user'),
            'plan' => $plan ? ['periode' => AssetPlanning::BULAN[(int) $plan->bulan - 1].' '.$plan->tahun, 'budget' => (string) (int) round((float) $plan->budget), 'qty' => (int) $plan->qty,
                'keterangan' => (string) $plan->keterangan] : null,
            'can' => ['cancel' => Gate::allows('menu', [self::MENU, 'Delete']) && PrAsset::mayCancel($pr)],
        ]);
    }

    public function close(Request $r, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        $data = $r->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);
        $row = PrAsset::cancel($id, $data['alasan']);

        return redirect('/pr-asset')->with('success', 'PR Asset '.$row->no_pr.' dibatalkan dan rencana asset dapat dibuatkan PR lagi.');
    }

    public function print(int $id)
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || PrAsset::approver(), 403);
        $pr = PrAsset::find($id);
        $pdf = PrAssetPdf::make($pr);
        write_log('PR Asset', 'Cetak', 'Cetak PR Asset '.$pr->no_pr, null, 'pr_asset_header', $id, $pr->no_pr);

        return QuotationPdf::response($pdf, 'PR-Asset-'.$pr->no_pr.'.pdf');
    }
}
