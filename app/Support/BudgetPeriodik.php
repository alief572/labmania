<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Budget Pembayaran Periodik dan Approval Perubahan Budget (specs/docs-to-be/fr-nfr-budget-periodik.md, USULAN menunggu BA;
 * asal perilaku: RE budget_periodik + approval_perubahan_budget Sendigs, BR-BP-01..10, BR-APB-01..08; logika murni = port Budget_logic).
 * Master ms_budget_rutin tidak pernah diubah langsung: perubahan diajukan sebagai BG-YYMM-NNN lalu diputuskan per baris (A/R) dan baru berlaku setelah disetujui.
 * Beda dari Sendigs (06-findings): COA wajib GL level 5 (F-BP-03), hanya keputusan A/R (F-BP-04), pengaju tidak memutuskan BG sendiri, nomor berkunci,
 * Proses Budget menjumlahkan dengan benar dan upsert (F-BP-01, F-BP-02, F-BP-05, F-BP-06), pelaku = id_user, semua tulis dicatat.
 */
class BudgetPeriodik
{
    public const FIELDS = ['coa', 'nama', 'tipe', 'tanggal', 'nilai', 'masa_berlaku', 'masa_awal', 'aktif'];

    public const LABELS = ['coa' => 'Post pengeluaran', 'nama' => 'Nama barang / jasa', 'tipe' => 'Bulanan / Tahunan', 'tanggal' => 'Jadwal pembayaran',
        'nilai' => 'Perkiraan biaya', 'masa_berlaku' => 'Masa berlaku', 'masa_awal' => 'Sudah dibayar sebelumnya', 'aktif' => 'Status'];

    public const KINDS = ['new' => ['P', 'Item baru'], 'edit' => ['W', 'Ubah'], 'off' => ['R', 'Nonaktifkan'], 'on' => ['A', 'Aktifkan']];

    public const KATEGORI = 'PEMBAYARAN PERIODIK';

    public const ATTEMPTS = 3;

    public const MAX_ROWS = 300;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- logika murni (port Budget_logic) --------------------------------------------------------------------------------------

    /** Bentuk baku satu baris supaya perbandingan master dan draf tidak terkecoh oleh tipe data. */
    public static function normalize(array $r): array
    {
        $nilai = str_replace(',', '', trim((string) ($r['nilai'] ?? 0)));

        return [
            'id' => isset($r['id']) && $r['id'] !== '' && $r['id'] !== null ? (int) $r['id'] : null,
            'coa' => trim((string) ($r['coa'] ?? '')),
            'nama' => trim((string) ($r['nama'] ?? '')),
            'tipe' => ($r['tipe'] ?? 'bulan') === 'tahun' ? 'tahun' : 'bulan',
            'tanggal' => trim((string) ($r['tanggal'] ?? '')),
            'nilai' => is_numeric($nilai) ? round((float) $nilai, 2) : 0.0,
            'masa_berlaku' => max(0, (int) ($r['masa_berlaku'] ?? 0)),
            'masa_awal' => max(0, (int) ($r['masa_awal'] ?? 0)),
            'aktif' => ! isset($r['aktif']) || (int) $r['aktif'] ? 1 : 0,
        ];
    }

    public static function isBlankNew(array $r): bool
    {
        $n = self::normalize($r);

        return $n['id'] === null && $n['nama'] === '' && $n['nilai'] <= 0;
    }

    /** Pembayaran yang sudah terpakai: sebelum sistem + disetujui di sistem. */
    public static function used(array $r, int $inSys): int
    {
        $n = self::normalize($r);

        return $n['masa_awal'] + ($n['id'] === null ? 0 : $inSys);
    }

    /** Item masih berlaku: aktif dan masa berlakunya belum habis. */
    public static function isActive(array $r, int $inSys): bool
    {
        $n = self::normalize($r);

        return $n['aktif'] === 1 && ! ($n['masa_berlaku'] > 0 && self::used($r, $inSys) >= $n['masa_berlaku']);
    }

    /**
     * @param  array<int,int>  $inSysById
     * @return array{n:int,act:int,bln:float,thn:float}
     */
    public static function summary(array $rows, array $inSysById): array
    {
        $out = ['n' => count($rows), 'act' => 0, 'bln' => 0.0, 'thn' => 0.0];
        foreach ($rows as $r) {
            $n = self::normalize($r);
            if (! self::isActive($r, (int) ($inSysById[$n['id'] ?? 0] ?? 0))) {
                continue;
            }
            $out['act']++;
            $out[$n['tipe'] === 'tahun' ? 'thn' : 'bln'] += $n['nilai'];
        }

        return $out;
    }

    private static function validSchedule(string $tipe, string $tanggal): bool
    {
        if ($tipe === 'tahun') {
            return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $tanggal, $m) === 1 && checkdate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        return ctype_digit($tanggal) && (int) $tanggal >= 1 && (int) $tanggal <= 31;
    }

    /**
     * Validasi draf seperti mSave. Mengembalikan pesan galat pertama, atau null bila lolos.
     *
     * @param  array<int,int>  $inSysById
     */
    public static function validate(array $draft, array $inSysById, array $master = []): ?string
    {
        $old = [];
        foreach ($master as $m) {
            $n = self::normalize($m);
            $old[$n['id'] ?? 0] = $n;
        }
        $rows = array_values(array_filter($draft, fn ($r) => ! self::isBlankNew($r)));
        if (! $rows) {
            return 'Isi minimal satu item budget sebelum mengajukan.';
        }
        foreach ($rows as $r) {
            $n = self::normalize($r);
            if ($n['nama'] === '') {
                return 'Nama barang / jasa wajib diisi.';
            }
            if (! ($n['nilai'] > 0)) {
                return 'Perkiraan biaya "'.$n['nama'].'" harus lebih dari 0.';
            }
            $used = self::used($r, (int) ($inSysById[$n['id'] ?? 0] ?? 0));
            if ($n['masa_berlaku'] > 0 && $n['masa_berlaku'] < $used) {
                return 'Masa berlaku "'.$n['nama'].'" tidak boleh kurang dari '.$used.' kali.';
            }
            if ($n['coa'] === '') {
                return 'Post pengeluaran "'.$n['nama'].'" wajib dipilih.';
            }
            // Jadwal hanya diperiksa untuk item baru atau yang jadwalnya diubah: data lama yang bentuknya tak lazim tidak menghalangi perubahan lain.
            $o = $n['id'] === null ? null : ($old[$n['id']] ?? null);
            if (($o === null || $o['tipe'] !== $n['tipe'] || $o['tanggal'] !== $n['tanggal']) && ! self::validSchedule($n['tipe'], $n['tanggal'])) {
                return 'Jadwal pembayaran "'.$n['nama'].'" tidak valid.';
            }
        }

        return null;
    }

    /**
     * mDiff: baris perubahan antara master dan draf. Baris master yang tidak ada di draf dianggap tidak berubah.
     *
     * @return list<array{kind:string,id:?int,before:?array,after:array,fields:list<string>}>
     */
    public static function diff(array $master, array $draft): array
    {
        $byId = [];
        foreach ($master as $m) {
            $n = self::normalize($m);
            $byId[$n['id'] ?? 0] = $n;
        }
        $out = [];
        foreach ($draft as $r) {
            if (self::isBlankNew($r)) {
                continue;
            }
            $a = self::normalize($r);
            if ($a['id'] === null) {
                $out[] = ['kind' => 'new', 'id' => null, 'before' => null, 'after' => $a, 'fields' => []];

                continue;
            }
            if (! isset($byId[$a['id']])) {
                continue; // id tidak dikenal: kepemilikan diperiksa pemanggil
            }
            $o = $byId[$a['id']];
            $changed = [];
            foreach (self::FIELDS as $k) {
                $same = $k === 'nilai' ? abs($o[$k] - $a[$k]) < 0.005 : $o[$k] === $a[$k];
                if (! $same) {
                    $changed[] = $k;
                }
            }
            if ($changed) {
                $kind = count($changed) === 1 && $changed[0] === 'aktif' ? ($a['aktif'] ? 'on' : 'off') : 'edit';
                $out[] = ['kind' => $kind, 'id' => $a['id'], 'before' => $o, 'after' => $a, 'fields' => $changed];
            }
        }

        return $out;
    }

    /** Nilai yang ditulis ke ms_budget_rutin saat satu baris perubahan disetujui. */
    public static function applyLine(array $line, int $dept): array
    {
        $after = $line['after'];
        if ($line['kind'] === 'new') {
            return ['op' => 'insert', 'data' => array_intersect_key($after, array_flip(self::FIELDS)) + ['departement' => $dept]];
        }
        $set = [];
        foreach ($line['fields'] as $k) {
            if (in_array($k, self::FIELDS, true)) {
                $set[$k] = $after[$k];
            }
        }

        return ['op' => 'update', 'id' => (int) $line['id_budget'], 'data' => $set];
    }

    public static function valueText(string $field, mixed $v): string
    {
        return match ($field) {
            'nilai' => number_format((float) $v, 0, ',', '.'),
            'masa_berlaku' => (int) $v > 0 ? (int) $v.' kali' : 'Selalu',
            'tipe' => $v === 'tahun' ? 'Tahunan' : 'Bulanan',
            'aktif' => (int) $v ? 'Aktif' : 'Nonaktif',
            default => $v === '' || $v === null ? '-' : (string) $v,
        };
    }

    /** "Tgl 5" untuk bulanan, "5 Mar" untuk tahunan (hanya tanggal dan bulan yang bermakna). */
    public static function scheduleText(string $tipe, ?string $tanggal): string
    {
        $t = trim((string) $tanggal);
        if ($t === '') {
            return '-';
        }
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        if ($tipe === 'tahun') {
            return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $t, $m) === 1 && checkdate((int) $m[1], (int) $m[2], (int) $m[3]) ? (int) $m[2].' '.$bulan[(int) $m[1] - 1] : $t;
        }

        return ctype_digit($t) ? 'Tgl '.(int) $t : $t;
    }

    // ---- akses --------------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    /**
     * Departemen aktif untuk pilihan "+ New".
     *
     * @return array<int,string>
     */
    public static function departments(): array
    {
        return DB::table('ms_departemen')->where('aktif', 1)->orderBy('nama')->pluck('nama', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public static function departmentName(int $id): string
    {
        return (string) (DB::table('ms_departemen')->where('id', $id)->value('nama') ?? abort(404));
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    /**
     * Pemakaian pembayaran periodik per item master: in_sys (pembayaran disetujui), pend (menunggu), rej (penolakan terakhir).
     * Sumbernya modul pengajuan_rutin Sendigs yang belum ada di Labmania, jadi nol; ganti isi fungsi ini saat modul itu di-clone.
     *
     * @param  list<int>  $ids
     * @return array<int,array{in_sys:int,pend:int,rej:?array}>
     */
    public static function usage(array $ids): array
    {
        return array_fill_keys($ids, ['in_sys' => 0, 'pend' => 0, 'rej' => null]);
    }

    /**
     * Master satu departemen (urut COA lalu nama) atau semua departemen.
     *
     * @return list<array<string,mixed>>
     */
    public static function masters(?int $dept = null): array
    {
        $rows = DB::table('ms_budget_rutin')->when($dept !== null, fn ($q) => $q->where('departement', $dept))->orderBy('coa')->orderBy('nama')->orderBy('id')->get();
        $use = self::usage($rows->pluck('id')->map(fn ($i) => (int) $i)->all());

        return $rows->map(fn ($r) => self::normalize((array) $r) + ['departement' => (int) $r->departement, 'in_sys' => $use[(int) $r->id]['in_sys'], 'pend' => $use[(int) $r->id]['pend'],
            'rej' => $use[(int) $r->id]['rej']])->all();
    }

    private static function inSysMap(array $masters): array
    {
        $map = [];
        foreach ($masters as $m) {
            $map[$m['id']] = $m['in_sys'];
        }

        return $map;
    }

    private static function lineRow(object $l): array
    {
        return ['id' => (int) $l->id, 'kind' => $l->kind, 'id_budget' => $l->id_budget === null ? null : (int) $l->id_budget,
            'before' => $l->before_json ? self::normalize(json_decode($l->before_json, true) ?: []) : null,
            'after' => self::normalize(json_decode($l->after_json, true) ?: []), 'fields' => $l->fields === null || $l->fields === '' ? [] : explode(',', $l->fields),
            'decision' => $l->decision, 'note' => (string) $l->note, 'decided_by' => $l->decided_by, 'decided_date' => $l->decided_date];
    }

    /**
     * Perubahan budget (BG) beserta barisnya, terbaru dulu. Filter opsional: departemen, status (pending|done), nomor.
     *
     * @return array<string,array<string,mixed>> no_bg => BG
     */
    public static function bgs(?int $dept = null, ?string $status = null, ?string $no = null): array
    {
        $heads = DB::table('tr_budget_bg as b')->join('ms_departemen as d', 'd.id', '=', 'b.departement')->leftJoin('users as u', 'u.id_user', '=', 'b.created_by')
            ->when($dept !== null, fn ($q) => $q->where('b.departement', $dept))->when($status !== null, fn ($q) => $q->where('b.status', $status))->when($no !== null, fn ($q) => $q->where('b.no_bg', $no))
            ->orderByDesc('b.id')->get(['b.id', 'b.no_bg', 'b.departement', 'b.status', 'b.created_by', 'b.created_date', 'b.decided_date', 'd.nama as dept_name', 'u.nm_lengkap as by_name']);
        $out = [];
        foreach ($heads as $h) {
            $out[$h->no_bg] = ['id' => (int) $h->id, 'no' => $h->no_bg, 'dept' => (int) $h->departement, 'dept_name' => $h->dept_name, 'status' => $h->status, 'created_by' => (int) $h->created_by,
                'by' => $h->by_name, 'at' => $h->created_date, 'decided_date' => $h->decided_date, 'lines' => []];
        }
        if ($out) {
            foreach (DB::table('tr_budget_bg_line')->whereIn('no_bg', array_keys($out))->orderBy('id')->get() as $l) {
                $out[$l->no_bg]['lines'][] = self::lineRow($l);
            }
        }

        return $out;
    }

    /** Master + usulan BG pending (nilai `after`) supaya ringkasan di daftar juga menghitung yang belum disetujui. */
    private static function withPending(array $list, ?array $bg): array
    {
        if (! $bg) {
            return $list;
        }
        $byBudget = [];
        foreach ($bg['lines'] as $l) {
            if ($l['id_budget'] !== null) {
                $byBudget[$l['id_budget']] = $l['after'];
            }
        }
        foreach ($list as $i => $m) {
            if (isset($byBudget[(int) $m['id']])) {
                $list[$i] = array_merge($m, $byBudget[(int) $m['id']], ['id' => $m['id']]);
            }
        }
        foreach ($bg['lines'] as $l) {
            if ($l['kind'] === 'new') {
                $list[] = $l['after'];
            }
        }

        return $list;
    }

    /**
     * Ringkasan per departemen (baris daftar), peta master per departemen, dan BG pending per departemen.
     *
     * @return array{rows:list<array<string,mixed>>,byDept:array<int,list<array<string,mixed>>>,pending:array<int,array<string,mixed>>}
     */
    public static function overview(): array
    {
        $masters = self::masters();
        $byDept = [];
        foreach ($masters as $m) {
            $byDept[$m['departement']][] = $m;
        }
        $pending = $last = [];
        foreach (self::bgs() as $bg) { // terbaru dulu
            if ($bg['status'] === 'pending' && ! isset($pending[$bg['dept']])) {
                $pending[$bg['dept']] = $bg;
            }
            if ($bg['status'] === 'done' && ! isset($last[$bg['dept']])) {
                $last[$bg['dept']] = $bg;
            }
        }
        $names = DB::table('ms_departemen')->pluck('nama', 'id')->all();
        $rows = [];
        foreach (array_unique(array_merge(array_keys($byDept), array_keys($pending))) as $d) {
            $list = $byDept[$d] ?? [];
            $rows[] = ['dept' => (int) $d, 'name' => (string) ($names[$d] ?? $d), 'sum' => self::summary(self::withPending($list, $pending[$d] ?? null), self::inSysMap($list)),
                'pending' => $pending[$d] ?? null, 'last' => $last[$d] ?? null];
        }

        return ['rows' => $rows, 'byDept' => $byDept, 'pending' => $pending];
    }

    // ---- ajukan perubahan (BG) ------------------------------------------------------------------------------------------------

    /** BG-YYMM-NNN, reset bulanan, dikunci; dipanggil di dalam transaksi. */
    private static function nextNo(): string
    {
        $stem = 'BG-'.now()->format('ym').'-';
        $max = 0;
        foreach (DB::table('tr_budget_bg')->where('no_bg', 'like', $stem.'%')->lockForUpdate()->pluck('no_bg') as $no) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{3})$/', (string) $no, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 999) {
            self::fail('nomor', 'Nomor BG bulan ini sudah mencapai batas 999.');
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Nomor BG berikutnya untuk ditampilkan di form (tanpa mengunci). */
    public static function previewNo(): string
    {
        $stem = 'BG-'.now()->format('ym').'-';
        $max = 0;
        foreach (DB::table('tr_budget_bg')->where('no_bg', 'like', $stem.'%')->pluck('no_bg') as $no) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{3})$/', (string) $no, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Nama COA GL level 5; ValidationException bila GL tidak terjangkau.
     *
     * @return array<string,string>
     */
    private static function coaNames(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
        if ($codes === []) {
            return [];
        }
        try {
            return Coa::query()->whereIn('no_perkiraan', $codes)->pluck('nama', 'no_perkiraan')->all();
        } catch (QueryException $e) {
            report($e);
            self::fail('coa', PettyCash::COA_DOWN);
        }
    }

    /**
     * Ajukan perubahan satu departemen (BR-BP-06 – BR-BP-08). $rows = draf seluruh baris form. Pesan galat pertama dikembalikan sebagai ValidationException.
     *
     * @param  list<array<string,mixed>>  $rows
     */
    public static function createBg(int $dept, array $rows): object
    {
        DB::table('ms_departemen')->where('id', $dept)->exists() || abort(404);
        if (! array_is_list($rows) || count($rows) > self::MAX_ROWS) {
            self::fail('rows', 'Data tidak valid. Muat ulang halaman lalu coba lagi.');
        }
        foreach ($rows as $r) {
            if (! is_array($r)) {
                self::fail('rows', 'Data tidak valid. Muat ulang halaman lalu coba lagi.');
            }
        }

        return DB::transaction(function () use ($dept, $rows) {
            // Kunci baris departemen: dua permintaan bersamaan untuk departemen yang sama diproses bergantian, jadi cek pending di bawah tidak bisa dilewati.
            DB::table('ms_departemen')->where('id', $dept)->lockForUpdate()->first();
            $master = self::masters($dept);
            $ownIds = array_column($master, 'id');
            foreach ($rows as $r) {
                $id = $r['id'] ?? null;
                if ($id !== null && $id !== '' && ! in_array((int) $id, $ownIds, true)) {
                    self::fail('rows', 'Data budget tidak sesuai dengan departemen ini. Muat ulang halaman lalu coba lagi.');
                }
            }
            if ($msg = self::validate($rows, self::inSysMap($master), $master)) {
                self::fail('rows', $msg);
            }
            $draft = array_values(array_filter($rows, fn ($r) => ! self::isBlankNew($r)));
            $names = self::coaNames(array_map(fn ($r) => self::normalize($r)['coa'], $draft));
            foreach ($draft as $r) {
                $n = self::normalize($r);
                if (! isset($names[$n['coa']])) {
                    self::fail('rows', 'Post pengeluaran "'.$n['nama'].'" ('.$n['coa'].') tidak ditemukan di daftar COA (GL level 5).');
                }
            }
            if ($pending = DB::table('tr_budget_bg')->where('departement', $dept)->where('status', 'pending')->first()) {
                self::fail('rows', 'Masih ada perubahan '.$pending->no_bg.' yang menunggu Approval Perubahan Budget untuk departemen ini.');
            }
            $lines = self::diff($master, $rows);
            if (! $lines) {
                self::fail('rows', 'Tidak ada perubahan untuk disimpan.');
            }
            $no = self::nextNo();
            $id = DB::table('tr_budget_bg')->insertGetId(['no_bg' => $no, 'departement' => $dept, 'status' => 'pending', 'created_by' => Auth::id(), 'created_date' => now()]);
            DB::table('tr_budget_bg_line')->insert(array_map(fn ($l) => ['no_bg' => $no, 'kind' => $l['kind'], 'id_budget' => $l['id'], 'before_json' => $l['before'] === null ? null : json_encode($l['before']),
                'after_json' => json_encode($l['after']), 'fields' => implode(',', $l['fields'])], $lines));
            $bg = DB::table('tr_budget_bg')->where('id', $id)->first();
            write_log('Budget Periodik', 'Tambah', 'Ajukan perubahan budget periodik '.$no.' ('.self::departmentName($dept).', '.count($lines).' perubahan)',
                ['new' => (array) $bg, 'perubahan' => array_map(fn ($l) => $l['kind'].':'.$l['after']['nama'], $lines)], 'tr_budget_bg', $id, $no);

            return (object) ['no_bg' => $no, 'count' => count($lines)];
        }, self::ATTEMPTS);
    }

    // ---- keputusan (Approval Perubahan Budget) --------------------------------------------------------------------------------

    /** Kolom master dari nilai ter-normalisasi: nilai sebagai teks dua desimal. */
    private static function masterData(array $data): array
    {
        if (isset($data['nilai'])) {
            $data['nilai'] = (string) BigDecimal::of((string) $data['nilai'])->toScale(2, RoundingMode::HalfUp);
        }

        return $data;
    }

    /**
     * Putuskan satu BG pending. $decisions: id baris => ['d' => 'A'|'R', 'note' => string]. Setiap baris wajib punya keputusan A atau R,
     * Reject wajib beralasan. Baris disetujui diterapkan ke ms_budget_rutin lewat id master; atomik; keputusan final.
     *
     * @param  array<int,array{d:mixed,note:mixed}>  $decisions
     */
    public static function decide(string $no, array $decisions): object
    {
        return DB::transaction(function () use ($no, $decisions) {
            $head = DB::table('tr_budget_bg')->where('no_bg', $no)->lockForUpdate()->first() ?? self::fail('no_bg', 'Perubahan budget tidak ditemukan.');
            if ($head->status !== 'pending') {
                self::fail('no_bg', 'Keputusan perubahan ini sudah disimpan dan tidak bisa diubah.');
            }
            if ((int) $head->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('no_bg', 'Anda tidak dapat memutuskan perubahan budget yang Anda ajukan sendiri.');
            }
            $dept = (int) $head->departement;
            $lines = array_map(fn ($l) => self::lineRow($l), DB::table('tr_budget_bg_line')->where('no_bg', $no)->orderBy('id')->lockForUpdate()->get()->all());
            foreach ($lines as $l) {
                $d = $decisions[$l['id']] ?? null;
                $value = $d['d'] ?? null;
                if ($value === null || $value === '') {
                    self::fail('decision', 'Keputusan belum lengkap untuk semua perubahan.');
                }
                if (! in_array($value, ['A', 'R'], true)) {
                    self::fail('decision', 'Keputusan harus Setuju (A) atau Tolak (R).');
                }
                if ($value === 'R' && trim((string) ($d['note'] ?? '')) === '') {
                    self::fail('decision', 'Ada perubahan yang di-reject tanpa alasan.');
                }
            }
            $used = [];
            foreach (self::masters($dept) as $m) {
                $used[(int) $m['id']] = $m['masa_awal'] + $m['in_sys'];
            }
            $now = now();
            $a = $r = 0;
            foreach ($lines as $l) {
                $d = $decisions[$l['id']];
                $newId = $l['id_budget'];
                if ($d['d'] === 'A') {
                    $ap = self::applyLine($l, $dept);
                    if ($ap['op'] === 'update' && isset($ap['data']['masa_berlaku']) && $ap['data']['masa_berlaku'] > 0 && $ap['data']['masa_berlaku'] < ($used[$ap['id']] ?? 0)) {
                        self::fail('decision', 'Masa berlaku "'.$l['after']['nama'].'" tidak boleh kurang dari '.$used[$ap['id']].' kali (sudah terpakai).');
                    }
                    if ($ap['op'] === 'insert') {
                        $names = self::coaNames([$ap['data']['coa']]);
                        if (! isset($names[$ap['data']['coa']])) {
                            self::fail('decision', 'Post pengeluaran "'.$ap['data']['nama'].'" ('.$ap['data']['coa'].') tidak ditemukan di daftar COA (GL level 5).');
                        }
                        $newId = DB::table('ms_budget_rutin')->insertGetId(self::masterData($ap['data']) + ['created_by' => $head->created_by, 'created_date' => $head->created_date,
                            'updated_by' => Auth::id(), 'updated_date' => $now]);
                    } else {
                        if (! DB::table('ms_budget_rutin')->where('id', $ap['id'])->where('departement', $dept)->exists()) {
                            self::fail('decision', 'Item budget "'.$l['after']['nama'].'" tidak ditemukan.');
                        }
                        DB::table('ms_budget_rutin')->where('id', $ap['id'])->where('departement', $dept)->update(self::masterData($ap['data']) + ['updated_by' => Auth::id(), 'updated_date' => $now]);
                    }
                    $a++;
                } else {
                    $r++;
                }
                DB::table('tr_budget_bg_line')->where('id', $l['id'])->update(['decision' => $d['d'], 'note' => $d['d'] === 'R' ? trim((string) $d['note']) : null, 'decided_by' => Auth::id(),
                    'decided_date' => $now, 'id_budget' => $newId]);
            }
            DB::table('tr_budget_bg')->where('no_bg', $no)->update(['status' => 'done', 'decided_date' => $now]);
            write_log('Approval Perubahan Budget', 'Approve', 'Putuskan perubahan budget '.$no.' ('.$a.' disetujui, '.$r.' ditolak)',
                ['old' => (array) $head, 'putusan' => array_map(fn ($l) => $l['kind'].':'.$l['after']['nama'].'='.$decisions[$l['id']]['d'], $lines)], 'tr_budget_bg', (int) $head->id, $no);

            return (object) ['no_bg' => $no, 'approved' => $a, 'rejected' => $r];
        }, self::ATTEMPTS);
    }

    // ---- Proses Budget ----------------------------------------------------------------------------------------------------------

    /** Bulan (1-12) pembayaran tahunan dari "MM/DD/YYYY"; format lain jatuh ke bulan 1. */
    public static function yearlyMonth(string $tanggal): int
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($tanggal), $m) === 1 && (int) $m[1] >= 1 && (int) $m[1] <= 12 ? (int) $m[1] : 1;
    }

    /**
     * Hitung ulang anggaran kategori PEMBAYARAN PERIODIK untuk $year dari seluruh master berlaku (aktif dan masa berlaku belum habis), semua departemen:
     * bulanan menambah ke tiap bulan, tahunan ke bulan jadwalnya; total = jumlah 12 bulan; baris (tahun, COA, kategori) dibuat bila belum ada (upsert);
     * baris lama yang tidak lagi punya item dinolkan.
     *
     * @return array{tahun:int,coa:int,item:int,total:string}
     */
    public static function prosesBudget(?int $year = null): array
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($year) {
            $per = [];
            $items = 0;
            foreach (self::masters() as $m) {
                if (! self::isActive($m, $m['in_sys'])) {
                    continue;
                }
                $items++;
                $per[$m['coa']] ??= array_fill(1, 12, BigDecimal::zero());
                $amount = BigDecimal::of((string) $m['nilai']);
                if ($m['tipe'] === 'tahun') {
                    $k = self::yearlyMonth($m['tanggal']);
                    $per[$m['coa']][$k] = $per[$m['coa']][$k]->plus($amount);
                } else {
                    for ($k = 1; $k <= 12; $k++) {
                        $per[$m['coa']][$k] = $per[$m['coa']][$k]->plus($amount);
                    }
                }
            }
            $now = now();
            $zero = array_fill_keys(array_map(fn ($i) => "bulan_{$i}", range(1, 12)), 0) + ['total' => 0];
            DB::table('ms_budget')->where('tahun', $year)->where('kategori', self::KATEGORI)->update($zero + ['updated_by' => Auth::id(), 'updated_date' => $now]);
            $grand = BigDecimal::zero();
            foreach ($per as $coa => $months) {
                $row = [];
                $sum = BigDecimal::zero();
                foreach ($months as $k => $v) {
                    $row["bulan_{$k}"] = (string) $v->toScale(2, RoundingMode::HalfUp);
                    $sum = $sum->plus($v);
                }
                $row['total'] = (string) $sum->toScale(2, RoundingMode::HalfUp);
                $grand = $grand->plus($sum);
                $key = ['tahun' => $year, 'coa' => (string) $coa, 'kategori' => self::KATEGORI];
                if (DB::table('ms_budget')->where($key)->exists()) {
                    DB::table('ms_budget')->where($key)->update($row + ['updated_by' => Auth::id(), 'updated_date' => $now]);
                } else {
                    DB::table('ms_budget')->insert($key + $row + ['created_by' => Auth::id(), 'created_date' => $now]);
                }
            }
            write_log('Budget Periodik', 'Proses', 'Proses budget periodik tahun '.$year.' ('.count($per).' COA, '.$items.' item)', ['tahun' => $year, 'coa' => count($per), 'item' => $items,
                'total' => (string) $grand], 'ms_budget', null, (string) $year);

            return ['tahun' => $year, 'coa' => count($per), 'item' => $items, 'total' => (string) $grand->toScale(2, RoundingMode::HalfUp)];
        }, self::ATTEMPTS);
    }
}
