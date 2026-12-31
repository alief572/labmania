import { rupiah } from './costing';

export type FinalizeInfo = { nomor: string; judul: string; jenis: string; company?: string | null; masters?: string[]; durasi: number; target: number; harga: number; pendapatan: number; hpp: number; profit: number; bep: number | null; gratis?: boolean; alasan?: string | null };

function el(tag: string, className: string, ...children: (Node | string)[]) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.append(...children);
    return node;
}

/** Isi konfirmasi Finalkan Penjualan Program, urutan barisnya mengikuti mockup qtFinal (mod-program.js). */
export function finalizeConfirmation(i: FinalizeInfo) {
    const warnings: string[] = [];
    // Program gratis (PJ-FR-41): rugi dan titik impas bukan peringatan.
    if (!i.gratis && i.profit < 0) warnings.push('Rugi — pendapatan belum menutup HPP.');
    if (!i.gratis && i.bep === null) warnings.push('Titik impas tidak tercapai.');
    else if (!i.gratis && i.bep !== null && i.bep > i.target) warnings.push(`Titik impas ${i.bep} peserta, di atas ${i.target} peserta.`);
    const rows: [string, string][] = [['Penjualan', `${i.nomor || 'Draft'} — ${i.judul} (${i.jenis === 'b2b' ? 'B2B' : 'Public'})`]];
    if ((i.masters?.length ?? 0) > 1) rows.push(['Master Program', i.masters!.join(' + ')]);
    if (i.jenis === 'b2b' && i.company) rows.push(['Company', i.company]);
    rows.push(['Durasi', `${i.durasi} hari`], ['Target peserta', `${i.target} peserta`]);
    if (i.gratis) rows.push(['Harga jual', `Gratis${i.alasan ? ` · ${i.alasan}` : ''}`], ['Total biaya program', rupiah(i.hpp)]);
    else rows.push(['Harga jual', `${rupiah(i.harga)} / peserta`], ['Pendapatan', rupiah(i.pendapatan)], ['HPP', rupiah(i.hpp)], ['Profit', rupiah(i.profit)], ['Titik impas', i.bep === null ? 'tidak tercapai' : `${i.bep} peserta`]);
    return {
        title: 'Finalkan Penjualan Program',
        // Node DOM, bukan string HTML: judul, company, dan alasan berasal dari isian user.
        body: el('div', '',
            el('p', '', 'Setelah dikonfirmasi, Penjualan Program menjadi ', el('b', '', 'Final'), ' dan terkunci, lalu masuk ke ', el('b', '', 'Quotation'), ' untuk persiapan invoice. Pastikan angka peserta dan harga sudah final.'),
            el('dl', 'sheet-rows', ...rows.map(([k, v]) => el('div', '', el('dt', '', k), el('dd', '', v)))),
            ...warnings.map((w) => el('p', 'notice', w))),
        confirmLabel: 'Ya, finalkan',
    };
}
