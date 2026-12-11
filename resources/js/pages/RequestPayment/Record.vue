<script setup lang="ts">
// Record Request Payment (RP-FR-12, RP-FR-13), susunan mengikuti layar Record Sendigs: tab Pengajuan Baru (Batch) dan Per Transaksi (Approved). Baca saja;
// nilai pajak dan dibayarkan adalah nilai saat diajukan. Detail batch (rincian transfer dan keputusan) dibuka lewat tombol View.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { JENIS_LABEL } from '../../types/requestPayment';

const props = defineProps<{ filters: Record<string, string> }>();
const f = reactive({ tab: 'batch', q: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
function visit(extra: Record<string, string> = {}) { router.get(appUrl('/record-request-payment'), { ...f, ...extra }, { preserveState: true, preserveScroll: true, replace: true }); }
watch(() => [f.q, f.dari, f.sampai], () => { clearTimeout(timer); timer = setTimeout(() => visit(), 300); });
onBeforeUnmount(() => clearTimeout(timer));
function pick(tab: 'batch' | 'pengajuan') { f.tab = tab; visit({ tab }); }
// Tab Per Transaksi hanya memuat pengajuan yang disetujui.
const itemFilters = () => ({ ...props.filters, keputusan: 'disetujui' });
const exportUrl = computed(() => appUrl(`/record-request-payment/export-item?${new URLSearchParams(Object.fromEntries(Object.entries({ q: f.q, dari: f.dari, sampai: f.sampai, keputusan: 'disetujui' }).filter(([, v]) => v))).toString()}`));
const waktu = (v: string | null) => (v ? `${tanggal(v)} ${v.slice(11, 16)}` : '—');
const batchColumns = ['No. Pengajuan', 'Tanggal Pengajuan', 'Tanggal Diputuskan', 'Jumlah Transfer', 'Total Dibayarkan', 'Status', 'Action'].map(title => ({ title, orderable: false }));
const itemColumns = ['No. Dokumen', 'Batch', 'Kategori', 'Pemohon', 'Deskripsi', 'Tanggal Bayar', 'DPP', 'PPN', 'PPh', 'Dibayarkan', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="Record Request Payment" /><AppLayout title="Record Request Payment" full-width>
        <PageHead title="Record Request Payment"><a v-if="f.tab === 'pengajuan'" class="btn btn-outline" :href="exportUrl">Export Excel</a></PageHead>
        <div class="batch-card">
            <nav class="tabs" aria-label="Tampilan Record">
                <button type="button" :class="{ active: f.tab === 'batch' }" :aria-current="f.tab === 'batch' ? 'page' : undefined" @click="pick('batch')">Pengajuan Baru (Batch)</button>
                <button type="button" :class="{ active: f.tab === 'pengajuan' }" :aria-current="f.tab === 'pengajuan' ? 'page' : undefined" @click="pick('pengajuan')">Per Transaksi (Approved)</button>
            </nav>
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <p class="rp-intro muted">{{ f.tab === 'batch' ? 'Riwayat seluruh batch pengajuan yang sudah diputuskan (final).' : 'Riwayat transaksi semua sumber (Pengajuan Biaya, Kasbon PR, Expense, Transport, Periodik, Refill) yang disetujui; tanggal bayar terisi setelah dibayar di Payment.' }}</p>
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" :placeholder="f.tab === 'batch' ? 'Cari no. pengajuan atau pengaju…' : 'Cari no. pengajuan, batch, pemohon, deskripsi…'" /></label>
                <div class="rp-range" role="group" aria-label="Tanggal diputuskan">
                    <span>Tanggal diputuskan</span>
                    <input v-model="f.dari" class="input sm" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" />
                    <span aria-hidden="true">–</span>
                    <input v-model="f.sampai" class="input sm" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" />
                </div>
            </form>
            <ServerTable v-if="f.tab === 'batch'" key="batch" :url="appUrl('/record-request-payment/data')" label="Record per batch" :keyword="filters.q || ''" :filters="filters" :columns="batchColumns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-1="{ row }">{{ waktu(row.submitted_date) }}</template>
                <template #cell-2="{ row }">{{ waktu(row.decided_date) }}</template>
                <template #cell-3="{ row }">{{ row.jumlah_transfer }}<small v-if="Number(row.transfer_setuju) !== Number(row.jumlah_transfer)" class="rp-sub">{{ row.transfer_setuju }} disetujui</small></template>
                <template #cell-4="{ row }"><span class="num">{{ rupiah(Number(row.total_dibayarkan)) }}</span></template>
                <template #cell-5="{ row }"><span class="badge st-disetujui">Selesai</span><small class="rp-sub">{{ row.jumlah_setuju }} dokumen disetujui<template v-if="Number(row.jumlah_tolak)"> · {{ row.jumlah_tolak }} ditolak</template></small></template>
                <template #cell-6="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id}`)">View</Link></template>
            </ServerTable>
            <ServerTable v-else key="pengajuan" :url="appUrl('/record-request-payment/data')" label="Record per transaksi" :keyword="filters.q || ''" :filters="itemFilters()" :columns="itemColumns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-1="{ row }">{{ row.batch }}</template>
                <template #cell-2="{ row }"><span class="badge st-final">{{ JENIS_LABEL[row.jenis] ?? row.jenis }}</span></template>
                <template #cell-3="{ row }">{{ row.pemohon || '—' }}</template>
                <template #cell-4="{ row }">{{ row.deskripsi }}</template>
                <template #cell-5="{ row }">{{ tanggal(row.paid_date) }}</template>
                <template #cell-6="{ row }"><span class="num">{{ rupiah(Number(row.dpp)) }}</span></template>
                <template #cell-7="{ row }"><span class="num">{{ Number(row.nilai_ppn) ? rupiah(Number(row.nilai_ppn)) : '-' }}</span></template>
                <template #cell-8="{ row }"><span class="num">{{ Number(row.nilai_pph) ? rupiah(Number(row.nilai_pph)) : '-' }}</span></template>
                <template #cell-9="{ row }"><b class="num">{{ rupiah(Number(row.dibayarkan)) }}</b></template>
                <template #cell-10="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id_batch}`)">View</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; }
.rp-intro { flex: 1 1 100%; margin: 0; }
.rp-sub { display: block; margin-top: 2px; color: var(--ink-70); font-size: 12px; }
</style>
