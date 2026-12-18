<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asset Planning: Rencana Pembelian Asset + Approval Finance (level 1) + Approval Management (level 2)
 * (specs/docs-to-be/fr-nfr-asset-planning.md, USULAN menunggu BA; asal perilaku: RE asset_planning Sendigs, satu controller, satu tabel, tiga menu).
 * Alur: dibuat → menunggu Finance → menunggu Management → disetujui; tolak di level mana pun → ditolak, lalu pengaju boleh merevisi dan mengajukan ulang dari level 1.
 * Beda dari Sendigs: approver hanya Setuju/Tolak (tanpa revisi data), level 2 hanya bisa setelah level 1, edit/hapus terkunci setelah lolos Finance dan hanya untuk pembuat
 * atau Superadmin, pembuat tidak menyetujui rencananya sendiri (kecuali Superadmin), approver dan waktunya tercatat per level + riwayat, nomor berkunci dan unik,
 * COA dicocokkan ke master (nama dari server, bukan dari klien), alasan tolak wajib, semua tulis dicatat.
 */
class AssetPlanning
{
    public const PHASE_LABEL = [
        'menunggu_finance' => 'Waiting Approval Finance',
        'menunggu_management' => 'Waiting Approval Management',
        'disetujui' => 'Disetujui',
        'ditolak_finance' => 'Ditolak Finance',
        'ditolak_management' => 'Ditolak Management',
    ];

    public const LOG_LABEL = [
        'ajukan' => 'Diajukan', 'ajukan_ulang' => 'Diajukan ulang', 'setuju_finance' => 'Disetujui Finance', 'setuju_management' => 'Disetujui Management',
        'tolak_finance' => 'Ditolak Finance', 'tolak_management' => 'Ditolak Management', 'pr_dibuat' => 'PR Asset dibuat', 'pr_dilepas' => 'PR Asset dilepas',
    ];

    /** Level approval: menu pemilik hak, tahap yang diputuskannya, dan tahap sesudah disetujui. */
    public const LEVELS = [
        'finance' => ['menu' => 'approval_asset_planning_finance', 'label' => 'Finance', 'phase' => 'menunggu_finance', 'next' => 'menunggu_management'],
        'management' => ['menu' => 'approval_asset_planning_management', 'label' => 'Management', 'phase' => 'menunggu_management', 'next' => 'disetujui'],
    ];

    public const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public const JENIS_COA = 'Asset';

    public const MIN_TAHUN = 2019;

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    public static function editable(string $phase): bool
    {
        return in_array($phase, ['menunggu_finance', 'ditolak_finance', 'ditolak_management'], true);
    }

    /** Pembuat atau Superadmin boleh mengubah/menghapus (Sendigs: siapa pun yang login). */
    public static function mine(object|array $row): bool
    {
        $by = (int) (is_array($row) ? $row['created_by'] : $row->created_by);

        return $by === (int) Auth::id() || self::superadmin();
    }

    /** @return array<int,string> departemen aktif untuk pilihan form. */
    public static function departments(): array
    {
        return DB::table('ms_departemen')->where('aktif', 1)->orderBy('nama')->pluck('nama', 'id')->map(fn ($n) => (string) $n)->all();
    }

    // ---- COA (jenis pengeluaran Asset) ------------------------------------------------------------------------------------------

    /**
     * COA yang boleh dipilih: nomor di Master COA jenis Asset yang ada di GL level 5. Kosong bila jenis Asset belum diatur.
     *
     * @return list<array{no:string,label:string}>
     */
    public static function coaOptions(string $q): array
    {
        $numbers = CoaExpense::numbers(self::JENIS_COA);
        if ($numbers === []) {
            return [];
        }
        $query = Coa::query()->whereIn('no_perkiraan', $numbers);
        foreach (preg_split('/\\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(fn ($z) => $z->where('no_perkiraan', 'like', $term.'%')->orWhere('nama', 'like', '%'.$term.'%'));
        }

        return $query->orderBy('no_perkiraan')->get(['no_perkiraan', 'nama'])->map(fn ($c) => ['no' => $c->no_perkiraan, 'label' => $c->no_perkiraan.' - '.$c->nama])->all();
    }

    /** Nama COA untuk kode yang sah (terdaftar sebagai Asset dan ada di GL); selain itu ValidationException. */
    private static function coaName(string $coa): string
    {
        if (! in_array($coa, CoaExpense::numbers(self::JENIS_COA), true)) {
            self::fail('coa', 'COA harus dipilih dari daftar COA jenis Asset (Master COA).');
        }
        try {
            $name = Coa::query()->where('no_perkiraan', $coa)->value('nama');
        } catch (QueryException $e) {
            report($e);
            self::fail('coa', PettyCash::COA_DOWN);
        }
        if ($name === null) {
            self::fail('coa', 'COA '.$coa.' tidak ditemukan di daftar COA (GL level 5).');
        }

        return (string) $name;
    }

    // ---- validasi ---------------------------------------------------------------------------------------------------------------

    /**
     * Bentuk baku isian form; pesan galat pertama dilempar sebagai ValidationException.
     *
     * @return array{id_dept:int,nama_asset:string,tahun:int,bulan:int,coa:string,budget:string,qty:int,keterangan:?string}
     */
    public static function normalize(array $in): array
    {
        $nama = trim((string) ($in['nama_asset'] ?? ''));
        if ($nama === '') {
            self::fail('nama_asset', 'Nama asset harus diisi.');
        }
        if (mb_strlen($nama) > 200) {
            self::fail('nama_asset', 'Nama asset maksimal 200 karakter.');
        }
        $dept = (int) ($in['id_dept'] ?? 0);
        if (! DB::table('ms_departemen')->where('id', $dept)->where('aktif', 1)->exists()) {
            self::fail('id_dept', 'Departemen harus dipilih dari daftar departemen aktif.');
        }
        $max = (int) now()->format('Y') + 1;
        $tahun = (string) ($in['tahun'] ?? '');
        if (! ctype_digit($tahun) || (int) $tahun < self::MIN_TAHUN || (int) $tahun > $max) {
            self::fail('tahun', 'Tahun harus antara '.self::MIN_TAHUN.' dan '.$max.'.');
        }
        $bulan = (string) ($in['bulan'] ?? '');
        if (! ctype_digit($bulan) || (int) $bulan < 1 || (int) $bulan > 12) {
            self::fail('bulan', 'Bulan harus dipilih.');
        }
        $coa = trim((string) ($in['coa'] ?? ''));
        if ($coa === '') {
            self::fail('coa', 'COA harus dipilih.');
        }
        // Titik hanya sah sebagai pemisah ribuan (15.000.000); "1.5" bukan lima belas.
        $budget = trim((string) ($in['budget'] ?? ''));
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $budget) === 1) {
            $budget = str_replace('.', '', $budget);
        }
        if (preg_match('/^[1-9]\d{0,14}$/', $budget) !== 1) {
            self::fail('budget', 'Budget harus berupa bilangan bulat lebih besar dari 0 (maksimal 15 digit).');
        }
        $qty = (string) ($in['qty'] ?? '');
        if (preg_match('/^[1-9]\d{0,5}$/', $qty) !== 1) {
            self::fail('qty', 'Qty harus berupa bilangan bulat lebih besar dari 0 (maksimal 6 digit).');
        }
        $ket = trim((string) ($in['keterangan'] ?? ''));
        if (mb_strlen($ket) > 255) {
            self::fail('keterangan', 'Keterangan maksimal 255 karakter.');
        }

        return ['id_dept' => $dept, 'nama_asset' => $nama, 'tahun' => (int) $tahun, 'bulan' => (int) $bulan, 'coa' => $coa, 'budget' => $budget, 'qty' => (int) $qty,
            'keterangan' => $ket === '' ? null : $ket];
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------

    /** PLAyymmNNN, reset bulanan, dikunci; dipanggil di dalam transaksi. Kolom code_plan juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'PLA'.now()->format('ym');
        $max = 0;
        foreach (DB::table('asset_planning')->where('code_plan', 'like', $stem.'%')->lockForUpdate()->pluck('code_plan') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{3})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 999) {
            self::fail('nomor', 'Nomor rencana asset bulan ini sudah mencapai batas 999.');
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    /** Query dasar daftar: satu baris per rencana yang belum dihapus, dengan nama departemen dan pembuat. */
    public static function listQuery(): Builder
    {
        return DB::table('asset_planning as a')->join('ms_departemen as d', 'd.id', '=', 'a.id_dept')->leftJoin('users as u', 'u.id_user', '=', 'a.created_by')
            ->where('a.deleted', 'N')
            ->select(['a.id', 'a.code_plan', 'a.no_pr', 'a.nama_asset', 'a.id_dept', 'd.nama as dept_name', 'a.tahun', 'a.bulan', 'a.coa', 'a.nm_coa', 'a.budget', 'a.qty', 'a.keterangan',
                'a.phase', 'a.created_by', 'u.nm_lengkap as by_name', 'a.created_date', 'a.tolak_alasan']);
    }

    /** Antrean satu level: rencana yang sedang menunggu level itu. */
    public static function queueQuery(string $level): Builder
    {
        return self::listQuery()->where('a.phase', self::LEVELS[$level]['phase']);
    }

    /** Riwayat satu level: rencana yang pernah diputuskan di level itu (setuju atau tolak), terbaru dulu. */
    public static function historyQuery(string $level): Builder
    {
        return self::listQuery()->whereExists(fn ($q) => $q->from('asset_planning_log as l')->whereColumn('l.asset_planning_id', 'a.id')->whereIn('l.aksi', ['setuju_'.$level, 'tolak_'.$level]));
    }

    /** Hitungan antrean untuk lencana tab. */
    public static function queueCount(string $level): int
    {
        return (int) self::queueQuery($level)->count();
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'code' => $r->code_plan, 'no_pr' => $r->no_pr, 'nama_asset' => $r->nama_asset, 'id_dept' => (int) $r->id_dept, 'dept_name' => $r->dept_name,
            'tahun' => (int) $r->tahun, 'bulan' => (int) $r->bulan, 'periode' => self::BULAN[(int) $r->bulan - 1].' '.$r->tahun, 'coa' => $r->coa, 'nm_coa' => $r->nm_coa,
            'budget' => (string) (int) round((float) $r->budget), 'qty' => (int) $r->qty, 'keterangan' => (string) $r->keterangan, 'phase' => $r->phase,
            'phase_label' => self::PHASE_LABEL[$r->phase] ?? $r->phase, 'by' => $r->by_name, 'at' => $r->created_date, 'tolak_alasan' => $r->tolak_alasan];
    }

    /** Satu rencana lengkap dengan riwayat keputusan; null bila tidak ada atau sudah dihapus. */
    public static function find(int $id): ?array
    {
        $row = self::listQuery()->where('a.id', $id)->first();
        if (! $row) {
            return null;
        }
        $log = DB::table('asset_planning_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.asset_planning_id', $id)->orderBy('l.id')
            ->get(['l.aksi', 'u.nm_lengkap as by_name', 'l.date', 'l.note'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'label' => self::LOG_LABEL[$l->aksi] ?? $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();

        return self::rowView($row) + ['created_by' => (int) $row->created_by, 'log' => $log];
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('asset_planning_log')->insert(['asset_planning_id' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedRow(int $id): object
    {
        $row = DB::table('asset_planning')->where('id', $id)->lockForUpdate()->first();
        if (! $row || $row->deleted === 'Y') {
            self::fail('id', 'Rencana asset tidak ditemukan.');
        }

        return $row;
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    /** Buat rencana baru; langsung menunggu Finance. */
    public static function create(array $in): object
    {
        $data = self::normalize($in);
        $data['nm_coa'] = self::coaName($data['coa']);

        return DB::transaction(function () use ($data) {
            $code = self::nextNumber();
            $now = now();
            $id = DB::table('asset_planning')->insertGetId($data + ['code_plan' => $code, 'phase' => 'menunggu_finance', 'deleted' => 'N', 'created_by' => Auth::id(), 'created_date' => $now]);
            self::log($id, 'ajukan');
            write_log('Asset Planning', 'Tambah', 'Ajukan rencana pembelian asset '.$code.' ('.$data['nama_asset'].')', ['new' => (array) DB::table('asset_planning')->where('id', $id)->first()], 'asset_planning', $id, $code);

            return (object) ['id' => $id, 'code_plan' => $code];
        }, self::ATTEMPTS);
    }

    /**
     * Ubah rencana yang masih menunggu Finance atau yang ditolak. Rencana ditolak diajukan ulang dari level 1 (persetujuan dan alasan tolak sebelumnya
     * dibersihkan dari baris utama, tetap ada di riwayat).
     */
    public static function update(int $id, array $in): object
    {
        $data = self::normalize($in);
        $data['nm_coa'] = self::coaName($data['coa']);

        return DB::transaction(function () use ($id, $data) {
            $old = self::lockedRow($id);
            if (! self::mine($old)) {
                self::fail('id', 'Hanya pembuat rencana (atau Superadmin) yang dapat mengubahnya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Rencana ini sudah lolos Finance sehingga tidak bisa diubah lagi.');
            }
            $resubmit = $old->phase !== 'menunggu_finance';
            $set = $data + ['updated_by' => Auth::id(), 'updated_date' => now()];
            if ($resubmit) {
                $set += ['phase' => 'menunggu_finance', 'app_finance_by' => null, 'app_finance_date' => null, 'app_mgmt_by' => null, 'app_mgmt_date' => null,
                    'tolak_by' => null, 'tolak_date' => null, 'tolak_alasan' => null];
            }
            DB::table('asset_planning')->where('id', $id)->update($set);
            if ($resubmit) {
                self::log($id, 'ajukan_ulang');
            }
            write_log('Asset Planning', 'Edit', ($resubmit ? 'Revisi dan ajukan ulang ' : 'Ubah ').'rencana pembelian asset '.$old->code_plan,
                ['old' => (array) $old, 'new' => (array) DB::table('asset_planning')->where('id', $id)->first()], 'asset_planning', $id, $old->code_plan);

            return (object) ['id' => $id, 'code_plan' => $old->code_plan, 'resubmit' => $resubmit];
        }, self::ATTEMPTS);
    }

    /** Hapus lunak; hanya saat menunggu Finance atau ditolak, oleh pembuat atau Superadmin. */
    public static function delete(int $id): object
    {
        return DB::transaction(function () use ($id) {
            $old = self::lockedRow($id);
            if (! self::mine($old)) {
                self::fail('id', 'Hanya pembuat rencana (atau Superadmin) yang dapat menghapusnya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Rencana ini sudah lolos Finance sehingga tidak bisa dihapus.');
            }
            DB::table('asset_planning')->where('id', $id)->update(['deleted' => 'Y', 'deleted_by' => Auth::id(), 'deleted_date' => now()]);
            write_log('Asset Planning', 'Hapus', 'Hapus rencana pembelian asset '.$old->code_plan, ['old' => (array) $old], 'asset_planning', $id, $old->code_plan);

            return (object) ['id' => $id, 'code_plan' => $old->code_plan];
        }, self::ATTEMPTS);
    }

    /** Boleh tidaknya pengguna sekarang memutuskan rencana ini di level itu (tanpa memeriksa hak menu, yang dijaga controller). */
    public static function mayDecide(array|object $row, string $level): bool
    {
        $phase = is_array($row) ? $row['phase'] : $row->phase;
        $by = (int) (is_array($row) ? $row['created_by'] : $row->created_by);

        return $phase === self::LEVELS[$level]['phase'] && ($by !== (int) Auth::id() || self::superadmin());
    }

    /**
     * Putuskan satu rencana di satu level. $setuju false = tolak (alasan wajib). Level 2 hanya bisa untuk rencana yang sudah lolos level 1;
     * pembuat tidak memutuskan rencananya sendiri kecuali Superadmin. Keputusan final untuk tahap itu.
     */
    public static function decide(int $id, string $level, bool $setuju, ?string $alasan): object
    {
        $cfg = self::LEVELS[$level] ?? self::fail('level', 'Level approval tidak dikenal.');
        $alasan = trim((string) $alasan);
        if (! $setuju && $alasan === '') {
            self::fail('alasan', 'Alasan tolak harus diisi.');
        }
        if (mb_strlen($alasan) > 1000) {
            self::fail('alasan', 'Alasan maksimal 1000 karakter.');
        }

        return DB::transaction(function () use ($id, $level, $cfg, $setuju, $alasan) {
            $old = self::lockedRow($id);
            if ($old->phase !== $cfg['phase']) {
                self::fail('id', 'Rencana ini tidak sedang menunggu approval '.$cfg['label'].' (status: '.(self::PHASE_LABEL[$old->phase] ?? $old->phase).').');
            }
            if ((int) $old->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('id', 'Anda tidak dapat memutuskan rencana asset yang Anda ajukan sendiri.');
            }
            $now = now();
            $by = Auth::id();
            if ($setuju) {
                $set = $level === 'finance' ? ['app_finance_by' => $by, 'app_finance_date' => $now] : ['app_mgmt_by' => $by, 'app_mgmt_date' => $now];
                $set += ['phase' => $cfg['next']];
            } else {
                $set = ['phase' => 'ditolak_'.$level, 'tolak_by' => $by, 'tolak_date' => $now, 'tolak_alasan' => $alasan];
            }
            DB::table('asset_planning')->where('id', $id)->update($set + ['updated_by' => $by, 'updated_date' => $now]);
            self::log($id, ($setuju ? 'setuju_' : 'tolak_').$level, $setuju ? null : $alasan);
            write_log('Approval Asset Planning '.$cfg['label'], 'Approve', ($setuju ? 'Setujui ' : 'Tolak ').'rencana pembelian asset '.$old->code_plan.' ('.$cfg['label'].')',
                ['old' => (array) $old, 'new' => (array) DB::table('asset_planning')->where('id', $id)->first()], 'asset_planning', $id, $old->code_plan);

            return (object) ['id' => $id, 'code_plan' => $old->code_plan, 'phase' => $set['phase'], 'setuju' => $setuju];
        }, self::ATTEMPTS);
    }
}
