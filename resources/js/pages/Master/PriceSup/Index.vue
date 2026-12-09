<script setup lang="ts">
import { appUrl } from '../../../composables/appUrl';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import ServerTable from '../../../components/ServerTable.vue';
import ActionMenu from '../../../components/ActionMenu.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import FormField from '../../../components/FormField.vue';
import { ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { id: number; no_doc: string; nm_category: string | null; tanggal_doc: string; total_item: number; total_file: number; pembuat: string | null; status: '0' | '1' | '2' };
defineProps<{ categories: { id: number; nama: string }[]; can: { add: boolean; manage: boolean; delete: boolean } }>();
const label = 'Price Supplier Barang Stok';
const page = usePage();
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const picking = ref(false);
const category = ref(0);
const categoryError = ref('');
const STATUS = { '0': ['Waiting Approval', 'st-menunggu'], '1': ['Approved', 'st-disetujui'], '2': ['Rejected', 'st-ditolak'] } as const;
const tanggal = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });

function openPick() { category.value = 0; categoryError.value = ''; picking.value = true; }
function proceed() {
    if (!category.value) { categoryError.value = 'Silakan pilih salah satu kategori terlebih dahulu.'; return; }
    router.get(appUrl('/master/price-sup/create'), { category: category.value });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/price-sup/${row.id}`, {}, {
    title: 'Hapus Dokumen Pengajuan?', text: `Dokumen pengajuan ${row.no_doc} akan dihapus secara permanen.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: () => table.value?.reload() });
const columns = [{ title: 'No', orderable: false }, { title: 'No. Dokumen', orderable: true }, { title: 'Kategori', orderable: true }, { title: 'Tanggal', orderable: true },
    { title: 'Total Item', orderable: false }, { title: 'Dibuat Oleh', orderable: true }, { title: 'Status', orderable: true }, { title: 'Evidence', orderable: false }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label">
            <Link class="button" :href="appUrl('/master/price-sup/history')">History Harga Barang</Link>
            <button v-if="can.add" type="button" class="primary" @click="openPick" :disabled="confirming">+ Tambah Pengajuan Baru</button>
        </PageHead>
        <p v-if="(page.props.errors as Record<string, string>).price_sup" class="notice" role="alert">{{ (page.props.errors as Record<string, string>).price_sup }}</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari nomor dokumen, kategori, tanggal, catatan…" /></label>
        </div>
        <ServerTable ref="table" :url="appUrl('/master/price-sup/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><strong class="code">{{ row.no_doc }}</strong></template>
            <template #cell-2="{ row }">{{ row.nm_category ? row.nm_category.toUpperCase() : '-' }}</template>
            <template #cell-3="{ row }">{{ tanggal(row.tanggal_doc) }}</template>
            <template #cell-4="{ row }">{{ row.total_item }} Item</template>
            <template #cell-5="{ row }">{{ row.pembuat || '-' }}</template>
            <template #cell-6="{ row }"><span :class="['badge', STATUS[row.status as Row['status']][1]]">{{ STATUS[row.status as Row['status']][0] }}</span></template>
            <template #cell-7="{ row }">{{ row.total_file ? `${row.total_file} File` : '-' }}</template>
            <template #cell-8="{ row }">
                <ActionMenu>
                    <Link :href="appUrl(`/master/price-sup/${row.id}`)">Lihat</Link>
                    <Link v-if="can.manage && row.status !== '1'" :href="appUrl(`/master/price-sup/${row.id}/edit`)">Edit</Link>
                    <button v-if="can.delete && row.status !== '1'" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
                </ActionMenu>
            </template>
        </ServerTable>

        <ConfirmDialog v-if="picking" title="Pilih Kategori Stok" confirm-label="Lanjutkan" @confirm="proceed" @cancel="picking = false">
            <FormField id="ps-cat" label="Kategori" :error="categoryError" v-slot="{ describedBy, invalid }">
                <select id="ps-cat" v-model.number="category" required :aria-invalid="invalid" :aria-describedby="describedBy">
                    <option :value="0">— Pilih Kategori —</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nama.toUpperCase() }}</option>
                </select>
            </FormField>
        </ConfirmDialog>
    </AppLayout>
</template>
