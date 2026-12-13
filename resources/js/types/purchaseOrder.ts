export type ListRow = { id: number; no_surat: string; no_pr: string; no_incoming: string; tanggal: string; jenis: string; jenis_kode: string; supplier: string; progress: string; penerimaan: string; mata_uang: string; total: string; revisi: number; keterangan: string; alasan_tolak: string; alasan_close: string; oleh: string | null; created_date: string | null; closed: boolean; dapat_diubah: boolean };

export type Item = { id: number; id_pr_detail: number; no_pr: string; kode: string; nama: string; deskripsi: string; unit: string | null; unit_packing: string | null; konversi: string; qty_pr: string; qty: string; harga: string; harga_acuan: string | null; gross: string; disc_persen: string; disc_nilai: string; ppn: string; ppn_persen: string; ppn_nilai: string; total: string; diterima: string; note: string; sisa?: string };

export type Top = { group_top: string; persen: string; nilai?: string; keterangan: string };

export type Po = { id: number; no_po: string; no_surat: string; jenis: string; jenis_label: string; tanggal: string; id_supplier: number; supplier: string; supplier_alamat: string | null; departemen: string; loi: string; mata_uang: string; kurs: string; term: string; tanggal_diharapkan: string | null; keterangan: string; subtotal: string; total_diskon: string; total_ppn: string; biaya_kirim: string; grand_total: string; status: string; progress: string; revisi: number; oleh: string | null; created_date: string | null; disetujui_oleh: string | null; disetujui_tgl: string | null; ditolak_oleh: string | null; alasan_tolak: string; ditutup_oleh: string | null; ditutup_tgl: string | null; alasan_close: string; closed: boolean; dapat_diubah: boolean; items: Item[]; top: Top[] };

export const money = (v: string | number) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const angka = (v: string | number) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
export const round2 = (n: number) => Math.round((n + Number.EPSILON) * 100) / 100;
export const badgeClass = (label: string) => (['Approved', 'Complete'].includes(label) ? 'ok' : label === 'Reject' ? 'bad' : label === 'Closed' ? 'off' : 'wait');
