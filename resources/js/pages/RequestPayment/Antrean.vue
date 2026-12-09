<script setup lang="ts">
// Antrean Approval Request Payment (RP-FR-07): batch Menunggu; keputusan diambil di halaman detail batch.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ filters: Record<string, string>; canApprove: boolean }>();
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/approval/request-payment'), { ...f }, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
const columns = ['#', 'Nomor Batch', 'Diajukan', 'Pengaju', 'Jumlah Pengajuan', 'Total Dibayarkan', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="Approval Request Payment" /><AppLayout title="Approval Request Payment" full-width>
        <PageHead title="Approval Request Payment" />
        <div v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></div>
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent>
                <label class="search"><span class="sr-only">Cari batch</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor batch atau pengaju…" /></label>
            </form>
            <ServerTable :url="appUrl('/approval/request-payment/data')" label="Batch Request Payment menunggu" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-2="{ row }">{{ tanggal(row.submitted_date) }}</template>
                <template #cell-3="{ row }">{{ row.pengaju || '—' }}</template>
                <template #cell-4="{ row }">{{ row.jumlah_dokumen }}</template>
                <template #cell-5="{ row }"><span class="num">{{ rupiah(Number(row.total_dibayarkan)) }}</span></template>
                <template #cell-6="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/approval/request-payment/${row.id}`)">{{ canApprove ? 'Review' : 'Lihat' }}</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; }
</style>
