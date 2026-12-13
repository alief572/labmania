<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SidebarToBe
{
    public const GROUPS = [
        1 => [
            'master_data.jenis_produk' => 'Jenis Produk', 'master_data.jenis_sertifikasi' => 'Jenis Sertifikat',
            'master_data.jenis_bidang' => 'Jenis Bidang', 'master_data.varian_pelaksanaan' => 'Varian Pelaksanaan',
            'master_data.paket_produk' => 'Product', 'master_data.katalog' => 'Katalog Produk', 'master_data.rate' => 'Master Rate',
        ],
        2 => ['master_data.users' => 'Master User', 'master_data.role' => 'Master Role', 'permission_group' => 'Role & Permission'],
        3 => ['master_data.peserta' => 'Master Peserta', 'master_data.company' => 'Master Company', 'master_trainer' => 'Master Trainer'],
        4 => ['master_data.template_keterangan' => 'Template Keterangan Quotation', 'master_data.template_konfirmasi' => 'Template Formulir Konfirmasi'],
    ];

    public static function guard(): void
    {
        $c = config('database.connections.'.config('database.default'));
        if (app()->environment('testing') && (($c['driver'] === 'sqlite' && $c['database'] === ':memory:')
            || ($c['driver'] === 'mysql' && str_ends_with($c['database'], '_test')))) {
            return;
        }
        if (! app()->environment('local', 'rehearsal') || $c['driver'] !== 'mysql' || $c['database'] !== 'labmania_laravel'
            || ! in_array($c['host'], ['rehearsal-db', 'uat-db', '127.0.0.1', 'localhost'], true) || ! empty($c['url'])) {
            throw new RuntimeException('Ditolak: hanya salinan Laravel lokal atau database pengujian terisolasi.');
        }
    }

    public static function syncAll(bool $apply = false): array
    {
        self::guard();
        if ($apply && (! Auth::user() || ! Permissions::superadmin(Auth::user()))) {
            throw new RuntimeException('Penerapan memerlukan aktor Superadmin aktif.');
        }
        $modules = [
            // Departemen (PR Departemen) hanya ada di mode semua modul; sync() lama tetap memakai GROUPS apa adanya.
            'm_master_data' => ['Master Data', array_replace(self::GROUPS, [2 => self::GROUPS[2] + ['master_data.departemen' => 'Departemen']])],
            'm_penjualan' => ['Penjualan Program', [1 => ['master_program' => 'Daftar Master Program', 'penjualan_program' => 'Daftar Penjualan Program']]],
            'm_quotation' => ['Quotation', [1 => ['quotation_program' => 'Daftar Quotation', 'sales_order' => 'Sales Order']]],
            'm_invoice' => ['Invoice', [1 => ['invoicing' => 'Invoicing']]],
            'm_refund' => ['Refund', [1 => ['refund_daftar' => 'Daftar Refund']]],
            'm_manage_peserta' => ['Manage Peserta', [1 => ['manage_peserta' => 'Manage Peserta', 'monitoring_peserta' => 'Monitoring Peserta']]],
            'm_pengajuan_biaya' => ['Pengajuan Biaya', [1 => ['pengajuan_biaya' => 'Pengajuan Biaya', 'expense_report' => 'Expense Report', 'monitoring_budget' => 'Monitoring Budget']]],
            // Menu utama Approval (ER-FR-14): semua persetujuan di satu tempat.
            'm_approval' => ['Approval', [1 => ['approval_pengajuan_biaya' => 'Approval Pengajuan Biaya', 'approval_expense_report' => 'Approval Expense Report',
                'verifikasi_pengembalian_kasbon' => 'Verifikasi Pengembalian Kasbon', 'refund_approval' => 'Approval Refund']]],
            // Grup Non Operation (kelompok modul 2): bekas sub-menu header Non Operation (migrasi 2027_01_06_090000). Modul tanpa angka ketiga = grup Operation.
            'm_non_op_pembayaran' => ['Pembayaran', [1 => ['request_payment' => 'Request Payment', 'approval_request_payment' => 'Approval Request Payment', 'record_request_payment' => 'Record Request Payment', 'payment' => 'Payment', 'record_payment' => 'Record Payment']], 2],
            // PR Departemen (fr-nfr-pr-departemen.md, USULAN menunggu BA): modul Purchase Request, dulu header Procurement.
            'm_non_op_purchase_request' => ['Purchase Request', [1 => ['pr_departemen' => 'PR Departemen', 'pr_stok' => 'PR Stok', 'pr_asset' => 'PR Asset']], 2],
            // Approval non operasional (dulu di header Approval): modul Approval Non Operation.
            'm_non_op_approval' => ['Approval Non Operation', [1 => ['approval_po' => 'Approval PO', 'approval_pr_dept_finance' => 'Approval PR Dept Finance', 'approval_pr_dept_management' => 'Approval PR Dept Management', 'approval_pr_stok_management' => 'Approval PR Stok Management', 'approval_pr_asset_management' => 'Approval PR Asset Management', 'approval_kasbon_pr_finance' => 'Approval Kasbon Finance', 'approval_kasbon_pr_management' => 'Approval Kasbon Management', 'approval_expense_lap_finance' => 'Approval Expense Finance', 'approval_expense_lap_management' => 'Approval Expense Management', 'approval_transport' => 'Approval Transportasi', 'approval_pengajuan_periodik' => 'Approval Pengajuan Periodik', 'approval_petty_cash' => 'Approval Pelaporan Petty Cash','approval_perubahan_budget' => 'Approval Perubahan Budget', 'approval_price_barang_stok' => 'Approval Price Reference']], 2],
            // Master Unit dan Unit Packing (spec unit) dan master non operasional lain (dulu header Master Data Non Op): modul Master Data Non Op.
            'm_non_op_master_data' => ['Master Data Non Op', [1 => ['master_data.unit' => 'Master Unit', 'master_data.unit_packing' => 'Master Unit Packing', 'master_data.stock_category' => 'Stock Category', 'master_data.stock_master' => 'Stock Master', 'master_data.coa_expense' => 'Master COA', 'master_data.price_sup' => 'Price Reference', 'master_data.bank' => 'Master Bank', 'master_data.supplier' => 'Master Supplier', 'master_data.warehouse' => 'Master Gudang']], 2],
            // Budget: Budget Stock (usulan, menunggu BA); label di config/navigation-groups.php.
            'm_non_op_budget' => ['Budget', [1 => ['budget_stock' => 'Budget Stock', 'master_data.petty_cash' => 'Master Petty Cash', 'budget_periodik' => 'Budget Periodik', 'asset_planning' => 'Asset Planning', 'approval_asset_planning_finance' => 'Approval Asset Planning Finance', 'approval_asset_planning_management' => 'Approval Asset Planning Management']], 2],
            // Purchase Order: Metode Pembelian (usulan, menunggu BA); PO dan modul sejenis kelak bergabung di modul ini.
            'm_non_op_purchase_order' => ['Purchase Order', [1 => ['metode_pembelian' => 'Metode Pembelian', 'purchase_order' => 'Purchase Order', 'closed_po' => 'Closed PO', 'po_invoice' => 'Receive Invoice', 'incoming_departemen' => 'Incoming Departemen', 'incoming_asset' => 'Incoming Asset']], 2],
            // Kasbon dari PR (usulan, menunggu BA): Input Kasbon dan Kasbon List; approval di modul Approval Non Operation.
            'm_non_op_kasbon' => ['Kasbon', [1 => ['kasbon_pr' => 'Input Kasbon', 'kasbon_pr_list' => 'Kasbon List']], 2],
            // Laporan Expense (usulan, menunggu BA): Input Expense dan Expense List; approval di modul Approval Non Operation.
            'm_non_op_expense' => ['Expense', [1 => ['expense_lap' => 'Input Expense', 'expense_lap_list' => 'Expense List']], 2],
            // Transportasi (usulan, menunggu BA): Input, Pengajuan, dan List; approval di modul Approval Non Operation.
            'm_non_op_transportasi' => ['Transportasi', [1 => ['transport_input' => 'Input Transportasi', 'transport_pengajuan' => 'Pengajuan Transportasi', 'transport_list' => 'List Transportasi']], 2],
            // Pengajuan Pembayaran Periodik (usulan, menunggu BA); approval di modul Approval Non Operation.
            'm_non_op_periodik' => ['Pembayaran Periodik', [1 => ['pengajuan_periodik' => 'Pengajuan Pembayaran Periodik']], 2],
            // Petty Cash (usulan, menunggu BA): Transaksi dan Pelaporan; approval di modul Approval Non Operation.
            'm_non_op_petty_cash' => ['Petty Cash', [1 => ['petty_cash_transaksi' => 'Transaksi Petty Cash', 'petty_cash_pelaporan' => 'Pelaporan Petty Cash']], 2],
            // Penerimaan (usulan, menunggu BA): Alokasi rekening koran, empat penampung, Kalibrasi, dan Historical.
            'm_non_op_penerimaan' => ['Penerimaan', [1 => ['alokasi' => 'Alokasi', 'penerimaan_piutang' => 'Penerimaan Piutang', 'alokasi_pengembalian_kasbon' => 'Alokasi Pengembalian Kasbon', 'alokasi_mutasi' => 'Alokasi Mutasi', 'alokasi_transaksi_bank' => 'Alokasi Transaksi Bank', 'alokasi_pembayaran' => 'Alokasi Pembayaran', 'alokasi_kalibrasi' => 'Alokasi Kalibrasi', 'historical_alokasi' => 'Historical Alokasi']], 2],
            // Warehouse Stock (usulan, menunggu BA): Incoming Stok.
            'm_non_op_warehouse_stock' => ['Warehouse Stock', [1 => ['incoming_stok' => 'Incoming Stok', 'outgoing_stok_atk' => 'Outgoing', 'adjustment_stock' => 'Adjustment Stock', 'stok_gudang_barang' => 'Stock']], 2],
            // Accounting (usulan, menunggu BA): antrean posting jurnal ke accounting dan laporannya.
            'm_non_op_accounting' => ['Accounting', [1 => ['jurnal_all' => 'Jurnal All', 'report_jurnal_all' => 'Report Jurnal All']], 2],
            'm_activity_log' => ['Activity Log', [1 => ['activity_log' => 'Activity Log']], 3],
            'm_pengaturan' => ['Pengaturan', [1 => ['menu_labmania' => 'Menu Sidebar']], 3],
        ];

        return DB::transaction(function () use ($apply, $modules) {
            $all = DB::table('ms_menu')->when($apply, fn ($q) => $q->lockForUpdate())->get();
            $menus = $all->keyBy('kode');
            if ($all->count() !== $menus->count()) {
                throw new RuntimeException('Kode menu duplikat; perbaiki sebelum penerapan.');
            }
            if (! isset($menus['dashboard']) || $menus['dashboard']->link === '#') {
                throw new RuntimeException('Menu dashboard tidak lengkap.');
            }
            foreach ($modules as $code => [$title, $groups]) {
                $parent = $menus[$code] ?? null;
                if ($parent && ($parent->link !== '#' || (int) $parent->parent_id !== 0 || (int) $parent->aktif !== 1)) {
                    throw new RuntimeException('Induk '.$code.' harus aktif, tingkat atas, dan link #.');
                }
                foreach ($groups as $members) {
                    foreach ($members as $child => $label) {
                        if (! isset($menus[$child]) || $menus[$child]->link === '#') {
                            throw new RuntimeException('Menu sumber tidak lengkap: '.$child);
                        }
                    }
                }
            }
            $changes = [];
            $update = function (string $code, array $data) use ($apply, $menus, &$changes) {
                $old = isset($menus[$code]) ? (array) $menus[$code] : null;
                if ($old && ! array_diff_assoc($data, $old)) {
                    return $old['id'];
                }
                $changes[] = ['kode' => $code, 'old' => $old ? array_intersect_key($old, $data) : null, 'new' => $data];
                if (! $apply) {
                    return $old['id'] ?? '@'.$code;
                }
                if ($old) {
                    $id = $old['id'];
                    DB::table('ms_menu')->where('id', $id)->update($data + ['updated_by' => Auth::id(), 'updated_date' => now()]);
                } else {
                    $id = DB::table('ms_menu')->insertGetId($data + ['kode' => $code, 'link' => '#', 'aktif' => 1, 'sistem' => 0, 'created_by' => Auth::id(), 'created_date' => now()]);
                }
                write_log('Menu Sidebar', $old ? 'Edit' : 'Tambah', 'Susun sidebar '.$code, ['old' => $old, 'new' => (array) DB::table('ms_menu')->where('id', $id)->first()], 'ms_menu', $id, $code);

                return $id;
            };
            $update('dashboard', ['parent_id' => 0, 'kelompok' => 1, 'urutan' => 10]);
            $position = 10;
            foreach ($modules as $code => $module) {
                [$title, $groups] = $module;
                $parent = $update($code, ['judul' => $title, 'parent_id' => 0, 'kelompok' => $module[2] ?? 1, 'urutan' => $position += 10]);
                foreach ($groups as $group => $members) {
                    $order = 0;
                    foreach ($members as $child => $label) {
                        $update($child, ['judul' => $label, 'parent_id' => $parent, 'kelompok' => $group, 'urutan' => $order += 10]);
                    }
                }
            }

            return $changes;
        });
    }

    public static function sync(bool $apply = false): array
    {
        self::guard();
        if ($apply && (! Auth::user() || ! Permissions::superadmin(Auth::user()))) {
            throw new RuntimeException('Penerapan memerlukan aktor Superadmin aktif.');
        }

        return DB::transaction(function () use ($apply) {
            $menus = DB::table('ms_menu')->when($apply, fn ($q) => $q->lockForUpdate())->get()->keyBy('kode');
            $parent = $menus['m_master_data'] ?? null;
            if (! $parent || (int) $parent->parent_id !== 0 || $parent->link !== '#') {
                throw new RuntimeException('Modul m_master_data tidak lengkap atau bukan modul tingkat atas.');
            }
            $role = $menus['master_data.role'] ?? null;
            foreach (self::GROUPS as $members) {
                foreach ($members as $code => $title) {
                    if ($code !== 'master_data.role' && ! isset($menus[$code])) {
                        throw new RuntimeException('Menu sumber tidak ditemukan: '.$code);
                    }
                }
            }
            if ($menus->count() !== DB::table('ms_menu')->count()) {
                throw new RuntimeException('Kode menu duplikat; perbaiki sebelum penerapan.');
            }
            if (($role && ! in_array($role->link, ['master/role', '/master/role'], true))
                || DB::table('ms_menu')->whereIn('link', ['master/role', '/master/role'])->where('kode', '!=', 'master_data.role')->exists()) {
                throw new RuntimeException('Kode atau link Master Role berbenturan dengan menu lain.');
            }
            $source = $menus['permission_group'];
            $actions = DB::table('ms_menu_aksi')->where('id_menu', $source->id)
                ->whereIn('aksi', ['lihat', 'tambah', 'ubah', 'aktif', 'hapus'])->pluck('aksi')->all();
            if (! in_array('lihat', $actions, true)) {
                throw new RuntimeException('Katalog aksi permission_group belum lengkap.');
            }
            $changes = [];
            foreach (self::GROUPS as $group => $members) {
                $order = 0;
                foreach ($members as $code => $title) {
                    $old = isset($menus[$code]) ? (array) $menus[$code] : null;
                    $data = ['parent_id' => $parent->id, 'kelompok' => $group, 'urutan' => ++$order * 10, 'judul' => $title];
                    if ($old && ! array_diff_assoc($data, $old)) {
                        continue;
                    }
                    $changes[] = ['kode' => $code, 'old' => $old ? array_intersect_key($old, $data) : null, 'new' => $data];
                    if (! $apply) {
                        continue;
                    }
                    if ($old) {
                        DB::table('ms_menu')->where('id', $old['id'])->update($data + ['updated_by' => Auth::id(), 'updated_date' => now()]);
                        write_log('Menu Sidebar', 'Edit', 'Sesuaikan sidebar '.$title, ['old' => $old, 'new' => array_merge($old, $data)], 'ms_menu', $old['id'], $code);
                    } else {
                        $data += ['kode' => $code, 'link' => 'master/role', 'aktif' => $source->aktif, 'sistem' => 1, 'created_by' => Auth::id(), 'created_date' => now()];
                        $id = DB::table('ms_menu')->insertGetId($data);
                        foreach ($actions as $action) {
                            DB::table('ms_menu_aksi')->insert(['id_menu' => $id, 'aksi' => $action]);
                        }
                        $counts = [];
                        foreach (['ms_group_akses', 'ms_user_akses'] as $table) {
                            $grants = DB::table($table)->where('id_menu', $source->id)->whereIn('aksi', $actions)->get();
                            foreach ($grants as $grant) {
                                DB::table($table)->insert(array_replace((array) $grant, ['id_menu' => $id]));
                            }
                            $counts[$table] = $grants->count();
                        }
                        write_log('Menu Sidebar', 'Tambah', 'Tambah Master Role, hak awal dari Role & Permission', $data + ['salinan_hak' => $counts], 'ms_menu', $id, $code);
                    }
                }
            }

            return $changes;
        });
    }
}
