<script setup lang="ts">
// Pengajuan Pembayaran Periodik (RE pengajuan_rutin list): tab Menunggu approval dan Sudah diputuskan, toggle Per Batch / Per Item, filter status, "+ New" per departemen, modal Lihat, Edit, dan Batalkan.
import { appUrl } from '../../composables/appUrl';
import { periodeLabel } from '../../composables/periode';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Dept = { id: number; nama: string; count: number; has_budget: boolean };
type Progress = { kind: string; label: string; sub: string };
type Detail = { id: number; no_doc: string; dept_name: string; periode: string; tanggal_doc: string; nilai_total: string; status: string; status_label: string; phase: string; alasan_close: string | null; editable: boolean;
    items: { id: number; no_item: string; nama: string; jadwal: string | null; nilai: string; keterangan: string | null; bank: string; no_rekening: string; nama_rekening: string; status: string; reject_ket: string | null;
        decided_by: string | null; revisi_dari: string | null; resub: string | null; closed_note: string | null; can_close: boolean; doc: { name: string; href: string } | null; chain: { no: string; note: string | null }[]; progress: Progress }[];
    log: { aksi: string; by: string | null; date: string; note: string | null }[] };
const props = defineProps<{ departments: Dept[]; canAdd: boolean; waitTotal: number; recTotal: number; bulanLabel: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const view = ref<'wait' | 'rec'>('wait');
const mode = ref<'batch' | 'item'>('batch');
const filter = ref('all');
const keyword = ref('');
const waitCount = ref(props.waitTotal);
const recCount = ref(props.recTotal);
watch(() => props.waitTotal, v => { waitCount.value = v; });
watch(() => props.recTotal, v => { recCount.value = v; });
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const picking = ref(false);
const deptQ = ref('');
const detail = ref<Detail | null>(null);
const detailError = ref('');
const cancelling = ref<{ id: number; no: string } | null>(null);
const closing = ref<{ id: number; no: string } | null>(null);
const cancelForm = useForm({ alasan: '' });
const closeForm = useForm({ note: '' });
const error = ref('');
const closeError = ref('');
const columns = computed(() => (mode.value === 'batch' ? ['#', 'Departemen', 'No. Batch', 'Item', 'Nominal', 'Tanggal', 'Status batch', 'Action'] : ['No. Item', 'No. Batch', 'Departemen', 'Deskripsi', 'Nominal', 'Keterangan', 'Progres'])
    .map(t => ({ title: t, orderable: false, className: t === 'Nominal' ? 'dt-right' : undefined })));
const filters = computed(() => ({ view: view.value, mode: mode.value, filter: filter.value }));
const pill = (s: string) => (s === 'A' ? 'st-disetujui' : s === 'R' ? 'st-ditolak' : s === 'P' ? 'st-sebagian' : 'st-menunggu');
const dot = (k: string) => (k === 'done' ? 'st-disetujui' : k === 'rej' ? 'st-ditolak' : 'st-menunggu');
function setView(v: 'wait' | 'rec') { view.value = v; filter.value = 'all'; keyword.value = ''; }
function setMode(m: 'batch' | 'item') { mode.value = m; filter.value = 'all'; keyword.value = ''; }
const choices = computed(() => props.departments.filter(d => d.nama.toLowerCase().includes(deptQ.value.trim().toLowerCase())));
const sub = (d: Dept) => (!d.has_budget ? 'Belum ada budget aktif. Buat dulu di Budget Pembayaran Periodik' : d.count > 0 ? `${d.count} item bisa diajukan untuk ${props.bulanLabel}` : `Semua item sudah diajukan untuk ${props.bulanLabel}`);
function start(d: Dept) { if (d.has_budget) router.get(appUrl('/pengajuan-periodik/create'), { dept: d.id }); }
async function open(id: number) {
    detail.value = null; detailError.value = '';
    try {
        const res = await fetch(appUrl(`/pengajuan-periodik/${id}/detail`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        detail.value = await res.json();
    } catch { detailError.value = 'Detail gagal dimuat.'; detail.value = null; }
    if (detailError.value) alert(detailError.value);
}
function sendCancel() {
    error.value = '';
    if (!cancelForm.alasan.trim()) { error.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(cancelForm, 'post', `/pengajuan-periodik/${cancelling.value!.id}/batal`, { title: `Batalkan batch ${cancelling.value!.no}?`, text: 'Batch dibatalkan dan item dapat diajukan kembali.', confirmLabel: 'Ya, batalkan', danger: true },
        { preserveScroll: true, onSuccess: () => { cancelling.value = null; table.value?.reload(); } });
}
function sendClose() {
    closeError.value = '';
    if (!closeForm.note.trim()) { closeError.value = 'Alasan wajib diisi.'; return; }
    return confirmation.form(closeForm, 'post', `/pengajuan-periodik/item/${closing.value!.id}/tutup`, { title: `Tutup item ${closing.value!.no}?`, text: 'Item tidak akan diajukan ulang.', confirmLabel: 'Ya, tutup', danger: true },
        { preserveScroll: true, onSuccess: () => { closing.value = null; detail.value = null; table.value?.reload(); } });
}
</script>

<template>
    <Head title="Pengajuan Pembayaran Periodik" /><AppLayout title="Pengajuan Pembayaran Periodik" full-width>
        <PageHead title="Pengajuan Pembayaran Periodik"><button v-if="canAdd" type="button" class="btn btn-accent" @click="picking = true; deptQ = ''">+ New</button></PageHead>
        <div class="batch-card">
            <div class="pp-head">
                <div class="pp-tabs" role="tablist" aria-label="Daftar pengajuan">
                    <button type="button" role="tab" :aria-selected="view === 'wait'" :class="{ on: view === 'wait' }" @click="setView('wait')">Menunggu approval<span class="pp-count">{{ waitCount }}</span></button>
                    <button type="button" role="tab" :aria-selected="view === 'rec'" :class="{ on: view === 'rec' }" @click="setView('rec')">Sudah diputuskan<span class="pp-count">{{ recCount }}</span></button>
                </div>
                <div class="pp-tools">
                    <div class="pp-seg" role="group" aria-label="Tampilan"><button type="button" :class="{ on: mode === 'batch' }" :aria-pressed="mode === 'batch'" @click="setMode('batch')">Per Batch</button><button type="button" :class="{ on: mode === 'item' }" :aria-pressed="mode === 'item'" @click="setMode('item')">Per Item</button></div>
                    <label v-if="view === 'rec'" class="pp-filter"><span class="pp-fl">{{ mode === 'batch' ? 'Status batch' : 'Status item' }}</span><select v-model="filter" aria-label="Filter status">
                        <option value="all">Semua</option><option value="A">Approved</option><option v-if="mode === 'batch'" value="P">Partially Approved</option><option value="R">Rejected</option></select></label>
                    <label class="pp-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no batch, no item, deskripsi…" aria-label="Cari pengajuan" /></label>
                </div>
            </div>
            <ServerTable :key="`${view}-${mode}-${filter}`" ref="table" :url="appUrl('/pengajuan-periodik/data')" :label="mode === 'batch' ? 'Batch pengajuan' : 'Item pengajuan'" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit
                @loaded="view === 'wait' && mode === 'batch' && filter === 'all' && (waitCount = $event.recordsTotal)">
                <template v-if="mode === 'batch'" #cell-0="{ number }">{{ number }}</template>
                <template v-if="mode === 'batch'" #cell-1="{ row }">{{ row.dept_name }}</template>
                <template v-if="mode === 'batch'" #cell-2="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="pp-sub">Periode {{ periodeLabel(row.periode) }}</small></template>
                <template v-if="mode === 'batch'" #cell-3="{ row }"><ol class="pp-items"><li v-for="i in row.items" :key="i.no_item">{{ i.nama }}<small v-if="i.keterangan" class="pp-sub">{{ i.keterangan }}</small></li></ol></template>
                <template v-if="mode === 'batch'" #cell-4="{ row }">{{ rupiah(Number(row.nilai_total)) }}</template>
                <template v-if="mode === 'batch'" #cell-5="{ row }">{{ tanggal(row.tanggal_doc) }}</template>
                <template v-if="mode === 'batch'" #cell-6="{ row }"><span class="badge" :class="pill(row.status)">{{ row.status_label }}</span><small v-if="row.status === 'P' || row.status === 'R'" class="pp-sub">{{ row.n_a }} approved, {{ row.n_r }} rejected</small></template>
                <template v-if="mode === 'batch'" #cell-7="{ row }"><div class="pp-actions">
                    <button type="button" class="pp-ic" title="Lihat" aria-label="Lihat batch" @click="open(row.id)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></button>
                    <Link v-if="row.can_edit" class="pp-ic" :href="appUrl(`/pengajuan-periodik/${row.id}/edit`)" title="Edit" aria-label="Edit batch">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_cancel" type="button" class="pp-ic pp-del" title="Batalkan" aria-label="Batalkan batch" :disabled="confirming" @click="cancelling = { id: row.id, no: row.no_doc }; cancelForm.alasan = ''; error = ''">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
                <template v-if="mode === 'item'" #cell-0="{ row }"><span class="code"><b>{{ row.no_item }}</b></span><small v-if="row.revisi_dari" class="pp-sub">Revisi dari {{ row.revisi_dari }}</small><small v-if="row.resub" class="pp-sub">Diajukan ulang di {{ row.resub }}</small></template>
                <template v-if="mode === 'item'" #cell-1="{ row }"><button type="button" class="pp-link" @click="open(row.id_batch)">{{ row.no_doc }}</button></template>
                <template v-if="mode === 'item'" #cell-2="{ row }">{{ row.dept_name }}</template>
                <template v-if="mode === 'item'" #cell-3="{ row }">{{ row.nama }}</template>
                <template v-if="mode === 'item'" #cell-4="{ row }">{{ rupiah(Number(row.nilai)) }}</template>
                <template v-if="mode === 'item'" #cell-5="{ row }">{{ row.keterangan }}<small v-if="row.reject_ket" class="pp-sub pp-bad">Ditolak: {{ row.reject_ket }}</small></template>
                <template v-if="mode === 'item'" #cell-6="{ row }"><span class="badge" :class="dot(row.progress.kind)">{{ row.progress.label }}</span><small v-if="row.progress.sub" class="pp-sub">{{ row.progress.sub }}</small></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="picking" title="Pilih departemen" info @cancel="picking = false">
            <label class="pp-field"><span class="sr-only">Cari departemen</span><input v-model="deptQ" type="search" maxlength="60" placeholder="Cari department..." aria-label="Cari departemen" /></label>
            <ul class="pp-depts">
                <li v-for="d in choices" :key="d.id"><button type="button" class="pp-dept" :disabled="!d.has_budget" @click="start(d)"><b>{{ d.nama }}</b><small>{{ sub(d) }}</small></button></li>
                <li v-if="!choices.length" class="muted">{{ departments.length ? 'Tidak ada departemen yang cocok.' : 'Akun Anda belum terhubung ke departemen. Hubungi admin.' }}</li>
            </ul>
        </ConfirmDialog>

        <ConfirmDialog v-if="detail" :title="`Batch ${detail.no_doc}`" size="xwide" info @cancel="detail = null">
            <div class="pp-meta"><span><b>Departemen</b> {{ detail.dept_name }}</span><span><b>Tanggal</b> {{ tanggal(detail.tanggal_doc) }}</span><span><b>Periode</b> {{ periodeLabel(detail.periode) }}</span>
                <span><b>Total</b> {{ rupiah(Number(detail.nilai_total)) }}</span><span><b>Status batch</b> <span class="badge" :class="pill(detail.status)">{{ detail.status_label }}</span></span></div>
            <p v-if="detail.phase === 'dibatalkan'" class="notice"><span>Batch dibatalkan. Alasan: {{ detail.alasan_close }}</span></p>
            <div class="pp-wrap"><table class="pp-table">
                <thead><tr><th>No. Item</th><th>Deskripsi</th><th class="r">Perkiraan biaya</th><th>Keterangan</th><th>Dokumen</th><th>Progres</th></tr></thead>
                <tbody><tr v-for="i in detail.items" :key="i.id"><td class="nw"><b class="code">{{ i.no_item }}</b><small v-if="i.revisi_dari" class="pp-sub">Revisi dari {{ i.revisi_dari }}</small><small v-if="i.resub" class="pp-sub">Diajukan ulang di {{ i.resub }}</small></td>
                    <td>{{ i.nama }}<small v-for="c in i.chain" :key="c.no" class="pp-sub pp-bad">{{ c.no }} ditolak: {{ c.note }}</small></td><td class="r nw">{{ rupiah(Number(i.nilai)) }}</td>
                    <td>{{ i.keterangan }}<small class="pp-sub">{{ i.bank }} · {{ i.no_rekening }} · {{ i.nama_rekening }}</small></td>
                    <td class="nw"><a v-if="i.doc" class="pp-view" :href="appUrl(i.doc.href) + '?preview=1'" target="_blank" rel="noopener" :title="i.doc.name">Lihat</a><span v-else class="muted">—</span></td>
                    <td><span class="badge" :class="dot(i.progress.kind)">{{ i.progress.label }}</span><small v-if="i.reject_ket" class="pp-sub pp-bad">{{ i.reject_ket }}</small><small v-if="i.progress.sub" class="pp-sub">{{ i.progress.sub }}</small>
                        <button v-if="i.can_close && canAdd" type="button" class="pp-x" @click="closing = { id: i.id, no: i.no_item }; closeForm.note = ''; closeError = ''">Tidak diajukan ulang</button></td></tr></tbody>
            </table></div>
        </ConfirmDialog>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan batch ${cancelling.no}`" confirm-label="Batalkan batch" danger :busy="cancelForm.processing || confirming" @cancel="cancelling = null" @confirm="sendCancel">
            <label class="pp-field">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="cancelForm.alasan" rows="4" maxlength="1000" placeholder="Mengapa batch ini dibatalkan?" :aria-invalid="!!(error || cancelForm.errors.alasan)" @input="error = ''" /></label>
            <p v-if="error || cancelForm.errors.alasan" class="error" role="alert">{{ error || cancelForm.errors.alasan }}</p>
        </ConfirmDialog>
        <ConfirmDialog v-if="closing" :title="`Tutup item ${closing.no}`" confirm-label="Tutup item" danger :busy="closeForm.processing || confirming" @cancel="closing = null" @confirm="sendClose">
            <label class="pp-field">Alasan tidak diajukan ulang <span class="req">*</span>
                <textarea v-model="closeForm.note" rows="3" maxlength="500" :aria-invalid="!!(closeError || closeForm.errors.note)" @input="closeError = ''" /></label>
            <p v-if="closeError || closeForm.errors.note" class="error" role="alert">{{ closeError || closeForm.errors.note }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pp-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pp-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.pp-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.pp-tabs button:hover:not(.on) { background: #E4EAF2; }
.pp-tabs button.on { background: var(--navy); color: #fff; }
.pp-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; text-align: center; }
.pp-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pp-seg { display: inline-flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
.pp-seg button { min-height: 36px; padding: 4px 14px; border: 0; background: #fff; color: var(--navy); font-size: 13px; font-weight: 600; cursor: pointer; }
.pp-seg button.on { background: var(--navy); color: #fff; }
.pp-filter select { margin: 0; min-height: 36px; }
.pp-search input { width: 260px; max-width: 100%; margin: 0; }
.pp-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.pp-bad { color: #9C2636; }
.pp-items { margin: 0; padding-left: 18px; }
.pp-link { min-height: 0; margin: 0; padding: 0; border: 0; background: none; color: var(--navy); font-weight: 600; text-decoration: underline; cursor: pointer; }
.pp-fl { font-size: 12px; font-weight: 600; color: var(--ink-70); margin-right: 6px; }
.pp-filter { display: inline-flex; align-items: center; }
.pp-depts { margin: 10px 0 0; padding: 0; list-style: none; display: grid; gap: 6px; max-height: 320px; overflow: auto; }
.pp-dept { display: grid; gap: 2px; width: 100%; margin: 0; padding: 10px 14px; border: 1px solid var(--line); border-radius: 8px; background: #fff; text-align: left; cursor: pointer; }
.pp-dept:hover:not(:disabled), .pp-dept:focus-visible { border-color: var(--navy); background: var(--navy-50); }
.pp-dept:disabled { background: #F6F8FB; color: var(--ink-70); cursor: not-allowed; }
.pp-dept small { font-size: 12px; color: var(--ink-70); }
.pp-actions { display: flex; gap: 6px; }
.pp-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.pp-ic:hover, .pp-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pp-del { color: #9C2636; border-color: #E3B4BA; }
.pp-del:hover, .pp-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.pp-field { display: grid; gap: 6px; font-weight: 600; }
.pp-field select, .pp-field textarea { width: 100%; margin: 0; }
.pp-meta { display: flex; flex-wrap: wrap; gap: 8px 24px; margin-bottom: 12px; font-size: 13px; }
.pp-meta b { margin-right: 6px; color: var(--ink-70); }
.pp-wrap { overflow-x: auto; }
.pp-table { width: 100%; min-width: 860px; border-collapse: collapse; }
.pp-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; white-space: nowrap; }
.pp-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pp-table .r { text-align: right; } .pp-table .nw { white-space: nowrap; }
.pp-view { box-sizing: border-box; display: inline-flex; align-items: center; min-height: 30px; padding: 3px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; }
.pp-view:hover, .pp-view:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pp-x { box-sizing: border-box; display: block; min-height: 30px; margin: 6px 0 0; padding: 2px 10px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; cursor: pointer; }
</style>
