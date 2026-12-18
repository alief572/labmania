<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adjustment Stock (specs/docs-to-be/fr-nfr-adjustment-stock.md, USULAN menunggu BA; asal perilaku: RE modul adjustment_stock Sendigs).
 * Koreksi stok satu barang di satu gudang stok: PLUS menambah, MINUS mengurangi, dengan No BA; tanpa cost book, jurnal, approval, dan edit/hapus (Mutasi tidak dibawa).
 * Beda dari Sendigs: izin per aksi; tipe, gudang, barang, dan qty divalidasi server; stok diubah di dalam transaksi yang sama dengan header (Sendigs: setelah commit) dan dikunci FOR UPDATE;
 * MINUS ditolak bila stok kurang (Sendigs: bisa negatif); nomor memakai urutan TRA bersama Incoming, dikunci + UNIQUE; tanpa SQL mentah; pengurutan daftar sesuai kolom tampil.
 */
class AdjustmentStock
{
    public const MENU = 'adjustment_stock';

    public const CATEGORY = 'adjustment stock';

    public const TIPE = ['plus' => 'PLUS', 'minus' => 'MINUS'];

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    public static function plain(mixed $v, int $scale = 4): string
    {
        $s = (string) self::dec($v)->toScale($scale, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    // ---- pilihan -----------------------------------------------------------------------------------------------------------------

    /** Gudang tujuan: aktif dan berjenis stok. @return list<array{id:int,nama:string}> */
    public static function warehouses(): array
    {
        return DB::table('warehouse')->where('jenis', 'stok')->where('status', 'Y')->whereNull('deleted_date')->orderBy('nm_gudang')->get(['id', 'nm_gudang'])
            ->map(fn ($w) => ['id' => (int) $w->id, 'nama' => $w->nm_gudang])->all();
    }

    /** Barang stok (Sendigs: semua accessories yang belum dihapus). @return list<array{id:int,nama:string}> */
    public static function materials(): array
    {
        return DB::table('accessories')->whereNull('deleted_date')->orderBy('stock_name')->get(['id', 'stock_name'])->map(fn ($m) => ['id' => (int) $m->id, 'nama' => (string) $m->stock_name])->all();
    }

    // ---- simpan ------------------------------------------------------------------------------------------------------------------

    private static function qty(mixed $v): BigDecimal
    {
        $s = is_scalar($v) && ! is_bool($v) ? trim(str_replace(',', '', (string) $v)) : '';
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $s) !== 1 || ! self::dec($s)->isPositive()) {
            self::fail('qty_oke', 'Qty harus angka lebih besar dari 0 (maksimal 2 desimal).');
        }

        return self::dec($s)->toScale(4);
    }

    private static function text(mixed $v, string $field, string $label, int $max, bool $required): ?string
    {
        $s = is_string($v) ? trim($v) : '';
        if ($required && $s === '') {
            self::fail($field, $label.' is Empty, please input first ...');
        }
        if (mb_strlen($s) > $max) {
            self::fail($field, $label.' maksimal '.$max.' karakter.');
        }

        return $s === '' ? null : $s;
    }

    /**
     * Koreksi stok (satu transaksi): header, detail, stok, dan kartu stok.
     *
     * @param  array{adjustment_type?:mixed,id_gudang?:mixed,id_material?:mixed,qty_oke?:mixed,pic?:mixed,no_ba?:mixed,keterangan?:mixed}  $in
     */
    public static function adjust(array $in): object
    {
        $tipe = is_string($in['adjustment_type'] ?? null) && isset(self::TIPE[$in['adjustment_type']]) ? $in['adjustment_type'] : null;
        if ($tipe === null) {
            self::fail('adjustment_type', 'Adjustment type is Empty, please input first ...');
        }
        $gudang = is_scalar($in['id_gudang'] ?? null) && ctype_digit((string) $in['id_gudang']) ? (int) $in['id_gudang'] : 0;
        $barang = is_scalar($in['id_material'] ?? null) && ctype_digit((string) $in['id_material']) ? (int) $in['id_material'] : 0;
        if ($barang < 1) {
            self::fail('id_material', 'Material is Empty, please input first ...');
        }
        $pic = self::text($in['pic'] ?? null, 'pic', 'PIC', 100, true);
        $qty = self::qty($in['qty_oke'] ?? null);
        $noBa = self::text($in['no_ba'] ?? null, 'no_ba', 'No BA', 100, true);
        $note = self::text($in['keterangan'] ?? null, 'keterangan', 'Keterangan', 1000, false);

        return DB::transaction(function () use ($tipe, $gudang, $barang, $pic, $qty, $noBa, $note) {
            $wh = DB::table('warehouse')->where('id', $gudang)->where('jenis', 'stok')->where('status', 'Y')->whereNull('deleted_date')->first() ?? self::fail('id_gudang', 'Gudang is Empty, please input first ...');
            $mat = DB::table('accessories')->where('id', $barang)->whereNull('deleted_date')->first(['id', 'stock_name']) ?? self::fail('id_material', 'Barang tidak ditemukan.');
            DB::table('warehouse_stock')->insertOrIgnore(['id_material' => $barang, 'id_gudang' => $wh->id, 'qty_stock' => 0]);
            $stock = DB::table('warehouse_stock')->where('id_material', $barang)->where('id_gudang', $wh->id)->lockForUpdate()->first();
            $before = self::dec($stock->qty_stock);
            if ($tipe === 'minus' && $qty->isGreaterThan($before)) {
                self::fail('qty_oke', $mat->stock_name.': stok tidak cukup (stok '.self::plain($before).', diminta '.self::plain($qty).').');
            }
            $after = $tipe === 'plus' ? $before->plus($qty) : $before->minus($qty);
            $now = now();
            $kode = IncomingStok::nextKode();
            $adj = DB::table('warehouse_adjustment')->insertGetId(['kode_trans' => $kode, 'tanggal' => today()->toDateString(), 'category' => self::CATEGORY, 'adjustment_type' => $tipe, 'id_gudang_ke' => $wh->id,
                'pic' => $pic, 'note' => $note, 'jumlah_mat' => (string) $qty, 'created_by' => Auth::id(), 'created_date' => $now]);
            DB::table('warehouse_adjustment_detail')->insert(['id_adjustment' => $adj, 'kode_trans' => $kode, 'id_material' => $barang, 'nm_material' => $mat->stock_name, 'tipe' => 'adjustment', 'id_sumber_detail' => null,
                'qty_order' => (string) $qty, 'qty_oke' => (string) $qty, 'qty_gudang' => (string) $qty, 'harga' => '0', 'keterangan' => $note, 'no_ba' => $noBa]);
            DB::table('warehouse_stock')->where('id', $stock->id)->update(['qty_stock' => (string) $after, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            DB::table('warehouse_history')->insert(['id_material' => $barang, 'id_gudang' => $wh->id, 'no_trans' => $kode, 'jenis' => 'adjustment_'.$tipe, 'qty' => (string) $qty, 'stok_sebelum' => (string) $before,
                'stok_sesudah' => (string) $after, 'ket' => ($tipe === 'plus' ? 'penambahan gudang ' : 'pengurangan gudang ').$tipe, 'created_by' => Auth::id(), 'created_date' => $now]);
            write_log('Adjustment Stock', 'Tambah', 'Adjustment '.self::TIPE[$tipe].' '.$kode.' '.$mat->stock_name.' di '.$wh->nm_gudang, ['new' => (array) DB::table('warehouse_adjustment')->where('id', $adj)->first(), 'no_ba' => $noBa],
                'warehouse_adjustment', $adj, $kode);

            return (object) ['id' => $adj, 'kode_trans' => $kode];
        }, self::ATTEMPTS);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('warehouse_adjustment as a')->join('warehouse_adjustment_detail as d', 'd.id_adjustment', '=', 'a.id')->leftJoin('warehouse as w', 'w.id', '=', 'a.id_gudang_ke')
            ->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')->where('a.category', self::CATEGORY)
            ->select(['a.id', 'a.kode_trans', 'a.adjustment_type', 'a.jumlah_mat', 'a.pic', 'a.note', 'a.created_date', 'd.id_material', 'd.nm_material', 'd.no_ba', 'u.nm_lengkap as oleh']);
    }

    public static function filter(Builder $q, ?string $type, ?int $material): void
    {
        $q->when($type, fn ($w, $v) => $w->where('a.adjustment_type', $v))->when($material, fn ($w, $v) => $w->where('d.id_material', $v));
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $p = self::like($v);
            $w->where(fn ($z) => $z->whereRaw("a.kode_trans like ? escape '!'", [$p])->orWhereRaw("w.nm_gudang like ? escape '!'", [$p])->orWhereRaw("a.pic like ? escape '!'", [$p])
                ->orWhereRaw("d.no_ba like ? escape '!'", [$p])->orWhereRaw("d.nm_material like ? escape '!'", [$p])->orWhereRaw("a.adjustment_type like ? escape '!'", [$p]));
        });
    }

    /** Kolom DataTables → kolom urut, sesuai kolom yang tampil (Sendigs salah memetakan indeks sehingga urut tidak bekerja). */
    public static function sortColumns(): array
    {
        return [null, 'a.kode_trans', 'a.adjustment_type', 'd.nm_material', 'a.jumlah_mat', 'a.pic', 'd.no_ba', 'a.note', 'u.nm_lengkap', 'a.created_date'];
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'kode_trans' => $r->kode_trans, 'tipe' => mb_strtoupper((string) $r->adjustment_type), 'barang' => mb_strtoupper((string) $r->nm_material), 'qty' => self::plain($r->jumlah_mat, 2),
            'pic' => mb_strtoupper((string) $r->pic), 'no_ba' => mb_strtoupper((string) $r->no_ba), 'note' => mb_strtoupper((string) $r->note), 'oleh' => $r->oleh, 'created_date' => $r->created_date];
    }
}
