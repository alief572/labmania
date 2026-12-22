<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Registry sumber dokumen Request Payment (specs/docs-to-be/fr-nfr-request-payment.md, USULAN menunggu BA; asal perilaku: RE view v_request_payment Sendigs dan Request_payment_model).
 * Satu tempat untuk perbedaan antar sumber: dokumen siap diajukan (Approved dan belum terkunci), baris tunggal beserta kunci baris, jurnal pokok (Dr) saat Payment, dan status RP yang diturunkan.
 * Sumber tidak diubah oleh RP/Payment (status "diajukan/dibayar" dibaca dari rp_pengajuan_detail), kecuali penanda Paid yang sudah ada di Pengajuan Biaya dan refill Petty Cash.
 * Beda dari view Sendigs: tidak ada GROUP BY yang memilih baris acak; nominal dibaca dari sumber di server, bukan dari klien; dokumen dikunci baris dan satu batch aktif per dokumen (UNIQUE).
 */
class RpSources
{
    public const PENGAJUAN_BIAYA = 'pengajuan_biaya';

    public const KASBON_PR = 'kasbon_pr';

    public const EXPENSE_DIRECT = 'expense_direct';

    public const EXPENSE_REIMBURSE = 'expense_reimburse';

    public const TRANSPORT = 'transport';

    public const PERIODIK = 'periodik';

    public const REFILL = 'refill_petty_cash';

    public const PO_INVOICE = 'po_invoice';

    /** Urutan tetap: referensi numerik memakai indeksnya, jadi sumber baru selalu ditambahkan di akhir. */
    public const ALL = [self::PENGAJUAN_BIAYA, self::KASBON_PR, self::EXPENSE_DIRECT, self::EXPENSE_REIMBURSE, self::TRANSPORT, self::PERIODIK, self::REFILL, self::PO_INVOICE];

    /** Label kategori per `jenis` (Pengajuan Biaya memakai jenisnya sendiri; sumber lain memakai kode sumber). */
    public const KATEGORI = ['kasbon' => 'Kasbon', 'direct_payment' => 'Direct Payment', self::KASBON_PR => 'Kasbon PR', self::EXPENSE_DIRECT => 'Expense', self::EXPENSE_REIMBURSE => 'Reimburse Expense',
        self::TRANSPORT => 'Transport', self::PERIODIK => 'Periodik', self::REFILL => 'Refill Petty Cash', self::PO_INVOICE => 'Invoice PO'];

    /** Skala referensi dokumen numerik: ref = indeks sumber × REF_SCALE + id. Pengajuan Biaya (indeks 0) tetap memakai id apa adanya, jadi payload dan UI lama tidak berubah. */
    public const REF_SCALE = 1000000000000;

    private const COLUMNS = ['sumber', 'id', 'nomor', 'tanggal', 'deskripsi', 'total', 'pemohon_id', 'pemohon', 'bank', 'no_rekening', 'nama_rekening', 'tgl_disetujui', 'jenis', 'program_nomor', 'program_revisi', 'tgl_dibutuhkan'];

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function lit(string $v, string $as): \Illuminate\Contracts\Database\Query\Expression
    {
        return DB::raw("'".str_replace("'", "''", $v)."' as ".$as);
    }

    private static function nul(string $as): \Illuminate\Contracts\Database\Query\Expression
    {
        return DB::raw('null as '.$as);
    }

    /** Subquery "belum terkunci" untuk satu sumber: tidak ada baris batch aktif (kunci = 1) untuk dokumen ini. */
    private static function unlocked(Builder $q, string $sumber, string $idColumn): Builder
    {
        return $q->whereNotExists(function ($w) use ($sumber, $idColumn) {
            $w->selectRaw('1')->from('rp_pengajuan_detail as d')->where('d.kunci', 1)->where(function ($z) use ($sumber, $idColumn) {
                $z->where(fn ($y) => $y->where('d.sumber', $sumber)->whereColumn('d.id_sumber', $idColumn));
                if ($sumber === self::PENGAJUAN_BIAYA) {
                    $z->orWhereColumn('d.id_pengajuan_biaya', $idColumn);
                } elseif ($sumber === self::REFILL) {
                    $z->orWhereColumn('d.id_refill', $idColumn);
                }
            });
        });
    }

    /**
     * Tanggal Dibutuhkan dokumen sumber sebagai batas bayar. Hanya sumber yang punya isiannya: Pengajuan Biaya, Kasbon PR (dari PR asal), dan Invoice PO (dari PR item PO).
     * PR Departemen dan Asset menyimpannya per item, sehingga dipakai tanggal paling awal (sama dengan Metode Pembelian); PR Stok di header.
     */
    private static function dibutuhkan(string $sumber): \Illuminate\Contracts\Database\Query\Expression
    {
        $has = fn (string $table) => \Illuminate\Support\Facades\Schema::hasTable($table);
        if ($sumber === self::PENGAJUAN_BIAYA) {
            return \Illuminate\Support\Facades\Schema::hasColumn('pengajuan_biaya', 'tgl_dibutuhkan') ? DB::raw('s.tgl_dibutuhkan as tgl_dibutuhkan') : self::nul('tgl_dibutuhkan');
        }
        $cases = [];
        if ($sumber === self::KASBON_PR) {
            $column = 's.jenis_pr';
            if ($has('pr_departemen_detail')) {
                $cases['departemen'] = 'select min(x.tanggal) from pr_departemen_detail x where x.id_pr_departemen = s.id_pr';
            }
            if ($has('pr_stok_header')) {
                $cases['stok'] = 'select x.tgl_dibutuhkan from pr_stok_header x where x.id = s.id_pr';
            }
            if ($has('pr_asset_detail')) {
                $cases['asset'] = 'select min(x.tgl_dibutuhkan) from pr_asset_detail x where x.id_pr_asset = s.id_pr';
            }
        } else {
            $column = 'p.jenis';
            if ($has('tr_purchase_order_detail')) {
                $po = 'from tr_purchase_order_detail pd join %s where pd.id_po = p.id';
                if ($has('pr_departemen_detail')) {
                    $cases['departemen'] = 'select min(x.tanggal) '.sprintf($po, 'pr_departemen_detail x on x.id = pd.id_pr_detail');
                }
                if ($has('pr_stok_header')) {
                    $cases['stok'] = 'select min(x.tgl_dibutuhkan) '.sprintf($po, 'pr_stok_header x on x.id = pd.id_pr_header');
                }
                if ($has('pr_asset_detail')) {
                    $cases['asset'] = 'select min(x.tgl_dibutuhkan) '.sprintf($po, 'pr_asset_detail x on x.id = pd.id_pr_detail');
                }
            }
        }
        if ($cases === []) {
            return self::nul('tgl_dibutuhkan');
        }
        $when = implode(' ', array_map(fn ($jenis, $sql) => "when '{$jenis}' then ({$sql})", array_keys($cases), $cases));

        return DB::raw("case {$column} {$when} end as tgl_dibutuhkan");
    }

    /** Dokumen Approved satu sumber dengan kolom ternormalisasi (COLUMNS), tanpa memeriksa kunci. */
    private static function base(string $sumber): Builder
    {
        return match ($sumber) {
            self::PENGAJUAN_BIAYA => DB::table('pengajuan_biaya as s')->leftJoin('penjualan_program as p', 'p.id', '=', 's.id_penjualan')->leftJoin('users as u', 'u.id_user', '=', 's.request_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.nomor', 's.tanggal', 's.deskripsi', 's.total', 's.request_by as pemohon_id', 'u.nm_lengkap as pemohon', 's.bank', 's.no_rekening', 's.nama_rekening',
                    's.approved_date as tgl_disetujui', 's.jenis', 'p.nomor as program_nomor', 'p.revisi as program_revisi', self::dibutuhkan($sumber)]),
            self::KASBON_PR => DB::table('kasbon_pr as s')->leftJoin('users as u', 'u.id_user', '=', 's.created_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_doc as nomor', 's.tgl_doc as tanggal', 's.keperluan as deskripsi', 's.nominal as total', 's.created_by as pemohon_id', 'u.nm_lengkap as pemohon',
                    's.bank', 's.no_rekening', 's.nama_rekening', 's.app_management_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::dibutuhkan($sumber)]),
            self::EXPENSE_DIRECT => DB::table('expense_lap as s')->leftJoin('users as u', 'u.id_user', '=', 's.created_by')->where('s.jenis', 'direct')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_doc as nomor', 's.tgl_doc as tanggal', 's.informasi as deskripsi', DB::raw(Schema::hasColumn('expense_lap', 'ppn') ? '(s.total_expense + s.ppn) as total' : 's.total_expense as total'), 's.created_by as pemohon_id', 'u.nm_lengkap as pemohon',
                    's.bank', 's.no_rekening', 's.nama_rekening', 's.app_management_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::nul('tgl_dibutuhkan')]),
            self::EXPENSE_REIMBURSE => DB::table('expense_lap as s')->leftJoin('users as u', 'u.id_user', '=', 's.created_by')->where('s.jenis', 'kasbon')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_doc as nomor', 's.tgl_doc as tanggal', 's.informasi as deskripsi', DB::raw('(0 - s.selisih) as total'), 's.created_by as pemohon_id',
                    'u.nm_lengkap as pemohon', 's.bank', 's.no_rekening', 's.nama_rekening', 's.app_management_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::nul('tgl_dibutuhkan')]),
            self::TRANSPORT => DB::table('transport_pengajuan as s')->leftJoin('users as u', 'u.id_user', '=', 's.created_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_doc as nomor', 's.tgl_doc as tanggal', self::lit('Pengajuan Transportasi', 'deskripsi'), 's.total', 's.created_by as pemohon_id', 'u.nm_lengkap as pemohon',
                    's.bank', 's.no_rekening', 's.nama_rekening', 's.app_finance_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::nul('tgl_dibutuhkan')]),
            self::PERIODIK => DB::table('tr_pengajuan_rutin_detail as s')->join('tr_pengajuan_rutin as h', 'h.id', '=', 's.id_pengajuan')->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_item as nomor', 'h.tanggal_doc as tanggal', DB::raw('coalesce(s.keterangan, s.nama) as deskripsi'), 's.nilai as total', 'h.created_by as pemohon_id',
                    'u.nm_lengkap as pemohon', 's.bank', 's.no_rekening', 's.nama_rekening', 's.item_approved_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::nul('tgl_dibutuhkan')]),
            self::REFILL => DB::table('petty_cash_refill as s')->join('ms_petty_cash as m', 'm.id', '=', 's.id_petty_cash')->leftJoin('users as u', 'u.id_user', '=', 's.request_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.nomor', 's.tanggal', 'm.nama as deskripsi', 's.total', 's.request_by as pemohon_id', 'u.nm_lengkap as pemohon', self::nul('bank'), self::nul('no_rekening'),
                    self::nul('nama_rekening'), 's.created_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::nul('tgl_dibutuhkan')]),
            self::PO_INVOICE => DB::table('tr_po_invoice as s')->join('tr_purchase_order as p', 'p.id', '=', 's.id_po')->leftJoin('users as u', 'u.id_user', '=', 's.created_by')
                ->select([self::lit($sumber, 'sumber'), 's.id', 's.no_invoice as nomor', 's.tgl_terima as tanggal', 'p.supplier_nama as deskripsi', 's.total', 's.created_by as pemohon_id', 'u.nm_lengkap as pemohon',
                    's.bank', 's.no_rekening', 's.nama_rekening', 's.created_date as tgl_disetujui', self::lit($sumber, 'jenis'), self::nul('program_nomor'), self::nul('program_revisi'), self::dibutuhkan($sumber)]),
            default => self::fail('sumber', 'Sumber dokumen tidak dikenal.'),
        };
    }

    /** Syarat "Approved dan layak dibayar" per sumber (Expense: Direct bernilai > 0; Reimburse hanya Expense Report kasbon dengan kurang bayar). */
    private static function approved(Builder $q, string $sumber): Builder
    {
        return match ($sumber) {
            self::PENGAJUAN_BIAYA => $q->where('s.status', 'disetujui'),
            self::KASBON_PR, self::TRANSPORT => $q->where('s.phase', 'disetujui'),
            self::EXPENSE_DIRECT => $q->where('s.phase', 'disetujui')->where('s.total_expense', '>', 0),
            self::EXPENSE_REIMBURSE => $q->where('s.phase', 'disetujui')->where('s.selisih', '<', 0),
            self::PERIODIK => $q->where('s.item_status', 1)->where('h.phase', 'aktif'),
            self::REFILL => $q->where('s.status', 'disetujui'),
            // Invoice PO tidak punya approval sendiri; approval terjadi di Request Payment.
            self::PO_INVOICE => $q->where('s.status', 'aktif'),
            default => self::fail('sumber', 'Sumber dokumen tidak dikenal.'),
        };
    }

    /** Sumber yang tabelnya ada (pengajuan_biaya dan petty cash mungkin belum dimigrasi di lingkungan tertentu). */
    public static function active(): array
    {
        $need = [self::PENGAJUAN_BIAYA => 'pengajuan_biaya', self::KASBON_PR => 'kasbon_pr', self::EXPENSE_DIRECT => 'expense_lap', self::EXPENSE_REIMBURSE => 'expense_lap', self::TRANSPORT => 'transport_pengajuan',
            self::PERIODIK => 'tr_pengajuan_rutin_detail', self::REFILL => 'petty_cash_refill', self::PO_INVOICE => 'tr_po_invoice'];

        return array_values(array_filter(self::ALL, fn ($s) => \Illuminate\Support\Facades\Schema::hasTable($need[$s])));
    }

    /**
     * Semua dokumen siap diajukan (Approved, belum terkunci), gabungan semua sumber, kolom COLUMNS. Alias `u` untuk kolom hasil gabungan.
     */
    public static function available(?array $only = null): Builder
    {
        $list = array_values(array_intersect(self::active(), $only ?? self::ALL));
        $union = null;
        foreach ($list as $sumber) {
            $q = self::unlocked(self::approved(self::base($sumber), $sumber), $sumber, 's.id');
            $union = $union === null ? $q : $union->unionAll($q);
        }
        if ($union === null) {
            return DB::query()->fromSub(self::unlocked(self::approved(self::base(self::REFILL), self::REFILL), self::REFILL, 's.id')->whereRaw('1 = 0'), 'u');
        }

        return DB::query()->fromSub($union, 'u');
    }

    /**
     * Satu dokumen sumber dengan kolom COLUMNS (null bila tidak ada; bila $approvedOnly, juga null untuk dokumen yang belum Approved atau sudah Paid).
     */
    public static function find(string $sumber, int $id, bool $approvedOnly = true): ?object
    {
        $q = self::base($sumber)->where('s.id', $id);
        if ($approvedOnly) {
            self::approved($q, $sumber);
        }

        return $q->first();
    }

    /** Dokumen sumber apa pun statusnya (null bila tidak ada) dengan `siap` = masih Approved dan layak dibayar (false bila sudah Paid, dibatalkan, atau berubah). */
    public static function row(string $sumber, int $id): ?object
    {
        $row = self::find($sumber, $id, true);
        if ($row) {
            $row->siap = true;

            return $row;
        }
        $row = self::find($sumber, $id, false);
        if ($row) {
            $row->siap = false;
        }

        return $row;
    }

    /** Semua dokumen semua sumber (kolom COLUMNS) tanpa syarat status atau kunci, untuk join daftar Record. Alias hasil: x. */
    public static function any(): Builder
    {
        $union = null;
        foreach (self::active() as $sumber) {
            $q = self::base($sumber);
            $union = $union === null ? $q : $union->unionAll($q);
        }

        return DB::query()->fromSub($union, 'x');
    }

    /**
     * Kunci kolom rp_pengajuan_detail/rp_reject_log untuk satu dokumen: pasangan polimorfik ditambah kolom lama (dual-write agar data dan tes lama tetap benar).
     *
     * @return array{sumber:string,id_sumber:int,id_pengajuan_biaya:?int,id_refill:?int}
     */
    public static function keys(string $sumber, int $id): array
    {
        return ['sumber' => $sumber, 'id_sumber' => $id, 'id_pengajuan_biaya' => $sumber === self::PENGAJUAN_BIAYA ? $id : null, 'id_refill' => $sumber === self::REFILL ? $id : null];
    }

    /** Sumber dan id dari satu baris rp_pengajuan_detail/rp_reject_log (baris lama tanpa pasangan polimorfik diturunkan dari kolom lama). @return array{0:string,1:int} */
    public static function of(object $row): array
    {
        if (($row->sumber ?? null) !== null && ($row->id_sumber ?? null) !== null) {
            return [(string) $row->sumber, (int) $row->id_sumber];
        }

        return ($row->id_refill ?? null) ? [self::REFILL, (int) $row->id_refill] : [self::PENGAJUAN_BIAYA, (int) $row->id_pengajuan_biaya];
    }

    /** Pemegang hak Request Payment, Approval RP, Record RP, atau Payment boleh membuka dokumen sumber yang sedang diproses (cetak dan detail), seperti Sendigs. */
    public static function viewer(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return $user && (Permissions::superadmin($user) || Permissions::allows($user, 'request_payment', 'View') || Permissions::allows($user, 'approval_request_payment', 'View')
            || Permissions::allows($user, 'record_request_payment', 'View') || Permissions::allows($user, 'payment', 'View'));
    }

    /** Referensi numerik unik lintas sumber untuk dokumen ini (dipakai UI sebagai id baris/pilihan). */
    public static function ref(string $sumber, int $id): int
    {
        return array_search($sumber, self::ALL, true) * self::REF_SCALE + $id;
    }

    /** @return array{0:string,1:int} sumber dan id dari referensi numerik; referensi tidak dikenal menggagalkan permintaan. */
    public static function decode(int $ref): array
    {
        $sumber = self::ALL[intdiv($ref, self::REF_SCALE)] ?? null;
        $id = $ref % self::REF_SCALE;
        if ($sumber === null || $id < 1) {
            self::fail('items', 'Dokumen #'.$ref.' tidak dikenal.');
        }

        return [$sumber, $id];
    }

    /** Tabel sumber untuk kunci baris. */
    public static function table(string $sumber): string
    {
        return match ($sumber) {
            self::PENGAJUAN_BIAYA => 'pengajuan_biaya',
            self::KASBON_PR => 'kasbon_pr',
            self::EXPENSE_DIRECT, self::EXPENSE_REIMBURSE => 'expense_lap',
            self::TRANSPORT => 'transport_pengajuan',
            self::PERIODIK => 'tr_pengajuan_rutin_detail',
            self::REFILL => 'petty_cash_refill',
            self::PO_INVOICE => 'tr_po_invoice',
            default => self::fail('sumber', 'Sumber dokumen tidak dikenal.'),
        };
    }

    /** Kunci baris sumber (tanpa join) untuk transaksi; panggil berurutan menurut ref agar dua batch yang beririsan tidak deadlock. */
    public static function lockRow(string $sumber, int $id): void
    {
        DB::table(self::table($sumber))->where('id', $id)->lockForUpdate()->first();
    }

    /** Dokumen sedang berada di batch aktif (menunggu atau disetujui, belum ditolak). */
    public static function locked(string $sumber, int $id): bool
    {
        return DB::table('rp_pengajuan_detail as d')->where('d.kunci', 1)->where(function ($z) use ($sumber, $id) {
            $z->where(fn ($y) => $y->where('d.sumber', $sumber)->where('d.id_sumber', $id));
            if ($sumber === self::PENGAJUAN_BIAYA) {
                $z->orWhere('d.id_pengajuan_biaya', $id);
            } elseif ($sumber === self::REFILL) {
                $z->orWhere('d.id_refill', $id);
            }
        })->exists();
    }

    /** Alamat cetak dokumen sumber (null bila sumber tidak punya cetak). Hak buka dicek di controller sumber (hak menu RP/Record ikut diizinkan di sana). */
    public static function printUrl(string $sumber, int $id): ?string
    {
        return match ($sumber) {
            self::PENGAJUAN_BIAYA => '/pengajuan-biaya/pengajuan/'.$id.'/print',
            self::KASBON_PR => '/kasbon-pr/'.$id.'/print',
            self::EXPENSE_DIRECT, self::EXPENSE_REIMBURSE => '/expense/'.$id.'/print',
            self::TRANSPORT => '/transport-pengajuan/'.$id.'/print',
            self::PERIODIK => '/pengajuan-periodik/item/'.$id.'/print',
            self::PO_INVOICE => '/receive-invoice/'.$id.'/print',
            self::REFILL => ($pl = DB::table('petty_cash_refill')->where('id', $id)->value('id_pelaporan')) ? '/petty-cash-pelaporan/'.$pl.'/print' : null,
            default => null,
        };
    }

    public static function kategori(string $jenis): string
    {
        return self::KATEGORI[$jenis] ?? $jenis;
    }

    /** Dokumen ini hanya boleh digabung dengan sesama refill Petty Cash dalam satu batch (RP Sendigs: Rp_transfer::isRefillTransfer). */
    public static function isRefill(string $sumber): bool
    {
        return $sumber === self::REFILL;
    }

    /**
     * Pajak di tahap pembayaran. Refill dibayar penuh. Kasbon PR, Direct Expense, dan Reimburse dikunci: PPN/PPh-nya diisi pada Expense Report
     * dan dijurnal dari sana (ESP-FR-30), jadi mencentangnya lagi saat bayar akan menjurnal pajak dua kali.
     */
    public static function taxable(string $sumber): bool
    {
        return ! in_array($sumber, [self::REFILL, self::KASBON_PR, self::EXPENSE_DIRECT, self::EXPENSE_REIMBURSE], true);
    }

    /** PPN sudah termasuk di total dan sudah dijurnal (Invoice PO), jadi Request Payment tidak menambah PPN. */
    public static function ppnIncluded(string $sumber): bool
    {
        return $sumber === self::PO_INVOICE;
    }

    /** Dasar PPh: DPP invoice untuk Invoice PO, selain itu nilai dokumen. */
    public static function pphBase(string $sumber, int $id, string $total): string
    {
        return $sumber === self::PO_INVOICE ? (string) DB::table('tr_po_invoice')->where('id', $id)->value('dpp') : $total;
    }

    // ---- jurnal pokok -----------------------------------------------------------------------------------------------------------

    /**
     * Baris debit pokok untuk jurnal Payment; null = COA dipilih kasir di layar Bayar (Pengajuan Biaya, Master COA Expense).
     * Jumlah baris harus sama dengan DPP (dokumen yang berubah sejak diajukan ditolak, bukan dijurnal tidak seimbang).
     *
     * @return list<array{coa:string,label:string,amount:BigDecimal}>|null
     */
    public static function debitLines(string $sumber, int $id, BigDecimal $dpp, string $nomor): ?array
    {
        $coaConfig = (array) config('labmania.payment.coa');
        $lines = match ($sumber) {
            self::PENGAJUAN_BIAYA => null,
            self::PO_INVOICE => [[PoInvoice::coa('hutang'), 'Hutang dagang '.$nomor, $dpp]],
            self::KASBON_PR => [[trim((string) (DB::table('kasbon_pr')->where('id', $id)->value('coa') ?: ($coaConfig['piutang_kasbon'] ?? ''))), 'Kasbon '.$nomor, $dpp]],
            self::EXPENSE_REIMBURSE => [[(string) ($coaConfig['hutang_reimburse'] ?? '9999-99-99'), 'Reimburse '.$nomor, $dpp]],
            self::REFILL => [[trim((string) (DB::table('petty_cash_refill as r')->join('ms_petty_cash as m', 'm.id', '=', 'r.id_petty_cash')->where('r.id', $id)->value('m.coa_petty_cash') ?: PelaporanPettyCash::KAS_KECIL)), 'Refill Petty Cash - '.$nomor, $dpp]],
            self::PERIODIK => [[self::firstCode((string) DB::table('tr_pengajuan_rutin_detail')->where('id', $id)->value('coa')), 'Periodik '.$nomor, $dpp]],
            self::EXPENSE_DIRECT => self::directLines($id, $nomor),
            self::TRANSPORT => self::grouped(DB::table('transport_input')->where('id_pengajuan', $id)->groupBy('coa')->selectRaw('coa, sum(total) as amount')->get(), 'Transport '.$nomor),
            default => self::fail('sumber', 'Sumber dokumen tidak dikenal.'),
        };
        if ($lines === null) {
            return null;
        }
        $sum = BigDecimal::zero();
        $out = [];
        foreach ($lines as [$coa, $label, $amount]) {
            if (trim((string) $coa) === '') {
                self::fail('coa', 'COA untuk '.$nomor.' belum tersedia di dokumen sumber.');
            }
            $out[] = ['coa' => trim((string) $coa), 'label' => $label, 'amount' => BigDecimal::of((string) $amount)->toScale(2)];
            $sum = $sum->plus((string) $amount);
        }
        if (! $sum->isEqualTo($dpp)) {
            self::fail('coa', 'Rincian COA '.$nomor.' ('.$sum.') tidak sama dengan nilai pengajuan ('.$dpp.'); dokumen sumber berubah sejak diajukan.');
        }

        return $out;
    }

    /** COA pertama dari isian "kode" atau "kode - nama" (kolom coa Periodik dapat berisi lebih dari satu token). */
    private static function firstCode(string $coa): string
    {
        return trim(preg_split('/[\s;,]+/', trim($coa))[0] ?? '');
    }

    /** @param iterable<object> $rows @return list<array{0:string,1:string,2:string}> */
    private static function grouped(iterable $rows, string $label): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[] = [(string) $r->coa, $label, (string) $r->amount];
        }

        return $out;
    }

    /**
     * Debit pokok Direct Expense: beban per COA (termasuk alokasi PPh) dan PPN; PPh yang dipotong dari vendor bernilai negatif (dijurnal di kredit).
     * Jumlahnya sama dengan yang diganti ke karyawan: realisasi + PPN.
     *
     * @return list<array{0:string,1:string,2:string}>
     */
    private static function directLines(int $id, string $nomor): array
    {
        $pajak = \Illuminate\Support\Facades\Schema::hasColumn('expense_lap', 'ppn');
        $rows = self::grouped(DB::table('expense_lap_detail')->where('id_expense', $id)->groupBy('coa')->selectRaw($pajak ? 'coa, sum(total + nilai_pph) as amount' : 'coa, sum(total) as amount')->get(), 'Expense '.$nomor);
        if ($pajak) {
            $e = DB::table('expense_lap')->where('id', $id)->first(['ppn', 'pph', 'pph_jenis']);
            if ((float) $e->ppn > 0) {
                $rows[] = [ExpensePajak::coaPpn(), 'PPN - '.$nomor, (string) $e->ppn];
            }
            if ((float) $e->pph > 0) {
                $rows[] = [ExpensePajak::coaPph((string) $e->pph_jenis), 'PPh '.$e->pph_jenis.' - '.$nomor, '-'.$e->pph];
            }
        }

        return $rows;
    }

    /** Status RP untuk ditampilkan di modul sumber: null bila dokumen belum Approved atau modul Request Payment belum terpasang. */
    public static function stateFor(string $sumber, int $id, bool $approved): ?array
    {
        if (! $approved || ! \Illuminate\Support\Facades\Schema::hasTable('rp_pengajuan_detail')) {
            return null;
        }

        return self::state($sumber, $id);
    }

    // ---- status RP diturunkan (dibaca modul sumber) ------------------------------------------------------------------------------

    /**
     * Status RP satu dokumen sumber, dari rp_pengajuan_detail, rp_reject_log, dan rp_payment_dokumen.
     *
     * @return array{state:string,label:string,pgj:?string,payment:?string,alasan:?string}
     */
    public static function state(string $sumber, int $id): array
    {
        $paid = \Illuminate\Support\Facades\Schema::hasTable('rp_payment_dokumen');
        $detail = DB::table('rp_pengajuan_detail as d')->join('rp_pengajuan as b', 'b.id', '=', 'd.id_rp_pengajuan')
            ->when($paid, fn ($q) => $q->leftJoin('rp_payment_dokumen as x', 'x.id_rp_pengajuan_detail', '=', 'd.id')->leftJoin('rp_payment as p', 'p.id', '=', 'x.id_payment'))
            ->where(function ($z) use ($sumber, $id) {
                $z->where(fn ($y) => $y->where('d.sumber', $sumber)->where('d.id_sumber', $id));
                if ($sumber === self::PENGAJUAN_BIAYA) {
                    $z->orWhere('d.id_pengajuan_biaya', $id);
                } elseif ($sumber === self::REFILL) {
                    $z->orWhere('d.id_refill', $id);
                }
            })->where('d.keputusan', '<>', 'ditolak')->orderByDesc('d.id')->first(array_merge(['b.nomor as pgj', 'd.keputusan'], $paid ? ['p.no_payment'] : []));
        if ($detail) {
            if (($detail->no_payment ?? null) !== null) {
                return ['state' => 'dibayar', 'label' => 'Dibayar', 'pgj' => $detail->pgj, 'payment' => $detail->no_payment, 'alasan' => null];
            }

            return $detail->keputusan === 'disetujui'
                ? ['state' => 'disetujui', 'label' => 'Waiting Payment', 'pgj' => $detail->pgj, 'payment' => null, 'alasan' => null]
                : ['state' => 'diajukan', 'label' => 'Diajukan ke Request Payment', 'pgj' => $detail->pgj, 'payment' => null, 'alasan' => null];
        }
        $rej = DB::table('rp_reject_log as l')->join('rp_pengajuan as b', 'b.id', '=', 'l.id_rp_pengajuan')->where(function ($z) use ($sumber, $id) {
            $z->where(fn ($y) => $y->where('l.sumber', $sumber)->where('l.id_sumber', $id));
            if ($sumber === self::PENGAJUAN_BIAYA) {
                $z->orWhere('l.id_pengajuan_biaya', $id);
            } elseif ($sumber === self::REFILL) {
                $z->orWhere('l.id_refill', $id);
            }
        })->orderByDesc('l.id')->first(['l.alasan', 'b.nomor']);
        if ($rej) {
            return ['state' => 'ditolak', 'label' => 'Ditolak Request Payment', 'pgj' => $rej->nomor, 'payment' => null, 'alasan' => $rej->alasan];
        }

        return ['state' => 'belum', 'label' => 'Menunggu Request Payment', 'pgj' => null, 'payment' => null, 'alasan' => null];
    }
}
