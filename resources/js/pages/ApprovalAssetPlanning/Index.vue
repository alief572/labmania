<script setup lang="ts">
// Approval Asset Planning level 1 (Finance) dan level 2 (Management) (AP-FR-11 – AP-FR-18): antrean menunggu dan riwayat keputusan; Setuju atau Tolak (alasan wajib) di modal Lihat.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type Full = { id: number; code: string; nama_asset: string; dept_name: string; periode: string; coa: string; nm_coa: string; budget: string; qty: number; keterangan: string;
    phase: string; phase_label: string; by: string | null; at: string | null; can_decide: boolean; log: Log[] };
const props = defineProps<{ level: string; levelLabel: string; pendingTotal: number; canApprove: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const tab = ref<'wait' | 'rec'>('wait');
const pendingCount = ref(props.pendingTotal);
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const view = ref<Full | null>(null);
const alasan = ref('');
const alasanError = ref('');
const rejecting = ref(false);
const alasanBox = ref<HTMLTextAreaElement | null>(null);
const loadError = ref('');
const base = `/approval/asset-planning/${props.level}`;
const wait = [{ title: '#', orderable: false }, { title: 'Kode', orderable: true }, { title: 'Departemen', orderable: true }, { title: 'Nama Asset', orderable: true }, { title: 'Periode', orderable: true },
    { title: 'Budget', orderable: true, className: 'dt-right' }, { title: 'Diajukan', orderable: true }, { title: 'Status', orderable: true }, { title: 'Aksi', orderable: false }];
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; }
async function open(id: number) {
    loadError.value = ''; alasan.value = ''; alasanError.value = ''; rejecting.value = false;
    try {
        const res = await fetch(appUrl(`${base}/${id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        view.value = (await res.json()) as Full;
    } catch { loadError.value = 'Data rencana gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
const done = () => { view.value = null; rejecting.value = false; table.value?.reload(); };
// Alasan tolak baru muncul setelah "Tolak" ditekan; Batal menutupnya lagi dan membuang isinya.
async function startReject() { rejecting.value = true; await nextTick(); alasanBox.value?.focus(); }
function cancelReject() { rejecting.value = false; alasan.value = ''; alasanError.value = ''; }
function setuju() {
    if (!view.value) return;
    return confirmation.visit('post', `${base}/${view.value.id}/setuju`, {}, { title: `Setujui rencana ${view.value.code}?`,
        text: props.level === 'finance' ? 'Rencana akan diteruskan ke approval Management.' : 'Rencana menjadi Disetujui dan dapat dipakai untuk pembelian asset.', confirmLabel: 'Ya, setujui' },
    { preserveScroll: true, onSuccess: () => { pendingCount.value = Math.max(0, pendingCount.value - 1); done(); } });
}
function tolak() {
    if (!view.value) return;
    if (!alasan.value.trim()) { alasanError.value = 'Alasan tolak harus diisi.'; return; }
    alasanError.value = '';
    return confirmation.visit('post', `${base}/${view.value.id}/tolak`, { alasan: alasan.value.trim() }, { title: `Tolak rencana ${view.value.code}?`,
        text: 'Pengaju dapat merevisi dan mengajukan ulang dari approval Finance.', confirmLabel: 'Ya, tolak', danger: true },
    { preserveScroll: true, onSuccess: () => { pendingCount.value = Math.max(0, pendingCount.value - 1); done(); } });
}
</script>

<template>
    <Head :title="`Approval Asset Planning ${levelLabel}`" />
    <AppLayout :title="`Approval Asset Planning ${levelLabel}`" full-width>
        <PageHead :title="`Approval Asset Planning — ${levelLabel}`" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="batch-card">
            <div class="ap-head">
                <div class="ap-tabs" role="tablist" aria-label="Daftar rencana">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="ap-count">{{ pendingCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="ap-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode, nama asset, departemen, COA…" /></label>
            </div>
            <ServerTable :key="tab" ref="table" :url="appUrl(`${base}/data`)" :columns="wait" :filters="{ tab }" :keyword="keyword" :label="tab === 'wait' ? 'Menunggu approval' : 'Riwayat keputusan'" refresh-on-visit
                @loaded="tab === 'wait' && (pendingCount = $event.recordsTotal)">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.code }}</b></span></template>
                <template #cell-2="{ row }">{{ row.dept_name }}</template>
                <template #cell-3="{ row }"><strong>{{ row.nama_asset }}</strong><small class="ap-sub">{{ row.coa }} - {{ row.nm_coa }} · Qty {{ row.qty }}</small></template>
                <template #cell-4="{ row }">{{ row.periode }}</template>
                <template #cell-5="{ row }">{{ rupiah(Number(row.budget)) }}</template>
                <template #cell-6="{ row }">{{ stamp(row.at) }}<small class="ap-sub">{{ row.by || '—' }}</small></template>
                <template #cell-7="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span></template>
                <template #cell-8="{ row }"><div class="ap-actions"><button type="button" class="btn btn-outline sm" @click="open(row.id)">{{ row.can_decide ? 'Proses' : 'Lihat' }}</button></div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="view" :title="`Rencana ${view.code}`" size="wide" info @cancel="view = null">
            <header class="ap-top">
                <div class="ap-name"><b>{{ view.nama_asset }}</b><small>{{ view.dept_name }}</small></div>
                <span class="badge" :class="pill(view.phase)">{{ view.phase_label }}</span>
            </header>
            <div class="ap-facts">
                <div><span>Periode</span><b>{{ view.periode }}</b></div>
                <div><span>Qty</span><b>{{ view.qty }}</b></div>
                <div class="money"><span>Budget</span><b>{{ rupiah(Number(view.budget)) }}</b></div>
                <div class="wide"><span>COA</span><b>{{ view.coa }} - {{ view.nm_coa }}</b></div>
                <div class="wide"><span>Dibuat</span><b>{{ stamp(view.at) }} oleh {{ view.by || '—' }}</b></div>
            </div>
            <section class="ap-ket"><span>Keterangan</span><p>{{ view.keterangan || '—' }}</p></section>
            <h3 class="ap-h">Riwayat</h3>
            <ol class="ap-log"><li v-for="(l, i) in view.log" :key="i"><b>{{ l.label }}</b><small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ap-note">{{ l.note }}</span></li></ol>
            <div v-if="view.can_decide && rejecting" class="ap-alasan">
                <label for="ap-alasan">Alasan tolak <em>(wajib)</em></label>
                <textarea id="ap-alasan" ref="alasanBox" v-model="alasan" rows="3" maxlength="1000" placeholder="Jelaskan alasan rencana ini ditolak" :aria-invalid="!!alasanError" aria-describedby="ap-alasan-err" />
                <p v-if="alasanError" id="ap-alasan-err" class="error" role="alert">{{ alasanError }}</p>
            </div>
            <template v-if="view.can_decide" #footer>
                <div class="form-actions dialog-foot">
                    <template v-if="!rejecting">
                        <button type="button" @click="view = null">Tutup</button>
                        <button type="button" class="danger" :disabled="confirming" @click="startReject">Tolak</button>
                        <button type="button" class="primary" :disabled="confirming" @click="setuju">Setujui</button>
                    </template>
                    <template v-else>
                        <button type="button" @click="cancelReject">Batal</button>
                        <button type="button" class="primary danger-solid" :disabled="confirming" @click="tolak">Konfirmasi tolak</button>
                    </template>
                </div>
            </template>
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
.ap-sub { display: block; margin-top: 2px; font-size: 12px; color: var(--ink-70); }
.ap-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.ap-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.ap-name { display: grid; gap: 2px; }
.ap-name b { font-size: 18px; color: var(--navy); }
.ap-name small { font-size: 13px; color: var(--ink-70); }
.ap-facts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
.ap-facts > div, .ap-ket { display: grid; gap: 2px; align-content: start; padding: 10px 14px; background: var(--navy-50); border-radius: 8px; }
.ap-facts .wide { grid-column: span 3; }
.ap-facts span, .ap-ket span { font-size: 12px; color: var(--ink-70); }
.ap-facts b { font-size: 14px; overflow-wrap: anywhere; }
.ap-facts .money b { font-size: 16px; color: var(--navy); }
.ap-ket { margin-top: 10px; }
.ap-ket p { margin: 0; overflow-wrap: anywhere; }
.ap-h { margin: 18px 0 8px; padding-top: 12px; border-top: 1px solid var(--line); font-size: 14px; color: var(--navy); }
.ap-log { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.ap-log li { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding-left: 12px; border-left: 3px solid var(--line); }
.ap-log small { color: var(--ink-70); text-align: right; }
.ap-note { grid-column: 1 / -1; margin-top: 2px; font-size: 13px; overflow-wrap: anywhere; }
.ap-alasan { display: grid; gap: 6px; margin-top: 16px; padding: 14px; background: #FBEDEF; border: 1px solid #E3B4BA; border-radius: 8px; }
.ap-alasan label { font-weight: 600; font-size: 13px; color: #9C2636; }
.ap-alasan em { font-weight: 400; font-style: normal; }
.ap-alasan textarea { width: 100%; margin: 0; }
.danger-solid { background: #9C2636; border-color: #9C2636; }
.danger-solid:hover:not(:disabled) { background: #7B1C2A; border-color: #7B1C2A; }
@media (max-width: 760px) { .ap-facts { grid-template-columns: 1fr 1fr; } .ap-facts .wide { grid-column: span 2; } }
</style>
