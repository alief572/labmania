<script setup lang="ts">
// Approval Kasbon Finance (level 1, memilih COA) dan Approval Kasbon Management (level 2) (RE expense kasbon_list_fin / kasbon_list_fin_manage): antrean menunggu dan riwayat keputusan.
// Keputusan Setujui atau Tolak diambil di halaman detail kasbon (tombol Proses), seperti Sendigs yang membuka form kasbon untuk approve.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ level: string; levelLabel: string; pendingTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const columns = ['#', 'No Kasbon', 'Tanggal', 'Nama', 'Keperluan', 'Keterangan', 'Status', 'Action'].map(title => ({ title, orderable: false }));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
</script>

<template>
    <Head :title="`Approval Kasbon ${levelLabel}`" /><AppLayout :title="`Approval Kasbon ${levelLabel}`" full-width>
        <PageHead :title="`Approval Kasbon by ${levelLabel}`" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <div class="batch-card">
            <div class="ak-head">
                <div class="ak-tabs" role="tablist" aria-label="Daftar kasbon">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ak-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="ak-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no kasbon, no PR, keperluan, nama…" aria-label="Cari kasbon" /></label>
            </div>
            <ServerTable :key="tab" :url="appUrl(`/approval/kasbon-pr/${level}/data`)" :columns="columns" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Riwayat keputusan'" refresh-on-visit
                @loaded="tab === 'wait' && (pendingCount = $event.recordsTotal)">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="ak-sub">PR {{ row.no_pr }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}<small v-if="row.dept_name" class="ak-sub">{{ row.dept_name }}</small></template>
                <template #cell-4="{ row }"><MetodeChip kind="jenis" :value="row.jenis" :label="row.jenis_label" /><span class="ak-keperluan">{{ row.keperluan }}</span><small class="ak-sub">{{ rupiah(Number(row.nominal)) }}</small></template>
                <template #cell-5="{ row }">{{ row.keterangan }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.phase.startsWith('ditolak') && row.tolak_alasan" class="ak-sub ak-bad">{{ row.tolak_alasan }}</small></template>
                <template #cell-7="{ row }"><div class="ak-actions">
                    <a class="ak-ic" :href="appUrl(`/kasbon-pr/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="ak-ic" :href="appUrl(`/kasbon-pr/${row.id}`)" title="View" aria-label="Lihat kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_decide" class="ak-ic ak-ok" :href="appUrl(`/kasbon-pr/${row.id}`)" title="Approve" aria-label="Approve kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg></Link>
                </div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.ak-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.ak-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.ak-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.ak-tabs button:hover:not(.on) { background: #E4EAF2; }
.ak-tabs button.on { background: var(--navy); color: #fff; }
.ak-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; text-align: center; }
.ak-search input { width: 320px; max-width: 100%; margin: 0; }
.ak-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ak-keperluan { display: block; margin-top: 4px; }
.ak-bad { color: #9C2636; }
.ak-actions { display: flex; gap: 6px; }
.ak-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.ak-ic:hover, .ak-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.ak-ok { color: #17623A; border-color: #A9D5B8; }
.ak-ok:hover, .ak-ok:focus-visible { background: #EAF6EE; border-color: #17623A; }
</style>
