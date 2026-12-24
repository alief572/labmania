<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pengembalian lebih kasbon Expense Report Kasbon PR (fr-nfr-expense-satu-pintu.md ESP-FR-21 sampai ESP-FR-23; acuan Sendigs modul expense).
 * Pemohon mengirim bukti transfer ke rekening Master Bank, Finance memverifikasi, lalu jurnal Dr bank, Cr akun kasbon sebesar yang ditransfer.
 */
class ExpenseLapReturn
{
    public const SUB = ['perlu', 'verif', 'selesai'];

    public const VERIFY_MENU = 'verifikasi_pengembalian_kasbon';

    public const JENIS_JURNAL = 'Pengembalian Kasbon';

    private const STATUS = ['perlu' => null, 'verif' => 'menunggu_verifikasi', 'selesai' => 'selesai'];

    /** Fitur baru aktif setelah migrasi 2027_01_21_090000 dijalankan. */
    public static function ready(): bool
    {
        return Schema::hasColumn('expense_lap', 'kembali_status');
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Expense Report disetujui yang menyisakan kasbon. */
    public static function query(string $sub): Builder
    {
        $q = ExpenseLap::listQuery()->where('e.jenis', 'kasbon')->where('e.phase', 'disetujui')->where('e.selisih', '>', 0);
        if (! self::ready()) {
            return $q->whereRaw('1 = 0');
        }

        return self::STATUS[$sub] === null ? $q->whereNull('e.kembali_status') : $q->where('e.kembali_status', self::STATUS[$sub]);
    }

    public static function mayVerify(object|array $row): bool
    {
        $status = is_array($row) ? $row['kembali_status'] : $row->kembali_status;

        return $status === 'menunggu_verifikasi' && Gate::allows('menu', [self::VERIFY_MENU, 'Manage']) && (! ExpenseLap::own($row) || ExpenseLap::superadmin());
    }

    public static function maySend(object|array $row): bool
    {
        $get = fn (string $k) => is_array($row) ? $row[$k] : $row->{$k};

        return self::ready() && $get('jenis') === 'kasbon' && $get('phase') === 'disetujui' && BigDecimal::of((string) $get('selisih'))->isPositive() && $get('kembali_status') === null
            && (ExpenseLap::own($row) || ExpenseLap::superadmin()) && Gate::allows('menu', ['expense_lap', 'View']);
    }

    /** Rekening perusahaan dari Master Bank yang punya akun COA. @return list<array{id:int,label:string,coa:string}> */
    public static function banks(): array
    {
        if (! Schema::hasTable('ms_bank')) {
            return [];
        }

        return DB::table('ms_bank as b')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')->where('b.deleted', '0')->whereNotNull('b.coa_bank')->where('b.coa_bank', '<>', '')
            ->orderBy('b.id')->get(['b.id', 'b.rekening', 'b.nama', 'b.coa_bank', 'l.nama_bank'])
            ->map(fn ($b) => ['id' => (int) $b->id, 'label' => trim(implode(' · ', array_filter([$b->nama_bank, $b->rekening, $b->nama]))), 'coa' => (string) $b->coa_bank])->all();
    }

    /** Akun kasbon: sama dengan akun yang didebit saat kasbon dibayar (RpSources::debitLines) [ESP-16]. */
    public static function cashAdvanceAccount(int $idKasbon): array
    {
        $k = DB::table('kasbon_pr')->where('id', $idKasbon)->first(['coa', 'nm_coa']);
        $coa = trim((string) ($k->coa ?? ''));

        return $coa !== '' ? ['coa' => $coa, 'nama' => (string) $k->nm_coa] : ['coa' => (string) config('labmania.payment.coa.piutang_kasbon', '1103-01-14'), 'nama' => 'Akun Kasbon'];
    }

    /** @param  list<array{path:string,name:string}>  $files  sudah disimpan pemanggil; dibuang pemanggil bila gagal */
    public static function send(int $id, int $idBank, string $date, string $amount, array $files): string
    {
        return DB::transaction(function () use ($id, $idBank, $date, $amount, $files) {
            $old = DB::table('expense_lap')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless(ExpenseLap::own($old) || ExpenseLap::superadmin(), 403, 'Hanya pemohon yang dapat mengirim bukti pengembalian.');
            if (! self::maySend($old)) {
                self::fail('kembali', 'Laporan ini tidak sedang menunggu pengembalian kasbon.');
            }
            $bank = collect(self::banks())->firstWhere('id', $idBank) ?? self::fail('id_bank', 'Bank tujuan transfer tidak ada di Master Bank.');
            if ($date > today()->toDateString()) {
                self::fail('tanggal', 'Tanggal transfer tidak boleh di masa depan.');
            }
            $value = BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
            if (! $value->isPositive()) {
                self::fail('nominal', 'Nominal transfer harus lebih dari 0.');
            }
            $now = now();
            DB::table('expense_lap')->where('id', $id)->update(['kembali_status' => 'menunggu_verifikasi', 'kembali_id_bank' => $bank['id'], 'kembali_coa_bank' => $bank['coa'], 'kembali_bank' => mb_substr($bank['label'], 0, 200),
                'kembali_tanggal' => $date, 'kembali_nominal' => (string) $value, 'kembali_upload_date' => $now, 'kembali_catatan' => null, 'kembali_verifikasi_by' => null, 'kembali_verifikasi_date' => null,
                'updated_by' => Auth::id(), 'updated_date' => $now]);
            foreach ($files as $f) {
                DB::table('expense_lap_lampiran')->insert(['id_expense' => $id, 'id_detail' => null, 'jenis' => 'pengembalian', 'nama_file' => $f['name'], 'file_path' => $f['path'], 'created_by' => Auth::id(), 'created_date' => $now]);
            }
            self::record($old, 'kirim_bukti', null, 'Kirim Bukti', 'Kirim bukti pengembalian kasbon ');

            return $old->no_doc;
        }, ExpenseLap::ATTEMPTS);
    }

    public static function verify(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $old = self::pending($id);
            $now = now();
            DB::table('expense_lap')->where('id', $id)->update(['kembali_status' => 'selesai', 'kembali_verifikasi_by' => Auth::id(), 'kembali_verifikasi_date' => $now, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::journal($old, $now);
            self::record($old, 'verifikasi', null, 'Verifikasi', 'Verifikasi pengembalian kasbon ');

            return $old->no_doc;
        }, ExpenseLap::ATTEMPTS);
    }

    /** Tolak mengembalikan laporan ke Perlu Upload; bukti lama tetap tersimpan sebagai riwayat. */
    public static function reject(int $id, string $note): string
    {
        $note = trim($note);
        if ($note === '') {
            self::fail('catatan', 'Catatan Finance wajib diisi bila bukti ditolak.');
        }

        return DB::transaction(function () use ($id, $note) {
            $old = self::pending($id);
            DB::table('expense_lap')->where('id', $id)->update(['kembali_status' => null, 'kembali_catatan' => $note, 'kembali_verifikasi_by' => Auth::id(), 'kembali_verifikasi_date' => now(),
                'updated_by' => Auth::id(), 'updated_date' => now()]);
            self::record($old, 'tolak_verifikasi', $note, 'Tolak Verifikasi', 'Tolak bukti pengembalian kasbon ');

            return $old->no_doc;
        }, ExpenseLap::ATTEMPTS);
    }

    private static function pending(int $id): object
    {
        Gate::authorize('menu', [self::VERIFY_MENU, 'Manage']);
        $old = DB::table('expense_lap')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
        if ($old->kembali_status !== 'menunggu_verifikasi') {
            self::fail('kembali', 'Laporan ini tidak sedang menunggu verifikasi.');
        }
        if (ExpenseLap::own($old) && ! ExpenseLap::superadmin()) {
            self::fail('kembali', 'Anda tidak dapat memverifikasi pengembalian untuk laporan sendiri.');
        }

        return $old;
    }

    private static function record(object $old, string $aksi, ?string $note, string $logAction, string $text): void
    {
        DB::table('expense_lap_log')->insert(['id_expense' => $old->id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
        write_log('Expense', $logAction, $text.$old->no_doc, ['old' => (array) $old, 'new' => (array) DB::table('expense_lap')->where('id', $old->id)->first()], 'expense_lap', (int) $old->id, $old->no_doc);
    }

    private static function journal(object $e, mixed $now): void
    {
        if (! Schema::hasTable('tr_jurnal')) {
            return;
        }
        $cash = self::cashAdvanceAccount((int) $e->id_kasbon)['coa'];
        $names = PettyCash::coaNames([(string) $e->kembali_coa_bank, $cash]);
        foreach ([(string) $e->kembali_coa_bank, $cash] as $c) {
            if (! isset($names[$c])) {
                self::fail('kembali', 'COA '.$c.' belum tersedia di Master COA GL, jurnal pengembalian tidak dapat dibentuk.');
            }
        }
        $amount = (string) BigDecimal::of((string) $e->kembali_nominal)->toScale(2, RoundingMode::HalfUp);
        foreach ([[(string) $e->kembali_coa_bank, 'Pengembalian kelebihan kasbon ', $amount, '0.00'], [$cash, 'Pelunasan sisa kasbon ', '0.00', $amount]] as [$coa, $text, $dr, $cr]) {
            DB::table('tr_jurnal')->insert(['tgl_jurnal' => $now->toDateString(), 'coa' => $coa, 'nm_coa' => mb_substr((string) $names[$coa], 0, 150), 'keterangan' => mb_substr($e->no_doc.' - '.$text.$e->no_kasbon, 0, 255),
                'debit' => $dr, 'kredit' => $cr, 'sts' => '0', 'no_transaksi' => $e->no_doc, 'jenis_transaksi' => self::JENIS_JURNAL, 'created_by' => (string) Auth::id(), 'created_date' => $now]);
        }
    }
}
