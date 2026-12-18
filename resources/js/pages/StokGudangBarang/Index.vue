<script setup lang="ts">
// Stock / Stok Gudang Barang (RE stok_gudang_barang index): stok semua barang untuk satu gudang stok, filter kategori dan tanggal lampau, unduh Excel, dan modal HISTORY kartu stok per barang.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Row = { id: number; kategori: string; kode: string; nama: string; gudang: string; unit_packing: string; stok_packing: string; konversi: string; stok: string; unit: string };
type Hist = { id: number; tanggal: string; oleh: string; dari: string; ke: string; qty: string; awal: string; akhir: string; no_trans: string; ket: string };
type History = { gudang: string; barang: string; truncated: boolean; rows: Hist[] };
const props = defineProps<{ warehouses: { id: number; nama: string }[]; categories: { id: number; nama: string }[]; maxDate: string; defaultGudang: number | null }>();
const gudang = ref<number | ''>(props.defaultGudang ?? '');
const category = ref('');
const date = ref('');
const keyword = ref('');
const filters = computed(() => ({ gudang: gudang.value, category: category.value, date: date.value }));
const sortable = [false, true, true, true, false, false, false, false, false, false];
const columns = ['#', 'Category', 'Code', 'Nama Barang', 'Warehouse', 'Unit Packing', 'Stok Packing', 'Convertion', 'Stok Unit', 'History']
    .map((t, i) => ({ title: t, orderable: sortable[i], className: i >= 6 && i <= 8 ? 'dt-right' : undefined }));
const num = (v: string) => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const exportUrl = computed(() => appUrl('/stok-gudang-barang/export') + '?' + new URLSearchParams({ gudang: String(gudang.value), category: category.value, date: date.value }).toString());
const historyExport = (r: Row) => appUrl(`/stok-gudang-barang/history/${gudang.value}/${r.id}/export`);

const history = ref<History | null>(null);
const loading = ref(false);
const error = ref('');
async function show(row: Row) {
    loading.value = true; error.value = ''; history.value = null;
    try {
        const res = await fetch(appUrl(`/stok-gudang-barang/history/${gudang.value}/${row.id}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses untuk melihat history ini.' : 'History tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        history.value = await res.json();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; } finally { loading.value = false; }
}
function close() { history.value = null; error.value = ''; loading.value = false; }
const stamp = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2}:\d{2})/.exec(v); return m ? `${m[3]}-${m[2]}-${m[1]} ${m[4]}` : v; };
</script>

<template>
    <Head title="Stock" /><AppLayout title="Stock" full-width>
        <PageHead title="Warehouse Stok / Stok" />
        <div class="batch-card">
            <div class="sg-bar">
                <label class="sg-f"><span class="sr-only">Warehouse</span>
                    <select v-model="gudang" aria-label="Warehouse"><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.nama.toUpperCase() }}</option></select></label>
                <label class="sg-f"><span class="sr-only">Category</span>
                    <select v-model="category" aria-label="Category"><option value="">ALL CATEGORY</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama.toUpperCase() }}</option></select></label>
                <label class="sg-f sg-date"><span class="sr-only">Change Date</span>
                    <input v-model="date" type="date" :max="maxDate" placeholder="Change Date" aria-label="Change Date" />
                    <button v-if="date" type="button" class="sg-clear" aria-label="Hapus tanggal" @click="date = ''">Clear</button></label>
                <label class="sg-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari code, nama barang, category…" aria-label="Cari stok" /></label>
                <a class="btn sg-excel" :href="exportUrl" target="_blank" rel="noopener">Download</a>
            </div>
            <ServerTable v-if="gudang !== ''" url="/stok-gudang-barang/data" label="Stok gudang barang" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ row.kategori }}</template>
                <template #cell-2="{ row }">{{ row.kode }}</template>
                <template #cell-3="{ row }">{{ row.nama }}</template>
                <template #cell-4="{ row }">{{ row.gudang }}</template>
                <template #cell-5="{ row }">{{ row.unit_packing }}</template>
                <template #cell-6="{ row }">{{ num(row.stok_packing) }}</template>
                <template #cell-7="{ row }">{{ num(row.konversi) }}</template>
                <template #cell-8="{ row }"><span :title="String(row.id)">{{ num(row.stok) }}</span></template>
                <template #cell-9="{ row }"><div class="sg-actions">
                    <button type="button" class="sg-ic" title="History" aria-label="Lihat history stok" @click="show(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5M12 7v5l3 2" /></svg></button>
                    <a v-if="!date" class="sg-ic" :href="historyExport(row)" target="_blank" rel="noopener" title="Excel history" aria-label="Unduh Excel history">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6M9 13l4 5M13 13l-4 5" /></svg></a>
                </div></template>
            </ServerTable>
            <p v-else class="notice" role="status">Belum ada gudang stok.</p>
        </div>

        <ConfirmDialog v-if="loading || history || error" title="HISTORY" size="xwide" info @cancel="close">
            <p v-if="loading" class="notice" role="status">Memuat history…</p>
            <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
            <template v-else-if="history">
                <h3 class="sg-h">HISTORY {{ history.gudang }}</h3>
                <h3 class="sg-h sg-item">{{ history.barang }}</h3>
                <p v-if="history.truncated" class="notice" role="status">Menampilkan 1000 history terbaru; unduh Excel untuk seluruhnya.</p>
                <div class="table-wrap sg-scroll"><table class="sg-tbl" aria-label="History kartu stok">
                    <thead><tr><th>#</th><th class="c">Hist Date</th><th>Hist By</th><th>Dari Gudang</th><th>Ke Gudang</th><th class="r">Qty</th><th class="r">Stock Awal</th><th class="r">Stock Akhir</th><th>No Trans</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr v-if="!history.rows.length"><td colspan="10">Tidak ada data history</td></tr>
                        <tr v-for="(h, n) in history.rows" :key="h.id"><td>{{ n + 1 }}</td><td class="c">{{ stamp(h.tanggal) }}</td><td>{{ h.oleh }}</td><td>{{ h.dari }}</td><td>{{ h.ke }}</td>
                            <td class="r">{{ num(h.qty) }}</td><td class="r">{{ num(h.awal) }}</td><td class="r">{{ num(h.akhir) }}</td><td>{{ h.no_trans }}</td><td>{{ h.ket }}</td></tr>
                    </tbody>
                </table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.sg-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.sg-f { flex: 0 1 240px; display: flex; gap: 6px; align-items: center; } .sg-f select, .sg-f input { margin: 0; width: 100%; }
.sg-date { flex-basis: 220px; } .sg-clear { margin: 0; min-height: 0; padding: 6px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; cursor: pointer; }
.sg-search { margin-left: auto; } .sg-search input { width: 260px; max-width: 100%; margin: 0; }
.sg-excel { background: #2e7d32; border-color: #2e7d32; color: #fff; } .sg-excel:hover { background: #256528; border-color: #256528; }
.sg-actions { display: flex; gap: 6px; }
.sg-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.sg-ic:hover, .sg-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.sg-h { margin: 0; font-size: 16px; color: var(--navy); } .sg-item { color: #c85b0e; margin-bottom: 10px; }
.sg-scroll { max-height: 500px; overflow: auto; }
.sg-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.sg-tbl th, .sg-tbl td { padding: 6px 9px; border: 1px solid var(--line); text-align: left; } .sg-tbl th { background: var(--navy-50); position: sticky; top: 0; }
.sg-tbl .r { text-align: right; } .sg-tbl .c { text-align: center; }
</style>
