# Kebutuhan Fungsional & Non-Fungsional — Metode Pembelian Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 10-12-2026
- **Sumber:** modul `metode_pembelian` aplikasi Sendigs Finance `[RE-K]`, dibaca langsung dari kode (`application/modules/metode_pembelian/controllers/Metode_pembelian.php`, `models/Metode_pembelian_model.php`, `views/pr_new.php`, `add_rfq.php`, `modal_detail_pr.php`) dan dump `backup_sendigs.sql` (menu, permission, skema `tr_pr_non_po`). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi RE terstruktur (`specs_non_operation_cloning/docs/modules/metode_pembelian/`) **belum dibuat**. Dari modul Sendigs hanya satu alur yang hidup (`pr`, `add_rfq`, `save_rfq`, modal detail). RFQ, perbandingan, pengajuan, approval PO, receive invoice, request payment, dan Non-PO lama adalah kode warisan yang tidak dapat berjalan (helper `getAcccesmenu` dan view `Pembelian/*` tidak ada, tabel `tran_rfq_*`/`tran_po_*` tidak ada di dump) dan tidak dibawa.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Tata letak mengikuti Sendigs, tema mengikuti Labmania; celah Sendigs ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Purchase Order › Metode Pembelian** (sub-menu baru, kelompok 6; PO dan modul sejenis kelak bergabung di sini).
- **Modul terkait:** PR Departemen, PR Stok, PR Asset (sumber PR), Role & Permission, Activity Log. Modul hilir (dokumen Direct Payment, PO, Kasbon dari PR, Request Payment dari PR) **belum ada** di Labmania.
- **Database:** kolom `metode_pembelian`, `metode_by`, `metode_date` di `pr_departemen`, `pr_stok_header`, `pr_asset_header` (migrasi `2026_12_23_090000_metode_pembelian.php`).

Penomoran memakai awalan **MP-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Staf pembelian memilih cara pembelian untuk PR yang sudah **Disetujui**: **PO**, **Kasbon**, atau **Direct Payment**. Beberapa PR satu jenis dapat dipilihkan metode yang sama dalam satu proses. Labmania hanya **mencatat** metode (siapa dan kapan); dokumen turunan dikerjakan modul lain. Pilihan **final**.

```
PR Disetujui ─ Add Group PR (pilih metode + category + centang PR) ─► metode tercatat ─► Progress PR: Menunggu PO / Pembuatan Kasbon / Request Payment
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Staf pembelian | `metode_pembelian`: lihat (riwayat, detail, dokumen PR), tambah (Add Group PR) |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| MP-FR-01 | Daftar riwayat PR yang sudah bermetode (semua jenis): No PR, Tgl PR, Departemen / Kategori, Category (chip), Metode Pembelian (chip), By, Date; filter category, cari, halaman; terbaru dipilih di atas | `[RE-K]` + `[USULAN]` (Sendigs: kategori spesifik menampilkan PR belum bermetode, "All" menampilkan yang sudah; sort kolom >3 error) |
| MP-FR-02 | Modal detail satu PR: barang, qty, tanggal dibutuhkan, dokumen pendukung, metode, pelaku dan waktu | `[RE-K]` |
| MP-FR-03 | Add Group PR: Metode Pembelian (Select Type, PO, Kasbon, Cash / Direct Payment) dan Category (Departemen, Stok, Asset), tabel pilih PR bercheckbox (No PR, Tanggal PR, Material Name, Category, Dibutuhkan, Request By, Request Date, Document), Back, Create | `[RE-K]` |
| MP-FR-04 | Antrean pemilihan hanya PR **Disetujui**, belum ditutup, belum bermetode: Departemen setelah Management menyetujui, Stok dan Asset setelah Management menyetujui; PR Stok hanya menampilkan barang yang disetujui | `[RE-K]` + `[USULAN]` (Sendigs departemen tanpa cek `sts_app`; PR reset muncul lagi) |
| MP-FR-05 | Metode yang sah hanya PO, Kasbon, Direct Payment (kode Sendigs `'1'`, `'2'`, `'3'`); selain itu ditolak | `[RE-K]` + `[USULAN]` (Sendigs: nilai asal-asalan dianggap Cash) |
| MP-FR-06 | Validasi klien tiga langkah (metode, category, minimal satu PR) benar-benar memblokir pengiriman | `[RE-K]` + `[USULAN]` (Sendigs: dialog konfirmasi tetap muncul) |
| MP-FR-07 | Server memvalidasi semua isian; kategori diturunkan dari data PR, bukan dari isian klien | `[USULAN]` |
| MP-FR-08 | Satu permintaan **atomik**: bila satu PR tidak memenuhi syarat (tidak ditemukan, belum Disetujui, ditutup, sudah bermetode) tidak ada PR yang diproses, dengan pesan yang menyebut PR pertama yang bermasalah | `[USULAN]` (Sendigs: PR Material dilewati diam-diam) |
| MP-FR-09 | Pilihan final: PR bermetode tidak dapat dipilih ulang atau ditimpa | `[USULAN]` (keputusan pengguna 10-12-2026; Sendigs menimpa kapan saja) |
| MP-FR-10 | Pelaku dan waktu pemilihan tersimpan (`metode_by`, `metode_date`); setiap pilihan tercatat di Activity Log dengan nomor PR | `[STD]` |
| MP-FR-11 | Progress PR menampilkan tahap sesudah Metode Pembelian: Direct Payment → Menunggu Request Payment, PO → Menunggu PO, Kasbon → Menunggu Pembuatan Kasbon, dengan nama metode dan tanggal dipilih | `[RE-K]` (`pr_progress_helper.php`) |
| MP-FR-12 | PR Departemen dan PR Stok yang sudah bermetode tidak dapat ditutup (Close); tombol Close disembunyikan | `[USULAN]` |
| MP-FR-13 | Pemegang hak lihat Metode Pembelian dapat mengunduh dokumen pendukung PR Departemen dan PR Asset yang tampil di halaman ini | `[USULAN]` |
| MP-FR-14 | Pemegang hak melihat semua PR yang memenuhi syarat (bukan hanya miliknya) | `[RE-K]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| MP-NFR-01 | Semua endpoint memeriksa izin menu di server; hak lihat tidak membuka Add atau menyimpan |
| MP-NFR-02 | Pemilihan atomik dengan kunci baris dalam urutan tetap; dua proses bersamaan atas PR yang sama hanya satu yang berhasil |
| MP-NFR-03 | Query berparameter, tanpa SQL mentah; teks pengguna tidak dirender sebagai HTML |
| MP-NFR-04 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`pr_departemen`, `pr_stok_header`, `pr_asset_header` masing-masing mendapat `metode_pembelian` (hanya `pr_stok_header`; dua tabel lain sudah punya, tipe tidak diubah: `pr_departemen` tinyint, `pr_asset_header` string(5)), `metode_by` (integer), `metode_date` (datetime). Pembacaan dinormalkan lewat `PrMetode::code()`. Tidak ada tabel baru.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | `save_rfq`, `add_rfq`, `server_side_list_pr` tanpa cek hak | Semua endpoint cek hak menu per aksi |
| 2 | `UPDATE ... WHERE no_pr` menimpa metode kapan saja, termasuk setelah PO, kasbon, atau DPM terbit | Hanya PR Disetujui yang belum bermetode dan belum ditutup; final |
| 3 | Metode kosong atau asal-asalan dianggap Cash (`$map ?? '3'`) | Hanya po, kasbon, direct_payment |
| 4 | Validasi klien tidak memblokir; server tanpa validasi | Klien memblokir dan server memvalidasi |
| 5 | Kategori dari hidden input per baris; kategori Material dilewati diam-diam | Kategori dari data PR; satu permintaan atomik dengan pesan jelas |
| 6 | Cash membuat nomor `DPM-tahun-NNNNN` dan baris `tr_pr_non_po`; klik ganda membuat dua nomor | Tidak membuat dokumen turunan (modul lain); guard final mencegah pemilihan kedua |
| 7 | Antrean departemen tanpa cek status; PR yang direset muncul lagi | Antrean hanya PR Disetujui |
| 8 | Daftar bertolak belakang (kategori spesifik belum bermetode, "All" sudah bermetode); filter Departemen error SQL; sort kolom >3 error | Daftar selalu PR bermetode; antrean di halaman Add; urut aman |
| 9 | SQL disambung mentah (`category`, `start`, `length`), tanpa CSRF | Query berparameter dan CSRF bawaan |
| 10 | Label "NON PO" untuk kode `'2'` padahal modul hilir menganggapnya Kasbon | Label **Kasbon** |
| 11 | Tidak ada log nilai lama dan baru, pelaku hanya di tabel tracking | `metode_by`, `metode_date`, dan Activity Log |
| 12 | Hak View, Add, Manage, Delete dipegang user yang sama | Hanya lihat dan tambah yang bermakna |
| 13 | PR yang sudah bermetode masih dapat ditutup di modul PR | Close ditolak |
| 14 | Teks campur Inggris dan Indonesia | Label kolom mengikuti Sendigs; dialog dan pesan Bahasa Indonesia |

## 7. Di luar cakupan

Dokumen turunan (Direct Payment/DPM atau `tr_pr_non_po`, PO, Kasbon dari PR), sambungan PR ke Request Payment dan Pengajuan Biaya (butuh perubahan skema karena `pengajuan_biaya.id_penjualan` wajib), master supplier dan RFQ, perbandingan dan approval PO, receive invoice, PR Material, tabel tracking terpisah (`tr_tracking_pembelian`), ubah atau batal metode, export, notifikasi, kartu dashboard, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-MP-01 | Siapa pemegang hak Metode Pembelian? Di Sendigs 27 user memegang keempat hak yang sama |
| Q-MP-02 | Pembuat PR boleh memilih metode untuk PR miliknya sendiri? Draf: boleh (tidak dibatasi seperti Sendigs) |
| Q-MP-03 | Label metode `'2'` ditampilkan Kasbon (Sendigs "NON PO"); apakah sesuai? |
| Q-MP-04 | Pilihan final dan PR bermetode tidak dapat ditutup; bagaimana pembatalan PR bermetode diatur setelah modul hilir ada? |
| Q-MP-05 | Direct Payment di Sendigs membuat dokumen DPM bernomor dan dasar Request Payment; kapan modul dokumen ini dibuat, dan perlukah Request Payment menerima sumber PR (perubahan skema Pengajuan Biaya)? |
| Q-MP-06 | Sub-menu "Purchase Order" saat ini hanya berisi Metode Pembelian; modul apa saja yang kelak masuk? |
