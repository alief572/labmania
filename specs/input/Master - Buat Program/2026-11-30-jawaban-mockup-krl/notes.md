# Jawaban: keputusan Request Labmania no 1, 3, 9, 11 dikerjakan di mockup

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[JMK]`
- **Menegaskan:** `input/Master - Buat Program/2026-11-30-keputusan-request-labmania/` `[KRL-1]`, `[KRL-3]`, `[KRL-9]`, `[KRL-11]`

## Verbatim

Atas penjelasan analis tentang keempat keputusan dan perubahan mockup-nya:

> 1. iya begitu, kalo quotation sudah terbentuk baru reschedule dan ada alasan beserta evidence
> 2. iya begitu sampai hari H masih bisa buat quotation dan link masih terbuka
> 3. mau bisa begitu
> 4. iya mau
>
> tolong kerjain ya, kalo ada yang mau ditanya sebelum dikerjakan boleh

## Catatan penafsiran

1. `[KRL-1]` ditegaskan: sebelum ada quotation = **Ubah jadwal** langsung; setelah quotation terbentuk = **Reschedule** dengan alasan dan evidence wajib.
2. **Baru:** quotation masih dapat **dibuat sampai hari H** (tanggal mulai acara). Sesudah hari H, quotation baru tidak dapat dibuat. Link tetap terbuka sampai hari H (`[KRL-3]`).
3. `[KRL-9]` dan `[KRL-11]` disetujui untuk mockup apa adanya.

## Extracted

- `docs-to-be/fr-nfr-quotation.md` (draf 1za): QTN-FR-03 (batas buat quotation hari H)
- Mockup `ui-mockup/produk-to-be/`: `mod-program.js` (Ubah jadwal, Reschedule hanya bila ada quotation), `mod-quotation.js` (link, konfirmasi ulang, Deal ulang, dan buat quotation sampai hari H; + Company baru; tanda tangan di PDF Penawaran), `konfirmasi.html` (terbuka sampai hari H), `mod-master-data.js` (upload tanda tangan di Master User), `main.js`, `style.css`, data uji `mod-uji-kasus.js`
- `pm/test-case-mockup-labmania_13-11-2026.xlsx`: TC-QT-07, TC-RS-09, TC-RS-14, TC-MM-13 disesuaikan ke hari H
