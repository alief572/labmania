# Format Print Pengajuan mengikuti "Contoh print out"; lampiran ikut dicetak

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat + file
- **Contents:** pernyataan verbatim; file contoh `input/Contoh print out.pdf` (diletakkan user di root `input/`, 5 halaman A4, cetakan "Print Kasbon - KS-2026-00353" dari sistem ERP acuan)
- **Melengkapi / menggantikan:** format usulan analis di `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/` (`[PPB]`) dan `2026-11-30-print-pengajuan-sebelum-payment/` (`[PPB2]`)

## Verbatim

> itu aku kasih di input "Contoh print out" ikutin kayak gitu ya, lalu di pengajuan biaya kan ada upload lampiran pengajuan.. nanti keikut print ya

## Isi file contoh

- **Halaman 1:** judul tengah "Print Kasbon - [nomor]"; data dua kolom (kiri: No. SPK, Customer, Address, Project, Keterangan; kanan: Project Leader, Sales, Waktu, Keperluan); "List Item [kategori]" dengan tabel No., Item, **Estimasi** (Qty, Price / Unit), **Total Budget**, **Pengajuan** (Qty, Price / Unit, Total Pengajuan), **Sisa Qty**, **Sisa Budget**, baris Total; Bank / Bank Number / Account Name; tanda tangan **Mengajukan / Mengetahui / Mengetahui** (nama + tanggal); "Tgl Approve Kasbon oleh Direktur : tanggal jam"; kaki halaman "Printed by : [user], [hari, tanggal] [jam] / [nomor]".
- **Halaman 2 – 5:** dokumen pendukung (cetakan SPK project), dengan kaki halaman Printed by yang sama.

## Catatan penafsiran

1. Halaman 1 diikuti apa adanya, dengan pemetaan ke Labmania: No. SPK → No. Program, Project → Program, Project Leader → Trainer, Address → alamat Company (B2B; Public "-"), Keterangan → deskripsi pengajuan, Keperluan → "[customer], [No. Program], [jenis] [kategori]", "oleh Direktur" → role penyetuju. Ditambah baris Lokasi.
2. Angka mengikuti format Labmania (titik ribuan, tanpa desimal; `fr-nfr.md` NFR-12), bukan format "3,000,000.00" di contoh.
3. Permintaan sebelumnya (budget, aktual, sisa budget, nominal) dipertahankan sebagai tabel kecil posisi budget kategori di bawah List Item, karena tabel contoh tidak memuat kolom aktual `[USULAN]`.
4. **Lampiran pengajuan** (Upload Bukti, PB-FR-10) dicetak di **halaman berikutnya**, satu berkas per halaman, dengan kaki halaman Printed by yang sama, seperti halaman 2 – 5 contoh. Berkas gambar tampil langsung; berkas PDF digabung halaman per halaman oleh server.
5. Halaman 2 – 5 contoh adalah cetakan SPK. Padanannya di Labmania (ringkasan Penjualan Program / costing) **tidak** ditambahkan karena user hanya menyebut lampiran pengajuan; ditanyakan.
6. Mengetahui pertama = penyetuju (Manajemen). Mengetahui kedua belum diketahui; sementara dikosongkan untuk Finance (sejalan dengan `[PPB2]`). Ditanyakan.

## Extracted

- PB-FR-24, PB-NFR-09, Q-PB-18 -> docs/fr-nfr-pengajuan-biaya.md (draf 4d)
- Mockup Pengajuan Biaya (`ui-mockup/produk/`, `ui-mockup/produk-to-be/`): `pagePengajuan`, kelas `.pbp*` di `style.css`
