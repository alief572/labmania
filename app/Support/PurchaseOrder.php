<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase Order, Approval PO, dan Closed PO (specs/docs-to-be/fr-nfr-purchase-order.md, USULAN menunggu BA; asal perilaku: RE purchase_order, approval_po, closed_po Sendigs).
 * Sumber: PR Stok, PR Departemen, PR Asset bermetode pembelian PO; satu PO satu jenis. Beda dari Sendigs: sisa PR dan seluruh angka dihitung server, PR dan PO dikunci,
 * nomor unik dibuat dalam transaksi, approval mencatat siapa dan memeriksa revisi, close dapat melepas sisa qty.
 */
class PurchaseOrder
{
    public const MENU = 'purchase_order';

    public const MENU_APPROVAL = 'approval_po';

    public const MENU_CLOSED = 'closed_po';

    public const JENIS = ['stok' => 'Stok', 'departemen' => 'Departemen', 'asset' => 'Asset'];

    private const PR_TABLE = ['stok' => 'pr_stok_header', 'departemen' => 'pr_departemen', 'asset' => 'pr_asset_header'];

    public const TOP_GROUPS = ['DP', 'Progress', 'Retensi', 'Pelunasan'];

    public const LOI = ['Lokal', 'Import'];

    public const CURRENCIES = ['IDR', 'USD', 'SGD', 'EUR', 'JPY', 'CNY'];

    public const MAX_LINES = 200;

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function ppnPersen(): string
    {
        return (string) config('labmania.po.ppn_persen', 11);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) ($v ?? 0));
    }

    private static function money(mixed $v): string
    {
        return (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);
    }

    public static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(4, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    // ---- sumber PR ---------------------------------------------------------------------------------------------------------------

    /** Baris PR bermetode PO yang sudah disetujui. Kolom seragam untuk ketiga jenis. */
    private static function lineQuery(string $jenis): Builder
    {
        if (! isset(self::JENIS[$jenis])) {
            self::fail('jenis', 'Jenis PR tidak dikenal.');
        }
        if ($jenis === 'stok') {
            return DB::table('pr_stok_detail as d')->join('pr_stok_header as h', 'h.id', '=', 'd.id_pr_stok')->join('accessories as a', 'a.id', '=', 'd.id_barang')
                ->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->leftJoin('ms_satuan as up', 'up.id', '=', 'a.id_unit_gudang')->leftJoin('users as r', 'r.id_user', '=', 'h.created_by')
                ->where('h.metode_pembelian', '1')->whereNotNull('h.app_by')->whereNull('h.tolak_by')->whereNull('h.closed_date')->where('d.status_app', 'Y')->where('d.qty', '>', 0)
                ->select(['d.id as id_detail', 'h.id as id_header', 'h.no_pr', 'h.tgl_pr', 'r.nm_lengkap as requestor', 'a.id as id_material', 'a.id_stock as kode', 'a.stock_name as nama',
                    DB::raw('null as deskripsi'), 'u.nama as unit', 'up.nama as unit_packing', 'a.konversi', 'd.qty as qty_pr', 'd.harga as harga_acuan']);
        }
        if ($jenis === 'departemen') {
            return DB::table('pr_departemen_detail as d')->join('pr_departemen as h', 'h.id', '=', 'd.id_pr_departemen')->leftJoin('ms_satuan as u', 'u.id', '=', 'd.id_satuan')
                ->leftJoin('users as r', 'r.id_user', '=', 'h.created_by')
                ->where('h.metode_pembelian', 1)->whereNotNull('h.app_management_by')->whereNull('h.tolak_management_by')->whereNull('h.tolak_finance_by')->whereNull('h.closed_date')
                ->select(['d.id as id_detail', 'h.id as id_header', DB::raw('coalesce(h.no_pr, h.no_pengajuan) as no_pr'), 'h.created_date as tgl_pr', 'r.nm_lengkap as requestor',
                    DB::raw('null as id_material'), DB::raw("'' as kode"), 'd.nm_barang as nama', 'd.spec as deskripsi', 'u.nama as unit', DB::raw('null as unit_packing'), DB::raw('1 as konversi'),
                    DB::raw('coalesce(d.qty_rev, d.qty) as qty_pr'), DB::raw('coalesce(d.harga_rev, d.harga) as harga_acuan')]);
        }

        return DB::table('pr_asset_detail as d')->join('pr_asset_header as h', 'h.id', '=', 'd.id_pr_asset')->leftJoin('users as r', 'r.id_user', '=', 'h.created_by')
            ->where('h.metode_pembelian', '1')->whereNotNull('h.app_by')->whereNull('h.tolak_by')->whereNull('h.closed_date')
            ->select(['d.id as id_detail', 'h.id as id_header', 'h.no_pr', 'h.tgl_pr', 'r.nm_lengkap as requestor', DB::raw('null as id_material'), 'd.id_barang as kode', 'd.nm_barang as nama',
                DB::raw('null as deskripsi'), DB::raw('null as unit'), DB::raw('null as unit_packing'), DB::raw('1 as konversi'), 'd.qty as qty_pr',
                // nilai_pr aset adalah total budget rencana, bukan harga satuan; 2 desimal karena itu batas input Unit Price.
                DB::raw('round(d.nilai_pr * 1.0 / nullif(d.qty, 0), 2) as harga_acuan')]);
    }

    /** Total qty diterima per baris PO (Incoming Stok, Incoming Departemen, dan Incoming Asset). @param  list<int>  $ids  @return array<int,string> */
    public static function received(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $got = DB::table('warehouse_adjustment_detail')->where('tipe', 'po')->whereIn('id_sumber_detail', $ids)->groupBy('id_sumber_detail')
            ->get(['id_sumber_detail', DB::raw('sum(qty_oke) as q')])->mapWithKeys(fn ($r) => [(int) $r->id_sumber_detail => (string) $r->q])->all();
        // Satu baris PO hanya berasal dari satu jenis, jadi stok, departemen, dan aset tidak pernah tumpang tindih.
        foreach (IncomingDepartemen::received('po', $ids) + IncomingAsset::received($ids) as $id => $q) {
            $got[$id] = (string) self::dec($got[$id] ?? 0)->plus($q);
        }

        return $got;
    }

    /**
     * Qty PR yang sudah terikat PO per baris PR: PO berjalan mengikat penuh; PO closed yang melepas sisa hanya mengikat qty diterima.
     *
     * @param  list<int>  $prDetailIds
     * @return array<int,BigDecimal>
     */
    private static function used(string $jenis, array $prDetailIds, ?int $exceptPo = null): array
    {
        $rows = DB::table('tr_purchase_order_detail as d')->join('tr_purchase_order as p', 'p.id', '=', 'd.id_po')->where('p.jenis', $jenis)->whereIn('d.id_pr_detail', $prDetailIds)
            ->when($exceptPo, fn ($q, $v) => $q->where('p.id', '!=', $v))->get(['d.id', 'd.id_pr_detail', 'd.qty', 'p.closed_date', 'p.sisa_dilepas']);
        $released = $rows->filter(fn ($r) => $r->closed_date && $r->sisa_dilepas)->pluck('id')->all();
        $got = self::received(array_map('intval', $released));
        $used = [];
        foreach ($rows as $r) {
            $qty = in_array($r->id, $released, false) ? self::dec($got[(int) $r->id] ?? 0) : self::dec($r->qty);
            $used[(int) $r->id_pr_detail] = ($used[(int) $r->id_pr_detail] ?? BigDecimal::zero())->plus($qty);
        }

        return $used;
    }

    /** Baris PR yang masih punya sisa. @param  list<int>|null  $headerIds  @return Collection<int,array<string,mixed>> */
    public static function lines(string $jenis, ?array $headerIds = null): Collection
    {
        $rows = self::lineQuery($jenis)->when($headerIds !== null, fn ($q) => $q->whereIn('h.id', $headerIds))->orderBy('h.id')->orderBy('d.id')->get();
        $used = self::used($jenis, $rows->pluck('id_detail')->map(fn ($v) => (int) $v)->all());

        return $rows->map(function ($r) use ($used) {
            $u = $used[(int) $r->id_detail] ?? BigDecimal::zero();
            $sisa = self::dec($r->qty_pr)->minus($u);

            return ['id_detail' => (int) $r->id_detail, 'id_header' => (int) $r->id_header, 'no_pr' => $r->no_pr, 'tgl_pr' => $r->tgl_pr ? substr((string) $r->tgl_pr, 0, 10) : null, 'requestor' => $r->requestor,
                'id_material' => $r->id_material !== null ? (int) $r->id_material : null, 'kode' => (string) $r->kode, 'nama' => $r->nama, 'deskripsi' => (string) $r->deskripsi, 'unit' => $r->unit, 'unit_packing' => $r->unit_packing,
                'konversi' => self::plain($r->konversi ?: 1), 'qty_pr' => self::plain($r->qty_pr), 'terpakai' => self::plain($u), 'sisa' => self::plain($sisa->isNegative() ? 0 : $sisa),
                'harga_acuan' => $r->harga_acuan !== null ? self::plain($r->harga_acuan) : null];
        })->filter(fn ($l) => self::dec($l['sisa'])->isPositive())->values();
    }

    /** Daftar PR yang masih punya sisa untuk dibuatkan PO. @return list<array<string,mixed>> */
    public static function outstanding(string $jenis): array
    {
        return self::lines($jenis)->groupBy('id_header')->map(fn (Collection $g) => [
            'id' => $g[0]['id_header'], 'no_pr' => $g[0]['no_pr'], 'tgl_pr' => $g[0]['tgl_pr'], 'requestor' => $g[0]['requestor'], 'jumlah' => $g->count(),
            'status' => $g->contains(fn ($l) => self::dec($l['terpakai'])->isPositive()) ? 'Partial' : 'Outstanding',
        ])->sortByDesc('id')->values()->all();
    }

    // ---- hitung ------------------------------------------------------------------------------------------------------------------

    /**
     * Hitung satu baris. Diskon dalam persen atau nilai (disc_mode), PPN dari nilai setelah diskon.
     *
     * @param  array<string,mixed>  $i
     * @return array{gross:string,disc_persen:string,disc_nilai:string,ppn:string,ppn_persen:string,ppn_nilai:string,total:string}
     */
    public static function calcLine(BigDecimal $qty, BigDecimal $harga, array $i, string $label): array
    {
        $gross = $harga->multipliedBy($qty)->toScale(2, RoundingMode::HalfUp);
        if (($i['disc_mode'] ?? 'persen') === 'nilai') {
            $disc = self::number($i['disc_nilai'] ?? 0, $label.': nilai discount', 2);
            $persen = $gross->isPositive() ? $disc->multipliedBy(100)->dividedBy($gross, 2, RoundingMode::HalfUp) : BigDecimal::zero();
        } else {
            $persen = self::number($i['disc_persen'] ?? 0, $label.': discount %', 2);
            if ($persen->isGreaterThan(100)) {
                self::fail('items', $label.': discount tidak boleh lebih dari 100%.');
            }
            $disc = $gross->multipliedBy($persen)->dividedBy(100, 2, RoundingMode::HalfUp);
        }
        if ($disc->isGreaterThan($gross)) {
            self::fail('items', $label.': discount melebihi nilai barang.');
        }
        $pakaiPpn = ($i['ppn'] ?? 'N') === 'Y';
        $ppnPersen = $pakaiPpn ? self::dec(self::ppnPersen()) : BigDecimal::zero();
        $after = $gross->minus($disc);
        $ppn = $after->multipliedBy($ppnPersen)->dividedBy(100, 2, RoundingMode::HalfUp);

        return ['gross' => self::money($gross), 'disc_persen' => self::money($persen), 'disc_nilai' => self::money($disc), 'ppn' => $pakaiPpn ? 'Y' : 'N', 'ppn_persen' => self::money($ppnPersen),
            'ppn_nilai' => self::money($ppn), 'total' => self::money($after->plus($ppn))];
    }

    private static function number(mixed $v, string $label, int $scale): BigDecimal
    {
        $s = is_string($v) || is_int($v) || is_float($v) ? trim((string) $v) : '';
        if ($s === '') {
            return BigDecimal::zero();
        }
        if (preg_match('/^\d{1,15}(\.\d{1,'.$scale.'})?$/', $s) !== 1) {
            self::fail('items', $label.' harus angka positif (maksimal '.$scale.' angka desimal).');
        }

        return self::dec($s);
    }

    private static function text(array $in, string $key, int $max, string $label): ?string
    {
        $v = is_string($in[$key] ?? null) ? trim($in[$key]) : '';
        if (mb_strlen($v) > $max) {
            self::fail($key, $label.' maksimal '.$max.' karakter.');
        }

        return $v === '' ? null : $v;
    }

    private static function date(mixed $v, string $field, string $label, bool $required): ?string
    {
        if (($v === null || $v === '') && ! $required) {
            return null;
        }
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            self::fail($field, $label.' tidak valid.');
        }

        return $v;
    }

    /** Validasi header dari input. @return array<string,mixed> */
    private static function header(array $in): array
    {
        $supplier = DB::table('ms_supplier')->where('id', (int) ($in['id_supplier'] ?? 0))->where('aktif', 'Y')->first() ?? self::fail('id_supplier', 'Supplier belum dipilih atau tidak aktif.');
        $loi = in_array($in['loi'] ?? null, self::LOI, true) ? $in['loi'] : self::fail('loi', 'Local / Import belum dipilih.');
        $mu = in_array($in['mata_uang'] ?? null, self::CURRENCIES, true) ? $in['mata_uang'] : self::fail('mata_uang', 'Currency belum dipilih.');
        $kurs = BigDecimal::one();
        if ($mu !== 'IDR') {
            $kurs = self::number($in['kurs'] ?? '', 'Kurs', 4);
            if (! $kurs->isPositive()) {
                self::fail('kurs', 'Kurs harus diisi untuk mata uang '.$mu.'.');
            }
        }
        $depts = is_array($in['departemen'] ?? null) ? array_values(array_unique(array_map('intval', $in['departemen']))) : [];
        $names = $depts === [] ? [] : DB::table('ms_departemen')->whereIn('id', $depts)->orderBy('nama')->pluck('nama')->all();
        if (count($names) !== count($depts)) {
            self::fail('departemen', 'Departemen tidak dikenal.');
        }
        $joined = implode(', ', $names);
        if (mb_strlen($joined) > 500) {
            self::fail('departemen', 'Departemen yang dipilih terlalu banyak.');
        }

        return ['id_supplier' => (int) $supplier->id, 'supplier_nama' => $supplier->nama, 'supplier_alamat' => $supplier->alamat,
            'tanggal' => self::date($in['tanggal'] ?? null, 'tanggal', 'Tanggal PO', true), 'loi' => $loi, 'mata_uang' => $mu, 'kurs' => (string) $kurs->toScale(4),
            'departemen' => $joined === '' ? null : $joined, 'term' => self::text($in, 'term', 150, 'Payment Term'),
            'tanggal_diharapkan' => self::date($in['tanggal_diharapkan'] ?? null, 'tanggal_diharapkan', 'Tanggal Diharapkan', false),
            'keterangan' => self::text($in, 'keterangan', 2000, 'Keterangan'),
            'biaya_kirim' => (string) self::number($in['biaya_kirim'] ?? 0, 'Biaya Kirim', 2)->toScale(2)];
    }

    /** Baris input diindeks id baris PR. @return array<int,array<string,mixed>> */
    private static function items(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            self::fail('items', 'Pilih minimal satu barang.');
        }
        if (count($raw) > self::MAX_LINES) {
            self::fail('items', 'Maksimal '.self::MAX_LINES.' barang per PO.');
        }
        $out = [];
        foreach ($raw as $i) {
            $id = is_array($i) ? (int) ($i['id_pr_detail'] ?? 0) : 0;
            if ($id < 1 || isset($out[$id])) {
                self::fail('items', 'Daftar barang tidak valid atau ada baris ganda.');
            }
            $out[$id] = $i;
        }

        return $out;
    }

    /**
     * Susun baris PO dari sumber PR (nama, unit, harga acuan dari server) dan angka input.
     *
     * @param  Collection<int,array<string,mixed>>  $lines  baris PR dengan sisa, diindeks id_detail
     * @param  array<int,array<string,mixed>>  $items
     * @return array{rows:list<array<string,mixed>>,totals:array<string,string>}
     */
    private static function build(Collection $lines, array $items, string $kurs, string $biayaKirim): array
    {
        $rows = [];
        $sum = ['subtotal' => BigDecimal::zero(), 'total_diskon' => BigDecimal::zero(), 'total_ppn' => BigDecimal::zero()];
        foreach ($items as $id => $i) {
            $l = $lines->get($id) ?? self::fail('items', 'Barang tidak lagi tersedia untuk di-PO (sudah habis, ditolak, atau PR ditutup). Muat ulang halaman.');
            $label = $l['nama'];
            $qty = self::number($i['qty'] ?? '', $label.': PO Qty', 2);
            if (! $qty->isPositive()) {
                self::fail('items', $label.': PO Qty harus lebih besar dari 0.');
            }
            if ($qty->isGreaterThan($l['sisa'])) {
                self::fail('items', $label.': PO Qty ('.self::plain($qty).') melebihi sisa PR ('.$l['sisa'].').');
            }
            $harga = self::number($i['harga'] ?? '', $label.': Unit Price', 2);
            if (! $harga->isPositive()) {
                self::fail('items', $label.': Unit Price harus lebih besar dari 0.');
            }
            $c = self::calcLine($qty, $harga, $i, $label);
            $net = self::dec($c['gross'])->minus($c['disc_nilai']);
            $hpp = $net->dividedBy($qty, 6, RoundingMode::HalfUp)->multipliedBy($kurs)->toScale(4, RoundingMode::HalfUp);
            $rows[] = ['id_pr_header' => $l['id_header'], 'id_pr_detail' => $id, 'no_pr' => $l['no_pr'], 'id_material' => $l['id_material'], 'kode' => $l['kode'], 'nama' => $l['nama'],
                'deskripsi' => self::text($i, 'deskripsi', 500, $label.': Description') ?? ($l['deskripsi'] ?: null), 'unit' => $l['unit'], 'unit_packing' => $l['unit_packing'], 'konversi' => $l['konversi'],
                'qty_pr' => $l['qty_pr'], 'qty' => (string) $qty, 'harga' => self::money($harga), 'harga_acuan' => $l['harga_acuan'], 'disc_persen' => $c['disc_persen'], 'disc_nilai' => $c['disc_nilai'],
                'ppn' => $c['ppn'], 'ppn_persen' => $c['ppn_persen'], 'ppn_nilai' => $c['ppn_nilai'], 'total' => $c['total'], 'harga_hpp' => (string) $hpp, 'note' => self::text($i, 'note', 500, $label.': Note')];
            $sum['subtotal'] = $sum['subtotal']->plus($c['gross']);
            $sum['total_diskon'] = $sum['total_diskon']->plus($c['disc_nilai']);
            $sum['total_ppn'] = $sum['total_ppn']->plus($c['ppn_nilai']);
        }
        $grand = $sum['subtotal']->minus($sum['total_diskon'])->plus($sum['total_ppn'])->plus($biayaKirim);

        return ['rows' => $rows, 'totals' => ['subtotal' => self::money($sum['subtotal']), 'total_diskon' => self::money($sum['total_diskon']), 'total_ppn' => self::money($sum['total_ppn']), 'grand_total' => self::money($grand)]];
    }

    /** @return list<array<string,mixed>> */
    private static function top(mixed $raw, string $grand): array
    {
        if (! is_array($raw)) {
            return [];
        }
        if (count($raw) > 20) {
            self::fail('top', 'Maksimal 20 baris TOP.');
        }
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($raw as $r) {
            $group = is_array($r) && in_array($r['group_top'] ?? null, self::TOP_GROUPS, true) ? $r['group_top'] : self::fail('top', 'Group TOP belum dipilih.');
            $persen = self::number($r['persen'] ?? '', 'Progress TOP', 2);
            if (! $persen->isPositive()) {
                self::fail('top', 'Progress (%) TOP harus lebih besar dari 0.');
            }
            $total = $total->plus($persen);
            $rows[] = ['group_top' => $group, 'persen' => (string) $persen->toScale(2), 'nilai' => self::money(self::dec($grand)->multipliedBy($persen)->dividedBy(100, 2, RoundingMode::HalfUp)),
                'keterangan' => self::text($r, 'keterangan', 255, 'Keterangan TOP')];
        }
        if ($total->isGreaterThan(100)) {
            self::fail('top', 'Total Progress TOP tidak boleh lebih dari 100% (sekarang '.self::plain($total).'%).');
        }

        return $rows;
    }

    // ---- nomor -------------------------------------------------------------------------------------------------------------------

    /** @return array{0:string,1:string} no_po (P{yy}{00001}) dan no_surat (PO-001/MP/mm/yyyy); dipanggil di dalam transaksi. */
    private static function numbers(string $tanggal): array
    {
        $yy = substr($tanggal, 2, 2);
        $last = (string) DB::table('tr_purchase_order')->where('no_po', 'like', 'P'.$yy.'%')->orderByDesc('no_po')->lockForUpdate()->value('no_po');
        $noPo = 'P'.$yy.str_pad((string) ((int) substr($last, 3) + 1), 5, '0', STR_PAD_LEFT);
        $suffix = '/MP/'.substr($tanggal, 5, 2).'/'.substr($tanggal, 0, 4);
        $max = 0;
        foreach (DB::table('tr_purchase_order')->where('no_surat', 'like', '%'.$suffix)->lockForUpdate()->pluck('no_surat') as $n) {
            $max = max($max, (int) substr((string) $n, 3));
        }

        return [$noPo, 'PO-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT).$suffix];
    }

    // ---- tulis -------------------------------------------------------------------------------------------------------------------

    /** Kunci header PR lalu baca ulang barisnya. @param  list<int>  $detailIds  @return Collection<int,array<string,mixed>> */
    private static function lockLines(string $jenis, array $detailIds, ?int $exceptPo = null): Collection
    {
        $headers = self::lineQuery($jenis)->whereIn('d.id', $detailIds)->get()->pluck('id_header')->map(fn ($v) => (int) $v)->unique()->sort()->values()->all();
        if ($headers !== []) {
            DB::table(self::PR_TABLE[$jenis])->whereIn('id', $headers)->orderBy('id')->lockForUpdate()->get(['id']);
        }
        $rows = self::lineQuery($jenis)->whereIn('d.id', $detailIds)->get();
        $used = self::used($jenis, $detailIds, $exceptPo);

        return $rows->mapWithKeys(function ($r) use ($used) {
            $sisa = self::dec($r->qty_pr)->minus($used[(int) $r->id_detail] ?? BigDecimal::zero());

            return [(int) $r->id_detail => ['id_header' => (int) $r->id_header, 'no_pr' => $r->no_pr, 'id_material' => $r->id_material !== null ? (int) $r->id_material : null, 'kode' => (string) $r->kode,
                'nama' => $r->nama, 'deskripsi' => (string) $r->deskripsi, 'unit' => $r->unit, 'unit_packing' => $r->unit_packing, 'konversi' => self::plain($r->konversi ?: 1),
                'qty_pr' => self::plain($r->qty_pr), 'sisa' => self::plain($sisa->isNegative() ? 0 : $sisa), 'harga_acuan' => $r->harga_acuan !== null ? self::plain($r->harga_acuan) : null]];
        });
    }

    /** @param  array<string,mixed>  $in  @return object{id:int,no_surat:string} */
    public static function store(array $in): object
    {
        $jenis = is_string($in['jenis'] ?? null) && isset(self::JENIS[$in['jenis']]) ? $in['jenis'] : self::fail('jenis', 'Jenis PR tidak dikenal.');
        $items = self::items($in['items'] ?? null);

        return DB::transaction(function () use ($in, $jenis, $items) {
            $head = self::header($in);
            $lines = self::lockLines($jenis, array_keys($items));
            $built = self::build($lines, $items, $head['kurs'], $head['biaya_kirim']);
            $top = self::top($in['top'] ?? [], $built['totals']['grand_total']);
            [$noPo, $noSurat] = self::numbers($head['tanggal']);
            $id = DB::table('tr_purchase_order')->insertGetId(['no_po' => $noPo, 'no_surat' => $noSurat, 'jenis' => $jenis, ...$head, ...$built['totals'], 'status' => 'menunggu', 'revisi' => 0,
                'created_by' => Auth::id(), 'created_date' => now()]);
            self::writeLines($id, $built['rows'], $top);
            write_log('Purchase Order', 'Tambah', 'Tambah '.$noSurat.' ke '.$head['supplier_nama'], ['new' => ['grand_total' => $built['totals']['grand_total'], 'baris' => count($built['rows'])]], 'tr_purchase_order', $id, $noSurat);

            return (object) ['id' => $id, 'no_surat' => $noSurat];
        }, self::ATTEMPTS);
    }

    private static function writeLines(int $id, array $rows, array $top): void
    {
        DB::table('tr_purchase_order_detail')->insert(array_map(fn ($r) => ['id_po' => $id, ...$r], $rows));
        DB::table('tr_purchase_order_top')->where('id_po', $id)->delete();
        if ($top !== []) {
            DB::table('tr_purchase_order_top')->insert(array_map(fn ($r) => ['id_po' => $id, ...$r], $top));
        }
    }

    private static function locked(int $id): object
    {
        return DB::table('tr_purchase_order')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
    }

    private static function hasReceipt(int $id): bool
    {
        $ids = DB::table('tr_purchase_order_detail')->where('id_po', $id)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return self::received($ids) !== [];
    }

    /** Alasan PO tidak dapat diubah; null bila boleh. */
    public static function editBlock(object $po): ?string
    {
        if ($po->closed_date) {
            return 'PO sudah di-close.';
        }

        if (PoInvoice::hasActive((int) $po->id)) {
            return 'PO sudah memiliki invoice.';
        }

        return self::hasReceipt((int) $po->id) ? 'PO sudah ada penerimaan barang.' : null;
    }

    /** Revisi PO. Baris tidak bisa ditambah atau dihapus; kembali menunggu approval. @param array<string,mixed> $in */
    public static function update(int $id, array $in): object
    {
        $items = self::items($in['items'] ?? null);

        return DB::transaction(function () use ($id, $in, $items) {
            $po = self::locked($id);
            if ($block = self::editBlock($po)) {
                self::fail('items', $block.' Tidak dapat direvisi.');
            }
            if ((int) ($in['revisi'] ?? -1) !== (int) $po->revisi) {
                self::fail('items', 'PO sudah diubah pengguna lain. Muat ulang halaman.');
            }
            $head = self::header($in);
            $old = DB::table('tr_purchase_order_detail')->where('id_po', $id)->orderBy('id')->get();
            if (array_diff($old->pluck('id_pr_detail')->map(fn ($v) => (int) $v)->all(), array_keys($items)) !== [] || count($items) !== $old->count()) {
                self::fail('items', 'Baris PO tidak dapat ditambah atau dihapus saat revisi.');
            }
            $lines = self::lockLines($po->jenis, array_keys($items), $id);
            $built = self::build($lines, $items, $head['kurs'], $head['biaya_kirim']);
            $top = self::top($in['top'] ?? [], $built['totals']['grand_total']);
            DB::table('tr_purchase_order')->where('id', $id)->update([...$head, ...$built['totals'], 'status' => 'menunggu', 'revisi' => $po->revisi + 1, 'app_by' => null, 'app_date' => null,
                'tolak_by' => null, 'tolak_date' => null, 'alasan_tolak' => null, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            DB::table('tr_purchase_order_detail')->where('id_po', $id)->delete();
            self::writeLines($id, $built['rows'], $top);
            write_log('Purchase Order', 'Ubah', 'Revisi '.$po->no_surat.' (revisi '.($po->revisi + 1).')', ['old' => ['grand_total' => $po->grand_total], 'new' => ['grand_total' => $built['totals']['grand_total']]],
                'tr_purchase_order', $id, $po->no_surat);

            return (object) ['id' => $id, 'no_surat' => $po->no_surat];
        }, self::ATTEMPTS);
    }

    public static function decide(int $id, mixed $revisi, string $aksi, mixed $alasan): string
    {
        $alasan = is_string($alasan) ? trim($alasan) : '';
        if (! in_array($aksi, ['approve', 'reject'], true)) {
            self::fail('aksi', 'Aksi tidak dikenal.');
        }
        if ($aksi === 'reject' && $alasan === '') {
            self::fail('alasan', 'Reject Reason harus diisi.');
        }
        if (mb_strlen($alasan) > 500) {
            self::fail('alasan', 'Reject Reason maksimal 500 karakter.');
        }

        return DB::transaction(function () use ($id, $revisi, $aksi, $alasan) {
            $po = self::locked($id);
            if ($po->closed_date || $po->status !== 'menunggu') {
                self::fail('aksi', 'PO '.$po->no_surat.' sudah diproses atau di-close.');
            }
            if ((int) $revisi !== (int) $po->revisi) {
                self::fail('aksi', 'PO '.$po->no_surat.' sudah direvisi. Muat ulang lalu periksa lagi.');
            }
            $data = $aksi === 'approve' ? ['status' => 'disetujui', 'app_by' => Auth::id(), 'app_date' => now()]
                : ['status' => 'ditolak', 'tolak_by' => Auth::id(), 'tolak_date' => now(), 'alasan_tolak' => $alasan];
            DB::table('tr_purchase_order')->where('id', $id)->update($data + ['updated_by' => Auth::id(), 'updated_date' => now()]);
            write_log('Approval PO', $aksi === 'approve' ? 'Approve' : 'Reject', ($aksi === 'approve' ? 'Setujui ' : 'Tolak ').$po->no_surat, $aksi === 'reject' ? ['alasan' => $alasan] : null,
                'tr_purchase_order', $id, $po->no_surat);

            return $po->no_surat;
        }, self::ATTEMPTS);
    }

    /** Close PO. Stok: sisa belum diterima selalu dilepas. Departemen/Asset: $penerimaan 'diterima' (qty tetap terpakai) atau 'batal' (dilepas). */
    public static function close(int $id, mixed $alasan, mixed $penerimaan): string
    {
        $alasan = is_string($alasan) ? trim($alasan) : '';
        if ($alasan === '') {
            self::fail('alasan', 'Closing PO Reason harus diisi.');
        }
        if (mb_strlen($alasan) > 500) {
            self::fail('alasan', 'Closing PO Reason maksimal 500 karakter.');
        }

        return DB::transaction(function () use ($id, $alasan, $penerimaan) {
            $po = self::locked($id);
            if ($po->closed_date) {
                self::fail('alasan', 'PO '.$po->no_surat.' sudah di-close.');
            }
            if (PoInvoice::hasUnpaid($id)) {
                self::fail('alasan', 'PO '.$po->no_surat.' masih punya invoice yang belum dibayar. Bayar atau batalkan invoice lebih dulu.');
            }
            if ($po->jenis !== 'stok' && ! in_array($penerimaan, ['diterima', 'batal'], true)) {
                self::fail('penerimaan', 'Pilih apakah barang sudah diterima atau sisa dibatalkan.');
            }
            $lepas = $po->jenis === 'stok' || $penerimaan === 'batal';
            DB::table('tr_purchase_order')->where('id', $id)->update(['closed_by' => Auth::id(), 'closed_date' => now(), 'alasan_close' => $alasan, 'sisa_dilepas' => $lepas, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            write_log('Purchase Order', 'Ubah', 'Close '.$po->no_surat.($lepas ? ' (sisa qty dilepas)' : ' (barang sudah diterima)'), ['alasan' => $alasan], 'tr_purchase_order', $id, $po->no_surat);

            return $po->no_surat;
        }, self::ATTEMPTS);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('tr_purchase_order as p')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->select(['p.*', 'u.nm_lengkap as oleh']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("p.no_surat like ? escape '!'", [$like])->orWhereRaw("p.no_po like ? escape '!'", [$like])->orWhereRaw("p.supplier_nama like ? escape '!'", [$like])
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('tr_purchase_order_detail as sd')->whereColumn('sd.id_po', 'p.id')->whereRaw("sd.no_pr like ? escape '!'", [$like])));
        });
    }

    public static function progressLabel(object $p): string
    {
        if ($p->closed_date) {
            return 'Closed';
        }

        return match ($p->status) {
            'disetujui' => 'Approved', 'ditolak' => 'Reject', default => 'Waiting'
        };
    }

    /** @param  Collection<int,object>  $details  baris PO  @param  array<int,string>  $got */
    private static function receiveLabel(object $p, Collection $details, array $got): string
    {
        if ($p->status !== 'disetujui') {
            return 'Waiting Approval';
        }
        $any = $details->contains(fn ($d) => self::dec($got[(int) $d->id] ?? 0)->isPositive());
        if (! $any) {
            return 'Waiting In';
        }

        return $details->every(fn ($d) => self::dec($got[(int) $d->id] ?? 0)->isGreaterThanOrEqualTo($d->qty)) ? 'Complete' : 'Partial';
    }

    /** Baris tampilan daftar untuk satu halaman (detail dan penerimaan diambil sekaligus). @param  Collection<int,object>  $rows  @return list<array<string,mixed>> */
    public static function rows(Collection $rows): array
    {
        $ids = $rows->pluck('id')->all();
        $details = DB::table('tr_purchase_order_detail')->whereIn('id_po', $ids)->orderBy('id')->get(['id', 'id_po', 'no_pr', 'qty'])->groupBy('id_po');
        $detailIds = $details->flatten(1)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $got = self::received($detailIds);
        $incoming = $detailIds === [] ? collect() : DB::table('warehouse_adjustment_detail')->where('tipe', 'po')->whereIn('id_sumber_detail', $detailIds)->get(['id_sumber_detail', 'kode_trans']);
        if ($detailIds !== [] && IncomingDepartemen::installed()) {
            $incoming = $incoming->concat(DB::table('tr_incoming_departemen_detail as d')->join('tr_incoming_departemen as h', 'h.id', '=', 'd.id_incoming')->where('h.sumber', 'po')
                ->whereIn('d.id_sumber_detail', $detailIds)->get(['d.id_sumber_detail', 'h.kode_trans']));
        }
        if ($detailIds !== [] && IncomingAsset::installed()) {
            $incoming = $incoming->concat(DB::table('tr_incoming_asset_detail as d')->join('tr_incoming_asset as h', 'h.id', '=', 'd.id_incoming')->where('d.diterima', 'Y')
                ->whereIn('d.id_po_detail', $detailIds)->get(['d.id_po_detail as id_sumber_detail', 'h.kode_trans']));
        }

        return $rows->map(function ($p) use ($details, $got, $incoming) {
            $d = $details->get($p->id, collect());
            $mine = $d->pluck('id')->map(fn ($v) => (int) $v)->all();

            return ['id' => (int) $p->id, 'no_surat' => $p->no_surat, 'no_pr' => $d->pluck('no_pr')->unique()->values()->implode(', '),
                'no_incoming' => $incoming->filter(fn ($i) => in_array((int) $i->id_sumber_detail, $mine, true))->pluck('kode_trans')->unique()->values()->implode(', '),
                'tanggal' => $p->tanggal, 'jenis' => self::JENIS[$p->jenis] ?? $p->jenis, 'supplier' => $p->supplier_nama, 'progress' => self::progressLabel($p), 'penerimaan' => self::receiveLabel($p, $d, $got),
                'mata_uang' => $p->mata_uang, 'total' => self::money($p->grand_total), 'revisi' => (int) $p->revisi, 'keterangan' => (string) $p->keterangan, 'alasan_tolak' => (string) $p->alasan_tolak,
                'alasan_close' => (string) $p->alasan_close, 'oleh' => $p->oleh, 'created_date' => $p->created_date, 'jenis_kode' => $p->jenis, 'closed' => (bool) $p->closed_date,
                'dapat_diubah' => ! $p->closed_date && ! self::hasAnyReceipt($mine, $got) && ! PoInvoice::hasActive((int) $p->id)];
        })->values()->all();
    }

    private static function hasAnyReceipt(array $ids, array $got): bool
    {
        return array_intersect($ids, array_keys($got)) !== [];
    }

    /** PO lengkap untuk detail, edit, approval, dan cetak; 404 bila tidak ada. @return array<string,mixed> */
    public static function find(int $id): array
    {
        $p = self::listQuery()->where('p.id', $id)->first() ?? abort(404);
        $details = DB::table('tr_purchase_order_detail')->where('id_po', $id)->orderBy('id')->get();
        $ids = $details->pluck('id')->map(fn ($v) => (int) $v)->all();
        $got = self::received($ids);
        $names = DB::table('users')->whereIn('id_user', array_filter([$p->app_by, $p->tolak_by, $p->closed_by]))->pluck('nm_lengkap', 'id_user')->all();

        return [
            'id' => (int) $p->id, 'no_po' => $p->no_po, 'no_surat' => $p->no_surat, 'jenis' => $p->jenis, 'jenis_label' => self::JENIS[$p->jenis] ?? $p->jenis, 'tanggal' => $p->tanggal,
            'id_supplier' => (int) $p->id_supplier, 'supplier' => $p->supplier_nama, 'supplier_alamat' => $p->supplier_alamat, 'departemen' => (string) $p->departemen, 'loi' => $p->loi, 'mata_uang' => $p->mata_uang,
            'kurs' => self::plain($p->kurs), 'term' => (string) $p->term, 'tanggal_diharapkan' => $p->tanggal_diharapkan, 'keterangan' => (string) $p->keterangan,
            'subtotal' => self::money($p->subtotal), 'total_diskon' => self::money($p->total_diskon), 'total_ppn' => self::money($p->total_ppn), 'biaya_kirim' => self::money($p->biaya_kirim), 'grand_total' => self::money($p->grand_total),
            'status' => $p->status, 'progress' => self::progressLabel($p), 'revisi' => (int) $p->revisi, 'oleh' => $p->oleh, 'created_date' => $p->created_date,
            'disetujui_oleh' => $p->app_by ? ($names[$p->app_by] ?? null) : null, 'disetujui_tgl' => $p->app_date, 'ditolak_oleh' => $p->tolak_by ? ($names[$p->tolak_by] ?? null) : null,
            'alasan_tolak' => (string) $p->alasan_tolak, 'ditutup_oleh' => $p->closed_by ? ($names[$p->closed_by] ?? null) : null, 'ditutup_tgl' => $p->closed_date, 'alasan_close' => (string) $p->alasan_close,
            'closed' => (bool) $p->closed_date, 'dapat_diubah' => ! $p->closed_date && $got === [] && ! PoInvoice::hasActive((int) $p->id),
            'items' => $details->map(fn ($d) => ['id' => (int) $d->id, 'id_pr_detail' => (int) $d->id_pr_detail, 'no_pr' => $d->no_pr, 'kode' => (string) $d->kode, 'nama' => $d->nama, 'deskripsi' => (string) $d->deskripsi,
                'unit' => $d->unit, 'unit_packing' => $d->unit_packing, 'konversi' => self::plain($d->konversi), 'qty_pr' => self::plain($d->qty_pr), 'qty' => self::plain($d->qty), 'harga' => self::money($d->harga),
                'harga_acuan' => $d->harga_acuan !== null ? self::money($d->harga_acuan) : null, 'gross' => self::money(self::dec($d->harga)->multipliedBy($d->qty)), 'disc_persen' => self::money($d->disc_persen),
                'disc_nilai' => self::money($d->disc_nilai), 'ppn' => $d->ppn, 'ppn_persen' => self::money($d->ppn_persen), 'ppn_nilai' => self::money($d->ppn_nilai), 'total' => self::money($d->total),
                'diterima' => self::plain($got[(int) $d->id] ?? 0), 'note' => (string) $d->note])->all(),
            'top' => DB::table('tr_purchase_order_top')->where('id_po', $id)->orderBy('id')->get()
                ->map(fn ($t) => ['group_top' => $t->group_top, 'persen' => self::plain($t->persen), 'nilai' => self::money($t->nilai), 'keterangan' => (string) $t->keterangan])->all(),
        ];
    }

    /** Data untuk form revisi: baris PO dengan sisa PR yang boleh dipakai (di luar PO ini). @return array<string,mixed> */
    public static function editData(int $id): array
    {
        $po = self::find($id);
        $lines = self::lockFree($po['jenis'], array_column($po['items'], 'id_pr_detail'), $id);
        $po['items'] = array_map(fn ($i) => $i + ['sisa' => $lines[$i['id_pr_detail']] ?? $i['qty']], $po['items']);

        return $po;
    }

    /** @return array<int,string> sisa per baris PR tanpa menghitung PO ini. */
    private static function lockFree(string $jenis, array $detailIds, int $exceptPo): array
    {
        $qty = self::lineQuery($jenis)->whereIn('d.id', $detailIds)->get()->mapWithKeys(fn ($r) => [(int) $r->id_detail => (string) $r->qty_pr])->all();
        $used = self::used($jenis, $detailIds, $exceptPo);
        $out = [];
        foreach ($qty as $id => $q) {
            $sisa = self::dec($q)->minus($used[$id] ?? BigDecimal::zero());
            $out[$id] = self::plain($sisa->isNegative() ? 0 : $sisa);
        }

        return $out;
    }

    /**
     * Status PO untuk Progress PR (PO terbaru yang memuat PR ini); null bila belum ada PO.
     *
     * @return ?array{no:string,state:string,text:string,alasan:?string}
     */
    public static function prStatus(string $jenis, int $idPr): ?array
    {
        $p = DB::table('tr_purchase_order as p')->join('tr_purchase_order_detail as d', 'd.id_po', '=', 'p.id')->where('p.jenis', $jenis)->where('d.id_pr_header', $idPr)
            ->where(fn ($q) => $q->whereNull('p.closed_date')->orWhere('p.sisa_dilepas', false))->orderByDesc('p.id')->first(['p.id', 'p.no_surat', 'p.status', 'p.closed_date', 'p.alasan_tolak']);
        if (! $p) {
            return null;
        }
        $details = DB::table('tr_purchase_order_detail')->where('id_po', $p->id)->get(['id', 'qty']);
        $label = self::receiveLabel($p, $details, self::received($details->pluck('id')->map(fn ($v) => (int) $v)->all()));
        [$state, $text] = match (true) {
            $p->status === 'ditolak' => ['reject', 'PO Ditolak'],
            $p->status === 'menunggu' => ['active', 'Menunggu Approval PO'],
            $label === 'Complete' => ['done', 'Barang PO Diterima'],
            $label === 'Partial' => ['active', 'Barang PO Diterima Sebagian'],
            default => ['active', 'PO Disetujui'],
        };

        return ['no' => $p->no_surat, 'state' => $state, 'text' => $text, 'alasan' => $p->status === 'ditolak' ? $p->alasan_tolak : null];
    }

    public static function dateLabel(?string $v): string
    {
        return $v ? Carbon::parse($v)->format('d F Y') : '-';
    }
}
