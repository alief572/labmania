<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { tglWaktu } from '../../composables/tanggal';
import { erBadge } from '../../composables/expenseReportStatus';
const props = defineProps<{ filters: Record<string, string>; counts: Record<string, number>; canVerify: boolean }>();
const f = reactive({ q: '', status: '', ...props.filters });
const go = () => router.get(appUrl('/expense-report/verifikasi'), f, { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.status, go);
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));
</script>
<template>
    <Head title="Verifikasi Pengembalian Kasbon" /><AppLayout title="Verifikasi Pengembalian Kasbon" full-width>
        <PageHead title="Verifikasi Pengembalian Kasbon" :description="`${counts.menunggu} bukti menunggu verifikasi`" />
        <p v-if="!canVerify" class="notice">Anda dapat melihat daftar, tetapi tidak memiliki hak Manage untuk memverifikasi.</p>
        <div class="batch-card"><div class="filters"><label class="grow">Cari<input v-model="f.q" type="search" maxlength="100" placeholder="Cari expense, kasbon, pemohon…" /></label>
            <label>Status<select v-model="f.status"><option value="">Semua</option><option value="menunggu_verifikasi">Menunggu Verifikasi</option><option value="selesai">Terverifikasi</option></select></label></div>
            <ServerTable :url="appUrl('/expense-report/verifikasi/data')" label="Verifikasi Pengembalian Kasbon" :keyword="filters.q || ''" :filters="filters" :columns="[{title:'No',orderable:false},{title:'Expense / Kasbon',orderable:true},{title:'Sisa Kasbon',orderable:true,className:'dt-body-right'},{title:'Status',orderable:true},{title:'Pemohon',orderable:true},{title:'Keperluan',orderable:true},{title:'Bukti Dikirim',orderable:true},{title:'Catatan Finance',orderable:true},{title:'Tindak Lanjut',orderable:false}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.nomor }}</span><small>{{ row.nomor_kasbon }}</small></template><template #cell-2="{ row }">{{ money(row.selisih) }}</template>
                <template #cell-3="{ row }"><span class="badge" :class="erBadge[row.status]">{{ row.status === 'menunggu_verifikasi' ? 'Menunggu Verifikasi' : row.status === 'selesai' ? 'Terverifikasi' : 'Perlu Upload' }}</span></template>
                <template #cell-4="{ row }">{{ row.pemohon }}</template><template #cell-5="{ row }">{{ row.keterangan }}</template><template #cell-6="{ row }">{{ tglWaktu(row.kembali_upload_date) || '—' }}<small>{{ row.kembali_bank }}</small></template><template #cell-7="{ row }">{{ row.catatan_verifikasi || '—' }}</template>
                <template #cell-8="{ row }"><Link class="btn sm" :class="row.status === 'menunggu_verifikasi' && canVerify ? 'btn-accent' : 'btn-outline'" :href="appUrl(`/expense-report/verifikasi/${row.id}`)">{{ row.status === 'menunggu_verifikasi' && canVerify ? 'Verifikasi' : 'Lihat' }}</Link></template>
            </ServerTable></div>
    </AppLayout>
</template>
