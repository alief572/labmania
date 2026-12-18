<script setup lang="ts">
// Payment (PAY-FR-01, PAY-FR-12), susunan mengikuti Payment List Sendigs: daftar payment (No Payment, No Dokumen, Tgl Bayar, Requestor/Supplier,
// Nilai Bayar, Keterangan, Option). Tab Antrean Bayar (hak Tambah) berisi transfer yang siap dibayar; Record Payment ada di kepala halaman.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL } from '../../types/requestPayment';

const props = defineProps<{ filters: Record<string, string>; canPay: boolean; canRecord: boolean }>();
const f = reactive({ tab: 'riwayat', q: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
function visit(extra: Record<string, string> = {}) { router.get(appUrl('/payment'), { ...f, ...extra }, { preserveState: true, preserveScroll: true, replace: true }); }
watch(() => [f.q, f.dari, f.sampai], () => { clearTimeout(timer); timer = setTimeout(() => visit(), 300); });
onBeforeUnmount(() => clearTimeout(timer));
function pick(tab: 'antrean' | 'riwayat') { f.tab = tab; visit({ tab }); }
const queueColumns = ['Batch', 'Transfer', 'Penerima', 'Rekening Tujuan', 'Dokumen', 'Total Dibayarkan', 'Admin', 'Ke Penerima', 'Keluar Bank', 'Option'].map(title => ({ title, orderable: false }));
const historyColumns = ['No Payment', 'No Dokumen', 'Tgl Bayar', 'Requestor / Supplier', 'Nilai Bayar', 'Keterangan', 'Option'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="Payment" /><AppLayout title="Payment" full-width>
        <PageHead title="Payment" :description="f.tab === 'antrean' ? 'Transfer yang sudah disetujui dan belum dibayar. Satu transfer dibayar sebagai satu payment.' : 'Daftar payment yang sudah disimpan beserta nomor BBK.'">
            <Link v-if="canRecord" class="btn btn-outline" :href="appUrl('/record-payment')">Record Payment</Link>
        </PageHead>
        <div v-if="!canPay" class="notice"><span>Anda dapat melihat daftar, tetapi tidak punya hak <b>Tambah</b> pada menu ini (Role &amp; Permission).</span></div>
        <div class="batch-card">
            <nav class="tabs" aria-label="Tampilan Payment">
                <button type="button" :class="{ active: f.tab === 'riwayat' }" :aria-current="f.tab === 'riwayat' ? 'page' : undefined" @click="pick('riwayat')">Payment List</button>
                <button v-if="canPay" type="button" :class="{ active: f.tab === 'antrean' }" :aria-current="f.tab === 'antrean' ? 'page' : undefined" @click="pick('antrean')">Antrean Bayar</button>
            </nav>
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" :placeholder="f.tab === 'antrean' ? 'Cari batch, penerima, bank, no. rekening…' : 'Cari no. payment, batch, penerima, keterangan…'" /></label>
                <div class="rp-range" role="group" :aria-label="f.tab === 'antrean' ? 'Tanggal diputuskan' : 'Tanggal bayar'">
                    <span>{{ f.tab === 'antrean' ? 'Tanggal diputuskan' : 'Tanggal bayar' }}</span>
                    <input v-model="f.dari" class="input sm" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" />
                    <span aria-hidden="true">–</span>
                    <input v-model="f.sampai" class="input sm" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" />
                </div>
            </form>
            <ServerTable v-if="f.tab === 'antrean'" key="antrean" :url="appUrl('/payment/data')" label="Antrean bayar" :keyword="filters.q || ''" :filters="filters" :columns="queueColumns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="code"><b>{{ row.batch }}</b></span><small class="rp-sub">Diputuskan {{ tanggal(row.decided_date) }}</small></template>
                <template #cell-1="{ row }">Transfer {{ row.urutan }}</template>
                <template #cell-2="{ row }">{{ row.nama }}</template>
                <template #cell-3="{ row }">{{ row.bank }}<small class="rp-sub">{{ row.no_rek }}</small></template>
                <template #cell-4="{ row }">{{ row.jumlah_dokumen }}</template>
                <template #cell-5="{ row }"><span class="num">{{ rupiah(Number(row.net)) }}</span></template>
                <template #cell-6="{ row }"><span class="num">{{ Number(row.admin) ? rupiah(Number(row.admin)) : '-' }}</span><small v-if="Number(row.admin)" class="rp-sub">Ditanggung {{ BEARER_LABEL[row.bearer] }}</small></template>
                <template #cell-7="{ row }"><span class="num">{{ rupiah(Number(row.transfer)) }}</span></template>
                <template #cell-8="{ row }"><b class="num">{{ rupiah(Number(row.bank_total)) }}</b></template>
                <template #cell-9="{ row }"><Link v-if="canPay" class="btn btn-accent sm" :href="appUrl(`/payment/bayar/${row.id}`)">Bayar</Link><span v-else class="muted">—</span></template>
            </ServerTable>
            <ServerTable v-else key="riwayat" :url="appUrl('/payment/data')" label="Payment list" :keyword="filters.q || ''" :filters="filters" :columns="historyColumns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="code"><b>{{ row.no_payment }}</b></span><small class="rp-sub">{{ row.bbk_no }}</small></template>
                <template #cell-1="{ row }">{{ row.batch }}<small class="rp-sub">Transfer {{ row.urutan }} · {{ row.jumlah_dokumen }} dokumen</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_bayar) }}</template>
                <template #cell-3="{ row }">{{ row.nama }}<small class="rp-sub">{{ row.bank_tujuan }}</small></template>
                <template #cell-4="{ row }"><b class="num">{{ rupiah(Number(row.payment_bank) + Number(row.bank_charge)) }}</b><small v-if="Number(row.bank_charge)" class="rp-sub">Biaya bank {{ rupiah(Number(row.bank_charge)) }}</small></template>
                <template #cell-5="{ row }">{{ row.keterangan || '—' }}<small v-if="row.ada_perbedaan" class="rp-sub diff">Berbeda dari rencana</small></template>
                <template #cell-6="{ row }"><Link v-if="canRecord" class="btn btn-outline sm" :href="appUrl(`/record-payment/${row.id}`)">View</Link><span v-else class="muted">—</span></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; white-space: nowrap; }
.rp-sub { display: block; margin-top: 2px; color: var(--ink-70); font-size: 12px; }
.rp-sub.diff { color: #9C2636; font-weight: 600; }
</style>
