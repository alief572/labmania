# Kebutuhan Fungsional & Non-Fungsional — Incoming Asset Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 13-12-2026
- **Sumber:** reverse engineering modul `incoming_asset/asset` Sendigs.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation, grup **Purchase Order (PO)** (Incoming Asset).
- **Modul terkait:** Purchase Order, PR Asset, Activity Log, Role & Permission.
- **Database:** `tr_incoming_asset`, `tr_incoming_asset_detail` (migrasi `2027_01_11_090000_incoming_asset.php`).

Awalan **INA-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna.

## 1. Hak menu (tidak diberikan otomatis)
`incoming_asset`: lihat (daftar, detail, cetak, unduh dokumen), tambah (form dan simpan).

## 2. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| INA-FR-01 | Sumber: PO Asset yang disetujui, belum closed, dan masih ada sisa. | `[RE-K]` `[USULAN]` |
| INA-FR-02 | Penerimaan boleh parsial; qty bilangan bulat; sisa dihitung server di bawah kunci PO. | `[KEP]` |
| INA-FR-03 | Status YES/NO per barang; NO dicatat tetapi tidak mengurangi sisa. | `[KEP]` |
| INA-FR-04 | Department wajib (terisi dari PR), Cost Center teks bebas, PIC wajib, tanggal mundur maksimal 31 hari; kode `TAS{yy}{mm}{0000}`. | `[RE-K]` `[USULAN]` |
| INA-FR-05 | Berkas dokumen PDF/JPG/PNG maksimal 5 MB, tersimpan privat. | `[RE-K]` `[USULAN]` |
| INA-FR-06 | Cetak "TANDA TERIMA BARANG" landscape dengan Pemeriksa dan tanda tangan QC Inspector. | `[RE-K]` |
| INA-FR-07 | Penerimaan (YES) mengubah status PO, mengunci revisi, tampil di daftar PO dan Progress PR; aturan tagihan dan Close PO tidak berubah. | `[KEP]` `[USULAN]` |
| INA-FR-08 | Hanya tanda terima: tanpa daftar aset, penyusutan, jurnal, atau stok. | `[KEP]` |

## 3. Non-fungsional
- NFR-01 Izin diperiksa di setiap endpoint. `[USULAN]`
- NFR-02 Penerimaan dan cetak tercatat di Activity Log. `[USULAN]`

## 4. Di luar cakupan
Master aset, kode aset, penyusutan, mutasi, disposal; jurnal; batal penerimaan.

## 5. Pertanyaan terbuka (BA)
- **Q-INA-01** Daftar aset, kapitalisasi, dan penyusutan sebagai modul berikutnya?
- **Q-INA-02** Perlukah master Cost Center?
- **Q-INA-03** Perlukah pembatalan penerimaan?
