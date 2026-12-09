import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { ExpenseDialogMode } from '../components/ExpenseDetailDialog.vue';
import { appUrl } from './appUrl';
import { rupiah as money } from './costing';
import { useConfirmedMutation } from './confirmedMutation';

// Gear baris pengajuan (mockup rowGear/gearMenu): Lihat / Proses / Tandai Paid membuka modal, Batalkan untuk pengaju saat Waiting Approval, Lihat Riwayat ke Activity Log yang difilter.
export function useExpenseRowActions() {
    const page = usePage();
    const confirmation = useConfirmedMutation();
    // Modal Lihat / Proses / Tandai Paid (ExpenseDetailDialog).
    const viewing = ref<number | null>(null), mode = ref<ExpenseDialogMode>('lihat');
    const open = (id: number, as: ExpenseDialogMode = 'lihat') => { mode.value = as; viewing.value = id; };
    // Tandai Paid manual ditutup setelah Approval Request Payment ada (RP-FR-15): Paid hanya lewat keputusan Setuju di sana.
    const canPay = computed(() => ((page.props.permissions as Record<string, string[]>)?.pengajuan_biaya ?? []).includes('Manage') && !page.props.paidViaRequestPayment);
    const canLog = computed(() => ((page.props.permissions as Record<string, string[]>)?.activity_log ?? []).includes('View'));
    const historyUrl = (id: number) => appUrl(`/activity-log?ref_table=pengajuan_biaya&ref_id=${id}`);
    const cancel = (row: { id: number; nomor: string; total: string | number }) => confirmation.visit('post', `/pengajuan-biaya/pengajuan/${row.id}/batal`, {}, {
        title: 'Batalkan pengajuan?', confirmLabel: 'Batalkan', danger: true,
        text: `Batalkan ${row.nomor} (${money(row.total)})? Budget yang dipesan kembali tersedia. Tindakan ini tidak dapat diurungkan.`,
    }, { preserveScroll: true });
    return { viewing, mode, open, canPay, canLog, historyUrl, cancel, cancelling: confirmation.pending };
}
