# Item di luar costing diinput ulang; sisa tidak minus

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-02
- **Channel:** chat (jawaban atas penjelasan ulang analis)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[ILU]`

## Verbatim

> no 2 saya setuju jangan dibuat menus tapi tanda overbudget aja.
> no 3 setiap kali ada item baru yang belum ada di budget maka harus input ulang

Lalu:

> iya tolong di push ke dev ya, lalu listin aku per item ada perubahan apa aja.. yang simple aja

## Penafsiran

1. Penomoran BA mengikuti penjelasan analis: "no 2" = penjelasan **sisa budget saat overbudget menunggu** (Cara A dipilih). "no 3" = **item di luar costing**.
2. **Sisa budget:** tidak dibuat minus selama overbudget menunggu approval; cukup penanda overbudget ("Overbudget menunggu approval"). Sama dengan `input/Invoice & Pengajuan/2026-12-01-sisa-overbudget-lebih-expense/`, kini dikonfirmasi BA.
3. **Item di luar costing:**
   - Setelah disetujui, item itu **tidak** dapat dipilih lagi di pengajuan berikutnya.
   - Bila dibutuhkan lagi, diinput ulang lewat **+ Item di luar costing** dan kembali menjadi overbudget.
   - Kolom rancangan `pengajuan_biaya_detail.id_item_luar` dihapus karena tidak ada item yang dipilih ulang.

## Extracted

- `docs-to-be/fr-nfr-pengajuan-biaya.md` draf 5c (PB-FR-07, PB-FR-13, bagian 7)
- `docs-to-be/diagrams/erd.drawio` (*ERD Pengajuan Biaya*), `docs-to-be/struktur-database-labmania.xlsx`
- Mockup `ui-mockup/produk-to-be/mod-pengajuan-biaya.js` (form Add Pengajuan)
