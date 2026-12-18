# Kebutuhan Fungsional & Non-Fungsional — Adjustment Stock Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 12-12-2026
- **Sumber:** hasil reverse engineering modul `adjustment_stock` Sendigs (`Adjustment_stock.php`, `Adjustment_stock_model.php`, `move_warehouse_stok_adjustment`).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu **Warehouse Stock** (kelompok 13) berisi Incoming Stok, Outgoing, dan Adjustment Stock.
- **Modul terkait:** Incoming Stok, Outgoing, Stock Master (`accessories`), Warehouse, Role & Permission, Activity Log.
- **Database:** `warehouse_adjustment` (category `adjustment stock`, kolom baru `adjustment_type`), `warehouse_adjustment_detail` (kolom baru `no_ba`), `warehouse_history`, `warehouse_stock`. Migrasi `2027_01_02_090000_adjustment_stock.php`, berjalan di atas migrasi Incoming dan Outgoing.

Penomoran memakai awalan **ADS-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 12-12-2026.

## 1. Ringkasan
Koreksi stok satu barang di satu gudang stok: **PLUS** menambah, **MINUS** mengurangi, disertai PIC dan nomor Berita Acara. Simpan langsung mengubah stok gudang dan menulis kartu stok. Tanpa approval, tanpa jurnal, tanpa cost book, tanpa edit/hapus.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Petugas gudang | `adjustment_stock` | lihat (daftar), tambah (form, simpan) |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| ADS-FR-01 | Form: Adjustment Type* (PLUS/MINUS); setelah tipe dipilih tampil Gudang* dan PIC*; Barang Name*, Qty* (maks 2 desimal), Keterangan, No BA*. Satu barang per transaksi. | `[RE-K]` |
| ADS-FR-02 | Tipe hanya PLUS dan MINUS; Mutasi tidak dibawa (di Sendigs opsinya dikomentari). | `[RE-K]` `[KEP]` |
| ADS-FR-03 | Gudang harus berjenis stok, aktif, belum dihapus; barang harus `accessories` yang belum dihapus; PIC dan No BA wajib (maks 100); Keterangan maks 1000; tanggal transaksi = hari ini (server). | `[RE-K]` `[STD]` |
| ADS-FR-04 | PLUS menambah stok (baris stok dibuat bila belum ada). MINUS mengurangi dan **ditolak bila qty melebihi stok** (baris belum ada = stok 0); stok dikunci `FOR UPDATE`. | `[KEP]` |
| ADS-FR-05 | Header, detail, stok, dan kartu stok disimpan dalam satu transaksi database; gagal = tidak ada perubahan. Kartu stok jenis `adjustment_plus`/`adjustment_minus`, keterangan "penambahan gudang plus"/"pengurangan gudang minus". | `[RE-K]` `[STD]` |
| ADS-FR-06 | Nomor transaksi `TRA` + yymm + 4 digit, satu urutan bersama Incoming Stok (`IncomingStok::nextKode`), dikunci dan UNIQUE. | `[RE-K]` |
| ADS-FR-07 | Daftar: No Trans, Type, Nama Barang, Qty (2 desimal), PIC, No BA, Ket, By, Dated; filter Type dan Barang; pencarian kode, gudang, PIC, No BA, nama barang; pengurutan sesuai kolom tampil; tanpa kolom aksi, detail, cetak, atau export. | `[RE-K]` |
| ADS-FR-08 | Tanpa cost book, tanpa jurnal, tanpa approval. | `[RE-K]` `[KEP]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| ADS-NFR-01 | Izin per aksi (daftar dan data butuh `lihat`; form dan simpan butuh `tambah`). |
| ADS-NFR-02 | Query terparameter, filter dan urutan di-whitelist, teks di-escape (Vue), aksi tercatat di Activity Log. |
| ADS-NFR-03 | Tipe, gudang, barang, dan qty divalidasi ulang di server; nilai dari klien tidak dipercaya. |

## 5. Di luar cakupan
Mutasi antar gudang, cost book/HPP, jurnal persediaan, approval, edit/batal/hapus, detail dan cetak, export, kolom Gudang di daftar, modul `adjustment` lama (salinan), migrasi data Sendigs.

## 6. Perbedaan dari Sendigs (celah ditutup)
Endpoint tanpa izin → izin per aksi; stok diubah setelah commit dan tanpa kunci → satu transaksi dengan `FOR UPDATE`; MINUS bisa membuat stok negatif → ditolak; tipe/gudang/barang/qty dari klien tidak divalidasi → divalidasi; nomor `MAX+1` tanpa kunci → dikunci + UNIQUE; SQL injection pada filter dan urutan → parameter dan whitelist; XSS pada PIC/No BA/Keterangan/nama barang → di-escape; peta kolom urut salah → sesuai kolom tampil; JOIN detail bisa menggandakan baris → satu detail per transaksi.

## 7. Pertanyaan terbuka
- **Q-ADS-01** Tanpa cost book, PLUS/MINUS mengubah stok tanpa nilai sehingga HPP moving average Incoming bisa bergeser; perlu baris cost book bernilai HPP terakhir?
- **Q-ADS-02** Jurnal persediaan untuk selisih adjustment.
- **Q-ADS-03** Pembatalan atau koreksi adjustment yang salah (Sendigs tidak punya).
- **Q-ADS-04** Mutasi antar gudang diperlukan?
- **Q-ADS-05** Tambah kolom Gudang pada daftar (Sendigs tidak menampilkan) dan detail/cetak?
- **Q-ADS-06** Tanggal transaksi saat ini selalu hari ini; perlu tanggal pilihan dengan batas backdate seperti Incoming?
