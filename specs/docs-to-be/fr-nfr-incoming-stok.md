# Kebutuhan Fungsional & Non-Fungsional — Incoming Stok Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** hasil reverse engineering modul `incoming_stok` Sendigs (`Incoming_stok.php`, `Incoming_cash_model.php`, `move_warehouse_stok`), jalur Kasbon dan Pembelian Cash.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu baru **Warehouse Stock** (kelompok 13) berisi Incoming Stok.
- **Modul terkait:** Stock Master (`accessories`), Warehouse, PR Stok, Metode Pembelian, Kasbon PR, Role & Permission, Activity Log.
- **Database:** `warehouse_adjustment`, `warehouse_adjustment_detail`, `warehouse_history`, `tr_cost_book`, `warehouse_stock` (diperluas). Migrasi `2026_12_31_090000_incoming_stok.php`.

Penomoran memakai awalan **INS-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 11-12-2026.

## 1. Ringkasan
Penerimaan barang stok ke gudang. Pengguna memilih sumber (Kasbon atau Pembelian Cash), dokumen, gudang stok, PIC, lalu mengisi Qty Diterima per barang. Simpan langsung menambah stok gudang, kartu stok, dan HPP moving average per gudang. Tanpa approval, tanpa jurnal, tanpa edit/hapus.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Penerima barang | `incoming_stok` | lihat (daftar, detail, cetak), tambah (form, simpan) |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| INS-FR-01 | Sumber Kasbon: kasbon PR jenis stok berfase Disetujui; baris dari `kasbon_pr_detail`. | `[KEP]` |
| INS-FR-02 | Sumber Pembelian Cash: PR Stok Disetujui, tidak ditolak/ditutup, `metode_pembelian = 3`; baris `status_app = Y`. | `[KEP]` |
| INS-FR-03 | Dokumen hanya tampil bila masih punya sisa; sisa = qty dokumen − total qty diterima (dari `warehouse_adjustment_detail`). | `[RE-K]` |
| INS-FR-04 | Gudang tujuan wajib berjenis stok dan aktif; PIC wajib; tanggal tidak ke depan dan paling lama 31 hari ke belakang. | `[USULAN]` |
| INS-FR-05 | Qty Diterima > 0 dan ≤ sisa (dihitung ulang server); baris kosong/0 diabaikan; minimal satu baris. | `[RE-K]` `[STD]` |
| INS-FR-06 | Qty gudang = qty diterima × konversi barang; stok, kartu stok (`warehouse_history`), dan `tr_cost_book` memakai satuan gudang. | `[RE-K]` `[USULAN]` |
| INS-FR-07 | HPP moving average per gudang: (nilai neraca sebelumnya + qty × harga dokumen) / (stok sebelumnya + qty gudang). Harga dibaca dari dokumen sumber. | `[KEP]` |
| INS-FR-08 | Nomor transaksi `TRA` + yymm + 4 digit; cost book `CBO-YYYY-MM-NNNNNN`; dibuat dalam transaksi dengan kunci dan UNIQUE. | `[RE-K]` |
| INS-FR-09 | Daftar (No Trans, Tanggal, Nomor Dokumen, Nomor PR, Warehouse, Qty, PIC, By, Dated), detail modal, cetak PDF "INCOMING BARANG STOK" dari server. | `[RE-K]` |
| INS-FR-10 | Tanpa jurnal. | `[KEP]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| INS-NFR-01 | Seluruh penerimaan dalam satu transaksi database; kunci baris dokumen sumber dan stok; gagal = tidak ada perubahan. |
| INS-NFR-02 | Izin per aksi; detail dan cetak memeriksa hak; kode tidak ada = 404. |
| INS-NFR-03 | Query terparameter, teks di-escape (Vue/Blade), aksi tercatat di Activity Log. |

## 5. Di luar cakupan
PO dan Supplier, dokumen Direct Payment, jurnal persediaan, `price_book`, `warehouse_stock_per_day`, edit/batal penerimaan, approval, Incoming Material/Asset/Departemen, outgoing, migrasi data Sendigs.

## 6. Perbedaan dari Sendigs (celah ditutup)
Endpoint selain daftar tanpa izin → izin per aksi; detail/cetak IDOR → cek hak + 404; qty tidak dibatasi server dan barang/harga dari klien → sisa dihitung ulang, barang harus milik dokumen, harga dari sumber; jurnal dari klien → tidak ada; cost book/stok tidak atomik dan tanpa kunci → satu transaksi dengan `FOR UPDATE`; nomor `MAX+1` tanpa kunci → dikunci + UNIQUE; satuan campur → konversi konsisten; SQL injection (no_po, order/limit DataTables) → parameter; XSS → escape; permission dipakai bersama Pembayaran Material → kode sendiri; gudang tidak divalidasi jenis → divalidasi; tanggal bebas → dibatasi.

## 7. Pertanyaan terbuka
- **Q-INS-01** Kapan jurnal persediaan dibentuk setelah PO/Supplier ada (COA stok dan lawan GR/IR/hutang)?
- **Q-INS-02** Direct Payment: perlu dokumen Cash sendiri dan syarat Paid sebelum barang diterima?
- **Q-INS-03** Pembatalan/koreksi penerimaan yang salah (Sendigs tidak punya).
- **Q-INS-04** Harga HPP Cash memakai harga PR; ganti ke harga invoice/Price Reference disetujui?
- **Q-INS-05** Kasbon belum Dibayar apakah boleh diterima (Sendigs mengizinkan)?
