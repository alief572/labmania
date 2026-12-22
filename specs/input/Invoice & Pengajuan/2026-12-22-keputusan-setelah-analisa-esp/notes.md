# Keputusan setelah analisa Expense Report satu pintu

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** persetujuan perbaikan spec dan mockup ESP, serta empat keputusan dari sesi analisa sebelumnya yang belum tercatat di spec

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-verifikasi-nominal-beda`.

## Kutipan

| # | Kutipan pengguna |
|---|---|
| ESP-14 | "boleh, update spec dan mockupnya dulu, kode jangan disentuh" |

`[ESP-14]` menjawab pertanyaan analis: memperbarui spec dan mockup ESP dengan isian rekening dipertahankan, Superadmin boleh memverifikasi laporan sendiri, keterangan 300 karakter, bank dari Master Bank, dan akun kredit jurnal pengembalian mengikuti akun yang didebit saat kasbon dibayar (`kasbon_pr.coa`, atau `1103-01-14` bila kosong).

## Keputusan dari sesi analisa sebelumnya

Ditulis ulang dari catatan kerja analis. **Bukan kutipan kata per kata.** Saat diucapkan, pengguna meminta keputusan ini belum dijalankan; `[ESP-14]` mengizinkan penulisannya ke spec dan mockup.

| # | Keputusan |
|---|---|
| ESP-15 | Bank pengembalian diambil dari Master Bank (`ms_bank.coa_bank`) |
| ESP-16 | Jurnal pengembalian mengkredit akun yang didebit saat kasbon dibayar |
| ESP-17 | Keterangan per item laporan program maksimal 300 karakter, kolom TEXT |
| ESP-18 | Verifikasi pengembalian laporan sendiri boleh khusus "user admin" (dibaca analis sebagai Superadmin, grup id 1) |

## Extracted

- `[ESP-14]` -> isian rekening: `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-25; mockup `ui-mockup/produk-to-be/mod-expense-non-op.js`
- `[ESP-15]`, `[ESP-16]` -> ESP-FR-22; mockup `mod-expense-non-op.js`, `mod-pengajuan-biaya.js`
- `[ESP-17]` -> ESP-FR-26; `docs-to-be/fr-nfr-expense-report.md` ER-FR-04; mockup `mod-pengajuan-biaya.js`
- `[ESP-18]` -> ESP-FR-23; mockup `mod-pengajuan-biaya.js`
