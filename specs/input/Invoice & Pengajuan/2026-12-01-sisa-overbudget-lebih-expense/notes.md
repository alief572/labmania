# Sisa budget saat overbudget menunggu; lebih expense dibedakan dari overbudget

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-01
- **Channel:** chat (jawaban atas daftar konfirmasi sebelum push)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[SOL]`

## Verbatim

> A.
> 1. sisa budget = baiknya gimana?
> 2. bedakan dengan overbudget ya, karena kalo overbudget sudah tau dari awal, kalo lebih expense ya aktual ditempat. jadi ya beda
> 3. tolong ERD dan dokumentasi lainnya diupdate sesuai konsep terupdate terakhir ya
> 4. boleh begitu gapapa
>
> B. Pertanyaan ke labmania menyusul
>
> C. Format yang perlu dirapihkan, tolong dirapihkan sekalian ya

Konteks pertanyaan analis:
- A1: selama pengajuan overbudget menunggu approval, sisa budget dapat tampil minus sementara.
- A2: lebih expense di Expense Report dihitung overbudget atau tidak.
- A3: ERD belum diperbarui.
- A4: catatan migrasi tabel `pengajuan_overbudget` cukup di sheet Review.
- C: kolom No. Pengajuan di tab Sudah Diajukan (tanggal terlipat).

## Penafsiran

1. **A1** (BA meminta saran; analis memilih, `[USULAN]`): nominal overbudget pengajuan yang **menunggu approval tidak dihitung Terpakai**. Nominal itu dicatat terpisah sebagai **"Overbudget menunggu approval"**, jadi sisa budget tidak pernah minus karena overbudget.
   - Contoh: sisa Rp 600.000, lalu diajukan Rp 1.000.000. Terpakai bertambah Rp 600.000, sisa menjadi Rp 0, dan overbudget menunggu Rp 400.000.
   - Disetujui: budget bertambah Rp 400.000, Terpakai bertambah Rp 400.000.
   - Ditolak / Batal: semuanya dilepas.
2. **A2**: **lebih expense dibedakan dari overbudget**.
   - Overbudget diketahui dan disetujui **sebelum** belanja.
   - Lebih expense adalah **aktual di tempat**: disetujui Finance lewat Expense Report, boleh membuat sisa minus, dan ditandai **Lebih Expense**.
   - Lebih expense tidak masuk Riwayat Overbudget.
3. **A3**: ERD to-be dan dokumen terkait diperbarui ke konsep 01-12-2026 (overbudget di dalam pengajuan, Expense Report, `ms_user_karyawan.ttd_file`, `ms_peserta.alamat`).
4. **A4**: catatan migrasi di sheet Review `struktur-database-labmania.xlsx` disetujui.
5. **B**: pertanyaan terbuka ke Labmania (Q-PB-18, Q-ER-03, Q-ER-05 – Q-ER-07, Q-MB-01 – Q-MB-03) menyusul; mockup tetap memakai usulan.

## Extracted

- Mockup `ui-mockup/produk-to-be/mod-pengajuan-biaya.js`: Terpakai tanpa overbudget menunggu, kartu Sisa "Overbudget menunggu approval", kartu Aktual "termasuk Lebih Expense", Monitoring Budget menandai sisa minus karena lebih expense
- `docs/fr-nfr-pengajuan-biaya.md` draf 5a, `docs-to-be/fr-nfr-expense-report.md` (Q-ER-02), `docs-to-be/fr-nfr-monitoring-budget.md` draf 3
- `docs-to-be/diagrams/erd.drawio` (*ERD Pengajuan Biaya*, *ERD Master Data*, *ERD Matrix Akses*), `docs-to-be/diagrams/bpmn-to-be.drawio` dan `docs/diagrams/bpmn-to-be.drawio` (*Level 1 — Pengajuan Biaya*), `docs/workbook.xlsx` (UC-43 – UC-48)
