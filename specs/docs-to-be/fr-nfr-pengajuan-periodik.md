# Kebutuhan Fungsional & Non-Fungsional — Pengajuan Pembayaran Periodik dan Approval Pengajuan Periodik Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** modul `pengajuan_rutin` aplikasi Sendigs Finance `[RE-P]`, dibaca langsung dari kode (`application/modules/pengajuan_rutin/controllers/Pengajuan_rutin.php`: `index` 199, `data_list` 222, `buildFormRows` 167, `create` 358, `edit` 400, `view` 454, `download_doc` 503, `save_data` 577, `hapus_data` 734, `close_item` 779, `app_list` 818, `proses` 905, `save_decision` 956; `models/Pengajuan_rutin_model.php`; `libraries/Periodik_logic.php`; `helpers/periodik_helper.php`; views `list.php`, `input_form.php`, `batch_detail.php`, `app_list.php`, `approval_form.php`) dan skema `specs_non_operation_cloning/docs/database/expense.schema.sql:279,307` (`tr_pengajuan_rutin`, `tr_pengajuan_rutin_detail`). Bukan permintaan BA Labmania.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Pembayaran Periodik › Pengajuan Pembayaran Periodik**; **Approval Non Operation › Approval Pengajuan Periodik**.
- **Modul terkait:** **Budget Periodik** (master `ms_budget_rutin`; modul ini mengisi `BudgetPeriodik::usage()`), Master Departemen, Role & Permission, Activity Log. Request Payment dan Payment sumber periodik **belum ada**; item disetujui berhenti di "Disetujui".
- **Database:** `tr_pengajuan_rutin`, `tr_pengajuan_rutin_detail`, `tr_pengajuan_rutin_log` (migrasi `2026_12_27_090000_pengajuan_periodik.php`).

Penanda: `[RE-P]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis. Awalan **PPR-**.

## 1. Ringkasan

Staf departemen mengajukan pembayaran bulanan atau tahunan dari **master Budget Periodik** departemennya. Satu **batch** (`BP-YYMM-NNN`) berisi beberapa **item** (`PI-YYYY-NNNNN`), satu item per baris master, dengan perkiraan biaya (maksimal sama dengan budget), keterangan, dokumen, dan rekening tujuan. Approver memutuskan **per item**: Approve atau Reject. Item ditolak boleh diajukan ulang atau ditutup. Pemakaian item (disetujui, menunggu, ditolak terakhir) tampil di Budget Periodik dan menentukan masa berlaku master.

```
Master Budget Periodik ─ Pengajuan (periode bulan ini..+2) ─► item Menunggu ─ Approve ─► Disetujui   (→ Request Payment: modul lain)
                                                                      │
                                                                      └─ Reject ─► Ditolak ─ ajukan ulang (revisi_dari) / tutup
```

Status batch diturunkan dari item: **Waiting Approval**, **Approved**, **Rejected**, **Partially Approved**.

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Staf departemen | `pengajuan_periodik`: lihat (departemennya), tambah (buat, tutup item), ubah (edit), hapus (batalkan) |
| Approver | `approval_pengajuan_periodik`: lihat, approve (semua departemen) |

Departemen pengguna dari `users.department_id`; Superadmin boleh semua departemen; pengguna tanpa departemen tidak dapat membuat atau melihat batch.

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PPR-FR-01 | Daftar Pengajuan: tab Menunggu approval (n) dan Sudah diputuskan; toggle Per Batch / Per Item; filter status pada tab diputuskan (Semua, Approved, Partially Approved, Rejected); cari | `[RE-P]` |
| PPR-FR-02 | Kolom batch: `# / Departemen / No. Batch / Item / Nominal / Tanggal / Status / Action`; kolom item: `No. Item / No. Batch / Departemen / Deskripsi / Nominal / Keterangan / Progres`; badge batch dengan "n approved, n rejected" | `[RE-P]` |
| PPR-FR-03 | Tombol + New memilih departemen (departemen tanpa budget aktif dinonaktifkan; tampil jumlah item yang dapat diajukan bulan ini) | `[RE-P]` |
| PPR-FR-04 | Form: Departemen (terkunci), Periode pembayaran, No. Batch (otomatis), Tanggal, lalu tabel item master (Deskripsi dengan tag Tahunan dan "Pembayaran ke-x dari n", Jadwal, Budget, Perkiraan biaya, Keterangan, Dokumen, Bank, No. Rekening, Nama Rekening); total dan jumlah item live; konfirmasi rangkuman | `[RE-P]` |
| PPR-FR-05 | Periode hanya bulan ini sampai dua bulan ke depan, dipaksa server; terkunci saat edit | `[RE-P]` + `[USULAN]` (Sendigs hanya membatasi dropdown) |
| PPR-FR-06 | Status baris master per periode (`off`, `done`, `lock`, `back`, `closed`, `free`; `boleh_ulang_periode` tidak mengunci): baris terkunci tampil nonaktif di bawah, baris tidak berlaku disembunyikan dengan catatan jumlahnya | `[RE-P]` (`Periodik_logic::state`) |
| PPR-FR-07 | Satu item aktif per (master, periode); ditegakkan database lewat `lock_key` UNIQUE; kunci dilepas saat item ditolak atau batch dibatalkan | `[USULAN]` |
| PPR-FR-08 | Perkiraan biaya wajib lebih dari 0 dan tidak melebihi nilai master (dibaca server); baris kosong atau nol diabaikan; minimal satu item | `[RE-P]` |
| PPR-FR-09 | Keterangan item diawali "Pembayaran ke-x dari n" bila master berbatas masa; masa berlaku habis atau pembayaran terakhir menunggu mengunci master | `[RE-P]` |
| PPR-FR-10 | Bank, nomor rekening, dan nama rekening wajib per item yang diajukan, dengan batas panjang dan format; diprefill dari item terakhir master yang sama | `[RE-P]` + `[USULAN]` (Sendigs tanpa validasi) |
| PPR-FR-11 | Dokumen opsional satu per item (pdf, jpg, png; 5 MB; isi sesuai ekstensi), privat; diganti, batal, dan gagal menghapus berkas | `[RE-P]` + `[USULAN]` |
| PPR-FR-12 | Nomor `BP-YYMM-NNN` (reset bulanan, batas 999) dan `PI-YYYY-NNNNN` (reset tahunan), dikunci dan UNIQUE | `[RE-P]` + `[USULAN]` |
| PPR-FR-13 | Edit hanya selama semua item batch menunggu, hanya departemen sendiri; item yang biayanya dikosongkan dihapus, item baru ditambahkan | `[RE-P]` |
| PPR-FR-14 | Batalkan (alasan wajib) hanya selama semua item menunggu; batch tetap tercatat; kunci periode dilepas | `[USULAN]` (Sendigs: hapus keras) |
| PPR-FR-15 | Modal Lihat: header, item dengan dokumen, riwayat penolakan sebelumnya, progres dua langkah; item ditolak dapat ditutup ("Tidak diajukan ulang", alasan wajib) | `[RE-P]` |
| PPR-FR-16 | Item ditolak yang diajukan ulang menyimpan `revisi_dari` dan asalnya `diajukan_ulang_sebagai` | `[RE-P]` |
| PPR-FR-17 | Approval list: tab Menunggu approval (satu baris per batch, Proses approval) dan Record approval (satu baris per item: waktu, oleh, keputusan, alasan) | `[RE-P]` |
| PPR-FR-18 | Proses approval: item read-only dengan dokumen dan rekening; toggle Approve/Reject per item, Approve semua, Reject semua dengan alasan umum, ringkasan, konfirmasi "Keputusan tidak bisa diubah" | `[RE-P]` |
| PPR-FR-19 | **Setiap item menunggu wajib diputuskan A atau R**; nilai lain atau kosong ditolak dan tidak ada item yang berubah; Reject wajib alasan (item atau umum) | `[USULAN]` (Sendigs menganggap Approve) |
| PPR-FR-20 | Keputusan final: hanya item menunggu yang dapat diputuskan; dua approver bersamaan hanya satu yang berhasil | `[RE-P]` + `[USULAN]` |
| PPR-FR-21 | Pembuat batch tidak memutuskan batchnya sendiri, kecuali Superadmin | `[USULAN]` |
| PPR-FR-22 | Pemakaian ke Budget Periodik: `in_sys` = item disetujui, `pend` = item menunggu, `rej` = penolakan terakhir (hilang bila ada pengajuan yang lebih baru) | `[RE-P]` + `[USULAN]` |
| PPR-FR-23 | Pembuatan, ubah, batal, tutup item, dan keputusan tercatat di Activity Log; ringkasan di `tr_pengajuan_rutin_log` | `[STD]` |
| PPR-FR-24 | Dokumen item hanya dapat dibuka departemen sendiri, approver, dan Superadmin | `[USULAN]` (Sendigs: 7 hak View) |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| PPR-NFR-01 | Semua endpoint memeriksa izin menu di server; hak lihat tidak membuka tambah, ubah, atau batalkan; hak Approve terpisah |
| PPR-NFR-02 | Buat, ubah, batalkan, tutup, dan putus atomik dengan kunci baris; keputusan memakai `WHERE item_status = 0`; permintaan bersamaan atas master dan periode yang sama hanya satu yang berhasil |
| PPR-NFR-03 | Angka uang memakai aritmetika desimal presisi; query berparameter tanpa input pengguna di SQL; teks pengguna tidak dirender sebagai HTML |
| PPR-NFR-04 | Semua pelaku disimpan sebagai `id_user` integer |
| PPR-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`tr_pengajuan_rutin` (`no_doc` unik, `tipe`, `departement` FK, `periode`, `tanggal_doc`, `nilai_total`, `phase` aktif|dibatalkan, `closed_*`, audit). `tr_pengajuan_rutin_detail` (`id_pengajuan` FK, `id_budget` FK `ms_budget_rutin`, `no_item` unik, snapshot `coa`/`nama`/`jadwal`/`budget`, `nilai`, `keterangan`, `doc_path`/`doc_nama`, `bank`/`no_rekening`/`nama_rekening`, `item_status` 0 menunggu, 1 disetujui, 8 ditolak (2 dan 9 dicadangkan untuk Request Payment), `item_reject_ket`, `item_approved_by`/`date`, `revisi_dari`, `diajukan_ulang_sebagai`, `closed_*`, `lock_key` unik, audit). `tr_pengajuan_rutin_log`. Status batch diturunkan dari item.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | `save_decision` menganggap item tanpa keputusan atau bernilai aneh sebagai Approve (L984) | Setiap item menunggu wajib A atau R; yang lain ditolak seluruhnya |
| 2 | `index`, `data_list`, dan `view` tanpa cek hak; `view/{id}/app` melewati cek departemen (IDOR) | Semua endpoint cek hak menu; detail hanya departemen sendiri, approver, atau Superadmin |
| 3 | Pengguna tanpa departemen melihat semua departemen (`allowedDept` kosong) | Tanpa departemen: daftar kosong dan tidak dapat membuat |
| 4 | `save_data` menerima periode bebas (hanya regex `YYYY-MM`), memungkinkan pembayaran ganda | Hanya bulan ini sampai +2 bulan; `lock_key` UNIQUE di database |
| 5 | Cek "semua menunggu" di luar transaksi tanpa kunci baris; update/hapus item tanpa `item_status = 0` | Batch dikunci baris; semua tulis dengan `item_status = 0` |
| 6 | Tidak ada pembanding pembuat dan approver | Pembuat tidak memutuskan batchnya sendiri kecuali Superadmin |
| 7 | `ket`, bank, rekening tanpa batas panjang; `biaya` desimal tak dibulatkan | Panjang, format rekening, dan dua desimal divalidasi |
| 8 | Berkas lama tidak dihapus saat diganti, orphan saat gagal atau hapus; `assets/bayar_rutin/` di web root; `download_doc` terbuka bagi 7 hak View | Penyimpanan privat `uploads/pengajuan_periodik/`; berkas dibuang; akses per departemen |
| 9 | Label "Approval Pengajuan — Direktur" ditulis tetap padahal siapa pun pemegang hak Manage | Label netral "Approval pengajuan" |
| 10 | `approved_by`/`reject_by` `varchar(10)` berisi id, `item_approved_by` berisi nama | Semua pelaku `id_user` integer |
| 11 | `no_doc` tanpa UNIQUE; nomor melewati 999 menjadi 4 digit tanpa kendali | UNIQUE; berhenti di batas |
| 12 | Hapus batch menghapus baris dan riwayat | Batalkan lunak dengan alasan; riwayat utuh |
| 13 | Kode mati dan teks sisa (`GetDataBudgetRutin`, `CheckSubmittedBudget`, koneksi `hris` tak terpakai, judul "Master Pembayaran Rutin", `metode_pembelian => '1'`, skrip `cli/` perbaikan data, `pembayaran_rutin` legacy) | Tidak dibawa |

## 7. Di luar cakupan

Request Payment sumber periodik (status item 2 dan 9, langkah "Diajukan Finance" dan "Approval Finance" pada progres), Payment, jurnal, potong `ms_budget`, `pembayaran_rutin` legacy, skrip perbaikan data produksi, lampiran xls/xlsx data lama, migrasi data Sendigs, notifikasi, ekspor.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PPR-01 | Setelah Request Payment mendukung periodik, siapa yang menaikkan item ke status 2 dan 9? Sendigs tidak punya jalur batal setelah disetujui; bagaimana pembatalan diatur? |
| Q-PPR-02 | Bila hanya ada satu pemegang hak Approve yang juga pembuat, Sendigs mengizinkan setuju sendiri. Di sini dilarang kecuali Superadmin. Sesuai? |
| Q-PPR-03 | Jendela periode bulan ini sampai +2 bulan; perlukah mundur untuk pembayaran terlambat? |
| Q-PPR-04 | Bank dan rekening wajib per item dan diprefill dari item terakhir master. Sesuai? |
| Q-PPR-05 | `boleh_ulang_periode` (di Sendigs hanya "Member Parkir MTH Square") diatur dari Budget Periodik; perlu antarmuka di sana? |
| Q-PPR-06 | Departemen pengguna dari `users.department_id`. Pengguna lintas departemen perlu daftar departemen tambahan? |
