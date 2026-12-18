# Kebutuhan Fungsional & Non-Fungsional — Kasbon dari PR dan Approval Kasbon Finance/Management Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 10-12-2026
- **Sumber:** modul `expense` aplikasi Sendigs Finance, bagian Kasbon `[RE-K]`, dibaca langsung dari kode (`application/modules/expense/controllers/Expense.php` method `kasbon*`, `get_pr_non_po`, `get_dat_*kasbon*`; `views/kasbon_list.php`, `kasbon_list_all.php`, `kasbon_form.php`, `kasbon_form_detail.php`, `app_kasbon_manage.php`, `kasbon_list_fin*.php`, `kasbon_pr_{dept,stok,asset}_print.php`), `application/helpers/pr_progress_helper.php`, dan dump `backup_sendigs.sql` (skema `tr_kasbon`, `tr_pr_detail_kasbon`, menu, permission). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi RE terstruktur ada di `specs_non_operation_cloning/docs/modules/expense/` (irisan M1 Kasbon). Rantai sesudah kasbon di Sendigs (Request Payment, Expense Report, pengembalian kelebihan kasbon, verifikasi Finance, Lebih Expense) tidak dibawa di irisan ini.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Kasbon › Input Kasbon**, **Kasbon › Kasbon List**; **Approval Non Operation › Approval Kasbon Finance**, **Approval Kasbon Management**.
- **Modul terkait:** PR Departemen, PR Stok, PR Asset (sumber), Metode Pembelian (menetapkan metode Kasbon), Master COA (jenis Kasbon), Role & Permission, Activity Log. Request Payment dan Expense Report untuk kasbon PR **belum ada**.
- **Database:** `kasbon_pr`, `kasbon_pr_detail`, `kasbon_pr_lampiran`, `kasbon_pr_log` (migrasi `2026_12_24_090000_kasbon_pr.php`).

Penomoran memakai awalan **KPR-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

PR yang sudah **Disetujui** dan bermetode **Kasbon** dijadikan kasbon oleh pengaju. **Finance** menyetujui dan memilih COA kasbon, lalu **Management** menyetujui. Kasbon yang disetujui berhenti di "Menunggu Request Payment" karena modul hilir belum ada. Pengajuan Biaya Labmania terikat ke Penjualan Program (`id_penjualan` wajib), sehingga kasbon PR berdiri sendiri di tabel baru.

```
PR Disetujui + metode Kasbon ─ Input Kasbon ─► Waiting Approval Finance ─ setuju (pilih COA) ─► Waiting Approval Management ─ setuju ─► Approved ─► (Request Payment: modul lain)
                                                       │                                              │
                                                       └── tolak ─► Reject Finance                    └── tolak ─► Reject Management
                                                                       │                                              │
                                                                       └── pengaju revisi + ajukan ulang ─► kembali ke Waiting Approval Finance
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengaju kasbon | `kasbon_pr`: lihat (kasbon sendiri), tambah, ubah (edit/revisi), hapus (batalkan) |
| Pembaca semua kasbon | `kasbon_pr_list`: lihat |
| Finance | `approval_kasbon_pr_finance`: lihat, approve |
| Management | `approval_kasbon_pr_management`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| KPR-FR-01 | Input Kasbon: daftar kasbon sendiri (Superadmin semua), kolom No Kasbon, Tanggal, Nama, Keperluan, Keterangan, Status, Action; cari; kasbon dibatalkan tidak tampil | `[RE-K]` |
| KPR-FR-02 | Kasbon List: seluruh kasbon, kolom Approval Date menggantikan Keterangan, tanpa tombol Tambah | `[RE-K]` |
| KPR-FR-03 | Badge status: Waiting Approval Finance, Waiting Approval Management, Approved, Reject (Finance/Management); alasan tolak tampil di baris | `[RE-K]` |
| KPR-FR-04 | Aksi per baris: Print, View, Edit (menunggu Finance atau ditolak), Batalkan | `[RE-K]` + `[USULAN]` (Sendigs: Hapus) |
| KPR-FR-05 | Form kasbon: No Dokumen (otomatis), Tanggal, Keperluan, Nominal Kasbon (terkunci), Dokumen 1 dan 2, Keterangan, Transfer ke (Bank, Nomor Rekening, Nama Rekening), Kasbon PR Non PO (Jenis PR dan No. PR) | `[RE-K]` |
| KPR-FR-06 | Daftar PR yang dapat dipilih hanya PR **Disetujui**, bermetode Kasbon, belum ditutup, dan belum punya kasbon aktif; jenis PR dari server | `[RE-K]` + `[USULAN]` (Sendigs tanpa filter approval, jenis dari klien) |
| KPR-FR-07 | Item PR dimuat saat PR dipilih: Departemen memakai qty dan harga revisi bila ada, Stok hanya barang yang disetujui, Asset satu baris (nilai PR dibagi qty); dokumen PR ditampilkan | `[RE-K]` |
| KPR-FR-08 | Qty dari PR dan terkunci; harga satuan boleh diisi pengaju; total dan nominal kasbon dihitung server (Grand Total) | `[USULAN]` (Sendigs: nominal diketik manual dan tidak terkait item) |
| KPR-FR-09 | Nominal di atas nilai PR diperbolehkan hanya dengan alasan (maksimal 300 karakter) | `[USULAN]` |
| KPR-FR-10 | Bank, nomor rekening, dan nama rekening wajib diisi | `[USULAN]` (Sendigs opsional) |
| KPR-FR-11 | Dokumen kasbon opsional, maksimal 2 berkas (pdf, jpg, png, doc, docx, xls, xlsx; 5 MB; isi sesuai ekstensi), disimpan privat dan dibuang bila simpan gagal; dokumen PR ditautkan, tidak disalin | `[RE-K]` + `[USULAN]` |
| KPR-FR-12 | Nomor `KS-YYYY-NNNNN` reset tahunan, dikunci dan unik, berhenti di 99999 | `[RE-K]` + `[USULAN]` |
| KPR-FR-13 | Satu PR hanya satu kasbon **aktif**; kasbon ditolak tetap memegang PR (boleh direvisi); kasbon dibatalkan melepas PR | `[USULAN]` (Sendigs: PR terkunci seumur hidup) |
| KPR-FR-14 | Approval Finance: antrean kasbon menunggu Finance; Finance wajib memilih COA dari Master COA jenis Kasbon yang ada di GL level 5, lalu kasbon diteruskan ke Management | `[RE-K]` |
| KPR-FR-15 | Approval Management: hanya kasbon yang sudah lolos Finance; COA Finance tidak berubah | `[RE-K]` + `[USULAN]` (Sendigs: bisa melompati Finance) |
| KPR-FR-16 | Tolak wajib beralasan di kedua level; keputusan final untuk tahap itu dan tidak dapat diulang | `[USULAN]` |
| KPR-FR-17 | Pengaju tidak menyetujui atau menolak kasbonnya sendiri di level mana pun, kecuali Superadmin | `[USULAN]` |
| KPR-FR-18 | Kasbon ditolak dapat direvisi lalu diajukan ulang dari level 1 dengan nomor yang sama; COA, persetujuan, dan alasan tolak di baris utama dibersihkan, tetap ada di riwayat | `[RE-K]` + `[USULAN]` |
| KPR-FR-19 | Edit dan Batalkan hanya saat Waiting Approval Finance atau Reject, hanya oleh pembuat atau Superadmin; terkunci setelah lolos Finance; Batalkan wajib beralasan | `[USULAN]` |
| KPR-FR-20 | Detail kasbon: informasi, transfer, item dengan Grand Total, dokumen kasbon dan PR, status approval per level, riwayat keputusan; alert "Alasan Penolakan!" untuk kasbon ditolak | `[RE-K]` + `[USULAN]` |
| KPR-FR-21 | Cetak PDF A4 per kasbon: Informasi Pengajuan, Detail Pengajuan, Informasi Bank, tanda tangan Mengajukan, Finance, Management dengan nama dan tanggal sebenarnya | `[RE-K]` + `[USULAN]` (Sendigs: nama tetap) |
| KPR-FR-22 | Progress PR bermetode Kasbon: Menunggu Pembuatan Kasbon, Menunggu Approval Kasbon — Finance, Menunggu Approval Kasbon — Management, Menunggu Request Payment; kasbon ditolak tampil merah dengan alasan | `[RE-K]` (`pr_progress_helper.php`) |
| KPR-FR-23 | Pembuatan, ubah, ajukan ulang, batal, setuju, tolak, dan cetak tercatat di Activity Log dengan nomor kasbon; riwayat tiap keputusan di `kasbon_pr_log` | `[STD]` |
| KPR-FR-24 | Pemegang hak lihat Input Kasbon, Kasbon List, atau approval kasbon dapat mengunduh dokumen PR Departemen dan PR Asset yang tampil di kasbon | `[USULAN]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| KPR-NFR-01 | Semua endpoint memeriksa izin menu di server; hak Finance tidak berlaku untuk Management dan sebaliknya; hak lihat tidak membuka tambah, ubah, atau batalkan |
| KPR-NFR-02 | Buat, ubah, batalkan, dan putus atomik dengan kunci baris; dua keputusan bersamaan atas kasbon yang sama hanya satu yang berhasil; dua kasbon untuk satu PR tidak mungkin (kunci PR + `aktif_key` UNIQUE) |
| KPR-NFR-03 | Angka uang memakai aritmetika desimal presisi; query berparameter tanpa SQL mentah dan tanpa endpoint tulis generik; teks pengguna tidak dirender sebagai HTML |
| KPR-NFR-04 | Dokumen hanya dapat dibuka pembuat, Superadmin, pemegang hak Kasbon List, dan approver |
| KPR-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`kasbon_pr` (`no_doc` unik, `jenis_pr`, `id_pr`, `no_pr`, `id_dept` FK, `tgl_doc`, `keperluan`, `keterangan`, `nominal`, `nilai_pr`, `alasan_lebih`, `bank`, `no_rekening`, `nama_rekening`, `coa`, `nm_coa`, `phase`, `app_finance_*`, `catatan_finance`, `app_management_*`, `catatan_management`, `tolak_*`, `closed_*`, `aktif_key` unik, audit). `kasbon_pr_detail` (`id_kasbon` FK, `ref_detail_id`, `nm_barang`, `spec`, `qty`, `unit`, `harga`, `total`). `kasbon_pr_lampiran` dan `kasbon_pr_log` (`aksi`, `actor`, `date`, `note`). Status disimpan eksplisit di `phase` (`menunggu_finance`, `menunggu_management`, `disetujui`, `ditolak_finance`, `ditolak_management`, `dibatalkan`) menggantikan pasangan `status` + `sts_finance` + `sts_reject*` Sendigs.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Hampir semua method tanpa cek hak di server; hak hanya menyembunyikan tombol | Semua endpoint cek hak menu per aksi |
| 2 | View, edit, print, hapus tanpa cek pemilik (IDOR) | Pemilik, hak lihat-semua, atau approver diperiksa di server |
| 3 | Approve tanpa cek status; Management melompati Finance; approve ulang kasbon yang sudah dibayar | Fase harus sesuai level; keputusan final; kunci baris |
| 4 | Tidak ada larangan menyetujui kasbon sendiri | Dilarang di kedua level kecuali Superadmin |
| 5 | `reject_manage` menulis ke tabel mana pun dari POST | Tidak ada endpoint tulis generik |
| 6 | Nominal, harga, dan total dari klien; nominal diketik manual | Nominal dihitung server dari item; lebih dari nilai PR wajib beralasan |
| 7 | `tipe_pr` dan `no_pr` dipercaya klien; PR belum disetujui atau ditolak ikut muncul | Jenis dari server; hanya PR Disetujui bermetode Kasbon |
| 8 | PR terkunci seumur hidup walau kasbon ditolak; baris PR yang dibuang tetap ter-flag | Satu kasbon aktif per PR; ditolak boleh direvisi; dibatalkan melepas PR |
| 9 | `kasbon_delete` merusak flag PR Asset, tanpa cek status atau pemilik | Batalkan lunak dengan alasan, hanya saat menunggu Finance atau ditolak |
| 10 | Edit menurunkan status kasbon yang sudah disetujui; hapus detail memakai `no_doc` dari POST | Edit hanya saat menunggu Finance atau ditolak; berdasar id baris |
| 11 | Nomor `SELECT` lalu `UPDATE` tanpa kunci dan tanpa unik | Dikunci, unik, berhenti di 99999 |
| 12 | Upload semua tipe berkas ke folder web; SQL injection dan XSS tersimpan | Berkas tervalidasi dan privat; query berparameter; Vue meng-escape |
| 13 | Link Print di antrean approval rusak; nama penanda tangan hard-coded di cetak | Link benar; tanda tangan dari approver sebenarnya |
| 14 | Teks sisa (catatan "klik enter", validasi ganda, "Catatan mockup") | Tidak dibawa |
| 15 | Bank opsional dan diprefill dari tabel karyawan | Wajib diisi; tidak ada prefill (tabel karyawan tidak ada di Labmania) |
| 16 | Departemen dari `users.department_id` dikirim klien | Departemen dari PR |

## 7. Di luar cakupan

Request Payment dan Payment dari kasbon PR (butuh perubahan skema `rp_pengajuan_detail`), Expense Report, pengembalian kelebihan kasbon, verifikasi Finance, Lebih Expense/reimburse, direct expense, petty cash, transport, kasbon dari Consultant, jurnal dan pemotongan budget, Monitoring Budget kasbon PR, kartu dashboard, notifikasi, export Excel, kasbon sebagian dari item PR, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-KPR-01 | Siapa pemegang hak Approve Finance dan Management? Di Sendigs hanya ditentukan lewat permission menu tanpa pemisahan per orang |
| Q-KPR-02 | Bank dan rekening wajib diisi tanpa prefill (Sendigs mengambil dari data karyawan). Apakah rekening karyawan perlu disimpan di master? |
| Q-KPR-03 | Nominal di atas nilai PR diperbolehkan dengan alasan; perlukah batas persentase? |
| Q-KPR-04 | COA kasbon hanya dipilih Finance dari Master COA jenis Kasbon; apakah pengaju perlu mengusulkan COA? |
| Q-KPR-05 | Nama sub-menu "Kasbon" dan penempatan menu approval di Approval Non Operation; apakah sesuai? |
| Q-KPR-06 | Kasbon yang sudah Approved tidak dapat dibatalkan dari modul ini; bagaimana pembatalan diatur setelah Request Payment tersambung? |
| Q-KPR-07 | Sambungan ke Request Payment dan Expense Report kasbon PR: apakah `rp_pengajuan_detail` diberi kolom sumber nullable, atau dibuat tabel dokumen penghubung? Debit dan kredit piutang kasbon di Sendigs tidak seimbang (`1103-01-14` dan `1103-01-15`); akun mana yang dipakai Labmania? |
