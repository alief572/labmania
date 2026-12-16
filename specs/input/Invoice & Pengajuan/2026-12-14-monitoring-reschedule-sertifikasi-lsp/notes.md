# Monitoring Peserta: tab Reschedule dan isian Sertifikasi LSP/BNSP

- **Source:** BA proyek, disampaikan lewat sesi Claude Code (diskusi)
- **Date:** 2026-12-14
- **Channel:** chat (diskusi beberapa putaran dengan analis)
- **Contents:** pernyataan verbatim, tanpa file lampiran
- **Penanda sitasi:** `[MRS]`
- **Menggantikan:** di `input/Invoice & Pengajuan/2026-11-09-monitoring-satu-daftar/` "satu daftar tanpa tab" (Monitoring kini punya tab Reschedule); di `input/Invoice & Pengajuan/2026-11-09-sertifikat-monitoring-sesuai-sistem/` "Monitoring hanya membaca data sistem, satu-satunya isian catatan" (isian Sertifikasi LSP/BNSP kini di Monitoring); isian LSP/BNSP di form Pengiriman Sertifikat tab Sertifikat

## Verbatim

> mau nanya deh, lokasi proses menuju refund kan ada di data peserta ya? itu kayaknya agak repot gasih? soalnya data peserta adanya di dalam proses/menu quotation gitu.. jadi agak sulit di reach kecuali yang memang sudah menguasai. bisa ga ya dibuat 1 modul sendiri terkait data peserta? dan ada pembeda per tiap project/quotation yang reschedule sehingga ada refund gitu-gitu? ini diskusi dulu ya

> aku setuju sama yang monitoring peserta diperluas, tetapi gimana dengan flow reschedule yang konfrimasi mau ikut jadwal reschedule atau ga ikut dan kalo yang ga ikut tapi sudah bayar yang ujungnya ke refund? apakah jadi double proses atau gimana ya?

> lebih oke di monitoring peserta atau manage peserta ya?

> kalo yang dari aku pahami, di quotation tetap tempat membuat quotation baru dan konfirmasi kehadiran mengikuti reschedule atau tidak. tetapi terkait hasil link konfirmasi tersebut ada di monitoring peserta ya?

> atau ga gini aja. semua proses tetap ada di quotation, tetapi ada 1 lokasi yang bisa melihat perkembangan peserta yang lebih mudah dari pada langsung dari quotation. concern aku adalah kalo 2 proses di 2 modul berbeda, takutnya mereportkan dan ribet

> nah mungkin jangan kolom karena takut terlalu penuh. ada beda tab aja ya, tab reschedule yang isinya ada kolom status apakah refund atau ikut atau batal atau lainnya gitu

Pilihan atas pertanyaan analis "satu program di-reschedule lebih dari sekali: A. satu baris per peserta, status reschedule terakhir; B. satu baris per peserta per reschedule":

> yang A aja.

Tentang sertifikat:

> nah sebenernya juga yang sertifikat ada di sistem ini hanya sertifikat labmanua, bukan lsp atau bnsp. karena lsp/bnsp itu kan ada lembaga khusus yang merilis, disini kayaknya hanya untuk status aja gasih?

> seperti excel labmania, tetapi ada action untuk mengisi kolom-kolom yang dari excel labmania.. karena saat ini belum ada kan

> soalnya di "Pengiriman Sertifikat" itu kesannya sertifikat labmania.. bukan sertifikat LSP/BNSP paham ga? jadi membingungkan. better di monitoring peserta aja kali ya?

> coba dikerjain dulu, sekalian yang tadi reschedule itu

## Catatan penafsiran

1. **Semua proses reschedule tetap di Quotation**: kirim link konfirmasi ulang, Proses konfirmasi ulang (Batal ikut / Refund), dan Deal ulang. Tidak ada aksi proses di Monitoring, agar tidak ada dua proses di dua modul.
2. **Monitoring Peserta mendapat tab Reschedule** (hanya pantau): satu baris per peserta yang terdampak reschedule, status dari reschedule **terakhir** quotation-nya (pilihan A). Kolom status satu: Belum menjawab, Ikut jadwal baru, Batal ikut / Refund (perlu diproses), Sudah diproses, Refund + status refund, dan seterusnya. Aksi hanya **Buka di Quotation** dan **Lihat Refund**.
3. Tab yang sudah ada menjadi tab **Peserta**; isi dan filter Tipe tetap.
4. **Sertifikat di sistem = sertifikat Labmania saja.** Sertifikat LSP/BNSP diterbitkan lembaga; sistem hanya mencatat status dan data dari sertifikat itu, dengan kolom seperti Excel monitoring Labmania.
5. **Isian Sertifikasi LSP/BNSP pindah ke Monitoring Peserta** (aksi gear sendiri) dan dikeluarkan dari form **Pengiriman Sertifikat** di tab Sertifikat, karena nama "Pengiriman Sertifikat" terbaca sebagai sertifikat Labmania. Tab Sertifikat tidak lagi menampilkan kolom LSP/BNSP.
6. Badge reschedule di Daftar Program Manage Peserta **tidak dibuat** (ditawarkan analis, tidak diminta).

## Extracted

- `docs-to-be/fr-nfr-manage-peserta.md` (to be draf 1n)
- Mockup `ui-mockup/produk-to-be/`: `mod-manage-peserta.js`, `main.js` (wiring aksi)
