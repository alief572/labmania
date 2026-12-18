<script setup lang="ts">
// Master Departemen (PRD-FR-17), diperluas mengikuti modul departements Sendigs: kode otomatis, nama, divisi, deskripsi. Tanpa Company (satu entitas).
// Data master tidak dihapus; Nonaktifkan. Departemen nonaktif tidak muncul sebagai pilihan di form PR Departemen.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FormField from '../../components/FormField.vue';
import StatusBadge from '../../components/StatusBadge.vue';

type Row = { id: number; kode: string; nama: string; divisi: string | null; deskripsi: string | null; aktif: number };
const props = defineProps<{ filters: { q: string; status: string }; divisi: string[]; can: { add: boolean; manage: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const filter = ref({ ...props.filters });
const appliedFilters = ref({ ...props.filters });
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
watch(() => filter.value.status, () => { appliedFilters.value = { ...filter.value }; table.value?.reload(true); });

const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ nama: '', divisi: '', deskripsi: '' });
function open(row: Row | null) {
    form.reset(); form.clearErrors(); editing.value = row; adding.value = !row;
    if (row) { form.nama = row.nama; form.divisi = row.divisi ?? ''; form.deskripsi = row.deskripsi ?? ''; }
}
function close() { editing.value = null; adding.value = false; }
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/departemen/${editing.value.id}` : '/master/departemen', {
        title: `${editing.value ? 'Simpan perubahan' : 'Tambahkan'} ${form.nama || 'Departemen'}${editing.value ? ` (${editing.value.kode})` : ''}?`,
    }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const toggle = (row: Row) => confirmation.visit('post', `/master/departemen/${row.id}/toggle`, {}, {
    title: `${row.aktif ? 'Nonaktifkan' : 'Aktifkan'} ${row.nama} (${row.kode})?`,
    confirmLabel: row.aktif ? 'Ya, nonaktifkan' : 'Ya, aktifkan', danger: !!row.aktif,
}, { preserveScroll: true, onSuccess: reload });

const columns = [{ title: 'No', orderable: false }, { title: 'Kode Departemen', orderable: true }, { title: 'Nama', orderable: true }, { title: 'Divisi', orderable: true },
    { title: 'Deskripsi', orderable: false }, { title: 'Status', orderable: true }, { title: 'Action', orderable: false }];
</script>

<template>
    <Head title="Departemen" />
    <AppLayout title="Departemen" full-width>
        <PageHead title="Departemen"><button v-if="can.add" type="button" class="primary" :disabled="confirming" @click="open(null)">+ Tambah Departemen</button></PageHead>
        <p class="notice">Data master <strong>tidak dapat dihapus</strong>; gunakan <strong>Nonaktifkan</strong>. Data nonaktif tidak muncul sebagai pilihan di form PR Departemen.</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="filter.q" type="search" maxlength="100" placeholder="Cari kode, nama, divisi, atau deskripsi…" /></label>
            <label>Status<select v-model="filter.status"><option value="all">Semua status</option><option value="on">Aktif</option><option value="off">Nonaktif</option></select></label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/departemen/data')" :columns="columns" :filters="appliedFilters" :keyword="filter.q" label="Departemen">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code">{{ row.kode }}</span></template>
            <template #cell-2="{ row }"><b>{{ row.nama }}</b></template>
            <template #cell-3="{ row }">{{ row.divisi || '—' }}</template>
            <template #cell-4="{ row }">{{ row.deskripsi || '—' }}</template>
            <template #cell-5="{ row }"><StatusBadge :active="row.aktif" /></template>
            <template #cell-6="{ row }"><ActionMenu v-if="can.manage"><button type="button" :disabled="confirming" @click="open(row)">Edit</button><button type="button" :disabled="confirming" @click="toggle(row)">{{ row.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button></ActionMenu></template>
        </ServerTable>

        <ConfirmDialog v-if="adding || editing" :title="editing ? `Edit Departemen ${editing.kode}` : 'Tambah Departemen'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <div class="dept-form">
                <FormField id="dkode" label="Kode Departemen" hint="Diisi otomatis oleh sistem saat disimpan" v-slot="{ describedBy }">
                    <input id="dkode" :value="editing?.kode || ''" placeholder="Dibuat otomatis" readonly aria-readonly="true" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="dnama" label="Nama Departemen" :error="form.errors.nama" v-slot="{ describedBy, invalid }">
                    <input id="dnama" v-model="form.nama" maxlength="100" required placeholder="Ketik nama departemen" :aria-invalid="invalid" :aria-describedby="describedBy" @keydown.enter.prevent="save" />
                </FormField>
                <FormField id="ddivisi" label="Divisi" hint="Opsional. Pilih dari saran atau ketik divisi baru." :error="form.errors.divisi" v-slot="{ describedBy, invalid }">
                    <input id="ddivisi" v-model="form.divisi" list="dept-divisi" maxlength="100" placeholder="Ketik divisi" :aria-invalid="invalid" :aria-describedby="describedBy" />
                    <datalist id="dept-divisi"><option v-for="d in divisi" :key="d" :value="d" /></datalist>
                </FormField>
                <FormField id="ddeskripsi" label="Deskripsi" hint="Opsional, maksimal 1000 karakter." :error="form.errors.deskripsi" v-slot="{ describedBy, invalid }">
                    <textarea id="ddeskripsi" v-model="form.deskripsi" rows="3" maxlength="1000" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.dept-form { display: grid; gap: 16px; }
.dept-form :deep(.field) { margin: 0; }
.dept-form :deep(input), .dept-form :deep(textarea) { margin-top: 6px; width: 100%; }
.dept-form :deep(input[readonly]) { background: var(--navy-50); color: var(--ink-70); font-family: var(--mono); }
</style>
