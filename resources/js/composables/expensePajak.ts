// Hitungan PPN/PPh di form expense (ESP-FR-30, ESP-FR-31). Hanya pratinjau; angka resmi dihitung server (ExpensePajak).
import type { JurnalRow } from '../components/JurnalPreview.vue';

export type PajakAkun = { ppn: string; pph21: string; pph23: string };
export type PphJenis = '21' | '23';

/** PPh dibagi ke baris yang dicentang dan bernilai, proporsional; sisa pembulatan di baris terakhir. */
export function alokasiPph(totals: number[], kena: boolean[], pph: number): number[] {
    const out = totals.map(() => 0);
    const pilih = totals.map((_, i) => i).filter(i => kena[i] && totals[i] > 0);
    const dasar = pilih.reduce((s, i) => s + totals[i], 0);
    let sisa = pph;
    pilih.forEach((i, n) => { out[i] = n === pilih.length - 1 ? sisa : Math.floor((pph * totals[i] / dasar) * 100) / 100; sisa = Math.round((sisa - out[i]) * 100) / 100; });
    return out;
}

/** Baris PPN (debit) dan PPh (kredit) untuk preview jurnal. */
export function barisPajak(akun: PajakAkun, ppn: number, pph: number, jenis: PphJenis): { ppn: JurnalRow | null; pph: JurnalRow | null } {
    return {
        ppn: ppn > 0 ? { coa: akun.ppn, akun: 'PPN', desc: 'PPN', d: ppn, k: 0 } : null,
        pph: pph > 0 ? { coa: jenis === '21' ? akun.pph21 : akun.pph23, akun: `Hutang PPh ${jenis}`, desc: `PPh ${jenis} (dipotong)`, d: 0, k: pph } : null,
    };
}
