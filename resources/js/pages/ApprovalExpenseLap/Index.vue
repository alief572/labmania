<script setup lang="ts">
// Approval Expense Finance (level 1) dan Approval Expense Management (level 2) (RE expense approval): antrean menunggu dan riwayat keputusan.
// Keputusan Setujui atau Tolak diambil di halaman detail dokumen (tombol Proses).
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ level: string; levelLabel: string; pendingTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const columns = ['#', 'No Dokumen', 'Tanggal', 'Nama Pemohon', 'Informasi', 'Total Realisasi', 'Status', 'Aksi'].map((title, i) => ({ title, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
</script>

<template>
    <Head :title="`Approval Expense ${levelLabel}`" /><AppLayout :title="`Approval Expense ${levelLabel}`" full-width>
        <PageHead :title="`Expense Approval by ${levelLabel}`" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <p v-else-if="level === 'finance'" class="notice">Finance memeriksa realisasi dan bukti. Dokumen yang disetujui diteruskan ke Management.</p>
        <div class="batch-card">
            <div class="ae-head">
                <div class="ae-tabs" role="tablist" aria-label="Daftar expense">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ae-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="ae-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no dokumen, no kasbon, informasi, nama…" /></label>
            </div>
            <ServerTable :key="tab" :url="appUrl(`/approval/expense/${level}/data`)" :columns="columns" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Riwayat keputusan'" refresh-on-visit
                @loaded="tab === 'wait' && (pendingCount = $event.recordsTotal)">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="ae-sub">{{ row.jenis_label }}<template v-if="row.no_kasbon"> · {{ row.no_kasbon }}</template></small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ row.informasi }}</template>
                <template #cell-5="{ row }">{{ rupiah(Number(row.total_expense)) }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span></template>
                <template #cell-7="{ row }"><div class="ae-actions"><Link class="btn btn-outline sm" :href="appUrl(`/expense/${row.id}`)">{{ row.can_decide ? 'Proses' : 'Lihat' }}</Link>
                    <a class="btn btn-outline sm" :href="appUrl(`/expense/${row.id}/print`)" target="_blank" rel="noopener">Cetak</a></div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.ae-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.ae-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.ae-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.ae-tabs button:hover:not(.on) { background: #E4EAF2; }
.ae-tabs button.on { background: var(--navy); color: #fff; }
.ae-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; text-align: center; }
.ae-search input { width: 320px; max-width: 100%; margin: 0; }
.ae-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ae-actions { display: flex; gap: 6px; flex-wrap: wrap; }
</style>
