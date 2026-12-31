# Vocabulary — business language to our names

Hand-maintained, and it has to be: this file covers the gap no scanner can
close — **the words the business uses are not the words in the artifacts.**
Somebody told "the client wants the kartu stok screen changed" has to know which
diagram page, which entity, and later which class that is, and grepping the
business term with a space in it finds none of them.

Read this before searching for anything by its business name. Terms are listed
in **the client's language first**, because that is what tickets, elicitation
notes and users actually say — see the domain-language rule in
`context/general-rules.md`.

## Traps — where the obvious guess is wrong

The highest-value section. Fill it with the terms that have already caused a
wrong search, not with everything.

| You hear | It is | Not |
|---|---|---|
| "paket" | Tiga hal berbeda: **Paket event** = cakupan quotation (`quotation.id_penjualan_master` NULL, QTN-FR-48); **harga paket B2B** = all-in s.d. 25 peserta (QTN-FR-20); **Paket Produk** = Product di Master Data | Mencari "paket" di Penjualan Program: jenis gabungan Paket / Hybrid sudah dihapus `[CQP]` |
| "gratis" | **Program gratis**: Penjualan Program Public dengan `penjualan_program.is_gratis` = 1, alasan opsional teks bebas `alasan_gratis` (PJ-FR-41); quotation tanpa harga, SO tanpa invoice. **Quotation gratis**: satu quotation gratis di program Public berbayar, `quotation.is_gratis` = 1 (QTN-FR-52) | Diskon 100% per peserta, sponsor (tidak ada istilah sponsor) |
| "event" | Satu **Penjualan Program** (`penjualan_program`), boleh berisi beberapa Master Program (`penjualan_program_master`) | Tabel atau menu bernama event |

Four trap shapes worth watching for, all of which produce a confident wrong
answer rather than an empty result:

- **The name was translated once and not again.** The entity is `Regulation`,
  the table is `regulasi`, and no class is called `Regulasi`.
- **The singular and the plural are different concepts.** One is the type, the
  other is the physical instance, and both exist.
- **One word means three things.** The same term names a model, a screen, and a
  schedule, and only context distinguishes them.
- **It is not an entity at all.** The word everyone says is a column on
  something else, or a derived view, and searching for a table by that name
  finds nothing because there is nothing to find.

## By area

Group by the same areas the workbook's Modules sheet uses, so the vocabulary,
the ERD, and the class diagram cannot disagree about what a module is.

### Penjualan Program dan Quotation

- **Cakupan quotation (Paket event / Per program)** — `quotation.id_penjualan_master` (NULL = Paket event); `docs-to-be/fr-nfr-quotation.md` QTN-FR-48; mockup `mod-quotation.js` `k.pjm`
- **Target peserta per Master Program** — `penjualan_program_master.target_peserta`; PJ-FR-40; mockup `mpTarget()` di `core.js`
- **Lokasi dan waktu sama** — `penjualan_program.lokasi_sama`; PJ-FR-39; mockup `pj.lokasiSama`, `lokSama()` di `mod-program.js`
- **Summary gabungan** — Summary Nilai Program, baris Total program (gabungan); PJ-FR-35, PJ-FR-40
