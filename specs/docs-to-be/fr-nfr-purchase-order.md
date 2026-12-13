# Kebutuhan Fungsional & Non-Fungsional — Purchase Order Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 13-12-2026
- **Sumber:** reverse engineering modul `purchase_order`, `approval_po`, `closed_po`, dan penerimaan PO di `incoming_stok` Sendigs.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: **Purchase Order (PO)** (Purchase Order, Closed PO), **Approval Non Op** (Approval PO), **Master Data Non Op** (Master Supplier).
- **Modul terkait:** PR Stok, PR Departemen, PR Asset, Metode Pembelian, Incoming Stok, Activity Log, Role & Permission.
- **Database:** `ms_supplier`, `tr_purchase_order`, `tr_purchase_order_detail`, `tr_purchase_order_top` (migrasi `2027_01_08_090000_purchase_order.php`); penerimaan memakai `warehouse_adjustment(_detail)` dengan `tipe = po`.

Awalan **POR-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna.

## 1. Aktor dan hak menu (tidak diberikan otomatis)
| Menu | Aksi |
|---|---|
| `purchase_order` | lihat (daftar, detail, cetak), tambah (pilih PR, buat), ubah (revisi, close) |
| `approval_po` | lihat, approve (approve dan reject) |
| `closed_po` | lihat |
| `master_data.supplier` | lihat, tambah, ubah (termasuk aktif/nonaktif) |

## 2. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| POR-FR-01 | Sumber: baris PR bermetode pembelian PO yang sudah disetujui dan belum ditutup (Stok: hanya baris `status_app = Y`; Departemen: qty/harga revisi bila ada; Asset). Satu PO satu jenis PR. Sumber konsultan tidak dibawa. | `[RE-K]` `[KEP]` |
| POR-FR-02 | Sisa PR = qty disetujui − qty PO berjalan; PO closed yang melepas sisa hanya menghitung qty diterima. PO ditolak tetap mengikat sampai direvisi atau di-close. | `[KEP]` |
| POR-FR-03 | Supplier dari Master Supplier (aktif). Kurs wajib untuk mata uang selain IDR. | `[KEP]` `[USULAN]` |
| POR-FR-04 | Per baris: gross = harga × qty; diskon persen atau nilai; PPN 11% bila ditandai; total header = jumlah baris + biaya kirim. Dihitung server. | `[RE-K]` `[USULAN]` |
| POR-FR-05 | TOP (DP, Progress, Retensi, Pelunasan) total ≤ 100%; nilai = Grand Total × persen. Belum dikonsumsi modul pembayaran. | `[RE-K]` `[USULAN]` |
| POR-FR-06 | Nomor `P{yy}{00001}` dan `PO-{000}/MP/{mm}/{yyyy}`, unik, dibuat dalam transaksi. | `[RE-K]` |
| POR-FR-07 | Revisi hanya bila belum ada penerimaan dan belum closed; baris tidak ditambah atau dihapus; revisi +1 dan kembali menunggu approval. | `[RE-K]` `[USULAN]` |
| POR-FR-08 | Approval satu tingkat; mencatat penyetuju; memeriksa nomor revisi; alasan wajib saat ditolak. | `[RE-K]` `[USULAN]` |
| POR-FR-09 | Close wajib alasan. Stok: sisa belum diterima dilepas. Departemen/Asset (belum ada penerimaan barang): pengguna memilih barang sudah diterima atau sisa dibatalkan. | `[KEP]` `[USULAN]` |
| POR-FR-10 | Incoming Stok menerima dari PO stok yang disetujui dan belum closed; qty tidak melebihi sisa PO; HPP = harga setelah diskon × kurs, tanpa PPN dan biaya kirim. | `[RE-K]` `[USULAN]` |
| POR-FR-11 | Progress PR menampilkan tahap PO (menunggu approval, ditolak, disetujui, diterima sebagian/lengkap). | `[USULAN]` |
| POR-FR-12 | Cetak PDF: identitas perusahaan, supplier, barang, total, TOP, Syarat & Ketentuan, tanda tangan; watermark bila belum disetujui atau closed. | `[RE-K]` `[USULAN]` |

## 3. Non-fungsional
- NFR-01 Izin diperiksa di setiap endpoint. `[USULAN]`
- NFR-02 Header PR dan PO dikunci saat ditulis agar tidak over-order; angka dari browser hanya pratinjau. `[USULAN]`
- NFR-03 Setiap perubahan dan cetak tercatat di Activity Log. `[USULAN]`

## 4. Di luar cakupan
Receive Invoice, jurnal PO, pembayaran TOP; penerimaan barang Departemen/Asset; `po_aset`, `approval_non_po`, `purchase` lama; budget check; migrasi data Sendigs.

## 5. Pertanyaan terbuka (BA)
- **Q-POR-01** HPP tanpa PPN dan biaya kirim — benar?
- **Q-POR-02** Format nomor `PO-.../MP/...` dipakai apa adanya untuk Labmania?
- **Q-POR-03** Syarat & Ketentuan dan identitas cetak (alamat, NPWP perusahaan belum ada di konfigurasi) untuk Labmania?
- **Q-POR-04** Approval satu tingkat cukup, atau bertingkat menurut nilai?
- **Q-POR-05** Daftar Group TOP (DP, Progress, Retensi, Pelunasan) sesuai?
