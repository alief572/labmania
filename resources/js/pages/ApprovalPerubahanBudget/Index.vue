<script setup lang="ts">
// Approval Perubahan Budget (BP-FR-13 – BP-FR-16): antrean BG menunggu dan riwayat keputusan per baris; keputusan diambil di layar "Proses approval".
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import BgLines from '../../components/BgLines.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ pendingTotal: number; canApprove: boolean }>();
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const view = ref<any>(null);
const loadError = ref('');
const wait = [{ title: '#', orderable: false }, { title: 'Departemen', orderable: true }, { title: 'Nomor', orderable: true }, { title: 'Perubahan', orderable: false }, { title: 'Diajukan', orderable: true }, { title: 'Aksi', orderable: false }];
const rec = [{ title: '#', orderable: false }, { title: 'Diputuskan', orderable: true }, { title: 'Nomor', orderable: true }, { title: 'Departemen', orderable: true }, { title: 'Item', orderable: true },
    { title: 'Perubahan', orderable: false }, { title: 'Keputusan', orderable: true }, { title: 'Alasan', orderable: false }];
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');
const pill: Record<string, string> = { new: 'st-menunggu', edit: 'st-final', off: 'st-ditolak', on: 'st-disetujui' };
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
async function open(no: string) {
    loadError.value = '';
    try {
        const res = await fetch(appUrl(`/approval/perubahan-budget/${no}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        view.value = await res.json();
    } catch { loadError.value = 'Data perubahan gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
</script>

<template>
    <Head title="Approval Perubahan Budget" /><AppLayout title="Approval Perubahan Budget" full-width>
        <PageHead title="Approval Perubahan Budget" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="batch-card">
            <div class="ap-head">
                <div class="ap-tabs" role="tablist" aria-label="Daftar perubahan">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ap-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="ap-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" :placeholder="tab === 'wait' ? 'Cari nomor, departemen, item…' : 'Cari nomor, departemen, item, alasan…'" /></label>
            </div>
        <ServerTable v-if="tab === 'wait'" key="wait" :url="appUrl('/approval/perubahan-budget/data')" :columns="wait" :filters="{ tab: 'wait' }" :keyword="keyword" label="Menunggu approval" refresh-on-visit
            @loaded="pendingCount = $event.recordsTotal">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><b>{{ row.dept_name }}</b></template>
            <template #cell-2="{ row }"><span class="code"><b>{{ row.bg }}</b></span></template>
            <template #cell-3="{ row }"><ul class="ap-list"><li v-for="(p, i) in row.perubahan" :key="i"><span class="badge" :class="pill[p.kind]">{{ p.kind_label }}</span> {{ p.nama }}</li></ul></template>
            <template #cell-4="{ row }">{{ stamp(row.at) }}<small class="ap-sub">{{ row.by || '—' }}</small></template>
            <template #cell-5="{ row }"><div class="ap-actions"><button type="button" class="btn btn-outline sm" @click="open(row.bg)">Lihat</button>
                <Link v-if="row.can_approve" class="btn btn-primary sm" :href="appUrl(`/approval/perubahan-budget/${row.bg}/proses`)">Proses approval</Link></div></template>
        </ServerTable>
        <ServerTable v-else key="rec" :url="appUrl('/approval/perubahan-budget/data')" :columns="rec" :filters="{ tab: 'rec' }" :keyword="keyword" label="Riwayat keputusan" refresh-on-visit>
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }">{{ stamp(row.line.decided_date) }}</template>
            <template #cell-2="{ row }"><span class="code"><b>{{ row.bg }}</b></span></template>
            <template #cell-3="{ row }">{{ row.dept_name }}</template>
            <template #cell-4="{ row }"><b>{{ row.line.nama }}</b></template>
            <template #cell-5="{ row }"><span class="badge" :class="pill[row.line.kind]">{{ row.line.kind_label }}</span>
                <ul v-if="row.line.kind !== 'new'" class="ap-ch"><li v-for="c in row.line.changes" :key="c.field">{{ c.label }}: {{ c.before }} → <b>{{ c.after }}</b></li></ul>
                <small v-else class="ap-sub">{{ row.line.after.coa }} · Rp {{ row.line.after.nilai }}</small></template>
            <template #cell-6="{ row }"><span class="badge" :class="row.line.decision === 'A' ? 'st-disetujui' : 'st-ditolak'">{{ row.line.decision === 'A' ? 'Approved' : 'Rejected' }}</span></template>
            <template #cell-7="{ row }">{{ row.line.note || '—' }}</template>
        </ServerTable>
        </div>

        <ConfirmDialog v-if="view" :title="`Perubahan ${view.no} — ${view.dept_name}`" size="wide" info @cancel="view = null">
            <p class="ap-meta">Diajukan {{ stamp(view.at) }} oleh {{ view.by || '—' }} · <span class="badge" :class="view.status === 'pending' ? 'st-menunggu' : 'st-disetujui'">{{ view.status === 'pending' ? 'Menunggu approval' : 'Diputuskan' }}</span></p>
            <BgLines :lines="view.lines" />
            <Link v-if="view.can_approve" class="btn btn-primary" :href="appUrl(`/approval/perubahan-budget/${view.no}/proses`)">Proses approval</Link>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ap-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.ap-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.ap-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.ap-tabs button:hover:not(.on) { background: #E4EAF2; }
.ap-tabs button.on { background: var(--navy); color: #fff; }
.ap-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #fff; font-size: 12px; text-align: center; }
.ap-search input { width: 320px; max-width: 100%; margin: 0; }
.ap-list { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; }
.ap-list li { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.ap-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.ap-sub { display: block; margin-top: 2px; font-size: 12px; color: var(--ink-70); }
.ap-ch { margin: 4px 0 0; padding: 0; list-style: none; font-size: 12px; color: var(--ink-70); }
.ap-meta { margin: 0 0 12px; font-size: 13px; color: var(--ink-70); }
</style>
