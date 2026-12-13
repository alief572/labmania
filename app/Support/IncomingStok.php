<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Incoming Stok (specs/docs-to-be/fr-nfr-incoming-stok.md, USULAN menunggu BA; asal perilaku: RE modul incoming_stok Sendigs, jalur Kasbon dan Cash).
 * Penerimaan barang stok ke gudang dari Kasbon PR (PR stok) atau Pembelian Cash/Direct Payment (PR stok). Simpan langsung menambah stok, kartu stok, dan HPP moving average per gudang;
 * tanpa approval dan tanpa jurnal. Beda dari Sendigs: izin per aksi; qty dibatasi sisa yang dihitung ulang server, barang dan harga dibaca dari dokumen sumber (bukan klien);
 * satu transaksi dengan kunci baris (stok, dokumen, baris sumber) sehingga tidak ada penerimaan ganda; satuan konsisten lewat konversi; nomor dikunci + UNIQUE; tanpa SQL mentah.
 */
class IncomingStok
{
    public const MENU = 'incoming_stok';

    public const SUMBER = ['kasbon' => 'Kasbon', 'cash' => 'Pembelian Cash', 'po' => 'Purchase Order'];

    /** Kolom baris sumber yang menunjuk dokumennya. */
    private const DOC_KEY = ['kasbon' => 'id_kasbon', 'cash' => 'id_pr_stok', 'po' => 'id_po'];

    private const DOC_TABLE = ['kasbon' => 'kasbon_pr', 'cash' => 'pr_stok_header', 'po' => 'tr_purchase_order'];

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

    // ---- sumber ------------------------------------------------------------------------------------------------------------------

    /** Baris sumber dengan sisa: id, id_material, kode, nama, unit, qty (dokumen), qty_in (diterima), sisa, harga, konversi. */
    private static function lineQuery(string $sumber): Builder
    {
        $received = fn (string $tipe, string $col) => DB::raw('(select coalesce(sum(w.qty_oke), 0) from warehouse_adjustment_detail w where w.tipe = \''.$tipe.'\' and w.id_sumber_detail = '.$col.') as qty_in');
        if ($sumber === 'kasbon') {
            return DB::table('kasbon_pr_detail as d')->join('kasbon_pr as h', 'h.id', '=', 'd.id_kasbon')->join('pr_stok_detail as s', 's.id', '=', 'd.ref_detail_id')->join('accessories as a', 'a.id', '=', 's.id_barang')
                ->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->where('h.jenis_pr', 'stok')->where('h.phase', 'disetujui')
                ->select(['d.id', 'd.id_kasbon as id_dokumen', 'a.id as id_material', 'a.id_stock as kode', 'a.stock_name as nama', 'u.nama as unit', 'd.qty', 'd.harga', 'a.konversi', $received('kasbon', 'd.id')]);
        }
        if ($sumber === 'po') {
            // PO stok yang disetujui dan belum closed; harga HPP sudah setelah diskon dikali kurs (tanpa PPN dan biaya kirim).
            return DB::table('tr_purchase_order_detail as d')->join('tr_purchase_order as h', 'h.id', '=', 'd.id_po')->join('accessories as a', 'a.id', '=', 'd.id_material')
                ->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->where('h.jenis', 'stok')->where('h.status', 'disetujui')->whereNull('h.closed_date')
                ->select(['d.id', 'd.id_po as id_dokumen', 'a.id as id_material', 'a.id_stock as kode', 'a.stock_name as nama', 'u.nama as unit', 'd.qty', 'd.harga_hpp as harga', 'd.konversi', $received('po', 'd.id')]);
        }

        return DB::table('pr_stok_detail as d')->join('pr_stok_header as h', 'h.id', '=', 'd.id_pr_stok')->join('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')
            ->where('h.metode_pembelian', '3')->whereNotNull('h.app_by')->whereNull('h.tolak_by')->whereNull('h.closed_date')->where('d.status_app', 'Y')->where('d.qty', '>', 0)
            ->select(['d.id', 'd.id_pr_stok as id_dokumen', 'a.id as id_material', 'a.id_stock as kode', 'a.stock_name as nama', 'u.nama as unit', 'd.qty', 'd.harga', 'a.konversi', $received('cash', 'd.id')]);
    }

    /** Nomor PR yang termuat di PO, dipotong agar muat di kolom no_pr penerimaan (30 karakter). */
    private static function poPr(int $idPo): string
    {
        $all = DB::table('tr_purchase_order_detail')->where('id_po', $idPo)->orderBy('id')->pluck('no_pr')->unique()->implode(', ');

        return mb_strlen($all) > 30 ? mb_substr($all, 0, 29).'…' : $all;
    }

    private static function lineRow(object $r): array
    {
        $sisa = self::dec($r->qty)->minus((string) $r->qty_in);

        return ['id' => (int) $r->id, 'id_material' => (int) $r->id_material, 'kode' => $r->kode, 'nama' => $r->nama, 'unit' => $r->unit, 'qty' => self::plain($r->qty), 'qty_in' => self::plain($r->qty_in),
            'sisa' => self::plain($sisa->isNegative() ? 0 : $sisa), 'harga' => self::plain($r->harga), 'konversi' => self::plain($r->konversi ?: 1)];
    }

    /**
     * Dokumen yang masih punya sisa untuk diterima.
     *
     * @return list<array{id:int,no_dokumen:string,no_pr:string,tanggal:?string}>
     */
    public static function documents(string $sumber): array
    {
        if (! isset(self::SUMBER[$sumber])) {
            self::fail('sumber', 'Sumber tidak dikenal.');
        }
        if ($sumber === 'po' && ! \Illuminate\Support\Facades\Schema::hasTable('tr_purchase_order')) {
            return [];
        }
        $open = fn (Builder $q) => $q->whereRaw('(d.qty - (select coalesce(sum(w.qty_oke), 0) from warehouse_adjustment_detail w where w.tipe = ? and w.id_sumber_detail = d.id)) > 0', [$sumber]);
        $ids = $open(self::lineQuery($sumber))->distinct()->pluck('id_dokumen')->all();
        if ($ids === []) {
            return [];
        }
        if ($sumber === 'kasbon') {
            return DB::table('kasbon_pr')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_doc', 'no_pr', 'tgl_doc'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'no_dokumen' => $r->no_doc, 'no_pr' => $r->no_pr, 'tanggal' => $r->tgl_doc])->all();
        }

        if ($sumber === 'po') {
            return DB::table('tr_purchase_order')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_surat', 'tanggal'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'no_dokumen' => $r->no_surat, 'no_pr' => self::poPr((int) $r->id), 'tanggal' => $r->tanggal])->all();
        }

        return DB::table('pr_stok_header')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_pr', 'tgl_pr'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'no_dokumen' => $r->no_pr, 'no_pr' => $r->no_pr, 'tanggal' => $r->tgl_pr])->all();
    }

    /** Baris satu dokumen yang masih punya sisa. @return list<array<string,mixed>> */
    public static function items(string $sumber, int $idDokumen): array
    {
        if (! isset(self::SUMBER[$sumber])) {
            self::fail('sumber', 'Sumber tidak dikenal.');
        }
        $q = self::lineQuery($sumber)->where('d.'.self::DOC_KEY[$sumber], $idDokumen)->orderBy('d.id');

        return array_values(array_filter(array_map(fn ($r) => self::lineRow($r), $q->get()->all()), fn ($l) => self::dec($l['sisa'])->isPositive()));
    }

    /** Gudang tujuan: aktif dan berjenis stok. @return list<array{id:int,nama:string}> */
    public static function warehouses(): array
    {
        return DB::table('warehouse')->where('jenis', 'stok')->where('status', 'Y')->whereNull('deleted_date')->orderBy('nm_gudang')->get(['id', 'nm_gudang'])
            ->map(fn ($w) => ['id' => (int) $w->id, 'nama' => $w->nm_gudang])->all();
    }

    // ---- nomor -------------------------------------------------------------------------------------------------------------------

    /** TRA + yymm + 4 digit; dikunci, dipanggil di dalam transaksi. kode_trans juga UNIQUE. */
    public static function nextKode(): string
    {
        $stem = 'TRA'.now()->format('ym');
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
            self::fail('items', $label.': qty diterima harus angka lebih besar dari 0 (maksimal 4 desimal).');
        }

        return self::dec($s)->toScale(4);
    }

    /**
     * Terima barang (satu transaksi): header, detail, stok, kartu stok, dan cost book. Semua nilai dihitung server dari dokumen sumber.
     *
     * @param  array{sumber?:mixed,id_dokumen?:mixed,tanggal?:mixed,id_gudang?:mixed,pic?:mixed,note?:mixed,items?:mixed}  $in
     */
    public static function receive(array $in): object
    {
        $sumber = is_string($in['sumber'] ?? null) ? $in['sumber'] : '';
        if (! isset(self::SUMBER[$sumber])) {
            self::fail('sumber', 'Supplier / Sumber belum dipilih.');
        }
        $idDokumen = is_scalar($in['id_dokumen'] ?? null) && ctype_digit((string) $in['id_dokumen']) ? (int) $in['id_dokumen'] : 0;
        if ($idDokumen < 1) {
            self::fail('id_dokumen', 'Nomor Dokumen belum dipilih.');
        }
        $tgl = is_string($in['tanggal'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['tanggal']) === 1 && checkdate((int) substr($in['tanggal'], 5, 2), (int) substr($in['tanggal'], 8, 2), (int) substr($in['tanggal'], 0, 4)) ? $in['tanggal'] : null;
        if ($tgl === null) {
            self::fail('tanggal', 'Tanggal transaksi tidak valid.');
        }
        if ($tgl > today()->toDateString() || $tgl < today()->subDays(self::MAX_BACKDATE_DAYS)->toDateString()) {
            self::fail('tanggal', 'Tanggal transaksi tidak boleh ke depan atau lebih dari '.self::MAX_BACKDATE_DAYS.' hari ke belakang.');
        }
        $gudang = is_scalar($in['id_gudang'] ?? null) && ctype_digit((string) $in['id_gudang']) ? (int) $in['id_gudang'] : 0;
        $pic = is_string($in['pic'] ?? null) ? trim($in['pic']) : '';
        if ($pic === '' || mb_strlen($pic) > 100) {
            self::fail('pic', 'PIC wajib diisi (maksimal 100 karakter).');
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
                continue; // baris dikosongkan atau 0 = tidak diterima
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
            self::fail('items', 'Isi Qty Diterima minimal pada satu barang.');
        }
        if (count($items) > self::MAX_LINES) {
            self::fail('items', 'Maksimal '.self::MAX_LINES.' barang per penerimaan.');
        }
        ksort($items);

        return DB::transaction(function () use ($sumber, $idDokumen, $tgl, $gudang, $pic, $note, $items) {
            $wh = DB::table('warehouse')->where('id', $gudang)->where('jenis', 'stok')->where('status', 'Y')->whereNull('deleted_date')->first() ?? self::fail('id_gudang', 'Warehouse belum dipilih atau bukan gudang stok aktif.');
            $doc = DB::table(self::DOC_TABLE[$sumber])->where('id', $idDokumen)->lockForUpdate()->first();
            if (! $doc) {
                self::fail('id_dokumen', 'Dokumen tidak ditemukan.');
            }
            $noDok = match ($sumber) {
                'kasbon' => $doc->no_doc, 'po' => $doc->no_surat, default => $doc->no_pr
            };
            $noPr = $sumber === 'po' ? self::poPr($idDokumen) : $doc->no_pr;
            $lines = self::lineQuery($sumber)->whereIn('d.id', array_keys($items))->where('d.'.self::DOC_KEY[$sumber], $idDokumen)->orderBy('d.id')
                ->lockForUpdate()->get()->keyBy('id');
            $now = now();
            $kode = self::nextKode();
            $adj = DB::table('warehouse_adjustment')->insertGetId(['kode_trans' => $kode, 'tanggal' => $tgl, 'category' => 'incoming stok', 'sumber' => $sumber, 'id_dokumen' => $idDokumen, 'no_dokumen' => $noDok,
                'no_pr' => $noPr, 'id_gudang_ke' => $wh->id, 'pic' => $pic, 'note' => $note === '' ? null : $note, 'jumlah_mat' => 0, 'created_by' => Auth::id(), 'created_date' => $now]);
            $totalGudang = BigDecimal::zero();
            foreach ($items as $id => $it) {
                $line = $lines->get($id) ?? self::fail('items', 'Barang #'.$id.' bukan bagian dari dokumen '.$noDok.' atau sudah tidak dapat diterima.');
                $received = self::dec(DB::table('warehouse_adjustment_detail')->where('tipe', $sumber)->where('id_sumber_detail', $id)->sum('qty_oke'));
                $sisa = self::dec($line->qty)->minus($received);
                if ($it['qty']->isGreaterThan($sisa)) {
                    self::fail('items', $line->nama.': qty diterima ('.self::plain($it['qty']).') melebihi sisa dokumen ('.self::plain($sisa->isNegative() ? 0 : $sisa).').');
                }
                $konv = self::dec($line->konversi ?: 1);
                if (! $konv->isPositive()) {
                    $konv = BigDecimal::one();
                }
                $qtyGudang = $it['qty']->multipliedBy($konv)->toScale(4, RoundingMode::HalfUp);
                $harga = self::dec($line->harga);
                $value = $it['qty']->multipliedBy($harga)->toScale(2, RoundingMode::HalfUp);
                DB::table('warehouse_stock')->insertOrIgnore(['id_material' => $line->id_material, 'id_gudang' => $wh->id, 'qty_stock' => 0]);
                $stock = DB::table('warehouse_stock')->where('id_material', $line->id_material)->where('id_gudang', $wh->id)->lockForUpdate()->first();
                $before = self::dec($stock->qty_stock);
                $after = $before->plus($qtyGudang);
                $prevValue = self::dec(DB::table('tr_cost_book')->where('id_material', $line->id_material)->where('id_gudang', $wh->id)->orderByDesc('id')->value('value_neraca') ?? 0);
                $newValue = $prevValue->plus($value);
                $cost = $after->isPositive() ? $newValue->dividedBy($after, 4, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(4);
                DB::table('warehouse_stock')->where('id', $stock->id)->update(['qty_stock' => (string) $after, 'incoming' => DB::raw('incoming + '.$qtyGudang), 'updated_by' => Auth::id(), 'updated_date' => $now]);
                DB::table('warehouse_history')->insert(['id_material' => $line->id_material, 'id_gudang' => $wh->id, 'no_trans' => $kode, 'jenis' => 'incoming', 'qty' => (string) $qtyGudang, 'stok_sebelum' => (string) $before,
                    'stok_sesudah' => (string) $after, 'ket' => 'penambahan gudang', 'created_by' => Auth::id(), 'created_date' => $now]);
                DB::table('tr_cost_book')->insert(['no_costbook' => self::nextCostBook(), 'id_material' => $line->id_material, 'id_gudang' => $wh->id, 'tgl' => $tgl, 'no_transaksi' => $kode, 'jenis_transaksi' => 'In pembelian',
                    'qty' => (string) $qtyGudang, 'nilai_beli' => (string) $harga->toScale(4), 'costbook' => (string) $cost, 'value_transaksi' => (string) $value, 'value_neraca' => (string) $newValue->toScale(2, RoundingMode::HalfUp),
                    'created_by' => Auth::id(), 'created_date' => $now]);
                DB::table('warehouse_adjustment_detail')->insert(['id_adjustment' => $adj, 'kode_trans' => $kode, 'id_material' => $line->id_material, 'nm_material' => $line->nama, 'tipe' => $sumber, 'id_sumber_detail' => $id,
                    'qty_order' => (string) self::dec($line->qty)->toScale(4), 'qty_oke' => (string) $it['qty'], 'qty_gudang' => (string) $qtyGudang, 'harga' => (string) $harga->toScale(4), 'unit' => $line->unit, 'keterangan' => $it['keterangan']]);
                $totalGudang = $totalGudang->plus($qtyGudang);
            }
            DB::table('warehouse_adjustment')->where('id', $adj)->update(['jumlah_mat' => (string) $totalGudang]);
            if ($sumber === 'po') {
                // Jurnal persediaan penerimaan PO (seperti Sendigs); sumber lain belum menjurnal (Q-INS-01).
                PoInvoice::journalReceipt($idDokumen, $kode, $tgl, array_map(fn ($it) => (string) $it['qty'], $items));
            }
            write_log('Incoming Stok', 'Tambah', 'Incoming stok '.$kode.' dari '.self::SUMBER[$sumber].' '.$noDok.' ke '.$wh->nm_gudang, ['new' => (array) DB::table('warehouse_adjustment')->where('id', $adj)->first(), 'items' => count($items)],
                'warehouse_adjustment', $adj, $kode);

            return (object) ['id' => $adj, 'kode_trans' => $kode];
        }, self::ATTEMPTS);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('warehouse_adjustment as a')->join('warehouse as w', 'w.id', '=', 'a.id_gudang_ke')->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')->where('a.category', 'incoming stok')
            ->select(['a.id', 'a.kode_trans', 'a.tanggal', 'a.no_dokumen', 'a.no_pr', 'a.sumber', 'a.pic', 'a.jumlah_mat', 'a.created_date', 'w.nm_gudang', 'u.nm_lengkap as oleh']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, fn ($w, $v) => $w->where(fn ($z) => $z->where('a.kode_trans', 'like', '%'.$v.'%')->orWhere('a.no_dokumen', 'like', '%'.$v.'%')->orWhere('a.no_pr', 'like', '%'.$v.'%')
            ->orWhere('w.nm_gudang', 'like', '%'.$v.'%')->orWhere('a.pic', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'kode_trans' => $r->kode_trans, 'tanggal' => $r->tanggal, 'no_dokumen' => $r->no_dokumen, 'no_pr' => $r->no_pr, 'sumber' => $r->sumber, 'sumber_label' => self::SUMBER[$r->sumber] ?? $r->sumber,
            'gudang' => $r->nm_gudang, 'qty' => self::plain($r->jumlah_mat), 'pic' => $r->pic, 'oleh' => $r->oleh, 'created_date' => $r->created_date];
    }

    /** Satu penerimaan lengkap untuk detail dan cetak; 404 bila kode tidak ada. @return array<string,mixed> */
    public static function find(string $kode): array
    {
        $h = self::listQuery()->addSelect('a.note')->where('a.kode_trans', $kode)->first() ?? abort(404);
        $rows = DB::table('warehouse_adjustment_detail')->where('id_adjustment', $h->id)->orderBy('id')->get(['id', 'nm_material', 'qty_order', 'qty_oke', 'qty_gudang', 'unit', 'keterangan', 'harga']);

        return self::rowView($h) + ['note' => $h->note, 'items' => $rows->map(fn ($d) => ['id' => (int) $d->id, 'nama' => $d->nm_material, 'qty_order' => self::plain($d->qty_order), 'qty' => self::plain($d->qty_oke),
            'qty_gudang' => self::plain($d->qty_gudang), 'unit' => $d->unit, 'harga' => self::plain($d->harga), 'keterangan' => $d->keterangan])->all()];
    }
}
