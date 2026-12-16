# Jawaban BA: nomor invoice/kuitansi, No PO/SPK, Jatuh Tempo, rekening Non Pajak ikut Finance Labmania

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Menjawab:** Q-IVC-18 (seri nomor kuitansi) dan Q-IVC-19 (a)–(d) di `docs-to-be/fr-nfr-invoice.md`; acuan contoh `input/Invoice & Pengajuan/Contoh Berkas Invoice dan Kuitansi Finance/`
- **Penanda:** `[JFN-n]`

## Pertanyaan yang dijawab

1. Format nomor: ikut contoh Finance (`LM-I/AM/INV/09/26-039`, kuitansi seri sendiri `LM-I/AM/PAL/10/26-006`) atau tetap `LMI/INV/...` dan `LMI/KW/...`?
2. No PO/SPK di invoice: nomor Sales Order (seperti isi contoh Finance) atau nomor PO/SPK customer?
3. Jatuh Tempo: sama dengan Tanggal Invoice (seperti contoh) atau ada tempo?
4. Invoice Non Pajak memakai rekening BCA atas nama pribadi seperti template?

## Verbatim

> 1. pakai dari yang labmania
> 2. ikutin yang dari labmania aja
> 3. iya seperti yang labmania aja
> 4. iyaa bener pakai rekeningnya pribadi

## Catatan penafsiran

- (1) Nomor invoice: awalan **`LM-I/AM/INV/`** (menggantikan `LMI/INV/`, `[FPN]` 02-11-2026 dan `[R16-5]`), lalu `MM/yy-zzz` seperti sebelumnya; tetap diisi manual oleh Finance. Kuitansi: **seri nomor sendiri `LM-I/AM/PAL/MM/yy-zzz`** (menggantikan "nomor invoice dengan kode KW", `[JR16-4]`); `MM/yy` dari tanggal kuitansi, urutan terpisah dari invoice dan reset tiap bulan `[USULAN]`; nomor diberikan sistem saat kuitansi pertama kali dicetak, cetak ulang memakai nomor yang sama `[USULAN]`.
- (1) Invoice Non Pajak memakai seri yang sama `LM-I/AM/INV/` `[USULAN]` (contoh Non Pajak Finance `INV003/X/2026` dianggap format lama). Arti "AM" tidak ditanyakan; diperlakukan sebagai bagian tetap awalan.
- Penomoran Penawaran, SO, dan dokumen lain (`LMI/PW/...` dst.) tidak berubah.
- (2) No PO/SPK = nomor Sales Order (sudah begitu di mockup).
- (3) Jatuh Tempo = Tanggal Invoice (sudah begitu di mockup).
- (4) Non Pajak: rekening BCA 763 563 7013 a.n. Muhammad Fadhlurrohman (sudah begitu di mockup).

## Extracted

- IVC-FR-05, IVC-FR-15, IVC-FR-18, IVC-NFR-03, Q-IVC-04, Q-IVC-18, Q-IVC-19 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1e)
- Mockup -> `ui-mockup/produk-to-be/mod-invoice.js`
