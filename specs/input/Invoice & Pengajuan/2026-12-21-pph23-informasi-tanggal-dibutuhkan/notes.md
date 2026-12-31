# PPh 23 sebagai informasi di Print Invoice; Tanggal dibutuhkan di Pengajuan Biaya

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-21
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Mengubah:** `2026-12-16-keputusan-pph23-nonpkp-nilai-total-item/` `[KPN-1]` bagian "PPh 23 tidak dicetak" (IVC-FR-15). Keputusan Non PKP tidak dipakai tetap berlaku.
- **Penanda:** `[PIT-1]` (PPh 23 informasi), `[PIT-2]` (Tanggal dibutuhkan)

## Verbatim

> sama ini ya request-requestannya:
> 1. di bagian invoicing, saat print out ada pph 23, tapi yang dibayarkan tetap DPP + PPN aja. PPh 23 sebagai informasi
> 2. di bagian pengajuan biaya, ada informasi kapan dibutuhkan, select tanggal. ini akan ters keiukut sampai request payment
>
> coba dikerjain dulu

## Keputusan

1. `[PIT-1]` Print Invoice mencantumkan **PPh 23** sebagai **informasi**. Yang dibayarkan tetap **DPP + PPN** (Jumlah Dibayar tidak dikurangi PPh 23).
2. `[PIT-2]` Pengajuan Biaya punya isian **Tanggal dibutuhkan** (pilih tanggal), yang ikut terbawa sampai **Request Payment**.

## Catatan penafsiran `[USULAN]`

- PPh 23 = **2% × DPP setelah diskon**, tampil di ringkasan Print Invoice **Berpajak** sebagai baris "PPh 23 (2%), informasi, tidak dipotong" di bawah Total (DPP+PPN), ditambah satu kalimat di Keterangan. Hanya untuk invoice ke **Company**. Personal tidak mendapat baris ini karena perorangan bukan pemotong PPh 23. Template **Non Pajak** tidak berubah.
- Jumlah Dibayar tetap mengikuti aturan yang ada: Total, dikurangi PPN bila WAPU / Kawasan Berikat. "DPP + PPN" dibaca sebagai "tidak dikurangi PPh 23"; aturan WAPU tidak diubah. Perlu konfirmasi BA bila WAPU juga harus DPP + PPN.
- PPh 23 tidak masuk jurnal dan piutang (sama dengan IVC-NFR-05), dihitung saat cetak, tanpa kolom baru.
- Tanggal dibutuhkan **wajib**, tidak boleh sebelum hari ini (pola sama dengan PR Stok / PR Asset `tgl_dibutuhkan`). Tampil di: form Add Pengajuan, tab Sudah Diajukan, halaman program, Approval Pengajuan, Lihat Pengajuan, Print Pengajuan, dan modal Tandai Paid (pengganti sementara Request Payment di mockup, PB-FR-23). Pengajuan Waiting Payment yang sudah lewat tanggal dibutuhkan diberi tanda "(lewat)".
- Di aplikasi (Laravel), Request Payment membaca `tgl_dibutuhkan` dari sumber `pengajuan_biaya` seperti sumber PR.

## Rancangan tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `pengajuan_biaya` | `tgl_dibutuhkan` DATE NULL | Wajib di form; NULL hanya untuk data lama. Nama sama dengan `pr_stok` / `pr_asset` |
| (invoice) | tidak ada kolom baru | PPh 23 informasi dihitung saat cetak |

## Dampak dokumen (belum dikerjakan)

- `docs-to-be/fr-nfr-invoice.md`: IVC-FR-15 (Print Invoice Berpajak), Q-IVC-20
- `docs-to-be/fr-nfr-pengajuan-biaya.md`: PB-FR-04, PB-FR-05, PB-FR-11, PB-FR-14, PB-FR-23, Print Pengajuan; bagian data `pengajuan_biaya`
- ERD dan `struktur-database-labmania.xlsx`
