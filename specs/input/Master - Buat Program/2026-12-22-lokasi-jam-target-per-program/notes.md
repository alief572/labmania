# Lokasi, jam, dan target peserta per Master Program

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-22
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:** jawaban atas dua pertanyaan analis setelah BA menjelaskan pola event (`input/Master - Buat Program/2026-12-22-sertifikat-disediakan-semua-program/` `[SDS-2]`): (1) lokasi dan jam dibuat per Master Program? (2) target peserta per Master Program (opsi A untuk biaya variabel dan Report Profit Loss)? Menjawab butir `[DCQ-5]` dan `[DCQ-6]` di `input/Master - Buat Program/2026-12-22-dampak-cakupan-quotation/`.
- **Penanda:** `[LTP]`

## Verbatim

> yang perlu aku konfirmasi:
> 1. Lokasi dan jam dibuat per master program, tapi ada fitur ceklis apabila semua program di lokasi dan jam yang sama
> 2. iya per master program. nanti ada summary nya untuk gabungan gitu biar lengkap sekalian

## Keputusan

1. `[LTP-1]` **Lokasi dan waktu (jam) per Master Program**, dengan centang **"Semua Master Program di lokasi dan waktu yang sama"** untuk event yang lokasinya dan jamnya sama.
2. `[LTP-2]` **Target peserta per Master Program**, dengan **summary gabungan**. Sekaligus menjawab `[DCQ-5]` (biaya variabel) dan `[DCQ-6]` (Report Profit Loss) dengan opsi A: perhitungan memakai target setiap Master Program.

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

- `[LTP-1]` Centang aktif secara default. Data lama dianggap sama semua. Bila centang dihapus, lokasi dan waktu diisi per Master Program di bagian 1 (mengikuti Master Program yang tampil). Lokasi dan waktu program menjadi gabungan berbeda yang dipisah " / ".
- `[LTP-1]` Yang memakai lokasi dan waktu per Master Program: Penawaran Per program dan rincian "Terdiri dari", link Konfirmasi Kehadiran, sertifikat, dan baris jadwal di Surat Tugas. Dokumen lain memakai lokasi gabungan, sesuai `[DCQ-3]`.
- `[LTP-2]` Target Master Program = jumlah peserta yang mengikuti Master Program itu: peserta Paket event dihitung di setiap Master Program, peserta Per program hanya di program pilihannya.
- `[LTP-2]` Rencana gabungan:
  - pendapatan = jumlah (target × harga) setiap Master Program;
  - biaya variable = jumlah (target × biaya per peserta) setiap Master Program;
  - fixed cost tetap dijumlah.
  
  Bila semua target sama, hasilnya sama dengan hitungan sebelumnya. Target program (satu angka) = target terbesar.
- `[LTP-2]` BEP gabungan (`[DCQ-4]`): lewat BEP bila margin (harga − biaya variable per peserta) dari peserta Deal setiap Master Program sudah menutup fixed cost. Bila belum, ditampilkan kekurangan margin dalam rupiah. Simulasi di Summary Nilai Program menaikkan atau menurunkan peserta semua Master Program sebanding targetnya.
- `[LTP-2]` Peserta Deal dan target tampil per Master Program di daftar Penjualan Program, Quotation, dan Manage Peserta. Kuota quotation dibandingkan dengan sisa target Master Program yang dicakup.
- `[LTP-2]` Budget Pengajuan Biaya: item milik Master Program memakai target dan durasi Master Program itu.
- `[LTP-2]` Report Profit Loss: peserta plan dan aktual dihitung per Master Program (kursi program), dan selisih pendapatan karena peserta = jumlah (selisih peserta × harga) setiap Master Program.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program` | `lokasi_sama` TINYINT(1) NOT NULL DEFAULT 1 | `[LTP-1]` 1 = lokasi dan waktu program berlaku untuk semua Master Program |
| `penjualan_program_master` | `lokasi` VARCHAR(150) NULL, `waktu` VARCHAR(50) NULL | `[LTP-1]` diisi bila `lokasi_sama` = 0 |
| `penjualan_program_master` | `target_peserta` INT UNSIGNED NOT NULL | `[LTP-2]` target peserta Master Program |

## Mockup

`ui-mockup/produk-to-be/`:
- `core.js`: `mpTarget`, `calc` gabungan.
- `mod-program.js`: centang, isian lokasi, waktu, dan target per Master Program, Summary Nilai Program.
- `main.js`: centang.
- `mod-quotation.js`: deal per Master Program, BEP gabungan, kuota, Penawaran, link.
- `mod-pengajuan-biaya.js`: budget per Master Program.
- `mod-report.js`: Profit Loss per Master Program.
- `mod-manage-peserta.js`: target, deal, dan lokasi sertifikat.
- `mod-sales-order.js`: Surat Tugas.
- `mod-activity-log.js`: label.
- `mod-uji-kasus.js`: data uji Hotel Ibis Bekasi.
