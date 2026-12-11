<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan Pembayaran Periodik dan Approval Pengajuan Periodik (specs/docs-to-be/fr-nfr-pengajuan-periodik.md, USULAN menunggu BA; asal perilaku: RE modul pengajuan_rutin Sendigs;
 * logika murni = port Periodik_logic). Satu batch (BP-YYMM-NNN) berisi banyak item (PI-YYYY-NNNNN); satu item = satu baris master ms_budget_rutin (Budget Periodik).
 * Approval satu tingkat, keputusan per item (A atau R). Pemakaian item mengisi BudgetPeriodik::usage().
 * Beda dari Sendigs: semua aksi memeriksa hak, departemen, dan status; setiap item menunggu wajib diputuskan A atau R (Sendigs menganggap Approve bila kosong); periode hanya bulan ini sampai
 * +2 bulan dan satu item aktif per (master, periode) ditegakkan UNIQUE lock_key; edit, batal, dan keputusan dikunci baris; pembuat tidak memutuskan batchnya sendiri (kecuali Superadmin);
 * nominal dibaca dari master (0 < biaya <= nilai master); lampiran divalidasi, privat, dan dibuang saat diganti, dibatalkan, atau transaksi gagal; semua pelaku id_user.
 */
class PengajuanPeriodik
{
    public const MENU = 'pengajuan_periodik';

    public const APPROVAL_MENU = 'approval_pengajuan_periodik';

    public const FILE_PREFIX = 'uploads/pengajuan_periodik/';

    public const FILE_TYPES = ['pdf', 'jpg', 'png'];

    public const ATTEMPTS = 3;

    public const BATCH_STATUS = ['W' => 'Waiting Approval', 'A' => 'Approved', 'R' => 'Rejected', 'P' => 'Partially Approved'];

    public const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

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

    /** Departemen pengguna (null bila tidak ada di master). Superadmin tidak dibatasi. */
    public static function userDept(): ?int
    {
        return PrDepartemen::userDepartemen();
    }

    public static function mayDept(int $dept): bool
    {
        return self::superadmin() || self::userDept() === $dept;
    }

    private static function requireDept(int $dept): void
    {
        if (! self::mayDept($dept)) {
            self::fail('departement', 'Anda tidak memiliki akses ke data departemen ini.');
        }
    }

    public static function canView(object|array $batch): bool
    {
        $dept = (int) (is_array($batch) ? $batch['departement'] : $batch->departement);

        return self::mayDept($dept) || self::approver();
    }

    public static function mayDecide(object|array $batch): bool
    {
        $by = (int) (is_array($batch) ? $batch['created_by'] : $batch->created_by);

        return $by !== (int) Auth::id() || self::superadmin();
    }

    // ---- logika murni (port Periodik_logic) ---------------------------------------------------------------------------------------

    /** item_status -> huruf: 0 menunggu (W), 8 ditolak approver (R), selain itu disetujui (A). */
    public static function letter(int $itemStatus): string
    {
        return $itemStatus === 0 ? 'W' : ($itemStatus === 8 ? 'R' : 'A');
    }

    /** @param list<string> $letters */
    public static function batchStatus(array $letters): array
    {
        $u = array_values(array_unique($letters));
        if (count($u) === 1) {
            return [$u[0], self::BATCH_STATUS[$u[0]]];
        }

        return ['P', self::BATCH_STATUS['P']];
    }

    /** Kunci periode: tahun untuk master Tahunan, YYYY-MM untuk Bulanan. */
    public static function periodKey(string $tipe, string $periode): string
    {
        return $tipe === 'tahun' ? substr($periode, 0, 4) : $periode;
    }

    /**
     * Status baris master pada form untuk satu periode: off (nonaktif), done (masa habis), lock (sudah diajukan di periode itu atau pembayaran terakhir menunggu),
     * back (ditolak, boleh diajukan ulang), closed (ditolak lalu ditutup, tersembunyi), free. $items = semua item master ini di batch aktif lain, urut id naik.
     *
     * @param  array<string,mixed>  $master
     * @param  list<array<string,mixed>>  $items
     * @return array<string,mixed>
     */
    public static function state(array $master, array $items, string $periode): array
    {
        $used = (int) ($master['masa_awal'] ?? 0);
        $pend = [];
        foreach ($items as $i) {
            if ($i['status'] === 'A') {
                $used++;
            } elseif ($i['status'] === 'W') {
                $pend[] = $i;
            }
        }
        $masa = (int) ($master['masa_berlaku'] ?? 0);
        $out = ['state' => 'free', 'used' => $used, 'pend' => $pend, 'ke' => $used + count($pend) + 1, 'masa' => $masa];
        if (isset($master['aktif']) && ! (int) $master['aktif']) {
            $out['state'] = 'off';

            return $out;
        }
        if ($masa > 0 && $used >= $masa) {
            $out['state'] = 'done';

            return $out;
        }
        $key = self::periodKey((string) $master['tipe'], $periode);
        $same = array_values(array_filter($items, fn ($i) => self::periodKey((string) $master['tipe'], (string) $i['periode']) === $key));
        if (! empty($master['boleh_ulang_periode'])) {
            $out['same'] = array_values(array_filter($same, fn ($i) => $i['status'] !== 'R'));
            $same = [];
        }
        foreach ($same as $i) {
            if ($i['status'] !== 'R') {
                $out['state'] = 'lock';
                $out['lock'] = $i;

                return $out;
            }
        }
        if ($masa > 0 && $used + count($pend) >= $masa) {
            $out['state'] = 'lock';
            $out['lock'] = $pend[0] ?? null;
            $out['last'] = true;

            return $out;
        }
        $open = null;
        foreach ($same as $i) {
            if (empty($i['resub'])) {
                $open = $i;
            }
        }
        if ($open) {
            $out['state'] = ! empty($open['closed_at']) ? 'closed' : 'back';
            $out['back'] = $open;
        }

        return $out;
    }

    /** @param array<string,mixed> $st */
    public static function masaTag(array $st): string
    {
        if ($st['masa'] <= 0) {
            return '';
        }
        if (! empty($st['last'])) {
            return 'Pembayaran terakhir sedang menunggu approval';
        }
        if (in_array($st['state'], ['free', 'back'], true)) {
            return 'Pembayaran ke-'.$st['ke'].' dari '.$st['masa'].($st['ke'] === $st['masa'] ? ' (terakhir)' : '');
        }

        return '';
    }

    /** Awalan keterangan item yang disimpan: "Pembayaran ke-x dari n", kosong untuk masa Selalu. */
    public static function ketPrefix(array $st): string
    {
        return $st['masa'] > 0 && in_array($st['state'], ['free', 'back'], true) ? 'Pembayaran ke-'.$st['ke'].' dari '.$st['masa'] : '';
    }

    public static function userKet(?string $ket): string
    {
        return (string) preg_replace('/^Pembayaran ke-\d+ dari \d+(?: - )?/', '', (string) $ket);
    }

    /**
     * Progres satu item: dua langkah (langkah Request Payment/Finance disembunyikan sampai sumber periodik ada di Request Payment).
     *
     * @return array{kind:string,label:string,sub:string}
     */
    public static function progress(string $letter, ?string $when, ?string $resub, ?string $closedAt): array
    {
        $date = $when ? substr($when, 0, 10) : '';
        if ($letter === 'W') {
            return ['kind' => 'cur', 'label' => 'Menunggu approval pengajuan', 'sub' => ''];
        }
        if ($letter === 'R') {
            return ['kind' => 'rej', 'label' => 'Ditolak', 'sub' => ($resub ? 'Diajukan ulang sebagai '.$resub : ($closedAt ? 'Ditutup, tidak diajukan ulang' : 'Belum diajukan ulang')).($date ? ' · '.$date : '')];
        }

        return ['kind' => 'done', 'label' => 'Disetujui', 'sub' => $date];
    }

    // ---- periode ----------------------------------------------------------------------------------------------------------------

    /** @return list<array{value:string,label:string}> bulan ini sampai dua bulan ke depan */
    public static function periodOptions(): array
    {
        $out = [];
        $d = now()->startOfMonth();
        for ($i = 0; $i < 3; $i++) {
            $out[] = ['value' => $d->format('Y-m'), 'label' => self::BULAN[(int) $d->format('n') - 1].' '.$d->format('Y')];
            $d = $d->addMonth();
        }

        return $out;
    }

    private static function validPeriode(mixed $p): string
    {
        $p = is_string($p) ? $p : '';
        foreach (self::periodOptions() as $o) {
            if ($o['value'] === $p) {
                return $p;
            }
        }
        self::fail('periode', 'Periode pembayaran tidak valid. Pilih bulan ini sampai dua bulan ke depan.');
    }

    // ---- data master dan item -----------------------------------------------------------------------------------------------------

    private static function plain(mixed $v): string
    {
        $s = (string) BigDecimal::of((string) $v)->toScale(2, RoundingMode::HalfUp);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /**
     * Item per master di batch aktif (kecuali $exceptBatch), urut id naik, dalam bentuk yang dipakai state().
     *
     * @param  list<int>  $ids
     * @return array<int,list<array<string,mixed>>>
     */
    private static function itemsByMaster(array $ids, ?int $exceptBatch = null): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        $rows = DB::table('tr_pengajuan_rutin_detail as d')->join('tr_pengajuan_rutin as p', 'p.id', '=', 'd.id_pengajuan')->where('p.phase', 'aktif')->whereIn('d.id_budget', $ids)
            ->when($exceptBatch, fn ($q, $b) => $q->where('p.id', '<>', $b))->orderBy('d.id')
            ->get(['d.id', 'd.id_budget', 'd.no_item', 'd.nilai', 'd.item_status', 'd.item_reject_ket', 'd.diajukan_ulang_sebagai', 'd.closed_at', 'd.revisi_dari', 'd.item_approved_date', 'p.periode', 'p.no_doc as no_batch', 'p.tanggal_doc']);
        foreach ($rows as $r) {
            $out[(int) $r->id_budget][] = ['id' => (int) $r->id, 'no_item' => $r->no_item, 'no_batch' => $r->no_batch, 'status' => self::letter((int) $r->item_status), 'nilai' => self::plain($r->nilai), 'periode' => $r->periode,
                'note' => $r->item_reject_ket, 'resub' => $r->diajukan_ulang_sebagai, 'closed_at' => $r->closed_at, 'ref' => $r->revisi_dari, 'at' => $r->item_approved_date, 'tgl_batch' => $r->tanggal_doc];
        }

        return $out;
    }

    /** @return array<int,array{bank:string,no_rekening:string,nama_rekening:string}> */
    private static function lastBank(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        $latest = DB::table('tr_pengajuan_rutin_detail')->whereIn('id_budget', $ids)->groupBy('id_budget')->selectRaw('MAX(id) as mid')->pluck('mid')->all();
        foreach (DB::table('tr_pengajuan_rutin_detail')->whereIn('id', $latest)->get(['id_budget', 'bank', 'no_rekening', 'nama_rekening']) as $r) {
            $out[(int) $r->id_budget] = ['bank' => $r->bank, 'no_rekening' => $r->no_rekening, 'nama_rekening' => $r->nama_rekening];
        }

        return $out;
    }

    private static function masterArray(object $m): array
    {
        return ['id' => (int) $m->id, 'coa' => $m->coa, 'nama' => $m->nama, 'tipe' => $m->tipe === 'tahun' ? 'tahun' : 'bulan', 'tanggal' => $m->tanggal, 'nilai' => (float) $m->nilai,
            'masa_berlaku' => (int) $m->masa_berlaku, 'masa_awal' => (int) $m->masa_awal, 'aktif' => (int) $m->aktif, 'boleh_ulang_periode' => (int) $m->boleh_ulang_periode];
    }

    /**
     * Baris form untuk satu departemen dan periode. Pada edit ($exceptBatch) item milik batch itu ikut sebagai baris yang dapat diubah.
     *
     * @return array{rows:list<array<string,mixed>>,hidden:int}
     */
    public static function formRows(int $dept, string $periode, ?int $exceptBatch = null): array
    {
        $masters = DB::table('ms_budget_rutin')->where('departement', $dept)->orderBy('coa')->orderBy('nama')->orderBy('id')->get();
        $ids = $masters->pluck('id')->map(fn ($i) => (int) $i)->all();
        $items = self::itemsByMaster($ids, $exceptBatch);
        $bank = self::lastBank($ids);
        $own = [];
        if ($exceptBatch) {
            foreach (DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $exceptBatch)->get() as $d) {
                $own[(int) $d->id_budget] = $d;
            }
        }
        $rows = [];
        $hidden = 0;
        foreach ($masters as $m) {
            $arr = self::masterArray($m);
            $st = self::state($arr, $items[$arr['id']] ?? [], $periode);
            $mine = $own[$arr['id']] ?? null;
            if (! $mine && in_array($st['state'], ['off', 'done', 'closed'], true)) {
                $hidden++;

                continue;
            }
            $b = $bank[$arr['id']] ?? ['bank' => '', 'no_rekening' => '', 'nama_rekening' => ''];
            $rows[] = ['id' => $arr['id'], 'coa' => $arr['coa'], 'nama' => $arr['nama'], 'tipe' => $arr['tipe'], 'jadwal' => BudgetPeriodik::scheduleText($arr['tipe'], $arr['tanggal']), 'nilai' => self::plain($arr['nilai']),
                'masa_berlaku' => $arr['masa_berlaku'], 'state' => $mine ? 'free' : $st['state'], 'tag' => $mine ? self::masaTag(['state' => 'free'] + $st) : self::masaTag($st),
                'lock' => $st['state'] === 'lock' && ! $mine ? ['no_item' => $st['lock']['no_item'] ?? null, 'no_batch' => $st['lock']['no_batch'] ?? null, 'last' => ! empty($st['last'])] : null,
                'back' => $st['state'] === 'back' && ! $mine ? ['id' => $st['back']['id'], 'no_item' => $st['back']['no_item'], 'note' => $st['back']['note'], 'nilai' => $st['back']['nilai']] : null,
                'tahunan' => $arr['tipe'] === 'tahun', 'bank' => $mine ? $mine->bank : $b['bank'], 'no_rekening' => $mine ? $mine->no_rekening : $b['no_rekening'],
                'nama_rekening' => $mine ? $mine->nama_rekening : $b['nama_rekening'],
                'own' => $mine ? ['no_item' => $mine->no_item, 'nilai' => self::plain($mine->nilai), 'ket' => self::userKet($mine->keterangan), 'doc' => $mine->doc_path ? ['name' => $mine->doc_nama, 'href' => '/documents/pengajuan_periodik/'.$mine->id] : null] : null];
        }
        usort($rows, fn ($a, $b) => ($a['state'] === 'lock') <=> ($b['state'] === 'lock'));

        return ['rows' => $rows, 'hidden' => $hidden];
    }

    /**
     * Pilihan departemen untuk "+ New": departemen yang boleh dipakai pengguna, jumlah item yang dapat diajukan bulan ini, dan ada tidaknya budget aktif.
     *
     * @return list<array{id:int,nama:string,count:int,has_budget:bool}>
     */
    public static function departmentChoices(): array
    {
        $dept = self::superadmin() ? null : self::userDept();
        if (! self::superadmin() && $dept === null) {
            return [];
        }
        $periode = now()->format('Y-m');
        $out = [];
        foreach (DB::table('ms_departemen')->where('aktif', 1)->when($dept, fn ($q) => $q->where('id', $dept))->orderBy('nama')->get(['id', 'nama']) as $d) {
            $masters = DB::table('ms_budget_rutin')->where('departement', $d->id)->where('aktif', 1)->get();
            $items = self::itemsByMaster($masters->pluck('id')->map(fn ($i) => (int) $i)->all());
            $count = 0;
            foreach ($masters as $m) {
                $arr = self::masterArray($m);
                $count += in_array(self::state($arr, $items[$arr['id']] ?? [], $periode)['state'], ['free', 'back'], true) ? 1 : 0;
            }
            $out[] = ['id' => (int) $d->id, 'nama' => $d->nama, 'count' => $count, 'has_budget' => $masters->isNotEmpty()];
        }

        return $out;
    }

    /**
     * Pemakaian pembayaran periodik per item master untuk Budget Periodik: in_sys (disetujui atau lebih lanjut), pend (menunggu), rej (penolakan terakhir).
     *
     * @param  list<int>  $ids
     * @return array<int,array{in_sys:int,pend:int,rej:?array{no:string,note:string}}>
     */
    public static function usage(array $ids): array
    {
        $out = array_fill_keys($ids, ['in_sys' => 0, 'pend' => 0, 'rej' => null]);
        if ($ids === [] || ! Schema::hasTable('tr_pengajuan_rutin_detail')) {
            return $out;
        }
        $rows = DB::table('tr_pengajuan_rutin_detail as d')->join('tr_pengajuan_rutin as p', 'p.id', '=', 'd.id_pengajuan')->where('p.phase', 'aktif')->whereIn('d.id_budget', $ids)->orderBy('d.id')
            ->get(['d.id_budget', 'd.no_item', 'd.item_status', 'd.item_reject_ket']);
        $last = [];
        foreach ($rows as $r) {
            $id = (int) $r->id_budget;
            $letter = self::letter((int) $r->item_status);
            if ($letter === 'A') {
                $out[$id]['in_sys']++;
            } elseif ($letter === 'W') {
                $out[$id]['pend']++;
            }
            $last[$id] = $r;
        }
        foreach ($last as $id => $r) {
            if (self::letter((int) $r->item_status) === 'R') {
                $out[$id]['rej'] = ['no' => $r->no_item, 'note' => (string) $r->item_reject_ket];
            }
        }

        return $out;
    }

    // ---- validasi isian ---------------------------------------------------------------------------------------------------------------

    /**
     * Isian per item (kunci = id master) yang biayanya terisi; baris kosong atau nol diabaikan seperti Sendigs. Format dan panjang divalidasi di sini; nilai terhadap master di dalam transaksi.
     *
     * @return array<int,array{biaya:BigDecimal,ket:string,bank:string,no_rekening:string,nama_rekening:string}>
     */
    private static function parse(array $in): array
    {
        $biaya = is_array($in['biaya'] ?? null) ? $in['biaya'] : [];
        $out = [];
        foreach ($biaya as $id => $raw) {
            if (! is_scalar($raw) || ! is_numeric((string) $id) || (int) $id < 1) {
                continue;
            }
            $v = trim(str_replace(',', '', (string) $raw));
            if ($v === '' || (preg_match('/^0+(\.0+)?$/', $v) === 1)) {
                continue;
            }
            $id = (int) $id;
            if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) !== 1) {
                self::fail('biaya', 'Perkiraan biaya harus angka lebih besar dari 0 (maksimal 13 digit, 2 desimal).');
            }
            $field = function (string $key, string $label, int $max, ?string $pattern = null) use ($in, $id): string {
                $arr = is_array($in[$key] ?? null) ? $in[$key] : [];
                $x = isset($arr[$id]) && is_scalar($arr[$id]) ? trim((string) $arr[$id]) : '';
                if ($x === '') {
                    self::fail($key, $label.' wajib diisi untuk setiap item yang diajukan.');
                }
                if (mb_strlen($x) > $max) {
                    self::fail($key, $label.' maksimal '.$max.' karakter.');
                }
                if ($pattern && preg_match($pattern, $x) !== 1) {
                    self::fail($key, $label.' tidak valid.');
                }

                return $x;
            };
            $ketArr = is_array($in['ket'] ?? null) ? $in['ket'] : [];
            $ket = isset($ketArr[$id]) && is_scalar($ketArr[$id]) ? trim((string) $ketArr[$id]) : '';
            if (mb_strlen($ket) > 400) {
                self::fail('ket', 'Keterangan maksimal 400 karakter.');
            }
            $out[$id] = ['biaya' => BigDecimal::of($v)->toScale(2, RoundingMode::HalfUp), 'ket' => $ket, 'bank' => $field('bank', 'Bank', 100),
                'no_rekening' => $field('no_rekening', 'Nomor rekening', 50, '/^[0-9][0-9 .\-]{2,49}$/'), 'nama_rekening' => $field('nama_rekening', 'Nama rekening', 100)];
        }
        if ($out === []) {
            self::fail('biaya', 'Isi perkiraan biaya minimal satu item sebelum menyimpan.');
        }

        return $out;
    }

    /**
     * Simpan lampiran (satu per item) di penyimpanan privat; hanya untuk id yang diajukan. Pesan galat memakai kunci `doc`.
     *
     * @param  list<int>  $ids
     * @return array<int,array{path:string,name:string,ext:string,size:int}>
     */
    private static function storeFiles(array $files, array $ids): array
    {
        $stored = [];
        try {
            foreach ($ids as $id) {
                $f = $files[$id] ?? null;
                if (! $f instanceof UploadedFile) {
                    continue;
                }
                if (! $f->isValid()) {
                    self::fail('doc', 'Dokumen gagal diunggah. Coba lagi.');
                }
                $stored[$id] = QuotationFiles::store($f, false, self::FILE_PREFIX, self::FILE_TYPES);
            }
        } catch (ValidationException $e) {
            QuotationFiles::discard(array_values($stored));
            self::fail('doc', (string) ($e->errors()['file'][0] ?? $e->errors()['doc'][0] ?? 'Dokumen tidak valid.'));
        }

        return $stored;
    }

    // ---- nomor ------------------------------------------------------------------------------------------------------------------------

    /** BP-YYMM-NNN, reset bulanan, dikunci; dipanggil di dalam transaksi. */
    private static function nextBatchNo(): string
    {
        $stem = 'BP-'.now()->format('ym').'-';
        $max = 0;
        foreach (DB::table('tr_pengajuan_rutin')->where('no_doc', 'like', $stem.'%')->lockForUpdate()->pluck('no_doc') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{3})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 999) {
            self::fail('nomor', 'Nomor batch bulan ini sudah mencapai batas 999.');
        }

        return $stem.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** PI-YYYY-NNNNN, reset tahunan, dikunci; dipanggil di dalam transaksi. */
    private static function nextItemNo(): string
    {
        $stem = 'PI-'.now()->format('Y').'-';
        $max = 0;
        foreach (DB::table('tr_pengajuan_rutin_detail')->where('no_item', 'like', $stem.'%')->lockForUpdate()->pluck('no_item') as $code) {
            if (preg_match('/^'.preg_quote($stem, '/').'(\d{5})$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        if ($max >= 99999) {
            self::fail('nomor', 'Nomor item tahun ini sudah mencapai batas 99999.');
        }

        return $stem.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    // ---- daftar -----------------------------------------------------------------------------------------------------------------------

    private static function cnt(string $cond): string
    {
        return '(SELECT COUNT(*) FROM tr_pengajuan_rutin_detail x WHERE x.id_pengajuan = p.id AND '.$cond.')';
    }

    /** Pembatasan departemen untuk daftar pengaju: non-Superadmin hanya departemennya, tanpa departemen = kosong. */
    private static function scopeDept(Builder $q, string $col): void
    {
        if (self::superadmin()) {
            return;
        }
        $d = self::userDept();
        $d === null ? $q->whereRaw('1 = 0') : $q->where($col, $d);
    }

    /**
     * Batch (satu baris per batch aktif) dengan hitungan item per keputusan. $view: wait (ada item menunggu) atau rec (semua sudah diputuskan); $filter pada rec: A, P, R.
     */
    public static function batchList(string $view, ?string $filter, bool $scoped): Builder
    {
        $q = DB::table('tr_pengajuan_rutin as p')->join('ms_departemen as d', 'd.id', '=', 'p.departement')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->where('p.phase', 'aktif')
            ->select(['p.id', 'p.no_doc', 'p.periode', 'p.tanggal_doc', 'p.nilai_total', 'p.created_by', 'p.created_date', 'd.nama as dept_name', 'u.nm_lengkap as nama',
                DB::raw(self::cnt('x.item_status = 0').' as n_w'), DB::raw(self::cnt('x.item_status NOT IN (0, 8)').' as n_a'), DB::raw(self::cnt('x.item_status = 8').' as n_r')]);
        if ($scoped) {
            self::scopeDept($q, 'p.departement');
        }
        if ($view === 'wait') {
            $q->whereRaw(self::cnt('x.item_status = 0').' > 0');
        } else {
            $q->whereRaw(self::cnt('x.item_status = 0').' = 0');
            match ($filter) {
                'A' => $q->whereRaw(self::cnt('x.item_status NOT IN (0, 8)').' > 0')->whereRaw(self::cnt('x.item_status = 8').' = 0'),
                'R' => $q->whereRaw(self::cnt('x.item_status NOT IN (0, 8)').' = 0')->whereRaw(self::cnt('x.item_status = 8').' > 0'),
                'P' => $q->whereRaw(self::cnt('x.item_status NOT IN (0, 8)').' > 0')->whereRaw(self::cnt('x.item_status = 8').' > 0'),
                default => null,
            };
        }

        return $q;
    }

    /** Item (satu baris per item pada batch aktif). $view: wait (menunggu) atau rec (sudah diputuskan); $filter pada rec: A atau R. */
    public static function itemList(string $view, ?string $filter, bool $scoped): Builder
    {
        $q = DB::table('tr_pengajuan_rutin_detail as i')->join('tr_pengajuan_rutin as p', 'p.id', '=', 'i.id_pengajuan')->join('ms_departemen as d', 'd.id', '=', 'p.departement')
            ->leftJoin('users as u', 'u.id_user', '=', 'i.item_approved_by')->where('p.phase', 'aktif')
            ->select(['i.id', 'i.no_item', 'i.nama', 'i.nilai', 'i.keterangan', 'i.item_status', 'i.item_reject_ket', 'i.item_approved_date', 'i.revisi_dari', 'i.diajukan_ulang_sebagai', 'i.closed_at', 'p.id as id_batch', 'p.no_doc',
                'p.tanggal_doc', 'd.nama as dept_name', 'u.nm_lengkap as decided_by']);
        if ($scoped) {
            self::scopeDept($q, 'p.departement');
        }
        $view === 'wait' ? $q->where('i.item_status', 0) : $q->where('i.item_status', '<>', 0);
        if ($view === 'rec' && $filter === 'A') {
            $q->whereNotIn('i.item_status', [0, 8]);
        } elseif ($view === 'rec' && $filter === 'R') {
            $q->where('i.item_status', 8);
        }

        return $q;
    }

    public static function waitCount(bool $scoped): int
    {
        return (int) self::batchList('wait', null, $scoped)->count();
    }

    public static function recCount(bool $scoped): int
    {
        return (int) self::batchList('rec', null, $scoped)->count();
    }

    public static function periodLabel(string $periode): string
    {
        foreach (self::periodOptions() as $o) {
            if ($o['value'] === $periode) {
                return $o['label'];
            }
        }

        return preg_match('/^(\d{4})-(\d{2})$/', $periode, $m) === 1 && (int) $m[2] >= 1 && (int) $m[2] <= 12 ? self::BULAN[(int) $m[2] - 1].' '.$m[1] : $periode;
    }

    /**
     * Ringkasan item per batch untuk kolom "Item" pada daftar.
     *
     * @param  list<int>  $ids
     * @return array<int,list<array{no_item:string,nama:string,nilai:string,keterangan:?string}>>
     */
    public static function itemsOfBatches(array $ids): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach (DB::table('tr_pengajuan_rutin_detail')->whereIn('id_pengajuan', $ids)->orderBy('id')->get(['id_pengajuan', 'no_item', 'nama', 'nilai', 'keterangan']) as $r) {
            $out[(int) $r->id_pengajuan][] = ['no_item' => $r->no_item, 'nama' => $r->nama, 'nilai' => self::plain($r->nilai), 'keterangan' => $r->keterangan];
        }

        return $out;
    }

    public static function batchRow(object $r): array
    {
        [$letter, $label] = self::batchStatus(array_merge(array_fill(0, (int) $r->n_w, 'W'), array_fill(0, (int) $r->n_a, 'A'), array_fill(0, (int) $r->n_r, 'R')));
        $editable = (int) $r->n_a === 0 && (int) $r->n_r === 0 && (int) $r->n_w > 0;

        return ['id' => (int) $r->id, 'no_doc' => $r->no_doc, 'dept_name' => $r->dept_name, 'periode' => $r->periode, 'tanggal_doc' => $r->tanggal_doc, 'nilai_total' => self::plain($r->nilai_total), 'nama' => $r->nama,
            'status' => $letter, 'status_label' => $label, 'n_a' => (int) $r->n_a, 'n_r' => (int) $r->n_r, 'n_w' => (int) $r->n_w, 'editable' => $editable];
    }

    public static function itemRow(object $r): array
    {
        $letter = self::letter((int) $r->item_status);
        $p = self::progress($letter, $r->item_approved_date, $r->diajukan_ulang_sebagai, $r->closed_at);

        return ['id' => (int) $r->id, 'no_item' => $r->no_item, 'id_batch' => (int) $r->id_batch, 'no_doc' => $r->no_doc, 'dept_name' => $r->dept_name, 'nama' => $r->nama, 'nilai' => self::plain($r->nilai),
            'keterangan' => $r->keterangan, 'status' => $letter, 'reject_ket' => $r->item_reject_ket, 'revisi_dari' => $r->revisi_dari, 'resub' => $r->diajukan_ulang_sebagai, 'progress' => $p,
            'decided_by' => $r->decided_by, 'decided_date' => $r->item_approved_date, 'tanggal_doc' => $r->tanggal_doc];
    }

    public static function search(Builder $query, ?string $term, string $mode): void
    {
        $query->when($term, function ($q, $v) use ($mode) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v).'%';
            $mode === 'item'
                ? $q->where(fn ($z) => $z->where('i.no_item', 'like', $like)->orWhere('p.no_doc', 'like', $like)->orWhere('i.nama', 'like', $like)->orWhere('d.nama', 'like', $like)->orWhere('i.keterangan', 'like', $like))
                : $q->where(fn ($z) => $z->where('p.no_doc', 'like', $like)->orWhere('d.nama', 'like', $like)->orWhere('u.nm_lengkap', 'like', $like));
        });
    }

    // ---- detail -----------------------------------------------------------------------------------------------------------------------

    /**
     * Satu batch lengkap (termasuk yang dibatalkan): header, item beserta dokumen, rantai revisi, dan riwayat.
     *
     * @return array<string,mixed>
     */
    public static function find(int $id): array
    {
        $b = DB::table('tr_pengajuan_rutin as p')->join('ms_departemen as d', 'd.id', '=', 'p.departement')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')->where('p.id', $id)
            ->first(['p.*', 'd.nama as dept_name', 'u.nm_lengkap as nama']) ?? abort(404);
        abort_unless(self::canView($b), 403);
        $details = DB::table('tr_pengajuan_rutin_detail as i')->leftJoin('users as u', 'u.id_user', '=', 'i.item_approved_by')->where('i.id_pengajuan', $id)->orderBy('i.id')->get(['i.*', 'u.nm_lengkap as decided_by']);
        $items = [];
        $letters = [];
        foreach ($details as $d) {
            $letter = self::letter((int) $d->item_status);
            $letters[] = $letter;
            $items[] = ['id' => (int) $d->id, 'no_item' => $d->no_item, 'id_budget' => (int) $d->id_budget, 'nama' => $d->nama, 'coa' => $d->coa, 'jadwal' => $d->jadwal, 'budget' => self::plain($d->budget), 'nilai' => self::plain($d->nilai),
                'keterangan' => $d->keterangan, 'bank' => $d->bank, 'no_rekening' => $d->no_rekening, 'nama_rekening' => $d->nama_rekening, 'status' => $letter, 'reject_ket' => $d->item_reject_ket, 'decided_by' => $d->decided_by,
                'decided_date' => $d->item_approved_date, 'revisi_dari' => $d->revisi_dari, 'resub' => $d->diajukan_ulang_sebagai, 'closed_note' => $d->closed_note, 'closed_at' => $d->closed_at,
                'doc' => $d->doc_path ? ['name' => $d->doc_nama, 'href' => '/documents/pengajuan_periodik/'.$d->id] : null, 'chain' => self::chain($d->revisi_dari, (int) $d->id_budget),
                'progress' => self::progress($letter, $d->item_approved_date, $d->diajukan_ulang_sebagai, $d->closed_at), 'can_close' => $letter === 'R' && ! $d->diajukan_ulang_sebagai && ! $d->closed_at && $b->phase === 'aktif'];
        }
        [$letter, $label] = $letters ? self::batchStatus($letters) : ['W', self::BATCH_STATUS['W']];
        $log = DB::table('tr_pengajuan_rutin_log as l')->leftJoin('users as u', 'u.id_user', '=', 'l.actor')->where('l.id_pengajuan', $id)->orderBy('l.id')->get(['l.aksi', 'l.date', 'l.note', 'u.nm_lengkap as by_name'])
            ->map(fn ($l) => ['aksi' => $l->aksi, 'by' => $l->by_name, 'date' => $l->date, 'note' => $l->note])->all();

        return ['id' => (int) $b->id, 'no_doc' => $b->no_doc, 'departement' => (int) $b->departement, 'dept_name' => $b->dept_name, 'periode' => $b->periode, 'tanggal_doc' => $b->tanggal_doc, 'nilai_total' => self::plain($b->nilai_total),
            'phase' => $b->phase, 'created_by' => (int) $b->created_by, 'nama' => $b->nama, 'created_date' => $b->created_date, 'alasan_close' => $b->alasan_close, 'closed_date' => $b->closed_date,
            'status' => $letter, 'status_label' => $b->phase === 'dibatalkan' ? 'Dibatalkan' : $label, 'items' => $items, 'log' => $log,
            'editable' => $b->phase === 'aktif' && $letters !== [] && count(array_unique($letters)) === 1 && $letters[0] === 'W'];
    }

    /** Rantai penolakan sebelum item ini (maksimal 10 tingkat), untuk tampilan riwayat revisi. @return list<array{no:string,note:?string}> */
    private static function chain(?string $ref, int $idBudget): array
    {
        $out = [];
        for ($i = 0; $i < 10 && $ref; $i++) {
            $r = DB::table('tr_pengajuan_rutin_detail')->where('no_item', $ref)->where('id_budget', $idBudget)->first(['no_item', 'item_reject_ket', 'revisi_dari']);
            if (! $r) {
                break;
            }
            $out[] = ['no' => $r->no_item, 'note' => $r->item_reject_ket];
            $ref = $r->revisi_dari;
        }

        return $out;
    }

    private static function log(int $id, string $aksi, ?string $note = null): void
    {
        DB::table('tr_pengajuan_rutin_log')->insert(['id_pengajuan' => $id, 'aksi' => $aksi, 'actor' => Auth::id(), 'date' => now(), 'note' => $note]);
    }

    private static function lockedBatch(int $id): object
    {
        return DB::table('tr_pengajuan_rutin')->where('id', $id)->lockForUpdate()->first() ?? self::fail('id', 'Batch pengajuan tidak ditemukan.');
    }

    private static function lockKey(array $master, string $periode): ?string
    {
        return $master['boleh_ulang_periode'] ? null : $master['id'].':'.self::periodKey($master['tipe'], $periode);
    }

    private static function duplicate(QueryException $e): bool
    {
        $m = strtolower($e->getMessage());

        return in_array((string) $e->getCode(), ['23000', '23505'], true) && (str_contains($m, 'unique') || str_contains($m, 'duplicate'));
    }

    // ---- tulis ------------------------------------------------------------------------------------------------------------------------

    /**
     * Buat batch baru untuk satu departemen dan periode. Server membaca master, memeriksa status tiap baris, dan membatasi biaya sampai nilai master.
     *
     * @param  array<int,UploadedFile>  $files  id master => berkas
     */
    public static function create(int $dept, mixed $periode, array $in, array $files): object
    {
        self::requireDept($dept);
        if (! DB::table('ms_departemen')->where('id', $dept)->exists()) {
            self::fail('departement', 'Departemen tidak ditemukan.');
        }
        $periode = self::validPeriode($periode);
        $lines = self::parse($in);
        $stored = self::storeFiles($files, array_keys($lines));
        try {
            return DB::transaction(function () use ($dept, $periode, $lines, $stored) {
                $masters = DB::table('ms_budget_rutin')->where('departement', $dept)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $items = self::itemsByMaster($masters->keys()->map(fn ($i) => (int) $i)->all());
                $no = self::nextBatchNo();
                $now = now();
                $batch = DB::table('tr_pengajuan_rutin')->insertGetId(['no_doc' => $no, 'tipe' => 'rutin', 'departement' => $dept, 'periode' => $periode, 'tanggal_doc' => $now->toDateString(), 'nilai_total' => 0,
                    'phase' => 'aktif', 'created_by' => Auth::id(), 'created_date' => $now]);
                $total = BigDecimal::zero();
                $count = 0;
                foreach ($lines as $id => $l) {
                    $m = $masters[$id] ?? self::fail('biaya', 'Item budget tidak ditemukan pada departemen ini.');
                    $arr = self::masterArray($m);
                    $st = self::state($arr, $items[$id] ?? [], $periode);
                    if (! in_array($st['state'], ['free', 'back'], true)) {
                        self::fail('biaya', '"'.$m->nama.'" tidak dapat diajukan pada periode ini.');
                    }
                    if ($l['biaya']->isGreaterThan(BigDecimal::of((string) $m->nilai))) {
                        self::fail('biaya', 'Perkiraan biaya "'.$m->nama.'" tidak boleh melebihi budget (Rp '.number_format((float) $m->nilai, 0, ',', '.').').');
                    }
                    $prefix = self::ketPrefix($st);
                    $ket = trim($prefix.($prefix !== '' && $l['ket'] !== '' ? ' - ' : '').$l['ket']);
                    $itemNo = self::nextItemNo();
                    $back = $st['state'] === 'back' ? $st['back'] : null;
                    DB::table('tr_pengajuan_rutin_detail')->insert(['id_pengajuan' => $batch, 'id_budget' => $id, 'no_item' => $itemNo, 'coa' => $m->coa, 'nama' => $m->nama, 'jadwal' => $m->tanggal, 'budget' => $m->nilai,
                        'nilai' => (string) $l['biaya'], 'keterangan' => $ket === '' ? null : $ket, 'doc_path' => $stored[$id]['path'] ?? null, 'doc_nama' => $stored[$id]['name'] ?? null, 'bank' => $l['bank'],
                        'no_rekening' => $l['no_rekening'], 'nama_rekening' => $l['nama_rekening'], 'item_status' => 0, 'revisi_dari' => $back['no_item'] ?? null, 'lock_key' => self::lockKey($arr, $periode),
                        'created_by' => Auth::id(), 'created_date' => $now]);
                    if ($back) {
                        DB::table('tr_pengajuan_rutin_detail')->where('no_item', $back['no_item'])->whereNull('diajukan_ulang_sebagai')->update(['diajukan_ulang_sebagai' => $itemNo]);
                    }
                    $total = $total->plus($l['biaya']);
                    $count++;
                }
                DB::table('tr_pengajuan_rutin')->where('id', $batch)->update(['nilai_total' => (string) $total->toScale(2)]);
                self::log($batch, 'ajukan', $count.' item');
                write_log('Pengajuan Periodik', 'Tambah', 'Ajukan batch periodik '.$no.' ('.$count.' item)', ['new' => (array) DB::table('tr_pengajuan_rutin')->where('id', $batch)->first()], 'tr_pengajuan_rutin', $batch, $no);

                return (object) ['id' => $batch, 'no_doc' => $no, 'count' => $count];
            }, self::ATTEMPTS);
        } catch (QueryException $e) {
            QuotationFiles::discard(array_values($stored));
            if (self::duplicate($e)) {
                self::fail('biaya', 'Salah satu item baru saja diajukan oleh permintaan lain pada periode yang sama. Muat ulang halaman lalu coba lagi.');
            }
            throw $e;
        } catch (\Throwable $e) {
            QuotationFiles::discard(array_values($stored));
            throw $e;
        }
    }

    /**
     * Ubah batch selama semua itemnya masih menunggu: item yang biayanya dikosongkan dihapus, item baru ditambahkan, dokumen lama dibuang bila diganti.
     *
     * @param  array<int,UploadedFile>  $files
     */
    public static function update(int $id, array $in, array $files): object
    {
        $lines = self::parse($in);
        $stored = self::storeFiles($files, array_keys($lines));
        try {
            $result = DB::transaction(function () use ($id, $lines, $stored) {
                $batch = self::lockedBatch($id);
                self::requireDept((int) $batch->departement);
                if ($batch->phase !== 'aktif') {
                    self::fail('id', 'Batch ini sudah dibatalkan.');
                }
                $own = DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $id)->lockForUpdate()->get()->keyBy('id_budget');
                if ($own->contains(fn ($d) => (int) $d->item_status !== 0)) {
                    self::fail('id', 'Batch ini sudah diproses approval sehingga tidak bisa diubah.');
                }
                $masters = DB::table('ms_budget_rutin')->where('departement', $batch->departement)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $items = self::itemsByMaster($masters->keys()->map(fn ($i) => (int) $i)->all(), $id);
                $now = now();
                $stale = [];
                $total = BigDecimal::zero();
                foreach ($own as $idBudget => $d) {
                    if (! isset($lines[$idBudget])) {
                        DB::table('tr_pengajuan_rutin_detail')->where('diajukan_ulang_sebagai', $d->no_item)->update(['diajukan_ulang_sebagai' => null]);
                        DB::table('tr_pengajuan_rutin_detail')->where('id', $d->id)->delete();
                        if ($d->doc_path) {
                            $stale[] = ['path' => $d->doc_path];
                        }
                    }
                }
                foreach ($lines as $idBudget => $l) {
                    $m = $masters[$idBudget] ?? self::fail('biaya', 'Item budget tidak ditemukan pada departemen ini.');
                    $arr = self::masterArray($m);
                    $mine = $own[$idBudget] ?? null;
                    $st = self::state($arr, $items[$idBudget] ?? [], $batch->periode);
                    if (! $mine && ! in_array($st['state'], ['free', 'back'], true)) {
                        self::fail('biaya', '"'.$m->nama.'" tidak dapat diajukan pada periode ini.');
                    }
                    if ($l['biaya']->isGreaterThan(BigDecimal::of((string) $m->nilai))) {
                        self::fail('biaya', 'Perkiraan biaya "'.$m->nama.'" tidak boleh melebihi budget (Rp '.number_format((float) $m->nilai, 0, ',', '.').').');
                    }
                    $prefix = self::ketPrefix($st);
                    $ket = trim($prefix.($prefix !== '' && $l['ket'] !== '' ? ' - ' : '').$l['ket']);
                    $data = ['nilai' => (string) $l['biaya'], 'keterangan' => $ket === '' ? null : $ket, 'bank' => $l['bank'], 'no_rekening' => $l['no_rekening'], 'nama_rekening' => $l['nama_rekening'], 'updated_by' => Auth::id(), 'updated_date' => $now];
                    if ($mine) {
                        if (isset($stored[$idBudget])) {
                            $data += ['doc_path' => $stored[$idBudget]['path'], 'doc_nama' => $stored[$idBudget]['name']];
                            if ($mine->doc_path) {
                                $stale[] = ['path' => $mine->doc_path];
                            }
                        }
                        DB::table('tr_pengajuan_rutin_detail')->where('id', $mine->id)->where('item_status', 0)->update($data);
                    } else {
                        $back = $st['state'] === 'back' ? $st['back'] : null;
                        $itemNo = self::nextItemNo();
                        DB::table('tr_pengajuan_rutin_detail')->insert($data + ['id_pengajuan' => $id, 'id_budget' => $idBudget, 'no_item' => $itemNo, 'coa' => $m->coa, 'nama' => $m->nama, 'jadwal' => $m->tanggal,
                            'budget' => $m->nilai, 'doc_path' => $stored[$idBudget]['path'] ?? null, 'doc_nama' => $stored[$idBudget]['name'] ?? null, 'item_status' => 0, 'revisi_dari' => $back['no_item'] ?? null,
                            'lock_key' => self::lockKey($arr, $batch->periode), 'created_by' => Auth::id(), 'created_date' => $now]);
                        if ($back) {
                            DB::table('tr_pengajuan_rutin_detail')->where('no_item', $back['no_item'])->whereNull('diajukan_ulang_sebagai')->update(['diajukan_ulang_sebagai' => $itemNo]);
                        }
                    }
                    $total = $total->plus($l['biaya']);
                }
                DB::table('tr_pengajuan_rutin')->where('id', $id)->update(['nilai_total' => (string) $total->toScale(2), 'updated_by' => Auth::id(), 'updated_date' => $now]);
                self::log($id, 'ubah', count($lines).' item');
                write_log('Pengajuan Periodik', 'Edit', 'Ubah batch periodik '.$batch->no_doc, ['old' => (array) $batch, 'new' => (array) DB::table('tr_pengajuan_rutin')->where('id', $id)->first()], 'tr_pengajuan_rutin', $id, $batch->no_doc);

                return (object) ['id' => $id, 'no_doc' => $batch->no_doc, 'stale' => $stale];
            }, self::ATTEMPTS);
        } catch (QueryException $e) {
            QuotationFiles::discard(array_values($stored));
            if (self::duplicate($e)) {
                self::fail('biaya', 'Salah satu item baru saja diajukan oleh permintaan lain pada periode yang sama. Muat ulang halaman lalu coba lagi.');
            }
            throw $e;
        } catch (\Throwable $e) {
            QuotationFiles::discard(array_values($stored));
            throw $e;
        }
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Batalkan batch (alasan wajib) selama semua itemnya menunggu; kunci periode dilepas, tautan ajukan-ulang dikembalikan, dokumen dibuang. */
    public static function cancel(int $id, ?string $alasan): object
    {
        $alasan = trim((string) $alasan);
        if ($alasan === '') {
            self::fail('alasan', 'Alasan pembatalan wajib diisi.');
        }
        if (mb_strlen($alasan) > 1000) {
            self::fail('alasan', 'Alasan maksimal 1000 karakter.');
        }
        $result = DB::transaction(function () use ($id, $alasan) {
            $batch = self::lockedBatch($id);
            self::requireDept((int) $batch->departement);
            if ($batch->phase !== 'aktif') {
                self::fail('id', 'Batch ini sudah dibatalkan.');
            }
            $items = DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $id)->lockForUpdate()->get();
            if ($items->contains(fn ($d) => (int) $d->item_status !== 0)) {
                self::fail('id', 'Batch ini sudah diproses approval sehingga tidak bisa dibatalkan.');
            }
            foreach ($items as $d) {
                DB::table('tr_pengajuan_rutin_detail')->where('diajukan_ulang_sebagai', $d->no_item)->update(['diajukan_ulang_sebagai' => null]);
            }
            DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $id)->update(['lock_key' => null, 'doc_path' => null, 'doc_nama' => null, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            $now = now();
            DB::table('tr_pengajuan_rutin')->where('id', $id)->update(['phase' => 'dibatalkan', 'closed_by' => Auth::id(), 'closed_date' => $now, 'alasan_close' => $alasan, 'updated_by' => Auth::id(), 'updated_date' => $now]);
            self::log($id, 'batal', $alasan);
            write_log('Pengajuan Periodik', 'Batal', 'Batalkan batch periodik '.$batch->no_doc, ['old' => (array) $batch, 'alasan' => $alasan], 'tr_pengajuan_rutin', $id, $batch->no_doc);

            return (object) ['id' => $id, 'no_doc' => $batch->no_doc, 'stale' => $items->filter(fn ($d) => $d->doc_path)->map(fn ($d) => ['path' => $d->doc_path])->values()->all()];
        }, self::ATTEMPTS);
        QuotationFiles::discard($result->stale);

        return $result;
    }

    /** Tutup item ditolak yang tidak akan diajukan ulang (alasan wajib). */
    public static function closeItem(int $itemId, ?string $note): object
    {
        $note = trim((string) $note);
        if ($note === '') {
            self::fail('note', 'Alasan wajib diisi.');
        }
        if (mb_strlen($note) > 500) {
            self::fail('note', 'Alasan maksimal 500 karakter.');
        }

        return DB::transaction(function () use ($itemId, $note) {
            $d = DB::table('tr_pengajuan_rutin_detail')->where('id', $itemId)->lockForUpdate()->first() ?? self::fail('id', 'Item tidak ditemukan.');
            $batch = DB::table('tr_pengajuan_rutin')->where('id', $d->id_pengajuan)->first();
            self::requireDept((int) $batch->departement);
            if ($batch->phase !== 'aktif' || (int) $d->item_status !== 8 || $d->diajukan_ulang_sebagai || $d->closed_at) {
                self::fail('id', 'Hanya item yang ditolak dan belum diajukan ulang yang dapat ditutup.');
            }
            DB::table('tr_pengajuan_rutin_detail')->where('id', $itemId)->update(['closed_note' => $note, 'closed_by' => Auth::id(), 'closed_at' => now()]);
            self::log((int) $d->id_pengajuan, 'tutup', $d->no_item.': '.$note);
            write_log('Pengajuan Periodik', 'Tutup', 'Tutup item ditolak '.$d->no_item, ['alasan' => $note], 'tr_pengajuan_rutin_detail', $itemId, $d->no_item);

            return (object) ['id' => $itemId, 'no_item' => $d->no_item];
        }, self::ATTEMPTS);
    }

    /**
     * Keputusan per item pada satu batch. Setiap item yang menunggu wajib punya keputusan A atau R eksplisit (nilai lain ditolak); Reject wajib beralasan (alasan item atau alasan umum).
     * Hanya untuk batch aktif; pembuat tidak memutuskan batchnya sendiri kecuali Superadmin; keputusan final.
     *
     * @param  array<int|string,mixed>  $decisions  id item => ['d' => 'A'|'R', 'note' => string]
     */
    public static function decide(int $id, array $decisions, ?string $umum): object
    {
        $umum = trim((string) $umum);
        if (mb_strlen($umum) > 1000) {
            self::fail('umum', 'Alasan umum maksimal 1000 karakter.');
        }

        return DB::transaction(function () use ($id, $decisions, $umum) {
            $batch = self::lockedBatch($id);
            if ($batch->phase !== 'aktif') {
                self::fail('id', 'Batch ini sudah dibatalkan.');
            }
            if (! self::mayDecide($batch)) {
                self::fail('id', 'Anda tidak dapat memutuskan batch yang Anda ajukan sendiri.');
            }
            $all = DB::table('tr_pengajuan_rutin_detail')->where('id_pengajuan', $id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach (array_keys($decisions) as $k) {
                if (! $all->has((int) $k)) {
                    self::fail('decisions', 'Keputusan dikirim untuk item yang bukan bagian dari batch ini.');
                }
            }
            $waiting = $all->filter(fn ($d) => (int) $d->item_status === 0);
            if ($waiting->isEmpty()) {
                self::fail('id', 'Batch ini tidak memiliki item yang menunggu approval.');
            }
            $now = now();
            $a = 0;
            $r = 0;
            foreach ($waiting as $d) {
                $x = $decisions[$d->id] ?? $decisions[(string) $d->id] ?? null;
                $dec = is_array($x) ? ($x['d'] ?? null) : null;
                if ($dec !== 'A' && $dec !== 'R') {
                    self::fail('decisions', 'Setiap item harus diputuskan: Approve atau Reject ('.$d->no_item.').');
                }
                $note = is_array($x) && is_string($x['note'] ?? null) ? trim($x['note']) : '';
                if (mb_strlen($note) > 1000) {
                    self::fail('decisions', 'Alasan reject maksimal 1000 karakter ('.$d->no_item.').');
                }
                $reason = $note !== '' ? $note : $umum;
                if ($dec === 'R' && $reason === '') {
                    self::fail('decisions', 'Alasan reject wajib diisi untuk '.$d->no_item.'.');
                }
                $changed = DB::table('tr_pengajuan_rutin_detail')->where('id', $d->id)->where('item_status', 0)->update(['item_status' => $dec === 'A' ? 1 : 8, 'item_approved_by' => Auth::id(),
                    'item_approved_date' => $now, 'item_reject_ket' => $dec === 'R' ? $reason : null, 'lock_key' => $dec === 'R' ? null : $d->lock_key, 'updated_by' => Auth::id(), 'updated_date' => $now]);
                if ($changed !== 1) {
                    self::fail('id', 'Item '.$d->no_item.' sudah diputuskan oleh pengguna lain.');
                }
                $dec === 'A' ? $a++ : $r++;
            }
            self::log($id, $r === 0 ? 'setuju' : ($a === 0 ? 'tolak' : 'putus'), $a.' disetujui, '.$r.' ditolak');
            write_log('Approval Pengajuan Periodik', 'Approve', 'Putuskan batch periodik '.$batch->no_doc.' ('.$a.' disetujui, '.$r.' ditolak)', ['approved' => $a, 'rejected' => $r], 'tr_pengajuan_rutin', $id, $batch->no_doc);

            return (object) ['id' => $id, 'no_doc' => $batch->no_doc, 'approved' => $a, 'rejected' => $r];
        }, self::ATTEMPTS);
    }
}
