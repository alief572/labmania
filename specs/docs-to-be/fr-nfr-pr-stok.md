# Kebutuhan Fungsional & Non-Fungsional — PR Stok dan Approval PR Stok Management Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 18-12-2026
- **Sumber:** hasil reverse engineering modul `request_pr_stok` (menu *PR Stok*) dan `app_pr_stock` (menu *Approval PR Stock Management*) aplikasi Sendigs Finance `[RE]` (BR-PRS-01 – BR-PRS-21, F-PRS-01 – F-PRS-22; BR-APS, F-APS-01 – F-APS-15; keputusan D-PRS-01, D-APS-01). Bukan permintaan BA Labmania.
- **Catatan sumber:** materi `[RE]` ada di `specs_non_operation_cloning/docs/modules/request_pr_stok/` dan `.../app_pr_stock/` (belum di-commit); stub `specs/context/files/pr_stok-re.txt`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.** Sendigs menetapkan clone identik 100% termasuk bug; Labmania **meniru perilaku yang terlihat pengguna dan menutup celahnya** (bagian 6).
- **Paket:** Non Operation. Sidebar: **Purchase Request › PR Stok**; **Approval Non Operation › Approval PR Stok Management**.
- **Modul terkait:** Budget Stock (`fr-nfr-budget-stock.md`: kebutuhan dan harga), Stock Category, Stock Master (`accessories`), Price Reference, Role & Permission, Activity Log.
- **Database:** `pr_stok_header`, `pr_stok_detail`, `warehouse_stock` (migrasi `2026_12_18_100000_pr_stok.php`).

Penomoran memakai awalan **PRS-**. Penanda: `[RE]` perilaku Sendigs, `[RE-K]` dibaca dari kode, `[STD]` standar `AGENTS.md`, `[USULAN]` usulan analis.

## 1. Ringkasan

Pengguna memilih **kategori** barang stok di layar **Re-Order Point Stok**. Tiap barang aktif menampilkan kebutuhan 1 bulan (Budget Stock), stok gudang, Max Stock (1,5 × kebutuhan), dan kolom Propose. **Purchase Request** membuat satu PR berisi barang berpropose > 0, bernomor `P{yymm}{5}` dan `PR{yymm}{5}`. **Management** (Direktur) menyetujui atau menolak di antrean approval. PR ditolak dapat diedit pembuatnya lalu diajukan ulang. PR disetujui lanjut ke tahap **Metode Pembelian** (modul hilir, belum ada).

```
Pembuat ─► Menunggu Approval Management ─ setuju ─► Disetujui (barang tercentang Y, lainnya D) ─► [metode pembelian: modul lain]
                      │
                    tolak (alasan wajib) ─► Ditolak ─ edit + ajukan ulang ─► Menunggu Approval Management
Close PR (alasan wajib) kapan saja sebelum Ditutup
```

## 2. Aktor

| Aktor | Hak menu |
|---|---|
| Pembuat PR | `pr_stok`: lihat, tambah, ubah (edit PR sendiri), hapus (Close PR sendiri) |
| Management / Direktur | `approval_pr_stok_management`: lihat, approve |
| Superadmin | melihat semua PR, edit dan Close PR siapa pun, memproses PR miliknya sendiri |

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PRS-FR-01 | Daftar PR Stok: PR belum ditutup; non-Superadmin hanya PR sendiri; kolom No PR, Kategori, Nama Barang + Qty Pack, Dibutuhkan, Tingkat, Request By, Request Date, Progress, Action (Lihat, Edit, Cetak, Close). Urutan tetap: Urgent dulu, lalu menunggu, ditolak, disetujui, terbaru | `[RE]` BR-PRS-02, BR-PRS-03 |
| PRS-FR-02 | Form Re-Order Point: Tingkat PR (Normal/Urgent), Tanggal Dibutuhkan (default tanggal 20 bulan depan), Category; tabel barang aktif kategori dengan Kebutuhan 1 Bulan, Stock, Max Stock, Propose, Unit, Pack, Keterangan, Price Reference, Total Price; Nilai Budget dan Nilai Pengajuan | `[RE]` BR-PRS-05, BR-PRS-06 |
| PRS-FR-03 | Kebutuhan = jumlah `kebutuhan_month` semua Budget Stock barang itu; Stock = jumlah stok semua gudang stok aktif; Max Stock = pembulatan atas 1,5 × kebutuhan | `[RE]` BR-PRS-06 + `[USULAN]` (stok jumlah semua gudang, Sendigs: gudang id 1) |
| PRS-FR-04 | **Update Otomatis** mengisi Propose = `max(ceil(1,5 × kebutuhan − stok), 0)` dibatasi Max untuk semua barang; **Clear Propose Request** mengosongkan semuanya. Keduanya bekerja di layar sampai PR dibuat | `[RE]` BR-PRS-10, BR-PRS-11 + `[USULAN]` |
| PRS-FR-05 | Propose tidak boleh melebihi Max Stock; barang tanpa kebutuhan (Max 0) tidak dapat diajukan; ditegakkan di server | `[RE]` BR-PRS-08 (klien) + `[USULAN]` (server) |
| PRS-FR-06 | Purchase Request membuat header + detail dari barang berpropose > 0; minimal 1 barang. Qty Pack = Qty ÷ konversi; harga snapshot = harga Budget Stock bila > 0, selain itu `price_ref_use` master | `[RE]` BR-PRS-13, BR-PRS-14 |
| PRS-FR-07 | Nomor `P{yymm}{5}` (pengajuan) dan `PR{yymm}{5}` (PR), reset bulanan, dikunci, unik; tidak dipotong diam-diam | `[RE]` BR-PRS-12 + `[USULAN]` |
| PRS-FR-08 | Nilai Budget (jumlah kebutuhan × harga barang aktif kategori), Nilai Pengajuan (jumlah propose × harga), total qty dihitung **server**; kiriman klien diabaikan | `[USULAN]` (F-PRS-06, F-PRS-11) |
| PRS-FR-09 | Detail PR: header, Nilai Budget/Pengajuan, progress, status approval, tabel barang (Kebutuhan, Stock, Qty Pack, Qty, harga, total, keterangan, status Waiting/Approved/Rejected) | `[RE]` BR-PRS-16 |
| PRS-FR-10 | Edit PR oleh pembuat atau Superadmin (hak ubah) hanya sebelum Disetujui dan Ditutup: tanggal, tingkat, barang dan propose; menaikkan revisi dan mengosongkan approval/penolakan | `[RE]` BR-PRS-18 + `[USULAN]` (tombol Edit, cek status) |
| PRS-FR-11 | Approval Management: antrean PR menunggu; layar memeriksa dengan dropdown Approve/Reject. **Approve**: minimal 1 barang dicentang; tercentang = Approved, lainnya = Rejected; keterangan tersimpan. **Reject**: alasan wajib, seluruh PR ditolak | `[RE]` BR-APS + `[USULAN]` |
| PRS-FR-12 | PR hanya dapat diputuskan saat Menunggu Management; pembuat tidak dapat memproses PR sendiri (kecuali Superadmin) | `[USULAN]` (F-APS-03, F-APS-05) |
| PRS-FR-13 | Close PR: hak hapus, hanya pembuat atau Superadmin, alasan wajib; PR hilang dari daftar dan antrean, tidak dapat dibuka kembali; pelaku dan waktu dicatat | `[RE]` BR-PRS-20 + `[USULAN]` |
| PRS-FR-14 | Cetak PDF: No. PR, tanggal PR, tanggal dibutuhkan, baris barang (spesifikasi, tipe, stok, kebutuhan, permintaan, pack, harga, total), grand total, penandatangan Mengajukan/Menyetujui dengan nama dan tanggal persetujuan sebenarnya | `[RE]` BR-PRS-17 + `[USULAN]` |
| PRS-FR-15 | Progress PR dua tahap: PR — Direktur, Metode Pembelian; tanpa efek tulis saat daftar dibuka | `[RE]` 02-flow + `[USULAN]` (F-PRS-13) |
| PRS-FR-16 | Setiap tulis (tambah, edit, approve, reject, close, cetak) tercatat di Activity Log dengan nomor PR | `[STD]` |
| PRS-FR-17 | Saat Price Reference disetujui, harga dan total semua baris Budget Stock barang itu ikut diperbarui | `[RE]` BR-RF-16 |

## 4. Kebutuhan non-fungsional

| ID | Kebutuhan |
|---|---|
| PRS-NFR-01 | Semua halaman dan endpoint memeriksa izin menu di server; kepemilikan dicek untuk edit dan Close (menutup F-PRS-01, F-PRS-02) |
| PRS-NFR-02 | Angka uang dan qty memakai aritmetika desimal presisi; propose maksimal 2 desimal, tidak negatif |
| PRS-NFR-03 | Tulis atomik dengan kunci baris; nomor unik di level database (unique) |
| PRS-NFR-04 | Draf propose tidak disimpan di master barang; dua pengguna di kategori yang sama tidak saling menimpa dan tidak ada PR dobel dari isian tersisa (menutup F-PRS-03, F-PRS-18) |
| PRS-NFR-05 | Menu baru tidak diberi hak otomatis |

## 5. Rancangan database

`pr_stok_header` (`no_pengajuan` unique, `no_pr` unique, `id_category`, `tgl_pr`, `tgl_dibutuhkan`, `tingkat_pr`, `qty_propose`, `nilai_budget`, `nilai_pengajuan`, `no_rev`, `app_*`, `tolak_*`, `alasan_*`, `closed_*`, audit); `pr_stok_detail` (`id_pr_stok`, `id_barang`, `qty`, `qty_pack`, `harga`, `kebutuhan`, `stok`, `status_app` N/Y/D, `note`, `app_*`; unique PR + barang); `warehouse_stock` (`id_material`, `id_gudang`, `qty_stock`). Kontrak untuk modul hilir (metode pembelian, PO, kasbon): PR stok = baris `pr_stok_header` dengan `app_by` terisi, barang berstatus `Y`, belum `closed_date`.

## 6. Perbedaan dari Sendigs

| # | Sendigs (as-is) | Labmania |
|---|---|---|
| 1 | Hanya `index` memeriksa izin (F-PRS-01) | Semua endpoint cek izin menu |
| 2 | Tanpa cek kepemilikan (F-PRS-02) | Edit dan Close hanya pembuat atau Superadmin |
| 3 | Propose ditulis ke `accessories` (global) dan tidak direset (F-PRS-03) | Isian di layar; tidak menulis master; tidak ada draf global |
| 4 | Nilai Budget/Pengajuan/tingkat dikirim klien, hitung ganda LEFT JOIN (F-PRS-06, F-PRS-11) | Dihitung server dari data tersimpan |
| 5 | Batas Max hanya di klien | Ditegakkan server |
| 6 | Tiga rumus propose berbeda (F-PRS-05) | Satu rumus (PRS-FR-04) |
| 7 | `tgl_dibutuhkan` dari barang terakhir (F-PRS-11) | Satu tanggal header |
| 8 | Nomor dari `MAX()` tanpa kunci (F-PRS-10) | Dikunci dan unik |
| 9 | Customer/project hardcode | Tidak dibawa |
| 10 | Edit hanya lewat URL, tanpa cek status (F-PRS-12) | Tombol Edit, hanya sebelum Disetujui/Ditutup |
| 11 | Konversi 0 → HTTP 500 (F-PRS-08) | Ditolak dengan pesan |
| 12 | Approve sebagian tetap menandai header disetujui, keterangan tidak tersimpan, urutan tingkat tidak ditegakkan (F-APS-03, F-APS-05, F-APS-06) | Barang tak dicentang = Rejected, keterangan tersimpan, hanya satu tingkat dan hanya saat menunggu |
| 13 | Reject tanpa alasan, PR terkunci (F-APS-10) | Alasan wajib, pembuat dapat edit dan ajukan ulang |
| 14 | Close tanpa alasan di server | Alasan wajib server |
| 15 | Cetak HTML, penyetuju hardcode, angka dari satu baris sembarang (F-PRS-17) | PDF dari snapshot, penyetuju sebenarnya |
| 16 | Progress menulis `tb_pr_stage_log` tiap render (F-PRS-13) | Tanpa efek tulis |
| 17 | Stok = gudang id 1 | Jumlah semua gudang stok aktif |
| 18 | Harga budget 0 dianggap ada | Harga budget 0 dianggap belum ada, pakai master |
| 19 | 3 tingkat approval di kode, 1 aktif di menu | 1 tingkat (Management) |

## 7. Di luar cakupan

Metode pembelian, PO, kasbon, direct payment, penerimaan stok, modul stok gudang (pengisi `warehouse_stock`), Approval tingkat Head dan Cost Control, migrasi data Sendigs.

## 8. Pertanyaan untuk BA

| ID | Pertanyaan |
|---|---|
| Q-PRS-01 | Barang tidak dicentang saat Approve berstatus Rejected (usulan). Atau tetap menunggu seperti Sendigs? |
| Q-PRS-02 | Dua nomor (`P{yymm}{5}` dan `PR{yymm}{5}`) dipertahankan sesuai Sendigs; apakah cukup satu? |
| Q-PRS-03 | Stok untuk Max dan default propose: jumlah semua gudang stok aktif (usulan) atau satu gudang pusat? |
| Q-PRS-04 | Nama penandatangan di cetak: pembuat dan penyetuju sebenarnya (usulan); Sendigs memakai nama tetap |
| Q-PRS-05 | Barang tanpa kebutuhan di Budget Stock tidak bisa diajukan (sama Sendigs); apakah perlu pengecualian? |
