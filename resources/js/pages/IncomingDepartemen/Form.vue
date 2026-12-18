<script setup lang="ts">
// Form Incoming Departemen (RE index + modal_incoming): Supplier atau NON-PO, PIC, Note, tanggal, satu dokumen, lalu Qty Diterima dan Catatan per barang, dan Upload Document.
// Qty dibatasi ke Qty Belum Dikirim di layar; server menghitung ulang sisa di bawah kunci.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import NumberInput from '../../components/NumberInput.vue';
import PageHead from '../../components/PageHead.vue';
import { angka } from '../../types/purchaseOrder';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';

type Doc = { id: number; tipe: string; no_dokumen: string; no_pr: string; keterangan: string };
type Line = { id: number; departemen: string; nama: string; spec: string; unit: string; qty: string; qty_in: string; sisa: string };
const props = defineProps<{ suppliers: { id: number; nama: string }[]; today: string; minDate: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
type Shape = { supplier: string; id_dokumen: number | null; tanggal: string; pic: string; note: string; items: { id: number; qty: string; keterangan: string }[]; berkas: File | null };
const form = useForm<Shape>({ supplier: '', id_dokumen: null, tanggal: props.today, pic: '', note: '', items: [], berkas: null });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const docs = ref<Doc[]>([]);
const lines = ref<Line[]>([]);
const loading = ref(false);
const loadError = ref('');
const fileError = ref('');
let request = 0;

// null = jawaban permintaan lama yang harus diabaikan agar pilihan baru tidak tertimpa.
async function load<T>(url: string): Promise<T[] | null> {
    const mine = ++request;
    loading.value = true; loadError.value = '';
    try {
        const res = await fetch(appUrl(url), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('Data tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        const data = (await res.json()).data as T[];
        return mine === request ? data : null;
    } catch (e) { if (mine !== request) return null; loadError.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; return []; } finally { if (mine === request) loading.value = false; }
}
async function pickSupplier() {
    request++; loading.value = false; loadError.value = '';
    form.id_dokumen = null; form.items = []; form.berkas = null; fileError.value = ''; docs.value = []; lines.value = [];
    if (!form.supplier) return;
    const data = await load<Doc>(`/incoming-departemen/sumber/${form.supplier}`);
    if (data) docs.value = data;
}
async function pickDoc(d: Doc) {
    form.id_dokumen = d.id; form.items = []; lines.value = [];
    const data = await load<Line>(`/incoming-departemen/sumber/${form.supplier}/${d.id}`);
    if (!data) return;
    // Gagal memuat: lepas pilihan agar dokumen yang sama bisa diklik ulang.
    if (loadError.value) form.id_dokumen = null;
    lines.value = data;
    form.items = data.map(l => ({ id: l.id, qty: '', keterangan: '' }));
}
// Nilai ketikan disimpan dulu baru dibatasi, supaya tampilan NumberInput selalu sama dengan yang dikirim.
async function setQty(i: number, v: string) {
    form.items[i].qty = v;
    if (v !== '' && Number(v) > Number(lines.value[i].sisa)) { await nextTick(); form.items[i].qty = lines.value[i].sisa; }
}
function pickFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileError.value = file && file.size > 5 * 1024 * 1024 ? 'Berkas maksimal 5 MB.' : '';
    form.berkas = fileError.value ? null : file;
}
const filled = computed(() => form.items.filter(i => Number(i.qty) > 0).length);
const selected = computed(() => docs.value.find(d => d.id === form.id_dokumen) ?? null);
function submit() {
    form.clearErrors();
    const fail = (k: string, m: string) => { form.setError(k as never, m); void nextTick(() => document.querySelector<HTMLElement>(`[name="${k}"]`)?.focus()); };
    if (!form.supplier) return fail('supplier', 'Supplier belum dipilih.');
    if (!form.pic.trim()) return fail('pic', 'PIC harus diisi.');
    if (!form.id_dokumen) return fail('id_dokumen', 'Pilih satu No. PO.');
    if (!filled.value) return fail('items', 'Isi Qty Diterima minimal pada satu barang.');
    if (fileError.value) return void nextTick(() => document.querySelector<HTMLElement>('[name="berkas"]')?.focus());
    form.items.forEach(i => { i.qty = i.qty.replace(/\.$/, ''); });
    return confirmation.form(form, 'post', '/incoming-departemen', { title: 'Anda yakin?', text: 'Penerimaan tidak dapat diubah atau diproses ulang.', confirmLabel: 'Ya, proses' }, { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <Head title="Add Incoming Departemen" /><AppLayout title="Add Incoming Departemen" full-width>
        <PageHead title="Incoming Departemen / Add Incoming" />
        <form class="batch-card id-form" novalidate @submit.prevent="submit">
            <div class="id-grid">
                <label><span>Supplier <b class="req">*</b></span>
                    <select v-model="form.supplier" name="supplier" @change="pickSupplier"><option value="">- Choose Supplier -</option><option value="non-po">NON-PO</option><option v-for="s in suppliers" :key="s.id" :value="String(s.id)">{{ s.nama }}</option></select>
                    <small v-if="err('supplier')" class="field-error" role="alert">{{ err('supplier') }}</small></label>
                <label><span>Date Transaksi</span><input v-model="form.tanggal" name="tanggal" type="date" :min="minDate" :max="today" /><small v-if="err('tanggal')" class="field-error" role="alert">{{ err('tanggal') }}</small></label>
                <label><span>PIC <b class="req">*</b></span><input v-model="form.pic" name="pic" maxlength="100" /><small v-if="err('pic')" class="field-error" role="alert">{{ err('pic') }}</small></label>
                <label><span>Note</span><textarea v-model="form.note" name="note" rows="2" maxlength="1000" /><small v-if="err('note')" class="field-error" role="alert">{{ err('note') }}</small></label>
            </div>

            <p v-if="loading" class="id-hint" role="status">Memuat…</p>
            <p v-if="loadError" class="id-hint" role="alert">{{ loadError }}</p>
            <div class="table-wrap" role="radiogroup" aria-label="Daftar PO"><table class="id-tbl" aria-label="Daftar PO">
                <thead><tr><th>No</th><th>Tipe PO</th><th>No. PO</th><th>No. PR</th><th>Keterangan</th><th class="c">Pilih</th></tr></thead>
                <tbody>
                    <tr v-if="!docs.length && !loading && !loadError"><td colspan="6" class="id-hint">{{ form.supplier ? 'Tidak ada dokumen yang menunggu penerimaan.' : 'Pilih Supplier terlebih dahulu.' }}</td></tr>
                    <tr v-for="(d, i) in docs" :key="d.id" :class="{ on: d.id === form.id_dokumen }">
                        <td>{{ i + 1 }}</td><td>{{ d.tipe }}</td><td>{{ d.no_dokumen }}</td><td>{{ d.no_pr }}</td><td>{{ d.keterangan || '—' }}</td>
                        <td class="c"><input type="radio" name="id_dokumen" class="id-radio" :checked="d.id === form.id_dokumen" :aria-label="`Pilih ${d.no_dokumen}`" @change="pickDoc(d)" /></td></tr>
                </tbody>
            </table></div>
            <small v-if="err('id_dokumen')" class="field-error" role="alert">{{ err('id_dokumen') }}</small>

            <template v-if="selected">
                <h3 class="id-h">INCOMING DEPARTEMEN — {{ selected.no_dokumen }}</h3>
                <div class="table-wrap"><table class="id-tbl" aria-label="Barang diterima">
                    <thead><tr><th>#</th><th>Departemen</th><th>Nama Barang/Jasa</th><th>Spec/ Requirement</th><th class="r">Qty PO</th><th class="r">Qty Belum Dikirim</th><th>Unit</th><th class="r">Qty Diterima</th><th>Catatan</th></tr></thead>
                    <tbody><tr v-for="(l, i) in lines" :key="l.id">
                        <td>{{ i + 1 }}</td><td>{{ l.departemen || '—' }}</td><td>{{ l.nama }}</td><td>{{ l.spec || '—' }}</td><td class="r">{{ angka(l.qty) }}</td><td class="r">{{ angka(l.sisa) }}</td><td>{{ l.unit || '—' }}</td>
                        <td class="r"><NumberInput :model-value="form.items[i]?.qty ?? ''" name="items" class="id-qty" placeholder="0" :aria-label="`Qty diterima ${l.nama}`" @update:model-value="setQty(i, $event)" /></td>
                        <td><input v-model="form.items[i].keterangan" maxlength="255" :aria-label="`Catatan ${l.nama}`" /></td></tr></tbody>
                </table></div>
                <small v-if="err('items')" class="field-error" role="alert">{{ err('items') }}</small>
                <label class="id-file"><span>Upload Document</span><input type="file" name="berkas" accept=".pdf,.jpg,.jpeg,.png" :aria-invalid="!!fileError" @change="pickFile" /><small class="id-hint">PDF/JPG/PNG, maksimal 5 MB.</small>
                    <small v-if="fileError || err('file')" class="field-error" role="alert">{{ fileError || err('file') }}</small></label>
            </template>

            <div class="id-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming || loading" :aria-busy="form.processing || confirming">Save</button>
                <Link class="btn btn-outline" :href="appUrl('/incoming-departemen')">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.id-form { padding: 20px 24px; display: grid; gap: 14px; }
.id-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; align-items: start; }
.id-grid label, .id-file { display: grid; gap: 4px; font-weight: 700; font-size: 13px; } .id-grid input, .id-grid select, .id-grid textarea { margin: 0; width: 100%; font-weight: 400; }
.req { color: #9C2636; } .id-hint { color: var(--ink-70); font-size: 12px; font-weight: 400; margin: 0; }
.id-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.id-tbl th, .id-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: middle; } .id-tbl th { background: var(--navy); color: #fff; font-size: 12px; }
.id-tbl .r { text-align: right; } .id-tbl .c { text-align: center; } .id-tbl tr.on { background: var(--navy-50); }
.id-tbl input { margin: 0; } .id-radio { width: 18px; height: 18px; min-height: 0; } .id-qty { width: 100px; text-align: right; }
.id-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); } .id-foot { display: flex; gap: 8px; }
@media (max-width: 900px) { .id-grid { grid-template-columns: 1fr; } }
</style>
