# Kebutuhan Fungsional & Non-Fungsional: Expense Report Satu Pintu (Kasbon PR dan Pengajuan Biaya) Labmania · TO BE

- **Versi:** **TO BE** draf 9, 22-12-2026 (form mengikuti Sendigs, ESP-FR-27 sampai ESP-FR-32: **baru di mockup**, aplikasi belum)
- **Sumber:** `input/Invoice & Pengajuan/2026-12-22-expense-report-satu-pintu-non-operation/`, `2026-12-22-form-expense-report-ui-sama/`, `2026-12-22-preview-jurnal-form-expense/`, `2026-12-22-tab-pengembalian-lebih-expense/`, `2026-12-22-nominal-pengembalian-kasbon/`, `2026-12-22-verifikasi-nominal-beda/`, `2026-12-22-keputusan-setelah-analisa-esp/`, `2026-12-22-form-expense-ikuti-sendigs/`, dan `2026-12-22-form-pengajuan-biaya-sama-kasbon-pr/` `[ESP]`; form Sendigs `[RE-E]`
- **Status:** **DRAF.** Arah rancangan (Opsi A) disetujui pengguna; rincian bertanda `[USULAN]` menunggu konfirmasi. Tahap 1 sudah diimplementasikan 22-12-2026 (migrasi `2027_01_20_090000`, `2027_01_21_090000`), diterapkan ke `db_labmania` lokal 22-12-2026; tes browser dilakukan di salinan data. Tahap 2: ESP-FR-10 sampai ESP-FR-14 diimplementasikan 22-12-2026; ESP-FR-15 (menyembunyikan menu lama) belum, menunggu pengguna mencoba. Di Expense List, cakupan baris program mengikuti hak modul Expense Report (ESP-FR-12).
- **Paket:** Non Operation, sidebar **Expense & Kasbon › Input Expense, Expense List**
- **Modul terkait:** Laporan Expense `fr-nfr-expense-lap.md` (ELP), Expense Report program `fr-nfr-expense-report.md` (ER), Pengajuan Biaya `fr-nfr-pengajuan-biaya.md` (PB), Monitoring Budget, Profit Loss, Manage Peserta (Close Program), Role & Permission
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html` › Expense & Kasbon (`mod-expense-non-op.js`)
- **Database:** perlu migrasi saat diimplementasikan (bagian 7): kolom pengembalian Kasbon PR, dan `expense_report_detail.keterangan` menjadi TEXT. ERD diperbarui bersama migrasinya.

Awalan nomor: **ESP-**.

## Penanda sumber

| Penanda | Arti |
|---|---|
| `[ESP-n]` | kutipan pengguna di notes 22-12-2026 |
| `[ELP]`, `[ER]`, `[PB]` | aturan yang sudah berlaku di dokumen modul tersebut; di sini hanya dirujuk |
| `[USULAN]` | usulan analis, belum dinyatakan pengguna atau BA |

## 1. Ringkasan

Pengguna membuat semua Expense Report dari **Input Expense**. Tombol **+ Tambah Expense Report** membuka popup dengan dua tab sumber: **Kasbon PR** dan **Pengajuan Biaya** `[ESP-2]`. Yang disatukan adalah pintu masuk dan daftarnya. Aturan tiap jenis laporan tidak berubah.

```
                             ┌─ tab Kasbon PR ──────► form Expense Non Operation ─► Finance ─► Management ─► expense_lap
+ Tambah Expense Report ─────┤
                             └─ tab Pengajuan Biaya ► form tampilan Kasbon PR ───► Finance ──────────────► expense_report
```

### Tahap

| Tahap | Isi | Menu Expense Report lama |
|---|---|---|
| 1 | Tab Pengajuan Biaya di popup `[ESP-2]` | tetap tampil |
| 2 `[USULAN]` | Daftar gabungan; laporan program ikut masuk ke tab Pengembalian Kasbon dan Lebih Expense | disembunyikan setelah Tahap 2 dipakai dan disetujui |

Tab Pengembalian Kasbon dan Lebih Expense untuk **Kasbon PR** masuk Tahap 1 `[ESP-11]`. Tahap 2 dipisah karena menu lama masih memegang pengembalian kasbon dan reimburse laporan program. Menyembunyikannya di Tahap 1 membuat dua proses itu tidak punya tempat.

### Perbedaan yang dipertahankan

| Hal | Kasbon PR (Non Operation) | Pengajuan Biaya (program) |
|---|---|---|
| Sumber | Kasbon PR yang memenuhi syarat ELP | Kasbon berstatus **Paid**; Direct Payment tidak memakai laporan `[ER]` |
| Baris realisasi | Terkunci pada item PR, COA mengikuti item (ESP-FR-28; aplikasi sekarang masih bebas). Direct Expense tetap bebas, maksimal 30 | Terkunci pada item kasbon, tanpa COA |
| PPN dan PPh | Ada (ESP-FR-30; aplikasi sekarang belum) | Ada (ESP-FR-32; aplikasi sekarang belum) |
| Bukti | Wajib, maksimal 2 per baris | Nota wajib untuk item bernilai, JPG/PNG/PDF 2 MB |
| Keterangan selisih | Wajib bila selisih tidak nol | Opsional |
| Approval | Finance, lalu Management | Finance saja |
| Lebih kasbon | Upload bukti, lalu verifikasi Finance (ESP-FR-22, ESP-FR-23); jurnal melunasi akun kasbon | Upload bukti, lalu verifikasi Finance; jurnal melunasi piutang |
| Lebih expense | Request Payment | Finance menandai dibayar |
| Nomor | `ER-YYYY-NNNNN` | `LMI/ER/MM/yy-zzz` |
| Dipakai oleh | Jurnal | Monitoring Budget, Profit Loss, syarat Close Program |

## 2. Aktor

| Aktor | Yang dilakukan |
|---|---|
| Pengaju | Memilih kasbon miliknya, mengisi laporan, merevisi laporan yang ditolak |
| Finance | Menyetujui kedua jenis laporan di menu Approval masing-masing; memverifikasi pengembalian; menandai reimburse dibayar |
| Management | Menyetujui laporan Non Operation (tingkat 2) |
| Superadmin | Semua data dan semua aksi, termasuk memverifikasi pengembalian laporannya sendiri `[ESP-18]` |

## 3. Use case

| ID | Use case | Aktor | Tahap |
|---|---|---|---|
| ESP-UC-01 | Membuat Expense Report dari kasbon Pengajuan Biaya lewat Input Expense | Pengaju | 1 |
| ESP-UC-02 | Membuat Expense Report dari Kasbon PR lewat tab Kasbon PR | Pengaju | 1 |
| ESP-UC-03 | Melihat kedua jenis laporan dalam satu daftar | Pengaju, Finance | 2 |
| ESP-UC-04 | Mengirim bukti pengembalian kasbon program dari Input Expense | Pengaju | 2 |
| ESP-UC-05 | Menandai lebih expense program dibayar dari Expense List | Finance | 2 |
| ESP-UC-06 | Mengirim bukti pengembalian Kasbon PR | Pengaju | 1 |
| ESP-UC-07 | Memverifikasi pengembalian Kasbon PR | Finance | 1 |
| ESP-UC-08 | Memantau pembayaran lebih expense Kasbon PR | Pengaju, Finance | 1 |

## 4. Kebutuhan fungsional

### Tahap 1

| ID | Kebutuhan | Sumber |
|---|---|---|
| ESP-FR-01 | Popup **Tambah Expense Report** di Input Expense memiliki tab **Kasbon PR** dan **Pengajuan Biaya**. Tiap tab menampilkan jumlah kasbon yang belum dilaporkan | `[ESP-2]`; jumlah `[USULAN]` |
| ESP-FR-02 | Tab Pengajuan Biaya berisi pengajuan jenis **Kasbon** berstatus **Paid**, dari program Final, milik pengaju (Superadmin: semua), yang belum punya Expense Report | `[ESP-2]` + `[ER]` |
| ESP-FR-03 | Kolom tab Pengajuan Biaya: #, No. Kasbon, Tanggal, Program (nomor, judul, kategori), Keperluan, Pengaju, Jumlah (Rp), Aksi | `[USULAN]` |
| ESP-FR-04 | Pencarian dan halaman (10 baris) berlaku per tab. Pindah tab mengosongkan pencarian | `[ELP]` + `[USULAN]` |
| ESP-FR-05 | **Proses Report** di tab Pengajuan Biaya membuka form dengan tampilan yang sama seperti form Kasbon PR: Informasi, Detail Realisasi, Total Expense, Selisih, Keterangan selisih. Aturan isian tetap ER-FR-04 sampai ER-FR-06 | `[ESP-2]`, `[ESP-7]` + `[ER]` |
| ESP-FR-16 | Beda yang tetap terlihat pada form dari Pengajuan Biaya: ada Program dan Kategori; Deskripsi terkunci dengan qty dan harga kasbon di bawahnya; tidak ada kolom Tanggal, COA, dan Aksi, serta tidak ada Tambah Baris; Tanggal laporan otomatis; Keterangan selisih opsional | `[ER]` + `[USULAN]` |
| ESP-FR-17 | Informasi terisi awal dari keperluan kasbon dan dapat diubah; disimpan sebagai Keterangan Laporan. Kartu ringkasan tidak ada di form ini | `[ESP-7]` + `[USULAN]` |
| ESP-FR-18 | Di bawah Detail Realisasi, form Expense Report (Kasbon PR dan Pengajuan Biaya) menampilkan **Preview Jurnal Expense dan Pertanggungjawaban Kasbon**: Tanggal Jurnal, COA, Nama Company, Nama Account, Deskripsi, Debit, Kredit, Total Balancing. Direct Expense menampilkan **Alokasi Akun Pembebanan (COA)** dengan satu kolom Nominal Alokasi. Isi dihitung ulang saat form berubah dan tidak disimpan | `[ESP-8]`, `[ESP-9]`, `[RE-E]` |
| ESP-FR-19 | Baris preview sama dengan jurnal yang dibentuk saat approval. **Kasbon PR:** debit COA tiap baris realisasi, kredit COA kasbon sebesar yang terpakai (terkecil antara kasbon dan expense), kredit hutang reimburse `9999-99-99` bila lebih expense; sisa kasbon hanya ditulis sebagai keterangan (`app/Support/ExpenseLap.php` `journal`). **Pengajuan Biaya:** aturan ER, termasuk baris piutang bila lebih kasbon, dengan COA placeholder | `[ESP-9]`, `[ER]`, kode Labmania |
| ESP-FR-20 | Baris tanpa COA tampil sebagai "COA belum dipilih". Bila total masih 0, bagian ini menampilkan petunjuk pengisian. Baris pajak mengikuti ESP-FR-31; aplikasi sekarang belum punya isian pajak | `[USULAN]` |
| ESP-FR-21 | Input Expense dan Expense List memiliki tab **Laporan Expense**, **Pengembalian Kasbon**, dan **Lebih Expense**. Pengembalian Kasbon berisi Expense Report Kasbon PR yang disetujui Management dengan sisa kasbon, dengan sub-tab **Perlu Upload**, **Menunggu Verifikasi**, **Selesai**. Input Expense hanya dokumen sendiri (Superadmin: semua) | `[ESP-10]`, `[ESP-11]`, `[RE-E]` |
| ESP-FR-22 | **Upload Bukti**: bank tujuan, tanggal transfer, nominal transfer, dan bukti (JPG, PNG, PDF, 2 MB) wajib. Nominal terisi awal sebesar sisa kasbon, dapat diubah pemohon, dan harus lebih dari 0; selisihnya terhadap sisa kasbon ditampilkan. Setelah dikirim, status menjadi Menunggu Verifikasi. Jurnal pengembalian ditampilkan sebagai draft: debit bank, kredit akun kasbon, sebesar nominal yang diisi. Bank tujuan dipilih dari Master Bank (`ms_bank`, akun `coa_bank`) `[ESP-15]`. Akun kasbon adalah akun yang didebit saat kasbon dibayar: `kasbon_pr.coa`, atau `1103-01-14` bila kosong (`RpSources::debitLines`) `[ESP-16]`. Nominal laporan program tetap mengikuti ER-FR-09 | `[ESP-12]`, `[RE-E]`, `[ESP-15]`, `[ESP-16]`; tampilan selisih `[USULAN]` |
| ESP-FR-23 | Finance memverifikasi di **Approval › Verifikasi Pengembalian Kasbon** bersama laporan program. Finance melihat nominal yang ditransfer, sisa kasbon, dan selisihnya. Tiga checklist wajib dicentang, termasuk dana masuk sesuai dengan sisa kasbon; setelah itu jurnal disimpan dan status Selesai. Nominal yang beda dari sisa kasbon tidak memblokir verifikasi: Finance yang memutuskan, dan jurnal dibukukan sebesar nominal yang ditransfer `[ESP-13]`. Penolakan wajib beralasan dan mengembalikan laporan ke Perlu Upload. Pemohon tidak dapat memverifikasi laporannya sendiri, kecuali Superadmin `[ESP-18]` | `[RE-E]`, `[ESP-18]` |
| ESP-FR-24 | **Lebih Expense** memantau reimburse Kasbon PR lewat Request Payment, tanpa tombol bayar. Sub-tab: **Belum Diproses** (Menunggu Diajukan atau Ditolak, beserta alasan), **Diproses** (Diajukan ke Request Payment atau Waiting Payment, beserta nomor PGJ), **Dibayar** | `[ESP-10]`, `[RE-E]`; status dari `app/Support/RpSources.php` `state` |
| ESP-FR-25 | Form Direct Expense dan Expense Report Kasbon PR tetap punya **Bank**, **Nomor Rekening**, dan **Nama Rekening** (maks. 100, 50, dan 100 karakter, opsional). Pada Expense Report ketiganya terisi dari kasbon dan dapat diubah. Form dari Pengajuan Biaya tidak memilikinya | `[ESP-14]`, form aplikasi `ExpenseLap/Form.vue` |
| ESP-FR-26 | **Keterangan** per item laporan program maksimal 300 karakter. Kolom `expense_report_detail.keterangan` (sekarang varchar 255) menjadi TEXT, dan validasi server menjadi 300 | `[ESP-17]` |
| ESP-FR-06 | Setelah simpan atau kembali, pengguna kembali ke halaman asalnya: Input Expense bila dibuka dari sana, menu lama bila dibuka dari menu lama | `[USULAN]` |
| ESP-FR-07 | Setelah laporan program tersimpan, Input Expense menampilkan nomor laporan dan tombol **Lihat Laporan**, karena di Tahap 1 laporan itu belum ada di daftar | `[USULAN]` |
| ESP-FR-08 | Popup punya keadaan memuat, gagal mengambil data (dengan **Coba lagi**), belum ada kasbon, dan pencarian tanpa hasil. Kegagalan satu tab tidak menutup tab lain | `[USULAN]` |
| ESP-FR-09 | Satu kasbon tetap hanya punya satu laporan. Bila kasbon sudah dilaporkan dari jendela lain, server menolak dan popup dimuat ulang | `[ER]`, `[ELP]` |

### Tahap 2

| ID | Kebutuhan | Sumber |
|---|---|---|
| ESP-FR-10 | Input Expense dan Expense List memuat laporan Non Operation dan laporan program, dengan label jenis di bawah nomor dan filter **Jenis laporan** | `[ESP-1]` + `[USULAN]` |
| ESP-FR-11 | Input Expense hanya memuat dokumen sendiri (Superadmin: semua). Expense List memuat seluruh dokumen | `[ELP]` |
| ESP-FR-12 | Status, aksi, dan approver tiap baris mengikuti modul asalnya. Label status tidak diseragamkan | `[USULAN]` |
| ESP-FR-13 | Tab **Pengembalian Kasbon** dan **Lebih Expense** dari menu lama juga memuat laporan program, dengan kolom Sumber. Aturan prosesnya tetap ER | `[USULAN]` |
| ESP-FR-14 | Laporan program yang ditolak direvisi dari daftar gabungan dengan form ESP-FR-05 dan nomor yang sama | `[ER]`, `[ESP-7]` |
| ESP-FR-15 | Menu **Pengajuan Biaya › Expense Report** disembunyikan. Alamat lama tetap dapat dibuka supaya tautan lama tidak putus | `[USULAN]` |

### Form mengikuti Sendigs (baru di mockup)

ESP-FR-27 sampai ESP-FR-31 menggantikan bagian ESP-FR-05, ESP-FR-16, ESP-FR-19, dan aturan baris Kasbon PR `fr-nfr-expense-lap.md` yang bertentangan. Aplikasi masih memakai aturan lama sampai kelimanya diimplementasikan.

| ID | Kebutuhan | Sumber |
|---|---|---|
| ESP-FR-27 | Form Expense Report (Kasbon PR dan Pengajuan Biaya) menampilkan **Kasbon Awal** (Qty, Harga, Total, terkunci) berdampingan dengan **Realisasi Expense Report** (Qty, Harga diisi, Total) per item. Ringkasan total ada di bawah tabel | `[ESP-19]`, `[RE-E]`; penerapan di form Pengajuan Biaya `[USULAN]` |
| ESP-FR-28 | **Kasbon PR (diimplementasikan 22-12-2026, migrasi `2027_01_22_090000`):** baris mengikuti item PR dan tidak dapat ditambah atau dihapus. Deskripsi, Spesifikasi, dan Akun COA terkunci; COA diambil dari item PR; bila kosong atau tidak ada di GL memakai COA kasbon, lalu `1304-01-01` `[ESP-23]`. Dokumen yang dibuat sebelumnya tetap diedit dengan baris bebas. Qty 0 berarti item tidak jadi dibeli. Total realisasi harus lebih dari 0; bukti wajib untuk item bernilai | `[ESP-19]`, `[RE-E]` |
| ESP-FR-29 | Kolom **Spesifikasi** ada di form Kasbon PR (terkunci) dan Direct Expense (diisi, maks. 200 karakter) | `[ESP-19]`, `[RE-E]`; panjang `[USULAN]` |
| ESP-FR-30 | **(diimplementasikan 22-12-2026, migrasi `2027_01_23`; Pengajuan Biaya `2027_01_24`)** Kasbon PR dan Direct Expense: **PPN** (nominal), **PPh 21 atau 23** (nominal), dan centang **Kena PPh** per item. Realisasi adalah uang yang dibayar ke vendor sebelum PPN dan sudah dipotong PPh. **Biaya/DPP** = Realisasi + PPh. **Dibayar ke Vendor** = Realisasi + PPN; angka ini yang dibandingkan dengan kasbon (Direct Expense: diganti ke karyawan). PPh lebih dari 0 wajib punya minimal satu item Kena PPh. Bila item hanya satu, Kena PPh tercentang dari awal. Preview jurnal tetap menampilkan baris hutang PPh walaupun belum ada item dicentang, disertai peringatan (perilaku Sendigs). Laporan Pengajuan Biaya: ESP-FR-32. Karena pajaknya dijurnal dari laporan, centang PPN/PPh di Request Payment dikunci mati untuk Kasbon PR, Direct Expense, dan Reimburse `[USULAN]` (Sendigs tidak menguncinya) | `[ESP-21]`, `[RE-E]` |
| ESP-FR-31 | Jurnal: PPh dibagi ke item Kena PPh secara proporsional (sisa pembulatan di item terakhir) dan menambah debit item; debit PPN; kredit hutang PPh. Kasbon PR: kredit akun kasbon sebesar yang terkecil antara kasbon dan Dibayar ke Vendor, kelebihannya kredit hutang reimburse. Direct Expense: PPh tampil negatif, total alokasi = Dibayar ke Vendor. Sisa kasbon (perlu dikembalikan) dan lebih expense (reimburse) dihitung dari Dibayar ke Vendor. Kode akun di mockup disalin dari Sendigs sebagai contoh (Q-ESP-10) | `[ESP-21]`, `[RE-E]`; konvensi akun kasbon mengikuti ESP-FR-19 |

| ESP-FR-32 | **Form dari Pengajuan Biaya** sama dengan form Kasbon PR: Akun COA, Barang/Jasa, Spesifikasi, Tanggal, Kasbon Awal, Realisasi, Kena PPh, Bukti, Keterangan, PPN, PPh, ringkasan, dan rekening (terisi dari kasbon). Akun COA mengikuti kategori biaya (masih placeholder, Q-ER-06); Spesifikasi kosong karena pengajuan tidak menyimpannya. Pajak disimpan bersama laporan dan ikut ke jurnal serta halaman approval; laporan berpajak selalu direvisi di form ini. Approval Finance saja, jurnal piutang, dan Keterangan selisih opsional tetap. Menggantikan ESP-FR-16 | `[ESP-22]`; isi kolom COA dan Spesifikasi `[USULAN]` |

## 5. Hak akses `[USULAN]`

| Bagian | Hak yang diperiksa |
|---|---|
| Tab Kasbon PR dan + Tambah Expense | `expense_lap` Add |
| Tab Pengajuan Biaya | `expense_report` Add |
| Tombol + Tambah Expense Report | salah satu dari dua hak di atas |
| Baris laporan program di daftar (Tahap 2) | `expense_report` View |
| Tab Pengembalian Kasbon, Lebih Expense: baris Kasbon PR | `expense_lap` View; upload bukti hanya pemohon (Superadmin: semua) |
| Tab Pengembalian Kasbon, Lebih Expense: baris program (Tahap 2) | aturan ER yang berlaku |
| Verifikasi pengembalian Kasbon PR | hak menu Verifikasi Pengembalian Kasbon yang sudah ada; bukan pemohon, kecuali Superadmin `[ESP-18]` |

Tab tanpa hak tidak ditampilkan. Halaman Input Expense sendiri tetap memerlukan `expense_lap` View, sehingga pemohon biaya program yang belum memilikinya perlu diberi hak itu lewat Role & Permission. Tidak ada hak yang ditambahkan otomatis.

## 6. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| ESP-NFR-01 | Server memeriksa hak dan kepemilikan pada setiap permintaan. Menyembunyikan tab bukan pengaman |
| ESP-NFR-02 | Alamat kembali dipilih server dari daftar tetap (Input Expense, Expense List, atau menu lama), bukan alamat bebas dari browser |
| ESP-NFR-03 | Daftar gabungan difilter, diurutkan, dan dibagi halaman di server dengan jumlah total yang benar. Urutan: tanggal terbaru, lalu nomor |
| ESP-NFR-04 | Popup dapat dipakai dengan keyboard: panah kiri dan kanan pindah tab, Escape menutup |
| ESP-NFR-05 | Tidak ada perubahan pada rumus Monitoring Budget, Profit Loss, atau syarat Close Program |

## 7. Data

Tab dan form dari Pengajuan Biaya tidak memerlukan migrasi, kecuali Keterangan per item (ESP-FR-26). **Pengembalian Kasbon PR (ESP-FR-21 sampai ESP-FR-23) memerlukan migrasi** untuk bank tujuan, tanggal transfer, nominal transfer, bukti, status pengembalian, catatan penolakan, dan verifikator; rancangan kolom dibuat saat implementasi. Jurnal pengembalian Kasbon PR tampil di Jurnal All sebagai tab Pengembalian Kasbon, tipe posting BUM `[USULAN]`. Tabel `expense_lap*` belum digambar di ERD; hanya tipe `expense_report_detail.keterangan` yang diperbarui. Lebih Expense membaca status Request Payment yang sudah ada. Tahap 1 membaca `pengajuan_biaya` dan menulis `expense_report` lewat proses yang sudah ada. Tahap 2 membaca `expense_lap` dan `expense_report` dalam satu daftar baca-saja; penulisan tetap ke tabel masing-masing.

| Kolom daftar | Non Operation | Program |
|---|---|---|
| No Dokumen | `expense_lap.no_doc` | nomor Expense Report |
| Sumber | nomor Kasbon PR, atau Direct Expense | nomor kasbon dan nomor program |
| Total Realisasi | `total_expense` | total realisasi |
| Status | fase ELP | status ER |

## 8. Di luar cakupan

Pemindahan data `expense_report` ke `expense_lap`, penyamaan tingkat approval, COA dan jurnal laporan program, reimburse laporan program lewat Request Payment, dan penyatuan menu Approval.

## 9. Kriteria terima

1. Pengaju dengan satu kasbon program Paid yang belum dilaporkan melihatnya di tab Pengajuan Biaya. Kasbon milik orang lain dan Direct Payment tidak tampil.
2. Setelah laporan disimpan, kasbon hilang dari tab, dan laporan masuk antrean Approval Expense Report Finance.
3. Realisasi yang disetujui tetap terbaca di Monitoring Budget, Profit Loss, dan syarat Close Program seperti laporan dari menu lama.
4. User tanpa `expense_report` Add tidak melihat tab Pengajuan Biaya, dan permintaannya langsung ke server ditolak.
5. Pembuatan dan approval Kasbon PR dan Direct Expense tidak berubah.
6. Expense Report Kasbon PR yang disetujui dengan sisa kasbon muncul di Perlu Upload. Setelah bukti dikirim dan diverifikasi Finance, statusnya Selesai dan jurnal pengembalian seimbang.
7. Bukti yang ditolak kembali ke Perlu Upload beserta alasannya. Pemohon selain Superadmin tidak dapat memverifikasi laporannya sendiri.
8. Status di Lebih Expense sama dengan status dokumen itu di Request Payment.
9. Rekening dari kasbon terisi di form Expense Report Kasbon PR dan tersimpan bersama laporan.
10. Keterangan per item 300 karakter tersimpan utuh; 301 karakter ditolak.

## 10. Pertanyaan terbuka

| ID | Pertanyaan | Usulan |
|---|---|---|
| Q-ESP-01 | Tahap 2 dikerjakan langsung setelah Tahap 1, atau setelah Tahap 1 dipakai dulu? | Setelah Tahap 1 dipakai |
| Q-ESP-02 | Siapa saja pemohon biaya program yang perlu diberi hak Input Expense? | Semua role yang sekarang punya `expense_report` Add |
| Q-ESP-03 | Dua format nomor (`ER-YYYY-NNNNN` dan `LMI/ER/MM/yy-zzz`) tampil di satu daftar. Dibiarkan? Terkait Q-ELP-05 | Dibiarkan; label jenis membedakannya |
| Q-ESP-04 | Tab mana yang terbuka pertama? | Kasbon PR; bila kosong atau tanpa hak, Pengajuan Biaya |
| Q-ESP-05 | Kapan menu Expense Report lama disembunyikan? | Setelah Tahap 2 disetujui |
| Q-ESP-06 | BA pada 01-12-2026 meminta halaman Expense Report program sama persis dengan acuan `[ERS]`. Apakah BA setuju form dari Input Expense memakai tampilan Kasbon PR `[ESP-7]`? | Setuju untuk form di Input Expense; form di menu lama tetap mengikuti acuan sampai menu itu disembunyikan |
| Q-ESP-07 | Lebih kasbon: Sendigs mendebit Piutang Kelebihan Kasbon `1103-01-15` saat approval, sedangkan Labmania (Kasbon PR) tidak membuat baris piutang. Mana yang dipakai? Terkait Q-ELP-03 | Tetap aturan Labmania; preview dan jurnal harus sama |
| Q-ESP-08 | ~~Nominal transfer pengembalian Kasbon PR dikunci sebesar sisa kasbon?~~ **Terjawab** `[ESP-12]`: diisi pemohon | Selesai |
| Q-ESP-09 | ~~Verifikasi dikunci bila nominal beda dari sisa kasbon?~~ **Terjawab** `[ESP-13]`: ikuti Sendigs, tidak dikunci. Bila Finance memverifikasi nominal yang beda, laporan Selesai dan selisihnya tidak diproses lagi di modul ini | Selesai |

| Q-ESP-10 | Akun pajak memakai `config labmania.payment.coa`. Di GL Labmania `1106-01-06` bernama "PPN DN Disetor"; apakah itu akun PPN Masukan yang benar? | Dikonfirmasi Finance |
| Q-ESP-11 | ~~Apakah laporan Pengajuan Biaya juga perlu PPN/PPh?~~ **Terjawab** `[ESP-22]`: form disamakan, termasuk pajak | Selesai |
| Q-ESP-12 | ~~Apakah PPN dan PPh ikut Aktual di Monitoring Budget dan Profit Loss?~~ **Terjawab** `[ESP-26]`: Realisasi saja, rumus tidak diubah | Selesai |

## 11. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 22-12-2026 | Dokumen baru dari `[ESP]`: Opsi A, dua tahap, mockup di Expense & Kasbon |
| draf 2 | 22-12-2026 | `[ESP-7]`: form dari Pengajuan Biaya memakai tampilan form Kasbon PR; ESP-FR-05 dan ESP-FR-14 diubah, ESP-FR-16, ESP-FR-17, dan Q-ESP-06 ditambah |
| draf 3 | 22-12-2026 | `[ESP-8]`, `[ESP-9]`: preview jurnal di form; ESP-FR-17 diubah, ESP-FR-18 sampai ESP-FR-20 dan Q-ESP-07 ditambah |
| draf 4 | 22-12-2026 | `[ESP-10]`, `[ESP-11]`: tab Pengembalian Kasbon dan Lebih Expense untuk Kasbon PR di Tahap 1; ESP-FR-13 diubah, ESP-FR-21 sampai ESP-FR-24, ESP-UC-06 sampai ESP-UC-08, dan Q-ESP-08 ditambah; kebutuhan migrasi dikoreksi |
| draf 5 | 22-12-2026 | `[ESP-12]`: nominal transfer pengembalian Kasbon PR diisi pemohon; ESP-FR-22 dan ESP-FR-23 diubah, Q-ESP-08 terjawab, Q-ESP-09 ditambah |
| draf 6 | 22-12-2026 | `[ESP-13]`: verifikasi tidak dikunci bila nominal beda; ESP-FR-23 diperjelas, Q-ESP-09 terjawab |
| draf 7 | 22-12-2026 | `[ESP-14]` sampai `[ESP-18]`: isian rekening dipertahankan (ESP-FR-25), keterangan 300 karakter (ESP-FR-26), bank dari Master Bank dan akun kredit (ESP-FR-22), Superadmin boleh memverifikasi laporan sendiri (ESP-FR-23); keterangan kebutuhan database di bagian awal dikoreksi |
| draf 8 | 22-12-2026 | `[ESP-19]` sampai `[ESP-21]`: form mengikuti Sendigs (ESP-FR-27 sampai ESP-FR-31: kasbon awal berdampingan, item Kasbon PR terkunci, COA dari PR, spesifikasi, PPN dan PPh); Q-ESP-10, Q-ESP-11. Tab Kasbon PR dan Pengajuan Biaya tetap. Baru di mockup |
| draf 9 | 22-12-2026 | `[ESP-22]`: form dari Pengajuan Biaya sama dengan form Kasbon PR termasuk PPN dan PPh (ESP-FR-32); Q-ESP-11 terjawab, Q-ESP-12. Baru di mockup |
| implementasi tahap 1 | 22-12-2026 | ESP-FR-27 sampai ESP-FR-29 untuk Kasbon PR dan Direct Expense masuk aplikasi; `[ESP-23]`, `[ESP-26]`. PPN/PPh dan form Pengajuan Biaya belum |
| implementasi tahap 2 dan 3 | 22-12-2026 | ESP-FR-30 sampai ESP-FR-32 masuk aplikasi `[ESP-27]`, `[ESP-28]`; Q-ESP-10 diperbarui |
