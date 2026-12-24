const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/** "2026-10-02" → "2 Oktober 2026" (mockup tglPanjang). */
export const tglPanjang = (iso?: string | null) => {
    if (!iso) return '—';
    const [y, m, d] = iso.slice(0, 10).split('-');
    return `${+d} ${BULAN[+m - 1]} ${y}`;
};

/** Rentang tanggal ringkas: "19–20 Januari 2027" (mockup rangePanjang). */
export const rangePanjang = (a?: string | null, b?: string | null) => {
    if (!a) return '—';
    if (!b || a.slice(0, 10) === b.slice(0, 10)) return tglPanjang(a);
    const [y1, m1, d1] = a.slice(0, 10).split('-'), [y2, m2] = b.slice(0, 10).split('-');
    if (y1 === y2 && m1 === m2) return `${+d1}–${tglPanjang(b)}`;
    return y1 === y2 ? `${+d1} ${BULAN[+m1 - 1]} – ${tglPanjang(b)}` : `${tglPanjang(a)} – ${tglPanjang(b)}`;
};

/** Rentang tanggal tabel Pengajuan Biaya: "17 Nov 2026 – 19 Nov 2026" (mockup fmtRange). */
export const rangeSingkat = (a?: string | null, b?: string | null) => {
    const satu = (iso: string) => new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    if (!a) return '—';
    return !b || a.slice(0, 10) === b.slice(0, 10) ? satu(a) : `${satu(a)} – ${satu(b)}`;
};

/** "2026-10-03 09:00:00" → "3 Okt 2026, 09.00" */
export const tglWaktu = (stamp?: string | null) => {
    if (!stamp) return '';
    const d = new Date(stamp.replace(' ', 'T'));
    return Number.isNaN(d.getTime()) ? stamp : d.toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};
