# Tutorial driver.js di Dashboard: pengenalan menu sidebar per role (mockup to be)

- **Source:** BA proyek, lewat sesi Claude Code
- **Date:** 2026-11-26
- **Channel:** chat
- **Contents:** pesan verbatim + jawaban atas tiga pertanyaan klarifikasi, tanpa lampiran
- **Supersedes:** catatan "Dashboard sengaja tanpa tutorial" di `ui-mockup/produk-to-be/core.js` (tutorial per modul, `2026-11-12-tutorial-driverjs/`)

## Verbatim

> untuk library driver Js pada modul dashboard, tampilkan tombol tutorial per role yang dimana didalamnya menjelaskan dan menghighlight fungsi pada modul-modul yang ada di side bar
>
> ketika salah satu modul dijelaskan di side bar beri pilihan untuk melihat modul yang lain atau masuk ke modul yang dijelaskan (ini untuk peralihan ke tutorial yang sudah ada di dalam modul masing-masing)
>
> kalo ada yang kurang dipahami, tanya saya

## Jawaban klarifikasi (sesi yang sama)

1. **Tempat:** UI mockup dulu (`ui-mockup/produk-to-be`), karena tutorial per modul baru ada di mockup. Aplikasi Laravel belum.
2. **"Per role":** tutorial mengikuti sidebar user. Isinya hanya menu yang tampil di sidebar user itu sesuai hak role-nya. Di mockup memakai pilihan **Login sebagai** yang sudah ada.
3. **Pilihan di tiap langkah:** **Masuk ke menu ini** (buka menu lalu lanjut ke tutorial menu itu), **Berikutnya / Kembali** (berurutan), dan **Pilih menu lain** (daftar untuk loncat).

## Catatan penafsiran

1. Tombol **Tutorial** tampil di judul halaman Dashboard, sama dengan tombol Tutorial di menu lain.
2. Langkah tutorial = **menu** di sidebar (mis. Daftar Quotation, Sales Order), bukan hanya kepala modul, karena tutorial yang dituju ("tutorial di dalam modul") dibuat per menu. Judul langkah memuat nama modulnya: "Quotation › Daftar Quotation" `[USULAN]`.
3. Langkah pertama menyorot pilihan **Login sebagai** dan menyebut role yang sedang dipakai serta jumlah menunya `[USULAN]`.
4. Saat tutorial dimulai, semua modul dan sub menu sidebar dibuka supaya setiap menu bisa disorot; di layar sempit sidebar (drawer) dibuka otomatis dan ditutup lagi saat tutorial selesai `[USULAN]`.
5. Langkah Dashboard sendiri tidak punya tombol Masuk, karena pengguna sudah berada di Dashboard.
6. Penjelasan fungsi tiap menu diringkas dari `docs-to-be/alur-sistem-modul-action.xlsx` (sheet Ringkasan Modul) dan FR terkait `[USULAN]` (teks tutorial).
