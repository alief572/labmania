<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pelaporan Petty Cash dan Approval Pelaporan Petty Cash (specs/docs-to-be/fr-nfr-expense-petty-cash.md, USULAN menunggu BA; asal perilaku: RE expense_petty_cash_pelaporan_model Sendigs).
 * Pelaporan membundel pencatatan draft satu master dalam satu minggu ISO; diajukan dengan kontrol saldo (saldo fisik dihitung user), di-approve satu tingkat.
 * Approve membentuk jurnal beban (Dr COA beban per baris, Cr COA kas kecil master) dan dokumen refill untuk Request Payment dalam satu transaksi.
 * Beda dari Sendigs: approver master dipaksa server dan pembuat pelaporan tidak menyetujui sendiri (kecuali Superadmin), approve/reject dengan WHERE status dan kunci baris,
 * pencatatan hanya masuk satu pelaporan aktif (UNIQUE aktif_key), refill dibuat dalam transaksi approve (Sendigs: di luar transaksi, kegagalan ditelan), pelaku dan waktu reject dicatat,
 * satu entitas tanpa company dan jurnal inter-company.
 */
class PelaporanPettyCash
{
    public const MENU = 'petty_cash_pelaporan';

    public const APPROVAL_MENU = 'approval_petty_cash';

    public const JURNAL = 'Petty Cash';

    /** COA kas kecil bila master tidak punya (kolom coa_petty_cash sebenarnya wajib; pengaman data lama). */
    public const KAS_KECIL = '1101-01-02';

    public const MAX_PENCATATAN = 100;

    public const ATTEMPTS = 3;

    public const STATUS_LABEL = ['draft' => 'Draft', 'waiting' => 'Waiting Approval', 'approved' => 'Approved', 'reject' => 'Reject'];

    public const LOG_LABEL = ['buat' => 'Dibuat', 'ajukan' => 'Diajukan', 'setuju' => 'Disetujui', 'tolak' => 'Ditolak'];

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- akses ------------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        return ExpensePettyCash::superadmin();
    }

    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && Permissions::allows($user, self::APPROVAL_MENU, 'View');
    }

    public static function own(object|array $row): bool
    {
        return ExpensePettyCash::own($row);
    }

    /** Pembuat, Superadmin, pemegang hak Pelaporan atau Transaksi (lihat), atau approver boleh melihat. */
    public static function canView(): bool
    {
        $user = Auth::user();

        return $user && (self::superadmin() || Permissions::allows($user, self::MENU, 'View') || Permissions::allows($user, ExpensePettyCash::MENU, 'View') || self::approver() || RpSources::viewer());
    }

    /** Boleh memutuskan: waiting, approver yang ditunjuk master (atau siapa pun pemegang hak bila master tanpa approver), bukan pembuat sendiri kecuali Superadmin. */
    public static function mayDecide(object|array $row): bool
    {
        $status = is_array($row) ? $row['status'] : $row->status;
        $approver = (int) (is_array($row) ? ($row['approver_id'] ?? 0) : ($row->approver_id ?? 0));

        return $status === 'waiting' && ($approver === 0 || $approver === (int) Auth::id() || self::superadmin()) && (! self::own($row) || self::superadmin());
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HalfUp);
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------

    /** RPC-YYYY-NNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. no_pelaporan juga UNIQUE. */
    private static function nextNumber(): string
    {
        $stem = 'RPC-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('tr_pelaporan_petty_cash')->where('no_pelaporan', 'like', $stem.'%')->lockForUpdate()->pluck('no_pelaporan') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 9999) {
            self::fail('nomor', 'Nomor pelaporan tahun ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** RFC-YYYY-NNNN untuk dokumen refill. */
    private static function nextRefill(): string
    {
        $stem = 'RFC-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('petty_cash_refill')->where('nomor', 'like', $stem.'%')->lockForUpdate()->pluck('nomor') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{4})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 9999) {
            self::fail('nomor', 'Nomor refill tahun ini sudah mencapai batas 9999.');
        }

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    public static function listQuery(): Builder
    {
        return DB::table('tr_pelaporan_petty_cash as r')->join('ms_petty_cash as m', 'm.id', '=', 'r.id_petty_cash')->leftJoin('users as u', 'u.id_user', '=', 'r.created_by')
            ->select(['r.id', 'r.no_pelaporan', 'r.periode_start', 'r.periode_end', 'r.grand_total', 'r.saldo_seharusnya', 'r.saldo_petty_cash', 'r.selisih_saldo', 'r.status', 'r.approver_id',
                'r.alasan_reject', 'r.created_by', 'r.created_date', 'm.nama as master', 'u.nm_lengkap as nama',
                DB::raw('(select count(*) from tr_pelaporan_petty_cash_detail d where d.id_pelaporan = r.id) as jumlah')]);
    }

    public static function queueQuery(): Builder
    {
        return self::listQuery()->where('r.status', 'waiting');
    }

    /** Riwayat keputusan: pelaporan yang pernah disetujui atau ditolak. */
    public static function historyQuery(): Builder
    {
        return self::listQuery()->whereIn('r.status', ['approved', 'reject']);
    }

    public static function queueCount(): int
    {
        return (int) self::queueQuery()->count();
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('r.no_pelaporan', 'like', '%'.$v.'%')->orWhere('m.nama', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        $selisih = $r->selisih_saldo;

        return ['id' => (int) $r->id, 'no_pelaporan' => $r->no_pelaporan, 'periode_start' => $r->periode_start, 'periode_end' => $r->periode_end, 'master' => $r->master, 'nama' => $r->nama,
            'jumlah' => (int) $r->jumlah, 'grand_total' => ExpensePettyCash::plain($r->grand_total), 'status' => $r->status, 'status_label' => self::STATUS_LABEL[$r->status] ?? $r->status,
            'selisih' => $selisih === null ? null : ExpensePettyCash::plain($selisih), 'alasan_reject' => $r->status === 'reject' ? $r->alasan_reject : null, 'created_by' => (int) $r->created_by];
    }

    /**
     * Kontrol saldo (imprest): saldo seharusnya = budget master - pencatatan yang belum ter-refill; pencatatan pelaporan ini termasuk di dalamnya.
     *
     * @return array{budget:string,grand_total:string,lain:string,terpakai:string,saldo:string}
     */
    public static function kontrol(int $masterId, string|BigDecimal $grandTotal): array
    {
        $info = ExpensePettyCash::budgetInfo($masterId);
        $grand = self::dec($grandTotal);
        $used = self::dec($info['terpakai']);

        return ['budget' => $info['budget'], 'grand_total' => ExpensePettyCash::plain($grand), 'lain' => ExpensePettyCash::plain($used->minus($grand)), 'terpakai' => $info['terpakai'], 'saldo' => $info['sisa']];
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('tr_pelaporan_petty_cash_log')->insert(['id_pelaporan' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedRow(int $id): object
    {
        return DB::table('tr_pelaporan_petty_cash')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
    }

    /**
     * Satu pelaporan lengkap (pencatatan dengan baris dan bukti, kontrol saldo, refill, riwayat) untuk detail, konfirmasi, review approval, dan cetak.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $r = self::listQuery()->where('r.id', $id)->first(['r.*']) ?? abort(404);
        $row = DB::table('tr_pelaporan_petty_cash')->where('id', $id)->first();
        abort_unless(self::canView(), 403);
        $items = DB::table('tr_pelaporan_petty_cash_detail')->where('id_pelaporan', $id)->orderBy('id_pencatatan')->pluck('id_pencatatan');
        $pencatatan = $items->map(function ($pid) use ($row) {
            $p = ExpensePettyCash::find((int) $pid);
            $p['jurnal'] = ExpensePettyCash::jurnalPreview($p['lines'], (int) $row->id_petty_cash);

            return $p;
        })->all();
        $people = DB::table('users')->whereIn('id_user', array_values(array_filter([$row->created_by, $row->submitted_by, $row->approved_by, $row->rejected_by, $row->approver_id])))->pluck('nm_lengkap', 'id_user')->all();
        $log = DB::table('tr_pelaporan_petty_cash_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.id_pelaporan', $id)->orderBy('l.id')->get(['l.aksi', 'l.date', 'l.note', 'u.nm_lengkap as by_name'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'label' => self::LOG_LABEL[$l->aksi] ?? $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();
        $refill = DB::table('petty_cash_refill')->where('id_pelaporan', $id)->first(['nomor', 'status', 'paid_date']);
        $jurnal = $row->status === 'approved' ? DB::table('tr_jurnal')->where('jenis_transaksi', self::JURNAL)->whereIn('no_transaksi', array_column($pencatatan, 'no_pencatatan'))->orderBy('id')
            ->get(['no_transaksi', 'tgl_jurnal', 'coa', 'nm_coa', 'debit', 'kredit', 'keterangan'])->map(fn ($j) => (array) $j)->all() : [];

        return ['id' => (int) $row->id, 'no_pelaporan' => $row->no_pelaporan, 'id_petty_cash' => (int) $row->id_petty_cash, 'master' => $r->master, 'periode_start' => $row->periode_start,
            'periode_end' => $row->periode_end, 'grand_total' => ExpensePettyCash::plain($row->grand_total), 'status' => $row->status, 'status_label' => self::STATUS_LABEL[$row->status] ?? $row->status,
            'approver_id' => $row->approver_id === null ? null : (int) $row->approver_id, 'created_by' => (int) $row->created_by, 'nama' => $r->nama, 'created_date' => $row->created_date,
            'saldo_seharusnya' => $row->saldo_seharusnya === null ? null : ExpensePettyCash::plain($row->saldo_seharusnya), 'saldo_petty_cash' => $row->saldo_petty_cash === null ? null : ExpensePettyCash::plain($row->saldo_petty_cash),
            'selisih_saldo' => $row->selisih_saldo === null ? null : ExpensePettyCash::plain($row->selisih_saldo), 'alasan_selisih' => $row->alasan_selisih, 'alasan_reject' => $row->alasan_reject,
            'submitted_by' => $row->submitted_by, 'submitted_date' => $row->submitted_date, 'approved_by' => $row->approved_by, 'approved_date' => $row->approved_date, 'rejected_by' => $row->rejected_by,
            'rejected_date' => $row->rejected_date, 'kontrol' => self::kontrol((int) $row->id_petty_cash, $row->grand_total), 'pencatatan' => $pencatatan, 'log' => $log, 'people' => $people,
            'refill' => $refill ? ['nomor' => $refill->nomor, 'status' => $refill->status, 'paid_date' => $refill->paid_date] : null, 'jurnal' => $jurnal];
    }

    /** Pencatatan draft yang belum masuk pelaporan aktif (untuk dipilih sebagai bundel). */
    public static function ready(): Builder
    {
        return DB::table('tr_expense_petty_cash as p')->where('p.status', 'draft')->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('tr_pelaporan_petty_cash_detail as d')->whereColumn('d.id_pencatatan', 'p.id')->whereNotNull('d.aktif_key');
        });
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    /**
     * Bundel pencatatan draft menjadi pelaporan draft. Semua pencatatan harus ada, draft, belum masuk pelaporan aktif, satu master, dan satu minggu ISO; baris dikunci.
     *
     * @param  list<int|string>  $ids
     */
    public static function create(array $ids): object
    {
        $clean = [];
        foreach ($ids as $v) {
            if (! is_scalar($v) || preg_match('/^\d{1,18}$/', (string) $v) !== 1) {
                self::fail('ids', 'Daftar pencatatan tidak valid. Muat ulang halaman lalu coba lagi.');
            }
            $clean[(int) $v] = (int) $v;
        }
        $clean = array_values($clean);
        if ($clean === []) {
            self::fail('ids', 'Pilih minimal satu pencatatan.');
        }
        if (count($clean) > self::MAX_PENCATATAN) {
            self::fail('ids', 'Maksimal '.self::MAX_PENCATATAN.' pencatatan per pelaporan.');
        }

        return DB::transaction(function () use ($clean) {
            $rows = DB::table('tr_expense_petty_cash')->whereIn('id', $clean)->orderBy('id')->lockForUpdate()->get();
            if ($rows->count() !== count($clean)) {
                self::fail('ids', 'Ada pencatatan yang tidak ditemukan.');
            }
            $weeks = [];
            $total = BigDecimal::zero();
            foreach ($rows as $p) {
                if ($p->status !== 'draft') {
                    self::fail('ids', 'Pencatatan '.$p->no_pencatatan.' tidak berstatus Draft.');
                }
                if (DB::table('tr_pelaporan_petty_cash_detail')->where('id_pencatatan', $p->id)->whereNotNull('aktif_key')->lockForUpdate()->exists()) {
                    self::fail('ids', 'Pencatatan '.$p->no_pencatatan.' sudah masuk pelaporan lain.');
                }
                $d = \Illuminate\Support\Carbon::parse($p->tanggal);
                $weeks[$d->isoWeekYear.'-'.str_pad((string) $d->isoWeek, 2, '0', STR_PAD_LEFT)] = $d;
                $total = $total->plus((string) $p->grand_total);
            }
            if (count(array_unique($rows->pluck('id_petty_cash')->all())) !== 1) {
                self::fail('ids', 'Pencatatan dari master petty cash yang berbeda tidak bisa digabung dalam satu pelaporan.');
            }
            if (count($weeks) !== 1) {
                self::fail('ids', 'Semua pencatatan harus berada dalam minggu yang sama (Senin sampai Minggu).');
            }
            $masterId = (int) $rows->first()->id_petty_cash;
            $master = PettyCash::base()->where('id', $masterId)->lockForUpdate()->first() ?? self::fail('ids', 'Master petty cash sudah dihapus.');
            $monday = reset($weeks)->copy()->startOfWeek();
            $no = self::nextNumber();
            $now = now();
            $approver = (int) $master->approver > 0 ? (int) $master->approver : null;
            $id = DB::table('tr_pelaporan_petty_cash')->insertGetId(['no_pelaporan' => $no, 'id_petty_cash' => $masterId, 'periode_start' => $monday->toDateString(), 'periode_end' => $monday->copy()->endOfWeek()->toDateString(),
                'grand_total' => self::money($total), 'status' => 'draft', 'approver_id' => $approver, 'created_by' => Auth::id(), 'created_date' => $now]);
            foreach ($rows as $p) {
                DB::table('tr_pelaporan_petty_cash_detail')->insert(['id_pelaporan' => $id, 'id_pencatatan' => $p->id, 'aktif_key' => 'pc:'.$p->id]);
            }
            self::log($id, 'buat', 'Pencatatan: '.implode(', ', $rows->pluck('no_pencatatan')->all()));
            write_log('Pelaporan Petty Cash', 'Tambah', 'Buat pelaporan petty cash '.$no, ['new' => (array) DB::table('tr_pelaporan_petty_cash')->where('id', $id)->first()], 'tr_pelaporan_petty_cash', $id, $no);

            return (object) ['id' => $id, 'no_pelaporan' => $no];
        }, self::ATTEMPTS);
    }

    private static function nonNegative(mixed $v): BigDecimal
    {
        $s = is_scalar($v) && ! is_bool($v) ? trim(str_replace(',', '', (string) $v)) : '';
        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $s) !== 1) {
            self::fail('saldo_petty_cash', 'Saldo Petty Cash wajib diisi angka 0 atau lebih (maksimal 13 digit, 2 desimal).');
        }

        return self::dec($s)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Ajukan pelaporan draft (pembuat atau Superadmin): saldo seharusnya dihitung ulang server, saldo fisik dari user; selisih wajib beralasan. Pencatatan menjadi waiting.
     */
    public static function submit(int $id, array $in): object
    {
        $fisik = self::nonNegative($in['saldo_petty_cash'] ?? null);
        $alasan = is_string($in['alasan_selisih'] ?? null) ? trim($in['alasan_selisih']) : '';
        if (mb_strlen($alasan) > 500) {
            self::fail('alasan_selisih', 'Alasan selisih maksimal 500 karakter.');
        }

        return DB::transaction(function () use ($id, $fisik, $alasan) {
            $old = self::lockedRow($id);
            if (! (self::own($old) || self::superadmin())) {
                self::fail('id', 'Hanya pembuat pelaporan (atau Superadmin) yang dapat mengajukannya.');
            }
            if ($old->status !== 'draft') {
                self::fail('id', 'Pelaporan ini tidak berstatus Draft (status: '.(self::STATUS_LABEL[$old->status] ?? $old->status).').');
            }
            $pids = DB::table('tr_pelaporan_petty_cash_detail')->where('id_pelaporan', $id)->pluck('id_pencatatan')->all();
            $rows = DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->orderBy('id')->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->contains(fn ($p) => $p->status !== 'draft')) {
                self::fail('id', 'Ada pencatatan di pelaporan ini yang sudah tidak berstatus Draft.');
            }
            $grand = $rows->reduce(fn ($c, $p) => $c->plus((string) $p->grand_total), BigDecimal::zero());
            $info = ExpensePettyCash::budgetInfo((int) $old->id_petty_cash);
            $seharusnya = self::dec($info['sisa']);
            $selisih = $fisik->minus($seharusnya);
            if (! $selisih->isZero() && $alasan === '') {
                self::fail('alasan_selisih', 'Alasan wajib diisi karena saldo petty cash berbeda dari saldo seharusnya (selisih '.ExpensePettyCash::plain($selisih).').');
            }
            $now = now();
            DB::table('tr_pelaporan_petty_cash')->where('id', $id)->update(['status' => 'waiting', 'grand_total' => self::money($grand), 'saldo_seharusnya' => self::money($seharusnya),
                'saldo_petty_cash' => self::money($fisik), 'selisih_saldo' => self::money($selisih), 'alasan_selisih' => $selisih->isZero() ? null : $alasan, 'submitted_by' => Auth::id(), 'submitted_date' => $now]);
            DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->update(['status' => 'waiting', 'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::log($id, 'ajukan', 'Saldo seharusnya '.ExpensePettyCash::plain($seharusnya).', saldo petty cash '.ExpensePettyCash::plain($fisik).', selisih '.ExpensePettyCash::plain($selisih).($alasan !== '' && ! $selisih->isZero() ? '. '.$alasan : ''));
            write_log('Pelaporan Petty Cash', 'Ajukan', 'Ajukan pelaporan petty cash '.$old->no_pelaporan, ['old' => (array) $old, 'new' => (array) DB::table('tr_pelaporan_petty_cash')->where('id', $id)->first()],
                'tr_pelaporan_petty_cash', $id, $old->no_pelaporan);

            return (object) ['id' => $id, 'no_pelaporan' => $old->no_pelaporan];
        }, self::ATTEMPTS);
    }

    /** Pastikan pengguna sekarang boleh memutuskan pelaporan yang sudah dikunci. */
    private static function assertMayDecide(object $row): void
    {
        if ($row->status !== 'waiting') {
            self::fail('id', 'Pelaporan ini tidak sedang menunggu approval (status: '.(self::STATUS_LABEL[$row->status] ?? $row->status).').');
        }
        if ((int) $row->approver_id > 0 && (int) $row->approver_id !== (int) Auth::id() && ! self::superadmin()) {
            self::fail('id', 'Pelaporan ini ditujukan kepada approver lain yang ditunjuk di master petty cash.');
        }
        if (self::own($row) && ! self::superadmin()) {
            self::fail('id', 'Anda tidak dapat memutuskan pelaporan yang Anda buat sendiri.');
        }
    }

    /**
     * Setujui: jurnal beban per pencatatan ke tr_jurnal (sts=0), pencatatan approved, dokumen refill dibuat; satu transaksi, gagal di mana pun membatalkan semuanya.
     */
    public static function approve(int $id): object
    {
        return DB::transaction(function () use ($id) {
            $old = self::lockedRow($id);
            self::assertMayDecide($old);
            $master = DB::table('ms_petty_cash')->where('id', $old->id_petty_cash)->first() ?? self::fail('id', 'Master petty cash tidak ditemukan.');
            $pids = DB::table('tr_pelaporan_petty_cash_detail')->where('id_pelaporan', $id)->pluck('id_pencatatan')->all();
            $rows = DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->orderBy('id')->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->contains(fn ($p) => $p->status !== 'waiting')) {
                self::fail('id', 'Ada pencatatan di pelaporan ini yang sudah tidak berstatus Waiting Approval.');
            }
            $kas = trim((string) $master->coa_petty_cash) !== '' ? trim((string) $master->coa_petty_cash) : self::KAS_KECIL;
            $codes = array_values(array_unique(array_merge([$kas], DB::table('tr_expense_petty_cash_detail')->whereIn('id_pencatatan', $pids)->pluck('coa_code')->all())));
            $names = PettyCash::coaNames($codes);
            foreach ($codes as $c) {
                if (! isset($names[$c])) {
                    self::fail('coa', 'COA '.$c.' belum tersedia di Master COA GL, jurnal tidak dapat dibentuk.');
                }
            }
            $now = now();
            $grand = BigDecimal::zero();
            foreach ($rows as $p) {
                $lines = DB::table('tr_expense_petty_cash_detail')->where('id_pencatatan', $p->id)->orderBy('urutan')->orderBy('id')->get();
                $debit = BigDecimal::zero();
                foreach ($lines as $l) {
                    DB::table('tr_jurnal')->insert(['tgl_jurnal' => $p->tanggal, 'coa' => $l->coa_code, 'nm_coa' => mb_substr((string) $names[$l->coa_code], 0, 150), 'keterangan' => mb_substr($p->no_pencatatan.' - '.$l->pengeluaran, 0, 255),
                        'debit' => self::money(self::dec($l->total)), 'kredit' => '0.00', 'sts' => '0', 'no_transaksi' => $p->no_pencatatan, 'jenis_transaksi' => self::JURNAL, 'created_by' => (string) Auth::id(), 'created_date' => $now]);
                    $debit = $debit->plus((string) $l->total);
                }
                if (! $debit->isEqualTo((string) $p->grand_total) || ! $debit->isPositive()) {
                    self::fail('id', 'Total baris pencatatan '.$p->no_pencatatan.' tidak sama dengan grand total; jurnal tidak seimbang.');
                }
                DB::table('tr_jurnal')->insert(['tgl_jurnal' => $p->tanggal, 'coa' => $kas, 'nm_coa' => mb_substr((string) $names[$kas], 0, 150), 'keterangan' => mb_substr($p->no_pencatatan.' - Kas Kecil '.$master->nama, 0, 255),
                    'debit' => '0.00', 'kredit' => self::money($debit), 'sts' => '0', 'no_transaksi' => $p->no_pencatatan, 'jenis_transaksi' => self::JURNAL, 'created_by' => (string) Auth::id(), 'created_date' => $now]);
                $grand = $grand->plus($debit);
            }
            DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->update(['status' => 'approved', 'updated_by' => Auth::id(), 'updated_date' => $now]);
            DB::table('tr_pelaporan_petty_cash')->where('id', $id)->where('status', 'waiting')->update(['status' => 'approved', 'grand_total' => self::money($grand), 'approved_by' => Auth::id(), 'approved_date' => $now]);
            $refill = self::nextRefill();
            DB::table('petty_cash_refill')->insert(['nomor' => $refill, 'id_pelaporan' => $id, 'id_petty_cash' => $old->id_petty_cash, 'total' => self::money($grand), 'status' => 'disetujui', 'tanggal' => $now->toDateString(),
                'request_by' => $old->created_by, 'created_by' => Auth::id(), 'created_date' => $now]);
            self::log($id, 'setuju', 'Refill '.$refill.', jurnal '.count($rows).' pencatatan');
            write_log('Approval Petty Cash', 'Approve', 'Setujui pelaporan petty cash '.$old->no_pelaporan, ['old' => (array) $old, 'new' => (array) DB::table('tr_pelaporan_petty_cash')->where('id', $id)->first(), 'refill' => $refill],
                'tr_pelaporan_petty_cash', $id, $old->no_pelaporan);

            return (object) ['id' => $id, 'no_pelaporan' => $old->no_pelaporan, 'refill' => $refill];
        }, self::ATTEMPTS);
    }

    /** Tolak: alasan 10-500 karakter; pelaporan reject (terminal), pencatatan kembali draft dan bisa dibundel ulang. */
    public static function reject(int $id, mixed $alasan): object
    {
        $alasan = is_string($alasan) ? trim($alasan) : '';
        if (mb_strlen($alasan) < 10 || mb_strlen($alasan) > 500) {
            self::fail('alasan', 'Alasan penolakan wajib diisi 10 sampai 500 karakter.');
        }

        return DB::transaction(function () use ($id, $alasan) {
            $old = self::lockedRow($id);
            self::assertMayDecide($old);
            $pids = DB::table('tr_pelaporan_petty_cash_detail')->where('id_pelaporan', $id)->pluck('id_pencatatan')->all();
            DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->orderBy('id')->lockForUpdate()->get();
            $now = now();
            DB::table('tr_pelaporan_petty_cash_detail')->where('id_pelaporan', $id)->update(['aktif_key' => null]);
            DB::table('tr_expense_petty_cash')->whereIn('id', $pids)->update(['status' => 'draft', 'updated_by' => Auth::id(), 'updated_date' => $now]);
            DB::table('tr_pelaporan_petty_cash')->where('id', $id)->where('status', 'waiting')->update(['status' => 'reject', 'alasan_reject' => $alasan, 'rejected_by' => Auth::id(), 'rejected_date' => $now]);
            self::log($id, 'tolak', $alasan);
            write_log('Approval Petty Cash', 'Reject', 'Tolak pelaporan petty cash '.$old->no_pelaporan, ['old' => (array) $old, 'alasan' => $alasan], 'tr_pelaporan_petty_cash', $id, $old->no_pelaporan);

            return (object) ['id' => $id, 'no_pelaporan' => $old->no_pelaporan];
        }, self::ATTEMPTS);
    }
}
