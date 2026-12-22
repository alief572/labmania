<script setup lang="ts">
// Form Request Over Budget: tambah budget item costing atau item baru; budget baru naik setelah disetujui.
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ExpenseBudget from './ExpenseBudget.vue';
import MoneyInput from './MoneyInput.vue';
import { appUrl } from '../composables/appUrl';
import { rupiah as money } from '../composables/costing';
import { useConfirmedMutation } from '../composables/confirmedMutation';
import type { Budget, OpsProgram } from '../types/operations';

const props = defineProps<{ program: OpsProgram; category: string; budget: Budget }>();
const confirmation = useConfirmedMutation();
const { pending } = confirmation;
const costing = props.budget.items.filter((i) => i.id_penjualan_biaya);
const form = useForm({ tipe_biaya: props.category, items: [] as { key: string; item: string; qty: string; harga: string; alasan: string }[] });
const addCosting = () => form.items.push({ key: costing[0].key, item: '', qty: '1', harga: costing[0].harga, alasan: '' });
const addNew = () => form.items.push({ key: '', item: '', qty: '1', harga: '0', alasan: '' });
const pick = (row: { key: string; harga: string }) => { row.harga = costing.find((i) => i.key === row.key)?.harga ?? row.harga; };
const sisaItem = (key: string) => (key ? money(props.budget.items.find((i) => i.key === key)?.sisa || 0) : '—');
const lineTotal = (i: { qty: string; harga: string }) => Math.round(Number(i.qty) * Number(i.harga) * 100) / 100;
const total = computed(() => form.items.reduce((n, i) => n + lineTotal(i), 0));
const back = appUrl(`/pengajuan-biaya/program/${props.program.id}`);
const submit = () => confirmation.form(form, 'post', `/pengajuan-biaya/program/${props.program.id}/overbudget`, {
    title: 'Ajukan Request Over Budget?', confirmLabel: 'Ya, ajukan',
    text: `${props.program.nomor}: tambahan budget ${money(total.value)}. Budget baru bertambah setelah disetujui.`,
});
</script>

<template>
    <form class="stack ob-form" @submit.prevent="submit">
        <section class="panel"><h2><span class="section-number">1</span> Budget saat ini</h2><ExpenseBudget :budget="budget" /></section>
        <section class="panel">
            <h2><span class="section-number">2</span> Tambahan budget</h2>
            <div class="table-wrap"><table data-tour="table">
                <thead><tr><th>No.</th><th>Item</th><th class="money">Sisa item</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total Tambahan</th><th>Alasan *</th><th><span class="sr-only">Hapus</span></th></tr></thead>
                <tbody>
                    <tr v-for="(i, n) in form.items" :key="n">
                        <td>{{ n + 1 }}</td>
                        <td>
                            <select v-if="i.key" v-model="i.key" class="ob-item" :aria-label="`Item costing ${n + 1}`" @change="pick(i)"><option v-for="c in costing" :key="c.key" :value="c.key">{{ c.item }}</option></select>
                            <template v-else><input v-model="i.item" class="ob-item" :aria-label="`Nama item baru ${n + 1}`" maxlength="150" placeholder="Nama item baru" required /><span class="tag">Item baru</span></template>
                        </td>
                        <td class="money">{{ sisaItem(i.key) }}</td>
                        <td><input v-model="i.qty" class="money" :aria-label="`Qty ${n + 1}`" type="number" min="0.01" max="99999999.99" step="0.01" required /></td>
                        <td><MoneyInput v-model="i.harga" :aria-label="`Harga ${n + 1}`" required /></td>
                        <td class="money">{{ money(lineTotal(i)) }}</td>
                        <td><textarea v-model="i.alasan" class="ob-reason" :aria-label="`Alasan ${n + 1}`" maxlength="300" rows="2" required /></td>
                        <td><button type="button" class="btn btn-ghost sm" @click="form.items.splice(n, 1)">Hapus</button></td>
                    </tr>
                    <tr v-if="!form.items.length"><td colspan="8">Belum ada baris. Tambahkan item di bawah.</td></tr>
                </tbody>
                <tfoot>
                    <tr><th colspan="5">Total Request</th><td class="money">{{ money(total) }}</td><td colspan="2"></td></tr>
                    <tr><th colspan="5">Sisa kategori bila disetujui</th><td class="money">{{ money(Number(budget.sisa) + total) }}</td><td colspan="2"></td></tr>
                </tfoot>
            </table></div>
            <div class="ob-add"><button type="button" :disabled="!costing.length" @click="addCosting">+ Item costing</button><button type="button" @click="addNew">+ Item baru</button></div>
        </section>
        <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        <div class="form-actions" data-tour="form-actions"><Link class="btn btn-outline" :href="back">Back</Link><button class="primary" :disabled="form.processing || pending || total <= 0">Save</button></div>
    </form>
</template>

<style scoped>
.ob-form { grid-template-columns: minmax(0, 1fr); gap: 14px; margin-top: 14px; }
.ob-form > .panel { margin-top: 0; }
.ob-form > .panel > h2 { display: flex; align-items: center; margin: 0 0 14px; padding: 0; border: 0; font-size: 15px; }
.ob-add { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
.ob-item { min-width: 180px; margin: 0; }
.ob-reason { min-width: 200px; min-height: 52px; margin: 0; }
.money { white-space: nowrap; }
td > input.money, td :deep(.money-input) { width: 120px; }
tfoot th, tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
.form-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; }
</style>
