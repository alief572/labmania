# Kebutuhan Fungsional & Non-Fungsional — Asset Planning (Rencana Pembelian Asset dan Approval Dua Level) Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 10-12-2026
- **Sumber:** modul `asset_planning` aplikasi Sendigs Finance `[RE-K]`, dibaca langsung dari kode (`application/modules/asset_planning/controllers/Asset_planning.php`, `models/Budget_asset_model.php`, `views/add.php`, `add_manage.php`, `index.php`, `index_manage.php`) dan dump `backup_sendigs.sql` (skema, menu, permission). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi RE terstruktur (`specs_non_operation_cloning/docs/modules/asset_planning/`) **belum dibuat**; dokumen ini memuat temuannya sendiri. Skema tabel Sendigs diambil dari dump yang bisa tertinggal dari produksi.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Perilaku yang terlihat pengguna ditiru; celahnya ditutup (bagian 6).
- **Paket:** Non Operation. Sidebar: **Budget › Asset Planning**, **Approval Asset Planning Finance**, **Approval Asset Planning Management** (ketiganya kelompok 5).
- **Modul terkait:** Master Departemen (`ms_departemen`), Master COA (`coa_expense` jenis Asset + GL level 5), Role & Permission, Activity Log. Modul hilir **PR Asset belum ada** di Labmania.
- **Database:** `asset_planning`, `asset_planning_log` (migrasi `2026_12_21_090000_asset_planning.php`).

Penomoran memakai awalan **AP-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Satu rencana = satu item asset yang akan dibeli: departemen, periode (bulan, tahun), COA jenis Asset, budget total, qty, keterangan. Rencana disetujui dua tingkat berurutan, **Finance (level 1)** lalu **Management (level 2)**. Hanya rencana berstatus Disetujui yang kelak dapat dipakai modul PR Asset (kolom `no_pr`).

```
Dibuat ─► Menunggu Finance ─ setuju ─► Menunggu Management ─ setuju ─► Disetujui
              │                              │
              └── tolak ─► Ditolak Finance   └── tolak ─► Ditolak Management
                                  │                              │
                                  └─ pengaju revisi + ajukan ulang ─► kembali ke Menunggu Finance
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengaju rencana | `asset_planning`: lihat, tambah, ubah (edit/revisi), hapus |
| Approver level 1 | `approval_asset_planning_finance`: lihat, approve |
| Approver level 2 | `approval_asset_planning_management`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| AP-FR-01 | Daftar semua rencana yang belum dihapus (semua status): Kode, Departemen, Nama Asset + COA, Periode, Budget, Qty, Status; cari (kode, nama asset, departemen, keterangan, COA, pembuat), urut, halaman; terbaru di atas | `[RE-K]` + `[USULAN]` (Sendigs tidak mencari kode dan nama asset, urutan kolom tidak sesuai tampilan) |
| AP-FR-02 | Form rencana: Departemen (aktif), Nama Asset, Bulan, Tahun (2019 sampai tahun depan), COA (hanya COA jenis Asset di Master COA yang ada di GL level 5), Budget total (bilangan bulat, titik ribuan), Qty, Keterangan | `[RE-K]` |
| AP-FR-03 | Nama COA diambil server dari GL, bukan dari isian klien | `[USULAN]` |
| AP-FR-04 | Nomor `PLAyymmNNN`, reset bulanan, dikunci dan unik, batas 999 per bulan | `[RE-K]` + `[USULAN]` |
| AP-FR-05 | Validasi server atas semua isian (nama, departemen aktif, rentang tahun, bulan, COA, budget 1–15 digit, qty 1–6 digit, keterangan maksimal 255); pesan Indonesia | `[USULAN]` (Sendigs tanpa validasi server) |
| AP-FR-06 | Rencana baru berstatus Menunggu Finance dan tercatat di riwayat (`ajukan`) | `[RE-K]` |
| AP-FR-07 | Edit dan hapus hanya saat Menunggu Finance atau Ditolak, hanya oleh pembuat atau Superadmin; hapus bersifat lunak | `[RE-K]` + `[USULAN]` (Sendigs mengizinkan sampai Management dan oleh siapa pun) |
| AP-FR-08 | Antrean level 1 berisi rencana Menunggu Finance; antrean level 2 hanya yang sudah lolos level 1 | `[RE-K]` |
| AP-FR-09 | Keputusan: Setujui atau Tolak. Tolak wajib beralasan. Level 2 tidak dapat dipakai untuk rencana yang belum lolos level 1; keputusan tidak dapat diulang | `[RE-K]` + `[USULAN]` |
| AP-FR-10 | Approver tidak mengubah data rencana (Sendigs: boleh merevisi lewat `rev_*`, lalu tertimpa di level 2) | `[USULAN]` (keputusan pengguna 10-12-2026) |
| AP-FR-11 | Pembuat tidak dapat memutuskan rencananya sendiri di level mana pun, kecuali Superadmin | `[USULAN]` |
| AP-FR-12 | Rencana ditolak dapat direvisi lalu diajukan ulang dari level 1; persetujuan dan alasan tolak di baris utama dibersihkan, tetap ada di riwayat | `[USULAN]` (keputusan pengguna 10-12-2026; Sendigs: status ditolak final) |
| AP-FR-13 | Siapa dan kapan menyetujui tiap level tersimpan terpisah (`app_finance_by/date`, `app_mgmt_by/date`); waktu level 1 tidak ditimpa level 2; penolak dan alasan tersimpan | `[USULAN]` |
| AP-FR-14 | Modal Lihat: data rencana, status, dan riwayat keputusan berurutan (diajukan, ajukan ulang, setuju, tolak + alasan) | `[USULAN]` |
| AP-FR-15 | Antrean memiliki tab Menunggu approval (dengan jumlah) dan Riwayat keputusan level itu | `[RE-K]` |
| AP-FR-16 | Setiap tambah, ubah, ajukan ulang, hapus, setuju, dan tolak tercatat di Activity Log dengan kode rencana | `[STD]` |
| AP-FR-17 | Kolom `no_pr` disediakan (kosong) untuk modul PR Asset; tanpa perilaku di modul ini | `[RE-K]` |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| AP-NFR-01 | Semua endpoint memeriksa izin menu di server; hak level 1 tidak berlaku untuk level 2 dan sebaliknya; tombol tersembunyi bukan kontrol |
| AP-NFR-02 | Keputusan, edit, dan hapus atomik dengan kunci baris; dua keputusan bersamaan atas rencana yang sama hanya satu yang berhasil |
| AP-NFR-03 | Query berparameter, tanpa SQL mentah; teks pengguna tidak dirender sebagai HTML |
| AP-NFR-04 | Bila database GL tidak terjangkau, COA tidak dapat dipilih dan simpan ditolak dengan pesan jelas |
| AP-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`asset_planning` (`id`, `code_plan` unik, `no_pr`, `id_dept` FK `ms_departemen`, `nama_asset`, `tahun`, `bulan`, `coa`, `nm_coa`, `budget` decimal(20,2), `qty`, `keterangan`, `phase`, `app_finance_by/date`, `app_mgmt_by/date`, `tolak_by/date/alasan`, `created_by/date`, `updated_by/date`, `deleted`, `deleted_by/date`). `asset_planning_log` (`asset_planning_id`, `aksi`, `actor`, `date`, `note`). Nama tabel dan kolom inti mengikuti Sendigs agar PR Asset dan migrasi data nanti cocok. Status disimpan eksplisit di `phase` (`menunggu_finance`, `menunggu_management`, `disetujui`, `ditolak_finance`, `ditolak_management`), menggantikan pasangan `status` + `sts_finance` Sendigs.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Approve tanpa cek hak, level, atau status; level 1 bisa dilompati | Hak per level, status harus sesuai level, satu keputusan per tahap |
| 2 | Tidak ada pencatat penyetuju; waktu level 1 ditimpa level 2 | Penyetuju dan waktu per level, plus riwayat |
| 3 | `nm_coa` dari klien dan terhapus di level 2 | Dibaca server dari GL |
| 4 | Revisi approver (`rev_*`) tertimpa dan tidak dipakai PR | Approver tidak mengubah data; kolom tidak dibawa |
| 5 | Edit dan hapus terbuka sampai Management, tanpa cek pembuat | Terkunci setelah lolos Finance; hanya pembuat atau Superadmin |
| 6 | Status ditolak final; reject level 2 memakai kolom "finance" | Bisa revisi dan ajukan ulang; penolak dan level tercatat |
| 7 | Status sembarang diterima, alasan tolak tidak wajib | Hanya setuju atau tolak, alasan wajib |
| 8 | Nomor `MAX()+1` tanpa kunci, tanpa unik, rusak di atas 999 | Dikunci, unik, berhenti di 999 |
| 9 | SQL DataTables dari input mentah, XSS tersimpan | Query berparameter, di-escape |
| 10 | Departemen dari HRIS (varchar) | `ms_departemen` aktif, FK fisik |
| 11 | Teks diubah menjadi huruf kecil saat simpan | Disimpan apa adanya |
| 12 | `budget_pr`, `budget_po`, `terpakai`, `sisa`, `coa_akum`, `close_pr`, `id_costcenter`: salinan atau tanpa pemakai | Tidak dibawa |
| 13 | Kartu hitungan dashboard dengan ID user hardcode | Tidak dibawa |
| 14 | Izin level 1 memakai permission rencana pada view yang sama | Tiga menu, tiga set izin terpisah |

## 7. Di luar cakupan

Modul PR Asset, pengurangan sisa budget oleh PR/PO (Sendigs pun tidak melakukannya), kontrol terhadap budget tahunan COA, penyusutan, kartu dashboard, export, lampiran, notifikasi, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-AP-01 | Siapa pemegang hak Approve level 1 (Finance) dan level 2 (Management)? Di Sendigs hanya ditentukan lewat daftar user hardcode di dashboard |
| Q-AP-02 | Boleh satu orang menyetujui kedua level pada rencana yang sama? Draf: boleh (Sendigs tidak melarang) |
| Q-AP-03 | Edit dan hapus dibatasi ke pembuat atau Superadmin; apakah anggota departemen yang sama perlu boleh mengubah? |
| Q-AP-04 | Revisi dan ajukan ulang setelah ditolak diusulkan menggantikan status final Sendigs; apakah dapat diterima? |
| Q-AP-05 | Ketiga menu ditaruh di sub-menu Budget; apakah menu approval sebaiknya pindah ke Approval Non Operation seperti Approval Perubahan Budget? |
| Q-AP-06 | Perlukah Budget dikontrol terhadap anggaran tahunan COA (`ms_budget`) atau dikurangi oleh PR Asset kelak? |
