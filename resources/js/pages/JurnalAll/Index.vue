<script setup lang="ts">
// Jurnal All (RE jurnal_all workspace): antrean jurnal staging per jenis dengan kartu ringkasan, filter, detail, dan Posting ke accounting. Export Excel dari hasil filter.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import JurnalDetail from '../../components/JurnalDetail.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { idr, months, type Card, type Row, type Tab } from '../../types/jurnalAll';

const props = defineProps<{ tabs: Tab[]; canPost: boolean; canExport: boolean; years: number[] }>();
const tab = ref('ALL');
const draft = reactive({ year: '', month: '' });
const applied = reactive({ year: '', month: '' });
const q = ref('');
const cards = ref<Card[]>([]);
const total = ref(0);
const open = ref<{ no: string; jenis: string } | null>(null);
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const columns = ['No.', 'Tgl Jurnal', 'No. Transaksi', 'Keterangan', 'Debit', 'Kredit', 'Aksi'].map((t, i) => ({ title: t, orderable: [1, 2, 4, 5].includes(i), className: i >= 4 && i <= 5 ? 'dt-right' : undefined }));
const filters = computed(() => ({ tab: tab.value, year: applied.year, month: applied.month }));
const exportUrl = computed(() => appUrl('/jurnal-all/export') + '?' + new URLSearchParams({ tab: tab.value, year: applied.year, month: applied.month, q: q.value }).toString());
const badge = (code: string) => (code === 'ALL' ? cards.value.reduce((a, c) => a + c.jumlah, 0) : (cards.value.find(c => c.code === code)?.jumlah ?? 0));
// Jenis yang belum dipetakan (Lainnya) hanya tampil bila ada isinya; selain itu menambah kartu dan tab kosong.
const shown = (code: string) => code !== 'LAIN' || badge('LAIN') > 0 || tab.value === 'LAIN';
const visibleCards = computed(() => cards.value.filter(c => shown(c.code)));
const visibleTabs = computed(() => props.tabs.filter(t => shown(t.code)));
function loaded(r: { recordsFiltered: number; meta?: Record<string, unknown> }) { cards.value = (r.meta?.summary as Card[]) ?? []; total.value = r.recordsFiltered; }
function apply() { applied.year = draft.year; applied.month = draft.month; }
function reset() { draft.year = ''; draft.month = ''; applied.year = ''; applied.month = ''; q.value = ''; }
function posted() { open.value = null; table.value?.reload(); }
</script>

<template>
    <Head title="Jurnal All" /><AppLayout title="Jurnal All" full-width>
        <PageHead title="Jurnal All" />
        <p class="notice">Antrean jurnal yang menunggu diposting ke accounting. Buka <b>Detail</b> untuk memeriksa jurnal, lalu <b>Posting</b>. Jurnal yang sudah diposting ada di Report Jurnal All.</p>
        <div class="ja-cards">
            <button v-for="c in visibleCards" :key="c.code" type="button" class="ja-card" :class="{ on: tab === c.code }" :aria-pressed="tab === c.code" :aria-label="`${c.label}: ${c.jumlah} belum posting, buka antrean`" @click="tab = c.code">
                <span class="ja-label">{{ c.label }}</span><b>{{ c.jumlah }}</b><span class="ja-label">belum posting</span><span>Debit Rp {{ idr(c.debit) }}</span>
                <small>{{ c.tertua ? `Tertua: ${dmy(c.tertua)} (${c.umur_hari} hari)` : 'Tidak ada antrean' }}</small>
            </button>
        </div>
        <p v-if="!cards.length" class="notice" role="status">Memuat ringkasan…</p>
        <div class="batch-card">
            <div class="ja-tabs" role="group" aria-label="Jenis jurnal">
                <button v-for="t in visibleTabs" :key="t.code" type="button" :aria-pressed="tab === t.code" :class="{ on: tab === t.code }" @click="tab = t.code">{{ t.label }} <span class="ja-cnt">{{ cards.length ? badge(t.code) : '…' }}</span></button>
            </div>
            <div class="ja-bar">
                <label class="ja-f"><span>Tahun</span><select v-model="draft.year" aria-label="Tahun"><option value="">Semua Tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                <label class="ja-f"><span>Bulan</span><select v-model="draft.month" aria-label="Bulan"><option value="">Semua Bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                <button type="button" class="btn btn-primary" @click="apply">Terapkan</button>
                <button type="button" class="btn btn-outline" @click="reset">Reset</button>
                <label class="ja-search"><span class="sr-only">Cari</span><input v-model="q" type="search" maxlength="100" placeholder="Cari no. transaksi atau keterangan…" aria-label="Cari jurnal" /></label>
                <template v-if="canExport"><a v-if="total" class="btn ja-excel" :href="exportUrl">Export Excel</a><button v-else type="button" class="btn ja-excel off" disabled>Export Excel</button></template>
            </div>
            <ServerTable ref="table" url="/jurnal-all/data" label="Antrean jurnal" :keyword="q" :filters="filters" :columns="columns" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ dmy((row as Row).tanggal) }}</template>
                <template #cell-2="{ row }"><b>{{ (row as Row).no_transaksi }}</b><small class="ja-sub">{{ (row as Row).jenis_label }}</small></template>
                <template #cell-3="{ row }"><span class="ja-ket" :title="(row as Row).keterangan">{{ (row as Row).keterangan || '—' }}</span></template>
                <template #cell-4="{ row }">{{ idr((row as Row).debit) }}</template>
                <template #cell-5="{ row }">{{ idr((row as Row).kredit) }}</template>
                <template #cell-6="{ row }">
                    <button v-if="canPost && (row as Row).dapat_diposting" type="button" class="btn btn-accent btn-sm" @click="open = { no: (row as Row).no_transaksi, jenis: (row as Row).jenis_transaksi }">+ Post</button>
                    <template v-else><button type="button" class="btn btn-outline btn-sm" @click="open = { no: (row as Row).no_transaksi, jenis: (row as Row).jenis_transaksi }">Detail</button><small v-if="(row as Row).alasan" class="ja-why">{{ (row as Row).alasan }}</small></template>
                </template>
            </ServerTable>
        </div>
        <JurnalDetail v-if="open" base="/jurnal-all" :target="open" :can-post="canPost" @close="open = null" @posted="posted" />
    </AppLayout>
</template>

<style scoped>
.ja-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 14px; }
.ja-card { margin: 0; min-height: 0; display: grid; gap: 2px; padding: 12px 14px; text-align: left; border: 1px solid var(--line); border-radius: 8px; background: #fff; color: var(--ink); cursor: pointer; }
.ja-card.on, .ja-card:hover, .ja-card:focus-visible { border-color: var(--navy); background: var(--navy-50); }
.ja-card b { font-size: 24px; color: var(--navy); } .ja-label { font-size: 12px; font-weight: 700; text-transform: uppercase; color: var(--ink-70); } .ja-card small { color: var(--ink-70); }
.ja-tabs { display: flex; gap: 4px; flex-wrap: wrap; padding: 10px 16px 0; border-bottom: 1px solid var(--line); }
.ja-tabs button { margin: 0; min-height: 0; padding: 9px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; background: transparent; color: var(--ink-70); font-weight: 600; cursor: pointer; }
.ja-tabs button.on { background: #fff; border-color: var(--line); color: var(--navy); margin-bottom: -1px; }
.ja-cnt { display: inline-block; min-width: 20px; padding: 1px 7px; border-radius: 10px; background: var(--navy-50); color: var(--navy); font-size: 12px; text-align: center; }
.ja-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; padding: 14px 16px; }
.ja-f { display: grid; gap: 4px; flex: 0 1 160px; } .ja-f span { font-size: 12px; font-weight: 700; } .ja-f select { margin: 0; width: 100%; }
.ja-search { margin-left: auto; } .ja-search input { width: 280px; max-width: 100%; margin: 0; }
.ja-excel { background: #2e7d32; border-color: #2e7d32; color: #fff; } .ja-excel.off { opacity: .5; pointer-events: none; }
.ja-why { display: block; margin-top: 3px; color: #9C2636; font-size: 11px; }
.ja-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.ja-ket { display: inline-block; max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
</style>
