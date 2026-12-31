# Kebutuhan Fungsional & Non-Fungsional — Modul Pengajuan Biaya Labmania · TO BE

- **Versi:** **TO BE** draf 5g, 30-12-2026 (tim program disahkan `[QGR]`); draf 5f, 30-12-2026 (tim program = semua user tercatat di Penjualan Program dan quotation `[ATP]`); draf 5e, 22-12-2026 (budget per Master Program `[LTP]`); draf 5d — 10-12-2026 (Close Program menunggu pengajuan dan Expense Report kasbon tuntas `[PLK]`); draf 5c — 02-12-2026 (item di luar costing diinput ulang `[ILU]`); draf 5b — 02-12-2026 (dipindah dari `docs/`; as is tetap `docs/fr-nfr-pengajuan-biaya.md` draf 4e untuk perbandingan `input/Invoice & Pengajuan/2026-12-02-pengajuan-biaya-to-be-saja/`)
- **Sumber:** `input/Invoice & Pengajuan/2026-11-04-pengajuan-biaya-as-is/` (permintaan user + video `input/Invoice & Pengajuan/Menu Pengajuan Biaya - As Is.mp4`); `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/` (jawaban Q-PB-01 – Q-PB-12, Matrix Akses Menu); `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya-2/` (jawaban Q-PB-13 – Q-PB-16, Q-34); `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/` (`[PPB]`, Print Pengajuan)
- **Status:** DRAF. Cakupan sekarang: **pengajuan + approval + tanda Paid + print pengajuan yang disetujui** (sementara, sebelum modul pencairan). Pencairan Finance, realisasi, dan jurnal menyusul. Pertanyaan terbuka di bagian 8.
- **Modul terkait:** hulu Penjualan Program (`docs/fr-nfr-penjualan-program.md`: costing Final = budget, Trainer) dan Quotation (`docs/fr-nfr-quotation.md`: Sales); Master User & **Role & Permission** (`docs/fr-nfr.md` FR-36 – FR-39, FR-54 – FR-58); Master Trainer (`docs/fr-nfr.md` FR-44 – FR-47); Activity Log (`docs/fr-nfr-activity-log.md`)
- **ERD:** `docs-to-be/diagrams/erd.drawio` halaman *ERD Pengajuan Biaya* (overbudget di dalam pengajuan, Expense Report) dan *ERD Matrix Akses*; as is: `docs/diagrams/erd.drawio`
- **Flow Process:** `docs-to-be/diagrams/bpmn-to-be.drawio` halaman *Level 1 — Pengajuan Biaya*
- **Use case:** `docs-to-be/workbook.xlsx` sheet *UC Non-BPMN* (UC-43 – UC-48, UC-53, UC-54, UC-78 – UC-84; UC-44 dihapus); `docs/workbook.xlsx` tetap as is
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html`, modul **Pengajuan Biaya**; as is: `ui-mockup/produk/` (masih memakai Add Overbudget terpisah)
- **Draf sebelumnya:** `input/backup/fr-nfr-pengajuan-biaya_draf2_04-11-2026.md` (draf 1: `input/backup/fr-nfr-pengajuan-biaya_draf1_04-11-2026.md`)

> **Perubahan 21-12-2026 `[RO]` (permintaan user): overbudget kembali terpisah dari pengajuan.** Bagian ini **menggantikan** `[OBM]`, `[ILU]`, dan seluruh ketentuan overbudget di dalam Add Pengajuan pada dokumen ini (terutama 4.3, PB-FR-08, PB-FR-12 – PB-FR-15). ERD, BPMN, dan mockup belum diubah.
>
> - **Request Over Budget** (nomor `LMI/RO/mm/yy-001`) diajukan dari halaman program per kategori: tambahan budget untuk **item costing** atau **item baru**, tiap baris berisi qty, harga, dan alasan (wajib, maks. 300 karakter).
> - Status: Menunggu Approval → Disetujui / Ditolak (alasan wajib) / Batal (oleh pengaju). Yang ditolak tidak diedit; buat request baru.
> - Approval di menu **Approval › Approval Over Budget**: hak Approve + Superadmin atau role Direktur; tidak boleh memproses request sendiri kecuali Superadmin; program Closed tidak dapat disetujui.
> - Hanya request **Disetujui** yang menambah budget (qty × harga); costing Penjualan Program tidak berubah. Item baru yang disetujui dapat dipilih di Add Pengajuan.
> - Add Pengajuan **ditolak** bila totalnya melebihi **sisa kategori** (satu item boleh melewati sisa item-nya). Item di luar costing hanya lewat Request Over Budget.
> - Pengajuan lama yang membawa overbudget tetap tampil, tercetak, dan menambah budget seperti sebelumnya.
> - Pembatalan Penjualan Program ikut membatalkan request yang menunggu.

Penomoran memakai awalan **PB-**.

| Penanda | Arti |
|---|---|
| `[ILU]` | keputusan BA 02-12-2026 (`input/Invoice & Pengajuan/2026-12-02-item-luar-costing-input-ulang/`): item di luar costing diinput ulang setiap kali dibutuhkan, tidak dapat dipilih lagi; sisa tidak minus, cukup penanda overbudget |
| `[PTB]` | keputusan BA 02-12-2026 (`input/Invoice & Pengajuan/2026-12-02-pengajuan-biaya-to-be-saja/`): overbudget divalidasi per kategori (bukan per item), setiap pengajuan overbudget bertanda; dokumen ini to be saja |
| `[SOL]` | keputusan BA 01-12-2026 (`input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/`): sisa budget tidak minus karena overbudget yang menunggu (usulan analis atas permintaan saran); lebih expense dibedakan dari overbudget |
| `[OBM]` | keputusan BA 01-12-2026 (`input/Invoice & Pengajuan/2026-12-01-overbudget-menyatu-pengajuan/`): overbudget tidak lagi diajukan terpisah; menjadi bagian Add Pengajuan dengan penanda dan alasan, approval sekali, budget bertambah setelah disetujui; penanda dan riwayat di Monitoring Budget |
| `[PBU]` | permintaan user 04-11-2026: PIC penanggung jawab program mengajukan biaya program ke manajemen untuk dicairkan; "kurang lebih seperti" video, disesuaikan dengan Labmania |
| `[VID-1]` | video, daftar Pengajuan per SPK: Nomor SPK & Paket, Customer, Team / PIC, Status, Action |
| `[VID-2]` | video, halaman pengajuan per SPK: blok per kategori biaya dengan kartu Budget / Aktual / Sisa Budget, tabel pengajuan (Req Number, Description, Total, Tipe, Request By, Status, Date, Option), blok Overbudget |
| `[VID-3]` | video, form Add Pengajuan: kepala SPK, Request By (+ peringatan bukan tim), Tgl, Deskripsi wajib; Informasi Pengajuan (Estimasi / Terpakai / Overbudget per item); tabel Pengajuan (Qty, Price/Unit, Total; baris habis budget terkunci); Bank, Bank Number, Account Name wajib; Upload Bukti; Back / Save |
| `[JPB-n]` | jawaban user 04-11-2026, `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/`, butir PB-n |
| `[JPB2-n]` | jawaban user 04-11-2026 kedua, `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya-2/`, butir Q-PB-n / Q-n |
| `[PPB]` | permintaan BA 30-11-2026, `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/`: pengajuan yang sudah di-approve dapat di-print, berisi budget, sisa budget, aktual, nominal pengajuan, dan sebagainya |
| `[PPB2]` | lanjutan `[PPB]` 30-11-2026, `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-sebelum-payment/`: print cukup setelah di-approve, sebagai tindakan sambil menunggu menu payment; tampilan progres diperkecil |
| `[PPB3]` | lanjutan 30-11-2026, `input/Invoice & Pengajuan/2026-11-30-format-print-pengajuan/`: format cetak mengikuti `input/Contoh print out.pdf`; lampiran pengajuan ikut dicetak |
| `[PPB4]` | jawaban BA 30-11-2026, `input/Invoice & Pengajuan/2026-11-30-jawaban-print-pengajuan/`: lampiran = unggahan pengaju, bukan dari SO / quotation; tanda tangan apa adanya dulu |
| `[FPN]` | pola nomor dokumen `LMI/XX/MM/yy-zzz` dari `input/Master - Buat Program/2026-11-02-format-penomoran-penawaran-invoice/` |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[PLK]` | keputusan BA 10-12-2026 `input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/`: Close Program hanya bila semua kasbon punya Expense Report **Selesai** dan tidak ada pengajuan Waiting Approval / Waiting Payment |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

---

## 1. Ringkasan Kebutuhan

**Tim program** mengajukan biaya program ke **Manajemen** untuk disetujui `[PBU]`, `[JPB-01]`. Tampilan dan alurnya
mengikuti menu Pengajuan sistem acuan `[VID-1]` – `[VID-3]`, disesuaikan ke Labmania. Cakupan sekarang hanya
**pengajuan dan approval** `[JPB-06]`; pencairan oleh **Finance** menyusul `[JPB-02]`.

| Konsep di sistem acuan | Di Labmania |
|---|---|
| SPK (project) | **Penjualan Program Final** (Public & B2B) |
| Team SPK (Project Leader, Sales) | **Tim program** `[JPB-01]`: semua user yang tercatat di Penjualan Program dan quotation program itu `[ATP-2]` (Sales quotation selain Batal, Trainer dan Asisten setiap Master Program, pembuat Penjualan Program; PB-FR-19), dan user **Manajemen** (posisi di Master User, daftar menyusul `[JPB2-14]`) |
| Budget per item (Estimasi) | **Costing Penjualan Program Final** — budget sudah menjadi konsekuensi sejak Penjualan Program dibuat; selisih peserta hanya memengaruhi profit `[JPB-04]` |
| Kategori biaya (± 5 di acuan) | **2 kategori: Fixed Cost dan Variable Cost** (sementara) `[JPB-03]` |
| Add Pengajuan Kasbon / Direct Payment / PO | **Satu tombol "Add Pengajuan"**; jenis dipilih di form: **Kasbon** atau **Direct Payment** `[JPB-05]`. **PO tidak ada** `[JPB-05]` |
| Overbudget | ~~Pengajuan Overbudget terpisah~~ (dihapus `[OBM]`). Kelebihan budget dan item di luar costing `[JPB-10]` diajukan **di form Add Pengajuan**, ditandai **Overbudget**, alasan wajib, disetujui sekali `[OBM]` |
| Approval | **1 level, Manajemen** (sementara) `[JPB-03]` |
| Pencairan (Request Payment), Expense Report, jurnal | **Menyusul** `[JPB-02]`, `[JPB-06]`, `[JPB-09]`; sementara pengajuan dapat **ditandai Paid** (PB-FR-23) `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` |
| Daftar pengajuan & progres | Menu Pengajuan Biaya dibagi tab **Ajukan Biaya** dan **Sudah Diajukan**; progres **Waiting Approval → Waiting Payment → Paid** `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` |
| Hak akses | Menu lewat **Role & Permission** (`fr-nfr.md` FR-54 – FR-58, FR-65; role dari Master Role FR-64, ditambah Override Permission per user); data program hanya untuk **user terkait**; **Superadmin** (developer) dan **Admin** (user Labmania) melihat semua `[JPB-07]`, `[JPB2-34]` |

```
Penjualan Program Final (costing = budget; Trainer)   Quotation (Sales)   Group Manajemen
                 └──────────────── tim program ───────────────┘──────────────┘
   │
   ├─ Fixed Cost   : Budget │ Aktual │ Sisa ──► + Add Pengajuan (pilih Kasbon / Direct Payment) ──► Waiting Approval ─┬─ Setujui ─► Waiting Payment ─► Tandai Paid ─► Paid
   │                   (melebihi sisa / item di luar costing = Overbudget + alasan)      Setujui: budget naik sebesar overbudget ┘   ├─ Tolak ───► Ditolak
   └─ Variable Cost: (sama)                                                                                                └─ Batalkan (pengaju) ─► Batal
```

Rumus per item costing (`fr-nfr-master-program.md` bagian 8) — budget dari **Penjualan Program Final** `[JPB-04]`:

| Satuan | Qty Estimasi | Contoh (durasi 2 hari, target 25 peserta) |
|---|---|---|
| Event | 1 | Honor Trainer: 1 × 2.125.000 |
| Day | durasi | Hotel Trainer: 2 × 375.000 |
| Peserta/Event | target peserta | Modul: 25 × 50.000 |
| Peserta/Day | target peserta × durasi | Makan Siang: 50 × 50.000 |

**Diubah 22-12-2026** `input/Master - Buat Program/2026-12-22-lokasi-jam-target-per-program/` `[LTP]`: pada program dengan beberapa Master Program, item biaya milik Master Program memakai **target peserta dan durasi Master Program itu** (PJ-FR-40), bukan target dan durasi program.

- **Total Budget item** = Qty Estimasi × Price/Unit + bagian **overbudget** item itu dari pengajuan yang sudah **Disetujui** (Waiting Payment / Paid) `[OBM]`. Item di luar costing punya budget = overbudget-nya saja (seluruh nilainya).
- **Terpakai item** = jumlah detail pengajuan berstatus **Menunggu Approval** (Waiting Approval), **Disetujui** (Waiting Payment), atau **Paid** (Ditolak dan Batal tidak dihitung), agar budget yang sedang diajukan tidak dapat diajukan dua kali `[USULAN]`. Untuk pengajuan **Menunggu Approval**, bagian **overbudget**-nya **tidak** dihitung Terpakai, tetapi ditampilkan terpisah sebagai **Overbudget menunggu approval**; sisa tidak pernah minus karena overbudget `[SOL]`.
- **Lebih expense** (realisasi Expense Report > kasbon) **bukan overbudget** `[SOL]`: aktual di tempat, disetujui Finance di Expense Report, ikut Terpakai (ER-FR-13), dapat membuat sisa minus, dan ditandai **Lebih Expense** (kartu Aktual, Monitoring Budget).
- **Sisa item** = Total Budget item − Terpakai item (informasi). Kartu **Budget / Aktual / Sisa Budget** per kategori = jumlah itemnya `[VID-2]`.
- **Budget dihitung per kategori** `[JPB2-15]`: Satu item boleh melebihi budget item-nya selama sisa kategori cukup. Bila Grand Total item costing melebihi **Sisa kategori**, kelebihannya = **overbudget** (tidak ditolak) `[OBM]`.
- **Overbudget pengajuan** = max(0, total item costing − sisa kategori) + total item di luar costing. Validasi overbudget **per kategori** (Fixed / Variable), bukan per item `[PTB]`. Kelebihan dibagi ke baris yang melebihi sisa item-nya (berurutan) dan disimpan per baris detail hanya sebagai informasi budget per item `[USULAN]`.

### 1.1 Cakupan

| Termasuk | Ditunda / tidak termasuk |
|---|---|
| Daftar program untuk user terkait, halaman pengajuan per program | **Pencairan oleh Finance** `[JPB-02]` |
| Add Pengajuan (Kasbon / Direct Payment) per item | Pengajuan **PO** `[JPB-05]` |
| Overbudget di dalam Add Pengajuan (melebihi sisa / item di luar costing) `[OBM]` | **Pelaporan realisasi** / pertanggungjawaban kasbon `[JPB-06]` |
| Approval 1 level oleh Manajemen | **Jurnal** `[JPB-09]` |
| Batalkan pengajuan selama menunggu approval; **Print Pengajuan** yang sudah disetujui `[PPB]` | Status **Closed** program sebagai batas pengajuan `[JPB-12]` |
| Role & Permission (spec di `docs/fr-nfr.md`) | Approval bertingkat `[JPB-03]` |

### 1.2 Istilah

| Istilah | Arti |
|---|---|
| Tim program | User yang tercatat di satu Penjualan Program dan quotationnya: Sales quotation selain Batal, Trainer (lewat akun login trainer) dan Asisten setiap Master Program, pembuat Penjualan Program, ditambah user Manajemen `[JPB-01]`, `[ATP-2]`. |
| Kasbon | Uang muka yang ditransfer ke rekening pengaju sebelum biaya dikeluarkan. |
| Direct Payment | Pembayaran langsung ke rekening penerima (vendor / pihak ketiga) atas tagihan biaya program. |
| Overbudget | Bagian pengajuan yang melebihi sisa budget kategori, ditambah item di luar costing `[JPB-10]`. Ditandai di pengajuan, alasan wajib, disetujui bersama pengajuan; setelah disetujui menambah budget `[OBM]`. |
| Budget / Aktual / Sisa | Lihat rumus di atas. "Aktual" di kartu = Terpakai. |

---

## 2. Aktor

| Aktor | Peran | Sumber |
|---|---|---|
| Sales (tim program) | Mengajukan biaya (termasuk yang overbudget) untuk program yang quotation **Deal**-nya ia tangani; membatalkan pengajuannya selama Menunggu Approval | `[JPB-01]`, `[JPB2-16]` |
| Trainer (tim program) | Sama dengan Sales, untuk program yang ia latih, lewat **akun login** di Master Trainer (`fr-nfr.md` FR-59) | `[JPB-01]`, `[JPB2-13]` |
| Manajemen | Termasuk tim semua program (dapat mengajukan); **menyetujui / menolak** pengajuan, termasuk yang overbudget. Siapa yang termasuk Manajemen ditentukan dari **Role di Master User** (Master Role, `fr-nfr.md` FR-64) `input/Invoice & Pengajuan/2026-11-05-master-role-override/`, daftar role menyusul (Q-PB-14, Q-37); sementara (mockup) role **Direktur** | `[JPB-01]`, `[JPB-03]`, `[JPB2-14]` |
| Superadmin | Akun developer (group id 1): semua menu, semua data, tidak dapat dibatasi | `[JPB2-34]` |
| Admin | Akun user Labmania: membuka semua data program `[JPB-07]`; menu & aksinya mengikuti hak role-nya di Role & Permission (dapat dibatasi) | `[JPB-07]`, `[JPB2-34]` |
| Finance | Mencairkan — **menyusul** | `[JPB-02]` |

---

## 3. Tabel Use Case

| Kode | Nama Use Case | User | Modul | Sub Modul | Input | Deskripsi | Output | Entity/Objek Terkait | FR |
|---|---|---|---|---|---|---|---|---|---|
| UC-43 | Mengajukan Biaya Program | Tim program (Sales, Trainer, Asisten, pembuat Penjualan Program, Manajemen) | Pengajuan Biaya | Pengajuan | Penjualan Program Final, kategori (Fixed / Variable), jenis (Kasbon / Direct Payment), deskripsi, Qty & Price/Unit per item, Bank, No. Rekening, Nama Rekening, bukti | Aktor membuka program di daftar Pengajuan Biaya dan menekan Add Pengajuan pada kategori biaya. Di form, aktor memilih jenis Kasbon atau Direct Payment. Sistem menampilkan Informasi Pengajuan (Estimasi / Terpakai / Overbudget disetujui / Sisa per item). Aktor mengisi Qty (Price/Unit boleh diubah), dapat menambah item di luar costing, mengisi rekening, deskripsi, dan bukti. Bila Grand Total melebihi sisa kategori atau ada item di luar costing, sistem menandai **Overbudget** dan aktor wajib mengisi alasan. Save memberi nomor dan meneruskan ke Manajemen. | Pengajuan berstatus Menunggu Approval dengan nomor `LMI/KS/…` atau `LMI/DP/…` | Pengajuan Biaya, Detail Pengajuan Biaya, Lampiran Pengajuan, Penjualan Program, Biaya Penjualan Program | PB-FR-01 – PB-FR-12 |
| ~~UC-44~~ | ~~Mengajukan Overbudget~~: **dihapus** `[OBM]`, overbudget menjadi bagian UC-43; kode tidak dipakai ulang | | | | | | | | |
| UC-45 | Menyetujui / Menolak Pengajuan | Manajemen | Pengajuan Biaya | Approval | Pengajuan berstatus Menunggu Approval (bertanda Overbudget bila ada); alasan (wajib bila tolak) | Aktor membuka menu Approval Pengajuan Biaya, melihat rincian, bagian overbudget beserta alasannya, dan posisi budget program, lalu Setujui atau Tolak (dengan alasan) seluruh pengajuan. Pengajuan sendiri tidak dapat diproses. | Pengajuan Disetujui / Ditolak; bila overbudget disetujui, budget kategori bertambah | Pengajuan Biaya, Detail Pengajuan Biaya | PB-FR-14, PB-FR-15 |
| ~~UC-46~~ | ~~Mencairkan Biaya~~ — **ditunda** `[JPB-02]`; kode tidak dipakai ulang | | | | | | | | |
| UC-47 | Membatalkan Pengajuan | Pengaju (tim program) | Pengajuan Biaya | Pengajuan | Pengajuan miliknya berstatus Menunggu Approval | Aktor memilih Batalkan dan mengonfirmasi. Budget yang dipesan kembali tersedia. | Pengajuan berstatus Batal | Pengajuan Biaya | PB-FR-17 |
| UC-48 | Melihat Posisi Budget Program | Tim program, Superadmin, Admin | Pengajuan Biaya | Pengajuan | Penjualan Program Final | Aktor membuka daftar Pengajuan Biaya (hanya program terkait; Superadmin & Admin semua) dan halaman program: Budget, Aktual, Sisa per kategori, daftar pengajuan (bertanda Overbudget bila ada) beserta statusnya. | Posisi budget program | Penjualan Program, Biaya Penjualan Program, Pengajuan Biaya | PB-FR-01 – PB-FR-04, PB-FR-18 – PB-FR-20 |
| UC-53 | Memantau Progres Pengajuan | Tim program, Superadmin, Admin | Pengajuan Biaya | Pengajuan | Pengajuan Kasbon / Direct Payment pada program terkait; filter jenis & progres (opsional) | Aktor membuka tab **Sudah Diajukan** dan melihat progres setiap pengajuan: Waiting Approval → Waiting Payment → Paid (Ditolak / Batal menghentikan progres). | Daftar pengajuan beserta progresnya | Pengajuan Biaya, Penjualan Program | PB-FR-21, PB-FR-22 |
| UC-54 | Menandai Pengajuan Paid | Hak Manage Pengajuan Biaya (sementara, Q-PB-17) | Pengajuan Biaya | Pengajuan | Pengajuan berstatus Waiting Payment; tanggal bayar, keterangan / bukti transfer (opsional) | Aktor memilih Tandai Paid pada pengajuan Waiting Payment, mengisi tanggal bayar, lalu menyimpan. Sementara sebelum modul pencairan Finance dibuat. | Pengajuan berstatus Paid | Pengajuan Biaya | PB-FR-23 |
| UC-78 | Mencetak Pengajuan yang Disetujui | Tim program, Superadmin, Admin | Pengajuan Biaya | Pengajuan | Pengajuan Kasbon / Direct Payment berstatus Waiting Payment atau Paid | Aktor memilih **Print Pengajuan** (gear di tab Sudah Diajukan atau halaman program, atau tombol di Lihat Pengajuan). Sistem menampilkan dokumen cetak: data program, data pengajuan, rincian item dengan budget item, aktual lain, nominal, dan sisa item, posisi budget kategori, rekening tujuan, terbilang, dan kolom tanda tangan. Aktor mencetak atau menyimpan PDF. | Dokumen cetak pengajuan; tercatat di Activity Log | Pengajuan Biaya, Detail Pengajuan Biaya, Penjualan Program, Biaya Penjualan Program | PB-FR-24 |

UC-49 (Mengatur Role & Permission) ada di `docs/fr-nfr.md`.

---

## 4. Kebutuhan Fungsional (FR)

### 4.1 Daftar & halaman program

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-01 | Menu: modul **Pengajuan Biaya** dengan menu **Pengajuan Biaya** (daftar program) dan **Approval Pengajuan** (Manajemen). Menu **Pencairan** belum dibuat `[JPB-02]`. Hak membuka menu dan aksinya diatur di **Role & Permission** (`fr-nfr.md` FR-54 – FR-58). | `[VID-1]`, `[JPB-01]`, `[JPB-02]` |
| PB-FR-02 | Tab **Ajukan Biaya** (PB-FR-21) — **Daftar Pengajuan Biaya**: satu baris per **Penjualan Program Final** yang **terkait dengan user login** (PB-FR-19); **Superadmin dan Admin melihat semua** `[JPB-07]`, `[JPB2-34]`. Kolom: No, **No. Program** (jenis, nomor, tanggal acara), **Program** (judul paket, lokasi), **Customer** (Company untuk B2B; "Public" untuk Public), **Tim** (Sales dari quotation, Trainer, Asisten), **Budget**, **Aktual**, **Sisa**, **Status** (Belum ada pengajuan / n Waiting Approval / Berjalan), **Action** (Lihat Pengajuan). Filter jenis program; pencarian nomor, judul, customer, sales, trainer. Penjualan Program Draft / Batal tidak tampil. | `[VID-1]`, `[JPB-07]` + `[USULAN]` (kolom angka, status) |
| PB-FR-03 | **Halaman Pengajuan per program**: kepala **No. Program**, Jenis, Customer, Program (judul), Lokasi, **Sales** (dari quotation Deal), **Trainer**, **Waktu** (tanggal mulai – selesai), Durasi, Target peserta. Di bawahnya satu blok per kategori **Fixed Cost** dan **Variable Cost** `[JPB-03]`. | `[VID-2]`, `[JPB-03]` |
| PB-FR-04 | Setiap blok kategori: kartu **Budget**, **Aktual**, **Sisa Budget** (rumus bagian 1); **satu tombol "+ Add Pengajuan"** `[JPB-05]`; tabel pengajuan: No, **No. Pengajuan**, Deskripsi, Total, **Jenis** (badge Kasbon / Direct Payment), **Request By**, **Status** (label progres PB-FR-22), Tanggal, Option (gear: Lihat, Batalkan). Pengajuan yang mengandung overbudget bertanda **Overbudget** di kolom No. Pengajuan dan nominal overbudget di kolom Total; kartu Budget menyebut overbudget disetujui yang termasuk di dalamnya `[OBM]`. ~~Sub-blok Overbudget dan tombol + Add Overbudget~~ dihapus `[OBM]`. Tombol Add tampil bila user punya hak **Add** di menu Pengajuan Biaya (Role & Permission) **dan** termasuk tim program; **Superadmin** selalu dapat; **Admin** dapat bila punya hak Add (keduanya dengan peringatan bukan tim, PB-FR-05). | `[VID-2]`, `[JPB-05]`, `[JPB-01]` |

### 4.2 Form Add Pengajuan

Form dibuka sebagai **halaman penuh** `[VID-3]`. Breadcrumb: Pengajuan Biaya / Pengajuan Biaya / [No. Program] / Add Pengajuan.

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-05 | **Kepala**: data program (PB-FR-03, hanya tampil); **Jenis** wajib dipilih di form: **Kasbon** atau **Direct Payment** `[JPB-05]`; **Kategori** (dari blok yang ditekan, terkunci); **Request By** = user login (terkunci); bila user login bukan tim program (mis. Admin), tampil peringatan "[nama] bukan tim program ini" `[VID-3]`; **Tanggal** = hari ini (terkunci) `[VID-3]`; **Deskripsi / Keterangan** wajib `[VID-3]`. **Keputusan 21-12-2026:** **Tanggal Dibutuhkan** wajib (paling lambat dibayarkan), tidak boleh sebelum hari ini; tampil di daftar, Approval, detail, dan Print Pengajuan; pengajuan lama "-". Saat ajukan ulang, tanggal yang sudah lewat harus diisi lagi. Request Payment tidak berubah. | `[VID-3]`, `[JPB-05]` |
| PB-FR-06 | **Informasi Pengajuan** (hanya tampil): satu baris per item kategori itu — item costing dan item **di luar costing** dari pengajuan aktif. Kolom **Estimasi** (Qty, Price/Unit, Total Budget), **Terpakai** (Qty, Total Terpakai), **Overbudget disetujui** (total) `[OBM]`, **Sisa**; baris **Total kategori** dengan Sisa kategori. | `[VID-3]`, `[JPB-10]` + `[USULAN]` (kolom Sisa) |
| PB-FR-07 | **Tabel Pengajuan**: satu baris per item: Item, **Qty** (isian), **Price/Unit** (terisi Price/Unit budget, **boleh diubah**) `[JPB-04]`, **Total Pengajuan** = Qty × Price/Unit, plus **Grand Total**, **Sisa kategori**, dan **sisa kategori setelah pengajuan ini**. Semua item kategori **selalu dapat diisi**, juga bila sisa kategori habis (acuan mengunci isian `[VID-3]`; Labmania menjadikannya overbudget `[OBM]`). Tombol **+ Item di luar costing** menambah baris: Nama item, Qty, Price/Unit (bertanda di luar costing, dapat dihapus) `[JPB-10]`, `[OBM]`. Item di luar costing dari pengajuan sebelumnya **tidak** muncul sebagai pilihan; diinput ulang setiap kali `[ILU]`. Minimal satu item dengan Total > 0; baris item di luar costing yang diisi wajib lengkap (nama, Qty > 0, Price/Unit > 0). | `[VID-3]`, `[JPB-04]`, `[JPB2-15]` |
| PB-FR-08 | **Budget dicek per kategori** `[JPB-04]`, `[JPB2-15]`: satu item boleh melebihi sisa item-nya selama total kategori cukup; tabel menandai item yang melebihi sisa item-nya (informasi). Bila **Grand Total** melebihi **Sisa kategori**, Save **tidak ditolak**: kelebihannya menjadi overbudget (PB-FR-12) `[OBM]`. Qty boleh desimal (mis. 0,5 hari) `[USULAN]`. | `[JPB-04]`, `[JPB2-15]`, `[OBM]` |
| PB-FR-09 | **Rekening tujuan** wajib: **Bank**, **No. Rekening**, **Nama Rekening** `[VID-3]`. Kasbon: rekening pengaju (terisi dari pengajuan Kasbon sebelumnya bila ada); Direct Payment: rekening penerima (vendor) `[USULAN]`. Label bagian berganti mengikuti jenis. | `[VID-3]` + `[USULAN]` |
| PB-FR-10 | **Bukti** (Upload Bukti, tarik & letakkan, beberapa file) `[VID-3]`. **Wajib untuk Direct Payment** (tagihan / nota), **opsional untuk Kasbon** `[USULAN]`. | `[VID-3]` + `[USULAN]` |
| PB-FR-11 | **Save**: memeriksa isian wajib dan batas budget, memberi **Nomor Pengajuan** otomatis dengan format **sementara** `[JPB-08]` **`LMI/KS/MM/yy-zzz`** (Kasbon) atau **`LMI/DP/MM/yy-zzz`** (Direct Payment), pola `[FPN]`, urut per kode per bulan, lalu menyimpan dengan status **Menunggu Approval**. Tidak ada simpan Draft `[USULAN]`. **Back** kembali ke halaman program tanpa menyimpan. | `[VID-3]`, `[FPN]`, `[JPB-08]` |

### 4.3 Overbudget (di dalam pengajuan)

Sejak 01-12-2026 overbudget **bukan pengajuan terpisah** `[OBM]`: tidak ada tombol Add Overbudget, nomor `LMI/OB/…`, maupun tab Overbudget di Approval.

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-12 | **Overbudget di form Add Pengajuan** `[OBM]`: bila pengajuan melebihi sisa kategori atau memuat item di luar costing, form menampilkan kotak **Overbudget Rp X** (rincian: melebihi sisa Rp A + di luar costing Rp B) dan isian **Alasan overbudget** (wajib, maks. 300 karakter). Rumus di bagian 1. Save menyimpan nominal dan alasan overbudget di pengajuan, overbudget per baris di detail; nomor tetap `LMI/KS/…` atau `LMI/DP/…`. Penanda **Overbudget** tampil di tab Sudah Diajukan, halaman program, Approval Pengajuan Biaya, Lihat Pengajuan (nominal, dalam budget, alasan, kolom overbudget per item, riwayat), Print Pengajuan, dan Monitoring Budget (MB-FR-09). | `[JPB-10]`, `[OBM]` |
| PB-FR-13 | Pengajuan overbudget **Disetujui**: **budget kategori bertambah** sebesar overbudget `[OBM]` (bukan sisa menjadi minus): item costing, Total Budget item bertambah sebesar overbudget barisnya; item di luar costing menambah budget kategori sebesar nilainya, tetapi **tidak dapat dipilih lagi** di pengajuan berikutnya; bila dibutuhkan lagi, diinput ulang lewat + Item di luar costing dan kembali menjadi overbudget `[ILU]`. Costing Penjualan Program Final **tidak berubah** `[USULAN]`. Selama Menunggu Approval, bagian overbudget **tidak** dihitung Terpakai dan tampil sebagai **Overbudget menunggu approval** di kartu Sisa Budget (sisa tidak minus) `[SOL]`; Ditolak / Batal tidak menambah budget dan melepas Terpakai. | `[JPB-10]`, `[OBM]` + `[USULAN]` |

### 4.4 Approval

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-14 | **Approval Pengajuan** (Manajemen, 1 level `[JPB-03]`): daftar pengajuan berstatus **Menunggu Approval** (tanpa tab; tab Overbudget dihapus `[OBM]`). Kolom: No, No. Pengajuan (+ penanda **Overbudget**), No. Program, Kategori / Jenis, Deskripsi (+ alasan overbudget), Total (+ nominal overbudget), Request By, Tanggal, Action (Lihat, Proses). Proses menampilkan pemberitahuan overbudget (nominal, dalam budget, akibat setuju / tolak), rincian item dengan kolom overbudget, posisi budget kategori, rekening tujuan, dan bukti. Hak proses = hak **Manage** di menu Approval Pengajuan (Role & Permission; default role Manajemen) `[USULAN]`. | `[PBU]`, `[JPB-03]` + `[USULAN]` (hak Manage) |
| PB-FR-15 | **Setujui** → status **Disetujui** (tercatat penyetuju & waktu); bila ada overbudget, budget kategori bertambah (PB-FR-13). **Tolak** → status **Ditolak**, **alasan wajib**, budget kembali tersedia. Tidak ada setuju sebagian: pengajuan overbudget disetujui atau ditolak **seluruhnya** `[OBM]`; pengaju **tidak dapat memproses pengajuannya sendiri** `[USULAN]`. Pengajuan Disetujui menunggu pencairan Finance (menyusul `[JPB-02]`). | `[PBU]`, `[JPB-02]` + `[USULAN]` |
| PB-FR-16 | **Pencairan** — **ditunda** `[JPB-02]`. Catatan rancangan: dilakukan Finance atas pengajuan Waiting Payment (tanggal cair, bukti transfer); kemungkinan lewat modul `request_payment` aplikasi (Q-PB-11). Sampai modul itu ada, pembayaran dicatat dengan **Tandai Paid** (PB-FR-23). | `[JPB-02]` |

### 4.4a Tab & progres pengajuan

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-21 | Menu **Pengajuan Biaya** dibagi **2 tab**: (1) **Ajukan Biaya** — daftar program (PB-FR-02) untuk membuka halaman program dan Add Pengajuan; (2) **Sudah Diajukan** — daftar semua pengajuan **Kasbon / Direct Payment** pada program yang dapat dilihat user (PB-FR-20), kolom: No, **No. Pengajuan** (nomor, badge jenis, tanggal), **Program** (nomor — membuka halaman program, judul), **Kategori / Deskripsi**, **Total**, **Request By**, **Progres**, Action (gear: Lihat; Batalkan bila miliknya dan Waiting Approval; **Tandai Paid** bila Waiting Payment dan punya hak). Filter **jenis** (Kasbon / Direct Payment) dan **progres**, pencarian nomor, program, deskripsi, pengaju; urut tanggal terbaru. Setiap tab menampilkan jumlah datanya. Overbudget tidak tampil di tab ini `[USULAN]`. Nomor tetap per jenis: Kasbon `LMI/KS/…`, Direct Payment `LMI/DP/…` (PB-FR-11). | `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` + `[USULAN]` (kolom, filter, overbudget tidak ikut) |
| PB-FR-22 | **Progres pengajuan** tampil sebagai langkah **Waiting Approval → Waiting Payment → Paid** (langkah selesai bertanda ✓, langkah sekarang menyala). **Ditolak** / **Batal** menghentikan progres di langkah pertama dan ditandai ×. Label yang sama dipakai di tabel halaman program, Approval, dan Lihat Pengajuan (baris Progres + riwayat status). Overbudget tetap memakai label Menunggu Approval / Disetujui / Ditolak / Batal. | `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` + `[USULAN]` (tampilan Ditolak/Batal) |
| PB-FR-23 | **Tandai Paid** (sementara, sebelum modul pencairan PB-FR-16): pada pengajuan **Waiting Payment**, user dengan hak **Manage** di menu Pengajuan Biaya (Role & Permission; Superadmin dan Admin selalu dapat) mengisi **Tanggal bayar** (wajib; tidak sebelum tanggal pengajuan dan tidak di masa depan) dan **Keterangan / bukti transfer** (opsional). Status menjadi **Paid** (tercatat oleh & tanggal), tidak dapat diubah lagi, dan tetap dihitung sebagai Aktual. Dicatat di Activity Log (aksi **Tandai Paid**). | `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` + `[USULAN]` (pelaku, isian) — Q-PB-17 |
| PB-FR-24 | **Print Pengajuan** `[PPB]`, `[PPB2]`, `[PPB3]`: **tindakan sementara sambil menunggu menu payment** (PB-FR-16). Pengajuan Kasbon / Direct Payment yang **sudah disetujui** (**Waiting Payment**; yang sudah Paid tetap dapat dicetak ulang) dapat dicetak; Waiting Approval, Ditolak, dan Batal tidak dapat dicetak (aksi tidak tampil, server menolak). Aksi ada di gear tab **Sudah Diajukan**, gear tabel pengajuan di halaman program, dan tombol di **Lihat Pengajuan**. Yang dapat mencetak: user yang boleh melihat pengajuan itu (PB-FR-20) `[USULAN]`. **Format mengikuti `input/Contoh print out.pdf`** `[PPB3]`. **Halaman 1**: (a) judul tengah **Print Kasbon - [nomor]** / **Print Direct Payment - [nomor]**; (b) data dua kolom: kiri **No. Program**, **Customer**, **Address** (alamat Company; Public "-"), **Program**, **Keterangan** (deskripsi pengajuan); kanan **Trainer**, **Sales**, **Waktu**, **Lokasi**, **Keperluan** ("[customer], [No. Program], [jenis] [kategori]"); (c) **List Item [kategori]**: No., Item, **Estimasi** (Qty, Price / Unit), **Total Budget**, **Pengajuan** (Qty, Price / Unit, **Total Pengajuan**), **Sisa Qty**, **Sisa Budget** (setelah pengajuan ini), baris **Total**; (d) posisi budget kategori: **Budget**, **Aktual** (termasuk pengajuan ini), **Nominal pengajuan ini**, **Sisa Budget** `[USULAN]`; (e) **Bank**, **Bank Number**, **Account Name**; (f) tanda tangan **Mengajukan** (pengaju + tanggal pengajuan), **Mengetahui** (penyetuju + tanggal approve), **Mengetahui** (kosong); susunan ini dipakai apa adanya dulu `[PPB4]`; (g) **Tgl Approve [jenis] oleh [role penyetuju] : tanggal jam**; tanpa data pembayaran `[PPB2]`. **Halaman berikutnya**: setiap **lampiran pengajuan**, yaitu berkas Upload Bukti yang **diunggah pengaju** (PB-FR-10), **bukan** dokumen dari Sales Order, Quotation, atau Penjualan Program `[PPB4]`, satu berkas per halaman berjudul "Lampiran n dari N: [nama berkas]"; gambar ditampilkan, PDF digabung halaman per halaman `[PPB3]`. Setiap halaman berkaki **Printed by : [user], [hari, tanggal] [jam] / [nomor]**. Angka memakai format rupiah Labmania tanpa "Rp" (titik ribuan), dihitung **pada tanggal cetak** `[USULAN]` (Q-PB-18). Overbudget tidak dicetak `[USULAN]`. Setiap cetak dicatat di Activity Log (aksi **Cetak**). | `[PPB]`, `[PPB2]`, `[PPB3]`, `[PPB4]` + `[USULAN]` (pemetaan field, tabel posisi budget, waktu hitung) — Q-PB-18 |

### 4.5 Batal, lihat, dan akses

| ID | Kebutuhan | Sumber |
|---|---|---|
| PB-FR-17 | Pengaju dapat **Batalkan** pengajuan miliknya selama **Menunggu Approval** (konfirmasi). Status **Batal**; budget kembali tersedia. Pengajuan Disetujui tidak dapat diubah atau dibatalkan `[USULAN]`. Perbaikan isian = batalkan lalu ajukan ulang `[USULAN]`. | `[USULAN]` |
| PB-FR-18 | **Lihat Pengajuan**: kepala program, jenis, kategori, nomor, tanggal, deskripsi, Request By, rincian item (Qty, Price/Unit, Total, dan Overbudget per item bila ada), **Overbudget** (nominal, dalam budget, alasan) `[OBM]`, rekening tujuan, bukti, dan riwayat status (diajukan termasuk nominal overbudget; disetujui beserta tambahan budget / ditolak beserta alasan; batal). | `[VID-2]` + `[USULAN]` |
| PB-FR-19 | **Tim program** `[JPB-01]`, **diubah 30-12-2026** `input/Master - Buat Program/2026-12-30-alasan-gratis-teks-pengaju-tercatat/` `[ATP]` `[ATP-2]`: semua user yang **tercatat di Penjualan Program dan quotation** program itu, yaitu (a) user **Sales** pada **setiap quotation** program itu yang **tidak Batal** (Draft, Terkirim, Deal; `quotation.id_sales`; Public dapat lebih dari satu sales), menggantikan "hanya Deal" `[JPB2-16]`; (b) **Trainer setiap Master Program**, lewat **akun login** di Master Trainer (`penjualan_program_master.id_trainer`, `ms_trainer.id_user`, `fr-nfr.md` FR-59) `[JPB2-13]`; (b2) **Asisten trainer setiap Master Program** (`penjualan_program_master.id_asisten`; data satu Master Program: `penjualan_program.id_asisten`); (b3) **pembuat Penjualan Program** (`penjualan_program.created_by`), disahkan `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]` `[QGR-3]`; (c) user **Manajemen** — ditentukan dari **posisi di Master User**, bukan Department / Division; daftar posisi **menyusul** `[JPB2-14]` (sementara: jabatan Direktur). Manajemen tetap termasuk tim program `[QGR-1]`; hak menu & aksi tetap dari Role & Permission (PB-FR-20): user tercatat tetap perlu role dengan hak Pengajuan Biaya (View, Add) `[QGR-2]`. | `[JPB-01]`, `[JPB2-13]`, `[JPB2-14]`, `[ATP-2]`, `[QGR-1]` – `[QGR-3]` |
| PB-FR-20 | **Hak data** `[JPB-07]`: halaman program, form, dan Lihat Pengajuan hanya dapat dibuka **tim program**; **Superadmin** (akun developer, group id 1, lolos semua permission) dan **Admin** (akun user Labmania) membuka semua data program `[JPB2-34]`. Hak **menu & aksi** mengikuti **Role & Permission**: Pengajuan Biaya (View, Add), Approval Pengajuan (View, Manage). Batas waktu: selama program belum **Closed** `[JPB-12]` — Closed dilakukan lewat **Close Program** di modul Manage Peserta (`docs/fr-nfr-manage-peserta.md` MP-FR-03, MP-FR-09, `input/Invoice & Pengajuan/2026-11-04-manage-peserta/`): program Closed tidak dapat ditambah pengajuan baru (tombol Add tidak tampil, server menolak); pengajuan yang ada tetap dapat dilihat dan yang Menunggu tetap dapat diproses `[USULAN]`. **To be 10-12-2026** `[PLK]`: Close Program **ditolak** selama masih ada pengajuan program itu berstatus Waiting Approval / Waiting Payment, atau kasbon yang Expense Report-nya belum **Selesai** (`fr-nfr-manage-peserta.md` MP-FR-03); jadi saat Closed semua pengajuan sudah tuntas. | `[JPB-07]`, `[JPB-12]` + `[USULAN]` (pemetaan aksi) |

---

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Kriteria uji | Lingkup | Sumber |
|---|---|---|---|---|---|
| PB-NFR-01 | Integritas data | Budget, Terpakai, dan Sisa dihitung ulang **di server** dari `penjualan_program_biaya`, overbudget pengajuan yang disetujui, dan detail pengajuan aktif — bukan dari isian klien. Perhitungan **overbudget** (PB-FR-12, bukan angka dari klien) dan penyimpanan header + detail + lampiran dalam **satu transaksi** dengan penguncian baris program. | Dua Save bersamaan yang masing-masing pas dengan sisa kategori → yang kedua tersimpan dengan overbudget dan alasan wajib | PB-FR-08, PB-FR-11 | `[USULAN]` |
| PB-NFR-02 | Integritas data | Nomor pengajuan dibuat server saat Save, di transaksi yang sama, kolom `nomor` unik (pola IVC-NFR-03). | Tidak ada nomor ganda pada Save bersamaan | PB-FR-11, PB-FR-12 | `[USULAN]` |
| PB-NFR-03 | Integritas data | Transisi status hanya sesuai bagian 6, diperiksa di server (Setujui / Tolak hanya dari Menunggu Approval). Pengajuan Disetujui tidak dapat diubah. | Request Setujui untuk pengajuan Batal ditolak (422) | PB-FR-14 – PB-FR-17 | `[USULAN]` |
| PB-NFR-04 | Audit | Ajukan (termasuk nominal dan alasan overbudget), setujui, tolak, dan batal dicatat `write_log()` modul **"Pengajuan Biaya"** (sub modul Pengajuan / Approval), rincian item sebagai `detail_changes`. Tabel memakai kolom jejak `created_by`, `created_date`, `updated_by`, `updated_date`; aksi tampil di Activity Log. | Setujui 1 pengajuan → 1 log dengan status lama → baru | Semua UC | `[STD]` |
| PB-NFR-05 | Keamanan | **Dua lapis** `[JPB-07]`: (1) menu & aksi via permission role (Role & Permission, `Pengajuan_Biaya.View/Add`, `Approval_Pengajuan_Biaya.View/Manage`, diperiksa `has_permission()` / `auth->restrict()`); (2) **data** — setiap request ke program / pengajuan memeriksa user ∈ tim program, Superadmin, atau Admin. Pengaju tidak dapat memproses pengajuannya sendiri. | User bukan tim membuka URL program → 403; tanpa `Add` → tombol tidak tampil, request ditolak | PB-FR-04, PB-FR-14, PB-FR-19, PB-FR-20 | `[JPB-07]` + `[USULAN]` (nama permission) |
| PB-NFR-06 | File | Bukti: PDF, JPG, PNG; maks. 5 MB per file; disimpan di luar web root dengan nama acak, diunduh lewat controller yang memeriksa hak akses (PB-NFR-05). | File .exe ditolak; file 6 MB ditolak | PB-FR-10 | `[USULAN]` |
| PB-NFR-07 | Akurasi | Uang DECIMAL(15,2), Qty DECIMAL(10,2); tampil rupiah tanpa desimal, isian uang dengan pemisah ribuan titik (`fr-nfr.md` NFR-12). Qty Estimasi memakai fungsi faktor satuan yang sama dengan simulasi costing (PJ-NFR-05). | Budget item = angka costing Penjualan Program Final | PB-FR-06 | `[JPB-04]` + `[USULAN]` |
| PB-NFR-09 | Integritas data | Dokumen Print Pengajuan dibentuk **di server** saat dicetak: angka budget, aktual, dan sisa dihitung dengan fungsi yang sama dengan PB-NFR-01 (bukan dari tampilan klien); hak cetak diperiksa seperti PB-NFR-05 dan status harus Waiting Payment / Paid. Lampiran ikut dicetak: gambar (JPG/PNG) disisipkan sebagai halaman, PDF digabung halaman per halaman di server (mis. library penggabung PDF) menjadi satu berkas cetak; berkas dibaca lewat jalur yang memeriksa hak akses (PB-NFR-06). Setiap cetak ditulis `write_log()` modul "Pengajuan Biaya" aksi Cetak. | Request cetak untuk pengajuan Waiting Approval → ditolak (422); user bukan tim → 403; pengajuan dengan 1 PDF 2 halaman + 1 JPG → hasil cetak 4 halaman | PB-FR-24 | `[PPB]` + `[USULAN]` |
| PB-NFR-08 | Platform | CI3 HMVC, MySQL, Bootstrap + jQuery; nama tabel/kolom = ERD halaman *ERD Pengajuan Biaya*. Tabel kasbon konsultan (`kons_tr_kasbon_project_*`) **tidak dipakai** (rekomendasi, Q-PB-11). | Code review | Semua | `[STD]` + `[USULAN]` |

---

## 6. Status

**Pengajuan (Kasbon / Direct Payment)**

| Dari | Aksi | Oleh | Ke | Efek |
|---|---|---|---|---|
| — | Save | Tim program | **Waiting Approval** | Nomor dibuat (`LMI/KS/…` Kasbon, `LMI/DP/…` Direct Payment); budget item terpakai; overbudget dan alasannya tersimpan bila ada |
| Waiting Approval | Setujui | Manajemen | **Waiting Payment** | Menunggu pembayaran; overbudget menambah budget kategori `[OBM]` |
| Waiting Payment | Tandai Paid (tanggal bayar) | Hak Manage Pengajuan Biaya (sementara, Q-PB-17) | **Paid** | Tercatat pembayar & tanggal bayar; tetap dihitung Aktual |
| Waiting Approval | Tolak (alasan) | Manajemen | **Ditolak** | Budget kembali tersedia |
| Waiting Approval | Batalkan | Pengaju | **Batal** | Budget kembali tersedia |

Nilai di database tetap `menunggu` (Waiting Approval), `disetujui` (Waiting Payment), `paid`, `ditolak`, `batal`; label tampilan memakai istilah klien `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/`.

~~**Overbudget**: status sendiri~~: dihapus `[OBM]`; overbudget mengikuti status pengajuannya.

Paid, Ditolak, dan Batal adalah status akhir pengajuan. Saat modul pencairan Finance dibuat, Paid diisi dari pencairan itu (PB-FR-16) `[JPB-02]`.

**Status program di daftar** (turunan, tidak disimpan): **Belum ada pengajuan** · **n Waiting Approval** · **Berjalan**.

---

## 7. Data (ringkas — rinci di ERD)

| Tabel | Isi |
|---|---|
| `pengajuan_biaya` | nomor, id_penjualan, tipe_biaya (fixed / variable), jenis (kasbon / direct_payment), tanggal, deskripsi, total, **nominal_overbudget, alasan_overbudget** `[OBM]`, bank, no_rekening, nama_rekening, status (menunggu / disetujui / **paid** / ditolak / batal), request_by, approved_by, approved_date, alasan_tolak, closed_by, closed_date, **paid_by, paid_date, paid_keterangan** (PB-FR-23) |
| `pengajuan_biaya_detail` | id_pengajuan, **id_penjualan_biaya** (item costing; NULL = **item di luar costing**), item (salinan), qty, harga, total, **nominal_overbudget** `[OBM]` |
| `pengajuan_biaya_lampiran` | id_pengajuan, nama_file, file_path |
| ~~`pengajuan_overbudget`~~, ~~`pengajuan_overbudget_detail`~~ | **tidak dipakai** `[OBM]`: diganti kolom overbudget di dua tabel di atas |
| `ms_trainer` | + `id_user` (akun login trainer, NULL) — disetujui `[JPB2-13]`, `fr-nfr.md` FR-59 |
| Hak akses | tabel existing `groups`, `user_groups`, `permissions`, `group_permissions`, `user_permissions`, `menus` — halaman *ERD Matrix Akses* |

---

## 8. Pertanyaan Terbuka

### 8.1 Masih terbuka

| ID | Pertanyaan | Mempengaruhi |
|---|---|---|
| Q-PB-11 | **Tabel kasbon yang sudah ada** — jawaban analis: folder `application/` memakai basis kode ERP **"CONSULTANT"** (aplikasi yang sama dengan video acuan). Di dalamnya sudah ada modul kasbon milik **modul konsultan**: tabel `kons_tr_kasbon_project_header` dan rinciannya per kategori (`_akomodasi`, `_others`, `_lab`, `_subcont…`), overbudget `kons_tr_kasbon_req_ovb_*`, bukti `kons_tr_kasbon_project_bukti_penggunaan`; semuanya terhubung ke **SPK konsultan** (`kons_tr_spk_penawaran`, `kons_tr_spk_budgeting_*`, `kons_master_biaya`). Modul terkait: `kasbon_project`, `approval_kasbon_project`, `approval_kasbon_overbudget`, `request_payment` + `approval_request_payment` (pencairan, membaca header kasbon), `expense_report_project` (realisasi). Jadi tabel itu **bukan** buatan program Labmania — ikut terbawa dari aplikasi asal. **Rekomendasi:** tabel baru Labmania (bagian 7), karena budget Labmania berasal dari Penjualan Program dengan 2 kategori, bukan SPK dengan tabel per kategori. **Perlu dikonfirmasi IT developer:** (a) setuju tabel baru; (b) pencairan nanti memakai modul `request_payment` yang ada (perlu penyesuaian) atau dibuat baru. | ERD, PB-NFR-08, PB-FR-16 |
| Q-PB-17 | **Tandai Paid**: siapa yang menandai (Finance / Admin)? Bukti transfer wajib diunggah? Setelah modul pencairan ada, tetap ditandai manual atau otomatis dari pencairan? Sementara: hak Manage Pengajuan Biaya, tanggal bayar wajib, keterangan opsional. `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/` **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir poin 3): ditutup, sudah terjawab oleh sistem: status Paid otomatis lewat Request Payment → Payment. **Selesai.** | PB-FR-16, PB-FR-23|
| Q-PB-18 | **Print Pengajuan** `[PPB]`, `[PPB3]`: format mengikuti `input/Contoh print out.pdf`. (e) **Terjawab** `[PPB4]`: lampiran hanya unggahan pengaju; dokumen SO / quotation / Penjualan Program tidak ikut dicetak. (f) **Terjawab sementara** `[PPB4]`: tanda tangan apa adanya dulu (Mengajukan, Mengetahui penyetuju, Mengetahui kosong). Masih perlu dikonfirmasi: (a) posisi budget dihitung **per tanggal cetak** (usulan; cetak ulang dapat berbeda bila ada pengajuan baru) atau **dibekukan saat disetujui**; (b) penanda tangan dan jabatannya (usulan: pengaju, Manajemen, Finance); (c) kode dokumen; (d) Overbudget perlu dicetak juga? `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/` | PB-FR-24, PB-NFR-09 |
| Q-PB-12 | Status **Closed** program (batas akhir pengajuan) — **sebagian terjawab** `input/Invoice & Pengajuan/2026-11-04-manage-peserta/`: ditutup lewat **Close Program** di Manage Peserta oleh role yang diberi hak Manage. Kapan boleh di-Close masih Q-MPS-02 (`docs/fr-nfr-manage-peserta.md`). | PB-FR-20 |
| Q-PB-14 | **Posisi** apa saja di Master User yang termasuk **Manajemen**? Terjawab sebagian `[JPB2-14]`: ditentukan dari Master User (bukan Department / Division); **daftar posisi menyusul dari user**. Group Akses dihapus `input/Invoice & Pengajuan/2026-11-04-role-permission/`; sementara memakai jabatan **Direktur** — disetujui user sebagai data sementara `input/Invoice & Pengajuan/2026-11-04-jawaban-role-permission/`. 05-11-2026 `input/Invoice & Pengajuan/2026-11-05-master-role-override/`: Division dan Jabatan diganti **Role** dari Master Role, jadi Manajemen = role tertentu; sementara role **Direktur** (`fr-nfr.md` Q-37). | PB-FR-19 |

### 8.2 Sudah terjawab (04-11-2026, `[JPB-n]`, `[JPB2-n]`)

| ID | Jawaban |
|---|---|
| Q-PB-01 | Tim program = Sales (quotation), Trainer (Penjualan Program), Manajemen; tidak ada field PIC terpisah. Dibuatkan **Matrix Akses Menu** (`fr-nfr.md` FR-54 – FR-58). |
| Q-PB-02 | Pencairan oleh **Finance**, **menyusul**; sekarang hanya modul pengajuan. |
| Q-PB-03 | Kategori **Fixed Cost / Variable Cost**; approval **1 level** — sementara. |
| Q-PB-04 | Budget dari **Penjualan Program Final** (target peserta); Price/Unit boleh berbeda asal budget cukup (rincian Q-PB-15). |
| Q-PB-05 | **PO tidak ada**; satu tombol **Add Pengajuan**, jenis Kasbon / Direct Payment dipilih di form. |
| Q-PB-06 | Pelaporan realisasi **menyusul**; cakupan pengajuan + approval. |
| Q-PB-07 | Hanya **user terkait** yang membuka; **Admin** membuka semua. |
| Q-PB-08 | Format nomor **sementara**: `LMI/KS/MM/yy-zzz`, `LMI/DP/MM/yy-zzz` (`LMI/OB/…` tidak dipakai lagi `[OBM]`). |
| Q-PB-09 | Jurnal **menyusul**. |
| Q-PB-10 | Overbudget **boleh** menambah item baru; sejak 01-12-2026 lewat **+ Item di luar costing** di form Add Pengajuan `[OBM]`. |
| Q-PB-13 | **Setuju** `[JPB2-13]`: field Akun login di Master Trainer (`fr-nfr.md` FR-59). |
| Q-PB-15 | **Per kategori** `[JPB2-15]`: total Fixed Cost dan total Variable Cost. |
| Q-PB-16 | Hanya quotation **Deal** `[JPB2-16]`. |

---

## 9. Riwayat Perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 04-11-2026 | Penyusunan awal dari `input/Invoice & Pengajuan/2026-11-04-pengajuan-biaya-as-is/`: SPK → Penjualan Program Final, budget = costing, PIC Program (PJ-FR-26), Kasbon / Direct Payment / Overbudget, Approval Manajemen, Pencairan Keuangan. Q-PB-01 – Q-PB-12. |
| draf 2 | 04-11-2026 | `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/` (`[JPB-n]`): **tim program** (Sales quotation, Trainer, Manajemen) menggantikan field PIC — PJ-FR-26 dibatalkan; **Matrix Akses Menu** (`fr-nfr.md` FR-54 – FR-58); **pencairan ditunda** — menu Pencairan, aktor Keuangan, status Dicairkan, kolom `cair_*`, UC-46 dihapus dari cakupan; **satu tombol Add Pengajuan** + pilih jenis di form; overbudget **item baru** (`id_overbudget_detail`, `id_penjualan_biaya` NULL); hak data user terkait / Admin semua; format nomor sementara; batas Closed menyusul. Q-PB-01 – Q-PB-10 terjawab; Q-PB-11 dijawab analis (perlu konfirmasi IT); Q-PB-13 – Q-PB-16 baru. Mockup draf 14a. |
| draf 3 | 04-11-2026 | `input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya-2/` (`[JPB2-n]`): batas budget **per kategori** (bagian 1, UC-43, PB-FR-06 – PB-FR-08, PB-NFR-01); tim Sales hanya quotation **Deal** (PB-FR-19); akun login trainer disetujui (`fr-nfr.md` FR-59); Manajemen dari posisi Master User, daftar menyusul (Q-PB-14); **Superadmin** (developer, group id 1) dan **Admin** (user Labmania, menu dapat dibatasi) — keduanya melihat semua data (aktor, PB-FR-02, PB-FR-04, PB-FR-20, PB-NFR-05). Q-PB-13, -15, -16 terjawab. Mockup draf 14b. |
| draf 3a | 04-11-2026 | `input/Invoice & Pengajuan/2026-11-04-role-permission/`: rujukan **Matrix Akses Menu** → **Role & Permission** (role = Division + Jabatan); Manajemen sementara = jabatan Direktur (Q-PB-14 masih menunggu). Draf 3: `input/backup/fr-nfr-pengajuan-biaya_sebelum-role-permission_04-11-2026.md`. |
| draf 3b | 04-11-2026 | `input/Invoice & Pengajuan/2026-11-04-jawaban-role-permission/`: Manajemen = jabatan Direktur disetujui sebagai data sementara (Q-PB-14 tetap menunggu daftar posisi). Draf 3a: `input/backup/fr-nfr-pengajuan-biaya_sebelum-superadmin-bawaan_04-11-2026.md`. |
| draf 3c | 04-11-2026 | `input/Invoice & Pengajuan/2026-11-04-manage-peserta/`: status **Closed** kini ada lewat **Close Program** (Manage Peserta) — PB-FR-20 menolak pengajuan baru untuk program Closed; Q-PB-12 sebagian terjawab. Draf 3b: `input/backup/fr-nfr-pengajuan-biaya_sebelum-manage-peserta_04-11-2026.md`. |
| draf 4 | 05-11-2026 | `input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/`: menu Pengajuan Biaya dibagi tab **Ajukan Biaya** / **Sudah Diajukan** (PB-FR-21); progres **Waiting Approval → Waiting Payment → Paid** (PB-FR-22, bagian 6); **Tandai Paid** sementara (PB-FR-23, Q-PB-17); nomor per jenis (KS / DP) ditegaskan. ERD: `pengajuan_biaya.status` + `paid`, kolom `paid_by`, `paid_date`, `paid_keterangan`. Draf 3c: `input/backup/fr-nfr-pengajuan-biaya_sebelum-tab-progress_05-11-2026.md`. |
| draf 4a | 05-11-2026 | `input/Invoice & Pengajuan/2026-11-05-master-role-override/`: hak akses memakai Role dari **Master Role** + **Override Permission** (bagian 1); Manajemen = **role** Direktur (sebelumnya jabatan Direktur; bagian 2, Q-PB-14). Draf 4: `input/backup/fr-nfr-pengajuan-biaya_sebelum-master-role_05-11-2026.md`. |
| draf 4b | 30-11-2026 | `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/` (`[PPB]`): **Print Pengajuan** untuk pengajuan Waiting Payment / Paid (PB-FR-24, PB-NFR-09, UC-78, Q-PB-18), berisi budget, aktual, nominal pengajuan, dan sisa per item dan per kategori. Tanpa perubahan ERD. Mockup `ui-mockup/produk/` dan `ui-mockup/produk-to-be/` (aksi Print Pengajuan). Draf 4a: `input/backup/fr-nfr-pengajuan-biaya_sebelum-print-pengajuan_30-11-2026.md`. |
| draf 4c | 30-11-2026 | `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-sebelum-payment/` (`[PPB2]`): PB-FR-24 ditegaskan sebagai tindakan sementara sambil menunggu menu payment; syarat cukup sudah di-approve; dokumen cetak tanpa data pembayaran dan kolom Finance kosong. Mockup: stepper progres diperkecil. Draf 4b: `input/backup/fr-nfr-pengajuan-biaya_sebelum-print-tanpa-paid_30-11-2026.md`. |
| draf 4d | 30-11-2026 | `input/Invoice & Pengajuan/2026-11-30-format-print-pengajuan/` (`[PPB3]`): PB-FR-24 format cetak mengikuti `input/Contoh print out.pdf` (judul, data dua kolom, List Item dengan Estimasi / Total Budget / Pengajuan / Sisa Qty / Sisa Budget, Mengajukan / Mengetahui / Mengetahui, Tgl Approve, Printed by); **lampiran pengajuan ikut dicetak** di halaman berikutnya (PB-NFR-09); Q-PB-18 ditambah (e), (f). Draf 4c: `input/backup/fr-nfr-pengajuan-biaya_sebelum-format-contoh-print_30-11-2026.md`. |
| draf 4e | 30-11-2026 | `input/Invoice & Pengajuan/2026-11-30-jawaban-print-pengajuan/` (`[PPB4]`): PB-FR-24 lampiran yang dicetak hanya unggahan pengaju (bukan dari SO / quotation); tanda tangan apa adanya dulu. Q-PB-18 (e) terjawab, (f) terjawab sementara. Draf 4d: `input/backup/fr-nfr-pengajuan-biaya_sebelum-jawaban-print_30-11-2026.md`. |
| draf 5d | 10-12-2026 | `input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/` (`[PLK]`): PB-FR-20 — Close Program ditolak bila masih ada pengajuan Waiting Approval / Waiting Payment atau kasbon tanpa Expense Report Selesai (aturan di Manage Peserta MP-FR-03). |
| draf 5e | 22-12-2026 | `input/Master - Buat Program/2026-12-22-lokasi-jam-target-per-program/` `[LTP]`: budget item biaya Master Program memakai target dan durasi Master Program-nya (bagian rumus budget). |
| draf 5f | 30-12-2026 | `input/Master - Buat Program/2026-12-30-alasan-gratis-teks-pengaju-tercatat/` `[ATP]`: tim program = semua user tercatat di Penjualan Program dan quotation: Sales quotation selain Batal (bukan hanya Deal), Trainer dan Asisten setiap Master Program, pembuat Penjualan Program, ditambah Manajemen (PB-FR-19, PB-FR-02, istilah, UC-43). |
| draf 5g | 30-12-2026 | `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]`: tim program disahkan BA: pembuat Penjualan Program termasuk, Manajemen tetap, hak Role & Permission tetap perlu (PB-FR-19). |
| draf 5c | 02-12-2026 | `input/Invoice & Pengajuan/2026-12-02-item-luar-costing-input-ulang/` (`[ILU]`): item di luar costing tidak dapat dipilih lagi, diinput ulang (PB-FR-13); kolom rancangan `id_item_luar` dihapus (bagian 7). Draf 5b: `input/backup/fr-nfr-pengajuan-biaya-to-be_sebelum-item-luar-input-ulang_02-12-2026.md`. |
| draf 5b | 02-12-2026 | `input/Invoice & Pengajuan/2026-12-02-pengajuan-biaya-to-be-saja/`: dokumen dipindah ke `docs-to-be/` (to be saja); `docs/fr-nfr-pengajuan-biaya.md`, `docs/diagrams/bpmn-to-be.drawio`, dan `docs/workbook.xlsx` dikembalikan ke as is (draf 4e). Riwayat Overbudget di Monitoring Budget diberi filter status (MB-FR-09). |
| draf 5a | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/` (`[SOL]`): Terpakai tanpa overbudget menunggu (bagian 1, PB-FR-13); lebih expense dibedakan dari overbudget (bagian 1). Draf 5: `input/backup/fr-nfr-pengajuan-biaya_draf5_01-12-2026.md`. |
| draf 5 | 01-12-2026 | `input/Invoice & Pengajuan/2026-12-01-overbudget-menyatu-pengajuan/` (`[OBM]`): overbudget **menyatu dengan Add Pengajuan** (melebihi sisa kategori / item di luar costing, penanda Overbudget, alasan wajib), approval sekali, budget bertambah setelah disetujui; Add Overbudget, nomor `LMI/OB`, tab Overbudget, UC-44, dan tabel `pengajuan_overbudget*` dihapus. Bagian 1, PB-FR-04, 06 – 08, 12 – 15, 17, 18, 20, PB-NFR-01, 02, 04, status, data. Draf 4e: `input/backup/fr-nfr-pengajuan-biaya_sebelum-overbudget-menyatu_01-12-2026.md`. |
