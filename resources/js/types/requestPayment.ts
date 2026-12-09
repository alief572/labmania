// Bentuk data Request Payment dari RequestPaymentController (daftar, ringkasan, riwayat penolakan).
export type RpRow = {
    id: number; nomor: string; jenis: 'kasbon' | 'direct_payment'; tanggal: string; deskripsi: string; total: string; approved_date: string | null;
    bank: string; no_rekening: string; nama_rekening: string; program: string; pemohon: string | null; alasan_tolak_terakhir: string | null;
};
export type RpSummary = { jumlah: number; total: string; per_jenis: Record<string, { jumlah: number; total: string }> };
export type RpHistory = { alasan: string; tanggal: string; batch: string; oleh: string | null };
export type RpItemForm = { id: number; ppn: boolean; pph21: boolean; pph23: boolean; keterangan_finance: string; lampiran: File[] };

const ceilDiv = (a: number, b: number): number => Math.floor((a + b - 1) / b);
const cents = (value: string | number): number => Math.round(Number(value) * 100);

/** Pratinjau pajak di layar; angka resmi dihitung ulang server (RP-FR-05): bulat ke atas ke rupiah penuh, PPh 21 menang bila keduanya. */
export function previewTax(dpp: string | number, ppn: boolean, pph21: boolean, pph23: boolean): { ppn: number; pph: number; dibayarkan: number } {
    const base = cents(dpp);
    const vat = ppn ? ceilDiv(base * 11, 10000) : 0;
    const withholding = pph21 ? ceilDiv(base, 4000) : pph23 ? ceilDiv(base, 5000) : 0;
    return { ppn: vat, pph: withholding, dibayarkan: (base + vat * 100 - withholding * 100) / 100 };
}

export const JENIS_LABEL: Record<string, string> = { kasbon: 'Kasbon', direct_payment: 'Direct Payment' };
