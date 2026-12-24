# Kebutuhan Fungsional & Non-Fungsional — Laporan Expense (Direct Expense dan Expense Report dari Kasbon PR) dengan Approval Finance/Management Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 10-12-2026
- **Sumber:** modul `expense` aplikasi Sendigs Finance, halaman `expense/index` tab Laporan Expense `[RE-E]`, dibaca langsung dari kode (`application/modules/expense/controllers/Expense.php`: `index` 1474, `create` 1575, `create_report` 1624, `save`/`saveExpenseWithFiles` 2350-3112, `approve` 2223-2342, `delete` 3115, `reject` 4393, `reject_manage` 4476, `get_dat_expense_data` 5992-6148, `_render_expense_status_badge` 5531; views `index.php`, `form.php`, `form_report.php`), `All_model::GetAutoGenerate`, dan skema `specs_non_operation_cloning/docs/database/expense.schema.sql` (`tr_expense`, `tr_expense_detail`, `tr_expense_detail_file`). Bukan permintaan BA Labmania.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Expense › Input Expense**, **Expense › Expense List**; **Approval Non Operation › Approval Expense Finance**, **Approval Expense Management**.
- **Modul terkait:** Kasbon PR (sumber Expense Report), Master COA (jenis Expense), Role & Permission, Activity Log. Pengajuan Biaya dan Expense Report program tidak disentuh (terikat Penjualan Program).
- **Rencana 22-12-2026:** popup Tambah Expense Report mendapat tab Pengajuan Biaya di samping Kasbon PR. Rancangan: `docs-to-be/fr-nfr-expense-satu-pintu.md` (ESP-). Tab Pengembalian Kasbon dan Lebih Expense untuk Kasbon PR dirancang di ESP-FR-21 sampai ESP-FR-24; aturan lain di dokumen ini tidak berubah.
- **Database:** `expense_lap`, `expense_lap_detail`, `expense_lap_lampiran`, `expense_lap_log` (migrasi `2026_12_25_090000_expense_lap.php`).

Penanda: `[RE-E]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis. Awalan **ELP-**.

## 1. Ringkasan

Dua jenis dokumen dalam satu tabel. **Direct Expense**: pengeluaran tanpa kasbon. **Expense Report**: realisasi atas kasbon PR yang sudah **Approved**; selisih kasbon dan expense dihitung server. Pengaju mengisi baris realisasi (COA dan bukti per baris), **Finance** menyetujui, lalu **Management**.

```
Direct Expense / Expense Report ─ Input ─► Menunggu Approval Finance ─ setuju ─► Menunggu Approval Management ─ setuju ─► Disetujui
                                                │                                        │
                                                └── tolak ─► Ditolak Finance             └── tolak ─► Ditolak Management
                                                              └── pengaju revisi + ajukan ulang ─► kembali ke Menunggu Approval Finance
```

Selisih pada Expense Report yang Disetujui hanya dicatat dan diberi penanda "Menunggu Pengembalian" (lebih kasbon) atau "Menunggu Reimburse" (expense melebihi kasbon). Prosesnya belum ada modulnya.

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengaju | `expense_lap`: lihat (dokumen sendiri), tambah, ubah (edit/revisi), hapus (batalkan) |
| Pembaca semua dokumen | `expense_lap_list`: lihat |
| Finance | `approval_expense_lap_finance`: lihat, approve |
| Management | `approval_expense_lap_management`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| ELP-FR-01 | Input Expense: daftar dokumen sendiri (Superadmin semua), kolom No Dokumen, Tanggal, Nama Pemohon, Total Realisasi, Approval, Approval Date, Keterangan, Status, Aksi; cari; dokumen dibatalkan tidak tampil | `[RE-E]` |
| ELP-FR-02 | Tombol Tambah Expense (Direct) dan Tambah Expense Report (dari kasbon) hanya untuk pemegang hak tambah | `[RE-E]` |
| ELP-FR-03 | Expense List: seluruh dokumen, tanpa tombol Tambah | `[RE-E]` + `[USULAN]` (Sendigs: hak lihat-semua hard-coded username `finance`) |
| ELP-FR-04 | Badge status: Menunggu Approval Finance, Menunggu Approval Management, Disetujui, Ditolak Finance/Management (+alasan); catatan "Menunggu Pengembalian/Reimburse" untuk selisih | `[RE-E]` |
| ELP-FR-05 | Aksi per baris: Print, View, Edit (menunggu Finance atau ditolak), Batalkan | `[RE-E]` + `[USULAN]` (Sendigs: Hapus keras) |
| ELP-FR-06 | Form: No Dokumen (otomatis), Tanggal, Informasi (wajib), Transfer ke (Bank, No Rekening, Nama Rekening, opsional), tabel baris realisasi (Tanggal, Deskripsi, Qty, Harga, Total, COA, Bukti, Keterangan), Total Expense | `[RE-E]` |
| ELP-FR-07 | Total baris, Total Expense, Total Kasbon, dan Selisih dihitung server; angka dari klien diabaikan | `[USULAN]` (Sendigs: dari klien) |
| ELP-FR-08 | COA per baris wajib dari Master COA jenis Expense dan ada di GL level 5 | `[RE-E]` + `[USULAN]` |
| ELP-FR-09 | Expense Report: kasbon dipilih dari kasbon PR **Approved** milik pengaju (Superadmin semua) yang belum dilaporkan; baris kasbon menjadi usulan realisasi yang boleh diubah | `[RE-E]` + `[USULAN]` |
| ELP-FR-10 | Expense Report: Total Kasbon terkunci dari kasbon; Selisih = Kasbon − Expense; keterangan selisih wajib bila selisih tidak nol | `[RE-E]` + `[USULAN]` |
| ELP-FR-11 | Expense Report: bukti wajib pada setiap baris; Direct Expense: bukti opsional; maksimal 2 bukti per baris (pdf, jpg, png, doc, docx, xls, xlsx; 5 MB; isi sesuai ekstensi), privat, dibuang bila simpan gagal | `[RE-E]` + `[USULAN]` |
| ELP-FR-12 | Nomor `ER-YYYY-NNNNN` reset tahunan, dikunci dan unik, berhenti di 99999 | `[RE-E]` + `[USULAN]` |
| ELP-FR-13 | Satu kasbon hanya satu Expense Report aktif; ditolak tetap memegang kasbon (boleh direvisi); dibatalkan melepas kasbon | `[USULAN]` |
| ELP-FR-14 | Approval Finance: antrean dokumen menunggu Finance, lalu diteruskan ke Management | `[RE-E]` |
| ELP-FR-15 | Approval Management: hanya dokumen yang sudah lolos Finance | `[RE-E]` + `[USULAN]` |
| ELP-FR-16 | Tolak wajib beralasan di kedua level; keputusan final untuk tahap itu | `[USULAN]` |
| ELP-FR-17 | Pengaju tidak menyetujui atau menolak dokumennya sendiri di level mana pun, kecuali Superadmin | `[RE-E]` + `[USULAN]` (Sendigs: admin dikecualikan, Finance dan Direktur bisa orang sama) |
| ELP-FR-18 | Dokumen ditolak dapat direvisi lalu diajukan ulang dari level 1 dengan nomor yang sama; persetujuan dan alasan tolak di baris utama dibersihkan, tetap ada di riwayat | `[RE-E]` + `[USULAN]` |
| ELP-FR-19 | Edit dan Batalkan hanya saat menunggu Finance atau ditolak, hanya oleh pembuat atau Superadmin; baris diganti utuh; bukti lama hanya yang dipertahankan; Batalkan wajib beralasan | `[USULAN]` |
| ELP-FR-20 | Detail: informasi, transfer, baris dengan bukti, ringkasan selisih, status approval per level, riwayat; alert "Alasan Penolakan!" | `[RE-E]` + `[USULAN]` |
| ELP-FR-21 | Cetak PDF A4: Informasi, Detail Realisasi, Informasi Bank, tanda tangan Mengajukan, Finance, Management dengan nama dan tanggal sebenarnya | `[RE-E]` + `[USULAN]` |
| ELP-FR-22 | Kasbon List menampilkan penanda "Dilaporkan: No ER" untuk kasbon yang punya Expense Report aktif | `[USULAN]` |
| ELP-FR-23 | Pembuatan, ubah, ajukan ulang, batal, setuju, tolak, dan cetak tercatat di Activity Log; riwayat keputusan di `expense_lap_log` | `[STD]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| ELP-NFR-01 | Semua endpoint memeriksa izin menu di server; hak Finance tidak berlaku untuk Management dan sebaliknya; hak lihat tidak membuka tambah, ubah, atau batalkan |
| ELP-NFR-02 | Buat, ubah, batalkan, dan putus atomik dengan kunci baris; dua keputusan bersamaan atas dokumen yang sama hanya satu yang berhasil; dua report untuk satu kasbon tidak mungkin (kunci kasbon + `aktif_key` UNIQUE) |
| ELP-NFR-03 | Angka uang memakai aritmetika desimal presisi; query berparameter tanpa SQL mentah dan tanpa endpoint tulis generik; teks pengguna tidak dirender sebagai HTML |
| ELP-NFR-04 | Bukti hanya dapat dibuka pembuat, Superadmin, pemegang hak Expense List, dan approver |
| ELP-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`expense_lap` (`no_doc` unik, `jenis` direct|kasbon, `id_kasbon` FK `kasbon_pr` nullable, `no_kasbon`, `tgl_doc`, `informasi`, `bank`, `no_rekening`, `nama_rekening`, `total_kasbon`, `total_expense`, `selisih`, `keterangan_selisih`, `phase`, `app_finance_*`, `catatan_finance`, `app_management_*`, `catatan_management`, `tolak_*`, `closed_*`, `aktif_key` unik, audit). `expense_lap_detail` (`id_expense` FK, `tanggal`, `deskripsi`, `qty`, `harga`, `total`, `coa`, `nm_coa`, `keterangan`). `expense_lap_lampiran` (`id_expense` FK, `id_detail` FK, `nama_file`, `file_path`). `expense_lap_log` (`aksi`, `actor`, `date`, `note`). Status eksplisit di `phase` (`menunggu_finance`, `menunggu_management`, `disetujui`, `ditolak_finance`, `ditolak_management`, `dibatalkan`) menggantikan `status` + `sts_finance` + `sts_reject*` Sendigs.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Hampir semua method tanpa cek hak di server (`save`, `approve`, `reject`, `delete`, `save_pengembalian_dana`); hak hanya menyembunyikan tombol | Semua endpoint cek hak menu per aksi |
| 2 | View, edit, print, review tanpa cek pemilik (IDOR); `save` memperbarui `id` dari POST dan detail memakai `no_doc` dari POST | Pemilik, hak lihat-semua, atau approver diperiksa server; semua detail berdasar id header |
| 3 | `reject_manage` menulis ke tabel mana pun dari POST; `reject` dan `approve` tanpa cek status | Tidak ada endpoint tulis generik; fase harus sesuai level; keputusan final; kunci baris |
| 4 | Pemisahan tugas hanya creator ≠ approver dan admin dikecualikan; Finance dan Direktur bisa orang yang sama | Dilarang menyetujui sendiri di kedua level kecuali Superadmin; hak per level terpisah |
| 5 | `total_expense`, `total_kasbon`, `kasbon[]`, `expense[]`, `lebih_bayar`, `kurang_bayar` dari klien dan header tidak dicocokkan dengan detail | Dihitung server; total kasbon dari kasbon PR |
| 6 | Edit tidak memeriksa status dan mereset dokumen yang sudah disetujui ke status 0 | Edit hanya saat menunggu Finance atau ditolak |
| 7 | `delete` tanpa cek status atau pemilik; tidak membersihkan jurnal, file, dan lampiran | Batal lunak dengan alasan, hanya saat menunggu Finance atau ditolak |
| 8 | Baris yang dihapus di UI tidak ikut terhapus saat update (`delete(... no_doc => user_id)` salah sasaran) | Baris diganti utuh dalam transaksi |
| 9 | Satu kasbon dapat dilaporkan berkali-kali dan sebagian jalur tidak mengecek pemilik | Satu report aktif per kasbon; hanya kasbon Approved milik pengaju |
| 10 | Nomor `SELECT` lalu `UPDATE` tanpa kunci; `no_doc` tanpa UNIQUE | Dikunci, unik, berhenti di 99999 |
| 11 | Upload `allowed_types='*'`; `bukti_pengembalian` terbuka tanpa login; `existing_files_*` dari klien menentukan file yang dihapus | Tipe, ukuran, dan isi divalidasi; privat; hanya bukti milik dokumen yang dapat dipertahankan |
| 12 | XSS tersimpan (`informasi` dan `nama` dirender sebagai HTML); CSRF dimatikan | Vue meng-escape; CSRF Laravel aktif |
| 13 | Hak lihat-semua memakai username `finance`; petty cash lama memakai `user_id() !== '7'` | Lewat hak menu Expense List |
| 14 | `$bank_options` dihitung tapi tak terpakai; `get_dat_approval_expense` tanpa `echo`; `approval` kosong saat insert dari form report | Tidak dibawa |
| 15 | Approve Direktur menerbitkan jurnal `tr_jurnal` (3 company) dengan akun piutang kasbon tidak seimbang (`1103-01-14` vs `1103-01-15`) | Tidak ada jurnal di irisan ini |

## 7. Di luar cakupan

Tab **Pengembalian Kasbon** (upload bukti, verifikasi Finance, jurnal pengembalian) dan tab **Lebih Expense (Reimburse)** via Request Payment (butuh sumber baru di `rp_pengajuan_detail`), jurnal `tr_jurnal` dan tiga company, petty cash lama, expense project Consultant, pembayaran PO/PIB, potong budget (Sendigs sendiri tidak memotong budget di alur ini), export Excel, notifikasi, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-ELP-01 | Expense Report dibolehkan atas kasbon Approved karena Request Payment dan Payment kasbon PR belum ada. Setelah tersambung, apakah syaratnya diganti Paid? |
| Q-ELP-02 | Selisih hanya dicatat. Siapa yang menangani pengembalian lebih kasbon dan reimburse kurang bayar, dan lewat modul apa? Rancangan 22-12-2026: pengembalian lewat ESP-FR-21 sampai ESP-FR-23, reimburse lewat Request Payment (ESP-FR-24); belum diimplementasikan. |
| Q-ELP-03 | Akun jurnal piutang kasbon di Sendigs tidak seimbang (`1103-01-14` vs `1103-01-15`) dan memakai 3 company; akun dan company mana yang dipakai Labmania? |
| Q-ELP-04 | Sendigs menyebut tahap kedua "Direktur"; di Labmania dinamai Management seperti Kasbon PR. Sesuai? |
| Q-ELP-05 | Awalan nomor `ER-` sama dengan Expense Report program yang sudah ada; perlu awalan berbeda (mis. `EL-`)? |
| Q-ELP-06 | Bank dan rekening opsional di sini (Sendigs mengisinya dari data karyawan). Perlu diwajibkan? |
| Q-ELP-07 | Nama sub-menu "Expense" dan posisinya di Non Operation; apakah sesuai? |
