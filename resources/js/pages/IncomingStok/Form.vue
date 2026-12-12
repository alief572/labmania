<script setup lang="ts">
// Form Incoming Stok (RE incoming_stok request + cash_items): pilih sumber (Kasbon atau Pembelian Cash), dokumen, gudang stok, PIC, lalu isi Qty Diterima per barang.
// Qty dibatasi ke Qty Outstanding di layar; server menghitung ulang sisa, barang, dan harga dari dokumen sumber.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Doc = { id: number; no_dokumen: string; no_pr: string; tanggal: string | null };
type Line = { id: number; id_material: number; kode: string; nama: string; unit: string | null; qty: string; qty_in: string; sisa: string; harga: string; konversi: string };
const props = defineProps<{ sumber: Record<string, string>; warehouses: { id: number; nama: string }[]; today: string; minDate: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ sumber: '', id_dokumen: null as number | null, tanggal: props.today, id_gudang: '' as number | '', pic: '', note: '', items: [] as { id: number; qty: string; keterangan: string }[] });
const docs = ref<Doc[]>([]);
const lines = ref<Line[]>([]);
const loading = ref(false);
const loadError = ref('');

async function load(url: string) {
    loading.value = true; loadError.value = '';
    try {
        const res = await fetch(appUrl(url), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('Data tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        return (await res.json()).data;
    } catch (e) { loadError.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; return []; } finally { loading.value = false; }
}
async function pickSumber() {
    form.id_dokumen = null; form.items = []; docs.value = []; lines.value = [];
    if (form.sumber) docs.value = await load(`/incoming-stok/sumber/${form.sumber}`);
}
async function pickDoc(d: Doc) {
    form.id_dokumen = d.id; form.items = []; lines.value = await load(`/incoming-stok/sumber/${form.sumber}/${d.id}`);
    form.items = lines.value.map(l => ({ id: l.id, qty: '', keterangan: '' }));
}
const outstanding = (l: Line) => l.sisa;
function clamp(i: number) {
    const raw = form.items[i].qty.replace(/[^\d.]/g, '');
    const [a, b = ''] = raw.split('.');
    let v = raw.includes('.') ? `${a}.${b.slice(0, 4)}` : a;
    if (v !== '' && Number(v) > Number(lines.value[i].sisa)) v = lines.value[i].sisa;
    form.items[i].qty = v;
}
const filled = computed(() => form.items.filter(i => i.qty !== '' && Number(i.qty) > 0).length);
const selectedDoc = computed(() => docs.value.find(d => d.id === form.id_dokumen) ?? null);

function submit() {
    if (!form.sumber) return void (form.setError('sumber', 'Supplier / Sumber belum dipilih.'));
    if (!form.id_dokumen) return void (form.setError('id_dokumen', 'Nomor Dokumen belum dipilih.'));
    if (!filled.value) return void (form.setError('items', 'Isi Qty Diterima minimal pada satu barang.'));
    return confirmation.form(form, 'post', '/incoming-stok', { title: 'Anda yakin?', text: 'Stok gudang langsung bertambah dan data tidak dapat diproses ulang atau diubah.', confirmLabel: 'Ya, proses' }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Add Incoming Stok" /><AppLayout title="Add Incoming Stok" full-width>
        <PageHead title="Gudang Stok / Add Incoming" />
        <form class="batch-card is-form" novalidate @submit.prevent="submit">
            <div class="is-row">
                <div class="is-lbl">Supplier / Sumber <span class="req">*</span></div>
                <div class="is-fld">
                    <select v-model="form.sumber" aria-label="Supplier / Sumber" @change="pickSumber"><option value="">- Select Supplier / Sumber -</option><option v-for="(label, key) in sumber" :key="key" :value="key">{{ label }}</option></select>
                    <small v-if="form.errors.sumber" class="field-error" role="alert">{{ form.errors.sumber }}</small></div>
            </div>
            <div class="is-row">
                <div class="is-lbl">Nomor Dokumen <span class="req">*</span></div>
                <div class="is-fld">
                    <p v-if="loading" class="is-hint" role="status">Memuat…</p>
                    <p v-else-if="loadError" class="is-hint" role="alert">{{ loadError }}</p>
                    <div class="table-wrap" role="radiogroup" aria-label="Nomor Dokumen"><table class="is-tbl" aria-label="Daftar dokumen">
                        <thead><tr><th class="c">Nomor Dokumen</th><th class="c">No. PR</th><th class="c">Action</th></tr></thead>
                        <tbody>
                            <tr v-if="!docs.length"><td colspan="3" class="is-hint">{{ form.sumber ? `Tidak ada dokumen ${sumber[form.sumber]} yang menunggu penerimaan barang.` : 'Pilih Supplier / Sumber terlebih dahulu.' }}</td></tr>
                            <tr v-for="d in docs" :key="d.id" :class="{ on: d.id === form.id_dokumen }">
                                <td>{{ d.no_dokumen }}</td><td>{{ d.no_pr }}</td>
                                <td class="c"><input type="radio" name="doc" class="is-radio" :checked="d.id === form.id_dokumen" :aria-label="`Pilih ${d.no_dokumen}`" @change="pickDoc(d)" /></td></tr>
                        </tbody>
                    </table></div>
                    <small v-if="form.errors.id_dokumen" class="field-error" role="alert">{{ form.errors.id_dokumen }}</small></div>
                <div class="is-lbl">Date Transaksi</div>
                <div class="is-fld"><input v-model="form.tanggal" type="date" readonly aria-label="Date Transaksi" /><small v-if="form.errors.tanggal" class="field-error" role="alert">{{ form.errors.tanggal }}</small></div>
            </div>
            <div class="is-row">
                <div class="is-lbl">Warehouse <span class="req">*</span></div>
                <div class="is-fld">
                    <select v-model="form.id_gudang" aria-label="Warehouse"><option value="">Select Warehouse</option><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.nama }}</option></select>
                    <small v-if="form.errors.id_gudang" class="field-error" role="alert">{{ form.errors.id_gudang }}</small></div>
                <div class="is-lbl">PIC <span class="req">*</span></div>
                <div class="is-fld"><input v-model="form.pic" maxlength="100" aria-label="PIC" :aria-invalid="!!form.errors.pic" /><small v-if="form.errors.pic" class="field-error" role="alert">{{ form.errors.pic }}</small></div>
            </div>
            <div class="is-row">
                <div class="is-lbl">Keterangan</div>
                <div class="is-fld"><textarea v-model="form.note" rows="3" maxlength="1000" aria-label="Keterangan" /><small v-if="form.errors.note" class="field-error" role="alert">{{ form.errors.note }}</small></div>
            </div>
            <hr class="is-hr" />
            <h3 class="is-h">Daftar Incoming<template v-if="selectedDoc"> — {{ selectedDoc.no_dokumen }}</template></h3>
            <div v-if="!selectedDoc" class="table-wrap"><table class="is-tbl" aria-label="Daftar incoming">
                <thead><tr><th class="c">#</th><th class="c">ID</th><th class="c">Kode Barang</th><th class="c">Nama Barang</th><th class="c">Qty Dokumen</th><th class="c">Unit</th><th class="c">Qty IN</th><th class="c">Qty Outstanding</th><th class="c">Qty Diterima</th><th class="c">Keterangan</th></tr></thead>
                <tbody><tr><td colspan="10" class="is-hint">Empty data incoming.</td></tr></tbody>
            </table></div>
            <template v-else>
                <div class="table-wrap"><table class="is-tbl" aria-label="Daftar incoming">
                    <thead><tr><th class="c">#</th><th class="c">ID</th><th class="c">Kode Barang</th><th class="c">Nama Barang</th><th class="c">Qty Dokumen</th><th class="c">Unit</th><th class="c">Qty IN</th><th class="c">Qty Outstanding</th><th class="c">Qty Diterima</th><th class="c">Keterangan</th></tr></thead>
                    <tbody><tr v-for="(l, i) in lines" :key="l.id">
                        <td>{{ i + 1 }}</td><td>{{ l.id_material }}</td><td>{{ l.kode }}</td><td>{{ l.nama }}</td><td class="r">{{ l.qty }}</td><td>{{ l.unit || '—' }}</td><td class="r">{{ l.qty_in }}</td><td class="r">{{ outstanding(l) }}</td>
                        <td class="r"><input v-model="form.items[i].qty" class="is-qty" inputmode="decimal" :aria-label="`Qty diterima ${l.nama}`" placeholder="0" @input="clamp(i)" /></td>
                        <td><input v-model="form.items[i].keterangan" maxlength="255" :aria-label="`Keterangan ${l.nama}`" /></td></tr></tbody>
                </table></div>
                <small v-if="form.errors.items" class="field-error" role="alert">{{ form.errors.items }}</small>
            </template>

            <div class="is-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming" :aria-busy="form.processing || confirming">Process</button>
                <Link class="btn btn-outline" :href="appUrl('/incoming-stok')">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.is-form { padding: 20px 24px; display: grid; gap: 14px; }
.is-row { display: grid; grid-template-columns: 170px minmax(0, 1fr) 170px minmax(0, 1fr); gap: 8px 16px; align-items: start; }
.is-row > :nth-child(2):last-child { grid-column: 2 / -1; }
.is-lbl { font-weight: 700; font-size: 13px; padding-top: 10px; } .req { color: #9C2636; }
.is-fld { display: grid; gap: 4px; min-width: 0; } .is-fld select, .is-fld input, .is-fld textarea { margin: 0; width: 100%; }
.is-fld input[readonly] { background: #F1F3F6; }
.is-hr { border: 0; border-top: 1px solid var(--line); margin: 4px 0; }
.is-h { margin: 0; font-size: 16px; color: var(--navy); }
.is-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.is-tbl th, .is-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: middle; }
.is-tbl th { background: var(--navy); color: #fff; font-size: 12px; text-transform: uppercase; }
.is-tbl .r { text-align: right; } .is-tbl .c { text-align: center; } .is-tbl tr.on { background: var(--navy-50); }
.is-hint { color: var(--ink-70); font-size: 13px; margin: 0; }
.is-radio { width: 18px; height: 18px; min-height: 0; margin: 0; }
.is-qty { width: 110px; margin: 0; text-align: right; }
.is-foot { display: flex; gap: 8px; padding-top: 6px; }
@media (max-width: 900px) { .is-row { grid-template-columns: 1fr; } .is-row > :nth-child(2):last-child { grid-column: auto; } .is-lbl { padding-top: 0; } }
</style>
