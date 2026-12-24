# Kebutuhan Fungsional & Non-Fungsional — Request Payment Labmania · TO BE

- **Versi:** **TO BE** draf 2 — 09-12-2026 (draf 1: tanpa transfer; draf 2: **mode transfer Sendigs** ditambahkan atas permintaan pengguna: halaman Atur Pembayaran, rekening tujuan, admin, gabung transfer)
- **Sumber:** hasil reverse engineering modul `request_payment` (menu *Request Payment*), `approval_request_payment` dan `record_request_payment` aplikasi Sendigs Finance `[RE]` (BR-RP-01 – BR-RP-16, temuan F-RP-xx, keputusan D-RP-xx). Bukan permintaan BA Labmania.
- **Catatan sumber:** spec RE `request_payment` ada di folder kerja analis `specs_non_operation_cloning/docs/modules/request_payment/` pada repository `sendigs_finance` dan **belum di-commit di repository ini**; sesuai aturan `CLAUDE.md`, sumbernya dinamai lewat stub `context/files/request_payment-re.txt`. Spec itu baru membahas layar Request (menu 293); perilaku **Approval** dan **Record** dibaca dari kode (`Approval_request_payment.php`, `Record_request_payment.php`) dan ditandai `[RE-K]` (dibaca dari kode, belum dibuktikan di runtime).
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Nama tabel, kolom, menu, rumus pajak, dan status di bawah belum disahkan. Perilaku mengikuti Sendigs bila tidak dinyatakan lain di bagian 7.
- **Cakupan irisan pertama (keputusan pengguna 09-12-2026):** sumber dokumen **hanya Pengajuan Biaya** (jenis Kasbon dan Direct Payment yang berstatus **Waiting Payment**). Alur: **Request → Atur Pembayaran (transfer) → Approval → Record**. **Mode transfer ikut** (keputusan pengguna 09-12-2026, meniru Sendigs); **voucher BBK, jurnal, dan modul pembayaran** di luar cakupan.
- **Paket:** Pembayaran (usulan header sidebar baru). Menu: **Request Payment**, **Approval Request Payment**, **Record Request Payment**.
- **Modul terkait:** `fr-nfr-pengajuan-biaya.md` (PB-FR-16, PB-FR-23, PB-FR-24, Q-PB-11, Q-PB-17), `fr-nfr-monitoring-budget.md` (kolom Dibayar membaca status Paid), `fr-nfr-expense-report.md` (ER-FR-11, ditunda), Role & Permission `docs/fr-nfr.md` FR-54 – FR-58, Activity Log.
- **Mockup:** tidak ada di `ui-mockup/produk-to-be/`; UI mengikuti komponen Pengajuan Biaya dan PR Departemen. Mockup RE `request_payment/mockup/index.html` hanya acuan susunan kolom dan label.
- **Database:** rancangan di bagian 6; halaman *ERD Request Payment* di `diagrams/erd.drawio` (usulan, menunggu pengesahan).

Penomoran memakai awalan **RP-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[RE]` | perilaku Sendigs hasil reverse engineering yang dibuktikan di runtime (golden-master); kode aturan asli di kolom Sumber |
| `[RE-K]` | perilaku Sendigs yang dibaca dari kode, belum dibuktikan di runtime |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Pengajuan Biaya (Kasbon / Direct Payment) yang sudah **disetujui** menunggu pembayaran. **Finance** memilih beberapa pengajuan sekaligus, menentukan pajak, lalu di halaman **Atur Pembayaran** menyusun **transfer** (1 pengajuan = 1 transfer, atau beberapa digabung ke satu rekening tujuan, dengan nominal admin dan penanggungnya) dan **mengajukannya sebagai satu batch** bernomor `PGJ…`. Seorang **approver** memutuskan **setuju atau tolak per pengajuan** dalam batch. Yang disetujui dicatat **Paid** (tanggal bayar dan keterangan) dan masuk **Record**; yang ditolak kembali ke daftar Request dengan alasannya dan boleh diajukan lagi. Record menampilkan riwayat batch dan hasil keputusan.

```
Pengajuan Biaya Waiting Payment ─► [Request] pilih + pajak ─► [Atur Pembayaran] transfer + rekening + admin ─► Batch PGJ Menunggu
                                                                   │ approver memutuskan semua dokumen
                              ┌────────────────────────────────────┴──────────────┐
                    Setuju ─► Pengajuan Biaya Paid ─► Record                  Tolak ─► kembali ke daftar Request
                                                                                      (alasan masuk riwayat penolakan)
```

## 2. Aktor

| Aktor | Peran |
|---|---|
| Finance (pengaju) | Memilih pengajuan, mengatur pajak dan keterangan, melampirkan berkas, mengajukan batch (hak Ajukan pada menu Request Payment) |
| Approver | Memutuskan setuju/tolak per pengajuan dalam batch (hak Approve pada menu Approval Request Payment); tidak boleh memutuskan batch yang ia ajukan sendiri atau yang memuat Pengajuan Biaya miliknya, kecuali Superadmin `[USULAN]` |
| Pembaca | Melihat riwayat (hak Lihat pada menu Record Request Payment) |
| Superadmin | Dikecualikan dari larangan memproses miliknya sendiri |

## 3. Tabel Use Case

| Kode | Nama Use Case | User | Deskripsi | Output | FR |
|---|---|---|---|---|---|
| UC-90 `[USULAN]` | Memilih dan Mengajukan Pembayaran | Finance | Request Payment → filter → centang pengajuan Waiting Payment (+ pajak di tabel) → **Atur Pembayaran** (halaman: transfer, rekening tujuan, admin, keterangan, lampiran) → Ajukan untuk Approval | Batch `PGJ…` Menunggu dengan transfer | RP-FR-01 – RP-FR-06, RP-FR-16 – RP-FR-20 |
| UC-91 `[USULAN]` | Memutuskan Batch Pembayaran | Approver | Approval Request Payment → buka batch → Setuju/Tolak tiap pengajuan (alasan wajib untuk Tolak; tanggal bayar untuk Setuju; rekening transfer boleh dikoreksi) → Simpan keputusan | Pengajuan Paid atau kembali ke daftar Request; batch Selesai | RP-FR-07 – RP-FR-10 |
| UC-92 `[USULAN]` | Melihat Riwayat Penolakan | Finance, Approver | Request Payment → riwayat penolakan pada satu pengajuan | Daftar alasan, pemutus, waktu | RP-FR-11 |
| UC-93 `[USULAN]` | Melihat Record Pembayaran | Pembaca | Record Request Payment → daftar batch dan dokumen → detail batch | Tampilan riwayat | RP-FR-12, RP-FR-13 |

## 4. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| RP-FR-01 | Daftar Request menampilkan Pengajuan Biaya berstatus **Waiting Payment** yang **belum terkunci** (tidak ada di batch Menunggu, dan tidak ada di batch Selesai dengan keputusan Setuju). Kolom: nomor pengajuan, program, jenis (Kasbon / Direct Payment), pemohon, tanggal, deskripsi, total (DPP), tanggal disetujui, alasan penolakan terakhir. Urut tanggal terbaru. Pencarian pada nomor, pemohon, deskripsi; filter jenis dan rentang tanggal. Paging dan pencarian di SQL | `[RE]` BR-RP-04 – BR-RP-06 `[USULAN]` sumber diganti Pengajuan Biaya |
| RP-FR-02 | Ringkasan di atas daftar: jumlah pengajuan dan total DPP per jenis, memakai filter dan pengecualian terkunci yang sama | `[RE]` BR-RP-07 |
| RP-FR-03 | **Ajukan**: 1 – 200 pengajuan dalam satu batch. Server memeriksa tiap pengajuan: ada, berstatus Waiting Payment, belum terkunci, tidak kembar. Satu transaksi dengan penguncian; gagal sebagian = batal seluruhnya, nomor batch tidak terpakai | `[RE]` BR-RP-11, BR-RP-13, BR-RP-14 |
| RP-FR-04 | Nomor batch `PGJ` + yymm + 3 digit, urut per bulan, dibuat saat Ajukan; di atas 999 per bulan **ditolak** | `[RE]` BR-RP-11 (format `PGJ-XXXX`) `[USULAN]` format dan batas |
| RP-FR-05 | **Pajak per pengajuan** (opsional): PPN 11% ditambahkan; PPh 21 2,5% atau PPh 23 2% dipotong; bila keduanya dipilih, PPh 21 yang dipakai. Dihitung **server** dari DPP (= total pengajuan), dibulatkan **ke atas ke rupiah penuh**; **dibayarkan = DPP + PPN − PPh**. Nilai dari browser tidak dipercaya | `[RE]` BR-RP-12; `Rp_transfer::taxes` `[USULAN]` berlaku untuk Labmania (Q-RP-01) |
| RP-FR-06 | Keterangan Finance (opsional, dipangkas) dan lampiran banyak berkas per pengajuan: PDF, JPG, PNG, XLSX, DOCX, maksimal 5 MB per berkas, disimpan privat; satu berkas gagal membatalkan seluruh Ajukan. Rekening tujuan diatur per transfer (RP-FR-16) | `[RE]` BR-RP-12, BR-RP-14 `[STD]` berkas privat |
| RP-FR-07 | Antrean Approval menampilkan batch **Menunggu**: nomor batch, tanggal diajukan, pengaju, jumlah pengajuan, total dibayarkan. Detail batch menampilkan tiap pengajuan (nomor, program, jenis, pemohon, DPP, PPN, PPh, dibayarkan, keterangan Finance, lampiran, rekening tujuan) | `[RE-K]` `Approval_request_payment::index/detail` |
| RP-FR-08 | **Simpan keputusan** satu kali untuk **seluruh** pengajuan dalam batch: tiap pengajuan Setuju atau Tolak. Alasan **wajib** untuk Tolak. Keputusan yang tidak mencakup semua pengajuan, atau batch yang sudah Selesai, ditolak server | `[RE-K]` `save_decision` / `decide_batch` |
| RP-FR-09 | **Setuju** → Pengajuan Biaya menjadi **Paid** dengan pembayar = approver, **tanggal bayar** (satu tanggal untuk seluruh pengajuan yang disetujui dalam batch; wajib, tidak sebelum tanggal tiap pengajuan dan tidak di masa depan) dan keterangan (opsional, maksimal 150 karakter) yang diisi di layar keputusan. Dampak ke Monitoring Budget dan Expense Report sama dengan Tandai Paid (PB-FR-23) | `[USULAN]` (Q-RP-03) |
| RP-FR-10 | **Tolak** → pengajuan kembali ke daftar Request (kunci terbuka) dan boleh diajukan ulang; alasan masuk riwayat penolakan yang **tidak pernah diubah atau dihapus**. Setelah semua pengajuan diputuskan, batch menjadi **Selesai** dengan pemutus dan waktu | `[RE-K]` `decide_batch`, `tr_rp_reject_log` append-only |
| RP-FR-11 | Riwayat penolakan per pengajuan (alasan, pemutus, waktu, nomor batch); alasan terakhir tampil di kolom daftar Request | `[RE]` BR-RP-09 |
| RP-FR-12 | Record: daftar batch (nomor, tanggal diajukan, tanggal diputuskan, jumlah pengajuan, total dibayarkan, status) dan daftar per pengajuan (nomor, jenis, pemohon, deskripsi, tanggal bayar, jumlah, keputusan). Server-side, pencarian dan filter di SQL | `[RE-K]` `Record_request_payment` |
| RP-FR-13 | Detail batch di Record: nilai DPP, PPN, PPh, dibayarkan, keputusan, alasan tolak, lampiran. Nilai yang tampil adalah **nilai saat diajukan**, bukan nilai pengajuan hari ini | `[RE-K]` (Sendigs: snapshot `tr_rp_record`) |
| RP-FR-14 | Setiap Ajukan, keputusan Setuju/Tolak, dan unduh lampiran dicatat di Activity Log | `[STD]` `write_log()` |
| RP-FR-15 | Sejak modul ini aktif, **Tandai Paid manual** (PB-FR-23) ditutup: tombol disembunyikan dan server menolak; hanya keputusan Setuju di Approval yang menandai Paid | `[USULAN]` (Q-RP-04) |
| RP-FR-16 | **Atur Pembayaran**: tombol pada daftar Request membuka **halaman penuh** (bukan dialog) berisi pengajuan yang dicentang dengan pajak yang sudah dipilih di tabel, tautan kembali ke Request Payment, dan ringkasan **Jumlah dokumen**, **Jumlah transfer**, **Total keluar bank**. Pilihan pengajuan dan pajak dibawa lewat alamat halaman sehingga tahan muat ulang; pengajuan yang sudah tidak tersedia ditolak server | `[RE]` BR-RP-10; `request-payment-transfer.js` `[RE-K]` |
| RP-FR-17 | **Transfer**: bawaan **1 pengajuan = 1 transfer**. Pengajuan yang dicentang (minimal 2) dapat **digabung jadi 1 transfer** dan **dipisah** kembali. Setiap pengajuan wajib tepat satu transfer; transfer tanpa pengajuan, pengajuan ganda, atau pengajuan di luar batch ditolak server. Satu transfer dapat memuat Kasbon dan Direct Payment sekaligus | `[RE]` BR-RP-10, BR-RP-11, BR-RP-13, BR-RP-16 |
| RP-FR-18 | **Rekening tujuan** per transfer: bank (maks. 100, saran dari Master Bank bila ada), no. rekening (maks. 80; hanya angka, titik, spasi, strip), nama penerima (maks. 160); semuanya wajib dan tanpa karakter kontrol. Transfer 1 pengajuan terisi dari rekening pada Pengajuan Biaya dan boleh diedit; transfer gabungan dikosongkan dan diisi ulang | `[RE]` `Rp_transfer::account`, `resolve_bank_info` |
| RP-FR-19 | **Admin bank** per transfer: nominal admin (satu kali per transfer, bawaan kosong = tanpa admin) dan **penanggung** Penerima atau Perusahaan (bawaan Penerima; pilihan nonaktif bila admin kosong). Rumus: **total dibayarkan** = Σ dibayarkan pengajuan; **jumlah transfer ke penerima** = total dibayarkan − (admin bila ditanggung Penerima); **total keluar bank** = jumlah ke penerima + admin. Admin yang ditanggung Penerima tidak boleh melebihi total dibayarkan; nilai di luar batas penyimpanan ditolak. Dihitung server dengan presisi desimal | `[RE]` `Rp_transfer::totals`, BR-RP-12, BR-RP-13 |
| RP-FR-20 | Approval: approver **dapat mengoreksi rekening tujuan** tiap transfer. Setelah keputusan, total dibayarkan transfer dihitung ulang **hanya dari pengajuan yang disetujui**; transfer tanpa pengajuan disetujui menjadi **Dibatalkan**, transfer lain **Disetujui**; aturan admin Penerima (RP-FR-19) diperiksa ulang pada total baru dan pelanggarannya menggagalkan seluruh simpan. Record menampilkan transfer (penerima, bank, rekening, jumlah, admin, penanggung, status) | `[RE-K]` `save_decision` / `decide_batch` |

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kebutuhan |
|---|---|
| RP-NFR-01 | Semua aksi tulis memeriksa izin menu di server (Ajukan, Approve); tombol yang disembunyikan di UI tidak menjadi satu-satunya penjagaan `[STD]` |
| RP-NFR-02 | Penomoran batch dan kunci pengajuan aman dari balapan: transaksi dengan penguncian baris dan unique index `[STD]` |
| RP-NFR-03 | Pajak, total, dan dibayarkan dihitung server dengan presisi desimal (BigDecimal) `[STD]` |
| RP-NFR-04 | Daftar Request, antrean, dan Record memakai DataTables server-side `[STD]` |
| RP-NFR-05 | Menu baru **tidak** memberi hak otomatis ke role mana pun; administrator mengatur lewat Role & Permission `[STD]` |
| RP-NFR-06 | Berkas lampiran tidak diterbitkan lewat folder publik; unduhan memeriksa hak dan batas path `[STD]` |
| RP-NFR-07 | Nomor rekening tidak ditulis ke Activity Log `[STD]` |
| RP-NFR-08 | Susunan transfer divalidasi di server dalam transaksi yang sama dengan penerbitan batch; kegagalan membatalkan seluruh pengajuan, nomor batch, dan lampiran `[STD]` |

## 6. Rancangan database `[USULAN]`

| Tabel | Isi |
|---|---|
| `rp_pengajuan` | batch: `nomor` (unik), `status` (menunggu / selesai), `jumlah_dokumen`, `total_dibayarkan`, `submitted_by/date`, `decided_by/date`, audit |
| `rp_pengajuan_detail` | `id_rp_pengajuan` (FK), `id_pengajuan_biaya` (FK `pengajuan_biaya`, RESTRICT), `dpp`, `flag_ppn`, `flag_pph21`, `flag_pph23`, `nilai_ppn`, `nilai_pph`, `dibayarkan`, `keterangan_finance`, `keputusan` (menunggu / disetujui / ditolak), `alasan_tolak`, `id_rp_transfer` (FK `rp_transfer`, RESTRICT; wajib untuk pengajuan baru). Nilai pajak adalah snapshot saat diajukan; menjadi sumber Record |
| `rp_reject_log` | `id_pengajuan_biaya`, `id_rp_pengajuan`, `alasan`, `oleh`, `tanggal`; hanya tambah, tidak diubah |
| `rp_pengajuan_lampiran` | `id_rp_pengajuan_detail`, `nama_file`, `file_path` |
| `rp_transfer` | `id_rp_pengajuan` (FK), `urutan` (unik per batch), `bank`, `no_rek`, `nama`, `admin`, `bearer` (company / recipient), `status` (menunggu / disetujui / dibatalkan), audit. Total dibayarkan, jumlah ke penerima, dan total keluar bank tidak disimpan; dihitung dari detail dan `admin` |

Kunci pengajuan: satu `id_pengajuan_biaya` hanya boleh punya **satu detail aktif** (batch Menunggu, atau batch Selesai dengan keputusan Disetujui); ditegakkan di server dalam transaksi dengan `lockForUpdate`.

Menu: `request_payment` (lihat / tambah = Ajukan), `approval_request_payment` (lihat / approve), `record_request_payment` (lihat). Header `m_pembayaran` `[USULAN]`.

Perubahan tabel yang sudah ada: tidak ada kolom baru di `pengajuan_biaya`; status `paid`, `paid_by`, `paid_date`, `paid_keterangan` dipakai apa adanya.

## 7. Perbedaan dari aplikasi Sendigs `[USULAN]`

| # | Sendigs | Labmania |
|---|---|---|
| 1 | Daftar, ringkasan, ekspor, dan riwayat penolakan tanpa pemeriksaan izin (F-RP-01 dst.) | Semua endpoint memeriksa izin menu |
| 2 | Sumber: view `v_request_payment` dari 8 kategori | Hanya Pengajuan Biaya (Kasbon, Direct Payment) |
| 3 | Satu batch hanya satu company; company diturunkan dari username lewat HRIS/DB konsultan, dengan override hardcode untuk dokumen tertentu | Satu entitas; tidak ada company-lock atau override |
| 4 | Mode legacy (tanpa izin, tanpa AJAX, tanpa penguncian) hidup berdampingan | Tidak ada mode legacy |
| 5 | Transfer per rekening, admin bank, penanggung, gabung transfer; lampiran transfer disimpan sebagai BLOB; status transfer termasuk `paid` dengan voucher (`id_payment`) dan `actual_bearer` | Transfer, rekening, admin, penanggung, dan gabung/pisah ditiru; lampiran per pengajuan sebagai berkas privat; status transfer hanya menunggu / disetujui / dibatalkan; **tanpa voucher dan pembayaran** |
| 6 | Setuju memasukkan dokumen ke `payment_approve` untuk modul pembayaran lain; Paid terjadi di sana | Setuju langsung menandai Paid (Q-RP-03); tanpa `payment_approve` |
| 7 | Snapshot di tabel terpisah `tr_rp_record` | Snapshot disimpan di `rp_pengajuan_detail` |
| 8 | Nomor batch `PGJ-XXXX` dari penghitung `ms_generate` | `PGJ` + yymm + 3 digit, dengan penguncian dan unique index |
| 9 | Pemutus dan pengaju disimpan sebagai username teks | Disimpan sebagai id user |
| 10 | Lampiran di BLOB database | Berkas privat di storage dokumen |
| 11 | Cetak (kasbon, direct payment, cash) tersedia dari daftar | Tidak ada di irisan ini (PB-FR-24 tetap berlaku) |
| 12 | Approver bisa memutuskan dokumen miliknya sendiri | Dilarang untuk batch yang ia ajukan atau yang memuat pengajuannya, kecuali Superadmin |

## 8. Di luar cakupan irisan ini

- **Sumber lain:** Expense Report lebih-expense (ER-FR-11), PR Departemen, Transport, Periodik, Pengembalian PPh. **Refill Petty Cash sudah menjadi sumber** (EPC-RF-01 – EPC-RF-03 di `fr-nfr-expense-petty-cash.md`: kolom `id_refill`, tanpa pajak, rekening diisi Finance, jurnal Dr kas kecil/Cr bank). Ditambahkan sebagai sumber setelah modulnya siap.
- **Voucher BBK, jurnal, dan modul pembayaran** (di Sendigs: `pembayaran_material`, `jurnal_all`); kolom `id_payment` dan `actual_bearer`, serta status transfer `paid`, tidak dibuat.
- **Alur lama Sendigs** (checker, management, `save_payment`, Payment List, Pengembalian Expense), `request_payment_backup`, dan folder root `approval_request_payment`: kode mati atau usang, tidak ditiru.
- **Ekspor Excel dan cetak** dari Record: ditunda.

## 9. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-RP-01 | Apakah PPN 11%, PPh 21 2,5%, dan PPh 23 2% berlaku untuk Pengajuan Biaya Labmania, siapa yang menentukan pajak per pengajuan, dan apakah pembulatan ke atas ke rupiah penuh dapat diterima? (RP-FR-05, hanya `[RE]` Sendigs) |
| Q-RP-02 | Siapa yang mengajukan (Finance) dan siapa yang memutuskan; satu tingkat approver cukup, atau perlu dua tingkat? Apakah Finance boleh mengajukan pengajuan miliknya sendiri? |
| Q-RP-03 | Apakah pengajuan menjadi **Paid** saat batch disetujui (usulan: ya, dengan tanggal bayar dan keterangan dari layar keputusan), atau perlu status antara "Diproses" sampai pembayaran sungguhan dilakukan? Bila perlu status baru, label progres di Pengajuan Biaya dan Monitoring Budget ikut berubah. |
| Q-RP-04 | Setelah modul ini hidup, apakah **Tandai Paid** manual (PB-FR-23, Q-PB-17) dihapus seluruhnya, atau tetap ada untuk koreksi oleh Superadmin? |
| Q-RP-05 | Kapan voucher BBK dan jurnal pembayaran dibutuhkan, dan dengan aturan COA apa (`ms_bank.coa_bank`)? Mode transfer sudah ditiru (D-RP-02: aktif di Sendigs); pertanyaan tersisa hanya sesudah transfer disetujui. Apakah nominal admin dan penanggung admin berlaku untuk Labmania, dan apakah approver boleh mengoreksi rekening (RP-FR-20)? |
| Q-RP-06 | Nama header sidebar dan penempatan tiga menu (Pembayaran › Request Payment, Approval Request Payment, Record Request Payment), atau Approval masuk ke menu utama **Approval** seperti approval lain? |
| Q-RP-07 | Print Pengajuan (PB-FR-24) tetap tersedia dari Pengajuan Biaya setelah modul ini ada, atau pindah ke Request Payment? |

## 10. Draf 3 — semua sumber transaksi non operasi (RP-SRC) · 11-12-2026

**Sumber:** reverse engineering `request_payment`, `approval_request_payment`, `record_request_payment`, dan view `v_request_payment` Sendigs `[RE-K]`. Keputusan pengguna 11-12-2026: Request Payment dan Payment menangani semua sumber yang sudah ada di Labmania; bagian yang membaca `db_consultant_new` (Direct Payment konsultan, kasbon/expense konsultan, `kons_tr_company`, cetak SPK/penawaran) **dilewati**; alur lama Sendigs tidak dikloning.

| ID | Kebutuhan | Sumber |
|---|---|---|
| RP-SRC-01 | Daftar Request menggabungkan dokumen **Approved** semua sumber yang belum terkunci: Pengajuan Biaya (Kasbon, Direct Payment), **Kasbon PR**, **Expense** (Direct Expense, dan Reimburse = Expense Report kasbon dengan selisih negatif), **Transport** (pengajuan), **Periodik** (per item `PI-`), **Refill Petty Cash**. Kolom Kategori, No. Dokumen, tanggal, pemohon, DPP, pajak, dibayarkan; filter Kategori, cari, rentang tanggal; kartu ringkasan per kategori | `[RE-K]` `v_request_payment` |
| RP-SRC-02 | Nilai (DPP) selalu dibaca server dari dokumen sumber: nominal kasbon, total expense, `-selisih` untuk reimburse, total pengajuan transport, nilai item periodik, total refill. Expense Report dengan selisih ≥ 0 (kelebihan kasbon) bukan sumber RP | `[RE-K]` + `[USULAN]` |
| RP-SRC-03 | Pajak (PPN 11%, PPh 21 2,5%, PPh 23 2%, bulat ke atas, PPh 21 menang) berlaku untuk semua kategori kecuali refill (dibayar penuh) | `[RE]` BR-RP-12 |
| RP-SRC-04 | Satu batch boleh berisi beberapa sumber; **refill hanya bersama sesama refill**; satu dokumen hanya satu batch aktif (UNIQUE `(sumber, id_sumber, kunci)`) | `[RE-K]` `Rp_transfer::isRefillTransfer` |
| RP-SRC-05 | Rekening tujuan bawaan dari dokumen sumber (kasbon, expense, transport, periodik per item, pengajuan biaya); refill tanpa rekening, diisi Finance di Atur Pembayaran | `[RE-K]` `resolve_bank_info` |
| RP-SRC-06 | Tolak mencatat riwayat per `(sumber, id_sumber)` dan membuka kunci; dokumen muncul lagi di daftar dengan alasan terakhir | `[RE]` BR-RP-09 |
| RP-SRC-07 | **Status di modul sumber diturunkan dari RP, sumber tidak diubah**: Menunggu Request Payment, Diajukan, Waiting Payment (disetujui approver RP), Ditolak Request Payment (+ alasan), Dibayar (+ nomor PGJ dan Payment). Tampil di Kasbon PR, Expense, Transport; Periodik dan Petty Cash memakai info yang ada | `[USULAN]` (Sendigs membaca `tr_rp_*` langsung) |
| RP-SRC-08 | Tombol cetak dokumen sumber di daftar RP, Approval, dan Record (Kasbon PR, Expense, Transport, Pelaporan Petty Cash); hak menu RP/Approval RP/Record/Payment ikut diizinkan membuka cetak dan detail dokumen sumber; Pengajuan Biaya dan Periodik tanpa cetak | `[RE-K]` `print_url` |
| RP-SRC-09 | **Expense Report hanya dari kasbon yang sudah Dibayar** lewat RP dan Payment; kasbon belum dibayar tidak tampil dan ditolak server | `[RE-K]` `Expense.php:860-866` |
| RP-SRC-10 | Export Excel daftar Request dan Record per transaksi memuat kolom Kategori | `[RE-K]` |

### Rancangan database (draf 3)
`rp_pengajuan_detail` dan `rp_reject_log` mendapat `sumber` (varchar 20) dan `id_sumber` (bigint) mulai migrasi `2026_12_29_090000_rp_sumber.php`, diisi dari kolom lama (`id_pengajuan_biaya`, `id_refill`) yang dipertahankan dan tetap ditulis (dual-write). UNIQUE `uk_rp_detail_sumber_kunci (sumber, id_sumber, kunci)`. Tanpa FK ke sumber baru (polimorfik): integritas lewat kunci baris. Nilai `sumber`: `pengajuan_biaya`, `kasbon_pr`, `expense_direct`, `expense_reimburse`, `transport`, `periodik`, `refill_petty_cash`. Satu referensi numerik dokumen untuk UI = indeks sumber × 10^12 + id (Pengajuan Biaya memakai id apa adanya).

### Perbedaan dari Sendigs (draf 3)
| # | Sendigs | Labmania |
|---|---|---|
| 1 | Hampir semua endpoint RP/Approval/Record/Payment tanpa cek izin (`save_approval`, `save_payment`, `get_data_*`, `set_jurnal`) | Setiap endpoint cek izin menu |
| 2 | Pengaju batch boleh menyetujui batch sendiri | Dilarang untuk pengaju batch dan pemohon dokumen (kecuali Superadmin) |
| 3 | View `v_request_payment` `GROUP BY no_dokumen` memilih baris acak; filter metode bayar/jumlah tidak diterapkan | Query per sumber tanpa GROUP BY, syarat Approved dan layak bayar eksplisit |
| 4 | `tr_rp_pengajuan_d.no_dokumen` tanpa UNIQUE; nomor PGJ tanpa kunci di jalur lama | UNIQUE `(sumber, id_sumber, kunci)`; nomor dikunci |
| 5 | `total_dibayarkan` header tidak dihitung ulang setelah reject parsial | Ditampilkan dari item yang disetujui |
| 6 | Nominal, rekening, kategori dari klien di alur lama | Dibaca server dari sumber |
| 7 | Lampiran BLOB di DB, charset latin1 | Berkas privat, utf8mb4 |
| 8 | Perusahaan, company-lock, dan peta HRIS, nama company dari `kons_tr_company` (`db_consultant_new`) | Satu entitas; semua bagian `db_consultant_new` dilewati |
| 9 | Menu Approval/Record terdaftar dengan izin `Request_Payment.View` | Menu sendiri dengan aksi sendiri |

### Pertanyaan untuk BA (draf 3)
| ID | Pertanyaan |
|---|---|
| Q-RP-08 | Pajak untuk Kasbon PR, Transport, dan Periodik boleh dipotong (Sendigs mengizinkan semua kategori kecuali Pengembalian PPh)? |
| Q-RP-09 | Kelebihan kasbon (selisih Expense Report positif, karyawan mengembalikan uang) dicatat di modul mana? Bukan sumber RP. |
| Q-RP-10 | Cash/PR non-PO, Hutang Petty Cash VUCA/Sustain, dan Pengembalian PPh Sendigs belum ada di Labmania; ditambahkan sebagai sumber bila modulnya dikloning. |
| Q-RP-11 | Plan Cash Flow per PGJ dan paket PDF dokumen (Record Sendigs) ditunda; perlu? |

## 11. Draf 4: Tanggal Dibutuhkan sebagai batas bayar (RP-TDB) · 22-12-2026

Sumber: `input/Invoice & Pengajuan/2026-12-22-tanggal-dibutuhkan-request-payment/` `[TDB]`. Tanpa migrasi.

| ID | Kebutuhan | Sumber |
|---|---|---|
| RP-TDB-01 | Daftar Request Payment menampilkan baris **Dibutuhkan** paling bawah di kolom Tanggal. Urutan daftar tidak berubah | `[TDB-1]`, `[TDB-4]` |
| RP-TDB-02 | Atur Pembayaran, Approval, dan Record per transaksi menampilkan baris yang sama (di bawah nomor dokumen; di Record di bawah tanggal bayar). Export Excel Request Payment mendapat kolom Tanggal Dibutuhkan | `[TDB-1]`; letak `[USULAN]` |
| RP-TDB-03 | Penanda **Lewat** (merah) bila tanggal sudah terlewat, dan hitung mundur (oranye) bila tinggal 3 hari atau kurang; hanya untuk yang belum dibayar. Record tanpa penanda | `[TDB-2]`, `[TDB-3]` |
| RP-TDB-04 | Sumber: Pengajuan Biaya (`tgl_dibutuhkan`); Kasbon PR dari PR asal (Departemen: `pr_departemen_detail.tanggal` paling awal; Stok: `pr_stok_header.tgl_dibutuhkan`; Asset: `pr_asset_detail.tgl_dibutuhkan` paling awal); Invoice PO dari PR item yang masuk PO, tanggal paling awal | `[TDB-4]`; tanggal paling awal `[USULAN]` |
| RP-TDB-05 | Direct Expense, Reimburse Expense, Transport, Periodik, Refill, dan data lama tanpa tanggal tidak menampilkan baris Dibutuhkan | `[TDB-5]` |

Halaman Payment tidak diubah `[TDB-6]`.
