# Kebutuhan Fungsional & Non-Fungsional — Modul Invoice Labmania · TO BE

- **Versi:** **TO BE** draf 1i, 30-12-2026 (quotation gratis tanpa invoice `[QGR]`); draf 1h, 30-12-2026 (program gratis tanpa invoice `[PGR]`); draf 1g — 21-12-2026 (Export Coretax dibatalkan `[BHL]`); draf 1e — 16-12-2026 (nomor dan isi cetak ikut Finance `[JFN]`); draf 1d — 16-12-2026 (berangkat dari as is draf 2j, `docs/fr-nfr-invoice.md`)
- **Sumber:** `input/Invoice & Pengajuan/2026-11-03-invoice-tanpa-nomor-po/` (Nomor PO dihapus, Nomor Faktur per invoice, COA Penjualan tetap); `input/Invoice & Pengajuan/2026-11-03-b2b-per-peserta-pecah-otomatis/` (B2B per peserta dipecah otomatis, nomor invoice berbeda per peserta); `input/Master - Buat Program/2026-11-02-format-penomoran-penawaran-invoice/` (format nomor Invoice `LMI/INV/MM/yy-zzz`); `input/Invoice & Pengajuan/2026-10-30-print-invoice/` (Print Invoice, template usulan); `input/Invoice & Pengajuan/2026-10-30-tanpa-report-invoice/` (menu report ditunda); `input/Invoice & Pengajuan/2026-10-30-add-invoice-halaman-penuh/` (Add Invoice halaman penuh); `input/Invoice & Pengajuan/2026-10-30-tab-invoiced-filter-jenis/` (status Uninvoiced/Invoiced, tab Invoiced, filter Public/B2B); `input/Invoice & Pengajuan/2026-10-30-invoice-b2b-ikut-skema/` (invoice B2B mengikuti skema quotation); `input/Invoice & Pengajuan/2026-10-30-invoice-per-quotation-tab/` (satu quotation Deal = satu invoice, tab Public/B2B, kolom nomor program); `input/Invoice & Pengajuan/2026-10-30-invoice-consulting/` (`input/Invoice & Pengajuan/Invoice Consulting.xlsx`, `input/Invoice & Pengajuan/Invoice Consulting.html`); keputusan hulu dari modul Quotation: `input/Master - Buat Program/2026-10-25-quotation-so-persiapan-invoice/`, `input/Master - Buat Program/2026-10-30-b2b-quotation-allin-min10/`, `input/Master - Buat Program/2026-10-30-b2b-allin-diskon-konfirmasi/`
- **Status:** DRAF. Pertanyaan terbuka ada di bagian 8.
- **Modul terkait:** hulu Quotation (`docs/fr-nfr-quotation.md`); Master Company (`docs/fr-nfr.md` FR-30, FR-31); Activity Log (`docs/fr-nfr-activity-log.md`)
- **Mockup:** `ui-mockup/produk-to-be/Labmania.html`, modul **Invoice**
- **Draf sebelumnya:** `input/backup/fr-nfr-invoice_draf2h_03-11-2026.md`
- **ERD:** belum digambar. Menunggu Q-IVC-01 (tabel baru atau tabel `tr_invoice_*` yang sudah ada). Usulan tabel ada di bagian 7.

Penomoran memakai awalan **IVC-**. Awalan `INV-` sudah dipakai sebagai penanda sumber `[INV-1]` di spec Quotation.

| Penanda | Arti |
|---|---|
| `[ICX-R n]` | `Invoice Consulting.xlsx` sheet **Requirements**, baris nomor n. (1) Progress tanpa DP. (2) Jenis PPN: WAPU, PKP, Kawasan Berikat. (3) 1 TOP = 1 invoice. (5) Tidak ada deposit/proforma. (7) Pembalikan uang muka PPN WAPU saat bukti setor diterima. (8) Non PKP tidak dipotong PPh 23. |
| `[ICX-C1]` | sheet Requirements, Catatan Konsep 1: jurnal dibebankan ke company depan |
| `[ICX-DEF]` | sheet **Definisi**: WAPU, Penjualan, DPP, PPN, Piutang |
| `[ICX-BP]` | sheet **Business Process**: tabel jurnal (WAPU, Terima FP WAPU, PKP, Kawasan Berikat) dan daftar report |
| `[ICX-K]` | sheet **Konsep**: field form Create Invoice, perhitungan, kolom jurnal |
| `[ICX-TC]` | sheet **Test Case**: simulasi angka WAPU, PKP, Kawasan Berikat |
| `[ICH]` | `Invoice Consulting.html`: daftar Uninvoiced/Invoiced, form Add Invoicing, kartu perhitungan, tabel jurnal, pilihan COA Penjualan |
| `[IPQ-n]` | `input/Invoice & Pengajuan/2026-10-30-invoice-per-quotation-tab/` — butir n: (1) satu quotation Deal = satu invoice, tidak digabung per program, (2) ~~tab Public / B2B~~ (digantikan `[TIF]`), (3) kolom nomor program di setiap item invoice |
| `[BSK]` | `input/Invoice & Pengajuan/2026-10-30-invoice-b2b-ikut-skema/` — invoice B2B mengikuti skema quotation: all-in ke company = 1 invoice; per peserta = quotation pecah = 1 invoice per peserta. Menggantikan `[BAD-2]` |
| `[PPO]` | `input/Invoice & Pengajuan/2026-11-03-b2b-per-peserta-pecah-otomatis/` — B2B per peserta dipecah otomatis di invoicing: satu kali Add Invoicing membuat satu invoice per peserta Deal, masing-masing dengan nomor invoice sendiri (tidak satu nomor bersama). Menggantikan usulan dropdown "Peserta yang ditagih" |
| `[TPO]` | `input/Invoice & Pengajuan/2026-11-03-invoice-tanpa-nomor-po/` — Nomor PO tidak ada di invoice (semua jenis); Nomor Faktur per invoice; COA Penjualan sementara tetap seperti rancangan |
| `[TIF]` | `input/Invoice & Pengajuan/2026-10-30-tab-invoiced-filter-jenis/` — status hanya Uninvoiced / Invoiced; tab Uninvoiced dan tab Invoiced; Public / B2B lewat filter |
| `[AHP]` | `input/Invoice & Pengajuan/2026-10-30-add-invoice-halaman-penuh/` — Add Invoice berupa halaman penuh, bukan pop up |
| `[TRI]` | `input/Invoice & Pengajuan/2026-10-30-tanpa-report-invoice/` — menu Report Jurnal Invoice dan Report Uninvoiced & Piutang ditunda |
| `[PRI]` | `input/Invoice & Pengajuan/2026-10-30-print-invoice/` — Print Invoice untuk invoice yang sudah dibuat; template dibuatkan analis |
| `[FPN]` | `input/Master - Buat Program/2026-11-02-format-penomoran-penawaran-invoice/` — format nomor Invoice `LMI/INV/MM/yy-zzz` (pola sama dengan Penawaran `LMI/PW/MM/yy-zzz`) |
| `[INV-1]` | Quotation = persiapan invoice; peserta sudah fix |
| `[B2B-5]` | B2B satu quotation; invoice dapat dipecah per peserta bila client minta |
| `[BAD-2]` | ~~pecah invoice B2B: per peserta = (all-in − diskon) ÷ peserta (sementara)~~, digantikan `[BSK]` |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[R16-n]` | permintaan BA 16-12-2026, `input/Invoice & Pengajuan/2026-12-16-request-print-invoice-ppn/` butir n: (4) SO tidak dapat Siap invoice bila NPWP / data tagihan belum lengkap, dengan peringatan; (5) nomor invoice diisi manual: `LMI/INV/` dari sistem, Finance isi bulan, tahun, nomor; (6) export invoice kompatibel Coretax untuk faktur pajak; (7) Nomor Faktur tidak wajib; (8) format cetak invoice menyusul; (9) Print Kwitansi bersama cetak invoice, format menyusul; (10) Perlakuan PPN (PKP, WAPU, Non PKP, Kawasan Berikat) di Master Company dan Master Peserta mengikat jurnal dan invoicing |
| `[JR16-n]` | jawaban BA 16-12-2026, `input/Invoice & Pengajuan/2026-12-16-jawaban-request-print-invoice-ppn/`: (1) isi pemeriksaan data tagihan cukup; (2) perhitungan/jurnal per perlakuan PPN menunggu Excel BA; (3) Coretax ditunda; (4) nomor kwitansi mengikuti nomor invoice, kode KW |
| `[JFN-n]` | jawaban BA 16-12-2026, `input/Invoice & Pengajuan/2026-12-16-jawaban-format-nomor-finance/`: (1) nomor ikut Finance Labmania: invoice `LM-I/AM/INV/MM/yy-zzz`, kuitansi seri sendiri `LM-I/AM/PAL/MM/yy-zzz`; (2) No PO/SPK = nomor Sales Order; (3) Jatuh Tempo = Tanggal Invoice; (4) Non Pajak memakai rekening BCA a.n. pribadi sesuai template |
| `[BHL]` | keputusan BA 21-12-2026, `input/Invoice & Pengajuan/2026-12-21-batal-export-coretax/`: Export Coretax dibatalkan (bukan ditunda lagi) |
| `[FIK]` | `input/Invoice & Pengajuan/2026-12-16-format-invoice-kuitansi/`: format cetak Invoice dan Kuitansi Berpajak / Non Pajak dari Finance (`input/Invoice & Pengajuan/Contoh Berkas Invoice dan Kuitansi Finance/`) |
| `[KPN-n]` | keputusan BA 16-12-2026, `input/Invoice & Pengajuan/2026-12-16-keputusan-pph23-nonpkp-nilai-total-item/`: (1) tanpa PPh 23, Non PKP tidak dipakai dulu; (2) kalimat Nilai Total usulan; (3) Item tanpa jenis ganda; (4) alur faktur sesuai usulan |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

### Perubahan TO BE terhadap as is

| # | Perubahan | Butir FR |
|---|---|---|
| 1 | **Perlakuan PPN** bertambah **Non PKP**: PKP, WAPU, Non PKP, Kawasan Berikat; diisi di Master Company dan Master Peserta (peserta di bawah company mengikuti company). Quotation Personal memakai perlakuan peserta pemesan (peserta pertama quotation). Non PKP: PPN dipungut, perhitungan dan jurnal sama dengan PKP; identitas pembeli di faktur boleh NIK `[R16-10]` `[USULAN]`. | IVC-FR-04, IVC-FR-08, IVC-FR-10 |
| 2 | **Data tagihan wajib** diperiksa saat SO **Siap dibuatkan invoice** dan saat Add Invoicing `[R16-4]`. | IVC-FR-04 (+ `fr-nfr-sales-order.md` SO-FR-07) |
| 3 | **Nomor Invoice manual**: `LMI/INV/` dari sistem, Finance mengisi bulan, tahun, nomor urut `[R16-5]`. | IVC-FR-05, IVC-NFR-03 |
| 4 | **Nomor Faktur tidak wajib**; diisi kemudian lewat aksi **Isi Nomor Faktur** `[R16-7]`. | IVC-FR-05, IVC-FR-11, IVC-FR-17 |
| 5 | ~~**Export Coretax** (file impor Faktur Pajak Keluaran) `[R16-6]`~~ **dibatalkan** 21-12-2026 `[BHL]`. | ~~IVC-FR-16~~ |
| 6 | **Print Kwitansi** di samping Print Invoice; format menyusul `[R16-9]`. Format cetak invoice klien menyusul `[R16-8]`. | IVC-FR-15, IVC-FR-18 |

---

## 1. Ringkasan Kebutuhan

Quotation yang sudah **Deal** adalah persiapan invoice `[INV-1]`, lalu dibuatkan **Invoice**. Perhitungan,
perlakuan PPN, dan jurnalnya mengikuti konsep Invoicing modul konsultasi `[ICX-K]`, `[ICH]`. Hulunya diganti
dengan Quotation Labmania:

| Konsep di file acuan (konsultasi) | Di Labmania |
|---|---|
| SPK | **Quotation Deal** `[INV-1]` |
| Term of Payment (TOP) dari plan tagih; 1 TOP = 1 invoice `[ICX-R 3]` | **Satu quotation Deal = satu invoice** `[IPQ-1]`, tanpa termin `[USULAN]` (Quotation tidak punya pilihan pembayaran, `input/Master - Buat Program/2026-10-29-tanpa-pilihan-pembayaran/`). Quotation Deal dalam satu Penjualan Program **tidak digabung**: 1 quotation Deal → 1 invoice, 10 quotation Deal → 10 invoice `[IPQ-1]`. **B2B mengikuti skema quotation** `[BSK]`: all-in ke company = 1 invoice; per peserta = quotation pecah per peserta = 1 invoice per peserta Deal, dipecah **otomatis** dengan nomor invoice berbeda per peserta `[PPO]` |
| Project / No. SPK di daftar | **No. Program** (nomor Penjualan Program `PJP-`/`PJB-`) di setiap item invoice `[IPQ-3]`; daftar dipisah tab **Uninvoiced** / **Invoiced**, dengan Public / B2B lewat filter jenis `[TIF]` |
| Kepada, Alamat, Ditujukan dari SPK | Kepada, Alamat, u.p. dari quotation |
| Perlakuan PPN dari master customer | Field baru **Perlakuan PPN** di Master Company `[USULAN]`. Personal = PKP `[USULAN]` |
| Company depan (STM/VUCA) untuk pembebanan jurnal `[ICX-C1]` | Satu company: **PT LabMania Indonesia Jaya (LMI)** `[USULAN]` |
| COA Penjualan: Konsultasi, In House Training, Public Training & Seminar, HSE Pengujian `[ICH]` | Default **Penjualan Public Training & Seminar** untuk Public, **Penjualan In House Training** untuk B2B; dapat diganti `[USULAN]` |

```
Penjualan Program (No. Program PJP-/PJB-)
   ├─ Quotation Deal 1 ──► Invoice 1
   ├─ Quotation Deal 2 ──► Invoice 2        (tidak digabung, [IPQ-1])
   └─ Quotation Deal n ──► Invoice n

Quotation Deal ──► Uninvoiced ──Add Invoicing (Save)──► Invoiced ──(WAPU) Terima Bukti Setor──► Invoiced · PPN WAPU disetor
                      │
                      └─ B2B skema per peserta [BSK], [PPO]: sekali Save dipecah otomatis, tiap peserta Deal 1 invoice
                         dengan nomor invoice sendiri; quotation langsung Invoiced
                         (B2B all-in ke company: 1 invoice)
```

Perhitungan `[ICX-DEF]`, `[ICX-K]`:

| Baris | Rumus | Contoh `[ICX-TC]` (WAPU) |
|---|---|---|
| Penjualan | nilai unit tagih (bagian 4.3) | 291.000.000 |
| DPP | Penjualan × 11/12 | 266.750.000 |
| PPN | DPP × 12% | 32.010.000 |
| Total Tagihan | Penjualan + PPN | 323.010.000 |

Piutang dan jurnal per perlakuan PPN `[ICX-DEF]`, `[ICX-BP]`, `[ICH]`:

| Perlakuan | Piutang | Jurnal (Debit / Credit) |
|---|---|---|
| **PKP** | Penjualan + PPN | D Piutang Dagang Usaha = Total Tagihan · K Hutang PPN DN = PPN · K Penjualan = Penjualan |
| **WAPU** (biasanya BUMN; PPN disetor sendiri oleh customer) | Penjualan | D Uang Muka PPN WAPU = PPN · D Piutang Dagang Usaha = Penjualan · K Hutang PPN WAPU = PPN · K Penjualan = Penjualan |
| **Kawasan Berikat** (tidak bayar PPN) | Penjualan | D Piutang Dagang Usaha = Penjualan · K Penjualan = Penjualan |
| WAPU, saat **Terima Bukti Setor** `[ICX-R 7]` | — | D Hutang PPN WAPU = PPN · K Uang Muka PPN WAPU = PPN |

---

## 2. Aktor

| Aktor | Peran | Sumber |
|---|---|---|
| Finance / Keuangan | Membuat invoice, memilih COA Penjualan, mencatat bukti setor PPN WAPU | `[ICH]` (menu Finance) + `[USULAN]` (aktor Labmania belum ditetapkan, Q-IVC-13) |
| Manajemen | Melihat daftar | `[USULAN]` |

---

## 3. Tabel Use Case

| Kode | Use case | Aktor | Prasyarat | Alur singkat | Hasil |
|---|---|---|---|---|---|
| UC-40 | Membuat Invoice | Finance | Quotation Deal dengan unit tagih yang belum ditagih | Pilih quotation Uninvoiced, Add Invoicing (cara tagih otomatis dari skema quotation). Isi Tanggal dan Nomor Faktur (B2B per peserta: Nomor Faktur per invoice). Tidak ada Nomor PO `[TPO]`. Cek perhitungan, pilih COA Penjualan, Save | Invoice tersimpan dengan nomor dan jurnal yang balance. B2B per peserta: sistem membuat satu invoice per peserta Deal sekaligus, masing-masing bernomor sendiri `[PPO]`. Quotation menjadi Invoiced |
| UC-41 | Mencatat Bukti Setor PPN WAPU | Finance | Invoice WAPU yang bukti setornya belum dicatat | Pilih invoice, isi tanggal (dan nomor) bukti setor, Simpan | Jurnal pembalikan Uang Muka PPN WAPU tersimpan |
| ~~UC-42~~ | ~~Melihat Report Invoice~~ — **ditunda** `[TRI]` (IVC-FR-14) | | | | |
| UC-88 | Mengisi Nomor Faktur Invoice `[R16-7]` | Finance | Invoice ber-PPN, faktur sudah terbit di Coretax | Gear invoice › Isi / Ubah Nomor Faktur, isi nomor (unik) dan tanggal faktur | Nomor faktur tersimpan; Activity Log | IVC-FR-17 |
| ~~UC-89~~ | ~~Mengekspor Faktur ke Coretax `[R16-6]`~~ **Dibatalkan** 21-12-2026 `[BHL]`; nomor tidak dipakai ulang. | — | — | — | — | — |
| UC-90 | Mencetak Invoice dan Kuitansi `[FIK]` | Finance | Invoice sudah dibuat | Print Invoice / Print Kuitansi dari gear tab Invoiced atau Lihat Invoice | Dokumen format Finance (Berpajak / Non Pajak); Activity Log | IVC-FR-15, IVC-FR-18 |

Kode UC melanjutkan UC-38/UC-39 (Activity Log). UC-40 – UC-42 belum masuk `docs/workbook.xlsx`; UC-88 – UC-90 (to be 16-12-2026) sudah di `docs-to-be/workbook.xlsx`.

---

## 4. Kebutuhan Fungsional (FR)

### 4.1 Daftar

| ID | Kebutuhan | Sumber |
|---|---|---|
| IVC-FR-01 | Menu: modul **Invoice** dengan menu **Invoicing** saja `[ICH]`. Menu **Report Jurnal Invoice** dan **Report Uninvoiced & Piutang** **belum dibuat (ditunda)** `[TRI]`, IVC-FR-14. Report Actual Tagih (forecast TOP) **tidak dibuat** karena tidak ada termin `[USULAN]`. | `[ICH]`, `[TRI]` + `[USULAN]` |
| IVC-FR-02 | **Daftar Invoicing** dipisah dalam dua tab menurut status `[TIF]`, dengan jumlah baris di label tab. **Status hanya Uninvoiced dan Invoiced** `[TIF]`. **Tab Uninvoiced**: satu baris per **quotation Deal** yang masih punya peserta Deal belum ditagih; beberapa quotation Deal dalam satu program tampil sebagai baris terpisah `[IPQ-1]`. Kolom: No, **No. Program** (jenis, nomor Penjualan Program, tanggal acara) `[IPQ-3]`, **No. Quotation**, **Customer** (Kepada, tag Company/Personal, perlakuan PPN), **Program** (judul paket, lokasi; pengganti Project), **Sales**, **Cara tagih** (1 invoice, atau "Per peserta · m invoice" `[PPO]`), **Nilai quotation**, **Status**, **Action**. **Tab Invoiced** (khusus yang sudah terinvoice) `[TIF]`: **satu baris per invoice** `[USULAN]`. Kolom: No, **No. Program**, **No. Invoice** (tanggal), **No. Quotation**, **Customer** (+ nama peserta untuk invoice per peserta), **No. Faktur** (Nomor PO tidak ada `[TPO]`), **Perlakuan PPN** (+ status bukti setor untuk WAPU), **Total Tagihan** (+ piutang), **Status**, **Action**. Filter di kedua tab: **Jenis program** (Public & B2B / Program Public / Program B2B) `[TIF]`, **Program** (nomor program) `[USULAN]`, **Tahun**, pencarian (juga nomor program, nomor invoice, faktur); tombol **Excel** `[ICH]`. Kolom Company (STM/VUCA) dan Project Leader **tidak dipakai** `[USULAN]`. | `[TIF]`, `[IPQ-1]`, `[IPQ-3]`, `[ICH]` + `[USULAN]` (pemetaan kolom, satu baris per invoice di tab Invoiced, filter program) |
| IVC-FR-03 | **To be** `[R16-7]` `[R16-9]`: tab Invoiced juga punya aksi **Print Kwitansi** (IVC-FR-18) dan **Isi Nomor Faktur** / **Ubah Nomor Faktur** (IVC-FR-17, invoice ber-PPN yang belum Batal dan programnya belum Close). Di atas daftar ada tombol **Export Coretax** (IVC-FR-16). Kolom PPN menandai invoice ber-PPN yang **Nomor faktur belum diisi**. *Teks as is:* **Action**: tab Uninvoiced, **Add Invoicing**. Tab Invoiced, **Lihat Invoice** dan **Terima Bukti Setor WAPU** (invoice WAPU yang belum dicatat). "View Plan Tagih" di acuan tidak dipakai karena tidak ada plan tagih `[USULAN]`. Dari daftar Quotation, quotation Deal yang belum ditagih juga punya aksi **Buat Invoice** `[USULAN]`. | `[ICH]` + `[USULAN]` |

### 4.2 Form Add Invoicing

**Add Invoicing dibuka sebagai halaman penuh**, bukan pop up `[AHP]`, seperti halaman Add Invoicing di `[ICH]`. Breadcrumb: Invoice / Invoicing / Add Invoicing; menu Invoicing tetap aktif. Isinya dibagi menjadi bagian bernomor menurut urutan kerja `[USULAN]`: **1 Data Invoice** (IVC-FR-04, IVC-FR-05), **2 Cara Tagih** (B2B saja, IVC-FR-06), **3 Rincian Tagihan** (IVC-FR-07), **4 Perhitungan Invoice** (IVC-FR-08), **5 Jurnal** (IVC-FR-10). Tombol **Back** dan **Save** di bawah, tetap terlihat saat halaman digulir `[USULAN]`. Dibuka dari daftar Invoicing (tab Uninvoiced) atau dari aksi Buat Invoice di Quotation; Back/Save kembali ke halaman asal `[USULAN]`.

| ID | Kebutuhan | Sumber |
|---|---|---|
| IVC-FR-04 | **To be 16-12-2026 (2)** `input/Invoice & Pengajuan/2026-12-16-keputusan-pph23-nonpkp-nilai-total-item/` `[KPN-1]`: **Non PKP tidak dipakai dulu**; Perlakuan PPN = PKP, WAPU, Kawasan Berikat. Personal ber-PPN: NPWP **atau NIK**. Teks Non PKP di bawah tidak berlaku. **To be** `[R16-4]` `[R16-10]`: **Perlakuan PPN** dari Master Company (quotation ke company) atau dari Master Peserta peserta pemesan (quotation Personal; peserta di bawah company mengikuti company); pilihan **PKP, WAPU, Non PKP, Kawasan Berikat**; quotation tanpa PPN = Tanpa PPN. **Data tagihan wajib** sebelum form dibuka (sama dengan SO-FR-07): Company: Alamat, dan bila quotation ber-PPN **NPWP** (15/16 digit) dan **Perlakuan PPN**; Personal: Alamat, dan bila ber-PPN **NPWP**, atau **NIK** untuk perlakuan Non PKP (faktur Coretax menerima NIK pembeli); isi pemeriksaan dikonfirmasi BA `[JR16-1]`. Bila kurang tampil popup **Data tagihan belum lengkap** berisi daftar yang kurang dan tombol **Lengkapi di Master Company / Master Peserta**. *Teks as is:* Di atas form tampil **No. Program** (nomor Penjualan Program dan jenisnya), judul paket, dan nomor quotation `[IPQ-3]`. **Header kiri** (hanya tampil, tidak dapat diubah): **Kepada** (nama Company, atau peserta pertama untuk Personal), **Alamat**, **Ditujukan** (u.p. quotation; untuk Personal: nama peserta), **Perlakuan PPN** (dari Master Company; Personal = PKP) `[ICX-K]`, `[ICH]`. **To be 30-11-2026** `input/Master - Buat Program/2026-11-30-keputusan-request-labmania/`: Company dapat dibuat dari quotation dengan isian minimal, jadi Add Invoicing untuk quotation ke Company **ditolak** bila Company belum punya **NPWP** atau **Perlakuan PPN**, dengan pesan dan tautan ke Edit Company (`docs-to-be/fr-nfr.md` FR-31). | `[ICX-K]`, `[ICH]` + `[USULAN]` (Personal) |
| IVC-FR-05 | **16-12-2026 (3)** `[JFN-1]`: awalan menjadi **`LM-I/AM/INV/`** mengikuti Finance Labmania (menggantikan `LMI/INV/` di teks di bawah), contoh `LM-I/AM/INV/12/26-001`; berlaku untuk invoice Berpajak dan Non Pajak `[USULAN]`. Format Penawaran dan dokumen lain tetap `LMI/...`. **To be** `[R16-5]` `[R16-7]`: **Nomor Invoice diisi manual**: awalan `LMI/INV/` dari sistem (tidak dapat diubah), Finance mengisi **bulan (MM, 01 – 12)**, **tahun (yy, 2 digit)**, dan **nomor urut** (angka, dicetak minimal 3 digit). Terisi saran: bulan-tahun dari Tanggal Invoice dan nomor = nomor terbesar bulan-tahun itu + 1 (saran ikut berubah saat Tanggal Invoice diganti selama Finance belum mengubah nomor). Nomor tidak boleh sama dengan invoice lain. **Nomor Faktur tidak wajib** (opsional) `[R16-7]`. *Teks as is:* **Header kanan**: **Tanggal Invoice** (pilih tanggal, default hari ini) `[ICX-K]`; **Nomor Invoice** otomatis oleh sistem `[ICX-K]`, berformat **`LMI/INV/MM/yy-zzz`** `[FPN]` — `LMI` kode PT LabMania Indonesia Jaya, `INV` kode Invoice, `MM` bulan 2 digit, `yy` 2 digit terakhir tahun, `zzz` nomor urut 3 digit (contoh `LMI/INV/11/26-001`); `MM/yy` dari Tanggal Invoice, urutan di-reset tiap bulan dan terpisah dari urutan Penawaran `[USULAN]` (Q-IVC-04); **tidak ada Nomor PO** (di acuan wajib `[ICX-K]`, untuk Labmania dihapus `[TPO]`); **Nomor Faktur** wajib `[ICX-K]` (tidak tampil bila quotation tanpa PPN `[USULAN]`, Q-IVC-07). | `[ICX-K]`, `[FPN]`, `[TPO]` + `[USULAN]` |
| IVC-FR-06 | **Cara tagih** tidak dipilih di form, tetapi **mengikuti quotation** `[BSK]`. **B2B skema All-in 1 company**: **satu invoice** untuk seluruh peserta Deal. **B2B skema Per peserta**: quotation dianggap pecah per peserta, jadi dibuat **satu invoice per peserta Deal**. Pemecahan dilakukan **otomatis** `[PPO]`: satu kali Add Invoicing → Save membuat semua invoice peserta Deal sekaligus; user **tidak memilih peserta** satu per satu. Setiap invoice mendapat **Nomor Invoice sendiri** (berurutan); satu nomor invoice **tidak boleh** dipakai bersama oleh beberapa peserta `[PPO]`. Form menampilkan keterangan cara tagih dan tabel **daftar invoice yang akan dibuat**: No, Peserta, Nomor Invoice (pratinjau), Nominal, **Nomor Faktur** (diisi per invoice). **Nomor Faktur per invoice** `[TPO]`. **Tanggal Invoice** dan **COA Penjualan** diisi sekali dan berlaku untuk semua invoice hasil pecahan (COA Penjualan: sementara `[TPO]`; tanggal sama: `[USULAN]`). **Public selalu satu invoice per quotation** `[IPQ-1]`. | `[BSK]`, `[PPO]`, `[TPO]`, `[IPQ-1]` + `[USULAN]` (tanggal sama) |
| IVC-FR-07 | **Tabel rincian tagihan** (pengganti tabel Term of Payment `[ICH]`). Kolom: No, **Item** (judul paket dan nomor Penjualan Program), **Peserta** (jumlah dan nama), **Harga / peserta**, **Diskon**, **Nominal**. B2B per peserta: satu baris per peserta Deal (= satu invoice), dengan Nomor Invoice pratinjau di setiap baris `[PPO]`. Kartu perhitungan (IVC-FR-08) dan jurnal (IVC-FR-10) ditampilkan **per invoice** plus total gabungan `[USULAN]`. | `[ICH]`, `[PPO]` + `[USULAN]` |
| IVC-FR-08 | **16-12-2026 (2)** `[KPN-1]`: Non PKP tidak dipakai dulu. **To be** `[R16-10]`: Non PKP dihitung sama dengan PKP (DPP, PPN, Piutang = Total Tagihan) `[USULAN]`. *Teks as is:* **Kartu perhitungan** `[ICX-K]`, `[ICH]`: **Penjualan** (nilai unit tagih, IVC-FR-09); **DPP** = Penjualan × 11/12; **PPN** = DPP × 12%; **Biaya Lain-lain** (dari quotation, tanpa PPN `[USULAN]`, Q-IVC-09); **Total Tagihan** = Penjualan + PPN + Biaya Lain-lain; baris **Piutang** sesuai perlakuan PPN `[ICX-DEF]`. Setiap baris menampilkan rumusnya. Pembulatan ke rupiah di setiap tahap `[ICH]` (Q-IVC-08). Quotation **tanpa PPN**: DPP dan PPN = 0 `[USULAN]` (Q-IVC-07). | `[ICX-K]`, `[ICX-DEF]`, `[ICH]` + `[USULAN]` |
| IVC-FR-09 | **Nilai unit tagih (Penjualan)**: yang ditagih hanya **peserta Deal** hasil aksi Deal di Quotation (QTN-FR-11); peserta Batal tidak masuk invoice `[INV-1]`. Public dan B2B all-in = nilai quotation setelah diskon untuk **peserta Deal** (QTN-FR-08 / QTN-FR-20: subtotal − diskon, atau harga all-in − diskon). B2B per peserta = **harga − diskon per peserta** `[BSK]`. Biaya Lain-lain quotation per peserta dibagi rata, dan sisa pembulatan masuk ke invoice peserta **terakhir** agar jumlah semua invoice = nilai quotation `[USULAN]` (Q-IVC-09). | `[BSK]` + `[USULAN]` (Biaya Lain-lain) |
| IVC-FR-10 | **16-12-2026 (2)** `[KPN-1]`: Non PKP tidak dipakai dulu. **To be** `[R16-10]`: jurnal Non PKP sama dengan jurnal PKP `[USULAN]`. *Teks as is:* **Tabel jurnal** `[ICX-K]`, `[ICH]`: kolom Tanggal Jurnal (= Tanggal Invoice), Nama Company (LMI `[USULAN]`), **No. Program** `[IPQ-3]`, COA, Nama COA, Deskripsi, Debit, Credit; baris **Balancing** berisi jumlah debit dan jumlah credit, yang harus sama. Baris jurnal sesuai perlakuan PPN (tabel bagian 1); baris bernilai 0 tidak tampil `[ICH]`. **Deskripsi** = "Nama COA - No Invoice - No Quotation" (acuan: "- No SPK"), ditambah "- Kawasan Berikat" untuk perlakuan KB `[ICX-K]`, `[ICH]`. COA selain Penjualan bersifat tetap (*hard code*) `[ICX-K]`. **COA Penjualan** dipilih di baris jurnal (dropdown dengan pencarian) dan wajib diisi `[ICH]`. Defaultnya mengikuti jenis penjualan `[USULAN]`. Biaya Lain-lain dikreditkan ke COA Penjualan yang sama `[USULAN]` (Q-IVC-09). | `[ICX-K]`, `[ICH]` + `[USULAN]` |
| IVC-FR-11 | **To be** `[R16-5]` `[R16-7]`: Save memeriksa format dan keunikan Nomor Invoice manual (IVC-FR-05). **Nomor Faktur tidak wajib**; bila diisi tidak boleh sama dengan invoice lain. *Teks as is:* **Save**: memeriksa Nomor Faktur dan COA Penjualan (bila wajib), serta jurnal balance. B2B per peserta: Nomor Faktur setiap invoice wajib diisi `[TPO]` dan tidak boleh sama `[USULAN]`. Invoice tersimpan dengan status **Invoiced** dan jurnalnya ikut tersimpan; B2B per peserta menyimpan semua invoice pecahan sekaligus `[PPO]`. Quotation tidak dapat diubah lagi `[USULAN]`. **Back** kembali ke daftar tanpa menyimpan `[ICH]`. Setelah Save, halaman kembali ke daftar asal `[AHP]` + `[USULAN]`. | `[ICH]`, `[AHP]` + `[USULAN]` |

### 4.3 Setelah invoice dibuat

| ID | Kebutuhan | Sumber |
|---|---|---|
| IVC-FR-12 | **Terima Bukti Setor WAPU** `[ICX-R 7]`, `[ICX-BP]`: hanya untuk invoice WAPU. Isi Tanggal bukti setor (wajib) dan Nomor bukti setor (opsional) `[USULAN]`. Membentuk jurnal pembalikan **D Hutang PPN WAPU / K Uang Muka PPN WAPU** sebesar PPN invoice. Satu kali per invoice. | `[ICX-R 7]`, `[ICX-BP]` + `[USULAN]` (isian, tempat aksi) |
| IVC-FR-13 | **To be** `[R16-9]`: tombol **Print Kwitansi** di samping Print Invoice. *Teks as is:* **Lihat Invoice**: **No. Program** `[IPQ-3]`, header, rincian, perhitungan, jurnal invoice, dan jurnal bukti setor (bila ada). Tombol **Print Invoice** (IVC-FR-15). Belum ada aksi batal/revisi invoice (Q-IVC-11). | `[PRI]` + `[USULAN]` |
| IVC-FR-14 | **DITUNDA** `[TRI]`: catatan di bawah ini disimpan sebagai rancangan, belum dibangun. **Report** `[ICX-BP]`. Setiap baris report memuat **No. Program** dan dapat dicari dengannya `[IPQ-3]`. **Report Jurnal Invoice**: semua jurnal invoice dan bukti setor yang sudah diposting, saring periode, perlakuan PPN, dan COA, dengan total debit/credit. **Report Uninvoiced & Piutang**: (a) quotation Deal atau peserta yang belum ditagih, beserta nilainya; (b) invoice yang sudah menjadi piutang, beserta nilai piutangnya. Pelunasan belum termasuk (modul penerimaan belum dibahas, Q-IVC-12). | `[ICX-BP]`, `[TRI]` + `[USULAN]` |
| IVC-FR-15 | **To be 23-12-2026** (permintaan user proyek lewat sesi Claude Code, menggantikan `[KPN-1]` bagian cetak PPh): **PPh 23 2% dicetak hanya sebagai informasi** di format Berpajak = 2% × Penjualan (sesudah diskon), untuk Company dengan PKP / WAPU / Kawasan Berikat; Personal dan Non PKP tidak. Jumlah Dibayar, piutang, dan jurnal tidak berubah. **16-12-2026 (3)** `[JFN-2]` `[JFN-3]` `[JFN-4]`: dikonfirmasi BA: No PO/SPK = nomor Sales Order, Jatuh Tempo = Tanggal Invoice, Non Pajak memakai rekening BCA a.n. pribadi sesuai template (tanda `[USULAN]` pada ketiganya di bawah tidak berlaku). **16-12-2026 (2)** `[KPN-1]`: **PPh 23 tidak dicetak** (baris dan kalimat potong PPh 23 dihapus); Jumlah Dibayar = Total, dikurangi PPN bila WAPU / Kawasan Berikat. Ringkasan Non Pajak tanpa baris PPh. Teks PPh 23 di bawah tidak berlaku. **To be 16-12-2026** `input/Invoice & Pengajuan/2026-12-16-format-invoice-kuitansi/` `[FIK]`: cetak mengikuti format Finance. **Berpajak** (invoice ber-PPN, kode FR/LMI-TR-01/05/Ed.Rev-1.2): kop logo + alamat, "Invoice Letter", kotak Tanggal / No Invoice / Penagihan Kepada / Jatuh Tempo (= Tanggal Invoice `[USULAN]`), No Penawaran dan No PO/SPK (= nomor Sales Order `[USULAN]`), tabel No, No. Cat (nomor Product), Item (Jenis Product - Judul Product), Deskripsi (Durasi, Tanggal, Waktu, Tempat, Nama Peserta untuk Public, Termin bila ada), Jumlah, Harga Satuan, Total Harga; Keterangan (rekening BRI PT LabMania; kalimat potong pajak hanya bila ada PPN WAPU / PPh 23; Kawasan Berikat: PPN tidak dipungut; kirim bukti); ringkasan Sub Total (DPP), Diskon, PPN, PPh 23 2%, Biaya Lain-lain, Total (DPP+PPN), **Jumlah Dibayar** (= Total − PPN bila WAPU/KB − PPh 23); Data Pembeli (nama, alamat, NPWP/NIK); tanda tangan Finance, kotak **meterai bila Total > Rp5.000.000**. **Non Pajak** (quotation tanpa PPN): kotak Tanggal, No Invoice, Penagihan Kepada, No Penawaran, No PO/SPK, Jatuh Tempo; tabel sama; ringkasan Sub Total, Diskon, PPN 11% (0), PPh (0), Biaya Lain-Lain, Total; rekening BCA sesuai template; tanpa kode dokumen. **PPh 23 2%** `[USULAN]`: customer Company PKP / WAPU / Kawasan Berikat, 2% × DPP setelah diskon; Personal dan Non PKP tidak (IVC-NFR-05); belum masuk jurnal dan piutang (Q-IVC-20). Template usulan di bawah digantikan. **To be** `[R16-1]` `[R16-8]`: kop memakai **logo resmi LabMania** (dari `input/FR LMI TR 05 17 Daftar Hadir Peserta OKk - Copy.pdf`). **Format invoice klien menyusul**; template di bawah tetap usulan sampai lampiran diterima. *Teks as is:* **Print Invoice** `[PRI]`: aksi di tab Invoiced (gear) dan di Lihat Invoice, untuk setiap invoice yang sudah dibuat. B2B per peserta dicetak satu dokumen per invoice per peserta. Pratinjau A4 lalu **Cetak / Simpan PDF**; setiap cetak dicatat di Activity Log (aksi Cetak). **Format usulan** (Q-IVC-10): kop PT LabMania Indonesia Jaya (sama dengan Penawaran); judul **INVOICE**; kotak **Kepada** (nama Company/peserta, alamat, u.p., NPWP bila ada); kotak data (**No. Invoice**, Tanggal, **No. Program**, No. Quotation, No. Faktur Pajak, Perlakuan PPN; tanpa No. PO `[TPO]`); tabel **No, Deskripsi** (judul paket, durasi, tanggal, waktu, lokasi, No. Program & Quotation, nama peserta), **Kts.**, **Harga** (per peserta, atau all-in), **Diskon**, **Jumlah**, plus baris Biaya Lain-lain bila ada; ringkasan **Jumlah, DPP Nilai Lain (11/12), PPN 12%, Biaya Lain-lain, Total Tagihan**; untuk WAPU baris "PPN dipungut & disetor oleh Pemungut (WAPU)", untuk Kawasan Berikat "PPN tidak dipungut"; **Jumlah yang harus dibayar** (= piutang) dan **Terbilang**; blok **Pembayaran** (rekening, a.n. PT LabMania Indonesia Jaya, cantumkan No. Invoice; WAPU: mohon kirim bukti setor/NTPN); tanda tangan "Bekasi, [tanggal invoice] · Hormat kami · Finance"; kaki halaman kode dokumen `FR/LMI-FN-01/01` (usulan). Quotation tanpa PPN tidak mencetak baris DPP/PPN. | `[PRI]` + `[USULAN]` (seluruh format) |
| ~~IVC-FR-16~~ | **DIBATALKAN** 21-12-2026 `[BHL]` (sebelumnya ditunda `[JR16-3]`): Export Coretax tidak dibangun; nomor tidak dipakai ulang. Rancangan lama: `input/backup/fr-nfr-invoice-to-be_sebelum-batal-coretax_21-12-2026.md`. | `input/Invoice & Pengajuan/2026-12-21-batal-export-coretax/` |
| IVC-FR-17 | **16-12-2026 (2)** `[KPN-4]`: alur dikonfirmasi BA; nomor faktur tidak dicetak di invoice (format Finance tidak memuatnya), tampil di Lihat Invoice dan daftar. **Isi / Ubah Nomor Faktur** `[R16-7]`: aksi gear untuk invoice ber-PPN yang belum Batal dan programnya belum Close. Isi Nomor Faktur (wajib di popup ini, unik) dan Tanggal Faktur (opsional, default Tanggal Invoice). Alur yang disarankan: buat invoice tanpa nomor faktur → Export Coretax → unggah di Coretax → setelah faktur terbit, isi nomornya. Dicatat Activity Log (Edit, nilai lama → baru). | `[R16-7]` + `[USULAN]` (alur) |
| IVC-FR-18 | **16-12-2026 (3)** `[JFN-1]`: nomor kuitansi **seri sendiri `LM-I/AM/PAL/MM/yy-zzz`** seperti contoh Finance (menggantikan nomor invoice dengan kode `KW` `[JR16-4]`); `MM/yy` dari tanggal kuitansi (tanggal bayar bila sudah dicatat, selain itu tanggal invoice), urutan terpisah dari invoice dan di-reset tiap bulan `[USULAN]`; nomor diberikan sistem saat **Cetak pertama** dan disimpan di invoice, cetak ulang memakai nomor yang sama (Activity Log mencatat cetak ulang) `[USULAN]`. **To be 16-12-2026** `input/Invoice & Pengajuan/2026-12-16-format-invoice-kuitansi/` `[FIK]`: nama dokumen **Kuitansi**, mengikuti format Finance. **Berpajak** (FR/LMI-TR-01/06/Ed.Rev-1.1): Telah Terima Dari | KUITANSI (Nomor, Tanggal, Pembayaran IDR), tabel faktur terhutang (No. Faktur = nomor invoice, Tanggal, Nilai Faktur, Pembayaran), Terbilang, Faktur Dibayar, Lebih Bayar (0), tanda tangan + meterai bila > Rp5.000.000. **Non Pajak** (FR/LMI-TR-01/06/Ed.Rev-1.1, berlaku 06/01/2025): KUITANSI (nomor), Tanggal, Kepada, kalimat penerimaan, Jumlah pembayaran, Keperluan (nomor invoice, program, tanggal), ucapan terima kasih, tanda tangan. Nilai = **Total** invoice (sama dengan contoh: nilai faktur, bukan jumlah setelah potong pajak). Template usulan di bawah digantikan. **Print Kwitansi** `[R16-9]`: aksi gear tab Invoiced dan tombol di Lihat Invoice, di samping Print Invoice. **Format klien menyusul**; template usulan: kop + logo resmi, judul KWITANSI, No. Kwitansi = nomor invoice dengan kode `KW`, mis. `LMI/KW/12/26-001` `[JR16-4]`, Telah terima dari (Kepada invoice), Uang sejumlah (terbilang), Untuk pembayaran (nomor dan tanggal invoice, termin bila ada, judul dan tanggal program, nomor program dan quotation), nilai = jumlah yang harus dibayar, kotak **Meterai Rp10.000** bila nilai > Rp5.000.000 (UU 10/2020), tempat-tanggal (tanggal bayar bila sudah dicatat, selain itu tanggal invoice), tanda tangan Finance. Dicatat Activity Log (Cetak). | `[R16-9]` + `[USULAN]` (isi template; Q-IVC-18) |
| IVC-FR-19 | **Program gratis tanpa invoice** `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]`: quotation Deal dari Penjualan Program gratis (PJ-FR-41) dan **quotation gratis** di program berbayar (QTN-FR-52, `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]`) **tidak pernah dibuatkan invoice**: tidak masuk tab Uninvoiced, tidak dihitung di jumlah menu Invoicing, dan status tagihannya **"Tanpa invoice (gratis)"**. Status Uninvoiced / Invoiced (IVC-FR-02) tetap untuk program berbayar. | `[PGR]` |

Perubahan di Master Data: **Master Company** mendapat field **Perlakuan PPN** (wajib; pilihan PKP, WAPU,
Kawasan Berikat; default PKP). Field ini diusulkan di bagian Pajak form Company (FR-31 `docs/fr-nfr.md`)
`[ICX-R 2]` + `[USULAN]` (Q-IVC-05).

---

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kategori | Kebutuhan | Sumber |
|---|---|---|---|
| IVC-NFR-01 | Integritas data | Nilai invoice dihitung ulang di server dari quotation Deal (peserta Deal, harga, diskon, skema, PPN), bukan dari isian klien. Satu unit tagih hanya boleh punya satu invoice, diperiksa di server dalam transaksi. B2B per peserta: semua invoice pecahan disimpan dalam **satu transaksi** (semua berhasil atau tidak sama sekali) `[USULAN]`. | `[PPO]` + `[USULAN]` |
| IVC-NFR-02 | Integritas data | Jurnal disimpan hanya bila debit = credit. Header invoice, detail, dan jurnal disimpan dalam satu transaksi. | `[ICX-K]` (Balancing) + `[USULAN]` |
| IVC-NFR-03 | **16-12-2026 (3)** `[JFN-1]`: format `LM-I/AM/INV/MM/yy-zzz`; nomor kuitansi `LM-I/AM/PAL/...` juga unik, diambil di dalam transaksi saat cetak pertama `[USULAN]`. **To be** `[R16-5]`: nomor diisi Finance (IVC-FR-05); server memeriksa keunikan di dalam transaksi Save (unique index nomor invoice). *Teks as is:* Integritas data | Nomor Invoice (`LMI/INV/MM/yy-zzz`, IVC-FR-05) dibuat server saat Save (bukan saat form dibuka) agar tidak ada nomor ganda; nomor urut diambil di dalam transaksi yang sama dengan penyimpanan invoice dan kolom nomor unik `[USULAN]`. B2B per peserta mengambil nomor berurutan, satu nomor per invoice peserta `[PPO]`. | `[ICX-K]` + `[USULAN]` |
| IVC-NFR-04 | Audit | Save invoice dan bukti setor WAPU dicatat `write_log()` modul "Invoice" (jurnal sebagai `detail_changes`). Tabel memakai kolom jejak `created_by`, `created_date`, `updated_by`, `updated_date`; aksi tampil di Activity Log (`docs/fr-nfr-activity-log.md`). | `[STD]` |
| IVC-NFR-05 | Pajak | Pelanggan Non PKP tidak dipotong PPh 23 `[ICX-R 8]`. Catatan ini untuk modul penerimaan, bukan pembuatan invoice. | `[ICX-R 8]` |
| IVC-NFR-06 | Platform | CI3 HMVC, MySQL, Bootstrap + jQuery; nama tabel/kolom = ERD (setelah Q-IVC-01). Isian uang memakai pemisah ribuan titik (`fr-nfr.md` NFR-12). Menu dan aksi mengikuti permission aplikasi. | `[STD]` |
| IVC-NFR-07 | Dokumen | PDF invoice dibuat server-side dari template HTML/CSS (A4) agar identik dengan pratinjau, sama dengan QTN-NFR-06; nilai dicetak dari data invoice tersimpan (bukan dihitung ulang dari quotation). | `[PRI]` + `[USULAN]` |

---

## 6. Status

| Objek | Dari | Aksi | Ke |
|---|---|---|---|
| Quotation (di daftar Invoicing) | Deal, belum ada invoice | — | **Uninvoiced** |
| Quotation | Uninvoiced | Save invoice (satu invoice; B2B per peserta: semua invoice peserta Deal dibuat sekaligus `[PPO]`) | **Invoiced**, pindah dari tab Uninvoiced |
| Invoice | — | Save | **Invoiced** |
| Invoice WAPU | Invoiced | Terima Bukti Setor | Invoiced, bukti setor tercatat |

---

## 7. Usulan Data (sebelum ERD)

**To be 16-12-2026** `[R16-n]`: kolom baru `ms_peserta.ppn_perlakuan` (PKP / WAPU / NONPKP / KB, kosong = ikut company); nilai `NONPKP` ditambahkan ke perlakuan PPN company; di tabel invoice: `no_faktur` boleh kosong, kolom baru `tgl_faktur` (nullable), `nomor_invoice` unik diisi Finance. Kwitansi dan Export Coretax tidak butuh tabel baru (dibentuk dari data invoice); export dicatat di Activity Log. Belum digambar di `struktur-database-labmania.xlsx`.

Ini **bukan ERD**. Daftar ini disusun untuk menjawab Q-IVC-01 dan baru masuk `docs/diagrams/erd.drawio`
setelah diputuskan.

| Usulan tabel | Isi |
|---|---|
| `invoice` | nomor, tanggal, id_quotation, id_penjualan_program (salinan untuk telusur `[IPQ-3]`, usulan), cara_tagih (satu/peserta, diturunkan dari skema quotation), perlakuan_ppn, no_faktur (tanpa no_po `[TPO]`), penjualan, dpp, ppn, biaya_lain, total_tagihan, piutang, coa_penjualan, kolom jejak |
| `invoice_peserta` | id_invoice, id_quotation_peserta, nominal |
| `invoice_jurnal` (atau tabel `jurnal` yang sudah ada) | id_invoice, jenis (invoice / bukti setor WAPU), tanggal, company, coa, nama_coa, deskripsi, debit, credit |
| `invoice_bukti_setor` | id_invoice, tanggal, nomor |
| `customer` (Master Company) | + `perlakuan_ppn` |

---

## 8. Pertanyaan Terbuka

| ID | Pertanyaan | Mempengaruhi |
|---|---|---|
| Q-IVC-01 | Aplikasi sudah punya modul `invoicing` (membaca tabel konsultasi `kons_tr_actual_plan_tagih`) serta tabel `tr_invoice_header`, `tr_invoice_detail`, `tr_invoice_payment`, dan `jurnal`. Untuk Labmania, buat **tabel baru** (bagian 7) atau pakai tabel yang ada? Hal yang sama diputuskan untuk Quotation (`tr_penawaran` tidak dipakai, `[ATB-2]`). **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir poin 3): ditutup, sudah terjawab oleh sistem: tabel sendiri `invoice`, `invoice_peserta`, `invoice_jurnal`, `invoice_bukti_setor`. **Selesai.** | ERD, IVC-NFR-06|
| Q-IVC-02 | **Termin**: apakah Labmania memang tanpa termin (usulan: 1 quotation / 1 peserta = 1 invoice)? Atau ada DP/pelunasan seperti "Termin" di baris Pembayaran template Penawaran (Q-QTN-14)? **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir poin 3): ditutup, sudah terjawab oleh sistem: TOP, satu termin satu invoice. **Selesai.** | IVC-FR-06, IVC-FR-07|
| Q-IVC-03 | ~~Public ke Company boleh dipecah per peserta?~~ **Terjawab** `[IPQ-1]`: satu quotation Deal = satu invoice; Public tidak dipecah. | — |
| Q-IVC-04 | ~~Format Nomor Invoice?~~ **Terjawab** `[FPN]`: `LMI/INV/MM/yy-zzz`, diganti `LM-I/AM/INV/MM/yy-zzz` `[JFN-1]`. Masih usulan: `MM/yy` dari Tanggal Invoice dan urutan `zzz` di-reset tiap bulan — benar, atau berlanjut sepanjang tahun? | IVC-FR-05 |
| Q-IVC-05 | **Perlakuan PPN** disimpan di Master Company (usulan, default PKP)? Bolehkah diganti per invoice? Di acuan, field ini terkunci kecuali untuk case demo. Personal selalu PKP? | IVC-FR-04, Master Company |
| Q-IVC-06 | ~~Nomor PO wajib untuk Personal?~~ **Tidak relevan** `[TPO]`: Nomor PO tidak ada di invoice. | — |
| Q-IVC-07 | Quotation dapat dibuat **tanpa PPN** (centang PPN 11% di QTN-FR-08). Di invoice, apakah ini "Non PPN" (usulan: DPP & PPN = 0, Nomor Faktur tidak wajib, jurnal seperti Kawasan Berikat tanpa keterangan KB), atau semua invoice wajib PPN? | IVC-FR-05, IVC-FR-08, IVC-FR-10 |
| Q-IVC-08 | **PPN quotation** = 11% × DPP (QTN-FR-08), sedangkan **PPN invoice** = (Penjualan × 11/12) × 12%. Nilainya sama, tetapi pembulatannya bisa beda Rp 1. Apakah quotation ikut rumus invoice? Apakah aturan pembulatannya (bulat di setiap tahap) sudah sesuai dengan tim pajak? | IVC-FR-08, QTN-FR-08 |
| Q-IVC-09 | **Biaya Lain-lain** quotation: masuk invoice tanpa PPN dan dikreditkan ke COA Penjualan (usulan), ke COA lain, atau ikut dikenai PPN? | IVC-FR-08, IVC-FR-10 |
| Q-IVC-10 | **Format cetak invoice**: template **usulan** sudah dibuat (IVC-FR-15) karena belum ada template klien `[PRI]`. Masih perlu dari klien: (a) **rekening bank** tujuan transfer; (b) **nama & jabatan penanda tangan** (usulan: Finance); (c) **jatuh tempo / termin pembayaran** dicetak atau tidak; (d) **kode dokumen** resmi (usulan `FR/LMI-FN-01/01`); (e) kota & tanggal tanda tangan (usulan: Bekasi, tanggal invoice); (f) apakah perlu tanda tangan/stempel digital. | IVC-FR-15 |
| Q-IVC-11 | Bila invoice salah (misalnya nomor faktur), apakah bisa **dibatalkan/direvisi**, dan apa yang terjadi pada jurnalnya (jurnal balik)? | IVC-FR-13 |
| Q-IVC-12 | **Penerimaan/pelunasan** piutang dan jurnal penerimaan (di acuan ada menu Jurnal Penerimaan) masuk ruang lingkup Labmania sekarang atau menyusul? **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir poin 3): ditutup, sudah terjawab oleh sistem: menu Penerimaan Piutang. **Selesai.** | IVC-FR-14|
| Q-IVC-13 | Siapa **aktor** invoice di Labmania (group Keuangan, Manajemen)? Apakah perlu approval sebelum Save? | Bagian 2 |
| Q-IVC-15 | ~~Pecah invoice B2B per peserta tetap ada?~~ **Terjawab** `[BSK]`: invoice B2B mengikuti skema quotation. All-in ke company = 1 invoice; per peserta = 1 invoice per peserta. | — |
| Q-IVC-16 | ~~Nomor PO sekali, Nomor Faktur per invoice?~~ **Terjawab** `[TPO]`: Nomor PO tidak ada di invoice; Nomor Faktur per invoice; COA Penjualan sementara tetap (sama untuk semua invoice pecahan). | — |
| Q-IVC-14 | **Kode COA** final untuk Piutang Dagang Usaha (`1102-01-01`), Hutang PPN DN (`2104-01-07`), Uang Muka PPN WAPU (`1106-01-XX`), Hutang PPN WAPU (`2104-01-XX`), dan COA Penjualan (`0000-00-00`). Apakah Labmania memakai daftar COA yang sama? **Keputusan BA 21-12-2026** (`input/Invoice & Pengajuan/2026-12-21-keputusan-pertanyaan-terbuka/` butir 6): menunggu COA dari Labmania. | IVC-FR-10|
| ~~Q-IVC-17~~ | **Ditutup** 21-12-2026 `[BHL]`: Export Coretax dibatalkan. | ~~IVC-FR-16~~ |
| Q-IVC-18 | **Kwitansi** `[R16-9]`: format menyusul. ~~Nomor kwitansi, dicetak sebelum atau sesudah pembayaran~~ **Terjawab** `[JR16-4]`: nomor mengikuti nomor invoice dengan kode KW; boleh dicetak sebelum pembayaran tercatat. Format `[FIK]`: mengikuti contoh Finance. ~~Masih dikonfirmasi: contoh kuitansi memakai seri nomor sendiri `LM-I/AM/PAL/10/26-006`; tetap `LMI/KW/` mengikuti nomor invoice?~~ **Terjawab** `[JFN-1]`: seri sendiri `LM-I/AM/PAL/MM/yy-zzz` (kode KW tidak dipakai). Masih usulan: urutan reset tiap bulan, nomor diberikan saat cetak pertama. | IVC-FR-18 |
| Q-IVC-19 | ~~**Format invoice**: menunggu lampiran~~ **Terjawab** `[FIK]` (`input/Invoice & Pengajuan/2026-12-16-format-invoice-kuitansi/`). ~~Masih dikonfirmasi: (a) nomor di contoh `LM-I/AM/INV/09/26-039-rev1` (Berpajak) dan `INV003/X/2026` (Non Pajak), mockup memakai `LMI/INV/MM/yy-zzz` yang terjawab sebelumnya `[FPN]`; (b) No PO/SPK diisi nomor SO; (c) Jatuh Tempo = Tanggal Invoice atau ada tempo; (d) Non Pajak memakai rekening BCA pribadi seperti di template?~~ **Terjawab** `[JFN]`: (a) nomor `LM-I/AM/INV/MM/yy-zzz` untuk Berpajak dan Non Pajak; (b) No PO/SPK = nomor SO; (c) Jatuh Tempo = Tanggal Invoice; (d) ya, rekening BCA pribadi sesuai template. | IVC-FR-15 |
| Q-IVC-20 | ~~Non PKP / PPh 23~~ **Terjawab 16-12-2026** `[KPN-1]`: PPh 23 tidak ada; Non PKP tidak dipakai dulu. *Catatan lama:* **16-12-2026** `[EPP]` (`input/Invoice & Pengajuan/2026-12-16-excel-perlakuan-ppn-invoice-consulting/`): Excel yang dimaksud = `Invoice Consulting.xlsx`; perhitungan dan jurnal WAPU, PKP, Kawasan Berikat di mockup sudah sama. Excel tidak memuat Non PKP dan PPh 23 (hanya catatan: Non PKP tidak dipotong PPh 23), jadi usulan Non PKP = PKP dan PPh 23 tanpa jurnal masih perlu konfirmasi Finance. Template Berpajak `[FIK]` memuat **PPh 23 2%** (mockup: usulan dipotong customer Company PKP/WAPU/KB, belum di jurnal). **Menunggu Excel BA** `[JR16-2]` (perbedaan perhitungan dan jurnal invoice per perlakuan PPN). **Non PKP** `[R16-10]`: usulan PPN tetap dipungut (LabMania PKP) dan jurnal sama dengan PKP; faktur memakai NIK bila tanpa NPWP. Benar? Peserta personal default Non PKP? | IVC-FR-04, IVC-FR-08 |

---

## 9. Riwayat Perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 2j | 30-11-2026 | `input/Master - Buat Program/2026-11-30-keputusan-request-labmania/`: Add Invoicing ditolak bila Company belum punya NPWP / Perlakuan PPN (IVC-FR-04). Draf 2i: `input/backup/fr-nfr-invoice_sebelum-keputusan-request-labmania_30-11-2026.md`. |
| draf 1 | 30-10-2026 | Penyusunan awal dari `input/Invoice & Pengajuan/2026-10-30-invoice-consulting/`: konsep Invoicing modul konsultasi dipetakan ke Quotation Deal Labmania. Perhitungan 11/12 & 12%, perlakuan PPN PKP/WAPU/Kawasan Berikat, jurnal dan Balancing, COA Penjualan, bukti setor WAPU, dua report. Pecah per peserta untuk B2B (`[B2B-5]`, `[BAD-2]`). Field Perlakuan PPN di Master Company (usulan). Q-IVC-01 – Q-IVC-14. Mockup draf 13. |
| draf 2 | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-invoice-per-quotation-tab/`: **satu quotation Deal = satu invoice**, tidak digabung per program (bagian 1, IVC-FR-02, IVC-FR-06); daftar dipisah **tab Program Public / Program B2B** (IVC-FR-02); kolom **No. Program** di daftar, form, jurnal, Lihat Invoice, dan kedua report, plus filter program (IVC-FR-02, -04, -10, -13, -14); usulan kolom `invoice.id_penjualan_program`. Q-IVC-03 terjawab; Q-IVC-15 baru. Mockup draf 13a. |
| draf 2a | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-invoice-b2b-ikut-skema/`: cara tagih B2B **mengikuti skema quotation** (all-in = 1 invoice, per peserta = 1 invoice per peserta); pilihan manual di form dihapus (bagian 1, UC-40, IVC-FR-06, IVC-FR-09). `[BAD-2]` (all-in ÷ peserta) tidak dipakai lagi. Q-IVC-15 terjawab. Mockup draf 13b (seed program B2B per peserta). |
| draf 2b | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-tab-invoiced-filter-jenis/`: status hanya **Uninvoiced / Invoiced** ("Sebagian" dihapus); tab **Uninvoiced** dan tab **Invoiced** (satu baris per invoice), menggantikan tab Program Public / B2B; Public / B2B lewat **filter jenis program** (bagian 1, IVC-FR-02, IVC-FR-03, bagian 6). Mockup draf 13c. |
| draf 2c | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-add-invoice-halaman-penuh/`: **Add Invoicing halaman penuh**, bukan pop up, dengan lima bagian bernomor dan tombol Back/Save tetap di bawah (bagian 4.2, IVC-FR-11). Mockup draf 13d (render dicek lewat screenshot Chrome headless; kolom tabel jurnal dikunci agar Debit/Credit terlihat). |
| draf 2d | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-tanpa-report-invoice/`: menu **Report Jurnal Invoice** dan **Report Uninvoiced & Piutang** **ditunda** (IVC-FR-01, IVC-FR-14, UC-42, bagian 2). Modul Invoice hanya menu Invoicing. Mockup draf 13e. |
| draf 2f | 02-11-2026 | `input/Master - Buat Program/2026-11-02-format-penomoran-penawaran-invoice/`: Nomor Invoice menjadi **`LMI/INV/MM/yy-zzz`** (IVC-FR-05, IVC-NFR-03), menggantikan usulan `NNN/LMI/YYYY`; Q-IVC-04 terjawab sebagian (sumber MM/yy dan reset per bulan masih usulan); penanda `[FPN]` baru. |
| draf 2e | 30-10-2026 | `input/Invoice & Pengajuan/2026-10-30-print-invoice/`: **Print Invoice** (IVC-FR-15 baru, IVC-FR-13, IVC-NFR-07 baru) dengan **template usulan analis**; Q-IVC-10 diperbarui menjadi daftar isian yang perlu dari klien. Mockup draf 13f (render dicek lewat screenshot). |
| draf 2g | 03-11-2026 | IVC-FR-09: penegasan bahwa yang ditagih hanya peserta Deal dari Quotation (QTN-FR-11); peserta Batal tidak masuk invoice `[INV-1]`. Tidak ada aturan baru. |
| draf 2h | 03-11-2026 | `input/Invoice & Pengajuan/2026-11-03-b2b-per-peserta-pecah-otomatis/` (`[PPO]`): invoice B2B skema per peserta **dipecah otomatis**: satu kali Add Invoicing membuat satu invoice per peserta Deal, masing-masing bernomor sendiri; dropdown "Peserta yang ditagih" dihapus (bagian 1, UC-40, IVC-FR-02, IVC-FR-06, IVC-FR-07, IVC-FR-11, IVC-NFR-01, IVC-NFR-03, bagian 6: status "sebagian peserta" dihapus). Nomor PO sekali / Nomor Faktur per invoice masih usulan (Q-IVC-16 baru). Mockup draf 13g. |
| draf 2i | 03-11-2026 | `input/Invoice & Pengajuan/2026-11-03-invoice-tanpa-nomor-po/` (`[TPO]`): **Nomor PO dihapus** dari invoice (UC-40, IVC-FR-02 kolom & pencarian, IVC-FR-05, IVC-FR-11, IVC-FR-15 cetak, bagian 7 kolom `no_po`); Nomor Faktur per invoice dikonfirmasi (IVC-FR-06, IVC-FR-11); COA Penjualan sementara tetap. Q-IVC-06 tidak relevan, Q-IVC-16 terjawab. Mockup draf 13h. |
| **to be draf 1** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-request-print-invoice-ppn/` `[R16-n]`: dokumen to be dibuat dari as is draf 2j. Perlakuan PPN + Non PKP dari Master Company / Master Peserta; data tagihan wajib saat SO Siap invoice dan Add Invoicing; Nomor Invoice manual (`LMI/INV/` + bulan, tahun, nomor); Nomor Faktur tidak wajib + aksi Isi Nomor Faktur; Export Coretax; Print Kwitansi; format invoice dan kwitansi menyusul (IVC-FR-03 – IVC-FR-05, IVC-FR-08, IVC-FR-10, IVC-FR-11, IVC-FR-13, IVC-FR-15 – IVC-FR-18, IVC-NFR-03, Q-IVC-17 – Q-IVC-20). |
| **to be draf 1a** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-jawaban-request-print-invoice-ppn/` `[JR16-n]`: isi pemeriksaan data tagihan dikonfirmasi (IVC-FR-04); Export Coretax ditunda (IVC-FR-16, Q-IVC-17); nomor kwitansi dikonfirmasi (IVC-FR-18, Q-IVC-18); Non PKP menunggu Excel perbedaan jurnal (Q-IVC-20). |
| **to be draf 1b** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-format-invoice-kuitansi/` `[FIK]`: Print Invoice dan Print Kuitansi mengikuti format Finance, Berpajak dan Non Pajak (IVC-FR-15, IVC-FR-18); PPh 23 2% di cetak Berpajak (usulan, belum jurnal); Q-IVC-19 terjawab dengan catatan nomor, No PO/SPK, jatuh tempo, rekening. Draf 1a: `input/backup/fr-nfr-invoice-to-be_draf1a_16-12-2026.md`. |
| **to be draf 1c** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-excel-perlakuan-ppn-invoice-consulting/` `[EPP]`: Excel perlakuan PPN = Invoice Consulting.xlsx (sudah acuan); Non PKP dan PPh 23 tidak ada di Excel, tetap usulan (Q-IVC-20). Draf 1b: `input/backup/fr-nfr-invoice-to-be_draf1b_16-12-2026.md`. |
| **to be draf 1d** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-keputusan-pph23-nonpkp-nilai-total-item/` `[KPN-n]`: PPh 23 dihapus dari cetak invoice; Non PKP tidak dipakai dulu (IVC-FR-04, IVC-FR-08, IVC-FR-10, IVC-FR-15, Q-IVC-20); alur faktur dikonfirmasi (IVC-FR-17). Draf 1c: `input/backup/fr-nfr-invoice-to-be_sebelum-tanpa-pph23-nonpkp_16-12-2026.md`. |
| **to be draf 1e** | 16-12-2026 | `input/Invoice & Pengajuan/2026-12-16-jawaban-format-nomor-finance/` `[JFN-n]`: nomor invoice `LM-I/AM/INV/MM/yy-zzz` (IVC-FR-05, IVC-NFR-03); kuitansi seri sendiri `LM-I/AM/PAL/MM/yy-zzz`, nomor diberikan saat cetak pertama (IVC-FR-18); No PO/SPK = nomor SO, Jatuh Tempo = Tanggal Invoice, rekening BCA pribadi Non Pajak dikonfirmasi (IVC-FR-15); Q-IVC-04, Q-IVC-18, Q-IVC-19 terjawab. Draf 1d: `input/backup/fr-nfr-invoice-to-be_sebelum-nomor-format-finance_16-12-2026.md`. |
| **to be draf 1f** | 21-12-2026 | Permintaan user proyek lewat sesi Claude Code, menggantikan `[KPN-1]` bagian Non PKP: **Non PKP dipakai** di Master Company / Master Peserta, **PPN 0** mengikuti Invoicing Sendigs (DPP tetap 11/12, Total Tagihan = Piutang = Penjualan + Biaya Lain-lain, jurnal Debit Piutang / Kredit Penjualan berakhiran "- Non PKP") (IVC-FR-04, 08, 10). Quotation customer Non PKP berPPN 0% (Personal ditentukan saat simpan dan saat Deal). Default PPh 23 penerimaan = 0 (IVC-NFR-05). PPh Final 0,5% belum. Usulan `[R16-10]` "Non PKP = PKP" tidak dipakai. Konfirmasi Finance soal pemungutan PPN dari pembeli Non PKP masih disarankan. |
| **to be draf 1g** | 21-12-2026 | `input/Invoice & Pengajuan/2026-12-21-batal-export-coretax/` `[BHL]`: Export Coretax (IVC-FR-16, UC-89, Q-IVC-17) **dibatalkan**. Draf 1e: `input/backup/fr-nfr-invoice-to-be_sebelum-batal-coretax_21-12-2026.md` |
| **to be draf 1h** | 30-12-2026 | `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]`: program gratis tidak dibuatkan invoice (IVC-FR-19). |
| **to be draf 1i** | 30-12-2026 | `input/Master - Buat Program/2026-12-30-quotation-gratis-program-berbayar/` `[QGR]`: quotation gratis di program berbayar tidak dibuatkan invoice (IVC-FR-19). |
