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

type Row = { id: number; kd_gudang: string | null; nm_gudang: string; jenis: string; status: string };
defineProps<{ label: string; can: { add: boolean; manage: boolean; delete: boolean } }>();
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ kd_gudang: '', nm_gudang: '', jenis: 'stok', status: 'Y' });

function open(row: Row | null) {
    // Isi eksplisit, bukan form.reset(): setelah simpan sukses Inertia menjadikan isian terakhir sebagai default, jadi reset() memunculkan data lama.
    form.clearErrors();
    editing.value = row; adding.value = !row;
    form.kd_gudang = row?.kd_gudang ?? ''; form.nm_gudang = row?.nm_gudang ?? ''; form.jenis = row?.jenis ?? 'stok'; form.status = row?.status ?? 'Y';
}
function close() { editing.value = null; adding.value = false; }
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/warehouse/${editing.value.id}` : '/master/warehouse',
        { title: 'Simpan gudang?', text: 'Pastikan kode, nama, dan jenis gudang sudah benar.' }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/warehouse/${row.id}`, {}, {
    title: 'Hapus gudang?', text: `Gudang ${row.nm_gudang} akan dihapus dari daftar gudang aktif.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'Kode', orderable: true }, { title: 'Nama Gudang', orderable: true }, { title: 'Jenis', orderable: true }, { title: 'Status', orderable: true }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><button v-if="can.add" type="button" class="primary" @click="open(null)" :disabled="confirming">+ Tambah gudang</button></PageHead>
        <p class="notice">Gudang berjenis stok yang aktif muncul di Budget Stock. Master ini versi minimal (usulan, menunggu pengesahan BA).</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode atau nama gudang…" /></label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/warehouse/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code">{{ row.kd_gudang || '—' }}</span></template>
            <template #cell-2="{ row }"><strong>{{ row.nm_gudang }}</strong></template>
            <template #cell-3="{ row }">{{ row.jenis === 'stok' ? 'Stok' : 'Lainnya' }}</template>
            <template #cell-4="{ row }"><span class="badge" :class="row.status === 'Y' ? 'st-final' : 'st-ditolak'">{{ row.status === 'Y' ? 'Aktif' : 'Nonaktif' }}</span></template>
            <template #cell-5="{ row }">
                <ActionMenu v-if="can.manage || can.delete">
                    <button v-if="can.manage" type="button" @click="open(row)" :disabled="confirming">Edit</button>
                    <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>

        <ConfirmDialog v-if="adding || editing" :title="editing ? 'Edit Gudang' : 'Tambah Gudang'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <FormField id="whkode" label="Kode Gudang" :error="form.errors.kd_gudang" v-slot="{ describedBy, invalid }">
                <input id="whkode" v-model="form.kd_gudang" maxlength="10" placeholder="Opsional, contoh: GD-01" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="whnama" label="Nama Gudang" :error="form.errors.nm_gudang" v-slot="{ describedBy, invalid }">
                <input id="whnama" v-model="form.nm_gudang" maxlength="100" required placeholder="Contoh: Gudang Pusat" :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="whjenis" label="Jenis" :error="form.errors.jenis" v-slot="{ describedBy, invalid }">
                <select id="whjenis" v-model="form.jenis" :aria-invalid="invalid" :aria-describedby="describedBy"><option value="stok">Stok</option><option value="lainnya">Lainnya</option></select>
            </FormField>
            <FormField id="whstatus" label="Status" :error="form.errors.status" v-slot="{ describedBy, invalid }">
                <select id="whstatus" v-model="form.status" :aria-invalid="invalid" :aria-describedby="describedBy"><option value="Y">Aktif</option><option value="N">Nonaktif</option></select>
            </FormField>
        </ConfirmDialog>
    </AppLayout>
</template>
