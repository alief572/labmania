<script setup lang="ts">
// Penerimaan Piutang (RE penerimaan_uang index): tab Penerimaan Piutang Invoice (Draft = split Alokasi jenis 1 yang belum diproses, Proses) dan Report Penerimaan (Lihat, Rollback, Export to Excel).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Counts = { draft: number; report: number };
type Draft = { id: number; tanggal: string | null; bank: string; keterangan: string; nominal: string };
type Rep = { id: number; no_surat: string; tanggal: string; bank: string; keterangan: string; customer: string; pph: string; nominal: string; can_rollback: boolean; invoices: { nomor: string; tax: string }[] };
const props = defineProps<{ banks: { id: number; label: string }[]; years: number[]; counts: Counts; can: { add: boolean; delete: boolean } }>();
const confirmation = useConfirmedMutation();
const tab = ref<'draft' | 'report'>(typeof window !== 'undefined' && window.location.hash === '#tab_report' ? 'report' : 'draft');
const counts = reactive<Counts>({ ...props.counts });
const f = reactive({ bank: '', year: '', month: '', q: '' });
const summary = ref<{ penerimaan: number; invoice: number; total: string } | null>(null);
const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const draftFilters = computed(() => ({ bank: f.bank }));
const reportFilters = computed(() => ({ year: f.year, month: f.month }));
const draftCols = ['No.', 'Tanggal Transaksi', 'Bank', 'Keterangan', 'Nominal', 'Status', 'Action'].map((t, i) => ({ title: t, orderable: i >= 1 && i <= 4, className: i === 4 ? 'dt-right' : undefined }));
const reportCols = ['No.', 'Tanggal Penerimaan', 'Bank', 'Detail Penerimaan Bank', 'Customer', 'Nomor Invoice', 'TAX Code & PPh 23', 'Penerimaan Bank', 'Action']
    .map((t, i) => ({ title: t, orderable: [1, 2, 3, 4, 7].includes(i), className: i === 7 ? 'dt-right' : undefined }));
const num = (v: string) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 });
const idr = (v: string) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const exportUrl = computed(() => appUrl('/penerimaan-piutang/export') + '?' + new URLSearchParams({ year: f.year, month: f.month, q: f.q }).toString());
function loaded(r: { meta?: Record<string, unknown> }, kind: 'draft' | 'report') {
    const c = r.meta?.counts as Counts | undefined;
    if (c) { counts.draft = c.draft; counts.report = c.report; }
    if (kind === 'report') summary.value = (r.meta?.summary as typeof summary.value) ?? null;
}
function select(t: 'draft' | 'report') { tab.value = t; history.replaceState(null, '', t === 'report' ? '#tab_report' : '#'); }
function rollback(r: Rep) {
    confirmation.visit('post', `/penerimaan-piutang/${r.id}/rollback`, {}, { title: 'Konfirmasi', text: 'Rollback penerimaan ini? Saldo piutang dan sisa alokasi bank akan dipulihkan.', confirmLabel: 'Ya, rollback', danger: true });
}
</script>

<template>
    <Head title="Penerimaan Piutang" /><AppLayout title="Penerimaan Piutang" full-width>
        <PageHead title="Penerimaan Piutang" />
        <div class="batch-card">
            <div class="pp-tabs" role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'draft'" :class="{ on: tab === 'draft' }" @click="select('draft')">Penerimaan Piutang Invoice <span class="pp-cnt">{{ counts.draft }}</span></button>
                <button type="button" role="tab" :aria-selected="tab === 'report'" :class="{ on: tab === 'report' }" @click="select('report')">Report Penerimaan <span class="pp-cnt">{{ counts.report }}</span></button>
            </div>

            <section v-show="tab === 'draft'">
                <div class="pp-bar">
                    <label class="pp-f"><span class="sr-only">Bank</span><select v-model="f.bank" aria-label="Bank"><option value="">- Pilih Bank -</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.label }}</option></select></label>
                    <label class="pp-search"><span class="sr-only">Cari</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari keterangan, bank, nominal…" aria-label="Cari penerimaan draft" /></label>
                </div>
                <ServerTable url="/penerimaan-piutang/draft" label="Draft penerimaan piutang" :keyword="f.q" :filters="draftFilters" :columns="draftCols" refresh-on-visit @loaded="loaded($event, 'draft')">
                    <template #cell-0="{ number }">{{ number }}</template>
                    <template #cell-1="{ row }">{{ row.tanggal ? dmy(row.tanggal) : 'PEND' }}</template>
                    <template #cell-2="{ row }">{{ row.bank }}</template>
                    <template #cell-3="{ row }">{{ row.keterangan }}</template>
                    <template #cell-4="{ row }">{{ num(row.nominal) }}</template>
                    <template #cell-5><span class="pp-lbl draft">Draft</span></template>
                    <template #cell-6="{ row }"><Link v-if="can.add" class="btn btn-primary btn-sm" :href="appUrl(`/penerimaan-piutang/proses/${row.id}`)">Proses</Link></template>
                </ServerTable>
                <p class="pp-hint">Tidak ada penerimaan yang menunggu proses? Yang sudah diproses ada di tab Report Penerimaan.</p>
            </section>

            <section v-show="tab === 'report'">
                <div class="pp-bar">
                    <label class="pp-f pp-s"><span>Tahun</span><select v-model="f.year" aria-label="Tahun"><option value="">Semua</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                    <label class="pp-f pp-s"><span>Bulan</span><select v-model="f.month" aria-label="Bulan"><option value="">Semua</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                    <label class="pp-search"><span class="sr-only">Cari</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor, customer, invoice…" aria-label="Cari report penerimaan" /></label>
                    <a class="btn pp-excel" :class="{ off: !summary?.penerimaan }" :href="summary?.penerimaan ? exportUrl : undefined" :aria-disabled="!summary?.penerimaan">Export to Excel</a>
                </div>
                <ServerTable url="/penerimaan-piutang/report" label="Report penerimaan piutang" :keyword="f.q" :filters="reportFilters" :columns="reportCols" refresh-on-visit @loaded="loaded($event, 'report')">
                    <template #cell-0="{ number }">{{ number }}</template>
                    <template #cell-1="{ row }">{{ dmy(row.tanggal) }}</template>
                    <template #cell-2="{ row }">{{ row.bank }}</template>
                    <template #cell-3="{ row }">{{ row.keterangan || '-' }}</template>
                    <template #cell-4="{ row }">{{ row.customer }}</template>
                    <template #cell-5="{ row }"><div v-for="(i, n) in row.invoices" :key="n" class="pp-stack">{{ i.nomor }}</div><span v-if="!row.invoices.length">-</span></template>
                    <template #cell-6="{ row }"><div v-for="(i, n) in row.invoices" :key="n" class="pp-stack"><span class="pp-tax">{{ i.tax }}</span> <small>{{ row.pph }}</small></div><span v-if="!row.invoices.length">-</span></template>
                    <template #cell-7="{ row }">{{ num(row.nominal) }}</template>
                    <template #cell-8="{ row }"><div class="pp-actions">
                        <Link class="pp-ic" :href="appUrl(`/penerimaan-piutang/${row.id}`)" title="Lihat" aria-label="Lihat penerimaan">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                        <button v-if="can.delete && row.can_rollback" type="button" class="pp-ic pp-danger" title="Rollback" aria-label="Rollback penerimaan" @click="rollback(row)">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7v6h6" /><path d="M21 17a9 9 0 0 0-15-6.7L3 13" /></svg></button>
                    </div></template>
                </ServerTable>
                <p v-if="summary" class="pp-hint"><b>Total ({{ summary.penerimaan }} penerimaan, {{ summary.invoice }} invoice): Rp {{ idr(summary.total) }}</b></p>
                <p class="pp-hint">Tanggal penerimaan mengikuti tanggal rekening koran yang diupload di Alokasi. Satu transfer yang membayar beberapa invoice tampil sebagai satu baris dengan invoice bertumpuk.</p>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.pp-tabs { display: flex; gap: 4px; padding: 10px 16px 0; border-bottom: 1px solid var(--line); }
.pp-tabs button { margin: 0; min-height: 0; padding: 9px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; background: transparent; color: var(--ink-70); font-weight: 600; cursor: pointer; }
.pp-tabs button.on { background: #fff; border-color: var(--line); color: var(--navy); margin-bottom: -1px; }
.pp-cnt { display: inline-block; min-width: 20px; padding: 1px 7px; border-radius: 10px; background: var(--navy-50); color: var(--navy); font-size: 12px; text-align: center; }
.pp-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; padding: 14px 16px; }
.pp-f { flex: 0 1 420px; display: grid; gap: 4px; } .pp-f select { margin: 0; width: 100%; } .pp-s { flex-basis: 150px; } .pp-s span { font-size: 12px; font-weight: 700; }
.pp-search { margin-left: auto; } .pp-search input { width: 280px; max-width: 100%; margin: 0; }
.pp-excel { background: #2e7d32; border-color: #2e7d32; color: #fff; } .pp-excel.off { opacity: .5; pointer-events: none; }
.pp-lbl.draft { display: inline-block; padding: 2px 10px; border-radius: 10px; background: #fff3cd; color: #7a5b00; font-size: 12px; font-weight: 700; }
.pp-stack { padding: 2px 0; white-space: nowrap; } .pp-tax { display: inline-block; padding: 1px 8px; border-radius: 4px; background: var(--navy-50); color: var(--navy); font-size: 11px; font-weight: 700; }
.pp-actions { display: flex; gap: 6px; }
.pp-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.pp-ic:hover, .pp-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); } .pp-danger { color: #9C2636; border-color: #9C2636; } .pp-danger:hover { background: #9C2636; color: #fff; }
.pp-hint { margin: 8px 16px 14px; color: var(--ink-70); font-size: 13px; }
</style>
