<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Incoming Asset: tanda terima barang aset dari PO Asset (specs/docs-to-be/fr-nfr-incoming-asset.md, USULAN menunggu BA; asal perilaku: RE incoming_asset/asset Sendigs).
 * Hanya tanda terima: tanpa daftar aset, penyusutan, jurnal, atau stok.
 * Beda dari Sendigs: parsial; status NO tidak dihitung diterima; hanya PO disetujui dan belum closed; sisa dihitung server di bawah kunci PO; izin diperiksa.
 */
class IncomingAsset
{
    public const MENU = 'incoming_asset';

    public const MAX_LINES = 200;

    public const MAX_BACKDATE_DAYS = 31;

    public const FILE_PREFIX = 'uploads/incoming_asset/';

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function installed(): bool
    {
        return Schema::hasTable('tr_incoming_asset');
    }

    /** Total diterima (status Y) per baris PO. @param  list<int>  $ids  @return array<int,string> */
    public static function received(array $ids): array
    {
        if ($ids === [] || ! self::installed()) {
            return [];
        }

        return DB::table('tr_incoming_asset_detail')->where('diterima', 'Y')->whereIn('id_po_detail', $ids)->groupBy('id_po_detail')
            ->get(['id_po_detail', DB::raw('sum(qty_oke) as q')])->mapWithKeys(fn ($r) => [(int) $r->id_po_detail => (string) $r->q])->all();
    }

    /** Baris PO aset yang boleh diterima. */
    private static function lineQuery(): Builder
    {
        return DB::table('tr_purchase_order_detail as d')->join('tr_purchase_order as h', 'h.id', '=', 'd.id_po')->leftJoin('pr_asset_header as pr', 'pr.id', '=', 'd.id_pr_header')
            ->leftJoin('ms_departemen as dp', 'dp.id', '=', 'pr.id_dept')->where('h.jenis', 'asset')->where('h.status', 'disetujui')->whereNull('h.closed_date')
            ->select(['d.id', 'd.id_po', 'd.nama', 'd.qty', 'dp.id as id_dept', 'dp.nama as departemen']);
    }

    private static function lineRow(object $r, array $got): array
    {
        $qty = (int) round((float) $r->qty);
        $in = (int) round((float) ($got[(int) $r->id] ?? 0));

        return ['id' => (int) $r->id, 'id_dept' => $r->id_dept !== null ? (int) $r->id_dept : null, 'departemen' => (string) $r->departemen, 'nama' => $r->nama,
            'qty' => $qty, 'qty_in' => $in, 'sisa' => max(0, $qty - $in)];
    }

    /** PO aset yang masih punya sisa. @return list<array{id:int,label:string}> */
    public static function documents(): array
    {
        $rows = self::lineQuery()->get();
        $got = self::received($rows->pluck('id')->map(fn ($v) => (int) $v)->all());
        $ids = $rows->filter(fn ($r) => self::lineRow($r, $got)['sisa'] > 0)->pluck('id_po')->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('tr_purchase_order')->whereIn('id', $ids)->orderByDesc('id')->limit(500)->get(['id', 'no_surat', 'supplier_nama'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'label' => 'PO - '.$r->no_surat.' - '.$r->supplier_nama])->all();
    }

    /** Baris satu PO yang masih punya sisa. @return list<array<string,mixed>> */
    public static function items(int $idPo): array
    {
        $rows = self::lineQuery()->where('d.id_po', $idPo)->orderBy('d.id')->get();
        $got = self::received($rows->pluck('id')->map(fn ($v) => (int) $v)->all());

        return $rows->map(fn ($r) => self::lineRow($r, $got))->filter(fn ($l) => $l['sisa'] > 0)->values()->all();
    }

    private static function nextKode(string $tanggal): string
    {
        $prefix = 'TAS'.substr($tanggal, 2, 2).substr($tanggal, 5, 2);
        $last = (string) DB::table('tr_incoming_asset')->where('kode_trans', 'like', $prefix.'%')->orderByDesc('kode_trans')->lockForUpdate()->value('kode_trans');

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
        $idPo = (int) ($in['id_po'] ?? 0);
        if ($idPo < 1) {
            self::fail('id_po', 'Nomor PO belum dipilih.');
        }
        $pic = self::text($in['pic'] ?? null, 'pic', 100, 'PIC', true);
        $note = self::text($in['note'] ?? null, 'note', 1000, 'Note');
        $costCenter = self::text($in['cost_center'] ?? null, 'cost_center', 100, 'Cost Center');
        $dept = DB::table('ms_departemen')->where('id', (int) ($in['id_dept'] ?? 0))->first() ?? self::fail('id_dept', 'Department belum dipilih.');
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
            if ($id < 1 || isset($items[$id]) || ! preg_match('/^[1-9]\d{0,8}$/', $qty)) {
                self::fail('items', 'Qty Diterima harus bilangan bulat positif dan tiap barang hanya sekali.');
            }
            $status = $r['diterima'] ?? null;
            if (! in_array($status, ['Y', 'N'], true)) {
                self::fail('items', 'Status YES/NO belum dipilih.');
            }
            $items[$id] = ['qty' => (int) $qty, 'diterima' => $status, 'catatan' => self::text($r['catatan'] ?? null, 'items', 255, 'Catatan'), 'pemeriksa' => self::text($r['pemeriksa'] ?? null, 'items', 100, 'Pemeriksa')];
        }
        if ($items === []) {
            self::fail('items', 'Isi Qty Diterima minimal pada satu barang.');
        }
        if (count($items) > self::MAX_LINES) {
            self::fail('items', 'Maksimal '.self::MAX_LINES.' barang per penerimaan.');
        }

        return DB::transaction(function () use ($idPo, $tgl, $pic, $note, $costCenter, $dept, $items, $file) {
            $po = DB::table('tr_purchase_order')->where('id', $idPo)->lockForUpdate()->first() ?? self::fail('id_po', 'PO tidak ditemukan.');
            // Dibaca ulang di bawah kunci: PO yang baru ditolak atau di-close tidak punya baris.
            $lines = self::lineQuery()->where('d.id_po', $idPo)->whereIn('d.id', array_keys($items))->get()->keyBy('id');
            $got = self::received(array_keys($items));
            $rows = [];
            $total = 0;
            foreach ($items as $id => $it) {
                $l = $lines->get($id) ?? self::fail('items', 'Barang #'.$id.' bukan bagian dari PO '.$po->no_surat.' atau PO sudah tidak dapat diterima.');
                $line = self::lineRow($l, $got);
                if ($it['qty'] > $line['sisa']) {
                    self::fail('items', $l->nama.': Qty Diterima ('.$it['qty'].') melebihi Qty Belum Diterima ('.$line['sisa'].').');
                }
                $rows[] = ['id_po_detail' => $id, 'nama' => $l->nama, 'qty_order' => $line['qty'], 'qty_oke' => $it['qty'], 'diterima' => $it['diterima'], 'catatan' => $it['catatan'], 'pemeriksa' => $it['pemeriksa']];
                if ($it['diterima'] === 'Y') {
                    $total += $it['qty'];
                }
            }
            $kode = self::nextKode($tgl);
            $idIncoming = DB::table('tr_incoming_asset')->insertGetId(['kode_trans' => $kode, 'tanggal' => $tgl, 'id_po' => $idPo, 'no_po' => $po->no_surat, 'supplier_nama' => $po->supplier_nama, 'id_dept' => $dept->id,
                'departemen' => $dept->nama, 'cost_center' => $costCenter, 'pic' => $pic, 'note' => $note, 'file_path' => $file['path'] ?? null, 'file_nama' => $file['name'] ?? null, 'jumlah' => $total,
                'created_by' => Auth::id(), 'created_date' => now()]);
            DB::table('tr_incoming_asset_detail')->insert(array_map(fn ($r) => ['id_incoming' => $idIncoming, ...$r], $rows));
            write_log('Incoming Asset', 'Tambah', 'Incoming asset '.$kode.' dari '.$po->no_surat, ['new' => ['barang' => count($rows), 'jumlah_diterima' => $total]], 'tr_incoming_asset', $idIncoming, $kode);

            return (object) ['id' => $idIncoming, 'kode_trans' => $kode];
        }, 3);
    }

    // ---- baca --------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('tr_incoming_asset as a')->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')->select(['a.*', 'u.nm_lengkap as oleh']);
    }

    public static function search(Builder $q, ?string $term): void
    {
        $q->when($term, function ($w, $v) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("a.kode_trans like ? escape '!'", [$like])->orWhereRaw("a.no_po like ? escape '!'", [$like])->orWhereRaw("a.pic like ? escape '!'", [$like])
                ->orWhereRaw("a.departemen like ? escape '!'", [$like])->orWhereRaw("a.note like ? escape '!'", [$like])->orWhereRaw("u.nm_lengkap like ? escape '!'", [$like]));
        });
    }

    public static function rowView(object $r): array
    {
        return ['kode_trans' => $r->kode_trans, 'tanggal' => $r->tanggal, 'no_po' => $r->no_po, 'supplier' => $r->supplier_nama, 'departemen' => $r->departemen, 'pic' => $r->pic, 'note' => $r->note,
            'jumlah' => (int) $r->jumlah, 'oleh' => $r->oleh, 'created_date' => $r->created_date, 'file_nama' => $r->file_nama];
    }

    /** Satu penerimaan lengkap untuk detail dan cetak; 404 bila kode tidak ada. @return array<string,mixed> */
    public static function find(string $kode): array
    {
        $h = self::listQuery()->where('a.kode_trans', $kode)->first() ?? abort(404);
        $rows = DB::table('tr_incoming_asset_detail')->where('id_incoming', $h->id)->orderBy('id')->get();

        return self::rowView($h) + ['id' => (int) $h->id, 'cost_center' => $h->cost_center, 'items' => $rows->map(fn ($d) => ['id' => (int) $d->id, 'nama' => $d->nama, 'qty_order' => (int) $d->qty_order,
            'qty' => (int) $d->qty_oke, 'diterima' => $d->diterima, 'catatan' => $d->catatan, 'pemeriksa' => $d->pemeriksa])->all()];
    }
}
