<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Incoming Departemen: tanda terima barang/jasa non-stok (specs/docs-to-be/fr-nfr-incoming-departemen.md, USULAN menunggu BA; asal perilaku: RE incoming_departemen Sendigs).
 * Sumber: PO Departemen yang disetujui dan Kasbon PR Departemen yang disetujui (NON-PO). Tanpa jurnal dan stok.
 * Beda dari Sendigs: satu dokumen per penerimaan, sisa dihitung server per baris di bawah kunci, hanya dokumen disetujui dan belum closed, izin diperiksa.
 */
class IncomingDepartemen
{
    public const MENU = 'incoming_departemen';

    public const NON_PO = 'non-po';

    public const SUMBER = ['po' => 'PO', 'kasbon' => 'NON-PO'];

    public const MAX_LINES = 200;

    public const MAX_BACKDATE_DAYS = 31;

    public const FILE_PREFIX = 'uploads/incoming_departemen/';

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) ($v ?? 0));
    }

    public static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    public static function installed(): bool
    {
        return Schema::hasTable('tr_incoming_departemen');
    }

    /** Total diterima per baris sumber. @param  list<int>  $ids  @return array<int,string> */
    public static function received(string $sumber, array $ids): array
    {
        if ($ids === [] || ! self::installed()) {
            return [];
        }

        return DB::table('tr_incoming_departemen_detail as d')->join('tr_incoming_departemen as h', 'h.id', '=', 'd.id_incoming')->where('h.sumber', $sumber)->whereIn('d.id_sumber_detail', $ids)
            ->groupBy('d.id_sumber_detail')->get(['d.id_sumber_detail', DB::raw('sum(d.qty_oke) as q')])->mapWithKeys(fn ($r) => [(int) $r->id_sumber_detail => (string) $r->q])->all();
    }

    /** Baris sumber yang boleh diterima, kolom seragam: id, id_dokumen, nama, spec, unit, qty, departemen. */
    private static function lineQuery(string $sumber): Builder
    {
        if ($sumber === 'po') {
            return DB::table('tr_purchase_order_detail as d')->join('tr_purchase_order as h', 'h.id', '=', 'd.id_po')->leftJoin('pr_departemen as pr', 'pr.id', '=', 'd.id_pr_header')
                ->leftJoin('ms_departemen as dp', 'dp.id', '=', 'pr.id_departemen')->where('h.jenis', 'departemen')->where('h.status', 'disetujui')->whereNull('h.closed_date')
                ->select(['d.id', 'd.id_po as id_dokumen', 'd.nama', 'd.deskripsi as spec', 'd.unit', 'd.qty', 'dp.nama as departemen']);
        }
        if ($sumber === 'kasbon') {
            return DB::table('kasbon_pr_detail as d')->join('kasbon_pr as h', 'h.id', '=', 'd.id_kasbon')->leftJoin('pr_departemen_detail as pd', 'pd.id', '=', 'd.ref_detail_id')
                ->leftJoin('ms_departemen as dp', 'dp.id', '=', 'h.id_dept')->where('h.jenis_pr', 'departemen')->where('h.phase', 'disetujui')
                ->select(['d.id', 'd.id_kasbon as id_dokumen', 'd.nm_barang as nama', 'pd.spec', 'd.unit', 'd.qty', 'dp.nama as departemen']);
        }
        self::fail('sumber', 'Sumber tidak dikenal.');
    }

    private const DOC_KEY = ['po' => 'id_po', 'kasbon' => 'id_kasbon'];

    private static function lineRow(object $r, array $got): array
    {
        $in = self::dec($got[(int) $r->id] ?? 0);
        $sisa = self::dec($r->qty)->minus($in);

        return ['id' => (int) $r->id, 'departemen' => (string) $r->departemen, 'nama' => $r->nama, 'spec' => (string) $r->spec, 'unit' => (string) $r->unit,
            'qty' => self::plain($r->qty), 'qty_in' => self::plain($in), 'sisa' => self::plain($sisa->isNegative() ? 0 : $sisa)];
    }

    /** Sumber dan supplier dari pilihan "Supplier" pada form: id supplier = PO, "non-po" = Kasbon. @return array{0:string,1:?int} */
    public static function source(mixed $supplier): array
    {
        if ($supplier === self::NON_PO) {
            return ['kasbon', null];
        }
        $id = is_numeric($supplier) ? (int) $supplier : 0;
        if ($id < 1) {
            self::fail('supplier', 'Supplier belum dipilih.');
        }

        return ['po', $id];
    }

    /** Dokumen yang masih punya sisa untuk pilihan supplier. @return list<array{id:int,tipe:string,no_dokumen:string,no_pr:string,keterangan:string}> */
    public static function documents(mixed $supplier): array
    {
        [$sumber, $idSupplier] = self::source($supplier);
        $rows = self::lineQuery($sumber)->when($idSupplier, fn ($q, $v) => $q->where('h.id_supplier', $v))->get();
        $got = self::received($sumber, $rows->pluck('id')->map(fn ($v) => (int) $v)->all());
        $ids = $rows->filter(fn ($r) => self::dec($r->qty)->isGreaterThan($got[(int) $r->id] ?? 0))->pluck('id_dokumen')->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        if ($sumber === 'kasbon') {
            return DB::table('kasbon_pr')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_doc', 'no_pr', 'keperluan'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'tipe' => 'NON-PO', 'no_dokumen' => $r->no_doc, 'no_pr' => $r->no_pr, 'keterangan' => (string) $r->keperluan])->all();
        }

        return DB::table('tr_purchase_order')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_surat', 'keterangan'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'tipe' => 'PO', 'no_dokumen' => $r->no_surat, 'no_pr' => self::noPr((int) $r->id), 'keterangan' => (string) $r->keterangan])->all();
    }

    private static function noPr(int $idPo): string
    {
        return mb_substr(DB::table('tr_purchase_order_detail')->where('id_po', $idPo)->orderBy('id')->pluck('no_pr')->unique()->implode(', '), 0, 100);
    }

    /** Baris satu dokumen yang masih punya sisa. @return list<array<string,mixed>> */
    public static function items(mixed $supplier, int $idDokumen): array
    {
        [$sumber, $idSupplier] = self::source($supplier);
        $rows = self::lineQuery($sumber)->where('d.'.self::DOC_KEY[$sumber], $idDokumen)->when($idSupplier, fn ($q, $v) => $q->where('h.id_supplier', $v))->orderBy('d.id')->get();
        $got = self::received($sumber, $rows->pluck('id')->map(fn ($v) => (int) $v)->all());

        return $rows->map(fn ($r) => self::lineRow($r, $got))->filter(fn ($l) => self::dec($l['sisa'])->isPositive())->values()->all();
    }

    private static function nextKode(string $tanggal): string
    {
        $prefix = 'TRD'.substr($tanggal, 2, 2).substr($tanggal, 5, 2);
        $last = (string) DB::table('tr_incoming_departemen')->where('kode_trans', 'like', $prefix.'%')->orderByDesc('kode_trans')->lockForUpdate()->value('kode_trans');

        return $prefix.str_pad((string) ((int) substr($last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    private static function text(mixed $v, string $field, int $max, string $label, bool $required = false): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($required && $v === '') {
            self::fail($field, $label.' harus diisi.');
        }
        if (mb_strlen($v) > $max) {
            self::fail($field, $label.' maksimal '.$max.' karakter.');
        }

        return $v === '' ? null : $v;
    }

    /**
     * @param  array<string,mixed>  $in
     * @param  ?array{path:string,name:string}  $file
     */
    public static function receive(array $in, ?array $file): object
    {
        [$sumber, $idSupplier] = self::source($in['supplier'] ?? null);
        $idDokumen = (int) ($in['id_dokumen'] ?? 0);
        $pic = self::text($in['pic'] ?? null, 'pic', 100, 'PIC', true);
        $note = self::text($in['note'] ?? null, 'note', 1000, 'Note');
        $tgl = $in['tanggal'] ?? null;
        if (! is_string($tgl) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || ! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
            self::fail('tanggal', 'Date Transaksi tidak valid.');
        }
        if ($tgl > today()->toDateString() || $tgl < today()->subDays(self::MAX_BACKDATE_DAYS)->toDateString()) {
            self::fail('tanggal', 'Date Transaksi harus antara '.self::MAX_BACKDATE_DAYS.' hari ke belakang dan hari ini.');
        }
        $items = [];
        foreach (is_array($in['items'] ?? null) ? $in['items'] : [] as $r) {
            $qty = is_array($r) ? trim((string) ($r['qty'] ?? '')) : '';
            if ($qty === '' || (is_numeric($qty) && (float) $qty == 0.0)) {
                continue;
            }
            $id = (int) ($r['id'] ?? 0);
            if ($id < 1 || isset($items[$id]) || ! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $qty)) {
                self::fail('items', 'Qty Diterima harus angka positif (maksimal 2 desimal) dan tiap barang hanya sekali.');
            }
            $items[$id] = ['qty' => self::dec($qty), 'keterangan' => self::text($r['keterangan'] ?? null, 'items', 255, 'Catatan')];
        }
        if ($items === []) {
            self::fail('items', 'Isi Qty Diterima minimal pada satu barang.');
        }
        if (count($items) > self::MAX_LINES) {
            self::fail('items', 'Maksimal '.self::MAX_LINES.' barang per penerimaan.');
        }

        return DB::transaction(function () use ($sumber, $idSupplier, $idDokumen, $tgl, $pic, $note, $items, $file) {
            $table = $sumber === 'po' ? 'tr_purchase_order' : 'kasbon_pr';
            $doc = DB::table($table)->where('id', $idDokumen)->lockForUpdate()->first() ?? self::fail('id_dokumen', 'Dokumen tidak ditemukan.');
            // Dibaca ulang di bawah kunci: dokumen yang baru saja ditolak, di-close, atau milik supplier lain tidak punya baris.
            $lines = self::lineQuery($sumber)->where('d.'.self::DOC_KEY[$sumber], $idDokumen)->when($idSupplier, fn ($q, $v) => $q->where('h.id_supplier', $v))->whereIn('d.id', array_keys($items))->get()->keyBy('id');
            $got = self::received($sumber, array_keys($items));
            $kode = self::nextKode($tgl);
            $noDok = $sumber === 'po' ? $doc->no_surat : $doc->no_doc;
            $rows = [];
            $total = BigDecimal::zero();
            $depts = [];
            foreach ($items as $id => $it) {
                $l = $lines->get($id) ?? self::fail('items', 'Barang #'.$id.' bukan bagian dari dokumen '.$noDok.' atau dokumennya sudah tidak dapat diterima.');
                $sisa = self::dec($l->qty)->minus($got[$id] ?? 0);
                if ($it['qty']->isGreaterThan($sisa)) {
                    self::fail('items', $l->nama.': Qty Diterima ('.self::plain($it['qty']).') melebihi Qty Belum Dikirim ('.self::plain($sisa->isNegative() ? 0 : $sisa).').');
                }
                $rows[] = ['id_sumber_detail' => $id, 'nama' => $l->nama, 'spec' => $l->spec, 'unit' => $l->unit, 'qty_order' => self::plain($l->qty), 'qty_oke' => (string) $it['qty'], 'keterangan' => $it['keterangan']];
                $total = $total->plus($it['qty']);
                if ($l->departemen) {
                    $depts[$l->departemen] = true;
                }
            }
            $idIncoming = DB::table('tr_incoming_departemen')->insertGetId(['kode_trans' => $kode, 'tanggal' => $tgl, 'sumber' => $sumber, 'id_dokumen' => $idDokumen, 'no_dokumen' => $noDok,
                'no_pr' => $sumber === 'po' ? self::noPr($idDokumen) : $doc->no_pr, 'supplier_nama' => $sumber === 'po' ? $doc->supplier_nama : null, 'departemen' => mb_substr(implode(', ', array_keys($depts)), 0, 150) ?: null,
                'pic' => $pic, 'note' => $note, 'file_path' => $file['path'] ?? null, 'file_nama' => $file['name'] ?? null, 'jumlah' => (string) $total, 'created_by' => Auth::id(), 'created_date' => now()]);
            DB::table('tr_incoming_departemen_detail')->insert(array_map(fn ($r) => ['id_incoming' => $idIncoming, ...$r], $rows));
            write_log('Incoming Departemen', 'Tambah', 'Incoming departemen '.$kode.' dari '.$noDok, ['new' => ['barang' => count($rows), 'jumlah' => (string) $total]], 'tr_incoming_departemen', $idIncoming, $kode);

            return (object) ['id' => $idIncoming, 'kode_trans' => $kode];
        }, 3);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('tr_incoming_departemen as a')->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')->select(['a.*', 'u.nm_lengkap as oleh']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("a.kode_trans like ? escape '!'", [$like])->orWhereRaw("a.no_dokumen like ? escape '!'", [$like])->orWhereRaw("a.pic like ? escape '!'", [$like])
                ->orWhereRaw("a.supplier_nama like ? escape '!'", [$like])->orWhereRaw("u.nm_lengkap like ? escape '!'", [$like])
                ->when(mb_strtolower($v) === 'non-po', fn ($x) => $x->orWhere('a.sumber', 'kasbon')));
        });
    }

    public static function rowView(object $r): array
    {
        return ['kode_trans' => $r->kode_trans, 'tanggal' => $r->tanggal, 'no_dokumen' => $r->no_dokumen, 'no_pr' => $r->no_pr, 'tipe' => self::SUMBER[$r->sumber] ?? $r->sumber, 'jumlah' => self::plain($r->jumlah),
            'pic' => $r->pic, 'oleh' => $r->oleh, 'supplier' => $r->supplier_nama ?: 'NON-PO', 'departemen' => $r->departemen, 'file_nama' => $r->file_nama];
    }

    /** Satu penerimaan lengkap untuk detail dan cetak; 404 bila kode tidak ada. @return array<string,mixed> */
    public static function find(string $kode): array
    {
        $h = self::listQuery()->where('a.kode_trans', $kode)->first() ?? abort(404);
        $rows = DB::table('tr_incoming_departemen_detail')->where('id_incoming', $h->id)->orderBy('id')->get();

        return self::rowView($h) + ['id' => (int) $h->id, 'note' => $h->note, 'items' => $rows->map(fn ($d) => ['id' => (int) $d->id, 'nama' => $d->nama, 'spec' => (string) $d->spec, 'unit' => (string) $d->unit,
            'qty_order' => self::plain($d->qty_order), 'qty' => self::plain($d->qty_oke), 'keterangan' => $d->keterangan])->all()];
    }
}
