<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan harga supplier barang stok (spec price_sup_barang_stok) dan approval-nya (spec price_ref_barang_stok).
 * Status: '0' Waiting Approval, '1' Approved, '2' Rejected.
 */
class PriceSup
{
    public const MENU = 'master_data.price_sup';

    public const APPROVAL = 'approval_price_barang_stok';

    public const STATUS = ['0' => 'Waiting Approval', '1' => 'Approved', '2' => 'Rejected'];

    public const EXPIRED = [1, 3, 6, 12];

    private const PREFIX = 'uploads/price_sup/';

    private const MAX_PRICE = '9999999999.999999';

    /** Superadmin (admin) boleh memproses approval dokumennya sendiri; pengguna lain tidak (BR-RF-21). */
    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    /** Hak lihat dokumen: pengajuan atau approval. */
    public static function authorizeView(): void
    {
        abort_unless(Gate::allows('menu', [self::MENU, 'View']) || Gate::allows('menu', [self::APPROVAL, 'View']), 403);
    }

    /** Daftar header + kategori + pembuat + jumlah item dan berkas. */
    public static function headers()
    {
        return DB::table('tr_price_sup_barang_stok_header as h')
            ->leftJoin('accessories_category as c', 'c.id', '=', 'h.id_category')
            ->leftJoin('users as u', 'u.id_user', '=', 'h.created_by')
            ->select('h.id', 'h.no_doc', 'h.tanggal_doc', 'h.id_category', 'h.note', 'h.status', 'h.created_by', 'c.nm_category', 'u.nm_lengkap as pembuat')
            ->selectRaw('(SELECT COUNT(*) FROM tr_price_sup_barang_stok_detail d WHERE d.no_doc = h.no_doc) as total_item')
            ->selectRaw('(SELECT COUNT(*) FROM tr_price_sup_barang_stok_files f WHERE f.no_doc = h.no_doc) as total_file');
    }

    public static function find(int $id): object
    {
        return self::headers()->where('h.id', $id)->first() ?? abort(404);
    }

    /** Barang aktif kategori (status '1', belum dihapus) beserta harga aktif dan satuan. */
    public static function items(int $category): array
    {
        return DB::table('accessories as a')->leftJoin('ms_satuan as s', 's.id', '=', 'a.id_unit')
            ->where('a.id_category', $category)->where('a.status', '1')->whereNull('a.deleted_date')->orderBy('a.stock_name')
            ->get(['a.id', 'a.id_stock', 'a.stock_name', 'a.spec', 's.code as satuan', 'a.price_ref', 'a.price_ref_high'])
            ->map(fn ($a) => ['id' => (int) $a->id, 'kode' => $a->id_stock, 'nama' => $a->stock_name, 'spec' => $a->spec, 'satuan' => $a->satuan ? strtoupper($a->satuan) : null,
                'price_ref' => (string) ($a->price_ref ?? 0), 'price_ref_high' => (string) ($a->price_ref_high ?? 0)])->all();
    }

    /** Rincian dokumen untuk tampilan (urut nama barang). */
    public static function details(string $noDoc): array
    {
        return DB::table('tr_price_sup_barang_stok_detail as d')->leftJoin('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('ms_satuan as s', 's.id', '=', 'a.id_unit')
            ->where('d.no_doc', $noDoc)->orderBy('a.stock_name')->orderBy('d.id')
            ->get(['d.id_barang', 'a.id_stock', 'a.stock_name', 'a.spec', 's.code as satuan', 'd.price_ref_before', 'd.price_ref_high_before', 'd.price_ref_new', 'd.price_ref_high_new',
                'd.expired', 'd.status', 'd.price_ref_use_after'])
            ->map(fn ($d) => (array) $d)->all();
    }

    public static function files(string $noDoc): array
    {
        return DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $noDoc)->orderBy('id')->get(['id', 'file_name', 'file_type', 'file_size'])->map(fn ($f) => (array) $f)->all();
    }

    public static function categoryActive(int $id): bool
    {
        return $id > 0 && DB::table('accessories_category')->where('id', $id)->whereNull('deleted_date')->exists();
    }

    /**
     * Simpan pengajuan baru ($id null) atau ubah (Waiting/Rejected saja). Harga "before" dibaca dari master, bukan dari klien.
     *
     * @param  list<UploadedFile>  $uploads
     */
    public static function save(?int $id, array $in, array $uploads): object
    {
        $old = null;
        $category = (int) ($in['id_category'] ?? 0);
        if ($id !== null) {
            $old = DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->first() ?? abort(404);
            if ($old->status === '1') {
                self::fail('status', 'Dokumen yang sudah disetujui (Approved) tidak dapat diubah.');
            }
            $category = (int) $old->id_category;
        }
        if (! self::categoryActive($category)) {
            self::fail('id_category', 'Kategori dokumen tidak valid!');
        }
        $date = \DateTime::createFromFormat('!Y-m-d', (string) ($in['tanggal_doc'] ?? ''));
        if ($date === false || $date->format('Y-m-d') !== (string) $in['tanggal_doc']) {
            self::fail('tanggal_doc', 'Tanggal dokumen wajib diisi dengan format yang benar.');
        }
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 2000) {
            self::fail('note', 'Catatan maksimal 2000 karakter.');
        }
        $rows = self::validateItems($category, $in['items'] ?? []);
        $hasFiles = $old && DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $old->no_doc)->exists();
        if ($uploads === [] && ! $hasFiles) {
            self::fail('evidence', 'Lampirkan minimal satu file evidence.');
        }
        if (count($uploads) > 10) {
            self::fail('evidence', 'Evidence maksimal 10 file.');
        }

        $stored = [];
        $removed = [];
        try {
            foreach ($uploads as $file) {
                try {
                    $stored[] = QuotationFiles::store($file, false, self::PREFIX);
                } catch (ValidationException $e) {
                    self::fail('evidence', $file->getClientOriginalName().': '.collect($e->errors())->flatten()->first());
                }
            }
            $row = DB::transaction(function () use ($old, $category, $date, $note, $rows, $stored, &$removed) {
                $header = ['tanggal_doc' => $date->format('Y-m-d'), 'id_category' => $category, 'kurs' => 1, 'note' => $note === '' ? null : $note, 'status' => '0'];
                if ($old) {
                    $locked = DB::table('tr_price_sup_barang_stok_header')->where('id', $old->id)->lockForUpdate()->first();
                    if ($locked->status === '1') {
                        self::fail('status', 'Dokumen yang sudah disetujui (Approved) tidak dapat diubah.');
                    }
                    $noDoc = $old->no_doc;
                    DB::table('tr_price_sup_barang_stok_header')->where('id', $old->id)->update($header + ['updated_by' => Auth::id(), 'updated_date' => now(),
                        'approved_by' => null, 'approved_date' => null, 'rejected_by' => null, 'rejected_date' => null, 'rejected_reason' => null]);
                    $before = DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $noDoc)->pluck('id_barang')->all();
                    DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $noDoc)->delete();
                    if ($stored !== []) {
                        $removed = DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $noDoc)->pluck('file_path')->all();
                        DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $noDoc)->delete();
                    }
                    $hid = $old->id;
                } else {
                    $noDoc = CodeGenerator::next('tr_price_sup_barang_stok_header', 'PRC-STK-'.now()->format('Y'), 'no_doc', 4);
                    $hid = DB::table('tr_price_sup_barang_stok_header')->insertGetId($header + ['no_doc' => $noDoc, 'created_by' => Auth::id(), 'created_date' => now()]);
                    $before = [];
                }
                foreach ($rows as $r) {
                    DB::table('tr_price_sup_barang_stok_detail')->insert($r + ['no_doc' => $noDoc, 'id_category' => $category, 'status' => '0']);
                }
                foreach ($stored as $f) {
                    DB::table('tr_price_sup_barang_stok_files')->insert(['no_doc' => $noDoc, 'file_name' => $f['name'], 'file_path' => $f['path'], 'file_type' => $f['ext'],
                        'file_size' => $f['size'], 'created_by' => Auth::id(), 'created_date' => now()]);
                }
                $new = DB::table('tr_price_sup_barang_stok_header')->where('id', $hid)->first();
                write_log('Price Supplier Barang Stok', $old ? 'Edit' : 'Tambah', ($old ? 'Update' : 'Tambah').' pengajuan harga supplier '.$noDoc,
                    ['old' => $old ? (array) $old : [], 'new' => (array) $new, 'detail_changes' => ['Barang' => ['old' => $before, 'new' => array_column($rows, 'id_barang')],
                        'Evidence' => ['old' => [], 'new' => array_column($stored, 'name')]]], 'tr_price_sup_barang_stok_header', $hid, $noDoc);

                return $new;
            });
        } catch (\Throwable $e) {
            QuotationFiles::discard($stored);
            throw $e;
        }
        QuotationFiles::discard(array_map(fn ($p) => ['path' => $p], $removed));

        return $row;
    }

    /** Hapus dokumen Waiting/Rejected beserta detail dan berkas; riwayat harga tetap. */
    public static function delete(int $id): string
    {
        $paths = [];
        $noDoc = DB::transaction(function () use ($id, &$paths) {
            $h = DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($h->status === '1') {
                self::fail('status', 'Data yang sudah disetujui (Approved) tidak dapat dihapus!');
            }
            $paths = DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->pluck('file_path')->all();
            DB::table('tr_price_sup_barang_stok_files')->where('no_doc', $h->no_doc)->delete();
            DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $h->no_doc)->delete();
            DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->delete();
            write_log('Price Supplier Barang Stok', 'Hapus', 'Hapus pengajuan harga supplier '.$h->no_doc, ['old' => (array) $h], 'tr_price_sup_barang_stok_header', $id, $h->no_doc);

            return $h->no_doc;
        });
        QuotationFiles::discard(array_map(fn ($p) => ['path' => $p], $paths));

        return $noDoc;
    }

    /**
     * Approve atau Reject (spec price_ref). Approve: harga pakai = Higher baru (D-RF-02: 0 bila Higher kosong); master accessories ditimpa (BR-RF-15).
     * Pengaju tidak boleh memproses dokumennya sendiri. Sinkron budget_rutin_* belum ada (modul budget rutin belum ada di Labmania).
     */
    public static function decide(int $id, string $action, ?string $reason): object
    {
        $reason = trim((string) $reason);
        if ($action === 'reject' && $reason === '') {
            self::fail('reason', 'Harap masukkan alasan penolakan (reject reason)!');
        }

        return DB::transaction(function () use ($id, $action, $reason) {
            $h = DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($h->status !== '0') {
                self::fail('status', 'Dokumen ini sudah pernah diproses approval!');
            }
            if ((int) $h->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('status', 'Pengaju tidak dapat memproses approval dokumennya sendiri.');
            }
            $now = now();
            $details = DB::table('tr_price_sup_barang_stok_detail')->where('no_doc', $h->no_doc)->orderBy('id')->get();
            $approve = $action === 'approve';
            DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->update($approve
                ? ['status' => '1', 'approved_by' => Auth::id(), 'approved_date' => $now, 'rejected_by' => null, 'rejected_date' => null, 'rejected_reason' => null]
                : ['status' => '2', 'rejected_by' => Auth::id(), 'rejected_date' => $now, 'rejected_reason' => $reason]);
            foreach ($details as $d) {
                if ($approve) {
                    $use = (string) ($d->price_ref_high_new ?? 0);
                    DB::table('tr_price_sup_barang_stok_detail')->where('id', $d->id)->update(['status' => '1', 'price_ref_use_after' => $use,
                        'price_ref_use_after_usd' => (string) ($d->price_ref_high_new_usd ?? 0), 'price_ref_expired_use_after' => $d->expired]);
                    DB::table('accessories')->where('id', $d->id_barang)->update([
                        'price_ref' => $d->price_ref_new, 'price_ref_high' => $d->price_ref_high_new, 'price_ref_usd' => $d->price_ref_new_usd, 'price_ref_high_usd' => $d->price_ref_high_new_usd,
                        'price_ref_date' => $h->tanggal_doc, 'price_ref_expired' => $d->expired, 'kurs' => $h->kurs,
                        'price_ref_use' => $use, 'price_ref_use_usd' => (string) ($d->price_ref_high_new_usd ?? 0), 'price_ref_date_use' => $now->toDateString(), 'price_ref_expired_use' => $d->expired,
                        'status_app' => 'N', 'app_by' => Auth::id(), 'app_date' => $now,
                    ]);
                    // Budget Stock memakai harga acuan yang disetujui (BR-RF-16 Sendigs): harga dan total semua baris budget barang ini ikut diperbarui.
                    if (Schema::hasTable('budget_rutin_detail')) {
                        DB::update('UPDATE budget_rutin_detail SET price_reference = ?, total_price = ROUND(kebutuhan_month * ?, 2) WHERE id_barang = ?', [$use, $use, $d->id_barang]);
                    }
                } else {
                    DB::table('tr_price_sup_barang_stok_detail')->where('id', $d->id)->update(['status' => '2']);
                }
                DB::table('tr_price_history_log')->insert(['no_doc' => $h->no_doc, 'id_category' => (int) $d->id_category ?: (int) $h->id_category, 'id_barang' => $d->id_barang,
                    'price_ref_before' => $d->price_ref_before, 'price_ref_high_before' => $d->price_ref_high_before, 'price_ref_usd_before' => $d->price_ref_usd_before,
                    'price_ref_high_usd_before' => $d->price_ref_high_usd_before, 'price_ref_new' => $d->price_ref_new, 'price_ref_high_new' => $d->price_ref_high_new,
                    'price_ref_new_usd' => $d->price_ref_new_usd, 'price_ref_high_new_usd' => $d->price_ref_high_new_usd, 'kurs' => $h->kurs, 'expired' => $d->expired,
                    'action' => $approve ? 'approved' : 'rejected', 'note' => $h->note, 'rejected_reason' => $approve ? null : $reason,
                    'created_by' => $h->created_by, 'processed_by' => Auth::id(), 'processed_date' => $now]);
            }
            $new = DB::table('tr_price_sup_barang_stok_header')->where('id', $id)->first();
            write_log('Approval Harga Barang Stok', $approve ? 'Approve' : 'Reject', ($approve ? 'Approve' : 'Reject').' pengajuan harga supplier '.$h->no_doc.($approve ? '' : ' (Alasan: '.$reason.')'),
                ['old' => (array) $h, 'new' => (array) $new], 'tr_price_sup_barang_stok_header', $id, $h->no_doc);

            return $new;
        });
    }

    /** Riwayat harga (approve/reject), terbaru dulu; filter kategori dan barang opsional. */
    public static function history(int $category, int $item): array
    {
        return DB::table('tr_price_history_log as l')->leftJoin('accessories as a', 'a.id', '=', 'l.id_barang')->leftJoin('accessories_category as c', 'c.id', '=', 'l.id_category')
            ->leftJoin('users as p', 'p.id_user', '=', 'l.created_by')->leftJoin('users as r', 'r.id_user', '=', 'l.processed_by')
            ->when($category > 0, fn ($q) => $q->where('l.id_category', $category))->when($item > 0, fn ($q) => $q->where('l.id_barang', $item))
            ->orderByDesc('l.processed_date')->orderByDesc('l.id')->limit(500)
            ->get(['l.id', 'l.no_doc', 'l.processed_date', 'l.action', 'l.price_ref_new', 'l.price_ref_high_new', 'l.rejected_reason', 'a.id_stock', 'a.stock_name', 'a.spec',
                'c.nm_category', 'p.nm_lengkap as pengaju', 'r.nm_lengkap as approver'])
            ->map(fn ($r) => (array) $r)->all();
    }

    /** @return list<array<string,mixed>> baris detail siap simpan */
    private static function validateItems(int $category, mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $master = DB::table('accessories')->where('id_category', $category)->where('status', '1')->whereNull('deleted_date')
            ->get(['id', 'stock_name', 'price_ref', 'price_ref_high', 'price_ref_usd', 'price_ref_high_usd'])->keyBy('id');
        $rows = [];
        $seen = [];
        foreach ($raw as $item) {
            $item = is_array($item) ? $item : [];
            $low = self::price($item['price_ref_new'] ?? '');
            $high = self::price($item['price_ref_high_new'] ?? '');
            if ($low === false || $high === false) {
                self::fail('items', 'Harga baru harus berupa angka 0 atau lebih.');
            }
            if (! $low->isGreaterThan(0) && ! $high->isGreaterThan(0)) {
                continue;
            }
            $id = (int) ($item['id_barang'] ?? 0);
            $m = $master[$id] ?? null;
            if (! $m) {
                self::fail('items', 'Barang tidak termasuk barang aktif kategori dokumen.');
            }
            if (isset($seen[$id])) {
                self::fail('items', 'Barang '.$m->stock_name.' diajukan lebih dari satu kali.');
            }
            $seen[$id] = true;
            $expired = (int) ($item['expired'] ?? 1);
            if (! in_array($expired, self::EXPIRED, true)) {
                self::fail('items', 'Masa berlaku harga '.$m->stock_name.' tidak valid.');
            }
            $rows[] = ['id_barang' => $id,
                'price_ref_before' => (string) ($m->price_ref ?? 0), 'price_ref_high_before' => (string) ($m->price_ref_high ?? 0),
                'price_ref_usd_before' => (string) ($m->price_ref_usd ?? 0), 'price_ref_high_usd_before' => (string) ($m->price_ref_high_usd ?? 0),
                'price_ref_new' => (string) $low, 'price_ref_high_new' => (string) $high, 'price_ref_new_usd' => (string) $low, 'price_ref_high_new_usd' => (string) $high,
                'expired' => $expired];
        }
        if ($rows === []) {
            self::fail('items', 'Silakan masukkan minimal 1 harga baru barang yang diajukan!');
        }

        return $rows;
    }

    /** Kosong = 0; koma pemisah ribuan dibuang; negatif atau bukan angka = false. */
    private static function price(mixed $value): BigDecimal|false
    {
        $s = str_replace(',', '', trim((string) $value));
        if ($s === '') {
            return BigDecimal::zero();
        }
        if (preg_match('/^\d+(\.\d+)?$/', $s) !== 1) {
            return false;
        }
        $n = BigDecimal::of($s)->toScale(6, RoundingMode::HalfUp);

        return $n->isGreaterThan(self::MAX_PRICE) ? false : $n;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
