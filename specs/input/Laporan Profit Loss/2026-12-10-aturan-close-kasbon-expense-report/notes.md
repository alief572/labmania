# Aturan Close Program: kasbon wajib Expense Report Selesai

- **Source:** BA Labmania (improvement@sentralsistem.com), lewat sesi Claude Code (pilihan di dialog pertanyaan)
- **Date:** 2026-12-10
- **Channel:** percakapan kerja (chat)
- **Contents:** catatan ini saja (tidak ada lampiran)
- **Melanjutkan:** `input/Laporan Profit Loss/2026-12-10-jawaban-ppn-closed-nama-menu/` (Q-PL-08)

## Pertanyaan analis dan jawaban BA (apa adanya)

| Pertanyaan | Pilihan yang ditawarkan | Jawaban BA |
|---|---|---|
| Aturan Closed: di Close Program, atau syarat hanya di Report? | (a) Close Program ditolak bila masih ada kasbon belum tuntas di Expense Report; (b) syarat hanya di Report (tab Belum Lengkap) | "Seperti syarat saat ini + semua pengajuan biaya yang jenisnya "Kasbon" sudah dibuatkan pelaporan pertanggung jawabannya (Expense Report)" |
| Kasbon dianggap sudah di Expense Report bila Expense Report sampai tahap apa? | Selesai / Sudah disetujui / Sudah diajukan | "Selesai" |
| Pengajuan biaya Waiting Approval / Waiting Payment (kasbon maupun Direct Payment) menghalangi Closed? | Ya, menghalangi / Tidak, tetap peringatan | "Ya, menghalangi" |

## Ringkasan keputusan

Close Program = syarat saat ini (acara selesai, semua peserta Deal ditagih, semua invoice dibayar) **ditambah**:
1. setiap pengajuan jenis **Kasbon** sudah punya Expense Report berstatus **Selesai**;
2. tidak ada pengajuan biaya (Kasbon maupun Direct Payment) yang masih **Waiting Approval** atau **Waiting Payment**.

Akibatnya Laporan Profit Loss cukup memakai syarat program **Closed**.

## Extracted

- `[PLK]` -> `docs-to-be/laporan-profit-loss/fr-nfr-profit-loss-penjualan.md` draf 3
- `[PLK]` -> `docs-to-be/fr-nfr-manage-peserta.md` MP-FR-03, MP-FR-09 (to be draf 1m)
- `[PLK]` -> `docs-to-be/fr-nfr-pengajuan-biaya.md` PB-FR-20 (draf 5d)
