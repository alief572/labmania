// Jurnal All dan Report Jurnal All (RE jurnal_all dan report_jurnal_all Sendigs).
export type Tab = { code: string; label: string };
export type Card = { code: string; label: string; jumlah: number; debit: string; tertua: string | null; umur_hari: number | null };
export type Row = { no_transaksi: string; jenis_transaksi: string; tab: string; jenis_label: string; tanggal: string; keterangan: string; debit: string; kredit: string; baris: number;
    no_accounting: string | null; tgl_posting: string | null; posted_by: string | null; dapat_diposting: boolean; alasan: string | null };
export type Detail = { no_transaksi: string; jenis_transaksi: string; jenis_label: string; tipe: string | null; tanggal: string; status: string; posted: boolean; no_accounting: string | null; tgl_posting: string | null; posted_by: string | null;
    baris: { tanggal: string; coa: string; nama: string | null; keterangan: string | null; debit: string; kredit: string }[]; total_debit: string; total_kredit: string; balance: boolean; dapat_diposting: boolean; alasan: string[] };
export const idr = (v: string | number) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
