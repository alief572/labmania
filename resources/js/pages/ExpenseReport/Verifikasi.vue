<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { tglWaktu } from '../../composables/tanggal';
import { erBadge } from '../../composables/expenseReportStatus';
const props = defineProps<{ filters: Record<string, string>; counts: { menunggu: number; kasbon_pr: number | null }; canVerify: boolean; sumber: 'program' | 'kasbon_pr' }>();
// Dua sumber dalam satu menu (ESP-FR-23): laporan program dan Expense Report Kasbon PR.
const sumber = ref<'program' | 'kasbon_pr'>(props.counts.kasbon_pr === null ? 'program' : props.sumber);
const kpr = reactive({ q: '', status: '' });
const f = reactive({ q: '', status: '', ...props.filters });
const go = () => router.get(appUrl('/expense-report/verifikasi'), f, { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.status, go);
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));
</script>
<template>
    <Head title="Verifikasi Pengembalian Kasbon" /><AppLayout title="Verifikasi Pengembalian Kasbon" full-width>
        <PageHead title="Verifikasi Pengembalian Kasbon" :description="`${counts.menunggu + (counts.kasbon_pr ?? 0)} bukti menunggu verifikasi`" />
        <p v-if="!canVerify" class="notice">Anda dapat melihat daftar, tetapi tidak memiliki hak Manage untuk memverifikasi.</p>
        <div v-if="counts.kasbon_pr !== null" class="vf-tabs" role="group" aria-label="Sumber laporan">
            <button type="button" :class="{ on: sumber === 'program' }" :aria-pressed="sumber === 'program'" @click="sumber = 'program'">Pengajuan Biaya ({{ counts.menunggu }})</button>
            <button type="button" :class="{ on: sumber === 'kasbon_pr' }" :aria-pressed="sumber === 'kasbon_pr'" @click="sumber = 'kasbon_pr'">Kasbon PR ({{ counts.kasbon_pr }})</button>
        </div>
        <div v-if="sumber === 'kasbon_pr'" class="batch-card"><div class="filters"><label class="grow">Cari<input v-model="kpr.q" type="search" maxlength="100" placeholder="Cari expense, kasbon, pemohon…" /></label>
            <label>Status<select v-model="kpr.status"><option value="">Semua</option><option value="verif">Menunggu Verifikasi</option><option value="selesai">Terverifikasi</option></select></label></div>
            <ServerTable key="kpr" :url="appUrl('/expense/verifikasi/data')" label="Verifikasi Pengembalian Kasbon PR" :keyword="kpr.q" :filters="{ status: kpr.status }" :columns="['No','Expense / Kasbon','Sisa Kasbon','Status','Pemohon','Keperluan','Bukti Dikirim','Catatan Finance','Tindak Lanjut'].map((t, i) => ({ title: t, orderable: false, className: i === 2 ? 'dt-body-right' : undefined }))" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.no_doc }}</span><small>{{ row.no_kasbon }}</small></template>
                <template #cell-2="{ row }">{{ money(row.selisih) }}<small v-if="Number(row.kembali_nominal) !== Number(row.selisih)" class="vf-beda">Ditransfer {{ money(row.kembali_nominal) }}</small></template>
                <template #cell-3="{ row }"><span class="badge" :class="row.kembali_status === 'selesai' ? 'st-disetujui' : 'st-menunggu'">{{ row.kembali_status === 'selesai' ? 'Terverifikasi' : 'Menunggu Verifikasi' }}</span></template>
                <template #cell-4="{ row }">{{ row.nama }}</template><template #cell-5="{ row }">{{ row.informasi }}</template><template #cell-6="{ row }">{{ tglWaktu(row.kembali_upload_date) || '—' }}<small>{{ row.kembali_bank }}</small></template><template #cell-7="{ row }">{{ row.kembali_catatan || '—' }}</template>
                <template #cell-8="{ row }"><Link class="btn sm" :class="row.can_verify ? 'btn-accent' : 'btn-outline'" :href="appUrl(`/expense/${row.id}/pengembalian?dari=verifikasi`)">{{ row.can_verify ? 'Verifikasi' : 'Lihat' }}</Link></template>
            </ServerTable></div>
        <div v-else class="batch-card"><div class="filters"><label class="grow">Cari<input v-model="f.q" type="search" maxlength="100" placeholder="Cari expense, kasbon, pemohon…" /></label>
            <label>Status<select v-model="f.status"><option value="">Semua</option><option value="menunggu_verifikasi">Menunggu Verifikasi</option><option value="selesai">Terverifikasi</option></select></label></div>
            <ServerTable :url="appUrl('/expense-report/verifikasi/data')" label="Verifikasi Pengembalian Kasbon" :keyword="filters.q || ''" :filters="filters" :columns="[{title:'No',orderable:false},{title:'Expense / Kasbon',orderable:true},{title:'Sisa Kasbon',orderable:true,className:'dt-body-right'},{title:'Status',orderable:true},{title:'Pemohon',orderable:true},{title:'Keperluan',orderable:true},{title:'Bukti Dikirim',orderable:true},{title:'Catatan Finance',orderable:true},{title:'Tindak Lanjut',orderable:false}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.nomor }}</span><small>{{ row.nomor_kasbon }}</small></template><template #cell-2="{ row }">{{ money(row.selisih) }}</template>
                <template #cell-3="{ row }"><span class="badge" :class="erBadge[row.status]">{{ row.status === 'menunggu_verifikasi' ? 'Menunggu Verifikasi' : row.status === 'selesai' ? 'Terverifikasi' : 'Perlu Upload' }}</span></template>
                <template #cell-4="{ row }">{{ row.pemohon }}</template><template #cell-5="{ row }">{{ row.keterangan }}</template><template #cell-6="{ row }">{{ tglWaktu(row.kembali_upload_date) || '—' }}<small>{{ row.kembali_bank }}</small></template><template #cell-7="{ row }">{{ row.catatan_verifikasi || '—' }}</template>
                <template #cell-8="{ row }"><Link class="btn sm" :class="row.status === 'menunggu_verifikasi' && canVerify ? 'btn-accent' : 'btn-outline'" :href="appUrl(`/expense-report/verifikasi/${row.id}`)">{{ row.status === 'menunggu_verifikasi' && canVerify ? 'Verifikasi' : 'Lihat' }}</Link></template>
            </ServerTable></div>
    </AppLayout>
</template>
<style scoped>
.vf-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.vf-tabs button { min-height: 40px; margin: 0; padding: 6px 16px; border: 1px solid var(--line); border-radius: 20px; background: #fff; color: var(--navy); cursor: pointer; }
.vf-tabs button.on { background: var(--navy); border-color: var(--navy); color: #fff; }
.vf-beda { display: block; color: #9C2636; }
</style>
