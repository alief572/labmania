<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penerimaan Piutang (specs/docs-to-be/fr-nfr-penerimaan-piutang.md, USULAN menunggu BA; asal perilaku: RE modul penerimaan_uang Sendigs, jalur invoice baru calculation_version 4).
 * Modul lanjutan Alokasi jenis 1: satu split (uang masuk) melunasi satu atau lebih Invoice satu customer dengan PPh 23, Biaya Admin, dan Sisa Piutang (cicilan); jurnal draf masuk tr_jurnal.
 * Saldo invoice = piutang - pelunasan penerimaan aktif (tanpa kolom baru); invoice lunas otomatis saat saldo 0 dan Rollback mengembalikannya.
 * Beda dari Sendigs: izin per aksi; semua nilai dihitung ulang server dalam satu transaksi dengan kunci split dan invoice; sidik jari saldo mencegah preview basi; nomor surat dikunci + UNIQUE;
 * tanpa jalur legacy, deposit, lebih bayar, dan tambalan data.
 */
class PenerimaanPiutang
{
    public const MENU = 'penerimaan_piutang';

    public const JENIS = 1;

    public const MAX_INVOICE = 100;

    public const MAX_ADMIN = '10000';

    public const PPH_RATE = '0.02';

    public const ATTEMPTS = 3;

    public const TRANSAKSI = 'Penerimaan Piutang';

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    /** Dua desimal tetap, mis. "1250000.00". */
    public static function fix(mixed $v): string
    {
        return (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);
    }

    private static function money(mixed $v, string $label): BigDecimal
    {
        $s = is_scalar($v) && ! is_bool($v) ? trim(str_replace(',', '', (string) $v)) : '';
        if ($s === '') {
            return BigDecimal::zero()->toScale(2);
        }
        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $s) !== 1) {
            self::fail('items', $label.': nominal harus angka tidak negatif (maksimal 2 desimal).');
        }

        return self::dec($s)->toScale(2);
    }

    // ---- sumber ------------------------------------------------------------------------------------------------------------------

    /** Rekening bank aktif untuk filter. @return list<array{id:int,label:string}> */
    public static function banks(): array
    {
        return array_map(fn ($b) => ['id' => (int) $b['id'], 'label' => trim(($b['nama_bank'] ?? '').' - '.($b['rekening'] ?? '').' - '.($b['nama'] ?? ''), ' -')], MasterBank::active());
    }

    private static function draftBase(): Builder
    {
        return DB::table('tr_alokasi_split as s')->join('tr_alokasi_detail as d', 'd.id', '=', 's.id_detail')->join('ms_bank as b', 'b.id', '=', 'd.id_bank')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')
            ->where('s.jenis', self::JENIS)->whereNotExists(fn ($e) => $e->selectRaw('1')->from('tr_penerimaan_piutang as p')->whereColumn('p.id_split', 's.id'));
    }

    /** Split jenis 1 yang belum diproses. */
    public static function draftQuery(): Builder
    {
        return self::draftBase()->select(['s.id', 's.nominal', 'd.tanggal_transaksi as tgl', 'd.keterangan as ket', 'b.rekening', 'b.nama as rek_nama', 'l.nama_bank']);
    }

    public static function draftFilter(Builder $q, ?int $bank, ?string $term): void
    {
        $q->when($bank, fn ($w, $v) => $w->where('d.id_bank', $v));
        $q->when($term, function ($w, $v) {
            $p = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("d.keterangan like ? escape '!'", [$p])->orWhereRaw("b.nama like ? escape '!'", [$p])->orWhereRaw("b.rekening like ? escape '!'", [$p])
                ->orWhereRaw("l.nama_bank like ? escape '!'", [$p])->orWhereRaw("cast(d.tanggal_transaksi as char) like ? escape '!'", [$p])->orWhereRaw("cast(s.nominal as char) like ? escape '!'", [$p]));
        });
    }

    public static function draftSort(): array
    {
        return [null, 'd.tanggal_transaksi', 'l.nama_bank', 'd.keterangan', 's.nominal', null, null];
    }

    private static function bankLabel(object $r): string
    {
        return trim(($r->nama_bank ?? '').' - '.($r->rekening ?? '').' - '.($r->rek_nama ?? ''), ' -');
    }

    public static function draftRow(object $r): array
    {
        return ['id' => (int) $r->id, 'tanggal' => $r->tgl, 'bank' => self::bankLabel($r), 'keterangan' => (string) $r->ket, 'nominal' => self::fix($r->nominal)];
    }

    /** Angka pada tab: draft dan penerimaan yang sudah diproses. @return array{draft:int,report:int} */
    public static function counts(): array
    {
        return ['draft' => self::draftBase()->count(), 'report' => DB::table('tr_penerimaan_piutang')->count()];
    }

    /** Split untuk form: harus jenis 1 dan belum diproses; 404 bila tidak ada, galat bila sudah dipakai. @return array<string,mixed> */
    public static function split(int $id, bool $lock = false): array
    {
        $s = DB::table('tr_alokasi_split')->where('id', $id)->where('jenis', self::JENIS)->when($lock, fn ($q) => $q->lockForUpdate())->first() ?? abort(404);
        if (DB::table('tr_penerimaan_piutang')->where('id_split', $id)->exists()) {
            self::fail('id_split', 'Alokasi ini sudah diproses menjadi penerimaan.');
        }
        $d = DB::table('tr_alokasi_detail as d')->join('ms_bank as b', 'b.id', '=', 'd.id_bank')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->where('d.id', $s->id_detail)
            ->first(['d.id', 'd.id_bank', 'd.tanggal_transaksi', 'd.keterangan', 'b.rekening', 'b.nama as rek_nama', 'b.coa_bank', 'l.nama_bank']) ?? abort(404);

        return ['id' => (int) $s->id, 'nominal' => self::fix($s->nominal), 'id_bank' => (int) $d->id_bank, 'tanggal' => (string) $d->tanggal_transaksi, 'keterangan' => (string) $d->keterangan, 'bank' => self::bankLabel($d), 'coa_bank' => (string) $d->coa_bank];
    }

    // ---- invoice -----------------------------------------------------------------------------------------------------------------

    private const SALDO = 'i.piutang - coalesce((select sum(x.saldo_awal - x.sisa_piutang) from tr_penerimaan_piutang_detail x where x.id_invoice = i.id), 0)';

    private const PPH_USED = 'coalesce((select sum(x.pph23) from tr_penerimaan_piutang_detail x where x.id_invoice = i.id), 0)';

    private static function invoiceBase(): Builder
    {
        return DB::table('invoice as i')->join('quotation as q', 'q.id', '=', 'i.id_quotation')->where('i.status', 'invoiced')->whereRaw(self::SALDO.' > 0');
    }

    private static function customerKey(object $r): string
    {
        return trim((string) $r->id_customer) !== '' ? (string) $r->id_customer : 'nm:'.$r->kepada_nama;
    }

    private static function forCustomer(Builder $q, string $key): void
    {
        if (str_starts_with($key, 'nm:')) {
            $q->where('q.kepada_nama', substr($key, 3))->where(fn ($w) => $w->whereNull('q.id_customer')->orWhere('q.id_customer', ''));
        } else {
            $q->where('q.id_customer', $key);
        }
    }

    /** Customer yang punya invoice dengan saldo > 0. @return list<array{id:string,nama:string}> */
    public static function customers(): array
    {
        $seen = [];
        foreach (self::invoiceBase()->select(['q.id_customer', 'q.kepada_nama'])->distinct()->orderBy('q.kepada_nama')->get() as $r) {
            $seen[self::customerKey($r)] = ['id' => self::customerKey($r), 'nama' => (string) $r->kepada_nama];
        }

        return array_values($seen);
    }

    private static function defaultPph(object $r): BigDecimal
    {
        // Pelanggan Non PKP tidak dipotong PPh 23 (IVC-NFR-05); tetap bisa diisi manual.
        if ($r->perlakuan_ppn === 'NONPKP') {
            return BigDecimal::zero()->toScale(2);
        }

        $limit = self::dec($r->penjualan)->multipliedBy(self::PPH_RATE)->toScale(2, RoundingMode::HalfUp);
        $left = $limit->minus(self::dec($r->pph_used));

        return $left->isPositive() ? $left : BigDecimal::zero()->toScale(2);
    }

    private static function invoiceRow(object $r, string $pph): array
    {
        return ['id' => (int) $r->id, 'nomor' => $r->nomor, 'tanggal' => $r->tanggal, 'tax' => $r->perlakuan_ppn, 'penjualan' => self::fix($r->penjualan), 'dpp' => self::fix($r->dpp), 'ppn' => self::fix($r->ppn),
            'pph' => $pph === 'Y' ? self::fix(self::defaultPph($r)) : '0.00', 'tagihan' => self::fix($r->total_tagihan), 'saldo' => self::fix($r->saldo)];
    }

    private static function invoiceSelect(Builder $q): Builder
    {
        return $q->select(['i.id', 'i.nomor', 'i.tanggal', 'i.perlakuan_ppn', 'i.penjualan', 'i.dpp', 'i.ppn', 'i.total_tagihan', 'q.id_customer', 'q.kepada_nama', 'i.piutang',
            DB::raw(self::SALDO.' as saldo'), DB::raw(self::PPH_USED.' as pph_used')]);
    }

    /** Invoice customer yang masih bersaldo, untuk form. @return list<array<string,mixed>> */
    public static function invoices(string $customer, string $pph): array
    {
        $pph = $pph === 'Y' ? 'Y' : 'N';
        $q = self::invoiceBase();
        self::forCustomer($q, $customer);

        return self::invoiceSelect($q)->orderBy('i.tanggal')->orderBy('i.id')->get()->map(fn ($r) => self::invoiceRow($r, $pph))->all();
    }

    // ---- akun dan jurnal ---------------------------------------------------------------------------------------------------------

    /** @return array{code:string,name:string} */
    private static function account(string $key, ?string $number = null): array
    {
        $cfg = config('labmania.penerimaan.coa.'.$key) ?? config('labmania.invoice.coa.'.$key, []);
        $id = $cfg['id'] ?? null;
        $no = $number ?? ($cfg['number'] ?? null);
        $rows = $id && $number === null ? Coa::query()->where('id', $id)->get() : ($no ? Coa::query()->where('no_perkiraan', $no)->get() : collect());
        if ($rows->count() !== 1 || trim((string) $rows->first()->no_perkiraan) === '' || trim((string) $rows->first()->nama) === '') {
            self::fail('items', 'Akun '.$key.($no ? ' ('.$no.')' : '').' belum ada atau ambigu di Master COA.');
        }

        return ['code' => (string) $rows->first()->no_perkiraan, 'name' => (string) $rows->first()->nama];
    }

    /** Akun yang dibutuhkan: bank dan piutang selalu, PPh dan admin bila dipakai. @return array<string,array{code:string,name:string}> */
    private static function accounts(string $coaBank, bool $pph, bool $admin): array
    {
        if (trim($coaBank) === '') {
            self::fail('items', 'Rekening bank belum punya COA di Master Bank.');
        }
        $out = ['bank' => self::account('bank', $coaBank), 'piutang' => self::account('piutang')];
        if ($pph) {
            $out['pph'] = self::account('pph23_dimuka');
        }
        if ($admin) {
            $out['admin'] = self::account('biaya_admin');
        }

        return $out;
    }

    /**
     * Baris jurnal satu invoice: Dr Bank (kas), Dr PPh 23, Dr Biaya Admin, Cr Piutang (saldo awal), Dr Piutang (sisa).
     *
     * @param  array{balance:string,pph:string,admin:string,sisa:string,cash:string,invoice_no:string,date:string,accounts:array<string,array{code:string,name:string}>}  $r
     * @return list<array{tgl:string,coa:string,nama:string,debit:string,kredit:string,keterangan:string}>
     */
    public static function lines(array $r): array
    {
        $entries = [['bank', $r['cash'], '0'], ['pph', $r['pph'], '0'], ['admin', $r['admin'], '0'], ['piutang', '0', $r['balance']], ['piutang', $r['sisa'], '0']];
        $out = [];
        foreach ($entries as [$key, $dr, $cr]) {
            if (self::dec($dr)->isZero() && self::dec($cr)->isZero()) {
                continue;
            }
            $a = $r['accounts'][$key] ?? self::fail('items', 'Akun jurnal '.$key.' tidak lengkap.');
            $out[] = ['tgl' => $r['date'], 'coa' => $a['code'], 'nama' => $a['name'], 'debit' => self::fix($dr), 'kredit' => self::fix($cr), 'keterangan' => $a['name'].' - '.$r['invoice_no']];
        }

        return $out;
    }

    // ---- hitung ------------------------------------------------------------------------------------------------------------------

    private static function fingerprint(array $split, \Illuminate\Support\Collection $invoices): string
    {
        return hash('sha256', json_encode([$split['id'], $split['nominal'], $invoices->map(fn ($r) => [(int) $r->id, self::fix($r->saldo), self::fix($r->pph_used)])->all()], JSON_THROW_ON_ERROR));
    }

    /**
     * Konteks penerimaan: split, invoice terpilih (satu customer, aktif, bersaldo), akun, dan sidik jari saldo. Dipakai preview dan simpan.
     *
     * @param  list<int|string>  $ids
     * @return array{split:array<string,mixed>,rows:\Illuminate\Support\Collection<int,object>,customer:string,nama:string,fingerprint:string}
     */
    private static function context(int $idSplit, array $ids, bool $lock): array
    {
        $split = self::split($idSplit, $lock);
        $ids = array_values(array_unique(array_map(fn ($v) => is_scalar($v) && ctype_digit((string) $v) ? (int) $v : 0, $ids)));
        if ($ids === [] || in_array(0, $ids, true) || count($ids) > self::MAX_INVOICE) {
            self::fail('items', 'Pilih invoice (maksimal '.self::MAX_INVOICE.').');
        }
        sort($ids);
        $q = self::invoiceSelect(self::invoiceBase())->whereIn('i.id', $ids)->orderBy('i.tanggal')->orderBy('i.id');
        if ($lock) {
            DB::table('invoice')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        }
        $rows = $q->get();
        if ($rows->count() !== count($ids)) {
            self::fail('items', 'Invoice tidak ditemukan, sudah lunas, atau tidak aktif.');
        }
        $keys = $rows->map(fn ($r) => self::customerKey($r))->unique();
        if ($keys->count() !== 1) {
            self::fail('items', 'Invoice harus berasal dari customer yang sama.');
        }

        return ['split' => $split, 'rows' => $rows, 'customer' => $keys->first(), 'nama' => (string) $rows->first()->kepada_nama, 'fingerprint' => self::fingerprint($split, $rows)];
    }

    /**
     * Data awal modal preview (dibaca ulang server): invoice terpilih dengan nilai bawaan, akun, uang masuk, dan sidik jari.
     *
     * @param  list<int|string>  $ids
     * @return array<string,mixed>
     */
    public static function preview(int $idSplit, mixed $pph, array $ids): array
    {
        $pph = $pph === 'Y' ? 'Y' : ($pph === 'N' ? 'N' : self::fail('pph23_dipotong', 'Pilih PPh 23/PPh Final Disetor: Dipotong atau Tidak Dipotong.'));
        $c = self::context($idSplit, $ids, false);
        $accounts = self::accounts($c['split']['coa_bank'], true, true);

        return ['split' => $c['split'], 'pph23_dipotong' => $pph, 'customer' => $c['customer'], 'nama' => $c['nama'], 'fingerprint' => $c['fingerprint'], 'accounts' => $accounts, 'max_admin' => self::MAX_ADMIN,
            'rows' => $c['rows']->map(fn ($r) => self::invoiceRow($r, $pph))->all()];
    }

    private static function nextNumber(): string
    {
        $yy = now()->format('y');
        $max = 0;
        foreach (DB::table('tr_penerimaan_piutang')->where('no_surat', 'like', '%/'.$yy)->lockForUpdate()->pluck('no_surat') as $code) {
            if (preg_match('#^(\d{5})/RKN-KRG/[IVX]+/'.$yy.'$#', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor penerimaan tahun ini sudah mencapai batas 99999.');
        }

        return str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT).'/RKN-KRG/'.self::ROMAN[(int) now()->format('n')].'/'.$yy;
    }

    // ---- simpan ------------------------------------------------------------------------------------------------------------------

    /**
     * Simpan penerimaan (satu transaksi): header, detail + snapshot, jurnal draf, dan lunas otomatis. Semua nilai dihitung ulang dari input minimal.
     *
     * @param  array{id_split?:mixed,pph23_dipotong?:mixed,fingerprint?:mixed,items?:mixed}  $in
     */
    public static function save(array $in): object
    {
        $idSplit = is_scalar($in['id_split'] ?? null) && ctype_digit((string) $in['id_split']) ? (int) $in['id_split'] : 0;
        if ($idSplit < 1) {
            self::fail('id_split', 'Alokasi tidak valid.');
        }
        $pph = ($in['pph23_dipotong'] ?? null) === 'Y' ? 'Y' : (($in['pph23_dipotong'] ?? null) === 'N' ? 'N' : self::fail('pph23_dipotong', 'Pilih PPh 23/PPh Final Disetor: Dipotong atau Tidak Dipotong.'));
        $items = is_array($in['items'] ?? null) ? array_values($in['items']) : [];
        $byId = [];
        foreach ($items as $it) {
            $it = is_array($it) ? $it : [];
            $id = is_scalar($it['id'] ?? null) && ctype_digit((string) $it['id']) ? (int) $it['id'] : 0;
            if ($id < 1 || isset($byId[$id])) {
                self::fail('items', 'Daftar invoice tidak valid atau ada invoice yang dikirim dua kali.');
            }
            $byId[$id] = $it;
        }
        $fingerprint = is_string($in['fingerprint'] ?? null) ? $in['fingerprint'] : '';

        return DB::transaction(function () use ($idSplit, $pph, $byId, $fingerprint) {
            $c = self::context($idSplit, array_keys($byId), true);
            if (! hash_equals($c['fingerprint'], $fingerprint)) {
                self::fail('items', 'Saldo invoice atau alokasi berubah; buat preview ulang.');
            }
            $split = $c['split'];
            $totBalance = $totPph = $totAdmin = $totSisa = BigDecimal::zero()->toScale(2);
            $calc = [];
            foreach ($c['rows'] as $r) {
                $it = $byId[(int) $r->id];
                $no = (string) $r->nomor;
                $balance = self::dec($r->saldo)->toScale(2);
                $alok = self::money($it['penerimaan'] ?? null, $no);
                $admin = self::money($it['biaya_admin'] ?? null, $no);
                $sisa = self::money($it['sisa_piutang'] ?? null, $no);
                $pphVal = $pph === 'Y' ? self::money($it['pph'] ?? null, $no) : BigDecimal::zero()->toScale(2);
                if ($pphVal->isGreaterThan($balance)) {
                    self::fail('items', 'PPh 23 melebihi piutang dagang invoice '.$no.'.');
                }
                if ($sisa->isGreaterThan($balance)) {
                    self::fail('items', 'Sisa piutang melebihi piutang dagang invoice '.$no.'.');
                }
                if (! $alok->plus($sisa)->isEqualTo($balance) || ! $alok->isPositive()) {
                    self::fail('items', 'Alokasi penerimaan + sisa piutang harus sama dengan saldo invoice '.$no.' ('.self::fix($balance).') dan alokasi harus lebih dari 0.');
                }
                $cash = $balance->minus($pphVal)->minus($admin)->minus($sisa);
                if ($cash->isNegative()) {
                    self::fail('items', 'Penerimaan bank tidak boleh bernilai minus pada '.$no.'.');
                }
                $totBalance = $totBalance->plus($balance);
                $totPph = $totPph->plus($pphVal);
                $totAdmin = $totAdmin->plus($admin);
                $totSisa = $totSisa->plus($sisa);
                $calc[(int) $r->id] = ['row' => $r, 'balance' => $balance, 'alok' => $alok, 'admin' => $admin, 'sisa' => $sisa, 'pph' => $pphVal, 'cash' => $cash];
            }
            if ($totAdmin->isGreaterThan(self::MAX_ADMIN)) {
                self::fail('items', 'Total biaya admin melebihi batas maksimal Rp 10.000.');
            }
            $kontrol = $totBalance->minus($totPph)->minus($totAdmin)->minus($totSisa)->minus($split['nominal']);
            if (! $kontrol->isZero()) {
                self::fail('items', 'Kontrol belum 0 (selisih '.self::fix($kontrol).'). Sesuaikan invoice atau pembagian alokasi.');
            }
            $accounts = self::accounts($split['coa_bank'], $totPph->isPositive(), $totAdmin->isPositive());
            $now = now();
            $user = Auth::id();
            $no = self::nextNumber();
            $header = DB::table('tr_penerimaan_piutang')->insertGetId(['no_surat' => $no, 'id_split' => $split['id'], 'id_customer' => str_starts_with($c['customer'], 'nm:') ? null : $c['customer'], 'nm_customer' => $c['nama'],
                'pph23_dipotong' => $pph, 'tanggal' => $split['tanggal'], 'id_bank' => $split['id_bank'], 'nominal_penerimaan_bank' => $split['nominal'], 'created_by' => $user, 'created_date' => $now]);
            $debit = $kredit = BigDecimal::zero();
            foreach ($calc as $id => $x) {
                $r = $x['row'];
                $snap = ['calculation_version' => 4, 'invoice_no' => (string) $r->nomor, 'date' => $split['tanggal'], 'balance' => self::fix($x['balance']), 'alok' => self::fix($x['alok']), 'admin' => self::fix($x['admin']),
                    'pph' => self::fix($x['pph']), 'sisa' => self::fix($x['sisa']), 'cash' => self::fix($x['cash']), 'tax' => $r->perlakuan_ppn, 'accounts' => $accounts];
                DB::table('tr_penerimaan_piutang_detail')->insert(['id_penerimaan' => $header, 'id_invoice' => $id, 'penjualan' => self::fix($r->penjualan), 'dpp' => self::fix($r->dpp), 'ppn' => self::fix($r->ppn),
                    'tagihan' => self::fix($r->total_tagihan), 'pph23' => $snap['pph'], 'saldo_awal' => $snap['balance'], 'penerimaan' => $snap['alok'], 'biaya_admin' => $snap['admin'], 'sisa_piutang' => $snap['sisa'],
                    'snapshot' => json_encode($snap, JSON_THROW_ON_ERROR)]);
                foreach (self::lines($snap) as $l) {
                    DB::table('tr_jurnal')->insert(['tgl_jurnal' => $l['tgl'], 'coa' => $l['coa'], 'nm_coa' => $l['nama'], 'debit' => $l['debit'], 'kredit' => $l['kredit'], 'keterangan' => $l['keterangan'], 'sts' => '0',
                        'no_transaksi' => $no, 'jenis_transaksi' => self::TRANSAKSI, 'created_by' => (string) $user, 'created_date' => $now]);
                    $debit = $debit->plus($l['debit']);
                    $kredit = $kredit->plus($l['kredit']);
                }
                if ($x['sisa']->isZero() && DB::table('invoice')->where('id', $id)->whereNull('tanggal_bayar')->exists()) {
                    DB::table('invoice')->where('id', $id)->update(['tanggal_bayar' => $split['tanggal'], 'keterangan_bayar' => 'Penerimaan '.$no, 'bayar_by' => $user, 'bayar_date' => $now, 'updated_by' => $user, 'updated_date' => $now]);
                }
            }
            if (! $debit->isEqualTo($kredit)) {
                self::fail('items', 'Jurnal penerimaan tidak seimbang (Debit '.self::fix($debit).', Kredit '.self::fix($kredit).').');
            }
            write_log('Penerimaan Piutang', 'Tambah', 'Penerimaan piutang '.$no.' ('.count($calc).' invoice) dari '.$split['bank'], ['new' => (array) DB::table('tr_penerimaan_piutang')->where('id', $header)->first(), 'invoice' => count($calc)],
                'tr_penerimaan_piutang', $header, $no);

            return (object) ['id' => $header, 'no_surat' => $no];
        }, self::ATTEMPTS);
    }

    // ---- rollback ----------------------------------------------------------------------------------------------------------------

    /** Batalkan penerimaan: hanya jurnal draf yang cocok dengan snapshot dan penerimaan terbaru tiap invoice; saldo, lunas otomatis, dan split dipulihkan. */
    public static function rollback(int $id): void
    {
        DB::transaction(function () use ($id) {
            $h = DB::table('tr_penerimaan_piutang')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $journals = DB::table('tr_jurnal')->where('no_transaksi', $h->no_surat)->where('jenis_transaksi', self::TRANSAKSI)->lockForUpdate()->get();
            if ($journals->isEmpty()) {
                self::fail('rollback', 'Jurnal penerimaan tidak lengkap; perlu rekonsiliasi.');
            }
            if ($journals->contains(fn ($j) => (string) $j->sts === '1')) {
                self::fail('rollback', 'Jurnal penerimaan sudah diposting; rollback tidak dapat dilakukan.');
            }
            $details = DB::table('tr_penerimaan_piutang_detail')->where('id_penerimaan', $id)->orderBy('id_invoice')->lockForUpdate()->get();
            $expected = [];
            foreach ($details as $d) {
                $snap = json_decode($d->snapshot, true, 512, JSON_THROW_ON_ERROR);
                foreach (self::lines($snap) as $l) {
                    $expected[] = json_encode([$l['tgl'], $l['coa'], $l['nama'], $l['debit'], $l['kredit'], $l['keterangan']]);
                }
            }
            $actual = $journals->map(fn ($j) => json_encode([substr((string) $j->tgl_jurnal, 0, 10), $j->coa, $j->nm_coa, self::fix($j->debit), self::fix($j->kredit), $j->keterangan]))->all();
            sort($expected, SORT_STRING);
            sort($actual, SORT_STRING);
            if ($expected !== $actual) {
                self::fail('rollback', 'Jurnal berbeda dari snapshot; perlu rekonsiliasi.');
            }
            foreach ($details as $d) {
                DB::table('invoice')->where('id', $d->id_invoice)->lockForUpdate()->first();
                if (DB::table('tr_penerimaan_piutang_detail')->where('id_invoice', $d->id_invoice)->where('id', '>', $d->id)->exists()) {
                    self::fail('rollback', 'Rollback penerimaan yang lebih baru untuk invoice yang sama lebih dahulu.');
                }
            }
            $now = now();
            foreach ($details as $d) {
                DB::table('invoice')->where('id', $d->id_invoice)->where('keterangan_bayar', 'Penerimaan '.$h->no_surat)
                    ->update(['tanggal_bayar' => null, 'keterangan_bayar' => null, 'bayar_by' => null, 'bayar_date' => null, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            }
            DB::table('tr_jurnal')->where('no_transaksi', $h->no_surat)->where('jenis_transaksi', self::TRANSAKSI)->delete();
            DB::table('tr_penerimaan_piutang_detail')->where('id_penerimaan', $id)->delete();
            DB::table('tr_penerimaan_piutang')->where('id', $id)->delete();
            write_log('Penerimaan Piutang', 'Rollback', 'Rollback penerimaan piutang '.$h->no_surat, ['old' => (array) $h, 'invoice' => $details->count()], 'tr_penerimaan_piutang', $id, $h->no_surat);
        }, self::ATTEMPTS);
    }

    // ---- guard modul lain --------------------------------------------------------------------------------------------------------

    /** Invoice yang sudah punya penerimaan tidak boleh dilunasi manual atau dibatalkan diam-diam. */
    public static function hasReceipt(int $invoiceId): bool
    {
        // Tabel baru ada setelah migrasi penerimaan_piutang dijalankan; sebelum itu tidak ada penerimaan.
        return \Illuminate\Support\Facades\Schema::hasTable('tr_penerimaan_piutang_detail') && DB::table('tr_penerimaan_piutang_detail')->where('id_invoice', $invoiceId)->exists();
    }

    public static function assertNoReceipt(int $invoiceId, string $action): void
    {
        if (self::hasReceipt($invoiceId)) {
            self::fail('invoice', 'Invoice sudah memiliki Penerimaan Piutang; '.$action.' tidak dapat dilakukan. Rollback penerimaannya lebih dahulu.');
        }
    }

    // ---- report ------------------------------------------------------------------------------------------------------------------

    public static function reportQuery(): Builder
    {
        return DB::table('tr_penerimaan_piutang as p')->join('ms_bank as b', 'b.id', '=', 'p.id_bank')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->join('tr_alokasi_split as s', 's.id', '=', 'p.id_split')
            ->join('tr_alokasi_detail as d', 'd.id', '=', 's.id_detail')
            ->select(['p.id', 'p.no_surat', 'p.tanggal', 'p.nm_customer', 'p.pph23_dipotong', 'p.nominal_penerimaan_bank', 'd.keterangan as ket', 'b.rekening', 'b.nama as rek_nama', 'l.nama_bank',
                DB::raw("(select count(*) from tr_jurnal j where j.no_transaksi = p.no_surat and j.jenis_transaksi = '".self::TRANSAKSI."' and j.sts = '1') as posted")]);
    }

    public static function reportFilter(Builder $q, ?int $year, ?int $month, ?string $term): void
    {
        $q->when($year, fn ($w, $v) => $w->whereYear('p.tanggal', $v))->when($month, fn ($w, $v) => $w->whereMonth('p.tanggal', $v));
        $q->when($term, function ($w, $v) {
            $p = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
            $w->where(fn ($z) => $z->whereRaw("p.no_surat like ? escape '!'", [$p])->orWhereRaw("p.nm_customer like ? escape '!'", [$p])->orWhereRaw("d.keterangan like ? escape '!'", [$p])
                ->orWhereRaw("l.nama_bank like ? escape '!'", [$p])->orWhereExists(fn ($e) => $e->selectRaw('1')->from('tr_penerimaan_piutang_detail as x')->join('invoice as i', 'i.id', '=', 'x.id_invoice')
                    ->whereColumn('x.id_penerimaan', 'p.id')->whereRaw("i.nomor like ? escape '!'", [$p])));
        });
    }

    public static function reportSort(): array
    {
        return [null, 'p.tanggal', 'l.nama_bank', 'd.keterangan', 'p.nm_customer', null, null, 'p.nominal_penerimaan_bank', null];
    }

    /** Ringkasan untuk filter aktif: jumlah penerimaan, jumlah invoice, total nominal. @return array{penerimaan:int,invoice:int,total:string} */
    public static function reportSummary(Builder $filtered): array
    {
        $ids = (clone $filtered)->reorder()->select('p.id')->pluck('p.id');

        return ['penerimaan' => $ids->count(), 'invoice' => $ids->isEmpty() ? 0 : DB::table('tr_penerimaan_piutang_detail')->whereIn('id_penerimaan', $ids)->count(),
            'total' => self::fix((clone $filtered)->reorder()->sum('p.nominal_penerimaan_bank') ?: 0)];
    }

    /**
     * Baris laporan per penerimaan dengan invoice bertumpuk.
     *
     * @param  \Illuminate\Support\Collection<int,object>|list<object>  $rows
     * @return list<array<string,mixed>>
     */
    public static function reportRows(iterable $rows): array
    {
        $rows = collect($rows);
        $details = $rows->isEmpty() ? collect() : DB::table('tr_penerimaan_piutang_detail as x')->join('invoice as i', 'i.id', '=', 'x.id_invoice')->whereIn('x.id_penerimaan', $rows->pluck('id'))
            ->orderBy('x.id')->get(['x.id_penerimaan', 'i.nomor', 'i.perlakuan_ppn'])->groupBy('id_penerimaan');

        return $rows->map(fn ($r) => ['id' => (int) $r->id, 'no_surat' => $r->no_surat, 'tanggal' => $r->tanggal, 'bank' => trim(($r->nama_bank ?? '').' - '.($r->rekening ?? ''), ' -'), 'keterangan' => (string) $r->ket,
            'customer' => $r->nm_customer, 'pph' => $r->pph23_dipotong === 'Y' ? 'Potong PPh 23' : 'Tidak potong PPh 23', 'nominal' => self::fix($r->nominal_penerimaan_bank), 'can_rollback' => (int) $r->posted === 0,
            'invoices' => ($details->get($r->id) ?? collect())->map(fn ($d) => ['nomor' => $d->nomor, 'tax' => $d->perlakuan_ppn])->values()->all()])->all();
    }

    /** Satu penerimaan lengkap untuk halaman detail; 404 bila tidak ada. @return array<string,mixed> */
    public static function find(int $id): array
    {
        $h = self::reportQuery()->addSelect('p.id_split')->where('p.id', $id)->first() ?? abort(404);
        $rows = DB::table('tr_penerimaan_piutang_detail as x')->join('invoice as i', 'i.id', '=', 'x.id_invoice')->where('x.id_penerimaan', $id)->orderBy('x.id')
            ->get(['x.id', 'i.nomor', 'i.perlakuan_ppn', 'x.pph23', 'x.saldo_awal', 'x.penerimaan', 'x.biaya_admin', 'x.sisa_piutang']);
        $tot = ['saldo' => BigDecimal::zero(), 'pph' => BigDecimal::zero(), 'alok' => BigDecimal::zero(), 'admin' => BigDecimal::zero(), 'sisa' => BigDecimal::zero()];
        $items = $rows->map(function ($r) use (&$tot) {
            $tot['saldo'] = $tot['saldo']->plus($r->saldo_awal);
            $tot['pph'] = $tot['pph']->plus($r->pph23);
            $tot['alok'] = $tot['alok']->plus($r->penerimaan);
            $tot['admin'] = $tot['admin']->plus($r->biaya_admin);
            $tot['sisa'] = $tot['sisa']->plus($r->sisa_piutang);

            return ['id' => (int) $r->id, 'nomor' => $r->nomor, 'tax' => $r->perlakuan_ppn, 'pph' => self::fix($r->pph23), 'saldo' => self::fix($r->saldo_awal), 'alok' => self::fix($r->penerimaan),
                'admin' => self::fix($r->biaya_admin), 'sisa' => self::fix($r->sisa_piutang), 'lunas' => self::dec($r->sisa_piutang)->isZero()];
        })->all();
        $journals = DB::table('tr_jurnal')->where('no_transaksi', $h->no_surat)->where('jenis_transaksi', self::TRANSAKSI)->orderBy('id')->get(['tgl_jurnal', 'coa', 'nm_coa', 'keterangan', 'debit', 'kredit', 'sts']);
        $kontrol = $tot['saldo']->minus($tot['pph'])->minus($tot['admin'])->minus($tot['sisa'])->minus($h->nominal_penerimaan_bank);

        return array_replace(self::reportRows([$h])[0], ['items' => $items, 'uang_masuk' => self::fix($h->nominal_penerimaan_bank), 'total_pph' => self::fix($tot['pph']), 'kontrol' => self::fix($kontrol),
            'jurnal' => $journals->map(fn ($j) => ['tanggal' => substr((string) $j->tgl_jurnal, 0, 10), 'coa' => $j->coa, 'nama' => $j->nm_coa, 'keterangan' => $j->keterangan, 'debit' => self::fix($j->debit), 'kredit' => self::fix($j->kredit)])->all(),
            'total_debit' => self::fix($journals->sum('debit')), 'total_kredit' => self::fix($journals->sum('kredit')), 'posted' => (int) $h->posted > 0]);
    }

    /**
     * Baris Excel report: satu baris per invoice.
     *
     * @return \Generator<int,list<mixed>>
     */
    public static function exportRows(?int $year, ?int $month, ?string $term): \Generator
    {
        yield ['No', 'Nomor Penerimaan', 'Tanggal Penerimaan', 'Bank', 'Detail Penerimaan Bank', 'Customer', 'Nomor Invoice', 'TAX Code', 'PPh 23', 'Alokasi Penerimaan', 'Biaya Admin', 'Sisa Piutang', 'Penerimaan Bank'];
        $q = self::reportQuery();
        self::reportFilter($q, $year, $month, $term);
        $n = 0;
        foreach ($q->orderByDesc('p.tanggal')->orderByDesc('p.id')->get() as $h) {
            $details = DB::table('tr_penerimaan_piutang_detail as x')->join('invoice as i', 'i.id', '=', 'x.id_invoice')->where('x.id_penerimaan', $h->id)->orderBy('x.id')
                ->get(['i.nomor', 'i.perlakuan_ppn', 'x.pph23', 'x.penerimaan', 'x.biaya_admin', 'x.sisa_piutang']);
            foreach ($details as $i => $d) {
                yield [++$n, $h->no_surat, $h->tanggal, trim(($h->nama_bank ?? '').' - '.($h->rekening ?? ''), ' -'), (string) $h->ket, $h->nm_customer, $d->nomor, $d->perlakuan_ppn, self::fix($d->pph23),
                    self::fix($d->penerimaan), self::fix($d->biaya_admin), self::fix($d->sisa_piutang), $i === 0 ? self::fix($h->nominal_penerimaan_bank) : ''];
            }
        }
    }
}
