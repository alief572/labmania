# Surat Konfirmasi mengikuti lokasi Penjualan Program

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-22
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:** lanjutan `input/Master - Buat Program/2026-12-22-lokasi-jam-target-per-program/` `[LTP]`. Analis melaporkan Surat Konfirmasi quotation Per program masih memakai lokasi gabungan.
- **Penanda:** `[KLP]`

## Verbatim

> mungkin yang surat konfirmasi mengikuti ya, kalo emang quotationnya terdapat 1 event maka kan pastinya event ini terjadi di 1 lokasi yang sama, tetapi kalo memang bisa ada yang berbeda lokasi maka quotation kan mengikuti lokasi dari penjualan program gitu

## Keputusan

`[KLP-1]` Surat Konfirmasi mengikuti lokasi Penjualan Program:
- event di satu lokasi yang sama: memakai lokasi itu;
- lokasi berbeda per Master Program: quotation mengikuti lokasi Master Program di Penjualan Program.

## Penafsiran analis `[USULAN]`

- Quotation **Per program**: judul kegiatan, tanggal, durasi, waktu, dan lokasi = milik Master Program pilihan.
- Quotation **Paket event** dengan lokasi / waktu berbeda: waktu = gabungan jam ("08.00–12.00 WIB / 13.00–16.00 WIB"); lokasi menyebut setiap Master Program dengan lokasi dan jamnya ("Pelatihan …: Hotel Ibis Bekasi, 08.00–12.00 WIB; Sertifikasi …: Online (Zoom), 13.00–16.00 WIB").
- Quotation Paket event dengan lokasi sama dan program satu Master Program: tidak berubah.
- Berlaku untuk:
  - Surat Konfirmasi personal;
  - Surat Konfirmasi company (B2B);
  - kalimat pernyataan di link Konfirmasi Kehadiran;
  - kepala halaman link;
  - pratinjau pernyataan di form quotation.

## Mockup

- `ui-mockup/produk-to-be/mod-quotation.js`: `pjKonf`.
- `ui-mockup/produk-to-be/mod-master-data.js`: `kfVars` memakai judul Master Program pilihan.
