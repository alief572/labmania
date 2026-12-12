<script setup lang="ts">
// Form Adjustment Stock (RE adjustment_stock add): pilih tipe PLUS/MINUS; Gudang dan PIC muncul setelah tipe dipilih; satu barang, qty, keterangan, dan No BA per transaksi.
// Server memvalidasi ulang semuanya dan menolak MINUS bila stok kurang.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps<{ tipe: Record<string, string>; warehouses: { id: number; nama: string }[]; materials: { id: number; nama: string }[] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ adjustment_type: '', id_gudang: (props.warehouses[0]?.id ?? '') as number | '', pic: '', id_material: '' as number | '', qty_oke: '', keterangan: '', no_ba: '' });

function cleanQty() {
    const v = form.qty_oke.replace(/[^\d.]/g, '');
    const [a, b = ''] = v.split('.');
    form.qty_oke = v.includes('.') ? `${a}.${b.slice(0, 2)}` : a;
}
function submit() {
    form.clearErrors();
    type Field = 'adjustment_type' | 'id_gudang' | 'pic' | 'id_material' | 'qty_oke' | 'no_ba';
    const need: [boolean, Field, string][] = [
        [!form.adjustment_type, 'adjustment_type', 'Adjustment type is Empty, please input first ...'],
        [!form.id_gudang, 'id_gudang', 'Gudang is Empty, please input first ...'],
        [!form.pic.trim(), 'pic', 'PIC is Empty, please input first ...'],
        [!form.id_material, 'id_material', 'Material is Empty, please input first ...'],
        [!form.qty_oke || Number(form.qty_oke) <= 0, 'qty_oke', 'Qty is Empty, please input first ...'],
        [!form.no_ba.trim(), 'no_ba', 'No BA is Empty, please input first ...'],
    ];
    const miss = need.find(([bad]) => bad);
    if (miss) return void form.setError(miss[1], miss[2]);
    return confirmation.form(form, 'post', '/adjustment-stock', { title: 'Are you sure?', text: 'You will not be able to process again this data!', confirmLabel: 'Yes, Process it!' }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Add Adjustment" /><AppLayout title="Add Adjustment" full-width>
        <PageHead title="Warehouse Stok / Add Adjustment" />
        <form class="batch-card as-form" novalidate @submit.prevent="submit">
            <div class="as-row">
                <div class="as-lbl">Adjustment Type <span class="req">*</span></div>
                <div class="as-fld">
                    <select v-model="form.adjustment_type" aria-label="Adjustment Type" :aria-invalid="!!form.errors.adjustment_type"><option value="">Select Type</option><option v-for="(label, key) in tipe" :key="key" :value="key">{{ label }}</option></select>
                    <small v-if="form.errors.adjustment_type" class="field-error" role="alert">{{ form.errors.adjustment_type }}</small></div>
            </div>
            <div v-if="form.adjustment_type" class="as-row">
                <div class="as-lbl">Gudang <span class="req">*</span></div>
                <div class="as-fld">
                    <select v-model="form.id_gudang" aria-label="Gudang" :aria-invalid="!!form.errors.id_gudang"><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.nama.toUpperCase() }}</option></select>
                    <small v-if="form.errors.id_gudang" class="field-error" role="alert">{{ form.errors.id_gudang }}</small></div>
                <div class="as-lbl">PIC <span class="req">*</span></div>
                <div class="as-fld"><input v-model="form.pic" maxlength="100" placeholder="PIC" aria-label="PIC" :aria-invalid="!!form.errors.pic" /><small v-if="form.errors.pic" class="field-error" role="alert">{{ form.errors.pic }}</small></div>
            </div>
            <div class="as-row">
                <div class="as-lbl">Barang Name <span class="req">*</span></div>
                <div class="as-fld">
                    <select v-model="form.id_material" aria-label="Barang Name" :aria-invalid="!!form.errors.id_material"><option value="">{{ form.adjustment_type ? 'Select Barang' : 'List Empty' }}</option><template v-if="form.adjustment_type"><option v-for="m in materials" :key="m.id" :value="m.id">{{ m.nama }}</option></template></select>
                    <small v-if="form.errors.id_material" class="field-error" role="alert">{{ form.errors.id_material }}</small></div>
                <div class="as-lbl">Qty <span class="req">*</span></div>
                <div class="as-fld"><input v-model="form.qty_oke" inputmode="decimal" placeholder="Qty" aria-label="Qty" :aria-invalid="!!form.errors.qty_oke" @input="cleanQty" /><small v-if="form.errors.qty_oke" class="field-error" role="alert">{{ form.errors.qty_oke }}</small></div>
            </div>
            <div class="as-row">
                <div class="as-lbl">Keterangan</div>
                <div class="as-fld"><textarea v-model="form.keterangan" rows="3" maxlength="1000" placeholder="Keterangan" aria-label="Keterangan" /><small v-if="form.errors.keterangan" class="field-error" role="alert">{{ form.errors.keterangan }}</small></div>
                <div class="as-lbl">No BA <span class="req">*</span></div>
                <div class="as-fld"><input v-model="form.no_ba" maxlength="100" placeholder="No BA" aria-label="No BA" :aria-invalid="!!form.errors.no_ba" /><small v-if="form.errors.no_ba" class="field-error" role="alert">{{ form.errors.no_ba }}</small></div>
            </div>
            <div class="as-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming" :aria-busy="form.processing || confirming">Save</button>
                <Link class="btn as-back" :href="appUrl('/adjustment-stock')">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.as-form { padding: 20px 24px; display: grid; gap: 14px; }
.as-row { display: grid; grid-template-columns: 170px minmax(0, 1fr) 170px minmax(0, 1fr); gap: 8px 16px; align-items: start; }
.as-lbl { font-weight: 700; font-size: 13px; padding-top: 10px; } .req { color: #9C2636; }
.as-fld { display: grid; gap: 4px; min-width: 0; } .as-fld select, .as-fld input, .as-fld textarea { margin: 0; width: 100%; }
.as-back { background: #9C2636; border-color: #9C2636; color: #fff; } .as-back:hover { background: #7d1e2b; border-color: #7d1e2b; }
.as-foot { display: flex; gap: 8px; padding-top: 2px; }
@media (max-width: 900px) { .as-row { grid-template-columns: 1fr; } .as-lbl { padding-top: 0; } }
</style>
