<script setup lang="ts">
// Daftar PR Departemen (PRD-FR-14, PRD-FR-15): urutan tetap dari server (Urgent dulu), Progress PR tiga tahap.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { statusClass, tanggal } from '../../types/prDepartemen';
const props = defineProps<{ filters: Record<string, string>; canAdd: boolean }>();
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/pr-departemen'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
const closing = ref<{ id: number; label: string } | null>(null);
const columns = ['#', 'No PR', 'Keterangan PR', 'Departemen', 'Tingkat PR', 'Request By', 'Tanggal PR Dibuat', 'Progress PR', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="PR Departemen" /><AppLayout title="PR Departemen" full-width>
        <PageHead title="PR Departemen"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/pr-departemen/create')">+ Tambah PR Departemen</Link></PageHead>
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari PR Departemen</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor, departemen, pembuat, keterangan…" /></label></form>
            <ul class="prd-legend" aria-label="Keterangan tahap"><li><i class="d done" />Selesai</li><li><i class="d active" />Sedang berjalan</li><li><i class="d reject" />Ditolak</li><li><i class="d" />Belum</li></ul>
            <ServerTable :url="appUrl('/pr-departemen/data')" label="PR Departemen" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span v-if="row.no_pr" class="code"><b>{{ row.no_pr }}</b></span><span v-else class="prd-nopr" title="Belum ada nomor PR (menunggu persetujuan)">{{ row.no_pengajuan }}</span></template>
                <template #cell-2="{ row }">{{ row.project_name }}</template>
                <template #cell-3="{ row }">{{ (row.departemen || '').toUpperCase() }}</template>
                <template #cell-4="{ row }"><span class="badge" :class="row.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ row.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></template>
                <template #cell-5="{ row }">{{ row.pembuat || '—' }}</template>
                <template #cell-6="{ row }">{{ tanggal(row.created_date) }}</template>
                <template #cell-7="{ row }"><span class="badge" :class="statusClass(row.status)">{{ row.status_label }}</span><PrProgress :progress="row.progress" /></template>
                <template #cell-8="{ row }"><ActionMenu>
                    <Link :href="appUrl(`/pr-departemen/${row.id}`)">Lihat</Link>
                    <Link v-if="row.can_edit" :href="appUrl(`/pr-departemen/${row.id}/edit`)">Edit</Link>
                    <a :href="appUrl(`/pr-departemen/${row.id}/print`)" target="_blank" rel="noopener">Cetak</a>
                    <button v-if="row.can_close" type="button" @click="closing = { id: row.id, label: row.no_pr || row.no_pengajuan }">Close PR</button>
                </ActionMenu></template>
            </ServerTable>
        </div>
        <PrCloseDialog v-if="closing" :id="closing.id" :label="closing.label" @cancel="closing = null" />
    </AppLayout>
</template>

<style scoped>
.prd-legend { display: flex; gap: 16px; list-style: none; margin: 4px 16px 8px; padding: 0; font-size: 12px; color: var(--ink-70); flex-wrap: wrap; }
.prd-legend li { display: inline-flex; align-items: center; gap: 5px; }
.d { width: 10px; height: 10px; border-radius: 50%; border: 2px solid var(--line); background: #fff; display: inline-block; }
.d.done { background: var(--navy); border-color: var(--navy); }
.d.active { background: var(--gold); border-color: var(--gold); }
.d.reject { background: #9C2636; border-color: #9C2636; }
.batch-card :deep(.prd-nopr) { color: #9C2636; font-weight: 700; }
.batch-card :deep(.badge) { margin-bottom: 4px; }
</style>
