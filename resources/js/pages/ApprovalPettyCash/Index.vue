<script setup lang="ts">
// Approval Pelaporan Petty Cash (RE expense_petty_cash approval/index): antrean menunggu dan riwayat keputusan; keputusan Approve atau Reject diambil di halaman review (tombol Approval).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';
import { rp, statusPill } from '../../types/pettyCash';

const props = defineProps<{ pendingTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const columns = ['No', 'No Pelaporan', 'Periode', 'Petty Cash', 'Jumlah Pencatatan', 'Grand Total', 'Kontrol Saldo', 'Status', 'Aksi'].map((title, i) => ({ title, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
</script>

<template>
    <Head title="Approval Pelaporan Petty Cash" /><AppLayout title="Approval Pelaporan Petty Cash" full-width>
        <PageHead title="Approval Pelaporan Petty Cash" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <p v-else class="notice">Periksa kontrol saldo, evidence, dan jurnal sebelum menyetujui. Pelaporan yang ditunjuk ke approver lain di master petty cash hanya dapat dilihat.</p>
        <div class="batch-card">
            <div class="ap-head">
                <div class="ap-tabs" role="tablist" aria-label="Daftar pelaporan">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ap-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="ap-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no pelaporan, petty cash, pembuat…" /></label>
            </div>
            <ServerTable :key="tab" url="/approval/petty-cash/data" :columns="columns" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Riwayat keputusan'" refresh-on-visit
                @loaded="tab === 'wait' && (pendingCount = $event.recordsTotal)">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pelaporan }}</b></span><small class="ap-sub">{{ row.nama }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.periode_start) }} s/d {{ tanggal(row.periode_end) }}</template>
                <template #cell-3="{ row }">{{ row.master }}</template>
                <template #cell-4="{ row }">{{ row.jumlah }}</template>
                <template #cell-5="{ row }">{{ rp(row.grand_total) }}</template>
                <template #cell-6="{ row }"><template v-if="row.selisih === null">—</template>
                    <span v-else class="ap-ks" :class="Number(row.selisih) === 0 ? 'ok' : 'diff'">{{ Number(row.selisih) === 0 ? 'Sesuai' : `Selisih ${Number(row.selisih) > 0 ? '+' : ''}${Number(row.selisih).toLocaleString('id-ID')}` }}</span></template>
                <template #cell-7="{ row }"><span class="badge" :class="statusPill(row.status)">{{ row.status_label }}</span></template>
                <template #cell-8="{ row }"><div class="ap-actions"><Link class="btn btn-outline sm" :href="appUrl(`/approval/petty-cash/${row.id}`)">{{ row.can_decide ? 'Approval' : 'Lihat' }}</Link>
                    <a class="btn btn-outline sm" :href="appUrl(`/petty-cash-pelaporan/${row.id}/print`)" target="_blank" rel="noopener">Cetak</a></div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.ap-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.ap-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.ap-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.ap-tabs button:hover:not(.on) { background: #E4EAF2; }
.ap-tabs button.on { background: var(--navy); color: #fff; }
.ap-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; text-align: center; }
.ap-search input { width: 320px; max-width: 100%; margin: 0; }
.ap-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ap-ks { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.ap-ks.ok { background: #E3F3EA; color: #1F6B4F; } .ap-ks.diff { background: #FFF1D0; color: #6B4A00; }
.ap-actions { display: flex; gap: 6px; flex-wrap: wrap; }
</style>
