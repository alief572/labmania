<script setup lang="ts">
// Input Kasbon (kasbon sendiri) dan Kasbon List (semua) (RE expense kasbon_list / kasbon_list_all): daftar server-side, badge status, aksi Print, View, Edit, dan Batalkan.
// Satu halaman untuk dua menu: mode 'own' (tombol Tambah, kolom Keterangan) dan mode 'all' (kolom Approval Date).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import MetodeChip from '../../components/MetodeChip.vue';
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
const title = computed(() => (all.value ? 'Kasbon List' : 'Input Kasbon'));
const url = computed(() => (all.value ? '/kasbon-pr/semua/data' : '/kasbon-pr/data'));
const columns = computed(() => ['#', 'No Kasbon', 'Tanggal', 'Nama', 'Keperluan', all.value ? 'Approval Date' : 'Keterangan', 'Status', 'Action'].map(t => ({ title: t, orderable: false })));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');
function startCancel(row: { id: number; no_doc: string }) { cancelling.value = { id: row.id, no: row.no_doc }; form.alasan = ''; error.value = ''; form.clearErrors(); }
function send() {
    error.value = '';
    if (!form.alasan.trim()) { error.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(form, 'post', `/kasbon-pr/${cancelling.value!.id}/batal`, { title: `Batalkan kasbon ${cancelling.value!.no}?`,
        text: 'Kasbon dibatalkan dan PR dapat dibuatkan kasbon baru. Tindakan ini tidak dapat dibuka kembali.', confirmLabel: 'Ya, batalkan', danger: true },
    { preserveScroll: true, onSuccess: () => { cancelling.value = null; table.value?.reload(); } });
}
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="title"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/kasbon-pr/create')">+ Tambah</Link></PageHead>
        <p class="notice">{{ all ? 'Seluruh kasbon dari PR beserta status approval Finance dan Management.' : 'Kasbon yang Anda ajukan dari PR bermetode Kasbon. Kasbon yang ditolak dapat direvisi dan diajukan ulang; yang sudah lolos Finance tidak dapat diubah.' }}</p>
        <div class="batch-card">
            <div class="kp-bar"><label class="kp-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no kasbon, no PR, keperluan, nama…" aria-label="Cari kasbon" /></label></div>
            <ServerTable ref="table" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{}" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="kp-sub">PR {{ row.no_pr }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}<small v-if="row.dept_name" class="kp-sub">{{ row.dept_name }}</small></template>
                <template #cell-4="{ row }"><MetodeChip kind="jenis" :value="row.jenis" :label="row.jenis_label" /><span class="kp-keperluan">{{ row.keperluan }}</span><small class="kp-sub">{{ rupiah(Number(row.nominal)) }}</small></template>
                <template #cell-5="{ row }">{{ all ? tanggal(row.approval_date) : row.keterangan }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.phase.startsWith('ditolak') && row.tolak_alasan" class="kp-sub kp-bad">{{ row.tolak_alasan }}</small><small v-if="row.laporan_no" class="kp-sub">Dilaporkan: {{ row.laporan_no }}</small><RpState :rp="row.rp" /></template>
                <template #cell-7="{ row }"><div class="kp-actions">
                    <a class="kp-ic" :href="appUrl(`/kasbon-pr/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="kp-ic" :href="appUrl(`/kasbon-pr/${row.id}`)" title="View" aria-label="Lihat kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_edit" class="kp-ic" :href="appUrl(`/kasbon-pr/${row.id}/edit`)" title="Edit" aria-label="Edit kasbon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_cancel" type="button" class="kp-ic kp-del" title="Batalkan" aria-label="Batalkan kasbon" :disabled="confirming" @click="startCancel(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan kasbon ${cancelling.no}`" confirm-label="Batalkan kasbon" danger :busy="form.processing || confirming" @cancel="cancelling = null" @confirm="send">
            <label class="kp-reason">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="form.alasan" rows="4" maxlength="1000" placeholder="Mengapa kasbon ini dibatalkan?" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" /></label>
            <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.kp-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.kp-search input { width: 320px; max-width: 100%; margin: 0; }
.kp-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.kp-bad { color: #9C2636; }
.kp-keperluan { display: block; margin-top: 4px; }
.kp-actions { display: flex; gap: 6px; }
.kp-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.kp-ic:hover, .kp-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.kp-del { color: #9C2636; border-color: #E3B4BA; }
.kp-del:hover, .kp-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.kp-reason { display: grid; gap: 6px; font-weight: 600; }
.kp-reason textarea { width: 100%; margin: 0; }
</style>
