<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal All dan Report Jurnal All (specs/docs-to-be/fr-nfr-jurnal-all.md, USULAN menunggu BA; asal perilaku: RE modul jurnal_all dan report_jurnal_all Sendigs).
 * Antrean posting jurnal staging (tr_jurnal sts 0) ke DB GL (javh/jarh/japh + jurnal) dan laporan jurnal yang sudah diposting (sts 1). Tanpa revisi dan tanpa jurnal manual.
 * Beda dari Sendigs: izin per aksi; posting dikunci (baris tr_jurnal, counter GL) dan dijaga UNIQUE agar tidak ganda; validasi balance, COA, dan periode terkunci;
 * dua koneksi tidak bisa satu transaksi, jadi kegagalan sesudah GL tertulis dikompensasi (hapus nomor GL, kembalikan counter); paginasi di SQL.
 */
class JurnalAll
{
    public const MENU_POSTING = 'jurnal_all';

    public const MENU_REPORT = 'report_jurnal_all';

    public const NOCAB = '101';

    public const SUBCAB = 'A';

    public const MAX_EXPORT = 50000;

    /** Kode tab => [jenis_transaksi di tr_jurnal, label, tipe posting]. */
    public const TABS = [
        'PAY' => ['payment', 'Pembayaran', 'BUK'],
        'RCV' => ['Penerimaan Piutang', 'Penerimaan', 'BUM'],
        'EXP' => ['Expense Report', 'Expense Report', 'JV'],
        'PGB' => ['Pengembalian Kasbon', 'Pengembalian Kasbon', 'BUM'],
        'PCS' => ['Petty Cash', 'Petty Cash', 'JV'],
        'INV' => ['Invoice', 'Invoicing', 'JV'],
        'RIV' => ['Receive Invoice', 'Receive Invoice', 'JV'],
        'INC' => ['Incoming PO', 'Incoming PO', 'JV'],
    ];

    /** Sumber di luar tr_jurnal: jenis_transaksi => jenis di invoice_jurnal. Status posting dibaca dari tr_jurnal_postings (invoice_jurnal tidak diubah). Bukti Setor WAPU belum dibawa (menunggu BA, Q-JAL-06). */
    public const EXTERNAL = ['Invoice' => 'invoice'];

    /** Tipe => [tabel header GL, kolom counter, format nomor]. */
    private const TIPE = [
        'JV' => ['javh', 'nomorJC'],
        'BUM' => ['jarh', 'nobum'],
        'BUK' => ['japh', 'nobuk'],
    ];

    private static function fail(string $message, string $field = 'jurnal'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) ($v ?? 0));
    }

    public static function money(mixed $v): string
    {
        return (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);
    }

    public static function tabOf(string $jenis): string
    {
        foreach (self::TABS as $code => [$j]) {
            if ($j === $jenis) {
                return $code;
            }
        }

        return 'LAIN';
    }

    /** @return list<array{code:string,label:string}> */
    public static function tabList(): array
    {
        $out = [['code' => 'ALL', 'label' => 'Semua']];
        foreach (self::TABS as $code => [, $label]) {
            $out[] = ['code' => $code, 'label' => $label];
        }
        $out[] = ['code' => 'LAIN', 'label' => 'Lainnya'];

        return $out;
    }

    // ---- daftar ------------------------------------------------------------------------------------------------------------------

    /** Baris jurnal semua sumber berbentuk tr_jurnal: tr_jurnal + invoice_jurnal (hanya jenis Invoice; sts dari tr_jurnal_postings). */
    public static function source(): Builder
    {
        $cols = ['id', 'no_transaksi', 'jenis_transaksi', 'tgl_jurnal', 'coa', 'nm_coa', 'keterangan', 'debit', 'kredit', 'sts', 'no_jurnal', 'tgl_posting', 'posted_by'];
        $q = DB::table('tr_jurnal')->select($cols);
        foreach (self::EXTERNAL as $jenis => $kind) {
            $q->unionAll(DB::table('invoice_jurnal as ij')->join('invoice as i', 'i.id', '=', 'ij.id_invoice')
                ->leftJoin('tr_jurnal_postings as p', fn ($j) => $j->on('p.no_transaksi', '=', 'i.nomor')->where('p.jenis_transaksi', '=', $jenis))
                ->where('ij.jenis', $kind)->where(fn ($w) => $w->where('i.status', 'invoiced')->orWhereNotNull('p.id'))
                ->select([DB::raw('ij.id as id'), 'i.nomor as no_transaksi', DB::raw("'".$jenis."' as jenis_transaksi"), 'ij.tanggal as tgl_jurnal', 'ij.no_coa as coa', 'ij.nama_coa as nm_coa', 'ij.deskripsi as keterangan',
                    'ij.debit as debit', 'ij.credit as kredit', DB::raw("case when p.id is null then '0' else '1' end as sts"), 'p.no_accounting as no_jurnal', 'p.posted_at as tgl_posting', 'p.posted_by as posted_by']));
        }

        return $q;
    }

    public static function from(string $alias = 'j'): Builder
    {
        return DB::query()->fromSub(self::source(), $alias);
    }

    /** Tahun yang punya jurnal antrean ($posted false) atau terposting. @return list<int> */
    public static function years(bool $posted): array
    {
        return self::from()->where('sts', $posted ? '1' : '0')->whereNotNull('tgl_jurnal')->pluck('tgl_jurnal')->map(fn ($d) => (int) substr((string) $d, 0, 4))->unique()->sortDesc()->values()->all();
    }

    /** Satu baris per transaksi (no_transaksi + jenis_transaksi). $posted: sts 1 (report) atau sts 0 (antrean). */
    public static function groupQuery(bool $posted): Builder
    {
        return self::from()->where('j.sts', $posted ? '1' : '0')->groupBy('j.no_transaksi', 'j.jenis_transaksi')
            ->select(['j.no_transaksi', 'j.jenis_transaksi', DB::raw('min(j.tgl_jurnal) as tgl'), DB::raw('sum(j.debit) as debit_total'), DB::raw('sum(j.kredit) as kredit_total'), DB::raw('count(*) as baris'),
                DB::raw('max(j.keterangan) as ket'), DB::raw('max(j.no_jurnal) as no_accounting'), DB::raw('max(j.tgl_posting) as tgl_posting'), DB::raw('max(j.posted_by) as posted_by')]);
    }

    public static function filter(Builder $q, ?string $tab, ?int $year, ?int $month, ?string $term): void
    {
        $known = array_column(self::TABS, 0);
        if ($tab && isset(self::TABS[$tab])) {
            $q->where('j.jenis_transaksi', self::TABS[$tab][0]);
        } elseif ($tab === 'LAIN') {
            $q->whereNotIn('j.jenis_transaksi', $known);
        }
        $q->when($year, fn ($w, $v) => $w->whereYear('j.tgl_jurnal', $v))->when($month, fn ($w, $v) => $w->whereMonth('j.tgl_jurnal', $v));
        $q->when($term, function ($w, $v) {
            $p = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("j.no_transaksi like ? escape '!'", [$p])->orWhereRaw("j.keterangan like ? escape '!'", [$p])->orWhereRaw("j.no_jurnal like ? escape '!'", [$p]));
        });
    }

    /** Kolom urut DataTables: antrean (7 kolom) dan report (9 kolom). */
    public static function sortQueue(): array
    {
        return [null, 'tgl', 'j.no_transaksi', null, 'debit_total', 'kredit_total', null];
    }

    public static function sortReport(): array
    {
        return [null, 'no_accounting', 'tgl_posting', 'tgl', 'j.no_transaksi', null, 'debit_total', 'kredit_total', null];
    }

    /** @return array<string,mixed> */
    public static function row(object $r, array $names = []): array
    {
        $tab = self::tabOf((string) $r->jenis_transaksi);
        $block = ! isset(self::TABS[$tab]) ? 'Jenis ini belum dapat diposting.' : (! self::dec($r->debit_total)->isEqualTo(self::dec($r->kredit_total)) ? 'Jurnal tidak balance.' : (! self::dec($r->debit_total)->isPositive() ? 'Total debit harus lebih besar dari 0.' : null));

        return ['no_transaksi' => $r->no_transaksi, 'jenis_transaksi' => $r->jenis_transaksi, 'tab' => $tab, 'jenis_label' => self::TABS[$tab][1] ?? 'Lainnya', 'tanggal' => substr((string) $r->tgl, 0, 10), 'keterangan' => (string) $r->ket,
            'debit' => self::money($r->debit_total), 'kredit' => self::money($r->kredit_total), 'baris' => (int) $r->baris, 'no_accounting' => $r->no_accounting, 'tgl_posting' => $r->tgl_posting ? substr((string) $r->tgl_posting, 0, 10) : null,
            'posted_by' => $r->posted_by ? ($names[$r->posted_by] ?? null) : null, 'dapat_diposting' => $block === null && ! $r->no_accounting, 'alasan' => $r->no_accounting ? null : $block];
    }

    /** @param  iterable<object>  $rows  @return array<int|string,string> */
    public static function userNames(iterable $rows): array
    {
        $ids = collect($rows)->pluck('posted_by')->filter()->unique()->values();

        return $ids->isEmpty() ? [] : DB::table('users')->whereIn('id_user', $ids)->pluck('nm_lengkap', 'id_user')->all();
    }

    /** Kartu antrean per tab: jumlah transaksi, total debit, tanggal tertua dan umurnya. @return list<array<string,mixed>> */
    public static function summary(): array
    {
        $rows = self::from()->where('sts', '0')->groupBy('jenis_transaksi', 'no_transaksi')
            ->get(['jenis_transaksi', 'no_transaksi', DB::raw('min(tgl_jurnal) as tgl'), DB::raw('sum(debit) as debit')]);
        $acc = [];
        foreach ([...array_keys(self::TABS), 'LAIN'] as $code) {
            $acc[$code] = ['jumlah' => 0, 'debit' => BigDecimal::zero(), 'tertua' => null];
        }
        foreach ($rows as $r) {
            $c = self::tabOf((string) $r->jenis_transaksi);
            $acc[$c]['jumlah']++;
            $acc[$c]['debit'] = $acc[$c]['debit']->plus((string) $r->debit);
            $d = substr((string) $r->tgl, 0, 10);
            $acc[$c]['tertua'] = $acc[$c]['tertua'] === null || $d < $acc[$c]['tertua'] ? $d : $acc[$c]['tertua'];
        }
        $out = [];
        foreach ($acc as $code => $a) {
            $out[] = ['code' => $code, 'label' => self::TABS[$code][1] ?? 'Lainnya', 'jumlah' => $a['jumlah'], 'debit' => self::money($a['debit']), 'tertua' => $a['tertua'],
                'umur_hari' => $a['tertua'] ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($a['tertua'])->startOfDay(), true) : null];
        }

        return $out;
    }

    /** Total debit/kredit seluruh baris jurnal yang cocok dengan filter report. @return array{transaksi:int,debit:string,kredit:string} */
    public static function reportSummary(Builder $filtered): array
    {
        $base = (clone $filtered)->reorder();
        $sum = DB::query()->fromSub($base, 'g')->selectRaw('count(*) as n, coalesce(sum(debit_total), 0) as d, coalesce(sum(kredit_total), 0) as k')->first();

        return ['transaksi' => (int) $sum->n, 'debit' => self::money($sum->d), 'kredit' => self::money($sum->k)];
    }

    // ---- detail ------------------------------------------------------------------------------------------------------------------

    /** Baris jurnal satu transaksi, saldo, dan status posting; 404 bila tidak ada. @return array<string,mixed> */
    public static function detail(string $no, string $jenis): array
    {
        $rows = self::from()->where('no_transaksi', $no)->where('jenis_transaksi', $jenis)->orderBy('id')->get(['id', 'tgl_jurnal', 'coa', 'nm_coa', 'keterangan', 'debit', 'kredit', 'sts', 'no_jurnal', 'tgl_posting', 'posted_by']);
        abort_if($rows->isEmpty(), 404);
        $tab = self::tabOf($jenis);
        $posted = $rows->every(fn ($r) => $r->sts === '1');
        $errors = $posted ? [] : self::check($rows, $tab);
        $first = $rows->first();
        $names = self::userNames($rows);

        return ['no_transaksi' => $no, 'jenis_transaksi' => $jenis, 'jenis_label' => self::TABS[$tab][1] ?? 'Lainnya', 'tipe' => self::TABS[$tab][2] ?? null, 'tanggal' => substr((string) $rows->min('tgl_jurnal'), 0, 10),
            'status' => $posted ? 'Sudah diposting' : 'Belum diposting', 'posted' => $posted, 'no_accounting' => $first->no_jurnal, 'tgl_posting' => $first->tgl_posting ? substr((string) $first->tgl_posting, 0, 10) : null,
            'posted_by' => $first->posted_by ? ($names[$first->posted_by] ?? null) : null,
            'baris' => $rows->map(fn ($r) => ['tanggal' => substr((string) $r->tgl_jurnal, 0, 10), 'coa' => $r->coa, 'nama' => $r->nm_coa, 'keterangan' => $r->keterangan, 'debit' => self::money($r->debit), 'kredit' => self::money($r->kredit)])->all(),
            'total_debit' => self::money(self::sum($rows, 'debit')), 'total_kredit' => self::money(self::sum($rows, 'kredit')),
            'balance' => self::sum($rows, 'debit')->isEqualTo(self::sum($rows, 'kredit')), 'dapat_diposting' => ! $posted && $errors === [], 'alasan' => $errors];
    }

    private static function sum(iterable $rows, string $col): BigDecimal
    {
        $t = BigDecimal::zero();
        foreach ($rows as $r) {
            $t = $t->plus((string) $r->{$col});
        }

        return $t;
    }

    /** Alasan transaksi belum dapat diposting (kosong = boleh). @param  iterable<object>  $rows  @return list<string> */
    private static function check(iterable $rows, string $tab): array
    {
        $err = [];
        if (! isset(self::TABS[$tab])) {
            return ['Jenis transaksi ini belum dipetakan ke jurnal accounting.'];
        }
        $debit = BigDecimal::zero();
        $kredit = BigDecimal::zero();
        $coas = [];
        foreach ($rows as $r) {
            $d = self::dec($r->debit);
            $k = self::dec($r->kredit);
            if ($d->isNegative() || $k->isNegative()) {
                $err[] = 'Ada nilai debit/kredit negatif.';
            }
            if ($d->isZero() && $k->isZero()) {
                continue;
            }
            $debit = $debit->plus($d);
            $kredit = $kredit->plus($k);
            if (mb_strlen((string) $r->coa) > 10 || trim((string) $r->coa) === '') {
                $err[] = 'No. COA "'.$r->coa.'" tidak valid (maksimal 10 karakter).';
            }
            $coas[(string) $r->coa] = true;
        }
        if (! $debit->isPositive()) {
            $err[] = 'Total debit harus lebih besar dari 0.';
        }
        if (! $debit->isEqualTo($kredit)) {
            $err[] = 'Jurnal tidak balance (debit '.self::money($debit).' ≠ kredit '.self::money($kredit).').';
        }
        if ($coas !== []) {
            $found = Coa::query()->whereIn('no_perkiraan', array_keys($coas))->pluck('no_perkiraan')->all();
            $missing = array_diff(array_keys($coas), $found);
            if ($missing !== []) {
                $err[] = 'COA tidak ditemukan di master COA: '.implode(', ', array_slice($missing, 0, 5)).'.';
            }
        }

        return array_values(array_unique($err));
    }

    // ---- posting -----------------------------------------------------------------------------------------------------------------

    private static function gl(): \Illuminate\Database\Connection
    {
        return DB::connection(config('labmania.coa_connection'));
    }

    /** Periode terkunci: baris periode (MM-YYYY) bertanda stslock 1 atau stsaktif C. */
    private static function periodLocked(string $tgl): bool
    {
        $gl = self::gl();
        if (! $gl->getSchemaBuilder()->hasTable('periode')) {
            return false;
        }

        return $gl->table('periode')->where('periode', substr($tgl, 5, 2).'-'.substr($tgl, 0, 4))->where(fn ($q) => $q->where('stslock', '1')->orWhere('stsaktif', 'C'))->exists();
    }

    /**
     * Posting satu transaksi ke DB GL. Mengembalikan nomor accounting. Kegagalan sesudah GL tertulis dikompensasi.
     *
     * @return object{nomor:string,tipe:string}
     */
    public static function post(string $no, string $jenis): object
    {
        $tab = self::tabOf($jenis);
        [, , $tipe] = self::TABS[$tab] ?? self::fail('Jenis transaksi ini belum dipetakan ke jurnal accounting.');
        $written = null;
        try {
            return DB::transaction(function () use ($no, $jenis, $tab, $tipe, &$written) {
                if ($external = isset(self::EXTERNAL[$jenis])) {
                    // Kunci baris invoice agar dua pengguna tidak memposting bersamaan; UNIQUE tr_jurnal_postings menjadi pengaman terakhir.
                    $inv = DB::table('invoice')->where('nomor', $no)->lockForUpdate()->first();
                    abort_if(! $inv, 404);
                    if ($inv->status !== 'invoiced') {
                        self::fail('Invoice '.$no.' sudah dibatalkan dan tidak dapat diposting.');
                    }
                    $rows = self::from()->where('no_transaksi', $no)->where('jenis_transaksi', $jenis)->orderBy('id')->get();
                } else {
                    $rows = DB::table('tr_jurnal')->where('no_transaksi', $no)->where('jenis_transaksi', $jenis)->orderBy('id')->lockForUpdate()->get();
                }
                if ($rows->isEmpty()) {
                    abort(404);
                }
                if (DB::table('tr_jurnal_postings')->where('jenis_transaksi', $jenis)->where('no_transaksi', $no)->exists() || $rows->contains(fn ($r) => $r->sts !== '0')) {
                    self::fail('Transaksi '.$no.' sudah diposting atau berstatus bukan antrean.');
                }
                if ($e = self::check($rows, $tab)) {
                    self::fail(implode(' ', $e));
                }
                if (mb_strlen($no) > 25) {
                    self::fail('No. transaksi melebihi 25 karakter dan tidak dapat dikirim ke jurnal accounting.');
                }
                $lines = $rows->filter(fn ($r) => ! (self::dec($r->debit)->isZero() && self::dec($r->kredit)->isZero()))->values();
                $tgl = substr((string) $rows->min('tgl_jurnal'), 0, 10);
                foreach ($lines->pluck('tgl_jurnal')->map(fn ($d) => substr((string) $d, 0, 10))->unique() as $d) {
                    if (self::periodLocked($d)) {
                        self::fail('Periode '.substr($d, 5, 2).'-'.substr($d, 0, 4).' sudah dikunci di accounting.');
                    }
                }
                $written = self::writeGl($tipe, $no, $tgl, $lines);
                if (! $external) {
                    DB::table('tr_jurnal')->whereIn('id', $rows->pluck('id'))->where('sts', '0')->update(['sts' => '1', 'no_jurnal' => $written['nomor'], 'tgl_posting' => now(), 'posted_by' => Auth::id()]);
                }
                DB::table('tr_jurnal_postings')->insert(['jenis_transaksi' => $jenis, 'no_transaksi' => $no, 'tipe' => $tipe, 'no_accounting' => $written['nomor'], 'jumlah_baris' => $lines->count(),
                    'total_debit' => self::money(self::sum($lines, 'debit')), 'posted_at' => now(), 'posted_by' => Auth::id(), 'posted_by_name' => Auth::user()->nm_lengkap ?? null]);
                write_log('Jurnal All', 'Posting', 'Posting jurnal '.$jenis.' '.$no.' ke accounting '.$written['nomor'], ['tipe' => $tipe, 'baris' => $lines->count()], $external ? 'invoice' : 'tr_jurnal', null, $no);

                return (object) ['nomor' => $written['nomor'], 'tipe' => $tipe];
            }, 1);
        } catch (\Throwable $e) {
            if ($written !== null) {
                self::compensate($written);
            }
            throw $e;
        }
    }

    /**
     * Tulis header + baris ke GL dalam satu transaksi koneksi GL dan kunci counter. Mengembalikan nomor dan counter untuk kompensasi.
     *
     * @param  \Illuminate\Support\Collection<int,object>  $lines
     * @return array{nomor:string,tipe:string,counter:int,col:string}
     */
    private static function writeGl(string $tipe, string $no, string $tgl, $lines): array
    {
        [$header, $col] = self::TIPE[$tipe];
        $gl = self::gl();
        $nomor = null;
        try {
            return $gl->transaction(function () use ($gl, $tipe, $header, $col, $no, $tgl, $lines, &$nomor) {
                $cab = $gl->table('pastibisa_tb_cabang')->where('nocab', self::NOCAB)->lockForUpdate()->first() ?? self::fail('Counter nomor jurnal GL belum disiapkan. Jalankan "php artisan gl:setup-jurnal --terapkan".');
                $counter = (int) ($cab->{$col} ?? 0);
                $yy = substr($tgl, 2, 2);
                $nomor = match ($tipe) {
                    'JV' => self::NOCAB.'-'.self::SUBCAB.'JV'.$yy.str_pad((string) ($counter + 1), 5, '0', STR_PAD_LEFT),
                    'BUM' => self::NOCAB.'BM'.$yy.str_pad((string) ($counter + 1), 5, '0', STR_PAD_LEFT),
                    default => self::NOCAB.'BK'.$yy.str_pad((string) ($counter + 1), 5, '0', STR_PAD_LEFT),
                };
                if ($gl->table($header)->where('nomor', $nomor)->exists() || $gl->table('jurnal')->where('nomor', $nomor)->exists()) {
                    self::fail('Nomor jurnal tujuan '.$nomor.' sudah terpakai di accounting. Hubungi administrator.');
                }
                if ($gl->table('jurnal')->where('tipe', $tipe)->where('no_reff', $no)->exists()) {
                    self::fail('Transaksi '.$no.' sudah ada di jurnal accounting. Periksa dan rekonsiliasi sebelum memposting ulang.');
                }
                if ($gl->table('pastibisa_tb_cabang')->where('nocab', self::NOCAB)->where($col, $counter)->update([$col => $counter + 1]) !== 1) {
                    self::fail('Counter nomor jurnal berubah. Silakan coba lagi.');
                }
                $debit = self::money(self::sum($lines, 'debit'));
                $ket = mb_substr(trim((string) $lines->first()->keterangan), 0, 350);
                $user = mb_substr((string) Auth::id(), 0, 20);
                $base = ['nomor' => $nomor, 'tgl' => $tgl, 'jml' => (float) $debit, 'kdcab' => self::NOCAB];
                $gl->table($header)->insert($base + match ($tipe) {
                    'JV' => ['koreksi_no' => '-', 'jenis' => 'JV', 'keterangan' => $ket, 'bulan' => (int) substr($tgl, 5, 2), 'tahun' => (int) substr($tgl, 0, 4), 'user_id' => $user, 'memo' => '', 'tgl_jvkoreksi' => $tgl, 'ho_valid' => ''],
                    'BUM' => ['jenis_reff' => 'BUM', 'no_reff' => $no, 'customer' => '', 'terima_dari' => null, 'jenis_ar' => 'BUM', 'note' => $ket, 'valid' => '', 'user_id' => $user, 'ho_valid' => '', 'batal' => '0'],
                    default => ['jenis_reff' => 'BUK', 'no_reff' => $no, 'customer' => '', 'bayar_kepada' => null, 'jenis_ap' => 'V', 'note' => 'Payment '.$no, 'valid' => '', 'user_id' => $user, 'ho_valid' => '', 'batal' => '0', 'bon' => 0],
                });
                $now = now();
                $gl->table('jurnal')->insert($lines->map(fn ($r) => ['tipe' => $tipe, 'nomor' => $nomor, 'tanggal' => substr((string) $r->tgl_jurnal, 0, 10), 'no_perkiraan' => $r->coa,
                    'keterangan' => mb_substr(trim((string) $r->keterangan), 0, 350), 'jenis_trans' => '', 'no_reff' => $no, 'debet' => self::money($r->debit), 'kredit' => self::money($r->kredit), 'stspos' => '1',
                    'created_on' => $now, 'created_by' => $user])->all());

                return ['nomor' => $nomor, 'tipe' => $tipe, 'counter' => $counter + 1, 'col' => $col];
            });
        } catch (\Throwable $e) {
            if ($nomor !== null && $header === 'japh') {
                // japh MyISAM: transaksi tidak membatalkan insert; bersihkan manual.
                try {
                    $gl->table('japh')->where('nomor', $nomor)->delete();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }
    }

    /** Hapus nomor GL milik request ini dan kembalikan counter bila tidak ada yang menaikkannya lagi. @param array{nomor:string,tipe:string,counter:int,col:string} $w */
    private static function compensate(array $w): void
    {
        try {
            [$header] = self::TIPE[$w['tipe']];
            $gl = self::gl();
            $gl->transaction(function () use ($gl, $w, $header) {
                $gl->table('jurnal')->where('nomor', $w['nomor'])->delete();
                $gl->table($header)->where('nomor', $w['nomor'])->delete();
                $gl->table('pastibisa_tb_cabang')->where('nocab', self::NOCAB)->where($w['col'], $w['counter'])->update([$w['col'] => $w['counter'] - 1]);
            });
        } catch (\Throwable $e) {
            report($e);
            write_log('Jurnal All', 'Error', 'Kompensasi GL gagal; periksa nomor '.$w['nomor'].' di accounting', ['nomor' => $w['nomor']], null, null, $w['nomor']);
        }
    }

    // ---- export ------------------------------------------------------------------------------------------------------------------

    /** Baris sheet Excel: satu baris per baris jurnal; angka numerik. @return list<list<mixed>> */
    public static function exportRows(bool $posted, ?string $tab, ?int $year, ?int $month, ?string $term): array
    {
        $groups = self::groupQuery($posted);
        self::filter($groups, $tab, $year, $month, $term);
        $keys = (clone $groups)->reorder()->select('j.no_transaksi', 'j.jenis_transaksi')->get();
        $head = $posted ? ['Status', 'Jenis Jurnal', 'Tgl Jurnal', 'No. Jurnal Accounting', 'Tgl Posting', 'No. Transaksi', 'No. COA', 'Nama COA', 'Keterangan', 'Debit', 'Kredit']
            : ['Status', 'Jenis Jurnal', 'Tgl Jurnal', 'No. Transaksi', 'No. COA', 'Nama COA', 'Keterangan', 'Debit', 'Kredit'];
        $out = [$head];
        foreach ($keys->chunk(200) as $chunk) {
            $q = self::from()->where('j.sts', $posted ? '1' : '0')->where(function ($w) use ($chunk) {
                foreach ($chunk as $k) {
                    $w->orWhere(fn ($z) => $z->where('j.no_transaksi', $k->no_transaksi)->where('j.jenis_transaksi', $k->jenis_transaksi));
                }
            })->orderBy('j.tgl_jurnal')->orderBy('j.no_transaksi')->orderBy('j.id');
            foreach ($q->get() as $r) {
                if (count($out) > self::MAX_EXPORT) {
                    self::fail('Data melebihi '.self::MAX_EXPORT.' baris. Persempit filter lalu export ulang.', 'export');
                }
                $t = self::tabOf((string) $r->jenis_transaksi);
                $out[] = $posted ? ['Sudah posting', self::TABS[$t][1] ?? 'Lainnya', substr((string) $r->tgl_jurnal, 0, 10), (string) $r->no_jurnal, $r->tgl_posting ? substr((string) $r->tgl_posting, 0, 10) : '', (string) $r->no_transaksi,
                    (string) $r->coa, (string) $r->nm_coa, (string) $r->keterangan, (float) $r->debit, (float) $r->kredit]
                    : ['Belum posting', self::TABS[$t][1] ?? 'Lainnya', substr((string) $r->tgl_jurnal, 0, 10), (string) $r->no_transaksi, (string) $r->coa, (string) $r->nm_coa, (string) $r->keterangan, (float) $r->debit, (float) $r->kredit];
            }
        }

        return $out;
    }
}
