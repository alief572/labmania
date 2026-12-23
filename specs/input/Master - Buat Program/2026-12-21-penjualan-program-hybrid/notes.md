# Penjualan Program Hybrid: peserta memilih salah satu Master Program di quotation

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-21
- **Channel:** chat (diskusi, tanya-jawab)
- **Contents:** pesan verbatim, tanpa lampiran
- **Mengubah:** PJ-FR-32 `[JMR-2]` (peserta ikut semua Master Program) dan PJ-FR-35 `[SNP]` hanya untuk jenis **Hybrid**; jenis **Paket** tetap seperti sekarang.
- **Penanda:** `[HYB]`

## Verbatim

> mau diskusi, di penjualan program kan bisa ada 2 master yang dijadikan 1. nah di quotation kan otomatis terjumlah jadi 1 tuh 2 master itu, bisa ga kalo kepisah gt? soalnya sebenernya 2 master program dijadikan 1 penjualan ini bisa jadi untuk yg hybrid, sehingga quotation mengikuti peserta yang ikut online dan peserta yang ikut offline gitu

> nah iya kekhawatiran aku adalah jadi aneh dan merubah struktur gitu... kayaknya better yang opsi 2 ya. jadi kalo emang hybrid maka di quotation mengikuti skenario hybrid, dimana peserta bisa ikut yang online atau offline. karena secara harga jual kan berbeda.. tapi tetep kan 2 master program menjadi 1 penjualan? karena emang gt, berjalan beriringan antara online dan offline

> 1. public aja
> 2. b2b gabisa yang hybrid, hanya yang paket, karena kalo b2b kan in house biasanya, jadi bisa jadi paketan tapi kalo hbyrid engga
> 3. ditentukan sales saat buat quotation karena harga jualnya kan di quotation gt
> 4. gaboleh
> 6. bisaa lebihh dan bener dibuat umum aja ya

> quotation gabisa digabung online dan offline, jadi kalo udah milih online maka ya online aja, kalo offline ya offline aja.

> bukan 1 quotation untuk 1 program sih, kan 2 program jadi 1 event. di 1 event itu bisa pilih di quotation mau online atau offline. ggitu gasih

Konteks pertanyaan analis (opsi B = jenis gabungan Paket/Hybrid; butir 1–6): 1 Public/B2B, 2 harga B2B all-in, 3 siapa menentukan pilihan peserta, 4 boleh pindah setelah Deal, 5 bentuk SO/invoice, 6 hybrid selalu 2 Master Program atau bisa lebih. Butir 5 gugur setelah keputusan "satu quotation satu pilihan".

## Keputusan

1. Penjualan Program punya **Jenis gabungan**: **Paket** (peserta ikut semua Master Program, aturan sekarang) atau **Hybrid** (peserta ikut **salah satu** Master Program). Tetap **satu Penjualan Program = satu event**; Master Program di dalamnya berjalan beriringan.
2. **Hybrid hanya untuk Public.** B2B hanya Paket (in house).
3. Hybrid dibuat **umum**: 2 Master Program atau lebih (mis. Online + beberapa lokasi Offline).
4. **Satu quotation = satu pilihan Master Program** di event itu, dipilih **Sales** saat membuat quotation. Harga jual / peserta di quotation = harga Master Program pilihan (bukan jumlah). Peserta Online dan Offline tidak dapat digabung dalam satu quotation; customer dengan peserta campuran dibuatkan dua quotation.
5. **Tidak boleh pindah** pilihan setelah Deal.
6. SO dan invoice **tidak berubah** (tetap satu baris per quotation).

## Catatan penafsiran `[USULAN]`

- Jenis gabungan baru relevan bila Penjualan Program berisi lebih dari satu Master Program; dipilih selama Draft, terkunci setelah Final. Data lama = Paket.
- Hybrid: **target peserta per Master Program**; target program = jumlahnya. Costing, BEP, dan Summary Nilai Program dihitung per Master Program dengan targetnya masing-masing, lalu dijumlah (bukan harga gabungan × target bersama).
- Pilihan Master Program di quotation wajib untuk event Hybrid, terkunci setelah quotation Terkirim. Kuota dan sisa target (QTN-FR-22) dihitung per pilihan.
- Penawaran PDF: Item dan Deskripsi (jadwal, JP, varian) mengikuti Master Program pilihan, bukan rincian "Terdiri dari" (QTN-FR-47).
- Manage Peserta, Daftar Hadir, Name Table, sertifikat: per Master Program; peserta hanya tercatat di Master Program pilihan quotation-nya.
- Reschedule per Master Program (PJ-FR-34): hanya quotation dengan pilihan Master Program yang jadwalnya berubah yang naik revisi.
- Profit Loss / Dashboard: nilai event = jumlah nilai quotation semua pilihan.

## Rancangan tabel (acuan `docs-to-be/struktur-database-labmania.xlsx`)

| Tabel | Kolom | Keterangan |
|---|---|---|
| `penjualan_program` | `jenis_gabungan` ENUM('paket','hybrid') NOT NULL DEFAULT 'paket' | Hybrid hanya bila `jenis = 'public'` |
| `penjualan_program_master` | `target_peserta` INT NULL | Diisi untuk Hybrid; Paket memakai target header |
| `quotation` | `id_penjualan_master` INT NULL | Ke `penjualan_program_master.id`; wajib bila event Hybrid; `harga_peserta` disalin dari baris ini |

## Dampak dokumen (belum dikerjakan)

- `docs-to-be/fr-nfr-penjualan-program.md`: PJ-FR-32, PJ-FR-35, PJ-FR-25 (B2B), PJ-FR-34
- `docs-to-be/fr-nfr-quotation.md`: QTN-FR-04/05 (pilihan Master Program), QTN-FR-14 dan QTN-FR-47 (PDF), QTN-FR-22 (kuota per pilihan)
- `docs-to-be/fr-nfr-manage-peserta.md`, sertifikat (SRT-FR-05), Profit Loss, Dashboard
- `docs-to-be/struktur-database-labmania.xlsx`, ERD
