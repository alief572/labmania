-- =====================================================================
-- 01 - Primary key master_customer (temuan Review no. 5)
-- Labmania, disusun 24-11-2026 dari dump skema + migrasi branch refactor/laravel-root.
-- JALANKAN DI DATABASE TEST / SALINAN DULU (labmania_laravel_test), BUKAN db_labmania.
-- Backup dulu: mysqldump --single-transaction --routines <db> > backup.sql
-- Untuk production, IT sebaiknya menjadikan langkah PERBAIKAN sebagai migrasi Laravel
-- (AGENTS.md: perubahan skema lewat migrasi + update dump + ERD).
-- Urutan file: 01 -> 02 -> 03. File 04 hanya cek (aman dijalankan kapan saja).
-- =====================================================================

-- Masalah: master_customer tidak punya primary key. id_customer varchar(20), boleh NULL, tanpa index,
-- padahal dipakai penjualan_program.id_customer, quotation.id_customer, ms_peserta.id_customer.

-- ---------------------------------------------------------------- A. CEK (harus 0 baris / 0)
-- A1. Jumlah company dan id kosong
SELECT COUNT(*) AS total_company,
       SUM(id_customer IS NULL OR TRIM(id_customer) = '') AS id_kosong
FROM master_customer;

-- A2. id_customer dobel (persis sama)
SELECT id_customer, COUNT(*) AS jumlah, GROUP_CONCAT(name_customer SEPARATOR ' | ') AS nama
FROM master_customer
GROUP BY id_customer
HAVING COUNT(*) > 1;

-- A3. id_customer yang hanya beda spasi / huruf besar-kecil (akan bentrok setelah PK + collation baru)
SELECT UPPER(TRIM(id_customer)) AS id_normal, COUNT(*) AS jumlah, GROUP_CONCAT(id_customer SEPARATOR ' | ') AS variasi
FROM master_customer
GROUP BY UPPER(TRIM(id_customer))
HAVING COUNT(*) > 1;

-- Bila A1/A2/A3 ada isinya: putuskan dulu bersama Labmania company mana yang dipakai,
-- pindahkan acuan di penjualan_program / quotation / ms_peserta, baru hapus / ganti id yang dobel.
-- Contoh (sesuaikan id):
-- UPDATE penjualan_program SET id_customer = 'CMP-0001' WHERE id_customer = 'CMP-0001 ';
-- UPDATE quotation         SET id_customer = 'CMP-0001' WHERE id_customer = 'CMP-0001 ';
-- UPDATE ms_peserta        SET id_customer = 'CMP-0001' WHERE id_customer = 'CMP-0001 ';

-- ---------------------------------------------------------------- B. PERBAIKAN
ALTER TABLE master_customer
  MODIFY id_customer varchar(20) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL,
  ADD PRIMARY KEY (id_customer);

-- ---------------------------------------------------------------- C. VERIFIKASI
SHOW KEYS FROM master_customer WHERE Key_name = 'PRIMARY';

-- ---------------------------------------------------------------- D. ROLLBACK (bila perlu)
-- ALTER TABLE master_customer DROP PRIMARY KEY,
--   MODIFY id_customer varchar(20) CHARACTER SET latin1 COLLATE latin1_swedish_ci NULL;
