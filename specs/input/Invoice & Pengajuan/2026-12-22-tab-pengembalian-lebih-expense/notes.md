# Tab Pengembalian Kasbon dan Lebih Expense di Input Expense

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** tab penyelesaian selisih kasbon, mengacu ke Sendigs

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-preview-jurnal-form-expense`.

| # | Kutipan pengguna |
|---|---|
| ESP-10 | "di sendigs juga ada tab untuk Pengembalian Kasbon dan Lebih Kasbon" |
| ESP-11 | "Tambahkan" (jawaban atas usulan: kedua tab di Tahap 1 untuk Kasbon PR, alur pengembalian seperti Sendigs, verifikasi di menu Approval yang sudah ada, Lebih Expense hanya memantau Request Payment) |

## Extracted

- `[ESP-10]`, `[ESP-11]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-21 sampai ESP-FR-24; mockup `ui-mockup/produk-to-be/mod-expense-non-op.js` dan `mod-pengajuan-biaya.js`
- Nama tab di Sendigs: **Pengembalian Kasbon** (lebih kasbon) dan **Lebih Expense (Reimburse ke Karyawan)**
- Acuan Sendigs `[RE-E]`: `sendigs_finance/application/modules/expense`, `views/index.php`, `views/form_pengembalian.php`, `controllers/Expense.php` (`saveReturnEvidenceWithFiles`, `verifikasi_pengembalian_approve`, `verifikasi_pengembalian_reject`, `get_dat_lebih_expense`)
