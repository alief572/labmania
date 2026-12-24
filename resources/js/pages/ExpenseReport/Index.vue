<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, shallowRef, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { rangeSingkat, tglPanjang, tglWaktu } from '../../composables/tanggal';
import { erBadge } from '../../composables/expenseReportStatus';
type Row = { id: number; id_pengajuan: number; nomor: string; tanggal: string; nomor_kasbon: string; program_nomor: string; judul: string; pemohon: string; approver: string | null; approved_date: string | null; keterangan: string; alasan_tolak: string | null; catatan_verifikasi: string | null;
    total_realisasi: string; selisih: string; status: string; status_label: string; own: boolean; reimburse_date: string | null; terlambat?: boolean; reimburse_keterangan: string | null };
const props = defineProps<{ tab: string; filters: Record<string, string>; counts: Record<string, number>; canAdd: boolean; canPay: boolean }>();
const tableCounts = shallowRef(props.counts);
const f = reactive({ q: '', status: '', ...props.filters });
const go = () => router.get(appUrl('/expense-report'), { ...f, tab: props.tab }, { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.status, () => { clearTimeout(timer); go(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));
const statusOptions: [string, string][] = [['', 'Semua status'], ['menunggu', 'Menunggu Approval Finance'], ['ditolak', 'Ditolak'], ['menunggu_pengembalian', 'Menunggu Pengembalian'], ['menunggu_verifikasi', 'Menunggu Verifikasi'], ['menunggu_reimburse', 'Menunggu Dibayar'], ['selesai', 'Disetujui']];
const pills: Record<string, [string, string][]> = {
    pengembalian: [['menunggu_pengembalian', 'Perlu Upload'], ['menunggu_verifikasi', 'Menunggu Verifikasi'], ['selesai', 'Selesai']],
    reimburse: [['menunggu_reimburse', 'Menunggu Dibayar'], ['selesai', 'Dibayar']],
};
const judul: Record<string, string> = { laporan: 'Daftar Laporan & Pertanggungjawaban Expense', pengembalian: 'Daftar Piutang Kelebihan Kasbon', reimburse: 'Monitoring Lebih Expense (Reimburse ke Pemohon)' };
const loaded = (result: { meta?: { counts?: Record<string, number> } }) => { if (result.meta?.counts) tableCounts.value = result.meta.counts; };
const cols = (titles: string[]) => titles.map(title => ({ title, orderable: false, className: /Total|Kelebihan|Hutang/.test(title) ? 'dt-body-right' : '' }));
const tgl = (iso?: string | null) => (iso ? rangeSingkat(iso) : '—');
</script>
<template>
    <Head title="Expense Report" /><AppLayout title="Expense Report" full-width>
        <PageHead title="Expense Report" />
        <div class="batch-card">
            <nav class="tabs" aria-label="Expense Report">
                <Link :href="appUrl('/expense-report')" :aria-current="tab === 'laporan' ? 'page' : undefined">Laporan Expense</Link>
                <Link :href="appUrl('/expense-report?tab=pengembalian')" :aria-current="tab === 'pengembalian' ? 'page' : undefined">Pengembalian Kasbon<span v-if="tableCounts.pengembalian" class="nav-count">{{ tableCounts.pengembalian }}</span></Link>
                <Link :href="appUrl('/expense-report?tab=reimburse')" :aria-current="tab === 'reimburse' ? 'page' : undefined">Lebih Expense (Reimburse ke Pemohon)<span v-if="tableCounts.reimburse" class="nav-count">{{ tableCounts.reimburse }}</span></Link>
            </nav>
            <div class="er-head"><b>{{ judul[tab] }}</b><Link v-if="tab === 'laporan' && canAdd" class="btn btn-accent" :href="appUrl('/expense-report/create')">+ Tambah Expense Report</Link></div>
            <div v-if="pills[tab]" class="er-pills" role="group" aria-label="Status">
                <button v-for="[v, l] in pills[tab]" :key="v" type="button" class="er-pill" :class="{ on: f.status === v }" :aria-pressed="f.status === v" @click="f.status = v">{{ l }} <span class="nav-count">{{ tableCounts[`${tab}_${v}`] ?? 0 }}</span></button>
            </div>
            <div class="toolbar">
                <label class="search"><span class="sr-only">Cari Expense Report</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor expense, kasbon, program, pemohon…" /></label>
                <label v-if="tab === 'laporan'" class="pb-filter"><span class="sr-only">Status</span><select v-model="f.status"><option v-for="[v, l] in statusOptions" :key="v" :value="v">{{ l }}</option></select></label>
            </div>
            <ServerTable v-if="tab === 'laporan'" :url="appUrl('/expense-report/data')" label="Laporan Expense" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['No', 'No Expense / Tanggal', 'Nomor Program / No Kasbon', 'Nama Pemohon', 'Total Realisasi', 'Approval / Date', 'Keterangan', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code er-no">{{ row.nomor }}</span><small>{{ tgl(row.tanggal) }}</small><span v-if="row.terlambat" class="badge st-ditolak" title="Dilaporkan lebih dari 7 hari setelah acara selesai">Terlambat</span></template>
                <template #cell-2="{ row }"><span class="code er-no">{{ row.program_nomor }}</span><br><span class="er-tag">{{ row.nomor_kasbon }}</span></template>
                <template #cell-3="{ row }">{{ row.pemohon }}</template>
                <template #cell-4="{ row }">{{ money(row.total_realisasi) }}</template>
                <template #cell-5="{ row }"><template v-if="row.approver">{{ row.approver }}<small>{{ tglWaktu(row.approved_date) }}</small></template><span v-else class="muted">-</span></template>
                <template #cell-6="{ row }"><div class="er-ket">{{ row.keterangan }}<small v-if="row.status === 'ditolak' && row.alasan_tolak" class="er-neg">Ditolak Finance: {{ row.alasan_tolak }}</small><small v-if="row.status === 'menunggu_reimburse'">Hutang expense {{ money(Math.abs(Number(row.selisih))) }} menunggu dibayar</small></div></template>
                <template #cell-7="{ row }"><span class="badge" :class="erBadge[row.status]">{{ row.status_label }}</span></template>
                <template #cell-8="{ row }"><Link v-if="row.status === 'ditolak' && row.own && canAdd" class="btn btn-accent sm" :href="appUrl(`/expense-report/kasbon/${row.id_pengajuan}/buat`)">Revisi</Link><Link v-else class="btn btn-outline sm" :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></template>
            </ServerTable>
            <ServerTable v-else-if="tab === 'pengembalian'" :url="appUrl('/expense-report/data')" label="Pengembalian Kasbon" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['No', 'No. Expense / No. Kasbon', 'Nomor Program', 'Keperluan / Keterangan', 'Tanggal Approval', 'Kelebihan Kasbon', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code er-no">{{ row.nomor }}</span><br><span class="er-tag">{{ row.nomor_kasbon }}</span></template>
                <template #cell-2="{ row }"><span class="code er-no">{{ row.program_nomor }}</span><small>{{ row.judul }}</small></template>
                <template #cell-3="{ row }"><div class="er-ket">{{ row.keterangan }}<small v-if="row.catatan_verifikasi && row.status === 'menunggu_pengembalian'" class="er-neg">Ditolak Finance: {{ row.catatan_verifikasi }}</small></div></template>
                <template #cell-4="{ row }">{{ tgl(row.approved_date) }}</template>
                <template #cell-5="{ row }">{{ money(row.selisih) }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="row.status === 'menunggu_pengembalian' ? 'st-menunggu' : erBadge[row.status]">{{ row.status === 'menunggu_pengembalian' ? 'Menunggu Pengembalian' : row.status === 'menunggu_verifikasi' ? 'Menunggu Verifikasi' : 'Selesai' }}</span></template>
                <template #cell-7="{ row }"><Link v-if="row.status === 'menunggu_pengembalian' && row.own" class="btn btn-accent sm" :href="appUrl(`/expense-report/${row.id}/pengembalian`)">Upload Bukti</Link><Link v-else class="btn btn-outline sm" :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></template>
            </ServerTable>
            <ServerTable v-else :url="appUrl('/expense-report/data')" label="Lebih Expense" :keyword="filters.q || ''" :filters="{ ...filters, tab }" :columns="cols(['No', 'No. Expense / No. Kasbon', 'Nomor Program', 'Keperluan / Pemohon', 'Tanggal Approval', 'Hutang Expense', 'Status', 'Aksi'])" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code er-no">{{ row.nomor }}</span><br><span class="er-tag">{{ row.nomor_kasbon }}</span></template>
                <template #cell-2="{ row }"><span class="code er-no">{{ row.program_nomor }}</span><small>{{ row.judul }}</small></template>
                <template #cell-3="{ row }"><div class="er-ket">{{ row.keterangan }}<small>{{ row.pemohon }}</small></div></template>
                <template #cell-4="{ row }">{{ tgl(row.approved_date) }}</template>
                <template #cell-5="{ row }">{{ money(Math.abs(Number(row.selisih))) }}</template>
                <template #cell-6="{ row }"><span class="badge" :class="erBadge[row.status]">{{ row.status === 'selesai' ? 'Dibayar' : 'Menunggu Dibayar' }}</span><small v-if="row.reimburse_date">{{ tglPanjang(row.reimburse_date) }}<template v-if="row.reimburse_keterangan"> · {{ row.reimburse_keterangan }}</template></small></template>
                <template #cell-7="{ row }"><Link v-if="row.status === 'menunggu_reimburse' && canPay" class="btn btn-accent sm" :href="appUrl(`/expense-report/${row.id}`)">Tandai Dibayar</Link><Link v-else class="btn btn-outline sm" :href="appUrl(`/expense-report/${row.id}`)">Lihat</Link></template>
            </ServerTable>
            <p v-if="tab === 'pengembalian'" class="hint er-note">Piutang muncul setelah laporan lebih kasbon disetujui Finance. Pemohon hanya melihat laporannya sendiri.</p>
            <p v-else-if="tab === 'reimburse'" class="hint er-note">Lebih expense dibayar ke rekening kasbon pemohon. Sementara ditandai dibayar oleh Finance sampai menu payment dibuat.</p>
        </div>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css: .er-card-h, .er-pills, .er-tag. */
.pb-filter { flex: 0 1 260px; min-width: 200px; }
.toolbar { align-items: center; }
.er-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 4px; }
.er-pills { display: flex; flex-wrap: wrap; gap: 8px; padding: 8px 16px 0; }
.er-pill { border: 1px solid var(--line); border-radius: 999px; background: #fff; padding: 4px 12px; font-size: 13px; cursor: pointer; }
.er-pill.on { background: var(--navy-50); border-color: var(--navy); color: var(--navy); font-weight: 700; }
.er-note { margin: 0; padding: 0 16px 14px; }
.batch-card :deep(.er-no) { white-space: nowrap; }
.batch-card :deep(.er-tag) { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.batch-card :deep(.er-ket) { max-width: 260px; overflow-wrap: anywhere; }
.batch-card :deep(.er-neg) { color: var(--orange-600); }
</style>
