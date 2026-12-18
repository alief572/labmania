<script setup lang="ts">
// Form Outgoing ATK Household (RE outgoing_stok_atk request): isi Department, tanggal, PIC, keterangan; pilih barang dari "Daftar Barang Stok" (Pindahkan) ke "Daftar Outgoing", lalu Process.
// Qty tidak dibatasi di layar; server mengunci stok gudang sumber dan menolak bila stok kurang.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Barang = { id: number; kode: string; nama: string; kategori: string; unit: string; stok: string };
type Cart = Barang & { qty: string; keterangan: string };
const props = defineProps<{ departments: { id: number; nama: string }[]; today: string; minDate: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ id_dept: '' as number | '', tanggal: props.today, pic: '', note: '', items: [] as { id: number; qty: string; keterangan: string }[] });
const keyword = ref('');
const cart = ref<Cart[]>([]);
// Isian baris pada Daftar Barang Stok disimpan per id barang agar tidak hilang saat tabel digambar ulang.
const draft = reactive<Record<number, { qty: string; keterangan: string }>>({});
const columns = [['#', false], ['Code', true], ['Barang Stok', true], ['Category', true], ['Stok', false], ['Unit', false], ['Request', false], ['Keterangan', false], ['Option', false]]
    .map(([title, orderable], i) => ({ title: title as string, orderable: orderable as boolean, className: i === 4 ? 'dt-right' : undefined }));
const slot = (id: number) => (draft[id] ??= { qty: '', keterangan: '' });

function cleanQty(raw: string): string {
    const v = raw.replace(/[^\d.]/g, '');
    const [a, b = ''] = v.split('.');
    return v.includes('.') ? `${a}.${b.slice(0, 4)}` : a;
}
function move(row: Barang) {
    if (cart.value.some(c => c.id === row.id)) return;
    const d = slot(row.id);
    cart.value.push({ ...row, qty: cleanQty(d.qty), keterangan: d.keterangan });
}
function drop(i: number) { cart.value.splice(i, 1); }
const filled = computed(() => cart.value.filter(c => c.qty !== '' && Number(c.qty) > 0).length);

function submit() {
    form.clearErrors();
    if (!form.id_dept) return void form.setError('id_dept', 'Department belum dipilih ...');
    if (!filled.value) return void form.setError('items', 'Isi Request minimal pada satu barang.');
    form.items = cart.value.map(c => ({ id: c.id, qty: c.qty, keterangan: c.keterangan }));
    return confirmation.form(form, 'post', '/outgoing-stok-atk', { title: 'Are you sure?', text: 'You will not be able to process again this data!', confirmLabel: 'Yes, Process it!' }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Outgoing ATK Household" /><AppLayout title="Outgoing ATK Household" full-width>
        <PageHead title="Gudang Stok / Add Outgoing ATK Household" />
        <form class="batch-card os-form" novalidate @submit.prevent="submit">
            <div class="os-row">
                <div class="os-lbl">Department <span class="req">*</span></div>
                <div class="os-fld">
                    <select v-model="form.id_dept" aria-label="Department" :aria-invalid="!!form.errors.id_dept"><option value="">Select Department</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.nama.toUpperCase() }}</option></select>
                    <small v-if="form.errors.id_dept" class="field-error" role="alert">{{ form.errors.id_dept }}</small></div>
                <div class="os-lbl">Date Transaksi</div>
                <div class="os-fld"><input v-model="form.tanggal" type="date" :min="minDate" :max="today" aria-label="Date Transaksi" /><small v-if="form.errors.tanggal" class="field-error" role="alert">{{ form.errors.tanggal }}</small></div>
            </div>
            <div class="os-row">
                <div class="os-lbl">PIC Request</div>
                <div class="os-fld"><input v-model="form.pic" maxlength="100" aria-label="PIC Request" :aria-invalid="!!form.errors.pic" /><small v-if="form.errors.pic" class="field-error" role="alert">{{ form.errors.pic }}</small></div>
                <div class="os-lbl">Keterangan</div>
                <div class="os-fld"><textarea v-model="form.note" rows="3" maxlength="1000" aria-label="Keterangan" /><small v-if="form.errors.note" class="field-error" role="alert">{{ form.errors.note }}</small></div>
            </div>
            <hr class="os-hr" />
            <h3 class="os-h">Daftar Outgoing</h3>
            <div class="table-wrap"><table class="os-tbl" aria-label="Daftar outgoing">
                <thead><tr><th class="c">#</th><th class="c">Code</th><th class="c">Barang Stok</th><th class="c">Category</th><th class="c">Stok</th><th class="c">Unit</th><th class="c">Request</th><th class="c">Keterangan</th><th class="c">#</th></tr></thead>
                <tbody>
                    <tr v-if="!cart.length"><td colspan="9" class="os-hint">Empty data outgoing.</td></tr>
                    <tr v-for="(c, i) in cart" :key="c.id">
                        <td class="c">{{ i + 1 }}</td><td>{{ c.kode }}</td><td>{{ c.nama }}</td><td>{{ c.kategori }}</td><td class="r">{{ c.stok }}</td><td class="c">{{ c.unit }}</td>
                        <td><input v-model="c.qty" class="os-qty" inputmode="decimal" :aria-label="`Request ${c.nama}`" placeholder="0" @input="c.qty = cleanQty(c.qty)" /></td>
                        <td><input v-model="c.keterangan" maxlength="255" :aria-label="`Keterangan ${c.nama}`" /></td>
                        <td class="c"><button type="button" class="os-del" title="Delete" :aria-label="`Hapus ${c.nama}`" @click="drop(i)">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6" /></svg></button></td>
                    </tr>
                </tbody>
            </table></div>
            <small v-if="form.errors.items" class="field-error" role="alert">{{ form.errors.items }}</small>
            <div class="os-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming" :aria-busy="form.processing || confirming">Process</button>
                <Link class="btn os-back" :href="appUrl('/outgoing-stok-atk')">Back</Link>
            </div>
            <h3 class="os-h">Daftar Barang Stok</h3>
            <div class="os-bar"><label class="os-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari code, barang stok, category…" aria-label="Cari barang stok" /></label></div>
            <ServerTable url="/outgoing-stok-atk/barang" label="Daftar Barang Stok" :keyword="keyword" :columns="columns">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ row.kode }}</template>
                <template #cell-2="{ row }">{{ row.nama }}</template>
                <template #cell-3="{ row }">{{ row.kategori }}</template>
                <template #cell-4="{ row }">{{ row.stok }}</template>
                <template #cell-5="{ row }">{{ row.unit }}</template>
                <template #cell-6="{ row }"><input v-model="slot(row.id).qty" class="os-qty" inputmode="decimal" :aria-label="`Request ${row.nama}`" @input="slot(row.id).qty = cleanQty(slot(row.id).qty)" /></template>
                <template #cell-7="{ row }"><input v-model="slot(row.id).keterangan" maxlength="255" :aria-label="`Keterangan ${row.nama}`" /></template>
                <template #cell-8="{ row }"><button type="button" class="os-move" title="Pindahkan" :aria-label="`Pindahkan ${row.nama}`" :disabled="cart.some(c => c.id === row.id)" @click="move(row)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l19-9-9 19-2-8-8-2z" /></svg></button></template>
            </ServerTable>
        </form>
    </AppLayout>
</template>

<style scoped>
.os-form { padding: 20px 24px; display: grid; gap: 14px; }
.os-row { display: grid; grid-template-columns: 170px minmax(0, 1fr) 170px minmax(0, 1fr); gap: 8px 16px; align-items: start; }
.os-lbl { font-weight: 700; font-size: 13px; padding-top: 10px; } .req { color: #9C2636; }
.os-fld { display: grid; gap: 4px; min-width: 0; } .os-fld select, .os-fld input, .os-fld textarea { margin: 0; width: 100%; }
.os-hr { border: 0; border-top: 1px solid var(--line); margin: 4px 0; }
.os-h { margin: 0; font-size: 16px; color: var(--navy); }
.os-bar { display: flex; justify-content: flex-end; }
.os-search input { width: 320px; max-width: 100%; margin: 0; }
.os-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.os-tbl th, .os-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: middle; }
.os-tbl th { background: var(--navy); color: #fff; font-size: 12px; text-transform: uppercase; }
.os-tbl .r { text-align: right; } .os-tbl .c { text-align: center; }
.os-hint { color: var(--ink-70); font-size: 13px; }
.os-qty { width: 100px; margin: 0; text-align: center; }
.os-del, .os-move { display: inline-grid; place-items: center; width: 30px; height: 30px; min-height: 30px; margin: 0; padding: 0; border-radius: 6px; cursor: pointer; }
.os-del { border: 1px solid #9C2636; background: #fff; color: #9C2636; } .os-del:hover { background: #9C2636; color: #fff; }
.os-move { border: 1px solid var(--navy); background: var(--navy); color: #fff; } .os-move:disabled { opacity: .45; cursor: not-allowed; }
.os-back { background: #9C2636; border-color: #9C2636; color: #fff; }
.os-back:hover { background: #7d1e2b; border-color: #7d1e2b; }
.os-foot { display: flex; gap: 8px; padding-top: 2px; }
@media (max-width: 900px) { .os-row { grid-template-columns: 1fr; } .os-lbl { padding-top: 0; } }
</style>
