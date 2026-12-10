<script setup lang="ts">
// Daftar PR Stok (PRS-FR-01, BR-PRS-02/03): urutan tetap dari server (Urgent dulu), non-Superadmin hanya PR miliknya, Progress PR dua tahap.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import PrFlowCard from '../../components/PrFlowCard.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
const props = defineProps<{ filters: Record<string, string>; canAdd: boolean }>();
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/pr-stok'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
const closing = ref<{ id: number; label: string } | null>(null);
const columns = ['#', 'No PR', 'Kategori PR', 'Nama Barang', 'Dibutuhkan', 'Tingkat PR', 'Request By', 'Request Date', 'Progress PR', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="PR Stok" /><AppLayout title="PR Stok" full-width>
        <PageHead title="PR Stok"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/pr-stok/create')">+ Tambah PR Stok</Link></PageHead>
        <PrFlowCard title="Alur PR Stock:" :stages="[{ name: 'PR — Direktur', hint: '(1 level saja, tanpa Finance)' }, { name: 'Metode Pembelian' }]"
            note="Metode Pembelian dipilih di menu Purchase Order › Metode Pembelian; tahap sesudahnya (PO, Kasbon, Request Payment) dikerjakan modul lain, sehingga PR berhenti di tahap yang dipilih." />
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari PR Stok</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor, kategori, pembuat…" /></label></form>
            <ServerTable :url="appUrl('/pr-stok/data')" label="PR Stok" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pr }}</b></span></template>
                <template #cell-2="{ row }">{{ (row.kategori || '').toUpperCase() }}</template>
                <template #cell-3="{ row }"><ul class="ps-items"><li v-for="(n, i) in row.items" :key="i">{{ n }}</li></ul></template>
                <template #cell-4="{ row }">{{ tanggal(row.tgl_dibutuhkan) }}</template>
                <template #cell-5="{ row }"><span class="badge" :class="row.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ row.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></template>
                <template #cell-6="{ row }">{{ row.pembuat || '—' }}</template>
                <template #cell-7="{ row }">{{ tanggal(row.created_date) }}</template>
                <template #cell-8="{ row }"><PrProgress :progress="row.progress" /></template>
                <template #cell-9="{ row }"><ActionMenu>
                    <Link :href="appUrl(`/pr-stok/${row.id}`)">Lihat</Link>
                    <Link v-if="row.can_edit" :href="appUrl(`/pr-stok/${row.id}/edit`)">Edit</Link>
                    <a :href="appUrl(`/pr-stok/${row.id}/print`)" target="_blank" rel="noopener">Cetak</a>
                    <button v-if="row.can_close" type="button" @click="closing = { id: row.id, label: row.no_pr }">Close PR</button>
                </ActionMenu></template>
            </ServerTable>
        </div>
        <PrCloseDialog v-if="closing" :id="closing.id" :label="closing.label" base="/pr-stok" @cancel="closing = null" />
    </AppLayout>
</template>

<style scoped>
.ps-items { margin: 0; padding: 0; list-style: none; font-size: 12px; }
.ps-items li { padding: 1px 0; overflow-wrap: anywhere; }
</style>
