<script setup lang="ts">
// Modal pengajuan dari gear daftar, data dari /pengajuan-biaya/pengajuan/{id}?modal=1 (pola detail Invoice). Mengikuti mockup:
// lihat = pbView (info, Tutup), proses = pbProcess (Keputusan + Alasan tolak, Simpan Keputusan), paid = pbPaid (Tanggal bayar + Keterangan).
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import ExpenseDetail, { type ExpenseDetailProps } from './ExpenseDetail.vue';
import { appUrl } from '../composables/appUrl';
import { rupiah as money } from '../composables/costing';
import { useConfirmedMutation } from '../composables/confirmedMutation';

export type ExpenseDialogMode = 'lihat' | 'proses' | 'paid';
const props = withDefaults(defineProps<{ id: number | null; mode?: ExpenseDialogMode }>(), { mode: 'lihat' });
const emit = defineEmits<{ close: [] }>();
const detail = ref<ExpenseDetailProps | null>(null);
const loading = ref(false), error = ref('');
let controller: AbortController | undefined;

const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const form = useForm({ keputusan: 'setujui' as 'setujui' | 'tolak', alasan_tolak: '', paid_date: today, paid_keterangan: '', bukti: [] as File[] });
const invalid = ref('');
const confirmation = useConfirmedMutation();
const { pending } = confirmation;
const busy = computed(() => form.processing || pending.value);

async function load(id: number) {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true; error.value = ''; detail.value = null; invalid.value = '';
    form.reset(); form.clearErrors();
    try {
        const response = await fetch(appUrl(`/pengajuan-biaya/pengajuan/${id}?modal=1`), { signal: current.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(response.status === 403 ? 'Anda tidak memiliki akses ke pengajuan ini.' : 'Detail pengajuan tidak dapat dimuat.');
        const data = await response.json();
        if (!current.signal.aborted) detail.value = data;
    } catch (e) {
        if (!current.signal.aborted) error.value = e instanceof Error ? e.message : 'Detail pengajuan tidak dapat dimuat.';
    } finally {
        if (!current.signal.aborted) loading.value = false;
    }
}
watch(() => [props.id, props.mode] as const, ([id]) => { if (id) load(id); }, { immediate: true });
function close() { if (busy.value) return; controller?.abort(); emit('close'); }
onBeforeUnmount(() => controller?.abort());

const h = computed(() => detail.value?.header);
const jenis = computed(() => (h.value?.jenis === 'direct_payment' ? 'Direct Payment' : 'Kasbon'));
const kategori = computed(() => (h.value?.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost'));
const overbudget = computed(() => Number(h.value?.nominal_overbudget || 0));
// Aksi hanya bila status dan hak masih cocok saat modal dibuka; selain itu modal jatuh ke tampilan info.
const canAct = computed(() => !!detail.value && (props.mode === 'proses' ? detail.value.canApprove && h.value?.status === 'menunggu'
    : props.mode === 'paid' ? detail.value.canPay && h.value?.status === 'disetujui' : false));
const title = computed(() => !h.value ? 'Detail Pengajuan'
    : props.mode === 'proses' && canAct.value ? `Approval ${jenis.value} ${h.value.nomor}`
    : props.mode === 'paid' && canAct.value ? `Tandai Paid — ${h.value.nomor}` : `${jenis.value} ${h.value.nomor}`);
const blocked = computed(() => !detail.value || props.mode === 'lihat' || canAct.value ? ''
    : h.value?.status !== (props.mode === 'paid' ? 'disetujui' : 'menunggu') ? 'Status pengajuan sudah berubah; tidak dapat diproses lagi.'
    : props.mode === 'paid' ? 'Anda tidak punya hak Manage di Pengajuan Biaya.' : 'Anda tidak dapat memproses pengajuan ini.');

function save() {
    if (!h.value || !canAct.value) return;
    invalid.value = '';
    if (props.mode === 'proses') {
        if (form.keputusan === 'tolak' && !form.alasan_tolak.trim()) { invalid.value = 'Alasan wajib bila ditolak'; return; }
        const setuju = form.keputusan === 'setujui';
        return confirmation.form(form, 'post', `/pengajuan-biaya/pengajuan/${h.value.id}/${form.keputusan}`, {
            title: `${setuju ? 'Setujui' : 'Tolak'} ${h.value.nomor}?`, danger: !setuju, confirmLabel: setuju ? 'Setujui' : 'Tolak',
            text: `Total ${money(h.value.total)}.${setuju && overbudget.value > 0 ? ` Termasuk overbudget ${money(overbudget.value)}; budget ${kategori.value} bertambah sebesar itu.` : ''}${!setuju && overbudget.value > 0 ? ' Seluruh pengajuan ditolak.' : ''}`,
        }, { preserveScroll: true, onSuccess: () => { form.reset(); emit('close'); } });
    }
    if (!form.paid_date) { invalid.value = 'Tanggal bayar wajib diisi'; return; }
    if (form.paid_date < h.value.tanggal) { invalid.value = 'Tanggal bayar tidak boleh sebelum tanggal pengajuan'; return; }
    return confirmation.form(form, 'post', `/pengajuan-biaya/pengajuan/${h.value.id}/paid`, {
        title: `Tandai Paid ${h.value.nomor}?`, danger: true, confirmLabel: 'Tandai Paid',
        text: `${jenis.value} ${money(h.value.total)}. Setelah ditandai, progres menjadi Paid dan tidak dapat diubah.`,
    }, { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); emit('close'); } });
}
</script>

<template>
    <ConfirmDialog v-if="id" :title="title" :size="mode === 'paid' && canAct ? undefined : 'wide'" :info="!canAct" :busy="busy"
        :confirm-label="mode === 'paid' ? 'Tandai Paid' : 'Simpan Keputusan'" @confirm="save" @cancel="close">
        <p v-if="loading" role="status">Memuat detail…</p>
        <p v-else-if="error" class="error" role="alert">{{ error }}</p>
        <template v-else-if="detail && h">
            <template v-if="mode === 'paid' && canAct">
                <p class="hint pbd-top">{{ jenis }} {{ money(h.total) }}<template v-if="h.bank"> ke {{ h.bank }} · {{ h.no_rekening }} a.n. {{ h.nama_rekening }}</template>. Setelah ditandai, progres menjadi <b>Paid</b> dan tidak dapat diubah.</p>
                <div class="pbd-form">
                    <label>Tanggal bayar <span class="req">*</span><input v-model="form.paid_date" class="input" type="date" :min="h.tanggal" :max="today" required /></label>
                    <label>Keterangan / bukti transfer<input v-model="form.paid_keterangan" class="input" maxlength="150" placeholder="mis. Transfer BCA, no. referensi" /></label>
                    <label>Lampiran bukti transfer (opsional, PDF/JPG/PNG maks. 5 MB)<input type="file" accept=".pdf,.jpg,.jpeg,.png" multiple @change="form.bukti = Array.from(($event.target as HTMLInputElement).files || [])" /></label>
                </div>
            </template>
            <template v-else>
                <div v-if="mode === 'proses' && canAct && overbudget > 0" class="notice"><span><span class="tag tag-ob">Overbudget</span> Pengajuan ini melebihi budget <b>{{ money(overbudget) }}</b> (dalam budget {{ money(Number(h.total) - overbudget) }}). Bila disetujui, budget {{ kategori }} bertambah {{ money(overbudget) }}. Bila ditolak, seluruh pengajuan ditolak.</span></div>
                <p v-if="blocked" class="notice" role="status"><span>{{ blocked }}</span></p>
                <ExpenseDetail :detail="detail" :printable="mode === 'lihat'" />
                <div v-if="mode === 'proses' && canAct" class="pbd-form grid2">
                    <label>Keputusan <span class="req">*</span><select v-model="form.keputusan" class="input" @change="invalid = ''"><option value="setujui">Setujui</option><option value="tolak">Tolak</option></select></label>
                    <label>Alasan tolak<textarea v-model="form.alasan_tolak" class="input" rows="2" maxlength="2000" placeholder="Wajib bila ditolak" :aria-invalid="!!invalid" @input="invalid = ''" /></label>
                </div>
            </template>
            <p v-if="invalid" class="error" role="alert">{{ invalid }}</p>
            <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </template>
    </ConfirmDialog>
</template>

<style scoped>
.pbd-form { display: grid; gap: 12px; margin-top: 14px; }
.pbd-form.grid2 { grid-template-columns: 1fr 1fr; }
.pbd-form label { display: grid; gap: 6px; font-size: 13px; font-weight: 600; }
.pbd-top { margin-top: 0; }
.notice { margin: 0 0 14px; }
@media (max-width: 600px) { .pbd-form.grid2 { grid-template-columns: 1fr; } }
</style>
