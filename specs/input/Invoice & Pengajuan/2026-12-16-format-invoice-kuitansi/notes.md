# Format cetak Invoice dan Kuitansi dari Finance

- **Source:** BA proyek (berkas dari Finance LabMania), disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat + berkas
- **Contents:** pesan verbatim; berkas di `input/Invoice & Pengajuan/Contoh Berkas Invoice dan Kuitansi Finance/Contoh Berkas Finance/`: `Template Invoice/Template Invoice Berpajak.pdf`, `Template Invoice/Template Invoice Non Pajak.xlsx`, `Template Kuitansi/Template Kuitansi Berpajak.pdf`, `Template Kuitansi/Template Kuitansi Non Pajak.doc`, dan dua catatan "Jika nilai ... lebih dari 5 jt ada gambar materai (scan).txt"
- **Menjawab:** butir 8 dan 9 `input/Invoice & Pengajuan/2026-12-16-request-print-invoice-ppn/` (format invoice dan kwitansi menyusul)
- **Penanda:** `[FIK]`

## Verbatim

> nah untuk format invoice dan kwitansi ada di file ini ya "Contoh Berkas Invoice dan Kuitansi Finance" ada di input. boleh disesuaikan ya

## Isi berkas (ringkas)

- **Invoice Berpajak** (FR/LMI-TR-01/05/Ed.Rev-1.2, berlaku 26/07/2025): kop logo + alamat; judul "Invoice Letter"; kotak Tanggal, No Invoice, Penagihan Kepada | Jatuh Tempo; No Penawaran | No PO/SPK; tabel No, No. Cat, Item, Deskripsi (Durasi, Tanggal, Waktu, Tempat), Jumlah, Harga Satuan, Total Harga; Keterangan (rekening BRI a.n. PT, catatan potong PPN dan PPh 23 2%, kirim bukti bayar/pajak); ringkasan Sub Total (DPP), Diskon, PPN, PPh 23 2%, Biaya Lain-lain, Total (DPP+PPN), Jumlah Dibayar; Data Pembeli (nama, alamat, NPWP); tanda tangan Finance (Muhammad Fadhlurrohman) + meterai. Contoh: WAPU (instansi pemerintah), Jumlah Dibayar = DPP − PPh 23 (PPN disetor customer).
- **Invoice Non Pajak** (xlsx, tanpa kode dokumen): kotak Tanggal, No Invoice, Penagihan Kepada | No Penawaran, No PO/SPK, Jatuh Tempo; Deskripsi + Nama Peserta; ringkasan Sub Total, Diskon, PPN 11% (0), PPh (0), Biaya Lain-Lain, Total; rekening BCA a.n. Muhammad Fadhlurrohman. Nomor contoh `INV003/X/2026`.
- **Kuitansi Berpajak** (FR/LMI-TR-01/06/Ed.Rev-1.1, berlaku 01/01/2025): Telah Terima Dari | KUITANSI (Nomor `LM-I/AM/PAL/10/26-006`, Tanggal, Pembayaran IDR); tabel No. Faktur, Tanggal, Nilai Faktur, Pembayaran; Terbilang; Faktur Dibayar, Lebih Bayar; tanda tangan + meterai. Nilai = Total (DPP+PPN) invoice.
- **Kuitansi Non Pajak** (doc, FR/LMI-TR-01/06/Ed.Rev-1.1, berlaku 06/01/2025): KUITANSI (nomor), Tanggal, Kepada, "Pelanggan yang terhormat, ...", Jumlah pembayaran, Keperluan, ucapan terima kasih, tanda tangan.
- Meterai: gambar meterai (scan) bila nilai > Rp5 juta.

## Catatan penafsiran

1. Template **Berpajak** dipakai untuk invoice ber-PPN (PKP, WAPU, Non PKP, Kawasan Berikat); **Non Pajak** untuk quotation tanpa PPN.
2. "Boleh disesuaikan": nomor tetap format sistem (`LMI/INV/...`, kuitansi `LMI/KW/...` sesuai jawaban 16-12-2026), bukan `LM-I/AM/INV/...` / `INV003/X/2026` / `LM-I/AM/PAL/...` di contoh `[USULAN]`, dikonfirmasi ke BA. No PO/SPK diisi nomor Sales Order (contoh berisi `SO.2026.xx.xxxxx`). Jatuh Tempo = Tanggal Invoice (sama dengan contoh) `[USULAN]`.
3. **PPh 23 2%** muncul di template Berpajak. Usulan: dipotong customer Company dengan perlakuan PKP / WAPU / Kawasan Berikat (2% × DPP setelah diskon); Personal dan Non PKP tidak (IVC-NFR-05). Jumlah Dibayar = Total − PPN (bila WAPU / KB) − PPh 23. Jurnal dan piutang belum memuat PPh 23, menunggu Excel perbedaan perlakuan PPN (Q-IVC-20).
4. Tanda tangan dan meterai: mockup memakai kotak tempat, bukan scan asli; aplikasi menempelkan gambar tanda tangan dan meterai dari pengaturan `[USULAN]`.

## Extracted

- IVC-FR-15, IVC-FR-18, Q-IVC-10, Q-IVC-18, Q-IVC-19, Q-IVC-20 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1b)
- Mockup -> `ui-mockup/produk-to-be/mod-invoice.js`, `style.css`, `logo-labmania.png` (logo diganti versi resolusi lebih tinggi dari Template Invoice Berpajak)
