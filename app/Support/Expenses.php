<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Expenses
{
    public static function role(string $name): bool
    {
        return Auth::user()?->active() && DB::table('user_groups as u')->join('groups as g', 'g.id_group', '=', 'u.id_group')
            ->where('u.id_user', Auth::id())->where('g.nm_group', $name)->where('g.id_group', '<>', 1)->exists();
    }

    /** Tim program (PB-FR-19): semua user yang tercatat di Penjualan Program dan quotation selain Batal. Dipakai juga MB-FR-08 dan PL-FR-12. */
    public static function team($query, string $alias = 'p'): void
    {
        $query->where(fn ($w) => $w->where($alias.'.created_by', Auth::id())
            ->orWhereExists(self::sales($alias)->where('x.id_user', Auth::id()))
            ->orWhereExists(self::crew('trainer', $alias)->where('x.id_user', Auth::id()))
            ->orWhereExists(self::crew('asisten', $alias)->where('x.id_user', Auth::id())));
    }

    /** Sales (x) quotation selain Batal milik program $alias. */
    public static function sales(string $alias = 'p'): Builder
    {
        return DB::table('ms_user_karyawan as x')->whereExists(fn ($q) => $q->selectRaw('1')->from('quotation as tq')
            ->whereColumn('tq.id_sales', 'x.id')->whereColumn('tq.id_penjualan', $alias.'.id')->where('tq.status', '!=', 'batal'));
    }

    /** Trainer / asisten (x) setiap Master Program milik program $alias; program lama tanpa baris Master memakai kolom header. */
    public static function crew(string $kind, string $alias = 'p'): Builder
    {
        return DB::table(($kind === 'trainer' ? 'ms_trainer' : 'ms_user_karyawan').' as x')->where(fn ($w) => $w->whereColumn('x.id', $alias.'.id_'.$kind)
            ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('penjualan_program_master as pm')->whereColumn('pm.id_penjualan', $alias.'.id')->whereColumn('pm.id_'.$kind, 'x.id')));
    }

    /** Nama tim program untuk daftar, halaman program, dan cetak. */
    public static function teamNames(int $id): array
    {
        $names = fn (Builder $q) => $q->crossJoin('penjualan_program as p')->where('p.id', $id)->orderBy('x.nama')->pluck('x.nama');
        $p = DB::table('penjualan_program as p')->leftJoin('master_customer as c', 'c.id_customer', '=', 'p.id_customer')->leftJoin('users as u', 'u.id_user', '=', 'p.created_by')
            ->where('p.id', $id)->first(['p.id_customer', 'c.name_customer', 'u.nm_lengkap']);

        return ['sales' => $names(self::sales()), 'trainer' => $names(self::crew('trainer'))->implode(', '), 'asisten' => $names(self::crew('asisten'))->implode(', '),
            'pembuat' => $p->nm_lengkap, 'company' => $p->id_customer ? $p->name_customer : 'Public'];
    }

    public static function scope($query, string $alias = 'p'): void
    {
        if (! Permissions::superadmin(Auth::user()) && ! self::role('Admin') && ! self::role('Direktur')) {
            self::team($query, $alias);
        }
    }

    public static function access(int $id, string $action = 'View', bool $approval = false): object
    {
        Gate::authorize('menu', [$approval ? 'approval_pengajuan_biaya' : 'pengajuan_biaya', $action]);
        if ($approval && $action === 'Approve') {
            abort_unless(Permissions::superadmin(Auth::user()) || self::role('Direktur'), 403);
        }
        $q = DB::table('penjualan_program as p')->where('p.id', $id)->where('p.status', 'final');
        self::scope($q);
        abort_unless($q->exists(), 403);

        return Sales::program($id);
    }

    public static function money(string|int|float|BigDecimal $v): string
    {
        return (string) BigDecimal::of((string) $v)->toScale(2, RoundingMode::HalfUp);
    }

    public static function budget(int $id, string $category): array
    {
        return self::budgets([$id])[$id][$category];
    }

    public static function budgets(array $ids): array
    {
        $programs = DB::table('penjualan_program')->whereIn('id', $ids)->get()->keyBy('id');
        $costs = Sales::costsFor($ids);
        // Durasi dan target tiap Master Program (PJ-FR-32, PJ-FR-40): item milik Master Program dihitung dengan nilai Master Program itu.
        $parts = Sales::partsFor($ids);
        $used = DB::table('pengajuan_biaya_detail as d')->join('pengajuan_biaya as h', 'h.id', '=', 'd.id_pengajuan')
            ->leftJoin('expense_report_detail as ed', 'ed.id_pengajuan_detail', '=', 'd.id')
            ->leftJoin('expense_report as er', fn ($j) => $j->on('er.id', '=', 'ed.id_expense_report')->whereIn('er.status', ExpenseReports::APPROVED))
            ->whereIn('h.id_penjualan', $ids)->whereIn('h.status', ['menunggu', 'disetujui', 'paid'])->orderBy('d.id')
            ->get(['d.*', 'h.id_penjualan', 'h.tipe_biaya', 'h.status as status_pengajuan', 'er.id as id_er', 'ed.total as real_total', 'ed.qty as real_qty'])->groupBy(['id_penjualan', 'tipe_biaya']);
        // Lebih expense (ER-FR-13, [SOL]) bukan overbudget: aktual di tempat, ikut Terpakai lewat realisasi, ditandai terpisah dan boleh membuat sisa minus.
        $lebih = DB::table('expense_report as er')->join('pengajuan_biaya as h', 'h.id', '=', 'er.id_pengajuan')->whereIn('h.id_penjualan', $ids)
            ->whereIn('er.status', ExpenseReports::APPROVED)->where('er.tipe', 'lebih_expense')->selectRaw('h.id_penjualan, h.tipe_biaya, SUM(ABS(er.selisih)) as total')->groupBy('h.id_penjualan', 'h.tipe_biaya')->get()
            ->groupBy('id_penjualan')->map(fn ($rows) => $rows->pluck('total', 'tipe_biaya'));
        // Request Over Budget: hanya Disetujui yang menambah budget; yang Menunggu ditampilkan terpisah.
        $extra = DB::table('pengajuan_ob_detail as d')->join('pengajuan_ob as h', 'h.id', '=', 'd.id_ob')->whereIn('h.id_penjualan', $ids)->whereIn('h.status', ['menunggu', 'disetujui'])
            ->orderBy('d.id')->get(['d.*', 'h.id_penjualan', 'h.tipe_biaya', 'h.status'])->groupBy(['id_penjualan', 'tipe_biaya']);
        $result = [];
        foreach ($ids as $id) {
            $program = $programs[$id] ?? abort(404);
            foreach (['fixed', 'variable'] as $category) {
                $result[$id][$category] = self::calculateBudget($program, $category, ($costs[$id] ?? collect())->map(fn ($row) => (array) $row), $used[$id][$category] ?? [], $parts, $extra[$id][$category] ?? []);
                $result[$id][$category]['lebih_expense'] = self::money($lebih[$id][$category] ?? 0);
            }
        }

        return $result;
    }

    /**
     * Budget satu kategori (PB-FR-06/13, [SOL]). Total Budget item = estimasi costing + Request Over Budget Disetujui (+ overbudget pada
     * pengajuan lama sebelum 21-12-2026). Item baru dari request disetujui ('o…') dapat dipilih; item luar costing lama ('x…') tidak.
     */
    private static function calculateBudget(object $p, string $category, $costs, $used, array $parts = [], $extra = []): array
    {
        $items = [];
        foreach ($costs as $b) {
            if ($b['tipe'] !== $category) {
                continue;
            }
            // Biaya tanpa Master Program (data sebelum migrasi) memakai durasi program, yang sama dengan durasi satu-satunya Master Program.
            $mp = $parts[$b['id_penjualan_master'] ?? 0] ?? null;
            $days = (int) ($mp->durasi_hari ?? $p->durasi_hari);
            $pax = (int) ($mp->target_peserta ?? $p->target_peserta);
            $qty = match ($b['nama_satuan']) {
                'Day' => $days, 'Peserta/Event' => $pax,
                'Peserta/Day' => $pax * $days, default => 1,
            };
            $items['c'.$b['id']] = ['key' => 'c'.$b['id'], 'id_penjualan_biaya' => $b['id'], 'id_ob_detail' => null, 'di_luar_costing' => false,
                'item' => $b['item'], 'satuan' => $b['nama_satuan'], 'qty' => self::money($qty), 'harga' => self::money($b['harga']),
                'estimasi' => self::money(BigDecimal::of((string) $b['harga'])->multipliedBy($qty)), 'overbudget' => '0.00', 'terpakai' => '0.00', 'qty_terpakai' => '0.00'];
        }
        $pending = BigDecimal::zero();
        foreach ($extra as $o) {
            if ($o->status === 'menunggu') {
                $pending = $pending->plus((string) $o->total);

                continue;
            }
            $key = $o->id_penjualan_biaya ? 'c'.$o->id_penjualan_biaya : 'o'.$o->id;
            if (! isset($items[$key])) {
                if ($o->id_penjualan_biaya) {
                    continue;
                }
                $items[$key] = ['key' => $key, 'id_penjualan_biaya' => null, 'id_ob_detail' => $o->id, 'di_luar_costing' => true, 'item' => $o->item, 'satuan' => '', 'qty' => self::money($o->qty), 'harga' => self::money($o->harga),
                    'estimasi' => '0.00', 'overbudget' => '0.00', 'terpakai' => '0.00', 'qty_terpakai' => '0.00'];
            }
            $items[$key]['overbudget'] = self::money(BigDecimal::of($items[$key]['overbudget'])->plus((string) $o->total));
        }
        foreach ($used as $d) {
            $waiting = $d->status_pengajuan === 'menunggu';
            $over = BigDecimal::of((string) ($d->nominal_overbudget ?? 0));
            $key = $d->id_penjualan_biaya ? 'c'.$d->id_penjualan_biaya : (! empty($d->id_ob_detail) ? 'o'.$d->id_ob_detail : 'x'.$d->id);
            if ($waiting) {
                $pending = $pending->plus($over);
            }
            if (! isset($items[$key])) {
                // Item di luar costing: baru tampil setelah pengajuannya Disetujui; selama menunggu hanya tercatat sebagai overbudget menunggu.
                if ($d->id_penjualan_biaya || ! empty($d->id_ob_detail) || $waiting) {
                    continue;
                }
                $items[$key] = ['key' => $key, 'id_penjualan_biaya' => null, 'id_ob_detail' => null, 'di_luar_costing' => true, 'item' => $d->item, 'qty' => self::money($d->qty), 'harga' => self::money($d->harga),
                    'estimasi' => '0.00', 'overbudget' => '0.00', 'terpakai' => '0.00', 'qty_terpakai' => '0.00'];
            }
            // Laporan Expense yang sudah disetujui menggantikan nominal kasbon dengan realisasi (ER-FR-13).
            $realized = ! $waiting && ! empty($d->id_er);
            $amount = BigDecimal::of((string) ($realized ? $d->real_total : $d->total));
            $counted = $waiting ? $amount->minus($over) : $amount;
            $items[$key]['terpakai'] = self::money(BigDecimal::of($items[$key]['terpakai'])->plus($counted));
            $items[$key]['qty_terpakai'] = self::money(BigDecimal::of($items[$key]['qty_terpakai'])->plus((string) ($realized ? $d->real_qty : $d->qty)));
            if (! $waiting) {
                $items[$key]['overbudget'] = self::money(BigDecimal::of($items[$key]['overbudget'])->plus($over));
            }
        }
        $budget = BigDecimal::zero();
        $spent = BigDecimal::zero();
        $approvedOver = BigDecimal::zero();
        foreach ($items as &$i) {
            $i['budget'] = self::money(BigDecimal::of($i['estimasi'])->plus($i['overbudget']));
            $i['sisa'] = self::money(BigDecimal::of($i['budget'])->minus($i['terpakai']));
            $budget = $budget->plus($i['budget']);
            $spent = $spent->plus($i['terpakai']);
            $approvedOver = $approvedOver->plus($i['overbudget']);
        }

        return ['items' => array_values($items), 'budget' => self::money($budget), 'aktual' => self::money($spent), 'sisa' => self::money($budget->minus($spent)),
            'overbudget_disetujui' => self::money($approvedOver), 'overbudget_menunggu' => self::money($pending)];
    }

    /** Pengajuan Ditolak boleh diedit dan diajukan ulang oleh pengajunya atau Superadmin (permintaan user 21-12-2026). */
    public static function mayRevise(object $h): bool
    {
        return $h->status === 'ditolak' && ((int) $h->request_by === (int) Auth::id() || Permissions::superadmin(Auth::user()))
            && Gate::allows('menu', ['pengajuan_biaya', 'Add']);
    }

    /** $revise = id pengajuan Ditolak yang diajukan ulang: nomor, jenis, kategori, dan pengaju tetap; status kembali Waiting Approval. */
    public static function save(int $program, array $input, array $files = [], ?int $revise = null): int
    {
        return Sales::transaction(function () use ($program, $input, $files, $revise) {
            $p = Sales::program($program, true);
            self::access($program, 'Add');
            Sales::open($p);
            $old = null;
            if ($revise) {
                $old = DB::table('pengajuan_biaya')->where('id', $revise)->where('id_penjualan', $program)->lockForUpdate()->first() ?? abort(404);
                if ($old->status !== 'ditolak') {
                    throw ValidationException::withMessages(['pengajuan' => 'Hanya pengajuan Ditolak yang dapat diedit dan diajukan ulang.']);
                }
                abort_unless(self::mayRevise($old), 403);
                $input['jenis'] = $old->jenis;
                $input['tipe_biaya'] = $old->tipe_biaya;
            }
            $budget = self::budget($program, $input['tipe_biaya']);
            $available = collect($budget['items'])->filter(fn ($i) => $i['id_penjualan_biaya'] || $i['id_ob_detail'])->keyBy('key');
            $details = [];
            $sum = BigDecimal::zero();
            foreach ($input['items'] as $i) {
                if (BigDecimal::of((string) $i['qty'])->isZero()) {
                    continue;
                }
                $key = (string) ($i['key'] ?? '');
                $source = $key !== '' ? $available->get($key) : null;
                if (! $source) {
                    throw ValidationException::withMessages(['items' => $key === '' ? 'Item di luar costing diajukan lewat Request Over Budget terlebih dahulu.' : 'Item tidak tersedia pada kategori program ini.']);
                }
                $total = self::money(BigDecimal::of((string) $i['qty'])->multipliedBy((string) $i['harga']));
                if (BigDecimal::of($total)->isLessThanOrEqualTo(0)) {
                    throw ValidationException::withMessages(['items' => 'Total item harus positif.']);
                }
                $details[] = ['id_penjualan_biaya' => $source['id_penjualan_biaya'], 'id_ob_detail' => $source['id_ob_detail'], 'item' => $source['item'], 'qty' => $i['qty'], 'harga' => $i['harga'], 'total' => $total];
                $sum = $sum->plus($total);
            }
            if ($sum->isLessThanOrEqualTo(0) || $sum->isGreaterThan('9999999999999.99')) {
                throw ValidationException::withMessages(['items' => 'Total pengajuan tidak valid.']);
            }
            // Budget dicek per kategori; kelebihannya wajib diajukan dulu lewat Request Over Budget (keputusan 21-12-2026).
            $sisa = BigDecimal::of($budget['sisa']);
            $sisa = $sisa->isGreaterThan(0) ? $sisa : BigDecimal::zero();
            if ($sum->isGreaterThan($sisa)) {
                throw ValidationException::withMessages(['items' => 'Total pengajuan Rp '.number_format((float) (string) $sum, 0, ',', '.').' melebihi sisa budget Rp '.number_format((float) (string) $sisa, 0, ',', '.').'. Ajukan Request Over Budget terlebih dahulu.']);
            }
            $code = $input['jenis'] === 'kasbon' ? 'KS' : 'DP';
            $data = ['nomor' => $old?->nomor ?? Sales::number('pengajuan_biaya', 'LMI/'.$code.'/'.now()->format('m/y')), 'id_penjualan' => $program,
                'tipe_biaya' => $input['tipe_biaya'], 'tanggal' => today()->toDateString(), 'total' => (string) $sum, 'nominal_overbudget' => 0, 'alasan_overbudget' => null,
                'status' => 'menunggu', 'request_by' => Auth::id(), 'deskripsi' => $input['deskripsi'], ...Invoice::audit()]
                + array_intersect_key($input, array_flip(['jenis', 'bank', 'no_rekening', 'nama_rekening', 'tgl_dibutuhkan']));
            $oldDetails = [];
            if ($old) {
                $id = (int) $old->id;
                $removed = DB::table('pengajuan_biaya_lampiran')->where('id_pengajuan', $id)->whereIn('id', $input['hapus_lampiran'] ?? []);
                $removedNames = (clone $removed)->pluck('nama_file')->all();
                // File fisik dibiarkan sebagai jejak audit; hanya tautannya yang dilepas.
                $removed->delete();
                $count = DB::table('pengajuan_biaya_lampiran')->where('id_pengajuan', $id)->count() + count($files);
                if ($input['jenis'] === 'direct_payment' && $count === 0) {
                    throw ValidationException::withMessages(['bukti' => 'Bukti tagihan wajib diunggah untuk Direct Payment.']);
                }
                if ($count > 10) {
                    throw ValidationException::withMessages(['bukti' => 'Maksimal 10 file bukti per pengajuan.']);
                }
                $oldDetails = DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $id)->get(['id_penjualan_biaya', 'id_ob_detail', 'item', 'qty', 'harga', 'total'])->map(fn ($d) => (array) $d)->all();
                DB::table('pengajuan_biaya_detail')->where('id_pengajuan', $id)->delete();
                // Pengaju dan jejak pembuatan tidak berubah; keputusan penolakan dibersihkan dan tetap ada di Activity Log.
                unset($data['request_by'], $data['created_by'], $data['created_date']);
                DB::table('pengajuan_biaya')->where('id', $id)->update($data + ['approved_by' => null, 'approved_date' => null, 'alasan_tolak' => null, 'updated_by' => Auth::id(), 'updated_date' => now()]);
            } else {
                $id = DB::table('pengajuan_biaya')->insertGetId($data);
            }
            foreach ($details as $d) {
                DB::table('pengajuan_biaya_detail')->insert(['id_pengajuan' => $id, ...$d, ...Invoice::audit()]);
            }
            foreach ($files as $f) {
                DB::table('pengajuan_biaya_lampiran')->insert(['id_pengajuan' => $id, 'nama_file' => $f['name'], 'file_path' => $f['path'], ...Invoice::audit()]);
            }
            unset($data['no_rekening']);
            $action = $old ? 'Ajukan Ulang' : 'Ajukan';
            $log = ['sub_module' => 'Pengajuan', 'new' => $data, 'detail_changes' => ['Item' => ['old' => $oldDetails, 'new' => $details]]];
            $note = '';
            if ($old) {
                $safe = (array) $old;
                unset($safe['no_rekening']);
                $log['old'] = $safe;
                $log['new'] += ['lampiran_dihapus' => $removedNames];
                $note = ' · alasan ditolak sebelumnya: '.Str::limit((string) $old->alasan_tolak, 150);
            }
            write_log('Pengajuan Biaya', $action, $action.' '.$data['nomor'].$note, $log, 'pengajuan_biaya', $id, $data['nomor']);

            return $id;
        });
    }

    // Pengaju tidak memproses pengajuannya sendiri (mockup: r.by !== state.me), kecuali superadmin atas permintaan user 05-12-2026.
    public static function mayProcessOwn(int $requestBy): bool
    {
        return $requestBy !== (int) Auth::id() || Permissions::superadmin(Auth::user());
    }

    /**
     * Request Payment (RP-FR-15, USULAN): setelah menu approval_request_payment ada, Paid hanya ditandai oleh keputusan Setuju di Approval Request Payment;
     * jalur Tandai Paid manual (PB-FR-23) ditutup supaya tidak ada dua pintu tulis ke status paid.
     */
    public static function paidViaRequestPayment(): bool
    {
        return DB::table('ms_menu')->where('kode', 'approval_request_payment')->where('aktif', 1)->exists();
    }

    public static function transition(int $id, string $action, array $input = [], array $files = []): void
    {
        if ($action === 'paid' && self::paidViaRequestPayment()) {
            throw ValidationException::withMessages(['pengajuan' => 'Pembayaran dicatat lewat Approval Request Payment; Tandai Paid manual sudah ditutup.']);
        }
        Sales::transaction(function () use ($id, $action, $input, $files) {
            $read = DB::table('pengajuan_biaya')->where('id', $id)->first() ?? abort(404);
            $approval = in_array($action, ['setujui', 'tolak'], true);
            Sales::program($read->id_penjualan, true);
            self::access($read->id_penjualan, $approval ? 'Approve' : ($action === 'paid' ? 'Manage' : 'Add'), $approval);
            $old = DB::table('pengajuan_biaya')->where('id', $id)->lockForUpdate()->first();
            if ($old->status !== ($action === 'paid' ? 'disetujui' : 'menunggu')) {
                throw ValidationException::withMessages(['pengajuan' => 'Status pengajuan tidak dapat diproses ulang.']);
            }
            if ($approval) {
                abort_unless(self::mayProcessOwn((int) $old->request_by), 403, 'Tidak boleh memproses pengajuan sendiri.');
            }
            if ($action === 'batal') {
                abort_unless((int) $old->request_by === (int) Auth::id(), 403);
            }
            $new = match ($action) {
                'setujui' => ['status' => 'disetujui', 'approved_by' => Auth::id(), 'approved_date' => now()],
                'tolak' => ['status' => 'ditolak', 'approved_by' => Auth::id(), 'approved_date' => now(), 'alasan_tolak' => $input['alasan_tolak']],
                'batal' => ['status' => 'batal', 'closed_by' => Auth::id(), 'closed_date' => now()],
                'paid' => ['status' => 'paid', 'paid_by' => Auth::id(), 'paid_date' => $input['paid_date'], 'paid_keterangan' => $input['paid_keterangan'] ?? null],
            };
            if ($action === 'paid' && ($input['paid_date'] < $old->tanggal || $input['paid_date'] > today()->toDateString())) {
                throw ValidationException::withMessages(['paid_date' => 'Tanggal bayar di luar rentang pengajuan sampai hari ini.']);
            }
            DB::table('pengajuan_biaya')->where('id', $id)->update($new + ['updated_by' => Auth::id(), 'updated_date' => now()]);
            foreach ($files as $f) {
                DB::table('pengajuan_biaya_lampiran')->insert(['id_pengajuan' => $id, 'nama_file' => $f['name'], 'file_path' => $f['path'], ...Invoice::audit()]);
            }
            $safe = (array) $old;
            unset($safe['no_rekening']);
            // Overbudget yang disetujui menambah budget kategori (PB-FR-13); angka budget dihitung ulang dari detail, log hanya mencatat nominalnya.
            $note = $action === 'setujui' && BigDecimal::of((string) $old->nominal_overbudget)->isGreaterThan(0) ? ' (budget kategori bertambah '.self::money($old->nominal_overbudget).')' : '';
            write_log('Pengajuan Biaya', $action === 'paid' ? 'Tandai Paid' : ucfirst($action), ucfirst($action).' '.$old->nomor.$note,
                ['sub_module' => $approval ? 'Approval' : 'Pengajuan', 'old' => $safe, 'new' => array_merge($safe, $new)], 'pengajuan_biaya', $id, $old->nomor);
        });
    }
}
