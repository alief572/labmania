<script setup lang="ts">
import { appUrl } from '../../../composables/appUrl';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';
import FormField from '../../../components/FormField.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { id: number; id_category: number | null; id_stock: string | null; stock_name: string | null; trade_name: string | null; brand: string | null; spec: string | null; id_unit_gudang: number | null; konversi: string; id_unit: number | null; min_order: string; status: string; no_coa: string | null; nm_coa: string | null };
type Unit = { id: number; code: string; nama: string };
const props = defineProps<{
    mode: 'create' | 'edit' | 'view'; row: Row | null; categories: { id: number; nama: string }[]; packing: Unit[]; units: Unit[]; can: { add: boolean; manage: boolean; delete: boolean };
}>();
// Reaktif: Inertia bisa memakai ulang komponen ini antar mode (tambah/ubah/lihat) tanpa memasang ulang.
const readonly = computed(() => props.mode === 'view');
const title = computed(() => ({ create: 'Tambah Barang Stok', edit: 'Edit Barang Stok', view: 'Detail Barang Stok' })[props.mode]);
const r = props.row;
const form = useForm({
    id_category: (r?.id_category ?? 0) as number, id_stock: r?.id_stock ?? '', stock_name: r?.stock_name ?? '', trade_name: r?.trade_name ?? '', brand: r?.brand ?? '', spec: r?.spec ?? '',
    id_unit_gudang: (r?.id_unit_gudang ?? 0) as number, konversi: r?.konversi ?? '1', id_unit: (r?.id_unit ?? 0) as number, min_order: r?.min_order ?? '0',
    status: r?.status ?? '1', no_coa: r?.no_coa ?? '',
});

// Pilihan COA dicari ke server (maksimal 20 hasil). Bila koneksi GL gagal, field dinonaktifkan dan COA lama dipertahankan (tidak dikirim).
const coaQuery = ref('');
const coaOptions = ref<{ no_perkiraan: string; label: string }[]>([]);
const coaError = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
function searchCoa() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        try {
            const res = await fetch(appUrl(`/master/stock-master/coa?q=${encodeURIComponent(coaQuery.value)}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const body = await res.json();
            coaError.value = body.error ?? '';
            coaOptions.value = body.data ?? [];
        } catch { coaError.value = 'COA tidak dapat dimuat. Coba lagi.'; }
    }, 250);
}
const coaLabel = computed(() => (form.no_coa ? `${form.no_coa}${props.row?.nm_coa && props.row.no_coa === form.no_coa ? ' - ' + props.row.nm_coa : ''}` : 'Belum dipilih'));
const pickCoa = (code: string) => { form.no_coa = code; coaOptions.value = []; coaQuery.value = ''; };
const err = (k: string) => (form.errors as Record<string, string>)[k];
// Kotak "Rasio Konversi" (mockup) mengikuti isian, bukan nilai server saja (F-SM-11).
const unitCode = (list: Unit[], id: number) => list.find((u) => u.id === id)?.code;
const ratio = computed(() => {
    const n = Number(String(form.konversi).replace(/,/g, '')) || 1;
    return { pack: unitCode(props.packing, form.id_unit_gudang) ?? 'Satuan Packing', qty: n.toLocaleString('id-ID', { maximumFractionDigits: 2 }), unit: unitCode(props.units, form.id_unit) ?? 'Satuan Terkecil' };
});

function save() {
    const url = props.mode === 'edit' ? `/master/stock-master/${r?.id}` : '/master/stock-master';
    return confirmation.form(form, props.mode === 'edit' ? 'put' : 'post', url, { title: 'Konfirmasi Simpan', text: 'Pastikan data barang stok sudah benar.' }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="title" />
    <AppLayout :title="title" full-width>
        <PageHead :title="title">
            <Link class="button" :href="appUrl('/master/stock-master')">Kembali ke Daftar</Link>
            <Link v-if="readonly && can.manage && row" class="button primary" :href="appUrl(`/master/stock-master/${row.id}/edit`)">Edit barang ini</Link>
        </PageHead>
        <form class="stock-form" @submit.prevent="!readonly && save()">
            <fieldset :disabled="readonly || confirming">
                <section class="panel">
                    <h2>Informasi Utama Barang</h2>
                    <div class="form-grid sm-grid-2">
                        <FormField id="sm-cat" label="Kategori Stok" :error="err('id_category')" v-slot="{ describedBy, invalid }">
                            <select id="sm-cat" v-model.number="form.id_category" required :aria-invalid="invalid" :aria-describedby="describedBy">
                                <option :value="0">— Pilih Kategori —</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama }}</option>
                            </select>
                        </FormField>
                        <FormField id="sm-name" label="Nama Stok (Stock Name)" :error="err('stock_name')" v-slot="{ describedBy, invalid }">
                            <input id="sm-name" v-model="form.stock_name" maxlength="100" required :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="sm-code" label="Item Code / Kode Barang" :error="err('id_stock')" v-slot="{ describedBy, invalid }">
                            <input id="sm-code" v-model="form.id_stock" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="sm-trade" label="Trade Name / Nama Dagang" hint="Disimpan huruf besar" :error="err('trade_name')" v-slot="{ describedBy, invalid }">
                            <input id="sm-trade" v-model="form.trade_name" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                    </div>
                </section>

                <section class="panel">
                    <h2>Spesifikasi &amp; Identitas Merk</h2>
                    <div class="form-grid sm-grid-2">
                        <FormField id="sm-brand" label="Brand / Merk" hint="Disimpan huruf kecil" :error="err('brand')" v-slot="{ describedBy, invalid }">
                            <input id="sm-brand" v-model="form.brand" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="sm-spec" label="Spesifikasi Detail" hint="Disimpan huruf kecil" :error="err('spec')" v-slot="{ describedBy, invalid }">
                            <textarea id="sm-spec" v-model="form.spec" rows="3" maxlength="255" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                    </div>
                </section>

                <section class="panel">
                    <h2>Satuan &amp; Konversi Kemasan</h2>
                    <div class="form-grid sm-grid-3">
                        <FormField id="sm-pack" label="Satuan Packing (Gudang)" :error="err('id_unit_gudang')" v-slot="{ describedBy, invalid }">
                            <select id="sm-pack" v-model.number="form.id_unit_gudang" :aria-invalid="invalid" :aria-describedby="describedBy">
                                <option :value="0">— Pilih Satuan Packing —</option><option v-for="u in packing" :key="u.id" :value="u.id">{{ u.code }} - {{ u.nama }}</option>
                            </select>
                        </FormField>
                        <FormField id="sm-conv" label="Nilai Konversi" hint="Kosong dianggap 1" :error="err('konversi')" v-slot="{ describedBy, invalid }">
                            <input id="sm-conv" v-model="form.konversi" inputmode="decimal" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="sm-unit" label="Unit Measurement (Satuan Terkecil)" :error="err('id_unit')" v-slot="{ describedBy, invalid }">
                            <select id="sm-unit" v-model.number="form.id_unit" :aria-invalid="invalid" :aria-describedby="describedBy">
                                <option :value="0">— Pilih Satuan Terkecil —</option><option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} - {{ u.nama }}</option>
                            </select>
                        </FormField>
                    </div>
                    <p class="sm-ratio">Rasio Konversi: <strong>1 {{ ratio.pack }}</strong> setara dengan <code>{{ ratio.qty }}</code> <strong>{{ ratio.unit }}</strong></p>
                    <p v-if="!packing.length || !units.length" class="sm-hint">Pilihan satuan kosong? Isi dulu Master Unit dan Master Unit Packing.</p>
                </section>

                <section class="panel">
                    <h2>Ketentuan Akuntansi &amp; Pengadaan</h2>
                    <div class="form-grid sm-grid-2">
                        <FormField id="sm-min" label="Minimum Order Qty" :error="err('min_order')" v-slot="{ describedBy, invalid }">
                            <input id="sm-min" v-model="form.min_order" inputmode="decimal" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <div>
                            <FormField id="sm-coa" label="Chart of Account (COA)" :hint="`Terpilih: ${coaLabel}`" :error="err('no_coa') || coaError" v-slot="{ describedBy, invalid }">
                                <input v-if="!readonly" id="sm-coa" v-model="coaQuery" type="search" placeholder="Cari nomor atau nama COA…" :aria-invalid="invalid" :aria-describedby="describedBy" @input="searchCoa" @focus="searchCoa" />
                                <input v-else id="sm-coa" :value="coaLabel" readonly />
                            </FormField>
                            <ul v-if="coaOptions.length" class="sm-coa-options">
                                <li v-for="o in coaOptions" :key="o.no_perkiraan"><button type="button" @click="pickCoa(o.no_perkiraan)">{{ o.label }}</button></li>
                            </ul>
                            <button v-if="!readonly && form.no_coa" type="button" @click="pickCoa('')">Kosongkan COA</button>
                        </div>
                    </div>
                </section>

                <section v-if="mode !== 'create'" class="panel">
                    <h2>Status Operasional</h2>
                    <div class="form-grid sm-grid-2">
                        <FormField id="sm-status" label="Status Aktif Master" :error="err('status')" v-slot="{ describedBy, invalid }">
                            <select id="sm-status" v-model="form.status" :aria-invalid="invalid" :aria-describedby="describedBy"><option value="1">Aktif</option><option value="0">Non-Aktif</option></select>
                        </FormField>
                    </div>
                </section>
            </fieldset>
            <div v-if="!readonly" class="form-actions sm-actions">
                <Link class="button" :href="appUrl('/master/stock-master')">Batal</Link>
                <button type="submit" class="primary" :disabled="confirming || form.processing">Simpan data barang</button>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.stock-form > fieldset { margin: 0; padding: 0; border: 0; }
.stock-form .panel:first-child { margin-top: 0; }
.stock-form .panel > h2 { margin: 0 0 16px; }
.sm-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.sm-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.stock-form :deep(.field) { margin: 0; }
.stock-form :deep(input), .stock-form :deep(select), .stock-form :deep(textarea) { width: 100%; }
.sm-ratio { margin: 16px 0 0; padding: 12px 16px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--navy-50); color: var(--ink); }
.sm-ratio code { font-weight: 700; }
.sm-hint { margin: 8px 0 0; font-size: 12.5px; color: var(--ink-50); }
.sm-coa-options { margin: 6px 0 0; padding: 4px; list-style: none; border: 1px solid var(--line); border-radius: var(--radius); background: white; max-height: 220px; overflow-y: auto; }
.sm-coa-options button { display: block; width: 100%; padding: 8px 10px; border: 0; background: none; text-align: left; cursor: pointer; }
.sm-coa-options button:hover, .sm-coa-options button:focus-visible { background: var(--navy-50); }
.sm-actions { display: flex; justify-content: flex-end; gap: 12px; }
@media (max-width: 760px) {
    .sm-grid-2, .sm-grid-3 { grid-template-columns: minmax(0, 1fr); }
}
</style>
