# Overbudget menyatu dengan Pengajuan Biaya

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-01
- **Channel:** chat (pertanyaan, diskusi usulan analis, persetujuan)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[OBM]`

## Verbatim

Pertanyaan awal:

> untuk saat ini gausah ada overbudget kali ya? kalo ada di tempat yang samaa aja dengan pengajuan biaya

Penjelasan masalah:

> menurut kamu terkait overbudget gimana? soalnya yang saat ini ada di internal, saat mengajukan overbudget itu baru ngajuin budget aja belum dengan pengajuannya apa. itu jadi 2x kerja, mungkin ada cara yang  lebih efisien?

Setelah analis mengusulkan overbudget menjadi bagian dari Add Pengajuan (tanpa pengajuan Overbudget terpisah):

> boleh deh sesuai usulan kamu, asalkan ada catatan atau penanda bahwa itu overbudget, lalu yang di monitoring budget jugaa ya kalo bisa ada penanda gitu dan history kapan ajuin overbudgetnya dsbnya

## Usulan analis yang disetujui (diucapkan analis di sesi yang sama)

1. Tombol **+ Add Overbudget**, tab **Overbudget** di Approval, dan nomor `LMI/OB/…` dihapus.
2. Di form **Add Pengajuan**, Grand Total boleh **melebihi sisa budget kategori**. Kelebihannya menjadi **overbudget**, ditandai, dan **alasan overbudget wajib**.
3. **+ Item di luar costing** (nama, qty, harga) tersedia di form; seluruh nilainya dihitung overbudget.
4. **Approval sekali** oleh Manajemen (approval pengajuan yang sama). Daftar approval menandai **Overbudget**; rincian menampilkan dalam budget + overbudget dan alasannya.
5. **Disetujui**: pengajuan lanjut ke Waiting Payment dan **budget kategori bertambah** sebesar overbudget (bukan sisa menjadi minus). **Ditolak**: seluruh pengajuan ditolak dengan alasan; tidak ada setuju sebagian.
6. Database: `pengajuan_overbudget` dan detailnya tidak dipakai; diganti kolom nominal dan alasan overbudget di pengajuan, overbudget per baris di detail pengajuan.

Empat pertanyaan analis (budget bertambah otomatis, item di luar costing tetap boleh, approval oleh Manajemen yang sama, setuju atau tolak semuanya) dijawab "sesuai usulan kamu".

## Tambahan dari BA

1. Ada **catatan / penanda** bahwa pengajuan itu overbudget.
2. **Monitoring Budget** juga diberi penanda overbudget dan **riwayat**: kapan diajukan, oleh siapa, dan seterusnya.

## Catatan penafsiran

1. Overbudget dihitung **per kategori** (mengikuti PB-FR-08 `[JPB2-15]`): kelebihan Grand Total item costing atas sisa kategori, ditambah seluruh item di luar costing. Kelebihan dibagi ke baris yang melebihi sisa item-nya agar budget per item ikut bertambah setelah disetujui `[USULAN]`.
2. Riwayat overbudget di Monitoring Budget memuat semua status (menunggu, disetujui, ditolak, batal) beserta tanggal ajukan, pengaju, nominal, alasan, dan keputusan (siapa dan kapan) `[USULAN]`.
3. Lebih expense di Expense Report **tidak** dihitung sebagai overbudget (analis menyebutnya opsional; belum diputuskan).

## Extracted

- `docs/fr-nfr-pengajuan-biaya.md` draf 5: bagian 1, PB-FR-04, PB-FR-06 – PB-FR-08, PB-FR-12 – PB-FR-15, PB-FR-17, PB-FR-24, status, data, UC-44
- `docs-to-be/fr-nfr-monitoring-budget.md` draf 2: MB-FR-03, MB-FR-04, MB-FR-06, MB-FR-07, MB-FR-09 (Riwayat Overbudget)
- Mockup `ui-mockup/produk-to-be/` (`mod-pengajuan-biaya.js`, `main.js`, `core.js`, `mod-dashboard.js`, `style.css`)
- `docs-to-be/alur-sistem-modul-action.xlsx`, `docs-to-be/struktur-database-labmania.xlsx`
