# Kebutuhan Fungsional & Non-Fungsional — Budget Periodik dan Approval Perubahan Budget Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 20-12-2026
- **Sumber:** hasil reverse engineering modul `budget_periodik` (menu *Budget Pembayaran Periodik*) dan `approval_perubahan_budget` (menu *Approval Perubahan Budget*) aplikasi Sendigs Finance `[RE]` (BR-BP-01 – BR-BP-10, BR-APB-01 – BR-APB-08, temuan F-BP-01 – F-BP-11, keputusan D-BP-01, pertanyaan Q-BP-01, Q-BP-02). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi `[RE]` ada di `specs_non_operation_cloning/docs/modules/budget_periodik/` (belum di-commit); stub `specs/context/files/budget_periodik-re.txt`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Sendigs menetapkan clone identik 100% termasuk celah; Labmania meniru perilaku yang terlihat pengguna dan menutup celahnya (bagian 6).
- **Paket:** Non Operation. Sidebar: **Budget › Budget Periodik**; **Approval Non Operation › Approval Perubahan Budget**.
- **Modul terkait:** Master Departemen (`ms_departemen`), Master COA (GL level 5), Role & Permission, Activity Log. Modul hilir Pengajuan Pembayaran Periodik (`pengajuan_rutin`, lihat `fr-nfr-pengajuan-periodik.md`) sudah ada sejak 11-12-2026; pembaca `ms_budget` lain **belum ada** di Labmania.
- **Database:** `ms_budget_rutin`, `tr_budget_bg`, `tr_budget_bg_line`, `ms_budget` (migrasi `2026_12_20_090000_budget_periodik.php`).

Penomoran memakai awalan **BP-**. Penanda: `[RE]` perilaku Sendigs, `[RE-K]` dibaca dari kode, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

**Budget Periodik** adalah master item pembayaran rutin per departemen: Post Pengeluaran (COA), nama, bulanan atau tahunan dengan jadwal, perkiraan biaya, masa berlaku (selalu atau n kali), dan status aktif. Master **tidak pernah diubah langsung**: perubahan diisi di form lalu **diajukan sebagai BG-YYMM-NNN** (baris `new`, `edit`, `off`, `on`). **Approval Perubahan Budget** memutuskan tiap baris (Approve atau Reject beralasan); baris yang disetujui langsung diterapkan ke master. **Proses Budget** menghitung anggaran bulanan per COA tahun berjalan dari semua item yang masih berlaku.

```
Daftar per departemen ── Edit ─► form item ── Ajukan n perubahan ─► BG-YYMM-NNN (pending, form terkunci)
                                                                        │
                       Approval Perubahan Budget: putuskan per baris ◄──┘
                       Approve ─► master berubah   Reject (alasan wajib) ─► master tetap     ──► BG selesai
Proses Budget ─► ms_budget tahun berjalan (kategori PEMBAYARAN PERIODIK)
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pengelola budget | `budget_periodik`: lihat (daftar dan modal), tambah (form dan ajukan BG), ubah (Proses Budget) |
| Pemutus perubahan (Direktur/Management) | `approval_perubahan_budget`: lihat, approve |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| BP-FR-01 | Daftar per departemen yang punya master atau BG pending: Item aktif, Budget/bulan, Budget/tahun (dari master + usulan BG pending), Status (Menunggu approval + nomor BG, atau Aktif + keputusan terakhir); pencarian, urut, halaman | `[RE]` BR-BP-02, BR-BP-03 |
| BP-FR-02 | Item aktif = aktif dan masa berlaku belum habis; ringkasan menjumlah perkiraan biaya item aktif per tipe | `[RE]` BR-BP-02 |
| BP-FR-03 | Modal Lihat: ringkasan, tabel master (jadwal, masa berlaku terpakai, status Aktif/Selesai/Nonaktif), riwayat BG terbaru dulu dengan keputusan per baris | `[RE]` BR-BP-04 |
| BP-FR-04 | Pilihan "Tambah atau ubah budget departemen" dari departemen aktif; departemen dengan BG pending ditandai dan tidak dapat dibuka | `[RE]` BR-BP-05 + `[USULAN]` |
| BP-FR-05 | Form item: Post Pengeluaran (pilih dari COA GL level 5), Nama, Bulanan/Tahunan, Jadwal (tanggal 1–31 atau tanggal tahunan), Perkiraan Biaya, Masa Berlaku (Selalu/Terbatas n kali), Sudah dibayar sebelumnya (item baru), Status; hapus baris baru, Nonaktifkan/Aktifkan item lama | `[RE]` BR-BP-05 |
| BP-FR-06 | Selama ada BG pending, form terkunci dengan banner menuju Approval Perubahan Budget | `[RE]` BR-BP-05 |
| BP-FR-07 | Ajukan: validasi berurutan (data valid, kepemilikan baris, nama, biaya > 0, masa berlaku tidak kurang dari terpakai, COA, jadwal, tidak ada BG pending, ada perubahan); pesan Indonesia seperti Sendigs | `[RE]` BR-BP-06, BR-BP-07 |
| BP-FR-08 | Perubahan dihitung per baris: baru, ubah (daftar field berubah), nonaktifkan, aktifkan (hanya status berubah); toleransi nilai 0,005; baris master yang tidak dikirim dianggap tidak berubah | `[RE]` BR-BP-08 |
| BP-FR-09 | Nomor `BG-YYMM-NNN` reset bulanan, dikunci, unik, batas 999; BG dan barisnya tersimpan atomik; maksimal satu BG pending per departemen | `[RE]` BR-BP-08 + `[USULAN]` |
| BP-FR-10 | Post Pengeluaran (header dan baris) wajib ada di GL level 5; nilai "0" dan akun header ditolak | `[USULAN]` (F-BP-03) |
| BP-FR-11 | Proses Budget (hak ubah): hitung ulang kategori PEMBAYARAN PERIODIK tahun berjalan dari semua master berlaku di seluruh departemen: bulanan ke tiap bulan, tahunan ke bulan jadwalnya; total = jumlah 12 bulan; baris (tahun, COA) dibuat bila belum ada; baris lama tanpa item dinolkan; kategori lain tidak disentuh | `[RE]` BR-BP-10 + `[USULAN]` (F-BP-01, F-BP-02, F-BP-05, F-BP-06) |
| BP-FR-12 | Antrean Approval: tab Menunggu approval (satu baris per BG pending, jumlah di judul tab) dan Riwayat keputusan (satu baris per baris BG diputuskan); cari, urut, halaman | `[RE]` BR-APB-02 |
| BP-FR-13 | Modal Lihat BG: sebelum → sesudah per field; tombol Proses approval hanya bila pending dan pengguna berhak dan bukan pengaju | `[RE]` BR-APB-03 |
| BP-FR-14 | Layar keputusan: semua baris bawaan Setuju, Setujui semua/Tolak semua, alasan wajib untuk Tolak, konfirmasi dengan jumlah setuju/tolak | `[RE]` BR-APB-08 |
| BP-FR-15 | Keputusan: hanya `A` atau `R`; semua baris wajib diputuskan; Reject wajib beralasan; BG yang sudah diputuskan tidak dapat diubah; atomik | `[RE]` BR-APB-04 + `[USULAN]` (F-BP-04) |
| BP-FR-16 | Baris disetujui diterapkan ke master (baru → tambah, lainnya → ubah field yang berubah); masa berlaku baru tidak boleh kurang dari terpakai saat keputusan, bila ya seluruh keputusan dibatalkan | `[RE]` BR-APB-05, BR-APB-07 |
| BP-FR-17 | Pengaju BG tidak dapat memutuskan BG-nya sendiri (kecuali Superadmin) | `[USULAN]` |
| BP-FR-18 | Setiap ajukan, putusan, dan Proses Budget tercatat di Activity Log dengan nomor BG atau tahun | `[STD]` (F-BP-07) |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| BP-NFR-01 | Semua endpoint memeriksa izin menu di server; tombol yang disembunyikan bukan kontrol |
| BP-NFR-02 | Ajukan dan putusan atomik dengan kunci baris; dua permintaan bersamaan untuk departemen yang sama tidak membuat dua BG pending |
| BP-NFR-03 | Angka uang memakai aritmetika desimal presisi; query berparameter, tanpa SQL mentah (menutup F-BP-07) |
| BP-NFR-04 | Teks pengguna tidak dirender sebagai HTML |
| BP-NFR-05 | Bila database GL tidak terjangkau, form tetap tampil (kode COA saja) dan ajukan ditolak dengan pesan jelas |
| BP-NFR-06 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`ms_budget_rutin` (`id`, `departement` FK `ms_departemen`, `coa`, `nama`, `tipe`, `tanggal` varchar ("1".."31" atau `MM/DD/YYYY`), `nilai`, `masa_berlaku`, `masa_awal`, `aktif`, `kode_id`, `boleh_ulang_periode`, audit); `tr_budget_bg` (`no_bg` unik, `departement`, `status` pending|done, `created_by/date`, `decided_date`); `tr_budget_bg_line` (`kind`, `id_budget`, `before_json`, `after_json`, `fields`, `decision`, `note`, `decided_by/date`); `ms_budget` minimal (`tahun`, `coa`, `kategori`, `bulan_1..12`, `total`, audit; unik tahun + COA + kategori). Nama tabel dan kolom inti mengikuti Sendigs agar `pengajuan_rutin`, `pembayaran_rutin`, dan jurnal nanti cocok; id master tidak pernah diganti.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Departemen dari HRIS, varchar | `ms_departemen` aktif, FK fisik |
| 2 | Nomor BG dari `ms_periodik_counter` | Nomor BG dikunci dan unik tanpa tabel counter |
| 3 | COA semua akun GL, "0" lolos (F-BP-03) | Wajib GL level 5 |
| 4 | Nilai keputusan selain `R` dianggap setuju (F-BP-04) | Hanya `A`/`R` |
| 5 | Pengaju boleh memutuskan BG sendiri | Dilarang kecuali Superadmin |
| 6 | Proses Budget menimpa `total` dengan nilai x 12 item terakhir (F-BP-01) | `total` = jumlah 12 bulan, item dijumlah per COA |
| 7 | Item tahunan selalu masuk bulan 1 (F-BP-02) | Bulan dari jadwal `MM/DD/YYYY` |
| 8 | Proses Budget tidak memeriksa masa berlaku (F-BP-05) | Hanya item aktif dan belum habis ikut, sama seperti ringkasan |
| 9 | Hanya mengubah baris `ms_budget` yang sudah ada (F-BP-06) | Baris (tahun, COA, kategori) dibuat bila belum ada |
| 10 | SQL disambung mentah, `trans_complete` ganda (F-BP-07) | Query berparameter, satu transaksi |
| 11 | Alokasi persen per `kode_id` dipakai Proses Budget tanpa UI | Tidak dibawa; item dianggarkan ke COA-nya |
| 12 | Pelaku berupa username | `id_user`; pengaju dan pemutus tercatat di master item baru (F-BP-10) |
| 13 | Pemakaian pembayaran dari `pengajuan_rutin` | Terisi dari Pengajuan Pembayaran Periodik lewat `BudgetPeriodik::usage()` (sebelumnya nol); tanpa pengajuan tetap nol |
| 14 | Izin Add untuk form dan Manage untuk Proses Budget | lihat, tambah (form + ajukan), ubah (Proses Budget); approval: lihat, approve |
| 15 | HTML mentah di beberapa tempat | Di-escape |

## 7. Di luar cakupan

Modul `pembayaran_rutin` legacy, alokasi persen (`ms_budget_rutin_alokasi`), pembaca `ms_budget` lain (monitoring anggaran), migrasi data Sendigs, dan jurnal periodik.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-BP-01 | Apakah Proses Budget masih dipakai untuk anggaran? Di Labmania hasilnya belum dibaca modul mana pun |
| Q-BP-02 | Siapa pemegang hak Approve Perubahan Budget? Usulan: Direktur/Management, bukan pengaju |
| Q-BP-03 | Pengaju tidak boleh memutuskan BG sendiri (usulan); apakah dapat diterima? |
| Q-BP-04 | Format jadwal tahunan `MM/DD/YYYY` dipertahankan demi kompatibilitas hilir walau tahunnya tidak bermakna; ganti dengan bulan + tanggal terpisah? |
| Q-BP-05 | Item yang di Sendigs memakai alokasi persen (`kode_id`) akan dianggarkan penuh ke COA item; perlu fitur alokasi? |
