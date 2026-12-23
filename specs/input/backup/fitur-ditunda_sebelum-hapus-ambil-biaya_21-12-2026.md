# Fitur Ditunda (parkir) — Labmania TO BE

Fitur yang **sudah dirancang dan dibangun di mockup**, tetapi **dikeluarkan sementara** dari mockup dan dokumen utama
agar tidak membingungkan tim developer. Isinya tidak dibatalkan: bila BA memutuskan memakai lagi, ikuti langkah
"Mengaktifkan kembali" di setiap fitur.

- **Dibuat:** 16-12-2026, `input/Master - Buat Program/2026-12-16-parkir-fitur-ambil-biaya/` `[PKR]`
- **Aturan:** fitur di sini **tidak** dibangun di aplikasi sampai dipindah kembali ke dokumen modulnya. Nomor FR/UC-nya tidak dipakai ulang.

| # | Fitur | Modul | Ditunda | Asal keputusan |
|---|---|---|---|---|
| 1 | Ambil biaya dari Master Program lain | Penjualan Program › Daftar Master Program | 16-12-2026 | `input/Master - Buat Program/2026-12-11-ambil-biaya-master-program-lain/` `[ABM]` |

---

## 1. Ambil biaya dari Master Program lain

**Latar:** request Labmania (diteruskan BA, 10 s.d. 11-12-2026): costing Master Program sering sama, hanya beda Product, dan tidak mau
menginput dua kali. Usulan awal "Duplikat Master Program" ditolak BA karena Product ikut sama; diganti dengan mengambil **biaya saja**.

**Kebutuhan (dipindah dari `fr-nfr-master-program.md`):**

| Kode | Kebutuhan | Sumber |
|---|---|---|
| MP-FR-18 | **Ambil biaya dari Master Program lain** `[ABM]`: di form Master Program (Draft) bagian Fixed Cost ada tombol **"Ambil biaya dari Master Program lain"**. Aktor memilih satu Master Program sumber berstatus **Final** (selain dirinya); popup menampilkan Product sumber, jumlah dan total Fixed Cost, Variable Cost / peserta, serta daftar item. Setelah dikonfirmasi, **semua** item Fixed Cost dan Variable Cost di form (termasuk isian awal Default Cost dan biaya lain) **diganti** dengan salinan item sumber, **persis sama** nama, satuan, dan nominalnya, walaupun Master Rate sudah berubah `[ABM]`; nominal dan item **tetap dapat diubah / dihapus / ditambah** sesudahnya `[ABM]`. Yang **tidak** ikut: Product, durasi, Jam Pembelajaran, target peserta, harga jual / peserta, target profit; Qty dan total mengikuti durasi dan target Master Program yang sedang dibuat. Master Program sumber tidak berubah. Saat disimpan, Activity Log mencatat "Costing MP-… diambil dari Master Program MP-…" (tanpa kolom baru) `[USULAN]`. Hanya di Master Program; Penjualan Program sudah menyalin costing dari Master Program-nya (PJ-FR-04). | `[ABM]` + `[USULAN]` (popup, konfirmasi ganti, Activity Log) |
| MP-FR-15 (tambahan) | **To be 11-12-2026** `[ABM]`: costing Master Program Final boleh dipakai sebagai **sumber biaya** Master Program baru (MP-FR-18); Master Program Final itu sendiri tetap tidak disalin utuh dan tidak berubah. | `[ABM]` |

**Data:** tidak ada tabel atau kolom baru; Activity Log aksi "Ambil Biaya".

**Mockup (kode tetap ada):** `ui-mockup/produk-to-be/mod-program.js` — saklar `FITUR_AMBIL_BIAYA` (awal file), tombol di bagian Fixed Cost form Master Program (`const ambil`), popup `pfAmbil()`, Activity Log saat simpan (`pf.ambilDari`); aksi `pf-ambil` di `main.js`; gaya `.pf-ambil`, `.pf-ambil-list` di `style.css`.

**Mengaktifkan kembali:**
1. Mockup: ubah `const FITUR_AMBIL_BIAYA = false;` menjadi `true` di `ui-mockup/produk-to-be/mod-program.js`.
2. Dokumen: kembalikan baris MP-FR-18 dan kalimat tambahan MP-FR-15 di atas ke `docs-to-be/fr-nfr-master-program.md` (ganti baris ~~MP-FR-18~~), catat di riwayat perubahan, dan hapus fitur ini dari tabel di atas.
