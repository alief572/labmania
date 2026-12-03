# Print pengajuan cukup sampai approve; progres diperkecil

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-11-30
- **Channel:** chat
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Melengkapi:** `input/Invoice & Pengajuan/2026-11-30-print-pengajuan-biaya/` (`[PPB]`)

## Verbatim

> nah saat ini kan belum sampai paid, yang penting sudah di approve dulu, ini tindakan sambil menunggu pengerjaan menu payment sih. tolong ya. untuk progress juga jangan sebesar itu, diperkecil dulu ya

## Catatan penafsiran

1. Print Pengajuan adalah **tindakan sementara sambil menunggu menu payment** (pencairan Finance, PB-FR-16). Syaratnya cukup **sudah di-approve** (Waiting Payment). Pengajuan yang sudah Paid tetap dapat dicetak ulang.
2. Karena belum sampai Paid, dokumen cetak **tidak memuat data pembayaran**: baris tanggal bayar dan baris Status dihapus, dan kolom tanda tangan **Dibayar oleh (Finance)** selalu kosong untuk ditandatangani manual saat Finance membayar.
3. "Progress diperkecil" = tampilan stepper progres (Waiting Approval → Waiting Payment → Paid) di tabel dibuat lebih kecil dan sempit. Langkahnya tetap tiga. Ini perubahan tampilan mockup saja, tanpa perubahan aturan.

## Extracted

- PB-FR-24 -> docs/fr-nfr-pengajuan-biaya.md (draf 4c)
- Mockup Pengajuan Biaya `ui-mockup/produk/` dan `ui-mockup/produk-to-be/`: isi cetak, ukuran stepper `.pb-prog` di `style.css`
