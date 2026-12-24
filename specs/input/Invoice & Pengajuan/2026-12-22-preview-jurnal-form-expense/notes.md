# Preview jurnal di bawah form expense

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** preview jurnal pada form input expense, mengacu ke Sendigs

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-form-expense-report-ui-sama`.

| # | Kutipan pengguna |
|---|---|
| ESP-8 | "bukan nya kalo di sendigs, ketika user input expense itu ada preview jurnal nya ya dibawah ?" |
| ESP-9 | "Tambahkan" (jawaban atas usulan preview jurnal di mockup dan dokumen FR) |

## Extracted

- `[ESP-8]`, `[ESP-9]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-17 sampai ESP-FR-20; mockup `ui-mockup/produk-to-be/mod-expense-non-op.js`
- Acuan Sendigs `[RE-E]`: `sendigs_finance/application/modules/expense`, `views/form_report.php` (Daftar Jurnal Expense & Pertanggungjawaban Kasbon), `views/form.php` (Daftar Alokasi Akun Pembebanan), `controllers/Expense.php` `set_jurnal_expense`
