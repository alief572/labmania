<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ActionMenu from '../../components/ActionMenu.vue';
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FormField from '../../components/FormField.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Coa = { no: string; label: string };
type Row = { id: number; jenis: string; keterangan: string | null; coa: Coa[] };
const props = defineProps<{ rows: Row[]; jenis: string[]; coaError: string | null; can: { add: boolean; manage: boolean; delete: boolean } }>();
const label = 'Master COA Expense';
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ jenis_pengeluaran: '', keterangan: '', coa: [] as string[] });
const picked = ref<Coa[]>([]);
const freeJenis = computed(() => props.jenis.filter((j) => !props.rows.some((r) => r.jenis === j) || editing.value?.jenis === j));

function open(row: Row | null) {
    // Isi eksplisit, bukan form.reset(): setelah simpan sukses Inertia menjadikan isian terakhir sebagai default.
    form.clearErrors();
    editing.value = row; adding.value = !row;
    form.jenis_pengeluaran = row?.jenis ?? ''; form.keterangan = row?.keterangan ?? '';
    picked.value = row ? row.coa.map((c) => ({ ...c })) : [];
    query.value = ''; options.value = []; searchError.value = '';
}
function close() { editing.value = null; adding.value = false; }

// Pencarian COA ke server (maksimal 20 hasil); pilihan ditampilkan sebagai chip.
const query = ref('');
const options = ref<Coa[]>([]);
const searchError = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
function search() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        try {
            const res = await fetch(appUrl(`/master/coa-expense/coa?q=${encodeURIComponent(query.value)}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const body = await res.json();
            searchError.value = body.error ?? '';
            options.value = (body.data ?? []).filter((o: Coa) => !picked.value.some((p) => p.no === o.no));
        } catch { searchError.value = 'COA tidak dapat dimuat. Coba lagi.'; }
    }, 250);
}
function pick(o: Coa) { picked.value.push(o); options.value = options.value.filter((x) => x.no !== o.no); }
function unpick(no: string) { picked.value = picked.value.filter((p) => p.no !== no); }

function save() {
    form.coa = picked.value.map((p) => p.no);
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/coa-expense/${editing.value.id}` : '/master/coa-expense',
        { title: 'Simpan pengaturan COA?', text: 'COA ini akan menjadi pilihan di modul ' + (form.jenis_pengeluaran || 'terkait') + '.' }, { preserveScroll: true, onSuccess: close });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/coa-expense/${row.id}`, {}, {
    title: `Hapus COA ${row.jenis}?`, text: `Modul ${row.jenis} tidak akan punya pilihan COA sampai diatur lagi.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true });
const err = (k: string) => (form.errors as Record<string, string>)[k];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><button v-if="can.add && freeJenis.length" type="button" class="primary" @click="open(null)" :disabled="confirming">+ Tambah</button></PageHead>
        <p class="notice">Daftar COA yang boleh dipilih per jenis pengeluaran. Satu baris per jenis; PR Departemen memakai baris <strong>PR Department</strong>.</p>
        <p v-if="coaError" class="notice" role="alert">{{ coaError }}</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No</th><th>Jenis Pengeluaran</th><th>Keterangan</th><th>COA</th><th v-if="can.manage || can.delete">Aksi</th></tr></thead>
                <tbody>
                    <tr v-if="!rows.length"><td :colspan="can.manage || can.delete ? 5 : 4">Belum ada pengaturan COA.</td></tr>
                    <tr v-for="(r, i) in rows" :key="r.id">
                        <td>{{ i + 1 }}</td>
                        <td><strong>{{ r.jenis }}</strong></td>
                        <td>{{ r.keterangan }}</td>
                        <td><ul class="ce-chips"><li v-for="c in r.coa" :key="c.no">{{ c.label }}</li></ul></td>
                        <td v-if="can.manage || can.delete">
                            <ActionMenu>
                                <button v-if="can.manage" type="button" @click="open(r)" :disabled="confirming">Edit</button>
                                <button v-if="can.delete" type="button" @click="remove(r)" :disabled="confirming">Hapus</button>
                            </ActionMenu>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ConfirmDialog v-if="adding || editing" :title="editing ? `Edit COA ${editing.jenis}` : 'Tambah Pengaturan COA'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <FormField id="cejenis" label="Jenis Pengeluaran" :error="err('jenis_pengeluaran')" v-slot="{ describedBy, invalid }">
                <select id="cejenis" v-model="form.jenis_pengeluaran" required :aria-invalid="invalid" :aria-describedby="describedBy">
                    <option value="">— Pilih Jenis —</option><option v-for="j in freeJenis" :key="j" :value="j">{{ j }}</option>
                </select>
            </FormField>
            <FormField id="cecoa" label="COA" hint="Cari nomor atau nama COA, lalu klik untuk menambahkan" :error="err('coa') || searchError" v-slot="{ describedBy, invalid }">
                <input id="cecoa" v-model="query" type="search" placeholder="Cari COA…" :required="!picked.length" :aria-invalid="invalid" :aria-describedby="describedBy" @input="search" @focus="search" />
            </FormField>
            <ul v-if="options.length" class="ce-options">
                <li v-for="o in options" :key="o.no"><button type="button" @click="pick(o)">{{ o.label }}</button></li>
            </ul>
            <ul v-if="picked.length" class="ce-chips ce-picked">
                <li v-for="p in picked" :key="p.no">{{ p.label }} <button type="button" :aria-label="`Hapus ${p.no}`" @click="unpick(p.no)">×</button></li>
            </ul>
            <FormField id="ceket" label="Keterangan" :error="err('keterangan')" v-slot="{ describedBy, invalid }">
                <textarea id="ceket" v-model="form.keterangan" rows="3" maxlength="255" required :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ce-chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
.ce-chips li { padding: 3px 10px; border: 1px solid var(--line); border-radius: 999px; background: var(--navy-50); font-size: 12.5px; }
.ce-picked { margin: 8px 0 16px; }
.ce-picked button { margin-left: 4px; padding: 0 4px; border: 0; background: none; cursor: pointer; font-weight: 700; }
.ce-options { margin: 4px 0 8px; padding: 4px; list-style: none; border: 1px solid var(--line); border-radius: var(--radius); background: white; max-height: 200px; overflow-y: auto; }
.ce-options button { display: block; width: 100%; padding: 7px 10px; border: 0; background: none; text-align: left; cursor: pointer; }
.ce-options button:hover, .ce-options button:focus-visible { background: var(--navy-50); }
</style>
