# Quotation gratis di program berbayar; konfirmasi tim pengaju dan Profit Loss

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-30
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:** lanjutan:
  - `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]`;
  - `-program-gratis-alasan-opsional/` `[PGO]`;
  - `-alasan-gratis-teks-pengaju-tercatat/` `[ATP]`.

  Analis menanyakan:
  1. Manajemen tetap boleh mengajukan biaya?
  2. User tercatat tetap perlu hak Role & Permission (pilihan A: tetap perlu, atau tidak perlu)?
  3. Pembuat Penjualan Program termasuk "tercatat"?
  4. Program gratis hanya satu program penuh, atau juga peserta yang digratiskan di program berbayar?
  5. Profit Loss menghitung program gratis terpisah ("n untung, n rugi, n gratis")?

  Topik template Formulir Konfirmasi dan nama item Pengajuan Biaya dikeluarkan dari pembahasan ini atas permintaan BA.
- **Penanda:** `[QGR]`

## Verbatim

> 1. Iya seperti aturan sebelumnya

> iya yang A, ada lagi ga pertanyaan terbuka?

> 1. iya user yang berkaitan dengan penjualan program itu pokoknya busa
> 2. nah bener, ada jg yang gratis walaupun dia program berbayar, baiknya gimana?
> 3. iya begitu aja ada 3
>
> topik sebelumnya di exclude dari update yang sekarang ya

Usulan analis untuk butir 2 (quotation gratis), lalu jawaban BA:

> iya sesuai usulan kamu ya, langsung update di mock up dan all dokumentasinya

## Keputusan

- `[QGR-1]` Manajemen tetap termasuk tim program Pengajuan Biaya, seperti aturan sebelumnya. Mengesahkan `[USULAN]` di PB-FR-19.
- `[QGR-2]` Hak menu dan aksi tetap dari Role & Permission (pilihan A, "tetap perlu"): user tercatat perlu role yang diberi hak Pengajuan Biaya (View, Add).
- `[QGR-3]` Semua user yang berkaitan dengan Penjualan Program boleh mengajukan, termasuk pembuat Penjualan Program. Mengesahkan `[ATP-2]`.
- `[QGR-4]` Ada peserta gratis di program berbayar. Usulan analis disetujui: centang **"Quotation gratis"** di level quotation.
  - Hanya Public.
  - Peserta yang digratiskan dibuatkan quotation sendiri.
  - Perlakuan sama dengan quotation program gratis:
    - tanpa harga;
    - Penawaran tetap dicetak dengan tulisan tidak dipungut biaya;
    - Deal boleh tanpa dokumen;
    - SO tanpa invoice, tidak ada invoice, dan Close tidak menunggu invoice.
  - Centang terkunci setelah Terkirim.
  - Alasan opsional, teks bebas.
  - Peserta gratis tetap dihitung di kuota, target, dan peserta aktual Profit Loss, tetapi tidak menambah pendapatan.
- `[QGR-5]` Profit Loss menghitung program gratis terpisah ("n untung, n rugi, n gratis"). Mengesahkan `[USULAN]` di PL-FR-16.

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

- Butir "iya yang A" dibaca sebagai pilihan pertama di poin A ("tetap perlu").
- Yang boleh mencentang Quotation gratis = Sales yang membuat quotation, tanpa persetujuan terpisah. Pertanyaan "siapa yang boleh mencentang" tidak dijawab secara khusus.
- BEP di menu Quotation: peserta quotation gratis memakai kursi dan biaya variable tanpa pendapatan, jadi BEP dihitung lewat margin: margin peserta berbayar dikurangi biaya variable peserta gratis.
- Profit Loss: selisih pendapatan diberi komponen **"peserta gratis n orang"** = − jumlah peserta gratis × harga quotation (harga Paket event atau harga Master Program pilihan), di keterangan selisih, cetak, dan Export Excel.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `quotation` | `is_gratis` TINYINT(1) NOT NULL DEFAULT 0 | `[QGR-4]` 1 = quotation gratis di program Public berbayar |
| `quotation` | `alasan_gratis` VARCHAR(150) NULL | `[QGR-4]` alasan, opsional |

## Mockup

`ui-mockup/produk-to-be/`:
- `mod-quotation.js`: centang dan alasan, nilai Rp0, detail, BEP, dokumen Deal opsional.
- `mod-sales-order.js`: teks.
- `mod-report.js`: peserta gratis dan selisih pendapatan.
- `mod-uji-kasus.js`: Hotel Santika Bekasi, quotation gratis Sari Indah (Undangan narasumber).
