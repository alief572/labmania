# Sertifikat disediakan untuk semua program; Sales memilih yang dicetak

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-22
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Mengoreksi:** `input/Master - Buat Program/2026-12-22-dampak-cakupan-quotation/` `[DCQ-2]`, bagian penafsiran analis (isian Sertifikat pelatihan Ada / Tidak ada di Penjualan Program). Butir `[DCQ-1]`, `[DCQ-3]`, `[DCQ-4]` tetap berlaku.
- **Penanda:** `[SDS]`

## Verbatim

> butir 2:
> - penentunya dimana ya? maksudku gausah ada penentu, sediakan aja, tinggal sales perlu print atau engga
>
> aku jelasin ulang ya:
> 1 event emang bisa lebih dari 1 program. tapi pelaksanannya biasanya bersamaan jadi kayak pararel, hanya saja ada yang online atau offline. kalau beda lokasi itu juga mungkin tapi dijadwalin program A di hari A jam A, program B di hari B jam B. ada jg yang satu hari tapi ada 2 program.
>
> gitu loh

## Keputusan

1. `[SDS-1]` Tidak ada isian penentu sertifikat. Sistem **menyediakan** sertifikat untuk setiap Master Program yang diikuti peserta; **Sales memilih** saat mencetak apakah sertifikat program tertentu perlu dicetak. Isian Sertifikat pelatihan Ada / Tidak ada di Penjualan Program (penafsiran `[DCQ-2]`) **dihapus**, begitu juga kolom `penjualan_program_master.ada_sertifikat`.
2. `[SDS-2]` Gambaran event dari BA: satu event bisa berisi lebih dari satu program dengan pola:
   - paralel di waktu yang sama, berbeda varian (online dan offline);
   - berbeda lokasi, dengan program A di hari A jam A dan program B di hari B jam B;
   - dua program dalam satu hari.

## Penafsiran analis `[USULAN]`

- `[SDS-1]` Pilihan cetak ada di tab Sertifikat (Manage Peserta › Lihat Peserta): **Cetak semua Master Program** (default) atau **Cetak <judul Master Program> saja**. Pilihan hanya memengaruhi halaman yang dicetak; nomor sertifikat tetap terbit untuk semua Master Program yang diikuti.
- Peserta quotation Per program tetap hanya disediakan sertifikat program pilihannya (dia tidak mengikuti program lain).
- `[SDS-2]` Di sistem sekarang **tanggal, JP, trainer, dan asisten** sudah per Master Program, tetapi **lokasi dan waktu (jam)** masih satu untuk seluruh event. Pola "beda lokasi, hari A jam A" belum bisa dicatat. Dicatat sebagai pertanyaan ke BA; belum diubah.

## Mockup

- `ui-mockup/produk-to-be/mod-program.js`, `main.js`: isian Sertifikat pelatihan dihapus (kembali ke sebelum `[DCQ-2]`); keterangan quotation Per program di dampak reschedule `[DCQ-1]` tetap.
- `ui-mockup/produk-to-be/mod-manage-peserta.js`: pilihan Cetak di tab Sertifikat.
- `ui-mockup/produk-to-be/mod-uji-kasus.js`: Hotel Amaris Bekasi menjadi contoh dua program paralel di hari yang sama.
