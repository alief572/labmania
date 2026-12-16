# Excel perbedaan perhitungan & jurnal per Perlakuan PPN = Invoice Consulting.xlsx

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim; berkas yang dirujuk sudah ada: `input/Invoice & Pengajuan/Invoice Consulting.xlsx` (15-10-2026)
- **Menjawab:** `input/Invoice & Pengajuan/2026-12-16-jawaban-request-print-invoice-ppn/` butir 2 (Excel menyusul), Q-IVC-20
- **Penanda:** `[EPP]`

## Verbatim

> untuk excel perbedaan juga ada di input dengan nama file "Invoice Consulting".

## Catatan penafsiran

- Berkas ini sudah menjadi acuan modul Invoice sejak as is (`[ICX-*]`). Hasil cek ulang 16-12-2026: perhitungan (DPP = Penjualan × 11/12, PPN = DPP × 12%) dan jurnal WAPU, PKP, Kawasan Berikat di mockup sama dengan sheet Business Process dan Test Case (mis. PKP 19.581.600 → DPP 17.949.800, PPN 2.153.976, Total 21.735.576).
- Berkas **tidak** memuat kolom **Non PKP** dan **PPh 23**. Yang ada hanya Requirements no 8: "Apabila Non PKP, maka pastikan tidak potong PPh 23". Jadi Non PKP (perhitungan dan jurnal sama dengan PKP) dan PPh 23 (dipotong customer Company PKP/WAPU/KB, tidak masuk jurnal) tetap `[USULAN]`.

## Extracted

- Q-IVC-20 -> `docs-to-be/fr-nfr-invoice.md` (to be draf 1c)
