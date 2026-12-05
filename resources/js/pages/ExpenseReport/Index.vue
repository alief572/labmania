<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, shallowRef, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
type Row = { id: number; nomor: string; tanggal: string; nomor_kasbon: string; program_nomor: string; judul: string; pemohon: string; approver: string | null; approved_date: string | null; keterangan: string; alasan_tolak: string | null; catatan_verifikasi: string | null;
    total_realisasi: string; selisih: string; status: string; status_label: string; own: boolean; reimburse_date: string | null; reimburse_keterangan: string | null };
const props = defineProps<{ tab: string; filters: Record<string, string>; counts: Record<string, number>; canAdd: boolean; canPay: boolean }>();
const tableCounts = shallowRef(props.counts);
const f = reactive({ q: '', status: '', ...props.filters });
const go = () => router.get(appUrl('/expense-report'), { ...f, tab: props.tab }, { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.status, () => { clearTimeout(timer); go(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));
const statusPills: Record<string, [string, string][]> = {
    pengembalian: [['', 'Semua'], ['menunggu_pengembalian', 'Perlu Upload'], ['menunggu_verifikasi', 'Menunggu Verifikasi'], ['selesai', 'Selesai']],
    reimburse: [['', 'Semua'], ['menunggu_reimburse', 'Menunggu Dibayar'], ['selesai', 'Dibayar']],
    laporan: [['', 'Semua status'], ['menunggu', 'Menunggu Approval Finance'], ['ditolak', 'Ditolak'], ['menunggu_pengembalian', 'Menunggu Pengembalian'], ['menunggu_verifikasi', 'Menunggu Verifikasi'], ['menunggu_reimburse', 'Menunggu Dibayar'], ['selesai', 'Disetujui']],
};
const loaded = (result: { meta?: { counts?: Record<string, number> } }) => { if (result.meta?.counts) tableCounts.value = result.meta.counts; };
const cols = (titles: string[]) => titles.map((title, i) => ({ title, orderable: false, className: /Total|Kelebihan|Hutang/.test(title) ? 'dt-body-right' : '' , i }));
</script>
<template>
    <Head title="Expense Report" /><AppLayout title="Expense Report" full-width>
        <PageHead title="Expense Report"><Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/expense-report/create')">+ Tambah Expense Report</Link></PageHead>
        <div class="batch-card">
            <nav class="tabs" aria-label="Expense Report">
                <Link :href="appUrl('/expense-report')" :aria-current="tab === 'laporan' ? 'page' : undefined">Laporan Expense</Link>
                <Link :href="appUrl('/expense-report?tab=pengembalian')" :aria-current="tab === 'pengembalian' ? 'page' : undefined">Pengembalian Kasbon<span v-if="tableCounts.pengembalian" class="nav-count">{{ tableCounts.pengembalian }}</span></Link>
                <Link :href="appUrl('/expense-report?tab=reimburse')" :aria-current="tab === 'reimburse' ? 'page' : undefined">Lebih Expense (Reimburse ke Pemohon)<span v-if="tableCounts.reimburse" class="nav-count">{{ tableCounts.reimburse }}</span></Link>
            </nav>
            <div class="toolbar">
                <label class="search"><span class="sr-only">Cari Expense Report</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor expense, program, kasbon, pemohon…" /></label>
                <label class="pb-filter"><span class="sr-only">Status</span><select v-model="f.status"><option v-for="[v, l] in statusPills[tab]" :key="v" :value="v">{{ l }}</option></select></label>
            </div>
            <ServerTable v-if="tab === 'laporan'" :url="appUrl('/expense-report/data')" label="Laporan Expense" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['#', 'No Expense', 'Tanggal', 'Nomor Program', 'No Kasbon', 'Nama Pemohon', 'Total Realisasi', 'Approval', 'Approval Date', 'Keterangan', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.nomor }}</span></template><template #cell-2="{ row }">{{ row.tanggal }}</template>
                <template #cell-3="{ row }"><span class="code">{{ row.program_nomor }}</span><small>{{ row.judul }}</small></template><template #cell-4="{ row }">{{ row.nomor_kasbon }}</template><template #cell-5="{ row }">{{ row.pemohon }}</template>
                <template #cell-6="{ row }">{{ money(row.total_realisasi) }}</template><template #cell-7="{ row }">{{ row.approver || '—' }}</template><template #cell-8="{ row }">{{ row.approved_date?.slice(0, 16) || '—' }}</template>
                <template #cell-9="{ row }">{{ row.keterangan }}<small v-if="row.status === 'ditolak' && row.alasan_tolak">Ditolak: {{ row.alasan_tolak }}</small><small v-if="row.status === 'menunggu_reimburse'">Hutang expense {{ money(Math.abs(Number(row.selisih))) }}</small></template>
                <template #cell-10="{ row }"><span class="badge" :class="`st-${row.status.startsWith('menunggu') ? 'menunggu' : row.status}`">{{ row.status_label }}</span></template>
                <template #cell-11="{ row }"><ActionMenu><Link v-if="row.status === 'ditolak' && row.own" :href="appUrl(`/expense-report/${row.id}`)">Revisi</Link><Link v-else :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></ActionMenu></template>
            </ServerTable>
            <ServerTable v-else-if="tab === 'pengembalian'" :url="appUrl('/expense-report/data')" label="Pengembalian Kasbon" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['#', 'No. Expense', 'No. Kasbon', 'Nomor Program', 'Keperluan / Keterangan', 'Tanggal Approval', 'Kelebihan Kasbon', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.nomor }}</span></template><template #cell-2="{ row }">{{ row.nomor_kasbon }}</template><template #cell-3="{ row }"><span class="code">{{ row.program_nomor }}</span></template>
                <template #cell-4="{ row }">{{ row.keterangan }}<small v-if="row.catatan_verifikasi && row.status === 'menunggu_pengembalian'">Bukti ditolak: {{ row.catatan_verifikasi }}</small></template><template #cell-5="{ row }">{{ row.approved_date?.slice(0, 10) || '—' }}</template>
                <template #cell-6="{ row }">{{ money(row.selisih) }}</template><template #cell-7="{ row }"><span class="badge" :class="`st-${row.status.startsWith('menunggu') ? 'menunggu' : row.status}`">{{ row.status === 'menunggu_pengembalian' ? 'Perlu Upload' : row.status === 'menunggu_verifikasi' ? 'Menunggu Verifikasi' : 'Selesai' }}</span></template>
                <template #cell-8="{ row }"><ActionMenu><Link v-if="row.status === 'menunggu_pengembalian' && row.own" :href="appUrl(`/expense-report/${row.id}/pengembalian`)">Upload Bukti</Link><Link :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></ActionMenu></template>
            </ServerTable>
            <ServerTable v-else :url="appUrl('/expense-report/data')" label="Lebih Expense" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['#', 'No. Expense', 'No. Kasbon', 'Nomor Program', 'Keperluan', 'Pemohon', 'Tanggal Approval', 'Hutang Expense', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template><template #cell-1="{ row }"><span class="code">{{ row.nomor }}</span></template><template #cell-2="{ row }">{{ row.nomor_kasbon }}</template><template #cell-3="{ row }"><span class="code">{{ row.program_nomor }}</span></template>
                <template #cell-4="{ row }">{{ row.keterangan }}</template><template #cell-5="{ row }">{{ row.pemohon }}</template><template #cell-6="{ row }">{{ row.approved_date?.slice(0, 10) || '—' }}</template><template #cell-7="{ row }">{{ money(Math.abs(Number(row.selisih))) }}</template>
                <template #cell-8="{ row }"><span class="badge" :class="`st-${row.status.startsWith('menunggu') ? 'menunggu' : row.status}`">{{ row.status === 'selesai' ? 'Dibayar' : 'Menunggu Dibayar' }}</span><small v-if="row.reimburse_date">{{ row.reimburse_date }}<template v-if="row.reimburse_keterangan"> · {{ row.reimburse_keterangan }}</template></small></template>
                <template #cell-9="{ row }"><ActionMenu><Link v-if="row.status === 'menunggu_reimburse' && canPay" :href="appUrl(`/expense-report/${row.id}`)">Tandai Dibayar</Link><Link :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></ActionMenu></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>
<style scoped>
.pb-filter { flex: 0 1 260px; min-width: 200px; }
.toolbar { align-items: center; }
</style>
