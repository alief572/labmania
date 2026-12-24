# Keputusan rencana implementasi form expense

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** jawaban atas pertanyaan analis saat menyusun rencana implementasi mockup form expense

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-form-pengajuan-biaya-sama-kasbon-pr`.

## Kutipan

| # | Kutipan pengguna |
|---|---|
| ESP-23 | "maaf, untuk pertanyaan yang ke 3, itu tetap mengikuti seperti di sendigs saja ya" (pertanyaan: item PR yang COA-nya kosong) |
| ESP-24 | "tambahan, ketika sudah selesai development, jangan lupa di test via browser ya" |

## Keputusan lewat pilihan jawaban (bukan kutipan kata per kata)

| # | Keputusan |
|---|---|
| ESP-25 | Dikerjakan 3 tahap: form dan item Kasbon PR terkunci; PPN/PPh Kasbon PR dan Direct Expense; form Pengajuan Biaya |
| ESP-26 | Aktual di Monitoring Budget dan Profit Loss tetap memakai Realisasi saja |

## Extracted

- `[ESP-23]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-28: COA item PR, lalu COA kasbon, lalu `1304-01-01` (perilaku Sendigs `expense/create_report`)
- `[ESP-25]`, `[ESP-26]` -> Q-ESP-12 terjawab
