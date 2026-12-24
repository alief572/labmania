<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment (specs/docs-to-be/fr-nfr-payment.md, USULAN menunggu BA; asal perilaku: RE Rp_transfer_payment, Payment_journal_validator, Bbk_voucher Sendigs).
 * Satu transfer Request Payment yang disetujui = satu payment. Simpan menulis payment, jurnal staging (sts=0), nomor BBK, bukti, status transfer Dibayar,
 * dan menandai Pengajuan Biaya Paid dalam satu transaksi. Semua nominal BigDecimal dengan 2 desimal.
 */
class Payments
{
    /** jenis_transaksi di tr_jurnal untuk jurnal Payment; no_transaksi = no_payment. */
    public const JURNAL = 'payment';

    public const FILE_PREFIX = 'uploads/payment/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'docx', 'xlsx'];

    public const MAX_FILES = 10;

    public const BEARERS = ['company' => 'Perusahaan', 'recipient' => 'Penerima', 'free' => 'Gratis (bank tidak memotong)'];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- antrean dan rencana ---------------------------------------------------------------------------------------------------

    /** Transfer yang sudah disetujui dan belum dibayar (PAY-FR-01), beserta jumlah dokumen dan total dibayarkan yang disetujui. */
    public static function queue(): Builder
    {
        return DB::table('rp_transfer as t')->join('rp_pengajuan as b', 'b.id', '=', 't.id_rp_pengajuan')
            ->where('t.status', 'disetujui')->where('b.status', 'selesai');
    }

    /** Kolom antrean; net dan jumlah dokumen dihitung dari pengajuan yang disetujui di transfer itu. */
    public static function queueColumns(): array
    {
        return ['t.id', 't.urutan', 't.bank', 't.no_rek', 't.nama', 't.admin', 't.bearer', 'b.id as id_batch', 'b.nomor as batch', 'b.decided_date',
            DB::raw("(select count(*) from rp_pengajuan_detail d where d.id_rp_transfer = t.id and d.keputusan = 'disetujui') as jumlah_dokumen"),
            DB::raw("(select coalesce(sum(d.dibayarkan), 0) from rp_pengajuan_detail d where d.id_rp_transfer = t.id and d.keputusan = 'disetujui') as net")];
    }

    /**
     * Lengkapi baris rp_pengajuan_detail dengan data dokumen sumber (RpSources): nomor, jenis, deskripsi, tanggal, pemohon, status; `fixed_coa` = COA pokok ditentukan sumber (bukan dipilih kasir).
     *
     * @param  iterable<object>  $details
     * @return list<object>
     */
    public static function docsOf(iterable $details): array
    {
        $out = [];
        foreach ($details as $d) {
            [$sumber, $idSumber] = RpSources::of($d);
            $doc = RpSources::row($sumber, $idSumber);
            $d->sumber = $sumber;
            $d->id_sumber = $idSumber;
            $d->print_url = RpSources::printUrl($sumber, $idSumber);
            $d->nomor = $doc->nomor ?? '-';
            $d->jenis = $doc->jenis ?? $sumber;
            $d->deskripsi = $doc->deskripsi ?? '';
            $d->tanggal = $doc->tanggal ?? null;
            $d->status_pengajuan = ($doc->siap ?? false) ? 'disetujui' : 'lain';
            $d->pemohon = $doc->pemohon ?? null;
            $d->fixed_coa = $sumber !== RpSources::PENGAJUAN_BIAYA;
            $d->coa_kas = $sumber === RpSources::REFILL ? (string) DB::table('petty_cash_refill as r')->join('ms_petty_cash as m', 'm.id', '=', 'r.id_petty_cash')->where('r.id', $idSumber)->value('m.coa_petty_cash') : null;
            $out[] = $d;
        }

        return $out;
    }

    /**
     * Transfer beserta dokumen yang disetujui dan rencananya (PAY-FR-05). Aturan admin penerima sudah lolos saat approval.
     *
     * @return array{transfer:object,docs:list<object>,plan:array{net:string,transfer:string,bank:string}}
     */
    public static function transfer(int $id): array
    {
        $transfer = DB::table('rp_transfer as t')->join('rp_pengajuan as b', 'b.id', '=', 't.id_rp_pengajuan')->where('t.id', $id)
            ->first(['t.*', 'b.nomor as batch', 'b.status as status_batch']) ?? abort(404);
        $docs = self::docsOf(DB::table('rp_pengajuan_detail as d')->where('d.id_rp_transfer', $id)->where('d.keputusan', 'disetujui')->orderBy('d.id')
            ->get(['d.id', 'd.sumber', 'd.id_sumber', 'd.id_pengajuan_biaya', 'd.id_refill', 'd.dpp', 'd.nilai_ppn', 'd.nilai_pph', 'd.flag_pph21', 'd.flag_pph23', 'd.dibayarkan']));
        $net = array_reduce($docs, fn ($sum, $d) => $sum->plus((string) $d->dibayarkan), BigDecimal::zero());

        return ['transfer' => $transfer, 'docs' => $docs, 'plan' => RequestPayments::totals($net, (string) $transfer->admin, $transfer->bearer)];
    }

    /** Akun beban yang boleh dipilih untuk jenis Pengajuan Biaya itu (Master COA Expense, Q-PAY-01): nomor => nama. */
    public static function coaOptions(string $jenis): array
    {
        if (! array_key_exists($jenis, (array) config('labmania.payment.coa_jenis'))) {
            return []; // sumber selain Pengajuan Biaya tidak memilih akun beban: COA pokok dari dokumen sumber (RpSources::debitLines)
        }
        $numbers = CoaExpense::numbers((string) (config('labmania.payment.coa_jenis')[$jenis] ?? ''));
        if ($numbers === []) {
            return [];
        }

        return Coa::query()->whereIn('no_perkiraan', $numbers)->orderBy('no_perkiraan')->pluck('nama', 'no_perkiraan')->all();
    }

    /**
     * Prasyarat master untuk membayar transfer ini (PAY-FR-18): COA Expense per jenis dokumen, rekening perusahaan ber-COA bank, dan COA tetap di Master COA GL.
     * Hanya pemandu di layar Bayar; simpan tetap divalidasi server di journal(). Item bertanda menu/link boleh ditautkan ke layar pengisinya.
     *
     * @param  list<object>  $docs  dokumen transfer (butuh jenis)
     * @return list<array{kode:string,pesan:string,menu:?string,link:?string}>
     */
    public static function readiness(array $docs): array
    {
        $issues = [];
        foreach (array_values(array_unique(array_map(fn ($d) => $d->jenis, $docs))) as $jenis) {
            if (array_key_exists($jenis, (array) config('labmania.payment.coa_jenis')) && self::coaOptions($jenis) === []) {
                $label = (string) (config('labmania.payment.coa_jenis')[$jenis] ?? $jenis);
                $issues[] = ['kode' => 'coa_expense', 'pesan' => 'COA untuk jenis '.$label.' belum diatur di Master COA Expense (atau COA-nya tidak ada di Master COA GL).', 'menu' => 'master_data.coa_expense', 'link' => '/master/coa-expense'];
            }
        }
        if (self::banks() === []) {
            $issues[] = ['kode' => 'bank', 'pesan' => 'Belum ada rekening perusahaan aktif yang punya COA bank di Master Bank.', 'menu' => 'master_data.bank', 'link' => '/master/bank'];
        }
        $fixed = array_values(array_unique(array_filter(array_map('strval', array_intersect_key((array) config('labmania.payment.coa'), array_flip(['ppn', 'pph21', 'pph23', 'biaya_transfer']))))));
        $found = Coa::query()->whereIn('no_perkiraan', $fixed)->pluck('no_perkiraan')->all();
        foreach (array_diff($fixed, $found) as $code) {
            $issues[] = ['kode' => 'coa_tetap', 'pesan' => 'COA tetap '.$code.' belum ada di Master COA GL. Hubungi admin akuntansi.', 'menu' => null, 'link' => null];
        }

        return $issues;
    }

    /** Rekening perusahaan aktif yang boleh dipakai membayar dan sudah punya COA bank. */
    public static function banks(): array
    {
        return array_values(array_filter(MasterBank::active(), fn ($b) => trim((string) $b['coa_bank']) !== ''));
    }

    // ---- aktual ----------------------------------------------------------------------------------------------------------------

    private static function money(mixed $value, string $field, string $label, bool $positive): BigDecimal
    {
        $s = is_scalar($value) && ! is_bool($value) ? trim(str_replace(',', '', (string) $value)) : '';
        if ($s === '' && ! $positive) {
            return BigDecimal::zero()->toScale(2);
        }
        if (! preg_match('/^\d{1,15}(\.\d{1,2})?$/', $s)) {
            self::fail($field, $label.' tidak valid.');
        }
        $amount = BigDecimal::of($s)->toScale(2);
        if ($positive && ! $amount->isPositive()) {
            self::fail($field, $label.' harus lebih dari 0.');
        }

        return $amount;
    }

    /**
     * Angka aktual dan perbedaannya dari rencana (PAY-FR-03, PAY-FR-05, PAY-FR-06).
     *
     * @param  array{net:string,transfer:string,bank:string}  $plan
     * @return array{mode:string,received:BigDecimal,charge:BigDecimal,bank:BigDecimal,adjustment:BigDecimal,difference:bool,note:string}
     */
    public static function actual(object $transfer, array $plan, array $in): array
    {
        $mode = $in['actual_bearer'] ?? '';
        if (! is_string($mode) || ! isset(self::BEARERS[$mode])) {
            self::fail('actual_bearer', 'Penanggung biaya bank harus Perusahaan, Penerima, atau Gratis.');
        }
        $received = self::money($in['payment_bank'] ?? null, 'payment_bank', 'Nominal diterima', true);
        $charge = self::money($in['bank_charge'] ?? null, 'bank_charge', 'Biaya bank', false);
        if ($mode === 'free' && ! $charge->isZero()) {
            self::fail('bank_charge', 'Biaya bank harus 0 bila penanggung Gratis.');
        }
        $bank = $received->plus($charge);
        if ($bank->isGreaterThan(RequestPayments::MAX_AMOUNT)) {
            self::fail('payment_bank', 'Total keluar bank melebihi batas penyimpanan nominal.');
        }
        $admin = BigDecimal::of((string) $transfer->admin);
        $noCharge = $charge->isZero() && $admin->isZero();
        $difference = ! $charge->isEqualTo($admin) || ! $received->isEqualTo($plan['transfer']) || (! $noCharge && $mode !== $transfer->bearer);
        $note = is_string($in['keterangan'] ?? null) ? trim($in['keterangan']) : '';
        if (mb_strlen($note) > 2000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $note)) {
            self::fail('keterangan', 'Keterangan pembayaran tidak valid atau lebih dari 2000 karakter.');
        }
        if ($difference && $note === '') {
            self::fail('keterangan', 'Keterangan pembayaran wajib diisi karena pembayaran berbeda dari rencana.');
        }

        return ['mode' => $mode, 'received' => $received, 'charge' => $charge, 'bank' => $bank, 'adjustment' => $bank->minus($plan['net']), 'difference' => $difference, 'note' => $note];
    }

    // ---- jurnal ----------------------------------------------------------------------------------------------------------------

    /**
     * Susun dan validasi jurnal (PAY-FR-08, PAY-FR-09): Dr akun beban = DPP per dokumen; Dr PPN; Cr PPh 21/23; Dr/Cr Biaya Transfer = selisih;
     * Cr bank untuk transfer dan biaya transfer. Seimbang secara aritmetika: Dr = Cr = keluar bank + PPh.
     *
     * @param  list<object>  $docs
     * @param  array<int|string,string>  $coa  id detail => akun beban
     * @return list<array{coa:string,nm_coa:string,keterangan:string,debit:string,kredit:string}>
     */
    public static function journal(object $transfer, array $docs, array $actual, array $coa, object $bank): array
    {
        $config = config('labmania.payment.coa');
        $rows = [];
        $add = function (string $code, string $label, BigDecimal $debit, BigDecimal $credit) use (&$rows) {
            if ($debit->isZero() && $credit->isZero()) {
                return;
            }
            $rows[] = ['coa' => $code, 'nm_coa' => '', 'keterangan' => mb_substr($label, 0, 255), 'debit' => (string) $debit->toScale(2), 'kredit' => (string) $credit->toScale(2)];
        };
        $zero = BigDecimal::zero();
        foreach ($docs as $doc) {
            $fixed = $doc->sumber === RpSources::PENGAJUAN_BIAYA ? null : RpSources::debitLines($doc->sumber, (int) $doc->id_sumber, BigDecimal::of((string) $doc->dpp), $doc->nomor);
            if ($fixed !== null) {
                // COA pokok ditentukan dokumen sumber (kasbon, expense, transport, periodik, reimburse, refill): tanpa pilihan akun beban; PPN/PPh dari batch tetap dijurnal.
                foreach ($fixed as $line) {
                    // Baris negatif (PPh yang dipotong pada Direct Expense) dijurnal di kredit.
                    $add($line['coa'], $line['label'], $line['amount']->isNegative() ? $zero : $line['amount'], $line['amount']->isNegative() ? $line['amount']->negated() : $zero);
                }
                $add($config['ppn'], 'PPN - '.$doc->nomor, BigDecimal::of((string) $doc->nilai_ppn), $zero);
                $add($doc->flag_pph21 ? $config['pph21'] : $config['pph23'], 'PPh '.($doc->flag_pph21 ? '21' : '23').' - '.$doc->nomor, $zero, BigDecimal::of((string) $doc->nilai_pph));

                continue;
            }
            $code = trim((string) ($coa[$doc->id] ?? $coa[(string) $doc->id] ?? ''));
            if ($code === '' || ! array_key_exists($code, self::coaOptions($doc->jenis))) {
                self::fail('coa', 'Akun beban untuk '.$doc->nomor.' belum dipilih atau tidak termasuk Master COA Expense.');
            }
            $add($code, 'Biaya '.$doc->nomor, BigDecimal::of((string) $doc->dpp), $zero);
            $add($config['ppn'], 'PPN - '.$doc->nomor, BigDecimal::of((string) $doc->nilai_ppn), $zero);
            $add($doc->flag_pph21 ? $config['pph21'] : $config['pph23'], 'PPh '.($doc->flag_pph21 ? '21' : '23').' - '.$doc->nomor, $zero, BigDecimal::of((string) $doc->nilai_pph));
        }
        $refs = implode(', ', array_map(fn ($d) => $d->nomor, $docs));
        $adjustment = $actual['adjustment'];
        $add($config['biaya_transfer'], $adjustment->isNegative() ? 'Admin dipotong dari transfer, bank tidak memotong biaya - '.$refs : 'Biaya Transfer - '.$refs,
            $adjustment->isPositive() ? $adjustment : $zero, $adjustment->isNegative() ? $adjustment->negated() : $zero);
        $name = trim((string) $bank->nama_bank) !== '' ? $bank->nama_bank : 'Bank';
        $add($bank->coa_bank, $name.' - TRF ke '.$transfer->nama, $zero, $actual['received']);
        $add($bank->coa_bank, $name.' - BIAYA TRANSFER ke '.$transfer->nama, $zero, $actual['charge']);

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
        if ($rows === [] || ! $debit->isEqualTo($credit) || ! $debit->isPositive()) {
            self::fail('coa', 'Jurnal pembayaran tidak seimbang atau kosong.');
        }

        return $rows;
    }

    /** Rekening pembayar yang dipilih: aktif dan punya COA bank. */
    private static function bank(mixed $id): object
    {
        $row = is_scalar($id) && ctype_digit((string) $id)
            ? DB::table('ms_bank as b')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->where('b.id', (int) $id)->where('b.deleted', '0')->first(['b.id', 'b.rekening', 'b.nama', 'b.coa_bank', 'l.nama_bank'])
            : null;
        if (! $row || trim((string) $row->coa_bank) === '') {
            self::fail('bank', 'Bank pembayar belum dipilih atau belum punya COA bank.');
        }

        return $row;
    }

    private static function date(mixed $value, array $docs): string
    {
        $parsed = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (! $parsed || $parsed->format('Y-m-d') !== $value) {
            self::fail('tgl_bayar', 'Tanggal bayar tidak valid.');
        }
        $earliest = max(array_map(fn ($d) => substr((string) $d->tanggal, 0, 10), $docs));
        if ($value > today()->toDateString() || $value < $earliest) {
            self::fail('tgl_bayar', 'Tanggal bayar di luar rentang tanggal pengajuan sampai hari ini.');
        }

        return $value;
    }

    private static function ensurePayable(array $data): void
    {
        $transfer = $data['transfer'];
        if ($transfer->status !== 'disetujui' || $transfer->status_batch !== 'selesai') {
            self::fail('status', 'Transfer ini tidak berstatus Disetujui atau sudah dibayar.');
        }
        if ($data['docs'] === []) {
            self::fail('status', 'Transfer tidak memiliki dokumen yang disetujui.');
        }
        foreach ($data['docs'] as $doc) {
            if ($doc->status_pengajuan !== 'disetujui') {
                self::fail('status', 'Pengajuan '.$doc->nomor.' sudah tidak berstatus Waiting Payment.');
            }
        }
    }

    /**
     * Pratinjau jurnal tanpa menulis apa pun (PAY-FR-08).
     *
     * @return array{rows:list<array<string,string>>,actual:array<string,mixed>,plan:array<string,string>}
     */
    public static function preview(int $id, array $in): array
    {
        $data = self::transfer($id);
        self::ensurePayable($data);
        self::date($in['tgl_bayar'] ?? null, $data['docs']);
        $actual = self::actual($data['transfer'], $data['plan'], $in);
        $rows = self::journal($data['transfer'], $data['docs'], $actual, (array) ($in['coa'] ?? []), self::bank($in['bank'] ?? null));

        return ['rows' => $rows, 'actual' => self::present($actual), 'plan' => $data['plan']];
    }

    private static function present(array $actual): array
    {
        return ['mode' => $actual['mode'], 'received' => (string) $actual['received'], 'charge' => (string) $actual['charge'], 'bank' => (string) $actual['bank'],
            'adjustment' => (string) $actual['adjustment'], 'difference' => $actual['difference']];
    }

    // ---- nomor -----------------------------------------------------------------------------------------------------------------

    /** BK-MMYY-NNNN; panggil di dalam transaksi. Melebihi 9999 per bulan ditolak, bukan terpotong. */
    private static function nextPayment(): string
    {
        $stem = 'BK-'.now()->format('my').'-';
        $max = 0;
        foreach (DB::table('rp_payment')->where('no_payment', 'like', $stem.'%')->lockForUpdate()->pluck('no_payment') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max + 1 > 9999) {
            self::fail('nomor', 'Nomor payment bulan ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** @return array{no:string,periode:string,urut:int} YYYY/BBK/romawi/NN per bulan, maks 99 (PAY-FR-11). */
    private static function nextBbk(): array
    {
        $periode = now()->format('Y-m');
        $max = (int) DB::table('rp_payment')->where('bbk_periode', $periode)->lockForUpdate()->max('bbk_urut');
        if ($max + 1 > 99) {
            self::fail('nomor', 'Nomor BBK bulan ini sudah mencapai batas 99.');
        }

        return ['no' => now()->format('Y').'/BBK/'.self::ROMAN[(int) now()->format('n')].'/'.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT), 'periode' => $periode, 'urut' => $max + 1];
    }

    // ---- baca (Record Payment) -------------------------------------------------------------------------------------------------

    /** Dasar daftar Record Payment: satu baris per payment beserta rencana transfer (net dari dokumen yang disetujui). */
    public static function recordQuery(): Builder
    {
        return DB::table('rp_payment as p')->join('rp_transfer as t', 't.id', '=', 'p.id_rp_transfer')->join('rp_pengajuan as b', 'b.id', '=', 't.id_rp_pengajuan')
            ->select(['p.id', 'p.no_payment', 'p.tgl_bayar', 'p.payment_bank', 'p.bank_charge', 'p.actual_bearer', 'p.selisih', 'p.ada_perbedaan', 'p.keterangan', 'p.bbk_no',
                'b.id as id_batch', 'b.nomor as batch', 't.urutan', 't.nama', 't.bank as bank_tujuan', 't.no_rek', 't.admin', 't.bearer',
                DB::raw('(select count(*) from rp_payment_dokumen x where x.id_payment = p.id) as jumlah_dokumen'),
                DB::raw("(select coalesce(sum(d.dibayarkan), 0) from rp_pengajuan_detail d where d.id_rp_transfer = t.id and d.keputusan = 'disetujui') as net")]);
    }

    /**
     * Perbandingan rencana dan aktual (PAY-FR-06, PAY-FR-14): penanggung admin, biaya bank, nominal diterima, total keluar bank.
     *
     * @param  array{net:string,transfer:string,bank:string}  $plan
     * @return list<array{label:string,rencana:string,aktual:string,beda:bool}>
     */
    public static function differences(object $payment, array $plan): array
    {
        $admin = BigDecimal::of((string) $payment->admin);
        $charge = BigDecimal::of((string) $payment->bank_charge);
        $received = BigDecimal::of((string) $payment->payment_bank);
        $bank = $received->plus($charge);
        $noCharge = $charge->isZero() && $admin->isZero();

        return [
            ['label' => 'Penanggung biaya bank', 'rencana' => self::BEARERS[$payment->bearer] ?? (string) $payment->bearer, 'aktual' => self::BEARERS[$payment->actual_bearer] ?? (string) $payment->actual_bearer,
                'beda' => ! $noCharge && $payment->actual_bearer !== $payment->bearer],
            ['label' => 'Biaya bank', 'rencana' => (string) $admin->toScale(2), 'aktual' => (string) $charge->toScale(2), 'beda' => ! $charge->isEqualTo($admin)],
            ['label' => 'Transfer diterima penerima', 'rencana' => $plan['transfer'], 'aktual' => (string) $received->toScale(2), 'beda' => ! $received->isEqualTo($plan['transfer'])],
            ['label' => 'Total keluar bank', 'rencana' => $plan['bank'], 'aktual' => (string) $bank->toScale(2), 'beda' => ! $bank->isEqualTo($plan['bank'])],
        ];
    }

    /** Rencana satu baris daftar; net dari kueri, angka lain dari totals(). */
    public static function planOf(object $row): array
    {
        $net = BigDecimal::of((string) $row->net);
        $transfer = $row->bearer === 'recipient' ? $net->minus((string) $row->admin) : $net;

        return ['net' => (string) $net->toScale(2), 'transfer' => (string) $transfer->toScale(2), 'bank' => (string) $transfer->plus((string) $row->admin)->toScale(2)];
    }

    /**
     * Payment lengkap untuk halaman detail dan voucher (PAY-FR-14, PAY-FR-15).
     *
     * @return array{payment:object,docs:list<object>,jurnal:list<object>,files:list<object>,plan:array<string,string>,differences:list<array<string,mixed>>}
     */
    public static function find(int $id): array
    {
        $payment = self::recordQuery()->leftJoin('ms_bank as mb', 'mb.id', '=', 'p.id_bank')->leftJoin('list_bank as lb', 'lb.id', '=', 'mb.bank')->where('p.id', $id)
            ->addSelect(['p.id_bank', 'p.bbk_periode', 'p.created_date', 'p.created_by', 'mb.rekening as rek_pembayar', 'mb.nama as nama_pembayar', 'mb.coa_bank', 'lb.nama_bank as bank_pembayar'])->first() ?? abort(404);
        $docs = self::docsOf(DB::table('rp_payment_dokumen as x')->join('rp_pengajuan_detail as d', 'd.id', '=', 'x.id_rp_pengajuan_detail')->where('x.id_payment', $id)->orderBy('d.id')
            ->get(['d.id', 'd.sumber', 'd.id_sumber', 'd.id_pengajuan_biaya', 'd.id_refill', 'd.dpp', 'd.nilai_ppn', 'd.nilai_pph', 'd.dibayarkan', 'x.coa_beban']));
        $plan = self::planOf($payment);

        return ['payment' => $payment, 'docs' => $docs, 'plan' => $plan, 'differences' => self::differences($payment, $plan),
            'jurnal' => DB::table('tr_jurnal')->where('jenis_transaksi', self::JURNAL)->where('no_transaksi', $payment->no_payment)->orderBy('id')->get()->all(),
            'files' => DB::table('rp_payment_file')->where('id_payment', $id)->orderBy('id')->get(['id', 'nama_file'])->all()];
    }

    // ---- simpan ----------------------------------------------------------------------------------------------------------------

    /**
     * Simpan payment (PAY-FR-10), satu transaksi: gagal di mana pun membatalkan seluruhnya dan berkas bukti dihapus.
     *
     * @param  list<UploadedFile>  $files  bukti bayar (wajib, maks MAX_FILES)
     */
    public static function pay(int $id, array $in, array $files): object
    {
        if ($files === [] || count($files) > self::MAX_FILES) {
            self::fail('bukti', 'Unggah 1 sampai '.self::MAX_FILES.' bukti pembayaran.');
        }
        $stored = [];
        try {
            foreach ($files as $file) {
                $stored[] = QuotationFiles::store($file, false, self::FILE_PREFIX, self::FILE_TYPES);
            }

            return DB::transaction(function () use ($id, $in, $stored) {
                $transferRow = DB::table('rp_transfer')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
                DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $id)->orderBy('id')->lockForUpdate()->get();
                $locks = DB::table('rp_pengajuan_detail')->where('id_rp_transfer', $id)->get(['sumber', 'id_sumber', 'id_pengajuan_biaya', 'id_refill'])->map(fn ($d) => RpSources::of($d))->sortBy(fn ($k) => RpSources::ref($k[0], $k[1]));
                foreach ($locks as [$lockSumber, $lockId]) {
                    RpSources::lockRow($lockSumber, $lockId);
                }
                $data = self::transfer($id);
                self::ensurePayable($data);
                $docs = $data['docs'];
                $date = self::date($in['tgl_bayar'] ?? null, $docs);
                $bank = self::bank($in['bank'] ?? null);
                $actual = self::actual($data['transfer'], $data['plan'], $in);
                $coa = (array) ($in['coa'] ?? []);
                $rows = self::journal($data['transfer'], $docs, $actual, $coa, $bank);
                $number = self::nextPayment();
                $bbk = self::nextBbk();
                $now = now();
                $paymentId = DB::table('rp_payment')->insertGetId(['no_payment' => $number, 'id_rp_transfer' => $id, 'id_bank' => $bank->id, 'tgl_bayar' => $date,
                    'payment_bank' => (string) $actual['received'], 'bank_charge' => (string) $actual['charge'], 'actual_bearer' => $actual['mode'], 'selisih' => (string) $actual['adjustment'],
                    'ada_perbedaan' => $actual['difference'] ? 1 : 0, 'keterangan' => $actual['note'] === '' ? null : $actual['note'], 'bbk_no' => $bbk['no'], 'bbk_periode' => $bbk['periode'],
                    'bbk_urut' => $bbk['urut'], 'created_by' => Auth::id(), 'created_date' => $now]);
                foreach ($docs as $doc) {
                    DB::table('rp_payment_dokumen')->insert(['id_payment' => $paymentId, 'id_rp_pengajuan_detail' => $doc->id, 'coa_beban' => $doc->sumber === RpSources::PENGAJUAN_BIAYA ? trim((string) ($coa[$doc->id] ?? $coa[(string) $doc->id]))
                        : mb_substr((string) (RpSources::debitLines($doc->sumber, (int) $doc->id_sumber, BigDecimal::of((string) $doc->dpp), $doc->nomor)[0]['coa'] ?? ''), 0, 20)]);
                }
                foreach ($rows as $row) {
                    DB::table('tr_jurnal')->insert(['tgl_jurnal' => $date, 'coa' => $row['coa'], 'nm_coa' => mb_substr($row['nm_coa'], 0, 150), 'keterangan' => $row['keterangan'], 'debit' => $row['debit'],
                        'kredit' => $row['kredit'], 'sts' => '0', 'no_transaksi' => $number, 'jenis_transaksi' => self::JURNAL, 'created_by' => (string) Auth::id(), 'created_date' => $now]);
                }
                foreach ($stored as $file) {
                    DB::table('rp_payment_file')->insert(['id_payment' => $paymentId, 'nama_file' => $file['name'], 'file_path' => $file['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
                }
                DB::table('rp_transfer')->where('id', $id)->update(['status' => 'dibayar', 'updated_by' => Auth::id(), 'updated_date' => $now]);
                foreach ($docs as $doc) {
                    if ($doc->sumber !== RpSources::PENGAJUAN_BIAYA && $doc->sumber !== RpSources::REFILL) {
                        continue; // sumber lain tidak diubah: status "Dibayar" diturunkan dari rp_payment_dokumen (RpSources::state)
                    }
                    if ($doc->id_refill) {
                        DB::table('petty_cash_refill')->where('id', $doc->id_refill)->update(['status' => 'paid', 'paid_by' => Auth::id(), 'paid_date' => $date, 'paid_keterangan' => mb_substr($number, 0, 150), 'updated_by' => Auth::id(), 'updated_date' => $now]);
                        write_log('Petty Cash Refill', 'Tandai Paid', 'Tandai Paid refill '.$doc->nomor.' (Payment '.$number.')', ['old' => ['status' => 'disetujui'], 'new' => ['status' => 'paid', 'paid_date' => $date]], 'petty_cash_refill', $doc->id_refill, $doc->nomor);

                        continue;
                    }
                    $new = ['status' => 'paid', 'paid_by' => Auth::id(), 'paid_date' => $date, 'paid_keterangan' => mb_substr($number, 0, 150), 'updated_by' => Auth::id(), 'updated_date' => $now];
                    $old = (array) DB::table('pengajuan_biaya')->where('id', $doc->id_pengajuan_biaya)->first();
                    DB::table('pengajuan_biaya')->where('id', $doc->id_pengajuan_biaya)->update($new);
                    unset($old['no_rekening']);
                    write_log('Pengajuan Biaya', 'Tandai Paid', 'Tandai Paid '.$doc->nomor.' (Payment '.$number.')', ['sub_module' => 'Pengajuan', 'old' => $old, 'new' => array_merge($old, $new)], 'pengajuan_biaya', $doc->id_pengajuan_biaya, $doc->nomor);
                }
                $payment = DB::table('rp_payment')->where('id', $paymentId)->first();
                write_log('Payment', 'Bayar', 'Bayar '.$number.' (Transfer '.$transferRow->urutan.' batch '.$data['transfer']->batch.', '.count($docs).' dokumen)', ['old' => [], 'new' => (array) $payment,
                    'detail_changes' => ['Jurnal' => ['old' => [], 'new' => array_map(fn ($r) => $r['coa'].' | D '.$r['debit'].' | K '.$r['kredit'], $rows)]]], 'rp_payment', $paymentId, $number);

                return $payment;
            }, RequestPayments::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored);
            throw $e;
        }
    }
}
