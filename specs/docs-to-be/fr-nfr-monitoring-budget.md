# Kebutuhan Fungsional & Non-Fungsional — Monitoring Budget Labmania · TO BE

- **Versi:** **TO BE** draf 3b — 10-12-2026 (tab Per Item dihapus `[MTI]`); draf 3a — 02-12-2026 (filter status Riwayat Overbudget `[PTB]`); draf 3 — 01-12-2026 (penanda dan riwayat overbudget `[OBM]`; lebih expense dibedakan `[SOL]`)
- **Sumber:** `input/Invoice & Pengajuan/2026-12-01-monitoring-budget/` `[MBU]`; `input/Invoice & Pengajuan/2026-12-01-overbudget-menyatu-pengajuan/` `[OBM]`; `input/Invoice & Pengajuan/2026-12-10-monitoring-budget-tanpa-per-item/` `[MTI]`
- **Status:** DRAF TO BE, menunggu konfirmasi Labmania (pertanyaan di bagian 7)
- **Paket:** Invoice - Pengajuan (modul sidebar **Pengajuan Biaya**, sub menu **Monitoring Budget**)
- **Modul terkait:** Pengajuan Biaya `docs-to-be/fr-nfr-pengajuan-biaya.md` (budget, pengajuan, overbudget, Paid); Expense Report `docs-to-be/fr-nfr-expense-report.md` (realisasi kasbon); Role & Permission
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html` → Pengajuan Biaya › Monitoring Budget (`mod-pengajuan-biaya.js`)
- **Database:** tidak ada tabel baru; laporan dihitung dari `penjualan_program_biaya`, `pengajuan_biaya(_detail)` (termasuk kolom overbudget), `expense_report(_detail)`.

> **Perubahan 21-12-2026 `[RO]`:** overbudget diajukan lewat dokumen **Request Over Budget** (lihat `fr-nfr-pengajuan-biaya.md`). Riwayat Overbudget menampilkan dokumen tersebut bersama overbudget pada pengajuan lama; angka budget dan "overbudget menunggu" menghitung request (tabel `pengajuan_ob`, `pengajuan_ob_detail`).

Penomoran memakai awalan **MB-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[MBU]` | permintaan BA 01-12-2026: report Excel kasbon vs aktual, satu modul monitoring budget (pengajuan vs laporan) dengan export Excel; usulan analis disetujui ("sesuai usulan kamu") |
| `[OBM]` | keputusan BA 01-12-2026: overbudget menyatu dengan pengajuan; Monitoring Budget diberi penanda overbudget dan riwayat kapan diajukan, oleh siapa, dan seterusnya |
| `[SOL]` | keputusan BA 01-12-2026: sisa tidak minus karena overbudget menunggu; lebih expense dibedakan dari overbudget |
| `[PTB]` | keputusan BA 02-12-2026: Riwayat Overbudget semua status dengan filter; Pengajuan Biaya to be saja |
| `[MTI]` | permintaan BA 10-12-2026: tab **Per Item** tidak diperlukan |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Monitoring Budget menyatukan angka yang tersebar di Pengajuan Biaya dan Expense Report: per program terlihat **budget**, yang **diajukan**,
yang sudah **dibayar**, **realisasi**, selisih kasbon, dan **sisa budget**; per kasbon terlihat **kasbon vs realisasi** dan kasbon yang
belum atau terlambat dilaporkan `[MBU]`.

| Istilah | Arti |
|---|---|
| Budget | Costing Penjualan Program Final + overbudget dari pengajuan yang disetujui (rumus PB bagian 1) |
| Overbudget | Bagian pengajuan yang melebihi sisa kategori + item di luar costing (PB-FR-12); **disetujui** termasuk dalam Budget, **menunggu** ditampilkan terpisah `[OBM]` |
| Diajukan | Total pengajuan Kasbon + Direct Payment berstatus Waiting Approval, Waiting Payment, atau Paid |
| Dibayar | Total pengajuan berstatus Paid |
| Realisasi | Kasbon Paid yang Expense Report-nya **disetujui** (nilai realisasi) + Direct Payment yang Paid (nominal) `[USULAN]` |
| Kasbon belum dilaporkan | Kasbon Paid yang Expense Report-nya belum ada atau belum disetujui |
| Terpakai / Sisa Budget | Sama dengan Aktual / Sisa di menu Pengajuan Biaya (kasbon yang laporannya disetujui memakai realisasi; overbudget yang menunggu approval tidak dihitung Terpakai `[SOL]`) |
| Lebih Expense | Realisasi Expense Report melebihi kasbon: aktual di tempat, **bukan overbudget** `[SOL]`; sisa minus karena lebih expense ditandai "karena Lebih Expense" di tab Per Program |
| Terlambat | Kasbon Paid belum dilaporkan lebih dari **7 hari** setelah tanggal selesai acara `[USULAN]` (Q-MB-02) |

## 2. Use Case

| Kode | Nama Use Case | User | Deskripsi | Output | FR |
|---|---|---|---|---|---|
| UC-84 | Memantau Budget dan Mengunduh Laporan | Manajemen, Finance, Superadmin, Admin (semua program); tim program (programnya) | Aktor membuka Monitoring Budget, memilih tab (termasuk Riwayat Overbudget) dan filter, membaca ringkasan, lalu Export Excel. | Tampilan laporan; file Excel | MB-FR-01 – MB-FR-09 |

## 3. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| MB-FR-01 | **Menu**: sub menu **Monitoring Budget** di modul Pengajuan Biaya (setelah Expense Report). Hak Role & Permission: **View** (termasuk Export). | `[MBU]` |
| MB-FR-02 | **Filter** (berlaku untuk ringkasan, tabel, dan Excel): tahun dan bulan **tanggal mulai program**, program, kategori (Fixed & Variable / Fixed Cost / Variable Cost), status laporan (tab Per Kasbon: semua, terlambat dilaporkan, belum dilaporkan, status Expense Report), pencarian. | `[MBU]` |
| MB-FR-03 | **Ringkasan** di atas tabel: Budget (jumlah program, overbudget disetujui yang termasuk di dalamnya `[OBM]`), Diajukan (Kasbon / Direct Payment), Realisasi (Dibayar), Kasbon belum dilaporkan (jumlah kasbon, jumlah terlambat), Sisa Budget (% serapan). | `[MBU]` + `[USULAN]` |
| MB-FR-04 | **Tab Per Program**: No, Program (nomor, judul, tanggal, customer; klik nomor membuka tab Per Kasbon tersaring program itu), Budget (+ penanda **Overbudget** dan nominal disetujui, nominal menunggu approval `[OBM]`), Diajukan (+ Kasbon, DP), Dibayar, Realisasi (+ kasbon belum dilaporkan), Selisih Kasbon (lebih kasbon, lebih expense), Sisa Budget (+ bar dan % serapan). | `[MBU]` |
| MB-FR-05 | **Tab Per Kasbon** (kasbon vs realisasi): satu baris per kasbon **Paid**: No, No. Kasbon / Pemohon / tanggal Paid, Program / Kategori / deskripsi, Kasbon, Realisasi, Selisih (Lebih Kasbon / Lebih Expense / Balance), Expense Report (nomor + status, atau "Belum dilaporkan"), Umur (hari sejak Paid, penanda **Terlambat**). | `[MBU]` + `[USULAN]` (umur, terlambat) |
| MB-FR-06 | ~~Tab Per Item~~ — **dihapus** draf 3b: tab Per Item tidak diperlukan; tab yang tersisa Per Program, Per Kasbon, Riwayat Overbudget. | `[MTI]` |
| MB-FR-07 | **Export Excel**: satu file `Monitoring_Budget_<tanggal>.xlsx` berisi sheet **Ringkasan** (tanggal unduh, pengunduh, filter, total, overbudget disetujui dan menunggu), **Per Program** (+ kolom overbudget), **Per Kasbon**, **Riwayat Overbudget** `[OBM]` (sheet Per Item dihapus `[MTI]`); angka sebagai angka (bukan teks); mengikuti filter aktif (pencarian tidak memotong sheet Per Kasbon). Tercatat di Activity Log (aksi Export). | `[MBU]` |
| MB-FR-09 | **Tab Riwayat Overbudget** `[OBM]`: satu baris per pengajuan yang mengandung overbudget, **semua status**, terbaru di atas: No, Tanggal / No. Pengajuan / Jenis, Program / Kategori, Pengaju, Total pengajuan + nominal **Overbudget** (bertanda), Alasan overbudget, Keputusan (status; disetujui oleh siapa dan kapan, ditolak oleh siapa, kapan, dan alasannya, dibatalkan, atau menunggu Manajemen). Mengikuti filter periode, program, kategori, pencarian, dan **filter status** (Semua, Menunggu Approval, Disetujui = Waiting Payment / Paid, Ditolak, Batal) `[PTB]`; sheet Riwayat Overbudget di Excel ikut filter ini. | `[OBM]`, `[PTB]` + `[USULAN]` (kolom) |
| MB-FR-08 | **Hak data**: Manajemen, Finance (hak Approval Expense Report / Verifikasi / Manage Expense Report), Superadmin, Admin melihat semua Penjualan Program Final; user lain hanya program tempat ia menjadi tim program (PB-FR-19). | `[MBU]` |

## 4. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Kriteria uji | Sumber |
|---|---|---|---|---|
| MB-NFR-01 | Konsistensi | Angka dihitung server dengan fungsi yang sama dengan Pengajuan Biaya (PB-NFR-01) dan Expense Report; tampilan dan Excel memakai hasil yang sama. | Sisa Budget di laporan = Sisa di halaman program Pengajuan Biaya | `[USULAN]` |
| MB-NFR-02 | Kinerja | Laporan dihitung dengan query agregat per program (bukan per baris di aplikasi); target < 3 detik untuk 500 program. | Uji 500 program | `[USULAN]` |
| MB-NFR-03 | Format | Excel `.xlsx` lewat PhpSpreadsheet; kolom uang bertipe angka dengan format ribuan; satu sheet per tab. (Mockup mengunduh XML Spreadsheet `.xls`.) | Kolom Budget dapat dijumlah di Excel | `[USULAN]` |

## 5. Data

Tidak ada tabel baru. Rumus per program: Diajukan = Σ `pengajuan_biaya.total` (status menunggu, disetujui, paid); Dibayar = Σ status paid;
Realisasi = Σ `expense_report.total_realisasi` (status disetujui: menunggu_pengembalian, menunggu_verifikasi, menunggu_reimburse, selesai) untuk kasbon
+ Σ `pengajuan_biaya.total` Direct Payment paid; Overbudget disetujui = Σ `pengajuan_biaya.nominal_overbudget` (status disetujui, paid), menunggu = status menunggu; Selisih = `expense_report.selisih`; Sisa = Budget − Terpakai (PB bagian 1 dengan ER-FR-13).

## 6. Status

Laporan tidak mengubah status data apa pun.

## 7. Pertanyaan Terbuka

| ID | Pertanyaan | Mempengaruhi |
|---|---|---|
| Q-MB-01 | Direct Payment yang Paid dihitung sebagai **realisasi** (usulan), atau laporan khusus kasbon saja? | MB-FR-03, MB-FR-04 |
| Q-MB-02 | Batas **terlambat** dilaporkan: 7 hari setelah acara selesai (usulan) atau aturan lain? (berkaitan Q-ER-05) **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir 16): 7 hari setelah acara selesai; lewat = diberi tanda. **Selesai.** | MB-FR-05|
| Q-MB-03 | Perlu laporan dikirim / diunduh **berkala** (mis. tiap akhir bulan) atau cukup unduh manual? | MB-FR-07 |

## 8. Riwayat Perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 3b | 10-12-2026 | `input/Invoice & Pengajuan/2026-12-10-monitoring-budget-tanpa-per-item/` (`[MTI]`): tab **Per Item** dihapus (MB-FR-06) beserta sheet Per Item di Export Excel (MB-FR-07); tab tersisa Per Program, Per Kasbon, Riwayat Overbudget. Mockup ikut. |
| draf 3a | 02-12-2026 | `input/Invoice & Pengajuan/2026-12-02-pengajuan-biaya-to-be-saja/` (`[PTB]`): filter status di tab Riwayat Overbudget (MB-FR-09); rujukan FR Pengajuan Biaya ke `docs-to-be/`. |
| draf 3 | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/` (`[SOL]`): Terpakai tanpa overbudget menunggu; lebih expense dibedakan dari overbudget (penanda di Sisa Budget per program). Draf 2: `input/backup/fr-nfr-monitoring-budget_draf2_01-12-2026.md`. |
| draf 2 | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-overbudget-menyatu-pengajuan/` (`[OBM]`): penanda overbudget di ringkasan, Per Program, Per Item; tab dan sheet **Riwayat Overbudget** (MB-FR-09); sumber data tanpa `pengajuan_overbudget*`. Draf 1: `input/backup/fr-nfr-monitoring-budget_sebelum-overbudget-menyatu_01-12-2026.md`. |
| draf 1 | 01-12-2026 | Dokumen baru dari `input/Invoice & Pengajuan/2026-12-01-monitoring-budget/`: sub menu Monitoring Budget, tab Per Program / Per Kasbon / Per Item, ringkasan, filter, Export Excel, hak data. Mockup to-be. |
