# Cakupan quotation: Paket event atau Per program (menggantikan Hybrid)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-22
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Menggantikan:** `input/Master - Buat Program/2026-12-21-penjualan-program-hybrid/` `[HYB]` (jenis gabungan Paket / Hybrid di Penjualan Program). Mockup Hybrid dikembalikan; salinannya di `input/backup/*-to-be_dengan-hybrid_22-12-2026.*`.
- **Penanda:** `[CQP]`

## Verbatim

> jadinya untuk case yang "Satu event program di Labmania sering terdiri dari lebih dari satu program, misalnya pelatihan lalu uji sertifikasi, atau kelas online dan offline di tanggal yang sama. Saat ini satu Penjualan Program bisa berisi beberapa Master Program, masing-masing dengan jadwal, trainer dan costing sendiri, tapi tetap tercatat sebagai satu event. Masalahnya, sistem saat ini menganggap peserta selalu ikut semua program dalam event itu (Paket). Yang ada di sistem saat ini cocok untuk pelatihan + uji sertifikasi, tapi tidak untuk event hybrid, di mana peserta hanya memilih online atau offline. Akibatnya, harga di quotation otomatis dijumlah dan jadi salah." pada saat quotation akan ada select quotationnya untuk 1 paket event atau persatuan program sehingga harga jual bisa mengikuti program masing-masing, tidak hanya yang 1 paket penjumlahan antar 2 atau lebih dari program

> yang sudah ada sekarang (hybrid) dihapus dan di undo aja, ubah menjadi konsepan yang terbaru ini?

## Keputusan

1. Pilihan ada di **quotation**, bukan di Penjualan Program. Jenis gabungan Paket / Hybrid di Penjualan Program **dihapus**.
2. Untuk Penjualan Program berisi lebih dari satu Master Program, quotation punya **Cakupan quotation**:
   - **Paket event**: peserta ikut semua program; harga jual / peserta = jumlah harga semua Master Program (aturan sekarang, default).
   - **Per program**: Sales memilih satu Master Program; harga jual / peserta, judul, dan jadwal di Penawaran mengikuti program itu.

## Penafsiran analis `[USULAN]` (pertanyaan analis 22-12-2026 belum dijawab; dipakai sementara di mockup)

- Hanya **Public**; B2B tetap paket (keputusan BA 21-12-2026 `[HYB]` butir 2: B2B in house hanya paketan).
- Dalam satu event boleh campur quotation Paket dan Per program.
- Per program = tepat satu Master Program.
- Cakupan terkunci setelah quotation Terkirim (harga sudah dikirim ke customer).
- Target, kuota, costing, BEP, dan Summary Nilai Program **belum** dipecah per program (tetap di tingkat event) sampai BA menjawab usulan target per program.
- SO dan invoice tidak berubah: satu quotation satu invoice, nilai dari harga quotation.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `quotation` | `id_penjualan_master` INT NULL | NULL = Paket event; terisi = Per program (ke `penjualan_program_master.id`). `harga_peserta` disalin dari baris Master Program itu. |

## Mockup

`ui-mockup/produk-to-be/mod-quotation.js`: field **Cakupan quotation** di form quotation (`k.pjm`), harga lewat `hargaPj`, tag "Per program" di daftar, konteks detail, PDF Penawaran, dan halaman link Konfirmasi.

## Dampak dokumen (belum dikerjakan)

- `docs-to-be/fr-nfr-quotation.md`: QTN-FR-04/05 (cakupan), QTN-FR-08/14 (harga), QTN-FR-47 (PDF)
- `docs-to-be/struktur-database-labmania.xlsx`, ERD
