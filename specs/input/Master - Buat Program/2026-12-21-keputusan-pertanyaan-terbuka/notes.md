# Keputusan BA atas daftar pertanyaan terbuka (21-12-2026)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-21
- **Channel:** chat
- **Contents:** pesan verbatim menjawab daftar usulan analis (poin 2 dan 3), tanpa lampiran
- **Pasangan:** `input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` (butir paket Invoice - Pengajuan)

## Verbatim

> Q-MON-02 = menampilkan status ya, tarik dari penerimaan piutang nantinya
>
> Reschedule dan Refund:
> 1. kalo ada refund maka kan ada penerimaan pembayaran dulu, maka invoicing - penerimaan sesuai flow saat ini. kalo refund akan ada jurnal terpisah dan tidak berkaitan dengan invoice lagi
> 2. nah ini baiknya gmn? kalo emang reschedule maka SO ikut berubah atau batal dan buat ulang?
>
> Sertifikat dan Survey:
> 1. kunci dulu sampai ada template
> 2. iya bener setelah nama dikonfirmasi
> 3. iya ikutin usulan kamu dulu
>
> COA dan Akuntansi:
> 1. Bener, tunggu dulu COA dari labmania
>
> Master Data dan akses:
> 1. iya sesuai yang sekarang aja
> 2. untuk role dan permission masih akan difix nanti, untuk sekarang dibuka bebas dulu aja
> 3. iya sesuai usul kamu
>
> Quotation:
> 1. iya rupiah
> 2. cek dulu yang sekarang gimana
> 3. kalo ada yang ganda maka gaboleh ganda, kalo emang udah ada kasih validasi dan informasi
>
> Lain-lain:
> 1. maksud? ga paham
> 2. dari master rate, kalo emang ada perubahan nanti diedit di penjualan program
> 3. tidak ada
> 4. iya buat 7 hari, kalo udah lewat maka ada tanda
> 5. ambil dari penerimaan piutang, kalo pembayaran udah diterima maka status jadi sudah dibayar

## Pemetaan butir (nomor daftar analis 1-17)

| Butir | Pertanyaan | Keputusan |
|---|---|---|
| 1 | Q-RF-05 faktur saat refund | Invoicing → Penerimaan Piutang tetap seperti alur sekarang. Refund punya jurnal sendiri, tidak berkaitan dengan invoice. |
| 2 | Q-SO-05 SO saat reschedule | **Belum diputuskan**; BA minta saran analis. |
| 3 | Q-MON-06 format sertifikat | Tetap dikunci sampai template dari Labmania. |
| 4 | Q-MON-08 nama sertifikat | Nomor terbit setelah nama dikonfirmasi; perbaikan nama tidak otomatis mengubah Master Peserta (usulan analis disetujui). |
| 5 | Q-SRV-01 s.d. 05 survey | Ikut usulan analis: pilih nama dari daftar, dibuka/ditutup manual admin, satu set pertanyaan, bukan syarat sertifikat. Daftar pertanyaan (Q-SRV-04) tetap dari Labmania. |
| 6 | Q-IVC-14, Q-ER-06 COA | Menunggu COA dari Labmania. |
| 7 | Q-01 prefix kode master | Sesuai yang berjalan di sistem. |
| 8 | Q-37, Q-06, Q-33 role | Role & Permission difinalkan nanti; untuk sekarang hak akses dibuka bebas. |
| 9 | Q-28 s.d. 30 template | Isi default diketik Labmania sendiri di menu Template (usulan analis). |
| 10 | Q-QTN-11 cetak diskon | Rupiah saja. |
| 11 | Q-TB-01 dasar harga | BA minta dicek. Hasil cek 21-12-2026 (`app/Support/Quotation.php` `count()`): sebelum Deal dari Kuota peserta, setelah Deal dari jumlah peserta Deal. |
| 12 | Q-QTN-23 peserta ganda | Peserta tidak boleh ganda; bila sudah ada di Master Peserta, sistem memberi validasi dan informasi. |
| 13 | Q-PJ-29 kuota running | BA belum paham pertanyaannya; dijelaskan ulang. |
| 14 | Q-PJ-20 Honor Trainer | Dari Master Rate; bila berbeda diedit di costing Penjualan Program. |
| 15 | Q-MPS-02 Buka Kembali | Tidak ada. |
| 16 | Q-ER-05, Q-MB-02 batas lapor | 7 hari setelah acara selesai; lewat = diberi tanda. |
| 17 | Q-MON-02 status bayar | Monitoring Peserta menampilkan status bayar dari Penerimaan Piutang: pembayaran diterima = Sudah dibayar. |
| Poin 3 | Q-IVC-01, Q-IVC-02, Q-IVC-12, Q-PB-17 | Ditutup: sudah terjawab oleh sistem (tabel invoice sendiri, TOP, menu Penerimaan Piutang, Paid lewat Request Payment/Payment). Tidak dibantah BA. |
