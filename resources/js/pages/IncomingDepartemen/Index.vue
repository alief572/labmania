<script setup lang="ts">
// Incoming Departemen (RE incoming_departemen index): daftar tanda terima, Add, Detail (modal DETAIL INCOMING), Cetak, dan unduh dokumen.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { angka } from '../../types/purchaseOrder';

type Row = { kode_trans: string; tanggal: string; no_dokumen: string; tipe: string; jumlah: string; pic: string; oleh: string | null; supplier: string; file_nama: string | null };
type Detail = Row & { note: string | null; departemen: string | null; items: { id: number; nama: string; spec: string; unit: string; qty_order: string; qty: string; keterangan: string | null }[] };
defineProps<{ canAdd: boolean }>();
const keyword = ref('');
const columns = ['#', 'No Trans', 'Incoming Date', 'No PO/Non-PO', 'Sum Barang', 'PIC', 'Receiver', 'Supplier', 'Detail'].map((t, i) => ({ title: t, orderable: [1, 2].includes(i), className: i === 4 ? 'dt-right' : undefined }));
const detail = ref<Detail | null>(null);
const loading = ref(false);
const error = ref('');

let request = 0;
async function show(row: Row) {
    const mine = ++request;
    loading.value = true; error.value = ''; detail.value = null;
    try {
        const res = await fetch(appUrl(`/incoming-departemen/${row.kode_trans}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses untuk melihat detail ini.' : 'Detail tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        const data = await res.json();
        // Dialog yang sudah ditutup atau diganti baris lain tidak dibuka lagi oleh jawaban lama.
        if (mine === request) detail.value = data;
    } catch (e) { if (mine === request) error.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; } finally { if (mine === request) loading.value = false; }
}
function close() { request++; detail.value = null; error.value = ''; loading.value = false; }
</script>

<template>
    <Head title="Incoming Departemen" /><AppLayout title="Incoming Departemen" full-width>
        <PageHead title="Pembelian Non-Material & Jasa / Incoming Departemen">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/incoming-departemen/create')">+ Add Incoming</Link>
        </PageHead>
        <div class="batch-card">
            <div class="id-bar"><label><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no trans, no PO, PIC, supplier…" aria-label="Cari incoming departemen" /></label></div>
            <ServerTable url="/incoming-departemen/data" label="Incoming departemen" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.kode_trans }}</b></template>
                <template #cell-2="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-3="{ row }">{{ row.no_dokumen }}<small class="id-sub">{{ row.tipe }}</small></template>
                <template #cell-4="{ row }">{{ angka(row.jumlah) }}</template>
                <template #cell-5="{ row }">{{ row.pic }}</template>
                <template #cell-6="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-7="{ row }">{{ row.supplier }}</template>
                <template #cell-8="{ row }"><div class="id-actions">
                    <button type="button" class="id-ic" :aria-label="`Detail ${row.kode_trans}`" @click="show(row as unknown as Row)">Detail</button>
                    <a class="id-ic" :href="appUrl(`/incoming-departemen/${row.kode_trans}/print`)" target="_blank" rel="noopener" :aria-label="`Cetak ${row.kode_trans}`">Cetak</a>
                    <a v-if="row.file_nama" class="id-ic" :href="appUrl(`/incoming-departemen/${row.kode_trans}/file`)" :aria-label="`Dokumen ${row.kode_trans}`">Dokumen</a>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="loading || detail || error" title="DETAIL INCOMING" size="wide" info @cancel="close">
            <p v-if="loading" class="notice" role="status">Memuat detail…</p>
            <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
            <template v-else-if="detail">
                <dl class="id-dl">
                    <div><dt>No PO</dt><dd>{{ detail.no_dokumen }} ({{ detail.tipe }})</dd></div><div><dt>No Transaksi</dt><dd>{{ detail.kode_trans }}</dd></div>
                    <div><dt>Tanggal Penerimaan</dt><dd>{{ dmy(detail.tanggal) }}</dd></div><div><dt>Supplier</dt><dd>{{ detail.supplier }}</dd></div>
                    <div><dt>Departemen</dt><dd>{{ detail.departemen || '—' }}</dd></div><div><dt>PIC</dt><dd>{{ detail.pic }}</dd></div>
                    <div class="full"><dt>Note</dt><dd>{{ detail.note || '—' }}</dd></div>
                </dl>
                <div class="table-wrap"><table class="id-tbl" aria-label="Daftar barang diterima">
                    <thead><tr><th>No</th><th>Name Barang</th><th>Spec</th><th class="r">Qty PO</th><th class="r">Qty</th><th>Unit</th><th>Keterangan</th></tr></thead>
                    <tbody><tr v-for="(i, n) in detail.items" :key="i.id"><td>{{ n + 1 }}</td><td>{{ i.nama }}</td><td>{{ i.spec || '—' }}</td><td class="r">{{ angka(i.qty_order) }}</td><td class="r">{{ angka(i.qty) }}</td><td>{{ i.unit || '—' }}</td><td>{{ i.keterangan || '—' }}</td></tr></tbody>
                </table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.id-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); } .id-bar input { width: 320px; max-width: 100%; margin: 0; }
.id-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.id-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.id-ic { display: inline-grid; place-items: center; min-height: 30px; margin: 0; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; }
.id-ic:hover, .id-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.id-dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; margin: 0 0 14px; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.id-dl > div { display: flex; flex-direction: column; gap: 3px; padding: 9px 14px; border: 0; background: transparent; } .id-dl .full { grid-column: 1 / -1; }
.id-dl dt { margin: 0; padding: 0; border: 0; font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ink-70); } .id-dl dd { margin: 0; padding: 0; border: 0; font-weight: 600; word-break: break-word; white-space: pre-wrap; }
.id-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.id-tbl th, .id-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .id-tbl th { background: var(--navy); color: #fff; font-size: 12px; } .id-tbl .r { text-align: right; }
</style>
