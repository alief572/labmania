# Request 16-12-2026: logo print out, pernyataan konfirmasi, syarat Siap invoice, nomor invoice manual, Coretax, faktur, format invoice & kwitansi, Perlakuan PPN

- **Source:** BA proyek (sebagian dari tim Labmania), disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran (format invoice dan kwitansi menyusul)
- **Supersedes:** sebagian IVC-FR-05 (nomor invoice otomatis) dan IVC-FR-11 (Nomor Faktur wajib) di `docs/fr-nfr-invoice.md`
- **Penanda:** `[R16-1]` – `[R16-10]` (nomor butir)

## Verbatim

> terakhir aku kan ada request, ini listnya, kalo ada yang belum tolong eksekusi ya:
> 1. Penempatan logo labmania saat print out, contohnya dibagian penawaran.. belum sama dengan logi resmi. nah aku pernah attached deh contoh format labmania, ambil logo dari situ aja ya
> 2. Saat konfirmasi kehadiran peserta, bagian pernyataan belum terisi otomatis untuk kegiatan, tanggal, waktu, dan lokasi. tapi setau aku udah deh kalo pas di cetak? ini requestan dari tim labmania sih
> 3. Dashboard untuk bagian sales order. ini udah kamu kerjain sih ya
> 4. Di SO apabila mau action "Siap Dibuatkan Invoice" tidak akan bisa apabila NPWP atau data peserta yang berkaitan dengan invoice belum lengkap. tolong dibuatkan warning nya
> 5. Penomoran invoice dibuat bisa isi manual aja, tapi bagian format depan boleh dri sistem, jadi finance hanya isi bagian bulan, tahun, nomor invoice
> 6. Request untuk invoice agar bisa di export dalam format yang kompatible dengan coretac agar bisa langsung di upload untuk faktur pajak
> 7. No faktur pajak jangan dibuat wajib, karena biasanya faktur pajak diketahui tidak aktual dengan pembuatan invoice, ada saran?
> 8. Nanti aku lampiran format invoice, lalu saat print ikuti format tersebut ya
> 9. Buatkan juga print kwitansi ya, ini formatnya juga menyusul ya. lokasinya bersamaan dengan cetak invoice.
> 10. Di master peserta dan company ada select jenis perlakuan PPn ya (WAPU, PKP, Non PKP, Kawasan Berikat) ini akan mengikat ke jurnal dan invoicing
>
> tolong kerjain dulu, kalo ada yang mau ditanya, boleh make sure ke aku

## Catatan penafsiran

1. `[R16-1]` Logo resmi diambil dari `input/FR LMI TR 05 17 Daftar Hadir Peserta OKk - Copy.pdf` (gambar logo LabMania di kop). `input/Contoh print out.pdf` berisi logo Sentral Sistem, bukan LabMania. Logo dipakai di semua print out mockup yang memakai kop (Penawaran, Konfirmasi, SO, Invoice, Kwitansi, Profit Loss, Surat Tugas, Daftar Hadir, Katalog).
2. `[R16-2]` Hasil cek: surat konfirmasi yang dicetak dan halaman link Public sudah terisi kegiatan, tanggal, waktu, lokasi. Yang belum: halaman link **B2B** (diisi PIC company) menulis "pada kegiatan ini". Diperbaiki agar sama dengan surat cetak.
3. `[R16-3]` Sudah dikerjakan 14-12-2026 (`input/Master - Buat Program/2026-12-14-dashboard-so-per-sales/`, `2026-12-14-dashboard-status-so/`).
4. `[R16-4]` Data tagihan yang diperiksa sebelum **Siap dibuatkan invoice** `[USULAN]`: quotation ke Company: Alamat Company; bila ber-PPN juga NPWP Company dan Perlakuan PPN. Quotation Personal: Alamat; bila ber-PPN NPWP (Perlakuan Non PKP boleh NIK, karena faktur Coretax menerima NIK pembeli). Bila kurang: muncul peringatan berisi daftar yang kurang dan tombol ke Master Company / Master Peserta; status tidak berubah. Pemeriksaan yang sama dipakai saat Add Invoicing.
5. `[R16-5]` Nomor invoice: `LMI/INV/` dari sistem, Finance mengisi **bulan (MM)**, **tahun (yy)**, dan **nomor urut**. Terisi saran nomor berikutnya; nomor tidak boleh sama dengan invoice lain.
6. `[R16-6]` Export Coretax: file impor Faktur Pajak Keluaran (sheet Faktur dan DetailFaktur sesuai template impor DJP). Kode transaksi, kode barang/jasa, dan kode satuan masih `[USULAN]`, perlu dicek konsultan pajak / Finance dengan template DJP terbaru. Mockup: .xls (XML Spreadsheet); aplikasi: .xlsx dari template DJP.
7. `[R16-7]` Nomor Faktur tidak wajib. Saran: invoice dibuat tanpa nomor faktur → di-export ke Coretax → setelah faktur terbit, Finance mengisi lewat aksi **Isi Nomor Faktur** di invoice. Daftar menandai invoice ber-PPN yang belum punya nomor faktur.
8. `[R16-8]` Menunggu lampiran format invoice. Template cetak tetap usulan.
9. `[R16-9]` Print Kwitansi di tempat yang sama dengan Print Invoice (gear tab Invoiced dan Lihat Invoice). Format menyusul; sementara template usulan (terbilang, untuk pembayaran, kotak meterai bila > Rp5.000.000).
10. `[R16-10]` Perlakuan PPN: **PKP, WAPU, Non PKP, Kawasan Berikat** di Master Company dan Master Peserta (peserta di bawah company mengikuti company). Non PKP: PPN tetap dipungut dan jurnal sama dengan PKP; bedanya identitas faktur boleh NIK `[USULAN]`. Invoice mengambil perlakuan dari company / peserta pemesan.

## Extracted

- Invoice -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1, berangkat dari as is `docs/fr-nfr-invoice.md`)
- SO-FR-07 -> `docs-to-be/fr-nfr-sales-order.md`
- FR-31, FR-16 -> `docs-to-be/fr-nfr.md`
- QTN-FR-14, QTN-FR-25 -> `docs-to-be/fr-nfr-quotation.md`
- Mockup -> `ui-mockup/produk-to-be/` (mod-invoice.js, mod-sales-order.js, mod-master-data.js, mod-quotation.js, mod-manage-peserta.js, main.js, style.css, konfirmasi.html, logo-labmania.png)
