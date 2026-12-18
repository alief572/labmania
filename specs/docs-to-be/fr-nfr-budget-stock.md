# Kebutuhan Fungsional & Non-Fungsional — Budget Stock dan Master Gudang Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 18-12-2026
- **Sumber:** hasil reverse engineering modul `budget_rutin` (menu *Budget Stock*) aplikasi Sendigs Finance `[RE]` (BR-BR-01 – BR-BR-13, temuan F-BR-01 – F-BR-12, keputusan D-BR-01, D-BR-02). Bukan permintaan BA Labmania. Master Gudang **tidak** punya spec RE di Sendigs (tabel `warehouse` hanya dibaca modul lain), jadi seluruhnya `[USULAN]`.
- **Catatan sumber:** materi `[RE]` ada di `specs_non_operation_cloning/docs/modules/budget_rutin/` (belum di-commit); stub `specs/context/files/budget_rutin-re.txt`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Nama tabel, kolom, menu, dan kode belum disahkan.
- **Paket:** Non Operation. Sidebar: **Purchase Request › Budget Stock**; **Master Data Non Op › Master Gudang**.
- **Modul terkait:** Stock Category, Stock Master (`accessories`), Price Reference (`accessories.price_ref_use`), PR Stok (membaca kebutuhan dan harga budget).
- **Database:** `warehouse`, `budget_rutin_header`, `budget_rutin_detail` (migrasi `2026_12_18_090000_budget_stock.php`).

Penomoran memakai awalan **BS-**. Penanda sumber: `[RE]` perilaku Sendigs, `[RE-K]` dibaca dari kode saja, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Setiap **gudang stok** punya satu **Budget Stock**: kebutuhan 1 bulan per barang stok, dikelompokkan per kategori, dengan harga acuan dari master barang. Simpan mengganti seluruh isi budget gudang itu (hanya barang berkebutuhan > 0) dan menaikkan revisi. Hasilnya dipakai **PR Stok** untuk batas Max Stock (1,5 × kebutuhan) dan harga. Tersedia Excel per gudang dan **Kompilasi** barang × gudang.

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengelola budget | `budget_stock`: lihat (daftar, Excel, kompilasi), ubah (form, simpan) |
| Pengelola gudang | `master_data.warehouse`: lihat, tambah, ubah, hapus |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| BS-FR-01 | Daftar Budget Stock menampilkan gudang berjenis stok, aktif, belum dihapus; kolom Warehouse, Last Update, Action (Edit, Excel); pencarian nama gudang | `[RE]` BR-BR-02, BR-BR-03 |
| BS-FR-02 | Form per gudang: satu tab per kategori (belum dihapus), baris = semua barang kategori yang belum dihapus (nonaktif ikut, ditandai), urut nama; kolom Kode Stok, Nama, Spesifikasi, Satuan, Price Reference (harga master saat ini), Kebutuhan 1 Bulan, Total; subtotal per kategori dan grand total di layar | `[RE]` BR-BR-04, BR-BR-12 |
| BS-FR-03 | Simpan mengganti seluruh detail gudang dengan baris kebutuhan > 0, menaikkan `rev`, mencatat pengguna dan waktu, dalam satu transaksi; tanpa item = detail kosong | `[RE]` BR-BR-06 – BR-BR-08 |
| BS-FR-04 | Harga acuan dan total baris **dihitung server** dari `accessories.price_ref_use` saat simpan (bukan dari kiriman klien); satuan dari satuan terkecil barang, `PCS` bila kosong | `[RE]` BR-BR-06 + `[USULAN]` |
| BS-FR-05 | Header budget dibuat otomatis per gudang saat simpan pertama, kode `BUD{yymm}{3 digit}` (reset bulanan, batas 999) | `[USULAN]` (Sendigs tidak membuat header lewat UI, F-BR-01) |
| BS-FR-06 | Excel per gudang memuat harga dan total yang **tersimpan**, baris total keseluruhan | `[RE]` BR-BR-10 |
| BS-FR-07 | Kompilasi: kolom = gudang yang punya budget, baris = barang yang punya kebutuhan, sel = kebutuhan di gudang itu atau `-`, kolom Total | `[RE]` BR-BR-11 |
| BS-FR-08 | Master Gudang: tambah, ubah (kode, nama, jenis stok/lainnya, status), hapus lunak; nama dan kode unik di antara gudang belum dihapus; gudang yang sudah punya budget tidak bisa dihapus | `[USULAN]` |
| BS-FR-09 | Setiap tulis tercatat di Activity Log (modul, aksi, nomor budget) | `[STD]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| BS-NFR-01 | Semua endpoint memeriksa izin menu di server; menyembunyikan tombol bukan kontrol (menutup F-BR-02) |
| BS-NFR-02 | Kebutuhan divalidasi: angka tidak negatif, maksimal 7 digit dan 2 desimal; barang harus ada dan belum dihapus; angka uang memakai aritmetika desimal presisi |
| BS-NFR-03 | Penyimpanan atomik dengan kunci header; dua simpan bersamaan tidak membuat kode ganda (unique `id_warehouse` dan `code_budget`) |
| BS-NFR-04 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`warehouse` (`kd_gudang`, `nm_gudang`, `jenis`, `status`, audit lunak); `budget_rutin_header` (`code_budget` PK, `id_warehouse` unique, `tanggal`, `rev`, audit); `budget_rutin_detail` (`code_budget`, `id_barang`, `kebutuhan_month`, `satuan`, `keterangan`, `price_reference`, `total_price`; unique `code_budget` + `id_barang`). Nama tabel dan kolom budget mengikuti Sendigs agar modul hilir dan migrasi data cocok.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Tanpa pemeriksaan izin di server (F-BR-02) | Semua endpoint cek izin menu |
| 2 | Satu budget bersama `BR-00002` untuk semua gudang (D-BR-02), header tidak dibuat lewat UI (F-BR-01) | Satu budget per gudang, header otomatis |
| 3 | Harga dan total dikirim klien | Dibaca server dari master |
| 4 | Tanpa validasi kebutuhan | Divalidasi (BS-NFR-02) |
| 5 | Excel berupa HTML `.xls` | XLSX |
| 6 | Kolom `desc` gudang | Kolom `jenis` (`desc` kata cadangan SQL) |
| 7 | `warehouse.sts_*`, `urut` | Tidak dibawa |

## 7. Di luar cakupan

Stok gudang (`warehouse_stock`), penerimaan, pembuatan budget lewat modul Asset Planning, migrasi data Sendigs, dan hook pembaruan harga budget saat Price Reference disetujui (dikerjakan bersama PR Stok).

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-BS-01 | Apakah satu budget per gudang (usulan) atau satu budget bersama seperti Sendigs? |
| Q-BS-02 | Master Gudang usulan ini cukup, atau menunggu modul gudang lengkap? |
| Q-BS-03 | Barang nonaktif ikut tampil di form (mengikuti Sendigs); apakah perlu disembunyikan? |
