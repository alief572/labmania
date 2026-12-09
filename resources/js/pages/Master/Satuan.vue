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

type Row = { id: number; code: string; nama: string };
const props = defineProps<{ jenis: string; label: string; noun: string; can: { add: boolean; manage: boolean; delete: boolean } }>();
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ code: '', nama: '' });
// Database menyimpan huruf kecil; tampilan: kode huruf besar, nama tiap kata berawal huruf besar (BR-U-14).
const showCode = (v: string) => v.toUpperCase();
const showName = (v: string) => v.replace(/\b\w/g, (c) => c.toUpperCase());

function open(row: Row | null) {
    // Isi eksplisit, bukan form.reset(): setelah simpan sukses Inertia menjadikan isian terakhir sebagai default, jadi reset() memunculkan data lama.
    form.clearErrors();
    editing.value = row; adding.value = !row;
    form.code = row ? showCode(row.code) : ''; form.nama = row ? showName(row.nama) : '';
}
function close() { editing.value = null; adding.value = false; }
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/${props.jenis}/${editing.value.id}` : `/master/${props.jenis}`,
        { title: `Simpan ${props.noun}?` }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/${props.jenis}/${row.id}`, {}, {
    title: `Hapus ${props.noun}?`, text: `${props.noun[0].toUpperCase()}${props.noun.slice(1)} ${showCode(row.code)} (${showName(row.nama)}) akan dihapus dari daftar ${props.noun} aktif.`,
    confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'Kode', orderable: true }, { title: 'Nama', orderable: true }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><button v-if="can.add" type="button" class="primary" @click="open(null)" :disabled="confirming">+ Tambah {{ noun }}</button></PageHead>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode atau nama…" /></label>
        </div>
        <ServerTable ref="table" :url="appUrl(`/master/${jenis}/data`)" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code">{{ showCode(row.code) }}</span></template>
            <template #cell-2="{ row }">{{ showName(row.nama) }}</template>
            <template #cell-3="{ row }">
                <ActionMenu v-if="can.manage || can.delete">
                    <button v-if="can.manage" type="button" @click="open(row)" :disabled="confirming">Edit</button>
                    <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>

        <ConfirmDialog v-if="adding || editing" :title="editing ? `Edit ${noun} ${showCode(editing.code)}` : `Tambah ${noun}`" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <FormField id="scode" label="Kode" :error="form.errors.code" v-slot="{ describedBy, invalid }">
                <input id="scode" v-model="form.code" maxlength="20" required placeholder="Contoh: PCS" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="snama" label="Nama" :error="form.errors.nama" v-slot="{ describedBy, invalid }">
                <input id="snama" v-model="form.nama" maxlength="20" required placeholder="Contoh: Pieces" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
        </ConfirmDialog>
    </AppLayout>
</template>
