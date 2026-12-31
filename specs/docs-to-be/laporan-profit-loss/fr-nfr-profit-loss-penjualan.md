# Kebutuhan Fungsional & Non-Fungsional — Laporan Profit Loss Penjualan Labmania · TO BE

- **Versi:** **TO BE** draf 4h, 30-12-2026 (peserta quotation gratis di program berbayar `[QGR]`); draf 4g, 30-12-2026 (alasan program gratis teks bebas `[ATP]`); draf 4f, 30-12-2026 (alasan program gratis opsional `[PGO]`); draf 4e, 30-12-2026 (program gratis `[PGR]`); draf 4d, 22-12-2026 (plan per Master Program `[LTP]`); draf 4c — 11-12-2026 (aksi Lihat Rincian dan Cetak per program `[PLG]`); draf 4b — 10-12-2026 (format Export Excel); draf 4a — 10-12-2026 (keterangan selisih diskon `[PLD]`); draf 4 — 10-12-2026 (konfirmasi usulan `[PLU]`: hak data per tim, filter tanpa Master Program, program Batal tidak masuk); draf 3 — 10-12-2026 (pendapatan sebelum PPN, menu Report, syarat lengkap dipindah ke Close Program `[PLK]`); draf 2 — 10-12-2026 (plan vs aktual `[PLJ]`); draf 1 — 10-12-2026
- **Sumber:** `input/Laporan Profit Loss/2026-12-10-profit-loss-penjualan/` `[PLP]`; `input/Laporan Profit Loss/2026-12-10-jawaban-pertanyaan-profit-loss/` `[PLJ]`; `input/Laporan Profit Loss/2026-12-10-jawaban-ppn-closed-nama-menu/` dan `input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/` `[PLK]`; `input/Laporan Profit Loss/2026-12-10-konfirmasi-usulan-profit-loss/` `[PLU]`; `input/Laporan Profit Loss/2026-12-10-keterangan-selisih-diskon/` `[PLD]`; `input/Laporan Profit Loss/2026-12-11-gear-lihat-cetak-per-program/` `[PLG]`
- **Status:** DRAF TO BE; semua pertanyaan terbuka terjawab (bagian 7); mockup dibuat 10-12-2026
- **Paket:** Laporan Profit Loss (paket terpisah; hanya **membaca** data paket lain, tidak mengubahnya)
- **Modul terkait:** Penjualan Program `docs-to-be/fr-nfr-penjualan-program.md` (costing Final = plan); Manage Peserta `docs-to-be/fr-nfr-manage-peserta.md` (Close Program, syarat kasbon & pengajuan MP-FR-03 `[PLK]`); Invoice `docs-to-be/fr-nfr-sales-order.md` (nilai Invoice, snapshot); Refund `docs-to-be/fr-nfr-refund.md`; Pengajuan Biaya `docs-to-be/fr-nfr-pengajuan-biaya.md` (Direct Payment Paid); Expense Report `docs-to-be/fr-nfr-expense-report.md` (realisasi kasbon); Monitoring Budget `docs-to-be/fr-nfr-monitoring-budget.md`; Role & Permission; Activity Log
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html` → Report › Profit Loss Penjualan (`mod-report.js`); data contoh dua program Closed (`plSeed`)
- **Database:** **tidak ada tabel baru**. Laporan dihitung saat dibuka dari `penjualan_program` (+ `penjualan_program_biaya`), `invoice` (+ `invoice_peserta`), `sales_order_refund`, `pengajuan_biaya(_detail)`, `expense_report(_detail)`. Karena Close Program kini mensyaratkan seluruh aktual selesai (bagian 1), angka program Closed tidak berubah lagi sehingga snapshot tidak diperlukan.

Penomoran memakai awalan **PL-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[PLP]` | keputusan BA 10-12-2026: profit loss **per penjualan** saja, biaya manajemen/overhead tidak dulu; pendapatan = yang sudah di-invoice; biaya = aktual setelah Expense Report; periode = tanggal acara program; hanya program **Closed** |
| `[PLJ]` | jawaban BA 10-12-2026 atas Q-PL-01 – Q-PL-06: biaya lain-lain bukan pendapatan; Refund mengurangi pendapatan; menu baru khusus report; hak "all" lalu diatur manual; ada **plan dan aktual**; program masuk report setelah **seluruh aktualnya ada** ("sampai bener-bener closed semua") |
| `[PLK]` | jawaban BA 10-12-2026 atas Q-PL-07 – Q-PL-09: pendapatan **sebelum PPN** (ikut saran analis); menu **Report**; Close Program ditambah syarat: semua **kasbon** punya Expense Report **Selesai** dan tidak ada pengajuan biaya Waiting Approval / Waiting Payment — report cukup memakai status Closed |
| `[PLU]` | konfirmasi BA 10-12-2026 atas usulan draf 3: program Batal tidak masuk; harga jual Penjualan Program **belum PPN** (PPN dihitung di quotation dan invoice); peserta aktual = peserta ter-invoice; honor trainer dan biaya program lain lewat Pengajuan Biaya; hak data per tim; per **Penjualan Program** saja (Master Program hanya master); filter tahun bawaan **Semua**; program yang Closed sebelum aturan Close baru tetap masuk |
| `[PLD]` | jawaban BA 10-12-2026 atas Q-PL-18: beri keterangan selisih diskon |
| `[PLG]` | permintaan BA 11-12-2026: gear per program untuk view dan print |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Laporan Profit Loss Penjualan menunjukkan **plan dan aktual** untung/rugi per Penjualan Program yang sudah **Closed** `[PLP]`, `[PLJ]`.
Aktual = pendapatan dari Invoice, dikurangi Refund dan biaya aktual program (Fixed dan Variable). Plan = angka costing Penjualan Program
Final. Biaya manajemen/overhead perusahaan (gaji, sewa kantor, dan sebagainya) **tidak** termasuk, sehingga angka ini adalah **laba kotor
program** (kontribusi program), bukan laba bersih perusahaan.

Laporan ini **bukan** laporan akuntansi: tidak membaca jurnal/COA. Angka diambil dari dokumen operasional (Penjualan Program, Invoice,
Refund, Pengajuan Biaya, Expense Report).

### Program yang masuk report

Program masuk report bila Penjualan Program **Final** dan sudah **Closed** (`penjualan_program.closed_date` terisi) `[PLP]`, `[PLK]`.
Kelengkapan seluruh aktual dijamin oleh syarat **Close Program** (Manage Peserta MP-FR-03) `[PLK]`:

1. syarat yang sudah ada: tanggal selesai acara sudah lewat, semua peserta Deal sudah ditagih, semua invoice sudah dibayar;
2. setiap pengajuan jenis **Kasbon** program itu punya Expense Report berstatus **Selesai** (sudah disetujui, dan pengembalian / reimburse bila ada sudah tuntas);
3. tidak ada pengajuan biaya (Kasbon maupun Direct Payment) yang masih **Waiting Approval** atau **Waiting Payment**.

Program Closed tidak dapat ditambah pengajuan baru (PB-FR-20), sehingga angka aktualnya tidak berubah lagi setelah masuk report.

Penjualan Program **Batal** tidak masuk report, walaupun sudah ada biaya Paid `[PLU]`. Program yang sudah Closed **sebelum** aturan Close 10-12-2026 tetap masuk apa adanya `[PLU]`: kasbon yang belum punya Expense Report Selesai tidak dihitung sebagai biaya (rumus tetap) dan ditampilkan di rincian program sebagai "tidak dihitung" `[USULAN]`.

Laporan dihitung per **Penjualan Program**; Penjualan Program yang berisi beberapa Master Program tetap satu baris. Master Program hanya sebagai master `[PLU]`.

### Istilah dan rumus

| Istilah | Arti / rumus |
|---|---|
| Periode | Tahun/bulan **tanggal mulai acara** program (`penjualan_program.tgl_mulai`) `[PLP]` |
| **Aktual** | |
| Pendapatan | Σ `invoice.penjualan` program itu untuk Invoice berstatus **invoiced** `[PLP]`. Invoice **Batal** tidak dihitung `[PLU]`. `penjualan` = nilai jual setelah diskon, **sebelum PPN** `[PLK]`: PPN dipungut untuk negara, bukan pendapatan Labmania |
| Biaya lain-lain Invoice | `invoice.biaya_lain` — **bukan** pendapatan; hanya tampil di rincian Invoice `[PLJ]` |
| Refund | Σ `sales_order_refund.nominal_refund` berstatus **selesai** atas Invoice program itu; **mengurangi** pendapatan `[PLJ]` |
| Pendapatan Bersih | Pendapatan − Refund |
| Biaya Fixed / Variable | Semua biaya program, termasuk honor trainer, diajukan lewat Pengajuan Biaya `[PLU]`. Realisasi Expense Report Selesai (`expense_report_detail.total`, termasuk lebih expense) + Direct Payment Paid (nominal), dipisah menurut `tipe_biaya` pengajuan `[PLP]`, `[PLK]`. Sama dengan Realisasi di Monitoring Budget |
| Biaya Aktual | Biaya Fixed + Biaya Variable |
| Profit (Rugi) Aktual | Pendapatan Bersih − Biaya Aktual |
| Margin | Profit ÷ Pendapatan Bersih × 100%; "—" bila Pendapatan Bersih 0 |
| **Plan** | angka Final Penjualan Program (rumus `fr-nfr-master-program.md` bagian 8) `[PLJ]` |
| Peserta Plan | `penjualan_program.target_peserta` |
| Pendapatan Plan | Harga jual / peserta × target peserta. Harga jual Penjualan Program **belum PPN**; PPN baru dihitung di quotation dan invoice `[PLU]`. Diskon quotation dijelaskan di Keterangan selisih pendapatan `[PLD]` |
| Diskon Quotation | Σ diskon quotation yang di-invoice (Total Diskon quotation, dari snapshot invoice, tidak dihitung ulang) `[PLD]`. Sudah mengurangi Pendapatan aktual; bukan pengurang kedua |
| **Keterangan selisih pendapatan** | Selisih pendapatan (aktual − plan) dipecah `[PLD]`: (1) karena jumlah peserta = (peserta aktual − peserta plan) × harga jual / peserta; (2) karena diskon quotation = − Diskon Quotation; (3) harga paket / lainnya = sisanya (mis. harga paket B2B all-in, peserta tambahan), tampil hanya bila tidak 0 `[USULAN]` |
| Biaya Fixed / Variable Plan | Total Fixed Cost / Total Variable Cost costing Final |
| Profit Plan | Pendapatan Plan − (Fixed Plan + Variable Plan) |
| **Selisih** | Aktual − Plan, per baris (peserta, pendapatan, biaya fixed, biaya variable, profit). Selisih biaya positif = biaya melebihi plan (ditandai merah); selisih pendapatan/profit positif = di atas plan `[USULAN]` |

## 2. Use Case

| Kode | Nama Use Case | User | Deskripsi | Output | FR |
|---|---|---|---|---|---|
| UC-85 | Melihat Laporan Profit Loss Penjualan | Semua role yang diberi hak View lewat Role & Permission `[PLJ]`; data sesuai PL-FR-12 `[PLU]` | Aktor membuka Report › Profit Loss Penjualan, memilih periode (tanggal acara) dan filter, membaca ringkasan plan vs aktual dan tabel per program, lalu membuka rincian satu program. | Tampilan laporan | PL-FR-01 – PL-FR-07 |
| UC-86 | Mengunduh Laporan Profit Loss Penjualan | sama dengan UC-85 | Aktor menekan Export Excel; file mengikuti filter aktif. | File Excel | PL-FR-08 |

## 3. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| PL-FR-01 | **Menu**: modul sidebar baru khusus report, **Report**, dengan sub menu **Profit Loss Penjualan**. Report lain nanti masuk modul ini. Hak Role & Permission: **View** (termasuk rincian dan Export). Semua role boleh diberi hak; pemberian hak dilakukan **manual** oleh admin di Role & Permission (migration tidak memberi hak otomatis). | `[PLJ]`, `[PLK]` |
| PL-FR-02 | **Cakupan data**: hanya Penjualan Program Final yang sudah **Closed**. Draft, **Batal**, dan Final yang belum Closed tidak tampil `[PLU]`. Kelengkapan aktual dijamin syarat Close Program (bagian 1; MP-FR-03), bukan diperiksa ulang oleh report. Program yang Closed sebelum aturan itu tetap masuk apa adanya `[PLU]`. Satu baris per **Penjualan Program**, tidak dipecah per Master Program `[PLU]`. | `[PLP]`, `[PLJ]`, `[PLK]`, `[PLU]` |
| PL-FR-03 | **Filter** (berlaku untuk ringkasan, tabel, dan Excel): tahun **tanggal mulai acara** (pilihan Semua, 2026, 2025, dan seterusnya; bawaan **Semua**) `[PLU]` dan bulan (bawaan Semua), jenis (Semua / Public / B2B), hasil aktual (Semua / Untung / Rugi), pencarian (nomor program, judul, customer). Tidak ada filter Master Program `[PLU]`. | `[PLP]`, `[PLU]` + `[USULAN]` (jenis, hasil) |
| PL-FR-04 | **Ringkasan** di atas tabel, tiga kolom **Plan / Aktual / Selisih**: jumlah peserta, Pendapatan (aktual: sebelum dan sesudah Refund), Biaya Fixed, Biaya Variable, Total Biaya, **Profit**, Margin %. Ditambah jumlah program (untung / rugi). | `[PLJ]` + `[USULAN]` |
| PL-FR-05 | **Tabel per program**, urut tanggal acara terbaru di atas: No, Program (nomor, judul, jenis, tanggal acara, customer / Public, tanggal Closed), Peserta (plan / aktual = jumlah peserta ter-invoice `[PLU]`), Pendapatan Bersih (plan / aktual), Total Biaya (plan / aktual), **Profit** (plan / aktual / selisih; aktual merah bila rugi), Margin aktual %. Baris total di bawah tabel = angka ringkasan. | `[PLJ]` + `[USULAN]` (kolom) |
| PL-FR-06 | **Rincian program** (klik nomor program): (1) tabel **Plan vs Aktual** per baris rumus (peserta, pendapatan, refund, biaya fixed, biaya variable, profit, margin); (2) daftar Invoice (nomor, tanggal, Company / peserta, penjualan, PPN, biaya lain-lain, total tagihan) — Invoice Batal tampil abu-abu dan tidak dihitung; (3) daftar Refund selesai; (4) biaya **per item** Fixed / Variable: item, plan (costing Final), aktual (Expense Report / Direct Payment), selisih; item di luar costing bertanda dengan plan 0; (5) daftar dokumen biaya (No. Kasbon + No. Expense Report, atau No. Direct Payment); kasbon tanpa Expense Report Selesai (hanya program yang Closed sebelum aturan Close 10-12-2026) ditandai "tidak dihitung". Nomor dokumen dapat diklik untuk membuka dokumennya sesuai hak akses aktor. | `[PLJ]` + `[USULAN]` |
| PL-FR-07 | **Plan vs Aktual** wajib tampil berdampingan di ringkasan, tabel, rincian, dan Excel. | `[PLJ]` |
| PL-FR-13 | **Keterangan selisih diskon** `[PLD]`: tabel Plan vs Aktual (ringkasan dan rincian program) memuat baris keterangan "Selisih pendapatan …: jumlah peserta …, diskon quotation …, harga paket / lainnya …" (rumus bagian 1); kartu Pendapatan Bersih menampilkan total diskon; tabel per program menampilkan diskon di bawah Pendapatan Bersih bila ada; Excel menambah kolom Diskon Quotation, Selisih karena Peserta, Selisih karena Diskon, Selisih Lainnya (sheet Per Program) dan baris keterangan (sheet Ringkasan). | `[PLD]` + `[USULAN]` (letak) |
| PL-FR-08 | **Export Excel**: `Profit_Loss_Penjualan_<tanggal>.xlsx` berisi sheet **Ringkasan** (tanggal unduh, pengunduh, filter, plan / aktual / selisih), **Per Program** (kolom PL-FR-05), **Per Item Biaya** (program, kategori, item, plan, aktual, selisih). Angka sebagai angka, bukan teks; mengikuti filter aktif. Tercatat di Activity Log (aksi Export). **Format** (permintaan BA 10-12-2026): setiap sheet diawali judul, keterangan "laba kotor program, belum termasuk biaya manajemen" + tanggal dan pengunduh, serta filter aktif; header tabel berwarna dan dibekukan; filter kolom di tabel data; uang format ribuan (#,##0), peserta bilangan bulat, margin persen satu desimal; lebar kolom disesuaikan; baris **Total** tebal di Per Program dan Per Item Biaya; sheet Ringkasan memuat Plan / Aktual / Selisih, keterangan selisih pendapatan, dan jumlah program untung / rugi. | `[USULAN]` |
| PL-FR-09 | **Biaya manajemen/overhead tidak termasuk**: hanya biaya yang terikat ke satu Penjualan Program lewat Pengajuan Biaya. Judul dan keterangan laporan menyebut "laba kotor program, belum termasuk biaya manajemen". | `[PLP]` |
| PL-FR-10 | **Hanya baca**: laporan tidak mengubah data, status, jurnal, atau snapshot dokumen mana pun. | `[USULAN]` |
| PL-FR-12 | **Hak data** `[PLU]`: Manajemen, Finance, Admin, dan Superadmin melihat semua program; role lain hanya program tempat ia menjadi **tim program** (Sales quotation Deal, Trainer; sama dengan PB-FR-20). Berlaku untuk ringkasan, tabel, rincian, dan Excel. | `[PLU]` |
| PL-FR-14 | **Aksi per program** `[PLG]`: kolom **Aksi** (menu gear) di tabel per program berisi **Lihat Rincian** (popup PL-FR-06; nomor program tetap dapat diklik) dan **Cetak**. Popup rincian juga punya tombol **Cetak**. Cetak = dokumen *Laporan Profit Loss Program* format cetak Labmania (kop surat), dua halaman: (1) identitas program (nomor, judul, jenis, customer, tanggal acara, lokasi, tanggal dan pelaku Closed, harga jual / peserta sebelum PPN), tabel Plan / Aktual / Selisih, keterangan selisih pendapatan dan dasar hitung, daftar invoice, Refund selesai; (2) biaya per item dengan subtotal Fixed dan Variable, dokumen biaya, kolom tanda tangan *Dibuat oleh* dan *Diketahui oleh Manajemen*. Footer: nama laporan, nomor halaman, tanggal cetak dan pencetak. Tercatat di Activity Log (aksi Cetak). Hak sama dengan View (PL-FR-01, PL-FR-12). | `[PLG]` + `[USULAN]` (isi dan tata letak cetak, tanda tangan) |
| PL-FR-15 | **Plan per Master Program** `input/Master - Buat Program/2026-12-22-lokasi-jam-target-per-program/` `[LTP]` `[LTP-2]` (menjawab `[DCQ-6]`): untuk program dengan beberapa Master Program, plan pendapatan dan biaya variable = jumlah (target × harga / biaya per peserta) setiap Master Program (PJ-FR-40). Baris Peserta plan dan aktual dihitung dalam kursi program: peserta Paket event masuk ke setiap Master Program, peserta Per program hanya ke program pilihannya. Selisih pendapatan karena jumlah peserta = jumlah (selisih peserta × harga) setiap Master Program, sehingga quotation Per program tidak lagi tercatat sebagai selisih "harga paket / lainnya". Program satu Master Program tidak berubah. | `[LTP-2]` |
| PL-FR-16 | **Program gratis** `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]` `[PGR-3]`: program gratis tetap masuk laporan setelah Closed. Pendapatan plan dan aktual Rp0; **peserta aktual = peserta Deal** (tidak ada invoice); profit = minus total biaya, sehingga yang dibandingkan adalah biaya aktual terhadap plan. Daftar dan cetak menampilkan label **Gratis** dan alasan program gratis (teks bebas) bila diisi (`[PGO]`, `input/Master - Buat Program/2026-12-30-alasan-gratis-teks-pengaju-tercatat/` `[ATP]`); kolom Margin = "gratis"; kartu ringkasan menghitung program gratis terpisah ("n untung, n rugi, n gratis"), disahkan BA `[QGR-5]`. Rincian program memuat catatan program gratis, dan bagian Invoice tertulis "Program gratis: tidak ada invoice." `[USULAN]` | `[PGR-3]` + `[USULAN]` |
| PL-FR-17 | **Peserta quotation gratis di program berbayar** `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]` `[QGR-4]`: peserta Deal dari quotation gratis (QTN-FR-52) **ikut dihitung di peserta aktual** (per Master Program: Paket event di setiap Master Program, Per program di program pilihannya), padahal tidak ada invoice, sehingga tidak menambah pendapatan. Keterangan selisih pendapatan mendapat komponen **"peserta gratis n orang"** = − jumlah peserta gratis × harga quotation (harga Paket event atau harga Master Program pilihan); komponen ini dikeluarkan dari "harga paket / lainnya". Tampil di keterangan daftar, cetak Profit Loss, dan sheet Ringkasan Export Excel (baris "Karena peserta gratis") `[USULAN]`. | `[QGR-4]` + `[USULAN]` (komponen selisih) |
| PL-FR-11 | ~~Tab Belum Lengkap~~ — **dihapus** draf 3: kelengkapan aktual kini menjadi syarat Close Program (MP-FR-03), sehingga tidak ada program Closed yang aktualnya belum lengkap. | `[PLK]` |

## 4. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Kriteria uji | FR | Sumber |
|---|---|---|---|---|---|
| PL-NFR-01 | Akurasi | Pendapatan aktual diambil dari kolom tersimpan Invoice (`invoice.penjualan`); plan dari costing Final tersimpan. Keduanya **tidak** dihitung ulang dari quotation atau master terbaru (aturan snapshot Fase 4). | Ubah Master Rate / Master Program setelah program Closed → angka laporan tidak berubah | PL-FR-05 | `[USULAN]` |
| PL-NFR-02 | Konsistensi | Biaya aktual per program **sama** dengan Realisasi program itu di Monitoring Budget; Profit Plan sama dengan profit di simulasi Penjualan Program Final (satu sumber rumus, bukan rumus kedua). | Program X: angka laporan = Monitoring Budget dan = simulasi Final | PL-FR-05 | `[USULAN]` |
| PL-NFR-03 | Akurasi | Uang tampil rupiah tanpa desimal dengan pemisah ribuan titik; Margin satu desimal. Total = Σ baris. | Baris total = penjumlahan baris di layar dan di Excel | PL-FR-04, PL-FR-05, PL-FR-08 | `[USULAN]` |
| PL-NFR-04 | Keamanan | Hanya pemilik hak View yang dapat membuka laporan, rincian, dan Excel (diperiksa di server, termasuk endpoint data dan export). | User tanpa hak → 403 di halaman, data, dan export; Sales hanya melihat program timnya | PL-FR-01, PL-FR-12 | `[USULAN]`, `[PLU]` |
| PL-NFR-05 | Kinerja | Laporan satu tahun (± 200 program Closed) tampil < 3 detik; agregasi dilakukan di database per program (tanpa query per baris). | Uji dengan data UAT satu tahun | PL-FR-05 | `[USULAN]` |

## 5. Contoh hitung

Program PJ-001 (Closed, acara 05-11-2026; plan: harga Rp 5.000.000 × 10 peserta, Fixed Rp 12.000.000, Variable Rp 1.000.000 / peserta). Program sudah Closed, artinya semua kasbon sudah Selesai di Expense Report dan tidak ada pengajuan yang menunggu → masuk report.

| Komponen | Plan | Aktual | Selisih |
|---|---|---|---|
| Peserta | 10 | 9 (Invoice A 6, Invoice B 3; Invoice C Batal) | −1 |
| Pendapatan (sebelum PPN) | Rp 50.000.000 | Rp 45.000.000 | −Rp 5.000.000 |
| Refund | — | Rp 5.000.000 | |
| **Pendapatan Bersih** | **Rp 50.000.000** | **Rp 40.000.000** | **−Rp 10.000.000** |
| Biaya Fixed | Rp 12.000.000 | Rp 9.500.000 (kasbon Rp 10.000.000, realisasi Expense Report) | −Rp 2.500.000 |
| Biaya Variable | Rp 10.000.000 | Rp 12.000.000 (Direct Payment Paid) | +Rp 2.000.000 |
| **Total Biaya** | **Rp 22.000.000** | **Rp 21.500.000** | **−Rp 500.000** |
| **Profit** | **Rp 28.000.000** (56,0%) | **Rp 18.500.000** (46,3%) | **−Rp 9.500.000** |

Biaya lain-lain di Invoice dan PPN tidak masuk pendapatan.

## 6. Batas cakupan

| Termasuk | Tidak termasuk (menyusul) |
|---|---|
| Laba kotor per Penjualan Program, plan vs aktual | Biaya manajemen / overhead, laba bersih perusahaan `[PLP]` |
| Pendapatan = sudah di-invoice, sebelum PPN | Pendapatan berbasis pelunasan (kas) |
| Biaya = aktual (Expense Report Selesai + Direct Payment Paid) | Biaya berbasis kasbon yang belum dilaporkan |
| Program Closed (aktual lengkap dijamin syarat Close) | Program yang belum Closed, program Batal `[PLU]` |
| Satu baris per Penjualan Program | Profit per Master Program `[PLU]` |
| Laporan dari dokumen operasional | Laporan laba rugi akuntansi dari jurnal / COA |

## 7. Pertanyaan terbuka

| No | Pertanyaan | Usulan analis | Status |
|---|---|---|---|
| Q-PL-01 | Biaya lain-lain Invoice termasuk pendapatan? | — | **Terjawab** `[PLJ]`: tidak |
| Q-PL-02 | Refund selesai mengurangi pendapatan? | — | **Terjawab** `[PLJ]`: ya |
| Q-PL-03 | Letak menu? | — | **Terjawab** `[PLJ]`: menu baru khusus report |
| Q-PL-04 | Siapa yang boleh melihat? | — | **Terjawab** `[PLJ]`: semua, diatur manual di Role & Permission |
| Q-PL-05 | Perlu pembanding plan? | — | **Terjawab** `[PLJ]`: ya, plan dan aktual |
| Q-PL-06 | Angka boleh berubah atau dikunci? | — | **Terjawab** `[PLJ]`: program baru masuk setelah seluruh aktualnya ada |
| Q-PL-07 | Pendapatan sebelum atau sesudah PPN? | Sebelum PPN: PPN dipungut untuk negara lalu disetor (atau dipungut langsung oleh WAPU), bukan uang Labmania | **Terjawab** `[PLK]`: sebelum PPN (ikut saran analis) |
| Q-PL-08 | Arti "sampai bener-bener closed semua"? | Syarat di report + tab Belum Lengkap, atau aturan di Close Program | **Terjawab** `[PLK]`: aturan di Close Program — semua kasbon Expense Report **Selesai**, tidak ada pengajuan Waiting Approval / Waiting Payment (MP-FR-03) |
| Q-PL-09 | Nama menu: Report atau Laporan? | Report | **Terjawab** `[PLK]`: Report |
| Q-PL-10 | Program Batal dengan biaya Paid masuk report? | baris tersendiri atau abaikan | **Terjawab** `[PLU]`: tidak masuk |
| Q-PL-11 | Harga jual Penjualan Program sudah sebelum PPN? | — | **Terjawab** `[PLU]`: ya, PPN dihitung di quotation dan invoice |
| Q-PL-12 | Peserta aktual dihitung dari apa? | peserta ter-invoice | **Terjawab** `[PLU]`: ikut usulan |
| Q-PL-13 | Semua biaya program lewat Pengajuan Biaya? | — | **Terjawab** `[PLU]`: ya, termasuk honor trainer |
| Q-PL-14 | Hak data? | semua untuk Manajemen, Finance, Admin; lainnya program timnya | **Terjawab** `[PLU]`: ikut usulan |
| Q-PL-15 | Penjualan Program dengan beberapa Master Program dipecah? | — | **Terjawab** `[PLU]`: per Penjualan Program saja |
| Q-PL-16 | Filter periode bawaan? | — | **Terjawab** `[PLU]`: semua tahun, pilihan per tahun |
| Q-PL-17 | Program Closed sebelum aturan Close baru? | masuk dengan penanda | **Terjawab** `[PLU]`: tetap masuk |
| Q-PL-18 | **Diskon** quotation cukup terlihat sebagai selisih pendapatan plan vs aktual, atau perlu baris tersendiri? | cukup sebagai selisih (mockup) | **Terjawab** `[PLD]`: beri keterangan selisih diskon (PL-FR-13) |

## 8. Riwayat versi

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-profit-loss-penjualan/`: draf awal — cakupan profit loss per penjualan, empat keputusan BA `[PLP]`, rumus, FR/NFR, pertanyaan terbuka. |
| draf 2 | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-jawaban-pertanyaan-profit-loss/` `[PLJ]`: biaya lain-lain bukan pendapatan; Refund mengurangi pendapatan; menu baru **Report**; hak semua role, diatur manual; **plan vs aktual** di semua tampilan (PL-FR-04 – PL-FR-08); program masuk setelah seluruh aktual lengkap dan tab **Belum Lengkap** (PL-FR-11); Biaya aktual memakai Expense Report **Selesai**; saran Q-PL-07; pertanyaan baru Q-PL-08, Q-PL-09. |
| draf 3 | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-jawaban-ppn-closed-nama-menu/`, `input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/` `[PLK]`: pendapatan sebelum PPN dikonfirmasi; nama menu **Report** dikonfirmasi; syarat kelengkapan aktual dipindah ke **Close Program** (MP-FR-03: kasbon Expense Report Selesai, tidak ada pengajuan menunggu) — report cukup memakai status Closed (bagian 1, PL-FR-02); tab Belum Lengkap (PL-FR-11) dihapus; Q-PL-07 – Q-PL-09 terjawab. |
| draf 4 | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-konfirmasi-usulan-profit-loss/` `[PLU]`: program Batal tidak masuk; harga jual belum PPN; peserta aktual = ter-invoice; semua biaya lewat Pengajuan Biaya; hak data per tim (PL-FR-12 baru); per Penjualan Program, filter Master Program dihapus (PL-FR-03); filter tahun bawaan Semua; program Closed sebelum aturan Close tetap masuk, kasbon tanpa Expense Report Selesai ditandai "tidak dihitung" di rincian (PL-FR-06); Q-PL-10 – Q-PL-17 terjawab; Q-PL-18 (diskon) baru. Mockup ikut. |
| draf 4a | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-keterangan-selisih-diskon/` `[PLD]`: keterangan selisih pendapatan dipecah karena jumlah peserta, diskon quotation, dan harga paket / lainnya (bagian 1, PL-FR-13 baru); Q-PL-18 terjawab. Mockup ikut. |
| draf 4b | 10-12-2026 | Permintaan BA dalam sesi ("di export to excel dibenerin formatnya"): format Export Excel dirinci di PL-FR-08 (judul, filter, header dibekukan, format angka, baris total). Mockup ikut. |
| draf 4c | 11-12-2026 | `input/Laporan Profit Loss/2026-12-11-gear-lihat-cetak-per-program/` `[PLG]`: kolom Aksi (gear) per program dengan Lihat Rincian dan Cetak; tombol Cetak di popup rincian; dokumen cetak dua halaman (PL-FR-14 baru). Mockup ikut. |
| draf 4d | 22-12-2026 | `input/Master - Buat Program/2026-12-22-lokasi-jam-target-per-program/` `[LTP]`: plan dan selisih peserta per Master Program (PL-FR-15). |
| draf 4e | 30-12-2026 | `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]`: program gratis di Report Profit Loss (PL-FR-16). |
| draf 4f | 30-12-2026 | `input/Master - Buat Program/2026-12-30-program-gratis-alasan-opsional/` `[PGO]`: alasan program gratis opsional, tampil bila diisi (PL-FR-16). |
| draf 4g | 30-12-2026 | `input/Master - Buat Program/2026-12-30-alasan-gratis-teks-pengaju-tercatat/` `[ATP]`: alasan program gratis teks bebas (PL-FR-16). |
| draf 4h | 30-12-2026 | `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]`: peserta quotation gratis di peserta aktual dan komponen selisih "peserta gratis" (PL-FR-17); ringkasan "n gratis" disahkan (PL-FR-16). |
