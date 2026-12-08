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
const readonly = props.mode === 'view';
const title = { create: 'Tambah Barang Stok', edit: 'Edit Barang Stok', view: 'Detail Barang Stok' }[props.mode];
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
        <form @submit.prevent="!readonly && save()" class="stock-form">
            <fieldset :disabled="readonly || confirming">
                <legend>Informasi Utama Barang</legend>
                <FormField id="sm-cat" label="Kategori Stok" :error="err('id_category')" v-slot="{ describedBy, invalid }">
                    <select id="sm-cat" v-model.number="form.id_category" required :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option :value="0">— Pilih Kategori —</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama }}</option>
                    </select>
                </FormField>
                <FormField id="sm-name" label="Nama Stok" :error="err('stock_name')" v-slot="{ describedBy, invalid }">
                    <input id="sm-name" v-model="form.stock_name" maxlength="100" required :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="sm-code" label="Item Code" :error="err('id_stock')" v-slot="{ describedBy, invalid }">
                    <input id="sm-code" v-model="form.id_stock" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="sm-trade" label="Trade Name" hint="Disimpan huruf besar" :error="err('trade_name')" v-slot="{ describedBy, invalid }">
                    <input id="sm-trade" v-model="form.trade_name" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
            </fieldset>
            <fieldset :disabled="readonly || confirming">
                <legend>Spesifikasi &amp; Identitas Merk</legend>
                <FormField id="sm-brand" label="Brand" hint="Disimpan huruf kecil" :error="err('brand')" v-slot="{ describedBy, invalid }">
                    <input id="sm-brand" v-model="form.brand" maxlength="100" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="sm-spec" label="Spesifikasi Detail" hint="Disimpan huruf kecil" :error="err('spec')" v-slot="{ describedBy, invalid }">
                    <textarea id="sm-spec" v-model="form.spec" rows="3" maxlength="255" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
            </fieldset>
            <fieldset :disabled="readonly || confirming">
                <legend>Satuan &amp; Konversi Kemasan</legend>
                <FormField id="sm-pack" label="Satuan Packing" :error="err('id_unit_gudang')" v-slot="{ describedBy, invalid }">
                    <select id="sm-pack" v-model.number="form.id_unit_gudang" :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option :value="0">— Tidak dipilih —</option><option v-for="u in packing" :key="u.id" :value="u.id">{{ u.code }} - {{ u.nama }}</option>
                    </select>
                </FormField>
                <FormField id="sm-conv" label="Nilai Konversi" hint="1 satuan packing = berapa satuan terkecil. Kosong dianggap 1." :error="err('konversi')" v-slot="{ describedBy, invalid }">
                    <input id="sm-conv" v-model="form.konversi" inputmode="decimal" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="sm-unit" label="Satuan Terkecil" :error="err('id_unit')" v-slot="{ describedBy, invalid }">
                    <select id="sm-unit" v-model.number="form.id_unit" :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option :value="0">— Tidak dipilih —</option><option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} - {{ u.nama }}</option>
                    </select>
                </FormField>
                <FormField id="sm-min" label="Minimum Order" :error="err('min_order')" v-slot="{ describedBy, invalid }">
                    <input id="sm-min" v-model="form.min_order" inputmode="decimal" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
            </fieldset>
            <fieldset :disabled="readonly || confirming">
                <legend>COA &amp; Status</legend>
                <p class="notice" v-if="coaError" role="alert">{{ coaError }}</p>
                <FormField id="sm-coa" label="COA" :hint="`Terpilih: ${coaLabel}`" :error="err('no_coa')" v-slot="{ describedBy, invalid }">
                    <input id="sm-coa" v-model="coaQuery" type="search" placeholder="Cari nomor atau nama COA…" :disabled="readonly" :aria-invalid="invalid" :aria-describedby="describedBy" @input="searchCoa" />
                </FormField>
                <ul v-if="coaOptions.length" class="coa-options">
                    <li v-for="o in coaOptions" :key="o.no_perkiraan"><button type="button" @click="pickCoa(o.no_perkiraan)">{{ o.label }}</button></li>
                </ul>
                <button v-if="!readonly && form.no_coa" type="button" @click="pickCoa('')">Kosongkan COA</button>
                <FormField v-if="mode !== 'create'" id="sm-status" label="Status" :error="err('status')" v-slot="{ describedBy, invalid }">
                    <select id="sm-status" v-model="form.status" :aria-invalid="invalid" :aria-describedby="describedBy"><option value="1">Aktif</option><option value="0">Nonaktif</option></select>
                </FormField>
            </fieldset>
            <div v-if="!readonly" class="actions">
                <Link class="button" :href="appUrl('/master/stock-master')">Batal</Link>
                <button type="submit" class="primary" :disabled="confirming || form.processing">Simpan</button>
            </div>
        </form>
    </AppLayout>
</template>
