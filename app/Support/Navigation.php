<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class Navigation
{
    public static function url(string $link, string $code): ?string
    {
        $path = '/'.ltrim($link, '/');
        $mapped = match ($code) {
            'dashboard' => '/',
            'permission_group' => '/permissions',
            default => collect(config('navigation'))->firstWhere('menu', $code)['url'] ?? null,
        };

        $registered = collect(config('navigation'))->pluck('url')->all();
        foreach (array_unique([$path, $mapped]) as $candidate) {
            if ($candidate === null) {
                continue;
            }
            foreach (Route::getRoutes() as $route) {
                if (in_array('GET', $route->methods(), true) && in_array('auth', $route->gatherMiddleware(), true)
                    && (! str_contains($route->uri(), '{') || in_array($candidate, $registered, true))
                    && $route->matches(Request::create($candidate))) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** Badge master memakai jumlah data; badge operasional mengikuti daftar dan scope pengguna. */
    private const COUNT_TABLES = [
        'master_data.jenis_produk' => 'ms_jenis_produk', 'master_data.jenis_sertifikasi' => 'ms_jenis_sertifikasi',
        'master_data.jenis_bidang' => 'ms_jenis_bidang', 'master_data.varian_pelaksanaan' => 'ms_varian_pelaksanaan',
        'master_data.paket_produk' => 'paket_produk', 'master_data.katalog' => 'paket_produk',
        'master_data.peserta' => 'ms_peserta', 'master_data.company' => 'master_customer', 'master_trainer' => 'ms_trainer',
        'master_data.template_keterangan' => 'ms_template_keterangan', 'master_data.template_konfirmasi' => 'ms_template_konfirmasi',
        'master_data.rate' => 'ms_rate', 'master_data.users' => 'ms_user_karyawan',
        'master_data.role' => 'groups', 'permission_group' => 'groups',
        'master_program' => 'master_program', 'penjualan_program' => 'penjualan_program', 'quotation_program' => 'quotation',
        'sales_order' => 'sales_order', 'activity_log' => 'logs',
    ];

    private const SOFT_DELETE = ['ms_peserta', 'master_customer'];

    private static function count(string $code): ?int
    {
        $table = self::COUNT_TABLES[$code] ?? null;
        try {
            if ($code === 'invoicing') {
                return Invoice::uninvoiced()->count();
            }
            if ($code === 'manage_peserta') {
                return DB::table('penjualan_program')->where('status', 'final')->whereNull('closed_date')->count();
            }
            if ($code === 'monitoring_peserta') {
                return Participants::query()->count();
            }
            // Badge Daftar Refund = yang menunggu tindakan Sales/Finance (ditolak diperbaiki, disetujui ditransfer); Approval = menunggu keputusan.
            if ($code === 'refund_daftar') {
                return DB::table('sales_order_refund')->whereIn('status', ['ditolak', 'disetujui'])->count();
            }
            if ($code === 'refund_approval') {
                return DB::table('sales_order_refund')->where('status', 'menunggu')->count();
            }
            if ($code === 'pengajuan_biaya') {
                $query = DB::table('penjualan_program as p')->where('p.status', 'final');
                Expenses::scope($query);
                return $query->count();
            }
            if ($code === 'approval_pengajuan_biaya') {
                $query = DB::table('pengajuan_biaya as h')->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')
                    ->join('users as u', 'u.id_user', '=', 'h.request_by')->where('p.status', 'final')->where('h.status', 'menunggu');
                Expenses::scope($query);
                return $query->count();
            }
            if ($code === 'approval_overbudget') {
                $query = DB::table('pengajuan_ob as h')->join('penjualan_program as p', 'p.id', '=', 'h.id_penjualan')->where('p.status', 'final')->where('h.status', 'menunggu');
                Expenses::scope($query);
                return $query->count();
            }
            // Menu Approval (ER-FR-14): hitungan = yang menunggu keputusan Finance.
            if ($code === 'approval_expense_report') {
                return DB::table('expense_report')->where('status', 'menunggu')->count();
            }
            if ($code === 'verifikasi_pengembalian_kasbon') {
                return DB::table('expense_report')->where('status', 'menunggu_verifikasi')->count()
                    + (ExpenseLapReturn::ready() ? DB::table('expense_lap')->where('kembali_status', 'menunggu_verifikasi')->count() : 0);
            }
            if ($table === null) {
                return null;
            }
            $query = DB::table($table);
            if (in_array($table, self::SOFT_DELETE, true)) {
                $query->whereNull('deleted_date');
            }

            return $query->count();
        } catch (\Throwable) {
            return null; // tabel belum dimigrasi: badge menu itu kosong, menu lain tetap tampil
        }
    }

    /**
     * Menu yang tidak ditampilkan di sidebar tetapi tetap aktif di ms_menu, karena haknya masih dipakai: Expense Report dikerjakan dari Input Expense (ESP-FR-15).
     * Alamat lamanya tetap dapat dibuka. Menonaktifkan baris menunya akan mematikan hak itu untuk semua role, termasuk Superadmin.
     */
    private const HIDDEN = ['expense_report'];

    public static function items(array $permissions): array
    {
        $rows = DB::table('ms_menu')->where('aktif', 1)->orderBy('urutan')->orderBy('id')->get()->groupBy('parent_id');
        $items = [];
        $append = function ($menu, $parent = null) use (&$items, $permissions) {
            $url = self::url($menu->link, $menu->kode);
            if (in_array($menu->kode, self::HIDDEN, true) || ! in_array('View', $permissions[$menu->kode] ?? [], true) || $url === null) {
                return;
            }
            $item = ['label' => $menu->judul, 'url' => $url, 'menu' => $menu->kode,
                'group' => $parent?->judul, 'sectionKey' => (string) ($parent?->id ?? $menu->id),
                'subgroupKey' => (string) $menu->kelompok,
                'subgroupLabel' => config('navigation-groups')[$parent?->kode ?? ''][(int) $menu->kelompok] ?? '',
                'icon' => $parent?->ikon ?? $menu->ikon,
                'heading' => $parent ? config('navigation-groups.headings')[(int) $parent->kelompok] ?? '' : '',
                'headingKey' => $parent ? (string) $parent->kelompok : ''];
            if (($count = self::count($menu->kode)) !== null) {
                $item['count'] = $count;
            }
            $items[] = $item;
        };
        // Tingkat atas diurutkan per grup judul (kelompok) lalu urutan.
        foreach (collect($rows[0] ?? [])->sortBy(fn ($menu) => [(int) $menu->kelompok, (int) $menu->urutan, (int) $menu->id]) as $top) {
            if ($top->link !== '#') {
                $append($top);

                continue;
            }
            foreach (collect($rows[$top->id] ?? [])->sortBy(fn ($menu) => [(int) $menu->kelompok, (int) $menu->urutan, (int) $menu->id]) as $child) {
                $append($child, $top);
            }
        }

        return $items;
    }

    public static function unmapped(): array
    {
        return DB::table('ms_menu')->where('aktif', 1)->where('link', '!=', '#')->orderBy('id')->get(['id', 'kode', 'judul', 'link'])
            ->filter(fn ($menu) => self::url($menu->link, $menu->kode) === null)->values()->all();
    }
}
