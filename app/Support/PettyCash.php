<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Master Petty Cash (specs/docs-to-be/fr-nfr-petty-cash-master.md, USULAN menunggu BA; asal perilaku: RE petty_cash_master Sendigs, BR-PCM-01..16).
 * Satu master = header (nama, keterangan, COA Petty Cash, total budget) + baris detail (COA biaya, jenis pengeluaran, nominal). Total budget = jumlah nominal,
 * dihitung server. Beda dari Sendigs (06-findings): izin per endpoint (F-PCM-02), COA header dan setiap baris detail wajib ada di GL level 5 (F-PCM-09),
 * nominal bilangan bulat > 0 saja, id tidak ada = 404 (F-PCM-05), hapus lunak (F-PCM-07), nama unik, semua tulis dicatat (F-PCM-08).
 */
class PettyCash
{
    public const MAX_ROWS = 200;

    public const COA_DOWN = 'Master COA (database GL) tidak dapat diakses, jadi COA belum bisa dipilih atau divalidasi. Hubungi admin untuk memeriksa koneksi database COA.';

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function base()
    {
        return DB::table('ms_petty_cash')->whereNull('deleted_date');
    }

    /** Nama COA GL level 5 untuk kode-kode ini; kode yang tidak ada di GL tidak muncul di hasil. */
    public static function coaNames(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
        if ($codes === []) {
            return [];
        }
        try {
            return Coa::query()->whereIn('no_perkiraan', $codes)->pluck('nama', 'no_perkiraan')->all();
        } catch (QueryException $e) {
            report($e);
            self::fail('coa', self::COA_DOWN);
        }
    }

    /**
     * Validasi dan normalisasi. Pesan pertama yang gagal dikembalikan, berurutan seperti BR-PCM-05.
     *
     * @return array{nama:string,keterangan:string,coa:string,rows:list<array{coa_code:string,jenis:string,nominal:BigDecimal}>,total:BigDecimal}
     */
    public static function input(array $in): array
    {
        $nama = trim((string) ($in['nama'] ?? ''));
        if ($nama === '') {
            self::fail('nama', 'Nama petty cash harus diisi.');
        }
        if (mb_strlen($nama) > 100) {
            self::fail('nama', 'Nama petty cash maksimal 100 karakter.');
        }
        $ket = trim((string) ($in['keterangan'] ?? ''));
        if ($ket === '') {
            self::fail('keterangan', 'Keterangan harus diisi.');
        }
        if (mb_strlen($ket) > 255) {
            self::fail('keterangan', 'Keterangan maksimal 255 karakter.');
        }
        $coa = trim((string) ($in['coa_petty_cash'] ?? ''));
        if ($coa === '') {
            self::fail('coa_petty_cash', 'COA Petty Cash harus dipilih.');
        }
        $raw = is_array($in['detail'] ?? null) ? array_values($in['detail']) : [];
        if ($raw === []) {
            self::fail('detail', 'Detail COA harus diisi minimal 1 baris.');
        }
        if (count($raw) > self::MAX_ROWS) {
            self::fail('detail', 'Detail COA maksimal '.self::MAX_ROWS.' baris.');
        }
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($raw as $i => $r) {
            $n = $i + 1;
            $code = trim((string) ($r['coa_code'] ?? ''));
            if ($code === '') {
                self::fail('detail', "COA pada baris {$n} harus dipilih.");
            }
            $jenis = trim((string) ($r['jenis_pengeluaran'] ?? ''));
            if ($jenis === '') {
                self::fail('detail', "Jenis pengeluaran pada baris {$n} harus diisi.");
            }
            if (mb_strlen($jenis) > 255) {
                self::fail('detail', "Jenis pengeluaran pada baris {$n} maksimal 255 karakter.");
            }
            $nominal = trim((string) ($r['nominal'] ?? ''));
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $nominal) === 1) {
                $nominal = str_replace('.', '', $nominal);
            }
            if (preg_match('/^\d{1,15}$/', $nominal) !== 1 || ! BigDecimal::of($nominal)->isPositive()) {
                self::fail('detail', "Nominal pada baris {$n} harus berupa bilangan bulat lebih besar dari 0 (maksimal 15 digit).");
            }
            $amount = BigDecimal::of($nominal);
            $total = $total->plus($amount);
            $rows[] = ['coa_code' => $code, 'jenis' => $jenis, 'nominal' => $amount];
        }
        if (strlen((string) $total) > 15) {
            self::fail('detail', 'Total budget melebihi batas 15 digit.');
        }
        $names = self::coaNames([$coa, ...array_column($rows, 'coa_code')]);
        if (! isset($names[$coa])) {
            self::fail('coa_petty_cash', 'COA Petty Cash tidak ditemukan di daftar COA (GL level 5).');
        }
        foreach ($rows as $i => $r) {
            if (! isset($names[$r['coa_code']])) {
                self::fail('detail', 'COA pada baris '.($i + 1).' ('.$r['coa_code'].') tidak ditemukan di daftar COA (GL level 5).');
            }
        }

        return ['nama' => $nama, 'keterangan' => $ket, 'coa' => $coa, 'rows' => $rows, 'total' => $total];
    }

    private static function assertUnique(string $nama, ?int $id): void
    {
        $dup = self::base()->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->exists();
        if ($dup) {
            self::fail('nama', 'Petty cash "'.$nama.'" sudah ada.');
        }
    }

    /** Tambah ($id null) atau ubah master. Ubah mengganti seluruh baris detail dalam satu transaksi (BR-PCM-11). */
    public static function save(?int $id, array $in): object
    {
        $v = self::input($in);

        return DB::transaction(function () use ($id, $v) {
            $now = now();
            $old = null;
            if ($id !== null) {
                $old = self::base()->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            }
            self::assertUnique($v['nama'], $id);
            $head = ['nama' => $v['nama'], 'keterangan' => $v['keterangan'], 'coa_petty_cash' => $v['coa'], 'total_budget' => (string) $v['total']];
            if ($old) {
                DB::table('ms_petty_cash')->where('id', $id)->update($head + ['updated_by' => Auth::id(), 'updated_date' => $now]);
                DB::table('ms_petty_cash_detail')->where('petty_cash_id', $id)->delete();
            } else {
                $id = DB::table('ms_petty_cash')->insertGetId($head + ['created_by' => Auth::id(), 'created_date' => $now]);
            }
            DB::table('ms_petty_cash_detail')->insert(array_map(fn ($r) => ['petty_cash_id' => $id, 'coa_code' => $r['coa_code'], 'jenis_pengeluaran' => $r['jenis'], 'nominal' => (string) $r['nominal']], $v['rows']));
            $fresh = DB::table('ms_petty_cash')->where('id', $id)->first();
            write_log('Master Petty Cash', $old ? 'Edit' : 'Tambah', ($old ? 'Update' : 'Tambah').' master petty cash '.$v['nama'],
                ['old' => $old ? (array) $old : null, 'new' => (array) $fresh, 'detail' => count($v['rows']).' baris, total '.$v['total']], 'ms_petty_cash', $id, $v['nama']);

            return $fresh;
        });
    }

    /** Header + detail + label COA ("kode - nama") untuk modal lihat/ubah. */
    public static function find(int $id): array
    {
        $h = self::base()->where('id', $id)->first() ?? abort(404);
        $detail = DB::table('ms_petty_cash_detail')->where('petty_cash_id', $id)->orderBy('id')->get(['coa_code', 'jenis_pengeluaran', 'nominal']);
        try {
            $names = self::coaNames([$h->coa_petty_cash, ...$detail->pluck('coa_code')->all()]);
        } catch (ValidationException) {
            $names = [];
        }
        $label = fn (string $c) => isset($names[$c]) ? $c.' - '.$names[$c] : $c;

        return ['id' => (int) $h->id, 'nama' => $h->nama, 'keterangan' => $h->keterangan, 'coa_petty_cash' => $h->coa_petty_cash, 'coa_label' => $label($h->coa_petty_cash),
            'total_budget' => (string) (int) $h->total_budget,
            'detail' => $detail->map(fn ($d) => ['coa_code' => $d->coa_code, 'coa_label' => $label($d->coa_code), 'jenis_pengeluaran' => $d->jenis_pengeluaran, 'nominal' => (string) (int) $d->nominal])->all()];
    }

    /** Hapus lunak (BR-PCM-13 menjadi lunak); master yang sudah dipakai pencatatan Petty Cash tidak boleh dihapus. */
    public static function delete(int $id): object
    {
        return DB::transaction(function () use ($id) {
            $old = self::base()->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if (Schema::hasTable('tr_expense_petty_cash') && DB::table('tr_expense_petty_cash')->where('id_petty_cash', $id)->exists()) {
                self::fail('id', 'Master petty cash "'.$old->nama.'" sudah dipakai pencatatan sehingga tidak bisa dihapus.');
            }
            $new = ['deleted_by' => Auth::id(), 'deleted_date' => now()];
            DB::table('ms_petty_cash')->where('id', $id)->update($new);
            write_log('Master Petty Cash', 'Hapus', 'Hapus master petty cash '.$old->nama, ['old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'ms_petty_cash', $id, $old->nama);

            return $old;
        });
    }
}
