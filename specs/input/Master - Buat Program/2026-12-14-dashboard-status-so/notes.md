# Dashboard: status Sales Order ikut tampil (Siap Invoice)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-14
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa file lampiran
- **Supersedes:** —
- **Penanda:** `[DSS]` (lanjutan `2026-12-14-dashboard-so-per-sales/` `[DSO]`)

## Verbatim

> Dashboard belum diperbarui secara otomatis ketika terdapat perubahan status Sales Order menjadi Siap Invoice, sehingga data yang ditampilkan belum mencerminkan kondisi terbaru

## Catatan penafsiran

- Angka Dashboard sudah dihitung ulang setiap kali halaman dibuka, tetapi kartu **Total Sales Order** hanya menampilkan jumlah SO. Jumlah itu tidak berubah saat SO ditandai Siap Invoice, sehingga perubahan status tidak terlihat.
- Perbaikan: sub teks kartu menampilkan jumlah SO per status (Belum siap invoice · Siap invoice · Invoiced), dan rincian per sales punya kolom per status. Status yang dipakai sama dengan status tampil di menu Sales Order (Invoiced diturunkan dari invoice) `[USULAN]`.
- Aplikasi: Dashboard membaca data terbaru setiap dibuka atau dimuat ulang; tanpa cache angka `[USULAN]`.

## Extracted

- FR-41 -> docs-to-be/fr-nfr.md (to be draf 1l)
- Mockup -> ui-mockup/produk-to-be/mod-dashboard.js
