# PPN dan PPh di semua form expense pada aplikasi

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** permintaan menerapkan PPN/PPh ke seluruh form expense tanpa commit terlebih dahulu

Penanda sumber: `[ESP-n]`, melanjutkan paket `2026-12-22-keputusan-rencana-implementasi-form-expense`.

| # | Kutipan pengguna |
|---|---|
| ESP-27 | "untuk inputan pph dan ppn nya belum di semua inputan expense ya" |
| ESP-28 | "jangan, tolong di samakan dulu, coba lihat ke sendigs" (jawaban atas tawaran commit pekerjaan lama sebelum lanjut) |

## Extracted

- `[ESP-27]`, `[ESP-28]` -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-30 sampai ESP-FR-32 diimplementasikan
- Acuan Sendigs yang dibaca: nilai dibayar = realisasi + PPN (`request_payment/models/Request_payment_model.php`); centang pajak saat pembayaran **tidak** dikunci di Sendigs. Labmania menguncinya untuk Kasbon PR, Direct Expense, dan Reimburse sesuai rencana yang disetujui (mencegah jurnal pajak dobel)
