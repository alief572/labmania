# Laporan Profit Loss Penjualan — konfirmasi usulan analis (draf 3)

- **Source:** BA Labmania (improvement@sentralsistem.com), lewat sesi Claude Code
- **Date:** 2026-12-10
- **Channel:** percakapan kerja (chat), setelah meninjau mockup Report › Profit Loss Penjualan ("nah udah oke")
- **Contents:** catatan ini saja (tidak ada lampiran)
- **Melanjutkan:** `input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/`

## Pertanyaan analis dan jawaban BA (apa adanya)

| No | Pertanyaan analis | Usulan analis | Jawaban BA |
|---|---|---|---|
| 1 | Program yang dibatalkan tidak masuk report, padahal mungkin sudah ada biaya Paid (mis. DP hotel hangus)? | masuk sebagai baris tersendiri, atau abaikan dulu | "Iya yang dibatalkan tidak masuk ke report" |
| 2 | Harga jual di Penjualan Program sudah sebelum PPN? | — | "Iya harga jual belum ppn, ppn terhitung saat di quotation dan invoice" |
| 2b | Diskon quotation cukup terlihat sebagai selisih pendapatan, atau perlu baris tersendiri? | — | belum dijawab |
| 3 | Peserta aktual = peserta yang sudah di-invoice (bukan Deal / hadir)? | yang di-invoice | "Iya sesuai usulan kamu" |
| 4 | Semua biaya program lewat Pengajuan Biaya? (mis. honor trainer lewat payroll) | — | "honor trainer kan lewat pengajuan biaya juga" |
| 5 | Hak data: semua program untuk Manajemen, Finance, Admin; role lain hanya program timnya? | ya | "iya begitu" |
| 6 | Penjualan Program dengan beberapa Master Program: profit per Penjualan Program atau dipecah per Master Program? | — | "penjualan program aja, kalo master hanya sebagai master" |
| 7 | Filter periode bawaan: tahun berjalan atau semua tahun? | — | "semua tahun aja, jadi ada select tahun "2026", "2025", "semua", dsbnya" |
| 8 | Program Closed sebelum aturan Close baru (mungkin kasbon tanpa Expense Report): tetap masuk report atau dirapikan dulu? | tetap masuk dengan penanda | "tetap masuk report aja ya" |

## Extracted

- `[PLU]` -> `docs-to-be/laporan-profit-loss/fr-nfr-profit-loss-penjualan.md` draf 4
- `[PLU]` -> `ui-mockup/produk-to-be/mod-report.js` (hak data, filter Master Program dihapus, kasbon tanpa Expense Report Selesai di rincian)
