# Expense Report sama persis dengan acuan; menu utama "Approval"

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-01
- **Channel:** chat (pesan + jawaban atas 4 pertanyaan pilihan analis)
- **Contents:** pernyataan verbatim, tanpa file lampiran baru (acuan tetap `input/Expense Report.html`)
- **Penanda sitasi:** `[ERS]`
- **Menggantikan:** di `input/Invoice & Pengajuan/2026-11-30-expense-report/` tafsiran approval 1 level oleh Manajemen, tab Expense Report di Approval Pengajuan, dan "jurnal tidak dibuat dulu"

## Verbatim

> ituu expense report belum sama persis kayak yang di html, buat sama persis ya. untuk approval dan verifikasi dijadikan 1 menu utama "Aproval" aja isinya menu-menu terkait approval ya. termasuk approval pengajuan biaya. biar lebih mudah dicari

Jawaban atas pertanyaan analis (pilihan + isian user):

| Pertanyaan analis | Jawaban user |
|---|---|
| Approval Expense Report 2 tingkat seperti acuan (Dept Head Finance lalu Direktur) atau 1 tingkat? | "1 tingkat aja oleh finance" |
| Preview jurnal akuntansi ikut ditampilkan (COA Labmania belum ada)? | "Tampilkan, COA placeholder" |
| Lebih expense (acuan: Request Payment SENDIGS, tab hanya memantau)? | "Tab pantau + Finance tandai dibayar" |
| Approval Refund ikut dipindah ke menu Approval? | "Ya, ikut dipindah" |

## Catatan penafsiran

1. **Sama persis** = susunan halaman, kolom, isian, dan alur mengikuti acuan; tampilan memakai sistem visual Labmania. Halaman: Expense Report (tab Laporan Expense, Pengembalian Kasbon dengan pil Perlu Upload / Menunggu Verifikasi / Selesai, Lebih Expense) → Tambah Expense Report: Pilih Program (SPK acuan) → Detail Program per kategori (Budget, On Process, kasbon berstatus New / Waiting Approval / Approved / Rejected) → Form (Kasbon Pagu Awal vs Realisasi Aktual, Bukti Nota, ringkasan selisih, ketentuan, alasan, preview jurnal). Review approval dan Lihat = halaman penuh (alur approval, rincian, totbox, jurnal, Reject Reason). Pengembalian = halaman penuh (informasi laporan, bank, tanggal, nominal, bukti, jurnal pengembalian). Verifikasi = daftar + halaman (bukti pemohon, pencocokan mutasi, checklist, catatan, jurnal).
2. Approval **1 tingkat oleh Finance** (role Keuangan; hak Approve di menu Approval Expense Report). Verifikasi Pengembalian juga oleh Finance.
3. Menu utama **Approval** berisi: Approval Pengajuan Biaya (pengajuan + overbudget, sebelumnya "Approval Pengajuan" di modul Pengajuan Biaya), Approval Expense Report, Verifikasi Pengembalian Kasbon, Approval Refund (sebelumnya di modul Refund).
4. Jurnal ditampilkan dengan **COA placeholder**; daftar COA dari Labmania menyusul.
5. Lebih expense: tab memantau (Menunggu Dibayar / Dibayar); Finance menandai dibayar sampai menu payment ada.
6. Rekening perusahaan untuk pengembalian: contoh BCA dan Mandiri seperti acuan, sampai daftar rekening Labmania ada `[USULAN]`.

## Extracted

- `docs-to-be/fr-nfr-expense-report.md` (draf 2)
- `docs-to-be/fr-nfr-refund.md`: menu Approval Refund pindah ke menu utama Approval
- Mockup `ui-mockup/produk-to-be/`: `mod-pengajuan-biaya.js`, `core.js` (menu Approval), `main.js`, `mod-role-permission.js`, `mod-dashboard.js`, `style.css`
- `docs-to-be/alur-sistem-modul-action.xlsx`, `docs-to-be/struktur-database-labmania.xlsx`
