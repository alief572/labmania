<script setup lang="ts">
// Record Request Payment (RP-FR-12, RP-FR-13): riwayat batch yang sudah diputuskan, per batch dan per pengajuan. Baca saja.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL, KEPUTUSAN_LABEL, TRANSFER_STATUS } from '../../types/requestPayment';

const props = defineProps<{ filters: Record<string, string> }>();
const f = reactive({ tab: 'batch', q: '', keputusan: '', status: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
function visit(extra: Record<string, string> = {}) { router.get(appUrl('/record-request-payment'), { ...f, ...extra }, { preserveState: true, preserveScroll: true, replace: true }); }
watch(() => [f.q, f.keputusan, f.status, f.dari, f.sampai], () => { clearTimeout(timer); timer = setTimeout(() => visit(), 300); });
onBeforeUnmount(() => clearTimeout(timer));
function pick(tab: 'batch' | 'pengajuan' | 'transfer') { f.tab = tab; f.keputusan = tab === 'pengajuan' ? f.keputusan : ''; f.status = tab === 'transfer' ? f.status : ''; visit({ tab }); }
const batchColumns = ['#', 'Nomor Batch', 'Diajukan', 'Diputuskan', 'Pengaju', 'Pemutus', 'Pengajuan', 'Disetujui', 'Ditolak', 'Transfer', 'Total Dibayarkan', 'Total Keluar Bank', 'Action'].map(title => ({ title, orderable: false }));
const transferColumns = ['#', 'Batch', 'Diputuskan', 'Transfer', 'Penerima', 'Bank', 'No. Rekening', 'Pengajuan', 'Dibayarkan (Disetujui)', 'Admin', 'Ditanggung', 'Ke Penerima', 'Keluar Bank', 'Status', 'Action'].map(title => ({ title, orderable: false }));
const itemColumns = ['#', 'Nomor Pengajuan', 'Batch', 'Jenis', 'Pemohon', 'Deskripsi', 'Tgl Bayar', 'DPP', 'PPN', 'PPh', 'Dibayarkan', 'Keputusan', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="Record Request Payment" /><AppLayout title="Record Request Payment" full-width>
        <PageHead title="Record Request Payment" />
        <p class="notice">Riwayat batch yang sudah diputuskan. Nilai pajak dan dibayarkan adalah nilai <strong>saat diajukan</strong>.</p>
        <div class="batch-card">
            <nav class="tabs" aria-label="Tampilan Record">
                <button type="button" :class="{ active: f.tab === 'batch' }" :aria-current="f.tab === 'batch' ? 'page' : undefined" @click="pick('batch')">Per Batch</button>
                <button type="button" :class="{ active: f.tab === 'pengajuan' }" :aria-current="f.tab === 'pengajuan' ? 'page' : undefined" @click="pick('pengajuan')">Per Pengajuan</button>
                <button type="button" :class="{ active: f.tab === 'transfer' }" :aria-current="f.tab === 'transfer' ? 'page' : undefined" @click="pick('transfer')">Per Transfer</button>
            </nav>
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor, pemohon, deskripsi…" /></label>
                <label v-if="f.tab === 'pengajuan'"><span class="sr-only">Filter keputusan</span><select v-model="f.keputusan" class="input sm"><option value="">Semua keputusan</option><option value="disetujui">Disetujui</option><option value="ditolak">Ditolak</option></select></label>
                <label v-if="f.tab === 'transfer'"><span class="sr-only">Filter status transfer</span><select v-model="f.status" class="input sm"><option value="">Semua status</option><option value="disetujui">Disetujui</option><option value="dibatalkan">Dibatalkan</option></select></label>
                <div class="rp-range" role="group" aria-label="Tanggal diputuskan">
                    <span>Tanggal diputuskan</span>
                    <input v-model="f.dari" class="input sm" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" />
                    <span aria-hidden="true">–</span>
                    <input v-model="f.sampai" class="input sm" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" />
                </div>
            </form>
            <ServerTable v-if="f.tab === 'batch'" key="batch" :url="appUrl('/record-request-payment/data')" label="Record per batch" :keyword="filters.q || ''" :filters="filters" :columns="batchColumns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-2="{ row }">{{ tanggal(row.submitted_date) }}</template>
                <template #cell-3="{ row }">{{ tanggal(row.decided_date) }}</template>
                <template #cell-4="{ row }">{{ row.pengaju || '—' }}</template>
                <template #cell-5="{ row }">{{ row.pemutus || '—' }}</template>
                <template #cell-6="{ row }">{{ row.jumlah_dokumen }}</template>
                <template #cell-7="{ row }">{{ row.jumlah_setuju }}</template>
                <template #cell-8="{ row }">{{ row.jumlah_tolak }}</template>
                <template #cell-9="{ row }">{{ row.transfer_setuju }}/{{ row.jumlah_transfer }}</template>
                <template #cell-10="{ row }"><span class="num">{{ rupiah(Number(row.total_dibayarkan)) }}</span></template>
                <template #cell-11="{ row }"><b class="num">{{ rupiah(Number(row.total_keluar_bank)) }}</b></template>
                <template #cell-12="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id}`)">Lihat</Link></template>
            </ServerTable>
            <ServerTable v-else-if="f.tab === 'pengajuan'" key="pengajuan" :url="appUrl('/record-request-payment/data')" label="Record per pengajuan" :keyword="filters.q || ''" :filters="filters" :columns="itemColumns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-2="{ row }">{{ row.batch }}</template>
                <template #cell-3="{ row }"><span class="badge st-final">{{ JENIS_LABEL[row.jenis] ?? row.jenis }}</span></template>
                <template #cell-4="{ row }">{{ row.pemohon || '—' }}</template>
                <template #cell-5="{ row }">{{ row.deskripsi }}</template>
                <template #cell-6="{ row }">{{ row.keputusan === 'disetujui' ? tanggal(row.paid_date) : '—' }}</template>
                <template #cell-7="{ row }"><span class="num">{{ rupiah(Number(row.dpp)) }}</span></template>
                <template #cell-8="{ row }"><span class="num">{{ rupiah(Number(row.nilai_ppn)) }}</span></template>
                <template #cell-9="{ row }"><span class="num">{{ rupiah(Number(row.nilai_pph)) }}</span></template>
                <template #cell-10="{ row }"><span class="num">{{ rupiah(Number(row.dibayarkan)) }}</span></template>
                <template #cell-11="{ row }"><span class="badge" :class="row.keputusan === 'ditolak' ? 'st-ditolak' : 'st-disetujui'">{{ KEPUTUSAN_LABEL[row.keputusan] }}</span><small v-if="row.alasan_tolak" class="rp-reject">{{ row.alasan_tolak }}</small></template>
                <template #cell-12="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id_batch}`)">Lihat batch</Link></template>
            </ServerTable>
            <ServerTable v-else key="transfer" :url="appUrl('/record-request-payment/data')" label="Record per transfer" :keyword="filters.q || ''" :filters="filters" :columns="transferColumns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.batch }}</b></span></template>
                <template #cell-2="{ row }">{{ tanggal(row.decided_date) }}</template>
                <template #cell-3="{ row }">Transfer {{ row.urutan }}</template>
                <template #cell-4="{ row }">{{ row.nama }}</template>
                <template #cell-5="{ row }">{{ row.bank }}</template>
                <template #cell-6="{ row }">{{ row.no_rek }}</template>
                <template #cell-7="{ row }">{{ row.jumlah_dokumen }}</template>
                <template #cell-8="{ row }"><span class="num">{{ rupiah(Number(row.net_disetujui)) }}</span></template>
                <template #cell-9="{ row }"><span class="num">{{ Number(row.admin) ? rupiah(Number(row.admin)) : '-' }}</span></template>
                <template #cell-10="{ row }">{{ Number(row.admin) ? BEARER_LABEL[row.bearer] : '-' }}</template>
                <template #cell-11="{ row }"><span class="num">{{ rupiah(Number(row.transfer)) }}</span></template>
                <template #cell-12="{ row }"><b class="num">{{ rupiah(Number(row.bank_total)) }}</b></template>
                <template #cell-13="{ row }"><span class="badge" :class="row.status === 'dibatalkan' ? 'st-ditolak' : 'st-disetujui'">{{ TRANSFER_STATUS[row.status] }}</span></template>
                <template #cell-14="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id_batch}`)">Lihat batch</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; }
.rp-reject { display: block; color: #9C2636; }
</style>
