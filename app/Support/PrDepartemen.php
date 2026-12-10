<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * PR Departemen (specs/docs-to-be/fr-nfr-pr-departemen.md, USULAN menunggu BA; asal perilaku: RE modul non_rutin Sendigs).
 * Status tidak disimpan: diturunkan dari kolom approval, penolakan, dan penutupan. Alur: Finance, lalu Management; Close kapan saja.
 * Semua operasi tulis berjalan dalam transaksi dengan baris dikunci, lalu menulis audit lewat write_log().
 */
class PrDepartemen
{
    public const LABEL = ['menunggu_finance' => 'Menunggu Approval Finance', 'menunggu_management' => 'Menunggu Approval Management', 'ditolak_finance' => 'Ditolak oleh Finance',
        'ditolak_management' => 'Ditolak oleh Management', 'disetujui' => 'Disetujui', 'ditutup' => 'Ditutup'];

    /** Tiga tahap bawaan (tb_pr_flow_template di Sendigs kosong, sehingga selalu tahap bawaan kode). */
    public const STAGES = ['PR — Finance', 'PR — Direktur', 'Metode Pembelian'];

    public const MAX_QTY = '999999.99';

    public const MAX_HARGA = '99999999999.99';

    public const MAX_ITEMS = 100;

    /** Baris Master COA Expense yang menjadi sumber COA item PR (menggantikan tabel pr_departemen_coa). */
    public const COA_JENIS = 'PR Department';

    /** Satuan item PR hanya dari Master Unit dan Master Unit Packing; kategori rate_* milik Master Rate. */
    private const SATUAN_CATEGORIES = ['unit', 'packing'];

    /** Transaksi yang menerbitkan nomor diulang bila MySQL membatalkannya karena deadlock (kunci rentang pada nomor bulanan). */
    public const ATTEMPTS = 3;

    public const FILE_TYPES = ['pdf', 'jpg', 'png', 'xls', 'xlsx'];

    public const FILE_PREFIX = 'uploads/pr_departemen/';

    /** Status menurut kolom; Ditutup mengalahkan yang lain. */
    public static function status(object $r): string
    {
        return filled($r->closed_date ?? null) ? 'ditutup' : self::phase($r);
    }

    /** Status tanpa memperhitungkan penutupan (dipakai kolom Progress PR, yang tidak mengenal Close). */
    public static function phase(object $r): string
    {
        return match (true) {
            filled($r->tolak_management_by ?? null) => 'ditolak_management',
            filled($r->tolak_finance_by ?? null) => 'ditolak_finance',
            filled($r->app_management_by ?? null) => 'disetujui',
            filled($r->app_finance_by ?? null) => 'menunggu_management',
            default => 'menunggu_finance',
        };
    }

    /** BR-06: edit hanya sebelum Disetujui dan sebelum Ditutup. */
    public static function editable(object $r): bool
    {
        return ! in_array(self::status($r), ['disetujui', 'ditutup'], true);
    }

    /**
     * Progress PR (kondisi 1–4 di non_rutin/02-flow-and-status.md; kondisi 5–17 menunggu modul hilir).
     *
     * @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>}
     */
    public static function progress(object $r): array
    {
        [$stage, $state, $text, $meta, $reason] = match (self::phase($r)) {
            'ditolak_management' => [2, 'reject', 'Ditolak — Direktur', '', self::reason($r->alasan_tolak_management ?? null, $r->alasan_tolak_finance ?? null)],
            'ditolak_finance' => [1, 'reject', 'Ditolak — Finance', '', self::reason($r->alasan_tolak_finance ?? null)],
            'menunggu_finance' => [1, 'active', 'Menunggu Approval — Finance', 'Belum masuk ke tahap Direktur', null],
            'menunggu_management' => [2, 'active', 'Menunggu Approval — Direktur', 'Disetujui Finance · Menunggu Direktur', null],
            'disetujui' => [3, 'active', 'Menentukan Metode Pembelian', 'Belum masuk metode pembelian', null],
        };
        $stages = [];
        foreach (self::STAGES as $i => $name) {
            $no = $i + 1;
            $stages[] = ['no' => $no, 'name' => $name, 'state' => $no < $stage ? 'done' : ($no === $stage ? $state : 'pending')];
        }

        return PrMetode::progress(['stage' => $stage, 'state' => $state, 'text' => $text, 'meta' => $meta, 'reason' => $reason, 'stages' => $stages], $r, 'departemen');
    }

    private static function reason(?string ...$candidates): string
    {
        foreach ($candidates as $c) {
            if (trim((string) $c) !== '') {
                return trim($c);
            }
        }

        return 'Pengajuan ditolak';
    }

    // ---- akses -----------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    /** Pemegang View pada salah satu antrean approval boleh membuka PR yang tampil di antreannya. */
    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && (Permissions::allows($user, 'approval_pr_dept_finance', 'View') || Permissions::allows($user, 'approval_pr_dept_management', 'View'));
    }

    public static function own(object $r): bool
    {
        return (int) $r->created_by === (int) Auth::id();
    }

    public static function canView(object $r): bool
    {
        return self::own($r) || self::superadmin() || self::approver();
    }

    public static function find(int $id): object
    {
        $r = DB::table('pr_departemen')->where('id', $id)->first() ?? abort(404);
        abort_unless(self::canView($r), 403);

        return $r;
    }

    /** BR-04: pengguna non-Superadmin memakai departemennya bila ditemukan di master; bila tidak, isian form dipakai. */
    public static function userDepartemen(): ?int
    {
        $value = trim((string) DB::table('users')->where('id_user', Auth::id())->value('department_id'));
        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return DB::table('ms_departemen')->where('id', (int) $value)->exists() ? (int) $value : null;
    }

    // ---- angka dan validasi ------------------------------------------------------------------------------------------------

    /** Koma ribuan dibuang sebelum diproses (BR-01). Mengembalikan null bila bukan angka. */
    public static function number(mixed $value): ?BigDecimal
    {
        $s = str_replace(',', '', trim((string) $value));

        return preg_match('/^-?\d+(\.\d+)?$/', $s) === 1 ? BigDecimal::of($s) : null;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * Validasi dan normalisasi item (BR-01, BR-09). Pesan pertama yang gagal dikembalikan, seperti Sendigs.
     *
     * @return list<array<string,mixed>>
     */
    public static function items(mixed $raw): array
    {
        $raw = is_array($raw) ? array_values($raw) : [];
        if ($raw === []) {
            self::fail('items', 'Item barang harus diisi minimal 1 item sebelum menyimpan.');
        }
        if (count($raw) > self::MAX_ITEMS) {
            self::fail('items', 'Item barang maksimal '.self::MAX_ITEMS.' per pengajuan.');
        }
        $coas = self::coaIds();
        $units = array_map('intval', DB::table('ms_satuan')->whereIn('category', self::SATUAN_CATEGORIES)->where('deleted', 'N')->pluck('id')->all());
        $out = [];
        foreach ($raw as $i => $item) {
            $n = $i + 1;
            $item = is_array($item) ? $item : [];
            $name = trim((string) ($item['nm_barang'] ?? ''));
            if ($name === '') {
                self::fail('items', "Nama Barang/Jasa pada item ke-{$n} harus diisi.");
            }
            if (mb_strlen($name) > 255) {
                self::fail('items', "Nama Barang/Jasa pada item ke-{$n} maksimal 255 karakter.");
            }
            $coa = (int) ($item['id_coa'] ?? 0);
            if ($coa <= 0) {
                self::fail('items', "COA pada item ke-{$n} wajib dipilih.");
            }
            if (! in_array($coa, $coas, true)) {
                self::fail('items', "COA pada item ke-{$n} tidak termasuk COA PR Department di Master COA.");
            }
            $qty = self::number($item['qty'] ?? null);
            if ($qty === null || ! $qty->isGreaterThan(0)) {
                self::fail('items', "Qty pada item ke-{$n} harus diisi dan lebih dari 0.");
            }
            if ($qty->isGreaterThan(self::MAX_QTY)) {
                self::fail('items', "Qty pada item ke-{$n} terlalu besar.");
            }
            $price = self::number($item['harga'] ?? null);
            if ($price === null || ! $price->isGreaterThan(0)) {
                self::fail('items', "Est Harga pada item ke-{$n} harus diisi dan lebih dari 0.");
            }
            if ($price->isGreaterThan(self::MAX_HARGA)) {
                self::fail('items', "Est Harga pada item ke-{$n} terlalu besar.");
            }
            $unit = (int) ($item['id_satuan'] ?? 0);
            if (! in_array($unit, $units, true)) {
                self::fail('items', "Satuan pada item ke-{$n} wajib dipilih.");
            }
            $date = \DateTime::createFromFormat('!Y-m-d', (string) ($item['tanggal'] ?? ''));
            if ($date === false || $date->format('Y-m-d') !== (string) $item['tanggal']) {
                self::fail('items', "Tanggal dibutuhkan pada item ke-{$n} wajib diisi.");
            }
            $spec = trim((string) ($item['spec'] ?? ''));
            if (mb_strlen($spec) > 100) {
                self::fail('items', "Spesifikasi pada item ke-{$n} maksimal 100 karakter.");
            }
            $out[] = ['nm_barang' => $name, 'spec' => $spec === '' ? null : $spec, 'qty' => $qty->toScale(2, RoundingMode::HalfUp), 'id_satuan' => $unit,
                'id_coa' => $coa, 'harga' => $price->toScale(2, RoundingMode::HalfUp), 'tanggal' => $date->format('Y-m-d'),
                'keterangan' => ($note = trim((string) ($item['keterangan'] ?? ''))) === '' ? null : $note];
        }

        return $out;
    }

    /**
     * Total header (BR-08): qty = Σ qty; harga = Σ(harga satuan × qty), tiap hasil dibulatkan 2 desimal.
     *
     * @param  iterable<array{qty:BigDecimal|string,harga:BigDecimal|string}>  $rows
     * @return array{qty:BigDecimal,harga:BigDecimal}
     */
    public static function totals(iterable $rows, string $qtyKey = 'qty', string $priceKey = 'harga'): array
    {
        $qty = BigDecimal::zero();
        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $q = BigDecimal::of((string) $row[$qtyKey]);
            $qty = $qty->plus($q);
            $total = $total->plus(BigDecimal::of((string) $row[$priceKey])->multipliedBy($q)->toScale(2, RoundingMode::HalfUp));
        }

        return ['qty' => $qty->toScale(2, RoundingMode::HalfUp), 'harga' => $total->toScale(2, RoundingMode::HalfUp)];
    }

    /** Nomor bulanan: awalan + yymm + urut; panggil di dalam transaksi. Melebihi kapasitas digit ditolak (bukan terpotong). */
    public static function nextNumber(string $column, string $prefix, int $digits): string
    {
        $stem = $prefix.now()->format('ym');
        $max = 0;
        foreach (DB::table('pr_departemen')->where($column, 'like', $stem.'%')->lockForUpdate()->pluck($column) as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{'.$digits.'})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max + 1 > 10 ** $digits - 1) {
            self::fail('nomor', 'Nomor '.$prefix.' bulan ini sudah mencapai batas '.(10 ** $digits - 1).'.');
        }

        return $stem.str_pad((string) ($max + 1), $digits, '0', STR_PAD_LEFT);
    }

    // ---- opsi form -------------------------------------------------------------------------------------------------------------

    public static function departemen(): array
    {
        return DB::table('ms_departemen')->where('aktif', 1)->orderBy('nama')->get(['id', 'kode', 'nama'])->all();
    }

    public static function satuan(): array
    {
        return DB::table('ms_satuan')->whereIn('category', self::SATUAN_CATEGORIES)->where('deleted', 'N')->orderBy('code')->get(['id', 'code', 'nama'])->all();
    }

    /** COA yang boleh dipilih: nomor COA baris PR Department di Master COA Expense (coa_expense), nama dan id dari coa_master GL. */
    public static function coa(): array
    {
        $numbers = CoaExpense::numbers(self::COA_JENIS);
        if ($numbers === []) {
            return [];
        }

        return Coa::query()->whereIn('no_perkiraan', $numbers)->orderBy('no_perkiraan')->get(['id', 'no_perkiraan', 'nama'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'label' => $c->no_perkiraan.' - '.$c->nama])->all();
    }

    /** @return list<int> id GL COA yang boleh dipakai item PR; GL tidak terjangkau menjadi galat validasi, bukan HTTP 500. */
    private static function coaIds(): array
    {
        $numbers = CoaExpense::numbers(self::COA_JENIS);
        if ($numbers === []) {
            return [];
        }
        try {
            return array_map('intval', Coa::query()->whereIn('no_perkiraan', $numbers)->pluck('id')->all());
        } catch (QueryException $e) {
            report($e);
            self::fail('items', 'Master COA (database GL) tidak dapat diakses, jadi COA item tidak bisa divalidasi. Hubungi admin.');
        }
    }

    /** @return array<int,string> id COA => "no_perkiraan - nama" */
    public static function coaLabels(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        return Coa::query()->whereIn('id', $ids)->get(['id', 'no_perkiraan', 'nama'])->mapWithKeys(fn ($c) => [(int) $c->id => $c->no_perkiraan.' - '.$c->nama])->all();
    }

    // ---- operasi tulis ---------------------------------------------------------------------------------------------------------

    /**
     * Simpan PR baru atau edit (BR-07: item diganti total, approval dan penolakan direset, PR kembali ke antrean Finance).
     *
     * @param  array<string,mixed>  $in  header tervalidasi: id_departemen, project_name, tingkat_pr, bank_*, items
     * @param  list<UploadedFile>  $files  lampiran baru
     * @param  list<int>  $keep  id lampiran lama yang dipertahankan saat edit
     */
    public static function save(array $in, array $files, array $keep, ?int $id = null): object
    {
        $items = self::items($in['items'] ?? null);
        $stored = [];
        try {
            foreach ($files as $file) {
                $stored[] = QuotationFiles::store($file, false, self::FILE_PREFIX, self::FILE_TYPES);
            }
            $removed = [];
            $row = DB::transaction(function () use ($in, $items, $stored, $keep, $id, &$removed) {
                $old = null;
                if ($id !== null) {
                    $old = DB::table('pr_departemen')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
                    abort_unless(self::own($old) || self::superadmin(), 403);
                    if (! self::editable($old)) {
                        self::fail('status', 'PR dengan status '.self::LABEL[self::status($old)].' tidak dapat diedit.');
                    }
                }
                $department = self::superadmin() ? (int) $in['id_departemen'] : (self::userDepartemen() ?? (int) $in['id_departemen']);
                if (! DB::table('ms_departemen')->where('id', $department)->exists()) {
                    self::fail('id_departemen', 'Departemen tidak ditemukan.');
                }
                $total = self::totals($items);
                $header = ['id_departemen' => $department, 'project_name' => trim((string) $in['project_name']), 'tingkat_pr' => $in['tingkat_pr'],
                    'bank_name' => self::blank($in['bank_name'] ?? null), 'bank_account_no' => self::blank($in['bank_account_no'] ?? null),
                    'bank_account_name' => self::blank($in['bank_account_name'] ?? null), 'qty' => (string) $total['qty'], 'harga' => (string) $total['harga']];
                if ($old) {
                    $header += ['qty_rev' => null, 'harga_rev' => null, 'updated_by' => Auth::id(), 'updated_date' => now(),
                        'app_finance_by' => null, 'app_finance_date' => null, 'catatan_finance' => null, 'tolak_finance_by' => null, 'tolak_finance_date' => null, 'alasan_tolak_finance' => null,
                        'app_management_by' => null, 'app_management_date' => null, 'catatan_management' => null, 'tolak_management_by' => null, 'tolak_management_date' => null, 'alasan_tolak_management' => null];
                    DB::table('pr_departemen')->where('id', $id)->update($header);
                    $before = DB::table('pr_departemen_detail')->where('id_pr_departemen', $id)->get()->map(fn ($d) => self::itemText($d))->all();
                    DB::table('pr_departemen_detail')->where('id_pr_departemen', $id)->delete();
                } else {
                    $header += ['no_pengajuan' => self::nextNumber('no_pengajuan', 'PLN', 3), 'created_by' => Auth::id(), 'created_date' => now()];
                    $id = DB::table('pr_departemen')->insertGetId($header);
                    $before = [];
                }
                foreach ($items as $item) {
                    DB::table('pr_departemen_detail')->insert(['id_pr_departemen' => $id, 'created_by' => Auth::id(), 'created_date' => now()]
                        + array_map(fn ($v) => $v instanceof BigDecimal ? (string) $v : $v, $item));
                }
                $stale = DB::table('pr_departemen_lampiran')->where('id_pr_departemen', $id)->whereNotIn('id', $keep)->get();
                $removed = $stale->pluck('file_path')->all();
                DB::table('pr_departemen_lampiran')->whereIn('id', $stale->pluck('id'))->delete();
                foreach ($stored as $file) {
                    DB::table('pr_departemen_lampiran')->insert(['id_pr_departemen' => $id, 'nama_file' => $file['name'], 'file_path' => $file['path'], 'created_by' => Auth::id(), 'created_date' => now()]);
                }
                $new = DB::table('pr_departemen')->where('id', $id)->first();
                write_log('PR Departemen', $old ? 'Edit' : 'Tambah', ($old ? 'Update PR Departemen ' : 'Tambah PR Departemen ').$new->no_pengajuan,
                    ['old' => $old ? (array) $old : [], 'new' => (array) $new, 'detail_changes' => ['Item' => ['old' => $before, 'new' => array_map(fn ($i) => self::itemText($i), $items)],
                        'Lampiran' => ['old' => $stale->pluck('nama_file')->all(), 'new' => array_column($stored, 'name')]]], 'pr_departemen', $id, $new->no_pengajuan);

                return $new;
            }, self::ATTEMPTS);
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored);
            throw $e;
        }
        self::discardPaths($removed);

        return $row;
    }

    private static function blank(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }

    private static function itemText(object|array $d): string
    {
        $d = (array) $d;

        return $d['nm_barang'].' | qty '.$d['qty'].' | harga '.$d['harga'];
    }

    private static function discardPaths(array $paths): void
    {
        $disk = Storage::build(['driver' => 'local', 'root' => config('labmania.document_root')]);
        foreach ($paths as $path) {
            $disk->delete($path);
        }
    }

    /**
     * Keputusan Finance atau Management. $in: items = [['id','qty','harga'], ...] (revisi; item tak dikirim memakai nilai asli),
     * catatan (opsional), alasan (opsional, tidak diwajibkan). Setuju Management menerbitkan nomor PR.
     *
     * @param  'finance'|'management'  $tahap
     * @param  'setuju'|'tolak'  $aksi
     */
    public static function decide(int $id, string $tahap, string $aksi, array $in): object
    {
        return DB::transaction(function () use ($id, $tahap, $aksi, $in) {
            $old = DB::table('pr_departemen')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $expected = $tahap === 'finance' ? 'menunggu_finance' : 'menunggu_management';
            if (self::status($old) !== $expected) {
                self::fail('status', 'PR berstatus '.self::LABEL[self::status($old)].'; tidak berada pada tahap '.ucfirst($tahap).'.');
            }
            // BR-23: hanya Management yang dilarang memproses PR miliknya sendiri; Finance tidak (F-11).
            if ($tahap === 'management' && self::own($old) && ! self::superadmin()) {
                self::fail('pembuat', 'Anda tidak dapat memproses PR yang Anda buat sendiri.');
            }
            $details = DB::table('pr_departemen_detail')->where('id_pr_departemen', $id)->lockForUpdate()->get()->keyBy('id');
            $revisions = [];
            foreach ((array) ($in['items'] ?? []) as $rev) {
                $key = (int) ($rev['id'] ?? 0);
                if (! $details->has($key)) {
                    self::fail('items', 'Item revisi bukan milik PR ini.');
                }
                $revisions[$key] = $rev;
            }
            $rows = [];
            foreach ($details as $key => $d) {
                $rev = $revisions[$key] ?? ['qty' => $d->qty, 'harga' => $d->harga];
                $qty = self::number($rev['qty'] ?? null);
                $price = self::number($rev['harga'] ?? null);
                if ($qty === null || $qty->isNegative() || $qty->isGreaterThan(self::MAX_QTY) || $price === null || $price->isNegative() || $price->isGreaterThan(self::MAX_HARGA)) {
                    self::fail('items', 'Qty dan harga revisi harus berupa angka tidak negatif dan tidak melebihi batas.');
                }
                $rows[$key] = ['qty_rev' => (string) $qty->toScale(2, RoundingMode::HalfUp), 'harga_rev' => (string) $price->toScale(2, RoundingMode::HalfUp)];
            }
            foreach ($rows as $key => $values) {
                DB::table('pr_departemen_detail')->where('id', $key)->update($values);
            }
            $sum = self::totals($rows, 'qty_rev', 'harga_rev');
            $note = self::blank($in['catatan'] ?? null);
            $reason = self::blank($in['alasan'] ?? null);
            $now = now();
            $new = ['qty_rev' => (string) $sum['qty'], 'harga_rev' => (string) $sum['harga'], 'updated_by' => Auth::id(), 'updated_date' => $now];
            if ($tahap === 'finance') {
                $new += $aksi === 'setuju'
                    ? ['app_finance_by' => Auth::id(), 'app_finance_date' => $now, 'catatan_finance' => $note, 'tolak_finance_by' => null, 'tolak_finance_date' => null, 'alasan_tolak_finance' => null]
                    : ['tolak_finance_by' => Auth::id(), 'tolak_finance_date' => $now, 'alasan_tolak_finance' => $reason, 'catatan_finance' => $note];
            } else {
                $new += $aksi === 'setuju'
                    ? ['no_pr' => self::nextNumber('no_pr', 'PRN', 4), 'app_management_by' => Auth::id(), 'app_management_date' => $now, 'catatan_management' => $note,
                        'tolak_management_by' => null, 'tolak_management_date' => null, 'alasan_tolak_management' => null]
                    : ['tolak_management_by' => Auth::id(), 'tolak_management_date' => $now, 'alasan_tolak_management' => $reason, 'catatan_management' => $note];
            }
            DB::table('pr_departemen')->where('id', $id)->update($new);
            $fresh = DB::table('pr_departemen')->where('id', $id)->first();
            $label = $tahap === 'finance' ? 'Finance' : 'Management';
            write_log('PR Departemen', $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').'PR Departemen '.$old->no_pengajuan.' ('.$label.')',
                ['old' => (array) $old, 'new' => (array) $fresh], 'pr_departemen', $id, $fresh->no_pr ?? $old->no_pengajuan);

            return $fresh;
        }, self::ATTEMPTS);
    }

    /** Close PR (T7): kapan saja selama belum ditutup; alasan wajib; pelaku dan waktu dicatat. Tidak ada buka kembali. */
    public static function close(int $id, string $alasan): object
    {
        return DB::transaction(function () use ($id, $alasan) {
            $old = DB::table('pr_departemen')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if (self::status($old) === 'ditutup') {
                self::fail('status', 'PR sudah ditutup.');
            }
            if (PrMetode::code($old->metode_pembelian ?? null) !== null) {
                self::fail('status', 'PR sudah memiliki metode pembelian ('.PrMetode::label($old->metode_pembelian).') sehingga tidak dapat ditutup.');
            }
            $alasan = trim($alasan);
            if ($alasan === '') {
                self::fail('alasan', 'Alasan closing wajib diisi.');
            }
            $new = ['closed_by' => Auth::id(), 'closed_date' => now(), 'alasan_close' => $alasan, 'updated_by' => Auth::id(), 'updated_date' => now()];
            DB::table('pr_departemen')->where('id', $id)->update($new);
            write_log('PR Departemen', 'Close', 'Close PR Departemen '.($old->no_pr ?? $old->no_pengajuan), ['old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'pr_departemen', $id, $old->no_pr ?? $old->no_pengajuan);

            return DB::table('pr_departemen')->where('id', $id)->first();
        });
    }
}
