# Dashboard: kartu jumlah Sales Order per Sales

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-14
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa file lampiran
- **Supersedes:** —
- **Penanda:** `[DSO]`

## Verbatim

> eh di dashboard buatkan 1 card yang isinya per sales punya berapa SO

## Catatan penafsiran

- Satu panel baru di Dashboard: **Sales Order per Sales**. Sales = Sales pada quotation yang menjadi sumber SO (`quotation.sales`).
- Yang dihitung hanya SO yang berlaku. SO Batal (reschedule atau program batal) tidak dihitung karena digantikan SO -rev saat Deal ulang, jadi tidak dobel `[USULAN]`.
- Rincian per status SO (Belum siap invoice, Siap invoice, Invoiced) ditampilkan di bawah angka `[USULAN]`.
- Total seluruh data tanpa filter periode, sama dengan KPI Dashboard `[DSH-3]` `[USULAN]`.
- Sales yang punya quotation tetapi belum punya SO tetap tampil dengan angka 0, urut jumlah SO terbanyak `[USULAN]`.
- Baris dapat diklik: popup daftar SO milik sales itu (nomor SO, program, quotation, status, nilai); baris popup membuka detail SO `[USULAN]`, sama dengan pola rincian kartu `[DSH-4]`.

## Extracted

- FR-42 butir (3) -> docs-to-be/fr-nfr.md (to be draf 1k)
- Mockup -> ui-mockup/produk-to-be/mod-dashboard.js
