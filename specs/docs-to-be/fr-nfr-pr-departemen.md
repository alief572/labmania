# Kebutuhan Fungsional & Non-Fungsional — PR Departemen Labmania · TO BE

- **Versi:** **TO BE** draf 2 — 09-12-2026 (draf 1: 06-12-2026). Draf 2: sumber COA item pindah ke Master COA Expense; menu dan tabel COA PR Departemen dipensiunkan (11-12-2026)
- **Sumber:** hasil reverse engineering modul `non_rutin` (menu *PR Departemen*) aplikasi Sendigs Finance `[RE]` (BR-01 – BR-55, temuan F-xx, keputusan D-xx; kasus golden-master C-xx). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi `[RE]` berada di folder kerja analis `specs_non_operation_cloning/docs/modules/non_rutin/` di root repo dan **belum di-commit**. Sesuai aturan `CLAUDE.md`, sumbernya dinamai dan ditunjuk lewat stub `context/files/non_rutin-re.txt`. Sampai folder itu di-commit, setiap `[RE]` di bawah adalah klaim analis yang dapat diperiksa di lokasi pada stub, bukan kutipan yang dapat dibuka dari dalam `specs/`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Nama tabel, kolom, menu, dan kode di bawah belum disahkan. Perilaku mengikuti aplikasi Sendigs bila tidak dinyatakan lain di bagian 7.
- **Paket:** Procurement. Sidebar: modul **Procurement** › **PR Departemen**; menu utama **Approval** › **Approval PR Dept Finance**, **Approval PR Dept Management**; **Master Data** › **Departemen**
- **Modul terkait:** Role & Permission `docs/fr-nfr.md` FR-54 – FR-58; Activity Log; Master Data (COA `coa_master`, Satuan `ms_satuan`); Master COA Expense `coa_expense` (baris jenis `PR Department` = COA yang boleh dipilih di item)
- **Mockup:** tidak ada di `ui-mockup/produk-to-be/`; UI mengikuti komponen Pengajuan Biaya. Mockup RE `non_rutin/mockup/index.html` hanya acuan susunan kolom dan label.
- **Database:** rancangan di bagian 6; tercatat di `struktur-database-labmania.xlsx` dan halaman *ERD PR Departemen* di `erd.drawio` (usulan, menunggu pengesahan).

Penomoran memakai awalan **PRD-**.

## Penanda sumber

| Penanda | Sumber |
|---|---|
| `[RE]` | perilaku aplikasi Sendigs hasil reverse engineering; kode aturan asli ditulis di kolom Sumber (mis. BR-07) |
| `[STD]` | standar proyek di `AGENTS.md` |
| `[USULAN]` | usulan analis, **belum** dinyatakan klien |

## 1. Ringkasan

Karyawan departemen mengajukan kebutuhan barang atau jasa (**PR Departemen**) berisi satu atau lebih item: COA, qty, estimasi harga, tanggal dibutuhkan. Pengajuan mendapat nomor `PLN…`. **Finance** memeriksa, lalu **Management (Direktur)** menyetujui atau menolak. Setelah Management setuju terbit nomor PR `PRN…`. Pengajuan yang tidak dibutuhkan lagi dapat di-**Close**. Proses pembelian (PO, kasbon, direct payment) berada di modul lain yang **belum ada** di Labmania.

```
Pembuat ─► Menunggu Finance ─ Finance setuju ─► Menunggu Management ─ Management setuju ─► Disetujui (no PR terbit) ─► [pembelian: modul lain]
                  │                                      │
            Finance tolak                          Management tolak
                  └────────────► Ditolak ◄───────────────┘
                                    │ pembuat edit ulang (reset approval)
                                    ▼
                              Menunggu Finance           Kapan saja: Close PR ─► Ditutup
```

## 2. Aktor

| Aktor | Peran |
|---|---|
| Pembuat | Membuat, mengedit (selama belum disetujui), mencetak, dan melihat PR miliknya |
| Finance | Approve atau Reject di antrean Approval PR Dept Finance (hak Approve) |
| Management / Direktur | Approve atau Reject di antrean Approval PR Dept Management (hak Approve); tidak boleh menyetujui PR miliknya sendiri, kecuali Superadmin |
| Pemegang hak Delete menu PR Departemen | Close PR |
| Superadmin | Melihat semua PR di daftar utama, boleh mengedit PR siapa pun yang belum disetujui, dan dikecualikan dari larangan memproses PR miliknya |

## 3. Tabel Use Case

| Kode | Nama Use Case | User | Deskripsi | Output | FR |
|---|---|---|---|---|---|
| UC-85 `[USULAN]` | Membuat / Mengedit PR Departemen | Pembuat | PR Departemen › Tambah → isi departemen, keterangan, tingkat PR, lampiran, item, rekening → Simpan | PR Menunggu Finance | PRD-FR-01 – PRD-FR-08 |
| UC-86 `[USULAN]` | Approve / Reject oleh Finance | Finance | Approval › Approval PR Dept Finance → Review → revisi qty/harga bila perlu → Approve atau Reject | Menunggu Management, atau Ditolak | PRD-FR-09, PRD-FR-10 |
| UC-87 `[USULAN]` | Approve / Reject oleh Management | Direktur | Approval › Approval PR Dept Management → Review → Approve atau Reject | Disetujui (no PR terbit), atau Ditolak | PRD-FR-09, PRD-FR-11 |
| UC-88 `[USULAN]` | Close PR | Pemegang hak Delete | Daftar › Close → alasan → Simpan | Ditutup | PRD-FR-12 |
| UC-89 `[USULAN]` | Cetak PR | Pembuat, approver | Daftar › Print → PDF "PR DEPARTEMEN" | PDF | PRD-FR-13 |

## 4. Kebutuhan Fungsional (FR)

| ID | Kebutuhan | Sumber |
|---|---|---|
| PRD-FR-01 | Validasi simpan di server: minimal 1 item; tiap item wajib nama barang/jasa, COA, qty > 0, estimasi harga > 0. Pesan: "Item barang harus diisi minimal 1 item sebelum menyimpan.", "Nama Barang/Jasa pada item ke-N harus diisi.", "COA pada item ke-N wajib dipilih.", "Qty pada item ke-N harus diisi dan lebih dari 0.", "Est Harga pada item ke-N harus diisi dan lebih dari 0." Departemen, satuan, dan tanggal dibutuhkan wajib di form | `[RE]` BR-01, BR-01b |
| PRD-FR-02 | Nomor pengajuan `PLN` + yymm + 3 digit, urut per bulan, dibuat saat simpan; di atas 999 per bulan **ditolak** | `[RE]` BR-02 `[USULAN]` batas |
| PRD-FR-03 | Pengguna non-Superadmin memakai departemen miliknya bila ditemukan di master Departemen; bila tidak ditemukan, departemen dari form dipakai | `[RE]` BR-04 |
| PRD-FR-04 | Daftar utama: non-Superadmin hanya melihat PR yang dibuatnya; Superadmin melihat semua. Finance dan Management melihat PR lewat antrean masing-masing dan dapat membuka detail dan cetaknya dari sana | `[RE]` BR-05, D-10 |
| PRD-FR-05 | PR hanya boleh diedit selama belum disetujui; edit mengganti seluruh item, mereset approval dan penolakan, dan mengembalikan PR ke antrean Finance. Penegakan di server | `[RE]` BR-06, BR-07 `[USULAN]` penegakan server |
| PRD-FR-06 | Tingkat PR: 1 Normal, 2 Urgent. Urgent tampil di atas pada daftar dan antrean | `[RE]` BR-10 |
| PRD-FR-07 | Rekening bank tujuan (bank, nomor, pemilik) opsional | `[RE]` BR-11 |
| PRD-FR-08 | Lampiran banyak berkas: jpg, jpeg, png, pdf, xls, xlsx, maksimal 5 MB per berkas, disimpan privat; satu berkas gagal membatalkan seluruh simpan; saat edit, berkas lama dapat dipertahankan | `[RE]` BR-12 `[STD]` berkas privat |
| PRD-FR-09 | Keputusan approval hanya Setuju atau Tolak. Approver boleh merevisi **qty dan harga** tiap item; hanya keduanya yang disimpan sebagai nilai revisi, nilai asli tidak berubah. Alasan tolak **tidak wajib** | `[RE]` BR-21, BR-24, BR-25 |
| PRD-FR-10 | Finance Setuju → PR menunggu Management. Finance Tolak → Ditolak. Finance boleh memproses PR miliknya sendiri | `[RE]` BR-20, BR-22, F-11 |
| PRD-FR-11 | Management Setuju → terbit nomor PR `PRN` + yymm + 4 digit (urut per bulan), PR Disetujui. Management Tolak → Ditolak, tanpa nomor PR. Management tidak boleh menyetujui atau menolak PR miliknya, kecuali Superadmin. Hanya PR yang sudah disetujui Finance, belum ditolak dan belum ditutup yang dapat diproses | `[RE]` BR-03, BR-23, BR-26 `[USULAN]` prasyarat Finance |
| PRD-FR-12 | Close PR: PR hilang dari daftar dan antrean. Hanya pemegang hak Delete; alasan wajib; mencatat pelaku dan waktu. Tidak ada buka kembali | `[RE]` BR-30, BR-31 `[USULAN]` pelaku, alasan wajib |
| PRD-FR-13 | Cetak PDF "PR DEPARTEMEN" pada status apa pun: nomor (PR bila ada, kalau tidak pengajuan), tingkat PR, departemen, pembuat, tabel item (nama, spesifikasi, qty, satuan, COA, est harga, est total, tgl dibutuhkan, keterangan), kolom tanda tangan Dibuat dan Disetujui | `[RE]` BR-50 |
| PRD-FR-14 | Daftar utama: kolom No PR, Keterangan PR, Departemen, Tingkat PR, Request By, Tanggal PR Dibuat, Progress PR, Aksi. Urutan: Urgent dulu; menunggu → ditolak → disetujui; belum ber-PR; terbaru. Pencarian: nomor pengajuan, nomor PR, departemen, pembuat, keterangan | `[RE]` BR-52, 02 Antrean |
| PRD-FR-15 | Progress PR menampilkan tiga tahap: "PR — Finance", "PR — Direktur", "Metode Pembelian" dengan label status: "Menunggu Approval — Finance", "Menunggu Approval — Direktur", "Ditolak — Finance", "Ditolak — Direktur", "Menentukan Metode Pembelian" | `[RE]` BR-52, BR-53 kondisi 1–4 |
| PRD-FR-16 | Antrean Finance: PR tidak ditolak, belum ber-PR, belum diproses Finance, belum ditutup. Antrean Management: tidak ditolak, belum ber-PR, sudah diproses Finance, belum ditutup. Urgent dulu, lalu terbaru | `[RE]` 02 Antrean |
| PRD-FR-17 | Master **Departemen** (kode, nama, aktif) dan daftar **COA PR Departemen** (COA `coa_master` yang boleh dipilih di item); server memvalidasi COA item ada di daftar. **Sejak 11-12-2026** daftar COA diambil dari **Master COA Expense** (`coa_expense`, baris jenis `PR Department`); menu dan tabel `pr_departemen_coa` dipensiunkan | `[RE]` BR-09 `[USULAN]` validasi server | **Sejak 10-12-2026** master Departemen diperluas mengikuti modul `departements` Sendigs: kolom **Divisi** (teks, saran dari nilai yang ada) dan **Deskripsi**, dilayani `DepartemenController` (route `/master/departemen`), ubah nyata, Nonaktifkan, nama unik tanpa beda huruf besar kecil, log audit. Company Sendigs tidak dibawa (satu entitas).
| PRD-FR-18 | Setiap tambah, edit, approve, tolak, close, dan unduh lampiran dicatat di Activity Log | `[STD]` `write_log()` |

## 5. Kebutuhan Non-Fungsional (NFR)

| ID | Kebutuhan |
|---|---|
| PRD-NFR-01 | Semua aksi tulis memeriksa izin menu di server; tombol yang disembunyikan di UI tidak menjadi satu-satunya penjagaan `[STD]` |
| PRD-NFR-02 | Penomoran aman dari balapan: dalam transaksi dengan penguncian dan unique index `[STD]` |
| PRD-NFR-03 | Total, qty, dan revisi dihitung server dengan presisi desimal (BigDecimal), bukan nilai klien `[STD]` |
| PRD-NFR-04 | Daftar dan antrean memakai DataTables server-side; paging, pencarian, dan sorting di SQL `[STD]` |
| PRD-NFR-05 | Menu baru **tidak** memberi hak otomatis ke role mana pun; administrator mengatur lewat Role & Permission `[STD]` |
| PRD-NFR-06 | Berkas lampiran tidak diterbitkan lewat folder publik; unduhan memeriksa hak dan batas path `[STD]` |

## 6. Rancangan database `[USULAN]`

| Tabel | Isi |
|---|---|
| `ms_departemen` | `kode`, `nama`, `divisi` (NULL), `deskripsi` (NULL), `aktif`, audit (divisi dan deskripsi sejak 10-12-2026, migrasi `2026_12_17_120000_departemen_divisi_deskripsi`) |
| ~~`pr_departemen_coa`~~ | **Dipensiunkan 11-12-2026** (migrasi `2026_12_11_100000_pensiun_pr_departemen_coa`, tabel di-drop). COA item divalidasi terhadap `coa_expense` jenis `PR Department`; `pr_departemen_detail.id_coa` tetap `coa_master.id` |
| `pr_departemen` | header: `no_pengajuan`, `no_pr`, `id_departemen`, `project_name`, `tingkat_pr`, rekening, `qty`, `harga` (total), `qty_rev`, `harga_rev`, approval dan penolakan Finance/Management, `rejected`, `close_*` (termasuk pelaku dan waktu), `metode_pembelian` (cadangan modul hilir), audit |
| `pr_departemen_detail` | item: `id_pr_departemen`, `nm_barang`, `spec`, `qty`, `id_satuan`, `id_coa`, `harga` (satuan), `qty_rev`, `harga_rev`, `tanggal`, `keterangan`, `kasbon_created` (cadangan modul hilir) |
| `pr_departemen_lampiran` | `id_pr_departemen`, `nama_file`, `file_path` |

Menu: `pr_departemen` (lihat/tambah/ubah/hapus), `approval_pr_dept_finance` (lihat/approve), `approval_pr_dept_management` (lihat/approve), `master_data.departemen`. Menu `pr_departemen_coa` dipensiunkan 11-12-2026.

## 7. Perbedaan dari aplikasi Sendigs `[USULAN]`

| # | Sendigs | Labmania |
|---|---|---|
| 1 | Endpoint tulis tidak memeriksa izin (F-01) | Semua aksi tulis memeriksa izin menu |
| 2 | Edit, approve, close tidak dicek status di server (BR-06, T5, T7) | Status dicek di server; Management hanya PR yang sudah disetujui Finance |
| 3 | Item approval dapat milik PR lain (F-29) | Item divalidasi milik PR yang diproses |
| 4 | Close tanpa pelaku, tanpa alasan wajib (F-17) | Alasan wajib, pelaku dan waktu dicatat |
| 5 | Nomor ke-1000 terpotong diam-diam (F-03) | Ditolak |
| 6 | `sts_app` mentah, nilai `0`, `''`, NULL (F-05) | Status eksplisit |
| 7 | `detail.no_pr` tidak konsisten (F-04) | Nomor PR hanya di header |
| 8 | Teks barang disimpan huruf kecil | Disimpan apa adanya, ditampilkan huruf besar |
| 9 | Edit item tunggal tanpa hitung ulang total (F-07) | Tidak ada; form menyimpan penuh |
| 10 | Tajuk cetak dan penyetuju cadangan hardcode (F-10) | Tajuk dari konfigurasi perusahaan; tanpa penyetuju cadangan |
| 11 | Kolom Perusahaan dari HRIS | Tidak ada |
| 12 | COA tidak divalidasi server (BR-09) | COA divalidasi terhadap daftar COA PR Departemen |
| 13 | Lampiran di folder publik (F-16) | Lampiran privat |
| 14 | Pengecualian larangan setuju sendiri: admin atau user id 7 (F-10) | Superadmin |
| 15 | Progress PR memakai tabel template dan log tahap (F-21) | Tiga tahap tetap; tidak menulis saat daftar dibuka |
| 16 | Satuan dan tanggal dibutuhkan hanya divalidasi di browser (BR-01b) | Juga divalidasi di server (kolom wajib di database) |
| 17 | Edit boleh dilakukan siapa pun yang tombolnya terlihat | Edit hanya pembuat atau Superadmin, dengan hak Ubah pada menu PR Departemen |
| 18 | Antrean approval: kolom PIC dan Created Date terpisah | Kolom disederhanakan (nomor pengajuan, departemen, keterangan, pembuat, tanggal, tingkat, status) |
| 19 | Lampiran tanpa batas jumlah | Maksimal 20 berkas per simpan; maksimal 100 item per PR |
| 20 | `qty_rev` dan `harga_rev` tidak direset saat edit | Direset (item diganti total) |

## 8. Di luar cakupan

- **Modul hilir:** PO, kasbon dari PR Departemen, pembelian cash/direct payment, request payment. Cabang Progress PR yang bergantung padanya (kondisi 5–17 di `non_rutin/02-flow-and-status.md`) ditunda sampai modulnya ada.
- **Alur lama** Head Department dan Cost Control (D-01).
- **Migrasi data PR Sendigs: tidak dilakukan** (keputusan pengguna 06-12-2026, Labmania mulai kosong). Bila kelak diminta, perlu pemetaan id user, departemen, COA, dan satuan Sendigs ke Labmania, serta penanganan 33 item dengan `harga_rev` salah faktor 1000 dan 1 PR bertanda `rejected` yang sebenarnya disetujui (`non_rutin/06-findings.md` F-19, F-23). Lihat Q-PRD-06.

## 9. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PRD-01 | Apakah modul PR Departemen memang bagian dari Labmania, dan apakah susunan menu (Procurement, Approval) dapat diterima? |
| Q-PRD-02 | Siapa yang mengelola master Departemen dan baris COA jenis `PR Department` di Master COA? |
| Q-PRD-03 | Apakah alasan tolak tetap tidak wajib seperti Sendigs (PRD-FR-09)? |
| Q-PRD-04 | Apakah Finance boleh menyetujui PR miliknya sendiri seperti Sendigs (PRD-FR-10)? |
| Q-PRD-05 | **Proses setelah PR Disetujui.** Apakah PR yang Disetujui perlu masuk ke modul pembelian Labmania, dan kapan modulnya disiapkan? Bila ya, mohon jawab: (a) metode apa saja yang ada (di Sendigs: PO, Kasbon, Direct Payment) dan siapa yang memilih metode; (b) apakah kasbon/pembayaran dibuat per **item** PR (di Sendigs kasbon menunjuk `id` item, sehingga id item harus stabil sejak PR disetujui; di Labmania edit hanya boleh sebelum Disetujui, jadi syarat itu terpenuhi); (c) nilai mana yang dipakai hilir, **qty/harga yang diajukan** (perilaku Sendigs) atau **qty/harga revisi approver**; (d) apakah status PR di daftar perlu mengikuti dokumen hilir (kondisi 5–17 di `non_rutin/02-flow-and-status.md`) atau cukup berhenti di "Menentukan Metode Pembelian". Kolom yang disiapkan untuk hilir: `pr_departemen.no_pr`, `pr_departemen.metode_pembelian` (nullable, belum ditulis), `pr_departemen_detail.kasbon_created` (nullable, belum ditulis). |
| Q-PRD-06 | **Data PR lama Sendigs.** Keputusan sementara pengguna: tidak dimigrasi, Labmania mulai kosong. Apakah BA setuju? Bila tidak, mohon tetapkan pemetaan departemen, COA, satuan, dan pembuat, serta perlakuan data anomali (F-19 dan F-23). |
