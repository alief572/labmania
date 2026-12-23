# Dampak cakupan quotation Per program ke proses lain

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-22
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:** lanjutan `input/Master - Buat Program/2026-12-22-cakupan-quotation-paket-atau-program/` `[CQP]`. Analis memetakan enam proses yang membaca isi event (semua Master Program, target, peserta) dan belum membedakan quotation Paket event dan Per program; BA menjawab per butir.
- **Penanda:** `[DCQ]`

## Verbatim

> 1. Reschedule = keduanya juga harus ikut reschedule jadi menjadi 1 event kan, salah satu program resechedule maka program lainnya keikut
> 1. Sertifikat = kalo emang 2 program siapkan 2 aja, masing-masing program ada. kalo emang salah satu program emang ga ada sertifikatnya maka gausah di print, biarkan sales yang menentukan. karena sebenernya kalo emang ada program pelatihan, bisa aja ada sertifikatnya juga
> 3. Cetak invoice dan  SO = sesuai yang sekarang terjadi aja ya
> 4. BEP dan peserta deal = hitung menjadi 1 event gabungan dari 2 atau lebih program
> 5. Biaya variabel = nah ini kayaknya kita perlu diskusi lebih dalam deh, bisa menjadi sumber issue juga
> 6. Report profit loss - ini sama, perlu diskusi lebih dalam juga karena bisa menjadi sumber issue
>
> tolong yang sudah ada keputusan bisa dikerjakan, untuk yang perlu didiskusikan kita diskusikan dulu ya

(Butir kedua di pesan asli juga bernomor 1; di sini disebut butir 2.)

## Keputusan

| Penanda | Proses | Keputusan |
|---|---|---|
| `[DCQ-1]` | Reschedule | Satu Penjualan Program = satu event. Bila tanggal salah satu Master Program berubah, **semua** quotation di event itu ikut reschedule (naik revisi, link baru, Deal ulang bila sudah Deal), termasuk quotation Per program milik Master Program yang tanggalnya tidak berubah. Sama dengan aturan yang sudah berjalan (PJ-FR-27); mockup hanya menambah keterangan jumlah quotation Per program di daftar dampak. |
| `[DCQ-2]` | Sertifikat | Satu sertifikat per Master Program (aturan `[JMR-2]` tetap). **Sales menentukan** per Master Program apakah ada sertifikat; Master Program tanpa sertifikat tidak dicetak. |
| `[DCQ-3]` | Cetak Invoice dan SO | Tetap seperti sekarang (judul invoice dan isi SO memakai seluruh program dalam event). |
| `[DCQ-4]` | BEP dan peserta deal | Dihitung sebagai satu event gabungan: peserta Deal dari quotation Paket dan Per program dijumlah. Sama dengan perhitungan sekarang. |
| `[DCQ-5]` | Biaya variabel | **Belum diputuskan**, perlu diskusi lanjutan. |
| `[DCQ-6]` | Report Profit Loss | **Belum diputuskan**, perlu diskusi lanjutan. |

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

- `[DCQ-2]` Tempat Sales menentukan: isian **Sertifikat pelatihan** (Ada / Tidak ada) per Master Program di form Penjualan Program, bagian 1, default Ada. Isian terkunci bersama Penjualan Program Final. Berlaku juga untuk program satu Master Program.
- `[DCQ-2]` Peserta quotation **Per program** hanya mendapat sertifikat program yang dipilihnya. Peserta Paket event mendapat sertifikat semua Master Program yang sertifikatnya Ada. Peserta yang programnya tanpa sertifikat tidak perlu konfirmasi nama dan tidak dihitung di tab Sertifikat.
- `[DCQ-2]` Hanya sertifikat pelatihan LabMania. Sertifikat LSP/BNSP tetap diunggah (MON-FR-08) dan tidak terpengaruh.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program_master` | `ada_sertifikat` TINYINT(1) NOT NULL DEFAULT 1 | `[DCQ-2]` 1 = sertifikat pelatihan dicetak untuk Master Program ini |

## Mockup

- `ui-mockup/produk-to-be/mod-program.js`: isian Sertifikat pelatihan per Master Program (`sertifikat`), tanda "tanpa sertifikat" di tabel Master Program, keterangan "termasuk n quotation Per program" di dampak reschedule.
- `ui-mockup/produk-to-be/mod-manage-peserta.js`: sertifikat dibuat per Master Program yang Ada dan sesuai cakupan quotation peserta; nomor disimpan per indeks Master Program.
- `ui-mockup/produk-to-be/mod-uji-kasus.js`: data uji Hotel Grand Zuri Bekasi dan Hotel Amaris Bekasi.

## Belum dikerjakan

- `[DCQ-5]` dan `[DCQ-6]`: menunggu diskusi.
