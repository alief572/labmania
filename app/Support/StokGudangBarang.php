<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock / Stok Gudang Barang (specs/docs-to-be/fr-nfr-stok-gudang-barang.md, USULAN menunggu BA; asal perilaku: RE modul stok_gudang_barang Sendigs).
 * Laporan baca-saja: semua barang untuk satu gudang stok dengan stok packing/unit, riwayat kartu stok per barang, filter kategori dan tanggal lampau, dan unduh Excel.
 * Beda dari Sendigs: izin untuk semua endpoint; gudang, kategori, dan tanggal divalidasi; stok lampau dihitung dari kartu stok (Sendigs: tabel snapshot dan join tabel lama yang salah);
 * tanpa SQL mentah; urut daftar di-whitelist; Dari/Ke Gudang pada riwayat diturunkan dari jenis transaksi karena kartu stok Labmania tidak menyimpan kolom itu.
 */
class StokGudangBarang
{
    public const MENU = 'stok_gudang_barang';

    public const HISTORY_LIMIT = 1000;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    public static function plain(mixed $v, int $scale = 2): string
    {
        return (string) self::dec($v)->toScale($scale, RoundingMode::HalfUp);
    }

    private static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    // ---- pilihan -----------------------------------------------------------------------------------------------------------------

    /** Gudang berjenis stok yang belum dihapus (aktif maupun nonaktif, seperti Sendigs). @return list<array{id:int,nama:string}> */
    public static function warehouses(): array
    {
        return DB::table('warehouse')->where('jenis', 'stok')->whereNull('deleted_date')->orderBy('id')->get(['id', 'nm_gudang'])->map(fn ($w) => ['id' => (int) $w->id, 'nama' => $w->nm_gudang])->all();
    }

    /** @return list<array{id:int,nama:string}> */
    public static function categories(): array
    {
        return DB::table('accessories_category')->whereNull('deleted_date')->orderBy('nm_category')->get(['id', 'nm_category'])->map(fn ($c) => ['id' => (int) $c->id, 'nama' => (string) $c->nm_category])->all();
    }

    /** Tanggal terakhir yang boleh dipilih (kemarin, seperti Sendigs). */
    public static function maxDate(): string
    {
        return today()->subDay()->toDateString();
    }

    /**
     * Validasi filter: gudang stok yang ada, kategori yang ada (atau kosong), tanggal Y-m-d valid paling lambat kemarin (atau kosong).
     *
     * @return array{gudang:object,category:?int,date:?string}
     */
    public static function resolve(mixed $gudang, mixed $category, mixed $date): array
    {
        $id = is_scalar($gudang) && ctype_digit((string) $gudang) ? (int) $gudang : 0;
        $wh = DB::table('warehouse')->where('id', $id)->where('jenis', 'stok')->whereNull('deleted_date')->first() ?? self::fail('gudang', 'Warehouse tidak ditemukan.');
        $cat = null;
        if ($category !== null && $category !== '' && $category !== '0') {
            $cat = is_scalar($category) && ctype_digit((string) $category) ? (int) $category : 0;
            if (! DB::table('accessories_category')->where('id', $cat)->whereNull('deleted_date')->exists()) {
                self::fail('category', 'Kategori tidak ditemukan.');
            }
        }
        $d = null;
        if ($date !== null && $date !== '') {
            $ok = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
            if (! $ok || $date > self::maxDate()) {
                self::fail('date', 'Tanggal harus valid dan paling lambat kemarin.');
            }
            $d = $date;
        }

        return ['gudang' => $wh, 'category' => $cat, 'date' => $d];
    }

    // ---- daftar ------------------------------------------------------------------------------------------------------------------

    /** Semua barang belum dihapus dengan stok di gudang tersebut (saat ini atau pada akhir tanggal $date dari kartu stok); tanpa riwayat = 0. */
    public static function listQuery(int $gudang, ?int $category, ?string $date): Builder
    {
        $q = DB::table('accessories as a')->leftJoin('accessories_category as c', 'c.id', '=', 'a.id_category')->leftJoin('ms_satuan as p', 'p.id', '=', 'a.id_unit_gudang')
            ->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->whereNull('a.deleted_date');
        if ($date === null) {
            $q->leftJoin('warehouse_stock as s', fn ($j) => $j->on('s.id_material', '=', 'a.id')->where('s.id_gudang', $gudang))->addSelect(DB::raw('coalesce(s.qty_stock, 0) as stok'));
        } else {
            $last = DB::table('warehouse_history')->where('id_gudang', $gudang)->where('created_date', '<', \Carbon\Carbon::parse($date)->addDay()->toDateString().' 00:00:00')
                ->groupBy('id_material')->select('id_material', DB::raw('max(id) as mid'));
            $q->leftJoinSub($last, 'm', 'm.id_material', '=', 'a.id')->leftJoin('warehouse_history as hs', 'hs.id', '=', 'm.mid')->addSelect(DB::raw('coalesce(hs.stok_sesudah, 0) as stok'));
        }

        return $q->when($category, fn ($w, $v) => $w->where('a.id_category', $v))
            ->addSelect(['a.id', 'a.id_stock as kode', 'a.stock_name as nama', 'c.nm_category as kategori', 'p.code as unit_packing', 'u.code as unit', 'a.konversi']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $p = self::like($v);
            $w->where(fn ($z) => $z->whereRaw("a.id_stock like ? escape '!'", [$p])->orWhereRaw("a.stock_name like ? escape '!'", [$p])->orWhereRaw("c.nm_category like ? escape '!'", [$p]));
        });
    }

    /** Kolom DataTables → kolom urut; hanya Category, Code, dan Nama Barang yang dapat diurutkan (sama dengan Sendigs). */
    public static function sortColumns(): array
    {
        return [null, 'c.nm_category', 'a.id_stock', 'a.stock_name', null, null, null, null, null, null];
    }

    /** Stok packing = stok ÷ konversi bila keduanya > 0, selain itu 0 (Sendigs). */
    public static function packing(mixed $stok, mixed $konversi): string
    {
        $s = self::dec($stok);
        $k = self::dec($konversi ?? 0);

        return $s->isPositive() && $k->isPositive() ? self::plain($s->dividedBy($k, 6, RoundingMode::HalfUp)) : '0.00';
    }

    public static function rowView(object $r, string $gudang): array
    {
        return ['id' => (int) $r->id, 'kategori' => mb_strtoupper((string) $r->kategori), 'kode' => (string) $r->kode, 'nama' => mb_strtoupper((string) $r->nama), 'gudang' => mb_strtoupper($gudang),
            'unit_packing' => mb_strtoupper((string) $r->unit_packing), 'stok_packing' => self::packing($r->stok, $r->konversi), 'konversi' => self::plain($r->konversi ?? 0), 'stok' => self::plain($r->stok),
            'unit' => mb_strtoupper((string) $r->unit)];
    }

    // ---- riwayat -----------------------------------------------------------------------------------------------------------------

    /** Dari/Ke Gudang diturunkan dari jenis kartu stok (kolom itu tidak disimpan di Labmania). @return array{string,string} */
    private static function route(string $jenis, string $gudang): array
    {
        return match ($jenis) {
            'incoming' => ['INCOMING', $gudang],
            'outgoing' => [$gudang, '-'],
            'adjustment_plus' => ['ADJUSTMENT PLUS', $gudang],
            'adjustment_minus' => ['ADJUSTMENT MINUS', $gudang],
            default => ['-', $gudang],
        };
    }

    private static function historyQuery(int $gudang, int $material): Builder
    {
        return DB::table('warehouse_history as h')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')->where('h.id_gudang', $gudang)->where('h.id_material', $material)
            ->select(['h.id', 'h.created_date', 'h.jenis', 'h.qty', 'h.stok_sebelum', 'h.stok_sesudah', 'h.no_trans', 'h.ket', 'u.nm_lengkap as oleh']);
    }

    private static function historyRow(object $r, string $gudang): array
    {
        [$dari, $ke] = self::route((string) $r->jenis, mb_strtoupper($gudang));

        return ['id' => (int) $r->id, 'tanggal' => $r->created_date, 'oleh' => mb_strtoupper((string) $r->oleh), 'dari' => $dari, 'ke' => $ke, 'qty' => self::plain($r->qty), 'awal' => self::plain($r->stok_sebelum),
            'akhir' => self::plain($r->stok_sesudah), 'no_trans' => (string) $r->no_trans, 'ket' => mb_strtolower((string) $r->ket)];
    }

    /**
     * Riwayat satu barang di satu gudang stok: HISTORY_LIMIT baris terbaru, ditampilkan urut naik. 404 bila gudang atau barang tidak ada.
     *
     * @return array{gudang:string,barang:string,truncated:bool,rows:list<array<string,mixed>>}
     */
    public static function history(int $gudang, int $material): array
    {
        $wh = DB::table('warehouse')->where('id', $gudang)->where('jenis', 'stok')->whereNull('deleted_date')->first() ?? abort(404);
        $mat = DB::table('accessories')->where('id', $material)->first(['stock_name']) ?? abort(404);
        $rows = self::historyQuery($gudang, $material)->orderByDesc('h.id')->limit(self::HISTORY_LIMIT + 1)->get();
        $truncated = $rows->count() > self::HISTORY_LIMIT;

        return ['gudang' => mb_strtoupper($wh->nm_gudang), 'barang' => mb_strtoupper((string) $mat->stock_name), 'truncated' => $truncated,
            'rows' => $rows->take(self::HISTORY_LIMIT)->reverse()->values()->map(fn ($r) => self::historyRow($r, $wh->nm_gudang))->all()];
    }

    // ---- Excel -------------------------------------------------------------------------------------------------------------------

    /**
     * Baris Excel daftar stok (kolom Sendigs; "ID PROGRAM" yang salah label menjadi "ID BARANG"). Xlsx menulis semua sel sebagai teks sehingga tidak dibaca sebagai rumus.
     *
     * @return \Generator<int,list<mixed>>
     */
    public static function exportRows(object $gudang, ?int $category, ?string $date): \Generator
    {
        yield ['#', 'ID BARANG', 'CATEGORY', 'CODE', 'NM BARANG', 'WAREHOUSE', 'STOK PACKING', 'UNIT PACKING', 'CONVERTION', 'STOK', 'UNIT'];
        $n = 0;
        foreach (self::listQuery((int) $gudang->id, $category, $date)->orderBy('c.nm_category')->orderBy('a.id')->cursor() as $r) {
            $v = self::rowView($r, $gudang->nm_gudang);
            yield [++$n, $v['id'], $v['kategori'], $v['kode'], $v['nama'], $v['gudang'], $v['stok_packing'], $v['unit_packing'], $v['konversi'], $v['stok'], $v['unit']];
        }
    }

    /** @return \Generator<int,list<mixed>> */
    public static function exportHistoryRows(int $gudang, int $material): \Generator
    {
        $wh = DB::table('warehouse')->where('id', $gudang)->where('jenis', 'stok')->whereNull('deleted_date')->first() ?? abort(404);
        $mat = DB::table('accessories')->where('id', $material)->first(['stock_name']) ?? abort(404);
        yield ['#', 'NM BARANG', 'GUDANG DARI', 'GUDANG KE', 'QTY', 'QTY AWAL', 'QTY AKHIR', 'NO TRANS', 'KET', 'BY', 'DATED'];
        $n = 0;
        foreach (self::historyQuery($gudang, $material)->orderBy('h.id')->cursor() as $r) {
            $v = self::historyRow($r, $wh->nm_gudang);
            yield [++$n, $mat->stock_name, $v['dari'], $v['ke'], $v['qty'], $v['awal'], $v['akhir'], $v['no_trans'], $v['ket'], $v['oleh'], $v['tanggal']];
        }
    }
}
