<script setup lang="ts">
// Incoming Stok (RE incoming_stok index): daftar penerimaan barang stok, "Add Incoming", Detail (modal DETAIL INCOMING) dan Cetak PDF dari server.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Row = { id: number; kode_trans: string; tanggal: string; no_dokumen: string; no_pr: string | null; sumber_label: string; gudang: string; qty: string; pic: string; oleh: string | null; created_date: string | null };
type Detail = Row & { note: string | null; items: { id: number; nama: string; qty_order: string; qty: string; qty_gudang: string; unit: string | null; keterangan: string | null }[] };
defineProps<{ canAdd: boolean }>();
const keyword = ref('');
const columns = ['No', 'No Trans', 'Tanggal', 'Nomor Dokumen', 'Nomor PR', 'Warehouse', 'Qty', 'PIC', 'By', 'Dated', 'Option'].map((t, i) => ({ title: t, orderable: false, className: i === 6 ? 'dt-right' : undefined }));
const detail = ref<Detail | null>(null);
const loading = ref(false);
const error = ref('');

async function show(row: Row) {
    loading.value = true; error.value = ''; detail.value = null;
    try {
        const res = await fetch(appUrl(`/incoming-stok/${row.kode_trans}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses untuk melihat detail ini.' : 'Detail tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        detail.value = await res.json();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; } finally { loading.value = false; }
}
function close() { detail.value = null; error.value = ''; loading.value = false; }
const dt = (v: string | null) => (v ? tanggal(v.slice(0, 10)) : '—');
</script>

<template>
    <Head title="Incoming Stok" /><AppLayout title="Incoming Stok" full-width>
        <PageHead title="Gudang Stok / Incoming Stok">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/incoming-stok/create')">+ Add Incoming</Link>
        </PageHead>
        <div class="batch-card">
            <div class="is-bar">
                <label class="is-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no trans, dokumen, warehouse, PIC…" aria-label="Cari incoming stok" /></label>
            </div>
            <ServerTable url="/incoming-stok/data" label="Incoming stok" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.kode_trans }}</b></span><small class="is-sub">{{ row.sumber_label }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tanggal) }}</template>
                <template #cell-3="{ row }">{{ row.no_dokumen }}</template>
                <template #cell-4="{ row }">{{ row.no_pr || '—' }}</template>
                <template #cell-5="{ row }">{{ row.gudang }}</template>
                <template #cell-6="{ row }">{{ row.qty }}</template>
                <template #cell-7="{ row }">{{ row.pic }}</template>
                <template #cell-8="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-9="{ row }">{{ dt(row.created_date) }}</template>
                <template #cell-10="{ row }"><div class="is-actions">
                    <button type="button" class="is-ic" title="Detail" aria-label="Lihat detail incoming" @click="show(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></button>
                    <a class="is-ic" :href="appUrl(`/incoming-stok/${row.kode_trans}/print`)" target="_blank" rel="noopener" title="Cetak" aria-label="Cetak incoming">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" /><rect x="6" y="14" width="12" height="8" /></svg></a>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="loading || detail || error" title="DETAIL INCOMING" size="wide" info @cancel="close">
            <p v-if="loading" class="notice" role="status">Memuat detail…</p>
            <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
            <template v-else-if="detail">
                <dl class="is-dl">
                    <div><dt>No Transaksi</dt><dd>{{ detail.kode_trans }}</dd></div><div><dt>Sumber</dt><dd>{{ detail.sumber_label }}</dd></div>
                    <div><dt>Nomor Dokumen</dt><dd>{{ detail.no_dokumen }}</dd></div><div><dt>Nomor PR</dt><dd>{{ detail.no_pr || '—' }}</dd></div>
                    <div><dt>Gudang</dt><dd>{{ detail.gudang }}</dd></div><div><dt>Tanggal Incoming</dt><dd>{{ tanggal(detail.tanggal) }}</dd></div>
                    <div><dt>PIC</dt><dd>{{ detail.pic }}</dd></div><div><dt>Note</dt><dd>{{ detail.note || '—' }}</dd></div>
                </dl>
                <div class="table-wrap"><table class="is-tbl" aria-label="Daftar barang incoming">
                    <thead><tr><th>#</th><th>Stok Name</th><th class="r">Qty Dokumen</th><th class="r">Qty Diterima</th><th>Unit</th><th class="r">Qty Masuk Gudang</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in detail.items" :key="i.id"><td>{{ n + 1 }}</td><td>{{ i.nama }}</td><td class="r">{{ i.qty_order }}</td><td class="r">{{ i.qty }}</td><td>{{ i.unit || '—' }}</td><td class="r">{{ i.qty_gudang }}</td><td>{{ i.keterangan || '—' }}</td></tr>
                    </tbody>
                </table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.is-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.is-search input { width: 320px; max-width: 100%; margin: 0; }
.is-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.is-actions { display: flex; gap: 6px; }
.is-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.is-ic:hover, .is-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.is-dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px 16px; margin: 0 0 14px; }
.is-dl dt { font-size: 11px; color: var(--ink-70); text-transform: uppercase; } .is-dl dd { margin: 0; font-weight: 600; word-break: break-word; }
.is-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.is-tbl th, .is-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .is-tbl th { background: var(--navy-50); }
.is-tbl .r { text-align: right; }
</style>
