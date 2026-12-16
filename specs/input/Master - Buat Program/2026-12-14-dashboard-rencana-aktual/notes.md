# Dashboard: SO jadi kartu KPI, rincian kartu membandingkan rencana vs aktual

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-14
- **Channel:** chat (masukan atas mockup panel Sales Order per Sales)
- **Contents:** pesan verbatim, tanpa file lampiran
- **Supersedes:** `input/Master - Buat Program/2026-12-14-dashboard-so-per-sales/` bagian bentuk panel (panel tabel di bawah KPI diganti kartu KPI)
- **Penanda:** `[DRA]`

## Verbatim

> card yang kayak "Pendapatan bersih" gitu, jadi saat klik rincian baru deh per sales. yang di angka utama card all aja.
> lalu aku mau dong di setiap card yang udah ada sekarang buat perbandingan di rincian antara rencana vs actual

## Catatan penafsiran

- SO menjadi kartu KPI kelima **Total Sales Order**: angka utama = semua SO berlaku. Rincian per sales muncul saat kartu diklik.
- Rincian per sales membandingkan quotation yang dibuat sales (rencana) dengan SO yang terbentuk (aktual), plus persentase jadi SO dan nilai SO sebelum PPN `[USULAN]`. Baris sales membuka daftar SO-nya.
- Rincian kartu Final, Pendapatan, dan Profit menampilkan rencana, aktual, dan selisih per Penjualan Program. Angka aktual memakai hitungan yang sama dengan Report Profit Loss (`input/Laporan Profit Loss/2026-12-10-*`): peserta dan pendapatan dari invoice sebelum PPN, dikurangi refund selesai; biaya dari Pengajuan Biaya yang sudah Paid dan terealisasi `[USULAN]`.
- Program yang belum Close ditandai **Berjalan** karena aktualnya belum lengkap; Report Profit Loss hanya memuat program Closed `[USULAN]`.
- Kartu Draft tidak punya pembanding aktual karena data Draft belum dijual; rincian menyebutkan hal itu.
- Angka utama kartu tetap rencana (tidak berubah).

## Extracted

- FR-41, FR-42 -> docs-to-be/fr-nfr.md (to be draf 1k)
- Mockup -> ui-mockup/produk-to-be/mod-dashboard.js
