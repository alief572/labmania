<script setup lang="ts">
// Approval PO (RE approval_po index): PO yang menunggu approval.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const keyword = ref('');
const columns = ['#', 'No. PO', 'Tanggal PO', 'Created By', 'Created Date', 'Action'].map((t, i) => ({ title: t, orderable: [1, 2].includes(i) }));
</script>

<template>
    <Head title="Approval PO" /><AppLayout title="Approval PO" full-width>
        <PageHead title="Approval PO" />
        <div class="batch-card">
            <div class="po-bar"><label class="po-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PO atau supplier…" aria-label="Cari PO" /></label></div>
            <ServerTable url="/approval-po/data" label="Approval PO" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.no_surat }}</b><small class="po-sub">{{ row.supplier }}</small></template>
                <template #cell-2="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-3="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-4="{ row }">{{ row.created_date ? dmy(row.created_date, true) : '—' }}</template>
                <template #cell-5="{ row }"><Link class="po-ic" :href="appUrl(`/approval-po/${row.id}`)" :aria-label="`Approval ${row.no_surat}`">Approval</Link></template>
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
