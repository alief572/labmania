<?php

namespace App\Http\Controllers;

use App\Support\Coa;
use App\Support\ServerDataTable;
use App\Support\Xlsx;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Stock Master (tabel accessories, spec stock_master BR-SM-01..14).
 * Beda dari spec: izin per aksi di server (F-SM-01), filter dan urutan lewat daftar putih bukan SQL mentah (F-SM-02), created_* diisi (F-SM-03),
 * min_order berformat ribuan dibaca benar (F-SM-04), validasi server dan kode barang unik (F-SM-06), satuan harus kategori yang sesuai.
 * Kolom harga referensi dan permintaan PR milik modul hilir: tidak pernah ditulis di sini.
 */
class StockMasterController extends Controller
{
    private const MENU = 'master_data.stock_master';

    private const LABEL = 'Stock Master';

    private const COA_DOWN = 'Master COA (database GL) tidak dapat diakses, jadi COA belum bisa dipilih atau diubah. Hubungi admin untuk memeriksa koneksi database COA.';

    private function base()
    {
        return DB::table('accessories as a')->whereNull('a.deleted_date')
            ->leftJoin('accessories_category as c', 'c.id', '=', 'a.id_category')
            ->leftJoin('ms_satuan as up', 'up.id', '=', 'a.id_unit_gudang')
            ->leftJoin('ms_satuan as uu', 'uu.id', '=', 'a.id_unit')
            ->select('a.id', 'a.id_category', 'a.id_stock', 'a.stock_name', 'a.trade_name', 'a.brand', 'a.spec', 'a.konversi', 'a.min_order', 'a.status', 'a.min_stok', 'a.max_stok',
                'c.nm_category as category_name', 'up.code as kode_packing', 'uu.code as kode_unit');
    }

    private function can(): array
    {
        return ['add' => Gate::allows('menu', [self::MENU, 'Add']), 'manage' => Gate::allows('menu', [self::MENU, 'Manage']), 'delete' => Gate::allows('menu', [self::MENU, 'Delete'])];
    }

    public function index(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $f = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer|min:0']);
        if ($request->route('datatable')) {
            $base = $this->base()->orderByDesc('a.id');
            $query = (clone $base)->when((int) ($f['category'] ?? 0) > 0, fn ($q) => $q->where('a.id_category', (int) $f['category']));

            return ServerDataTable::response($request, $base, $query, [null, 'id_stock', 'stock_name', 'category_name', 'trade_name', 'brand', 'spec', 'status', null],
                ['id', 'id_category', 'id_stock', 'stock_name', 'trade_name', 'brand', 'spec', 'status', 'category_name', 'kode_packing', 'kode_unit', 'konversi'], 'id',
                ['stock_name', 'id_stock', 'trade_name', 'brand', 'spec', 'kode_packing', 'kode_unit', 'category_name'], null);
        }

        return Inertia::render('Master/StockMaster/Index', [
            'filters' => ['q' => $f['q'] ?? '', 'category' => (int) ($f['category'] ?? 0)],
            'categories' => $this->categories(), 'can' => $this->can(),
        ]);
    }

    public function create()
    {
        Gate::authorize('menu', [self::MENU, 'Add']);

        return $this->form('create', null);
    }

    public function show(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'View']);

        return $this->form('view', $this->find($id));
    }

    public function edit(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);

        return $this->form('edit', $this->find($id));
    }

    public function store(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'Add']);
        $data = $this->input($request, null);
        DB::transaction(function () use ($data) {
            $row = $data + ['status' => '1', 'created_by' => Auth::id(), 'created_date' => now()];
            $id = DB::table('accessories')->insertGetId($row);
            write_log(self::LABEL, 'Tambah', 'Tambah barang stok '.$row['stock_name'], $row, 'accessories', $id, (string) ($row['id_stock'] ?? $id));
        });

        return redirect(url('/master/stock-master'))->with('success', 'Barang stok '.$data['stock_name'].' ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Manage']);
        $data = $this->input($request, $id);
        $status = $request->validate(['status' => 'required|in:1,0'], ['status.required' => 'Status wajib dipilih.', 'status.in' => 'Status tidak valid.'])['status'];
        DB::transaction(function () use ($id, $data, $status) {
            $old = (array) (DB::table('accessories')->whereNull('deleted_date')->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            $new =$data + ['status' => $status, 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('accessories')->where('id', $id)->update($new);
            write_log(self::LABEL, 'Edit', 'Update barang stok '.$old['stock_name'], ['old' => $old, 'new' => array_merge($old, $new)], 'accessories', $id, (string) ($old['id_stock'] ?? $id));
        });

        return redirect(url('/master/stock-master'))->with('success', 'Barang stok diperbarui.');
    }

    /** Soft delete (deleted_by + deleted_date). Ditolak bila barang masih ada di PR Stok yang belum ditutup; pemakaian di stok/harga belum bisa dicek karena modulnya belum ada di Labmania. */
    public function destroy(int $id)
    {
        Gate::authorize('menu', [self::MENU, 'Delete']);
        DB::transaction(function () use ($id) {
            $old = (array) (DB::table('accessories')->whereNull('deleted_date')->where('id', $id)->lockForUpdate()->first() ?? abort(404));
            if (Schema::hasTable('pr_stok_detail') && DB::table('pr_stok_detail as d')->join('pr_stok_header as h', 'h.id', '=', 'd.id_pr_stok')->where('d.id_barang', $id)->whereNull('h.closed_date')->exists()) {
                throw ValidationException::withMessages(['id' => 'Barang '.$old['stock_name'].' masih ada di PR Stok yang belum ditutup. Tutup atau selesaikan PR-nya dulu.']);
            }
            $data = ['deleted_by' => Auth::id(), 'deleted_date' => now()];
            DB::table('accessories')->where('id', $id)->update($data);
            write_log(self::LABEL, 'Hapus', 'Hapus barang stok '.$old['stock_name'], ['old' => $old, 'new' => array_merge($old, $data)], 'accessories', $id, (string) ($old['id_stock'] ?? $id));
        });

        return back()->with('success', 'Barang stok dihapus dari daftar aktif.');
    }

    /** Pencarian COA level 5 (maksimal 20 hasil), bukan memuat seluruh GL (F-SM-10). */
    public function coa(Request $request)
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        try {
            $rows = Coa::query()->when($q !== '', fn ($w) => $w->where(fn ($z) => $z->where('no_perkiraan', 'like', $q.'%')->orWhere('nama', 'like', '%'.$q.'%')))
                ->orderBy('no_perkiraan')->limit(20)->get(['no_perkiraan', 'nama'])
                ->map(fn ($c) => ['no_perkiraan' => $c->no_perkiraan, 'label' => $c->no_perkiraan.' - '.$c->nama]);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => self::COA_DOWN, 'data' => []]);
        }

        return response()->json(['data' => $rows]);
    }

    public function export()
    {
        Gate::authorize('menu', [self::MENU, 'View']);
        $rows = (function () {
            yield ['#', 'ID', 'Kategori', 'Nama Stok', 'Kode', 'Nama Dagang', 'Brand', 'Spesifikasi', 'Satuan Packing', 'Konversi', 'Satuan Terkecil', 'Max Stok', 'Min Stok'];
            $n = 0;
            foreach ($this->base()->orderBy('a.id')->cursor() as $r) {
                yield [++$n, $r->id, $r->category_name, $r->stock_name, $r->id_stock, $r->trade_name, $r->brand, $r->spec, $r->kode_packing, $r->konversi, $r->kode_unit, $r->max_stok, $r->min_stok];
            }
        })();

        return Xlsx::response('Stock_Master_'.now()->format('Y-m-d'), $rows);
    }

    private function find(int $id): array
    {
        $r = DB::table('accessories')->whereNull('deleted_date')->where('id', $id)->first(['id', 'id_category', 'id_stock', 'stock_name', 'trade_name', 'brand', 'spec', 'id_unit_gudang',
            'konversi', 'id_unit', 'min_order', 'status', 'no_coa', 'nm_coa', 'updated_date']) ?? abort(404);

        return (array) $r;
    }

    private function categories(): array
    {
        return DB::table('accessories_category')->whereNull('deleted_date')->orderBy('nm_category')->get(['id', 'nm_category'])->map(fn ($c) => ['id' => (int) $c->id, 'nama' => $c->nm_category])->all();
    }

    private function units(string $category): array
    {
        return DB::table('ms_satuan')->where('category', $category)->where('deleted', 'N')->orderBy('code')->get(['id', 'code', 'nama'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'code' => strtoupper((string) $u->code), 'nama' => $u->nama])->all();
    }

    private function form(string $mode, ?array $row)
    {
        return Inertia::render('Master/StockMaster/Form', [
            'mode' => $mode, 'row' => $row, 'categories' => $this->categories(), 'packing' => $this->units('packing'), 'units' => $this->units('unit'), 'can' => $this->can(),
        ]);
    }

    /** Validasi dan normalisasi (BR-SM-07): trade_name UPPER, brand dan spec huruf kecil, konversi kosong menjadi 1, min_order berformat ribuan. */
    private function input(Request $request, ?int $id): array
    {
        $v = $request->validate([
            'id_category' => ['required', 'integer', 'min:1'], 'stock_name' => ['required', 'string', 'max:100'], 'id_stock' => ['nullable', 'string', 'max:100'],
            'trade_name' => ['nullable', 'string', 'max:100'], 'brand' => ['nullable', 'string', 'max:100'], 'spec' => ['nullable', 'string', 'max:255'],
            'id_unit_gudang' => ['nullable', 'integer', 'min:0'], 'id_unit' => ['nullable', 'integer', 'min:0'],
            'konversi' => ['nullable', 'string', 'max:20'], 'min_order' => ['nullable', 'string', 'max:25'], 'no_coa' => ['nullable', 'string', 'max:100'],
        ], ['id_category.required' => 'Silakan pilih Kategori Stok terlebih dahulu!', 'id_category.min' => 'Silakan pilih Kategori Stok terlebih dahulu!',
            'stock_name.required' => 'Nama Stok wajib diisi!', 'stock_name.max' => 'Nama Stok maksimal 100 karakter.']);

        if (! DB::table('accessories_category')->where('id', (int) $v['id_category'])->whereNull('deleted_date')->exists()) {
            throw ValidationException::withMessages(['id_category' => 'Kategori stok tidak ditemukan atau sudah dihapus.']);
        }
        $out = ['id_category' => (int) $v['id_category'], 'stock_name' => trim($v['stock_name'])];
        $kode = trim((string) ($v['id_stock'] ?? ''));
        if ($kode !== '' && DB::table('accessories')->whereNull('deleted_date')->where('id_stock', $kode)->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['id_stock' => 'Kode barang "'.$kode.'" sudah dipakai barang stok lain.']);
        }
        $out['id_stock'] = $kode === '' ? null : $kode;
        $out['trade_name'] = ($t = trim((string) ($v['trade_name'] ?? ''))) === '' ? null : mb_strtoupper($t);
        $out['brand'] = ($t = trim((string) ($v['brand'] ?? ''))) === '' ? null : mb_strtolower($t);
        $out['spec'] = ($t = trim((string) ($v['spec'] ?? ''))) === '' ? null : mb_strtolower($t);
        $out['id_unit_gudang'] = $this->unit($v['id_unit_gudang'] ?? 0, 'packing', 'id_unit_gudang', 'Satuan Packing');
        $out['id_unit'] = $this->unit($v['id_unit'] ?? 0, 'unit', 'id_unit', 'Satuan Terkecil');

        $raw = trim((string) ($v['konversi'] ?? ''));
        if ($raw === '') {
            $out['konversi'] = '1.00';
        } else {
            $n = self::number($raw);
            if ($n === null || ! $n->isGreaterThan(0) || $n->isGreaterThan('9999999.99')) {
                throw ValidationException::withMessages(['konversi' => 'Nilai konversi harus berupa angka lebih dari 0 dan maksimal 9.999.999,99.']);
            }
            $out['konversi'] = (string) $n->toScale(2, RoundingMode::HalfUp);
        }
        $raw = trim((string) ($v['min_order'] ?? ''));
        $n = $raw === '' ? null : self::number($raw);
        if ($raw !== '' && ($n === null || $n->isLessThan(0) || $n->isGreaterThan('999999999999999999.99'))) {
            throw ValidationException::withMessages(['min_order' => 'Minimum order harus berupa angka 0 atau lebih.']);
        }
        $out['min_order'] = (string) ($n ?? BigDecimal::of(0))->toScale(2, RoundingMode::HalfUp);

        // COA: hanya diubah bila field dikirim. Nama COA disalin dari GL saat simpan (BR-SM-07); koneksi GL gagal tidak menggagalkan simpan.
        if ($request->has('no_coa')) {
            $coa = trim((string) ($v['no_coa'] ?? ''));
            $current = $id ? DB::table('accessories')->where('id', $id)->value('no_coa') : null;
            if ($id && $coa !== '' && $coa === $current) {
                // COA tidak berubah: tidak perlu menyentuh GL (koneksi GL boleh mati).
            } elseif ($coa === '') {
                $out['no_coa'] = null;
                $out['nm_coa'] = null;
            } else {
                try {
                    $nama = Coa::query()->where('no_perkiraan', $coa)->value('nama');
                } catch (QueryException $e) {
                    report($e);
                    throw ValidationException::withMessages(['no_coa' => self::COA_DOWN]);
                }
                if ($nama === null) {
                    throw ValidationException::withMessages(['no_coa' => 'Pilih COA level 5 dari master GL.']);
                }
                $out['no_coa'] = $coa;
                $out['nm_coa'] = $nama;
            }
        }

        return $out;
    }

    /** Angka desimal; koma pemisah ribuan dibuang ("1,500.50" menjadi 1500.50). Selain itu null. */
    private static function number(mixed $value): ?BigDecimal
    {
        $s = str_replace(',', '', trim((string) $value));

        return preg_match('/^-?\d+(\.\d+)?$/', $s) === 1 ? BigDecimal::of($s) : null;
    }

    /** 0 atau kosong = tidak dipilih (opsi kosong di form); selain itu harus satuan aktif dengan kategori yang sesuai. */
    private function unit(mixed $value, string $category, string $field, string $label): ?int
    {
        $id = (int) $value;
        if ($id === 0) {
            return null;
        }
        if (! DB::table('ms_satuan')->where('id', $id)->where('category', $category)->where('deleted', 'N')->exists()) {
            throw ValidationException::withMessages([$field => $label.' tidak valid. Pilih dari Master Unit'.($category === 'packing' ? ' Packing' : '').'.']);
        }

        return $id;
    }
}
