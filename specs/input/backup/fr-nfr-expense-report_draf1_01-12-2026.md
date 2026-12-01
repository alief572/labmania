# Kebutuhan Fungsional & Non-Fungsional — Expense Report Kasbon Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 30-11-2026 (dokumen baru)
- **Sumber:** permintaan BA 30-11-2026 dan file acuan `input/Expense Report.html`, dicatat di `input/Invoice & Pengajuan/2026-11-30-expense-report/`
- **Status:** DRAF TO BE, menunggu konfirmasi Labmania (pertanyaan di bagian 8)
- **Paket:** Invoice - Pengajuan (modul sidebar **Pengajuan Biaya**, sub menu **Expense Report**; tab **Expense Report** di Approval Pengajuan)
- **Modul terkait:** Pengajuan Biaya `docs/fr-nfr-pengajuan-biaya.md` (Kasbon, Tandai Paid PB-FR-23, rumus budget bagian 1, Approval PB-FR-14); Role & Permission `docs/fr-nfr.md` FR-54 – FR-58; Activity Log
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html` → Pengajuan Biaya › Expense Report, Approval Pengajuan › tab Expense Report (`mod-pengajuan-biaya.js`)
- **Database:** tabel rancangan di `docs-to-be/struktur-database-labmania.xlsx` (bagian 7). `docs-to-be/diagrams/erd.drawio` halaman *ERD Pengajuan Biaya* **belum digambar**: CLI draw.io tidak terpasang sehingga render tidak dapat diperiksa.

Penomoran memakai awalan **ER-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[ERU]` | permintaan BA 30-11-2026: Expense Report diimplementasikan untuk Labmania, **hanya untuk Kasbon**; Direct Payment tidak perlu Expense Report |
| `[ERA]` | isi file acuan `input/Expense Report.html` (ringkasan di notes intake) |
| `[JPB-n]` | jawaban pengajuan biaya 04-11-2026, `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/` |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Expense Report adalah **pertanggungjawaban kasbon**: pemohon melaporkan pengeluaran sebenarnya untuk setiap item kasbon,
dengan bukti nota, setelah uang kasbon diterima `[ERA]`. Hanya **Kasbon** yang punya Expense Report; **Direct Payment tidak**,
karena dibayar langsung ke vendor atas tagihan yang sudah ada `[ERU]`.

```
Kasbon Paid ─► Buat Expense Report (realisasi per item + bukti nota) ─► Menunggu Approval ─┬─ Tolak ─► Ditolak ─► Revisi ─► Menunggu Approval
                                                                                          └─ Setujui ─┬─ Lebih Kasbon  ─► Menunggu Pengembalian ─► (pemohon upload bukti transfer) ─► Menunggu Verifikasi ─┬─ Verifikasi ─► Selesai
                                                                                                      │                                                                                             └─ Tolak ─► Menunggu Pengembalian
                                                                                                      ├─ Lebih Expense ─► Menunggu Reimburse ─► (Finance Tandai Reimburse Dibayar) ─► Selesai
                                                                                                      └─ Balance ──────► Selesai
```

| Di acuan `[ERA]` | Di Labmania |
|---|---|
| SPK project | **Penjualan Program Final** |
| Kategori Akomodasi / Others | Kategori kasbon **Fixed Cost / Variable Cost** |
| Kasbon "New" (sudah cair) | Kasbon berstatus **Paid** (PB-FR-23) `[USULAN]` |
| Approval Dept Head Finance lalu Direktur | **1 level Manajemen** di Approval Pengajuan, sama dengan pengajuan `[USULAN]` (Q-ER-01) |
| Lebih expense masuk Request Payment (SENDIGS SS) | **Tandai Reimburse Dibayar** oleh Finance, sementara sampai menu payment ada `[USULAN]` (Q-ER-04) |
| Jurnal Expense dan jurnal pengembalian | **Menyusul**, mengikuti jurnal Pengajuan Biaya `[JPB-09]` |
| Nomor `ER-YYYY-xxxxx` | `LMI/ER/MM/yy-zzz` (sementara, pola nomor pengajuan) `[USULAN]` |

## 2. Aktor

| Aktor | Peran |
|---|---|
| Pemohon (pengaju kasbon) | Membuat dan merevisi Expense Report atas kasbonnya; mengunggah bukti pengembalian lebih kasbon |
| Manajemen | Menyetujui / menolak Expense Report (hak **Approve** di menu Approval Pengajuan) |
| Finance (hak **Manage** di menu Expense Report) | Memverifikasi bukti pengembalian; menandai reimburse lebih expense dibayar |
| Superadmin, Admin | Melihat semua Expense Report |

## 3. Tabel Use Case

| Kode | Nama Use Case | User | Input | Deskripsi | Output | FR |
|---|---|---|---|---|---|---|
| UC-79 | Membuat / Merevisi Expense Report | Pemohon | Kasbon Paid miliknya; keterangan laporan; Qty & Price/Unit realisasi per item; bukti nota; alasan selisih (opsional) | Pemohon memilih kasbon lewat **+ Buat Expense Report** (atau gear kasbon), mengisi realisasi per item dan mengunggah bukti nota, lalu menyimpan. Laporan ditolak dapat direvisi lalu diajukan ulang. | Expense Report Menunggu Approval | ER-FR-01 – ER-FR-06 |
| UC-80 | Menyetujui / Menolak Expense Report | Manajemen | Expense Report Menunggu Approval; alasan (wajib bila tolak) | Manajemen membuka tab Expense Report di Approval Pengajuan, memeriksa realisasi dan bukti nota, lalu Setujui atau Tolak. | Menunggu Pengembalian / Menunggu Reimburse / Selesai, atau Ditolak | ER-FR-07, ER-FR-08 |
| UC-81 | Mengembalikan Lebih Kasbon | Pemohon | Bank tujuan, tanggal transfer, bukti transfer | Pemohon mentransfer sisa kasbon ke rekening perusahaan dan mengunggah buktinya. | Menunggu Verifikasi | ER-FR-09 |
| UC-82 | Memverifikasi Pengembalian | Finance | Bukti transfer; checklist; catatan (wajib bila tolak) | Finance mencocokkan bukti dengan mutasi rekening, lalu memverifikasi atau menolak (pemohon upload ulang). | Selesai, atau Menunggu Pengembalian | ER-FR-09 |
| UC-83 | Menandai Reimburse Dibayar | Finance | Tanggal bayar, keterangan | Lebih expense dibayar ke rekening pemohon, lalu ditandai dibayar (sementara sampai menu payment ada). | Selesai | ER-FR-10 |

## 4. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| ER-FR-01 | **Menu**: sub menu **Expense Report** di modul Pengajuan Biaya (di antara Pengajuan Biaya dan Approval Pengajuan). Tab: **Laporan Expense** (semua laporan), **Kasbon Belum Dilaporkan** (kasbon Paid tanpa laporan), **Pengembalian Kasbon** (laporan lebih kasbon yang sudah disetujui), **Lebih Expense (Reimburse)** (laporan lebih expense yang sudah disetujui). Setiap tab menampilkan jumlah data; tab pengembalian dan reimburse menghitung yang belum Selesai. Hak menu di Role & Permission: **View**, **Add** (buat laporan), **Manage** (verifikasi pengembalian, tandai reimburse). | `[ERA]` + `[USULAN]` (tab Kasbon Belum Dilaporkan, pemetaan hak) |
| ER-FR-02 | **Hanya Kasbon**: Expense Report dapat dibuat untuk pengajuan berjenis **Kasbon** berstatus **Paid** yang belum punya Expense Report. **Direct Payment tidak pernah** punya Expense Report (aksi tidak tampil, server menolak). Satu kasbon paling banyak satu Expense Report; laporan yang ditolak direvisi, bukan dibuat baru. Yang dapat membuat: **pengaju kasbon** itu (Superadmin juga dapat). | `[ERU]`, `[ERA]` + `[USULAN]` (syarat Paid, pembuat) |
| ER-FR-03 | **Titik masuk**: tombol **+ Buat Expense Report** (pop up pilih kasbon miliknya yang memenuhi ER-FR-02); gear **Buat Expense Report** di tab Kasbon Belum Dilaporkan dan di tab **Sudah Diajukan** menu Pengajuan Biaya. Di tab Sudah Diajukan, kasbon Paid menampilkan status laporannya di bawah progres ("Expense Report: belum dibuat" / status laporan) dan gear **Lihat Expense Report** bila sudah ada. | `[ERA]` + `[USULAN]` |
| ER-FR-04 | **Form** (halaman penuh, seperti Add Pengajuan): kepala program; (1) **Data Laporan**: No. Expense (otomatis saat disimpan), Tanggal (hari ini), No. Kasbon + kategori + tanggal Paid, **Keterangan Laporan** wajib; (2) **Rincian Realisasi** per item kasbon: Item, **Kasbon** (Qty, Price / Unit, Total; hanya tampil), **Realisasi** (Qty dan Price / Unit diisi, awal = nilai kasbon; Total dihitung), **Bukti Nota** (unggah, beberapa file), **Keterangan** per item (opsional); baris Total; (3) **Selisih**: Total Kasbon, Total Realisasi, dan **Lebih Kasbon** / **Lebih Expense** / **Balance** beserta nominalnya, **Alasan selisih** (opsional). Item realisasi hanya item kasbon itu `[USULAN]` (Q-ER-07). | `[ERA]` + `[USULAN]` |
| ER-FR-05 | **Validasi simpan**: Keterangan Laporan wajib; Qty tidak minus; **Total realisasi > 0**; **bukti nota wajib** untuk setiap item dengan Total realisasi > 0 (baris tanpa bukti ditandai dan disebutkan namanya). Bukti: JPG, PNG, PDF. | `[ERA]` |
| ER-FR-06 | **Simpan & Ajukan**: nomor **`LMI/ER/MM/yy-zzz`** (sementara), status **Menunggu Approval**, tercatat di riwayat dan Activity Log. **Revisi** laporan Ditolak memakai nomor yang sama, mengganti isi, dan kembali ke Menunggu Approval (riwayat "Diajukan ulang (revisi)"). Tidak ada simpan draft `[USULAN]`. | `[ERA]` + `[USULAN]` (format nomor, tanpa draft) |
| ER-FR-07 | **Approval** di menu **Approval Pengajuan**, tab **Expense Report**: daftar laporan Menunggu Approval (No. Expense, Kasbon / Program, Keterangan, Kasbon, Realisasi, Selisih, Pemohon). **Proses** menampilkan rincian (Kasbon vs Realisasi, bukti nota), selisih, dan riwayat; keputusan **Setujui** atau **Tolak** (alasan wajib). Hak = **Approve** di menu Approval Pengajuan; pemohon tidak dapat memproses laporannya sendiri. 1 level `[USULAN]` (Q-ER-01). | `[ERA]` + `[USULAN]` |
| ER-FR-08 | **Hasil Setujui**: **Lebih Kasbon** (realisasi < kasbon) → **Menunggu Pengembalian**; **Lebih Expense** (realisasi > kasbon) → **Menunggu Reimburse**; **Balance** → **Selesai**. **Tolak** → **Ditolak**, kembali ke pemohon untuk direvisi (approval dari awal). | `[ERA]` |
| ER-FR-09 | **Pengembalian lebih kasbon**: pemohon (gear **Upload Bukti Pengembalian**) mengisi **Bank tujuan** (rekening perusahaan, wajib; Q-ER-03), **Tanggal transfer** (wajib, tidak di masa depan), **Nominal** = lebih kasbon (hanya tampil), **Bukti transfer** (wajib) → **Menunggu Verifikasi**. Finance (gear **Verifikasi Pengembalian**) memeriksa bukti dengan checklist **nominal sama**, **tanggal sesuai**, **dana masuk di mutasi rekening**; **Terverifikasi** (semua checklist dicentang) → **Selesai**; **Tolak** (catatan wajib) → kembali **Menunggu Pengembalian** dengan catatan tampil ke pemohon. Pencocokan mutasi masih manual. | `[ERA]` |
| ER-FR-10 | **Reimburse lebih expense**: Finance (gear **Tandai Reimburse Dibayar**) mengisi **Tanggal bayar** (wajib) dan **Keterangan** → **Selesai**. Pembayaran ke rekening kasbon pemohon. Tindakan sementara sampai menu payment dibuat, sama seperti Tandai Paid (PB-FR-23) `[USULAN]` (Q-ER-04). | `[ERA]` + `[USULAN]` |
| ER-FR-11 | **Dampak ke budget**: sebelum laporan disetujui, Aktual menghitung nominal kasbon (PB bagian 1). Setelah laporan **disetujui** (Menunggu Pengembalian, Menunggu Verifikasi, Menunggu Reimburse, Selesai), Aktual per item memakai **realisasi** laporan: lebih kasbon membebaskan budget, lebih expense menambah Aktual. Lebih expense boleh membuat sisa kategori minus `[USULAN]` (Q-ER-02). Berlaku di halaman program, form pengajuan, dan Print Pengajuan. | `[USULAN]` |
| ER-FR-12 | **Lihat Expense Report**: data laporan, kasbon, program, pemohon, status, keterangan, alasan selisih, rincian Kasbon vs Realisasi beserta bukti nota (dapat diunduh), ringkasan selisih, data pengembalian / reimburse, dan **riwayat** (diajukan, ditolak + alasan, disetujui, bukti dikirim, verifikasi, reimburse). Visibilitas: pemohon melihat laporannya sendiri; Manajemen, Finance (hak Manage), Superadmin, dan Admin melihat semua laporan pada program yang dapat dilihatnya. | `[ERA]` + `[USULAN]` |

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Kriteria uji | Sumber |
|---|---|---|---|---|
| ER-NFR-01 | Integritas data | Total kasbon, total realisasi, selisih, dan tipe dihitung **di server** dari detail. `UNIQUE(id_pengajuan)` di `expense_report`: satu kasbon satu laporan. Server menolak laporan untuk pengajuan yang bukan kasbon atau belum Paid. | Request buat laporan untuk Direct Payment → 422; dua laporan untuk kasbon sama → ditolak database | `[ERU]` + `[USULAN]` |
| ER-NFR-02 | Integritas data | Transisi status hanya sesuai bagian 6, diperiksa server; nomor dibuat server saat simpan, unik (pola PB-NFR-02). | Request verifikasi untuk laporan Menunggu Approval → 422 | `[USULAN]` |
| ER-NFR-03 | Keamanan | Dua lapis seperti PB-NFR-05: hak menu (`Expense_Report.View/Add/Manage`, `Approval_Pengajuan_Biaya.Approve`) dan hak data (pemohon / Manajemen / Finance / Superadmin / Admin). Pemohon tidak dapat menyetujui laporannya sendiri. | User lain membuka URL laporan pemohon → 403 | `[USULAN]` |
| ER-NFR-04 | File | Bukti nota dan bukti transfer: JPG, PNG, PDF, maks. 2 MB per file `[ERA]`; disimpan di luar web root, diunduh lewat controller yang memeriksa hak akses (PB-NFR-06). | File 3 MB ditolak | `[ERA]` |
| ER-NFR-05 | Audit | Setiap aksi (ajukan, revisi, setujui, tolak, kirim bukti, verifikasi, tolak verifikasi, reimburse) ditulis ke `expense_report_riwayat` dan `write_log()` modul "Pengajuan Biaya" sub modul "Expense Report". | Setujui 1 laporan → 1 baris riwayat + 1 log | `[STD]` |

## 6. Status

| Dari | Aksi | Oleh | Ke |
|---|---|---|---|
| (kasbon Paid) | Simpan & Ajukan | Pemohon | **Menunggu Approval** |
| Menunggu Approval | Tolak (alasan) | Manajemen | **Ditolak** |
| Ditolak | Revisi lalu simpan | Pemohon | **Menunggu Approval** |
| Menunggu Approval | Setujui, lebih kasbon | Manajemen | **Menunggu Pengembalian** |
| Menunggu Approval | Setujui, lebih expense | Manajemen | **Menunggu Reimburse** |
| Menunggu Approval | Setujui, balance | Manajemen | **Selesai** |
| Menunggu Pengembalian | Upload bukti transfer | Pemohon | **Menunggu Verifikasi** |
| Menunggu Verifikasi | Verifikasi | Finance | **Selesai** |
| Menunggu Verifikasi | Tolak (catatan) | Finance | **Menunggu Pengembalian** |
| Menunggu Reimburse | Tandai Reimburse Dibayar | Finance | **Selesai** |

Nilai database: `menunggu`, `ditolak`, `menunggu_pengembalian`, `menunggu_verifikasi`, `menunggu_reimburse`, `selesai`.

## 7. Data (rancangan; rinci di `struktur-database-labmania.xlsx`)

| Tabel | Isi |
|---|---|
| `expense_report` | id, nomor (UNIQUE), **id_pengajuan** (FK `pengajuan_biaya.id`, UNIQUE), tanggal, keterangan, alasan_selisih, total_kasbon, total_realisasi, selisih (kasbon − realisasi), tipe ENUM(`lebih_kasbon`, `lebih_expense`, `balance`), status, request_by, approved_by / approved_date, alasan_tolak, kembali_bank, kembali_tanggal, kembali_upload_date, verified_by / verified_date, catatan_verifikasi, reimburse_by / reimburse_date / reimburse_keterangan, kolom audit |
| `expense_report_detail` | id, id_expense_report (FK), **id_pengajuan_detail** (FK `pengajuan_biaya_detail.id`, item kasbon), item (salinan), qty_kasbon, harga_kasbon, total_kasbon, qty, harga, total, keterangan, kolom audit; UNIQUE(id_expense_report, id_pengajuan_detail) |
| `expense_report_lampiran` | id, id_expense_report (FK), id_expense_report_detail (FK, NULL untuk bukti transfer), jenis ENUM(`nota`, `bukti_pengembalian`), nama_file, file_path, kolom audit |
| `expense_report_riwayat` | id, id_expense_report (FK), aksi ENUM(`ajukan`, `ajukan_ulang`, `setujui`, `tolak`, `kirim_pengembalian`, `verifikasi`, `tolak_verifikasi`, `reimburse`), catatan, oleh, waktu |

Aktual budget (ER-FR-11) dibaca dari `expense_report_detail.total` bila laporan kasbon itu sudah disetujui, selain itu dari `pengajuan_biaya_detail.total`.

## 8. Pertanyaan Terbuka

| ID | Pertanyaan | Mempengaruhi |
|---|---|---|
| Q-ER-01 | Approval cukup **1 level Manajemen** seperti pengajuan (usulan), atau 2 tingkat seperti acuan (Finance lalu Direktur)? | ER-FR-07 |
| Q-ER-02 | **Lebih expense** boleh membuat Aktual melebihi budget kategori (sisa minus)? Usulan: boleh, karena uang sudah keluar; atau harus Overbudget dulu? | ER-FR-11 |
| Q-ER-03 | Rekening perusahaan tujuan pengembalian: **daftar rekening tetap** (dipilih) atau diketik? Sementara diketik. | ER-FR-09 |
| Q-ER-04 | Reimburse lebih expense nanti lewat **menu payment**? Sementara ditandai manual oleh Finance. | ER-FR-10 |
| Q-ER-05 | Expense Report dibuat setelah kasbon **Paid** (usulan) atau sudah boleh sejak Waiting Payment? Perlu **batas waktu** pelaporan (mis. sekian hari setelah acara selesai)? | ER-FR-02 |
| Q-ER-06 | **Jurnal** expense dan pengembalian (ada di acuan) ikut jurnal Pengajuan Biaya yang menyusul `[JPB-09]`? | Bagian 1 |
| Q-ER-07 | Pemohon boleh menambah **item realisasi di luar item kasbon**? Usulan: tidak; pengeluaran lain diajukan sebagai pengajuan baru. | ER-FR-04 |

## 9. Riwayat Perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 30-11-2026 | Dokumen baru dari `input/Invoice & Pengajuan/2026-11-30-expense-report/` dan `input/Expense Report.html`: Expense Report hanya untuk Kasbon Paid (ER-FR-01 – ER-FR-12, ER-NFR-01 – ER-NFR-05, UC-79 – UC-83, Q-ER-01 – Q-ER-07). Mockup to-be: sub menu Expense Report, tab Expense Report di Approval Pengajuan. Tabel rancangan di `struktur-database-labmania.xlsx`; ERD drawio belum digambar. |
