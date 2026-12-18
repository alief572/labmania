# Kebutuhan Fungsional & Non-Fungsional — Jurnal All dan Report Jurnal All Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 12-12-2026
- **Sumber:** hasil reverse engineering modul `jurnal_all` dan `report_jurnal_all` Sendigs (`Jurnal_all.php`, `Jurnal_all_model.php`, `Jurnal_all_dispatcher.php`, handler `jurnal_expense`, `jurnal_invoicing`, `Payment_posting`, `Jurnal_penerimaan`).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation. Sidebar: sub-menu baru **Accounting** (kelompok 14) berisi Jurnal All dan Report Jurnal All.
- **Modul terkait:** Payment, Expense Report, Pelaporan Petty Cash, Penerimaan Piutang (penulis `tr_jurnal`), Master COA (`coa_master` di koneksi GL), Role & Permission, Activity Log.
- **Database:** DB utama `tr_jurnal` (staging) dan `tr_jurnal_postings` (migrasi `2027_01_05_090000_jurnal_all.php`); DB GL `javh`, `jarh`, `japh`, `jurnal`, `pastibisa_tb_cabang`, `periode` (sudah ada, ditulis dengan akun yang sama dengan DB utama).

Penomoran memakai awalan **JAL-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna 12-12-2026.

## 1. Ringkasan
Bukan input jurnal manual. Modul modul lain menulis jurnal ke `tr_jurnal` (status 0 = antrean). **Jurnal All** menampilkan antrean per jenis; Finance memeriksa detail lalu **Posting**: jurnal ditulis ke DB GL, `tr_jurnal` menjadi status 1 berisi nomor accounting. **Report Jurnal All** membaca yang sudah diposting. Tanpa revisi, tanpa batal posting, tanpa jurnal manual.

## 2. Aktor dan hak menu (tidak diberikan otomatis)
| Aktor | Menu | Aksi |
|---|---|---|
| Finance/Accounting | `jurnal_all` | lihat (halaman, data, detail, export), ubah = Posting |
| Pembaca laporan | `report_jurnal_all` | lihat |

## 3. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| JAL-FR-01 | Antrean = `tr_jurnal.sts = 0`, dikelompokkan per `no_transaksi` + `jenis_transaksi`; tab Semua, Pembayaran, Penerimaan, Expense Report, Petty Cash, Invoicing, Lainnya dengan lencana jumlah. Invoicing dibaca dari `invoice_jurnal` (jenis `invoice`), bukan `tr_jurnal`; status posting dari `tr_jurnal_postings`, `invoice_jurnal` tidak diubah; Invoice berstatus batal tidak masuk antrean. | `[RE-K]` `[KEP]` |
| JAL-FR-02 | Kartu ringkasan per tab: jumlah transaksi, total debit, tanggal tertua dan umurnya (hari). | `[RE-K]` |
| JAL-FR-03 | Filter Tahun, Bulan, kata kunci (no. transaksi, keterangan, no. accounting) dengan Terapkan dan Reset; paginasi dan urut di SQL. | `[RE-K]` `[USULAN]` |
| JAL-FR-04 | Detail (modal): metadata, baris jurnal, GRAND TOTAL, pesan balance, alasan bila belum dapat diposting. | `[RE-K]` |
| JAL-FR-05 | Pemetaan posting: `payment` → BUK (`japh`, counter `nobuk`, `101BK{yy}{5}`); `Penerimaan Piutang` → BUM (`jarh`, `nobum`, `101BM{yy}{5}`); `Expense Report`, `Petty Cash`, dan `Invoice` → JV (`javh`, `nomorJC`, `101-AJV{yy}{5}`). Bukti Setor WAPU (`invoice_jurnal.jenis = bukti_setor`) sengaja belum dibawa (Q-JAL-06). Posting Invoice mengunci baris `invoice` dan dijaga UNIQUE `tr_jurnal_postings`. Jenis lain tampil di Lainnya tetapi tidak dapat diposting. | `[RE-K]` `[USULAN]` |
| JAL-FR-06 | Syarat posting: debit = kredit (dalam sen), total debit > 0, tanpa nilai negatif, baris 0/0 dilewati, semua COA ada di master COA, no. COA ≤ 10 karakter, no. transaksi ≤ 25 karakter, periode tidak terkunci (`periode.stslock = 1` atau `stsaktif = C`). | `[RE-K]` `[USULAN]` |
| JAL-FR-07 | Posting: header GL + baris `jurnal` (`stspos = 1`, `no_reff` = no. transaksi), counter dinaikkan di bawah kunci; `tr_jurnal` → `sts = 1`, `no_jurnal`, `tgl_posting`, `posted_by`; `tr_jurnal_postings` dan Activity Log. | `[RE-K]` `[KEP]` |
| JAL-FR-08 | Report: hanya `sts = 1`; kolom No. Jurnal Accounting, Tgl Posting, Tgl Jurnal, No. Transaksi, Keterangan, Debit, Kredit, baris TOTAL, detail, Export Excel (.xlsx, angka numerik). | `[RE-K]` `[KEP]` |
| JAL-FR-09 | Counter GL disiapkan satu kali lewat `php artisan gl:setup-jurnal --terapkan`; posting menolak dengan pesan jelas bila belum ada. | `[USULAN]` |

## 4. Non-fungsional
| ID | Kebutuhan |
|---|---|
| JAL-NFR-01 | Posting satu transaksi dikunci (baris `tr_jurnal`, counter GL) dan dijaga UNIQUE `(jenis_transaksi, no_transaksi)`; posting kedua ditolak. |
| JAL-NFR-02 | Dua database tidak dapat satu transaksi: kegagalan sesudah GL tertulis dikompensasi (hapus nomor GL, kembalikan counter); `japh` (MyISAM) dibersihkan manual; kompensasi yang gagal dicatat di Activity Log. |
| JAL-NFR-03 | Izin per aksi; export tercatat; teks di-escape; query terparameter. |

## 5. Di luar cakupan
Revisi/batal posting, jurnal manual, multi-company dan multi-ledger, kartu piutang/hutang, Unlocated, Payment Reference, hutang petty cash lintas company, PDF, jurnal Bukti Setor WAPU (ditunda, Q-JAL-06), kolom Company/Divisi/Bank Sendigs.

## 6. Perbedaan dari Sendigs (celah ditutup)
Posting ganda bersamaan → kunci + UNIQUE + pra-cek `jurnal.no_reff` di GL; non-atomik lintas DB → kompensasi; revisi `sts = 9` di luar enum dan `alasan_revisi` tidak ada di skema → tidak dibawa; RCV/PAY `sts <> 1` memunculkan data revisi di antrean → antrean hanya `sts = 0`; tanpa cek periode → dicek; counter INV tanpa CAS → kunci + CAS + cek nomor; `jurnal` debit/kredit bigint membulatkan → decimal(22,2); `japh` MyISAM → pembersihan manual; seluruh hasil dimuat di PHP → paginasi SQL; Excel HTML `.xls` → `.xlsx`; hanya View dicek saat Manage dibutuhkan → izin per aksi; legacy `Jurnal_*.Manage` dipakai bersama → kode menu sendiri.

## 7. Pertanyaan terbuka
- **Q-JAL-01** Jurnal Petty Cash diposting sebagai JV (usulan; handler PCS Sendigs belum dibaca penuh) — benar?
- **Q-JAL-02** Counter `nomorJC` global tidak reset per tahun (mengikuti Sendigs); prefix `101`/`A` dan `kdcab` dipakai apa adanya?
- **Q-JAL-03** `stspos` BUM/BUK di Sendigs tidak diisi (0) tetapi JV diisi 1; Labmania mengisi 1 untuk semua — sesuai?
- **Q-JAL-04** Perlu revisi/pembatalan posting dan kunci periode di Labmania (tabel `periode` kosong)?
- **Q-JAL-05** Akun penulis GL: akun yang sama dengan DB utama (sekarang) atau user khusus?
- **Q-JAL-06** Jurnal Bukti Setor WAPU (`invoice_jurnal.jenis = bukti_setor`: Hutang WAPU debit, Uang Muka WAPU kredit) ditunda dari Jurnal All atas permintaan pengguna; perlu keputusan BA apakah diposting sebagai JV terpisah (usulan no. referensi `{no invoice}/BS`) atau cara lain. Jurnal Invoice disimpan di `invoice_jurnal`, bukan `tr_jurnal`, jadi antrean membaca dua sumber.
