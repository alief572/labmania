# Kebutuhan Fungsional & Non-Fungsional — Alokasi Rekening Koran Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** hasil reverse engineering modul `alokasi`, `alokasi_pengembalian_kasbon`, `alokasi_mutasi`, `alokasi_transaksi_bank`, `alokasi_pembayaran`, `alokasi_kalibrasi`, dan `historical_alokasi` aplikasi Sendigs Finance `[RE-K]` (`Alokasi.php`, `Alokasi_model.php`, `Rekening_koran_parser.php`, view `index.php` dan `penampung.php`, spec `specs/docs/alokasi-penerimaan/README.md`). Bukan permintaan BA Labmania.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Labmania meniru perilaku yang terlihat pengguna dan menutup sebagian celah Sendigs (bagian 6).
- **Paket:** Non Operation. Sidebar: sub-menu **Penerimaan** berisi Alokasi, Alokasi Pengembalian Kasbon, Alokasi Mutasi, Alokasi Transaksi Bank, Alokasi Pembayaran, Alokasi Kalibrasi, Historical Alokasi.
- **Modul terkait:** Master Bank (`ms_bank`, `list_bank`), Role & Permission, Activity Log. Modul lanjutan Sendigs: **Penerimaan Piutang** (jenis 1) sudah ada di Labmania (`fr-nfr-penerimaan-piutang.md`, hanya jalur Invoice); **belum ada**: Unlocated Penerimaan (jenis 2) dan Kwitansi Deposit (jenis 8).
- **Database:** `tr_alokasi`, `tr_alokasi_detail`, `tr_alokasi_split`, `log_alokasi_history` (migrasi `2026_12_30_090000_alokasi.php`).

Penomoran memakai awalan **ALK-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 11-12-2026.

## 1. Ringkasan

Alokasi adalah alokasi **baris rekening koran bank**, bukan alokasi pembayaran ke invoice. Pengguna mengunggah CSV rekening koran (BCA, OCBC, BRI); tiap baris transaksi lalu di-**split** ke satu atau lebih jenis: 1 Penerimaan Piutang, 2 Unlocated Penerimaan, 3 Pengembalian Kasbon, 4 Mutasi, 5 Transaksi Bank, 6 Pembayaran, 7 Alokasi Kalibrasi, 8 Deposit. **Alokasi tidak menjurnal dan tidak punya approval**; jurnal lahir di modul lanjutan yang belum ada. Jenis 3-7 hanya tampil di daftar penampung read-only, seperti Sendigs `[KEP]`.

## 2. Aktor dan hak menu (tidak diberikan otomatis)

| Aktor | Menu | Aksi |
|---|---|---|
| Pengalokasi | `alokasi` | lihat (daftar, detail), tambah (unggah, manual, split), ubah (cadangan) |
| Pembaca | `alokasi_pengembalian_kasbon`, `alokasi_mutasi`, `alokasi_transaksi_bank`, `alokasi_pembayaran`, `alokasi_kalibrasi`, `historical_alokasi` | lihat |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| ALK-FR-01 | Daftar transaksi bank (server-side): No, Tanggal Transaksi Bank, Bank, Keterangan, Total Debit, Total Credit, Saldo Akhir, Status Alokasi (Open, Sebagian dengan sisa, Selesai, badge jenis), Action (Alokasi, Lihat detail); filter Start, End, Bank, cari, Reset | `[RE-K]` index |
| ALK-FR-02 | **Upload Rekening Koran**: pilih bank (master), pilih CSV; **pratinjau tanpa menyimpan** (periode, rekening, baris, galat per baris merah, peringatan, 3 transaksi terakhir bank); Proses nonaktif sampai tidak ada galat; kotak "PENTING: Ketentuan Format Tanggal" | `[RE-K]` |
| ALK-FR-03 | Format parser dari **master bank** (BCA, OCBC, BRI); bank lain ditolak; CSV `,` atau `;`; tanggal `d/m/Y`, `d-m-Y`, `Y-m-d`; baris PEND dan tanggal tidak valid dilaporkan sebagai galat. **BRI** (e-Statement BRImo `.xlsx` disimpan sebagai CSV): kolom dibaca menurut nama header (`TGL_TRAN`, `DESK_TRAN`, `MUTASI_KREDIT` = uang masuk, `MUTASI_DEBET` = uang keluar, `SALDO_AKHIR_MUTASI`, referensi `ESB:` dari `TLBDS1`); tanggal hanya `Y-m-d` dengan atau tanpa jam; angka bertitik desimal tanpa koma; saldo harus cocok dan bersambung antarbaris | `[RE-K]` + `[USULAN]` |
| ALK-FR-04 | Proses menyimpan header (nomor `NNN/RKN-KRG/<romawi>/<yy>`), baris, dan log dalam satu transaksi; server **membaca ulang berkas**, bukan hasil pratinjau klien; berkas asli disimpan privat bersama hash | `[RE-K]` + `[USULAN]` |
| ALK-FR-05 | **Alokasi Manual**: satu baris (bank, tanggal, keterangan, referensi, cheque, debit atau kredit, saldo) dengan hak `tambah` (bukan `is_admin`) | `[RE-K]` + `[USULAN]` |
| ALK-FR-06 | **Split**: satu atau lebih baris jenis (1-8) dan nominal; total harus sama dengan sisa transaksi (±0,01); status "Sesuai ✓"; simpan menandai transaksi dialokasikan dan menutup header bila semua baris selesai | `[RE-K]` |
| ALK-FR-07 | Detail Alokasi: header transaksi, daftar split, total | `[RE-K]` |
| ALK-FR-08 | Penampung per jenis (3 Pengembalian Kasbon, 4 Mutasi, 5 Transaksi Bank, 6 Pembayaran, 7 Kalibrasi): No, Tanggal, Referensi, Bank/rekening, Keterangan, Nominal alokasi; filter tanggal dan rekening; pesan kosong Sendigs | `[RE-K]` |
| ALK-FR-09 | Historical Alokasi: riwayat aksi (Upload Rekening, Alokasi Manual, Split Alokasi) dengan waktu, pelaku, nomor alokasi, transaksi | `[RE-K]` |
| ALK-FR-10 | Arah dana per jenis (masuk: 1,2,3,7,8; keluar: 6; keduanya: 4,5) dan **duplikat upload** (berkas atau baris sama) hanya **peringatan**, tidak memblokir | `[KEP]` |
| ALK-FR-11 | Setiap unggah, manual, dan split tercatat di Activity Log dan `log_alokasi_history` | `[STD]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| ALK-NFR-01 | Semua endpoint memeriksa izin menu di server; penulisan lewat POST |
| ALK-NFR-02 | Split dikunci baris dan nomor header dikunci + UNIQUE; dua permintaan bersamaan hanya satu yang berhasil |
| ALK-NFR-03 | Nominal `decimal(20,2)` dan aritmetika desimal presisi; query terparameter |
| ALK-NFR-04 | CSV maksimal 5 MB, hanya teks CSV, disimpan privat (bukan web root), dibuang bila transaksi gagal |
| ALK-NFR-05 | Teks CSV dan keterangan dirender sebagai teks, bukan HTML |
| ALK-NFR-06 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`tr_alokasi` (header unggah: `no_alokasi` UNIQUE, bank, rekening, periode, saldo/total, status open/selesai, berkas privat + `file_hash`), `tr_alokasi_detail` (baris: tanggal, keterangan, cabang, debit = uang masuk, kredit = uang keluar, saldo, referensi, `sts` 0/1, `row_hash`, `sumber` upload/manual), `tr_alokasi_split` (`id_detail`, `jenis` 1-8, `nominal`), `log_alokasi_history`. Konvensi Sendigs dipertahankan: **debit = uang masuk (CR), kredit = uang keluar (DB)**.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | SQL injection di `get_bank_sesuai_alokasi` (bank dari POST disambung ke query) | Query terparameter, bank dari master |
| 2 | Hampir semua endpoint tanpa cek izin (`save_split_alokasi`, `upload_rekening_koran`, `get_*`) | Izin per aksi |
| 3 | Stored XSS (`keterangan`, `bank` dirender HTML mentah) | Vue escape |
| 4 | `delete_pending_data`, `update_pending_data`, `save_alokasi`, `approve_data` mengubah atau menghapus baris tanpa cek status | Tidak dibawa (fitur legacy) |
| 5 | `sts` enum('0'..'7') ditulis '8' (terpotong jadi '') | `tinyint` 0/1 |
| 6 | Split tanpa `FOR UPDATE`; nomor header `MAX(id)` tanpa kunci | Kunci baris; nomor dalam transaksi + UNIQUE |
| 7 | `jenis_bank`/`bank` dari klien menentukan format parser | Format dari master bank |
| 8 | Upload `allowed_types='*'`, tanpa batas ukuran, file di web root dan tidak dibuang | CSV saja, 5 MB, privat |
| 9 | `print_r` error ke klien | Pesan Indonesia |
| 10 | Parser mengindeks kolom tanpa `isset`; tanggal tidak valid disimpan sebagai teks | Parser ketat, galat per baris |
| 11 | Alokasi manual hanya `is_admin` | Hak `tambah` |
| 12 | Arah dana tidak divalidasi; duplikat upload menggandakan baris | Peringatan (belum blokir) `[KEP]` |
| 13 | Review upload (pending lalu approve) | Pratinjau sebelum simpan; tanpa status pending |
| 14 | Tabel `tr_unlocated_penerimaan`, kwitansi deposit, penerimaan piutang | Di luar cakupan |

## 7. Di luar cakupan

Unlocated Penerimaan dan jurnalnya, Penerimaan Piutang, Kwitansi Deposit, Jurnal All/posting, penyambungan jenis 3 ke Verifikasi Pengembalian Kasbon, fitur legacy review/approve, migrasi data Sendigs, upload terpisah Alokasi Kalibrasi, multi-company, rollback split.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-ALK-01 | Setelah modul Penerimaan ada: arah dana per jenis dijadikan blokir, atau tetap peringatan? |
| Q-ALK-02 | Kapan jenis 3 disambung ke Verifikasi Pengembalian Kasbon (spec Sendigs AP-R-23/24 belum terbangun; jurnal Dr bank / Cr 1103-01-14)? Sendigs kini hanya memverifikasi bukti transfer pemohon. |
| Q-ALK-03 | COA Penerimaan Belum Teridentifikasi (Sendigs `2105-01-05`, belum dikonfirmasi Accounting) untuk Unlocated kelak. |
| Q-ALK-04 | Format bank lain selain BCA, OCBC, dan BRI? |
| Q-ALK-05 | Rollback split (sebagian Sendigs: hanya jenis 2) diperlukan? |
| Q-ALK-06 | Sendigs ada inkonsistensi COA piutang kelebihan kasbon (`1103-01-15` didebit, `1103-01-14` dikredit); mana yang berlaku di Labmania? |
