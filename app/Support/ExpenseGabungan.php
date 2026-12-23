<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar gabungan Input Expense dan Expense List (fr-nfr-expense-satu-pintu.md ESP-FR-10 sampai ESP-FR-15): laporan Non Operation (expense_lap) dan
 * Expense Report program (expense_report) dalam satu daftar baca-saja. Status, aksi, dan proses tiap baris tetap milik modul asalnya.
 * Tiap daftar disusun sebagai union (sumber, id, tanggal, nomor) supaya urutan dan jumlah halaman benar, lalu baris diisi dari tabel masing-masing.
 */
class ExpenseGabungan
{
    public const JENIS = ['direct', 'kasbon', 'program'];

    /** Baris program hanya untuk pemegang hak View Expense Report. */
    public static function program(): bool
    {
        return Schema::hasTable('expense_report') && Gate::allows('menu', ['expense_report', 'View']);
    }

    /** Daftar tab Laporan Expense. $own = dokumen sendiri (Superadmin semua). */
    public static function laporan(bool $own, ?string $jenis, ?string $term): Builder
    {
        $np = null;
        if ($jenis !== 'program') {
            $np = self::npScope(ExpenseLap::listQuery(), $own);
            if ($jenis) {
                $np->where('e.jenis', $jenis);
            }
            ExpenseLap::search($np, $term);
            $np = self::keys($np, 'np', 'e.id', 'e.tgl_doc', 'e.no_doc');
        }
        $pg = self::program() && ($jenis === null || $jenis === 'program') ? self::keys(self::programQuery($own, $term), 'program', 'r.id', 'r.tanggal', 'r.nomor') : null;

        return self::union($np, $pg);
    }

    /** Tab Pengembalian Kasbon; $sub = perlu, verif, atau selesai. */
    public static function kembali(bool $own, string $sub, ?string $term): Builder
    {
        $np = self::npScope(ExpenseLapReturn::query($sub), $own);
        ExpenseLap::search($np, $term);
        $pg = null;
        if (self::program()) {
            $status = ['perlu' => 'menunggu_pengembalian', 'verif' => 'menunggu_verifikasi', 'selesai' => 'selesai'][$sub];
            $pg = self::keys(self::programQuery($own, $term)->where('r.tipe', 'lebih_kasbon')->where('r.status', $status), 'program', 'r.id', 'r.approved_date', 'r.nomor');
        }

        return self::union(self::keys($np, 'np', 'e.id', 'e.app_management_date', 'e.no_doc'), $pg);
    }

    /** Tab Lebih Expense; $sub = belum, proses, atau selesai. Laporan program dibayar manual sehingga tidak punya tahap proses. */
    public static function lebih(bool $own, string $sub, ?string $term): Builder
    {
        $np = self::npScope(ExpenseLap::lebihQuery($sub), $own);
        ExpenseLap::search($np, $term);
        $pg = null;
        if (self::program() && $sub !== 'proses') {
            $pg = self::keys(self::programQuery($own, $term)->where('r.tipe', 'lebih_expense')->where('r.status', $sub === 'belum' ? 'menunggu_reimburse' : 'selesai'), 'program', 'r.id', 'r.approved_date', 'r.nomor');
        }

        return self::union(self::keys($np, 'np', 'e.id', 'e.app_management_date', 'e.no_doc'), $pg);
    }

    private static function npScope(Builder $q, bool $own): Builder
    {
        if ($own && ! ExpenseLap::superadmin()) {
            $q->where('e.created_by', Auth::id());
        }

        return $q;
    }

    private static function programQuery(bool $own, ?string $term): Builder
    {
        $q = DB::table('expense_report as r')->join('pengajuan_biaya as k', 'k.id', '=', 'r.id_pengajuan')->join('penjualan_program as p', 'p.id', '=', 'k.id_penjualan')
            ->join('users as u', 'u.id_user', '=', 'r.request_by');
        if ($own && ! ExpenseLap::superadmin()) {
            $q->where('r.request_by', Auth::id());
        } elseif (! $own) {
            // Expense List: cakupan tetap mengikuti hak modul Expense Report, supaya baris yang tampil dapat dibuka (ESP-FR-12).
            ExpenseReports::scope($q);
        }
        $q->when($term, fn ($w, $v) => $w->where(fn ($z) => $z->where('r.nomor', 'like', '%'.$v.'%')->orWhere('p.nomor', 'like', '%'.$v.'%')->orWhere('k.nomor', 'like', '%'.$v.'%')
            ->orWhere('u.nm_lengkap', 'like', '%'.$v.'%')->orWhere('r.keterangan', 'like', '%'.$v.'%')));

        return $q;
    }

    private static function keys(Builder $q, string $sumber, string $id, string $date, string $number): Builder
    {
        return $q->select([DB::raw("'".$sumber."' as sumber"), DB::raw($id.' as id'), DB::raw($date.' as tanggal'), DB::raw($number.' as nomor')]);
    }

    private static function union(?Builder $a, ?Builder $b): Builder
    {
        $q = $a && $b ? $a->unionAll($b) : ($a ?? $b ?? DB::table('expense_lap')->selectRaw("'np' as sumber, id, tgl_doc as tanggal, no_doc as nomor")->whereRaw('1 = 0'));

        return DB::query()->fromSub($q, 'g')->select(['g.sumber', 'g.id', 'g.tanggal', 'g.nomor'])->orderByDesc('g.tanggal')->orderByDesc('g.nomor');
    }

    /**
     * Isi baris halaman sesuai urutan kunci.
     *
     * @param  iterable<object>  $keys
     * @return list<array<string,mixed>>
     */
    public static function rows(iterable $keys, bool $own): array
    {
        $ids = collect($keys)->groupBy('sumber')->map(fn ($g) => $g->pluck('id')->all());
        $np = empty($ids['np']) ? collect() : self::npRows($ids['np'], $own)->keyBy('id');
        $pg = empty($ids['program']) ? collect() : self::programRows($ids['program'], $own)->keyBy('id');

        return collect($keys)->map(fn ($k) => ($k->sumber === 'np' ? $np : $pg)->get((int) $k->id))->filter()->values()->all();
    }

    private static function npRows(array $ids, bool $own)
    {
        $manage = $own && Gate::allows('menu', ['expense_lap', 'Manage']);
        $delete = $own && Gate::allows('menu', ['expense_lap', 'Delete']);
        $extra = ExpenseLapReturn::ready() ? DB::table('expense_lap')->whereIn('id', $ids)
            ->get(['id', 'jenis', 'phase', 'selisih', 'created_by', 'kembali_status', 'kembali_catatan', 'kembali_nominal'])->keyBy('id') : collect();

        return ExpenseLap::listQuery()->whereIn('e.id', $ids)->get()->map(function ($row) use ($manage, $delete, $extra) {
            $mine = (ExpenseLap::own($row) || ExpenseLap::superadmin()) && ExpenseLap::editable($row->phase);
            $x = $extra->get($row->id);
            $send = $x && ExpenseLapReturn::maySend($x);

            return ExpenseLap::rowView($row) + [
                'sumber' => 'np', 'program_nomor' => null,
                'pill' => $row->phase === 'disetujui' ? 'st-disetujui' : (str_starts_with($row->phase, 'ditolak') ? 'st-ditolak' : 'st-menunggu'),
                'can_edit' => $manage && $mine, 'can_cancel' => $delete && $mine,
                'view_url' => '/expense/'.$row->id, 'print_url' => '/expense/'.$row->id.'/print', 'edit_url' => '/expense/'.$row->id.'/edit',
                'kembali_status' => $x->kembali_status ?? null, 'kembali_catatan' => $x->kembali_catatan ?? null,
                'kembali_url' => '/expense/'.$row->id.'/pengembalian', 'can_send' => $send,
                'can_pay' => false, 'reimburse_date' => null,
            ];
        });
    }

    private static function programRows(array $ids, bool $own)
    {
        $me = (int) Auth::id();
        $super = ExpenseLap::superadmin();
        $add = Gate::allows('menu', ['expense_report', 'Add']);
        $pay = ! $own && Gate::allows('menu', ['expense_report', 'Manage']);
        $from = $own ? 'expense' : 'expense_list';

        return DB::table('expense_report as r')->join('pengajuan_biaya as k', 'k.id', '=', 'r.id_pengajuan')->join('penjualan_program as p', 'p.id', '=', 'k.id_penjualan')
            ->join('users as u', 'u.id_user', '=', 'r.request_by')->leftJoin('users as a', 'a.id_user', '=', 'r.approved_by')->whereIn('r.id', $ids)
            ->get(['r.id', 'r.id_pengajuan', 'r.nomor', 'r.tanggal', 'r.keterangan', 'r.alasan_tolak', 'r.total_realisasi', 'r.selisih', 'r.tipe', 'r.status', 'r.request_by', 'r.approved_date', 'r.catatan_verifikasi',
                'r.reimburse_date', 'k.nomor as nomor_kasbon', 'p.nomor as program_nomor', 'p.tgl_selesai as program_selesai', 'u.nm_lengkap as pemohon', 'a.nm_lengkap as approver'])
            ->map(function ($r) use ($me, $super, $add, $pay, $from, $own) {
                $mine = (int) $r->request_by === $me || $super;
                $diff = BigDecimal::of((string) $r->selisih);
                $show = '/expense-report/'.$r->id.'?dari='.$from;
                $note = match ($r->status) {
                    'menunggu_pengembalian' => 'Menunggu Pengembalian', 'menunggu_verifikasi' => 'Menunggu Verifikasi Pengembalian', 'menunggu_reimburse' => 'Menunggu Dibayar', default => null,
                };

                return [
                    'id' => (int) $r->id, 'sumber' => 'program', 'no_doc' => $r->nomor, 'jenis' => 'program', 'jenis_label' => 'Pengajuan Biaya', 'no_kasbon' => $r->nomor_kasbon, 'program_nomor' => $r->program_nomor,
                    'tgl_doc' => substr((string) $r->tanggal, 0, 10), 'informasi' => $r->keterangan, 'nama' => $r->pemohon, 'total_expense' => (string) $r->total_realisasi, 'selisih' => (string) $r->selisih,
                    'approver' => $r->approver, 'approval_date' => $r->approved_date ? substr((string) $r->approved_date, 0, 10) : null, 'phase' => $r->status, 'phase_label' => ExpenseReports::LABEL[$r->status],
                    'pill' => $r->status === 'ditolak' ? 'st-ditolak' : ($r->status === 'menunggu' ? 'st-menunggu' : 'st-disetujui'),
                    'selisih_note' => $note, 'rp' => null, 'tolak_alasan' => $r->status === 'ditolak' ? $r->alasan_tolak : null,
                    'can_edit' => false, 'can_cancel' => false, 'view_url' => $show, 'terlambat' => MonitoringBudget::terlambat($r->program_selesai, $r->tanggal), 'print_url' => null, 'edit_url' => null,
                    'revisi_url' => $own && $r->status === 'ditolak' && $mine && $add ? '/expense-report/kasbon/'.$r->id_pengajuan.'/buat?asal=expense' : null,
                    'kembali_status' => $r->status === 'menunggu_pengembalian' ? null : $r->status, 'kembali_catatan' => $r->catatan_verifikasi,
                    'kembali_url' => $r->status === 'menunggu_pengembalian' && $own && $mine ? '/expense-report/'.$r->id.'/pengembalian?asal=expense' : $show,
                    'can_send' => $r->status === 'menunggu_pengembalian' && $own && $mine,
                    'can_pay' => $pay && $r->status === 'menunggu_reimburse' && $diff->isNegative(), 'reimburse_date' => $r->reimburse_date,
                ];
            });
    }
}
