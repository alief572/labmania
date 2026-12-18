<script setup lang="ts">
// Kompilasi Budget Stock (BR-BR-11): matriks barang x gudang ber-budget; sel kosong "-".
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
defineProps<{ columns: { id: number; nama: string }[]; rows: { kategori: string; nama: string; spec: string | null; satuan: string; total: string; cells: string[] }[] }>();
</script>

<template>
    <Head title="Kompilasi Budget Stock" /><AppLayout title="Budget Stock" full-width>
        <PageHead title="Kompilasi Budget Stock"><Link class="btn btn-ghost" :href="appUrl('/budget-stock')">← Back</Link></PageHead>
        <section class="panel">
            <p v-if="!rows.length" class="muted">Belum ada gudang yang punya Budget Stock.</p>
            <div v-else class="kp-wrap"><table class="kp">
                <thead><tr><th>#</th><th>Kategori</th><th>Nama Barang</th><th>Spesifikasi</th><th class="r">Total</th><th>Unit</th><th v-for="c in columns" :key="c.id" class="r">{{ c.nama }}</th></tr></thead>
                <tbody><tr v-for="(r, n) in rows" :key="n"><td>{{ n + 1 }}</td><td>{{ r.kategori }}</td><td><b>{{ r.nama }}</b></td><td>{{ (r.spec || '').toUpperCase() || '—' }}</td><td class="r"><b>{{ r.total }}</b></td><td>{{ r.satuan }}</td><td v-for="(v, k) in r.cells" :key="k" class="r">{{ v }}</td></tr></tbody>
            </table></div>
        </section>
    </AppLayout>
</template>

<style scoped>
.kp-wrap { overflow-x: auto; }
.kp { width: 100%; border-collapse: collapse; }
.kp th { padding: 9px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.kp td { padding: 8px; border-bottom: 1px solid var(--line); }
.kp .r { text-align: right; }
</style>
