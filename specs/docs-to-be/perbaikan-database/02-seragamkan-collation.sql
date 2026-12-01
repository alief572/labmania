-- =====================================================================
-- 02 - Seragamkan charset & collation ke utf8mb4_unicode_ci (temuan Review no. 4)
-- Labmania, disusun 24-11-2026 dari dump skema + migrasi branch refactor/laravel-root.
-- JALANKAN DI DATABASE TEST / SALINAN DULU (labmania_laravel_test), BUKAN db_labmania.
-- Backup dulu: mysqldump --single-transaction --routines <db> > backup.sql
-- Untuk production, IT sebaiknya menjadikan langkah PERBAIKAN sebagai migrasi Laravel
-- (AGENTS.md: perubahan skema lewat migrasi + update dump + ERD).
-- Urutan file: 01 -> 02 -> 03. File 04 hanya cek (aman dijalankan kapan saja).
-- =====================================================================

-- Standar: utf8mb4 + utf8mb4_unicode_ci (sama dengan config/database.php Laravel).
-- Dikonversi: 32 tabel. Dikecualikan: coa_master (milik GL aktif, MyISAM (AGENTS.md: jangan diubah dari Laravel)), ci_sessions (sisa CI3, tidak dipakai Laravel; dihapus saat cutover, tidak perlu dikonversi).
-- Catatan teknis:
--  * latin1 -> utf8mb4 mengubah isi teks; data CI3 yang dulu tersimpan "dobel encoding" bisa jadi karakter aneh. Cek A2 dulu.
--  * utf8mb4_0900_ai_ci (NO PAD) -> utf8mb4_unicode_ci (PAD SPACE): 'ABC' dan 'ABC ' dianggap sama, sehingga UNIQUE bisa bentrok. Cek A3 dulu.
--  * ALTER ... CONVERT mengunci tabel selama proses; jalankan di luar jam kerja.

-- ---------------------------------------------------------------- A. CEK
-- A1. Tabel yang belum standar
SELECT table_name, engine, table_collation
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND table_collation <> 'utf8mb4_unicode_ci'
ORDER BY table_collation, table_name;

-- A2. Teks non-ASCII di tabel latin1/utf8mb3 (periksa manual apakah tampil benar sebelum dikonversi)
SELECT * FROM (
  SELECT 'users' AS tabel, 'username' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `username` <> CONVERT(`username` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'email' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `email` <> CONVERT(`email` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'nm_lengkap' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `nm_lengkap` <> CONVERT(`nm_lengkap` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'alamat' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `alamat` <> CONVERT(`alamat` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'kota' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `kota` <> CONVERT(`kota` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'hp' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `hp` <> CONVERT(`hp` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'kdcab' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `kdcab` <> CONVERT(`kdcab` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'work_location' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `work_location` <> CONVERT(`work_location` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'group_id' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `group_id` <> CONVERT(`group_id` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'ip' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `ip` <> CONVERT(`ip` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'photo' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `photo` <> CONVERT(`photo` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'department_id' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `department_id` <> CONVERT(`department_id` USING ascii)
  UNION ALL SELECT 'users' AS tabel, 'employee_id' AS kolom, COUNT(*) AS baris_non_ascii FROM `users` WHERE `employee_id` <> CONVERT(`employee_id` USING ascii)
  UNION ALL SELECT 'groups' AS tabel, 'nm_group' AS kolom, COUNT(*) AS baris_non_ascii FROM `groups` WHERE `nm_group` <> CONVERT(`nm_group` USING ascii)
  UNION ALL SELECT 'groups' AS tabel, 'ket' AS kolom, COUNT(*) AS baris_non_ascii FROM `groups` WHERE `ket` <> CONVERT(`ket` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'nm_perusahaan' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `nm_perusahaan` <> CONVERT(`nm_perusahaan` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'alamat' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `alamat` <> CONVERT(`alamat` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'kota' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `kota` <> CONVERT(`kota` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'no_telp' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `no_telp` <> CONVERT(`no_telp` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'fax' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `fax` <> CONVERT(`fax` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'email' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `email` <> CONVERT(`email` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'website' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `website` <> CONVERT(`website` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'logo' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `logo` <> CONVERT(`logo` USING ascii)
  UNION ALL SELECT 'identitas' AS tabel, 'gambar' AS kolom, COUNT(*) AS baris_non_ascii FROM `identitas` WHERE `gambar` <> CONVERT(`gambar` USING ascii)
  UNION ALL SELECT 'ms_satuan' AS tabel, 'code' AS kolom, COUNT(*) AS baris_non_ascii FROM `ms_satuan` WHERE `code` <> CONVERT(`code` USING ascii)
  UNION ALL SELECT 'ms_satuan' AS tabel, 'nama' AS kolom, COUNT(*) AS baris_non_ascii FROM `ms_satuan` WHERE `nama` <> CONVERT(`nama` USING ascii)
  UNION ALL SELECT 'ms_satuan' AS tabel, 'created_by' AS kolom, COUNT(*) AS baris_non_ascii FROM `ms_satuan` WHERE `created_by` <> CONVERT(`created_by` USING ascii)
  UNION ALL SELECT 'ms_satuan' AS tabel, 'updated_by' AS kolom, COUNT(*) AS baris_non_ascii FROM `ms_satuan` WHERE `updated_by` <> CONVERT(`updated_by` USING ascii)
  UNION ALL SELECT 'ms_satuan' AS tabel, 'deleted_by' AS kolom, COUNT(*) AS baris_non_ascii FROM `ms_satuan` WHERE `deleted_by` <> CONVERT(`deleted_by` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_customer' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_customer` <> CONVERT(`id_customer` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_category_customer' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_category_customer` <> CONVERT(`id_category_customer` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'name_customer' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `name_customer` <> CONVERT(`name_customer` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'jenis_instansi' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `jenis_instansi` <> CONVERT(`jenis_instansi` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'telephone' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `telephone` <> CONVERT(`telephone` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'telephone_2' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `telephone_2` <> CONVERT(`telephone_2` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'fax' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `fax` <> CONVERT(`fax` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'email' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `email` <> CONVERT(`email` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_prov' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_prov` <> CONVERT(`id_prov` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_city' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_city` <> CONVERT(`id_city` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'provinsi' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `provinsi` <> CONVERT(`provinsi` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'kota' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `kota` <> CONVERT(`kota` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'address_office' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `address_office` <> CONVERT(`address_office` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'zip_code' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `zip_code` <> CONVERT(`zip_code` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_karyawan' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_karyawan` <> CONVERT(`id_karyawan` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'id_reference' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `id_reference` <> CONVERT(`id_reference` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'npwp' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `npwp` <> CONVERT(`npwp` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'vat_name' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `vat_name` <> CONVERT(`vat_name` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'npwp_address' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `npwp_address` <> CONVERT(`npwp_address` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'start_date' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `start_date` <> CONVERT(`start_date` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'receipt_time_1' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `receipt_time_1` <> CONVERT(`receipt_time_1` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'receipt_time_2' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `receipt_time_2` <> CONVERT(`receipt_time_2` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'reference' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `reference` <> CONVERT(`reference` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'credit_limit' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `credit_limit` <> CONVERT(`credit_limit` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'longitude' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `longitude` <> CONVERT(`longitude` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'latitude' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `latitude` <> CONVERT(`latitude` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'payment_req' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `payment_req` <> CONVERT(`payment_req` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'pic_finance' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `pic_finance` <> CONVERT(`pic_finance` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'day_invoice_receive' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `day_invoice_receive` <> CONVERT(`day_invoice_receive` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'invoice_address' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `invoice_address` <> CONVERT(`invoice_address` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'va_number' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `va_number` <> CONVERT(`va_number` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'payment_category' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `payment_category` <> CONVERT(`payment_category` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'payment_day' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `payment_day` <> CONVERT(`payment_day` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'remarks' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `remarks` <> CONVERT(`remarks` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'activation' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `activation` <> CONVERT(`activation` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'pic_name' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `pic_name` <> CONVERT(`pic_name` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'pic_jabatan' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `pic_jabatan` <> CONVERT(`pic_jabatan` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'pic_hp' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `pic_hp` <> CONVERT(`pic_hp` USING ascii)
  UNION ALL SELECT 'master_customer' AS tabel, 'pic_email' AS kolom, COUNT(*) AS baris_non_ascii FROM `master_customer` WHERE `pic_email` <> CONVERT(`pic_email` USING ascii)
) x WHERE baris_non_ascii > 0 ORDER BY tabel, kolom;

-- A3. Nilai UNIQUE yang akan bentrok setelah konversi (beda hanya spasi di belakang / huruf besar-kecil). Harus 0 baris.
SELECT 'ms_user_karyawan.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_user_karyawan` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_menu.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_menu` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_produk.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_jenis_produk` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_produk.uk_ms_jenis_produk_nama' AS kunci, UPPER(TRIM(`nama`)) , COUNT(*) AS jumlah FROM `ms_jenis_produk` GROUP BY UPPER(TRIM(`nama`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_sertifikasi.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_jenis_sertifikasi` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_sertifikasi.uk_ms_jenis_sertifikasi_nama' AS kunci, UPPER(TRIM(`nama`)) , COUNT(*) AS jumlah FROM `ms_jenis_sertifikasi` GROUP BY UPPER(TRIM(`nama`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_bidang.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_jenis_bidang` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_jenis_bidang.uk_ms_jenis_bidang_nama' AS kunci, UPPER(TRIM(`nama`)) , COUNT(*) AS jumlah FROM `ms_jenis_bidang` GROUP BY UPPER(TRIM(`nama`)) HAVING COUNT(*) > 1;
SELECT 'paket_produk.nomor' AS kunci, UPPER(TRIM(`nomor`)) , COUNT(*) AS jumlah FROM `paket_produk` GROUP BY UPPER(TRIM(`nomor`)) HAVING COUNT(*) > 1;
SELECT 'paket_produk.uk_paket_kombinasi_aktif' AS kunci, UPPER(TRIM(`kombinasi_aktif`)) , COUNT(*) AS jumlah FROM `paket_produk` GROUP BY UPPER(TRIM(`kombinasi_aktif`)) HAVING COUNT(*) > 1;
SELECT 'ms_rate.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_rate` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_template_keterangan.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_template_keterangan` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_template_konfirmasi.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_template_konfirmasi` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_trainer.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_trainer` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'ms_peserta.kode' AS kunci, UPPER(TRIM(`kode`)) , COUNT(*) AS jumlah FROM `ms_peserta` GROUP BY UPPER(TRIM(`kode`)) HAVING COUNT(*) > 1;
SELECT 'master_program.nomor' AS kunci, UPPER(TRIM(`nomor`)) , COUNT(*) AS jumlah FROM `master_program` GROUP BY UPPER(TRIM(`nomor`)) HAVING COUNT(*) > 1;
SELECT 'penjualan_program.nomor' AS kunci, UPPER(TRIM(`nomor`)) , COUNT(*) AS jumlah FROM `penjualan_program` GROUP BY UPPER(TRIM(`nomor`)) HAVING COUNT(*) > 1;
SELECT 'quotation.nomor' AS kunci, UPPER(TRIM(`nomor`)) , COUNT(*) AS jumlah FROM `quotation` GROUP BY UPPER(TRIM(`nomor`)) HAVING COUNT(*) > 1;
SELECT 'quotation.uk_quotation_link_token' AS kunci, UPPER(TRIM(`link_token`)) , COUNT(*) AS jumlah FROM `quotation` GROUP BY UPPER(TRIM(`link_token`)) HAVING COUNT(*) > 1;

-- ---------------------------------------------------------------- B. PERBAIKAN
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE `users` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari latin1
ALTER TABLE `groups` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb3
ALTER TABLE `user_groups` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari latin1
ALTER TABLE `ms_user_karyawan` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_menu` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_menu_aksi` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_group_akses` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_user_akses` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `logs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `identitas` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb3
ALTER TABLE `ms_jenis_produk` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_jenis_sertifikasi` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_jenis_bidang` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `paket_produk` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_rate` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_satuan` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari latin1
ALTER TABLE `ms_template_keterangan` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_template_konfirmasi` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_trainer` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_trainer_lampiran` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_trainer_pelatihan` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_trainer_pengalaman_kerja` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_trainer_pengalaman_mengajar` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `ms_peserta` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `master_customer` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari latin1
ALTER TABLE `master_program` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `master_program_biaya` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `penjualan_program` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `penjualan_program_biaya` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `quotation` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `quotation_keterangan` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci
ALTER TABLE `quotation_peserta` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- dari utf8mb4_0900_ai_ci

-- ---------------------------------------------------------------- C. VERIFIKASI (yang tersisa hanya tabel yang dikecualikan)
SELECT table_name, table_collation FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND table_collation <> 'utf8mb4_unicode_ci';
SELECT table_name, column_name, collation_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND collation_name IS NOT NULL AND collation_name <> 'utf8mb4_unicode_ci'
ORDER BY table_name, ordinal_position;

-- ---------------------------------------------------------------- D. ROLLBACK
-- Konversi charset tidak aman dibalik per perintah (data latin1 sudah diubah). Rollback = restore backup.
