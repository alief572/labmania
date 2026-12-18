<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PR Stok dan Approval PR Stok Management (specs/docs-to-be/fr-nfr-pr-stok.md, USULAN menunggu BA; asal perilaku: RE request_pr_stok dan app_pr_stock Sendigs).
 * Status tidak disimpan, diturunkan dari kolom approval/penolakan/penutupan. Satu tingkat approval: Management. Alur: pembuat mengajukan, Management setuju atau tolak,
 * pembuat dapat mengedit PR ditolak lalu mengajukan ulang. Beda dari Sendigs (06-findings request_pr_stok): draf propose tidak ditulis ke master barang (F-PRS-03),
 * semua angka dihitung ulang server (F-PRS-06, F-PRS-11), batas propose ditegakkan server, nomor dikunci dan unik (F-PRS-10), izin dan kepemilikan dicek (F-PRS-01/02).
 */
class PrStok
{
    public const LABEL = ['menunggu_management' => 'Menunggu Approval Management', 'ditolak' => 'Ditolak oleh Management', 'disetujui' => 'Disetujui', 'ditutup' => 'Ditutup'];

    /** Dua tahap bawaan (tb_pr_flow_template di Sendigs kosong). */
    public const STAGES = ['PR — Direktur', 'Metode Pembelian'];

    public const MAX_QTY = '9999999999.99';

    public const MAX_ITEMS = 500;

    /** Max Stock = 1,5 x kebutuhan 1 bulan (BR-PRS-06). */
    public const MAX_FACTOR = '1.5';

    public const ATTEMPTS = 3;

    public static function status(object $r): string
    {
        return filled($r->closed_date ?? null) ? 'ditutup' : self::phase($r);
    }

    public static function phase(object $r): string
    {
        return match (true) {
            filled($r->tolak_by ?? null) => 'ditolak',
            filled($r->app_by ?? null) => 'disetujui',
            default => 'menunggu_management',
        };
    }

    /** Edit hanya sebelum Disetujui dan sebelum Ditutup (BR-PRS-19 Sendigs tidak memeriksa; di sini ditegakkan). */
    public static function editable(object $r): bool
    {
        return ! in_array(self::status($r), ['disetujui', 'ditutup'], true);
    }

    /** @return array{stage:int,state:string,text:string,meta:string,reason:?string,stages:list<array{no:int,name:string,state:string}>} */
    public static function progress(object $r): array
    {
        [$stage, $state, $text, $meta, $reason] = match (self::phase($r)) {
            'ditolak' => [1, 'reject', 'Ditolak — Direktur', '', trim((string) ($r->alasan_tolak ?? '')) ?: 'Pengajuan ditolak'],
            'menunggu_management' => [1, 'active', 'Menunggu Approval — Direktur', 'Belum masuk metode pembelian', null],
            'disetujui' => [2, 'active', 'Menentukan Metode Pembelian', 'Belum masuk metode pembelian', null],
        };
        $stages = [];
        foreach (self::STAGES as $i => $name) {
            $no = $i + 1;
            $stages[] = ['no' => $no, 'name' => $name, 'state' => $no < $stage ? 'done' : ($no === $stage ? $state : 'pending')];
        }

        return PrMetode::progress(['stage' => $stage, 'state' => $state, 'text' => $text, 'meta' => $meta, 'reason' => $reason, 'stages' => $stages], $r, 'stok');
    }

    // ---- akses -----------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && Permissions::allows($user, 'approval_pr_stok_management', 'View');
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
        $r = DB::table('pr_stok_header')->where('id', $id)->first() ?? abort(404);
        abort_unless(self::canView($r), 403);

        return $r;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HalfUp);
    }

    private static function plain(BigDecimal $v): string
    {
        $s = (string) $v->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    // ---- data form (Re-Order Point) ----------------------------------------------------------------------------------------------

    public static function categories(): array
    {
        return DB::table('accessories_category')->whereNull('deleted_date')->orderBy('nm_category')->get(['id', 'nm_category'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nama' => strtoupper((string) $c->nm_category)])->all();
    }

    /**
     * Barang kategori yang dapat diajukan beserta kebutuhan 1 bulan (jumlah semua budget), stok (jumlah gudang stok aktif), batas Max, dan default propose.
     * $include: id barang yang sudah ada di PR yang sedang diedit (tetap tampil walau kini nonaktif).
     *
     * @param  list<int>  $include
     * @return list<array<string,mixed>>
     */
    public static function reorder(int $category, array $include = []): array
    {
        abort_unless(DB::table('accessories_category')->where('id', $category)->whereNull('deleted_date')->exists(), 404);
        $items = DB::table('accessories as a')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->leftJoin('ms_satuan as p', 'p.id', '=', 'a.id_unit_gudang')
            ->where('a.id_category', $category)->whereNull('a.deleted_date')
            ->where(fn ($q) => $q->where('a.status', '1')->when($include, fn ($z) => $z->orWhereIn('a.id', $include)))
            ->orderBy('a.id')->get(['a.id', 'a.id_stock', 'a.stock_name', 'a.spec', 'a.no_coa', 'a.nm_coa', 'a.konversi', 'a.price_ref_use', 'a.status', 'u.code as satuan', 'p.code as packing']);
        $ids = $items->pluck('id')->all();
        $need = $ids ? DB::table('budget_rutin_detail')->whereIn('id_barang', $ids)->selectRaw('id_barang, SUM(kebutuhan_month) as kebutuhan, MIN(id) as first_id')->groupBy('id_barang')->get()->keyBy('id_barang') : collect();
        $price = $need->isEmpty() ? collect() : DB::table('budget_rutin_detail')->whereIn('id', $need->pluck('first_id'))->pluck('price_reference', 'id_barang');
        $stock = $ids ? DB::table('warehouse_stock as s')->join('warehouse as w', 'w.id', '=', 's.id_gudang')->whereIn('s.id_material', $ids)->whereNull('w.deleted_date')
            ->where('w.jenis', 'stok')->where('w.status', 'Y')->selectRaw('s.id_material, SUM(s.qty_stock) as stok')->groupBy('s.id_material')->pluck('stok', 'id_material') : collect();
        $rows = [];
        foreach ($items as $i) {
            $kebutuhan = BigDecimal::of((string) ($need[$i->id]->kebutuhan ?? 0));
            $stok = BigDecimal::of((string) ($stock[$i->id] ?? 0));
            $max = $kebutuhan->multipliedBy(self::MAX_FACTOR)->toScale(0, RoundingMode::Ceiling);
            $default = $kebutuhan->multipliedBy(self::MAX_FACTOR)->minus($stok)->toScale(0, RoundingMode::Ceiling);
            $default = $default->isNegative() ? BigDecimal::zero() : ($default->isGreaterThan($max) ? $max : $default);
            $rows[] = ['id' => (int) $i->id, 'kode' => $i->id_stock ?: '-', 'nama' => $i->stock_name, 'spec' => $i->spec, 'coa' => trim($i->no_coa.' '.$i->nm_coa) ?: null,
                'kebutuhan' => self::plain($kebutuhan), 'stok' => self::plain($stok), 'max' => (string) $max, 'default' => (string) $default,
                'satuan' => strtoupper((string) ($i->satuan ?: 'PCS')), 'packing' => strtoupper((string) ($i->packing ?: '')), 'konversi' => (string) BigDecimal::of((string) $i->konversi)->toScale(2),
                'harga' => self::money(self::unitPrice($price[$i->id] ?? null, $i->price_ref_use)), 'aktif' => $i->status === '1'];
        }

        return $rows;
    }

    /** Harga snapshot: harga Budget Stock bila > 0, selain itu harga acuan master (BR-PRS-14; 0 di budget dianggap belum ada). */
    private static function unitPrice(mixed $budget, mixed $master): BigDecimal
    {
        $b = BigDecimal::of((string) ($budget ?? 0));

        return $b->isPositive() ? $b : BigDecimal::of((string) ($master ?? 0));
    }

    // ---- penomoran --------------------------------------------------------------------------------------------------------------

    /** P{yymm}{5} untuk no_pengajuan dan PR{yymm}{5} untuk no_pr, reset bulanan, dikunci; tidak dipotong diam-diam. */
    public static function nextNumber(string $column, string $prefix): string
    {
        $stem = $prefix.now()->format('ym');
        $max = 0;
        foreach (DB::table('pr_stok_header')->where($column, 'like', $stem.'%')->lockForUpdate()->pluck($column) as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor '.$prefix.' bulan ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- simpan ---------------------------------------------------------------------------------------------------------------

    /**
     * Validasi input header dan item. Item dengan qty kosong atau 0 diabaikan; minimal satu item berqty > 0.
     *
     * @return array{tingkat:string,tgl:string,items:array<int,array{qty:BigDecimal,note:?string}>}
     */
    private static function input(array $in): array
    {
        $tingkat = (string) ($in['tingkat_pr'] ?? 'normal');
        if (! in_array($tingkat, ['normal', 'urgent'], true)) {
            self::fail('tingkat_pr', 'Tingkat PR harus Normal atau Urgent.');
        }
        $tgl = (string) ($in['tgl_dibutuhkan'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) !== 1 || ! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
            self::fail('tgl_dibutuhkan', 'Tanggal dibutuhkan wajib diisi dengan tanggal yang valid.');
        }
        $raw = is_array($in['items'] ?? null) ? array_values($in['items']) : [];
        if (count($raw) > self::MAX_ITEMS) {
            self::fail('items', 'Item maksimal '.self::MAX_ITEMS.' barang.');
        }
        $items = [];
        foreach ($raw as $row) {
            $id = (int) ($row['id_barang'] ?? 0);
            $q = trim(str_replace(',', '', (string) ($row['qty'] ?? '')));
            if ($q === '') {
                continue;
            }
            if ($id < 1 || preg_match('/^\d+(\.\d{1,2})?$/', $q) !== 1) {
                self::fail('items', 'Propose harus angka tidak negatif dengan maksimal 2 desimal.');
            }
            $qty = BigDecimal::of($q);
            if ($qty->isGreaterThan(self::MAX_QTY)) {
                self::fail('items', 'Propose melebihi batas yang diizinkan.');
            }
            if (isset($items[$id])) {
                self::fail('items', 'Barang tidak boleh dobel dalam satu PR.');
            }
            if ($qty->isPositive()) {
                $note = trim((string) ($row['note'] ?? ''));
                if (mb_strlen($note) > 255) {
                    self::fail('items', 'Keterangan maksimal 255 karakter.');
                }
                $items[$id] = ['qty' => $qty, 'note' => $note === '' ? null : $note];
            }
        }
        if ($items === []) {
            self::fail('items', 'Isi propose minimal 1 barang sebelum membuat PR.');
        }

        return ['tingkat' => $tingkat, 'tgl' => $tgl, 'items' => $items];
    }

    /**
     * Bangun baris detail dan total dari data server: batas Max, konversi, harga snapshot (BR-PRS-05, BR-PRS-08, BR-PRS-14).
     *
     * @param  list<int>  $existing  id barang yang sudah di PR (boleh nonaktif saat edit)
     * @return array{rows:list<array<string,mixed>>,qty:BigDecimal,budget:BigDecimal,pengajuan:BigDecimal}
     */
    private static function build(int $category, array $items, array $existing = []): array
    {
        $catalog = collect(self::reorder($category, $existing))->keyBy('id');
        $rows = [];
        $qtyTotal = BigDecimal::zero();
        $pengajuan = BigDecimal::zero();
        foreach ($items as $id => $it) {
            $c = $catalog->get($id) ?? self::fail('items', 'Barang #'.$id.' bukan barang aktif kategori ini.');
            if (! $c['aktif'] && ! in_array($id, $existing, true)) {
                self::fail('items', 'Barang '.$c['nama'].' sudah nonaktif.');
            }
            $konversi = BigDecimal::of($c['konversi']);
            if (! $konversi->isPositive()) {
                self::fail('items', 'Konversi satuan barang '.$c['nama'].' harus lebih dari 0.');
            }
            if ($it['qty']->isGreaterThan(BigDecimal::of($c['max']))) {
                self::fail('items', 'Propose '.$c['nama'].' ('.self::plain($it['qty']).') tidak boleh lebih dari Max Stock ('.$c['max'].').');
            }
            $price = BigDecimal::of($c['harga']);
            $pengajuan = $pengajuan->plus($it['qty']->multipliedBy($price)->toScale(2, RoundingMode::HalfUp));
            $qtyTotal = $qtyTotal->plus($it['qty']);
            $rows[] = ['id_barang' => $id, 'qty' => self::money($it['qty']), 'qty_pack' => (string) $it['qty']->dividedBy($konversi, 2, RoundingMode::HalfUp), 'harga' => self::money($price),
                'kebutuhan' => self::money(BigDecimal::of($c['kebutuhan'])), 'stok' => (string) BigDecimal::of($c['stok'])->toScale(4, RoundingMode::HalfUp), 'status_app' => 'N', 'note' => $it['note']];
        }
        // Nilai Budget = jumlah kebutuhan x harga seluruh barang aktif kategori (BR-PRS-05), dihitung per barang sekali (bukan per baris budget).
        $budget = BigDecimal::zero();
        foreach ($catalog as $c) {
            if ($c['aktif']) {
                $budget = $budget->plus(BigDecimal::of($c['kebutuhan'])->multipliedBy(BigDecimal::of($c['harga']))->toScale(2, RoundingMode::HalfUp));
            }
        }

        return ['rows' => $rows, 'qty' => $qtyTotal, 'budget' => $budget, 'pengajuan' => $pengajuan];
    }

    /** Buat PR. Hanya yang punya hak tambah (dicek controller); pembuat = pengguna aktif. */
    public static function create(array $in): object
    {
        $v = self::input($in);
        $category = (int) ($in['id_category'] ?? 0);
        if ($category < 1) {
            self::fail('id_category', 'Pilih kategori terlebih dahulu.');
        }

        return DB::transaction(function () use ($v, $category) {
            $b = self::build($category, $v['items']);
            $now = now();
            $id = DB::table('pr_stok_header')->insertGetId(['no_pengajuan' => self::nextNumber('no_pengajuan', 'P'), 'no_pr' => self::nextNumber('no_pr', 'PR'), 'id_category' => $category,
                'tgl_pr' => $now->toDateString(), 'tgl_dibutuhkan' => $v['tgl'], 'tingkat_pr' => $v['tingkat'], 'qty_propose' => self::money($b['qty']), 'nilai_budget' => self::money($b['budget']),
                'nilai_pengajuan' => self::money($b['pengajuan']), 'no_rev' => 0, 'created_by' => Auth::id(), 'created_date' => $now]);
            DB::table('pr_stok_detail')->insert(array_map(fn ($r) => ['id_pr_stok' => $id] + $r, $b['rows']));
            $fresh = DB::table('pr_stok_header')->where('id', $id)->first();
            write_log('PR Stok', 'Tambah', 'Tambah PR Stok '.$fresh->no_pr, ['new' => (array) $fresh, 'detail' => count($b['rows']).' barang'], 'pr_stok_header', $id, $fresh->no_pr);

            return $fresh;
        }, self::ATTEMPTS);
    }

    /** Edit PR (revisi): hanya pembuat atau Superadmin, hanya sebelum Disetujui/Ditutup. Mengosongkan approval dan penolakan, menaikkan no_rev. */
    public static function update(int $id, array $in): object
    {
        $v = self::input($in);

        return DB::transaction(function () use ($id, $v) {
            $old = DB::table('pr_stok_header')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless(self::own($old) || self::superadmin(), 403);
            if (! self::editable($old)) {
                self::fail('status', 'PR dengan status '.self::LABEL[self::status($old)].' tidak dapat diedit.');
            }
            $existing = DB::table('pr_stok_detail')->where('id_pr_stok', $id)->lockForUpdate()->pluck('id_barang')->map(fn ($x) => (int) $x)->all();
            $b = self::build((int) $old->id_category, $v['items'], $existing);
            $now = now();
            DB::table('pr_stok_detail')->where('id_pr_stok', $id)->delete();
            DB::table('pr_stok_detail')->insert(array_map(fn ($r) => ['id_pr_stok' => $id] + $r, $b['rows']));
            DB::table('pr_stok_header')->where('id', $id)->update(['tgl_dibutuhkan' => $v['tgl'], 'tingkat_pr' => $v['tingkat'], 'qty_propose' => self::money($b['qty']),
                'nilai_budget' => self::money($b['budget']), 'nilai_pengajuan' => self::money($b['pengajuan']), 'no_rev' => $old->no_rev + 1,
                'app_by' => null, 'app_date' => null, 'catatan_app' => null, 'tolak_by' => null, 'tolak_date' => null, 'alasan_tolak' => null, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            $fresh = DB::table('pr_stok_header')->where('id', $id)->first();
            write_log('PR Stok', 'Edit', 'Update PR Stok '.$old->no_pr.' (rev '.$fresh->no_rev.')', ['old' => (array) $old, 'new' => (array) $fresh, 'detail' => count($b['rows']).' barang'], 'pr_stok_header', $id, $old->no_pr);

            return $fresh;
        }, self::ATTEMPTS);
    }

    // ---- keputusan Management ---------------------------------------------------------------------------------------------------

    /**
     * Keputusan Management. Setuju: $in['setuju'] = id barang yang disetujui (minimal 1); barang lain berstatus Ditolak (D). Tolak: alasan wajib, detail tetap N.
     *
     * @param  'setuju'|'tolak'  $aksi
     */
    public static function decide(int $id, string $aksi, array $in): object
    {
        return DB::transaction(function () use ($id, $aksi, $in) {
            $old = DB::table('pr_stok_header')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if (self::status($old) !== 'menunggu_management') {
                self::fail('status', 'PR berstatus '.self::LABEL[self::status($old)].'; tidak berada pada tahap Management.');
            }
            if (self::own($old) && ! self::superadmin()) {
                self::fail('pembuat', 'Anda tidak dapat memproses PR yang Anda buat sendiri.');
            }
            $note = trim((string) ($in['catatan'] ?? '')) ?: null;
            $now = now();
            if ($aksi === 'setuju') {
                $details = DB::table('pr_stok_detail')->where('id_pr_stok', $id)->lockForUpdate()->get(['id', 'id_barang']);
                $chosen = array_map('intval', (array) ($in['setuju'] ?? []));
                $valid = $details->pluck('id_barang')->map(fn ($x) => (int) $x)->all();
                if (array_diff($chosen, $valid)) {
                    self::fail('setuju', 'Ada barang yang bukan bagian dari PR ini.');
                }
                if ($chosen === []) {
                    self::fail('setuju', 'Pilih minimal 1 barang yang disetujui, atau gunakan Reject.');
                }
                foreach ($details as $d) {
                    DB::table('pr_stok_detail')->where('id', $d->id)->update(['status_app' => in_array((int) $d->id_barang, $chosen, true) ? 'Y' : 'D', 'app_by' => Auth::id(), 'app_date' => $now]);
                }
                $new = ['app_by' => Auth::id(), 'app_date' => $now, 'catatan_app' => $note, 'tolak_by' => null, 'tolak_date' => null, 'alasan_tolak' => null];
            } else {
                $reason = trim((string) ($in['alasan'] ?? ''));
                if ($reason === '') {
                    self::fail('alasan', 'Alasan reject wajib diisi.');
                }
                $new = ['tolak_by' => Auth::id(), 'tolak_date' => $now, 'alasan_tolak' => $reason, 'catatan_app' => $note];
            }
            DB::table('pr_stok_header')->where('id', $id)->update($new + ['updated_by' => Auth::id(), 'updated_date' => $now]);
            $fresh = DB::table('pr_stok_header')->where('id', $id)->first();
            write_log('PR Stok', $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').'PR Stok '.$old->no_pr, ['old' => (array) $old, 'new' => (array) $fresh], 'pr_stok_header', $id, $old->no_pr);

            return $fresh;
        }, self::ATTEMPTS);
    }

    public static function close(int $id, string $alasan): object
    {
        return DB::transaction(function () use ($id, $alasan) {
            $old = DB::table('pr_stok_header')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless(self::own($old) || self::superadmin(), 403);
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
            DB::table('pr_stok_header')->where('id', $id)->update($new);
            write_log('PR Stok', 'Close', 'Close PR Stok '.$old->no_pr, ['old' => (array) $old, 'new' => array_merge((array) $old, $new)], 'pr_stok_header', $id, $old->no_pr);

            return DB::table('pr_stok_header')->where('id', $id)->first();
        });
    }

    /** Detail PR untuk layar dan cetak: barang, satuan, dan angka tersimpan. */
    public static function items(int $id)
    {
        return DB::table('pr_stok_detail as d')->join('accessories as a', 'a.id', '=', 'd.id_barang')->leftJoin('ms_satuan as u', 'u.id', '=', 'a.id_unit')->leftJoin('ms_satuan as p', 'p.id', '=', 'a.id_unit_gudang')
            ->where('d.id_pr_stok', $id)->orderBy('d.id')
            ->get(['d.id', 'd.id_barang', 'd.qty', 'd.qty_pack', 'd.harga', 'd.kebutuhan', 'd.stok', 'd.status_app', 'd.note', 'a.id_stock', 'a.stock_name', 'a.spec', 'a.konversi', 'u.code as satuan', 'p.code as packing']);
    }
}
