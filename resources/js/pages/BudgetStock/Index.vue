<script setup lang="ts">
// Daftar Budget Stock per gudang (BR-BR-02/03). Edit butuh izin ubah; Excel dan Kompilasi butuh izin lihat.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
defineProps<{ can: { manage: boolean } }>();
const keyword = ref('');
const columns = [{ title: 'No', orderable: false }, { title: 'Warehouse', orderable: true }, { title: 'Last Update Date', orderable: true }, { title: 'Action', orderable: false }];
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-');
</script>

<template>
    <Head title="Budget Stock" /><AppLayout title="Budget Stock" full-width>
        <PageHead title="Budget Stock"><Link class="btn btn-accent" :href="appUrl('/budget-stock/kompilasi')">Kompilasi Budget</Link></PageHead>
        <p class="notice">Kebutuhan bulanan barang stok per gudang. Kebutuhan dan harga acuan ini dipakai PR Stok untuk menghitung batas Max Stock.</p>
        <div class="batch-card">
            <form class="toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari gudang</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari nama gudang…" /></label></form>
            <ServerTable :url="appUrl('/budget-stock/data')" label="Budget Stock" :keyword="keyword" :filters="{}" :columns="columns">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ (row.nm_gudang || '').toUpperCase() }}</b><small v-if="row.code_budget" class="code"> {{ row.code_budget }} · rev {{ row.rev }}</small></template>
                <template #cell-2="{ row }">{{ stamp(row.last_update) }}</template>
                <template #cell-3="{ row }"><ActionMenu>
                    <Link v-if="can.manage" :href="appUrl(`/budget-stock/${row.id}/edit`)">Edit</Link>
                    <a :href="appUrl(`/budget-stock/${row.id}/excel`)">Excel</a>
                </ActionMenu></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>
