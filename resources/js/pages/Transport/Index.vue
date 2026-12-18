<script setup lang="ts">
// Input Transportasi (RE expense, menu Input Transportasi): catatan perjalanan harian milik sendiri, server-side, badge status turunan dari Pengajuan, aksi View, Edit, dan Hapus.
// Edit dan Hapus hanya untuk catatan yang belum diajukan.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

defineProps<{ canAdd: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const columns = ['#', 'No', 'Tanggal', 'Nama', 'Keperluan', 'No. Polisi', 'Total Transport', 'Status', 'Action'].map((title, i) => ({ title, orderable: false, className: i === 6 ? 'dt-right' : undefined }));
const pill = (s: string) => (s === 'disetujui' ? 'st-disetujui' : s === 'ditolak' ? 'st-ditolak' : 'st-menunggu');
function hapus(row: { id: number; no_doc: string }) {
    return confirmation.visit('post', `/transport/${row.id}/hapus`, {}, { title: `Hapus transportasi ${row.no_doc}?`, text: 'Catatan dan bukti dihapus permanen. Catatan yang sudah diajukan tidak dapat dihapus.', confirmLabel: 'Ya, hapus', danger: true },
        { preserveScroll: true, onSuccess: () => table.value?.reload() });
}
</script>

<template>
    <Head title="Input Transportasi" /><AppLayout title="Input Transportasi" full-width>
        <PageHead title="Input Transportasi"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/transport/create')">+ Tambah</Link></PageHead>
        <p class="notice">Catatan perjalanan Anda. Catatan diajukan lewat <b>Pengajuan Transportasi</b>; setelah diajukan tidak dapat diubah atau dihapus sampai pengajuannya dibatalkan atau direvisi.</p>
        <div class="batch-card">
            <div class="tr-bar"><label class="tr-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no, no. polisi, keperluan, rute, nama…" aria-label="Cari transportasi" /></label></div>
            <ServerTable ref="table" :url="appUrl('/transport/data')" label="Input Transportasi" :keyword="keyword" :filters="{}" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small v-if="row.pengajuan_no" class="tr-sub">Pengajuan {{ row.pengajuan_no }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ row.keperluan }}</template>
                <template #cell-5="{ row }">{{ row.nopol }}</template>
                <template #cell-6="{ row }">{{ rupiah(Number(row.total)) }}</template>
                <template #cell-7="{ row }"><span class="badge" :class="pill(row.status)">{{ row.status_label }}</span><small v-if="row.tolak_alasan" class="tr-sub tr-bad">{{ row.tolak_alasan }}</small></template>
                <template #cell-8="{ row }"><div class="tr-actions">
                    <Link class="tr-ic" :href="appUrl(`/transport/${row.id}`)" title="View" aria-label="Lihat transportasi">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_edit" class="tr-ic" :href="appUrl(`/transport/${row.id}/edit`)" title="Edit" aria-label="Edit transportasi">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_delete" type="button" class="tr-ic tr-del" title="Hapus" aria-label="Hapus transportasi" :disabled="confirming" @click="hapus(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.tr-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.tr-search input { width: 320px; max-width: 100%; margin: 0; }
.tr-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.tr-bad { color: #9C2636; }
.tr-actions { display: flex; gap: 6px; }
.tr-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.tr-ic:hover, .tr-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.tr-del { color: #9C2636; border-color: #E3B4BA; }
.tr-del:hover, .tr-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
</style>
