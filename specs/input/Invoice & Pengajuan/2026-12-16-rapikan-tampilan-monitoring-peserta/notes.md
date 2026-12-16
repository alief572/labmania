# Rapikan tampilan Manage Peserta › Monitoring Peserta

- **Source:** BA proyek, disampaikan lewat sesi Claude Code
- **Date:** 2026-12-16
- **Channel:** chat
- **Contents:** pesan verbatim, tanpa lampiran
- **Penanda:** `[RMP]`

## Verbatim

> rapihin lagi tampilannya yang di manage peserta > monitoring peserta, aku merasa ui ux nya ga rapih

## Catatan penafsiran (perubahan tampilan, isi data tetap) `[USULAN]`

1. **Tab Peserta**: kolom **Sertifikasi LSP / BNSP** dan **Berlaku sampai** digabung ke kolom **Sertifikat** (bagian *Pelatihan*; bagian *LSP / BNSP* dengan hasil, nomor BNSP, dan berlaku s.d. hanya untuk program Sertifikasi). Sebelumnya dua kolom itu berisi "—" untuk semua program pelatihan.
2. Kolom **Catatan** dihapus; catatan tampil di bawah data peserta bila ada.
3. Kolom **Program** lebih lega: judul tebal satu baris, tanggal · tipe, lalu nomor quotation · PIC; lokasi tidak ditampilkan di tabel (tetap di Export Excel).
4. Baris filter: baris 1 kotak cari + **Export Excel**, baris 2 semua filter. Catatan "Satu daftar untuk semua peserta Deal..." pindah ke bawah tabel.
5. **Tab Reschedule**: jadwal ditulis berlabel **Lama** (dicoret) dan **Baru**; badge status boleh dua baris agar tabel muat tanpa geser.
6. Kartu ringkasan rata tinggi; di HP dua kolom. Isi sel rata atas.

## Extracted

- MON-FR-02, MON-FR-07 -> `docs-to-be/fr-nfr-manage-peserta.md` (to be draf 1p)
- Mockup -> `ui-mockup/produk-to-be/mod-manage-peserta.js`, `style.css`
