<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FormField from '../../components/FormField.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { id: number; nm_category: string | null; description: string | null };
defineProps<{ label: string; can: { add: boolean; manage: boolean; delete: boolean } }>();
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ nm_category: '', description: '' });

function open(row: Row | null) {
    // Isi eksplisit, bukan form.reset(): setelah simpan sukses Inertia menjadikan isian terakhir sebagai default, jadi reset() memunculkan data lama.
    form.clearErrors();
    editing.value = row; adding.value = !row;
    form.nm_category = row?.nm_category ?? ''; form.description = row?.description ?? '';
}
function close() { editing.value = null; adding.value = false; }
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/stock-category/${editing.value.id}` : '/master/stock-category',
        { title: 'Simpan kategori?', text: 'Pastikan nama dan deskripsi kategori sudah benar.' }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/stock-category/${row.id}`, {}, {
    title: 'Hapus kategori?', text: `Kategori ${row.nm_category ?? ''} akan dihapus dari daftar kategori aktif.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'ID', orderable: true }, { title: 'Nama Kategori', orderable: true }, { title: 'Deskripsi', orderable: true }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><button v-if="can.add" type="button" class="primary" @click="open(null)" :disabled="confirming">+ Tambah kategori</button></PageHead>
        <p class="notice">Kategori stok digunakan untuk pengelompokan barang dan pelaporan stok inventaris aksesoris.</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari kategori stok…" /></label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/stock-category/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code">{{ row.id }}</span></template>
            <template #cell-2="{ row }"><strong>{{ row.nm_category }}</strong></template>
            <template #cell-3="{ row }"><em v-if="!row.description">Tidak ada deskripsi</em><span v-else>{{ row.description }}</span></template>
            <template #cell-4="{ row }">
                <ActionMenu v-if="can.manage || can.delete">
                    <button v-if="can.manage" type="button" @click="open(row)" :disabled="confirming">Edit</button>
                    <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>

        <ConfirmDialog v-if="adding || editing" :title="editing ? 'Edit Kategori' : 'Tambah Kategori'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <FormField id="scnama" label="Nama Kategori" :error="form.errors.nm_category" v-slot="{ describedBy, invalid }">
                <input id="scnama" v-model="form.nm_category" maxlength="100" required placeholder="Contoh: Alat Tulis Kantor" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="scdesc" label="Deskripsi" :error="form.errors.description" v-slot="{ describedBy, invalid }">
                <textarea id="scdesc" v-model="form.description" rows="3" maxlength="1000" placeholder="Opsional" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
        </ConfirmDialog>
    </AppLayout>
</template>
