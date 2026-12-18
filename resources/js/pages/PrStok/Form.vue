<script setup lang="ts">
// Tambah / Edit PR Stok: layar "Re-Order Point Stok" (BR-PRS-05 – BR-PRS-11). Pilih kategori, isi Propose per barang, lalu buat PR.
// Beda dari Sendigs: isian hidup di layar (tidak ditulis ke master barang); Update Otomatis dan Clear bekerja di layar; server menghitung ulang semuanya.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
type Row = { id: number; kode: string; nama: string; spec: string | null; coa: string | null; kebutuhan: string; stok: string; max: string; default: string; satuan: string; packing: string; konversi: string; harga: string; aktif: boolean; qty: string; note: string };
const props = defineProps<{ categories: { id: number; nama: string }[]; pr: { id: number; no_pr: string; id_category: number; tgl_dibutuhkan: string; tingkat_pr: 'normal' | 'urgent' } | null; saved: { id_barang: number; qty: string; note: string | null }[]; defaultDate: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const editing = computed(() => props.pr !== null);
const form = useForm({ id_category: props.pr?.id_category ?? 0, tingkat_pr: props.pr?.tingkat_pr ?? 'normal', tgl_dibutuhkan: String(props.pr?.tgl_dibutuhkan ?? props.defaultDate).slice(0, 10), items: [] as { id_barang: number; qty: string; note: string }[] });
const rows = ref<Row[]>([]);
const loading = ref(false);
const loadError = ref('');
const warn = ref('');
const num = (v: string | number) => Number(String(v).replace(/,/g, '')) || 0;
const fmt = (n: number) => n.toLocaleString('id-ID', { maximumFractionDigits: 2 });

async function load() {
    rows.value = []; loadError.value = ''; warn.value = '';
    if (!form.id_category) return;
    loading.value = true;
    try {
        const include = props.saved.map(s => `include[]=${s.id_barang}`).join('&');
        const res = await fetch(appUrl(`/pr-stok/reorder/${form.id_category}${include ? `?${include}` : ''}`), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const data = (await res.json()).items as Omit<Row, 'qty' | 'note'>[];
        const keep = new Map(props.saved.map(s => [s.id_barang, s]));
        rows.value = data.map(r => ({ ...r, qty: editing.value ? (keep.get(r.id)?.qty ?? '') : r.default === '0' ? '' : r.default, note: keep.get(r.id)?.note ?? '' }));
    } catch { loadError.value = 'Data barang kategori ini gagal dimuat. Muat ulang halaman atau coba lagi.'; } finally { loading.value = false; }
}
onMounted(() => { if (form.id_category) load(); });

const auto = () => { rows.value.forEach(r => { r.qty = r.default === '0' ? '' : r.default; }); warn.value = ''; };
const clear = () => { rows.value.forEach(r => { r.qty = ''; }); warn.value = ''; };
function cap(r: Row) {
    if (num(r.qty) > Number(r.max)) { warn.value = `Propose ${r.nama} tidak boleh lebih dari Max Stock (${r.max}).`; r.qty = r.max === '0' ? '' : r.max; } else warn.value = '';
}
const pack = (r: Row) => (num(r.konversi) > 0 ? num(r.qty) / num(r.konversi) : 0);
const line = (r: Row) => Math.round(num(r.qty) * num(r.harga) * 100) / 100;
const pengajuan = computed(() => rows.value.reduce((s, r) => s + line(r), 0));
const budget = computed(() => rows.value.filter(r => r.aktif).reduce((s, r) => s + Math.round(num(r.kebutuhan) * num(r.harga) * 100) / 100, 0));
const filled = computed(() => rows.value.filter(r => num(r.qty) > 0).length);
const categoryName = computed(() => props.categories.find(c => c.id === form.id_category)?.nama ?? '');

function save() {
    if (!form.id_category) { warn.value = 'Pilih kategori terlebih dahulu.'; return; }
    if (!filled.value) { warn.value = 'Isi propose minimal 1 barang sebelum membuat PR.'; return; }
    form.items = rows.value.filter(r => num(r.qty) > 0).map(r => ({ id_barang: r.id, qty: String(num(r.qty)), note: r.note }));
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/pr-stok/${props.pr!.id}` : '/pr-stok',
        { title: editing.value ? 'Simpan perubahan PR Stok?' : 'Buat PR Stok?', text: editing.value ? 'Approval dikosongkan dan PR kembali menunggu Management.' : `Membuat PR dari ${filled.value} barang kategori ${categoryName.value}.`, confirmLabel: editing.value ? 'Simpan' : 'Buat PR' });
}
</script>

<template>
    <Head :title="editing ? `Edit PR Stok ${pr!.no_pr}` : 'Tambah PR Stok'" /><AppLayout title="PR Stok" full-width>
        <PageHead :title="editing ? `Edit PR Stok ${pr!.no_pr}` : 'Re-Order Point Stok'">
            <button v-if="rows.length" type="button" class="btn btn-outline danger" @click="clear">Clear Propose Request</button>
            <button v-if="rows.length" type="button" class="btn btn-outline" @click="auto">Update Otomatis</button>
            <Link class="btn btn-ghost" :href="appUrl('/pr-stok')">← Back</Link>
        </PageHead>
        <form class="stack ps" @submit.prevent="save">
            <section class="panel">
                <div class="ps-head">
                    <label>Tingkat PR<select v-model="form.tingkat_pr"><option value="normal">Normal</option><option value="urgent">Urgent</option></select></label>
                    <label>Tanggal Dibutuhkan<input v-model="form.tgl_dibutuhkan" type="date" required /></label>
                    <label>Category<select v-model.number="form.id_category" :disabled="editing" @change="load"><option :value="0">Pilih kategori…</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama }}</option></select></label>
                    <div><span class="ps-l">Nilai Budget</span><div class="static">{{ money(budget) }}</div></div>
                    <div><span class="ps-l">Nilai Pengajuan</span><div class="static">{{ money(pengajuan) }}</div></div>
                </div>
                <p class="hint">Max Stock = 1,5 × kebutuhan 1 bulan (dari Budget Stock). Propose tidak boleh melebihi Max Stock; barang tanpa kebutuhan tidak bisa diajukan.</p>
            </section>
            <section class="panel">
                <p v-if="loading" class="muted">Memuat barang…</p>
                <p v-else-if="loadError" class="error" role="alert">{{ loadError }}</p>
                <p v-else-if="!form.id_category" class="muted">Pilih kategori untuk menampilkan barang.</p>
                <p v-else-if="!rows.length" class="muted">Tidak ada barang aktif di kategori ini.</p>
                <div v-else class="ps-wrap"><table class="ps-table">
                    <thead><tr><th>No</th><th>Nama Barang</th><th class="r">Kebutuhan 1 Bulan</th><th class="r">Stock</th><th class="r">Max Stock</th><th>Propose</th><th>Unit</th><th class="r">Pack</th><th>Keterangan</th><th class="r">Price Reference</th><th class="r">Total Price</th></tr></thead>
                    <tbody><tr v-for="(r, n) in rows" :key="r.id">
                        <td class="c">{{ n + 1 }}</td>
                        <td><b>{{ r.nama }}</b><small v-if="r.coa" class="sub">{{ r.coa }}</small><small v-if="!r.aktif" class="sub">nonaktif</small></td>
                        <td class="r">{{ r.kebutuhan }}</td><td class="r">{{ r.stok }}</td><td class="r">{{ r.max }}</td>
                        <td><input v-model="r.qty" type="number" min="0" step="0.01" :disabled="r.max === '0'" :title="r.max === '0' ? 'Tidak ada kebutuhan di Budget Stock' : ''" :aria-label="`Propose ${r.nama}`" @change="cap(r)" /></td>
                        <td>{{ r.satuan }}</td><td class="r">{{ fmt(pack(r)) }} {{ r.packing }}</td>
                        <td><input v-model="r.note" type="text" maxlength="255" :aria-label="`Keterangan ${r.nama}`" /></td>
                        <td class="r">{{ money(r.harga) }}</td><td class="r"><b>{{ money(line(r)) }}</b></td>
                    </tr></tbody>
                    <tfoot><tr><td colspan="10" class="r">Total Price Pengajuan</td><td class="r"><b>{{ money(pengajuan) }}</b></td></tr></tfoot>
                </table></div>
                <p v-if="warn" class="error" role="alert">{{ warn }}</p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="form-actions"><button type="submit" class="btn btn-primary primary" :disabled="confirming || form.processing || !rows.length">{{ editing ? 'Simpan Perubahan' : 'Purchase Request' }}</button><Link class="btn btn-outline" :href="appUrl('/pr-stok')">Back</Link></div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.ps { gap: 14px; margin-top: 14px; }
.ps > .panel { margin-top: 0; }
.ps-head { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 14px; align-items: end; }
.ps-head label { display: grid; gap: 4px; font-size: 13px; font-weight: 600; }
.ps-head select, .ps-head input { margin: 0; }
.ps-l { display: block; margin-bottom: 4px; font-size: 13px; font-weight: 600; }
.ps .static { margin: 0; }
.hint { margin: 10px 0 0; font-size: 12px; color: var(--ink-70); }
.ps-wrap { overflow-x: auto; }
.ps-table { width: 100%; min-width: 1100px; border-collapse: collapse; }
.ps-table th { padding: 9px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.ps-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.ps-table .r { text-align: right; } .ps-table .c { text-align: center; }
.ps-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; }
.ps-table td input { margin: 0; width: 100%; min-width: 90px; }
.ps-table tfoot td { background: var(--navy-50); font-weight: 600; }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
@media (max-width: 960px) { .ps-head { grid-template-columns: 1fr 1fr; } }
</style>
