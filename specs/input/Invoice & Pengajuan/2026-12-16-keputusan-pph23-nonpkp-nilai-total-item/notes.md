# Keputusan BA: tanpa PPh 23 dan Non PKP; kalimat Nilai Total; Item tanpa jenis ganda; alur faktur

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Menjawab:** pertanyaan sesi 16-12-2026: PPh 23 / Non PKP (Q-IVC-20, `2026-12-16-excel-perlakuan-ppn-invoice-consulting/`), kalimat request Labmania no 10 ([KRL-10], `input/Master - Buat Program/2026-11-30-keputusan-request-labmania/`), awalan jenis di judul Product (`input/Master - Buat Program/2026-12-14-item-jenis-judul-penawaran/`), alur faktur pajak
- **Supersedes:** butir 10 `2026-12-16-request-print-invoice-ppn/` sebagian (pilihan Non PKP dihapus); PPh 23 di `2026-12-16-format-invoice-kuitansi/` catatan 3
- **Penanda:** `[KPN-n]`

## Verbatim

> 1. PPh 23 gausah ada, gausah diikutin yang request labmania ya. Non PKP juga gausah ada dulu ya
> 2. Ikutin usulan kamu dulu aja ya
> 3. ikutin usulan kamu aja
> 4. Boleh sesuai usulan kamu

## Catatan penafsiran

1. `[KPN-1]` **PPh 23 tidak ada** di invoice (baris PPh 23 di template Berpajak tidak dicetak; Jumlah Dibayar = Total dikurangi PPN bila WAPU / Kawasan Berikat). **Non PKP tidak dipakai dulu**: Perlakuan PPN di Master Company / Master Peserta = PKP, WAPU, Kawasan Berikat; peserta personal default PKP. Pemeriksaan data tagihan Personal tetap NPWP **atau NIK** (faktur Coretax menerima NIK pembeli orang pribadi) `[USULAN]`.
2. `[KPN-2]` Request Labmania no 10: dipakai kalimat usulan "Nilai Total adalah nilai yang dibayarkan oleh pelanggan, sudah termasuk PPN." (quotation tanpa PPN: tanpa "sudah termasuk PPN"), dicetak tepat di bawah nama pelanggan di Penawaran. Diganti bila kalimat asli dari Labmania diterima.
3. `[KPN-3]` Kolom Item: jenis tidak ditulis bila judul Product sudah diawali nama jenisnya ("Pelatihan ISO/IEC 17025:2017", bukan "Pelatihan - Pelatihan ISO/IEC 17025:2017"). Data contoh tidak diubah.
4. `[KPN-4]` Alur faktur pajak sesuai usulan: data NPWP/NIK lengkap sebelum SO Siap invoice → invoice dibuat tanpa nomor faktur → (Export Coretax, ditunda) → Isi Nomor Faktur setelah faktur terbit. Nomor faktur tidak dicetak di invoice (format Finance tidak memuatnya).

## Extracted

- IVC-FR-04, IVC-FR-08, IVC-FR-10, IVC-FR-15, IVC-FR-17, Q-IVC-20 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1d)
- FR-16, FR-31 -> `docs-to-be/fr-nfr.md` (to be draf 1n)
- SO-FR-07 -> `docs-to-be/fr-nfr-sales-order.md` (to be draf 1v)
- QTN-FR-14 -> `docs-to-be/fr-nfr-quotation.md` (to be draf 1ze)
- Mockup -> `ui-mockup/produk-to-be/mod-invoice.js`, `mod-master-data.js`, `mod-quotation.js`, `style.css`
