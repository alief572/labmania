const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** Format tanggal gaya Sendigs: 11-Dec-2026 (tanggal) atau 11-Dec-2026 09:05:00 (tanggal + jam). */
export function dmy(value?: string | null, withTime = false): string {
    const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}:\d{2}))?/.exec(value ?? '');
    if (!m) return value || '—';
    const date = `${m[3]}-${MONTHS[Number(m[2]) - 1] ?? m[2]}-${m[1]}`;
    return withTime && m[4] ? `${date} ${m[4]}` : date;
}
