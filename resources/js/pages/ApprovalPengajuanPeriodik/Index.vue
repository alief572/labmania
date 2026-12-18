<script setup lang="ts">
// Approval Pengajuan Periodik (RE pengajuan_rutin app_list): tab Menunggu approval (satu baris per batch, aksi Proses approval) dan Record approval (satu baris per item yang sudah diputuskan).
import { appUrl } from '../../composables/appUrl';
import { periodeLabel } from '../../composables/periode';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ waitTotal: number; recTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const waitCount = ref(props.waitTotal);
const recCount = ref(props.recTotal);
watch(() => props.waitTotal, v => { waitCount.value = v; });
watch(() => props.recTotal, v => { recCount.value = v; });
const keyword = ref('');
const columns = computed(() => (tab.value === 'wait' ? ['#', 'Departemen', 'Nomor', 'Item', 'Jumlah item', 'Nominal', 'Tanggal', 'Action'] : ['Diputuskan', 'No. Item', 'No. Batch', 'Deskripsi', 'Nominal', 'Keputusan', 'Keterangan reject'])
    .map(title => ({ title, orderable: false, className: title === 'Nominal' ? 'dt-right' : undefined })));
const pill = (s: string) => (s === 'A' ? 'st-disetujui' : s === 'R' ? 'st-ditolak' : 'st-menunggu');
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
</script>

<template>
    <Head title="Approval Pengajuan Periodik" /><AppLayout title="Approval Pengajuan Periodik" full-width>
        <PageHead title="Approval Pengajuan Periodik" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan record, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <div class="batch-card">
            <div class="ap-head">
                <div class="ap-tabs" role="tablist" aria-label="Daftar approval">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ap-count">{{ waitCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Record approval<span class="ap-count">{{ recCount }}</span></button>
                </div>
                <label class="ap-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no batch, no item, deskripsi…" aria-label="Cari" /></label>
            </div>
            <ServerTable :key="tab" :url="appUrl('/approval/pengajuan-periodik/data')" :columns="columns" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Record approval'" refresh-on-visit
                @loaded="tab === 'wait' && (waitCount = $event.recordsTotal)">
                <template v-if="tab === 'wait'" #cell-0="{ number }">{{ number }}</template>
                <template v-if="tab === 'wait'" #cell-1="{ row }">{{ row.dept_name }}</template>
                <template v-if="tab === 'wait'" #cell-2="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="ap-sub">Periode {{ periodeLabel(row.periode) }}</small></template>
                <template v-if="tab === 'wait'" #cell-3="{ row }"><ol class="ap-items"><li v-for="i in row.items" :key="i.no_item">{{ i.nama }}<small v-if="i.keterangan" class="ap-sub">{{ i.keterangan }}</small></li></ol></template>
                <template v-if="tab === 'wait'" #cell-4="{ row }">{{ row.items.length }}</template>
                <template v-if="tab === 'wait'" #cell-5="{ row }">{{ rupiah(Number(row.nilai_total)) }}</template>
                <template v-if="tab === 'wait'" #cell-6="{ row }">{{ tanggal(row.tanggal_doc) }}</template>
                <template v-if="tab === 'wait'" #cell-7="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/approval/pengajuan-periodik/${row.id}`)">{{ row.can_decide ? 'Proses approval' : 'Lihat' }}</Link></template>
                <template v-if="tab === 'rec'" #cell-0="{ row }">{{ tanggal(row.decided_date) }} {{ (row.decided_date || '').slice(11, 16) }}<small class="ap-sub">{{ row.decided_by || '—' }}</small></template>
                <template v-if="tab === 'rec'" #cell-1="{ row }"><span class="code"><b>{{ row.no_item }}</b></span></template>
                <template v-if="tab === 'rec'" #cell-2="{ row }">{{ row.no_doc }}<small class="ap-sub">{{ row.dept_name }}</small></template>
                <template v-if="tab === 'rec'" #cell-3="{ row }">{{ row.nama }}<small v-if="row.keterangan" class="ap-sub">{{ row.keterangan }}</small></template>
                <template v-if="tab === 'rec'" #cell-4="{ row }">{{ rupiah(Number(row.nilai)) }}</template>
                <template v-if="tab === 'rec'" #cell-5="{ row }"><span class="badge" :class="pill(row.status)">{{ row.status === 'A' ? 'Approved' : 'Rejected' }}</span></template>
                <template v-if="tab === 'rec'" #cell-6="{ row }"><span v-if="row.reject_ket" class="ap-bad">{{ row.reject_ket }}</span><span v-else class="muted">—</span></template>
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
.ap-items { margin: 0; padding-left: 18px; }
.ap-bad { color: #9C2636; }
</style>
