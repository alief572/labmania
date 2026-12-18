<?php

namespace App\Http\Controllers;

use App\Support\PriceSup;
use App\Support\ServerDataTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Price Supplier Barang Stok: pengajuan harga baru per kategori (spec price_sup_barang_stok BR-PS-01..34).
 * Beda dari spec: izin per aksi di server (BR-PS-02), nomor dibuat saat simpan (BR-PS-09), harga "before" dari master (BR-PS-16),
 * validasi barang/harga/expired (BR-PS-18), dokumen Approved terkunci (F-PS-03), evidence privat pdf/jpg/png (BR-PS-22).
 */
class PriceSupController extends Controller
{
    private function can(): array
    {
        return ['add' => Gate::allows('menu', [PriceSup::MENU, 'Add']), 'manage' => Gate::allows('menu', [PriceSup::MENU, 'Manage']),
            'delete' => Gate::allows('menu', [PriceSup::MENU, 'Delete'])];
    }

    private function categories(): array
    {
        return DB::table('accessories_category')->whereNull('deleted_date')->orderBy('nm_category')->get(['id', 'nm_category'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nama' => $c->nm_category])->all();
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'View']);
        if ($request->route('datatable')) {
            $base = PriceSup::headers()->orderByDesc('h.id');

            return ServerDataTable::response($request, $base, clone $base, [null, 'no_doc', 'nm_category', 'tanggal_doc', null, 'pembuat', 'status', null, null],
                ['id', 'no_doc', 'nm_category', 'tanggal_doc', 'total_item', 'total_file', 'pembuat', 'status'], 'id', ['no_doc', 'nm_category', 'tanggal_doc', 'note'], null);
        }

        return Inertia::render('Master/PriceSup/Index', ['categories' => $this->categories(), 'can' => $this->can()]);
    }

    public function create(Request $request)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'Add']);
        $category = (int) $request->query('category', 0);
        if (! PriceSup::categoryActive($category)) {
            return redirect(url('/master/price-sup'))->withErrors(['price_sup' => 'Pilih kategori stok yang masih aktif.']);
        }

        return $this->form(null, $category);
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'Add']);
        $row = PriceSup::save(null, $request->only(['id_category', 'tanggal_doc', 'note', 'items']), $this->uploads($request));

        return redirect(url('/master/price-sup'))->with('success', 'Pengajuan harga supplier berhasil disimpan (No. '.$row->no_doc.'). Menunggu persetujuan (Waiting Approval).');
    }

    public function show(int $id)
    {
        PriceSup::authorizeView();

        return Inertia::render('Master/PriceSup/Show', $this->detail($id) + ['mode' => 'view', 'can' => $this->can() + ['approve' => false]]);
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'Manage']);
        $h = PriceSup::find($id);
        if ($h->status === '1') {
            return redirect(url('/master/price-sup'))->withErrors(['price_sup' => 'Dokumen yang sudah disetujui (Approved) tidak dapat diubah.']);
        }

        return $this->form($h, (int) $h->id_category);
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'Manage']);
        $row = PriceSup::save($id, $request->only(['tanggal_doc', 'note', 'items']), $this->uploads($request));

        return redirect(url('/master/price-sup'))->with('success', 'Pengajuan '.$row->no_doc.' diperbarui dan kembali Menunggu Approval.');
    }

    public function destroy(int $id)
    {
        Gate::authorize('menu', [PriceSup::MENU, 'Delete']);
        $noDoc = PriceSup::delete($id);

        return back()->with('success', 'Dokumen pengajuan '.$noDoc.' berhasil dihapus.');
    }

    public function history()
    {
        PriceSup::authorizeView();

        return Inertia::render('Master/PriceSup/History', [
            'categories' => $this->categories(),
            'items' => DB::table('accessories')->whereNull('deleted_date')->orderBy('stock_name')->get(['id', 'id_stock', 'stock_name'])
                ->map(fn ($a) => ['id' => (int) $a->id, 'label' => strtoupper(trim(($a->id_stock ? $a->id_stock.' - ' : '').$a->stock_name))])->all(),
        ]);
    }

    public function historyData(Request $request)
    {
        PriceSup::authorizeView();
        $f = $request->validate(['category' => 'nullable|integer|min:0', 'item' => 'nullable|integer|min:0']);

        return response()->json(PriceSup::history((int) ($f['category'] ?? 0), (int) ($f['item'] ?? 0)));
    }

    /** Dipakai juga oleh halaman approval. */
    public static function detail(int $id): array
    {
        $h = PriceSup::find($id);
        $raw = DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->first(['rejected_reason', 'approved_date', 'rejected_date']);

        return ['header' => (array) $h + (array) $raw, 'details' => PriceSup::details($h->no_doc), 'files' => PriceSup::files($h->no_doc), 'statusLabel' => PriceSup::STATUS];
    }

    private function form(?object $h, int $category)
    {
        $current = $h ? collect(PriceSup::details($h->no_doc))->keyBy('id_barang') : collect();

        return Inertia::render('Master/PriceSup/Form', [
            'header' => $h ? ['id' => (int) $h->id, 'no_doc' => $h->no_doc, 'tanggal_doc' => $h->tanggal_doc, 'note' => $h->note, 'status' => $h->status] : null,
            'category' => ['id' => $category, 'nama' => DB::table('accessories_category')->where('id', $category)->value('nm_category')],
            'items' => array_map(fn ($i) => $i + ['new' => isset($current[$i['id']]) ? ['low' => (string) $current[$i['id']]['price_ref_new'], 'high' => (string) $current[$i['id']]['price_ref_high_new'],
                'expired' => (int) $current[$i['id']]['expired']] : null], PriceSup::items($category)),
            'files' => $h ? PriceSup::files($h->no_doc) : [], 'expiredOptions' => PriceSup::EXPIRED, 'today' => now()->toDateString(),
        ]);
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    private function uploads(Request $request): array
    {
        $files = $request->file('evidence', []);

        return array_values(array_filter(is_array($files) ? $files : [$files]));
    }
}
