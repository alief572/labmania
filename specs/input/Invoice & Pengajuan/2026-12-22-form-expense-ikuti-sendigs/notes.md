# Form expense disamakan dengan Sendigs

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** form expense masih beda dari Sendigs; permintaan memperbarui mockup

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-keputusan-setelah-analisa-esp`.

## Kutipan

| # | Kutipan pengguna |
|---|---|
| ESP-19 | "coba check lagi untuk konsep di folder specs terkait modul expense, masih belum sama dengan punya sendigs" |
| ESP-20 | "tapi untuk tab Kasbon PR dan Pengajuan Biaya tetap ada ya" |
| ESP-21 | "Kerjakan mockupnya" |

`[ESP-21]` menjawab penjelasan analis: mockup form Kasbon PR dan Direct Expense mendapat Kena PPh per item, PPN, PPh 21/23, dan ringkasan seperti Sendigs; form Pengajuan Biaya tidak mendapat PPN/PPh. Kode aplikasi tidak diubah.

## Acuan yang dibaca

Aplikasi `sendigs_finance` (SENDIGS SS), dilihat di browser dan kodenya: `application/modules/expense/views/form_report.php`, `form.php`, `tax_rows.php`, `libraries/Expense_tax.php`, `controllers/Expense.php` (preview dan posting jurnal expense). Folder `sendigs_ss` yang disebut pengguna tidak ada di mesin kerja.

## Extracted

- `[ESP-19]`, `[ESP-21]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-27 sampai ESP-FR-31; mockup `ui-mockup/produk-to-be/mod-expense-non-op.js`
- `[ESP-20]` -> ESP-FR-01 tidak berubah
