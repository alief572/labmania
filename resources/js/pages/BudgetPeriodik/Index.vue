<script setup lang="ts">
// Master Pembayaran Periodik (BP-FR-01 – BP-FR-06): daftar per departemen, modal Lihat (ringkasan, master, riwayat BG), pintu masuk form, dan Proses Budget.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import BgLines from '../../components/BgLines.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Dept = { id: number; name: string; sub: string; locked: boolean };
type View = {
    dept: number; nama: string; sum: { n: number; act: number; bln: number; thn: number }; pending: { no: string; count: number } | null; can_edit: boolean;
    rows: { id: number; coa: string; nama: string; tipe: string; jadwal: string; nilai: number; masa: string; status: string; status_label: string }[];
    riwayat: { no: string; status: string; by: string | null; at: string | null; decided_date: string | null; lines: any[] }[];
};
const props = defineProps<{ departments: Dept[]; can: { add: boolean; proses: boolean }; tahun: number }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const choose = ref<number | ''>('');
const view = ref<View | null>(null);
const loadError = ref('');
const columns = [{ title: '#', orderable: false }, { title: 'Departemen', orderable: true }, { title: 'Item aktif', orderable: true }, { title: 'Budget / bulan', orderable: true },
    { title: 'Budget / tahun', orderable: true }, { title: 'Status', orderable: true }, { title: 'Aksi', orderable: false }];
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

async function open(dept: number) {
    loadError.value = '';
    try {
        const res = await fetch(appUrl(`/budget-periodik/${dept}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        view.value = (await res.json()) as View;
    } catch { loadError.value = 'Data departemen gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
const go = () => { if (choose.value) router.visit(appUrl(`/budget-periodik/${choose.value}/edit`)); };
const proses = () => confirmation.visit('post', '/budget-periodik/proses', {}, {
    title: `Proses budget ${props.tahun}?`,
    text: `Anggaran kategori PEMBAYARAN PERIODIK tahun ${props.tahun} dihitung ulang dari semua item yang masih berlaku di seluruh departemen. Angka anggaran per COA tahun ini akan diganti.`,
    confirmLabel: 'Ya, proses',
}, { preserveScroll: true });
</script>

<template>
    <Head title="Budget Periodik" /><AppLayout title="Budget Periodik" full-width>
        <PageHead title="Master Pembayaran Periodik">
            <button v-if="can.proses" type="button" class="btn btn-outline" :disabled="confirming" @click="proses">Proses Budget</button>
        </PageHead>
        <p class="notice">Budget pembayaran rutin per departemen. Perubahan tidak langsung berlaku: diajukan sebagai nomor BG, lalu diputuskan per baris di Approval Perubahan Budget.</p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <section v-if="can.add" class="panel bp-new">
            <label for="bpdept">Tambah atau ubah budget departemen</label>
            <div class="bp-new-row">
                <select id="bpdept" v-model="choose"><option value="">Pilih departemen…</option><option v-for="d in departments" :key="d.id" :value="d.id" :disabled="d.locked">{{ d.name }} — {{ d.sub }}</option></select>
                <button type="button" class="primary" :disabled="!choose" @click="go">Buka form</button>
            </div>
        </section>
        <div class="filters"><label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari departemen atau nomor BG…" /></label></div>
        <ServerTable ref="table" :url="appUrl('/budget-periodik/data')" :columns="columns" :filters="{}" :keyword="keyword" label="Budget Periodik" refresh-on-visit>
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><b>{{ row.nama }}</b></template>
            <template #cell-2="{ row }">{{ row.aktif }}<small v-if="row.total_item > row.aktif" class="bp-sub">dari {{ row.total_item }} item</small></template>
            <template #cell-3="{ row }">{{ rupiah(row.bulan) }}</template>
            <template #cell-4="{ row }">{{ rupiah(row.tahun) }}</template>
            <template #cell-5="{ row }">
                <template v-if="row.pending_no"><span class="badge st-menunggu">Menunggu approval</span><small class="bp-sub">{{ row.pending_no }} · {{ row.pending_count }} perubahan</small></template>
                <template v-else><span class="badge st-disetujui">Aktif</span><small v-if="row.last_no" class="bp-sub">Terakhir diputuskan {{ row.last_no }}</small></template>
            </template>
            <template #cell-6="{ row }"><div class="bp-actions">
                <button type="button" class="btn btn-outline sm" @click="open(row.dept)">Lihat</button>
                <Link v-if="row.can_edit" class="btn btn-primary sm" :href="appUrl(`/budget-periodik/${row.dept}/edit`)">Edit</Link>
            </div></template>
        </ServerTable>

        <ConfirmDialog v-if="view" :title="`Budget Periodik — ${view.nama}`" size="xwide" info @cancel="view = null">
            <div class="bp-sum">
                <div><span>Item aktif</span><b>{{ view.sum.act }}<small v-if="view.sum.n > view.sum.act"> dari {{ view.sum.n }}</small></b></div>
                <div><span>Budget / bulan</span><b>{{ rupiah(view.sum.bln) }}</b></div>
                <div><span>Budget / tahun</span><b>{{ rupiah(view.sum.thn) }}</b></div>
                <div><span>Status</span><b v-if="view.pending">Menunggu approval {{ view.pending.no }}</b><b v-else>Aktif</b></div>
            </div>
            <Link v-if="view.can_edit" class="btn btn-primary sm bp-edit" :href="appUrl(`/budget-periodik/${view.dept}/edit`)">Edit budget</Link>
            <h3 class="bp-h">Item budget</h3>
            <p v-if="!view.rows.length" class="muted">Belum ada item budget.</p>
            <div v-else class="bp-wrap"><table class="bp-table">
                <thead><tr><th>#</th><th>COA</th><th>Nama</th><th>Jadwal</th><th class="r">Perkiraan biaya</th><th>Masa berlaku</th><th>Status</th></tr></thead>
                <tbody><tr v-for="(r, i) in view.rows" :key="r.id"><td>{{ i + 1 }}</td><td><span class="code">{{ r.coa }}</span></td><td>{{ r.nama }}</td><td>{{ r.tipe === 'tahun' ? 'Tahunan' : 'Bulanan' }} · {{ r.jadwal }}</td>
                    <td class="r">{{ rupiah(r.nilai) }}</td><td>{{ r.masa }}</td><td><span class="badge" :class="r.status === 'aktif' ? 'st-disetujui' : 'st-batal'">{{ r.status_label }}</span></td></tr></tbody>
            </table></div>
            <h3 class="bp-h">Riwayat perubahan</h3>
            <p v-if="!view.riwayat.length" class="muted">Belum ada pengajuan perubahan.</p>
            <section v-for="bg in view.riwayat" :key="bg.no" class="bp-bg">
                <header><b class="code">{{ bg.no }}</b><span class="badge" :class="bg.status === 'pending' ? 'st-menunggu' : 'st-disetujui'">{{ bg.status === 'pending' ? 'Menunggu approval' : 'Diputuskan' }}</span>
                    <small>Diajukan {{ stamp(bg.at) }} oleh {{ bg.by || '—' }}<template v-if="bg.decided_date"> · diputuskan {{ stamp(bg.decided_date) }}</template></small></header>
                <BgLines :lines="bg.lines" />
            </section>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.bp-new { margin: 0 0 14px; display: grid; gap: 8px; }
.bp-new label { font-weight: 700; font-size: 13px; }
.bp-new-row { display: flex; gap: 10px; flex-wrap: wrap; }
.bp-new-row select { flex: 1 1 320px; margin: 0; }
.bp-sub { display: block; margin-top: 2px; font-size: 12px; color: var(--ink-70); }
.bp-actions { display: flex; gap: 6px; }
.bp-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 12px; }
.bp-sum > div { padding: 10px 14px; background: var(--navy-50); border-radius: 8px; display: grid; gap: 2px; }
.bp-sum span { font-size: 12px; color: var(--ink-70); }
.bp-edit { margin-bottom: 6px; }
.bp-h { margin: 18px 0 8px; padding-top: 12px; border-top: 1px solid var(--line); font-size: 14px; color: var(--navy); }
.bp-wrap { overflow-x: auto; }
.bp-table { width: 100%; border-collapse: collapse; }
.bp-table th { padding: 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.bp-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
.bp-table .r { text-align: right; white-space: nowrap; }
.bp-bg { margin-bottom: 14px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 8px; }
.bp-bg header { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 8px; }
.bp-bg small { color: var(--ink-70); }
@media (max-width: 860px) { .bp-sum { grid-template-columns: 1fr 1fr; } }
</style>
