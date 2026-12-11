# Kebutuhan Fungsional & Non-Fungsional — Master Petty Cash Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 19-12-2026
- **Sumber:** hasil reverse engineering modul `petty_cash_master` (menu *Master Petty Cash*) aplikasi Sendigs Finance `[RE]` (BR-PCM-01 – BR-PCM-16, temuan F-PCM-01 – F-PCM-13, keputusan D-PCM-01, pertanyaan Q-PCM-01, Q-PCM-02). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi `[RE]` ada di `specs_non_operation_cloning/docs/modules/petty_cash_master/` (belum di-commit); stub `specs/context/files/petty_cash_master-re.txt`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Sendigs menetapkan clone identik 100% termasuk celah; Labmania meniru perilaku yang terlihat pengguna dan menutup celahnya (bagian 6).
- **Paket:** Non Operation. Sidebar: **Budget › Master Petty Cash** (permintaan pengguna 19-12-2026).
- **Modul terkait:** Master COA (GL `coa_master` level 5), Budget Stock (sub-menu yang sama), Role & Permission, Activity Log. Modul hilir `expense_petty_cash` (pencatatan, budget, jurnal, pelaporan) **belum ada** di Labmania.
- **Database:** `ms_petty_cash`, `ms_petty_cash_detail` (migrasi `2026_12_19_090000_petty_cash_master.php`).

Penomoran memakai awalan **PCM-**. Penanda: `[RE]` perilaku Sendigs, `[RE-K]` dibaca dari kode, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Satu halaman daftar **master petty cash** dengan modal tambah, ubah, dan lihat. Satu master berisi **header** (nama, keterangan, COA Petty Cash = akun kas utama) dan **baris detail** (COA biaya, jenis pengeluaran, nominal budget). **Total budget** = jumlah nominal detail, dihitung server. Master ini nanti dibaca modul pencatatan dan pelaporan petty cash (budget, pilihan COA pencatatan, COA jurnal kas); modul itu di luar cakupan.

## 2. Aktor

| Aktor | Hak menu `master_data.petty_cash` |
|---|---|
| Pengelola master | lihat (daftar dan modal lihat), tambah, ubah, hapus |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PCM-FR-01 | Daftar master (server-side): No, Nama, Keterangan, COA Petty Cash ("kode - nama"; kode saja bila tidak ada di GL), Aksi (Lihat, Edit, Hapus sesuai hak) | `[RE]` BR-PCM-01 – BR-PCM-03 |
| PCM-FR-02 | Pencarian daftar pada nama, keterangan, dan kode COA; jumlah hasil terfilter benar | `[RE]` BR-PCM-03 + `[USULAN]` (F-PCM-04) |
| PCM-FR-03 | Tambah/ubah lewat modal: Nama, Keterangan, COA Petty Cash (pilih lewat pencarian COA), tabel Detail COA (COA, Jenis Pengeluaran, Nominal), Tambah Baris, hapus baris (minimal 1 baris), callout Total Budget | `[RE]` BR-PCM-04, BR-PCM-15, BR-PCM-16 |
| PCM-FR-04 | Validasi berurutan, pesan Indonesia: nama, keterangan, COA Petty Cash, minimal 1 baris, COA tiap baris, jenis pengeluaran tiap baris, nominal tiap baris (menyebut nomor baris) | `[RE]` BR-PCM-05 + `[USULAN]` |
| PCM-FR-05 | COA Petty Cash dan COA tiap baris detail wajib ada di GL level 5; pilihan COA menampilkan semua akun level 5 dan dapat disaring dengan mengetik nomor atau nama | `[RE]` BR-PCM-04, BR-PCM-05 + `[USULAN]` (F-PCM-09, F-PCM-12) |
| PCM-FR-06 | Nominal bilangan bulat > 0, maksimal 15 digit; titik pemisah ribuan diterima; notasi lain ("1e3", "1.500,75") ditolak | `[RE]` BR-PCM-06 + `[USULAN]` (F-PCM-09) |
| PCM-FR-07 | Total budget = jumlah nominal, dihitung server; nilai dari klien diabaikan | `[RE]` BR-PCM-08 |
| PCM-FR-08 | Ubah mengganti seluruh baris detail dan mencatat pengubah dan waktu; id yang tidak ada ditolak (404), tanpa detail yatim | `[RE]` BR-PCM-11 + `[USULAN]` (F-PCM-05) |
| PCM-FR-09 | Nama master unik di antara master yang belum dihapus (tanpa beda huruf besar/kecil) | `[USULAN]` |
| PCM-FR-10 | Hapus lunak lewat DELETE: master hilang dari daftar, baris tetap tersimpan, nama dapat dipakai lagi; master yang sudah dipakai pencatatan Petty Cash ditolak dihapus (modul `expense_petty_cash` ada) | `[RE]` BR-PCM-13 + `[USULAN]` (F-PCM-07) |
| PCM-FR-11 | Setiap tambah, ubah, dan hapus tercatat di Activity Log | `[STD]` (F-PCM-08) |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| PCM-NFR-01 | Semua endpoint (daftar, lihat, pencarian COA, simpan, ubah, hapus) memeriksa izin menu di server (menutup F-PCM-02) |
| PCM-NFR-02 | Simpan atomik dengan kunci baris header; angka uang memakai aritmetika desimal presisi |
| PCM-NFR-03 | Teks pengguna tidak dirender sebagai HTML (menutup F-PCM-06) |
| PCM-NFR-04 | Bila database GL tidak terjangkau, daftar tetap tampil (kode COA saja) dan simpan ditolak dengan pesan jelas |
| PCM-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`ms_petty_cash` (`id`, `nama`, `keterangan`, `coa_petty_cash`, `total_budget` decimal(15,0), `approver` nullable, audit created/updated/deleted); `ms_petty_cash_detail` (`id`, `petty_cash_id` FK, `coa_code`, `jenis_pengeluaran`, `nominal` decimal(15,0)). Nama tabel dan kolom mengikuti Sendigs agar modul hilir dan migrasi data cocok. Kontrak hilir (05-interfaces): modul pencatatan memakai master berid terkecil, COA kas bawaan `1101-01-02` bila `coa_petty_cash` kosong, dan `approver` > 0 sebagai approver pelaporan.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | `get_data` dan `save` tanpa izin (F-PCM-02) | Semua endpoint cek izin menu |
| 2 | Hapus permanen, GET diterima, tanpa cek pemakaian (F-PCM-07) | Hapus lunak lewat DELETE |
| 3 | `coa_petty_cash` belum ada di produksi (F-PCM-01) | Kolom ada sejak awal |
| 4 | `approver` NOT NULL tanpa default, tersimpan 0 (F-PCM-03) | Nullable, tidak diisi form |
| 5 | COA detail tidak divalidasi (F-PCM-09) | COA header dan detail wajib GL level 5; jenis pengeluaran wajib |
| 6 | Nominal menerima `1e3` dan membuang koma desimal | Bilangan bulat > 0 saja |
| 7 | Ubah id tak ada "berhasil" dan membuat detail yatim (F-PCM-05) | 404; FK fisik |
| 8 | `recordsFiltered` salah (F-PCM-04) | Hitungan benar |
| 9 | HTML mentah di tabel dan form (F-PCM-06) | Di-escape |
| 10 | `created_on`/`modified_on` bertipe date (F-PCM-10) | dateTime |
| 11 | Nama tidak unik | Nama unik di antara master aktif |
| 12 | Audit tidak tertulis (F-PCM-08) | `write_log` tiap tulis |
| 13 | Pilihan COA = seluruh GL | Semua akun GL level 5 (dapat disaring) |
| 14 | Backfill COA Petty Cash `1101-01-02` | Tidak ada backfill; pengguna memilih |

## 7. Di luar cakupan

Modul `expense_petty_cash` (pencatatan, budget, jurnal, pelaporan), migrasi data Sendigs, tutorial driver.js, dan `GetPettyCashCombo*` di `All_model`.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PCM-01 | `approver` di master masih dibutuhkan (Q-PCM-02 Sendigs)? Kolom dipertahankan nullable untuk pelaporan |
| Q-PCM-02 | Hapus lunak dan nama unik (usulan) dapat diterima? |
| Q-PCM-03 | Pilihan COA dibatasi GL level 5 (Sendigs: seluruh GL); apakah akun kas (`1101-01-02`) level 5? |
| Q-PCM-04 | Pemeriksaan pemakaian sebelum hapus ditambahkan saat modul pencatatan Petty Cash ada |
