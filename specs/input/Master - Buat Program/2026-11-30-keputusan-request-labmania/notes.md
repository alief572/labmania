# Keputusan BA atas file "Request Labmania.xlsx" (30-11-2026)

- **Tanggal:** 30-11-2026
- **Sumber:** BA proyek di chat sesi Claude Code, membahas `input/Request Labmania.xlsx` (sheet *List Request*, 14 request) satu per satu
- **Penanda sitasi:** `[KRL]` (`[KRL-n]` = request nomor n di file Request Labmania)
- **Menggantikan:**
  - `input/Master - Buat Program/2026-11-12-jawaban-pertanyaan-terbuka/` `[JPT-33]` (link tertutup setelah H-14), dan batas Berlaku sampai sebagai penutup link (`2026-11-09-link-berlaku-quotation/`)
  - `input/Master - Buat Program/2026-11-13-reschedule-deal-ulang-so-batal/` `[RDU]` dan `2026-11-13-jawaban-multi-master-refund-top/` `[JMR-8]`, khusus batas H-1 untuk konfirmasi ulang, pendaftar baru setelah reschedule, dan Deal ulang
  - `input/Master - Buat Program/2026-10-28-jawaban-pertanyaan-program/` butir 2 (Company hanya dibuat di Master Company) dan `[JPP-2]`, khusus untuk quotation

## Verbatim

Putaran 1 (setelah daftar request dibahas):

> 1. ternyata walaupun sudah difinalkan tanggal masih bisa diedit ya, akan fix apabila sudah buat quotation. nah aku masih gatau nih gimana baiknya
> 3. untuk link jadinya akan tetap aktif sampai hari H acara ya
> 4. aku masih ga ngerti maksud requestnya apa
> 6. format dari mereka, jadi nyusul ya
> 9. nah iya ini baiknya gimana ya? apakah setiap buat quotation baiknya ada upload ttd sales? menurut kamu gimana?
> 10. coba kamu ubah duluuu ya sesuai requestnya mereka
> 11. nah ini ikutin request mereka aja, berarti saat penjualan program ke quotation masih bisa di edit ya. soalnya kan untuk public ada tuh yang kirim ke company, bisa lebih dari 1 company juga, jadi dari penjualan ya belum ada
> 12. menyusul ya, aku perlu make sure dulu
> 14. ini hold dulu

Putaran 2 (atas usulan analis):

> 1. setuju sesuai yang kamu sebut
> 3. iya semua H-0 aja ya
> 4. kalau begitu hold dulu ya, terkait yang hold tolong dicatat dan remind aku
> 9. boleh begitu, di master user ada upload ttd ya,
> 10. kalau begitu di hold dulu ya
> 11. iya sesuai saran kamu

## Usulan analis yang disetujui (diucapkan analis di sesi yang sama)

- **[KRL-1]** Tanggal dikunci saat **quotation pertama dibuat**, bukan saat Final. Penjualan Program **Final tanpa quotation** (selain Batal): "Ubah jadwal" langsung (tanggal, trainer, asisten), **tanpa batas H-7, tanpa alasan/evidence**, cukup tercatat di Activity Log. **Sudah ada quotation** (status apa pun selain Batal): wajib **Reschedule** seperti sekarang. Bila semua quotation Batal, tanggal dapat diubah langsung lagi. Alasan dikunci sejak dibuat: quotation Draft sudah punya link konfirmasi yang memuat tanggal acara.
- **[KRL-3]** Link Konfirmasi Kehadiran menerima isian sampai **hari H** (tanggal mulai acara). "Semua H-0": berlaku juga untuk **konfirmasi ulang**, **pendaftar baru setelah reschedule**, dan **Deal ulang** (sebelumnya H-1).
- **[KRL-9]** Tanda tangan sales **diunggah sekali per user di Master User** (gambar), tidak per quotation. PDF Penawaran memakai tanda tangan Sales / marketing quotation itu; bila user belum punya, blok tetap kosong untuk tanda tangan basah.
- **[KRL-11]** **Public, tujuan Company**: pilih dari Master Company atau **+ Company baru** langsung di form quotation, tersimpan ke Master Company; satu program Public dapat punya quotation ke banyak company. **B2B**: company tetap dari Penjualan Program. Isian wajib Company baru: **Nama Company + Alamat** (dicetak di Kepada); NPWP dan data pajak boleh dilengkapi nanti, tetapi **wajib sebelum invoice dibuat** (PPN/WAPU).

## Interpretasi analis

1. **[KRL-3]** "Semua H-0" dibaca: link tertutup mulai hari setelah tanggal mulai acara (hari H masih terbuka). **Berlaku sampai** quotation tidak lagi menutup link dan batas H-14 dihapus. Link tetap tertutup saat kuota penuh (Public), daftar B2B sudah dikirim, Deal, atau Batal. Untuk program multi Master Program, hari H = tanggal mulai paling awal `[USULAN]`.
2. **[KRL-3]** Deal ulang dapat disimpan bila semua peserta sudah menjawab, atau pada hari H; paling lambat hari H. Setelah hari H Deal ulang ditolak dan quotation dibatalkan (aturan lama, batasnya bergeser).
3. **[KRL-11]** Karena Company dapat dibuat dari quotation dengan isian minimal, form Master Company mengikuti aturan yang sama: wajib **Nama Company + Alamat**; field lain (termasuk NPWP) opsional, dengan penanda **Belum lengkap**. NPWP 15/16 digit tetap divalidasi bila diisi. Ini juga menjawab bagian "tanda bintang" pada **[KRL-13]** `[USULAN]`.
4. **[KRL-9]** File tanda tangan: PNG/JPG, hanya pemilik akun atau user dengan hak Master User yang dapat mengganti; tidak dapat diunduh oleh user lain `[USULAN]`.

## Hold / menyusul (minta diingatkan)

| Request | Topik | Status | Yang ditunggu |
|---|---|---|---|
| [KRL-4] | Form Konfirmasi In House: isi peserta opsional + upload Excel | **Hold** | BA belum yakin maksud request. Pertanyaan: daftar peserta boleh kosong saat konfirmasi atau kolom per peserta dikurangi? Bila kosong, kapan dan oleh siapa dilengkapi (Deal B2B min. 10, sertifikat, name table, daftar hadir)? Upload Excel oleh PIC di link atau Sales di aplikasi? |
| [KRL-6] | Nomor Katalog Product mengikuti nomor lama | **Menyusul** | Format nomor dari Labmania |
| [KRL-10] | Kalimat "Nilai Total adalah nilai yang dibayarkan..." tepat di bawah nama pelanggan | **Hold** | Kalimat lengkap; tidak ada di mockup, template penawaran, maupun kode (dugaan: diketik Labmania sebagai butir Template Keterangan kategori Syarat) |
| [KRL-12] | Pencarian Company dengan kata kunci | **Menyusul** | BA memastikan maksudnya ke Labmania |
| [KRL-14] | Edit quotation, nomor otomatis -rev1, -rev2 | **Hold** | Keputusan BA |
