<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import { rangeSingkat } from '../../composables/tanggal';
defineProps<{ rows: unknown }>();
</script>
<template>
    <Head title="Tambah Expense Report" /><AppLayout title="Tambah Expense Report" full-width>
        <PageHead title="Tambah Expense Report"><Link class="btn btn-outline" :href="appUrl('/expense-report')">← Kembali</Link></PageHead>
        <div class="batch-card">
            <ServerTable :url="appUrl('/expense-report/create/data')" label="Pilih Program" keyword="" :columns="[{title:'No',orderable:false},{title:'Nomor Program & Paket',orderable:true},{title:'Customer',orderable:false},{title:'Tim / PIC',orderable:false},{title:'Waktu Pelaksanaan',orderable:true},{title:'Kasbon',orderable:false},{title:'Option',orderable:false}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="tag" :class="row.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ row.jenis === 'b2b' ? 'B2B' : 'Public' }}</span> <span class="code">{{ row.nomor }}</span><small>{{ row.judul }}</small></template>
                <template #cell-2="{ row }">{{ row.jenis === 'b2b' ? row.tim?.company || '—' : 'Public' }}</template>
                <template #cell-3="{ row }"><b>Trainer:</b> {{ row.tim?.trainer || '—' }}<small>Sales: {{ row.tim?.sales?.join(', ') || '—' }}</small></template>
                <template #cell-4="{ row }">{{ rangeSingkat(row.tgl_mulai, row.tgl_selesai) }}</template>
                <template #cell-5="{ row }"><span v-if="Number(row.kasbon_baru)" class="badge st-menunggu">{{ row.kasbon_baru }} kasbon baru</span><span v-else class="badge st-draft">Tidak ada</span></template>
                <template #cell-6="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/expense-report/program/${row.id}`)">Pilih Program</Link></template>
            </ServerTable>
            <p class="hint">Hanya program dengan kasbon Paid milik Anda. Direct Payment tidak memerlukan Expense Report.</p>
        </div>
    </AppLayout>
</template>
