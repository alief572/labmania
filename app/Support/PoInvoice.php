<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Receive Invoice PO: tagihan supplier per termin TOP dan jurnalnya (specs/docs-to-be/fr-nfr-po-invoice.md, USULAN menunggu BA; asal perilaku: RE purchase_order_payment
 * dan jurnal incoming_stok Sendigs). Hanya PO Rupiah. Jurnal ditulis ke tr_jurnal (sts 0) dan diposting lewat Jurnal All.
 * Beda dari Sendigs: angka dihitung server, satu termin satu invoice aktif, jurnal selalu seimbang, dan alokasi Uang Muka / Hutang Belum Ditagih mengikuti saldo PO
 * sehingga urutan invoice dan penerimaan barang tidak membuat akun menggantung.
 */
class PoInvoice
{
    public const MENU = 'po_invoice';

    public const JURNAL = 'Receive Invoice';

    public const JURNAL_TERIMA = 'Incoming PO';

    /** Grup TOP => label tab. */
    public const GROUPS = ['DP' => 'Receive Invoice', 'Progress' => 'Receive Invoice Progress', 'Retensi' => 'Receive Invoice Retensi', 'Pelunasan' => 'Receive Invoice Pelunasan'];

    public const FILE_PREFIX = 'uploads/po_invoice/';

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) ($v ?? 0));
    }

    private static function money(mixed $v): string
    {
        return (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);
    }

    public static function installed(): bool
    {
        return Schema::hasTable('tr_po_invoice');
    }

    public static function coa(string $key): string
    {
        return (string) config('labmania.po_invoice.coa.'.$key);
    }

    // ---- termin ------------------------------------------------------------------------------------------------------------------

    /** Termin PO: baris TOP, atau satu "Pelunasan" 100% bila PO tanpa TOP. @return Collection<int,object{id:?int,group_top:string,persen:string,nilai:string,keterangan:?string}> */
    private static function terms(object $po): Collection
    {
        $rows = DB::table('tr_purchase_order_top')->where('id_po', $po->id)->orderBy('id')->get(['id', 'group_top', 'persen', 'nilai', 'keterangan']);

        return $rows->isNotEmpty() ? $rows : collect([(object) ['id' => null, 'group_top' => 'Pelunasan', 'persen' => '100', 'nilai' => $po->grand_total, 'keterangan' => null]]);
    }

    private static function key(object $po, ?int $idTop): string
    {
        return $idTop === null ? 'PO'.$po->id : 'T'.$idTop;
    }

    /**
     * Nilai satu termin. Termin terakhir dari PO yang termin-nya berjumlah 100% mengambil sisa supaya tidak selisih pembulatan.
     *
     * @return array{total:string,ppn:string,dpp:string}
     */
    public static function amounts(object $po, object $term): array
    {
        $terms = self::terms($po);
        $others = DB::table('tr_po_invoice')->where('id_po', $po->id)->where('status', 'aktif')->get(['total', 'ppn', 'id_top']);
        $persenTotal = $terms->reduce(fn ($c, $t) => $c->plus((string) $t->persen), BigDecimal::zero());
        if ($persenTotal->isEqualTo(100) && $others->count() === $terms->count() - 1) {
            $total = self::dec($po->grand_total)->minus((string) $others->reduce(fn ($c, $o) => $c->plus((string) $o->total), BigDecimal::zero()));
            $ppn = self::dec($po->total_ppn)->minus((string) $others->reduce(fn ($c, $o) => $c->plus((string) $o->ppn), BigDecimal::zero()));
        } else {
            $total = self::dec($term->nilai);
            $ppn = self::dec($po->total_ppn)->multipliedBy((string) $term->persen)->dividedBy(100, 2, RoundingMode::HalfUp);
        }

        return ['total' => self::money($total), 'ppn' => self::money($ppn), 'dpp' => self::money($total->minus($ppn))];
    }

    // ---- penerimaan dan saldo ----------------------------------------------------------------------------------------------------

    /** Baris PO dengan nilai bersih (tanpa PPN). */
    private static function lines(int $idPo): Collection
    {
        return DB::table('tr_purchase_order_detail')->where('id_po', $idPo)->orderBy('id')->get(['id', 'id_pr_detail', 'qty', 'total', 'ppn_nilai', 'nama']);
    }

    private static function net(object $line): BigDecimal
    {
        return self::dec($line->total)->minus((string) $line->ppn_nilai);
    }

    /** Porsi nilai barang (0..1) untuk qty per baris PO. @param  array<int,string>  $qty */
    private static function ratio(Collection $lines, array $qty): BigDecimal
    {
        $all = $lines->reduce(fn ($c, $l) => $c->plus(self::net($l)), BigDecimal::zero());
        if (! $all->isPositive()) {
            return BigDecimal::zero();
        }
        $part = $lines->reduce(function ($c, $l) use ($qty) {
            $q = self::dec($qty[(int) $l->id] ?? 0);

            return $q->isZero() ? $c : $c->plus(self::net($l)->multipliedBy($q)->dividedBy((string) $l->qty, 8, RoundingMode::HalfUp));
        }, BigDecimal::zero());

        return $part->dividedBy($all, 8, RoundingMode::HalfUp);
    }

    /** Nilai PO (termasuk PPN) yang barangnya sudah diterima. */
    public static function receivedValue(object $po): BigDecimal
    {
        $lines = self::lines((int) $po->id);
        $got = PurchaseOrder::received($lines->pluck('id')->map(fn ($v) => (int) $v)->all());

        return self::dec($po->grand_total)->multipliedBy(self::ratio($lines, $got))->toScale(2, RoundingMode::HalfUp);
    }

    /** Saldo Uang Muka (debit) dan Hutang Belum Ditagih (kredit) satu PO menurut jurnal modul ini. @return array{um:BigDecimal,belum:BigDecimal} */
    private static function balances(int $idPo): array
    {
        $inv = DB::table('tr_po_invoice')->where('id_po', $idPo)->where('status', 'aktif')->selectRaw('coalesce(sum(jurnal_um), 0) as um, coalesce(sum(jurnal_belum_tagih), 0) as belum')->first();
        $rec = DB::table('tr_po_receipt_jurnal')->where('id_po', $idPo)->selectRaw('coalesce(sum(uang_muka), 0) as um, coalesce(sum(belum_tagih), 0) as belum')->first();

        return ['um' => self::dec($inv->um)->minus((string) $rec->um)->toScale(2, RoundingMode::HalfUp), 'belum' => self::dec($rec->belum)->minus((string) $inv->belum)->toScale(2, RoundingMode::HalfUp)];
    }

    // ---- aturan ------------------------------------------------------------------------------------------------------------------

    /** Alasan termin belum boleh ditagih; null bila boleh. */
    public static function blockReason(object $po, object $term): ?string
    {
        if ($po->status !== 'disetujui' || $po->closed_date) {
            return 'PO belum disetujui atau sudah di-close.';
        }
        if ($po->mata_uang !== 'IDR') {
            return 'PO valuta asing belum dapat di-Receive Invoice.';
        }
        if (DB::table('tr_po_invoice')->where('kunci', self::key($po, $term->id === null ? null : (int) $term->id))->exists()) {
            return 'Termin ini sudah memiliki invoice.';
        }
        if ($term->group_top !== 'DP' && $po->jenis === 'stok') {
            $received = self::receivedValue($po);
            if (! $received->isPositive()) {
                return 'Barang PO belum diterima.';
            }
            $billed = DB::table('tr_po_invoice')->where('id_po', $po->id)->where('status', 'aktif')->where('group_top', '!=', 'DP')->sum('total');
            if (self::dec($billed)->plus(self::amounts($po, $term)['total'])->isGreaterThan($received->plus('0.01'))) {
                return 'Tagihan melebihi nilai barang yang sudah diterima.';
            }
        }

        return null;
    }

    // ---- jurnal ------------------------------------------------------------------------------------------------------------------

    /** COA baris PR (Departemen/Asset) dan bobotnya. @return array<string,BigDecimal> */
    private static function expenseShares(object $po): array
    {
        $lines = self::lines((int) $po->id);
        $ids = $lines->pluck('id_pr_detail')->all();
        if ($po->jenis === 'departemen') {
            $coaIds = DB::table('pr_departemen_detail')->whereIn('id', $ids)->pluck('id_coa', 'id');
            $codes = Coa::query()->whereIn('id', $coaIds->filter()->unique()->values()->all())->pluck('no_perkiraan', 'id');
            $code = fn ($l) => (string) ($codes[$coaIds[$l->id_pr_detail] ?? 0] ?? '');
        } else {
            $assets = DB::table('pr_asset_detail')->whereIn('id', $ids)->pluck('no_coa', 'id');
            $code = fn ($l) => trim((string) ($assets[$l->id_pr_detail] ?? ''));
        }
        $shares = [];
        foreach ($lines as $l) {
            $c = $code($l);
            if ($c === '') {
                self::fail('coa', 'COA untuk barang "'.$l->nama.'" tidak ditemukan pada PR sumber.');
            }
            $shares[$c] = ($shares[$c] ?? BigDecimal::zero())->plus(self::net($l));
        }

        return $shares;
    }

    /**
     * Susun jurnal invoice. Belum menyimpan apa pun.
     *
     * @param  array{total:string,ppn:string,dpp:string}  $a
     * @return array{rows:list<array{coa:string,nm_coa:string,keterangan:string,debit:string,kredit:string}>,um:string,belum:string}
     */
    public static function journal(object $po, string $group, array $a, string $label): array
    {
        $dpp = self::dec($a['dpp']);
        $balance = self::balances((int) $po->id);
        $rows = [];
        $add = function (string $coa, string $ket, BigDecimal $debit, BigDecimal $credit) use (&$rows) {
            if (! $debit->isZero() || ! $credit->isZero()) {
                $rows[] = ['coa' => $coa, 'keterangan' => mb_substr($ket, 0, 255), 'debit' => (string) $debit->toScale(2, RoundingMode::HalfUp), 'kredit' => (string) $credit->toScale(2, RoundingMode::HalfUp)];
            }
        };
        $zero = BigDecimal::zero();
        $um = $zero;
        $belum = $zero;
        if ($po->jenis === 'stok') {
            // Hutang Belum Ditagih yang sudah dibentuk penerimaan barang dibalik dulu; sisanya uang muka.
            $belum = $balance['belum']->isPositive() ? ($balance['belum']->isLessThan($dpp) ? $balance['belum'] : $dpp) : $zero;
            $um = $dpp->minus($belum);
            $add(self::coa('belum_tagih'), 'Hutang belum ditagih - '.$label, $belum, $zero);
            $add(self::coa('uang_muka'), 'Uang muka pembelian - '.$label, $um, $zero);
        } elseif ($group === 'DP') {
            $um = $dpp;
            $add(self::coa('uang_muka'), 'Uang muka pembelian - '.$label, $um, $zero);
        } else {
            $reverse = $balance['um']->isPositive() ? $balance['um'] : $zero;
            $um = $reverse->negated();
            $gross = $dpp->plus($reverse);
            $shares = self::expenseShares($po);
            $all = array_reduce($shares, fn ($c, $v) => $c->plus($v), $zero);
            $left = $gross;
            $last = array_key_last($shares);
            foreach ($shares as $code => $share) {
                $part = $code === $last ? $left : $gross->multipliedBy($share)->dividedBy($all, 2, RoundingMode::HalfUp);
                $left = $left->minus($part);
                $add((string) $code, 'Pembelian '.$label, $part, $zero);
            }
            $add(self::coa('uang_muka'), 'Pembalikan uang muka - '.$label, $zero, $reverse);
        }
        $add(self::coa('ppn'), 'PPN - '.$label, self::dec($a['ppn']), $zero);
        $add(self::coa('hutang'), 'Hutang dagang - '.$label, $zero, self::dec($a['total']));

        return ['rows' => self::named($rows), 'um' => self::money($um), 'belum' => self::money($belum)];
    }

    /** Lengkapi nama COA dan pastikan seimbang. @param  list<array<string,string>>  $rows */
    private static function named(array $rows): array
    {
        $names = Coa::query()->whereIn('no_perkiraan', array_values(array_unique(array_column($rows, 'coa'))))->pluck('nama', 'no_perkiraan')->all();
        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();
        foreach ($rows as &$row) {
            $row['nm_coa'] = (string) ($names[$row['coa']] ?? '');
            if ($row['nm_coa'] === '') {
                self::fail('coa', 'COA '.$row['coa'].' belum tersedia di Master COA GL.');
            }
            $debit = $debit->plus($row['debit']);
            $credit = $credit->plus($row['kredit']);
        }
        unset($row);
        if (! $debit->isEqualTo($credit) || ! $debit->isPositive()) {
            self::fail('coa', 'Jurnal tidak seimbang atau kosong.');
        }

        return $rows;
    }

    private static function writeJournal(array $rows, string $tgl, string $no, string $jenis): void
    {
        foreach ($rows as $row) {
            DB::table('tr_jurnal')->insert(['tgl_jurnal' => $tgl, 'coa' => $row['coa'], 'nm_coa' => mb_substr($row['nm_coa'], 0, 150), 'keterangan' => $row['keterangan'], 'debit' => $row['debit'],
                'kredit' => $row['kredit'], 'sts' => '0', 'no_transaksi' => $no, 'jenis_transaksi' => $jenis, 'created_by' => (string) Auth::id(), 'created_date' => now()]);
        }
    }

    /**
     * Jurnal penerimaan barang PO stok; dipanggil IncomingStok di dalam transaksinya setelah detail tersimpan.
     * Nilai persediaan = porsi (grand total − PPN) barang yang diterima; uang muka dibalik dulu, sisanya Hutang Belum Ditagih.
     *
     * @param  array<int,string>  $qty  qty diterima pada transaksi ini per baris PO
     */
    public static function journalReceipt(int $idPo, string $kode, string $tgl, array $qty): void
    {
        if (! self::installed()) {
            return;
        }
        $po = DB::table('tr_purchase_order')->where('id', $idPo)->first();
        $lines = self::lines($idPo);
        $base = self::dec($po->grand_total)->minus((string) $po->total_ppn);
        $got = PurchaseOrder::received($lines->pluck('id')->map(fn ($v) => (int) $v)->all());
        $done = self::dec(DB::table('tr_po_receipt_jurnal')->where('id_po', $idPo)->sum('nilai'));
        $complete = $lines->every(fn ($l) => self::dec($got[(int) $l->id] ?? 0)->isGreaterThanOrEqualTo((string) $l->qty));
        // Penerimaan terakhir mengambil sisa supaya total persediaan tepat sama dengan nilai PO.
        $value = ($complete ? $base->minus($done) : $base->multipliedBy(self::ratio($lines, $qty)))->toScale(2, RoundingMode::HalfUp);
        if (! $value->isPositive()) {
            return;
        }
        $balance = self::balances($idPo);
        $um = $balance['um']->isPositive() ? ($balance['um']->isLessThan($value) ? $balance['um'] : $value) : BigDecimal::zero()->toScale(2);
        $belum = $value->minus($um);
        $label = $po->no_surat.' / '.$kode;
        $rows = [['coa' => self::coa('persediaan'), 'keterangan' => 'Persediaan - '.$label, 'debit' => (string) $value, 'kredit' => '0.00']];
        if ($um->isPositive()) {
            $rows[] = ['coa' => self::coa('uang_muka'), 'keterangan' => 'Uang muka pembelian - '.$label, 'debit' => '0.00', 'kredit' => (string) $um->toScale(2)];
        }
        if ($belum->isPositive()) {
            $rows[] = ['coa' => self::coa('belum_tagih'), 'keterangan' => 'Hutang belum ditagih - '.$label, 'debit' => '0.00', 'kredit' => (string) $belum->toScale(2)];
        }
        self::writeJournal(self::named($rows), $tgl, $kode, self::JURNAL_TERIMA);
        DB::table('tr_po_receipt_jurnal')->insert(['id_po' => $idPo, 'kode_trans' => $kode, 'nilai' => (string) $value, 'uang_muka' => (string) $um->toScale(2), 'belum_tagih' => (string) $belum->toScale(2)]);
    }

    // ---- tulis -------------------------------------------------------------------------------------------------------------------

    private static function date(mixed $v, string $field, string $label, bool $required): ?string
    {
        if (($v === null || $v === '') && ! $required) {
            return null;
        }
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            self::fail($field, $label.' tidak valid.');
        }
        if ($v > today()->toDateString()) {
            self::fail($field, $label.' tidak boleh di masa depan.');
        }

        return $v;
    }

    private static function text(array $in, string $key, int $max, string $label, bool $required = false): ?string
    {
        $v = is_string($in[$key] ?? null) ? trim($in[$key]) : '';
        if ($required && $v === '') {
            self::fail($key, $label.' harus diisi.');
        }
        if (mb_strlen($v) > $max) {
            self::fail($key, $label.' maksimal '.$max.' karakter.');
        }

        return $v === '' ? null : $v;
    }

    private static function nextNumber(string $tgl): string
    {
        $prefix = 'PI-'.substr($tgl, 0, 4).'-'.substr($tgl, 5, 2).'-';
        $last = (string) DB::table('tr_po_invoice')->where('no_invoice', 'like', $prefix.'%')->orderByDesc('no_invoice')->lockForUpdate()->value('no_invoice');

        return $prefix.str_pad((string) ((int) substr($last, -6) + 1), 6, '0', STR_PAD_LEFT);
    }

    /** Kunci PO dan ambil termin yang diminta (id_top 0 = PO tanpa TOP). @return array{0:object,1:object} */
    private static function poTerm(int $idPo, int $idTop, bool $lock): array
    {
        $q = DB::table('tr_purchase_order')->where('id', $idPo);
        $po = ($lock ? $q->lockForUpdate() : $q)->first() ?? abort(404);
        $term = self::terms($po)->first(fn ($t) => (int) ($t->id ?? 0) === $idTop) ?? self::fail('id_top', 'Termin TOP tidak ditemukan. Muat ulang halaman.');

        return [$po, $term];
    }

    /**
     * @param  array<string,mixed>  $in
     * @param  ?array{path:string,name:string}  $file
     */
    public static function store(array $in, ?array $file): object
    {
        $idPo = (int) ($in['id_po'] ?? 0);
        $idTop = (int) ($in['id_top'] ?? 0);
        $data = [
            'tgl_terima' => self::date($in['tgl_terima'] ?? null, 'tgl_terima', 'Receive Invoice Date', true),
            'tgl_invoice' => self::date($in['tgl_invoice'] ?? null, 'tgl_invoice', 'Invoice Date', true),
            'no_invoice_supplier' => self::text($in, 'no_invoice_supplier', 100, 'Nomor Invoice', true),
            'no_faktur_pajak' => self::text($in, 'no_faktur_pajak', 50, 'Nomor Faktur Pajak'),
            'tgl_faktur_pajak' => self::date($in['tgl_faktur_pajak'] ?? null, 'tgl_faktur_pajak', 'Tanggal Faktur Pajak', false),
            'keterangan' => self::text($in, 'keterangan', 500, 'Keterangan'),
        ];
        $account = RequestPayments::account(['bank' => $in['bank'] ?? null, 'no_rek' => $in['no_rekening'] ?? null, 'nama' => $in['nama_rekening'] ?? null]);

        return DB::transaction(function () use ($idPo, $idTop, $data, $account, $file) {
            [$po, $term] = self::poTerm($idPo, $idTop, true);
            if ($why = self::blockReason($po, $term)) {
                self::fail('id_top', $why);
            }
            $a = self::amounts($po, $term);
            if (! self::dec($a['total'])->isPositive()) {
                self::fail('id_top', 'Nilai termin harus lebih besar dari 0.');
            }
            $dupe = DB::table('tr_po_invoice as i')->join('tr_purchase_order as p', 'p.id', '=', 'i.id_po')->where('p.id_supplier', $po->id_supplier)->where('i.status', 'aktif')
                ->whereRaw('lower(i.no_invoice_supplier) = ?', [mb_strtolower($data['no_invoice_supplier'])])->exists();
            if ($dupe) {
                self::fail('no_invoice_supplier', 'Nomor Invoice ini sudah dipakai untuk supplier yang sama.');
            }
            $number = self::nextNumber($data['tgl_terima']);
            $journal = self::journal($po, $term->group_top, $a, $number.' / '.$po->no_surat);
            $id = DB::table('tr_po_invoice')->insertGetId(['no_invoice' => $number, 'id_po' => $po->id, 'id_top' => $term->id, 'group_top' => $term->group_top, 'persen' => $term->persen, ...$data, ...$a,
                'jurnal_um' => $journal['um'], 'jurnal_belum_tagih' => $journal['belum'], 'bank' => $account['bank'], 'no_rekening' => $account['no_rek'], 'nama_rekening' => $account['nama'],
                'file_path' => $file['path'] ?? null, 'file_nama' => $file['name'] ?? null, 'status' => 'aktif', 'kunci' => self::key($po, $term->id === null ? null : (int) $term->id),
                'created_by' => Auth::id(), 'created_date' => now()]);
            self::writeJournal($journal['rows'], $data['tgl_terima'], $number, self::JURNAL);
            write_log('Receive Invoice', 'Tambah', 'Tambah '.$number.' dari '.$po->no_surat.' ('.$term->group_top.')', ['new' => ['total' => $a['total'], 'invoice' => $data['no_invoice_supplier']]], 'tr_po_invoice', $id, $number);

            return (object) ['id' => $id, 'no_invoice' => $number];
        }, 3);
    }

    /** Alasan invoice tidak dapat dibatalkan; null bila boleh. */
    public static function cancelBlock(object $inv): ?string
    {
        if ($inv->status !== 'aktif') {
            return 'Invoice sudah dibatalkan.';
        }
        if (Schema::hasTable('rp_pengajuan_detail') && RpSources::locked(RpSources::PO_INVOICE, (int) $inv->id)) {
            return 'Invoice sudah diajukan ke Request Payment.';
        }
        if (DB::table('tr_jurnal')->where('jenis_transaksi', self::JURNAL)->where('no_transaksi', $inv->no_invoice)->where('sts', '1')->exists()) {
            return 'Jurnal invoice sudah diposting.';
        }
        $balance = self::balances((int) $inv->id_po);
        if ($balance['um']->minus((string) $inv->jurnal_um)->isNegative()) {
            return 'Uang muka invoice ini sudah dipakai oleh penerimaan barang atau invoice lain.';
        }

        return null;
    }

    public static function cancel(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $idPo = DB::table('tr_po_invoice')->where('id', $id)->value('id_po') ?? abort(404);
            DB::table('tr_purchase_order')->where('id', $idPo)->lockForUpdate()->first();
            $inv = DB::table('tr_po_invoice')->where('id', $id)->lockForUpdate()->first();
            if ($why = self::cancelBlock($inv)) {
                self::fail('batal', $why);
            }
            DB::table('tr_po_invoice')->where('id', $id)->update(['status' => 'batal', 'kunci' => null, 'batal_by' => Auth::id(), 'batal_date' => now(), 'updated_by' => Auth::id(), 'updated_date' => now()]);
            DB::table('tr_jurnal')->where('jenis_transaksi', self::JURNAL)->where('no_transaksi', $inv->no_invoice)->where('sts', '0')->delete();
            write_log('Receive Invoice', 'Ubah', 'Batalkan '.$inv->no_invoice, null, 'tr_po_invoice', $id, $inv->no_invoice);

            return $inv->no_invoice;
        }, 3);
    }

    // ---- guard PO ----------------------------------------------------------------------------------------------------------------

    public static function hasActive(int $idPo): bool
    {
        return self::installed() && DB::table('tr_po_invoice')->where('id_po', $idPo)->where('status', 'aktif')->exists();
    }

    public static function hasUnpaid(int $idPo): bool
    {
        if (! self::installed()) {
            return false;
        }

        return DB::table('tr_po_invoice')->where('id_po', $idPo)->where('status', 'aktif')->pluck('id')
            ->contains(fn ($id) => RpSources::state(RpSources::PO_INVOICE, (int) $id)['state'] !== 'dibayar');
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    /** @return array{label:string,payment:?string} */
    private static function state(object $inv): array
    {
        if ($inv->status !== 'aktif') {
            return ['label' => 'Batal', 'payment' => null];
        }
        $s = Schema::hasTable('rp_pengajuan_detail') ? RpSources::state(RpSources::PO_INVOICE, (int) $inv->id) : ['state' => 'belum', 'payment' => null];

        return ['label' => match ($s['state']) {
            'dibayar' => 'Lunas', 'disetujui' => 'Menunggu Payment', 'diajukan' => 'Diajukan', 'ditolak' => 'Ditolak RP', default => 'Belum Lunas'
        }, 'payment' => $s['payment']];
    }

    /**
     * Baris daftar satu tab: tiap termin grup $group dari PO Rupiah yang disetujui (termin belum ditagih berstatus Waiting), termasuk invoice yang dibatalkan.
     *
     * @return list<array<string,mixed>>
     */
    public static function rows(string $group, ?int $supplier): array
    {
        if (! isset(self::GROUPS[$group])) {
            self::fail('group', 'Tab tidak dikenal.');
        }
        $pos = DB::table('tr_purchase_order')->where('status', 'disetujui')->where('mata_uang', 'IDR')->when($supplier, fn ($q, $v) => $q->where('id_supplier', $v))->orderByDesc('id')->get();
        $invoices = DB::table('tr_po_invoice')->whereIn('id_po', $pos->pluck('id'))->where('group_top', $group)->orderByDesc('id')->get();
        $out = [];
        foreach ($pos as $po) {
            foreach (self::terms($po)->where('group_top', $group) as $term) {
                $idTop = $term->id === null ? 0 : (int) $term->id;
                $mine = $invoices->filter(fn ($i) => (int) $i->id_po === (int) $po->id && (int) ($i->id_top ?? 0) === $idTop)->values();
                $active = $mine->firstWhere('status', 'aktif');
                if (! $active && $po->closed_date && $mine->isEmpty()) {
                    continue;
                }
                $base = ['id_po' => (int) $po->id, 'id_top' => $idTop, 'no_po' => $po->no_surat, 'supplier' => $po->supplier_nama, 'tanggal_po' => $po->tanggal, 'keterangan' => (string) ($term->keterangan ?: $po->keterangan),
                    'persen' => rtrim(rtrim((string) self::dec($term->persen)->toScale(2), '0'), '.'), 'nilai' => self::money($active->total ?? $term->nilai)];
                if ($active) {
                    $s = self::state($active);
                    $out[] = $base + ['id' => (int) $active->id, 'no_invoice' => $active->no_invoice, 'no_invoice_supplier' => $active->no_invoice_supplier, 'no_payment' => $s['payment'], 'status' => $s['label'],
                        'alasan' => null, 'dapat_ditagih' => false, 'dapat_dibatalkan' => self::cancelBlock($active) === null];
                } elseif (! $po->closed_date) {
                    $why = self::blockReason($po, $term);
                    $out[] = $base + ['id' => null, 'no_invoice' => null, 'no_invoice_supplier' => null, 'no_payment' => null, 'status' => 'Waiting', 'alasan' => $why, 'dapat_ditagih' => $why === null, 'dapat_dibatalkan' => false];
                }
                foreach ($mine->where('status', 'batal') as $i) {
                    $out[] = $base + ['id' => (int) $i->id, 'no_invoice' => $i->no_invoice, 'no_invoice_supplier' => $i->no_invoice_supplier, 'no_payment' => null, 'status' => 'Batal', 'alasan' => null,
                        'dapat_ditagih' => false, 'dapat_dibatalkan' => false];
                }
            }
        }

        return $out;
    }

    /** Data form terima invoice (angka dan pratinjau jurnal dari server). @return array<string,mixed> */
    public static function prepare(int $idPo, int $idTop): array
    {
        [$po, $term] = self::poTerm($idPo, $idTop, false);
        if ($why = self::blockReason($po, $term)) {
            self::fail('id_top', $why);
        }
        $a = self::amounts($po, $term);
        $journal = self::journal($po, $term->group_top, $a, $po->no_surat);
        $supplier = DB::table('ms_supplier')->where('id', $po->id_supplier)->first();

        return ['id_po' => (int) $po->id, 'id_top' => $idTop, 'no_po' => $po->no_surat, 'supplier' => $po->supplier_nama, 'group' => $term->group_top, 'persen' => (string) self::dec($term->persen)->toScale(2),
            'mata_uang' => $po->mata_uang, 'dpp' => $a['dpp'], 'ppn' => $a['ppn'], 'total' => $a['total'],
            'diskon' => self::money(self::dec($po->total_diskon)->multipliedBy((string) $term->persen)->dividedBy(100, 2, RoundingMode::HalfUp)),
            'bank' => (string) ($supplier->bank ?? ''), 'no_rekening' => (string) ($supplier->no_rekening ?? ''), 'nama_rekening' => (string) ($supplier->nama_rekening ?? ''),
            'jurnal' => $journal['rows']];
    }

    /** Invoice lengkap untuk detail; 404 bila tidak ada. @return array<string,mixed> */
    public static function find(int $id): array
    {
        $i = DB::table('tr_po_invoice')->where('id', $id)->first() ?? abort(404);
        $po = DB::table('tr_purchase_order')->where('id', $i->id_po)->first();
        $s = self::state($i);
        $jurnal = DB::table('tr_jurnal')->where('jenis_transaksi', self::JURNAL)->where('no_transaksi', $i->no_invoice)->orderBy('id')->get(['coa', 'nm_coa', 'keterangan', 'debit', 'kredit']);

        return ['id' => (int) $i->id, 'no_invoice' => $i->no_invoice, 'no_po' => $po->no_surat, 'supplier' => $po->supplier_nama, 'group' => $i->group_top, 'persen' => (string) self::dec($i->persen)->toScale(2),
            'mata_uang' => $po->mata_uang, 'diskon' => self::money(self::dec($po->total_diskon)->multipliedBy((string) $i->persen)->dividedBy(100, 2, RoundingMode::HalfUp)), 'tgl_terima' => $i->tgl_terima, 'tgl_invoice' => $i->tgl_invoice, 'no_invoice_supplier' => $i->no_invoice_supplier, 'no_faktur_pajak' => (string) $i->no_faktur_pajak,
            'tgl_faktur_pajak' => $i->tgl_faktur_pajak, 'dpp' => self::money($i->dpp), 'ppn' => self::money($i->ppn), 'total' => self::money($i->total), 'bank' => $i->bank, 'no_rekening' => $i->no_rekening,
            'nama_rekening' => $i->nama_rekening, 'keterangan' => (string) $i->keterangan, 'status' => $s['label'], 'no_payment' => $s['payment'], 'file_nama' => $i->file_nama,
            'jurnal' => $jurnal->map(fn ($r) => ['coa' => $r->coa, 'nm_coa' => $r->nm_coa, 'keterangan' => $r->keterangan, 'debit' => self::money($r->debit), 'kredit' => self::money($r->kredit)])->all()];
    }
}
