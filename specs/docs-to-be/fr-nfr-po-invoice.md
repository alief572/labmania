# Kebutuhan Fungsional & Non-Fungsional — Receive Invoice PO Labmania · TO BE

- **Versi:** **TO BE** draf 1 — 13-12-2026
- **Sumber:** reverse engineering modul `purchase_order_payment` Sendigs, jurnal terima barang di `incoming_stok`, dan jurnal bayar di `pembayaran_material`.
- **Status:** **DRAF USULAN, menunggu pengesahan BA Labmania.**
- **Paket:** Non Operation, grup **Purchase Order (PO)** (Receive Invoice).
- **Modul terkait:** Purchase Order, Incoming Stok, Request Payment, Payment, Jurnal All, Master Supplier.
- **Database:** `tr_po_invoice`, `tr_po_receipt_jurnal`, kolom rekening di `ms_supplier` (migrasi `2027_01_09_090000_po_invoice.php`), jurnal di `tr_jurnal`.

Awalan **POI-**. Penanda: `[RE-K]` dibaca dari kode Sendigs, `[USULAN]` usulan analis, `[KEP]` keputusan pengguna.

## 1. Hak menu (tidak diberikan otomatis)
`po_invoice`: lihat (daftar, detail, unduh berkas), tambah (terima invoice), ubah (batal).

## 2. Kebutuhan fungsional
| ID | Kebutuhan | Sumber |
|---|---|---|
| POI-FR-01 | Satu invoice per termin TOP (DP, Progress, Retensi, Pelunasan). PO tanpa TOP = satu Pelunasan 100%. | `[RE-K]` `[KEP]` |
| POI-FR-02 | Hanya PO disetujui, belum closed, dan bermata uang IDR. | `[KEP]` |
| POI-FR-03 | Nilai dihitung server: total = nilai termin, PPN = porsi PPN PO, DPP = total − PPN. Termin terakhir mengambil sisa. | `[USULAN]` |
| POI-FR-04 | DP boleh kapan saja. Termin lain untuk PO stok membutuhkan penerimaan barang dan tidak melebihi nilai barang diterima. | `[KEP]` |
| POI-FR-05 | Nomor `PI-{yyyy}-{mm}-{000000}`. Satu termin satu invoice aktif; nomor invoice supplier tidak boleh ganda per supplier. | `[RE-K]` `[USULAN]` |
| POI-FR-06 | Berkas invoice PDF/JPG/PNG maksimal 5 MB, tersimpan privat. | `[USULAN]` |
| POI-FR-07 | Batal hanya bila belum diajukan ke Request Payment, jurnal belum diposting, dan uang mukanya belum dipakai. | `[USULAN]` |
| POI-FR-08 | PO ber-invoice tidak dapat direvisi; tidak dapat di-close selama ada invoice belum dibayar. | `[USULAN]` |
| POI-FR-09 | Invoice menjadi sumber Request Payment. PPN tidak ditambahkan lagi; PPh 21/23 dihitung dari DPP. Status diturunkan dari Request Payment. | `[RE-K]` `[USULAN]` |

## 3. Jurnal (`tr_jurnal`, diposting lewat Jurnal All)
Akun (usulan, `config/labmania.php`): Uang Muka Pembelian 1105-01-07, Persediaan 1104-01-01, PPN 1106-01-06, Hutang Dagang 2101-01-01, Hutang Belum Ditagih 2103-01-01.

| Kejadian | Debit | Kredit |
|---|---|---|
| Invoice PO stok | Hutang Belum Ditagih sebesar saldonya, sisanya Uang Muka; PPN | Hutang Dagang |
| Terima barang PO stok | Persediaan | Uang Muka sebesar saldonya, sisanya Hutang Belum Ditagih |
| Invoice DP Departemen/Asset | Uang Muka, PPN | Hutang Dagang |
| Invoice non-DP Departemen/Asset | COA dari PR, PPN | Hutang Dagang; Uang Muka dibalik |
| Payment | Hutang Dagang | PPh, Bank |

Beda dari Sendigs: alokasi mengikuti saldo per PO sehingga urutan invoice dan penerimaan tidak meninggalkan saldo menggantung.

## 4. Di luar cakupan
Valas dan selisih kurs; tagihan per nomor Incoming; penerimaan barang Departemen/Asset; kartu hutang; cetak.

## 5. Pertanyaan terbuka (BA)
- **Q-POI-01** Pemetaan akun di atas, terutama Hutang Belum Ditagih (2103-01-01)?
- **Q-POI-02** Biaya kirim masuk nilai persediaan di GL, sedangkan cost book stok tidak memasukkannya — diterima?
- **Q-POI-03** Retensi dijurnal seperti Progress (Sendigs tidak menjurnal Retensi) — benar?
- **Q-POI-04** Incoming dari Kasbon dan Cash belum menjurnal persediaan (Q-INS-01) — perlu disamakan?
