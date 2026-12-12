<script setup lang="ts">
// Report Jurnal All (RE report_jurnal_all): jurnal yang sudah diposting, dengan nomor accounting, tanggal posting, total, detail, dan Export Excel. Read-only.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import JurnalDetail from '../../components/JurnalDetail.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { idr, months, type Row, type Tab } from '../../types/jurnalAll';

defineProps<{ tabs: Tab[]; years: number[] }>();
const tab = ref('ALL');
const draft = reactive({ year: '', month: '' });
const applied = reactive({ year: '', month: '' });
const q = ref('');
const summary = ref<{ transaksi: number; debit: string; kredit: string } | null>(null);
const open = ref<{ no: string; jenis: string } | null>(null);
const columns = ['No.', 'No. Jurnal Accounting', 'Tgl Posting', 'Tgl Jurnal', 'No. Transaksi', 'Keterangan', 'Debit', 'Kredit', 'Aksi'].map((t, i) => ({ title: t, orderable: [1, 2, 3, 4, 6, 7].includes(i), className: i === 6 || i === 7 ? 'dt-right' : undefined }));
const filters = computed(() => ({ tab: tab.value, year: applied.year, month: applied.month }));
const exportUrl = computed(() => appUrl('/report-jurnal-all/export') + '?' + new URLSearchParams({ tab: tab.value, year: applied.year, month: applied.month, q: q.value }).toString());
function loaded(r: { meta?: Record<string, unknown> }) { summary.value = (r.meta?.summary as typeof summary.value) ?? null; }
function apply() { applied.year = draft.year; applied.month = draft.month; }
function reset() { draft.year = ''; draft.month = ''; applied.year = ''; applied.month = ''; q.value = ''; }
</script>

<template>
    <Head title="Report Jurnal All" /><AppLayout title="Report Jurnal All" full-width>
        <PageHead title="Report Jurnal All" />
        <div class="batch-card">
            <div class="ja-tabs" role="group" aria-label="Jenis jurnal">
                <button v-for="t in tabs" :key="t.code" type="button" :aria-pressed="tab === t.code" :class="{ on: tab === t.code }" @click="tab = t.code">{{ t.label }}</button>
            </div>
            <div class="ja-bar">
                <label class="ja-f"><span>Tahun</span><select v-model="draft.year" aria-label="Tahun"><option value="">Semua Tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                <label class="ja-f"><span>Bulan</span><select v-model="draft.month" aria-label="Bulan"><option value="">Semua Bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                <button type="button" class="btn btn-primary" @click="apply">Terapkan</button>
                <button type="button" class="btn btn-outline" @click="reset">Reset</button>
                <label class="ja-search"><span class="sr-only">Cari</span><input v-model="q" type="search" maxlength="100" placeholder="Cari no. transaksi, no. accounting, keterangan…" aria-label="Cari report jurnal" /></label>
                <a v-if="summary?.transaksi" class="btn ja-excel" :href="exportUrl">Export Excel</a><button v-else type="button" class="btn ja-excel off" disabled>Export Excel</button>
            </div>
            <ServerTable url="/report-jurnal-all/data" label="Report jurnal terposting" :keyword="q" :filters="filters" :columns="columns" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ (row as Row).no_accounting }}</b></template>
                <template #cell-2="{ row }">{{ dmy((row as Row).tgl_posting) }}</template>
                <template #cell-3="{ row }">{{ dmy((row as Row).tanggal) }}</template>
                <template #cell-4="{ row }">{{ (row as Row).no_transaksi }}<small class="ja-sub">{{ (row as Row).jenis_label }}</small></template>
                <template #cell-5="{ row }"><span class="ja-ket" :title="(row as Row).keterangan">{{ (row as Row).keterangan || '—' }}</span></template>
                <template #cell-6="{ row }">{{ idr((row as Row).debit) }}</template>
                <template #cell-7="{ row }">{{ idr((row as Row).kredit) }}</template>
                <template #cell-8="{ row }"><button type="button" class="btn btn-outline btn-sm" @click="open = { no: (row as Row).no_transaksi, jenis: (row as Row).jenis_transaksi }">Detail</button></template>
            </ServerTable>
            <p v-if="summary" class="ja-total" role="status"><b>TOTAL ({{ summary.transaksi }} transaksi): Debit Rp {{ idr(summary.debit) }} · Kredit Rp {{ idr(summary.kredit) }}</b></p>
        </div>
        <JurnalDetail v-if="open" base="/report-jurnal-all" :target="open" @close="open = null" />
    </AppLayout>
</template>

<style scoped>
.ja-tabs { display: flex; gap: 4px; flex-wrap: wrap; padding: 10px 16px 0; border-bottom: 1px solid var(--line); }
.ja-tabs button { margin: 0; min-height: 0; padding: 9px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; background: transparent; color: var(--ink-70); font-weight: 600; cursor: pointer; }
.ja-tabs button.on { background: #fff; border-color: var(--line); color: var(--navy); margin-bottom: -1px; }
.ja-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; padding: 14px 16px; }
.ja-f { display: grid; gap: 4px; flex: 0 1 160px; } .ja-f span { font-size: 12px; font-weight: 700; } .ja-f select { margin: 0; width: 100%; }
.ja-search { margin-left: auto; } .ja-search input { width: 300px; max-width: 100%; margin: 0; }
.ja-excel { background: #2e7d32; border-color: #2e7d32; color: #fff; } .ja-excel.off { opacity: .5; pointer-events: none; }
.ja-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ja-ket { display: inline-block; max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.ja-total { margin: 8px 16px 14px; padding: 8px 12px; background: var(--navy-50); border: 1px solid var(--line); border-radius: 6px; }
</style>
