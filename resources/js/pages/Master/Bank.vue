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

type Row = { id: number; bank: string; nama_bank: string | null; rekening: string; nama: string; coa_bank: string; coa_label: string };
type Bank = { id: number; nama: string };
const props = defineProps<{ banks: Bank[]; coa: { no: string; label: string }[]; coaError: string | null; can: { add: boolean; manage: boolean; delete: boolean } }>();
const label = 'Master Bank';
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();

// Rekening
const editing = ref<Row | null>(null);
const adding = ref(false);
const form = useForm({ bank: '' as number | '', rekening: '', nama: '', coa_bank: '' });
function open(row: Row | null) {
    // Isi eksplisit, bukan form.reset(): setelah simpan sukses Inertia menjadikan isian terakhir sebagai default.
    form.clearErrors();
    editing.value = row; adding.value = !row;
    form.bank = row ? Number(row.bank) : ''; form.rekening = row?.rekening ?? ''; form.nama = row?.nama ?? ''; form.coa_bank = row?.coa_bank ?? '';
}
function close() { editing.value = null; adding.value = false; }
function save() {
    return confirmation.form(form, editing.value ? 'put' : 'post', editing.value ? `/master/bank/${editing.value.id}` : '/master/bank',
        { title: 'Simpan rekening bank?', text: 'Pastikan nomor rekening dan COA bank sudah benar.' }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/bank/${row.id}`, {}, {
    title: 'Hapus rekening bank?', text: `Rekening ${row.rekening} (${row.nama_bank ?? '-'}) akan dihapus dari daftar aktif.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });

// Daftar bank (list_bank)
const managing = ref(false);
const bankEditing = ref<Bank | null>(null);
const bankForm = useForm({ nama_bank: '' });
function editBank(b: Bank | null) { bankForm.clearErrors(); bankEditing.value = b; bankForm.nama_bank = b?.nama ?? ''; }
function saveBank() {
    return confirmation.form(bankForm, bankEditing.value ? 'put' : 'post', bankEditing.value ? `/master/bank/list/${bankEditing.value.id}` : '/master/bank/list',
        { title: bankEditing.value ? 'Simpan nama bank?' : 'Tambah bank?', text: bankForm.nama_bank }, { preserveScroll: true, onSuccess: () => { editBank(null); reload(); } });
}
const columns = [{ title: 'No', orderable: false }, { title: 'Bank', orderable: true }, { title: 'COA Bank', orderable: true }, { title: 'No. Rekening', orderable: true },
    { title: 'Nama Rekening', orderable: true }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label">
            <button v-if="can.add || can.manage" type="button" @click="managing = true; editBank(null)" :disabled="confirming">Kelola Daftar Bank</button>
            <button v-if="can.add" type="button" class="primary" @click="open(null)" :disabled="confirming || !banks.length">+ Tambah Rekening</button>
        </PageHead>
        <p class="notice">Rekening bank perusahaan beserta akun COA bank (GL {{ '1101-02-…' }}).</p>
        <p v-if="!banks.length" class="notice" role="status">Daftar bank masih kosong. Tambahkan nama bank lewat <strong>Kelola Daftar Bank</strong> sebelum menambah rekening.</p>
        <p v-if="coaError" class="notice" role="alert">{{ coaError }}</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari bank, nomor rekening, nama rekening, COA…" /></label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/bank/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }">{{ row.nama_bank ? row.nama_bank.toUpperCase() : '-' }}</template>
            <template #cell-2="{ row }">{{ row.coa_label || '-' }}</template>
            <template #cell-3="{ row }"><span class="code">{{ row.rekening }}</span></template>
            <template #cell-4="{ row }">{{ row.nama }}</template>
            <template #cell-5="{ row }">
                <ActionMenu v-if="can.manage || can.delete">
                    <button v-if="can.manage" type="button" @click="open(row)" :disabled="confirming">Edit</button>
                    <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>

        <ConfirmDialog v-if="adding || editing" :title="editing ? `Edit Rekening ${editing.rekening}` : 'Tambah Rekening Bank'" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <FormField id="mbbank" label="Bank" :error="form.errors.bank" v-slot="{ describedBy, invalid }">
                <select id="mbbank" v-model.number="form.bank" required :aria-invalid="invalid" :aria-describedby="describedBy">
                    <option value="">— Pilih Bank —</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.nama.toUpperCase() }}</option>
                </select>
            </FormField>
            <FormField id="mbrek" label="No. Rekening" :error="form.errors.rekening" v-slot="{ describedBy, invalid }">
                <input id="mbrek" v-model="form.rekening" maxlength="50" inputmode="numeric" required :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="mbnama" label="Nama Rekening" :error="form.errors.nama" v-slot="{ describedBy, invalid }">
                <input id="mbnama" v-model="form.nama" maxlength="100" required :aria-invalid="invalid" :aria-describedby="describedBy" />
            </FormField>
            <FormField id="mbcoa" label="COA Bank" :error="form.errors.coa_bank" v-slot="{ describedBy, invalid }">
                <select id="mbcoa" v-model="form.coa_bank" required :disabled="!coa.length" :aria-invalid="invalid" :aria-describedby="describedBy">
                    <option value="">— Pilih COA Bank —</option>
                    <option v-if="editing && form.coa_bank && !coa.some((c) => c.no === form.coa_bank)" :value="form.coa_bank">{{ form.coa_bank }}</option>
                    <option v-for="c in coa" :key="c.no" :value="c.no">{{ c.label }}</option>
                </select>
            </FormField>
        </ConfirmDialog>

        <ConfirmDialog v-if="managing" title="Kelola Daftar Bank" info @cancel="managing = false" @confirm="managing = false">
            <ul class="mb-list">
                <li v-if="!banks.length" class="muted">Belum ada bank.</li>
                <li v-for="b in banks" :key="b.id"><span>{{ b.nama.toUpperCase() }}</span>
                    <button v-if="can.manage" type="button" @click="editBank(b)" :disabled="confirming">Ubah</button></li>
            </ul>
            <form v-if="can.add || bankEditing" class="mb-bank-form" @submit.prevent="saveBank">
                <FormField id="mbnamabank" :label="bankEditing ? `Ubah nama ${bankEditing.nama}` : 'Tambah bank'" :error="bankForm.errors.nama_bank" v-slot="{ describedBy, invalid }">
                    <input id="mbnamabank" v-model="bankForm.nama_bank" maxlength="100" required placeholder="Contoh: Bank Central Asia (BCA)" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <div class="mb-bank-actions">
                    <button v-if="bankEditing" type="button" @click="editBank(null)">Batal ubah</button>
                    <button type="submit" class="primary" :disabled="confirming || bankForm.processing">{{ bankEditing ? 'Simpan' : 'Tambah' }}</button>
                </div>
            </form>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.mb-list { list-style: none; margin: 0 0 16px; padding: 0; max-height: 260px; overflow-y: auto; }
.mb-list li { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 6px 0; border-bottom: 1px solid var(--line); }
.mb-bank-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
</style>
