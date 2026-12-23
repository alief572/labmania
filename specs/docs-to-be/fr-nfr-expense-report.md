# Kebutuhan Fungsional & Non-Fungsional — Expense Report Kasbon Labmania · TO BE

- **Versi:** **TO BE** draf 2a — 01-12-2026 (lebih expense dibedakan dari overbudget `[SOL]`; draf 2: `input/backup/fr-nfr-expense-report_sebelum-lebih-expense-beda-overbudget_01-12-2026.md`)
- **Sumber:** `input/Invoice & Pengajuan/2026-11-30-expense-report/` `[ERU]` dan `input/Invoice & Pengajuan/2026-12-01-expense-report-sama-acuan/` `[ERS]`; file acuan `input/Expense Report.html` `[ERA]`
- **Status:** DRAF TO BE, menunggu konfirmasi Labmania (pertanyaan di bagian 8)
- **Paket:** Invoice - Pengajuan. Sidebar: modul **Pengajuan Biaya** › **Expense Report**; menu utama **Approval** › **Approval Expense Report**, **Verifikasi Pengembalian Kasbon**
- **Modul terkait:** Pengajuan Biaya `docs-to-be/fr-nfr-pengajuan-biaya.md` (Kasbon, Tandai Paid PB-FR-23, rumus budget bagian 1); Refund `docs-to-be/fr-nfr-refund.md` (Approval Refund ikut menu Approval); Role & Permission `docs/fr-nfr.md` FR-54 – FR-58; Activity Log
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html` (`mod-pengajuan-biaya.js`; menu di `core.js`)
- **Rencana 22-12-2026:** laporan kasbon program juga dapat dibuat dari Non Operation › Expense & Kasbon › Input Expense; menu ini tetap tampil sampai Tahap 2 disetujui. Rancangan: `docs-to-be/fr-nfr-expense-satu-pintu.md` (ESP-). Aturan di dokumen ini tidak berubah, kecuali panjang Keterangan per item (ER-FR-04).
- **Database:** tabel rancangan di `docs-to-be/struktur-database-labmania.xlsx` (bagian 7). ERD: `docs-to-be/diagrams/erd.drawio` halaman *ERD Pengajuan Biaya* (digambar 01-12-2026, bersama kolom overbudget pengajuan).

Penomoran memakai awalan **ER-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[ERU]` | permintaan BA 30-11-2026: Expense Report untuk Labmania, **hanya Kasbon**; Direct Payment tidak perlu |
| `[ERA]` | isi file acuan `input/Expense Report.html` (ringkasan di notes 2026-11-30) |
| `[ERS]` | permintaan BA 01-12-2026: tampilan **sama persis** dengan acuan; **approval 1 tingkat oleh Finance**; jurnal tampil dengan **COA placeholder**; lebih expense **dipantau + Finance tandai dibayar**; menu utama **Approval** berisi semua approval termasuk Approval Pengajuan Biaya dan Approval Refund |
| `[JPB-n]` | jawaban pengajuan biaya 04-11-2026, `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/` |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Expense Report adalah **pertanggungjawaban kasbon**: pemohon melaporkan pengeluaran sebenarnya per item kasbon dengan bukti nota,
setelah uang kasbon diterima `[ERA]`. Hanya **Kasbon** `[ERU]`. Susunan halaman, kolom, isian, dan alur **sama dengan acuan** `[ERS]`;
tampilan memakai sistem visual Labmania.

```
Kasbon Paid ─► Expense Report › + Tambah Expense Report ─► Pilih Program ─► Detail Program (kasbon New) ─► Form ─► Menunggu Approval Finance
   Approval › Approval Expense Report › Review ─┬─ Reject (alasan) ─► Ditolak ─► Revisi ─► Menunggu Approval Finance
                                                └─ Approve ─┬─ Lebih Kasbon  ─► Pengembalian Kasbon: Perlu Upload ─► (upload bukti) ─► Menunggu Verifikasi
                                                            │      Approval › Verifikasi Pengembalian Kasbon ─┬─ Verifikasi ─► Selesai
                                                            │                                                 └─ Tolak ─► Perlu Upload
                                                            ├─ Lebih Expense ─► Lebih Expense: Menunggu Dibayar ─► (Finance Tandai Dibayar) ─► Dibayar
                                                            └─ Balance ──────► Selesai
```

| Di acuan `[ERA]` | Di Labmania |
|---|---|
| SPK project | **Penjualan Program Final** (Pilih Program) |
| Project Leader | **Trainer** |
| Kategori Akomodasi / Others | Kategori kasbon **Fixed Cost / Variable Cost** |
| Kasbon "New" (sudah cair) | Kasbon berstatus **Paid** (PB-FR-23) `[USULAN]` |
| Approval Dept Head Finance lalu Direktur | **1 tingkat oleh Finance** `[ERS]` |
| Lebih expense masuk Request Payment (SENDIGS SS) | Tab **Lebih Expense** memantau; **Finance menandai dibayar** sampai menu payment ada `[ERS]` |
| Jurnal Expense dan jurnal pengembalian | **Ditampilkan** dengan **COA placeholder** `[ERS]` |
| Nomor `ER-YYYY-xxxxx` | `LMI/ER/MM/yy-zzz` (sementara, pola nomor pengajuan) `[USULAN]` |
| Menu Appr Expense Report, Verifikasi Pengembalian Kasbon | Menu utama **Approval** `[ERS]` |

## 2. Aktor

| Aktor | Peran |
|---|---|
| Pemohon (pengaju kasbon) | Membuat dan merevisi Expense Report atas kasbonnya; mengunggah bukti pengembalian lebih kasbon |
| Finance (role Keuangan) | **Approve / Reject** Expense Report (hak Approve, menu Approval Expense Report); **verifikasi** pengembalian (hak Manage, menu Verifikasi Pengembalian Kasbon); **tandai dibayar** lebih expense (hak Manage, menu Expense Report) `[ERS]` |
| Manajemen, Superadmin, Admin | Melihat semua Expense Report |

## 3. Tabel Use Case

| Kode | Nama Use Case | User | Deskripsi | Output | FR |
|---|---|---|---|---|---|
| UC-79 | Membuat / Merevisi Expense Report | Pemohon | + Tambah Expense Report → Pilih Program → Detail Program → Option kasbon **New** › Buat Expense Report → isi realisasi per item + bukti nota → Simpan. Laporan Ditolak: Revisi lalu simpan ulang. | Menunggu Approval Finance | ER-FR-01 – ER-FR-06 |
| UC-80 | Approve / Reject Expense Report | Finance | Approval › Approval Expense Report → Review → periksa alur, rincian, bukti nota, totbox, jurnal → Approve, atau Reject dengan alasan. | Menunggu Pengembalian / Menunggu Dibayar / Selesai, atau Ditolak | ER-FR-07, ER-FR-08 |
| UC-81 | Mengembalikan Lebih Kasbon | Pemohon | Tab Pengembalian Kasbon › Upload Bukti → bank tujuan, tanggal transfer, bukti → Kirim Bukti Transfer. | Menunggu Verifikasi | ER-FR-09 |
| UC-82 | Memverifikasi Pengembalian | Finance | Approval › Verifikasi Pengembalian Kasbon → Verifikasi → cocokkan mutasi, centang checklist → Verifikasi & Simpan Jurnal, atau Tolak (catatan). | Selesai, atau Perlu Upload | ER-FR-10 |
| UC-83 | Menandai Reimburse Dibayar | Finance | Tab Lebih Expense › Tandai Dibayar → tanggal bayar, keterangan. | Dibayar | ER-FR-11 |

## 4. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| ER-FR-01 | **Halaman Expense Report** (modul Pengajuan Biaya): satu kartu dengan tab **Laporan Expense**, **Pengembalian Kasbon** (jumlah Perlu Upload), **Lebih Expense (Reimburse ke Pemohon)** (jumlah Menunggu Dibayar). **Laporan Expense**: judul "Daftar Laporan & Pertanggungjawaban Expense", tombol **+ Tambah Expense Report**, kolom #, No Expense, Tanggal, Nomor Program, No Kasbon, Nama Pemohon, Total Realisasi, **Approval** (pelaku terakhir), **Approval Date**, Keterangan (+ alasan bila ditolak, + hutang expense bila menunggu dibayar), Status, Aksi (**Revisi** bila ditolak dan milik sendiri, selain itu **Lihat**). Status: Menunggu Approval Finance, Ditolak, Menunggu Pengembalian, Menunggu Verifikasi, Disetujui. | `[ERA]`, `[ERS]` |
| ER-FR-02 | **Hanya Kasbon Paid**: Expense Report dibuat untuk Kasbon berstatus Paid yang belum punya Expense Report; **Direct Payment tidak pernah**. Satu kasbon satu laporan; laporan Ditolak direvisi. Pembuat: pengaju kasbon (Superadmin juga dapat). | `[ERU]` + `[USULAN]` |
| ER-FR-03 | **Tambah Expense Report**: (1) **Pilih Program**: kolom No, Nomor Program & Paket, Customer, Tim / PIC (Trainer, Sales), Waktu Pelaksanaan, Kasbon ("n kasbon baru" / "Tidak ada"), Option **Pilih Program**; (2) **Detail Program Kasbon**: info program (Nomor Program, Trainer, Customer, Sales, Program, Periode Pelaksanaan, Lokasi / Alamat) lalu satu kartu per kategori (**Fixed Cost**, **Variable Cost**) dengan kotak **Budget** dan **On Process** (total kasbon yang laporannya menunggu approval) dan tabel No, Req. Number, Description, Date, Total, Status (**New** / **Waiting Approval** / **Approved** / **Rejected**), Option (Buat Expense Report / Revisi Expense Report / Lihat Expense). Tab Sudah Diajukan menu Pengajuan Biaya juga punya gear Buat / Lihat Expense Report. | `[ERA]` |
| ER-FR-04 | **Form**: kartu Program (info program + No. Expense otomatis, Tanggal, No. Kasbon + kategori, **Keterangan Laporan** wajib); tiga kotak **Total Kasbon Awal**, **Total Realisasi Aktual**, **Status Selisih** (Lebih Kasbon / Lebih Expense / Balance + nominal + penjelasan); kartu **Rincian Item Realisasi** dengan kolom No., Nama Item, **Kasbon (Pagu Awal)** Qty / Nominal / Total, **Expense Report (Realisasi Aktual)** Qty / Nominal (diisi) / Total, **Bukti Nota** (unggah, JPG/PNG/PDF maks. 2 MB), **Keterangan** per item (maks. 300 karakter, `[ESP-17]`, rencana 22-12-2026; aplikasi saat ini 255); baris Total Pagu Kasbon, Total Realisasi Expense, Selisih Netto; kotak **Ketentuan Penyelesaian Selisih Kasbon** dan isian **Keterangan Kurang Bayar / Alasan Selisih** (opsional); kartu **Preview Jurnal Akuntansi Expense** ("jurnal terbentuk setelah approval Finance"); tombol Kembali ke Kategori Program dan **Simpan Laporan Expense**. | `[ERA]`, `[ERS]` |
| ER-FR-05 | **Validasi simpan**: Keterangan Laporan wajib; Total realisasi > 0; **bukti nota wajib** untuk setiap item dengan total realisasi > 0 (pesan menyebut item yang belum ada bukti; baris ditandai). | `[ERA]` |
| ER-FR-06 | **Simpan**: nomor `LMI/ER/MM/yy-zzz`, status **Menunggu Approval Finance**, riwayat Pemohon "Submit". Revisi memakai nomor yang sama, riwayat "Submit ulang (revisi)", approval dari awal. | `[ERA]` + `[USULAN]` (nomor) |
| ER-FR-07 | **Approval Expense Report** (menu utama Approval): daftar laporan Menunggu Approval Finance, kolom No, Nomor Program, Nomor Expense, Nomor Pengajuan, Customer, Sales, Trainer, Program, Keterangan, Tahap ("Menunggu Finance"), Tipe (Pengajuan Fixed / Variable Cost), Selisih, Action **Review**. **Review** (halaman penuh): kartu **Alur Approval** (Pemohon → Finance, dengan aksi, waktu, catatan), info program + No. Expense, Nomor Pengajuan (Kasbon), Pemohon, Keterangan, Alasan Selisih; **Rincian Item Realisasi** (peringatan bila ada item tanpa bukti nota) dan **totbox** (Total Kasbon, Kelebihan Kasbon, Total Expense Report, Kelebihan Expense, Selisih, Kontrol); kartu **Jurnal** (Preview / Posted); keterangan dampak bila disetujui; **Reject Reason**; tombol Back, **Reject**, **Approve**. **1 tingkat oleh Finance** (hak Approve). Pemohon tidak dapat menyetujui laporannya sendiri. **Lihat** dari halaman Expense Report memakai halaman yang sama tanpa tombol keputusan. | `[ERA]`, `[ERS]` |
| ER-FR-08 | **Hasil**: **Approve**: Lebih Kasbon → **Menunggu Pengembalian** (tab Pengembalian Kasbon, Perlu Upload); Lebih Expense → **Menunggu Dibayar** (tab Lebih Expense); Balance → **Selesai**; jurnal diposting. **Reject** (alasan wajib) → **Ditolak**, kembali ke pemohon untuk revisi. | `[ERA]`, `[ERS]` |
| ER-FR-09 | **Pengembalian Kasbon**: tab dengan pil **Perlu Upload / Menunggu Verifikasi / Selesai**; kolom #, No. Expense, No. Kasbon, Nomor Program, Keperluan / Keterangan (+ catatan bila bukti ditolak), Tanggal Approval, Kelebihan Kasbon, Status, Aksi (**Upload Bukti** milik sendiri / **Lihat**). Halaman **Pengembalian Kasbon**: Informasi Laporan (No. Expense, Nomor Program, No. Kasbon, Total Kasbon, Total Realisasi, **Harus Dikembalikan**); **Bank Pengembalian (Tujuan Transfer)** wajib, **Tanggal Transfer** wajib, **Nominal Transfer** = harus dikembalikan, **Upload Bukti Transfer Balik** wajib; **Preview Jurnal Pengembalian Kasbon** (draft sampai diverifikasi); **Kirim Bukti Transfer** → Menunggu Verifikasi. | `[ERA]` |
| ER-FR-10 | **Verifikasi Pengembalian Kasbon** (menu utama Approval, Finance): pencarian dan filter status (Semua / Menunggu Verifikasi / Terverifikasi); kolom Expense / Kasbon, Sisa kasbon, Status, Pemohon, Keperluan, Bukti dikirim, Catatan Finance, Tindak lanjut (**Verifikasi** / Lihat). Halaman verifikasi: **Bukti dari Pemohon** (pemohon, program, kasbon, bank, tanggal, nominal, file); **Pencocokan Mutasi Rekening** (baris mutasi, masih manual) dan **Checklist verifikasi** (nominal sama dengan piutang, tanggal sesuai, dana masuk di mutasi); **Catatan Finance** (wajib bila ditolak); jurnal pengembalian; tombol **Verifikasi & Simpan Jurnal** (aktif setelah semua checklist dicentang) → Selesai; **Tolak, Minta Upload Ulang** → Perlu Upload. | `[ERA]` |
| ER-FR-11 | **Lebih Expense (Reimburse ke Pemohon)**: tab dengan pil **Menunggu Dibayar / Dibayar**; kolom #, No. Expense, No. Kasbon, Nomor Program, Keperluan, Pemohon, Tanggal Approval, Hutang Expense, Status (+ tanggal & keterangan bayar), Aksi (**Tandai Dibayar** untuk Finance / Lihat). Tandai Dibayar: tanggal bayar wajib, keterangan opsional; dibayar ke rekening kasbon pemohon. Sementara sampai menu payment dibuat. | `[ERA]`, `[ERS]` |
| ER-FR-12 | **Jurnal** (tampilan): kolom Tanggal Jurnal, COA, Nama Company, Nama Account, Deskripsi, Debit, Kredit, baris Total Balancing Jurnal. Jurnal expense: Debit **Biaya Program (Fixed / Variable Cost)** = realisasi; Debit **Piutang Kelebihan Kasbon** = lebih kasbon; Kredit **Uang Muka Kasbon** = total kasbon; Kredit **Hutang Reimburse Expense** = lebih expense. Jurnal pengembalian: Debit **Bank** tujuan, Kredit **Piutang Kelebihan Kasbon**. **Nomor COA placeholder** sampai daftar COA Labmania ada (Q-ER-06). | `[ERA]`, `[ERS]` |
| ER-FR-13 | **Dampak ke budget**: setelah laporan disetujui, Aktual per item memakai **realisasi** menggantikan nominal kasbon (lebih kasbon membebaskan budget, lebih expense menambah Aktual). **Lebih expense bukan overbudget** `[SOL]`: aktual di tempat, tidak butuh approval overbudget Manajemen, boleh membuat sisa kategori minus, ditandai **Lebih Expense** di kartu Aktual Pengajuan Biaya dan di Monitoring Budget, dan tidak masuk Riwayat Overbudget. | `[USULAN]`, `[SOL]` |
| ER-FR-14 | **Menu utama Approval** di sidebar berisi semua persetujuan: **Approval Pengajuan Biaya** (pengajuan Kasbon / Direct Payment dan Overbudget; sebelumnya "Approval Pengajuan" di modul Pengajuan Biaya), **Approval Expense Report**, **Verifikasi Pengembalian Kasbon**, **Approval Refund** (sebelumnya di modul Refund). Isi dan aturan tiap menu tidak berubah selain yang ditulis di dokumen ini. | `[ERS]` |
| ER-FR-15 | **Hak akses** (Role & Permission): Expense Report (View, Add = buat laporan, Manage = tandai dibayar); Approval Expense Report (View, Approve); Verifikasi Pengembalian Kasbon (View, Manage). Contoh awal: role Keuangan mendapat Approval Expense Report dan Verifikasi Pengembalian Kasbon; role Direktur tidak (approval oleh Finance). Pemohon melihat laporannya sendiri; Finance, Manajemen, Superadmin, Admin melihat semua. | `[ERS]` + `[USULAN]` |
| ER-FR-16 | **Riwayat dan Activity Log**: setiap Submit, revisi, Approve, Reject, kirim bukti, verifikasi, tolak verifikasi, dan tandai dibayar tercatat di riwayat laporan (Alur Approval) dan Activity Log modul "Pengajuan Biaya" sub modul "Expense Report". | `[STD]` |

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Kriteria uji | Sumber |
|---|---|---|---|---|
| ER-NFR-01 | Integritas data | Total, selisih, dan tipe dihitung server dari detail. `UNIQUE(id_pengajuan)` di `expense_report`. Server menolak laporan untuk pengajuan yang bukan kasbon atau belum Paid. | Buat laporan untuk Direct Payment → 422 | `[ERU]` + `[USULAN]` |
| ER-NFR-02 | Integritas data | Transisi status hanya sesuai bagian 6, diperiksa server; nomor dibuat server saat simpan dan unik. | Verifikasi laporan Menunggu Approval → 422 | `[USULAN]` |
| ER-NFR-03 | Keamanan | Hak menu (`Expense_Report.View/Add/Manage`, `Approval_Expense_Report.Approve`, `Verifikasi_Pengembalian_Kasbon.Manage`) dan hak data; pemohon tidak dapat menyetujui laporannya sendiri. | Pemohon memanggil approve laporannya → 403 | `[USULAN]` |
| ER-NFR-04 | File | Bukti nota dan bukti transfer: JPG, PNG, PDF, maks. 2 MB per file; di luar web root, diunduh lewat controller yang memeriksa hak akses. | File 3 MB ditolak | `[ERA]` |
| ER-NFR-05 | Audit | Riwayat di `expense_report_riwayat` dan `write_log()` untuk setiap aksi ER-FR-16. | Approve 1 laporan → 1 baris riwayat + 1 log | `[STD]` |

## 6. Status

| Dari | Aksi | Oleh | Ke |
|---|---|---|---|
| (kasbon Paid) | Simpan Laporan Expense | Pemohon | **Menunggu Approval Finance** |
| Menunggu Approval Finance | Reject (alasan) | Finance | **Ditolak** |
| Ditolak | Revisi lalu simpan | Pemohon | **Menunggu Approval Finance** |
| Menunggu Approval Finance | Approve, lebih kasbon | Finance | **Menunggu Pengembalian** (Perlu Upload) |
| Menunggu Approval Finance | Approve, lebih expense | Finance | **Menunggu Dibayar** |
| Menunggu Approval Finance | Approve, balance | Finance | **Selesai** |
| Menunggu Pengembalian | Kirim Bukti Transfer | Pemohon | **Menunggu Verifikasi** |
| Menunggu Verifikasi | Verifikasi & Simpan Jurnal | Finance | **Selesai** |
| Menunggu Verifikasi | Tolak (catatan) | Finance | **Menunggu Pengembalian** |
| Menunggu Dibayar | Tandai Dibayar | Finance | **Selesai** (Dibayar) |

Nilai database: `menunggu`, `ditolak`, `menunggu_pengembalian`, `menunggu_verifikasi`, `menunggu_reimburse`, `selesai`.

## 7. Data (rancangan; rinci di `struktur-database-labmania.xlsx`)

| Tabel | Isi |
|---|---|
| `expense_report` | id, nomor (UNIQUE), **id_pengajuan** (FK `pengajuan_biaya.id`, UNIQUE), tanggal, keterangan, alasan_selisih, total_kasbon, total_realisasi, selisih, tipe ENUM(`lebih_kasbon`, `lebih_expense`, `balance`), status, request_by, approved_by / approved_date (Finance), alasan_tolak, kembali_bank, kembali_tanggal, kembali_upload_date, verified_by / verified_date, catatan_verifikasi, reimburse_by / reimburse_date / reimburse_keterangan, kolom audit |
| `expense_report_detail` | id, id_expense_report, **id_pengajuan_detail**, item, qty_kasbon, harga_kasbon, total_kasbon, qty, harga, total, keterangan, kolom audit |
| `expense_report_lampiran` | id, id_expense_report, id_expense_report_detail (NULL untuk bukti transfer), jenis ENUM(`nota`, `bukti_pengembalian`), nama_file, file_path, kolom audit |
| `expense_report_riwayat` | id, id_expense_report, aksi, catatan, oleh, waktu |

Jurnal (ER-FR-12) belum disimpan di tabel sendiri: mengikuti modul jurnal / akuntansi yang menyusul `[JPB-09]`.

## 8. Pertanyaan Terbuka

| ID | Pertanyaan | Mempengaruhi |
|---|---|---|
| Q-ER-01 | ~~Approval 1 atau 2 tingkat?~~ **Terjawab** `[ERS]`: 1 tingkat oleh Finance. | ER-FR-07 |
| Q-ER-02 | ~~Lebih expense boleh membuat sisa minus?~~ **Terjawab** `[SOL]` (`input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/`): dibedakan dari overbudget ("overbudget sudah tau dari awal, lebih expense aktual di tempat"); sisa boleh minus dengan penanda Lebih Expense. | ER-FR-13 |
| Q-ER-03 | Daftar **rekening perusahaan** tujuan pengembalian (sementara contoh BCA dan Mandiri seperti acuan). | ER-FR-09 |
| Q-ER-04 | ~~Reimburse lebih expense?~~ **Terjawab** `[ERS]`: tab memantau, Finance menandai dibayar sampai menu payment ada. | ER-FR-11 |
| Q-ER-05 | Expense Report dibuat setelah kasbon **Paid** (usulan) atau sejak Waiting Payment? Perlu **batas waktu** pelaporan? **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir 16): batas pelaporan **7 hari setelah acara selesai**; lewat = diberi tanda terlambat (tidak memblokir). **Selesai.** | ER-FR-02|
| Q-ER-06 | **Daftar COA** Labmania untuk biaya program, uang muka kasbon, piutang kelebihan kasbon, hutang reimburse, dan rekening bank (sementara placeholder `[ERS]`). **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir 6): menunggu COA dari Labmania. | ER-FR-12|
| Q-ER-07 | Boleh menambah **item realisasi di luar item kasbon**? Usulan: tidak (acuan juga tidak). | ER-FR-04 |

## 9. Riwayat Perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 30-11-2026 | Dokumen baru dari `input/Invoice & Pengajuan/2026-11-30-expense-report/`: Expense Report hanya Kasbon Paid, approval Manajemen di tab Approval Pengajuan, tanpa jurnal. |
| draf 2a | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/` (`[SOL]`): ER-FR-13 lebih expense dibedakan dari overbudget; Q-ER-02 terjawab. |
| draf 2 | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-expense-report-sama-acuan/` `[ERS]`: halaman dibuat **sama dengan acuan** (tab Laporan / Pengembalian Kasbon / Lebih Expense, Pilih Program, Detail Program per kategori, form, Review approval halaman penuh, halaman pengembalian dan verifikasi); **approval 1 tingkat oleh Finance**; **jurnal ditampilkan** dengan COA placeholder; lebih expense dipantau + Finance tandai dibayar; menu utama **Approval** (Approval Pengajuan Biaya, Approval Expense Report, Verifikasi Pengembalian Kasbon, Approval Refund). ER-FR-01 – ER-FR-16; Q-ER-01, Q-ER-04 terjawab. |
