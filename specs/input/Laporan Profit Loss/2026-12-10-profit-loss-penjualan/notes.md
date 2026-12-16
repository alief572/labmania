# Laporan Profit Loss Penjualan — permintaan dan keputusan awal

- **Source:** BA Labmania (improvement@sentralsistem.com), lewat sesi Claude Code
- **Date:** 2026-12-10
- **Channel:** percakapan kerja (chat)
- **Contents:** catatan ini saja (tidak ada lampiran)

## Permintaan

1. "Dari sistem yang sekarang, apakah sudah bisa dibuat report profit loss?"
2. Setelah dijelaskan datanya: "Apakah bisa buat profit loss terkait penjualan aja? Yang bagian manajemen gausah dulu?"
   - Cakupan: profit loss **per penjualan (Penjualan Program)** saja.
   - Biaya manajemen / overhead perusahaan **tidak** dimasukkan dulu.
3. Koreksi dari BA: Expense Report **sudah ada** (dibangun di branch `refactor/laravel-root`, commit `e049ee5`).

## Keputusan BA (jawaban 4 pertanyaan analis)

| No | Pertanyaan analis | Jawaban BA |
|---|---|---|
| 1 | Dasar pendapatan: semua yang sudah di-invoice, atau hanya yang sudah lunas? | "Untuk saat ini tarik dari yang sudah di invoice." |
| 2 | Kasbon Paid yang belum dibuat Expense Report: dihitung nominal kasbon, atau setelah Expense Report? | "Setelah expense report, jadi hanya aktual aja." |
| 3 | Filter periode: tanggal acara program atau tanggal invoice? | "Acara program." |
| 4 | Program yang masuk: hanya Closed, atau semua Final? | "Yang sudah closed aja." |

Permintaan lanjutan: "Tolong buatin dulu ya, lalu buat folder terpisah (di input, di docs)."

## Extracted

- PL-FR-01 – PL-FR-10, PL-NFR-01 – PL-NFR-05 -> `docs-to-be/laporan-profit-loss/fr-nfr-profit-loss-penjualan.md` (penanda `[PLP]`)
