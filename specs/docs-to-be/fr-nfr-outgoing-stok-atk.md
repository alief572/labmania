# Kebutuhan Fungsional & Non-Fungsional — Outgoing ATK Household Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 11-12-2026
- **Sumber:** hasil reverse engineering modul `outgoing_stok_atk` Sendigs (`Outgoing_stok_atk.php`, `Outgoing_stok_atk_model.php`, `move_warehouse_stok`, `generateNoTransaksiStok`).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu **Warehouse Stock** (kelompok 13) berisi Incoming Stok dan Outgoing ATK Household.
- **Modul terkait:** Incoming Stok, Stock Master (`accessories`), Warehouse, Master Departemen (`ms_departemen`), Role & Permission, Activity Log.
- **Database:** `warehouse_adjustment` (category `outgoing stok`), `warehouse_adjustment_detail`, `warehouse_history`, `tr_cost_book`, `warehouse_stock`, `price_book_produksi` (baru). Migrasi `2027_01_01_090000_outgoing_stok_atk.php` berjalan di atas migrasi Incoming (`2026_12_31_090000`).

Penomoran memakai awalan **OUT-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 11-12-2026.

## 1. Ringkasan
Pengeluaran barang stok ATK/Household untuk satu Department. Pengguna memilih Department, tanggal, PIC, keterangan, lalu mengisi Request per barang dari Daftar Barang Stok. Simpan langsung mengurangi stok gudang, menulis kartu stok, dua baris cost book, dan `price_book_produksi`. Tanpa approval, tanpa jurnal, tanpa edit/hapus.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Petugas gudang ATK | `outgoing_stok_atk` | lihat (daftar, detail, cetak, export Excel), tambah (form, daftar barang, simpan) |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| OUT-FR-01 | Daftar transaksi `category = outgoing stok`: No Trans, Tanggal, Department, Detail Barang (nama — qty unit), Qty Unit, PIC, By, Dated, Option (Detail, Cetak). Pencarian kode, department, PIC, kode/nama barang; kolom urut sama dengan Sendigs. | `[RE-K]` |
| OUT-FR-02 | Form: Department wajib; Date Transaksi (bawaan hari ini); PIC Request dan Keterangan opsional; Daftar Barang Stok server-side (kode, nama, kategori; kolom Stok = stok gudang sumber) dengan Request, Keterangan, tombol Pindahkan ke Daftar Outgoing; Process dan Back. | `[RE-K]` |
| OUT-FR-03 | Gudang mengikuti Sendigs: stok dicek dan dikurangi di gudang id 1; cost book Out dicatat di gudang id 21 "GUDANG ATK/HOUSEHOLD"; tujuan kosong. Konstanta di `OutgoingStokAtk`. | `[RE-K]` `[KEP]` |
| OUT-FR-04 | Qty > 0 (maks 4 desimal), baris kosong/0 diabaikan, minimal satu baris, barang tidak boleh ganda; qty tidak boleh melebihi stok gudang sumber (dikunci, dihitung ulang server); satu barang kurang membatalkan seluruh transaksi. Qty dalam satuan dasar barang (tanpa konversi). | `[RE-K]` `[STD]` |
| OUT-FR-05 | Nomor transaksi `TRM` + yymm + 4 digit, dibuat dalam transaksi dengan kunci dan UNIQUE. | `[RE-K]` |
| OUT-FR-06 | Per barang dua baris cost book: **Out ke Cost Center** di gudang 21 (HPP = baris `In pembelian` terakhir bernilai > 0 di gudang 21, bisa 0; neraca berkurang) dan **In dari Gd. ATK/Household** ke gudang kosong (HPP sama; tidak menambah stok gudang mana pun), lalu satu baris `price_book_produksi` (pusat, subgudang, produksi, price_book = HPP, status Y). Ditiru persis. | `[RE-K]` `[KEP]` |
| OUT-FR-07 | Kartu stok `warehouse_history` jenis `outgoing` (stok sebelum/sesudah) dan `warehouse_stock.outgoing` bertambah. | `[RE-K]` |
| OUT-FR-08 | Detail (modal DETAIL REQUEST: No Transaksi, Department, Tanggal Outgoing, PIC, Keterangan, tabel Code/Stok Name/Qty/Unit/Keterangan) dan cetak PDF "OUTGOING BARANG STOK" dari server. Tombol cetak di daftar adalah tambahan (di Sendigs endpoint cetak tanpa tombol). | `[RE-K]` `[USULAN]` |
| OUT-FR-09 | Export Excel seluruh hasil pencarian, satu baris per barang (No, No Trans, Tanggal, Department, Nama Barang, Qty Barang, Satuan, PIC, By, Dated). | `[RE-K]` `[KEP]` |
| OUT-FR-10 | Department harus aktif di Master Departemen (pengganti HRIS Sendigs); tanggal tidak ke depan dan paling lama 31 hari ke belakang, dan dipakai juga pada cost book. | `[USULAN]` |
| OUT-FR-11 | Tanpa jurnal. | `[RE-K]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| OUT-NFR-01 | Seluruh pengeluaran dalam satu transaksi database; stok dikunci `FOR UPDATE` berurutan menurut id barang; gagal = tidak ada perubahan. |
| OUT-NFR-02 | Izin per aksi; detail, cetak, dan export memeriksa hak; kode tidak ada atau bukan `TRM` = 404. |
| OUT-NFR-03 | Query terparameter, teks di-escape (Vue/Blade), aksi tercatat di Activity Log. |

## 5. Di luar cakupan
Edit transaksi dan `kurang_stock` Sendigs, alur SPK/non-mixing/request ke subgudang (kode mati salinan modul `outgoing_stok`), `warehouse_stock_per_day`, `Costbook Awal`, jurnal persediaan, approval, retur/pembatalan, Outgoing HRGA, migrasi data Sendigs.

## 6. Perbedaan dari Sendigs (celah ditutup)
Endpoint tanpa izin → izin per aksi; detail/cetak IDOR → cek hak + 404; Department tidak divalidasi → wajib dan aktif; tanggal bebas dan cost book memakai tanggal server → tanggal dibatasi dan dipakai; qty tidak divalidasi dan baris ganda → divalidasi dan ditolak; stok tidak dikunci → `FOR UPDATE` dalam satu transaksi; nomor `MAX+1` tanpa kunci → dikunci + UNIQUE; SQL mentah → parameter; `print_r; exit` saat gagal → pesan validasi; keterangan di-lowercase → disimpan apa adanya; `modal_request_edit` POST dan `kurang_stock` (pengurangan stok ganda tanpa cek) → tidak dibawa; XSS pada nama/PIC → di-escape.

## 7. Pertanyaan terbuka
- **Q-OUT-01** Gudang sumber: id 1 (cek/kurang stok) dan id 21 (cost book) tidak konsisten di Sendigs dan diwarisi; tetapkan satu gudang ATK/Household dan pastikan id 1 dan 21 ada di master Warehouse Labmania.
- **Q-OUT-02** Tujuan kosong membuat baris cost book "In" dan `price_book_produksi` tidak berpengaruh ke stok mana pun; apakah perlu gudang/cost center tujuan nyata?
- **Q-OUT-03** HPP bergantung pada `In pembelian` di gudang 21; bila Incoming memakai gudang lain HPP tercatat 0. Ganti ke moving average gudang sumber?
- **Q-OUT-04** Jurnal persediaan/beban department saat barang keluar.
- **Q-OUT-05** Pembatalan atau koreksi pengeluaran yang salah (Sendigs tidak punya; endpoint edit/kurang stok-nya berbahaya).
- **Q-OUT-06** Perlu `accessories_category.outgoing/id_gudang` (ada di master) untuk memisahkan ATK dan HRGA? Sendigs menampilkan semua barang.
