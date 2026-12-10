# Laporan Profit Loss Penjualan — jawaban pertanyaan terbuka draf 1

- **Source:** BA Labmania (improvement@sentralsistem.com), lewat sesi Claude Code
- **Date:** 2026-12-10
- **Channel:** percakapan kerja (chat)
- **Contents:** catatan ini saja (tidak ada lampiran)
- **Melanjutkan:** `input/Laporan Profit Loss/2026-12-10-profit-loss-penjualan/`

## Jawaban BA atas Q-PL-01 – Q-PL-07 (draf 1)

| No | Pertanyaan analis | Jawaban BA (apa adanya) |
|---|---|---|
| Q-PL-01 | Biaya lain-lain Invoice termasuk pendapatan? (usulan: tidak) | "Tidak" |
| Q-PL-02 | Refund selesai mengurangi pendapatan? (usulan: ya) | "Iya" |
| Q-PL-03 | Letak menu: modul baru Laporan, atau di bawah Penjualan Program? | "Iya buat menu baru khusus report" |
| Q-PL-04 | Siapa yang boleh melihat? (usulan: Manajemen, Finance, Superadmin) | "Saat ini all aja, nanti di setting manual ya" |
| Q-PL-05 | Perlu pembanding Profit Rencana? | "Iya perlu, jadi ada plan dan aktual" |
| Q-PL-06 | Angka boleh berubah bila Expense Report disetujui belakangan, atau dikunci? | "Kalo seharusnya kan profit loss itu akan terhitung apabila seluruh sudah ada aktualnya ya, jadi sampai bener-bener closed semua baru masuk ke report aja" |
| Q-PL-07 | Pendapatan memakai nilai sebelum PPN? | "Seharusnya gimana ya?" — BA meminta saran analis |

## Saran analis untuk Q-PL-07 (belum dikonfirmasi)

Pendapatan memakai nilai **sebelum PPN**: PPN dipungut atas nama negara dan disetor (atau dipungut langsung oleh WAPU), bukan uang Labmania.

## Extracted

- `[PLJ]` -> `docs-to-be/laporan-profit-loss/fr-nfr-profit-loss-penjualan.md` draf 2
