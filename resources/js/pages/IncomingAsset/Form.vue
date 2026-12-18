<script setup lang="ts">
// Form Incoming Asset (RE asset + modal_incoming_asset): Nomor PO, PIC, Department, Note, Cost Center, tanggal, lalu Qty, Status YES/NO, Catatan, dan Pemeriksa per barang.
// Qty dibatasi ke sisa di layar; server menghitung ulang di bawah kunci PO.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import NumberInput from '../../components/NumberInput.vue';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';

type Line = { id: number; id_dept: number | null; departemen: string; nama: string; qty: number; qty_in: number; sisa: number };
const props = defineProps<{ documents: { id: number; label: string }[]; departments: { id: number; nama: string }[]; today: string; minDate: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
type Item = { id: number; qty: string; diterima: 'Y' | 'N'; catatan: string; pemeriksa: string };
type Shape = { id_po: number | ''; tanggal: string; pic: string; id_dept: number | ''; cost_center: string; note: string; items: Item[]; berkas: File | null };
const form = useForm<Shape>({ id_po: '', tanggal: props.today, pic: '', id_dept: '', cost_center: '', note: '', items: [], berkas: null });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const lines = ref<Line[]>([]);
const loading = ref(false);
const loadError = ref('');
const fetched = ref(false);
const fileError = ref('');
let request = 0;

// Ambil baris PO. keep = pertahankan isian yang sudah diketik (dipakai saat menyegarkan sisa sesudah ditolak server).
async function fetchLines(keep = false) {
    const mine = ++request;
    loadError.value = ''; fetched.value = false; loading.value = true;
    try {
        const res = await fetch(appUrl(`/incoming-asset/sumber/${form.id_po}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => null);
        const data = res?.ok ? (await res.json().catch(() => null))?.data as Line[] | undefined : undefined;
        if (mine !== request) return;
        if (!data) { loadError.value = res && !res.ok ? 'Data tidak dapat dimuat. Muat ulang halaman lalu coba lagi.' : 'Koneksi terputus. Coba lagi.'; return; }
        const typed = new Map(keep ? form.items.map(i => [i.id, i]) : []);
        lines.value = data;
        form.items = data.map(l => {
            const old = typed.get(l.id);
            if (!old) return { id: l.id, qty: '', diterima: 'Y' as const, catatan: '', pemeriksa: '' };
            return { ...old, qty: Number(old.qty) > l.sisa ? String(l.sisa) : old.qty };
        });
        // Department terisi dari PR aset; tetap bisa diganti.
        if (!keep) form.id_dept = data.find(l => l.id_dept !== null)?.id_dept ?? '';
        fetched.value = true;
    } finally { if (mine === request) loading.value = false; }
}
function pickPo() {
    request++;
    form.items = []; lines.value = []; form.id_dept = ''; loadError.value = ''; fetched.value = false; loading.value = false; form.berkas = null; fileError.value = '';
    if (form.id_po) void fetchLines();
}
// Nilai ketikan disimpan dulu baru dibatasi, supaya tampilan NumberInput selalu sama dengan yang dikirim.
async function setQty(i: number, v: string) {
    form.items[i].qty = v;
    if (v !== '' && Number(v) > lines.value[i].sisa) { await nextTick(); form.items[i].qty = String(lines.value[i].sisa); }
}
function pickFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileError.value = file && file.size > 5 * 1024 * 1024 ? 'Berkas maksimal 5 MB.' : '';
    form.berkas = fileError.value ? null : file;
}
const filled = computed(() => form.items.filter(i => Number(i.qty) > 0).length);
function submit() {
    form.clearErrors();
    const fail = (k: string, m: string) => { form.setError(k as never, m); void nextTick(() => document.querySelector<HTMLElement>(`[name="${k}"]`)?.focus()); };
    if (!form.id_po) return fail('id_po', 'Nomor PO belum dipilih.');
    if (!form.pic.trim()) return fail('pic', 'PIC harus diisi.');
    if (!form.id_dept) return fail('id_dept', 'Department belum dipilih.');
    if (!filled.value) return fail('items', 'Isi Qty Diterima minimal pada satu barang.');
    if (fileError.value) return void nextTick(() => document.querySelector<HTMLElement>('[name="berkas"]')?.focus());
    return confirmation.form(form, 'post', '/incoming-asset', { title: 'Anda yakin?', text: 'Penerimaan tidak dapat diubah atau diproses ulang.', confirmLabel: 'Ya, proses' }, { preserveScroll: true, forceFormData: true, onError: errors => { if (errors.items) void fetchLines(true); } });
}
</script>

<template>
    <Head title="Add Incoming Asset" /><AppLayout title="Add Incoming Asset" full-width>
        <PageHead title="Incoming Asset / Add Incoming" />
        <form class="batch-card ia-form" novalidate @submit.prevent="submit">
            <div class="ia-grid">
                <label><span>Nomor PO <b class="req">*</b></span>
                    <select v-model="form.id_po" name="id_po" @change="pickPo"><option value="">- Choose PO -</option><option v-for="d in documents" :key="d.id" :value="d.id">{{ d.label }}</option></select>
                    <small v-if="err('id_po')" class="field-error" role="alert">{{ err('id_po') }}</small></label>
                <label><span>PIC <b class="req">*</b></span><input v-model="form.pic" name="pic" maxlength="100" /><small v-if="err('pic')" class="field-error" role="alert">{{ err('pic') }}</small></label>
                <label><span>Department <b class="req">*</b></span>
                    <select v-model="form.id_dept" name="id_dept"><option value="">- Choose Department -</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.nama }}</option></select>
                    <small v-if="err('id_dept')" class="field-error" role="alert">{{ err('id_dept') }}</small></label>
                <label><span>Note</span><textarea v-model="form.note" name="note" rows="2" maxlength="1000" /><small v-if="err('note')" class="field-error" role="alert">{{ err('note') }}</small></label>
                <label><span>Cost Center</span><input v-model="form.cost_center" name="cost_center" maxlength="100" /><small v-if="err('cost_center')" class="field-error" role="alert">{{ err('cost_center') }}</small></label>
                <label><span>Date Transaksi</span><input v-model="form.tanggal" name="tanggal" type="date" :min="minDate" :max="today" /><small v-if="err('tanggal')" class="field-error" role="alert">{{ err('tanggal') }}</small></label>
            </div>

            <p v-if="!documents.length" class="ia-hint">Tidak ada PO Asset yang menunggu penerimaan.</p>
            <p v-if="loading" class="ia-hint" role="status">Memuat…</p>
            <p v-if="loadError" class="ia-hint" role="alert">{{ loadError }} <button type="button" class="ia-retry" @click="fetchLines()">Coba lagi</button></p>
            <p v-else-if="fetched && !lines.length" class="ia-hint" role="status">PO ini tidak punya barang yang menunggu penerimaan.</p>
            <template v-if="lines.length">
                <h3 class="ia-h">INCOMING ASSETS</h3>
                <div class="table-wrap"><table class="ia-tbl" aria-label="Aset diterima">
                    <thead><tr><th>#</th><th>Departemen</th><th>Nama Barang/Jasa</th><th class="r">Qty PO</th><th class="r">Qty Belum Diterima</th><th class="r">Qty Diterima</th><th>Satuan</th><th>Status</th><th>Catatan</th><th>Pemeriksa</th></tr></thead>
                    <tbody><tr v-for="(l, i) in lines" :key="l.id">
                        <td>{{ i + 1 }}</td><td>{{ l.departemen || '—' }}</td><td>{{ l.nama }}</td><td class="r">{{ l.qty }}</td><td class="r">{{ l.sisa }}</td>
                        <td class="r"><NumberInput :model-value="form.items[i]?.qty ?? ''" :decimals="0" name="items" class="ia-qty" placeholder="0" :aria-label="`Qty diterima ${l.nama}`" @update:model-value="setQty(i, $event)" /></td>
                        <td>UNIT</td>
                        <td><select v-model="form.items[i].diterima" :aria-label="`Status ${l.nama}`"><option value="Y">YES</option><option value="N">NO</option></select></td>
                        <td><input v-model="form.items[i].catatan" maxlength="255" :aria-label="`Catatan ${l.nama}`" /></td>
                        <td><input v-model="form.items[i].pemeriksa" maxlength="100" :aria-label="`Pemeriksa ${l.nama}`" /></td></tr></tbody>
                </table></div>
                <p class="ia-hint">Status NO berarti barang tidak diterima: dicatat, tetapi qty-nya masih bisa diterima lagi.</p>
                <small v-if="err('items')" class="field-error" role="alert">{{ err('items') }}</small>
                <label class="ia-file"><span>Upload Document</span><input type="file" name="berkas" accept=".pdf,.jpg,.jpeg,.png" :aria-invalid="!!fileError" @change="pickFile" /><small class="ia-hint">PDF/JPG/PNG, maksimal 5 MB.</small>
                    <small v-if="fileError || err('file')" class="field-error" role="alert">{{ fileError || err('file') }}</small></label>
            </template>

            <div class="ia-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming || loading" :aria-busy="form.processing || confirming">Save</button>
                <Link class="btn btn-outline" :href="appUrl('/incoming-asset')">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.ia-form { padding: 20px 24px; display: grid; gap: 14px; }
.ia-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; align-items: start; }
.ia-grid label, .ia-file { display: grid; gap: 4px; font-weight: 700; font-size: 13px; } .ia-grid input, .ia-grid select, .ia-grid textarea { margin: 0; width: 100%; font-weight: 400; }
.req { color: #9C2636; } .ia-hint { color: var(--ink-70); font-size: 12px; font-weight: 400; margin: 0; }
.ia-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.ia-tbl th, .ia-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: middle; } .ia-tbl th { background: var(--navy); color: #fff; font-size: 12px; }
.ia-tbl .r { text-align: right; } .ia-tbl input, .ia-tbl select { margin: 0; min-width: 90px; } .ia-qty { width: 90px; text-align: right; }
.ia-retry { margin: 0 0 0 8px; min-height: 28px; padding: 0 10px; font-size: 12px; }
.ia-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); } .ia-foot { display: flex; gap: 8px; }
@media (max-width: 900px) { .ia-grid { grid-template-columns: 1fr; } }
</style>
