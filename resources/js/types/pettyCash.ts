// Tipe bersama modul Petty Cash (Transaksi, Pelaporan, Approval).
export type Proof = { id: number; name: string; href: string; type: string };
export type Line = { id: number; coa_code: string; nm_coa: string; pengeluaran: string; spesifikasi: string | null; jumlah: number; nominal: string; total: string; bukti: Proof[] };
export type JurnalRow = { coa: string; nm_coa: string; debit: string; kredit: string };
export type Budget = { budget: string; terpakai: string; sisa: string };
export type Pencatatan = {
    id: number; no_pencatatan: string; no_pelaporan: string | null; tanggal: string; master: string; id_petty_cash: number; request_by: string; keterangan: string | null; grand_total: string;
    status: string; status_label: string; dilaporkan: boolean; created_by: number; nama: string | null; lines: Line[]; budget: Budget; jurnal?: JurnalRow[];
};
export type Kontrol = { budget: string; grand_total: string; lain: string; terpakai: string; saldo: string };
export type Pelaporan = {
    id: number; no_pelaporan: string; id_petty_cash: number; master: string; periode_start: string; periode_end: string; grand_total: string; status: string; status_label: string; approver_id: number | null;
    created_by: number; nama: string | null; created_date: string; saldo_seharusnya: string | null; saldo_petty_cash: string | null; selisih_saldo: string | null; alasan_selisih: string | null;
    alasan_reject: string | null; submitted_by: number | null; submitted_date: string | null; approved_by: number | null; approved_date: string | null; rejected_by: number | null; rejected_date: string | null;
    kontrol: Kontrol; pencatatan: Pencatatan[]; log: { aksi: string; label: string; by: string | null; date: string; note: string | null }[]; people: Record<string, string>;
    refill: { nomor: string; status: string; paid_date: string | null } | null; jurnal: { no_transaksi: string; tgl_jurnal: string; coa: string; nm_coa: string; debit: string; kredit: string }[];
};
export const statusPill = (s: string) => (s === 'approved' ? 'st-disetujui' : s === 'reject' ? 'st-ditolak' : s === 'draft' ? 'st-batal' : 'st-menunggu');
export const rp = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : `Rp ${Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`);
