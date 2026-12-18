# Kebutuhan Fungsional & Non-Fungsional — Stock (Stok Gudang Barang) Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 12-12-2026
- **Sumber:** hasil reverse engineering modul `stok_gudang_barang` Sendigs (`Stok_gudang_barang.php`, `Stok_gudang_barang_model.php`, `modal_history.php`, `getStokBarang`, `getStokBarangHistory`).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu **Warehouse Stock** (kelompok 13), menu **Stock**.
- **Modul terkait:** Incoming Stok, Outgoing, Adjustment Stock (penulis `warehouse_stock` dan `warehouse_history`), Stock Master (`accessories`, `accessories_category`), Warehouse, Role & Permission, Activity Log.
- **Database:** tidak ada tabel atau kolom baru; membaca `accessories`, `accessories_category`, `ms_satuan`, `warehouse`, `warehouse_stock`, `warehouse_history`. Migrasi `2027_01_03_090000_stok_gudang_barang.php` hanya mendaftarkan menu.

Penomoran memakai awalan **SGB-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 12-12-2026.

## 1. Ringkasan
Laporan baca-saja stok barang per gudang stok: semua barang dengan stok packing dan stok unit, riwayat kartu stok per barang, filter kategori dan tanggal lampau, serta unduh Excel. Tidak mengubah data apa pun.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Petugas gudang / pemantau stok | `stok_gudang_barang` | lihat (daftar, data, riwayat, semua unduhan) |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| SGB-FR-01 | Filter Warehouse (gudang berjenis stok, belum dihapus; tanpa pilihan "semua"; gudang pertama terpilih), Category ("ALL CATEGORY" + kategori belum dihapus), dan Change Date (hanya sampai kemarin, dapat dikosongkan). | `[RE-K]` |
| SGB-FR-02 | Daftar semua barang belum dihapus untuk gudang terpilih, termasuk stok 0: Category, Code, Nama Barang, Warehouse, Unit Packing, Stok Packing, Convertion, Stok Unit; angka 2 desimal; Stok Packing = stok ÷ konversi bila stok dan konversi > 0, selain itu 0. | `[RE-K]` |
| SGB-FR-03 | Pencarian code, nama, kategori; urut hanya kolom Category, Code, Nama Barang; urutan awal Category lalu id barang. | `[RE-K]` |
| SGB-FR-04 | Stok pada tanggal lampau dihitung dari kartu stok: `stok_sesudah` baris terakhir di gudang itu sampai akhir tanggal; barang tanpa riwayat = 0. | `[KEP]` |
| SGB-FR-05 | History (modal): kartu stok barang di gudang urut naik; Hist Date, Hist By, Dari Gudang, Ke Gudang, Qty, Stock Awal, Stock Akhir, No Trans, Keterangan. Dari/Ke diturunkan dari jenis transaksi (incoming, outgoing, adjustment plus/minus). Menampilkan paling banyak 1000 baris terbaru. | `[RE-K]` `[USULAN]` |
| SGB-FR-06 | Download Excel daftar (sesuai filter) dan Excel history satu barang (hanya bila filter tanggal kosong); kolom sama dengan Sendigs, "ID PROGRAM" yang salah label menjadi "ID BARANG". Unduhan tercatat di Activity Log. | `[RE-K]` |
| SGB-FR-07 | Tanpa perubahan data, tanpa approval, tanpa jurnal. | `[RE-K]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| SGB-NFR-01 | Satu izin `lihat` berlaku untuk halaman, data, history, dan semua unduhan. |
| SGB-NFR-02 | Gudang, kategori, tanggal, id barang, pengurutan, dan paging divalidasi; query terparameter; pencarian `LIKE … ESCAPE`. |
| SGB-NFR-03 | Teks dari kartu stok (no transaksi, keterangan, nama) dikirim sebagai data dan di-escape oleh Vue; Excel menulis semua sel sebagai teks sehingga tidak terbaca sebagai rumus. |

## 5. Di luar cakupan
Modul kembar `stok_gudang_pusat` dan `stok_gudang_produksi`, kolom Booking/Available/Expired (dikomentari di Sendigs), tabel snapshot `warehouse_stock_per_day`, stok lintas gudang, migrasi data Sendigs.

## 6. Perbedaan dari Sendigs (celah ditutup)
Endpoint data, history, dan unduhan tanpa izin → satu izin untuk semuanya; SQL injection pada gudang, barang, kategori, urutan, dan limit → validasi dan parameter; urut kolom Warehouse memicu error → kolom di-whitelist; stok lampau salah (join tabel lama `new_inventory_4`) → dihitung dari kartu stok; seluruh stok gudang dimuat ke memori tiap request → satu query dengan join; XSS pada no transaksi dan keterangan → di-escape; Excel berformat `.xlsx` tetapi isi Excel5 dan sel dapat terbaca sebagai rumus → XLSX asli dengan teks inline; gudang bukan stok dapat dibaca → ditolak.

## 7. Pertanyaan terbuka
- **Q-SGB-01** Stok lampau hanya akurat sejak kartu stok ditulis modul Incoming/Outgoing/Adjustment; perlu tabel snapshot harian atau saldo awal?
- **Q-SGB-02** Dari/Ke Gudang pada history diturunkan dari jenis transaksi; perlu disimpan di kartu stok?
- **Q-SGB-03** Pilihan jumlah baris per halaman 250 dan 500 (Sendigs) belum tersedia di komponen tabel bersama.
- **Q-SGB-04** Perlu pembatasan hak per gudang (siapa boleh melihat gudang mana)?
- **Q-SGB-05** Perlu kolom Booking/Available/Expired dan modul stok per gudang lain (pusat, produksi)?
