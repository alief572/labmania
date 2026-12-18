# Kebutuhan Fungsional & Non-Fungsional — Penerimaan Piutang Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 12-12-2026
- **Sumber:** hasil reverse engineering modul `penerimaan_uang` Sendigs (`Penerimaan_uang.php`, `Consulting_receipt.php`, `Penerimaan_calculation.php`, `Penerimaan_uang_model.php`, view `index`, `add`, `consulting_process`, `detail_page`), jalur invoice baru (`calculation_version 4`).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu **Penerimaan** (kelompok 12), menu **Penerimaan Piutang**, setelah Alokasi.
- **Modul terkait:** Alokasi (sumber: split jenis 1), Invoicing (`invoice`), Master Bank (`ms_bank.coa_bank`), Master COA, `tr_jurnal` (jurnal bersama), Role & Permission, Activity Log. Modul Sendigs yang **tidak** dibawa: Kwitansi Deposit, Deposit Customer, Unlocated Penerimaan, bukti potong PPh 23.
- **Database:** `tr_penerimaan_piutang`, `tr_penerimaan_piutang_detail` (migrasi `2027_01_04_090000_penerimaan_piutang.php`); tanpa kolom baru di `invoice`.

Penomoran memakai awalan **PPU-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 12-12-2026.

## 1. Ringkasan
Modul lanjutan Alokasi jenis 1. Uang masuk di rekening koran yang sudah di-split ke "Penerimaan Piutang" dipakai melunasi satu atau lebih Invoice satu customer: per invoice diisi PPh 23 (bila dipotong customer), Biaya Admin, Alokasi Penerimaan, dan Sisa Piutang (cicilan). Simpan membentuk jurnal draf di `tr_jurnal` dan menurunkan saldo invoice; invoice lunas otomatis saat saldo 0. Rollback mengembalikan semuanya selama jurnal masih draf.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Finance / AR | `penerimaan_piutang` | lihat (draft, report, detail, export), tambah (form, preview, simpan), hapus (Rollback) |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| PPU-FR-01 | Tab **Penerimaan Piutang Invoice**: split Alokasi jenis 1 yang belum diproses (satu split satu penerimaan): No, Tanggal Transaksi, Bank, Keterangan, Nominal, Status Draft, Proses; filter Bank dan pencarian; angka pada label tab. | `[RE-K]` |
| PPU-FR-02 | Form: Nama Customer\* (customer yang punya invoice aktif bersaldo > 0), PPh 23/PPh Final Disetor\* (Dipotong / Tidak Dipotong), Tanggal & Bank dan Nominal Penerimaan Bank (readonly), tabel invoice customer (Tgl, Nomor, TAX Code, Penjualan, DPP, PPN, PPh 23, Total Tagihan, Total Tagihan − PPh, Saldo Piutang, centang). Ganti customer mereset PPh dan centang; ganti PPh mempertahankan centang dan menghitung ulang PPh bawaan. | `[RE-K]` |
| PPU-FR-03 | Customer = `quotation.id_customer` invoice (bila kosong, nama `kepada_nama`); satu penerimaan hanya untuk satu customer. | `[RE-K]` `[USULAN]` |
| PPU-FR-04 | **Preview** (modal "Penerimaan Piutang"): per invoice Piutang Dagang (saldo), PPh 23 (bawaan = sisa 2% × Penjualan setelah PPh yang sudah dipotong pada penerimaan sebelumnya; boleh diubah), Alokasi Penerimaan (bawaan = saldo), Biaya Admin, Sisa Piutang; Alokasi + Sisa = saldo (mengubah satu menghitung yang lain); total, Uang Masuk, **Kontrol**, dan pratinjau jurnal; tombol Proses aktif hanya bila Kontrol 0 dan jurnal seimbang. | `[RE-K]` |
| PPU-FR-05 | Aturan hitung (dihitung ulang server): alokasi > 0; PPh ≤ saldo (PPh hanya bila Dipotong); sisa ≤ saldo; kas per invoice = saldo − PPh − admin − sisa ≥ 0; total admin ≤ Rp 10.000; **Kontrol** = (Σ saldo − Σ PPh − Σ admin − Σ sisa) − uang masuk = 0. | `[RE-K]` |
| PPU-FR-06 | Simpan (satu transaksi): header (nomor `NNNNN/RKN-KRG/<romawi>/<yy>`), detail per invoice dengan snapshot (versi 4), jurnal draf per invoice (Dr Bank = kas, Dr PPh 23, Dr Biaya Admin, Cr Piutang = saldo, Dr Piutang = sisa); `sts = 0`, `jenis_transaksi = Penerimaan Piutang`, `no_jurnal` kosong sampai diposting. Sidik jari saldo/alokasi dari preview diperiksa ulang; saldo berubah = preview ulang. | `[RE-K]` `[USULAN]` |
| PPU-FR-07 | Saldo invoice = `piutang` − Σ(saldo awal − sisa) penerimaan aktif (tanpa kolom baru); invoice lunas otomatis saat saldo 0 (`tanggal_bayar` = tanggal rekening koran, keterangan "Penerimaan {nomor}"). | `[KEP]` |
| PPU-FR-08 | **Report Penerimaan**: filter Tahun, Bulan, pencarian; kolom No, Tanggal Penerimaan (= tanggal rekening koran), Bank, Detail Penerimaan Bank, Customer, Nomor Invoice (bertumpuk), TAX Code & PPh 23, Penerimaan Bank, Action (Lihat, Rollback); ringkasan total; Export to Excel (satu baris per invoice). | `[RE-K]` |
| PPU-FR-09 | **Detail**: Customer, Nomor Penerimaan, Tanggal rekening koran, Bank, Status Used, PPh 23, Uang masuk, Total PPh, Kontrol; tabel per invoice dengan status Lunas / Sisa piutang; jurnal dengan baris Balancing. | `[RE-K]` |
| PPU-FR-10 | **Rollback** (hak hapus): hanya bila semua jurnal draf dan cocok dengan snapshot, dan tidak ada penerimaan lebih baru untuk invoice yang sama; mengembalikan saldo dan lunas otomatis, menghapus jurnal/detail/header; split kembali Draft. | `[RE-K]` |
| PPU-FR-11 | Invoice yang sudah punya penerimaan tidak dapat dicatat lunas manual (Catat Lunas) dan tidak dapat dibatalkan lewat pembatalan program, quotation, atau konfirmasi ulang; rollback penerimaan dahulu. | `[KEP]` |
| PPU-FR-12 | Akun jurnal: Bank dari `ms_bank.coa_bank`, Piutang `invoice.coa.piutang` (1102-01-01), PPh 23 dibayar di muka 1106-01-02 dan Biaya Admin 7201-01-04 (`labmania.penerimaan.coa`); akun tidak ada atau ambigu di Master COA menolak simpan dengan pesan jelas. | `[RE-K]` `[USULAN]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| PPU-NFR-01 | Izin per aksi di server (lihat, tambah, hapus); parameter id numerik. |
| PPU-NFR-02 | Simpan dan Rollback dalam satu transaksi dengan kunci split dan invoice; nomor surat dikunci + UNIQUE; `id_split` UNIQUE mencegah dua penerimaan untuk satu split. |
| PPU-NFR-03 | Nominal `decimal(20,2)` dan aritmetika desimal presisi; query terparameter; keterangan bank dan nama customer dikirim sebagai data dan di-escape. |
| PPU-NFR-04 | Simpan, Rollback, dan Export tercatat di Activity Log. |

## 5. Di luar cakupan
Kwitansi Deposit, Deposit Dipakai, Lebih Bayar, Deposit Customer dan kartu deposit, Unlocated Penerimaan, bukti potong PPh 23 dan PPh Final UMKM, invoice legacy/Vuca/non-konsultasi, perbaikan data historis (`tools/`), posting jurnal ke accounting, batas tahun 2025 pada draft, kolom Company dan filter Company/Jenis pada Report (satu entitas).

## 6. Perbedaan dari Sendigs (celah ditutup)
Kode 2.700 baris dengan jalur legacy dan tambalan data → hanya jalur v4; nomor surat/jurnal `MAX+1` dan advisory lock → nomor dikunci + UNIQUE dan jurnal tanpa nomor sampai diposting; preview disimpan di session → sidik jari saldo dikirim ke klien dan diperiksa ulang; nilai `nilai_terpakai` ditulis ganda di detail dan split → satu relasi `id_split` UNIQUE; invoice cicilan diblokir "perlu rekonsiliasi" → saldo dihitung langsung dari penerimaan; HTML laporan dirakit di server → data JSON dan Vue; sumber CDN pihak ketiga → aset aplikasi; Catat Lunas dan pembatalan invoice tidak mengenal penerimaan → ditolak bila ada penerimaan.

## 7. Pertanyaan terbuka
- **Q-PPU-01** Uang masuk lebih besar dari piutang (Lebih Bayar) belum dapat dicatat; perlu modul Deposit Customer?
- **Q-PPU-02** Kwitansi Deposit (alokasi jenis 8) dan Unlocated (jenis 2) belum punya modul lanjutan.
- **Q-PPU-03** Posting jurnal ke accounting belum ada; Rollback selalu memungkinkan selama jurnal draf.
- **Q-PPU-04** Konfirmasi COA PPh 23 dibayar di muka (1106-01-02) dan Biaya Admin (7201-01-04) di Master COA Labmania; maksimal biaya admin Rp 10.000 per penerimaan tetap?
- **Q-PPU-05** Alokasi belum menampilkan status "Used" untuk split yang sudah dipakai penerimaan.
- **Q-PPU-06** Aturan batas dan setoran PPh 23 (Sendigs sejak 3-12-2026 membiarkan input bebas; bawaan 2% × Penjualan).
- **Q-PPU-07** Invoice PKP/WAPU/KB: perlakuan PPN tidak memengaruhi hitungan penerimaan selain penampilan TAX Code; perlu aturan khusus WAPU?
