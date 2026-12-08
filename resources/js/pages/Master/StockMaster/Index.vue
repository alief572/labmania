<script setup lang="ts">
import { appUrl } from '../../../composables/appUrl';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import ServerTable from '../../../components/ServerTable.vue';
import ActionMenu from '../../../components/ActionMenu.vue';
import { ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { id: number; id_stock: string | null; stock_name: string | null; category_name: string | null; trade_name: string | null; brand: string | null; spec: string | null; status: string; kode_packing: string | null; kode_unit: string | null; konversi: string };
const props = defineProps<{ filters: { q: string; category: number }; categories: { id: number; nama: string }[]; can: { add: boolean; manage: boolean; delete: boolean } }>();
const label = 'Stock Master';
const filter = ref({ q: props.filters.q, category: props.filters.category });
const applied = ref<Record<string, string | number>>({ category: filter.value.category });
const table = ref<InstanceType<typeof ServerTable> | null>(null);
watch(() => filter.value.category, () => { applied.value = { category: filter.value.category }; table.value?.reload(true); });
const reload = () => table.value?.reload();
const remove = (row: Row) => confirmation.visit('delete', `/master/stock-master/${row.id}`, {}, {
    title: 'Hapus barang stok?', text: `${row.stock_name ?? ''} akan dihapus dari daftar barang stok aktif.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'Item Code', orderable: true }, { title: 'Stock Name', orderable: true }, { title: 'Category', orderable: true },
    { title: 'Trade Name', orderable: true }, { title: 'Brand', orderable: true }, { title: 'Spec', orderable: true }, { title: 'Status', orderable: true }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label">
            <a class="button" :href="appUrl('/master/stock-master/export')">Unduh Excel</a>
            <Link v-if="can.add" class="button primary" :href="appUrl('/master/stock-master/create')">+ Tambah barang stok</Link>
        </PageHead>
        <div class="filters">
            <label class="grow">Cari<input v-model="filter.q" type="search" maxlength="100" placeholder="Cari nama, kode, brand, spec…" /></label>
            <label>Filter Kategori
                <select v-model.number="filter.category"><option :value="0">Semua Kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama }}</option></select>
            </label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/stock-master/data')" :columns="columns" :filters="applied" :keyword="filter.q" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code">{{ row.id_stock || '-' }}</span></template>
            <template #cell-2="{ row }"><strong>{{ row.stock_name }}</strong></template>
            <template #cell-3="{ row }">{{ row.category_name || '-' }}</template>
            <template #cell-4="{ row }">{{ row.trade_name || '-' }}</template>
            <template #cell-5="{ row }">{{ row.brand || '-' }}</template>
            <template #cell-6="{ row }">{{ row.spec || '-' }}</template>
            <template #cell-7="{ row }"><span :class="['badge', row.status === '1' ? 'on' : 'off']">{{ row.status === '1' ? 'Aktif' : 'Nonaktif' }}</span></template>
            <template #cell-8="{ row }">
                <ActionMenu>
                    <Link :href="appUrl(`/master/stock-master/${row.id}`)">Lihat</Link>
                    <Link v-if="can.manage" :href="appUrl(`/master/stock-master/${row.id}/edit`)">Edit</Link>
                    <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>
    </AppLayout>
</template>
