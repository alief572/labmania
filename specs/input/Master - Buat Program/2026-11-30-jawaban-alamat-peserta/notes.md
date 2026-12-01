# Jawaban: alamat peserta satu saja; peserta di bawah Company tanpa alamat

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[JAP]`
- **Menjawab:** dua pertanyaan analis setelah `input/Master - Buat Program/2026-11-30-wajib-link-master-peserta-company/` `[MWN]`: (1) isian link "Alamat Instansi" dipakai sebagai alamat peserta, perlu isian alamat peserta tersendiri? (2) peserta B2B tidak punya alamat dari link; pakai alamat company?

## Verbatim

> perlu aku cek:
> 1. Alamat 1 aja entah instansi atau rumah, bebas
> 2. Tidak usah ada alamat, karena kalo under company maka data company aja

## Catatan penafsiran

1. Peserta punya **satu field Alamat**, isinya bebas: alamat instansi atau rumah. Isian link (template formulir) berlabel **"Alamat"**, bukan "Alamat Instansi".
2. Peserta **di bawah Company** (Company dipilih di Master Peserta, termasuk peserta B2B dan quotation ke Company yang masuk saat Deal) **tidak punya alamat**: field Alamat disembunyikan, tidak wajib, tidak dihitung Belum lengkap, dan alamat yang dipakai adalah data Company. Alamat tetap wajib untuk peserta personal.

## Extracted

- `docs-to-be/fr-nfr.md` (draf 1j): UC-07, FR-16, FR-51
- Mockup `ui-mockup/produk-to-be/`: `mod-master-data.js` (form Peserta, label isian template), `mod-quotation.js` (peserta Deal di bawah Company tanpa alamat), data contoh `core.js` dan `mod-uji-kasus.js`
