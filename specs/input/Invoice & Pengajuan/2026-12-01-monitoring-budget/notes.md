# Modul Monitoring Budget: pengajuan vs laporan, export Excel

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-01
- **Channel:** chat (permintaan, diskusi usulan analis, persetujuan)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[MBU]`

## Verbatim

Permintaan:

> aku juga mau ada report excel ya dari kasbon vs aktual. jadi mungkin boleh dibuatkan 1 modul terkait monitoring budget. pengajuan vs laporan gitu, yang outputnya bisa menjadi export to excel juga. menurut kamu gimana? jangan langsung eksekusi ya.. kita diskusi dulu

Setelah analis mengusulkan sub menu "Monitoring Budget" di Pengajuan Biaya dengan tab Per Program, Per Kasbon, Per Item, filter, Export Excel, dan enam pertanyaan (letak menu, tab, Direct Payment, istilah Aktual, hak lihat, penanda terlambat):

> iya boleh dicoba sesuai usulan kamu dulu ya

## Usulan analis yang disetujui (diucapkan analis di sesi yang sama)

1. **Letak:** sub menu **Monitoring Budget** di modul Pengajuan Biaya (paket Invoice - Pengajuan).
2. **Tab:** Per Program, Per Kasbon (kasbon vs realisasi Expense Report, umur kasbon belum dilaporkan), Per Item.
3. **Filter:** periode program (tahun, bulan), program, kategori (Fixed / Variable Cost), status laporan (tab Per Kasbon), pencarian.
4. **Export Excel:** satu file, sheet Ringkasan + per tab, mengikuti filter aktif.
5. **Istilah:** kolom **Diajukan** dan **Realisasi** dipisah supaya tidak tertukar dengan "Aktual" di menu Pengajuan Biaya.
6. **Hak lihat:** Manajemen, Finance, Superadmin, Admin melihat semua program; tim program hanya programnya.
7. Tanpa tabel database baru (dihitung dari data pengajuan, overbudget, Expense Report).

## Catatan penafsiran

1. Pertanyaan yang dijawab "sesuai usulan" tetapi analis belum memberi pilihan tunggal, diisi analis `[USULAN]`: **Direct Payment yang Paid** dihitung sebagai realisasi (tidak punya Expense Report); penanda **terlambat** bila kasbon Paid belum dilaporkan lebih dari **7 hari setelah acara selesai** (berkaitan Q-ER-05).
2. Tab Per Kasbon hanya kasbon berstatus **Paid** (kasbon yang belum dibayar belum dapat dilaporkan).

## Extracted

- `docs-to-be/fr-nfr-monitoring-budget.md` (baru): MB-FR-01 – MB-FR-08, MB-NFR-01 – MB-NFR-03, UC-84, Q-MB-01 – Q-MB-03
- Mockup `ui-mockup/produk-to-be/`: sub menu Monitoring Budget (`mod-pengajuan-biaya.js`, `core.js`, `main.js`, `mod-role-permission.js`, `mod-dashboard.js`, `style.css`)
- `docs-to-be/alur-sistem-modul-action.xlsx`
