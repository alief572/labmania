<script setup lang="ts">
import { appUrl } from '../../../composables/appUrl';
import { onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';

type Log = { id: number; no_doc: string; processed_date: string; action: 'approved' | 'rejected'; price_ref_new: string; price_ref_high_new: string; rejected_reason: string | null;
    id_stock: string | null; stock_name: string | null; spec: string | null; nm_category: string | null; pengaju: string | null; approver: string | null };
defineProps<{ categories: { id: number; nama: string }[]; items: { id: number; label: string }[] }>();
const label = 'History Harga Barang Stok';
const category = ref(0);
const item = ref(0);
const rows = ref<Log[]>([]);
const loading = ref(false);
const error = ref('');
const rupiah = (v: string) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
async function load() {
    loading.value = true; error.value = '';
    try {
        const res = await fetch(appUrl(`/master/price-sup/history/data?category=${category.value}&item=${item.value}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error();
        rows.value = await res.json();
    } catch { error.value = 'Gagal memuat data riwayat.'; } finally { loading.value = false; }
}
onMounted(load);
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><Link class="button" :href="appUrl('/master/price-sup')">Kembali ke Daftar</Link></PageHead>
        <form class="filters" @submit.prevent="load">
            <label>Kategori<select v-model.number="category"><option :value="0">Semua Kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama.toUpperCase() }}</option></select></label>
            <label class="grow">Barang<select v-model.number="item"><option :value="0">Semua Barang</option><option v-for="i in items" :key="i.id" :value="i.id">{{ i.label }}</option></select></label>
            <button type="submit" class="primary" :disabled="loading">Filter</button>
        </form>
        <p v-if="error" class="notice" role="alert">{{ error }}</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Waktu Proses</th><th>No. Dokumen</th><th>Barang</th><th>Kategori</th><th>Harga Baru</th><th>Status</th><th>Info</th></tr></thead>
                <tbody>
                    <tr v-if="!rows.length"><td colspan="8">{{ loading ? 'Memuat…' : 'Tidak ada data riwayat harga yang ditemukan.' }}</td></tr>
                    <tr v-for="(r, i) in rows" :key="r.id">
                        <td>{{ i + 1 }}</td>
                        <td>{{ r.processed_date }}</td>
                        <td class="code">{{ r.no_doc }}</td>
                        <td><strong>{{ ((r.id_stock ? r.id_stock + ' - ' : '') + (r.stock_name || '-')).toUpperCase() }}</strong><small v-if="r.spec" class="ph-spec">{{ r.spec }}</small></td>
                        <td>{{ r.nm_category ? r.nm_category.toUpperCase() : '-' }}</td>
                        <td>Low: Rp {{ rupiah(r.price_ref_new) }}<br />High: Rp {{ rupiah(r.price_ref_high_new) }}</td>
                        <td><span :class="['badge', r.action === 'approved' ? 'st-disetujui' : 'st-ditolak']">{{ r.action === 'approved' ? 'Approved' : 'Rejected' }}</span></td>
                        <td>Pengaju: {{ r.pengaju || '-' }}<br /><template v-if="r.action === 'approved'">Approver: {{ r.approver || '-' }}</template><template v-else>Alasan: {{ r.rejected_reason || '-' }}</template></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>

<style scoped>
.ph-spec { display: block; color: var(--ink-50); }
</style>
