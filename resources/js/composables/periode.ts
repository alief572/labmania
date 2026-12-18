const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/** "2026-12" -> "Desember 2026"; nilai lain dikembalikan apa adanya. */
export function periodeLabel(p: string | null | undefined): string {
    const m = /^(\d{4})-(\d{2})$/.exec(p ?? '');
    return m && Number(m[2]) >= 1 && Number(m[2]) <= 12 ? `${BULAN[Number(m[2]) - 1]} ${m[1]}` : (p ?? '');
}
