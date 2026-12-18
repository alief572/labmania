<script setup lang="ts">
// Pengajuan Transportasi (pengajuan sendiri) dan List Transportasi (semua) (RE expense transport_req_list / transport_req_all): daftar server-side, badge status, aksi Print, View, Edit, Batalkan.
// Satu halaman untuk dua menu: mode 'own' (tombol Tambah) dan mode 'all' (kolom Tgl ACC, tanpa Tambah).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ mode: 'own' | 'all'; canAdd: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const cancelling = ref<{ id: number; no: string } | null>(null);
const form = useForm({ alasan: '' });
const error = ref('');
const all = computed(() => props.mode === 'all');
const title = computed(() => (all.value ? 'List Transportasi' : 'Pengajuan Transportasi'));
const url = computed(() => (all.value ? '/transport-pengajuan/semua/data' : '/transport-pengajuan/data'));
const columns = computed(() => (all.value ? ['#', 'No Dokumen', 'Tanggal', 'Nama', 'Tgl ACC', 'Total', 'Status', 'Action'] : ['#', 'No', 'Tanggal', 'Nama', 'Total', 'Status', 'Action'])
    .map(t => ({ title: t, orderable: false, className: t === 'Total' ? 'dt-right' : undefined })));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase === 'ditolak' ? 'st-ditolak' : 'st-menunggu');
function startCancel(row: { id: number; no_doc: string }) { cancelling.value = { id: row.id, no: row.no_doc }; form.alasan = ''; error.value = ''; form.clearErrors(); }
function send() {
    error.value = '';
    if (!form.alasan.trim()) { error.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(form, 'post', `/transport-pengajuan/${cancelling.value!.id}/batal`, { title: `Batalkan pengajuan ${cancelling.value!.no}?`,
        text: 'Pengajuan dibatalkan dan semua catatan transportasinya dilepas sehingga dapat diajukan kembali.', confirmLabel: 'Ya, batalkan', danger: true },
    { preserveScroll: true, onSuccess: () => { cancelling.value = null; table.value?.reload(); } });
}
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="title"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/transport-pengajuan/create')">+ Tambah</Link></PageHead>
        <p class="notice">{{ all ? 'Seluruh pengajuan transportasi beserta status approval Finance.' : 'Pengajuan yang Anda buat dari catatan Input Transportasi. Pengajuan yang ditolak dapat direvisi dan diajukan ulang; yang sudah disetujui tidak dapat diubah.' }}</p>
        <div class="batch-card">
            <div class="pj-bar"><label class="pj-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no dokumen, nama…" aria-label="Cari pengajuan" /></label></div>
            <!-- Mode own: 7 kolom; mode all: 8 kolom (Tgl ACC). Slot sel dipetakan per mode supaya indeks kolom tetap sama dengan header. -->
            <ServerTable v-if="!all" ref="table" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{}" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="pj-sub">{{ row.jumlah_input }} catatan</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ rupiah(Number(row.total)) }}</template>
                <template #cell-5="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.tolak_alasan" class="pj-sub pj-bad">{{ row.tolak_alasan }}</small><RpState :rp="row.rp" /></template>
                <template #cell-6="{ row }"><div class="pj-actions">
                    <a class="pj-ic" :href="appUrl(`/transport-pengajuan/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="pj-ic" :href="appUrl(`/transport-pengajuan/${row.id}`)" title="View" aria-label="Lihat pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_edit" class="pj-ic" :href="appUrl(`/transport-pengajuan/${row.id}/edit`)" title="Edit" aria-label="Edit pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_cancel" type="button" class="pj-ic pj-del" title="Batalkan" aria-label="Batalkan pengajuan" :disabled="confirming" @click="startCancel(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
            <ServerTable v-else ref="table" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{}" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="pj-sub">{{ row.jumlah_input }} catatan</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ tanggal(row.approval_date) }}</template>
                <template #cell-5="{ row }">{{ rupiah(Number(row.total)) }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.tolak_alasan" class="pj-sub pj-bad">{{ row.tolak_alasan }}</small><RpState :rp="row.rp" /></template>
                <template #cell-7="{ row }"><div class="pj-actions">
                    <a class="pj-ic" :href="appUrl(`/transport-pengajuan/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="pj-ic" :href="appUrl(`/transport-pengajuan/${row.id}`)" title="View" aria-label="Lihat pengajuan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan pengajuan ${cancelling.no}`" confirm-label="Batalkan pengajuan" danger :busy="form.processing || confirming" @cancel="cancelling = null" @confirm="send">
            <label class="pj-reason">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="form.alasan" rows="4" maxlength="1000" placeholder="Mengapa pengajuan ini dibatalkan?" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" /></label>
            <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pj-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pj-search input { width: 320px; max-width: 100%; margin: 0; }
.pj-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.pj-bad { color: #9C2636; }
.pj-actions { display: flex; gap: 6px; }
.pj-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.pj-ic:hover, .pj-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pj-del { color: #9C2636; border-color: #E3B4BA; }
.pj-del:hover, .pj-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.pj-reason { display: grid; gap: 6px; font-weight: 600; }
.pj-reason textarea { width: 100%; margin: 0; }
</style>
