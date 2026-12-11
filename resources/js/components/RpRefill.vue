<script setup lang="ts">
// Refill Petty Cash di Request Payment: dokumen refill (dari Approval Pelaporan Petty Cash) dipilih lalu diajukan sebagai satu batch PGJ dengan satu transfer.
// Rekening tujuan diisi Finance di sini karena Master Petty Cash tidak menyimpan rekening. Refill dibayar penuh tanpa pajak.
import { rupiah } from '../composables/costing';
import { useConfirmedMutation } from '../composables/confirmedMutation';
import ConfirmDialog from './ConfirmDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../types/prDepartemen';
import { BEARER_LABEL, digits, thousands, transferTotals, type RpBearer, type RpRefillRow } from '../types/requestPayment';

const props = defineProps<{ refills: RpRefillRow[]; banks: string[]; canAdd: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const picked = ref<number[]>([]);
const open = ref(false);
const form = useForm({ ids: [] as number[], bank: '', no_rek: '', nama: '', admin: '', bearer: 'recipient' as RpBearer, keterangan: '' });
const error = ref('');
const chosen = computed(() => props.refills.filter(r => picked.value.includes(r.id)));
const total = computed(() => chosen.value.reduce((s, r) => s + Number(r.total), 0));
const sums = computed(() => transferTotals(total.value, Number(digits(form.admin) || 0), form.bearer));
const err = (k: string) => (form.errors as Record<string, string>)[k];

function start() { error.value = ''; form.clearErrors(); open.value = true; }
function send() {
    error.value = '';
    if (!form.bank.trim() || !form.no_rek.trim() || !form.nama.trim()) { error.value = 'Bank, no. rekening, dan nama penerima wajib diisi.'; return; }
    if (!/^[\d.\s-]+$/.test(form.no_rek) || !/\d/.test(form.no_rek)) { error.value = 'No. rekening harus berisi angka.'; return; }
    if (!sums.value.valid) { error.value = 'Admin yang ditanggung penerima melebihi nominal transfer.'; return; }
    form.ids = picked.value; form.admin = digits(form.admin);
    return confirmation.form(form, 'post', '/request-payment/refill', { title: `Ajukan ${picked.value.length} refill petty cash?`,
        text: `Total keluar bank ${rupiah(sums.value.bank)}. Refill terkunci dalam satu batch sampai approver memutuskan.`, confirmLabel: 'Ya, ajukan' },
    { preserveScroll: true, onSuccess: () => { open.value = false; picked.value = []; } });
}
</script>

<template>
    <section v-if="refills.length" class="rf-card" aria-label="Refill Petty Cash">
        <header><h2>Refill Petty Cash <span class="rf-count">{{ refills.length }}</span></h2>
            <button v-if="canAdd" type="button" class="btn btn-accent sm" :disabled="!picked.length || confirming" @click="start">Ajukan Refill{{ picked.length ? ` (${picked.length})` : '' }}</button></header>
        <p class="muted">Pelaporan Petty Cash yang disetujui. Isi ulang kas kecil sebesar total pelaporan; tanpa pajak. Rekening tujuan diisi saat mengajukan.</p>
        <div class="rf-wrap"><table>
            <thead><tr><th v-if="canAdd">Pilih</th><th>No. Refill</th><th>Pelaporan</th><th>Petty Cash</th><th>Pemohon</th><th>Tanggal</th><th class="r">Total</th></tr></thead>
            <tbody><tr v-for="r in refills" :key="r.id">
                <td v-if="canAdd" class="c"><span class="checkbox-target"><input v-model="picked" type="checkbox" :value="r.id" :aria-label="`Pilih ${r.nomor}`" /></span></td>
                <td><b>{{ r.nomor }}</b></td><td>{{ r.no_pelaporan }}</td><td>{{ r.master }}</td><td>{{ r.pemohon || '—' }}</td><td>{{ tanggal(r.tanggal) }}</td><td class="r"><b>{{ rupiah(Number(r.total)) }}</b></td>
            </tr></tbody>
        </table></div>
    </section>

    <ConfirmDialog v-if="open" title="Ajukan Refill Petty Cash" size="wide" confirm-label="Ajukan" :busy="form.processing || confirming" @cancel="open = false" @confirm="send">
        <p class="rf-sum"><b>{{ picked.length }}</b> refill · total <b>{{ rupiah(total) }}</b></p>
        <div class="rf-grid">
            <label>Bank <span class="req">*</span><input v-model="form.bank" list="rf-banks" maxlength="100" placeholder="Bank tujuan" /><datalist id="rf-banks"><option v-for="b in banks" :key="b" :value="b" /></datalist></label>
            <label>No. Rekening <span class="req">*</span><input v-model="form.no_rek" maxlength="80" inputmode="numeric" placeholder="Nomor rekening" /></label>
            <label>Nama Penerima <span class="req">*</span><input v-model="form.nama" maxlength="160" placeholder="Nama pemilik rekening" /></label>
            <label>Admin<input :value="thousands(form.admin)" inputmode="numeric" maxlength="19" placeholder="0" @input="form.admin = digits(($event.target as HTMLInputElement).value)" /></label>
            <label>Admin ditanggung<select v-model="form.bearer"><option value="recipient">{{ BEARER_LABEL.recipient }}</option><option value="company">{{ BEARER_LABEL.company }}</option></select></label>
            <label class="full">Keterangan<input v-model="form.keterangan" maxlength="500" placeholder="Opsional" /></label>
        </div>
        <p class="rf-sum">Ke penerima <b>{{ rupiah(sums.transfer) }}</b> · keluar bank <b>{{ rupiah(sums.bank) }}</b></p>
        <p v-if="error || err('transfers') || err('items') || err('bank')" class="error" role="alert">{{ error || err('transfers') || err('items') || err('bank') }}</p>
    </ConfirmDialog>
</template>

<style scoped>
.rf-card { margin: 0 0 14px; padding: 14px 16px; border: 1px solid var(--line); border-left: 4px solid #1F6B4F; border-radius: 8px; background: #fff; }
.rf-card header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.rf-card h2 { margin: 0; font-size: 15px; color: var(--navy); }
.rf-count { margin-left: 6px; padding: 1px 8px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; }
.rf-card p.muted { margin: 6px 0 10px; font-size: 12px; }
.rf-wrap { overflow-x: auto; }
.rf-wrap table { width: 100%; min-width: 640px; border-collapse: collapse; }
.rf-wrap th { padding: 8px 10px; background: #F2F5F9; font-size: 12px; text-align: left; color: var(--navy); }
.rf-wrap td { padding: 8px 10px; border-top: 1px solid var(--line); font-size: 13px; }
.rf-wrap .c { text-align: center; width: 56px; } .rf-wrap .r { text-align: right; white-space: nowrap; }
.rf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; }
.rf-grid label { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.rf-grid input, .rf-grid select { margin: 0; width: 100%; } .rf-grid .full { grid-column: 1 / -1; }
.rf-sum { margin: 10px 0; font-size: 13px; }
@media (max-width: 700px) { .rf-grid { grid-template-columns: 1fr; } }
</style>
