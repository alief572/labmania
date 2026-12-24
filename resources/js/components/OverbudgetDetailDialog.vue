<script setup lang="ts">
// Modal Request Over Budget: lihat (info) atau proses (Setujui / Tolak). Data dari /pengajuan-biaya/overbudget/{id}.
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import { appUrl } from '../composables/appUrl';
import { rupiah as money } from '../composables/costing';
import { useConfirmedMutation } from '../composables/confirmedMutation';
import { tglPanjang } from '../composables/tanggal';
import type { Budget } from '../types/operations';

type Detail = {
    header: { id: number; nomor: string; tanggal: string; total: string; status: string; tipe_biaya: string; pengaju: string; approver: string | null; alasan_tolak: string | null };
    program: { nomor: string; judul: string; closed: boolean };
    details: { id: number; id_penjualan_biaya: number | null; item: string; qty: string; harga: string; total: string; alasan: string }[];
    budget: Budget; canApprove: boolean;
};
const props = withDefaults(defineProps<{ id: number | null; mode?: 'lihat' | 'proses' }>(), { mode: 'lihat' });
const emit = defineEmits<{ close: [] }>();
const detail = ref<Detail | null>(null);
const loading = ref(false), error = ref(''), invalid = ref('');
let controller: AbortController | undefined;
const form = useForm({ keputusan: 'setujui' as 'setujui' | 'tolak', alasan_tolak: '' });
const confirmation = useConfirmedMutation();
const { pending } = confirmation;
const busy = computed(() => form.processing || pending.value);
const labels: Record<string, string> = { menunggu: 'Menunggu Approval', disetujui: 'Disetujui', ditolak: 'Ditolak', batal: 'Batal' };

async function load(id: number) {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true; error.value = ''; detail.value = null; invalid.value = '';
    form.reset(); form.clearErrors();
    try {
        const response = await fetch(appUrl(`/pengajuan-biaya/overbudget/${id}`), { signal: current.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(response.status === 403 ? 'Anda tidak memiliki akses ke request ini.' : 'Detail request tidak dapat dimuat.');
        const data = await response.json();
        if (!current.signal.aborted) detail.value = data;
    } catch (e) {
        if (!current.signal.aborted) error.value = e instanceof Error ? e.message : 'Detail request tidak dapat dimuat.';
    } finally {
        if (!current.signal.aborted) loading.value = false;
    }
}
watch(() => [props.id, props.mode] as const, ([id]) => { if (id) load(id); }, { immediate: true });
function close() { if (busy.value) return; controller?.abort(); emit('close'); }
onBeforeUnmount(() => controller?.abort());

const h = computed(() => detail.value?.header);
const kategori = computed(() => (h.value?.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost'));
const canAct = computed(() => props.mode === 'proses' && !!detail.value?.canApprove && h.value?.status === 'menunggu');
const title = computed(() => (h.value ? `${canAct.value ? 'Approval' : 'Request Over Budget'} ${h.value.nomor}` : 'Request Over Budget'));
const sisaItem = (idBiaya: number | null) => (idBiaya ? money(detail.value?.budget.items.find((i) => i.id_penjualan_biaya === idBiaya)?.sisa || 0) : 'Item baru');

function save() {
    if (!h.value || !canAct.value) return;
    invalid.value = '';
    const setuju = form.keputusan === 'setujui';
    if (!setuju && !form.alasan_tolak.trim()) { invalid.value = 'Alasan wajib bila ditolak'; return; }
    return confirmation.form(form, 'post', `/pengajuan-biaya/overbudget/${h.value.id}/${form.keputusan}`, {
        title: `${setuju ? 'Setujui' : 'Tolak'} ${h.value.nomor}?`, danger: !setuju, confirmLabel: setuju ? 'Setujui' : 'Tolak',
        text: setuju ? `Budget ${kategori.value} bertambah ${money(h.value.total)}.` : 'Budget tidak berubah.',
    }, { preserveScroll: true, onSuccess: () => { form.reset(); emit('close'); } });
}
</script>

<template>
    <ConfirmDialog v-if="id" :title="title" size="wide" :info="!canAct" :busy="busy" confirm-label="Simpan Keputusan" @confirm="save" @cancel="close">
        <p v-if="loading" role="status">Memuat detail…</p>
        <p v-else-if="error" class="error" role="alert">{{ error }}</p>
        <template v-else-if="detail && h">
            <p v-if="mode === 'proses' && !canAct" class="notice" role="status">{{ h.status !== 'menunggu' ? 'Status request sudah berubah; tidak dapat diproses lagi.' : 'Anda tidak dapat memproses request ini.' }}</p>
            <div class="obd-kvs">
                <div><span>Program</span><b><span class="code">{{ detail.program.nomor }}</span> · {{ detail.program.judul }}</b></div>
                <div><span>Kategori</span><b>{{ kategori }}</b></div>
                <div><span>Status</span><b><span class="badge" :class="`st-${h.status}`">{{ labels[h.status] }}</span></b></div>
                <div><span>Request By</span><b>{{ h.pengaju }} · {{ tglPanjang(h.tanggal) }}</b></div>
                <div v-if="h.approver"><span>Diputuskan oleh</span><b>{{ h.approver }}</b></div>
                <div v-if="h.alasan_tolak"><span>Alasan ditolak</span><b>{{ h.alasan_tolak }}</b></div>
                <div><span>Posisi budget</span><b>Budget {{ money(detail.budget.budget) }} · Aktual {{ money(detail.budget.aktual) }} · Sisa {{ money(detail.budget.sisa) }}</b></div>
            </div>
            <div class="table-wrap"><table>
                <thead><tr><th>Item</th><th class="money">Sisa item</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total</th><th>Alasan</th></tr></thead>
                <tbody><tr v-for="d in detail.details" :key="d.id"><td>{{ d.item }}</td><td class="money">{{ sisaItem(d.id_penjualan_biaya) }}</td><td class="money">{{ Number(d.qty).toLocaleString('id-ID') }}</td><td class="money">{{ money(d.harga) }}</td><td class="money">{{ money(d.total) }}</td><td class="obd-reason">{{ d.alasan }}</td></tr></tbody>
                <tfoot><tr><td colspan="4"><b>Total</b></td><td class="money"><b>{{ money(h.total) }}</b></td><td></td></tr></tfoot>
            </table></div>
            <div v-if="canAct" class="obd-form">
                <label><span>Keputusan <span class="req">*</span></span><select v-model="form.keputusan" class="input" @change="invalid = ''"><option value="setujui">Setujui</option><option value="tolak">Tolak</option></select></label>
                <label>Alasan tolak<textarea v-model="form.alasan_tolak" class="input" rows="2" maxlength="2000" placeholder="Wajib bila ditolak" :aria-invalid="!!invalid" @input="invalid = ''" /></label>
            </div>
            <p v-if="invalid" class="error" role="alert">{{ invalid }}</p>
            <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </template>
    </ConfirmDialog>
</template>

<style scoped>
/* Bukan <dl>: gaya global .dialog-body > dl menjadikannya dua kolom. */
.obd-kvs { display: grid; grid-template-columns: minmax(0, 1fr); gap: 6px; margin: 0 0 14px; font-size: 13px; }
.obd-kvs > div { display: grid; grid-template-columns: 140px minmax(0, 1fr); gap: 10px; align-items: baseline; }
.obd-kvs > div > span { color: var(--ink-70); font-weight: 600; }
.obd-kvs b { overflow-wrap: anywhere; }
.money { white-space: nowrap; text-align: right; }
.obd-reason { min-width: 160px; white-space: pre-line; }
.obd-form { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
.obd-form label { display: grid; gap: 6px; font-size: 13px; font-weight: 600; }
@media (max-width: 600px) { .obd-form, .obd-kvs > div { grid-template-columns: minmax(0, 1fr); gap: 2px; } }
</style>
