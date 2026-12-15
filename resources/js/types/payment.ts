// Bentuk data Payment dari PaymentController (antrean, riwayat, form bayar) dan hitungan pratinjau; angka resmi dihitung ulang server (Payments).
export type PayBank = { id: number; nama_bank: string | null; rekening: string; nama: string; coa_bank: string };
export type PayDoc = {
    id: number; id_pengajuan_biaya: number | null; nomor: string; jenis: string; sumber: string; print_url: string | null; fixed_coa: boolean; deskripsi: string; tanggal: string; pemohon: string | null;
    dpp: string; nilai_ppn: string; nilai_pph: string; flag_pph21: number; flag_pph23: number; dibayarkan: string; coa_options: Record<string, string>;
};
export type PayTransfer = { id: number; urutan: number; bank: string; no_rek: string; nama: string; admin: string; bearer: 'recipient' | 'company'; batch: string };
/** Prasyarat master yang belum lengkap (PAY-FR-18); link hanya dipakai bila boleh (hak View menu tujuan). */
export type PayReadiness = { kode: string; pesan: string; link: string | null; boleh: boolean };
export type PayPlan = { net: string; transfer: string; bank: string };
export type PayJournalRow = { coa: string; nm_coa: string; keterangan: string; debit: string; kredit: string };
export type PayPreview = {
    rows: PayJournalRow[]; plan: PayPlan;
    actual: { mode: string; received: string; charge: string; bank: string; adjustment: string; difference: boolean };
};

export const ACTUAL_BEARER_LABEL: Record<string, string> = { company: 'Perusahaan', recipient: 'Penerima', free: 'Gratis (bank tidak memotong)' };

/** Perbedaan dari rencana di layar (PAY-FR-06): sama dengan aturan server, hanya untuk memunculkan kolom keterangan wajib. */
export function differs(plan: PayPlan, admin: string, bearer: string, received: string, charge: string, mode: string): boolean {
    const noCharge = Number(charge || 0) === 0 && Number(admin) === 0;
    return Number(charge || 0) !== Number(admin) || Number(received || 0) !== Number(plan.transfer) || (!noCharge && mode !== bearer);
}
