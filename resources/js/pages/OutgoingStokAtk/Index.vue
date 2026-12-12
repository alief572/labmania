<script setup lang="ts">
// Outgoing ATK Household (RE outgoing_stok_atk index): daftar pengeluaran barang stok, Export Excel, "Add Outgoing", Detail (modal DETAIL REQUEST) dan Cetak PDF dari server.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Line = { nama: string; qty: string; unit: string };
type Row = { id: number; kode_trans: string; tanggal: string; departemen: string; items: Line[]; qty: string; pic: string; oleh: string | null; created_date: string | null };
type Detail = Row & { note: string | null; items: { id: number; kode: string; nama: string; qty: string; unit: string; keterangan: string | null }[] };
defineProps<{ canAdd: boolean }>();
const keyword = ref('');
const sortable = [false, true, true, true, false, true, true, true, true, false];
const columns = ['#', 'No Trans', 'Tanggal', 'Department', 'Detail Barang', 'Qty Unit', 'PIC', 'By', 'Dated', 'Option'].map((t, i) => ({ title: t, orderable: sortable[i], className: i === 5 ? 'dt-right' : undefined }));
const fmt2 = (v: string, locale: string) => Number(v).toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const tglIndo = (v: string) => new Date(`${v.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
const detail = ref<Detail | null>(null);
const loading = ref(false);
const error = ref('');
// Export mengikuti kotak cari; urutan bawaan No Trans terbaru (sama dengan urutan awal daftar).
const exportUrl = computed(() => appUrl('/outgoing-stok-atk/export') + '?' + new URLSearchParams({ search: keyword.value, column: '1', direction: 'desc' }).toString());

async function show(row: Row) {
    loading.value = true; error.value = ''; detail.value = null;
    try {
        const res = await fetch(appUrl(`/outgoing-stok-atk/${row.kode_trans}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses untuk melihat detail ini.' : 'Detail tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        detail.value = await res.json();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; } finally { loading.value = false; }
}
function close() { detail.value = null; error.value = ''; loading.value = false; }
</script>

<template>
    <Head title="Outgoing ATK Household" /><AppLayout title="Outgoing ATK Household" full-width>
        <PageHead title="Gudang Stok / Outgoing ATK Household">
            <a class="btn os-excel" :href="exportUrl" title="Export seluruh hasil pencarian ke Excel">Export Excel</a>
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/outgoing-stok-atk/create')" title="Request">Add Outgoing</Link>
        </PageHead>
        <div class="batch-card">
            <div class="os-bar">
                <label class="os-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no trans, department, PIC, barang…" aria-label="Cari outgoing ATK" /></label>
            </div>
            <ServerTable url="/outgoing-stok-atk/data" label="Outgoing ATK Household" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.kode_trans }}</b></span></template>
                <template #cell-2="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-3="{ row }">{{ row.departemen || '—' }}</template>
                <template #cell-4="{ row }">
                    <div v-if="row.items.length" class="os-items"><div v-for="(l, n) in row.items" :key="n" class="os-item">{{ l.nama }} — <span class="os-qty">{{ fmt2(l.qty, 'id-ID') }} {{ l.unit }}</span></div></div>
                    <div v-else class="os-items os-muted">Tidak ada detail barang</div>
                </template>
                <template #cell-5="{ row }">{{ row.qty }}</template>
                <template #cell-6="{ row }">{{ row.pic || '—' }}</template>
                <template #cell-7="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-8="{ row }">{{ dmy(row.created_date, true) }}</template>
                <template #cell-9="{ row }"><div class="os-actions">
                    <button type="button" class="os-ic" title="Detail" aria-label="Lihat detail outgoing" @click="show(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></button>
                    <a class="os-ic" :href="appUrl(`/outgoing-stok-atk/${row.kode_trans}/print`)" target="_blank" rel="noopener" title="Cetak" aria-label="Cetak outgoing">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" /><rect x="6" y="14" width="12" height="8" /></svg></a>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="loading || detail || error" title="DETAIL REQUEST" size="wide" info @cancel="close">
            <p v-if="loading" class="notice" role="status">Memuat detail…</p>
            <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
            <template v-else-if="detail">
                <dl class="os-dl">
                    <div><dt>No Transaksi</dt><dd>{{ detail.kode_trans }}</dd></div><div><dt>Department</dt><dd>{{ detail.departemen || '—' }}</dd></div>
                    <div><dt>Tanggal Outgoing</dt><dd>{{ tglIndo(detail.tanggal) }}</dd></div><div><dt>PIC</dt><dd>{{ detail.pic || '—' }}</dd></div>
                    <div class="os-wide"><dt>Keterangan</dt><dd class="os-note">{{ detail.note || '-' }}</dd></div>
                </dl>
                <div class="table-wrap"><table class="os-tbl" aria-label="Daftar barang outgoing">
                    <thead><tr><th class="c">#</th><th>Code</th><th>Stok Name</th><th class="c">Qty</th><th class="c">Unit</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr v-if="!detail.items.length"><td colspan="6"><b>Tidak ada data yang ditampilkan !</b></td></tr>
                        <tr v-for="(i, n) in detail.items" :key="i.id"><td class="c">{{ n + 1 }}</td><td>{{ i.kode }}</td><td>{{ i.nama }}</td><td class="c">{{ fmt2(i.qty, 'en-US') }}</td><td class="c">{{ i.unit || '—' }}</td><td class="os-note">{{ i.keterangan || '' }}</td></tr>
                    </tbody>
                </table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.os-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.os-search input { width: 320px; max-width: 100%; margin: 0; }
.os-excel { background: #2e7d32; border-color: #2e7d32; color: #fff; }
.os-excel:hover { background: #256528; border-color: #256528; }
.os-items { min-width: 210px; max-width: 380px; white-space: normal; overflow-wrap: anywhere; }
.os-item + .os-item { margin-top: 4px; }
.os-qty { white-space: nowrap; }
.os-muted { color: var(--ink-70); }
.os-actions { display: flex; gap: 6px; }
.os-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.os-ic:hover, .os-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.os-dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px 16px; margin: 0 0 14px; }
.os-dl dt { font-size: 11px; color: var(--ink-70); text-transform: uppercase; } .os-dl dd { margin: 0; font-weight: 600; word-break: break-word; }
.os-wide { grid-column: 1 / -1; } .os-note { white-space: pre-line; overflow-wrap: anywhere; }
.os-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.os-tbl th, .os-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .os-tbl th { background: var(--navy-50); }
.os-tbl .c { text-align: center; }
</style>
