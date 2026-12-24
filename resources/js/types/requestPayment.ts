// Bentuk data Request Payment dari RequestPaymentController (daftar, ringkasan, riwayat penolakan).
export type RpRow = {
    id: number; nomor: string; jenis: string; kategori: string; sumber: string; taxable: boolean; ppn_allowed?: boolean; pph_base?: string; print_url: string | null; tanggal: string; deskripsi: string; total: string; approved_date: string | null; tgl_dibutuhkan: string | null;
    bank: string; no_rekening: string; nama_rekening: string; program: string; pemohon: string | null; alasan_tolak_terakhir: string | null;
};
export type RpSummary = { jumlah: number; total: string; per_jenis: Record<string, { jumlah: number; total: string }> };
export type RpHistory = { alasan: string; tanggal: string; batch: string; oleh: string | null };
export type RpItemForm = { id: number; ppn: boolean; pph21: boolean; pph23: boolean; keterangan_finance: string; lampiran: File[] };

const ceilDiv = (a: number, b: number): number => Math.floor((a + b - 1) / b);
const cents = (value: string | number): number => Math.round(Number(value) * 100);

/** Pratinjau pajak di layar; angka resmi dihitung ulang server (RP-FR-05): bulat ke atas ke rupiah penuh, PPh 21 menang bila keduanya. */
export function previewTax(dpp: string | number, ppn: boolean, pph21: boolean, pph23: boolean, pphBase?: string | number): { ppn: number; pph: number; dibayarkan: number } {
    const base = cents(dpp);
    const vat = ppn ? ceilDiv(base * 11, 10000) : 0;
    // Invoice PO: PPh dihitung dari DPP, bukan dari total yang sudah termasuk PPN.
    const taxBase = pphBase === undefined ? base : cents(pphBase);
    const withholding = pph21 ? ceilDiv(taxBase, 4000) : pph23 ? ceilDiv(taxBase, 5000) : 0;
    return { ppn: vat, pph: withholding, dibayarkan: (base + vat * 100 - withholding * 100) / 100 };
}

export const JENIS_LABEL: Record<string, string> = { kasbon: 'Kasbon', direct_payment: 'Direct Payment', kasbon_pr: 'Kasbon PR', expense_direct: 'Expense', expense_reimburse: 'Reimburse Expense', transport: 'Transport',
    periodik: 'Periodik', refill_petty_cash: 'Refill Petty Cash', po_invoice: 'Invoice PO' };

export type RpBatch = {
    id: number; nomor: string; status: 'menunggu' | 'selesai'; jumlah_dokumen: number; total_dibayarkan: string;
    submitted_date: string | null; decided_date: string | null; pengaju: string | null; pemutus: string | null;
};
export type RpItem = {
    id: number; id_pengajuan_biaya: number | null; id_refill?: number | null; dpp: string; flag_ppn: number; flag_pph21: number; flag_pph23: number; nilai_ppn: string; nilai_pph: string; dibayarkan: string;
    id_rp_transfer: number | null; keterangan_finance: string | null; keputusan: 'menunggu' | 'disetujui' | 'ditolak'; alasan_tolak: string | null; nomor: string; jenis: string; sumber: string; kategori: string; print_url: string | null; ref: number;
    tanggal: string; deskripsi: string; status_pengajuan: string; tgl_dibutuhkan: string | null; dibayar: boolean; bank: string; no_rekening: string; nama_rekening: string; request_by: number; program: string;
    pemohon: string | null; lampiran: { id: number; nama_file: string }[];
};
export const KEPUTUSAN_LABEL: Record<string, string> = { menunggu: 'Menunggu', disetujui: 'Disetujui', ditolak: 'Ditolak' };

// ---- halaman Atur Pembayaran ---------------------------------------------------------------------------------------------------
export type RpAturDoc = {
    id: number; nomor: string; jenis: string; sumber: string; kategori: string; taxable: boolean; ppn_allowed?: boolean; pph_base?: string; print_url?: string | null; tanggal: string; deskripsi: string; total: string; bank: string; no_rekening: string; tgl_dibutuhkan: string | null;
    nama_rekening: string; program: string; pemohon: string | null; ppn: boolean; pph21: boolean; pph23: boolean;
};
/** Digit polos dari isian bernominal ("16.500" -> "16500"); bagian setelah koma dibuang. */
export const digits = (v: string): string => String(v).split(',')[0].replace(/\D/g, '').replace(/^0+(?=\d)/, '');
export const thousands = (v: string): string => digits(v).replace(/\B(?=(\d{3})+$)/g, '.');
export type RpBearer = 'recipient' | 'company';
/** Angka satu transfer (RP-FR-19): ke penerima = total dibayarkan - admin bila ditanggung Penerima; keluar bank = ke penerima + admin. */
export function transferTotals(net: number, admin: number, bearer: RpBearer): { net: number; transfer: number; bank: number; valid: boolean } {
    const transfer = net - (bearer === 'recipient' ? admin : 0);
    return { net, transfer, bank: transfer + admin, valid: transfer >= 0 };
}

export type RpTransfer = {
    id: number; id_rp_pengajuan: number; urutan: number; bank: string; no_rek: string; nama: string; admin: string; bearer: 'recipient' | 'company';
    status: 'menunggu' | 'disetujui' | 'dibatalkan' | 'dibayar'; net: string; transfer: string; bank_total?: string;
};
export const TRANSFER_STATUS: Record<string, string> = { menunggu: 'Menunggu', disetujui: 'Disetujui', dibatalkan: 'Dibatalkan', dibayar: 'Dibayar' };
export const BEARER_LABEL: Record<string, string> = { recipient: 'Penerima', company: 'Perusahaan' };
