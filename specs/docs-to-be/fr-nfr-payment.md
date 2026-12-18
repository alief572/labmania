# Kebutuhan Fungsional & Non-Fungsional — Payment dan Record Payment Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 09-12-2026 (permintaan pengguna: clone `pembayaran_material/payment_list` dan `record_request_payment/record_payment` Sendigs).
- **Sumber:** reverse engineering Sendigs Finance `[RE-K]` (dibaca dari kode): `Pembayaran_material::payment_list`, `Rp_transfer_payment`, `save_transfer_payment`, `Bbk_voucher`, `Payment_journal_validator`, `Record_request_payment::record_payment`, `payment_detail`, `print_voucher`, `Rp_transfer_record`.
- **Status:** **DRAF USULAN, menunggu BA Labmania.** Nama tabel, kolom, menu, kode COA, dan format BBK belum disahkan.
- **Keputusan pengguna (09-12-2026):** (1) jurnal **ditiru penuh** (pratinjau, validasi, simpan baris jurnal staging, nomor BBK, cetak voucher); (2) status **Paid** Pengajuan Biaya **pindah ke Payment** (approval Request Payment tidak lagi menandai Paid).
- **Paket:** Pembayaran. Menu: **Payment**, **Record Payment** (di bawah header yang sama dengan Request Payment).
- **Modul terkait:** `fr-nfr-request-payment.md` (batch dan transfer yang disetujui menjadi antrean Payment; RP-FR-14/15 berubah), `fr-nfr-pengajuan-biaya.md` (status Paid), Master Bank (bank pembayar dan `coa_bank`), Master COA Expense (akun beban).
- **UI:** mengikuti tema Labmania (bukan Sendigs).

Penomoran memakai awalan **PAY-**. Penanda sumber sama dengan `fr-nfr-request-payment.md` (`[RE]`, `[RE-K]`, `[STD]`, `[USULAN]`).

## 1. Ringkasan

Transfer hasil Request Payment yang sudah **disetujui** masuk **Antrean Bayar**. **Finance** membuka satu transfer, mengisi bank pembayar, tanggal bayar, nominal yang benar-benar ditransfer, biaya bank, penanggung biaya, bukti, dan akun beban per dokumen. Sistem membuat **jurnal**, nomor **payment** dan nomor **BBK**, menandai dokumen Pengajuan Biaya **Paid**, lalu mencatatnya di **Record Payment** beserta perbedaan terhadap rencana.

```
Transfer disetujui ─► [Payment: Antrean] ─► Form Bayar (bank, tanggal, nominal aktual, biaya bank, bukti, akun beban)
      ─► Pratinjau Jurnal ─► Simpan: payment + BBK + jurnal (staging) + transfer Dibayar + Pengajuan Biaya Paid
      ─► [Record Payment] rencana vs aktual, jurnal, bukti, voucher BBK
```

## 2. Aktor

| Aktor | Peran |
|---|---|
| Finance | Memproses pembayaran (hak Tambah pada menu Payment) |
| Pembaca | Melihat Riwayat Payment dan Record Payment (hak Lihat) |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PAY-FR-01 | Antrean Bayar memuat transfer berstatus `disetujui` yang belum punya payment, per transfer: batch, urutan, penerima, bank, no. rekening, jumlah dokumen, rencana transfer dan keluar bank. | `[RE-K]` `Rp_transfer_payment::queuePage` |
| PAY-FR-02 | Satu payment mewakili tepat satu transfer; transfer yang sudah dibayar tidak muncul di antrean dan tidak bisa dibayar ulang (kunci unik, dicek dalam transaksi). | `[RE-K]` |
| PAY-FR-03 | Form Bayar mewajibkan: bank pembayar (Master Bank aktif), tanggal bayar (format valid, tidak melewati hari ini), nominal diterima > 0, biaya bank ≥ 0, penanggung aktual (Perusahaan / Penerima / Gratis; Gratis wajib biaya bank 0), minimal 1 bukti. | `[RE-K]` `actual()`, `save_transfer_payment` |
| PAY-FR-04 | Bukti bayar: 1–10 berkas, PDF/JPG/PNG/DOCX/XLSX, maks 5 MB, disimpan privat; unduh hanya lewat izin menu. | `[RE-K]`, `[STD]` |
| PAY-FR-05 | Hitung rencana dalam sen: net = Σ dibayarkan dokumen; ke penerima = net − (penerima menanggung ? admin : 0); keluar bank = ke penerima + admin. Aktual: selisih = (nominal diterima + biaya bank) − net. Maks 999.999.999.999.999. | `[RE]` `totals()` |
| PAY-FR-06 | Perbedaan dari rencana bila penanggung, biaya bank, nominal diterima, atau total keluar bank berbeda; bila ada perbedaan, keterangan wajib (maks 2000 karakter). | `[RE-K]` `comparison()` |
| PAY-FR-07 | Operator memilih **akun beban per dokumen** dari Master COA Expense sesuai jenis dokumen (Kasbon / Direct Payment). | `[USULAN]` (Sendigs menurunkannya dari DB konsultan) |
| PAY-FR-08 | Pratinjau jurnal: Dr akun beban = DPP per dokumen; Dr PPN; Cr PPh 21 atau PPh 23 per dokumen; Dr/Cr Biaya Transfer = selisih; Cr bank dua baris (transfer ke penerima, biaya transfer) memakai COA bank. | `[RE-K]` `Rp_transfer_payment::journal` |
| PAY-FR-09 | Validasi jurnal: tidak kosong, semua COA ada di Master COA GL, debit = kredit dan total > 0, pokok per dokumen = DPP. Gagal = tidak ada yang disimpan. | `[RE-K]` `Payment_journal_validator` |
| PAY-FR-10 | Simpan dalam satu transaksi: nomor payment `BK-MMYY-NNNN` (maks 9999 per bulan), nomor BBK, `rp_payment`, dokumen, jurnal di `tr_jurnal` (`sts=0`, belum diposting), bukti, status transfer `dibayar`, Pengajuan Biaya dokumen disetujui menjadi **Paid** dengan `paid_date` = tanggal bayar. Gagal di mana pun = rollback dan berkas dihapus. | `[RE-K]` |
| PAY-FR-11 | Nomor BBK `YYYY/BBK/<romawi bulan>/NN`, urut per bulan, maks 99, dikunci dalam transaksi. | `[RE-K]` `Bbk_voucher` (tanpa segmen company) |
| PAY-FR-12 | Riwayat Payment: No. Payment, No. Pengajuan/Transfer, Tgl Bayar, Penerima, Nilai Bayar, Keterangan, lihat dan unduh bukti; filter tanggal dan cari. | `[RE-K]` `payment_list` |
| PAY-FR-13 | Record Payment: tab Semua / Ada perbedaan / Sesuai pengajuan; kolom No. Payment, No. Pengajuan, Penerima, Dokumen, Request Payment (admin/transfer/keluar bank), Payment (penanggung/biaya bank/transfer/keluar bank), Perbedaan, Keterangan; filter tanggal bayar dan cari; paging di server. | `[RE-K]` `record_payment` |
| PAY-FR-14 | Detail payment: header, tabel rencana vs aktual (perbedaan disorot), dokumen, jurnal (debit/kredit/total), bukti. | `[RE-K]` `payment_detail` |
| PAY-FR-15 | Voucher **Bukti Bank Keluar** (PDF): nomor BBK, tanggal, tabel jurnal dengan total, blok tanda tangan; hanya untuk payment yang punya jurnal. | `[RE-K]` `print_voucher` |
| PAY-FR-16 | Export Excel Record Payment sesuai filter. | `[RE-K]` |
| PAY-FR-17 | Menu **Payment** (Lihat, Tambah) dan **Record Payment** (Lihat); hak tidak diberikan otomatis. Aksi bayar, unduh bukti, dan cetak dicatat di log aktivitas tanpa nomor rekening. | `[STD]` |
| PAY-FR-18 | Prasyarat master ditampilkan di form Bayar: banner di atas form bila Master COA Expense untuk jenis dokumen kosong, tidak ada rekening perusahaan aktif ber-COA bank, atau COA tetap tidak ada di Master COA GL. Tautan ke Master COA / Master Bank hanya bagi user yang punya hak Lihat menu itu, selain itu pesan minta admin. Simpan dinonaktifkan selama ada yang kurang; tombol Periksa ulang memuat ulang prasyarat. Pemandu saja: server tetap menolak simpan. | `[BARU]` USULAN |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| PAY-NFR-01 | Nominal memakai BigDecimal/sen; tidak ada pembulatan float. |
| PAY-NFR-02 | Penomoran payment dan BBK aman terhadap permintaan bersamaan (`lockForUpdate`, unik di database). |
| PAY-NFR-03 | Berkas bukti bersifat privat, tipe diperiksa isi dan ekstensi, dihapus bila transaksi gagal. |
| PAY-NFR-04 | Tabel server-side dengan paging; filter kosong tidak diteruskan sebagai teks "null". |
| PAY-NFR-05 | Migrasi ke `db_labmania` hanya dengan `ALLOW_DB_LABMANIA_MIGRATION=1` dan setelah backup. |

## 5. Perubahan pada Request Payment (draf 2 → draf 3)

- RP-FR-14/15: persetujuan **tidak lagi** menandai Pengajuan Biaya Paid; transfer `disetujui` masuk Antrean Bayar. Tanggal bayar batch di layar Putusan dihapus.
- Status transfer bertambah: `dibayar`.
- Tandai Paid manual tetap ditutup selama menu Approval Request Payment aktif.

## 6. Rancangan database (USULAN)

| Tabel | Isi |
|---|---|
| `rp_payment` | `no_payment` unik, `id_rp_transfer` unik, `id_bank` (`ms_bank`), `tgl_bayar`, `payment_bank`, `bank_charge`, `actual_bearer` (company/recipient/free), `keterangan`, `selisih`, `ada_perbedaan`, `bbk_no` unik, `bbk_periode`, `bbk_urut`, audit |
| `rp_payment_dokumen` | `id_payment`, `id_rp_pengajuan_detail` unik, `coa_beban` |
| `tr_jurnal` (bersama, semua jenis transaksi) | Payment menulis `no_transaksi` = `no_payment`, `jenis_transaksi` = `payment`, `tgl_jurnal` = tanggal bayar, `coa`, `nm_coa`, `keterangan`, `debit`, `kredit`, `sts` = `0` (staging); `no_jurnal`, `tgl_posting`, `posted_by` diisi pemostingan. Pengganti `rp_payment_jurnal` (keputusan pengguna 10-12-2026). |
| `rp_payment_file` | bukti bayar (nama asli, path privat, mime, ukuran) |
| `rp_transfer.status` | tambah nilai `dibayar` |

Kode COA tetap (usulan, diwarisi Sendigs, disimpan di `config/labmania.php`): PPN `1106-01-06`, PPh 21 `2104-01-02`, PPh 23 `2104-01-03`, Biaya Transfer `7201-01-04`.

## 7. Perbedaan dari Sendigs

- Tanpa tab Payment PR / PO / material, petty cash, periodik, dan Payment Lama.
- Tanpa company; BBK tanpa segmen company.
- Bukti berupa berkas privat, bukan BLOB.
- Akun beban dipilih operator (Q-PAY-01).
- Jurnal hanya **disimpan staging** (`sts=0`); pemostingan ke buku besar di luar cakupan (Q-PAY-04).
- Paging di server dan filter tanggal pada Record Payment (Sendigs memuat semua baris).
- Tanda tangan voucher dari konfigurasi, bukan hard-coded.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PAY-01 | Akun debit untuk Kasbon: akun piutang kasbon atau beban langsung? Dipilih operator dari Master COA Expense atau ditetapkan per jenis? |
| Q-PAY-02 | Kode COA PPN, PPh 21, PPh 23, dan Biaya Transfer di atas sudah benar untuk Labmania dan ada di Master COA GL? |
| Q-PAY-03 | Format dan batas nomor BBK (`YYYY/BBK/romawi/NN`, maks 99 per bulan) dan nomor payment `BK-MMYY-NNNN`. |
| Q-PAY-04 | Apakah jurnal staging diposting oleh modul lain, dan apa status setelah diposting? |
| Q-PAY-05 | Siapa penandatangan voucher (Disetujui, Kasir)? |
| Q-PAY-06 | Apakah payment boleh dibatalkan atau dikoreksi setelah disimpan? (Sendigs tidak menyediakan.) |

## 9. Draf 3 — jurnal Payment per sumber (PAY-SRC) · 11-12-2026

**Sumber:** reverse engineering `pembayaran_material` (`Pembayaran_material_model::set_jurnal` 763-2110, `Rp_transfer_payment`, `Bbk_voucher`) Sendigs `[RE-K]`. Jalur form lama, jalur PO (`purchase_order_request_payment`), posting langsung `jurnaltras`/`DBACC`, dan bagian `db_consultant_new` tidak dikloning.

| ID | Kebutuhan | Sumber |
|---|---|---|
| PAY-SRC-01 | Satu Payment = satu transfer untuk dokumen semua sumber. Jurnal dibangun server, seimbang, dan diperiksa terhadap Master COA GL; gagal di mana pun membatalkan seluruh Payment | `[RE]` PAY-FR-08 |
| PAY-SRC-02 | Debit pokok per sumber: **Pengajuan Biaya** akun beban dipilih kasir (Master COA Expense); **Kasbon PR** `kasbon_pr.coa` (cadangan `piutang_kasbon` 1103-01-14); **Expense Direct** per COA baris realisasi; **Reimburse** `hutang_reimburse` 9999-99-99; **Transport** per COA catatan; **Periodik** `coa` item; **Refill Petty Cash** COA kas kecil master. Jumlah rincian harus sama dengan nilai pengajuan, bila tidak Payment ditolak (dokumen sumber berubah) | `[RE-K]` set_jurnal per tipe |
| PAY-SRC-03 | PPN Dr 1106-01-06; PPh 21 Cr 2104-01-02; PPh 23 Cr 2104-01-03; selisih dan biaya bank seperti draf 2 (Dr/Cr 7201-01-04, Cr bank) | `[RE]` |
| PAY-SRC-04 | Setelah dibayar, Pengajuan Biaya dan Refill ditandai Paid (kolom paid yang ada); sumber lain tidak diubah: status Dibayar diturunkan dari `rp_payment_dokumen` | `[USULAN]` |
| PAY-SRC-05 | Hak menu `payment` dan `record_payment` tidak berubah; Record Payment memuat dokumen semua sumber dengan kolom Kategori | `[USULAN]` |

### Jurnal Expense Report (di modul Expense, bukan Payment)
Approval Management Expense Report dari kasbon membentuk jurnal dalam transaksi yang sama (`tr_jurnal`, `jenis_transaksi = Expense Report`): Dr COA beban per baris realisasi, Cr COA kasbon sebesar `min(kasbon, expense)`, Cr Hutang Reimburse (9999-99-99) sebesar kekurangan. COA kasbon kosong atau COA hilang di GL menggagalkan approval. Direct Expense tidak dijurnal saat approval (dijurnal saat Payment).

### Perbedaan dari Sendigs (draf 3)
| # | Sendigs | Labmania |
|---|---|---|
| 1 | Jurnal pokok `jurnal_ls` dari klien hanya dicek seimbang | Seluruh jurnal dibangun server dari dokumen sumber |
| 2 | `save_payment` lama tanpa `status=1` dan `affected_rows` (bayar ganda); jurnal ke `jurnaltras`/`DBACC`/`tr_kartu_hutang` sekaligus | Satu transaksi, kunci baris sumber dan transfer, hanya `tr_jurnal` staging |
| 3 | `generate_id_invoice_jurnal` memakai pola `--` sehingga urutan selalu mulai 1; nomor jurnal tidak atomik | Tanpa nomor jurnal sendiri (posting oleh Jurnal All kelak) |
| 4 | Upload `allowed_types='*'` ke folder publik; Payment tetap sukses walau upload gagal | Bukti wajib, divalidasi, privat |
| 5 | Pajak transport memakai Cr `1106-01-01` | Cr PPh 21/23 seperti sumber lain |
| 6 | Hutang Petty Cash dua blok jurnal dengan `no_transaksi` berbeda; `id_company` hardcode 1 | Tidak ada (satu entitas, bukan cakupan) |

### Pertanyaan untuk BA (draf 3)
| ID | Pertanyaan |
|---|---|
| Q-PAY-08 | Expense Report yang sudah Approved sebelum jurnal approval ada tidak punya jurnal; backfill diperlukan (usulan: perintah sekali jalan atas persetujuan). |
| Q-PAY-09 | COA piutang kasbon cadangan 1103-01-14 dipakai bila kasbon tanpa COA; atau kasbon wajib punya COA saat approval Finance (sudah opsional di form)? |
