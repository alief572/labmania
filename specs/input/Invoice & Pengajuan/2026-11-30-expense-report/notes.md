# Expense Report untuk Kasbon (acuan "Expense Report.html")

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat + file
- **Contents:** pernyataan verbatim; file acuan `input/Expense Report.html` (diletakkan user di root `input/`): mockup HTML sistem acuan "CONSULTANT" (menu Expense Report Project, Appr Expense Report, Verifikasi Pengembalian Kasbon) yang terhubung ke "SENDIGS SS" (Request Payment)
- **Penanda sitasi:** `[ERU]` (permintaan), `[ERA]` (isi file acuan)

## Verbatim

> aku udah masukin ke input "Expense Report" tolong diimplementasikan untuk labmania ya.. expense report hanya untuk yang kasbon ya, kalau yang direct payment ga perlu ada expense report

## Isi file acuan `[ERA]`

- **Expense Report Project** (pemohon): tab *Laporan Expense* (No Expense `ER-YYYY-xxxxx`, Tanggal, Nomor SPK, No Kasbon, Pemohon, Total Realisasi, Approval, Status, Aksi: Cetak / Lihat / Revisi), tab *Pengembalian Kasbon* (Perlu Upload / Menunggu Verifikasi / Selesai), tab *Lebih Expense (Reimburse ke Konsultan)* (hanya memantau Request Payment).
- **Tambah Expense Report**: pilih SPK, lalu kasbon berstatus New per kategori; form berisi data SPK, No. Expense, Tanggal, No. Kasbon, **Keterangan Laporan** (wajib), tabel per item **Kasbon (Pagu Awal)** Qty / Nominal / Total vs **Expense Report (Realisasi Aktual)** Qty / Nominal / Total, **Bukti Nota** wajib per item yang ada realisasinya (JPG, PNG, PDF maks. 2 MB), Keterangan per item; ringkasan Total Kasbon, Total Realisasi, Status Selisih (**Lebih Kasbon** / **Lebih Expense** / **Balance**); Alasan Selisih (opsional); preview jurnal.
- **Approval** dua tingkat: Dept Head Finance, lalu Direktur; reject di tahap mana pun mengembalikan laporan ke pemohon untuk revisi (approval dari awal).
- Setelah disetujui: **lebih kasbon** menjadi piutang, pemohon mengunggah bukti transfer balik (bank tujuan, tanggal, nominal = selisih), **Finance memverifikasi** (checklist nominal, tanggal, mutasi; tolak = upload ulang); **lebih expense** otomatis masuk Request Payment (SENDIGS SS); **balance** selesai.
- Status kasbon di halaman SPK: New / Waiting Approval / Approved / Rejected.

## Catatan penafsiran

1. Expense Report hanya untuk **Kasbon**; **Direct Payment tidak** memakai Expense Report `[ERU]`.
2. Expense Report dibuat setelah kasbon **Paid** (uang sudah diterima), oleh **pengaju kasbon** `[USULAN]`.
3. SPK acuan = **Penjualan Program Final**; kategori Akomodasi / Others acuan = **Fixed Cost / Variable Cost** (kategori kasbon).
4. Approval **1 level oleh Manajemen**, mengikuti approval Pengajuan Biaya Labmania (PB-FR-14), bukan 2 tingkat seperti acuan `[USULAN]`.
5. Labmania belum punya menu payment / Request Payment: reimburse lebih expense ditandai dibayar oleh Finance (pola Tandai Paid) `[USULAN]`.
6. Jurnal tidak dibuat dulu (jurnal Pengajuan Biaya menyusul, `[JPB-09]`).
7. Setelah disetujui, Aktual budget memakai **realisasi** per item menggantikan nominal kasbon `[USULAN]`.
8. Nomor sementara `LMI/ER/MM/yy-zzz` mengikuti pola nomor pengajuan `[USULAN]`.

## Extracted

- `docs-to-be/fr-nfr-expense-report.md` (baru): ER-FR-01 – ER-FR-12, ER-NFR-01 – ER-NFR-05, UC-79 – UC-83, Q-ER-01 – Q-ER-07
- Mockup `ui-mockup/produk-to-be/`: sub menu Expense Report, tab Expense Report di Approval Pengajuan
- `docs-to-be/struktur-database-labmania.xlsx`: tabel rancangan `expense_report`, `expense_report_detail`, `expense_report_lampiran`, `expense_report_riwayat`
- `docs-to-be/alur-sistem-modul-action.xlsx`: action dan perpindahan proses Expense Report
