<script setup lang="ts">
// Master Supplier (dipakai Purchase Order): daftar, tambah, ubah, aktif/nonaktif.
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Row = { id: number; kode: string; nama: string; kontak: string | null; alamat: string | null; telepon: string | null; email: string | null; npwp: string | null; aktif: string; bank?: string | null; no_rekening?: string | null; nama_rekening?: string | null };
defineProps<{ canAdd: boolean; canEdit: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const columns = ['#', 'Kode', 'Nama Supplier', 'Kontak', 'Telepon / Email', 'NPWP', 'Status', 'Action'].map((t, i) => ({ title: t, orderable: [1, 2, 6].includes(i) }));
const editing = ref<number | null>(null);
const open = ref(false);
const form = useForm({ nama: '', kontak: '', alamat: '', telepon: '', email: '', npwp: '', bank: '', no_rekening: '', nama_rekening: '' });
const err = (k: string) => (form.errors as Record<string, string>)[k];

function show(row: Row | null) {
    editing.value = row?.id ?? null;
    form.clearErrors();
    Object.assign(form, { nama: row?.nama ?? '', kontak: row?.kontak ?? '', alamat: row?.alamat ?? '', telepon: row?.telepon ?? '', email: row?.email ?? '', npwp: row?.npwp ?? '', bank: row?.bank ?? '', no_rekening: row?.no_rekening ?? '', nama_rekening: row?.nama_rekening ?? '' });
    open.value = true;
}
function save() {
    if (!form.nama.trim()) return void form.setError('nama', 'Nama supplier harus diisi.');
    return confirmation.form(form, 'post', editing.value ? `/master-supplier/${editing.value}` : '/master-supplier', { title: 'Simpan supplier?', confirmLabel: 'Ya, simpan' },
        { preserveScroll: true, onSuccess: () => { open.value = false; } });
}
function toggle(row: Row) {
    confirmation.visit('post', `/master-supplier/${row.id}/status`, {}, { title: `${row.aktif === 'Y' ? 'Nonaktifkan' : 'Aktifkan'} ${row.nama}?`, confirmLabel: 'Ya', danger: row.aktif === 'Y' }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Master Supplier" /><AppLayout title="Master Supplier" full-width>
        <PageHead title="Master Supplier"><button v-if="canAdd" type="button" class="btn btn-accent" @click="show(null)">+ Add Supplier</button></PageHead>
        <div class="batch-card">
            <div class="sp-bar"><label><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode, nama, NPWP…" aria-label="Cari supplier" /></label></div>
            <ServerTable url="/master-supplier/data" label="Supplier" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code">{{ row.kode }}</span></template>
                <template #cell-2="{ row }"><b>{{ row.nama }}</b><small class="sp-sub">{{ row.alamat || '—' }}</small></template>
                <template #cell-3="{ row }">{{ row.kontak || '—' }}</template>
                <template #cell-4="{ row }">{{ row.telepon || '—' }}<small class="sp-sub">{{ row.email }}</small></template>
                <template #cell-5="{ row }">{{ row.npwp || '—' }}<small v-if="row.no_rekening" class="sp-sub">{{ row.bank }} {{ row.no_rekening }}</small></template>
                <template #cell-6="{ row }"><span class="sp-st" :class="{ off: row.aktif !== 'Y' }">{{ row.aktif === 'Y' ? 'Aktif' : 'Nonaktif' }}</span></template>
                <template #cell-7="{ row }"><div v-if="canEdit" class="sp-actions">
                    <button type="button" class="sp-ic" :aria-label="`Ubah ${row.nama}`" @click="show(row as unknown as Row)">Edit</button>
                    <button type="button" class="sp-ic" :disabled="confirming" :aria-label="`${row.aktif === 'Y' ? 'Nonaktifkan' : 'Aktifkan'} ${row.nama}`" @click="toggle(row as unknown as Row)">{{ row.aktif === 'Y' ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="open" :title="editing ? 'Ubah Supplier' : 'Tambah Supplier'" size="wide" :busy="form.processing" @cancel="open = false" @confirm="save">
            <div class="sp-form">
                <label><span>Nama Supplier *</span><input v-model="form.nama" maxlength="150" /><small v-if="err('nama')" class="field-error" role="alert">{{ err('nama') }}</small></label>
                <label><span>Contact Person</span><input v-model="form.kontak" maxlength="100" /></label>
                <label><span>Telepon</span><input v-model="form.telepon" maxlength="50" /></label>
                <label><span>Email</span><input v-model="form.email" type="email" maxlength="150" /><small v-if="err('email')" class="field-error" role="alert">{{ err('email') }}</small></label>
                <label><span>NPWP</span><input v-model="form.npwp" maxlength="40" /></label>
                <label><span>Bank</span><input v-model="form.bank" maxlength="100" /></label>
                <label><span>No. Rekening</span><input v-model="form.no_rekening" maxlength="80" /></label>
                <label><span>Nama Rekening</span><input v-model="form.nama_rekening" maxlength="160" /></label>
                <label class="full"><span>Alamat</span><textarea v-model="form.alamat" rows="3" maxlength="500" /></label>
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.sp-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); } .sp-bar input { width: 320px; max-width: 100%; margin: 0; }
.sp-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.sp-st { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 12px; background: #dff3e4; color: #1b5e20; } .sp-st.off { background: #e8ebf1; color: var(--ink-70); }
.sp-actions { display: flex; gap: 6px; } .sp-ic { margin: 0; min-height: 30px; padding: 0 10px; font-size: 12px; }
.sp-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 14px; } .sp-form label { display: grid; gap: 4px; font-weight: 600; font-size: 13px; } .sp-form .full { grid-column: 1 / -1; }
.sp-form input, .sp-form textarea { margin: 0; font-weight: 400; }
@media (max-width: 700px) { .sp-form { grid-template-columns: 1fr; } }
</style>
