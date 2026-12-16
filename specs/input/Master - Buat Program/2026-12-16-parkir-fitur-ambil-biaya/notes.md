# Parkir fitur "Ambil biaya dari Master Program lain" (yang berkaitan dengan duplicate)

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Menunda:** `input/Master - Buat Program/2026-12-11-ambil-biaya-master-program-lain/` `[ABM]` (MP-FR-18, tambahan MP-FR-15). Keputusan isinya tidak dibatalkan, hanya dikeluarkan sementara.
- **Penanda:** `[PKR]`

## Verbatim

> yang berkaitan dengan duplicate sudah ada di mock up juga ya? boleh dikecualikan dulu ga ya? takut membingungkan untuk IT developer aku, tolong take out dulu, tapi nanti kalo aku mau pakai udah siap dimasukin ke mock up lagi. di dokumentasi jg dipisahkan dulu aja

## Catatan penafsiran

- "Yang berkaitan dengan duplicate" = fitur **Ambil biaya dari Master Program lain** (lahir dari usulan "Duplikat Master Program" 11-12-2026). Di mockup dan dokumen to be tidak ada fitur lain bernama duplikat `[USULAN]` (dikonfirmasi ke BA di sesi).
- Mockup: tombol disembunyikan lewat saklar `FITUR_AMBIL_BIAYA = false` di `ui-mockup/produk-to-be/mod-program.js`; kode tetap ada. Mengaktifkan kembali: ubah menjadi `true`.
- Dokumen: MP-FR-18 dan kalimat to be di MP-FR-15 dipindah ke `docs-to-be/fitur-ditunda.md`; di `fr-nfr-master-program.md` tersisa penanda bahwa nomor MP-FR-18 dipakai fitur ditunda (tidak dipakai ulang).

## Extracted

- `docs-to-be/fitur-ditunda.md` (baru), `docs-to-be/fr-nfr-master-program.md` (to be draf 1d), `docs-to-be/README.md`
- `ui-mockup/produk-to-be/mod-program.js`
