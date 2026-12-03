# Overbudget per kategori, filter Riwayat Overbudget, Pengajuan Biaya to be saja

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-02
- **Channel:** chat (jawaban atas daftar hal yang perlu dipastikan dari perubahan 01-12-2026)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[PTB]`

## Verbatim

> 2. iya begitu aja, dia ga ke item validasinya tapi ke jenis fixed atau variable aja supaya lebih dinamis, asalkan setiap pengajuan yang overbudget ada tanda bahwa itu overbudget ya
> 4. semua aja, tapi buatkan filter ya
> 6. to be aja, biar ada perbandingan
>
> yang nomor 1 aku kurang paham, nomor 3 jg ga paham, no 5  saat ini 1 level oleh dinance aja ya

Pertanyaan analis yang dijawab:
- (2) overbudget dihitung per kategori lalu dibagi ke item;
- (4) Riwayat Overbudget memuat semua status atau hanya disetujui dan menunggu;
- (5) lebih expense cukup approval Finance;
- (6) konsep baru cukup di to be, atau mockup as is ikut disesuaikan.

Poin (1) sisa saat overbudget menunggu dan (3) item di luar costing dijelaskan ulang ke BA; **belum** dikonfirmasi.

## Penafsiran

1. **(2)** Validasi dan perhitungan overbudget **per kategori** (Fixed Cost / Variable Cost), bukan per item. Pembagian ke item hanya angka informasi budget per item. Setiap pengajuan overbudget bertanda Overbudget (sudah ada sejak 01-12-2026).
2. **(4)** Riwayat Overbudget tetap memuat **semua status**, dengan **filter status**: Semua, Menunggu Approval, Disetujui (Waiting Payment / Paid), Ditolak, Batal. Filter juga berlaku untuk sheet Riwayat Overbudget di Excel.
3. **(5)** Expense Report, termasuk lebih expense, cukup **1 tingkat approval oleh Finance** (sama dengan keputusan `input/Invoice & Pengajuan/2026-12-01-expense-report-sama-acuan/`); tidak ada approval Manajemen tambahan.
4. **(6)** Konsep baru Pengajuan Biaya **hanya to be**:
   - FR dipindah ke `docs-to-be/fr-nfr-pengajuan-biaya.md`.
   - `docs/fr-nfr-pengajuan-biaya.md`, `docs/diagrams/bpmn-to-be.drawio`, dan `docs/workbook.xlsx` dikembalikan ke as is (draf 4e) untuk perbandingan.
   - Mockup as is (`ui-mockup/produk/`) tetap memakai Add Overbudget terpisah.

## Extracted

- `docs-to-be/fr-nfr-pengajuan-biaya.md` draf 5b (baru di folder ini); `docs-to-be/fr-nfr-monitoring-budget.md` draf 3a (MB-FR-09 filter)
- `docs-to-be/README.md`, `docs-to-be/fr-nfr-expense-report.md`, `docs-to-be/diagrams/bpmn-to-be.drawio`, `docs-to-be/struktur-database-labmania.xlsx` (rujukan FR to be)
- Mockup `ui-mockup/produk-to-be/mod-pengajuan-biaya.js`, `main.js`: filter status di tab Riwayat Overbudget
