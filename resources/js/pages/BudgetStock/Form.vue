<script setup lang="ts">
// Form Budget Stock satu gudang (BR-BR-04..08): tab per kategori, Kebutuhan 1 Bulan per barang. Harga acuan dari master dan dibaca ulang server saat simpan;
// subtotal dan grand total di layar hanya tampilan.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
type Item = { id: number; kode: string; nama: string; spec: string | null; satuan: string; aktif: boolean; harga: string; qty: string };
type Category = { id: number; nama: string; items: Item[]; subtotal: string };
const props = defineProps<{ warehouse: { id: number; nm_gudang: string; code_budget: string | null; rev: number | null; last_update: string | null }; categories: Category[]; grand: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ items: Object.fromEntries(props.categories.flatMap(c => c.items.map(i => [i.id, i.qty]))) as Record<number, string> });
const active = ref(props.categories[0]?.id ?? 0);
const num = (v: string) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const line = (i: Item) => Math.round(num(form.items[i.id]) * Number(i.harga) * 100) / 100;
const sub = (c: Category) => c.items.reduce((s, i) => s + line(i), 0);
const grand = computed(() => props.categories.reduce((s, c) => s + sub(c), 0));
const current = computed(() => props.categories.find(c => c.id === active.value));
const stamp = props.warehouse.last_update ? new Date(props.warehouse.last_update.replace(' ', 'T')).toLocaleString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : 'Belum pernah disimpan';
const save = () => confirmation.form(form, 'put', `/budget-stock/${props.warehouse.id}`, { title: 'Simpan seluruh Budget Stock?', text: 'Semua kebutuhan gudang ini diganti dengan isian di layar. Barang berkebutuhan kosong atau 0 tidak disimpan.', confirmLabel: 'Simpan' });
</script>

<template>
    <Head :title="`Budget Stock ${warehouse.nm_gudang}`" /><AppLayout title="Budget Stock" full-width>
        <PageHead :title="`Kelola Budget Stock — ${warehouse.nm_gudang.toUpperCase()}`">
            <a class="btn btn-outline" :href="appUrl(`/budget-stock/${warehouse.id}/excel`)">Download Excel</a>
            <Link class="btn btn-ghost" :href="appUrl('/budget-stock')">← Kembali</Link>
        </PageHead>
        <form class="stack bs" @submit.prevent="save">
            <section class="panel bs-info">
                <div><span class="bs-l">Warehouse / Gudang</span><b>{{ warehouse.nm_gudang.toUpperCase() }}</b></div>
                <div><span class="bs-l">Kode Budget</span><b class="code">{{ warehouse.code_budget || 'Dibuat saat simpan pertama' }}</b></div>
                <div><span class="bs-l">Terakhir Diperbarui</span><b>{{ stamp }}</b></div>
                <div class="bs-grand"><span class="bs-l">Grand Total Budget Stock</span><b>{{ money(grand) }}</b></div>
            </section>
            <section class="panel">
                <div class="bs-tabs" role="tablist"><button v-for="c in categories" :key="c.id" type="button" role="tab" :aria-selected="active === c.id" :class="{ on: active === c.id }" @click="active = c.id">{{ c.nama }} <span class="badge">{{ money(sub(c)) }}</span></button></div>
                <p v-if="!categories.length" class="muted">Belum ada kategori stok. Tambahkan di Stock Category.</p>
                <template v-if="current">
                    <h2 class="bs-h">Daftar Barang: {{ current.nama }} ({{ current.items.length }} item)</h2>
                    <p v-if="!current.items.length" class="muted">Belum ada barang di kategori ini.</p>
                    <div v-else class="bs-wrap"><table class="bs-table">
                        <thead><tr><th>#</th><th>Kode Stok</th><th>Nama Barang</th><th>Spesifikasi</th><th>Satuan</th><th class="r">Price Reference</th><th>Kebutuhan 1 Bulan</th><th class="r">Total Price</th></tr></thead>
                        <tbody><tr v-for="(i, n) in current.items" :key="i.id">
                            <td class="c">{{ n + 1 }}</td><td><span class="code">{{ i.kode }}</span></td><td><b>{{ i.nama }}</b><small v-if="!i.aktif" class="muted"> nonaktif</small></td><td>{{ i.spec || '—' }}</td>
                            <td><span class="badge">{{ i.satuan }}</span></td><td class="r">{{ money(i.harga) }}</td>
                            <td><input v-model="form.items[i.id]" type="number" min="0" step="0.01" placeholder="0" :aria-label="`Kebutuhan 1 bulan ${i.nama}`" /></td>
                            <td class="r"><b>{{ money(line(i)) }}</b></td>
                        </tr></tbody>
                        <tfoot><tr><td colspan="7" class="r">SUBTOTAL KATEGORI {{ current.nama }}:</td><td class="r"><b>{{ money(sub(current)) }}</b></td></tr></tfoot>
                    </table></div>
                </template>
                <p class="bs-total">TOTAL KESELURUHAN BUDGET STOCK (SEMUA KATEGORI): <b>{{ money(grand) }}</b></p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="form-actions"><button type="submit" class="btn btn-primary primary" :disabled="confirming || form.processing">Simpan Seluruh Budget Stock</button><Link class="btn btn-outline" :href="appUrl('/budget-stock')">Kembali ke Daftar</Link></div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.bs { gap: 14px; margin-top: 14px; }
.bs > .panel { margin-top: 0; }
.bs-info { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.bs-info > div { display: grid; gap: 4px; }
.bs-l { font-size: 12px; font-weight: 600; color: var(--ink-70); }
.bs-grand b { color: #17623A; font-size: 18px; }
.bs-tabs { display: flex; flex-wrap: wrap; gap: 6px; border-bottom: 2px solid var(--navy); margin-bottom: 14px; }
.bs-tabs button { padding: 8px 14px; border: 1px solid var(--line); border-bottom: 0; border-radius: 8px 8px 0 0; background: #F6F8FB; font-weight: 600; cursor: pointer; }
.bs-tabs button.on { background: var(--navy); color: #fff; }
.bs-h { margin: 0 0 10px; font-size: 14px; color: var(--navy); }
.bs-wrap { overflow-x: auto; }
.bs-table { width: 100%; min-width: 900px; border-collapse: collapse; }
.bs-table th { padding: 9px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.bs-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.bs-table td.c { text-align: center; } .bs-table .r { text-align: right; white-space: nowrap; }
.bs-table td input { width: 120px; margin: 0; text-align: right; }
.bs-table tfoot td { background: var(--navy-50); font-weight: 600; }
.bs-total { margin: 14px 0 0; padding: 10px 14px; background: var(--navy-50); border-radius: 6px; text-align: right; }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
@media (max-width: 860px) { .bs-info { grid-template-columns: 1fr; } }
</style>
