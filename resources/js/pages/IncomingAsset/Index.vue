<script setup lang="ts">
// Incoming Asset (RE incoming_asset asset): daftar tanda terima aset, Add, Detail (modal DETAIL INCOMING), Cetak, dan unduh dokumen.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

type Row = { kode_trans: string; tanggal: string; no_po: string; supplier: string; departemen: string; pic: string; note: string | null; jumlah: number; oleh: string | null; created_date: string | null; file_nama: string | null };
type Detail = Row & { cost_center: string | null; items: { id: number; nama: string; qty_order: number; qty: number; diterima: 'Y' | 'N'; catatan: string | null; pemeriksa: string | null }[] };
defineProps<{ canAdd: boolean }>();
const keyword = ref('');
const columns = ['#', 'No Trans', 'Incoming Date', 'No PO', 'Department', 'PIC', 'Note', 'Receiver', 'Dibuat', 'Document', 'Detail'].map((t, i) => ({ title: t, orderable: [1, 2].includes(i) }));
const detail = ref<Detail | null>(null);
const loading = ref(false);
const error = ref('');
let request = 0;

async function show(row: Row) {
    const mine = ++request;
    loading.value = true; error.value = ''; detail.value = null;
    try {
        const res = await fetch(appUrl(`/incoming-asset/${row.kode_trans}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => null);
        const data = res?.ok ? await res.json().catch(() => null) : null;
        // Dialog yang sudah ditutup atau diganti baris lain tidak dibuka lagi oleh jawaban lama.
        if (mine !== request) return;
        if (data) detail.value = data;
        else error.value = res?.status === 403 ? 'Anda tidak memiliki akses untuk melihat detail ini.' : res && !res.ok ? 'Detail tidak dapat dimuat. Muat ulang halaman lalu coba lagi.' : 'Koneksi terputus. Coba lagi.';
    } finally { if (mine === request) loading.value = false; }
}
function close() { request++; detail.value = null; error.value = ''; loading.value = false; }
</script>

<template>
    <Head title="Incoming Asset" /><AppLayout title="Incoming Asset" full-width>
        <PageHead title="Pembelian Non-Material & Jasa / Incoming Asset">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/incoming-asset/create')">+ Add Incoming</Link>
        </PageHead>
        <div class="batch-card">
            <div class="ia-bar"><label><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no trans, no PO, department, PIC…" aria-label="Cari incoming asset" /></label></div>
            <ServerTable url="/incoming-asset/data" label="Incoming asset" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.kode_trans }}</b></template>
                <template #cell-2="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-3="{ row }">{{ row.no_po }}<small class="ia-sub">{{ row.supplier }}</small></template>
                <template #cell-4="{ row }">{{ row.departemen }}</template>
                <template #cell-5="{ row }">{{ row.pic }}</template>
                <template #cell-6="{ row }">{{ row.note || '—' }}</template>
                <template #cell-7="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-8="{ row }">{{ row.created_date ? dmy(row.created_date, true) : '—' }}</template>
                <template #cell-9="{ row }"><a v-if="row.file_nama" class="ia-ic" :href="appUrl(`/incoming-asset/${row.kode_trans}/file`)" :aria-label="`Dokumen ${row.kode_trans}`">Download</a><span v-else>—</span></template>
                <template #cell-10="{ row }"><div class="ia-actions">
                    <button type="button" class="ia-ic" :aria-label="`Detail ${row.kode_trans}`" @click="show(row as unknown as Row)">Detail</button>
                    <a class="ia-ic" :href="appUrl(`/incoming-asset/${row.kode_trans}/print`)" target="_blank" rel="noopener" :aria-label="`Cetak ${row.kode_trans}`">Cetak</a>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="loading || detail || error" title="DETAIL INCOMING" size="wide" info @cancel="close">
            <p v-if="loading" class="notice" role="status">Memuat detail…</p>
            <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
            <template v-else-if="detail">
                <dl class="ia-dl">
                    <div><dt>No PO</dt><dd>{{ detail.no_po }}</dd></div><div><dt>No Transaksi</dt><dd>{{ detail.kode_trans }}</dd></div>
                    <div><dt>Tanggal Penerimaan</dt><dd>{{ dmy(detail.tanggal) }}</dd></div><div><dt>Supplier</dt><dd>{{ detail.supplier }}</dd></div>
                    <div><dt>Department</dt><dd>{{ detail.departemen }}</dd></div><div><dt>Cost Center</dt><dd>{{ detail.cost_center || '—' }}</dd></div>
                    <div><dt>PIC</dt><dd>{{ detail.pic }}</dd></div><div><dt>Note</dt><dd>{{ detail.note || '—' }}</dd></div>
                </dl>
                <div class="table-wrap"><table class="ia-tbl" aria-label="Daftar aset diterima">
                    <thead><tr><th>No</th><th>Name Barang</th><th class="r">Qty PO</th><th class="r">Qty</th><th>Status</th><th>Keterangan</th><th>Pemeriksa</th></tr></thead>
                    <tbody><tr v-for="(i, n) in detail.items" :key="i.id"><td>{{ n + 1 }}</td><td>{{ i.nama }}</td><td class="r">{{ i.qty_order }}</td><td class="r">{{ i.qty }}</td><td>{{ i.diterima === 'Y' ? 'YES' : 'NO' }}</td><td>{{ i.catatan || '—' }}</td><td>{{ i.pemeriksa || '—' }}</td></tr></tbody>
                </table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ia-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); } .ia-bar input { width: 320px; max-width: 100%; margin: 0; }
.ia-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ia-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.ia-ic { display: inline-grid; place-items: center; min-height: 30px; margin: 0; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; }
.ia-ic:hover, .ia-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.ia-dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; margin: 0 0 14px; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.ia-dl > div { display: flex; flex-direction: column; gap: 3px; padding: 9px 14px; border: 0; background: transparent; }
.ia-dl dt { margin: 0; padding: 0; border: 0; font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ink-70); } .ia-dl dd { margin: 0; padding: 0; border: 0; font-weight: 600; word-break: break-word; white-space: pre-wrap; }
.ia-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.ia-tbl th, .ia-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .ia-tbl th { background: var(--navy); color: #fff; font-size: 12px; } .ia-tbl .r { text-align: right; }
</style>
