<script setup lang="ts">
// Antrean approval PR Departemen: satu halaman untuk Finance dan Management (PRD-FR-16). Keputusan diambil di halaman detail.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { statusClass, tanggal } from '../../types/prDepartemen';
const props = defineProps<{ tahap: 'finance' | 'management'; filters: Record<string, string>; canApprove: boolean }>();
const title = computed(() => (props.tahap === 'finance' ? 'Approval PR Dept Finance' : 'Approval PR Dept Management'));
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl(`/pr-departemen/approval/${props.tahap}`), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
const columns = ['#', 'No Pengajuan', 'Departemen', 'Keterangan', 'Nama Pembuat PR', 'Tgl Dibuat PR', 'Tingkat PR', 'Status', 'Action'].map(t => ({ title: t, orderable: false }));
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="title" />
        <div v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></div>
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari PR</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor, departemen, pembuat, keterangan…" /></label></form>
            <ServerTable :url="appUrl(`/pr-departemen/approval/${tahap}/data`)" :label="title" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pengajuan }}</b></span></template>
                <template #cell-2="{ row }">{{ (row.departemen || '').toUpperCase() }}</template>
                <template #cell-3="{ row }">{{ row.project_name }}</template>
                <template #cell-4="{ row }">{{ row.pembuat || '—' }}</template>
                <template #cell-5="{ row }">{{ tanggal(row.created_date) }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="row.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ row.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></template>
                <template #cell-7="{ row }"><span class="badge" :class="statusClass(row.status)">{{ row.status_label }}</span></template>
                <template #cell-8="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/pr-departemen/${row.id}`)">{{ canApprove ? 'Review' : 'Lihat' }}</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>
