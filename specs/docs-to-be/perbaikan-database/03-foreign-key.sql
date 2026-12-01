-- =====================================================================
-- 03 - Foreign key untuk relasi yang belum dijaga database (temuan Review no. 2 & 3)
-- Labmania, disusun 24-11-2026 dari dump skema + migrasi branch refactor/laravel-root.
-- JALANKAN DI DATABASE TEST / SALINAN DULU (labmania_laravel_test), BUKAN db_labmania.
-- Backup dulu: mysqldump --single-transaction --routines <db> > backup.sql
-- Untuk production, IT sebaiknya menjadikan langkah PERBAIKAN sebagai migrasi Laravel
-- (AGENTS.md: perubahan skema lewat migrasi + update dump + ERD).
-- Urutan file: 01 -> 02 -> 03. File 04 hanya cek (aman dijalankan kapan saja).
-- =====================================================================

-- Relasi data tanpa FK: 77 kolom akan diberi FK ON DELETE RESTRICT (data induk tidak bisa dihapus selama masih dipakai).
-- Tidak diberi FK: invoice.coa_penjualan (tujuan coa_master MyISAM: FK tidak didukung); invoice_jurnal.coa (tujuan coa_master MyISAM: FK tidak didukung); ms_menu.parent_id (menu induk memakai 0 untuk 'tanpa induk'; ubah 0 -> NULL dulu bila ingin diberi FK); ms_rate.coa (tujuan coa_master MyISAM: FK tidak didukung).
-- Kolom audit (created_by, updated_by, ..._by) sengaja tidak diberi FK: cukup dicatat, dan akun lama bisa sudah tidak ada.
-- Syarat: file 01 dan 02 sudah dijalankan (FK id_customer butuh PK master_customer dan collation yang sama).

-- ---------------------------------------------------------------- A. CEK DATA YATIM (harus 0 baris)
-- Baris yang menunjuk data induk yang tidak ada. Nilai 0 juga dihitung yatim (FK menolak 0 bila tidak ada id 0).
SELECT * FROM (
  SELECT 'invoice.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `invoice` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'invoice.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `invoice` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'invoice_peserta.id_quotation_peserta' AS relasi, 'quotation_peserta' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation_peserta` = 0) AS nilai_nol FROM `invoice_peserta` c LEFT JOIN `quotation_peserta` p ON p.`id` = c.`id_quotation_peserta` WHERE c.`id_quotation_peserta` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'master_program.id_paket_produk' AS relasi, 'paket_produk' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_paket_produk` = 0) AS nilai_nol FROM `master_program` c LEFT JOIN `paket_produk` p ON p.`id` = c.`id_paket_produk` WHERE c.`id_paket_produk` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'master_program_biaya.id_master_program' AS relasi, 'master_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_master_program` = 0) AS nilai_nol FROM `master_program_biaya` c LEFT JOIN `master_program` p ON p.`id` = c.`id_master_program` WHERE c.`id_master_program` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'master_program_biaya.id_rate' AS relasi, 'ms_rate' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_rate` = 0) AS nilai_nol FROM `master_program_biaya` c LEFT JOIN `ms_rate` p ON p.`id` = c.`id_rate` WHERE c.`id_rate` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'master_program_biaya.id_satuan' AS relasi, 'ms_satuan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_satuan` = 0) AS nilai_nol FROM `master_program_biaya` c LEFT JOIN `ms_satuan` p ON p.`id` = c.`id_satuan` WHERE c.`id_satuan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_group_akses.id_group' AS relasi, 'groups' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_group` = 0) AS nilai_nol FROM `ms_group_akses` c LEFT JOIN `groups` p ON p.`id_group` = c.`id_group` WHERE c.`id_group` IS NOT NULL AND p.`id_group` IS NULL
  UNION ALL
  SELECT 'ms_group_akses.id_menu' AS relasi, 'ms_menu' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_menu` = 0) AS nilai_nol FROM `ms_group_akses` c LEFT JOIN `ms_menu` p ON p.`id` = c.`id_menu` WHERE c.`id_menu` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_menu_aksi.id_menu' AS relasi, 'ms_menu' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_menu` = 0) AS nilai_nol FROM `ms_menu_aksi` c LEFT JOIN `ms_menu` p ON p.`id` = c.`id_menu` WHERE c.`id_menu` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_peserta.id_jenis_bidang' AS relasi, 'ms_jenis_bidang' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_jenis_bidang` = 0) AS nilai_nol FROM `ms_peserta` c LEFT JOIN `ms_jenis_bidang` p ON p.`id` = c.`id_jenis_bidang` WHERE c.`id_jenis_bidang` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_peserta.id_customer' AS relasi, 'master_customer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_customer` = 0) AS nilai_nol FROM `ms_peserta` c LEFT JOIN `master_customer` p ON p.`id_customer` = c.`id_customer` WHERE c.`id_customer` IS NOT NULL AND p.`id_customer` IS NULL
  UNION ALL
  SELECT 'ms_rate.id_satuan' AS relasi, 'ms_satuan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_satuan` = 0) AS nilai_nol FROM `ms_rate` c LEFT JOIN `ms_satuan` p ON p.`id` = c.`id_satuan` WHERE c.`id_satuan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_template_konfirmasi.id_jenis_produk' AS relasi, 'ms_jenis_produk' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_jenis_produk` = 0) AS nilai_nol FROM `ms_template_konfirmasi` c LEFT JOIN `ms_jenis_produk` p ON p.`id` = c.`id_jenis_produk` WHERE c.`id_jenis_produk` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_trainer.id_user' AS relasi, 'users' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_user` = 0) AS nilai_nol FROM `ms_trainer` c LEFT JOIN `users` p ON p.`id_user` = c.`id_user` WHERE c.`id_user` IS NOT NULL AND p.`id_user` IS NULL
  UNION ALL
  SELECT 'ms_trainer_lampiran.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `ms_trainer_lampiran` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_trainer_pelatihan.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `ms_trainer_pelatihan` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_trainer_pengalaman_kerja.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `ms_trainer_pengalaman_kerja` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_trainer_pengalaman_mengajar.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `ms_trainer_pengalaman_mengajar` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_user_akses.id_user' AS relasi, 'users' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_user` = 0) AS nilai_nol FROM `ms_user_akses` c LEFT JOIN `users` p ON p.`id_user` = c.`id_user` WHERE c.`id_user` IS NOT NULL AND p.`id_user` IS NULL
  UNION ALL
  SELECT 'ms_user_akses.id_menu' AS relasi, 'ms_menu' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_menu` = 0) AS nilai_nol FROM `ms_user_akses` c LEFT JOIN `ms_menu` p ON p.`id` = c.`id_menu` WHERE c.`id_menu` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'ms_user_karyawan.id_group' AS relasi, 'groups' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_group` = 0) AS nilai_nol FROM `ms_user_karyawan` c LEFT JOIN `groups` p ON p.`id_group` = c.`id_group` WHERE c.`id_group` IS NOT NULL AND p.`id_group` IS NULL
  UNION ALL
  SELECT 'ms_user_karyawan.id_user' AS relasi, 'users' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_user` = 0) AS nilai_nol FROM `ms_user_karyawan` c LEFT JOIN `users` p ON p.`id_user` = c.`id_user` WHERE c.`id_user` IS NOT NULL AND p.`id_user` IS NULL
  UNION ALL
  SELECT 'paket_produk.id_jenis_produk' AS relasi, 'ms_jenis_produk' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_jenis_produk` = 0) AS nilai_nol FROM `paket_produk` c LEFT JOIN `ms_jenis_produk` p ON p.`id` = c.`id_jenis_produk` WHERE c.`id_jenis_produk` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'paket_produk.id_jenis_sertifikasi' AS relasi, 'ms_jenis_sertifikasi' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_jenis_sertifikasi` = 0) AS nilai_nol FROM `paket_produk` c LEFT JOIN `ms_jenis_sertifikasi` p ON p.`id` = c.`id_jenis_sertifikasi` WHERE c.`id_jenis_sertifikasi` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'paket_produk.id_jenis_bidang' AS relasi, 'ms_jenis_bidang' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_jenis_bidang` = 0) AS nilai_nol FROM `paket_produk` c LEFT JOIN `ms_jenis_bidang` p ON p.`id` = c.`id_jenis_bidang` WHERE c.`id_jenis_bidang` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'paket_produk.id_varian_pelaksanaan' AS relasi, 'ms_varian_pelaksanaan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_varian_pelaksanaan` = 0) AS nilai_nol FROM `paket_produk` c LEFT JOIN `ms_varian_pelaksanaan` p ON p.`id` = c.`id_varian_pelaksanaan` WHERE c.`id_varian_pelaksanaan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'paket_produk_lingkup.id_paket_produk' AS relasi, 'paket_produk' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_paket_produk` = 0) AS nilai_nol FROM `paket_produk_lingkup` c LEFT JOIN `paket_produk` p ON p.`id` = c.`id_paket_produk` WHERE c.`id_paket_produk` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program.id_master_program' AS relasi, 'master_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_master_program` = 0) AS nilai_nol FROM `penjualan_program` c LEFT JOIN `master_program` p ON p.`id` = c.`id_master_program` WHERE c.`id_master_program` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program.id_customer' AS relasi, 'master_customer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_customer` = 0) AS nilai_nol FROM `penjualan_program` c LEFT JOIN `master_customer` p ON p.`id_customer` = c.`id_customer` WHERE c.`id_customer` IS NOT NULL AND p.`id_customer` IS NULL
  UNION ALL
  SELECT 'penjualan_program.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `penjualan_program` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program.id_asisten' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten` = 0) AS nilai_nol FROM `penjualan_program` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten` WHERE c.`id_asisten` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_biaya.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `penjualan_program_biaya` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_biaya.id_rate' AS relasi, 'ms_rate' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_rate` = 0) AS nilai_nol FROM `penjualan_program_biaya` c LEFT JOIN `ms_rate` p ON p.`id` = c.`id_rate` WHERE c.`id_rate` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_biaya.id_satuan' AS relasi, 'ms_satuan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_satuan` = 0) AS nilai_nol FROM `penjualan_program_biaya` c LEFT JOIN `ms_satuan` p ON p.`id` = c.`id_satuan` WHERE c.`id_satuan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_biaya.id_penjualan_master' AS relasi, 'penjualan_program_master' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan_master` = 0) AS nilai_nol FROM `penjualan_program_biaya` c LEFT JOIN `penjualan_program_master` p ON p.`id` = c.`id_penjualan_master` WHERE c.`id_penjualan_master` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `penjualan_program_reschedule` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule.id_trainer_lama' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer_lama` = 0) AS nilai_nol FROM `penjualan_program_reschedule` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer_lama` WHERE c.`id_trainer_lama` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule.id_trainer_baru' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer_baru` = 0) AS nilai_nol FROM `penjualan_program_reschedule` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer_baru` WHERE c.`id_trainer_baru` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule.id_asisten_lama' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten_lama` = 0) AS nilai_nol FROM `penjualan_program_reschedule` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten_lama` WHERE c.`id_asisten_lama` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule.id_asisten_baru' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten_baru` = 0) AS nilai_nol FROM `penjualan_program_reschedule` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten_baru` WHERE c.`id_asisten_baru` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `quotation` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation.id_sales' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_sales` = 0) AS nilai_nol FROM `quotation` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_sales` WHERE c.`id_sales` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation.id_customer' AS relasi, 'master_customer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_customer` = 0) AS nilai_nol FROM `quotation` c LEFT JOIN `master_customer` p ON p.`id_customer` = c.`id_customer` WHERE c.`id_customer` IS NOT NULL AND p.`id_customer` IS NULL
  UNION ALL
  SELECT 'quotation.id_template_konfirmasi' AS relasi, 'ms_template_konfirmasi' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_template_konfirmasi` = 0) AS nilai_nol FROM `quotation` c LEFT JOIN `ms_template_konfirmasi` p ON p.`id` = c.`id_template_konfirmasi` WHERE c.`id_template_konfirmasi` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_dokumen.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_dokumen` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_keterangan.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_keterangan` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_keterangan.id_template_keterangan' AS relasi, 'ms_template_keterangan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_template_keterangan` = 0) AS nilai_nol FROM `quotation_keterangan` c LEFT JOIN `ms_template_keterangan` p ON p.`id` = c.`id_template_keterangan` WHERE c.`id_template_keterangan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_konfirmasi_company.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_konfirmasi_company` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_peserta.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_peserta` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_peserta.id_peserta' AS relasi, 'ms_peserta' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_peserta` = 0) AS nilai_nol FROM `quotation_peserta` c LEFT JOIN `ms_peserta` p ON p.`id` = c.`id_peserta` WHERE c.`id_peserta` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_peserta_konfirmasi_ulang.id_quotation_peserta' AS relasi, 'quotation_peserta' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation_peserta` = 0) AS nilai_nol FROM `quotation_peserta_konfirmasi_ulang` c LEFT JOIN `quotation_peserta` p ON p.`id` = c.`id_quotation_peserta` WHERE c.`id_quotation_peserta` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_peserta_surat_riwayat.id_quotation_peserta' AS relasi, 'quotation_peserta' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation_peserta` = 0) AS nilai_nol FROM `quotation_peserta_surat_riwayat` c LEFT JOIN `quotation_peserta` p ON p.`id` = c.`id_quotation_peserta` WHERE c.`id_quotation_peserta` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'quotation_revisi.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_revisi` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'sales_order.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `sales_order` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'sales_order.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `sales_order` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'sales_order.digantikan_oleh' AS relasi, 'sales_order' AS induk, COUNT(*) AS baris_yatim, SUM(c.`digantikan_oleh` = 0) AS nilai_nol FROM `sales_order` c LEFT JOIN `sales_order` p ON p.`id` = c.`digantikan_oleh` WHERE c.`digantikan_oleh` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'sales_order_refund.id_quotation_peserta' AS relasi, 'quotation_peserta' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation_peserta` = 0) AS nilai_nol FROM `sales_order_refund` c LEFT JOIN `quotation_peserta` p ON p.`id` = c.`id_quotation_peserta` WHERE c.`id_quotation_peserta` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'surat_kerja_trainer.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `surat_kerja_trainer` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'surat_kerja_trainer.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `surat_kerja_trainer` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'surat_kerja_trainer.id_asisten' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten` = 0) AS nilai_nol FROM `surat_kerja_trainer` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten` WHERE c.`id_asisten` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'surat_kerja_trainer.id_reschedule' AS relasi, 'penjualan_program_reschedule' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_reschedule` = 0) AS nilai_nol FROM `surat_kerja_trainer` c LEFT JOIN `penjualan_program_reschedule` p ON p.`id` = c.`id_reschedule` WHERE c.`id_reschedule` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'user_groups.id_user' AS relasi, 'users' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_user` = 0) AS nilai_nol FROM `user_groups` c LEFT JOIN `users` p ON p.`id_user` = c.`id_user` WHERE c.`id_user` IS NOT NULL AND p.`id_user` IS NULL
  UNION ALL
  SELECT 'user_groups.id_group' AS relasi, 'groups' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_group` = 0) AS nilai_nol FROM `user_groups` c LEFT JOIN `groups` p ON p.`id_group` = c.`id_group` WHERE c.`id_group` IS NOT NULL AND p.`id_group` IS NULL
  UNION ALL
  SELECT 'quotation_termin.id_quotation' AS relasi, 'quotation' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_quotation` = 0) AS nilai_nol FROM `quotation_termin` c LEFT JOIN `quotation` p ON p.`id` = c.`id_quotation` WHERE c.`id_quotation` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'sales_order_refund_riwayat.id_refund' AS relasi, 'sales_order_refund' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_refund` = 0) AS nilai_nol FROM `sales_order_refund_riwayat` c LEFT JOIN `sales_order_refund` p ON p.`id` = c.`id_refund` WHERE c.`id_refund` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_master.id_penjualan' AS relasi, 'penjualan_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan` = 0) AS nilai_nol FROM `penjualan_program_master` c LEFT JOIN `penjualan_program` p ON p.`id` = c.`id_penjualan` WHERE c.`id_penjualan` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_master.id_master_program' AS relasi, 'master_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_master_program` = 0) AS nilai_nol FROM `penjualan_program_master` c LEFT JOIN `master_program` p ON p.`id` = c.`id_master_program` WHERE c.`id_master_program` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_master.id_trainer' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer` = 0) AS nilai_nol FROM `penjualan_program_master` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer` WHERE c.`id_trainer` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_master.id_asisten' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten` = 0) AS nilai_nol FROM `penjualan_program_master` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten` WHERE c.`id_asisten` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_reschedule' AS relasi, 'penjualan_program_reschedule' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_reschedule` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `penjualan_program_reschedule` p ON p.`id` = c.`id_reschedule` WHERE c.`id_reschedule` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_penjualan_master' AS relasi, 'penjualan_program_master' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_penjualan_master` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `penjualan_program_master` p ON p.`id` = c.`id_penjualan_master` WHERE c.`id_penjualan_master` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_master_program' AS relasi, 'master_program' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_master_program` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `master_program` p ON p.`id` = c.`id_master_program` WHERE c.`id_master_program` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_trainer_lama' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer_lama` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer_lama` WHERE c.`id_trainer_lama` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_trainer_baru' AS relasi, 'ms_trainer' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_trainer_baru` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `ms_trainer` p ON p.`id` = c.`id_trainer_baru` WHERE c.`id_trainer_baru` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_asisten_lama' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten_lama` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten_lama` WHERE c.`id_asisten_lama` IS NOT NULL AND p.`id` IS NULL
  UNION ALL
  SELECT 'penjualan_program_reschedule_detail.id_asisten_baru' AS relasi, 'ms_user_karyawan' AS induk, COUNT(*) AS baris_yatim, SUM(c.`id_asisten_baru` = 0) AS nilai_nol FROM `penjualan_program_reschedule_detail` c LEFT JOIN `ms_user_karyawan` p ON p.`id` = c.`id_asisten_baru` WHERE c.`id_asisten_baru` IS NOT NULL AND p.`id` IS NULL
) x WHERE baris_yatim > 0 ORDER BY relasi;

-- Cara membereskan baris yatim (pilih per kasus, catat di Activity Log / notulen):
--  * kolom boleh NULL dan nilainya 0  -> UPDATE <tabel> SET <kolom> = NULL WHERE <kolom> = 0;
--  * induk terhapus tidak sengaja      -> kembalikan baris induk dari backup;
--  * data uji / sampah                 -> hapus baris anak setelah disetujui.
-- Contoh melihat detail satu relasi:
-- SELECT c.* FROM quotation c LEFT JOIN penjualan_program p ON p.id = c.id_penjualan WHERE c.id_penjualan IS NOT NULL AND p.id IS NULL;

-- ---------------------------------------------------------------- B. SAMAKAN TIPE KOLOM (temuan Review no. 3)
ALTER TABLE `paket_produk` MODIFY `id_varian_pelaksanaan` int unsigned NULL;  -- int -> int unsigned (mengikuti ms_varian_pelaksanaan.id)
ALTER TABLE `penjualan_program_biaya` MODIFY `id_penjualan_master` int unsigned NULL;  -- int -> int unsigned (mengikuti penjualan_program_master.id)
ALTER TABLE `surat_kerja_trainer` MODIFY `id_reschedule` int unsigned NULL;  -- int -> int unsigned (mengikuti penjualan_program_reschedule.id)
ALTER TABLE `penjualan_program_reschedule_detail` MODIFY `id_penjualan_master` int unsigned NOT NULL;  -- int -> int unsigned (mengikuti penjualan_program_master.id)

-- ---------------------------------------------------------------- C. TAMBAH FOREIGN KEY
ALTER TABLE `user_groups`
  ADD CONSTRAINT `fk_user_groups_id_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_user_groups_id_group` FOREIGN KEY (`id_group`) REFERENCES `groups` (`id_group`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_user_karyawan`
  ADD CONSTRAINT `fk_ms_user_karyawan_id_group` FOREIGN KEY (`id_group`) REFERENCES `groups` (`id_group`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ms_user_karyawan_id_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_menu_aksi`
  ADD CONSTRAINT `fk_ms_menu_aksi_id_menu` FOREIGN KEY (`id_menu`) REFERENCES `ms_menu` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_group_akses`
  ADD CONSTRAINT `fk_ms_group_akses_id_group` FOREIGN KEY (`id_group`) REFERENCES `groups` (`id_group`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ms_group_akses_id_menu` FOREIGN KEY (`id_menu`) REFERENCES `ms_menu` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_user_akses`
  ADD CONSTRAINT `fk_ms_user_akses_id_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ms_user_akses_id_menu` FOREIGN KEY (`id_menu`) REFERENCES `ms_menu` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `paket_produk`
  ADD CONSTRAINT `fk_paket_produk_id_jenis_produk` FOREIGN KEY (`id_jenis_produk`) REFERENCES `ms_jenis_produk` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_paket_produk_id_jenis_sertifikasi` FOREIGN KEY (`id_jenis_sertifikasi`) REFERENCES `ms_jenis_sertifikasi` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_paket_produk_id_jenis_bidang` FOREIGN KEY (`id_jenis_bidang`) REFERENCES `ms_jenis_bidang` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_paket_produk_id_varian_pelaksanaan` FOREIGN KEY (`id_varian_pelaksanaan`) REFERENCES `ms_varian_pelaksanaan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `paket_produk_lingkup`
  ADD CONSTRAINT `fk_paket_produk_lingkup_id_paket_produk` FOREIGN KEY (`id_paket_produk`) REFERENCES `paket_produk` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_rate`
  ADD CONSTRAINT `fk_ms_rate_id_satuan` FOREIGN KEY (`id_satuan`) REFERENCES `ms_satuan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_template_konfirmasi`
  ADD CONSTRAINT `fk_ms_template_konfirmasi_id_jenis_produk` FOREIGN KEY (`id_jenis_produk`) REFERENCES `ms_jenis_produk` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_trainer`
  ADD CONSTRAINT `fk_ms_trainer_id_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_trainer_lampiran`
  ADD CONSTRAINT `fk_ms_trainer_lampiran_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_trainer_pelatihan`
  ADD CONSTRAINT `fk_ms_trainer_pelatihan_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_trainer_pengalaman_kerja`
  ADD CONSTRAINT `fk_ms_trainer_pengalaman_kerja_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_trainer_pengalaman_mengajar`
  ADD CONSTRAINT `fk_ms_trainer_pengalaman_mengajar_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `ms_peserta`
  ADD CONSTRAINT `fk_ms_peserta_id_jenis_bidang` FOREIGN KEY (`id_jenis_bidang`) REFERENCES `ms_jenis_bidang` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ms_peserta_id_customer` FOREIGN KEY (`id_customer`) REFERENCES `master_customer` (`id_customer`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `master_program`
  ADD CONSTRAINT `fk_master_program_id_paket_produk` FOREIGN KEY (`id_paket_produk`) REFERENCES `paket_produk` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `master_program_biaya`
  ADD CONSTRAINT `fk_master_program_biaya_id_master_program` FOREIGN KEY (`id_master_program`) REFERENCES `master_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_master_program_biaya_id_rate` FOREIGN KEY (`id_rate`) REFERENCES `ms_rate` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_master_program_biaya_id_satuan` FOREIGN KEY (`id_satuan`) REFERENCES `ms_satuan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `penjualan_program`
  ADD CONSTRAINT `fk_penjualan_program_id_master_program` FOREIGN KEY (`id_master_program`) REFERENCES `master_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_id_customer` FOREIGN KEY (`id_customer`) REFERENCES `master_customer` (`id_customer`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_id_asisten` FOREIGN KEY (`id_asisten`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `penjualan_program_master`
  ADD CONSTRAINT `fk_penjualan_program_master_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_master_id_master_program` FOREIGN KEY (`id_master_program`) REFERENCES `master_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_master_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_master_id_asisten` FOREIGN KEY (`id_asisten`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `penjualan_program_biaya`
  ADD CONSTRAINT `fk_penjualan_program_biaya_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_biaya_id_rate` FOREIGN KEY (`id_rate`) REFERENCES `ms_rate` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_biaya_id_satuan` FOREIGN KEY (`id_satuan`) REFERENCES `ms_satuan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_biaya_id_penjualan_master` FOREIGN KEY (`id_penjualan_master`) REFERENCES `penjualan_program_master` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `penjualan_program_reschedule`
  ADD CONSTRAINT `fk_penjualan_program_reschedule_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_id_trainer_lama` FOREIGN KEY (`id_trainer_lama`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_id_trainer_baru` FOREIGN KEY (`id_trainer_baru`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_id_asisten_lama` FOREIGN KEY (`id_asisten_lama`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_id_asisten_baru` FOREIGN KEY (`id_asisten_baru`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `penjualan_program_reschedule_detail`
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_reschedule` FOREIGN KEY (`id_reschedule`) REFERENCES `penjualan_program_reschedule` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_penjualan_master` FOREIGN KEY (`id_penjualan_master`) REFERENCES `penjualan_program_master` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_master_program` FOREIGN KEY (`id_master_program`) REFERENCES `master_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_trainer_lama` FOREIGN KEY (`id_trainer_lama`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_trainer_baru` FOREIGN KEY (`id_trainer_baru`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_asisten_lama` FOREIGN KEY (`id_asisten_lama`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_penjualan_program_reschedule_detail_id_asisten_baru` FOREIGN KEY (`id_asisten_baru`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation`
  ADD CONSTRAINT `fk_quotation_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_quotation_id_sales` FOREIGN KEY (`id_sales`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_quotation_id_customer` FOREIGN KEY (`id_customer`) REFERENCES `master_customer` (`id_customer`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_quotation_id_template_konfirmasi` FOREIGN KEY (`id_template_konfirmasi`) REFERENCES `ms_template_konfirmasi` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_termin`
  ADD CONSTRAINT `fk_quotation_termin_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_dokumen`
  ADD CONSTRAINT `fk_quotation_dokumen_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_keterangan`
  ADD CONSTRAINT `fk_quotation_keterangan_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_quotation_keterangan_id_template_keterangan` FOREIGN KEY (`id_template_keterangan`) REFERENCES `ms_template_keterangan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_konfirmasi_company`
  ADD CONSTRAINT `fk_quotation_konfirmasi_company_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_peserta`
  ADD CONSTRAINT `fk_quotation_peserta_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_quotation_peserta_id_peserta` FOREIGN KEY (`id_peserta`) REFERENCES `ms_peserta` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_peserta_konfirmasi_ulang`
  ADD CONSTRAINT `fk_quotation_peserta_konfirmasi_ulang_id_quotation_peserta` FOREIGN KEY (`id_quotation_peserta`) REFERENCES `quotation_peserta` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_peserta_surat_riwayat`
  ADD CONSTRAINT `fk_quotation_peserta_surat_riwayat_id_quotation_peserta` FOREIGN KEY (`id_quotation_peserta`) REFERENCES `quotation_peserta` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `quotation_revisi`
  ADD CONSTRAINT `fk_quotation_revisi_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `sales_order`
  ADD CONSTRAINT `fk_sales_order_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_sales_order_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_sales_order_digantikan_oleh` FOREIGN KEY (`digantikan_oleh`) REFERENCES `sales_order` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `surat_kerja_trainer`
  ADD CONSTRAINT `fk_surat_kerja_trainer_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_surat_kerja_trainer_id_trainer` FOREIGN KEY (`id_trainer`) REFERENCES `ms_trainer` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_surat_kerja_trainer_id_asisten` FOREIGN KEY (`id_asisten`) REFERENCES `ms_user_karyawan` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_surat_kerja_trainer_id_reschedule` FOREIGN KEY (`id_reschedule`) REFERENCES `penjualan_program_reschedule` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `sales_order_refund`
  ADD CONSTRAINT `fk_sales_order_refund_id_quotation_peserta` FOREIGN KEY (`id_quotation_peserta`) REFERENCES `quotation_peserta` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `sales_order_refund_riwayat`
  ADD CONSTRAINT `fk_sales_order_refund_riwayat_id_refund` FOREIGN KEY (`id_refund`) REFERENCES `sales_order_refund` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `invoice`
  ADD CONSTRAINT `fk_invoice_id_quotation` FOREIGN KEY (`id_quotation`) REFERENCES `quotation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_invoice_id_penjualan` FOREIGN KEY (`id_penjualan`) REFERENCES `penjualan_program` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

ALTER TABLE `invoice_peserta`
  ADD CONSTRAINT `fk_invoice_peserta_id_quotation_peserta` FOREIGN KEY (`id_quotation_peserta`) REFERENCES `quotation_peserta` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- ---------------------------------------------------------------- D. VERIFIKASI
SELECT table_name, constraint_name, column_name, referenced_table_name, referenced_column_name
FROM information_schema.key_column_usage
WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL
ORDER BY table_name, column_name;

-- ---------------------------------------------------------------- E. ROLLBACK (bila perlu; index bantu yang dibuat otomatis tetap ada dan tidak merugikan)
-- ALTER TABLE `user_groups` DROP FOREIGN KEY `fk_user_groups_id_user`, DROP FOREIGN KEY `fk_user_groups_id_group`;
-- ALTER TABLE `ms_user_karyawan` DROP FOREIGN KEY `fk_ms_user_karyawan_id_group`, DROP FOREIGN KEY `fk_ms_user_karyawan_id_user`;
-- ALTER TABLE `ms_menu_aksi` DROP FOREIGN KEY `fk_ms_menu_aksi_id_menu`;
-- ALTER TABLE `ms_group_akses` DROP FOREIGN KEY `fk_ms_group_akses_id_group`, DROP FOREIGN KEY `fk_ms_group_akses_id_menu`;
-- ALTER TABLE `ms_user_akses` DROP FOREIGN KEY `fk_ms_user_akses_id_user`, DROP FOREIGN KEY `fk_ms_user_akses_id_menu`;
-- ALTER TABLE `paket_produk` DROP FOREIGN KEY `fk_paket_produk_id_jenis_produk`, DROP FOREIGN KEY `fk_paket_produk_id_jenis_sertifikasi`, DROP FOREIGN KEY `fk_paket_produk_id_jenis_bidang`, DROP FOREIGN KEY `fk_paket_produk_id_varian_pelaksanaan`;
-- ALTER TABLE `paket_produk_lingkup` DROP FOREIGN KEY `fk_paket_produk_lingkup_id_paket_produk`;
-- ALTER TABLE `ms_rate` DROP FOREIGN KEY `fk_ms_rate_id_satuan`;
-- ALTER TABLE `ms_template_konfirmasi` DROP FOREIGN KEY `fk_ms_template_konfirmasi_id_jenis_produk`;
-- ALTER TABLE `ms_trainer` DROP FOREIGN KEY `fk_ms_trainer_id_user`;
-- ALTER TABLE `ms_trainer_lampiran` DROP FOREIGN KEY `fk_ms_trainer_lampiran_id_trainer`;
-- ALTER TABLE `ms_trainer_pelatihan` DROP FOREIGN KEY `fk_ms_trainer_pelatihan_id_trainer`;
-- ALTER TABLE `ms_trainer_pengalaman_kerja` DROP FOREIGN KEY `fk_ms_trainer_pengalaman_kerja_id_trainer`;
-- ALTER TABLE `ms_trainer_pengalaman_mengajar` DROP FOREIGN KEY `fk_ms_trainer_pengalaman_mengajar_id_trainer`;
-- ALTER TABLE `ms_peserta` DROP FOREIGN KEY `fk_ms_peserta_id_jenis_bidang`, DROP FOREIGN KEY `fk_ms_peserta_id_customer`;
-- ALTER TABLE `master_program` DROP FOREIGN KEY `fk_master_program_id_paket_produk`;
-- ALTER TABLE `master_program_biaya` DROP FOREIGN KEY `fk_master_program_biaya_id_master_program`, DROP FOREIGN KEY `fk_master_program_biaya_id_rate`, DROP FOREIGN KEY `fk_master_program_biaya_id_satuan`;
-- ALTER TABLE `penjualan_program` DROP FOREIGN KEY `fk_penjualan_program_id_master_program`, DROP FOREIGN KEY `fk_penjualan_program_id_customer`, DROP FOREIGN KEY `fk_penjualan_program_id_trainer`, DROP FOREIGN KEY `fk_penjualan_program_id_asisten`;
-- ALTER TABLE `penjualan_program_master` DROP FOREIGN KEY `fk_penjualan_program_master_id_penjualan`, DROP FOREIGN KEY `fk_penjualan_program_master_id_master_program`, DROP FOREIGN KEY `fk_penjualan_program_master_id_trainer`, DROP FOREIGN KEY `fk_penjualan_program_master_id_asisten`;
-- ALTER TABLE `penjualan_program_biaya` DROP FOREIGN KEY `fk_penjualan_program_biaya_id_penjualan`, DROP FOREIGN KEY `fk_penjualan_program_biaya_id_rate`, DROP FOREIGN KEY `fk_penjualan_program_biaya_id_satuan`, DROP FOREIGN KEY `fk_penjualan_program_biaya_id_penjualan_master`;
-- ALTER TABLE `penjualan_program_reschedule` DROP FOREIGN KEY `fk_penjualan_program_reschedule_id_penjualan`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_id_trainer_lama`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_id_trainer_baru`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_id_asisten_lama`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_id_asisten_baru`;
-- ALTER TABLE `penjualan_program_reschedule_detail` DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_reschedule`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_penjualan_master`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_master_program`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_trainer_lama`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_trainer_baru`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_asisten_lama`, DROP FOREIGN KEY `fk_penjualan_program_reschedule_detail_id_asisten_baru`;
-- ALTER TABLE `quotation` DROP FOREIGN KEY `fk_quotation_id_penjualan`, DROP FOREIGN KEY `fk_quotation_id_sales`, DROP FOREIGN KEY `fk_quotation_id_customer`, DROP FOREIGN KEY `fk_quotation_id_template_konfirmasi`;
-- ALTER TABLE `quotation_termin` DROP FOREIGN KEY `fk_quotation_termin_id_quotation`;
-- ALTER TABLE `quotation_dokumen` DROP FOREIGN KEY `fk_quotation_dokumen_id_quotation`;
-- ALTER TABLE `quotation_keterangan` DROP FOREIGN KEY `fk_quotation_keterangan_id_quotation`, DROP FOREIGN KEY `fk_quotation_keterangan_id_template_keterangan`;
-- ALTER TABLE `quotation_konfirmasi_company` DROP FOREIGN KEY `fk_quotation_konfirmasi_company_id_quotation`;
-- ALTER TABLE `quotation_peserta` DROP FOREIGN KEY `fk_quotation_peserta_id_quotation`, DROP FOREIGN KEY `fk_quotation_peserta_id_peserta`;
-- ALTER TABLE `quotation_peserta_konfirmasi_ulang` DROP FOREIGN KEY `fk_quotation_peserta_konfirmasi_ulang_id_quotation_peserta`;
-- ALTER TABLE `quotation_peserta_surat_riwayat` DROP FOREIGN KEY `fk_quotation_peserta_surat_riwayat_id_quotation_peserta`;
-- ALTER TABLE `quotation_revisi` DROP FOREIGN KEY `fk_quotation_revisi_id_quotation`;
-- ALTER TABLE `sales_order` DROP FOREIGN KEY `fk_sales_order_id_quotation`, DROP FOREIGN KEY `fk_sales_order_id_penjualan`, DROP FOREIGN KEY `fk_sales_order_digantikan_oleh`;
-- ALTER TABLE `surat_kerja_trainer` DROP FOREIGN KEY `fk_surat_kerja_trainer_id_penjualan`, DROP FOREIGN KEY `fk_surat_kerja_trainer_id_trainer`, DROP FOREIGN KEY `fk_surat_kerja_trainer_id_asisten`, DROP FOREIGN KEY `fk_surat_kerja_trainer_id_reschedule`;
-- ALTER TABLE `sales_order_refund` DROP FOREIGN KEY `fk_sales_order_refund_id_quotation_peserta`;
-- ALTER TABLE `sales_order_refund_riwayat` DROP FOREIGN KEY `fk_sales_order_refund_riwayat_id_refund`;
-- ALTER TABLE `invoice` DROP FOREIGN KEY `fk_invoice_id_quotation`, DROP FOREIGN KEY `fk_invoice_id_penjualan`;
-- ALTER TABLE `invoice_peserta` DROP FOREIGN KEY `fk_invoice_peserta_id_quotation_peserta`;
