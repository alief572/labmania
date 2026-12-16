# Jawaban konfirmasi request 16-12-2026 (syarat Siap invoice, Non PKP, Coretax, nomor kwitansi)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran (Excel perbedaan jurnal per perlakuan PPN menyusul)
- **Menjawab:** empat pertanyaan konfirmasi atas `input/Invoice & Pengajuan/2026-12-16-request-print-invoice-ppn/` (butir 4, 10, 6, 9)
- **Penanda:** `[JR16-n]`

## Verbatim

> 1. sudah cukup
> 2. hmm nanti aku share excel terkait perbedaan jurnal dan perhitungan invoice dari perbedaannya perlakuan PPN ya
> 3. terkait coretax belakangan deh ya, aku masih mau nyari tau dulu
> 4. iya kayak usulan kamu dulu ya

## Catatan penafsiran

1. `[JR16-1]` **Dikonfirmasi:** data tagihan yang diperiksa sebelum Siap dibuatkan invoice dan Add Invoicing sudah cukup: Company = Alamat, NPWP, Perlakuan PPN; Personal = Alamat, NPWP atau NIK (Non PKP). Status `[USULAN]` pada isi pemeriksaan dicabut.
2. `[JR16-2]` Perhitungan dan jurnal per perlakuan PPN (termasuk Non PKP) **menunggu Excel dari BA**. Sementara mockup tetap memakai usulan (Non PKP = PKP). Q-IVC-20 tetap terbuka.
3. `[JR16-3]` Export Coretax **ditunda**: BA masih mencari tahu. Fitur di mockup tetap sebagai draf; Q-IVC-17 ditunda.
4. `[JR16-4]` **Dikonfirmasi:** nomor kwitansi mengikuti nomor invoice dengan kode KW (mis. `LMI/KW/12/26-001`), kwitansi boleh dicetak sebelum pembayaran tercatat (tanggal = tanggal bayar bila sudah dicatat, selain itu tanggal invoice). Format kwitansi tetap menyusul.

## Extracted

- IVC-FR-04, IVC-FR-16, IVC-FR-18, Q-IVC-17, Q-IVC-18, Q-IVC-20 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1a)
- SO-FR-07 -> `docs-to-be/fr-nfr-sales-order.md` (to be draf 1u)
- Mockup -> `ui-mockup/produk-to-be/mod-invoice.js` (teks pertanyaan)
