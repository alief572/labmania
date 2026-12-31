<?php

return [
    'coa_connection' => env('COA_DB_CONNECTION', 'gl'),
    'local_uat_enabled' => env('LOCAL_UAT_ENABLED', false),
    'operasional' => [
        // ponytail: aktifkan hanya setelah pertanyaan dan aturan publik disahkan BA; tidak menerima toggle dari UI/env.
        'survey_public_enabled' => false,
        'font_dir' => env('PARTICIPANT_FONT_DIR', 'C:/Windows/Fonts'),
    ],
    'invoice' => [
        'coa' => [
            'piutang' => ['id' => env('INVOICE_COA_PIUTANG_ID'), 'number' => '1102-01-01'],
            'ppn_dn' => ['id' => env('INVOICE_COA_PPN_DN_ID'), 'number' => '2104-01-07'],
            'public' => ['id' => env('INVOICE_COA_PUBLIC_ID'), 'number' => '4101-01-03'],
            'b2b' => ['id' => env('INVOICE_COA_B2B_ID'), 'number' => '4101-01-02'],
            'uang_muka_wapu' => ['id' => env('INVOICE_COA_UANG_MUKA_WAPU_ID'), 'number' => null],
            'hutang_wapu' => ['id' => env('INVOICE_COA_HUTANG_WAPU_ID'), 'number' => null],
        ],
        'print' => [
            // Default mengikuti template Finance (IVC-FR-15, IVC-FR-18); rekening dan nama dikonfirmasi BA 16-12-2026.
            'bank' => env('INVOICE_BANK') ?: 'Bank BRI', 'rekening' => env('INVOICE_REKENING') ?: '0059-01-003735-30-0',
            'atas_nama' => env('INVOICE_ATAS_NAMA') ?: 'PT LabMania Indonesia Jaya',
            'rekening_non_pajak' => env('INVOICE_REKENING_NON_PAJAK') ?: 'Bank BCA : 763 563 7013 - MUHAMMAD FADHLURROHMAN',
            'penanda_tangan' => env('INVOICE_PENANDA_TANGAN') ?: 'Muhammad Fadhlurrohman',
            'jabatan' => env('INVOICE_JABATAN') ?: 'Finance', 'kota' => env('INVOICE_KOTA') ?: 'Bekasi',
            'wa' => env('INVOICE_WA') ?: '0899-8245-205', 'email' => env('INVOICE_EMAIL') ?: 'fatlabmania@gmail.com',
            'kode_dokumen' => env('INVOICE_KODE_DOKUMEN') ?: 'FR/LMI-TR-01/05/Ed.Rev-1.2',
        ],
    ],
    // Penerimaan Piutang: PPh 23 dipotong customer (dibayar di muka) dan biaya admin bank. Piutang memakai invoice.coa.piutang; akun bank dari ms_bank.coa_bank.
    'penerimaan' => ['coa' => [
        'pph23_dimuka' => ['id' => env('PENERIMAAN_COA_PPH23_DIMUKA_ID'), 'number' => '1106-01-02'],
        'biaya_admin' => ['id' => env('PENERIMAAN_COA_BIAYA_ADMIN_ID'), 'number' => '7201-01-04'],
    ]],
    'audit_retention_enabled' => env('AUDIT_RETENTION_ENABLED', false),
    'activity_log_role_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('ACTIVITY_LOG_ROLE_IDS', ''))), fn ($id) => $id > 0)),
    'legacy_document_root' => env('LEGACY_DOCUMENT_ROOT'),
    'document_root' => storage_path('app/private/documents'),
    'documents' => [
        // Lampiran komentar Sales Order: hak View Sales Order atau Invoicing diperiksa di PrivateDocumentController.
        'so_komentar' => ['table' => 'sales_order_komentar', 'path' => 'file_lampiran', 'name' => 'nama_file', 'menu' => 'sales_order', 'prefix' => 'uploads/sales_order_komentar/'],
        'expense' => ['table' => 'pengajuan_biaya_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'pengajuan_biaya', 'prefix' => 'uploads/pengajuan_biaya/'],
        'bnsp' => ['table' => 'quotation_peserta_sertifikat', 'path' => 'file_sertifikat_bnsp', 'name' => 'no_sertifikat_bnsp', 'menu' => 'manage_peserta', 'prefix' => 'uploads/sertifikat/'],
        'refund' => ['table' => 'sales_order_refund', 'path' => 'bukti_transfer', 'name' => 'bukti_transfer_nama', 'menu' => 'refund_daftar', 'prefix' => 'uploads/refund/'],
        'confirmation' => ['table' => 'quotation_peserta', 'path' => 'surat_konfirmasi', 'name' => 'surat_konfirmasi_nama', 'menu' => 'quotation_program', 'prefix' => 'uploads/konfirmasi_kehadiran/'],
        'company-confirmation' => ['table' => 'quotation_konfirmasi_company', 'path' => 'surat_konfirmasi', 'name' => 'surat_konfirmasi_nama', 'menu' => 'quotation_program', 'prefix' => 'uploads/konfirmasi_kehadiran/'],
        'confirmation-history' => ['table' => 'quotation_peserta_surat_riwayat', 'path' => 'surat_konfirmasi', 'name' => 'surat_konfirmasi_nama', 'menu' => 'quotation_program', 'prefix' => 'uploads/konfirmasi_kehadiran/'],
        'quotation' => ['table' => 'quotation_dokumen', 'path' => 'path_file', 'name' => 'nama_file', 'menu' => 'quotation_program', 'prefix' => 'uploads/quotation_dokumen/'],
        // Evidence Price Supplier Barang Stok: hak View pengajuan atau approval diperiksa di PrivateDocumentController.
        'price_sup' => ['table' => 'tr_price_sup_barang_stok_files', 'path' => 'file_path', 'name' => 'file_name', 'menu' => 'master_data.price_sup', 'prefix' => 'uploads/price_sup/'],
        'reschedule' => ['table' => 'penjualan_program_reschedule_evidence', 'path' => 'path_file', 'name' => 'nama_file', 'menu' => 'penjualan_program', 'prefix' => 'uploads/penjualan_program_reschedule/'],
        // Lampiran trainer: kolom file_path hanya menyimpan nama berkas acak ('bare'), folder = prefix.
        // Bukti Expense Report (nota dan bukti pengembalian): hak lihat keluarga Expense Report dan hak data diperiksa di PrivateDocumentController.
        'expense_report' => ['table' => 'expense_report_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'expense_report', 'prefix' => 'uploads/expense_report/'],
        // Lampiran PR Departemen: hak View menu pr_departemen atau antrean approval; hak data (pemilik/approver/Superadmin) diperiksa di PrivateDocumentController.
        'pr_departemen' => ['table' => 'pr_departemen_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'pr_departemen', 'prefix' => 'uploads/pr_departemen/'],
        // Dokumen pendukung PR Asset (satu berkas per PR, disimpan di header): hak View menu pr_asset atau antrean approval; hak data (pemilik/approver/Superadmin) diperiksa di PrivateDocumentController.
        'pr_asset' => ['table' => 'pr_asset_header', 'path' => 'dokumen_path', 'name' => 'dokumen_nama', 'menu' => 'pr_asset', 'prefix' => 'uploads/pr_asset/'],
        // Dokumen kasbon PR (maksimal 2 per kasbon): hak View menu kasbon_pr, kasbon_pr_list, atau approval kasbon; hak data (pemilik/approver/Superadmin) diperiksa di PrivateDocumentController.
        'kasbon_pr' => ['table' => 'kasbon_pr_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'kasbon_pr', 'prefix' => 'uploads/kasbon_pr/'],
        // Bukti per baris Laporan Expense: hak View menu expense_lap, expense_lap_list, atau approval expense; hak data (pemilik/approver/Superadmin) diperiksa di PrivateDocumentController.
        'expense_lap' => ['table' => 'expense_lap_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'expense_lap', 'prefix' => 'uploads/expense_lap/'],
        // Bukti Input Transportasi (satu berkas per catatan): hak View menu transport_input, transport_list, atau approval transportasi; hak data (pemilik/approver/Superadmin) diperiksa di PrivateDocumentController.
        'transport' => ['table' => 'transport_input', 'path' => 'bukti_path', 'name' => 'bukti_nama', 'menu' => 'transport_input', 'prefix' => 'uploads/transport/'],
        // Dokumen item Pengajuan Pembayaran Periodik (satu per item): hak View menu pengajuan_periodik atau approval; hak data (departemen/approver/Superadmin) diperiksa di PrivateDocumentController.
        'pengajuan_periodik' => ['table' => 'tr_pengajuan_rutin_detail', 'path' => 'doc_path', 'name' => 'doc_nama', 'menu' => 'pengajuan_periodik', 'prefix' => 'uploads/pengajuan_periodik/'],
        // Bukti per baris Transaksi Petty Cash: hak View menu petty_cash_transaksi, petty_cash_pelaporan, atau approval petty cash; hak data diperiksa di PrivateDocumentController.
        'petty_cash' => ['table' => 'tr_expense_petty_cash_evidence', 'path' => 'file_path', 'name' => 'nama_asli', 'menu' => 'petty_cash_transaksi', 'prefix' => 'uploads/petty_cash/'],
        // Lampiran Request Payment: hak View menu request_payment; hak menu approval/record ditambahkan di PrivateDocumentController saat menunya ada.
        'request_payment' => ['table' => 'rp_pengajuan_lampiran', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'request_payment', 'prefix' => 'uploads/request_payment/'],
        // Bukti bayar Payment: hak View menu payment atau record_payment (diperiksa di PrivateDocumentController).
        'payment' => ['table' => 'rp_payment_file', 'path' => 'file_path', 'name' => 'nama_file', 'menu' => 'payment', 'prefix' => 'uploads/payment/'],
        // Tanda tangan sales (KRL-9): satu berkas per user di ms_user_karyawan.ttd_file; hanya pemilik akun atau pemegang hak Master User.
        'ttd' => ['table' => 'ms_user_karyawan', 'path' => 'ttd_file', 'name' => 'nama', 'menu' => 'master_data.users', 'prefix' => 'uploads/user_ttd/', 'bare' => true],
        'trainer' => ['table' => 'ms_trainer_lampiran', 'path' => 'file_path', 'name' => 'dokumen', 'menu' => 'master_trainer', 'prefix' => 'uploads/trainers/', 'bare' => true],
    ],

    // Master Data fase 2. Prefix, digit, dan batas di bawah masih [USULAN] BA (Q-01, Q-38); ubah di sini bila BA menetapkan lain.
    'atribut' => [
        'jenis-produk' => ['table' => 'ms_jenis_produk', 'prefix' => 'JP', 'label' => 'Jenis Produk', 'menu' => 'master_data.jenis_produk'],
        'jenis-sertifikat' => ['table' => 'ms_jenis_sertifikasi', 'prefix' => 'JS', 'label' => 'Jenis Sertifikat', 'menu' => 'master_data.jenis_sertifikasi'],
        'jenis-bidang' => ['table' => 'ms_jenis_bidang', 'prefix' => 'JB', 'label' => 'Jenis Bidang', 'menu' => 'master_data.jenis_bidang'],
        'varian-pelaksanaan' => ['table' => 'ms_varian_pelaksanaan', 'prefix' => 'VP', 'label' => 'Varian Pelaksanaan', 'menu' => 'master_data.varian_pelaksanaan'],
        // PR Departemen (fr-nfr-pr-departemen.md PRD-FR-17, USULAN menunggu BA): master departemen pengaju. Dilayani DepartemenController (route khusus), entri ini sumber prefix kode dan seed LocalUat.
        'departemen' => ['table' => 'ms_departemen', 'prefix' => 'DP', 'label' => 'Departemen', 'menu' => 'master_data.departemen'],
    ],
    // Master Unit / Unit Packing (spec unit): satu tabel ms_satuan, kategori unit dan packing. Kategori rate_* milik Master Rate.
    'satuan' => [
        'unit' => ['category' => 'unit', 'label' => 'Master Unit', 'noun' => 'satuan', 'menu' => 'master_data.unit', 'contoh_kode' => 'PCS, KG, LTR', 'contoh_nama' => 'Pieces, Kilogram'],
        'unit-packing' => ['category' => 'packing', 'label' => 'Master Unit Packing', 'noun' => 'kemasan', 'menu' => 'master_data.unit_packing', 'contoh_kode' => 'BOX, PACK, DUS', 'contoh_nama' => 'Box, Pack, Dus'],
    ],
    'code_prefix' => ['product' => 'PC', 'peserta' => 'PS', 'company' => 'CO', 'rate_fixed' => 'FC', 'rate_variable' => 'VC', 'template_keterangan' => 'TK', 'template_konfirmasi' => 'KF', 'trainer' => 'TR'],
    'lingkup' => ['max_items' => 20, 'max_length' => 200],
    // Pilihan Master User: daftar contoh (Q-25 belum final); isi final menyusul dari data Labmania.
    'user_options' => ['gender' => ['Laki-laki', 'Perempuan'], 'agama' => ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'], 'tipe' => ['Tetap', 'Kontrak', 'Magang', 'Freelance']],
    // Jurnal Expense Report (ER-FR-12) hanya tampilan. Akun biaya dari Master Rate (ExpenseReports::accounts); rekening bank masih PLACEHOLDER (Q-ER-06).
    // Receive Invoice PO: akun jurnal (USULAN pemetaan, menunggu BA).
    'po_invoice' => ['coa' => ['uang_muka' => '1105-01-07', 'persediaan' => '1104-01-01', 'ppn' => '1106-01-06', 'hutang' => '2101-01-01', 'belum_tagih' => '2103-01-01']],
    // Purchase Order: PPN per baris bila ditandai Y.
    'po' => ['ppn_persen' => 11],
    // Expense Report Kasbon PR: COA item bila item PR dan kasbon tidak punya COA (sama dengan Sendigs, ESP-FR-28).
    'expense_coa_cadangan' => '1304-01-01',
    'expense_coa' => ['company' => 'PT LabMania Indonesia Jaya',
        'bank' => ['coa' => 'COA-PLACEHOLDER-06', 'akun' => 'Bank']],
    // Rekening perusahaan tujuan pengembalian kasbon (mockup ER_BANK, Q-ER-03): contoh BCA/Mandiri sampai daftar rekening Labmania tersedia.
    'expense_bank' => [['coa' => 'COA-PLACEHOLDER-06', 'akun' => 'Bank BCA PT LabMania'], ['coa' => 'COA-PLACEHOLDER-07', 'akun' => 'Bank Mandiri PT LabMania']],
    'jenis_instansi' => ['Swasta', 'BUMN/BUMD', 'Pemerintah', 'Pendidikan', 'Lainnya'],

    // Payment (fr-nfr-payment.md, USULAN menunggu BA, Q-PAY-02/05): akun jurnal tetap diwarisi dari Sendigs dan jenis COA Expense per jenis Pengajuan Biaya; penandatangan voucher.
    'payment' => [
        'coa' => ['ppn' => '1106-01-06', 'pph21' => '2104-01-02', 'pph23' => '2104-01-03', 'biaya_transfer' => '7201-01-04', 'hutang_reimburse' => '9999-99-99', 'piutang_kasbon' => '1103-01-14'],
        'coa_jenis' => ['kasbon' => 'Kasbon', 'direct_payment' => 'Expense'],
        'penandatangan' => ['disetujui' => '', 'kasir' => ''],
    ],
];
