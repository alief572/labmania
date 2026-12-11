<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan Transportasi, List Transportasi, dan Approval Transportasi (specs/docs-to-be/fr-nfr-transport.md, USULAN menunggu BA; asal perilaku: RE modul expense Sendigs,
 * menu Pengajuan/List/Approval Transportasi, tabel tr_transport_req). Pengaju menggabungkan catatan Input Transportasi miliknya pada satu periode menjadi satu pengajuan;
 * Finance menyetujui atau menolak (satu tingkat). Status disimpan eksplisit di kolom phase.
 * Beda dari Sendigs: semua aksi memeriksa hak, status, dan kepemilikan; catatan yang diikat dikunci baris dan harus milik pengaju, dalam periode, dan belum terikat; total dihitung server
 * dari catatan terikat; keputusan hanya pada fase yang tepat dan final; pengaju tidak menyetujui sendiri (kecuali Superadmin); nomor dikunci dan unik; tanpa endpoint tulis generik.
 */
class TransportPengajuan
{
    public const PHASE_LABEL = [
        'menunggu_finance' => 'Menunggu Approval Finance',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ];

    public const LOG_LABEL = ['ajukan' => 'Diajukan', 'ajukan_ulang' => 'Diajukan ulang', 'setuju' => 'Disetujui Finance', 'tolak' => 'Ditolak Finance', 'batal' => 'Dibatalkan'];

    public const MENU = 'transport_pengajuan';

    public const LIST_MENU = 'transport_list';

    public const APPROVAL_MENU = 'approval_transport';

    public const MAX_INPUT = 200;

    public const ATTEMPTS = 3;

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ---- akses ------------------------------------------------------------------------------------------------------------------

    public static function superadmin(): bool
    {
        $user = Auth::user();

        return $user && Permissions::superadmin($user);
    }

    public static function approver(): bool
    {
        $user = Auth::user();

        return $user && Permissions::allows($user, self::APPROVAL_MENU, 'View');
    }

    public static function own(object|array $row): bool
    {
        $by = (int) (is_array($row) ? $row['created_by'] : $row->created_by);

        return $by === (int) Auth::id();
    }

    /** Pengajuan sendiri, Superadmin, pemegang hak List Transportasi, atau approver boleh melihat. */
    public static function canView(object|array $row): bool
    {
        $user = Auth::user();

        return self::own($row) || self::superadmin() || ($user && Permissions::allows($user, self::LIST_MENU, 'View')) || self::approver() || RpSources::viewer();
    }

    public static function editable(string $phase): bool
    {
        return in_array($phase, ['menunggu_finance', 'ditolak'], true);
    }

    /** Boleh tidaknya pengguna sekarang memutuskan (hak menu Approve dijaga controller). */
    public static function mayDecide(object|array $row): bool
    {
        $phase = is_array($row) ? $row['phase'] : $row->phase;

        return $phase === 'menunggu_finance' && (! self::own($row) || self::superadmin());
    }

    private static function dec(mixed $v): BigDecimal
    {
        return BigDecimal::of((string) $v);
    }

    private static function plain(mixed $v): string
    {
        $s = (string) self::dec($v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    // ---- validasi ---------------------------------------------------------------------------------------------------------------

    private static function validDate(mixed $v): ?string
    {
        $v = is_string($v) ? $v : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
    }

    private static function text(array $in, string $key, string $label, int $max): string
    {
        $v = $in[$key] ?? null;
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') {
            self::fail($key, $label.' tidak boleh kosong.');
        }
        if (mb_strlen($v) > $max) {
            self::fail($key, $label.' maksimal '.$max.' karakter.');
        }

        return $v;
    }

    /** @return array{tgl:string,date1:string,date2:string,bank:string,no_rekening:string,nama_rekening:string,ids:list<int>} */
    private static function head(array $in): array
    {
        $tgl = self::validDate($in['tgl_doc'] ?? null) ?? self::fail('tgl_doc', 'Tanggal wajib diisi dengan tanggal yang valid.');
        $d1 = self::validDate($in['date1'] ?? null) ?? self::fail('date1', 'Periode awal wajib diisi dengan tanggal yang valid.');
        $d2 = self::validDate($in['date2'] ?? null) ?? self::fail('date2', 'Periode akhir wajib diisi dengan tanggal yang valid.');
        if ($d1 > $d2) {
            self::fail('date2', 'Periode akhir tidak boleh lebih awal dari periode awal.');
        }
        $raw = $in['ids'] ?? null;
        if (! is_array($raw) || $raw === []) {
            self::fail('ids', 'Pilih minimal satu catatan transportasi (klik Generate).');
        }
        if (count($raw) > self::MAX_INPUT) {
            self::fail('ids', 'Maksimal '.self::MAX_INPUT.' catatan per pengajuan.');
        }
        $ids = [];
        foreach ($raw as $v) {
            if (! is_scalar($v) || preg_match('/^\d{1,18}$/', (string) $v) !== 1) {
                self::fail('ids', 'Daftar catatan tidak valid. Muat ulang halaman lalu coba lagi.');
            }
            $ids[(int) $v] = (int) $v;
        }

        return ['tgl' => $tgl, 'date1' => $d1, 'date2' => $d2, 'bank' => self::text($in, 'bank', 'Bank', 100), 'no_rekening' => self::text($in, 'no_rekening', 'Nomor rekening', 50),
            'nama_rekening' => self::text($in, 'nama_rekening', 'Nama rekening', 100), 'ids' => array_values($ids)];
    }

    // ---- kandidat ---------------------------------------------------------------------------------------------------------------

    /**
     * Catatan milik $owner pada periode yang belum terikat (atau sudah milik pengajuan $exceptId) untuk tombol Generate.
     *
     * @return list<array<string,mixed>>
     */
    public static function candidates(int $owner, string $date1, string $date2, ?int $exceptId = null): array
    {
        $d1 = self::validDate($date1) ?? self::fail('date1', 'Periode awal wajib diisi dengan tanggal yang valid.');
        $d2 = self::validDate($date2) ?? self::fail('date2', 'Periode akhir wajib diisi dengan tanggal yang valid.');
        if ($d1 > $d2) {
            self::fail('date2', 'Periode akhir tidak boleh lebih awal dari periode awal.');
        }

        return DB::table('transport_input as i')->where('i.created_by', $owner)->whereBetween('i.tgl_doc', [$d1, $d2])
            ->where(fn ($q) => $q->whereNull('i.id_pengajuan')->when($exceptId, fn ($z) => $z->orWhere('i.id_pengajuan', $exceptId)))
            ->orderBy('i.tgl_doc')->orderBy('i.id')->limit(self::MAX_INPUT + 1)->get()
            ->map(fn ($r) => TransportInput::view($r))->all();
    }

    /**
     * Kunci dan periksa catatan yang akan diikat: harus ada, milik $owner, dalam periode, dan belum terikat pengajuan lain.
     *
     * @param  list<int>  $ids
     * @return list<object>
     */
    private static function lockInputs(array $ids, int $owner, string $d1, string $d2, ?int $pengajuanId): array
    {
        $rows = DB::table('transport_input')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() !== count($ids)) {
            self::fail('ids', 'Ada catatan transportasi yang tidak ditemukan.');
        }
        foreach ($rows as $r) {
            if ((int) $r->created_by !== $owner) {
                self::fail('ids', 'Catatan '.$r->no_doc.' bukan milik pengaju.');
            }
            if ($r->tgl_doc < $d1 || $r->tgl_doc > $d2) {
                self::fail('ids', 'Catatan '.$r->no_doc.' di luar periode pengajuan.');
            }
            if ($r->id_pengajuan !== null && (int) $r->id_pengajuan !== (int) $pengajuanId) {
                self::fail('ids', 'Catatan '.$r->no_doc.' sudah terikat pada pengajuan lain.');
            }
        }

        return $rows->all();
    }

    /** @param list<object> $rows */
    private static function sum(array $rows): BigDecimal
    {
        $t = BigDecimal::zero();
        foreach ($rows as $r) {
            $t = $t->plus(self::dec($r->total));
        }

        return $t;
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------

    /** RQ-YYYY-NNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. Kolom no_doc juga UNIQUE sebagai pengaman terakhir. */
    private static function nextNumber(): string
    {
        $stem = 'RQ-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('transport_pengajuan')->where('no_doc', 'like', $stem.'%')->lockForUpdate()->pluck('no_doc') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor pengajuan tahun ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- data -------------------------------------------------------------------------------------------------------------------

    /** Satu baris per pengajuan yang belum dibatalkan, dengan nama pengaju. */
    public static function listQuery(): Builder
    {
        return DB::table('transport_pengajuan as p')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->where('p.phase', '<>', 'dibatalkan')
            ->select(['p.id', 'p.no_doc', 'p.tgl_doc', 'p.total', 'p.jumlah_input', 'p.phase', 'p.created_by', 'p.created_date', 'p.app_finance_date', 'p.tolak_alasan', 'u.nm_lengkap as nama']);
    }

    public static function queueQuery(): Builder
    {
        return self::listQuery()->where('p.phase', 'menunggu_finance');
    }

    /** Riwayat keputusan Finance: pengajuan yang pernah disetujui atau ditolak. */
    public static function historyQuery(): Builder
    {
        return self::listQuery()->whereExists(function ($q) {
            $q->select(DB::raw(1))->from('transport_pengajuan_log as l')->whereColumn('l.id_pengajuan', 'p.id')->whereIn('l.aksi', ['setuju', 'tolak']);
        });
    }

    public static function queueCount(): int
    {
        return (int) self::queueQuery()->count();
    }

    public static function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn ($q, $v) => $q->where(fn ($z) => $z->where('p.no_doc', 'like', '%'.$v.'%')->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')));
    }

    public static function rowView(object $r): array
    {
        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'tgl_doc' => $r->tgl_doc, 'nama' => $r->nama, 'total' => self::plain($r->total), 'jumlah_input' => (int) $r->jumlah_input, 'phase' => $r->phase,
            'phase_label' => self::PHASE_LABEL[$r->phase] ?? $r->phase, 'approval_date' => $r->phase === 'disetujui' ? $r->app_finance_date : null, 'tolak_alasan' => $r->phase === 'ditolak' ? $r->tolak_alasan : null,
            'rp' => RpSources::stateFor(RpSources::TRANSPORT, (int) $r->id, $r->phase === 'disetujui')];
    }

    /**
     * Satu pengajuan lengkap (termasuk yang dibatalkan) untuk detail, edit, dan cetak: header, catatan terikat, riwayat, dan nama pelaku.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $p = DB::table('transport_pengajuan as p')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->where('p.id', $id)->first(['p.*', 'u.nm_lengkap as nama']) ?? abort(404);
        abort_unless(self::canView($p), 403);
        $people = DB::table('users')->whereIn('id_user', array_values(array_filter([$p->created_by, $p->app_finance_by, $p->tolak_by, $p->closed_by])))->pluck('nm_lengkap', 'id_user')->all();
        $log = DB::table('transport_pengajuan_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.id_pengajuan', $id)->orderBy('l.id')->get(['l.aksi', 'l.date', 'l.note', 'u.nm_lengkap as by_name'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'label' => self::LOG_LABEL[$l->aksi] ?? $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();
        $inputs = DB::table('transport_input')->where('id_pengajuan', $id)->orderBy('tgl_doc')->orderBy('id')->get()->map(function ($r) use ($p) {
            $r->p_phase = $p->phase;
            $r->p_no = $p->no_doc;

            return TransportInput::view($r);
        })->all();

        return ['rp' => RpSources::stateFor(RpSources::TRANSPORT, (int) $p->id, $p->phase === 'disetujui'), 'id' => (int) $p->id, 'no_doc' => $p->no_doc, 'tgl_doc' => $p->tgl_doc, 'date1' => $p->date1, 'date2' => $p->date2, 'bank' => $p->bank, 'no_rekening' => $p->no_rekening,
            'nama_rekening' => $p->nama_rekening, 'total' => self::plain($p->total), 'jumlah_input' => (int) $p->jumlah_input, 'phase' => $p->phase, 'phase_label' => self::PHASE_LABEL[$p->phase] ?? $p->phase,
            'nama' => $p->nama, 'created_by' => (int) $p->created_by, 'created_date' => $p->created_date, 'app_finance_by' => $p->app_finance_by, 'app_finance_date' => $p->app_finance_date,
            'catatan_finance' => $p->catatan_finance, 'tolak_by' => $p->tolak_by, 'tolak_date' => $p->tolak_date, 'tolak_alasan' => $p->tolak_alasan, 'closed_by' => $p->closed_by,
            'closed_date' => $p->closed_date, 'alasan_close' => $p->alasan_close, 'inputs' => $inputs, 'log' => $log, 'people' => $people];
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('transport_pengajuan_log')->insert(['id_pengajuan' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedRow(int $id): object
    {
        return DB::table('transport_pengajuan')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'Pengajuan transportasi tidak ditemukan.');
    }

    /** @param list<object> $rows */
    private static function noteOf(array $rows): string
    {
        return implode(', ', array_map(fn ($r) => $r->no_doc, $rows));
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------

    /** Buat pengajuan dari catatan milik pengaju pada periode; catatan dikunci dan diikat, total dihitung server. */
    public static function create(array $in): object
    {
        $head = self::head($in);

        return DB::transaction(function () use ($head) {
            $rows = self::lockInputs($head['ids'], (int) Auth::id(), $head['date1'], $head['date2'], null);
            $no = self::nextNumber();
            $now = now();
            $id = DB::table('transport_pengajuan')->insertGetId(['no_doc' => $no, 'tgl_doc' => $head['tgl'], 'date1' => $head['date1'], 'date2' => $head['date2'], 'bank' => $head['bank'],
                'no_rekening' => $head['no_rekening'], 'nama_rekening' => $head['nama_rekening'], 'total' => (string) self::sum($rows)->toScale(2), 'jumlah_input' => count($rows),
                'phase' => 'menunggu_finance', 'created_by' => Auth::id(), 'created_date' => $now]);
            DB::table('transport_input')->whereIn('id', $head['ids'])->update(['id_pengajuan' => $id]);
            self::log($id, 'ajukan', 'Catatan: '.self::noteOf($rows));
            write_log('Pengajuan Transportasi', 'Tambah', 'Ajukan pengajuan transportasi '.$no, ['new' => (array) DB::table('transport_pengajuan')->where('id', $id)->first()], 'transport_pengajuan', $id, $no);

            return (object) ['id' => $id, 'no_doc' => $no];
        }, self::ATTEMPTS);
    }

    /**
     * Ubah pengajuan yang menunggu Finance atau ditolak (hanya pembuat atau Superadmin). Himpunan catatan diganti: yang tidak dipilih lagi dilepas (id_pengajuan dikosongkan dan dicatat di riwayat).
     * Pengajuan ditolak diajukan ulang dari awal: persetujuan dan alasan tolak dibersihkan dari baris utama dan tetap ada di riwayat.
     */
    public static function update(int $id, array $in): object
    {
        $head = self::head($in);

        return DB::transaction(function () use ($id, $head) {
            $old = self::lockedRow($id);
            if (! (self::own($old) || self::superadmin())) {
                self::fail('id', 'Hanya pembuat pengajuan (atau Superadmin) yang dapat mengubahnya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Pengajuan ini sudah disetujui atau dibatalkan sehingga tidak bisa diubah.');
            }
            $owner = (int) $old->created_by;
            $rows = self::lockInputs($head['ids'], $owner, $head['date1'], $head['date2'], $id);
            $released = DB::table('transport_input')->where('id_pengajuan', $id)->whereNotIn('id', $head['ids'])->lockForUpdate()->get()->all();
            if ($released) {
                DB::table('transport_input')->whereIn('id', array_map(fn ($r) => $r->id, $released))->update(['id_pengajuan' => null]);
            }
            DB::table('transport_input')->whereIn('id', $head['ids'])->update(['id_pengajuan' => $id]);
            $resubmit = $old->phase !== 'menunggu_finance';
            $set = ['tgl_doc' => $head['tgl'], 'date1' => $head['date1'], 'date2' => $head['date2'], 'bank' => $head['bank'], 'no_rekening' => $head['no_rekening'], 'nama_rekening' => $head['nama_rekening'],
                'total' => (string) self::sum($rows)->toScale(2), 'jumlah_input' => count($rows), 'updated_by' => Auth::id(), 'updated_date' => now()];
            if ($resubmit) {
                $set += ['phase' => 'menunggu_finance', 'app_finance_by' => null, 'app_finance_date' => null, 'catatan_finance' => null, 'tolak_by' => null, 'tolak_date' => null, 'tolak_alasan' => null];
            }
            DB::table('transport_pengajuan')->where('id', $id)->update($set);
            $note = 'Catatan: '.self::noteOf($rows).($released ? '. Dilepas: '.self::noteOf($released) : '');
            if ($resubmit) {
                self::log($id, 'ajukan_ulang', $note);
            } elseif ($released) {
                self::log($id, 'ajukan', 'Diubah. '.$note);
            }
            write_log('Pengajuan Transportasi', 'Edit', ($resubmit ? 'Revisi dan ajukan ulang ' : 'Ubah ').'pengajuan transportasi '.$old->no_doc,
                ['old' => (array) $old, 'new' => (array) DB::table('transport_pengajuan')->where('id', $id)->first()], 'transport_pengajuan', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'resubmit' => $resubmit];
        }, self::ATTEMPTS);
    }

    /** Batalkan pengajuan (alasan wajib) yang menunggu Finance atau ditolak; semua catatan dilepas. Hanya pembuat atau Superadmin. */
    public static function cancel(int $id, ?string $alasan): object
    {
        $alasan = trim((string) $alasan);
        if ($alasan === '') {
            self::fail('alasan', 'Alasan pembatalan wajib diisi.');
        }
        if (mb_strlen($alasan) > 1000) {
            self::fail('alasan', 'Alasan maksimal 1000 karakter.');
        }

        return DB::transaction(function () use ($id, $alasan) {
            $old = self::lockedRow($id);
            if (! (self::own($old) || self::superadmin())) {
                self::fail('id', 'Hanya pembuat pengajuan (atau Superadmin) yang dapat membatalkannya.');
            }
            if (! self::editable($old->phase)) {
                self::fail('id', 'Pengajuan ini sudah disetujui atau dibatalkan sehingga tidak bisa dibatalkan.');
            }
            $released = DB::table('transport_input')->where('id_pengajuan', $id)->lockForUpdate()->get()->all();
            DB::table('transport_input')->where('id_pengajuan', $id)->update(['id_pengajuan' => null]);
            $now = now();
            DB::table('transport_pengajuan')->where('id', $id)->update(['phase' => 'dibatalkan', 'closed_by' => Auth::id(), 'closed_date' => $now, 'alasan_close' => $alasan, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::log($id, 'batal', $alasan.($released ? ' Dilepas: '.self::noteOf($released) : ''));
            write_log('Pengajuan Transportasi', 'Batal', 'Batalkan pengajuan transportasi '.$old->no_doc, ['old' => (array) $old, 'alasan' => $alasan], 'transport_pengajuan', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc];
        }, self::ATTEMPTS);
    }

    /**
     * Keputusan Finance. Tolak wajib beralasan; hanya untuk pengajuan yang menunggu Finance; pengaju tidak memutuskan pengajuannya sendiri kecuali Superadmin; keputusan final.
     *
     * @param  'setuju'|'tolak'  $aksi
     */
    public static function decide(int $id, string $aksi, array $in): object
    {
        $note = is_string($in['catatan'] ?? null) ? trim($in['catatan']) : '';
        if (mb_strlen($note) > 1000) {
            self::fail('catatan', 'Catatan maksimal 1000 karakter.');
        }
        if ($aksi === 'tolak' && $note === '') {
            self::fail('alasan', 'Alasan tolak harus diisi.');
        }

        return DB::transaction(function () use ($id, $aksi, $note) {
            $old = self::lockedRow($id);
            if ($old->phase !== 'menunggu_finance') {
                self::fail('id', 'Pengajuan ini tidak sedang menunggu approval Finance (status: '.(self::PHASE_LABEL[$old->phase] ?? $old->phase).').');
            }
            if ((int) $old->created_by === (int) Auth::id() && ! self::superadmin()) {
                self::fail('id', 'Anda tidak dapat memutuskan pengajuan yang Anda ajukan sendiri.');
            }
            $now = now();
            $by = Auth::id();
            $set = $aksi === 'setuju' ? ['phase' => 'disetujui', 'app_finance_by' => $by, 'app_finance_date' => $now, 'catatan_finance' => $note === '' ? null : $note]
                : ['phase' => 'ditolak', 'tolak_by' => $by, 'tolak_date' => $now, 'tolak_alasan' => $note];
            DB::table('transport_pengajuan')->where('id', $id)->update($set + ['updated_by' => $by, 'updated_date' => $now]);
            self::log($id, $aksi, $note === '' ? null : $note);
            write_log('Approval Transportasi', $aksi === 'setuju' ? 'Approve' : 'Reject', ($aksi === 'setuju' ? 'Setujui ' : 'Tolak ').'pengajuan transportasi '.$old->no_doc,
                ['old' => (array) $old, 'new' => (array) DB::table('transport_pengajuan')->where('id', $id)->first()], 'transport_pengajuan', $id, $old->no_doc);

            return (object) ['id' => $id, 'no_doc' => $old->no_doc, 'phase' => $set['phase'], 'setuju' => $aksi === 'setuju'];
        }, self::ATTEMPTS);
    }
}
