<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import ServerTable from '../../components/ServerTable.vue';
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';

defineProps<{ canApprove: boolean }>();
const label = 'Approval Price Reference';
const keyword = ref('');
const tanggal = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
const columns = [{ title: 'No', orderable: false }, { title: 'No. Dokumen', orderable: true }, { title: 'Kategori', orderable: true }, { title: 'Tanggal', orderable: true },
    { title: 'Total Item', orderable: false }, { title: 'Dibuat Oleh', orderable: true }, { title: 'Evidence', orderable: false }, { title: 'Aksi', orderable: false }];
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><Link class="button" :href="appUrl('/master/price-sup/history')">History Harga Barang</Link></PageHead>
        <p class="notice">Pengajuan harga supplier yang menunggu approval. Approve menggantikan harga referensi barang di Stock Master.</p>
        <div class="filters">
            <label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari nomor dokumen, kategori, tanggal, catatan…" /></label>
        </div>
        <ServerTable :url="appUrl('/approval/price-sup/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><strong class="code">{{ row.no_doc }}</strong></template>
            <template #cell-2="{ row }">{{ row.nm_category ? row.nm_category.toUpperCase() : '-' }}</template>
            <template #cell-3="{ row }">{{ tanggal(row.tanggal_doc) }}</template>
            <template #cell-4="{ row }">{{ row.total_item }} Item</template>
            <template #cell-5="{ row }">{{ row.pembuat || '-' }}</template>
            <template #cell-6="{ row }">{{ row.total_file ? `${row.total_file} File` : '-' }}</template>
            <template #cell-7="{ row }"><Link class="btn sm" :class="canApprove ? 'btn-primary' : 'btn-outline'" :href="appUrl(`/approval/price-sup/${row.id}`)">{{ canApprove ? 'Proses' : 'Lihat' }}</Link></template>
        </ServerTable>
    </AppLayout>
</template>
