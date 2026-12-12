<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Outgoing ATK Household (specs/docs-to-be/fr-nfr-outgoing-stok-atk.md, USULAN menunggu BA; asal perilaku: RE modul outgoing_stok_atk Sendigs).
 * Pengeluaran barang stok ATK/Household untuk satu Department. Simpan langsung mengurangi stok gudang, menulis kartu stok, dua baris cost book (Out dan In ke gudang kosong),
 * dan price_book_produksi, persis urutan Sendigs; tanpa approval, tanpa jurnal, tanpa edit/hapus.
 * Gudang mengikuti Sendigs (keputusan pengguna): stok dicek dan dikurangi di GUDANG_STOK, cost book Out dicatat di GUDANG_COSTBOOK, tujuan kosong.
 * Beda dari Sendigs: izin per aksi; department dan tanggal divalidasi; qty dibatasi stok yang dikunci (FOR UPDATE) dalam satu transaksi; barang dan HPP dibaca server;
 * nomor dikunci + UNIQUE; tanpa SQL mentah; detail/cetak memeriksa hak dan 404; endpoint edit dan kurang_stock Sendigs tidak dibawa.
 */
class OutgoingStokAtk
{
    public const MENU = 'outgoing_stok_atk';

    /** Gudang sumber stok (Sendigs: id 1, cek dan kurang stok). */
    public const GUDANG_STOK = 1;

    /** Gudang cost book Out (Sendigs: id 21 "GUDANG ATK/HOUSEHOLD"). */
    public const GUDANG_COSTBOOK = 21;

    public const NAMA_GUDANG_COSTBOOK = 'GUDANG ATK/HOUSEHOLD';

    public const CATEGORY = 'outgoing stok';

    public const MAX_LINES = 200;

    public const MAX_BACKDATE_DAYS = 31;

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

    /** Department aktif. @return list<array{id:int,nama:string}> */
    public static function departments(): array
    {
        return DB::table('ms_departemen')->where('aktif', 1)->orderBy('nama')->get(['id', 'nama'])->map(fn ($d) => ['id' => (int) $d->id, 'nama' => $d->nama])->all();
    }

    /** Barang stok dengan stok gudang sumber (Sendigs: semua accessories yang belum dihapus). */
    public static function barangQuery(): Builder
    {
        return DB::table('accessories as a')->leftJoin('accessories_category as z', 'z.id', '=', 'a.id_category')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')
            ->leftJoin('warehouse_stock as s', fn ($j) => $j->on('s.id_material', '=', 'a.id')->where('s.id_gudang', self::GUDANG_STOK))->whereNull('a.deleted_date')
            ->select(['a.id', 'a.id_stock as kode', 'a.stock_name as nama', 'z.nm_category as kategori', 'u.code as unit', DB::raw('coalesce(s.qty_stock, 0) as stok')]);
    }

    public static function barangSearch(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $p = self::like($v);
            $w->where(fn ($z) => $z->whereRaw("a.id_stock like ? escape '!'", [$p])->orWhereRaw("a.stock_name like ? escape '!'", [$p])->orWhereRaw("z.nm_category like ? escape '!'", [$p]));
        });
    }

    public static function barangRow(object $r): array
    {
        return ['id' => (int) $r->id, 'kode' => mb_strtoupper((string) $r->kode), 'nama' => mb_strtoupper((string) $r->nama), 'kategori' => mb_strtoupper((string) $r->kategori), 'unit' => mb_strtoupper((string) $r->unit),
            'stok' => self::plain($r->stok)];
    }

    // ---- nomor -------------------------------------------------------------------------------------------------------------------

    /** TRM + yymm + 4 digit; dikunci, dipanggil di dalam transaksi. kode_trans juga UNIQUE. */
    private static function nextKode(): string
    {
        $stem = 'TRM'.now()->format('ym');
        $max = 0;
        foreach (DB::table('warehouse_adjustment')->where('kode_trans', 'like', $stem.'%')->lockForUpdate()->pluck('kode_trans') as $code) {
            if (preg_match('/^'.$stem.'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 9999) {
            self::fail('nomor', 'Nomor transaksi bulan ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** CBO-YYYY-MM-NNNNNN per bulan, dikunci. */
    private static function nextCostBook(): string
    {
        $stem = 'CBO-'.now()->format('Y-m').'-';
        $max = 0;
        foreach (DB::table('tr_cost_book')->where('no_costbook', 'like', $stem.'%')->lockForUpdate()->pluck('no_costbook') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{6})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $stem.str_pad((string) ($max + 1), 6, '0', STR_PAD_LEFT);
    }

    // ---- simpan ------------------------------------------------------------------------------------------------------------------

    private static function qty(mixed $v, string $label): BigDecimal
    {
        $s = is_scalar($v) && ! is_bool($v) ? trim(str_replace(',', '', (string) $v)) : '';
        if (preg_match('/^\d{1,12}(\.\d{1,4})?$/', $s) !== 1 || ! self::dec($s)->isPositive()) {
            self::fail('items', $label.': qty harus angka lebih besar dari 0 (maksimal 4 desimal).');
        }

        return self::dec($s)->toScale(4);
    }

    private static function sumStock(int $material, array $jenis): BigDecimal
    {
        return self::dec(DB::table('warehouse_stock as s')->join('warehouse as w', 'w.id', '=', 's.id_gudang')->where('s.id_material', $material)->whereIn('w.jenis', $jenis)->sum('s.qty_stock') ?? 0);
    }

    /**
     * Keluarkan barang (satu transaksi): header, detail, stok, kartu stok, cost book (Out dan In), dan price_book_produksi. Semua nilai dihitung server.
     *
     * @param  array{id_dept?:mixed,tanggal?:mixed,pic?:mixed,note?:mixed,items?:mixed}  $in
     */
    public static function issue(array $in): object
    {
        $dept = is_scalar($in['id_dept'] ?? null) && ctype_digit((string) $in['id_dept']) ? (int) $in['id_dept'] : 0;
        if ($dept < 1 || ! DB::table('ms_departemen')->where('id', $dept)->where('aktif', 1)->exists()) {
            self::fail('id_dept', 'Department belum dipilih.');
        }
        $tgl = is_string($in['tanggal'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['tanggal']) === 1 && checkdate((int) substr($in['tanggal'], 5, 2), (int) substr($in['tanggal'], 8, 2), (int) substr($in['tanggal'], 0, 4)) ? $in['tanggal'] : null;
        if ($tgl === null) {
            self::fail('tanggal', 'Tanggal transaksi tidak valid.');
        }
        if ($tgl > today()->toDateString() || $tgl < today()->subDays(self::MAX_BACKDATE_DAYS)->toDateString()) {
            self::fail('tanggal', 'Tanggal transaksi tidak boleh ke depan atau lebih dari '.self::MAX_BACKDATE_DAYS.' hari ke belakang.');
        }
        $pic = is_string($in['pic'] ?? null) ? trim($in['pic']) : '';
        if (mb_strlen($pic) > 100) {
            self::fail('pic', 'PIC maksimal 100 karakter.');
        }
        $note = is_string($in['note'] ?? null) ? trim($in['note']) : '';
        if (mb_strlen($note) > 1000) {
            self::fail('note', 'Keterangan maksimal 1000 karakter.');
        }
        $raw = is_array($in['items'] ?? null) ? array_values($in['items']) : [];
        $items = [];
        foreach ($raw as $i => $r) {
            $r = is_array($r) ? $r : [];
            $qty = $r['qty'] ?? null;
            if ($qty === null || (is_scalar($qty) && (trim((string) $qty) === '' || (is_numeric(str_replace(',', '', (string) $qty)) && (float) str_replace(',', '', (string) $qty) == 0.0)))) {
                continue; // baris dikosongkan atau 0 = tidak dikeluarkan
            }
            $id = is_scalar($r['id'] ?? null) && ctype_digit((string) $r['id']) ? (int) $r['id'] : 0;
            if ($id < 1 || isset($items[$id])) {
                self::fail('items', 'Daftar barang tidak valid atau ada barang yang dikirim dua kali.');
            }
            $ket = is_string($r['keterangan'] ?? null) ? trim($r['keterangan']) : '';
            if (mb_strlen($ket) > 255) {
                self::fail('items', 'Keterangan barang maksimal 255 karakter.');
            }
            $items[$id] = ['qty' => self::qty($qty, 'Baris '.($i + 1)), 'keterangan' => $ket === '' ? null : $ket];
        }
        if ($items === []) {
            self::fail('items', 'Isi Request minimal pada satu barang.');
        }
        if (count($items) > self::MAX_LINES) {
            self::fail('items', 'Maksimal '.self::MAX_LINES.' barang per transaksi.');
        }
        ksort($items);

        return DB::transaction(function () use ($dept, $tgl, $pic, $note, $items) {
            foreach ([self::GUDANG_STOK, self::GUDANG_COSTBOOK] as $g) {
                if (! DB::table('warehouse')->where('id', $g)->exists()) {
                    self::fail('items', 'Gudang dengan id '.$g.' belum tersedia di master Warehouse.');
                }
            }
            $mats = DB::table('accessories as a')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->whereIn('a.id', array_keys($items))->whereNull('a.deleted_date')->get(['a.id', 'a.stock_name', 'u.code as unit'])->keyBy('id');
            $now = now();
            $kode = self::nextKode();
            $total = array_reduce($items, fn (BigDecimal $c, array $it) => $c->plus($it['qty']), BigDecimal::zero());
            $adj = DB::table('warehouse_adjustment')->insertGetId(['kode_trans' => $kode, 'tanggal' => $tgl, 'category' => self::CATEGORY, 'id_dept' => $dept, 'id_gudang_dari' => self::GUDANG_STOK, 'pic' => $pic,
                'note' => $note === '' ? null : $note, 'jumlah_mat' => (string) $total, 'created_by' => Auth::id(), 'created_date' => $now]);
            foreach ($items as $id => $it) {
                $mat = $mats->get($id) ?? self::fail('items', 'Barang #'.$id.' tidak ditemukan.');
                $stock = DB::table('warehouse_stock')->where('id_material', $id)->where('id_gudang', self::GUDANG_STOK)->lockForUpdate()->first();
                $before = self::dec($stock->qty_stock ?? 0);
                if (! $stock || $it['qty']->isGreaterThan($before)) {
                    self::fail('items', $mat->stock_name.': stok tidak cukup (stok '.self::plain($before).', diminta '.self::plain($it['qty']).').');
                }
                $after = $before->minus($it['qty']);
                $pusat = $before;
                $sub = self::sumStock($id, ['subgudang', 'stok']);
                $prod = self::sumStock($id, ['costcenter', 'produksi'])->plus($it['qty']);
                $cost = self::dec(DB::table('tr_cost_book')->where('id_material', $id)->where('id_gudang', self::GUDANG_COSTBOOK)->where('jenis_transaksi', 'In pembelian')->where('costbook', '>', 0)
                    ->orderByDesc('id')->value('costbook') ?? 0)->toScale(4, RoundingMode::HalfUp);
                $value = $it['qty']->multipliedBy($cost)->toScale(2, RoundingMode::HalfUp);
                $neraca = self::dec(DB::table('tr_cost_book')->where('id_material', $id)->where('id_gudang', self::GUDANG_COSTBOOK)->orderByDesc('id')->value('value_neraca') ?? 0);
                $base = ['id_material' => $id, 'id_gudang_dari' => self::GUDANG_COSTBOOK, 'nm_gudang_dari' => self::NAMA_GUDANG_COSTBOOK, 'id_gudang_ke' => null, 'nm_gudang_ke' => '', 'tgl' => $tgl,
                    'no_transaksi' => $kode, 'qty' => (string) $it['qty'], 'created_by' => Auth::id(), 'created_date' => $now];
                DB::table('tr_cost_book')->insert($base + ['no_costbook' => self::nextCostBook(), 'id_gudang' => self::GUDANG_COSTBOOK, 'jenis_transaksi' => 'Out ke Cost Center', 'nilai_beli' => '0',
                    'costbook' => (string) $cost, 'value_transaksi' => (string) $value, 'value_neraca' => (string) $neraca->minus($value)->toScale(2, RoundingMode::HalfUp)]);
                DB::table('tr_cost_book')->insert($base + ['no_costbook' => self::nextCostBook(), 'id_gudang' => null, 'jenis_transaksi' => 'In dari Gd. ATK/Household', 'nilai_beli' => (string) $cost,
                    'costbook' => (string) $cost, 'value_transaksi' => (string) $value, 'value_neraca' => (string) $value]);
                DB::table('price_book_produksi')->insert(['id_material' => $id, 'pusat' => (string) $pusat, 'subgudang' => (string) $sub, 'produksi' => (string) $prod, 'price_book' => (string) $cost, 'status' => 'Y',
                    'kode_trans' => $kode, 'updated_by' => Auth::id(), 'updated_date' => $now]);
                DB::table('warehouse_stock')->where('id', $stock->id)->update(['qty_stock' => (string) $after, 'outgoing' => DB::raw('outgoing + '.$it['qty']), 'updated_by' => Auth::id(), 'updated_date' => $now]);
                DB::table('warehouse_history')->insert(['id_material' => $id, 'id_gudang' => self::GUDANG_STOK, 'no_trans' => $kode, 'jenis' => 'outgoing', 'qty' => (string) $it['qty'], 'stok_sebelum' => (string) $before,
                    'stok_sesudah' => (string) $after, 'ket' => 'pengurangan gudang', 'created_by' => Auth::id(), 'created_date' => $now]);
                DB::table('warehouse_adjustment_detail')->insert(['id_adjustment' => $adj, 'kode_trans' => $kode, 'id_material' => $id, 'nm_material' => $mat->stock_name, 'tipe' => 'outgoing', 'id_sumber_detail' => null,
                    'qty_order' => (string) $it['qty'], 'qty_oke' => (string) $it['qty'], 'qty_gudang' => (string) $it['qty'], 'harga' => (string) $cost, 'unit' => $mat->unit, 'keterangan' => $it['keterangan']]);
            }
            write_log('Outgoing ATK', 'Tambah', 'Outgoing ATK '.$kode.' ('.count($items).' barang)', ['new' => (array) DB::table('warehouse_adjustment')->where('id', $adj)->first(), 'items' => count($items)],
                'warehouse_adjustment', $adj, $kode);

            return (object) ['id' => $adj, 'kode_trans' => $kode];
        }, self::ATTEMPTS);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('warehouse_adjustment as a')->leftJoin('ms_departemen as d', 'd.id', '=', 'a.id_dept')->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')->where('a.category', self::CATEGORY)
            ->select(['a.id', 'a.kode_trans', 'a.tanggal', 'a.pic', 'a.jumlah_mat', 'a.created_date', 'd.nama as departemen', 'u.nm_lengkap as oleh']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $p = self::like($v);
            $w->where(fn ($z) => $z->whereRaw("a.kode_trans like ? escape '!'", [$p])->orWhereRaw("d.nama like ? escape '!'", [$p])->orWhereRaw("a.pic like ? escape '!'", [$p])
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('warehouse_adjustment_detail as i')->join('accessories as m', 'm.id', '=', 'i.id_material')->whereColumn('i.kode_trans', 'a.kode_trans')
                    ->where(fn ($m) => $m->whereRaw("m.stock_name like ? escape '!'", [$p])->orWhereRaw("m.id_stock like ? escape '!'", [$p]))));
        });
    }

    /** Kolom DataTables → kolom urut (sama dengan Sendigs: 4 dan Option tidak dapat diurutkan). */
    public static function sortColumns(): array
    {
        return [null, 'a.kode_trans', 'a.tanggal', 'd.nama', null, 'a.jumlah_mat', 'a.pic', 'u.nm_lengkap', 'a.created_date', null];
    }

    /**
     * Baris barang per kode transaksi untuk kolom Detail Barang.
     *
     * @param  list<string>  $kodes
     * @return array<string,list<array{nama:string,qty:string,unit:string}>>
     */
    public static function itemsFor(array $kodes): array
    {
        if ($kodes === []) {
            return [];
        }
        $out = [];
        foreach (DB::table('warehouse_adjustment_detail as i')->leftJoin('accessories as m', 'm.id', '=', 'i.id_material')->whereIn('i.kode_trans', array_values(array_unique($kodes)))->orderBy('i.id')
            ->get(['i.kode_trans', 'i.id_material', 'i.nm_material', 'i.qty_order', 'i.unit', 'm.stock_name']) as $r) {
            $name = (string) ($r->stock_name ?? '') !== '' ? $r->stock_name : ((string) $r->nm_material !== '' ? $r->nm_material : 'Barang tidak tersedia (ID: '.$r->id_material.')');
            $out[$r->kode_trans][] = ['nama' => $name, 'qty' => self::plain($r->qty_order, 2), 'unit' => (string) $r->unit !== '' ? mb_strtoupper((string) $r->unit) : '-'];
        }

        return $out;
    }

    public static function rowView(object $r, array $items): array
    {
        return ['id' => (int) $r->id, 'kode_trans' => $r->kode_trans, 'tanggal' => $r->tanggal, 'departemen' => mb_strtoupper((string) $r->departemen), 'items' => $items[$r->kode_trans] ?? [],
            'qty' => self::plain($r->jumlah_mat), 'pic' => (string) $r->pic, 'oleh' => $r->oleh, 'created_date' => $r->created_date];
    }

    /** Satu transaksi lengkap untuk detail dan cetak; 404 bila kode tidak ada. @return array<string,mixed> */
    public static function find(string $kode): array
    {
        $h = self::listQuery()->addSelect('a.note')->where('a.kode_trans', $kode)->first() ?? abort(404);
        $rows = DB::table('warehouse_adjustment_detail as i')->leftJoin('accessories as m', 'm.id', '=', 'i.id_material')->where('i.id_adjustment', $h->id)->orderBy('i.id')
            ->get(['i.id', 'i.nm_material', 'm.id_stock as kode', 'i.qty_order', 'i.unit', 'i.keterangan']);

        return array_replace(self::rowView($h, []), ['note' => $h->note, 'items' => $rows->map(fn ($d) => ['id' => (int) $d->id, 'kode' => mb_strtoupper((string) $d->kode), 'nama' => mb_strtoupper((string) $d->nm_material),
            'qty' => self::plain($d->qty_order, 2), 'unit' => mb_strtoupper((string) $d->unit), 'keterangan' => $d->keterangan])->all()]);
    }

    /**
     * Baris Excel, satu baris per barang (Sendigs export_excel): mengikuti pencarian dan urutan aktif, dibaca per 150 transaksi.
     *
     * @return \Generator<int,list<mixed>>
     */
    public static function exportRows(?string $term, int $column, string $direction): \Generator
    {
        yield ['No', 'No Trans', 'Tanggal', 'Department', 'Nama Barang', 'Qty Barang', 'Satuan', 'PIC', 'By', 'Dated'];
        $sorts = self::sortColumns();
        $field = $sorts[$column] ?? $sorts[1];
        $dir = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $n = 0;
        $start = 0;
        do {
            $q = self::listQuery();
            self::search($q, $term);
            $heads = $q->orderBy($field, $dir)->orderByDesc('a.id')->offset($start)->limit(150)->get();
            $items = self::itemsFor($heads->pluck('kode_trans')->all());
            foreach ($heads as $h) {
                $lines = $items[$h->kode_trans] ?? [null];
                foreach ($lines as $l) {
                    yield [++$n, $h->kode_trans, date('d-M-Y', strtotime($h->tanggal)), mb_strtoupper((string) $h->departemen), $l['nama'] ?? 'Tidak ada detail barang', $l['qty'] ?? '', $l['unit'] ?? '-', (string) $h->pic,
                        $h->oleh ?: '-', date('d-M-Y H:i:s', strtotime((string) $h->created_date))];
                }
            }
            $start += $heads->count();
        } while ($heads->count() === 150);
    }
}
