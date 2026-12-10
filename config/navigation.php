<?php

// Registry route legacy dan template bootstrap UAT. Struktur sidebar berasal dari ms_menu; 'group' di sini hanya mencerminkan
// modul di mockup to-be (core.js MODULES), tidak dipakai menyusun sidebar.
return [
    ['label' => 'Beranda', 'url' => '/', 'menu' => null, 'group' => null],

    ['label' => 'Jenis Produk', 'url' => '/master/jenis-produk', 'menu' => 'master_data.jenis_produk', 'group' => 'Master Data'],
    ['label' => 'Jenis Sertifikat', 'url' => '/master/jenis-sertifikat', 'menu' => 'master_data.jenis_sertifikasi', 'group' => 'Master Data'],
    ['label' => 'Jenis Bidang', 'url' => '/master/jenis-bidang', 'menu' => 'master_data.jenis_bidang', 'group' => 'Master Data'],
    ['label' => 'Varian Pelaksanaan', 'url' => '/master/varian-pelaksanaan', 'menu' => 'master_data.varian_pelaksanaan', 'group' => 'Master Data'],
    ['label' => 'Product', 'url' => '/master/product', 'menu' => 'master_data.paket_produk', 'group' => 'Master Data'],
    ['label' => 'Katalog Produk', 'url' => '/master/katalog', 'menu' => 'master_data.katalog', 'group' => 'Master Data'],

    ['label' => 'Master Rate', 'url' => '/master/rate/fixed', 'menu' => 'master_data.rate', 'group' => 'Master Data'],
    ['label' => 'Template Keterangan Quotation', 'url' => '/master/template-keterangan', 'menu' => 'master_data.template_keterangan', 'group' => 'Master Data'],
    ['label' => 'Template Formulir Konfirmasi', 'url' => '/master/template-konfirmasi', 'menu' => 'master_data.template_konfirmasi', 'group' => 'Master Data'],

    ['label' => 'Master Trainer', 'url' => '/master/trainer', 'menu' => 'master_trainer', 'group' => 'Master Data'],
    ['label' => 'Master Peserta', 'url' => '/master/peserta', 'menu' => 'master_data.peserta', 'group' => 'Master Data'],
    ['label' => 'Master Company', 'url' => '/master/company', 'menu' => 'master_data.company', 'group' => 'Master Data'],

    ['label' => 'Departemen', 'url' => '/master/departemen', 'menu' => 'master_data.departemen', 'group' => 'Master Data'],
    ['label' => 'Master Unit', 'url' => '/master/unit', 'menu' => 'master_data.unit', 'group' => 'Master Data'],
    ['label' => 'Master Unit Packing', 'url' => '/master/unit-packing', 'menu' => 'master_data.unit_packing', 'group' => 'Master Data'],
    ['label' => 'Stock Category', 'url' => '/master/stock-category', 'menu' => 'master_data.stock_category', 'group' => 'Master Data'],
    ['label' => 'Stock Master', 'url' => '/master/stock-master', 'menu' => 'master_data.stock_master', 'group' => 'Master Data'],
    ['label' => 'Master COA', 'url' => '/master/coa-expense', 'menu' => 'master_data.coa_expense', 'group' => 'Master Data'],
    ['label' => 'Price Reference', 'url' => '/master/price-sup', 'menu' => 'master_data.price_sup', 'group' => 'Master Data'],
    ['label' => 'Master Bank', 'url' => '/master/bank', 'menu' => 'master_data.bank', 'group' => 'Master Data'],
    ['label' => 'Master Gudang', 'url' => '/master/warehouse', 'menu' => 'master_data.warehouse', 'group' => 'Master Data'],

    ['label' => 'Master User', 'url' => '/master/user', 'menu' => 'master_data.users', 'group' => 'Master Data'],
    ['label' => 'Master Role', 'url' => '/master/role', 'menu' => 'master_data.role', 'group' => 'Master Data'],

    ['label' => 'Daftar Master Program', 'url' => '/program', 'menu' => 'master_program', 'group' => 'Penjualan Program'],
    ['label' => 'Daftar Penjualan Program', 'url' => '/penjualan-program', 'menu' => 'penjualan_program', 'group' => 'Penjualan Program'],
    ['label' => 'Daftar Quotation', 'url' => '/quotation', 'menu' => 'quotation_program', 'group' => 'Quotation'],
    ['label' => 'Sales Order', 'url' => '/sales-order', 'menu' => 'sales_order', 'group' => 'Quotation'],
    ['label' => 'Daftar Refund', 'url' => '/refund', 'menu' => 'refund_daftar', 'group' => 'Refund'],
    ['label' => 'Invoicing', 'url' => '/invoicing', 'menu' => 'invoicing', 'group' => 'Invoice'],
    ['label' => 'Manage Peserta', 'url' => '/manage-peserta', 'menu' => 'manage_peserta', 'group' => 'Manage Peserta'],
    ['label' => 'Monitoring Peserta', 'url' => '/manage-peserta/monitoring', 'menu' => 'monitoring_peserta', 'group' => 'Manage Peserta'],
    ['label' => 'Pengajuan Biaya', 'url' => '/pengajuan-biaya', 'menu' => 'pengajuan_biaya', 'group' => 'Pengajuan Biaya'],
    ['label' => 'Expense Report', 'url' => '/expense-report', 'menu' => 'expense_report', 'group' => 'Pengajuan Biaya'],
    ['label' => 'Monitoring Budget', 'url' => '/pengajuan-biaya/monitoring', 'menu' => 'monitoring_budget', 'group' => 'Pengajuan Biaya'],
    ['label' => 'Approval Pengajuan Biaya', 'url' => '/pengajuan-biaya/approval', 'menu' => 'approval_pengajuan_biaya', 'group' => 'Approval'],
    ['label' => 'Approval Expense Report', 'url' => '/expense-report/approval', 'menu' => 'approval_expense_report', 'group' => 'Approval'],
    ['label' => 'Verifikasi Pengembalian Kasbon', 'url' => '/expense-report/verifikasi', 'menu' => 'verifikasi_pengembalian_kasbon', 'group' => 'Approval'],
    ['label' => 'Approval Refund', 'url' => '/refund/approval', 'menu' => 'refund_approval', 'group' => 'Approval'],
    ['label' => 'Approval Price Reference', 'url' => '/approval/price-sup', 'menu' => 'approval_price_barang_stok', 'group' => 'Approval Non Operation'],
    ['label' => 'PR Departemen', 'url' => '/pr-departemen', 'menu' => 'pr_departemen', 'group' => 'Purchase Request'],
    ['label' => 'PR Stok', 'url' => '/pr-stok', 'menu' => 'pr_stok', 'group' => 'Purchase Request'],
    ['label' => 'Budget Stock', 'url' => '/budget-stock', 'menu' => 'budget_stock', 'group' => 'Budget'],
    ['label' => 'Request Payment', 'url' => '/request-payment', 'menu' => 'request_payment', 'group' => 'Pembayaran'],
    ['label' => 'Approval Request Payment', 'url' => '/approval/request-payment', 'menu' => 'approval_request_payment', 'group' => 'Pembayaran'],
    ['label' => 'Record Request Payment', 'url' => '/record-request-payment', 'menu' => 'record_request_payment', 'group' => 'Pembayaran'],
    ['label' => 'Payment', 'url' => '/payment', 'menu' => 'payment', 'group' => 'Pembayaran'],
    ['label' => 'Record Payment', 'url' => '/record-payment', 'menu' => 'record_payment', 'group' => 'Pembayaran'],
    ['label' => 'Approval PR Dept Finance', 'url' => '/pr-departemen/approval/finance', 'menu' => 'approval_pr_dept_finance', 'group' => 'Approval Non Operation'],
    ['label' => 'Approval PR Dept Management', 'url' => '/pr-departemen/approval/management', 'menu' => 'approval_pr_dept_management', 'group' => 'Approval Non Operation'],
    ['label' => 'Approval PR Stok Management', 'url' => '/pr-stok/approval', 'menu' => 'approval_pr_stok_management', 'group' => 'Approval Non Operation'],

    ['label' => 'Role & Permission', 'url' => '/permissions', 'menu' => 'permission_group', 'group' => 'Master Data'],
    ['label' => 'Menu Sidebar', 'url' => '/pengaturan/menu', 'menu' => 'menu_labmania', 'group' => 'Pengaturan'],
    ['label' => 'Activity Log', 'url' => '/activity-log', 'menu' => 'activity_log', 'group' => 'Activity Log'],
];
