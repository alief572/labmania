<script setup lang="ts">
// Record Payment (PAY-FR-13, PAY-FR-16): riwayat payment dengan perbandingan rencana vs aktual. Tab Semua / Ada perbedaan / Sesuai pengajuan. Baca saja.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { ACTUAL_BEARER_LABEL } from '../../types/payment';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL } from '../../types/requestPayment';

const props = defineProps<{ filters: Record<string, string> }>();
const f = reactive({ tab: 'semua', q: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
function visit(extra: Record<string, string> = {}) { router.get(appUrl('/record-payment'), { ...f, ...extra }, { preserveState: true, preserveScroll: true, replace: true }); }
watch(() => [f.q, f.dari, f.sampai], () => { clearTimeout(timer); timer = setTimeout(() => visit(), 300); });
onBeforeUnmount(() => clearTimeout(timer));
function pick(tab: 'semua' | 'beda' | 'sesuai') { f.tab = tab; visit({ tab }); }
const TABS = [['semua', 'Semua'], ['beda', 'Ada perbedaan'], ['sesuai', 'Sesuai pengajuan']] as const;
const exportUrl = computed(() => appUrl('/record-payment/export?' + new URLSearchParams(Object.entries(f).filter(([, v]) => v !== '') as [string, string][]).toString()));
const columns = ['No. Payment', 'No. Pengajuan', 'Penerima', 'Dokumen', 'Request Payment', 'Payment', 'Perbedaan', 'Keterangan', 'Action'].map(title => ({ title, orderable: false }));
const money = (v: string | number) => (Number(v) ? rupiah(Number(v)) : '-');
</script>

<template>
    <Head title="Record Payment" /><AppLayout title="Record Payment" full-width>
        <PageHead title="Record Payment" />
        <div class="batch-card">
            <nav class="tabs" aria-label="Tampilan Record Payment">
                <button v-for="[key, label] in TABS" :key="key" type="button" :class="{ active: f.tab === key }" :aria-current="f.tab === key ? 'page' : undefined" @click="pick(key)">{{ label }}</button>
            </nav>
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <p class="rp-intro muted">Payment yang sudah disimpan, dibandingkan dengan rencana transfer di Request Payment. Berbeda bila penanggung, biaya bank, nominal diterima, atau total keluar bank tidak sama.</p>
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari no. payment, BBK, batch, penerima, keterangan…" /></label>
                <div class="rp-range" role="group" aria-label="Tanggal bayar">
                    <span>Tanggal bayar</span>
                    <input v-model="f.dari" class="input sm" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" />
                    <span aria-hidden="true">–</span>
                    <input v-model="f.sampai" class="input sm" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" />
                </div>
                <a class="btn btn-outline" :href="exportUrl">Export Excel</a>
            </form>
            <ServerTable :key="f.tab" :url="appUrl('/record-payment/data')" label="Record payment" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="code"><b>{{ row.no_payment }}</b></span><small class="rp-sub">{{ tanggal(row.tgl_bayar) }}</small><small class="rp-sub">BBK {{ row.bbk_no }}</small></template>
                <template #cell-1="{ row }">{{ row.batch }}<small class="rp-sub">Transfer {{ row.urutan }}</small></template>
                <template #cell-2="{ row }">{{ row.nama }}<small class="rp-sub">{{ row.bank_tujuan }} · {{ row.no_rek }}</small></template>
                <template #cell-3="{ row }">{{ row.jumlah_dokumen }}</template>
                <template #cell-4="{ row }"><small class="rp-line">Admin {{ money(row.admin) }} ({{ BEARER_LABEL[row.bearer] }})</small><small class="rp-line">Transfer {{ money(row.plan_transfer) }}</small><b class="rp-line num">Keluar bank {{ money(row.plan_bank) }}</b></template>
                <template #cell-5="{ row }"><small class="rp-line">Penanggung {{ ACTUAL_BEARER_LABEL[row.actual_bearer] ?? row.actual_bearer }}</small><small class="rp-line">Biaya bank {{ money(row.bank_charge) }}</small><small class="rp-line">Transfer {{ money(row.payment_bank) }}</small><b class="rp-line num">Keluar bank {{ money(row.bank_total) }}</b></template>
                <template #cell-6="{ row }"><span v-if="row.perbedaan.length" class="badge st-ditolak">Berbeda</span><small v-for="p in row.perbedaan" :key="p" class="rp-sub diff">{{ p }}</small><span v-if="!row.perbedaan.length" class="badge st-disetujui">Sesuai</span></template>
                <template #cell-7="{ row }">{{ row.keterangan || '—' }}</template>
                <template #cell-8="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-payment/${row.id}`)">View</Link> <a class="btn btn-outline sm" :href="appUrl(`/record-payment/${row.id}/voucher`)" target="_blank" rel="noopener">Voucher</a></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; }
.rp-intro { flex: 1 1 100%; margin: 0; }
.rp-sub, .rp-line { display: block; margin-top: 2px; color: var(--ink-70); font-size: 12px; white-space: nowrap; }
.rp-line.num { color: var(--ink); }
.rp-sub.diff { color: #9C2636; font-weight: 600; }
</style>
