# Tanggal Dibutuhkan tampil sampai Request Payment

- **Source:** pengguna (pemilik proyek), lewat percakapan; permintaan berasal dari user aplikasi
- **Date:** 22-12-2026
- **Channel:** chat Claude Code
- **Contents:** permintaan menampilkan Tanggal Dibutuhkan di Request Payment dan jawaban atas lima pertanyaan analis

Penanda sumber: `[TDB-n]`.

| # | Kutipan pengguna |
|---|---|
| TDB-1 | "jadi user mau tanggal dibutuhkan nya itu tampil dari modul pengajuan-biaya sampe ke request-payment" |
| TDB-2 | "1. ok setuju" (penanda merah "Lewat" dan oranye 3 hari atau kurang) |
| TDB-3 | "2. yes" (penanda hanya untuk yang belum dibayar; di Record tanggalnya saja) |
| TDB-4 | "3. tetep seperti sekarang, hanya nanti di kolom Tanggal, di paling bawah itu ditambahkan Dibutuhkan dan tanggal nya kapan, khusus untuk pengajuan biaya dan lain nya yang memang ada penginputan tanggal dibutuhkan, seperti PR Departemen dll, jadi tolong bener\" di check" |
| TDB-5 | "4. yes" (sumber tanpa isian tanggal tidak menampilkan apa pun) |
| TDB-6 | "5. tidak perlu" (halaman Payment) |

## Extracted

- `[TDB-1]` sampai `[TDB-6]` -> `docs-to-be/fr-nfr-request-payment.md` bagian 11
