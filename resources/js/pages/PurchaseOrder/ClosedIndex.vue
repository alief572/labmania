<script setup lang="ts">
// Closed PO (RE closed_po index): daftar PO yang sudah di-close, hanya lihat.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { money } from '../../types/purchaseOrder';

const keyword = ref('');
const columns = ['#', 'No PO', 'No PR', 'No Incoming', 'Tanggal PO', 'Vendor', 'Harga PO', 'Revisi', 'Reject Reason', 'Action'].map((t, i) => ({ title: t, orderable: [1, 4].includes(i), className: i === 6 ? 'dt-right' : undefined }));
</script>

<template>
    <Head title="Closed PO" /><AppLayout title="Closed PO" full-width>
        <PageHead title="Closed PO" />
        <div class="batch-card">
            <div class="po-bar"><label class="po-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PO, supplier, no PR…" aria-label="Cari closed PO" /></label></div>
            <ServerTable url="/closed-po/data" label="Closed PO" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.no_surat }}</b><small class="po-sub">Alasan close: {{ row.alasan_close }}</small></template>
                <template #cell-2="{ row }">{{ row.no_pr || '—' }}</template>
                <template #cell-3="{ row }">{{ row.no_incoming || '—' }}</template>
                <template #cell-4="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-5="{ row }">{{ row.supplier }}</template>
                <template #cell-6="{ row }">{{ row.mata_uang }} {{ money(row.total) }}</template>
                <template #cell-7="{ row }">{{ row.revisi }}</template>
                <template #cell-8="{ row }">{{ row.alasan_tolak || '—' }}</template>
                <template #cell-9="{ row }"><Link class="po-ic" :href="appUrl(`/closed-po/${row.id}`)" :aria-label="`Lihat ${row.no_surat}`">View</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.po-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.po-search input { width: 320px; max-width: 100%; margin: 0; }
.po-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.po-ic { display: inline-grid; place-items: center; min-height: 30px; padding: 0 12px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; }
.po-ic:hover, .po-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
</style>
