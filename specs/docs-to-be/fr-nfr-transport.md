# Kebutuhan Fungsional & Non-Fungsional — Transportasi (Input, Pengajuan, List, Approval) Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** modul `expense` aplikasi Sendigs Finance, menu Input, Pengajuan, List, dan Approval Transportasi `[RE-T]`, dibaca langsung dari kode (`application/modules/expense/controllers/Expense.php`: `transport` 3735, `transport_save`/`saveTransportWithFiles` 3769-3774, `transport_req` 3286, `transport_req_create` 3298, `saveTransportRequestWithFiles` 3321-3600, `transport_req_edit` 3626, `transport_req_print` 3655, `transport_req_approve` 4044, `transport_delete` 4142, `transport_req_delete` 4172, `get_list_req_transport` 3934-3957, `reject` 4369, `reject_manage` 4471; `Expense_model.php` 347, 431, 515, 602, 727; views `transport_list.php`, `transport_form.php`, `transport_req_list.php`, `transport_req_form.php`, `transport_req_all.php`, `transport_req_fin_list.php`, `transport_req_print.php`) dan skema `specs_non_operation_cloning/docs/database/expense.schema.sql:170-229` (`tr_transport`, `tr_transport_req`). Bukan permintaan BA Labmania.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Transportasi › Input Transportasi**, **Pengajuan Transportasi**, **List Transportasi**; **Approval Non Operation › Approval Transportasi**.
- **Modul terkait:** Master COA (jenis Transport), Role & Permission, Activity Log. Request Payment dan Payment untuk transportasi **belum ada**; pengajuan berhenti di Disetujui.
- **Database:** `transport_input`, `transport_pengajuan`, `transport_pengajuan_log` (migrasi `2026_12_26_090000_transport.php`).

Penanda: `[RE-T]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis. Awalan **TRP-**.

## 1. Ringkasan

Pengaju mencatat perjalanan harian di **Input Transportasi** (No. Polisi, KM, rute, bensin, tol, parkir, lain-lain, bukti, COA). Di **Pengajuan Transportasi** pengaju memilih periode lalu menekan **Generate** untuk memuat catatannya yang belum diajukan dan menggabungkannya menjadi satu pengajuan. **Finance** menyetujui atau menolak (satu tingkat). Catatan yang sudah diajukan terkunci.

```
Input Transportasi (Baru) ─ Pengajuan (Generate per periode) ─► Menunggu Approval Finance ─ setuju ─► Disetujui
                                                                       │
                                                                       └── tolak ─► Ditolak ─ pengaju revisi + ajukan ulang ─► Menunggu Approval Finance
```

Status catatan diturunkan dari pengajuan: tanpa pengajuan **Baru**; terikat dan menunggu **Diajukan**; **Disetujui**; **Ditolak**.

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengaju | `transport_input`: lihat (catatan sendiri), tambah, ubah, hapus; `transport_pengajuan`: lihat (pengajuan sendiri), tambah, ubah (edit/revisi), hapus (batalkan) |
| Pembaca semua pengajuan | `transport_list`: lihat |
| Finance | `approval_transport`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| TRP-FR-01 | Input Transportasi: daftar catatan sendiri (Superadmin semua), kolom No, Tanggal, Nama, Keperluan, No. Polisi, Total Transport, Status, Action; cari | `[RE-T]` |
| TRP-FR-02 | Form Input: No Dokumen otomatis, Tanggal, COA, blok Berangkat (No. Polisi maks 15, KM Awal), blok Pulang (Keperluan, Rute (opsional sejak 21-12-2026), Bensin, Tol, Parkir, Transport/Lain-Lain, KM Akhir, Dokumen bukti, Keterangan); Total KM dan Total Transport tampil. Seluruh isian blok Pulang opsional sejak 21-12-2026 (bisa dilengkapi lewat Edit selama belum diajukan) | `[RE-T]` |
| TRP-FR-03 | Tanggal tidak boleh lebih dari hari ini; KM Akhir (bila diisi) tidak boleh lebih kecil dari KM Awal; nominal tidak negatif (divalidasi server, bukan hanya klien) | `[RE-T]` (klien) + `[USULAN]` |
| TRP-FR-04 | COA wajib dari Master COA jenis Transport yang ada di GL level 5; tanpa saringan departemen | `[RE-T]` + `[USULAN]` (Sendigs menulis kode departemen dan user id 7 di kode) |
| TRP-FR-05 | Bukti opsional sejak 21-12-2026 (pdf, jpg, png; 5 MB; isi sesuai ekstensi), privat; saat edit boleh diganti, berkas lama dibuang | `[RE-T]` + `[USULAN]` |
| TRP-FR-06 | Edit dan Hapus catatan hanya oleh pembuat atau Superadmin dan hanya bila belum terikat pengajuan; Hapus membuang berkas | `[RE-T]` + `[USULAN]` |
| TRP-FR-07 | Nomor catatan `TD-YYYY-NNNNN` reset tahunan, dikunci dan unik, berhenti di 99999 | `[RE-T]` + `[USULAN]` (Sendigs 4 digit tanpa kunci) |
| TRP-FR-08 | Pengajuan Transportasi: daftar sendiri (Superadmin semua), kolom No, Tanggal, Nama, Total, Status, Action; aksi Print, View, Edit, Batalkan | `[RE-T]` |
| TRP-FR-09 | Form Pengajuan: No Dokumen otomatis, Tanggal, Periode (dari/sampai), Transfer ke (Bank, No Rekening, Nama Rekening wajib), tombol Generate, tabel catatan dengan sub total per kolom dan Total, tombol Buang per baris | `[RE-T]` + `[USULAN]` (bank wajib) |
| TRP-FR-10 | Generate memuat hanya catatan milik pengaju pada periode yang belum terikat pengajuan lain (atau sudah milik pengajuan ini saat edit) | `[RE-T]` + `[USULAN]` |
| TRP-FR-11 | Simpan mengunci dan memeriksa tiap catatan: ada, milik pengaju, dalam periode, belum terikat pengajuan lain; total dihitung server dari catatan terikat | `[USULAN]` (Sendigs: `id_transport[]` dan `jumlah_expense` dari klien) |
| TRP-FR-12 | Nomor pengajuan `RQ-YYYY-NNNNN` reset tahunan, dikunci dan unik, berhenti di 99999 | `[RE-T]` + `[USULAN]` |
| TRP-FR-13 | List Transportasi: seluruh pengajuan, kolom No Dokumen, Tanggal, Nama, Tgl ACC, Total, Status, Action; tanpa tombol Tambah, Edit, Batalkan | `[RE-T]` |
| TRP-FR-14 | Approval Transportasi: antrean menunggu Finance dan riwayat keputusan; aksi Print, View, dan Approve (membuka detail); Approve dan Reject di detail | `[RE-T]` |
| TRP-FR-15 | Keputusan hanya pada pengajuan menunggu Finance; status tidak dikirim lewat URL; keputusan final dan tidak dapat diulang | `[USULAN]` (Sendigs: `transport_req_approve($id,$status)` menulis status dari URL) |
| TRP-FR-16 | Tolak wajib beralasan; alasan tampil di daftar dan alert "Alasan Penolakan!" | `[RE-T]` + `[USULAN]` |
| TRP-FR-17 | Pengaju tidak menyetujui atau menolak pengajuannya sendiri, kecuali Superadmin | `[USULAN]` |
| TRP-FR-18 | Pengajuan ditolak dapat direvisi lalu diajukan ulang dengan nomor yang sama; persetujuan dan alasan tolak di baris utama dibersihkan, tetap ada di riwayat; catatan yang dibuang dilepas dan dicatat di riwayat | `[RE-T]` + `[USULAN]` |
| TRP-FR-19 | Edit dan Batalkan pengajuan hanya saat menunggu Finance atau ditolak, hanya oleh pembuat atau Superadmin; Batalkan wajib beralasan dan melepas semua catatan | `[USULAN]` (Sendigs: hapus keras pengajuan yang sudah Disetujui atau di Request Payment) |
| TRP-FR-20 | Detail pengajuan: isian terkunci, catatan terikat dengan bukti, status dan penyetuju, riwayat; header hanya tombol Kembali | `[RE-T]` + `[USULAN]` |
| TRP-FR-21 | Cetak PDF A4 lanskap per pengajuan: Informasi, Detail Transportasi per catatan dengan total per kolom, Informasi Bank, tanda tangan Mengajukan dan Finance dengan nama dan tanggal sebenarnya | `[RE-T]` + `[USULAN]` |
| TRP-FR-22 | Pembuatan, ubah, hapus, ajukan, ajukan ulang, batal, setuju, tolak, dan cetak tercatat di Activity Log; riwayat keputusan di `transport_pengajuan_log` | `[STD]` |
| TRP-FR-23 | Bukti catatan dapat dibuka pembuat, Superadmin, dan (untuk catatan yang sudah diajukan) pemegang hak List Transportasi atau approver | `[USULAN]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| TRP-NFR-01 | Semua endpoint memeriksa izin menu di server; hak lihat tidak membuka tambah, ubah, atau hapus; hak Approve terpisah dari hak Pengajuan |
| TRP-NFR-02 | Buat, ubah, batalkan, dan putus atomik dengan kunci baris; catatan tidak mungkin terikat ke dua pengajuan; dua keputusan bersamaan atas pengajuan yang sama hanya satu yang berhasil |
| TRP-NFR-03 | Angka uang memakai aritmetika desimal presisi dua desimal; query berparameter tanpa SQL mentah dan tanpa endpoint tulis generik; teks pengguna tidak dirender sebagai HTML |
| TRP-NFR-04 | Waktu pencatatan memakai jam 24 jam |
| TRP-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`transport_input` (`no_doc` unik, `tgl_doc`, `nopol`, `km_awal`, `km_akhir`, `rute`, `keperluan`, `bensin`, `tol`, `parkir`, `lainnya`, `total`, `coa`, `nm_coa`, `keterangan`, `bukti_path`, `bukti_nama`, `id_pengajuan` FK nullable, audit). `transport_pengajuan` (`no_doc` unik, `tgl_doc`, `date1`, `date2`, `bank`, `no_rekening`, `nama_rekening`, `total`, `jumlah_input`, `phase`, `app_finance_*`, `catatan_finance`, `tolak_*`, `closed_*`, audit). `transport_pengajuan_log` (`aksi`, `actor`, `date`, `note`). Status pengajuan eksplisit di `phase` (`menunggu_finance`, `disetujui`, `ditolak`, `dibatalkan`) menggantikan `status` + `sts_*` + `st_reject` Sendigs; keterikatan lewat FK `id_pengajuan` menggantikan teks `no_req`.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Semua method transport tanpa cek hak di server; daftar pengajuan memakai permission approval | Semua endpoint cek hak menu per aksi |
| 2 | `transport_edit/view/delete` tanpa cek pemilik atau status (menghapus catatan yang sudah diajukan); `transport_req_delete` menghapus pengajuan Disetujui atau yang sudah di Request Payment; `transport_req_save` menimpa pengajuan dengan `id` dari POST | Pemilik dan fase dicek server; catatan terikat terkunci; pengajuan disetujui terkunci |
| 3 | `transport_req_approve` menulis `status` dari URL tanpa cek status lama (bisa melompat ke 2 atau menyetujui dokumen yang sudah ditolak); `reject` tanpa cek status | Transisi tetap; keputusan final; kunci baris |
| 4 | `reject_manage` menulis ke tabel mana pun dari POST | Tidak ada endpoint tulis generik |
| 5 | `jumlah_expense` dari klien dan tidak dicocokkan dengan detail; nominal mentah tanpa validasi (negatif diterima); desimal terhapus; `km_akhir < km_awal` hanya dicek klien | Nominal, KM, dan tanggal divalidasi server; total dihitung server |
| 6 | Pengajuan meng-update `tr_transport` per `id_transport[]` dari klien tanpa cek pemilik atau keterikatan (dapat menarik catatan orang lain) | Catatan dikunci baris, harus milik pengaju, dalam periode, belum terikat |
| 7 | Nomor `SELECT` lalu `UPDATE` tanpa kunci; `no_doc` tanpa UNIQUE | Dikunci, unik, berhenti di 99999 |
| 8 | Upload memakai nama file dari POST bila tidak ada berkas baru; tanpa batas ukuran; folder web diunduh langsung | Tipe, ukuran, dan isi divalidasi; privat; hak akses di `PrivateDocumentController` |
| 9 | XSS tersimpan (nopol, rute, keperluan, keterangan, alasan tolak dicetak ke atribut `value='…'`); CSRF mati | Vue meng-escape; CSRF Laravel aktif |
| 10 | Waktu memakai `date("Y-m-d h:i:s")` (12 jam) sehingga sore tercatat pagi | `now()` 24 jam |
| 11 | Edit pengajuan ditolak mereset status ke Baru tanpa riwayat | Ajukan ulang dengan riwayat; persetujuan dan alasan tolak dibersihkan |
| 12 | Nominal `decimal(20,0)` tanpa sen; `km` varchar; `created_by varchar(10)` memotong username; tanpa FK dan UNIQUE | `decimal(20,2)`; KM integer; FK; UNIQUE `no_doc` |
| 13 | COA disaring kode departemen dan `user_id() === '7'` yang ditulis tetap di kode | Master COA jenis Transport di GL level 5 tanpa saringan tetap |
| 14 | Kode mati dan teks sisa (`transport_req_mgt`, `get_transport`, `transport_approve`, query sia-sia di `transport_req_all`, `doc_file_2` tak dipakai, komentar kompresi gambar, penanda "Sync: 2026-09-22") | Tidak dibawa |

## 7. Di luar cakupan

Request Payment dan Payment tipe transportasi (status Selesai, `req_payment`), jurnal dan potong budget, master kendaraan, tarif, atau jarak otomatis (Sendigs memang manual), prefill rekening dari data karyawan, saringan COA per departemen, approval Management (jalur Sendigs mati), ekspor, notifikasi, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-TRP-01 | Setelah Request Payment mendukung `transportasi`, apakah status Selesai ditandai oleh Payment seperti Sendigs (status 2 lalu 3)? |
| Q-TRP-02 | Perlukah batas atau aturan tarif (maks bensin, tol, parkir per hari) dan master kendaraan? Sendigs tidak punya; `nopol` teks bebas |
| Q-TRP-03 | Aturan COA per departemen Sendigs (`5103-*` atau `6202-*`) tidak dibawa. Perlu aturan dari BA? |
| Q-TRP-04 | Bank dan rekening wajib di pengajuan (Sendigs opsional, diisi dari data karyawan). Sesuai? |
| Q-TRP-05 | Awalan `RQ-` untuk pengajuan transportasi bisa tertukar dengan Request Payment; perlu awalan berbeda (mis. `TQ-`)? |
| Q-TRP-06 | Approval cukup satu tingkat Finance seperti jalur Sendigs yang berfungsi, atau perlu Management seperti Kasbon? |
| Q-TRP-07 | Catatan yang sudah diajukan terkunci. Bila ada koreksi nominal, pengaju harus membuang catatan dari pengajuan (revisi) lalu mengubahnya. Sesuai? |
