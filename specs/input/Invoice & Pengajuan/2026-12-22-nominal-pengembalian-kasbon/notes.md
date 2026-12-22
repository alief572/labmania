# Nominal transfer pengembalian Kasbon PR

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** jawaban Q-ESP-08

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-tab-pengembalian-lebih-expense`.

| # | Kutipan pengguna |
|---|---|
| ESP-12 | "Bisa diisi sendiri" (jawaban atas pertanyaan: setuju nominalnya dikunci?) |

## Extracted

- `[ESP-12]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-22, ESP-FR-23, Q-ESP-08 (terjawab), Q-ESP-09
- Acuan Sendigs `[RE-E]`: `controllers/Expense.php` `saveReturnEvidenceWithFiles` (nominal harus lebih dari 0), `verifikasi_pengembalian_approve` (jurnal memakai nominal yang diisi), `views/verifikasi_pengembalian_detail.php` (checklist nominal)
