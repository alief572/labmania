# Expense Report satu pintu di Non Operation

- **Source:** pengguna (pemilik proyek), lewat percakapan
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** rencana menyatukan modul Expense Report (Pengajuan Biaya) dengan modul Expense di Non Operation; analisa kelayakan; pilihan rancangan; permintaan mockup dan dokumen

Penanda sumber: `[ESP-n]`.

## Kutipan

| # | Kutipan pengguna |
|---|---|
| ESP-1 | "modul itu mau disatuin dengan modul expense yang ada di non operation" |
| ESP-2 | "di modul expense kan ada tombol Tambah Expense Report, nah nanti disitu ditambahin tab aja untuk milih pengajuan biaya dari modul pengajuan-biaya" |
| ESP-3 | "coba lu analisa dulu aja ya, bisa atau enggak nya" |
| ESP-4 | "nah rekomendasi dari lu opsi yang mana ?" |
| ESP-5 | "nah ok, coba buatkan dlu mockup dan kelengkapan nya di folder specs ya bro" |

## Konteks jawaban analis

Dua opsi disampaikan sebelum ESP-5. Pengguna menyetujui rekomendasi (Opsi A).

| Opsi | Isi | Hasil |
|---|---|---|
| A | Satu pintu masuk di Input Expense. Data, approval, dan perhitungan tiap jenis laporan tetap di modulnya. Dua tahap | **Disetujui untuk dibuatkan mockup** |
| B | Data Expense Report program dipindah ke tabel expense Non Operation | Tidak dipilih: perlu migrasi data, bertabrakan dengan approval 1 tingkat Finance `[ERS]`, dan mengubah Monitoring Budget, Profit Loss, dan syarat Close Program |

## Extracted

- `[ESP-2]` Tab pemilihan pengajuan biaya di popup Tambah Expense Report -> `docs-to-be/fr-nfr-expense-satu-pintu.md` ESP-FR-01 sampai ESP-FR-07; mockup `ui-mockup/produk-to-be/mod-expense-non-op.js`
- `[ESP-1]` Penyatuan daftar kedua jenis laporan -> ESP-FR-10 sampai ESP-FR-15 (Tahap 2, `[USULAN]`)
- `[ESP-5]` Permintaan ini baru mockup dan dokumen. Kode aplikasi belum diminta.

Yang **tidak** dinyatakan pengguna dan ditandai `[USULAN]` di dokumen: pembagian dua tahap, isi kolom tab, aturan hak akses tab, pemindahan tab Pengembalian Kasbon dan Lebih Expense, dan waktu penyembunyian menu lama.
