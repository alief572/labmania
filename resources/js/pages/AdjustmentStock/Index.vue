<script setup lang="ts">
// Adjustment Stock (RE adjustment_stock index): daftar koreksi stok PLUS/MINUS dengan filter Type dan Barang; tanpa detail, cetak, atau export (sama dengan Sendigs).
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps<{ canAdd: boolean; materials: { id: number; nama: string }[]; tipe: Record<string, string> }>();
const keyword = ref('');
const type = ref('');
const material = ref('');
const filters = computed(() => ({ type: type.value, material: material.value }));
const sortable = [false, true, true, true, true, true, true, true, true, true];
const columns = ['#', 'No Trans', 'Type', 'Nama Barang', 'Qty', 'PIC', 'No BA', 'Ket', 'By', 'Dated'].map((t, i) => ({ title: t, orderable: sortable[i], className: i === 4 ? 'dt-right' : undefined }));
const qty = (v: string) => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="Adjustment Stock" /><AppLayout title="Adjustment Stock" full-width>
        <PageHead title="Warehouse Stok / Adjustment">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/adjustment-stock/create')" title="Add">+ Add</Link>
        </PageHead>
        <div class="batch-card">
            <div class="as-bar">
                <label class="as-f as-type"><span class="sr-only">Type</span>
                    <select v-model="type" aria-label="Type adjustment"><option value="">ALL ADJUSTMENT</option><option v-for="(label, key) in tipe" :key="key" :value="key">{{ label }}</option></select></label>
                <label class="as-f as-mat"><span class="sr-only">Barang</span>
                    <select v-model="material" aria-label="Barang stok"><option value="">ALL BARANG STOCK</option><option v-for="m in materials" :key="m.id" :value="m.id">{{ m.nama.toUpperCase() }}</option></select></label>
                <label class="as-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no trans, barang, PIC, No BA…" aria-label="Cari adjustment" /></label>
            </div>
            <ServerTable url="/adjustment-stock/data" label="Adjustment stock" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.kode_trans }}</b></span></template>
                <template #cell-2="{ row }">{{ row.tipe }}</template>
                <template #cell-3="{ row }">{{ row.barang }}</template>
                <template #cell-4="{ row }">{{ qty(row.qty) }}</template>
                <template #cell-5="{ row }">{{ row.pic }}</template>
                <template #cell-6="{ row }">{{ row.no_ba }}</template>
                <template #cell-7="{ row }">{{ row.note }}</template>
                <template #cell-8="{ row }">{{ row.oleh || '' }}</template>
                <template #cell-9="{ row }">{{ dmy(row.created_date, true) }}</template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.as-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.as-f select { margin: 0; width: 100%; }
.as-type { flex: 0 0 200px; } .as-mat { flex: 1 1 280px; max-width: 460px; }
.as-search { margin-left: auto; } .as-search input { width: 280px; max-width: 100%; margin: 0; }
</style>
