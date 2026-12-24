<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from "../../composables/confirmedMutation";
import ServerTable from "../../components/ServerTable.vue";
import ActionMenu from "../../components/ActionMenu.vue";
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FormField from '../../components/FormField.vue';
import PageHead from '../../components/PageHead.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { id_group: number; nm_group: string; ket: string | null; st_default: number | null; n_user: number; n_hak: number };
const props = defineProps<{ admin: number; can: { add: boolean; manage: boolean; delete: boolean; permissions: boolean } }>();
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ nama: '' });
function open(row: Row | null) { form.reset(); form.clearErrors(); editing.value = row; adding.value = !row; if (row) Object.assign(form, { nama: row.nm_group }); }
const close = () => { editing.value = null; adding.value = false; };
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/role/${editing.value.id_group}` : '/master/role', { title: `${editing.value ? 'Simpan perubahan role' : 'Tambahkan role'} ${form.nama}?` }, {
        preserveScroll: true, onSuccess: () => { close(); reload(); },
    });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/role/${row.id_group}`, {}, {
    title: `Hapus ${row.nm_group} (${row.id_group})?`, text: 'Hak role ini ikut dihapus. Role yang masih dipakai user tidak dapat dihapus.', confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const system = (r: Row) => r.id_group === props.admin || !!r.st_default;

const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const keyword = ref('');
const columns = computed(() => [{ title: 'No', orderable: false }, { title: 'Nama Role', orderable: true }, { title: 'User terdaftar', orderable: true }, { title: 'Hak di Role & Permission', orderable: true }, { title: 'Action', orderable: false }]);
</script>

<template>
    <Head title="Master Role" />
    <AppLayout title="Master Role" full-width>
        <PageHead title="Master Role" description="Daftar role yang dipakai di Master User dan diatur haknya di Role & Permission. Role diinput manual. Role yang masih dipakai user tidak dapat dihapus."><button v-if="can.add" type="button" class="primary" @click="open(null)" :disabled="confirming">+ Tambah Role</button></PageHead>
        <p v-if="($page.props.errors as Record<string, string>).hapus" class="error" role="alert">{{ ($page.props.errors as Record<string, string>).hapus }}</p>
        <div class="role-list">
        <div class="filters filters-compact"><label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="keyword" type="search" maxlength="100" placeholder="Cari nama role…" /></label></div>
        <ServerTable ref="table" :url="appUrl('/master/role/data')" :columns="columns" :keyword="keyword" :label="'Role'">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><b>{{ row.nm_group }}</b><template v-if="row.id_group === admin"> <span class="tag">Bawaan sistem</span><small>Akun developer, semua hak. Tidak dapat diubah atau dipilih untuk user lain.</small></template></template>
            <template #cell-2="{ row }">{{ row.n_user }} user</template>
            <template #cell-3="{ row }"><span v-if="row.id_group === admin" class="badge on">Semua hak aktif</span><span v-else-if="row.n_hak" class="badge on">{{ row.n_hak }} hak diberikan</span><span v-else class="badge off">Belum diatur</span></template>
            <template #cell-4="{ row }"><span v-if="row.id_group === admin" class="muted">Terkunci</span><ActionMenu v-else>
                        <button v-if="can.manage" type="button" @click="open(row)" :disabled="confirming">Edit</button>
                        <Link v-if="can.permissions" :href="appUrl('/permissions')">Atur Akses</Link>
                        <button v-if="can.delete && !system(row) && !row.n_user" type="button" class="danger" @click="remove(row)" :disabled="confirming">Hapus</button>
                    </ActionMenu></template>
        </ServerTable>
        </div>

        <ConfirmDialog v-if="adding || editing" :title="editing ? `Edit Role ${editing.nm_group}` : 'Tambah Role'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <div class="stack">
                <FormField id="rnama" label="Nama Role" :error="form.errors.nama" v-slot="{ describedBy, invalid }"><input id="rnama" v-model="form.nama" maxlength="50" placeholder="mis. Sales B2B" required :readonly="editing?.id_group === admin" :aria-invalid="invalid" :aria-describedby="describedBy" /></FormField>
                <p class="hint-line">{{ editing ? `${editing.n_user} user memakai role ini; namanya ikut berubah di Master User.` : 'Role baru belum punya hak. Atur haknya di Role & Permission setelah disimpan.' }}</p>
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
/* Kartu daftar mengikuti mockup (kotak cari di dalam kartu); pola sama dengan Master Atribut. */
.role-list { min-width: 0; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface); overflow: hidden; }
.role-list .filters { margin: 0; padding: 16px; gap: 16px; border: 0; border-bottom: 1px solid var(--line); border-radius: 0; }
.role-list :deep(input) { border-color: #6F7F94; }
.role-list :deep(.server-table) { margin: 0; padding: 16px; border: 0; border-radius: 0; box-shadow: none; }
</style>
