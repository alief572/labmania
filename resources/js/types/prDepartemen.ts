// Bentuk data PR Departemen dari PrDepartemenController (daftar, antrean, form, detail).
export type PrStage = { no: number; name: string; state: 'done' | 'active' | 'reject' | 'pending' };
export type PrProgressData = { stage: number; state: string; text: string; meta: string; reason: string | null; stages: PrStage[] };
export type PrRow = {
    id: number; no_pengajuan: string; no_pr: string | null; project_name: string; tingkat_pr: 'normal' | 'urgent'; departemen: string; pembuat: string | null;
    created_date: string; status: string; status_label: string; progress: PrProgressData; own: boolean; can_edit: boolean; can_close: boolean;
};
export const statusClass = (status: string): string => (status.startsWith('menunggu') ? 'st-menunggu' : status.startsWith('ditolak') ? 'st-ditolak' : status === 'disetujui' ? 'st-disetujui' : 'st-batal');
export const tanggal = (value?: string | null): string => {
    if (!value) return '—';
    const d = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
};
