# Program gratis (tanpa harga jual)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-30
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Penanda:** `[PGR]`

## Verbatim

Permintaan:

> ada banyak case dimana acara/program itu dieksekusi gratis, sehingga tidak ada harga jual. baiknya gimana ya? dari penjualan program ke quotation dan proses-proses selanjutnya

Analis mengusulkan centang **Program gratis** di Penjualan Program dan menanyakan lima hal:
1. gratis untuk semua peserta program atau sebagian peserta;
2. ada B2B yang gratis atau tidak;
3. perlu alasan atau tidak;
4. dokumen ke peserta;
5. sponsor.

Jawaban BA:

> 1. yang menentukan itu dari labmanianya, erp hanya menyediakan fitur aja ya
> 2. biasanya yang gratis itu yang public
> 3. boleh ada alasan
> 4. tetep ya dan ada tulisan aja
> 5. tidak ada istilah sponsor

## Keputusan

- `[PGR-1]` ERP menyediakan fitur **Program gratis**. Program mana yang gratis ditentukan Labmania.
- `[PGR-2]` Program gratis hanya untuk Penjualan Program **Public**.
- `[PGR-3]` Program gratis punya **alasan**.
- `[PGR-4]` Penawaran **tetap dicetak** dengan tulisan bahwa program tidak dipungut biaya.
- `[PGR-5]` Tidak ada sponsor. Program gratis tidak ditagihkan ke pihak mana pun.

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

- `[PGR-1]` Fitur berlaku untuk satu Penjualan Program, termasuk semua Master Program di dalamnya. Peserta yang digratiskan di program berbayar tidak termasuk fitur ini.
- **Penjualan Program:**
  - centang "Program ini gratis (tidak dipungut biaya)" di bagian 1, hanya untuk Public;
  - harga jual semua Master Program menjadi Rp0 dan terkunci; target profit tidak dipakai;
  - centang dilepas: harga kembali ke harga Master Program;
  - alasan wajib diisi, teks bebas, maksimal 150 karakter;
  - costing tetap diisi;
  - Simulasi Hasil dan Summary Nilai Program menampilkan biaya tetap, biaya per peserta, dan total biaya program, tanpa BEP dan profit;
  - peringatan rugi dan BEP tidak tampil saat Finalkan.
- **Quotation:**
  - tetap dibuat untuk mendaftarkan peserta (kuota, link Konfirmasi Kehadiran, Deal);
  - bagian Harga hanya berisi catatan program gratis dan Grand total "Gratis";
  - diskon, PPN, biaya lain-lain, dan cara pembayaran tidak tampil dan disimpan nol / Full payment;
  - dokumen customer tetap wajib saat Deal, misalnya Penawaran yang ditandatangani.
- **Penawaran (`[PGR-4]`):**
  - kolom Harga dan Total Harga tertulis "Gratis";
  - kotak Total tertulis "Gratis";
  - di bawah Total: "Program ini tidak dipungut biaya. Tidak ada tagihan dan tidak ada pembayaran untuk peserta.";
  - baris Pembayaran tidak tampil;
  - Syarat & Ketentuan tetap ikut dicetak.
- **Sales Order:**
  - tetap terbit saat Deal, sebagai konfirmasi pesanan dan dasar Surat Tugas;
  - status "Tanpa invoice (gratis)";
  - tidak ada aksi Siap dibuatkan invoice;
  - cetak SO tertulis "Gratis".
- **Invoice:**
  - quotation program gratis tidak masuk tab Uninvoiced dan tidak pernah dibuatkan invoice;
  - status tagihannya "Tanpa invoice (gratis)".
- **Manage Peserta:**
  - kolom Invoice peserta tertulis "Gratis";
  - Close Program tidak menunggu invoice; syarat lain tetap berlaku (acara selesai, kasbon dan pengajuan biaya).
- **Reschedule:** tidak ada refund karena tidak ada pembayaran; peserta yang tidak ikut menjadi Batal.
- **Report Profit Loss:**
  - pendapatan plan dan aktual Rp0;
  - peserta aktual = peserta Deal;
  - profit = minus total biaya;
  - program diberi label Gratis beserta alasannya, margin tidak dihitung;
  - ringkasan menghitung program gratis terpisah dari untung / rugi.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program` | `is_gratis` TINYINT(1) NOT NULL DEFAULT 0 | `[PGR-1]` 1 = program gratis; hanya boleh 1 bila `jenis` = public |
| `penjualan_program` | `alasan_gratis` VARCHAR(150) NULL | `[PGR-3]` wajib diisi bila `is_gratis` = 1 |

## Mockup

`ui-mockup/produk-to-be/`:
- `mod-program.js`: centang, alasan, harga terkunci, simulasi biaya, validasi, daftar.
- `main.js`: centang.
- `mod-quotation.js`: nilai Rp0, form, detail, daftar, Penawaran.
- `mod-sales-order.js`: status, detail, cetak SO.
- `mod-invoice.js`: status tagihan.
- `mod-manage-peserta.js`: syarat Close dan kolom Invoice.
- `mod-report.js`: Profit Loss.
- `style.css`: label Gratis.
- `mod-uji-kasus.js`: data uji Aula Labmania Bekasi dan Gedung Serbaguna Bekasi.
