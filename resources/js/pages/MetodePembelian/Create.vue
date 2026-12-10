<script setup lang="ts">
// Add Group PR (RE metode_pembelian add_rfq): pilih Metode Pembelian dan Category, centang PR yang menunggu, lalu Create. Semua PR tercentang mendapat metode yang sama dalam satu
// proses atomik; pilihan final. Validasi memblokir pengiriman (di Sendigs dialog konfirmasi tetap muncul walau validasi gagal).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import DocList from '../../components/DocList.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Cand = { jenis: string; id: number; key: string; no_pr: string; tgl_pr: string; departemen: string | null; pembuat: string | null; created_date: string; tgl_dibutuhkan: string | null;
    items: { nama: string; qty: string }[]; documents: { name: string; href: string }[] };
const props = defineProps<{ metode: { value: string; label: string }[]; kategori: { value: string; label: string }[]; limit: number }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ metode: '', picks: [] as string[] });
const category = ref('');
const rows = ref<Cand[]>([]);
const loading = ref(false);
const loadError = ref('');
const selected = ref<string[]>([]);
const keyword = ref('');
const size = ref(10);
const page = ref(1);
const error = ref('');
let controller: AbortController | undefined;

const filtered = computed(() => {
    const t = keyword.value.trim().toLowerCase();
    return t ? rows.value.filter(r => `${r.no_pr} ${r.departemen ?? ''} ${r.pembuat ?? ''} ${r.items.map(i => i.nama).join(' ')}`.toLowerCase().includes(t)) : rows.value;
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / size.value)));
const shown = computed(() => filtered.value.slice((page.value - 1) * size.value, page.value * size.value));
const allShown = computed(() => shown.value.length > 0 && shown.value.every(r => selected.value.includes(r.key)));
watch([keyword, size], () => { page.value = 1; });

async function load() {
    controller?.abort();
    selected.value = []; rows.value = []; page.value = 1; loadError.value = ''; error.value = '';
    if (!category.value) return;
    controller = new AbortController();
    loading.value = true;
    try {
        const res = await fetch(`${appUrl('/metode-pembelian/candidates')}?kategori=${encodeURIComponent(category.value)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
        if (!res.ok) throw new Error(String(res.status));
        rows.value = (await res.json()).data as Cand[];
    } catch (e) {
        if ((e as Error).name !== 'AbortError') loadError.value = 'Daftar PR gagal dimuat. Muat ulang halaman lalu coba lagi.';
    } finally { loading.value = false; }
}
const toggle = (key: string) => { selected.value = selected.value.includes(key) ? selected.value.filter(k => k !== key) : [...selected.value, key]; error.value = ''; };
function toggleAll() {
    const keys = shown.value.map(r => r.key);
    selected.value = allShown.value ? selected.value.filter(k => !keys.includes(k)) : [...new Set([...selected.value, ...keys])];
    error.value = '';
}
const jenisText = (j: string) => ({ departemen: 'Departemen', stok: 'Stok', asset: 'Asset' } as Record<string, string>)[j] ?? j;
const metodeLabel = computed(() => props.metode.find(m => m.value === form.metode)?.label ?? '');

// Urutan dan pesan sama dengan server (tiga langkah Sendigs: metode, category, minimal satu PR).
function check(): string {
    if (!form.metode) return 'Metode Pembelian wajib dipilih.';
    if (!category.value) return 'Category wajib dipilih.';
    if (!selected.value.length) return 'Centang minimal satu PR.';
    return '';
}
function create() {
    error.value = check();
    if (error.value) return;
    form.picks = [...selected.value];
    return confirmation.form(form, 'post', '/metode-pembelian', { title: `Pilih metode ${metodeLabel.value} untuk ${selected.value.length} PR?`,
        text: 'Pilihan bersifat final dan tidak dapat diubah dari menu ini.', confirmLabel: 'Ya, proses' }, { preserveScroll: true });
}
const serverErrors = (): string[] => ['metode', 'picks'].map(k => (form.errors as Record<string, string>)[k]).filter(Boolean);
</script>

<template>
    <Head title="Add Group PR" /><AppLayout title="Metode Pembelian" full-width>
        <PageHead title="Add Group PR"><Link class="btn btn-outline" :href="appUrl('/metode-pembelian')">Back</Link></PageHead>
        <p class="notice">Pilih metode dan category, centang PR yang menunggu pemilihan metode, lalu klik Create. Hanya PR yang sudah disetujui, belum ditutup, dan belum punya metode yang tampil.</p>
        <form class="batch-card mp-form" @submit.prevent="create">
            <div class="mp-top">
                <label class="fld"><span>Metode Pembelian <i aria-hidden="true">*</i></span>
                    <select v-model="form.metode" required aria-required="true" @change="error = ''"><option value="">Select Type</option><option v-for="m in metode" :key="m.value" :value="m.value">{{ m.label }}</option></select></label>
                <label class="fld"><span>Category <i aria-hidden="true">*</i></span>
                    <select v-model="category" required aria-required="true" @change="load"><option value="">Select Category</option><option v-for="k in kategori" :key="k.value" :value="k.value">{{ k.label }}</option></select></label>
                <div class="mp-actions"><Link class="btn btn-outline" :href="appUrl('/metode-pembelian')">Back</Link>
                    <button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Create<span v-if="selected.length" class="mp-count">{{ selected.length }}</span></button></div>
            </div>
            <p v-if="error" class="error mp-err" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors()" :key="m" class="error mp-err" role="alert">{{ m }}</p>
            <p v-if="loadError" class="error mp-err" role="alert">{{ loadError }}</p>

            <div class="mp-bar">
                <label class="mp-search"><span>Live Search :</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PR, barang, departemen, pembuat…" aria-label="Cari PR" :disabled="!category" /></label>
                <label class="mp-size"><span>Records Per Page</span><select v-model.number="size"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
            </div>
            <div class="mp-wrap"><table class="mp-table">
                <thead><tr>
                    <th class="c"><input type="checkbox" :checked="allShown" :disabled="!shown.length" aria-label="Pilih semua PR di halaman ini" @change="toggleAll" /></th>
                    <th>No PR</th><th>Tanggal PR</th><th>Material Name</th><th>Category</th><th>Dibutuhkan</th><th>Request By</th><th>Request Date</th><th>Document</th></tr></thead>
                <tbody>
                    <tr v-if="loading"><td colspan="9" class="empty">Memuat data…</td></tr>
                    <tr v-else-if="!category"><td colspan="9" class="empty">Pilih Category untuk menampilkan PR yang menunggu.</td></tr>
                    <tr v-else-if="!shown.length"><td colspan="9" class="empty">{{ rows.length ? 'Tidak ada PR yang cocok.' : 'Tidak ada PR yang menunggu pemilihan metode.' }}</td></tr>
                    <tr v-for="r in shown" :key="r.key" :class="{ on: selected.includes(r.key) }">
                        <td class="c"><input type="checkbox" :checked="selected.includes(r.key)" :aria-label="`Pilih PR ${r.no_pr}`" @change="toggle(r.key)" /></td>
                        <td class="nopr"><span class="code"><b>{{ r.no_pr }}</b></span></td>
                        <td>{{ tanggal(r.tgl_pr) }}</td>
                        <td><ul class="mp-items"><li v-for="(i, n) in r.items" :key="n">{{ i.nama }} × <b>{{ i.qty }}</b></li></ul></td>
                        <td><MetodeChip kind="jenis" :value="r.jenis" :label="jenisText(r.jenis)" /><small v-if="r.departemen" class="sub">{{ r.departemen }}</small></td>
                        <td>{{ tanggal(r.tgl_dibutuhkan) }}</td>
                        <td>{{ r.pembuat || '—' }}</td>
                        <td>{{ tanggal(r.created_date) }}</td>
                        <td class="doc"><DocList :documents="r.documents" /></td>
                    </tr>
                </tbody>
            </table></div>
            <div class="mp-foot">
                <span>Menampilkan {{ filtered.length ? (page - 1) * size + 1 : 0 }}–{{ Math.min(page * size, filtered.length) }} dari {{ filtered.length }} data<template v-if="rows.length >= limit"> (dibatasi {{ limit }} PR terbaru)</template></span>
                <span class="mp-pager"><button type="button" :disabled="page <= 1" @click="page--">Sebelumnya</button><b>{{ page }} / {{ pages }}</b><button type="button" :disabled="page >= pages" @click="page++">Berikutnya</button></span>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.mp-top { display: grid; grid-template-columns: minmax(200px, 280px) minmax(200px, 280px) 1fr; gap: 16px; align-items: end; padding: 16px; border-bottom: 1px solid var(--line); }
.fld { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld select { margin: 0; width: 100%; }
.mp-actions { display: flex; justify-content: flex-end; gap: 8px; }
.mp-count { margin-left: 8px; min-width: 22px; padding: 1px 7px; border-radius: 999px; background: rgba(255, 255, 255, .28); font-size: 12px; }
.mp-err { margin: 10px 16px 0; }
.mp-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; }
.mp-search, .mp-size { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.mp-search input { width: 320px; max-width: 100%; margin: 0; }
.mp-size select { width: 76px; margin: 0; }
.mp-wrap { overflow-x: auto; }
.mp-table { width: 100%; min-width: 980px; border-collapse: collapse; }
.mp-table th { padding: 10px 12px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.mp-table td { padding: 10px 12px; border-bottom: 1px solid var(--line); vertical-align: top; overflow-wrap: anywhere; }
.mp-table .c { text-align: center; width: 52px; }
.mp-table td.nopr { white-space: nowrap; }
.mp-table td.doc { min-width: 220px; max-width: 300px; overflow-wrap: normal; }
.mp-table .empty { padding: 28px; text-align: center; color: var(--ink-70); }
.mp-table tr.on td { background: var(--navy-50); }
.mp-table .sub { display: block; margin-top: 3px; font-size: 11px; color: var(--ink-70); text-transform: uppercase; }
.mp-items { margin: 0; padding: 0; list-style: none; font-size: 13px; text-transform: uppercase; }
.mp-items li { padding: 1px 0; }
.mp-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 16px; font-size: 13px; color: var(--ink-70); }
.mp-pager { display: inline-flex; align-items: center; gap: 10px; }
.mp-pager button { padding: 6px 12px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-weight: 600; cursor: pointer; }
.mp-pager button:disabled { opacity: .5; cursor: not-allowed; }
@media (max-width: 900px) { .mp-top { grid-template-columns: 1fr; } .mp-actions { justify-content: flex-start; } }
</style>
