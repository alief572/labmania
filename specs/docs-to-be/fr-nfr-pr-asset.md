# Kebutuhan Fungsional & Non-Fungsional — PR Asset dan Approval PR Asset Management Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 10-12-2026
- **Sumber:** modul `pr_asset` aplikasi Sendigs Finance `[RE-K]`, dibaca langsung dari kode (`application/modules/pr_asset/views/pr.php`, `add_pr.php`, `approval_pr_head.php`, `view.php`, `print_pr_asset.php`, `models/Pr_asset_model.php`, `controllers/Pr_asset.php` baris 731–821, `application/helpers/pr_progress_helper.php`) dan dump `backup_sendigs.sql` (skema `tran_pr_header`, `tran_pr_detail`, menu, permission). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi RE terstruktur (`specs_non_operation_cloning/docs/modules/pr_asset/`) **belum dibuat**. Controller Sendigs juga memuat salinan modul Asset (kategori, depresiasi, jurnal, generate asset); itu bukan PR dan tidak dibawa.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Purchase Request › PR Asset**; **Approval Non Operation › Approval PR Asset Management**.
- **Modul terkait:** Asset Planning (`asset_planning`, sumber rencana), Master Departemen, Role & Permission, Activity Log. Tahap sesudah Disetujui (Metode Pembelian, PO, Kasbon, Direct Payment, Request Payment) **belum ada** di Labmania.
- **Database:** `pr_asset_header`, `pr_asset_detail` (migrasi `2026_12_22_090000_pr_asset.php`); mengubah `asset_planning.no_pr` dan menulis `asset_planning_log`.

Penomoran memakai awalan **PRA-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Satu PR = satu rencana asset yang **Disetujui** = satu barang (tanpa supplier, PPN, diskon, atau tabel item dinamis). Pembuat memilih rencana di halaman **Add PR**, mengisi **Tanggal Dibutuhkan** dan **Dokumen Pendukung**, lalu PR menunggu satu tingkat approval **Management**. PR yang disetujui berhenti di "Menentukan Metode Pembelian".

```
Rencana Disetujui ─ Add PR ─► Waiting Approval Management ─ setuju ─► Disetujui ─► (Metode Pembelian: modul lain)
                                      │
                                      ├── tolak ─► Ditolak  ──┐  rencana dilepas (no_pr dikosongkan),
                                      └── batalkan ─► Dibatalkan ┘  dapat dibuatkan PR baru
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pembuat PR | `pr_asset`: lihat (daftar milik sendiri, detail, cetak), tambah (Add PR), hapus (Batalkan) |
| Management | `approval_pr_asset_management`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PRA-FR-01 | Daftar "Indeks Of PR Assets": kartu Alur PR Asset dan legenda titik; kolom No PR, Nama Barang, Departemen, Request By, Tanggal PR Dibuat, Progress PR, Option Action; cari; PR dibatalkan tidak tampil; non-Superadmin hanya PR miliknya | `[RE-K]` |
| PRA-FR-02 | Progress PR dua tahap (PR — Management, Metode Pembelian) dengan titik berwarna dan badge status, dihitung dari kolom tanpa menulis ke DB saat halaman dibuka | `[RE-K]` + `[USULAN]` (Sendigs menulis `tb_pr_stage_log` saat render) |
| PRA-FR-03 | Add PR: daftar rencana asset Disetujui, belum ber-PR, belum dihapus; kolom Nama Barang, Department, Qty, Created By, Created Date, Option; pencarian di semua kolom teks | `[RE-K]` + `[USULAN]` (Sendigs hanya mencari id) |
| PRA-FR-04 | Tombol + membuka baris isian: Budget, Rencana Beli, Keterangan, COA, Qty dan Nilai PR (terkunci), Tgl Dibutuhkan (wajib), Dokumen Pendukung (wajib, satu berkas), tombol centang hijau, konfirmasi | `[RE-K]` |
| PRA-FR-05 | Qty, nilai PR, nama barang, dan COA dibaca server dari rencana; isian klien untuk kolom itu diabaikan. Nilai PR = total budget rencana | `[USULAN]` (Sendigs mempercayai POST; semantik total vs per unit tidak konsisten) |
| PRA-FR-06 | PR dan dokumen dibuat dalam satu permintaan atomik; berkas divalidasi (pdf, jpg, png, doc, docx, xls, xlsx, maksimal 5 MB, isi sesuai ekstensi), disimpan privat, dibuang bila PR gagal dibuat | `[USULAN]` (Sendigs: dua permintaan, semua tipe berkas, folder web) |
| PRA-FR-07 | Rencana dikunci baris saat PR dibuat; rencana tidak Disetujui, sudah dihapus, atau sudah ber-PR ditolak; dua pembuatan beruntun untuk satu rencana hanya satu yang berhasil | `[USULAN]` |
| PRA-FR-08 | Nomor `PRAyyNNNN` reset tahunan, dikunci dan unik, berhenti di 9999 | `[RE-K]` + `[USULAN]` |
| PRA-FR-09 | Tanggal dibutuhkan harus tanggal valid dan tidak sebelum hari ini | `[USULAN]` |
| PRA-FR-10 | Detail PR: informasi PR, rencana asal, dokumen pendukung (unduh privat), status approval Management, Progress PR | `[RE-K]` + `[USULAN]` (detail Sendigs hanya salinan form Asset Planning) |
| PRA-FR-11 | Approval satu tingkat Management: antrean Menunggu approval dengan baris keputusan per PR (COA, Qty Barang, Nilai PR, Tgl Dibutuhkan, ACTION Approve/Reject, REASON REJECT, tombol centang) dan tab Riwayat keputusan | `[RE-K]` |
| PRA-FR-12 | Keputusan hanya saat Waiting Approval Management dan final; Reject wajib beralasan | `[USULAN]` (Sendigs: validasi alasan tidak pernah jalan, keputusan bisa menimpa) |
| PRA-FR-13 | Pembuat tidak memproses PR sendiri kecuali Superadmin | `[USULAN]` |
| PRA-FR-14 | PR ditolak melepas rencana (`asset_planning.no_pr` dikosongkan) sehingga dapat dibuatkan PR baru; PR ditolak tetap tersimpan sebagai riwayat dengan alasannya | `[USULAN]` (Sendigs: rencana terkunci selamanya) |
| PRA-FR-15 | Batalkan PR (hak Hapus, alasan wajib) hanya saat Waiting Approval Management, oleh pembuat atau Superadmin; melepas rencana | `[USULAN]` |
| PRA-FR-16 | Tidak ada edit PR; salah isi diperbaiki dengan batalkan lalu buat ulang | `[RE-K]` (edit Sendigs tidak terhubung dari UI dan tanpa cek status) |
| PRA-FR-17 | Cetak PDF A4: kop perusahaan, pita "PR ASSET", No. PR dan PR Date, tabel (No., Nama Asset, COA, Qty, Nilai PR Total, Nilai / Unit, Tgl Dibutuhkan), tanda tangan Dibuat, Diperiksa, Diketahui Oleh dengan nama dan tanggal pembuat dan penyetuju sebenarnya | `[RE-K]` + `[USULAN]` |
| PRA-FR-18 | Pembuatan, penyetujuan, penolakan, pembatalan, dan cetak tercatat di Activity Log dengan nomor PR; riwayat rencana mencatat `pr_dibuat` dan `pr_dilepas` | `[STD]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| PRA-NFR-01 | Semua endpoint memeriksa izin menu di server; hak Approval tidak berlaku untuk Add PR dan sebaliknya |
| PRA-NFR-02 | Buat, putus, dan batalkan atomik dengan kunci baris; dua keputusan bersamaan atas PR yang sama hanya satu yang berhasil |
| PRA-NFR-03 | Query berparameter, tanpa SQL mentah; teks pengguna tidak dirender sebagai HTML |
| PRA-NFR-04 | Dokumen pendukung hanya dapat dibuka pembuat, Superadmin, dan pemegang hak Approval |
| PRA-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`pr_asset_header` (`id`, `no_pr` unik, `id_asset_planning` FK `asset_planning`, `code_plan`, `id_dept` FK `ms_departemen`, `tgl_pr`, `dokumen_path`, `dokumen_nama`, `metode_pembelian` cadangan, `app_by/date`, `catatan_app`, `tolak_by/date`, `alasan_tolak`, `closed_by/date`, `alasan_close`, audit). `pr_asset_detail` (`id_pr_asset` FK, `id_barang` = `code_plan`, `nm_barang`, `no_coa`, `nm_coa`, `qty`, `nilai_pr`, `tgl_dibutuhkan`), satu baris per PR seperti `tran_pr_detail` agar PR multi-barang dan migrasi data nanti cocok. Status diturunkan dari kolom: `closed_date` → Dibatalkan, `tolak_by` → Ditolak, `app_by` → Disetujui, selain itu Waiting Approval Management.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Kode memuat 3 level approval (Head, Cost Control, Management); di produksi hanya Management aktif | Satu level: Management |
| 2 | `approve_pr`, `reset_pr_asset`, `upload_dokumen_pendukung`, `edit_asset` tanpa hak, status, atau kepemilikan | Semua endpoint cek hak menu, status, dan kepemilikan, dengan kunci baris |
| 3 | Keputusan dapat menimpa; Management menyetujui PR yang ditolak level lain | Keputusan hanya saat menunggu dan final |
| 4 | Alasan reject tidak wajib (pembanding `'N'` vs `'D'`) | Wajib |
| 5 | Tanpa cek rencana saat membuat PR; dua PR dari satu rencana; qty dan nilai dari POST | Rencana dikunci dan divalidasi; qty dan nilai dari server |
| 6 | Nomor `MAX()+1` tanpa kunci dan tanpa unik | Dikunci, unik, berhenti di 9999 |
| 7 | Upload semua tipe ke folder web; dua permintaan, gagal upload memicu bug rollback yang menyisakan rencana terkunci | Satu permintaan, berkas tervalidasi dan privat, dibuang bila gagal |
| 8 | PR ditolak final dan rencana terkunci selamanya | Rencana dilepas; PR baru dapat dibuat |
| 9 | Tidak ada pembatalan PR | Batalkan saat menunggu approval, alasan wajib |
| 10 | Detail dan Edit adalah salinan form Asset Planning; `view/{id}` memakai id header untuk mencari id detail | Detail PR sebenarnya; semua lewat id header |
| 11 | SQL disambung mentah (`add_pr`, `print_pr_asset`, DataTables), XSS tersimpan, tanpa CSRF | Query berparameter, di-escape, CSRF bawaan |
| 12 | Daftar menulis ke `tb_pr_stage_log` dan N+1 query | Progress dihitung dari kolom, satu query |
| 13 | Cetak: tanda tangan kosong, label "per unit" berisi total | Nama dan tanggal tercetak; kolom Total dan per Unit terpisah |
| 14 | Pelaku berupa id varchar | `id_user` bertipe integer |
| 15 | Method salinan modul Asset (kategori, depresiasi, jurnal, generate asset) terbuka lewat URL `pr_asset/...` | Tidak dibawa |

## 7. Di luar cakupan

Metode Pembelian (PO, Kasbon, Direct Payment), Request Payment dari PR, master supplier dan PPN, pengecekan atau pemotongan sisa budget (Sendigs pun tidak melakukannya), edit PR, export Excel, email atau notifikasi, kartu dashboard, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PRA-01 | Siapa pemegang hak Approve PR Asset (Management/Direktur)? Di Sendigs hanya ditentukan lewat daftar user dan menu |
| Q-PRA-02 | Satu tingkat Management diusulkan sesuai perilaku produksi Sendigs; apakah Finance atau Head perlu ikut menyetujui? |
| Q-PRA-03 | Add PR menampilkan semua rencana Disetujui (seperti Sendigs); perlukah dibatasi ke departemen pembuat? |
| Q-PRA-04 | PR yang sudah Disetujui tidak dapat dibatalkan sampai modul Metode Pembelian ada; bagaimana pembatalan PR Disetujui kelak diatur? |
| Q-PRA-05 | Nilai PR = total budget rencana (di Sendigs ambigu total atau per unit); apakah sesuai, dan perlukah nilai per unit disimpan terpisah? |
| Q-PRA-06 | Menu PR Asset di Purchase Request dan menu approval di Approval Non Operation mengikuti pola PR Departemen; apakah menu approval sebaiknya di tempat lain? |
