# Program gratis: dokumen Deal dan alasan opsional

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-30
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:** jawaban atas tiga pertanyaan analis setelah `input/Master - Buat Program/2026-12-30-program-gratis/` `[PGR]`:
  1. dokumen customer saat Deal tetap wajib untuk program gratis?
  2. alasan teks bebas, atau diganti pilihan (Promosi, CSR, Internal, Lainnya)?
  3. Syarat & Ketentuan Penawaran program gratis dibiarkan sama?
- **Penanda:** `[PGO]`. Mengoreksi `[PGR-3]` (alasan wajib) dan penafsiran dokumen Deal wajib di intake `[PGR]`.

## Verbatim

> 1. tidak harus, boleh tanpa dokumen
> 2. tapi buat jangan mandatory ya
> 3. iya samakan aja
>
> tolong update mock up dan update semua dokumentasinya ya

## Keputusan

- `[PGO-1]` Deal quotation program gratis **boleh tanpa dokumen** customer.
- `[PGO-2]` Alasan program gratis **tidak wajib**.
- `[PGO-3]` Syarat & Ketentuan Penawaran program gratis **sama** dengan program berbayar.

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

`[PGO-2]` "tapi buat jangan mandatory" dibaca sebagai: alasan dibuat **pilihan**, tetapi tidak wajib diisi.

- Isian **Alasan program gratis (opsional)** dengan pilihan:
  - Promosi;
  - CSR;
  - Internal;
  - Lainnya;
  - "Tidak diisi" sebagai bawaan.
- Isian **Keterangan alasan (opsional)**: teks bebas, maks. 150 karakter.
- Tampilan di daftar Penjualan Program, modal Finalkan, dan Report Profit Loss: "Pilihan: keterangan", misalnya "Promosi: Peluncuran produk baru". Bila keduanya kosong, alasan tidak ditampilkan.

Bila yang dimaksud BA adalah teks bebas yang tidak wajib, tanpa pilihan, isian pilihan dihapus dan cukup Keterangan alasan.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program` | `alasan_gratis` VARCHAR(20) NULL | `[PGO-2]` promosi / csr / internal / lainnya; menggantikan VARCHAR(150) wajib di `[PGR]` |
| `penjualan_program` | `keterangan_gratis` VARCHAR(150) NULL | `[PGO-2]` keterangan alasan, opsional |

## Mockup

`ui-mockup/produk-to-be/`:
- `mod-program.js`: pilihan dan keterangan alasan, validasi wajib dihapus.
- `main.js`: isian keterangan.
- `mod-quotation.js`: dokumen Deal opsional untuk program gratis.
- `mod-report.js`: teks alasan.
- `mod-uji-kasus.js`:
  - Gedung Serbaguna Bekasi: Deal tanpa dokumen;
  - Laboratorium Labmania Cikarang: program gratis tanpa alasan, quotation Terkirim untuk uji Deal tanpa dokumen.
