<script setup lang="ts">
// Approval Transportasi (Finance, satu tingkat) (RE expense transport_req_fin): antrean menunggu dan riwayat keputusan. Aksi: Print, View, dan Approve (membuka detail pengajuan).
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ pendingTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const columns = ['#', 'No Pengajuan', 'Tanggal', 'Nama', 'Total', 'Status', 'Action'].map((title, i) => ({ title, orderable: false, className: i === 4 ? 'dt-right' : undefined }));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase === 'ditolak' ? 'st-ditolak' : 'st-menunggu');
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
</script>

<template>
    <Head title="Approval Transportasi" /><AppLayout title="Approval Transportasi" full-width>
        <PageHead title="Approval Transportasi" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <div class="batch-card">
            <div class="at-head">
                <div class="at-tabs" role="tablist" aria-label="Daftar pengajuan">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="at-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="at-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no pengajuan, nama…" aria-label="Cari pengajuan" /></label>
            </div>
            <ServerTable :key="tab" :url="appUrl('/approval/transport/data')" :columns="columns" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Riwayat keputusan'" refresh-on-visit
                @loaded="tab === 'wait' && (pendingCount = $event.recordsTotal)">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="at-sub">{{ row.jumlah_input }} catatan</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ rupiah(Number(row.total)) }}</template>
                <template #cell-5="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.tolak_alasan" class="at-sub at-bad">{{ row.tolak_alasan }}</small></template>
                <template #cell-6="{ row }"><div class="at-actions">
                    <a class="at-ic" :href="appUrl(`/transport-pengajuan/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="at-ic" :href="appUrl(`/transport-pengajuan/${row.id}`)" title="View" aria-label="Lihat pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_decide" class="at-ic at-ok" :href="appUrl(`/transport-pengajuan/${row.id}`)" title="Approve" aria-label="Approve pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg></Link>
                </div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.at-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.at-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.at-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.at-tabs button:hover:not(.on) { background: #E4EAF2; }
.at-tabs button.on { background: var(--navy); color: #fff; }
.at-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; text-align: center; }
.at-search input { width: 320px; max-width: 100%; margin: 0; }
.at-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.at-bad { color: #9C2636; }
.at-actions { display: flex; gap: 6px; }
.at-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.at-ic:hover, .at-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.at-ok { color: #17623A; border-color: #A9D5B8; }
.at-ok:hover, .at-ok:focus-visible { background: #EAF6EE; border-color: #17623A; }
</style>
