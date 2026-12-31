# Alasan program gratis teks bebas; pengaju biaya program = semua user tercatat

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-30
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Konteks:**
  - Butir 1 mengoreksi penafsiran `[PGO-2]` di `input/Master - Buat Program/2026-12-30-program-gratis-alasan-opsional/`. Penafsiran itu memakai pilihan Promosi / CSR / Internal / Lainnya ditambah keterangan.
  - Butir 2 mengubah tim program Pengajuan Biaya (PB-FR-19, paket Invoice - Pengajuan). Sebelumnya tim program = Sales quotation **Deal**, trainer Penjualan Program, dan Manajemen.
- **Penanda:** `[ATP]`

## Verbatim

> ada yang perlu diperbaiki lagi:
> 1. alasannya inputan free text aja ya
> 2. untuk user yang boleh mengajukan biaya program adalah semua user yang tercacat di penjualan program - quotation tersebut
>
> benerin ya

## Keputusan

- `[ATP-1]` Alasan program gratis = **isian teks bebas**, tetap tidak wajib (`[PGO-2]`). Pilihan alasan dan isian keterangan terpisah dihapus.
- `[ATP-2]` User yang boleh mengajukan biaya program = **semua user yang tercatat di Penjualan Program dan quotation** program tersebut.

## Penafsiran analis `[USULAN]` (dipakai di mockup sampai BA mengoreksi)

- `[ATP-1]` Satu isian "Alasan program gratis (opsional)", maks. 150 karakter. Tidak ditampilkan bila kosong.
- `[ATP-2]` "Tercatat" =
  - **Penjualan Program:**
    - pembuat Penjualan Program (`created_by`);
    - trainer setiap Master Program, lewat akun login di Master Trainer;
    - asisten trainer setiap Master Program;
  - **Quotation:** Sales setiap quotation program itu yang **tidak Batal** (Draft, Terkirim, Deal), bukan hanya Deal.
- `[ATP-2]` Yang tidak berubah:
  - Manajemen tetap termasuk tim program;
  - Superadmin dan Admin tetap melihat semua program;
  - hak menu dan aksi tetap dari Role & Permission (Pengajuan Biaya: View, Add);
  - program Closed tetap tidak dapat diajukan.

## Tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program` | `alasan_gratis` VARCHAR(150) NULL | `[ATP-1]` teks bebas, opsional |
| `penjualan_program` | ~~`keterangan_gratis`~~ | dihapus (dirancang di `[PGO]`, belum pernah dibuat) |

Tim program tidak menambah kolom. Sumbernya:
- `penjualan_program.created_by`;
- `penjualan_program_master.id_trainer` dan `ms_trainer.id_user`;
- `penjualan_program_master.id_asisten` (data satu Master Program: `penjualan_program.id_asisten`);
- `quotation.id_sales` dengan status selain batal.

## Mockup

`ui-mockup/produk-to-be/`:
- `mod-program.js`: isian alasan teks bebas.
- `main.js`: isian.
- `mod-uji-kasus.js`: alasan contoh.
- `mod-pengajuan-biaya.js`:
  - `timOf` / `inTim`: semua user tercatat;
  - baris Asisten dan Dibuat oleh di kepala halaman program;
  - kolom Tim di daftar.
