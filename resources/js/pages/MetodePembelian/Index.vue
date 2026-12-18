<script setup lang="ts">
// Metode Pembelian (RE metode_pembelian pr_new): riwayat PR yang sudah dipilih metodenya (PO, Kasbon, Direct Payment) untuk PR Departemen, Stok, dan Asset.
// Tombol + Add membuka halaman pemilihan; ikon mata membuka modal detail PR. Pilihan final, jadi tidak ada aksi ubah atau hapus.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import DocList from '../../components/DocList.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Item = { nama: string; qty: string };
type Detail = { jenis: string; jenis_label: string; no_pr: string; tgl_pr: string; departemen: string | null; pembuat: string | null; created_date: string; tgl_dibutuhkan: string | null;
    metode: string | null; metode_label: string | null; metode_date: string | null; metode_oleh: string | null; items: Item[]; documents: { name: string; href: string }[] };
defineProps<{ canAdd: boolean; kategori: { value: string; label: string }[] }>();
const filterKategori = ref('');
const keyword = ref('');
const detail = ref<Detail | null>(null);
const loadError = ref('');
const columns = ['#', 'No PR', 'Tgl PR', 'Departemen / Kategori', 'Category', 'Metode Pembelian', 'By', 'Date', 'Detail'].map(title => ({ title, orderable: false }));
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
const jenisText = (j: string) => ({ departemen: 'Departemen', stok: 'Stok', asset: 'Asset' } as Record<string, string>)[j] ?? j;

async function open(jenis: string, id: number) {
    loadError.value = '';
    try {
        const res = await fetch(appUrl(`/metode-pembelian/${jenis}/${id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        detail.value = (await res.json()) as Detail;
    } catch { loadError.value = 'Detail PR gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
</script>

<template>
    <Head title="Metode Pembelian" /><AppLayout title="Metode Pembelian" full-width>
        <PageHead title="Metode Pembelian" description="Pembelian Non-Material & Jasa"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/metode-pembelian/create')">+ Add</Link></PageHead>
        <p class="notice">PR yang sudah disetujui dipilihkan cara pembeliannya: PO, Kasbon, atau Direct Payment. Daftar ini memuat PR yang metodenya sudah dipilih; pilihan bersifat final dan tidak dapat diubah dari menu ini.</p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="batch-card">
            <div class="mp-bar">
                <label class="mp-field"><span>Category</span>
                    <select v-model="filterKategori" aria-label="Filter category"><option value="">All Category</option><option v-for="k in kategori" :key="k.value" :value="k.value">{{ k.label }}</option></select></label>
                <label class="mp-field"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PR, departemen, pembuat…" aria-label="Cari" /></label>
            </div>
            <ServerTable :url="appUrl('/metode-pembelian/data')" label="Metode Pembelian" :keyword="keyword" :filters="{ kategori: filterKategori }" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pr }}</b></span></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_pr) }}</template>
                <template #cell-3="{ row }"><span class="mp-up">{{ row.departemen || '—' }}</span></template>
                <template #cell-4="{ row }"><MetodeChip kind="jenis" :value="row.jenis" :label="jenisText(row.jenis)" /></template>
                <template #cell-5="{ row }"><MetodeChip v-if="row.metode" kind="metode" :value="row.metode" :label="row.metode_label" /></template>
                <template #cell-6="{ row }">{{ row.metode_oleh || '—' }}</template>
                <template #cell-7="{ row }">{{ stamp(row.metode_date) }}</template>
                <template #cell-8="{ row }"><button type="button" class="mp-ic" title="Detail" :aria-label="`Detail PR ${row.no_pr}`" @click="open(row.jenis, row.id)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></button></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="detail" :title="`DETAIL — PR ${detail.no_pr}`" size="wide" info @cancel="detail = null">
            <div class="mp-head">
                <MetodeChip kind="jenis" :value="detail.jenis" :label="detail.jenis_label" />
                <MetodeChip v-if="detail.metode" kind="metode" :value="detail.metode" :label="detail.metode_label ?? ''" />
                <small v-if="detail.metode">Dipilih {{ stamp(detail.metode_date) }} oleh {{ detail.metode_oleh || '—' }}</small>
                <small v-else>Belum dipilih metodenya</small>
            </div>
            <div class="mp-facts">
                <div><span>Departemen / Kategori</span><b class="mp-up">{{ detail.departemen || '—' }}</b></div>
                <div><span>Tanggal PR</span><b>{{ tanggal(detail.tgl_pr) }}</b></div>
                <div><span>Request By</span><b>{{ detail.pembuat || '—' }}</b></div>
                <div><span>Dibutuhkan</span><b>{{ tanggal(detail.tgl_dibutuhkan) }}</b></div>
            </div>
            <div class="mp-wrap"><table class="mp-table">
                <thead><tr><th class="c">#</th><th>Nama Barang</th><th class="r">Qty</th><th>Tgl Dibutuhkan</th></tr></thead>
                <tbody>
                    <tr v-if="!detail.items.length"><td colspan="4" class="empty">Tidak ada barang.</td></tr>
                    <tr v-for="(i, n) in detail.items" :key="n"><td class="c">{{ n + 1 }}</td><td>{{ i.nama }}</td><td class="r">{{ i.qty }}</td><td>{{ tanggal(detail.tgl_dibutuhkan) }}</td></tr>
                </tbody>
            </table></div>
            <div v-if="detail.documents.length" class="mp-docs"><span>Dokumen ({{ detail.documents.length }})</span><DocList :documents="detail.documents" :max="5" /></div>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.mp-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.mp-field { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.mp-field select { min-width: 200px; margin: 0; }
.mp-field input { width: 320px; max-width: 100%; margin: 0; }
.mp-up { text-transform: uppercase; }
.mp-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.mp-ic:hover, .mp-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.mp-head { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
.mp-head small { color: var(--ink-70); }
.mp-facts { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
.mp-facts > div { display: grid; gap: 2px; align-content: start; padding: 10px 14px; background: var(--navy-50); border-radius: 8px; }
.mp-facts span { font-size: 12px; color: var(--ink-70); }
.mp-facts b { font-size: 13px; overflow-wrap: anywhere; }
.mp-wrap { overflow-x: auto; }
.mp-table { width: 100%; border-collapse: collapse; }
.mp-table th { padding: 8px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.mp-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; text-transform: uppercase; }
.mp-table td:last-child { text-transform: none; }
.mp-table .c { text-align: center; width: 48px; } .mp-table .r { text-align: right; width: 90px; }
.mp-table .empty { text-align: center; color: var(--ink-70); text-transform: none; }
.mp-docs { display: grid; gap: 6px; margin: 14px 0 0; font-size: 13px; }
.mp-docs > span { font-weight: 600; }
@media (max-width: 860px) { .mp-facts { grid-template-columns: 1fr 1fr; } }
</style>
