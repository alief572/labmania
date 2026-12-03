# Wajib isi: link konfirmasi semua wajib; Master Peserta & Company wajib Nama + Alamat

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[MWN]`
- **Menggantikan:**
  - `[TB-4]` "Nama Lengkap selalu wajib" (isian lain opsional) di link Konfirmasi Kehadiran, dan "Nama wajib, kolom lain opsional" untuk daftar peserta B2B (`input/Master - Buat Program/2026-11-10-b2b-paket-25-konfirmasi-company/`)
  - `[KPG-2]` "semua field form Peserta wajib" (Master Peserta)
- **Menegaskan:** `[KRL-11]` Master Company wajib Nama + Alamat (`input/Master - Buat Program/2026-11-30-keputusan-request-labmania/`)

## Verbatim

> ada mau tambahan, di link konfirmasi semua item yang perlu diisi peserta wajib diisi ya, sedangkan di master peserta dan master company yang wajib diisi sementara adalah nama dan alamat, sisanya dibuat tentatif aja

## Catatan penafsiran

1. **Link Konfirmasi Kehadiran (Public):** semua isian data diri yang dipilih di template formulir wajib diisi. Persetujuan dan unggah surat sudah wajib sebelumnya. Catatan untuk Sales di konfirmasi ulang bukan data peserta, tetap opsional `[USULAN]`.
2. **Link B2B (PIC company):** data company & PIC sudah wajib; untuk setiap peserta, Nama dan **semua kolom yang dicentang Sales** (Jabatan, Email, Nomor WhatsApp, NIK) wajib diisi.
3. **"Sementara"** = keputusan berlaku sampai ada keputusan lain. **"Tentatif"** = boleh dikosongkan saat simpan, dilengkapi nanti.
4. **Master Peserta** belum punya field Alamat, sehingga ditambahkan field **Alamat** (kolom baru `ms_peserta.alamat`). Peserta dari Deal yang belum punya Alamat ditandai **Belum lengkap**. Alamat terisi dari isian link berkunci `alamat` (label template saat ini "Alamat Instansi") `[USULAN]`.
5. **Master Company:** wajib Nama Company + Alamat Lengkap; NPWP dan Perlakuan PPN tetap wajib sebelum invoice (IVC-FR-04, `[KRL-11]`), dan Add Invoicing menolak bila belum diisi.

## Extracted

- `docs-to-be/fr-nfr.md` (draf 1i): UC-07, UC-11, FR-16, FR-31
- `docs-to-be/fr-nfr-quotation.md` (draf 1z): QTN-FR-19, QTN-FR-25, QTN-FR-31, ringkasan
- Mockup `ui-mockup/produk-to-be/`: `konfirmasi.html`, `mod-master-data.js` (form Peserta & Company), `mod-quotation.js` (isian link, peserta Deal membawa Alamat), `mod-invoice.js` (tolak invoice tanpa NPWP / Perlakuan PPN)
- `docs-to-be/struktur-database-labmania.xlsx`: kolom `ms_peserta.alamat`
- `docs-to-be/alur-sistem-modul-action.xlsx`: baris Master Peserta, Master Company, halaman link
