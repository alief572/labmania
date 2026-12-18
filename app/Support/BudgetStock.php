<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Budget Stock (RE budget_rutin Sendigs, BR-BR-01..13), USULAN menunggu BA.
 * Satu budget per gudang stok: kebutuhan per bulan tiap barang, harga acuan diambil dari master (accessories.price_ref_use) saat simpan.
 * Beda dari Sendigs (budget_rutin 06-findings): izin dicek di server (F-BR-02), header dibuat otomatis per gudang (F-BR-01), harga dibaca server
 * bukan dari POST klien, kebutuhan divalidasi (angka, tidak negatif), barang dicek ada, dan penyimpanan memakai transaksi dengan kunci header.
 * Sendigs menyimpan baris qty > 0 saja dan mengganti seluruh detail kode itu; perilaku itu dipertahankan.
 */
class BudgetStock
{
    public const ATTEMPTS = 3;

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HalfUp);
    }

    /** 10.00 menjadi "10", 2.50 menjadi "2.5" (tampilan kebutuhan). */
    private static function plain(BigDecimal $v): string
    {
        $s = (string) $v->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /** Gudang stok aktif (BR-BR-02): jenis stok, status Y, belum dihapus. */
    public static function warehouses()
    {
        return DB::table('warehouse as w')->leftJoin('budget_rutin_header as h', 'h.id_warehouse', '=', 'w.id')
            ->whereNull('w.deleted_date')->where('w.jenis', 'stok')->where('w.status', 'Y')
            ->select('w.id', 'w.kd_gudang', 'w.nm_gudang', 'h.code_budget', 'h.rev', DB::raw('COALESCE(h.modified_on, h.created_on) as last_update'));
    }

    public static function warehouse(int $id): object
    {
        return self::warehouses()->where('w.id', $id)->first() ?? abort(404);
    }

    /**
     * Form per kategori (BR-BR-04): semua barang kategori yang belum dihapus (nonaktif ikut), urut nama, dengan harga master saat ini dan kebutuhan tersimpan.
     *
     * @return array{warehouse:object,categories:list<array>,grand:string}
     */
    public static function form(int $warehouseId): array
    {
        $wh = self::warehouse($warehouseId);
        $saved = $wh->code_budget ? DB::table('budget_rutin_detail')->where('code_budget', $wh->code_budget)->pluck('kebutuhan_month', 'id_barang') : collect();
        $items = DB::table('accessories as a')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->whereNull('a.deleted_date')
            ->orderBy('a.stock_name')->get(['a.id', 'a.id_category', 'a.id_stock', 'a.stock_name', 'a.spec', 'a.status', 'a.price_ref_use', 'u.code as satuan'])->groupBy('id_category');
        $grand = BigDecimal::zero();
        $categories = [];
        foreach (DB::table('accessories_category')->whereNull('deleted_date')->orderBy('nm_category')->get(['id', 'nm_category']) as $c) {
            $subtotal = BigDecimal::zero();
            $rows = [];
            foreach ($items->get($c->id, collect()) as $i) {
                $qty = BigDecimal::of((string) ($saved[$i->id] ?? 0));
                $price = BigDecimal::of((string) ($i->price_ref_use ?? 0));
                $subtotal = $subtotal->plus($qty->multipliedBy($price)->toScale(2, RoundingMode::HalfUp));
                $rows[] = ['id' => (int) $i->id, 'kode' => $i->id_stock ?: '-', 'nama' => $i->stock_name, 'spec' => $i->spec, 'satuan' => strtoupper((string) ($i->satuan ?: 'PCS')),
                    'aktif' => $i->status === '1', 'harga' => self::money($price), 'qty' => $qty->isZero() ? '' : self::plain($qty)];
            }
            $grand = $grand->plus($subtotal);
            $categories[] = ['id' => (int) $c->id, 'nama' => strtoupper((string) $c->nm_category), 'items' => $rows, 'subtotal' => self::money($subtotal)];
        }

        return ['warehouse' => $wh, 'categories' => $categories, 'grand' => self::money($grand)];
    }

    /**
     * Simpan (BR-BR-06..08): ganti seluruh detail gudang dengan baris qty > 0, naikkan rev. Header dibuat bila belum ada.
     *
     * @param  array<int|string,mixed>  $qtys  id_barang => kebutuhan 1 bulan
     */
    public static function save(int $warehouseId, array $qtys): object
    {
        $wh = self::warehouse($warehouseId);
        $clean = [];
        foreach ($qtys as $id => $raw) {
            if (! is_numeric($id) || (int) $id < 1) {
                throw ValidationException::withMessages(['items' => 'Barang tidak valid.']);
            }
            $raw = trim(str_replace(',', '', (string) $raw));
            if ($raw === '') {
                continue;
            }
            if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $raw) !== 1) {
                throw ValidationException::withMessages(['items' => 'Kebutuhan 1 bulan harus angka tidak negatif (maksimal 7 digit, 2 desimal).']);
            }
            $qty = BigDecimal::of($raw);
            if ($qty->isPositive()) {
                $clean[(int) $id] = $qty;
            }
        }

        return DB::transaction(function () use ($wh, $clean) {
            $barang = DB::table('accessories as a')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->whereNull('a.deleted_date')->whereIn('a.id', array_keys($clean))
                ->get(['a.id', 'a.price_ref_use', 'u.code as satuan'])->keyBy('id');
            if ($missing = array_diff(array_keys($clean), $barang->keys()->all())) {
                throw ValidationException::withMessages(['items' => 'Barang tidak ditemukan atau sudah dihapus: #'.implode(', #', $missing).'.']);
            }
            $header = DB::table('budget_rutin_header')->where('id_warehouse', $wh->id)->lockForUpdate()->first();
            $old = $header ? DB::table('budget_rutin_detail')->where('code_budget', $header->code_budget)->get()->keyBy('id_barang') : collect();
            if (! $header) {
                $code = self::nextCode();
                DB::table('budget_rutin_header')->insert(['code_budget' => $code, 'id_warehouse' => $wh->id, 'tanggal' => today(), 'rev' => 0, 'created_by' => Auth::id(), 'created_on' => now()]);
                $header = DB::table('budget_rutin_header')->where('code_budget', $code)->lockForUpdate()->first();
            }
            DB::table('budget_rutin_detail')->where('code_budget', $header->code_budget)->delete();
            $total = BigDecimal::zero();
            $rows = [];
            foreach ($clean as $id => $qty) {
                $price = BigDecimal::of((string) ($barang[$id]->price_ref_use ?? 0))->toScale(2, RoundingMode::HalfUp);
                $line = $qty->multipliedBy($price)->toScale(2, RoundingMode::HalfUp);
                $total = $total->plus($line);
                $rows[] = ['code_budget' => $header->code_budget, 'id_barang' => $id, 'kebutuhan_month' => (string) $qty->toScale(2), 'satuan' => strtoupper((string) ($barang[$id]->satuan ?: 'PCS')),
                    'keterangan' => $old[$id]->keterangan ?? null, 'price_reference' => (string) $price, 'total_price' => (string) $line];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('budget_rutin_detail')->insert($chunk);
            }
            DB::table('budget_rutin_header')->where('code_budget', $header->code_budget)->update(['rev' => $header->rev + 1, 'modified_by' => Auth::id(), 'modified_on' => now()]);
            write_log('Budget Stock', 'Edit', 'Update Budget Stock '.$wh->nm_gudang.' ('.$header->code_budget.')', ['old' => $old->count().' barang', 'new' => count($rows).' barang, total '.self::money($total)],
                'budget_rutin_header', null, $header->code_budget);

            return (object) ['code' => $header->code_budget, 'rev' => $header->rev + 1, 'barang' => count($rows), 'total' => self::money($total)];
        }, self::ATTEMPTS);
    }

    /** Kode BUD{yymm}{3 digit} dengan reset bulanan; dipanggil di dalam transaksi. Kapasitas 999 per bulan, tidak dipotong diam-diam. */
    private static function nextCode(): string
    {
        $stem = 'BUD'.now()->format('ym');
        $max = 0;
        foreach (DB::table('budget_rutin_header')->where('code_budget', 'like', $stem.'%')->lockForUpdate()->pluck('code_budget') as $code) {
            if (preg_match('/^'.$stem.'(\d{3})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 999) {
            throw ValidationException::withMessages(['nomor' => 'Kode budget bulan ini sudah mencapai batas 999.']);
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Baris Excel satu gudang (BR-BR-10): harga dan total yang tersimpan. @return iterable<list<mixed>> */
    public static function excelRows(int $warehouseId): iterable
    {
        $wh = self::warehouse($warehouseId);
        $rows = $wh->code_budget ? DB::table('budget_rutin_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('accessories_category as c', 'c.id', '=', 'a.id_category')
            ->where('d.code_budget', $wh->code_budget)->orderBy('c.nm_category')->orderBy('a.stock_name')
            ->get(['c.nm_category', 'a.stock_name', 'a.spec', 'd.kebutuhan_month', 'd.satuan', 'd.price_reference', 'd.total_price']) : collect();
        yield ['#', 'Kategori', 'Nama Barang', 'Spesifikasi', 'Kebutuhan 1 Bulan', 'Satuan', 'Price Reference', 'Total Price'];
        $n = 0;
        $sum = BigDecimal::zero();
        foreach ($rows as $r) {
            $sum = $sum->plus(BigDecimal::of((string) $r->total_price));
            yield [++$n, strtoupper((string) $r->nm_category), $r->stock_name, $r->spec, (string) $r->kebutuhan_month, $r->satuan ?: 'PCS', (string) $r->price_reference, (string) $r->total_price];
        }
        yield ['', '', '', '', '', '', 'Total', self::money($sum)];
    }

    /**
     * Kompilasi (BR-BR-11): kolom = gudang ber-budget, baris = barang yang punya kebutuhan, sel = kebutuhan di gudang itu atau '-'.
     *
     * @return array{columns:list<array{id:int,nama:string}>,rows:list<array>}
     */
    public static function kompilasi(): array
    {
        $columns = DB::table('warehouse as w')->join('budget_rutin_header as h', 'h.id_warehouse', '=', 'w.id')->whereNull('w.deleted_date')->orderBy('w.nm_gudang')
            ->get(['w.id', 'w.nm_gudang', 'h.code_budget']);
        $map = DB::table('budget_rutin_detail')->whereIn('code_budget', $columns->pluck('code_budget'))->get(['code_budget', 'id_barang', 'kebutuhan_month'])
            ->groupBy('id_barang');
        $rows = [];
        foreach (DB::table('accessories as a')->leftJoin('accessories_category as c', 'c.id', '=', 'a.id_category')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')
            ->whereIn('a.id', $map->keys())->orderBy('c.nm_category')->orderBy('a.stock_name')->get(['a.id', 'c.nm_category', 'a.stock_name', 'a.spec', 'u.code as satuan']) as $a) {
            $cells = [];
            $total = BigDecimal::zero();
            foreach ($columns as $col) {
                $d = $map[$a->id]->firstWhere('code_budget', $col->code_budget);
                $cells[] = $d ? self::plain(BigDecimal::of((string) $d->kebutuhan_month)) : '-';
                $total = $total->plus($d ? BigDecimal::of((string) $d->kebutuhan_month) : BigDecimal::zero());
            }
            $rows[] = ['kategori' => strtoupper((string) $a->nm_category), 'nama' => $a->stock_name, 'spec' => $a->spec, 'satuan' => strtoupper((string) ($a->satuan ?: 'PCS')),
                'total' => self::plain($total), 'cells' => $cells];
        }

        return ['columns' => $columns->map(fn ($c) => ['id' => (int) $c->id, 'nama' => strtoupper($c->nm_gudang)])->all(), 'rows' => $rows];
    }
}
