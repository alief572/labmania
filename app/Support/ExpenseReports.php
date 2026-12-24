<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Expense Report Kasbon (fr-nfr-expense-report.md). Pertanggungjawaban kasbon Paid: realisasi per item + bukti nota, approval 1 tingkat Finance,
 * pengembalian lebih kasbon (diverifikasi Finance), reimburse lebih expense (ditandai dibayar Finance). Total, selisih, dan tipe dihitung server.
 */
class ExpenseReports
{
    public const LABEL = ['menunggu' => 'Menunggu Approval Finance', 'ditolak' => 'Ditolak', 'menunggu_pengembalian' => 'Menunggu Pengembalian',
        'menunggu_verifikasi' => 'Menunggu Verifikasi', 'menunggu_reimburse' => 'Menunggu Dibayar', 'selesai' => 'Disetujui'];

    /** Status setelah laporan disetujui Finance: Aktual budget memakai realisasi (ER-FR-13). */
    public const APPROVED = ['menunggu_pengembalian', 'menunggu_verifikasi', 'menunggu_reimburse', 'selesai'];

    /** Semua laporan terlihat oleh Finance (hak approval/verifikasi/manage), Manajemen, Admin, dan Superadmin; pemohon hanya miliknya (ER-FR-15). */
    public static function privileged(): bool
    {
        $user = Auth::user();

        return $user && (Permissions::superadmin($user) || Expenses::role('Admin') || Expenses::role('Direktur')
            || Permissions::allows($user, 'approval_expense_report', 'Approve') || Permissions::allows($user, 'verifikasi_pengembalian_kasbon', 'Manage')
            || Permissions::allows($user, 'expense_report', 'Manage'));
    }

    public static function scope($query, string $alias = 'r'): void
    {
        if (! self::privileged()) {
            $query->where($alias.'.request_by', Auth::id());
        }
    }

    public static function find(int $id): object
    {
        $r = DB::table('expense_report')->where('id', $id)->first() ?? abort(404);
        abort_unless(self::privileged() || (int) $r->request_by === (int) Auth::id(), 403);

        return $r;
    }

    /** Hak menu apa pun di keluarga Expense Report cukup untuk membuka halaman Lihat/unduh bukti; hak data diperiksa terpisah. */
    public static function authorizeView(): void
    {
        $user = Auth::user();
        abort_unless($user && (Permissions::allows($user, 'expense_report', 'View') || Permissions::allows($user, 'approval_expense_report', 'View')
            || Permissions::allows($user, 'verifikasi_pengembalian_kasbon', 'View')), 403);
    }

    private static function round(BigDecimal|string|int|float $v): string
    {
        return (string) BigDecimal::of((string) $v)->toScale(0, RoundingMode::HalfUp);
    }

    public static function kasbon(int $pengajuanId, bool $lock = false): object
    {
        $k = DB::table('pengajuan_biaya')->where('id', $pengajuanId)->when($lock, fn ($q) => $q->lockForUpdate())->first() ?? abort(404);
        // ER-NFR-01: hanya Kasbon yang sudah Paid; Direct Payment tidak pernah.
        if ($k->jenis !== 'kasbon' || $k->status !== 'paid') {
            throw ValidationException::withMessages(['pengajuan' => 'Expense Report hanya untuk Kasbon yang sudah Paid.']);
        }

        return $k;
    }

    /** Hak membuat atau merevisi: pengaju kasbon (Superadmin juga) dengan hak Add Expense Report. */
    public static function authorizeAuthor(object $kasbon): void
    {
        Gate::authorize('menu', ['expense_report', 'Add']);
        abort_unless((int) $kasbon->request_by === (int) Auth::id() || Permissions::superadmin(Auth::user()), 403, 'Hanya pengaju kasbon yang dapat membuat Expense Report.');
    }

    /** @return list<array<string, mixed>> */
    public static function details(int $reportId): array
    {
        return DB::table('expense_report_detail as d')->where('d.id_expense_report', $reportId)->orderBy('d.id')->get()->map(function ($d) {
            $d->nota = DB::table('expense_report_lampiran')->where('id_expense_report_detail', $d->id)->where('jenis', 'nota')->orderBy('id')->get(['id', 'nama_file'])->all();

            return (array) $d;
        })->all();
    }

    /** Kolom pajak sudah dimigrasi; sebelum itu isian PPN/PPh ditolak. */
    public static function pajakSiap(): bool
    {
        return Schema::hasColumn('expense_report', 'ppn');
    }

    /** Hitung total, selisih, dan tipe dari baris realisasi; semua dalam rupiah utuh sesuai ERD (DECIMAL 18,0). PPN ikut memakai kasbon. */
    public static function totals(array $rows, BigDecimal|string $ppn = '0'): array
    {
        $kasbon = BigDecimal::zero();
        $real = BigDecimal::zero();
        foreach ($rows as $r) {
            $kasbon = $kasbon->plus($r['total_kasbon']);
            $real = $real->plus($r['total']);
        }
        $diff = $kasbon->minus($real)->minus($ppn);

        return ['total_kasbon' => (string) $kasbon, 'total_realisasi' => (string) $real, 'selisih' => (string) $diff,
            'tipe' => $diff->isPositive() ? 'lebih_kasbon' : ($diff->isNegative() ? 'lebih_expense' : 'balance')];
    }

    /**
     * Simpan Expense Report baru, atau revisi laporan Ditolak milik sendiri (nomor sama, approval dari awal).
     *
     * @param  array{keterangan: string, alasan_selisih?: ?string, items: list<array{id: int|string, qty: string, harga: string, keterangan?: ?string}>}  $input
     * @param  array<int, list<array{path: string, name: string}>>  $nota  berkas baru per id_pengajuan_detail; menggantikan nota lama item itu
     * @return array{id: int, replaced: list<array{path: string}>}
     */
    public static function save(int $pengajuanId, array $input, array $nota = []): array
    {
        return Sales::transaction(function () use ($pengajuanId, $input, $nota) {
            $kasbon = self::kasbon($pengajuanId, true);
            self::authorizeAuthor($kasbon);
            Sales::program((int) $kasbon->id_penjualan, true);
            $existing = DB::table('expense_report')->where('id_pengajuan', $pengajuanId)->lockForUpdate()->first();
            if ($existing && $existing->status !== 'ditolak') {
                throw ValidationException::withMessages(['pengajuan' => 'Kasbon ini sudah punya Expense Report; hanya laporan Ditolak yang dapat direvisi.']);
            }
            $pagu = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $pengajuanId)->orderBy('id')->get()->keyBy('id');
            $given = [];
            foreach ($input['items'] as $i) {
                $id = (int) $i['id'];
                if (! $pagu->has($id) || isset($given[$id])) {
                    throw ValidationException::withMessages(['items' => 'Item tidak termasuk kasbon ini.']);
                }
                $given[$id] = $i;
            }
            $oldRows = $existing ? DB::table('expense_report_detail')->where('id_expense_report', $existing->id)->get()->keyBy('id_pengajuan_detail') : collect();
            $rows = [];
            $missing = [];
            foreach ($pagu as $id => $p) {
                $i = $given[$id] ?? ['qty' => '0', 'harga' => '0', 'keterangan' => null];
                $qty = BigDecimal::of((string) $i['qty'])->toScale(2, RoundingMode::HalfUp);
                $price = BigDecimal::of((string) $i['harga'])->toScale(0, RoundingMode::HalfUp);
                $total = self::round($qty->multipliedBy($price));
                $hasNota = isset($nota[$id]) || ($oldRows->has($id) && DB::table('expense_report_lampiran')->where('id_expense_report_detail', $oldRows[$id]->id)->where('jenis', 'nota')->exists());
                if (BigDecimal::of($total)->isGreaterThan(0) && ! $hasNota) {
                    $missing[] = $p->item;
                }
                $rows[$id] = ['id_pengajuan_detail' => $id, 'item' => $p->item, 'qty_kasbon' => $p->qty, 'harga_kasbon' => self::round($p->harga), 'total_kasbon' => self::round($p->total),
                    'qty' => (string) $qty, 'harga' => (string) $price, 'total' => $total, 'keterangan' => ($i['keterangan'] ?? '') !== '' ? mb_substr((string) $i['keterangan'], 0, 300) : null];
                if (self::pajakSiap()) {
                    $rows[$id] += ['tanggal' => ($i['tanggal'] ?? null) ?: today()->toDateString(), 'kena_pph' => filter_var($i['kena_pph'] ?? false, FILTER_VALIDATE_BOOLEAN), 'nilai_pph' => '0'];
                }
            }
            $pajak = ExpensePajak::baca($input);
            if (($pajak['ppn']->isPositive() || $pajak['pph']->isPositive()) && ! self::pajakSiap()) {
                throw ValidationException::withMessages(['ppn' => 'PPN dan PPh belum bisa disimpan: migrasi database belum dijalankan.']);
            }
            $totals = self::totals($rows, $pajak['ppn']->toScale(0, RoundingMode::HalfUp));
            if (BigDecimal::of($totals['total_realisasi'])->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(['items' => 'Total realisasi harus lebih dari 0.']);
            }
            if ($missing) {
                throw ValidationException::withMessages(['bukti' => 'Bukti nota wajib untuk setiap item yang direalisasikan. Belum ada: '.implode(', ', $missing).'.']);
            }
            if (self::pajakSiap()) {
                if ($pajak['pph']->isGreaterThan($totals['total_realisasi'])) {
                    throw ValidationException::withMessages(['pph' => 'PPh tidak boleh lebih besar dari total realisasi.']);
                }
                $ids = array_keys($rows);
                $bagi = ExpensePajak::alokasi(array_column($rows, 'total'), array_column($rows, 'kena_pph'), $pajak['pph']->toScale(0, RoundingMode::HalfUp), 0);
                foreach ($ids as $n => $id) {
                    $rows[$id]['nilai_pph'] = $bagi[$n];
                }
            }
            $reason = trim((string) ($input['alasan_selisih'] ?? ''));
            $head = ['tanggal' => today()->toDateString(), 'keterangan' => trim($input['keterangan']), 'alasan_selisih' => $reason !== '' ? $reason : null] + $totals
                + ['status' => 'menunggu', 'approved_by' => null, 'approved_date' => null, 'alasan_tolak' => null];
            if (self::pajakSiap()) {
                $head += ['ppn' => self::round($pajak['ppn']), 'pph' => self::round($pajak['pph']), 'pph_jenis' => $pajak['jenis']];
                foreach (['bank', 'no_rekening', 'nama_rekening'] as $k) {
                    $head[$k] = trim((string) ($input[$k] ?? ($existing->{$k} ?? $kasbon->{$k} ?? ''))) ?: null;
                }
            }
            $replaced = [];
            if ($existing) {
                DB::table('expense_report')->where('id', $existing->id)->update($head + ['updated_by' => Auth::id(), 'updated_date' => now()]);
                $reportId = (int) $existing->id;
            } else {
                $reportId = DB::table('expense_report')->insertGetId($head + ['nomor' => Sales::number('expense_report', 'LMI/ER/'.now()->format('m/y')), 'id_pengajuan' => $pengajuanId,
                    'request_by' => $kasbon->request_by, ...Invoice::audit()]);
            }
            foreach ($rows as $id => $row) {
                if ($oldRows->has($id)) {
                    DB::table('expense_report_detail')->where('id', $oldRows[$id]->id)->update($row + ['updated_by' => Auth::id(), 'updated_date' => now()]);
                    $detailId = (int) $oldRows[$id]->id;
                } else {
                    $detailId = DB::table('expense_report_detail')->insertGetId(['id_expense_report' => $reportId] + $row + Invoice::audit());
                }
                if (isset($nota[$id])) {
                    foreach (DB::table('expense_report_lampiran')->where('id_expense_report_detail', $detailId)->where('jenis', 'nota')->get() as $old) {
                        $replaced[] = ['path' => $old->file_path];
                        DB::table('expense_report_lampiran')->where('id', $old->id)->delete();
                    }
                    foreach ($nota[$id] as $file) {
                        DB::table('expense_report_lampiran')->insert(['id_expense_report' => $reportId, 'id_expense_report_detail' => $detailId, 'jenis' => 'nota',
                            'nama_file' => $file['name'], 'file_path' => $file['path'], ...Invoice::audit()]);
                    }
                }
            }
            $number = DB::table('expense_report')->where('id', $reportId)->value('nomor');
            self::history($reportId, $existing ? 'revisi' : 'ajukan', $reason !== '' ? $reason : null);
            write_log('Pengajuan Biaya', $existing ? 'Revisi' : 'Ajukan', ($existing ? 'Revisi Expense Report ' : 'Ajukan Expense Report ').$number, ['sub_module' => 'Expense Report',
                'new' => $head + ['nomor' => $number], 'detail_changes' => ['Item' => ['old' => [], 'new' => array_values($rows)]]], 'expense_report', $reportId, $number);

            return ['id' => $reportId, 'replaced' => $replaced];
        });
    }

    private static function history(int $id, string $action, ?string $note = null): void
    {
        DB::table('expense_report_riwayat')->insert(['id_expense_report' => $id, 'aksi' => $action, 'catatan' => $note, 'oleh' => Auth::id(), 'waktu' => now()]);
    }

    /** @param  callable(object): array{0: array<string, mixed>, 1: ?string}  $step  mengembalikan [kolom baru, catatan riwayat] */
    private static function move(int $id, array $allowedFrom, callable $step, string $action, string $logAction): void
    {
        Sales::transaction(function () use ($id, $allowedFrom, $step, $action, $logAction) {
            $old = DB::table('expense_report')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            // ER-NFR-02: transisi hanya sesuai tabel status.
            if (! in_array($old->status, $allowedFrom, true)) {
                throw ValidationException::withMessages(['expense_report' => 'Status Expense Report tidak dapat diproses ulang.']);
            }
            [$new, $note] = $step($old);
            DB::table('expense_report')->where('id', $id)->update($new + ['updated_by' => Auth::id(), 'updated_date' => now()]);
            self::history($id, $action, $note);
            write_log('Pengajuan Biaya', $logAction, $logAction.' Expense Report '.$old->nomor, ['sub_module' => 'Expense Report', 'old' => (array) $old, 'new' => array_merge((array) $old, $new), 'catatan' => $note],
                'expense_report', $id, $old->nomor);
        });
    }

    /** Pemohon tidak memutuskan laporannya sendiri (mockup erMine), kecuali superadmin yang bertindak seperti Finance (permintaan user 05-12-2026). */
    public static function mayDecideOwn(int $requestBy): bool
    {
        return $requestBy !== (int) Auth::id() || Permissions::superadmin(Auth::user());
    }

    /** Approve (Finance, 1 tingkat): Lebih Kasbon -> Menunggu Pengembalian; Lebih Expense -> Menunggu Dibayar; Balance -> Selesai. */
    public static function approve(int $id): void
    {
        Gate::authorize('menu', ['approval_expense_report', 'Approve']);
        self::move($id, ['menunggu'], function ($r) {
            abort_unless(self::mayDecideOwn((int) $r->request_by), 403, 'Tidak boleh menyetujui Expense Report sendiri.');
            $status = ['lebih_kasbon' => 'menunggu_pengembalian', 'lebih_expense' => 'menunggu_reimburse', 'balance' => 'selesai'][$r->tipe];

            return [['status' => $status, 'approved_by' => Auth::id(), 'approved_date' => now(), 'alasan_tolak' => null], null];
        }, 'setujui', 'Setujui');
    }

    public static function reject(int $id, string $reason): void
    {
        Gate::authorize('menu', ['approval_expense_report', 'Approve']);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['alasan_tolak' => 'Alasan penolakan wajib diisi.']);
        }
        self::move($id, ['menunggu'], function ($r) use ($reason) {
            abort_unless(self::mayDecideOwn((int) $r->request_by), 403, 'Tidak boleh menolak Expense Report sendiri.');

            return [['status' => 'ditolak', 'approved_by' => Auth::id(), 'approved_date' => now(), 'alasan_tolak' => $reason], $reason];
        }, 'tolak', 'Tolak');
    }

    /** Pemohon mengirim bukti transfer pengembalian lebih kasbon; nominal selalu sebesar yang harus dikembalikan (ER-FR-09). */
    public static function sendReturn(int $id, array $input, array $files): void
    {
        Gate::authorize('menu', ['expense_report', 'View']);
        Sales::transaction(function () use ($id, $input, $files) {
            $old = DB::table('expense_report')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless((int) $old->request_by === (int) Auth::id() || Permissions::superadmin(Auth::user()), 403, 'Hanya pemohon yang dapat mengirim bukti pengembalian.');
            if ($old->status !== 'menunggu_pengembalian' || $old->tipe !== 'lebih_kasbon') {
                throw ValidationException::withMessages(['expense_report' => 'Laporan ini tidak sedang menunggu pengembalian kasbon.']);
            }
            $date = $input['kembali_tanggal'];
            if ($date > today()->toDateString()) {
                throw ValidationException::withMessages(['kembali_tanggal' => 'Tanggal transfer tidak boleh di masa depan.']);
            }
            $new = ['status' => 'menunggu_verifikasi', 'kembali_bank' => trim($input['kembali_bank']), 'kembali_tanggal' => $date, 'kembali_upload_date' => now(), 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('expense_report')->where('id', $id)->update($new);
            foreach ($files as $file) {
                DB::table('expense_report_lampiran')->insert(['id_expense_report' => $id, 'id_expense_report_detail' => null, 'jenis' => 'bukti_pengembalian', 'nama_file' => $file['name'], 'file_path' => $file['path'], ...Invoice::audit()]);
            }
            self::history($id, 'kirim_bukti');
            write_log('Pengajuan Biaya', 'Kirim Bukti', 'Kirim bukti pengembalian kasbon '.$old->nomor, ['sub_module' => 'Expense Report', 'old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'expense_report', $id, $old->nomor);
        });
    }

    /** Verifikasi Finance atas pengembalian: semua checklist wajib dicentang; ditolak dengan catatan wajib -> Perlu Upload lagi. */
    public static function verify(int $id, bool $checklist, ?string $note): void
    {
        Gate::authorize('menu', ['verifikasi_pengembalian_kasbon', 'Manage']);
        if (! $checklist) {
            throw ValidationException::withMessages(['checklist' => 'Semua checklist verifikasi harus dicentang.']);
        }
        self::move($id, ['menunggu_verifikasi'], fn ($r) => [['status' => 'selesai', 'verified_by' => Auth::id(), 'verified_date' => now(), 'catatan_verifikasi' => trim((string) $note) ?: null], trim((string) $note) ?: null],
            'verifikasi', 'Verifikasi');
    }

    public static function rejectReturn(int $id, string $note): void
    {
        Gate::authorize('menu', ['verifikasi_pengembalian_kasbon', 'Manage']);
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['catatan' => 'Catatan Finance wajib diisi bila bukti ditolak.']);
        }
        self::move($id, ['menunggu_verifikasi'], fn ($r) => [['status' => 'menunggu_pengembalian', 'verified_by' => Auth::id(), 'verified_date' => now(), 'catatan_verifikasi' => $note], $note],
            'tolak_verifikasi', 'Tolak Verifikasi');
    }

    /** Finance menandai lebih expense sudah dibayar ke rekening kasbon pemohon (sementara sampai menu payment ada). */
    public static function reimburse(int $id, string $date, ?string $note): void
    {
        Gate::authorize('menu', ['expense_report', 'Manage']);
        self::move($id, ['menunggu_reimburse'], function ($r) use ($date, $note) {
            if ($date > today()->toDateString() || $date < substr((string) $r->approved_date, 0, 10)) {
                throw ValidationException::withMessages(['reimburse_date' => 'Tanggal bayar di luar rentang tanggal approval sampai hari ini.']);
            }

            return [['status' => 'selesai', 'reimburse_by' => Auth::id(), 'reimburse_date' => $date, 'reimburse_keterangan' => trim((string) $note) ?: null], trim((string) $note) ?: null];
        }, 'reimburse', 'Tandai Dibayar');
    }

    /**
     * Akun jurnal laporan program. Item: COA Master Rate; bila kosong (biaya manual di luar master) akun kasbon, lalu COA cadangan.
     * Akun kasbon = akun yang dipilih kasir saat kasbon dibayar. Kode Master Rate dipakai apa adanya walau belum ada di GL, supaya terlihat dan bisa dibetulkan.
     *
     * @return array{items: array<int, array{coa: string, akun: string}>, piutang_kasbon: array{coa: string, akun: string}, uang_muka_kasbon: array{coa: string, akun: string}, hutang_reimburse: array{coa: string, akun: string}, company: string}
     */
    public static function accounts(object $kasbon): array
    {
        $rate = DB::table('pengajuan_biaya_detail as d')
            ->leftJoin('penjualan_program_biaya as b', 'b.id', '=', 'd.id_penjualan_biaya')
            ->leftJoin('ms_rate as r', 'r.id', '=', 'b.id_rate')
            ->where('d.id_pengajuan', $kasbon->id)->orderBy('d.id')->pluck('r.coa', 'd.id')->map(fn ($c) => trim((string) $c))->all();

        $bayar = Schema::hasTable('rp_payment_dokumen') ? trim((string) DB::table('rp_payment_dokumen as p')->join('rp_pengajuan_detail as d', 'd.id', '=', 'p.id_rp_pengajuan_detail')
            ->where('d.id_pengajuan_biaya', $kasbon->id)->orderByDesc('p.id_payment')->value('p.coa_beban')) : '';
        $akunKasbon = $bayar ?: ((Schema::hasTable('coa_expense') ? CoaExpense::numbers('Kasbon')[0] ?? null : null) ?? (string) config('labmania.payment.coa.piutang_kasbon', '1103-01-14'));
        $cadangan = (string) config('labmania.expense_coa_cadangan', '1304-01-01');
        $piutang = (string) config('labmania.payment.coa.piutang_kasbon', '1103-01-14');
        $hutang = (string) config('labmania.payment.coa.hutang_reimburse', '9999-99-99');

        $codes = array_values(array_unique(array_filter([...array_values($rate), $akunKasbon, $cadangan, $piutang, $hutang])));
        try {
            $names = Coa::query()->whereIn('no_perkiraan', $codes)->pluck('nama', 'no_perkiraan')->all();
        } catch (QueryException $e) {
            report($e); // GL mati: jurnal tampilan tetap dibuka, hanya tanpa nama akun.
            $names = [];
        }
        $akun = fn (string $coa, ?string $fallback = null) => ['coa' => $coa, 'akun' => (string) ($names[$coa] ?? $fallback ?? 'COA belum ada di GL')];
        $pengganti = isset($names[$akunKasbon]) ? $akunKasbon : $cadangan;

        return ['items' => array_map(fn ($c) => $akun($c !== '' ? $c : $pengganti), $rate),
            'piutang_kasbon' => $akun($piutang, 'Piutang Kelebihan Kasbon'), 'uang_muka_kasbon' => $akun($akunKasbon, 'Uang Muka Kasbon'),
            'hutang_reimburse' => $akun($hutang, 'Hutang Reimburse Expense'), 'company' => (string) config('labmania.expense_coa.company')];
    }

    /**
     * Jurnal tampilan (ER-FR-12), bukan data tersimpan. Akun dari accounts(); rekening bank pengembalian masih placeholder (Q-ER-06).
     *
     * @return array{expense: list<array<string, mixed>>, pengembalian: list<array<string, mixed>>, status: string, status_pengembalian: string}
     */
    public static function journal(object $report, object $kasbon): array
    {
        $coa = self::accounts($kasbon);
        $company = $coa['company'];
        $date = $report->approved_date ? substr((string) $report->approved_date, 0, 10) : today()->toDateString();
        $baris = fn (array $a, string $desc, string $side, string $amount) => ['tanggal' => $date, 'coa' => $a['coa'], 'company' => $company,
            'akun' => $a['akun'], 'deskripsi' => $desc, 'debit' => $side === 'd' ? $amount : '0', 'kredit' => $side === 'k' ? $amount : '0'];
        $line = fn (string $key, string $desc, string $side, string $amount) => $baris($coa[$key], $desc, $side, $amount);
        $diff = BigDecimal::of((string) $report->selisih);
        $ppn = BigDecimal::of((string) ($report->ppn ?? 0));
        $pph = BigDecimal::of((string) ($report->pph ?? 0));
        $jenis = (string) ($report->pph_jenis ?? '23');
        $pajak = fn (string $akunCoa, string $akun, string $desc, string $side, string $amount) => ['tanggal' => $date, 'coa' => $akunCoa, 'company' => $company, 'akun' => $akun, 'deskripsi' => $desc,
            'debit' => $side === 'd' ? $amount : '0', 'kredit' => $side === 'k' ? $amount : '0'];
        // Satu baris debit per akun; PPh yang dialokasikan ke item ikut menambah biayanya.
        $biaya = [];
        foreach (DB::table('expense_report_detail')->where('id_expense_report', $report->id)->orderBy('id')->get() as $d) {
            $amount = BigDecimal::of((string) $d->total)->plus((string) ($d->nilai_pph ?? 0));
            if (! $amount->isPositive()) {
                continue;
            }
            $a = $coa['items'][(int) $d->id_pengajuan_detail];
            $biaya[$a['coa']] ??= ['akun' => $a, 'total' => BigDecimal::zero(), 'items' => []];
            $biaya[$a['coa']]['total'] = $biaya[$a['coa']]['total']->plus($amount);
            $biaya[$a['coa']]['items'][] = $d->item;
        }
        $expense = array_values(array_map(fn ($g) => $baris($g['akun'], mb_substr(implode(', ', $g['items']), 0, 150).' ('.$report->nomor.')', 'd', self::round($g['total'])), $biaya));
        if ($ppn->isPositive()) {
            $expense[] = $pajak(ExpensePajak::coaPpn(), 'PPN', 'PPN '.$report->nomor, 'd', self::round($ppn));
        }
        if ($pph->isPositive()) {
            $expense[] = $pajak(ExpensePajak::coaPph($jenis), 'Hutang PPh '.$jenis, 'PPh '.$jenis.' (dipotong) '.$report->nomor, 'k', self::round($pph));
        }
        if ($diff->isPositive()) {
            $expense[] = $line('piutang_kasbon', 'Kelebihan kasbon '.$report->nomor, 'd', (string) $diff);
        }
        $expense[] = $line('uang_muka_kasbon', 'Pelunasan kasbon '.$kasbon->nomor, 'k', self::round($report->total_kasbon));
        if ($diff->isNegative()) {
            $expense[] = $line('hutang_reimburse', 'Hutang reimburse '.$report->nomor, 'k', (string) $diff->abs());
        }
        $return = [];
        if ($diff->isPositive()) {
            $bank = collect(config('labmania.expense_bank'))->firstWhere('akun', $report->kembali_bank);
            $rekening = config('labmania.expense_coa.bank');
            $return = [$baris(['coa' => $bank['coa'] ?? $rekening['coa'], 'akun' => $report->kembali_bank ?: $rekening['akun']], 'Pengembalian kelebihan kasbon '.$kasbon->nomor, 'd', (string) $diff),
                $line('piutang_kasbon', 'Pelunasan piutang kelebihan kasbon ('.$kasbon->nomor.')', 'k', (string) $diff)];
        }

        return ['expense' => $expense, 'pengembalian' => $return, 'status' => in_array($report->status, self::APPROVED, true) ? 'Posted' : 'Preview',
            'status_pengembalian' => $report->status === 'selesai' && $report->verified_by ? 'Posted' : 'Draft'];
    }
}
