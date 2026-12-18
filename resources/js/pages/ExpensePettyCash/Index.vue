<script setup lang="ts">
// Transaksi Petty Cash (RE expense_petty_cash pencatatan/index): daftar pencatatan, "Tambah Pencatatan" (modal pilih master petty cash) dan "Buat Pelaporan" dari pencatatan yang dicentang.
// Pilihan dipertahankan lintas halaman dan dikunci pada satu master petty cash; server memeriksa ulang (draft, belum dilaporkan, satu master, satu minggu).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';
import { rp, statusPill } from '../../types/pettyCash';

type Master = { id: number; nama: string; keterangan: string; budget: string; terpakai: string; sisa: string };
type Row = { id: number; no_pencatatan: string; no_pelaporan: string | null; pelaporan_id: number | null; tanggal: string; master: string; id_petty_cash: number; request_by: string; keterangan: string | null; grand_total: string;
    status: string; status_label: string; can_edit: boolean; can_delete: boolean; can_select: boolean };
const props = defineProps<{ canAdd: boolean; canReport: boolean; masters: Master[] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const status = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const picking = ref(false);
const selected = ref<Map<number, Row>>(new Map());
const lockMaster = computed(() => [...selected.value.values()][0]?.id_petty_cash ?? null);
const columns = ['', 'No', 'No Pencatatan', 'No Pelaporan', 'Tanggal', 'Request By', 'Keterangan', 'Nominal', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 7 ? 'dt-right' : undefined }));
const filters = computed(() => ({ status: status.value }));
const delForm = useForm({});

const disabled = (row: Row) => !row.can_select || (lockMaster.value !== null && lockMaster.value !== row.id_petty_cash);
function toggle(row: Row, on: boolean) { if (on) selected.value.set(row.id, row); else selected.value.delete(row.id); selected.value = new Map(selected.value); }
function report() {
    const ids = [...selected.value.keys()];
    return confirmation.visit('post', '/petty-cash-pelaporan', { ids }, { title: `Buat pelaporan dari ${ids.length} pencatatan?`,
        text: 'Pencatatan dibundel menjadi satu pelaporan berstatus Draft. Pelaporan diajukan dari halaman Pelaporan Petty Cash setelah saldo dikonfirmasi.', confirmLabel: 'Ya, buat pelaporan' },
    { onSuccess: () => { selected.value = new Map(); } });
}
function remove(row: Row) {
    return confirmation.form(delForm, 'delete', `/petty-cash/${row.id}`, { title: `Hapus pencatatan ${row.no_pencatatan}?`, text: 'Data pencatatan dan bukti yang diunggah akan dihapus permanen.', confirmLabel: 'Ya, hapus', danger: true },
        { preserveScroll: true, onSuccess: () => { selected.value.delete(row.id); selected.value = new Map(selected.value); table.value?.reload(); } });
}
</script>

<template>
    <Head title="Transaksi Petty Cash" /><AppLayout title="Transaksi Petty Cash" full-width>
        <PageHead title="Transaksi Petty Cash">
            <button v-if="canAdd" type="button" class="btn btn-accent" @click="picking = true">+ Tambah Pencatatan</button>
            <button v-if="canReport" type="button" class="btn btn-outline" :disabled="!selected.size || confirming" @click="report">Buat Pelaporan<span v-if="selected.size" class="pc-badge">{{ selected.size }}</span></button>
        </PageHead>
        <p class="notice">Catat pengeluaran kas kecil per master petty cash. Centang pencatatan Draft (satu master dan satu minggu yang sama) lalu klik <b>Buat Pelaporan</b>.</p>
        <div class="batch-card">
            <div class="pc-bar">
                <label>Status <select v-model="status" aria-label="Filter status"><option value="">Semua</option><option value="draft">Draft</option><option value="waiting">Waiting Approval</option><option value="approved">Approved</option></select></label>
                <label class="pc-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no pencatatan, request by, keterangan…" aria-label="Cari pencatatan" /></label>
            </div>
            <ServerTable ref="table" url="/petty-cash/data" label="Pencatatan petty cash" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="checkbox-target"><input type="checkbox" :checked="selected.has(row.id)" :disabled="disabled(row)" :title="disabled(row) && row.can_select ? 'Hanya dapat memilih pencatatan dari petty cash yang sama' : undefined" :aria-label="`Pilih ${row.no_pencatatan}`" @change="toggle(row, ($event.target as HTMLInputElement).checked)" /></span></template>
                <template #cell-1="{ number }">{{ number }}</template>
                <template #cell-2="{ row }"><span class="code"><b>{{ row.no_pencatatan }}</b></span><small class="pc-sub">{{ row.master }}</small></template>
                <template #cell-3="{ row }"><Link v-if="row.pelaporan_id" :href="appUrl(`/petty-cash-pelaporan/${row.pelaporan_id}`)">{{ row.no_pelaporan }}</Link><template v-else>—</template></template>
                <template #cell-4="{ row }">{{ tanggal(row.tanggal) }}</template>
                <template #cell-5="{ row }">{{ row.request_by }}</template>
                <template #cell-6="{ row }"><span class="pc-ket" :title="row.keterangan ?? undefined">{{ row.keterangan || '—' }}</span></template>
                <template #cell-7="{ row }">{{ rp(row.grand_total) }}</template>
                <template #cell-8="{ row }"><span class="badge" :class="statusPill(row.status)">{{ row.status_label }}</span></template>
                <template #cell-9="{ row }"><div class="pc-actions">
                    <Link class="pc-ic" :href="appUrl(`/petty-cash/${row.id}`)" title="Lihat" aria-label="Lihat pencatatan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_edit" class="pc-ic" :href="appUrl(`/petty-cash/${row.id}/edit`)" title="Edit" aria-label="Edit pencatatan">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_delete" type="button" class="pc-ic pc-del" title="Hapus" aria-label="Hapus pencatatan" :disabled="confirming" @click="remove(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6" /></svg></button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="picking" title="Pilih Master Petty Cash" size="wide" info @cancel="picking = false">
            <p v-if="!masters.length" class="notice">Belum ada master petty cash yang punya detail COA. Isi dulu di Master Petty Cash.</p>
            <div class="pc-cards">
                <Link v-for="m in masters" :key="m.id" class="pc-card" :href="appUrl(`/petty-cash/create?master=${m.id}`)">
                    <b>{{ m.nama }}</b><span>{{ m.keterangan || 'Tidak ada keterangan' }}</span>
                    <em>Budget {{ rp(m.budget) }}</em><em :class="{ low: Number(m.sisa) <= 0 }">Sisa {{ rp(m.sisa) }}</em>
                </Link>
            </div>
        </ConfirmDialog>

    </AppLayout>
</template>

<style scoped>
.pc-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pc-bar label { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.pc-bar select { margin: 0; min-width: 170px; }
.pc-search input { width: 320px; max-width: 100%; margin: 0; }
.pc-badge { margin-left: 8px; min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #231800; font-size: 12px; }
.pc-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.pc-ket { display: inline-block; max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.pc-actions { display: flex; gap: 6px; }
.pc-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.pc-ic:hover, .pc-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pc-del { color: #9C2636; border-color: #E3B4BA; }
.pc-del:hover, .pc-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.pc-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; }
.pc-card { display: grid; gap: 4px; padding: 14px; border: 1px solid var(--line); border-radius: 8px; background: #fff; color: var(--ink); text-decoration: none; }
.pc-card:hover, .pc-card:focus-visible { border-color: var(--navy); background: var(--navy-50); }
.pc-card b { color: var(--navy); } .pc-card span { font-size: 12px; color: var(--ink-70); }
.pc-card em { font-style: normal; font-size: 12px; font-weight: 600; color: var(--navy); } .pc-card em.low { color: #9C2636; }
</style>
