# Review tim Labmania atas Invoice di ERP (nomor manual, cetak, tanda tangan, keterangan, referensi, catatan request)

- **Source:** tim Labmania (review hasil uji ERP), diteruskan BA proyek lewat sesi Claude Code; jawaban klarifikasi dari BA
- **Date:** 2026-12-30 (review diterima), 2026-12-31 (jawaban klarifikasi)
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Supersedes:** sebagian `input/Invoice & Pengajuan/2026-12-16-request-print-invoice-ppn/` butir 5 (awalan nomor dari sistem), `input/Invoice & Pengajuan/2026-12-16-jawaban-format-nomor-finance/` butir 1 (awalan `LM-I/AM/INV/` khusus invoice) dan butir 3 (Jatuh Tempo = Tanggal Invoice)
- **Penanda:** `[RTL-n]` (butir review), `[JRT-n]` (jawaban BA)

## Verbatim review tim Labmania

> 1. Nomor invoice transkasi berpajak dan tidak berpajak berbeda format kalau di kami sehingga lebih baik menggunakan kolom pengisian manual saja semua nomornya jadi tidak ada prefixnya seperti LM-I/AM/INV (khusus invoice).
> 2. Tampilan invoice hasil cetakan belum seusuai dengan format yang seharusnya, kolom no penawaran dan no so tidak ada garis table pemisah masih menyatu, jatuh tempo belum rapi dan tidak sesuai dengan format asli, kolom data pembeli untuk pengisian data sesuai npwp belum tersedia.
> 3. Untuk invoice dan kuitansi juga belum tersedia pilihan tanda tangan bercap dan bermaterai dengan yang tidak pakai materai. Jika pengubahan di data master bagian user akan cukup merepotkan jika harus bolak balik mengganti data tanda tangan setiap ingin menerbitkan invoice atau kuitansi.
> 4. Untuk Keterangan pada poin no 2 disini tertulis : Bukti pembayaran harap dikirimkan melalui nomor WhatsApp 0899-8245-205 atau email fatlabmania@gmail.com dengan subject Bukti Pembayaran (judul kegiatan) - (nama peserta)
> Mohon diubah menjadi :
> Bukti pembayaran harap dikirimkan melalui nomor WhatsApp 0899-8245-205 atau email fatlabmania@gmail.com dengan subject Bukti Pembayaran – No invoice
> 5. Nomor referensi seperti penawran dan no so belum tercantum pada invoice di erp. Untuk no so akan ada kemungkinan customer minta dilampirkan no po mereka, mohon ditambahkan semacam space tambahan dibagian keterangan dibawah yang bisa kami edit apabila diperlukan (kolom pengisian manual) yang hanya muncul apabila diisikan saja.
> 6. Perlu adanya semacam note yang dapat diisikan oleh tim yang merequest invoice, karena ada beberapa kasus invoice minta dibuatkan backdate atau request tambahan lainnya dari customer sehingga setiap tim bisa saling mengecek catatannya. Catatan tersebut apabila ada perubahan ada notifikasi di halaman so/uninvoicing dan ada semacam history perubahannya supaya memudahkan untuk pengecekkan. Dibuatkan semacam kolom komentar jika requestnya memang tidak bisa dipenuhi karena sebab tertentu atau ada dokumen tambahan yang memang diperlukan tetapi belum dikirimkan/diupload di erp pada bagian uninvoicing yang mau diproseskan.

## Pertanyaan klarifikasi analis (30-12-2026)

1. Jatuh tempo: diisi manual per invoice, atau cukup tata letak (nilai tetap = Tanggal Invoice)?
2. Data pembeli sesuai NPWP diisi di mana: form invoice, Master Company/Peserta, atau keduanya?
3. Pilihan tanda tangan: opsi apa saja dan gambarnya dari mana?

## Verbatim jawaban BA (31-12-2026)

> 1. untuk itu boleh dibuatkan fieldnya ya untuk pengisian tanggal jatuh tempo
> 2. untuk di invoice tarik aja dari data master tetapi kalo kosong bisa isi dan bisa edit, nanti yang di master custome ikut terupdate
> 3. ada 2, tergantung nominal gitu, nah tapi aku lagi make sure untuk nominal berapa yang pakai ttd + cap + materai dan nominal berapa yang hanya ttd + cap. untuk ttd nanti sama seperti yang di penawaran, narik ttd dari master user aja ya

> poin 3:
> user yang membuat invoice ya.
> gambar cap aku tanyakan dulu dan materai jg perlu aku make sure dulu

## Catatan penafsiran

1. `[RTL-1]` Nomor Invoice diisi **manual penuh** (teks bebas), tanpa awalan dari sistem; Berpajak dan Non Pajak sama. Tetap wajib dan unik `[USULAN]`. Nomor kuitansi (`LM-I/AM/PAL/...`), Penawaran, dan SO **tidak berubah** ("khusus invoice"). Saran nomor otomatis dihapus; form menampilkan nomor invoice terakhir sebagai petunjuk `[USULAN]`.
2. `[RTL-2]` Cetak Berpajak: kotak No Penawaran dan No PO/SPK dipisah garis tabel seperti template `FR/LMI-TR-01/05`; Jatuh Tempo dirapikan mengikuti template (kanan atas, sejajar dua baris Tanggal dan No Invoice). Non Pajak mengikuti template Non Pajak.
3. `[JRT-1]` **Tanggal Jatuh Tempo** menjadi field di form invoice (wajib, default = Tanggal Invoice, tidak boleh sebelum Tanggal Invoice `[USULAN]`), dicetak di invoice. Menggantikan "Jatuh Tempo = Tanggal Invoice" `[JFN-3]`.
4. `[JRT-2]` **Data Pembeli sesuai NPWP** di form invoice (bagian Data Invoice): Nama, Alamat, NPWP. Company: dari kolom Master Company yang sudah ada `vat_name` (Nama sesuai NPWP), `npwp_address` (Alamat sesuai NPWP), `npwp`. Bila kosong diisi di form; semua dapat diedit; saat Save nilai yang diubah **ikut memperbarui Master Company** dan dicatat Activity Log. Personal: Nama = nama peserta (tidak diubah dari invoice `[USULAN]`), Alamat dan NPWP / NIK dapat diedit dan ikut memperbarui Master Peserta. Invoice menyimpan salinan (snapshot), jadi invoice lama tidak berubah bila master diubah kemudian. Master Company mendapat field Nama sesuai NPWP dan Alamat sesuai NPWP di form.
5. `[JRT-3]` Tanda tangan: **dua bentuk** menurut nominal: **TTD + cap + meterai** dan **TTD + cap** (tanpa meterai). Gambar TTD diambil dari **Master User pembuat invoice** (sama seperti Penawaran mengambil TTD sales); nama di bawah tanda tangan = nama pembuat invoice `[USULAN]`. Berlaku untuk Invoice dan Kuitansi. Masih menunggu BA: (a) **batas nominal** bermeterai, sementara tetap > Rp5.000.000 `[USULAN]`; (b) **sumber gambar cap**; (c) **gambar meterai**. Sampai dijawab, mockup menampilkan kotak tempat cap dan meterai.
6. `[RTL-4]` Subject bukti pembayaran menjadi **"Bukti Pembayaran – [No Invoice]"**, di Berpajak dan Non Pajak.
7. `[RTL-5]` No Penawaran dan No SO tampil di **Lihat Invoice** dan form Add Invoicing (di cetak sudah ada). Field baru **Keterangan tambahan** (teks bebas, opsional; mis. No PO customer) di form invoice, dapat diubah setelah invoice dibuat lewat aksi **Ubah Keterangan Tambahan** (Activity Log) `[USULAN]`; dicetak sebagai butir terakhir Keterangan **hanya bila diisi**.
8. `[RTL-6]` **Catatan Request Invoice** di Sales Order: diisi tim yang meminta invoice (mis. backdate, request customer). Setiap simpan menjadi versi baru (**riwayat** siapa, kapan, isi). **Komentar** di SO yang sama untuk Finance atau tim lain (mis. request tidak dapat dipenuhi, dokumen tambahan belum diunggah), boleh melampirkan berkas `[USULAN]`. **Notifikasi**: penanda "Catatan diubah" / "Komentar baru" di daftar Sales Order dan tab Uninvoiced sampai user membuka SO atau Add Invoicing tersebut `[USULAN]`. Catatan dan komentar tampil di detail SO, Add Invoicing, dan Lihat Invoice. Yang boleh menulis: user yang dapat membuka SO atau Invoicing `[USULAN]`.

## Extracted

- IVC-FR-03, IVC-FR-04, IVC-FR-05, IVC-FR-11, IVC-FR-13, IVC-FR-15, IVC-FR-18, IVC-FR-20 – IVC-FR-22 (baru), UC-94, IVC-NFR-03, Q-IVC-21 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1j)
- SO-FR-28, SO-FR-29 (baru), UC-95, UC-96, SO-NFR-08, Q-SO-08 -> `docs-to-be/fr-nfr-sales-order.md` (to be draf 1z)
- Tabel/kolom: `invoice` (+ `tgl_jatuh_tempo`, `keterangan_tambahan`, nomor teks bebas), `sales_order_catatan`, `sales_order_komentar`, `sales_order_baca` (baru) -> `docs-to-be/struktur-database-labmania.xlsx`, `docs-to-be/diagrams/erd.drawio`
- Mockup -> `ui-mockup/produk-to-be/mod-invoice.js`, `mod-sales-order.js`, `mod-master-data.js`, `style.css`
