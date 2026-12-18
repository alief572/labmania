# Kebutuhan Fungsional & Non-Fungsional — Transaksi, Pelaporan, dan Approval Petty Cash Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** hasil reverse engineering modul `expense_petty_cash` aplikasi Sendigs Finance `[RE-K]` (controller `Expense_petty_cash.php`, model pencatatan dan pelaporan, view `pencatatan/`, `pelaporan/`, `approval/`). Bukan permintaan BA Labmania.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Labmania meniru perilaku yang terlihat pengguna dan menutup celah Sendigs (bagian 6).
- **Paket:** Non Operation. Sidebar: **Petty Cash › Transaksi Petty Cash**, **Petty Cash › Pelaporan Petty Cash**, **Approval Non Operation › Approval Pelaporan Petty Cash**.
- **Modul terkait:** Master Petty Cash (budget, COA, approver), Master COA (GL level 5), Request Payment dan Payment (sumber baru: refill), `tr_jurnal`, Role & Permission, Activity Log.
- **Database:** `tr_expense_petty_cash`, `_detail`, `_evidence`, `tr_pelaporan_petty_cash`, `_detail`, `_log`, `petty_cash_refill` (migrasi `2026_12_28_090000_expense_petty_cash.php`); `rp_pengajuan_detail` dan `rp_reject_log` mendapat kolom `id_refill` (migrasi `2026_12_28_100000_petty_cash_refill_rp.php`).

Penomoran memakai awalan **EPC-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 11-12-2026.

## 1. Ringkasan

**Pencatatan** = transaksi pengeluaran kas kecil harian milik satu master Petty Cash (baris: COA dari detail master, pengeluaran, spesifikasi, jumlah, nominal, bukti). **Pelaporan** = bundel pencatatan draft satu master dalam satu minggu, diajukan dengan **kontrol saldo** (saldo fisik dihitung user dibanding saldo seharusnya hasil hitung server). **Approval** satu tingkat: Approve membentuk **jurnal beban** (Dr COA beban per baris, Cr COA kas kecil master) dan **dokumen refill** yang masuk **Request Payment**; setelah dibayar di **Payment** (jurnal Dr kas kecil, Cr bank), refill ditandai Paid dan budget petty cash terbebas. Satu entitas: tanpa company dan jurnal inter-company `[KEP]`.

## 2. Aktor dan hak menu (tidak diberikan otomatis)

| Aktor | Menu | Aksi |
|---|---|---|
| Pencatat | `petty_cash_transaksi` | lihat, tambah, ubah, hapus |
| Pelapor | `petty_cash_pelaporan` | lihat, tambah (buat dan ajukan) |
| Approver | `approval_petty_cash` | lihat, approve (approver yang ditunjuk master dipaksa server) |
| Finance | `request_payment`, `payment` | sudah ada; refill muncul di sana |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| EPC-FR-01 | Daftar Transaksi (server-side): checkbox, No, No Pencatatan, No Pelaporan, Tanggal, Request By, Keterangan, Nominal, Status (Draft, Waiting Approval, Approved), Aksi Lihat/Edit/Hapus sesuai hak; filter status dan pencarian | `[RE-K]` index |
| EPC-FR-02 | "Tambah Pencatatan" membuka pilihan master petty cash (nama, keterangan, budget, sisa); master tanpa detail COA tidak muncul | `[RE-K]` |
| EPC-FR-03 | Form pencatatan: kotak Budget / Budget Terpakai / Sisa Budget; No otomatis (`PCP-YYYY-NNNN`), Tanggal, Request By, Keterangan; tabel item (COA dari detail master, Pengeluaran terisi dari jenis pengeluaran, Spesifikasi, Jumlah, Nominal, Total, Evidence); simulasi jurnal | `[RE-K]` form |
| EPC-FR-04 | Tanggal hari ini atau mundur sampai awal bulan berjalan; tidak ke depan | `[USULAN]` (Sendigs: terkunci hari ini) |
| EPC-FR-05 | Jumlah bilangan bulat 1–9999; nominal > 0, maksimal 999.999.999 dengan 2 desimal; total baris dan grand total dihitung server | `[RE-K]` + `[USULAN]` |
| EPC-FR-06 | Setiap baris wajib minimal 1 evidence, maksimal 5 per baris, PDF/JPG/PNG/XLS/XLSX maksimal 5 MB, tersimpan privat | `[RE-K]` |
| EPC-FR-07 | Peringatan bila Grand Total melebihi Sisa Budget; tetap dapat disimpan (draft) | `[RE-K]` |
| EPC-FR-08 | Edit dan Hapus hanya untuk pencatatan Draft yang belum masuk pelaporan aktif, oleh pembuat atau Superadmin | `[RE-K]` + `[USULAN]` |
| EPC-FR-09 | "Buat Pelaporan" dari pencatatan yang dicentang: satu master, satu minggu (Senin–Minggu), Draft, belum masuk pelaporan aktif, milik sendiri; nomor `RPC-YYYY-NNNN`; pembuat dicatat | `[RE-K]` + `[USULAN]` |
| EPC-FR-10 | Daftar Pelaporan: No, No Pelaporan, Periode, Petty Cash, Pencatatan, Total Periode, Kontrol Saldo (Sesuai atau Selisih), Status; alasan penolakan tampil; aksi Ajukan, Detail, Cetak | `[RE-K]` |
| EPC-FR-11 | Konfirmasi Ajukan: ringkasan, Total Budget − Grand Total − pengeluaran lain belum di-refill = Saldo seharusnya (hitung server); input Saldo Petty Cash (wajib, ≥ 0); selisih ≠ 0 diberi peringatan dan **wajib beralasan** | `[RE-K]` + `[KEP]` default |
| EPC-FR-12 | Ajukan: Pelaporan dan pencatatannya menjadi Waiting; tidak dapat diubah lagi | `[RE-K]` |
| EPC-FR-13 | Approval: antrean Menunggu dan Riwayat keputusan; halaman review memuat ringkasan, kontrol saldo, panel pencatatan dengan evidence, preview jurnal, info refill | `[RE-K]` |
| EPC-FR-14 | Approve (satu transaksi): jurnal per pencatatan ke `tr_jurnal` (`jenis_transaksi = Petty Cash`, tanggal = tanggal pencatatan, Dr beban per baris, Cr COA kas kecil master), pencatatan Approved, dokumen refill `RFC-YYYY-NNNN` dibuat; gagal di mana pun = batal seluruhnya | `[RE-K]` |
| EPC-FR-15 | Reject: alasan 10–500 karakter; Pelaporan Reject (final); pencatatan kembali Draft dan dapat dibundel ulang; pelaku dan waktu dicatat | `[RE-K]` + `[USULAN]` |
| EPC-FR-16 | Approver: bila master punya approver, hanya dia (dan Superadmin) yang dapat memutuskan; bila kosong, pemegang hak Approve; pembuat pelaporan tidak memutuskan pelaporannya sendiri (kecuali Superadmin) | `[KEP]` |
| EPC-FR-17 | Cetak PDF "Laporan Pengeluaran Kas Kecil" dari server (info, kontrol saldo, daftar pencatatan beserta baris dan nama bukti, tanda tangan) | `[RE-K]` + `[KEP]` |
| EPC-FR-18 | Budget terpakai = pencatatan master itu yang belum ter-refill (refill belum Paid); master yang sudah dipakai pencatatan tidak dapat dihapus | `[RE-K]` + `[USULAN]` |
| EPC-RF-01 | Request Payment menampilkan refill disetujui; Finance memilih satu atau lebih lalu mengisi rekening tujuan, admin, penanggung admin; satu batch PGJ, satu transfer; tanpa PPN/PPh | `[KEP]` |
| EPC-RF-02 | Approval Request Payment menampilkan item refill; keputusan per item; tolak membuka kunci dan mencatat riwayat | `[KEP]` |
| EPC-RF-03 | Payment refill: jurnal Dr COA kas kecil master sebesar total, Cr bank; tanpa pilihan akun beban; refill ditandai Paid (tanggal, pelaku, nomor payment) | `[KEP]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| EPC-NFR-01 | Semua endpoint memeriksa izin menu di server; penulisan memakai POST/DELETE |
| EPC-NFR-02 | Penulisan dalam transaksi dengan kunci baris; nomor dikunci dan UNIQUE; satu pencatatan hanya di satu pelaporan aktif (UNIQUE `aktif_key`); satu refill per pelaporan dan satu batch aktif per refill |
| EPC-NFR-03 | Angka uang memakai aritmetika desimal presisi; saldo seharusnya, total, dan jurnal dihitung server, bukan dari klien |
| EPC-NFR-04 | Bukti divalidasi isi dan ukuran, disimpan privat, diunduh lewat `/documents/petty_cash/{id}` dengan cek hak; berkas dibuang bila transaksi gagal, diganti, atau dihapus |
| EPC-NFR-05 | Menu baru tidak diberi hak otomatis; teks pengguna tidak dirender sebagai HTML |

## 5. Rancangan database

`tr_expense_petty_cash` (nomor, tanggal, master, request_by, keterangan, grand_total, status draft/waiting/approved), `tr_expense_petty_cash_detail`, `tr_expense_petty_cash_evidence`; `tr_pelaporan_petty_cash` (periode, grand_total, saldo_seharusnya, saldo_petty_cash, selisih_saldo, alasan_selisih, status draft/waiting/approved/reject, approver_id, alasan_reject, pelaku submit/approve/reject), `tr_pelaporan_petty_cash_detail` (UNIQUE `aktif_key`), `tr_pelaporan_petty_cash_log`; `petty_cash_refill` (nomor, id_pelaporan UNIQUE, total, status disetujui/paid, paid_*). Nominal `decimal(20,2)`; pelaku `id_user` integer.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | `save()` menimpa pencatatan waiting/approved (jurnal terhapus, grand total tidak sinkron) | Edit/hapus hanya Draft yang belum dilaporkan, dikunci baris |
| 2 | Approve/reject tanpa cek approver, tanpa larangan setuju sendiri, approver kosong = siapa pun | Approver master dipaksa server; pembuat tidak memutuskan sendiri (kecuali Superadmin) |
| 3 | Approve tanpa kunci/`WHERE status`; Request Payment dibuat di luar transaksi dan kegagalannya ditelan | Kunci baris; refill dibuat dalam transaksi approve |
| 4 | Nama berkas bukti dari klien dipakai mentah (path traversal saat hapus, file orang lain bisa ditempel); folder `assets/expense_petty_cash/` publik | Bukti lewat `QuotationFiles` (cek isi, ukuran), privat, diunduh dengan cek hak, tanpa orphan |
| 5 | `coa_code` dan `petty_cash_id` dari klien tidak divalidasi; nominal tanpa batas atas | COA harus ada di detail master; master tidak dapat diganti; batas jumlah/nominal |
| 6 | XSS tersimpan (`request_by`, `keterangan`, `file_url` di cetak) | Vue dan Blade meng-escape |
| 7 | Nomor dikunci sebelum transaksi dimulai; nomor jurnal tanpa kunci | Nomor di dalam transaksi + UNIQUE |
| 8 | `create_pelaporan` memakai master record pertama, periode dari tanggal pertama, bundel pencatatan orang lain | Satu master, satu minggu, milik sendiri, status dan duplikasi diperiksa |
| 9 | `delete` dan `retry_journal` menerima GET; `journal_status` | Hapus lewat DELETE; jurnal atomik saat Approve, tanpa `journal_status`/retry |
| 10 | Status `reject` pencatatan tak pernah terisi | Dibuang; reject pelaporan mengembalikan pencatatan ke Draft |
| 11 | Reject tidak mencatat pelaku dan waktu | `rejected_by`, `rejected_date`, riwayat |
| 12 | Izin `Expense_Petty_Cash.Approve` tidak ada di dump (menu approval memakai `Approval_Expense_Petty_Cash.*`) | Menu approval sendiri dengan aksi approve |
| 13 | Cetak HTML + `window.print()` dengan pdf.js/SweetAlert dari CDN | PDF server tanpa CDN |
| 14 | Selisih saldo hanya peringatan | Selisih ≠ 0 wajib beralasan `[KEP]` default |
| 15 | Company STM/VUCA/SUSTAIN dan jurnal Hutang/Piutang antar-company | Satu entitas `[KEP]` |

## 7. Di luar cakupan

Multi-company dan jurnal inter-company, Petty Cash VUCA/Sustain (Payment Hutang), Report Petty Cash, Jurnal Payment Petty Cash, Jurnal All, migrasi data Sendigs lama, notifikasi, ekspor.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-EPC-01 | Selisih saldo ≠ 0: cukup peringatan seperti Sendigs, atau wajib beralasan (usulan) atau diblokir? |
| Q-EPC-02 | Tanggal pencatatan boleh mundur dalam bulan berjalan (usulan) atau dikunci hari ini seperti Sendigs? |
| Q-EPC-03 | Periode pelaporan Sendigs berlabel Senin–Jumat; Labmania memakai satu minggu penuh (Senin–Minggu) dan menerima pencatatan akhir pekan. Benar? |
| Q-EPC-04 | Beban dijurnal saat Approve pelaporan (seperti Sendigs) lalu refill Dr kas kecil/Cr bank saat bayar. Benar, bukan beban dijurnal saat bayar? |
| Q-EPC-05 | Apakah refill yang sudah disetujui dan menunggu bayar perlu dapat dibatalkan, dan oleh siapa? |
| Q-EPC-06 | Master Petty Cash tidak menyimpan rekening: Finance mengisi rekening tujuan tiap kali mengajukan refill. Perlu rekening tetap per master? |
