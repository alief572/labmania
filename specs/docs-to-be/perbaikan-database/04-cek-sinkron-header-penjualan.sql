-- =====================================================================
-- 04 - Cek sinkron header penjualan_program vs penjualan_program_master (temuan Review no. 6)
-- Labmania, disusun 24-11-2026 dari dump skema + migrasi branch refactor/laravel-root.
-- JALANKAN DI DATABASE TEST / SALINAN DULU (labmania_laravel_test), BUKAN db_labmania.
-- Backup dulu: mysqldump --single-transaction --routines <db> > backup.sql
-- Untuk production, IT sebaiknya menjadikan langkah PERBAIKAN sebagai migrasi Laravel
-- (AGENTS.md: perubahan skema lewat migrasi + update dump + ERD).
-- Urutan file: 01 -> 02 -> 03. File 04 hanya cek (aman dijalankan kapan saja).
-- =====================================================================

-- Header penjualan_program menyimpan ringkasan dari baris penjualan_program_master (Sales::aggregate):
--   tgl_mulai = MIN(tgl_mulai), tgl_selesai = MAX(tgl_selesai), durasi_hari = selisih hari + 1,
--   jam_pembelajaran = SUM, harga_jual_peserta = SUM, target_profit = SUM,
--   id_master_program / id_trainer / id_asisten = milik baris urutan 1.
-- File ini hanya MEMBACA, kecuali bagian C yang dikomentari.

-- ---------------------------------------------------------------- A. Program yang header-nya tidak sama dengan detail (harus 0 baris)
SELECT p.id, p.nomor, p.status,
       p.tgl_mulai, m.mulai, p.tgl_selesai, m.selesai, p.durasi_hari, m.durasi,
       p.jam_pembelajaran, m.jp, p.harga_jual_peserta, m.harga, p.target_profit, m.tp,
       p.id_master_program, f.id_master_program AS master_1, p.id_trainer, f.id_trainer AS trainer_1, p.id_asisten, f.id_asisten AS asisten_1
FROM penjualan_program p
JOIN (SELECT id_penjualan, MIN(tgl_mulai) AS mulai, MAX(tgl_selesai) AS selesai,
             DATEDIFF(MAX(tgl_selesai), MIN(tgl_mulai)) + 1 AS durasi,
             NULLIF(SUM(COALESCE(jam_pembelajaran, 0)), 0) AS jp,
             SUM(harga_jual_peserta) AS harga, SUM(target_profit) AS tp
      FROM penjualan_program_master GROUP BY id_penjualan) m ON m.id_penjualan = p.id
JOIN penjualan_program_master f ON f.id_penjualan = p.id AND f.urutan = 1
WHERE NOT (p.tgl_mulai <=> m.mulai) OR NOT (p.tgl_selesai <=> m.selesai) OR NOT (p.durasi_hari <=> m.durasi)
   OR NOT (p.jam_pembelajaran <=> m.jp) OR p.harga_jual_peserta <> m.harga OR COALESCE(p.target_profit, 0) <> m.tp
   OR p.id_master_program <> f.id_master_program OR NOT (p.id_trainer <=> f.id_trainer) OR NOT (p.id_asisten <=> f.id_asisten);

-- ---------------------------------------------------------------- B. Data tidak lengkap (harus 0 baris)
-- B1. Penjualan Program tanpa baris master
SELECT p.id, p.nomor, p.status FROM penjualan_program p
WHERE NOT EXISTS (SELECT 1 FROM penjualan_program_master m WHERE m.id_penjualan = p.id);

-- B2. Urutan master tidak dimulai dari 1
SELECT id_penjualan, MIN(urutan) AS urutan_awal FROM penjualan_program_master GROUP BY id_penjualan HAVING MIN(urutan) <> 1;

-- B3. Item biaya yang belum terhubung ke Master Program, atau terhubung ke Master Program milik program lain
SELECT b.id, b.id_penjualan, b.id_penjualan_master, b.item
FROM penjualan_program_biaya b
LEFT JOIN penjualan_program_master m ON m.id = b.id_penjualan_master
WHERE b.id_penjualan_master IS NULL OR m.id IS NULL OR m.id_penjualan <> b.id_penjualan;

-- B4. Program gabungan (lebih dari 1 Master Program) - daftar untuk dicek manual di layar
SELECT p.id, p.nomor, p.status, COUNT(*) AS jumlah_master,
       GROUP_CONCAT(CONCAT(m.urutan, ': MP#', m.id_master_program, ' ', m.tgl_mulai, ' s.d. ', m.tgl_selesai, ' trainer#', m.id_trainer) ORDER BY m.urutan SEPARATOR ' | ') AS rincian
FROM penjualan_program p JOIN penjualan_program_master m ON m.id_penjualan = p.id
GROUP BY p.id, p.nomor, p.status HAVING COUNT(*) > 1;

-- ---------------------------------------------------------------- C. PERBAIKAN (hanya bila A ada isinya dan sudah dipastikan detail yang benar)
-- Program Closed / Batal sebaiknya tidak diubah; dokumen yang sudah terbit memakai snapshot.
-- UPDATE penjualan_program p
-- JOIN (SELECT id_penjualan, MIN(tgl_mulai) AS mulai, MAX(tgl_selesai) AS selesai,
--              DATEDIFF(MAX(tgl_selesai), MIN(tgl_mulai)) + 1 AS durasi,
--              NULLIF(SUM(COALESCE(jam_pembelajaran, 0)), 0) AS jp, SUM(harga_jual_peserta) AS harga, SUM(target_profit) AS tp
--       FROM penjualan_program_master GROUP BY id_penjualan) m ON m.id_penjualan = p.id
-- JOIN penjualan_program_master f ON f.id_penjualan = p.id AND f.urutan = 1
-- SET p.tgl_mulai = m.mulai, p.tgl_selesai = m.selesai, p.durasi_hari = m.durasi, p.jam_pembelajaran = m.jp,
--     p.harga_jual_peserta = m.harga, p.target_profit = m.tp, p.id_master_program = f.id_master_program,
--     p.id_trainer = f.id_trainer, p.id_asisten = f.id_asisten, p.updated_date = NOW()
-- WHERE p.closed_date IS NULL AND p.status <> 'batal'
--   AND p.id IN (/* isi id dari hasil bagian A */);
