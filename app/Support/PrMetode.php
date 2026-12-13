<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Metode Pembelian (specs/docs-to-be/fr-nfr-metode-pembelian.md, USULAN menunggu BA; asal perilaku: RE modul metode_pembelian Sendigs, alur save_rfq).
 * Memilih cara pembelian untuk PR Departemen, PR Stok, dan PR Asset yang sudah Disetujui: PO, Kasbon, atau Direct Payment. Kode Sendigs dipertahankan ('1', '2', '3').
 * Labmania hanya mencatat metode (siapa dan kapan); dokumen turunan (DPM, PO, Kasbon, Request Payment dari PR) dikerjakan modul lain. Pilihan bersifat final.
 * Beda dari Sendigs: semua endpoint memeriksa hak, hanya PR Disetujui yang belum bermetode dan belum ditutup yang dapat dipilih (Sendigs menimpa metode kapan saja),
 * metode di luar daftar ditolak (Sendigs menganggapnya Cash), satu permintaan atomik, kategori diturunkan server dari data PR, tanpa SQL mentah, setiap pilihan dicatat.
 */
class PrMetode
{
    public const METODE = ['1' => 'PO', '2' => 'Kasbon', '3' => 'Direct Payment'];

    /** Nilai isian form => kode tersimpan. */
    public const INPUT = ['po' => '1', 'kasbon' => '2', 'direct_payment' => '3'];

    public const JENIS = [
        'departemen' => ['table' => 'pr_departemen', 'label' => 'Departemen'],
        'stok' => ['table' => 'pr_stok_header', 'label' => 'Stok'],
        'asset' => ['table' => 'pr_asset_header', 'label' => 'Asset'],
    ];

    /** Tahap sesudah Metode Pembelian per metode: [nama tahap, teks status]. Teks mengikuti pr_progress_helper.php Sendigs. */
    private const TAIL = ['1' => ['PO', 'Menunggu PO'], '2' => ['Kasbon', 'Menunggu Pembuatan Kasbon'], '3' => ['Request Payment', 'Menunggu Request Payment']];

    public const MAX_PICKS = 200;

    public const LIST_LIMIT = 500;

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Kode metode ('1'|'2'|'3') dari nilai kolom apa pun (tinyint atau string); null bila kosong atau tidak dikenal. */
    public static function code(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $code = (string) (int) $value;

        return isset(self::METODE[$code]) ? $code : null;
    }

    public static function label(mixed $value): ?string
    {
        $code = self::code($value);

        return $code === null ? null : self::METODE[$code];
    }

    /**
     * Sisipkan tahap sesudah Metode Pembelian ke Progress PR bila metode sudah dipilih. Hanya berlaku untuk PR yang sedang di tahap terakhir dan berjalan
     * (Disetujui); PR menunggu approval, ditolak, atau belum bermetode tidak berubah.
     *
     * @param  array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}  $p
     * @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}
     */
    public static function progress(array $p, object $r, ?string $jenis = null): array
    {
        $code = self::code($r->metode_pembelian ?? null);
        if ($code === null || $p['state'] !== 'active' || $p['stage'] !== count($p['stages'])) {
            return $p;
        }
        $date = filled($r->metode_date ?? null) ? Carbon::parse($r->metode_date)->format('d M Y') : '';
        if ($code === '2') {
            return self::kasbonProgress($p, $r, $jenis, $date);
        }
        if ($code === '1' && $jenis !== null && isset($r->id) && Schema::hasTable('tr_purchase_order') && ($po = PurchaseOrder::prStatus($jenis, (int) $r->id))) {
            return self::poProgress($p, $po);
        }
        $stages = $p['stages'];
        $stages[count($stages) - 1]['state'] = 'done';
        [$name, $text] = self::TAIL[$code];
        $no = count($stages) + 1;
        $stages[] = ['no' => $no, 'name' => $name, 'state' => 'active'];

        return ['stage' => $no, 'state' => 'active', 'text' => $text, 'meta' => 'Metode: '.self::METODE[$code].($date !== '' ? ' · dipilih '.$date : ''), 'reason' => null, 'stages' => $stages];
    }

    /**
     * Progress PR bermetode PO sesudah PO dibuat: tahap PO mengikuti status PO terbaru PR itu.
     *
     * @param  array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}  $p
     * @param  array{no:string,state:string,text:string,alasan:?string}  $po
     * @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}
     */
    private static function poProgress(array $p, array $po): array
    {
        $stages = $p['stages'];
        $stages[count($stages) - 1]['state'] = 'done';
        $no = count($stages) + 1;
        $stages[] = ['no' => $no, 'name' => 'PO', 'state' => $po['state']];

        return ['stage' => $no, 'state' => $po['state'], 'text' => $po['text'], 'meta' => 'PO '.$po['no'], 'reason' => $po['alasan'], 'stages' => $stages];
    }

    /**
     * Progress PR bermetode Kasbon: tiga tahap tambahan (Kasbon — Finance, Kasbon — Management, Request Payment) mengikuti kasbon aktif PR (pr_progress_helper.php Sendigs).
     * Daftar PR membawa kolom kasbon_phase lewat KasbonPr::phaseSelect(); baris tanpa kolom itu (detail PR) mencarinya sendiri.
     *
     * @param  array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}  $p
     * @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}
     */
    private static function kasbonProgress(array $p, object $r, ?string $jenis, string $date): array
    {
        $k = property_exists($r, 'kasbon_phase') ? ['phase' => $r->kasbon_phase, 'no' => $r->kasbon_no ?? null, 'alasan' => $r->kasbon_alasan ?? null]
            : ($jenis !== null && isset($r->id) ? KasbonPr::phaseFor($jenis, (int) $r->id) : null);
        $base = count($p['stages']);
        $stages = $p['stages'];
        foreach (['Kasbon — Finance', 'Kasbon — Management', 'Request Payment'] as $i => $name) {
            $stages[] = ['no' => $base + $i + 1, 'name' => $name, 'state' => 'pending'];
        }
        $no = (string) ($k['no'] ?? '');
        $alasan = trim((string) ($k['alasan'] ?? '')) ?: 'Kasbon ditolak';
        [$stage, $state, $text, $meta, $reason] = match ($k['phase'] ?? null) {
            'menunggu_finance' => [$base + 1, 'active', 'Menunggu Approval Kasbon — Finance', $no, null],
            'menunggu_management' => [$base + 2, 'active', 'Menunggu Approval Kasbon — Management', $no, null],
            'disetujui' => [$base + 3, 'active', 'Menunggu Request Payment', trim($no.' · kasbon disetujui', ' ·'), null],
            'ditolak_finance' => [$base + 1, 'reject', 'Kasbon Ditolak — Finance', $no, $alasan],
            'ditolak_management' => [$base + 2, 'reject', 'Kasbon Ditolak — Management', $no, $alasan],
            default => [$base, 'active', 'Menunggu Pembuatan Kasbon', 'Metode: Kasbon'.($date !== '' ? ' · dipilih '.$date : ''), null],
        };
        foreach ($stages as $i => $s) {
            $stages[$i]['state'] = $s['no'] < $stage ? 'done' : ($s['no'] === $stage ? $state : 'pending');
        }

        return ['stage' => $stage, 'state' => $state, 'text' => $text, 'meta' => $meta, 'reason' => $reason, 'stages' => $stages];
    }

    // ---- query ------------------------------------------------------------------------------------------------------------------

    /** Kolom seragam untuk ketiga jenis (urutan sama supaya dapat di-UNION). */
    public static function base(string $jenis): Builder
    {
        $oleh = 'm.nm_lengkap as metode_oleh';

        return match ($jenis) {
            'departemen' => DB::table('pr_departemen as h')->join('ms_departemen as d', 'd.id', '=', 'h.id_departemen')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
                ->leftJoin('users as m', 'm.id_user', '=', 'h.metode_by')
                ->select([DB::raw("'departemen' as jenis"), 'h.id', DB::raw('COALESCE(h.no_pr, h.no_pengajuan) as no_pr'), 'h.created_date as tgl_pr', 'd.nama as departemen', 'u.nm_lengkap as pembuat',
                    'h.created_date', DB::raw('(SELECT MIN(x.tanggal) FROM pr_departemen_detail x WHERE x.id_pr_departemen = h.id) as tgl_dibutuhkan'), 'h.metode_pembelian', 'h.metode_date', $oleh]),
            'stok' => DB::table('pr_stok_header as h')->join('accessories_category as c', 'c.id', '=', 'h.id_category')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
                ->leftJoin('users as m', 'm.id_user', '=', 'h.metode_by')
                ->select([DB::raw("'stok' as jenis"), 'h.id', 'h.no_pr', 'h.tgl_pr', 'c.nm_category as departemen', 'u.nm_lengkap as pembuat', 'h.created_date',
                    'h.tgl_dibutuhkan', 'h.metode_pembelian', 'h.metode_date', $oleh]),
            'asset' => DB::table('pr_asset_header as h')->join('pr_asset_detail as pd', 'pd.id_pr_asset', '=', 'h.id')->join('ms_departemen as d', 'd.id', '=', 'h.id_dept')
                ->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')->leftJoin('users as m', 'm.id_user', '=', 'h.metode_by')
                ->select([DB::raw("'asset' as jenis"), 'h.id', 'h.no_pr', 'h.tgl_pr', 'd.nama as departemen', 'u.nm_lengkap as pembuat', 'h.created_date',
                    'pd.tgl_dibutuhkan', 'h.metode_pembelian', 'h.metode_date', $oleh]),
            default => self::fail('kategori', 'Kategori PR tidak dikenal.'),
        };
    }

    /** PR berstatus Disetujui dan belum ditutup (dasar untuk modul hilir seperti Metode Pembelian dan Kasbon PR). */
    public static function eligible(string $jenis): Builder
    {
        $q = self::base($jenis)->whereNull('h.closed_date');

        return $jenis === 'departemen'
            ? $q->whereNotNull('h.app_management_by')->whereNull('h.tolak_management_by')->whereNull('h.tolak_finance_by')
            : $q->whereNotNull('h.app_by')->whereNull('h.tolak_by');
    }

    /** PR yang menunggu pemilihan metode: Disetujui, belum ditutup, belum bermetode. */
    public static function queue(string $jenis): Builder
    {
        return self::eligible($jenis)->whereNull('h.metode_pembelian');
    }

    /** Riwayat: PR yang sudah bermetode (semua jenis atau satu jenis), terbaru dulu. Dibungkus sub-query supaya dapat dicari dan diurut lewat nama kolom. */
    public static function history(?string $jenis = null): Builder
    {
        $parts = array_map(fn ($j) => self::base($j)->whereNotNull('h.metode_pembelian'), $jenis ? [$jenis] : array_keys(self::JENIS));
        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return DB::query()->fromSub($union, 'u')->orderByDesc('metode_date')->orderBy('jenis')->orderByDesc('id');
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('no_pr', 'like', '%'.$v.'%')->orWhere('departemen', 'like', '%'.$v.'%')->orWhere('pembuat', 'like', '%'.$v.'%')));
    }

    private static function qty(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /**
     * Daftar barang per PR (nama dan qty), satu query per jenis.
     *
     * @param  list<int>  $ids
     * @return array<int,list<array{nama:string,qty:string}>>
     */
    public static function names(string $jenis, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = match ($jenis) {
            'departemen' => DB::table('pr_departemen_detail')->whereIn('id_pr_departemen', $ids)->orderBy('id')->get(['id_pr_departemen as pid', 'nm_barang as nama', 'qty']),
            'stok' => DB::table('pr_stok_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->whereIn('d.id_pr_stok', $ids)->where('d.status_app', 'Y')->orderBy('d.id')
                ->get(['d.id_pr_stok as pid', 'a.stock_name as nama', 'd.qty']),
            'asset' => DB::table('pr_asset_detail')->whereIn('id_pr_asset', $ids)->orderBy('id')->get(['id_pr_asset as pid', 'nm_barang as nama', 'qty']),
            default => self::fail('kategori', 'Kategori PR tidak dikenal.'),
        };
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->pid][] = ['nama' => mb_strtoupper((string) $r->nama), 'qty' => self::qty($r->qty)];
        }

        return $out;
    }

    /**
     * Dokumen pendukung per PR (PR Stok tidak punya): nama dan tautan unduh privat.
     *
     * @param  list<int>  $ids
     * @return array<int,list<array{name:string,href:string}>>
     */
    public static function documents(string $jenis, array $ids): array
    {
        if ($ids === [] || $jenis === 'stok') {
            return [];
        }
        $out = [];
        if ($jenis === 'departemen') {
            foreach (DB::table('pr_departemen_lampiran')->whereIn('id_pr_departemen', $ids)->orderBy('id')->get(['id', 'id_pr_departemen', 'nama_file']) as $d) {
                $out[(int) $d->id_pr_departemen][] = ['name' => (string) $d->nama_file, 'href' => '/documents/pr_departemen/'.$d->id];
            }
        } else {
            foreach (DB::table('pr_asset_header')->whereIn('id', $ids)->get(['id', 'dokumen_nama']) as $d) {
                $out[(int) $d->id][] = ['name' => (string) $d->dokumen_nama, 'href' => '/documents/pr_asset/'.$d->id];
            }
        }

        return $out;
    }

    private static function rowView(string $jenis, object $r, array $names, array $docs): array
    {
        $id = (int) $r->id;

        return ['jenis' => $jenis, 'id' => $id, 'key' => $jenis.':'.$id, 'no_pr' => $r->no_pr, 'tgl_pr' => $r->tgl_pr, 'departemen' => $r->departemen, 'pembuat' => $r->pembuat,
            'created_date' => $r->created_date, 'tgl_dibutuhkan' => $r->tgl_dibutuhkan, 'metode' => self::code($r->metode_pembelian), 'metode_label' => self::label($r->metode_pembelian),
            'metode_date' => $r->metode_date, 'metode_oleh' => $r->metode_oleh, 'items' => $names[$id] ?? [], 'documents' => $docs[$id] ?? []];
    }

    /** PR yang menunggu pemilihan satu jenis, untuk halaman Add. @return list<array<string,mixed>> */
    public static function candidates(string $jenis): array
    {
        $rows = self::queue($jenis)->orderByDesc('h.id')->limit(self::LIST_LIMIT)->get();
        $ids = $rows->pluck('id')->map(fn ($i) => (int) $i)->all();
        $names = self::names($jenis, $ids);
        $docs = self::documents($jenis, $ids);

        return $rows->map(fn ($r) => self::rowView($jenis, $r, $names, $docs))->all();
    }

    /**
     * Baris riwayat dari halaman hasil query history(), dengan daftar barang.
     *
     * @param  list<object>  $rows
     * @return list<array<string,mixed>>
     */
    public static function decorate(array $rows): array
    {
        $names = [];
        foreach (array_keys(self::JENIS) as $j) {
            $ids = array_values(array_map(fn ($r) => (int) $r->id, array_filter($rows, fn ($r) => $r->jenis === $j)));
            $names[$j] = self::names($j, $ids);
        }

        return array_map(fn ($r) => self::rowView($r->jenis, $r, $names[$r->jenis], []), $rows);
    }

    /** Detail satu PR untuk modal: hanya PR yang tampil di antrean atau riwayat (selain itu 404). @return array<string,mixed> */
    public static function detail(string $jenis, int $id): array
    {
        $row = self::base($jenis)->where('h.id', $id)->first() ?? abort(404);
        abort_unless(self::code($row->metode_pembelian) !== null || self::queue($jenis)->where('h.id', $id)->exists(), 404);
        $view = self::rowView($jenis, $row, self::names($jenis, [$id]), self::documents($jenis, [$id]));

        return $view + ['jenis_label' => self::JENIS[$jenis]['label']];
    }

    // ---- pilih metode -----------------------------------------------------------------------------------------------------------

    private static function status(string $jenis, object $row): string
    {
        return match ($jenis) {
            'departemen' => PrDepartemen::status($row),
            'stok' => PrStok::status($row),
            default => PrAsset::status($row),
        };
    }

    /**
     * Tetapkan satu metode untuk beberapa PR sekaligus. $picks = daftar "jenis:id" (mis. "stok:12"). Atomik: bila ada PR yang tidak memenuhi syarat
     * (belum Disetujui, ditutup, atau sudah bermetode) tidak ada yang berubah. Pilihan final.
     *
     * @return object{count:int,metode:string}
     */
    public static function assign(mixed $metode, mixed $picks): object
    {
        $code = is_string($metode) ? (self::INPUT[$metode] ?? null) : null;
        if ($code === null) {
            self::fail('metode', 'Metode Pembelian harus dipilih: PO, Kasbon, atau Direct Payment.');
        }
        if (! is_array($picks) || $picks === []) {
            self::fail('picks', 'Pilih minimal satu PR.');
        }
        if (count($picks) > self::MAX_PICKS) {
            self::fail('picks', 'Maksimal '.self::MAX_PICKS.' PR dalam satu kali proses.');
        }
        $targets = [];
        foreach ($picks as $pick) {
            if (! is_string($pick) || preg_match('/^(departemen|stok|asset):([1-9]\d{0,9})$/', $pick, $m) !== 1) {
                self::fail('picks', 'Data PR tidak valid. Muat ulang halaman lalu coba lagi.');
            }
            $targets[$m[1].':'.$m[2]] = [$m[1], (int) $m[2]];
        }
        ksort($targets); // urutan kunci tetap supaya dua proses bersamaan tidak saling menunggu (deadlock)

        return DB::transaction(function () use ($targets, $code) {
            $errors = [];
            $locked = [];
            foreach ($targets as $key => [$jenis, $id]) {
                $row = DB::table(self::JENIS[$jenis]['table'])->where('id', $id)->lockForUpdate()->first();
                if (! $row) {
                    $errors[] = 'PR '.self::JENIS[$jenis]['label'].' #'.$id.' tidak ditemukan.';

                    continue;
                }
                $no = $row->no_pr ?? $row->no_pengajuan ?? '#'.$id;
                if (self::code($row->metode_pembelian ?? null) !== null) {
                    $errors[] = 'PR '.$no.' sudah memiliki metode pembelian ('.self::label($row->metode_pembelian).') dan tidak dapat diubah.';
                } elseif (self::status($jenis, $row) !== 'disetujui') {
                    $errors[] = 'PR '.$no.' belum berstatus Disetujui atau sudah ditutup.';
                } else {
                    $locked[$key] = [$jenis, $id, $row, $no];
                }
            }
            if ($errors) {
                self::fail('picks', $errors[0].(count($errors) > 1 ? ' (+'.(count($errors) - 1).' PR lain tidak memenuhi syarat)' : '').' Tidak ada PR yang diproses.');
            }
            $now = now();
            foreach ($locked as [$jenis, $id, $row, $no]) {
                $table = self::JENIS[$jenis]['table'];
                // pr_departemen menyimpan metode sebagai tinyint, tabel lain sebagai teks; nilai tetap kode yang sama.
                DB::table($table)->where('id', $id)->update(['metode_pembelian' => $jenis === 'departemen' ? (int) $code : $code, 'metode_by' => Auth::id(), 'metode_date' => $now,
                    'updated_by' => Auth::id(), 'updated_date' => $now]);
                write_log('Metode Pembelian', 'Pilih', 'Pilih metode pembelian '.self::METODE[$code].' untuk PR '.self::JENIS[$jenis]['label'].' '.$no,
                    ['old' => ['metode_pembelian' => null], 'new' => ['metode_pembelian' => self::METODE[$code]]], $table, $id, $no);
            }

            return (object) ['count' => count($locked), 'metode' => self::METODE[$code]];
        }, self::ATTEMPTS);
    }
}
