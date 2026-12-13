# Kebutuhan Fungsional & Non-Fungsional — Incoming Departemen Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 13-12-2026
- **Sumber:** reverse engineering modul `incoming_departemen` Sendigs.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation, grup **Purchase Order (PO)** (Incoming Departemen).
- **Modul terkait:** Purchase Order, Kasbon PR, PR Departemen, Activity Log, Role & Permission.
- **Database:** `tr_incoming_departemen`, `tr_incoming_departemen_detail` (migrasi `2027_01_10_090000_incoming_departemen.php`).

Awalan **IND-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna.

## 1. Hak menu (tidak diberikan otomatis)
`incoming_departemen`: lihat (daftar, detail, cetak, unduh dokumen), tambah (form dan simpan).

## 2. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| IND-FR-01 | Sumber: PO Departemen yang disetujui dan belum closed (per supplier), dan Kasbon PR Departemen yang disetujui (NON-PO). | `[RE-K]` `[KEP]` |
| IND-FR-02 | Satu dokumen per penerimaan; parsial boleh; sisa dan batas qty dihitung server per baris di bawah kunci dokumen. | `[USULAN]` |
| IND-FR-03 | Kode `TRD{yy}{mm}{0000}`; PIC wajib; tanggal mundur maksimal 31 hari. | `[USULAN]` |
| IND-FR-04 | Berkas dokumen PDF/JPG/PNG maksimal 5 MB, tersimpan privat dan bisa diunduh. | `[RE-K]` `[USULAN]` |
| IND-FR-05 | Cetak "TANDA TERIMA BARANG" dengan kolom Pemeriksa dan tanda tangan QC Inspector. | `[RE-K]` |
| IND-FR-06 | Penerimaan dari PO mengubah status PO (Partial/Complete), mengunci revisi PO, tampil di daftar PO dan Progress PR; "batalkan sisa" saat Close hanya melepas qty yang belum diterima. | `[USULAN]` |
| IND-FR-07 | Aturan tagihan PO tidak berubah: penerimaan bukan syarat tagihan untuk PO Departemen. | `[KEP]` |
| IND-FR-08 | Tanpa jurnal, stok, atau aset. | `[RE-K]` |

## 3. Non-fungsional
- NFR-01 Izin diperiksa di setiap endpoint. `[USULAN]`
- NFR-02 Penerimaan dan cetak tercatat di Activity Log. `[USULAN]`

## 4. Di luar cakupan
Penerimaan aset (`incoming_asset`), layar aset yatim di modul Sendigs ini, jurnal dan stok, penerimaan dari Direct Payment/Cash, batal penerimaan.

## 5. Pertanyaan terbuka (BA)
- **Q-IND-01** Perlukah jurnal saat barang/jasa diterima?
- **Q-IND-02** Perlukah approval/QC atau pembatalan penerimaan (di Sendigs penerimaan bersifat final)?
- **Q-IND-03** Nama perusahaan dan identitas pada cetakan.
