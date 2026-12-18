<script setup lang="ts">
// Daftar PR Asset (RE pr_asset "Indeks Of PR Assets"): kartu Alur PR Asset, kolom mengikuti Sendigs, Progress PR dua tahap, aksi Detail dan Cetak. Non-Superadmin hanya melihat PR miliknya.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import PrFlowCard from '../../components/PrFlowCard.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ filters: Record<string, string>; canAdd: boolean }>();
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/pr-asset'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
const cancelling = ref<{ id: number; label: string } | null>(null);
const columns = ['#', 'No PR', 'Nama Barang', 'Departemen', 'Request By', 'Tanggal PR Dibuat', 'Progress PR', 'Option Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="PR Asset" /><AppLayout title="PR Asset" full-width>
        <PageHead title="Indeks Of PR Assets"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/pr-asset/create')">+ Add PR</Link></PageHead>
        <PrFlowCard title="Alur PR Asset:" :stages="[{ name: 'PR — Management', hint: '(1 level saja, tanpa Finance)' }, { name: 'Metode Pembelian' }]"
            note="Metode Pembelian dipilih di menu Purchase Order › Metode Pembelian; tahap sesudahnya (PO, Kasbon, Request Payment) dikerjakan modul lain, sehingga PR berhenti di tahap yang dipilih." />
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari PR Asset</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari no PR, nama barang, departemen, pembuat…" /></label></form>
            <ServerTable :url="appUrl('/pr-asset/data')" label="PR Asset" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pr }}</b></span></template>
                <template #cell-2="{ row }"><span class="pa-up">{{ row.nm_barang }}</span><small class="pa-sub">Rencana {{ row.code_plan }}</small></template>
                <template #cell-3="{ row }"><span class="pa-up">{{ row.dept_name }}</span></template>
                <template #cell-4="{ row }">{{ row.pembuat || '—' }}</template>
                <template #cell-5="{ row }">{{ tanggal(row.created_date) }}</template>
                <template #cell-6="{ row }"><PrProgress :progress="row.progress" /></template>
                <template #cell-7="{ row }"><div class="pa-actions">
                    <Link class="pa-ic" :href="appUrl(`/pr-asset/${row.id}`)" title="Detail" aria-label="Detail PR">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <a class="pa-ic" :href="appUrl(`/pr-asset/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak PR">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <button v-if="row.can_cancel" type="button" class="pa-ic pa-del" title="Batalkan PR" aria-label="Batalkan PR" @click="cancelling = { id: row.id, label: row.no_pr }">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
        </div>
        <PrCloseDialog v-if="cancelling" :id="cancelling.id" :label="cancelling.label" base="/pr-asset" @cancel="cancelling = null" />
    </AppLayout>
</template>

<style scoped>
.pa-up { text-transform: uppercase; }
.pa-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); text-transform: none; }
.pa-actions { display: flex; gap: 6px; }
.pa-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; line-height: 1; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.pa-ic:hover, .pa-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pa-del { color: #9C2636; border-color: #E3B4BA; }
.pa-del:hover, .pa-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
</style>
