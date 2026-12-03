# Perbaikan Database Labmania

- **Disusun:** 24-11-2026
- **Dasar:** `specs/docs-to-be/struktur-database-labmania.xlsx` (sheet Review), dump `database/schema/rehearsal.mysql.sql` + migrasi 17–23 Nov di branch IT `refactor/laravel-root` (commit 746c971)
- **Status:** usulan, belum dijalankan di database mana pun

> Semua query di folder ini **diuji dulu di database test** (`labmania_laravel_test`) atau salinan, bukan di `db_labmania`. Untuk production, IT menjadikan langkah perbaikan sebagai **migrasi Laravel** sesuai AGENTS.md (migrasi + update dump + ERD dalam satu commit).

## 1. Dokumen apa yang tertinggal (temuan Review no. 1)

Kode dan migrasi IT sudah sesuai konsep terbaru, dan teks FR/NFR di `specs` juga sudah diperbarui. Yang tertinggal hanya **dua dokumen gambaran skema**, satu di sisi aplikasi IT dan satu di sisi specs:

| Dokumen | Pemilik | Kondisi | Yang perlu dilakukan |
|---|---|---|---|
| `database/schema/rehearsal.mysql.sql` (dump skema) | IT (aplikasi) | Sudah memuat perubahan 23-11 (Master Program satu Product), tetapi **belum memuat 6 migrasi 17–19 Nov**: tabel `penjualan_program_master`, `penjualan_program_reschedule_detail`, `quotation_termin`, `sales_order_refund_riwayat`, serta kolom TOP, batal, deal ulang, dan harga start from | IT membuat ulang dump dari DB test setelah semua migrasi dijalankan |
| `specs/docs-to-be/diagrams/erd.drawio` (ERD to be) | BA (specs) | **Belum digambar ulang sejak 09-11.** Masih memuat `master_program_produk` dengan catatan "satu atau lebih Product", dan belum memuat 4 tabel baru maupun kolom baru (`cara_bayar`, `termin_ke`, `harga_mulai`, `batal_sebab`, `alasan_batal`, `deal_ulang_*`, `quotation_peserta_sertifikat.id_penjualan_master`). Padahal riwayat FR/NFR sudah menulis "ERD to be: …" untuk perubahan itu | Gambar ulang ERD to be sesuai FR/NFR draf terbaru |
| Kode aplikasi + migrasi | IT | Sesuai (kecuali SRT-FR-05, lihat perbandingan modul) | — |
| Teks FR/NFR `specs/docs-to-be/*.md` | BA | Sesuai | — |

## 2. Isi folder dan urutan menjalankan

| Urutan | File | Temuan | Isi |
|---|---|---|---|
| 1 | `01-primary-key-master-customer.sql` | no. 5 | Cek id company kosong/dobel → tambah PRIMARY KEY |
| 2 | `02-seragamkan-collation.sql` | no. 4 | Cek teks non-ASCII & bentrok UNIQUE → konversi 32 tabel ke `utf8mb4_unicode_ci` |
| 3 | `03-foreign-key.sql` | no. 2 & 3 | Cek data yatim → samakan 4 tipe kolom → tambah 77 FK `ON DELETE RESTRICT` |
| kapan saja | `04-cek-sinkron-header-penjualan.sql` | no. 6 | Cek header Penjualan Program vs baris Master Program (hanya membaca) |

Urutannya penting: FK `id_customer` di file 03 butuh primary key dari file 01 dan collation yang sama dari file 02.

Setiap file berisi bagian **A. Cek** (harus 0 baris sebelum lanjut), **B/C. Perbaikan**, **Verifikasi**, dan **Rollback**.

Yang sengaja **tidak** diubah:
- `coa_master`: milik GL aktif, MyISAM. Menurut AGENTS.md tidak diubah dari Laravel, sehingga relasi ke COA tetap dijaga aplikasi.
- `ci_sessions`: sisa CI3, cukup dihapus saat cutover.
- `ms_menu.parent_id`: memakai 0 untuk "tanpa induk", jadi belum diberi FK.
- Kolom audit `*_by`: tidak diberi FK, karena akun lama bisa sudah tidak ada.

### Hal yang wajib diuji IT setelah FK dipasang

FK `RESTRICT` membuat database menolak penghapusan data induk yang masih dipakai. Pola hapus di aplikasi yang perlu dicoba:

| Lokasi | Pola | Risiko |
|---|---|---|
| `SalesController` (simpan Penjualan Program) | Menghapus semua `penjualan_program_biaya` lalu `penjualan_program_master`, kemudian mengisi ulang | Aman selama urutannya biaya → master dan hanya untuk Draft. Gagal bila sudah ada `penjualan_program_reschedule_detail` (hanya terjadi setelah Final). Pastikan simpan memang hanya untuk Draft |
| `RoleController` (hapus role) | Mengecek `user_groups` lalu menghapus `groups` | Bila role masih dipakai `ms_user_karyawan.id_group`, database menolak (error 500). Tambahkan pengecekan ke `ms_user_karyawan` dengan pesan yang jelas |
| `MasterProgramController`, `ProductLingkup`, `Quotation::saveTermin`, `QuotationController` (keterangan) | Hapus lalu isi ulang tabel anak | Aman: tabel-tabel itu tidak dirujuk tabel lain |

## 3. Rencana pembersihan data ganda Penjualan Program (temuan Review no. 6)

### Masalahnya

Sejak satu Penjualan Program boleh berisi beberapa Master Program, data jadwal disimpan di dua tempat:
- **Detail** `penjualan_program_master`: per Master Program (tanggal, JP, trainer, asisten, harga). Ini **sumber yang benar**.
- **Header** `penjualan_program`: ringkasan yang diisi `Sales::aggregate` (tanggal paling awal s.d. paling akhir, jumlah JP dan harga) ditambah `id_master_program`, `id_trainer`, dan `id_asisten` **milik Master Program pertama saja**.

Header dipertahankan IT supaya modul hilir tidak perlu diubah (tertulis di migrasi 19-11). Akibatnya, modul yang membaca header hanya melihat Master Program pertama.

### Prinsip

1. **Ringkasan program** (tanggal program, total JP, total harga untuk quotation/invoice/PDF) **boleh** dibaca dari header.
2. Apa pun yang menyangkut **Master Program / Product / trainer / asisten tertentu wajib dibaca dari `penjualan_program_master`**.
3. Header hanya ditulis oleh satu fungsi (`Sales::aggregate`), tidak pernah diedit langsung.

### Tahapan

| Fase | Kegiatan | Pelaku | Selesai bila |
|---|---|---|---|
| **0. Cek** | Jalankan `04-cek-sinkron-header-penjualan.sql` di DB test dan salinan data UAT | IT | Bagian A dan B kosong; kalau ada isinya, perbaiki per program dengan bagian C setelah dicek di layar |
| **1. Perbaiki pembacaan** | Ubah query yang salah membaca header (daftar di bawah) supaya membaca `penjualan_program_master` | IT | Program gabungan muncul benar di semua modul |
| **2. Judul program** | Daftar dan cetakan di modul hilir memakai `Sales::title(p.id_master_program)`, yang hanya berisi judul Product **pertama**. PJ-FR-32 meminta judul semua Product digabung " + ". Buat satu fungsi judul per Penjualan Program dan pakai di semua tempat | IT | Judul sama di semua modul |
| **3. Kunci aturan** | Tambah tes otomatis: simpan dan reschedule program gabungan, lalu header = hasil `aggregate`. Jalankan query 04 sebagai bagian cek rutin sebelum rilis | IT | Tes lulus |
| **4. Rapikan kolom** (setelah cutover) | Kolom header yang menyesatkan (`id_master_program`, `id_trainer`, `id_asisten`) dihapus atau diganti nama menjadi `id_master_program_utama`, dsb., setelah tidak ada kode yang membacanya. Kolom ringkasan (tanggal, JP, harga) boleh tetap ada dengan catatan "turunan" di ERD | IT + BA (update ERD & FR) | Tidak ada pembacaan header untuk data per Master Program |

### Daftar pembacaan header yang perlu diubah (Fase 1)

Prioritas **tinggi** (hasilnya salah untuk program gabungan):

| File | Yang dibaca dari header | Seharusnya |
|---|---|---|
| `app/Support/Expenses.php` (`team`) | `p.id_trainer` untuk hak akses Pengajuan Biaya | Trainer di salah satu baris `penjualan_program_master` |
| `app/Http/Controllers/ParticipantController.php` (filter jenis, pencarian judul & trainer, cek tipe sertifikat baris 222) | `p.id_master_program`, `p.id_trainer` | Semua Master Program / trainer program |
| `app/Http/Controllers/ExpenseController.php` (pencarian, kolom Tim) | `p.id_master_program`, `p.id_trainer` | Semua Master Program / trainer program |
| `app/Http/Controllers/DashboardController.php`, `InvoiceController.php`, `SalesOrderController.php` (pencarian judul) | `p.id_master_program` | Semua Master Program |
| `app/Support/SalesOrder.php` (baris 21–23) | Product, trainer, asisten dari header | Periksa: bila dipakai untuk Surat Tugas / detail SO harus per Master Program (SO-FR-25) |

Prioritas **sedang** (tampilan judul, lihat Fase 2): `ParticipantController`, `ParticipantPdf`, `Participants`, `ExpenseController`, `InvoiceController`, `SalesOrderController`, `SurveyController`, `DashboardController` (pemakaian `Sales::title($p->id_master_program)`).

## 4. Setelah semua selesai

1. IT membuat ulang `database/schema/rehearsal.mysql.sql`.
2. BA memperbarui `erd.drawio` (FK, PK `master_customer`, collation standar, catatan kolom turunan di header).
3. Workbook `struktur-database-labmania.xlsx` dibuat ulang dan sheet Review diberi status selesai.
