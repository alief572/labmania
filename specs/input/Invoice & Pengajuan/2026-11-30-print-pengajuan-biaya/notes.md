# Print out pengajuan biaya yang sudah disetujui

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat
- **Contents:** pernyataan verbatim, tanpa file lampiran (belum ada format cetak dari klien)
- **Penanda sitasi:** `[PPB]`

## Verbatim

> ada tambahan di pengajuan biaya tolong yang sudah di approve bisa print out ya detal ada budget, sisa budget, aktual, nominal pengajuan dsbnya

## Catatan penafsiran

1. "Sudah di approve" = pengajuan Kasbon / Direct Payment berstatus **Waiting Payment** (disetujui) atau **Paid**. Waiting Approval, Ditolak, dan Batal tidak dapat dicetak.
2. **Format cetak adalah usulan analis**, karena klien belum memberi template. Kop dan kaki halaman mengikuti Penawaran dan Print Invoice agar dokumen seragam.
3. Isi cetak: data program (nomor, judul, customer, waktu, lokasi, Sales, Trainer), data pengajuan (nomor, tanggal, jenis, kategori, Request By, deskripsi, penyetuju dan waktu setuju, tanggal bayar bila Paid), rincian per item (budget item, aktual item di luar pengajuan ini, Qty, Price/Unit, nominal pengajuan, sisa item setelah pengajuan ini), posisi budget kategori (budget, aktual pengajuan lain, nominal pengajuan ini, sisa budget setelah pengajuan ini), rekening tujuan, terbilang, dan kolom tanda tangan (pengaju, Manajemen, Finance). "dsbnya" diisi analis dengan butir-butir tersebut.
4. Angka budget dihitung **pada tanggal cetak** `[USULAN]`, sehingga cetak ulang dapat menampilkan aktual yang berbeda bila sudah ada pengajuan lain. Alternatifnya, angka dibekukan saat disetujui. Ditanyakan di Q-PB-18.
5. Yang boleh mencetak: siapa pun yang boleh melihat pengajuan itu (tim program, Superadmin, Admin) `[USULAN]`. Setiap cetak dicatat di Activity Log.
6. Overbudget tidak ikut dicetak karena tidak disebut `[USULAN]`.

## Extracted

- PB-FR-24, PB-NFR-09, UC-78, Q-PB-18 -> docs/fr-nfr-pengajuan-biaya.md (draf 4b)
- Mockup Pengajuan Biaya (`ui-mockup/produk/` dan `ui-mockup/produk-to-be/`): aksi Print Pengajuan
- `docs-to-be/alur-sistem-modul-action.xlsx`: action Print Pengajuan dan baris Perpindahan Proses
