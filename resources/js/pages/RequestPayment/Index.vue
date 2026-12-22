<script setup lang="ts">
// Request Payment (RP-FR-01 – RP-FR-06, RP-FR-11): dokumen semua sumber (Pengajuan Biaya, Kasbon PR, Expense, Reimburse, Transport, Periodik, Refill Petty Cash) Waiting Payment dipilih, diberi pajak, lalu diajukan sebagai batch PGJ.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import PrintButton from '../../components/PrintButton.vue';
import TglDibutuhkan from '../../components/TglDibutuhkan.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { JENIS_LABEL, previewTax, type RpHistory, type RpRow, type RpSummary } from '../../types/requestPayment';

const MAX_DOCS = 200;
const props = defineProps<{ filters: Record<string, string>; jenis: Record<string, string>; canAdd: boolean }>();
const f = reactive({ q: '', jenis: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(f, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/request-payment'), { ...f }, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));

// Tabel ringkas mengikuti daftar Request Payment Sendigs: kolom yang berkaitan digabung dalam satu sel.
const columns = ['Pilih', '#', 'No. Dokumen / Kategori', 'Pemohon', 'Tanggal', 'Keperluan', 'DPP', 'PPN 11%', 'PPh 23', 'PPh 21', 'Dibayarkan']
    .map((title, i) => ({ title, orderable: false, className: i === 6 || i === 10 ? 'dt-body-right rp-money' : i >= 7 && i <= 9 ? 'rp-center' : i === 5 ? 'rp-desc' : i === 2 ? 'rp-doc' : '' }));
const exportUrl = computed(() => appUrl(`/request-payment/export?${new URLSearchParams(Object.fromEntries(Object.entries(f).filter(([, v]) => v))).toString()}`));
const hasFilter = computed(() => !!(f.q || f.jenis || f.dari || f.sampai));
function resetFilter() { f.q = ''; f.jenis = ''; f.dari = ''; f.sampai = ''; }
const summary = ref<RpSummary | null>(null);
const rowsOnPage = ref<RpRow[]>([]);
function loaded(result: { data?: unknown[]; meta?: Record<string, unknown> }) {
    summary.value = (result.meta?.summary as RpSummary | undefined) ?? null;
    rowsOnPage.value = (result.data ?? []) as RpRow[];
}

// Pilihan bertahan antar halaman dan filter. Kotak centang dalam sel DataTables tidak reaktif, jadi keadaannya dibaca saat sel digambar.
const selected = ref<Record<number, RpRow>>({});
const chosen = computed(() => Object.values(selected.value));
const chosenTotal = computed(() => chosen.value.reduce((sum, r) => sum + Number(r.total), 0));

// Pajak per pengajuan diatur langsung di tabel (seperti Sendigs). Kotak centang dalam sel DataTables tidak reaktif, jadi sel Dibayarkan dan kotak
// lawan (PPh 21 / PPh 23 saling meniadakan) diperbarui lewat DOM; nilai disimpan di sini dan dibaca lagi saat sel digambar ulang.
type TaxFlags = { ppn: boolean; pph21: boolean; pph23: boolean };
const tax = ref<Record<number, TaxFlags>>({});
const flags = (id: number): TaxFlags => tax.value[id] ?? { ppn: false, pph21: false, pph23: false };
const net = (row: RpRow) => previewTax(row.total, flags(row.id).ppn, flags(row.id).pph21, flags(row.id).pph23, row.pph_base);
const chosenNet = computed(() => chosen.value.reduce((sum, r) => sum + net(r).dibayarkan, 0));
function setTax(row: RpRow, key: keyof TaxFlags, event: Event) {
    const on = (event.target as HTMLInputElement).checked;
    const next: TaxFlags = { ...flags(row.id), [key]: on };
    if (on && key === 'pph21') next.pph23 = false;
    if (on && key === 'pph23') next.pph21 = false;
    tax.value[row.id] = next;
    for (const k of ['ppn', 'pph21', 'pph23'] as const) {
        const box = document.querySelector<HTMLInputElement>(`input.rp-tax[data-id="${row.id}"][data-k="${k}"]`);
        if (box) box.checked = next[k];
    }
    const cell = document.querySelector<HTMLElement>(`.rp-net[data-id="${row.id}"]`);
    if (cell) cell.textContent = rupiah(net(row).dibayarkan);
}
const notice = ref('');
// Mengembalikan false bila dokumen ditolak masuk pilihan (batas 200 dokumen atau campuran refill); pesan di `notice`.
function toggle(row: RpRow, on: boolean): boolean {
    if (!on) { delete selected.value[row.id]; return true; }
    if (chosen.value.length >= MAX_DOCS) { notice.value = `Maksimal ${MAX_DOCS} pengajuan per batch.`; return false; }
    if (chosen.value.length && (chosen.value[0].sumber === 'refill_petty_cash') !== (row.sumber === 'refill_petty_cash')) { notice.value = 'Refill Petty Cash hanya dapat diajukan bersama sesama refill.'; return false; }
    selected.value[row.id] = row;
    return true;
}
function onPick(row: RpRow, event: Event) {
    const box = event.target as HTMLInputElement;
    notice.value = '';
    if (!toggle(row, box.checked)) box.checked = false;
}
function pickPage(on: boolean) {
    notice.value = '';
    for (const row of rowsOnPage.value) toggle(row, on);
    document.querySelectorAll<HTMLInputElement>('input.rp-pick').forEach(box => { box.checked = !!selected.value[Number(box.dataset.id)]; });
}
function clearAll() { selected.value = {}; document.querySelectorAll<HTMLInputElement>('input.rp-pick').forEach(box => { box.checked = false; }); }

// Atur Pembayaran: pengajuan yang dicentang dan pajaknya dibawa ke halaman penuh lewat alamat (daftar id per flag).
function arrange() {
    const ids = chosen.value.map(r => r.id);
    const flagged = (key: keyof TaxFlags) => ids.filter(id => flags(id)[key]).join(',');
    router.get(appUrl('/request-payment/atur'), { ids: ids.join(','), ppn: flagged('ppn') || undefined, pph21: flagged('pph21') || undefined, pph23: flagged('pph23') || undefined });
}
const pageErrors = computed(() => Object.values(usePage().props.errors ?? {}).flat().join(' '));

// Riwayat penolakan
const history = ref<{ row: RpRow; items: RpHistory[] } | null>(null);
const historyError = ref('');
async function openHistory(row: RpRow) {
    historyError.value = '';
    history.value = { row, items: [] };
    try {
        const response = await fetch(appUrl(`/request-payment/riwayat/${row.id}`), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) throw new Error();
        history.value = { row, items: (await response.json()).data as RpHistory[] };
    } catch { historyError.value = 'Riwayat penolakan tidak dapat dimuat. Coba lagi.'; }
}
const dateTime = (value: string) => `${tanggal(value)} ${value.slice(11, 16)}`;
</script>

<template>
    <Head title="Request Payment" /><AppLayout title="Request Payment" full-width>
        <PageHead title="Request Payment"><a class="btn btn-outline" :href="exportUrl">Export Excel</a></PageHead>
        <p class="notice">Daftar dokumen berstatus <strong>Waiting Payment</strong> dari semua sumber yang belum diajukan. Refill Petty Cash hanya dapat diajukan bersama sesama refill. Pilih beberapa pengajuan, atur pajak, lalu ajukan sebagai satu batch <strong>PGJ</strong> untuk diputuskan approver.</p>
        <div v-if="summary" class="rp-cards" aria-label="Ringkasan daftar">
            <div><span>Jumlah pengajuan</span><strong>{{ summary.jumlah }}</strong></div>
            <div><span>Total DPP</span><strong>{{ rupiah(Number(summary.total)) }}</strong></div>
            <div v-for="(label, key) in jenis" :key="key"><span>{{ label }}</span><strong>{{ summary.per_jenis[key]?.jumlah ?? 0 }}</strong><small>{{ rupiah(Number(summary.per_jenis[key]?.total ?? 0)) }}</small></div>
        </div>
        <p v-if="pageErrors" class="error" role="alert">{{ pageErrors }}</p>
                <div class="batch-card">
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <label class="search"><span class="sr-only">Cari pengajuan</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor, program, pemohon, deskripsi…" /></label>
                <label><span class="sr-only">Filter kategori</span><select v-model="f.jenis" class="input sm"><option value="">Semua kategori</option><option v-for="(label, key) in jenis" :key="key" :value="key">{{ label }}</option></select></label>
                <div class="rp-range" role="group" aria-label="Tanggal pengajuan">
                    <span>Tanggal pengajuan</span>
                    <input v-model="f.dari" class="input sm" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" />
                    <span aria-hidden="true">–</span>
                    <input v-model="f.sampai" class="input sm" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" />
                    <button v-if="hasFilter" type="button" class="btn btn-outline sm" @click="resetFilter">Reset</button>
                </div>
            </form>
            <div v-if="canAdd" class="rp-bar" :class="{ on: chosen.length }" role="status">
                <span v-if="chosen.length"><b>{{ chosen.length }}</b> pengajuan dipilih · DPP {{ rupiah(chosenTotal) }} · Dibayarkan <b>{{ rupiah(chosenNet) }}</b></span>
                <span v-else class="muted">Centang pengajuan di tabel untuk mengajukan pembayaran.</span>
                <span class="rp-bar-actions">
                    <button type="button" class="btn btn-outline sm" @click="pickPage(true)">Pilih semua di halaman ini</button>
                    <button v-if="chosen.length" type="button" class="btn btn-outline sm" @click="clearAll">Kosongkan</button>
                    <button type="button" class="btn btn-accent" :disabled="!chosen.length" @click="arrange">Atur Pembayaran</button>
                </span>
                <span v-if="notice" class="error" role="alert">{{ notice }}</span>
            </div>
            <ServerTable :url="appUrl('/request-payment/data')" label="Dokumen siap bayar" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ row }"><input v-if="canAdd" class="rp-pick" type="checkbox" :data-id="row.id" :checked="!!selected[row.id]" :aria-label="`Pilih ${row.nomor}`" @change="onPick(row, $event)" /></template>
                <template #cell-1="{ number }">{{ number }}</template>
                <template #cell-2="{ row }"><span class="rp-kat">{{ row.kategori }}</span><span class="rp-docnum"><PrintButton :url="row.print_url" :label="row.nomor" /><span class="code"><b>{{ row.nomor }}</b></span></span></template>
                <template #cell-3="{ row }">{{ row.pemohon || '—' }}<small v-if="row.program">{{ row.program }}</small></template>
                <template #cell-4="{ row }"><dl class="rp-dates"><dt>Diajukan</dt><dd>{{ tanggal(row.tanggal) }}</dd><dt>Disetujui</dt><dd>{{ tanggal(row.approved_date) }}</dd><TglDibutuhkan :value="row.tgl_dibutuhkan" tandai baris /></dl></template>
                <template #cell-5="{ row }">{{ row.deskripsi }}<div v-if="row.alasan_tolak_terakhir" class="rp-reject">Ditolak: {{ row.alasan_tolak_terakhir }} <button type="button" class="rp-link" @click="openHistory(row)">(histori)</button></div></template>
                <template #cell-6="{ row }"><span class="num">{{ rupiah(Number(row.total)) }}</span></template>
                <template #cell-7="{ row }"><input v-if="canAdd && row.taxable && row.ppn_allowed !== false" class="rp-tax" type="checkbox" :data-id="row.id" data-k="ppn" :checked="flags(row.id).ppn" :aria-label="`PPN ${row.nomor}`" @change="setTax(row, 'ppn', $event)" /></template>
                <template #cell-8="{ row }"><input v-if="canAdd && row.taxable" class="rp-tax" type="checkbox" :data-id="row.id" data-k="pph23" :checked="flags(row.id).pph23" :aria-label="`PPh 23 ${row.nomor}`" @change="setTax(row, 'pph23', $event)" /></template>
                <template #cell-9="{ row }"><input v-if="canAdd && row.taxable" class="rp-tax" type="checkbox" :data-id="row.id" data-k="pph21" :checked="flags(row.id).pph21" :aria-label="`PPh 21 ${row.nomor}`" @change="setTax(row, 'pph21', $event)" /></template>
                <template #cell-10="{ row }"><b class="num rp-net" :data-id="row.id">{{ rupiah(net(row).dibayarkan) }}</b></template>
            </ServerTable>
            <p v-if="summary && !summary.jumlah" class="rp-empty">{{ hasFilter ? 'Tidak ada pengajuan yang cocok dengan filter ini.' : 'Belum ada dokumen yang menunggu pembayaran. Dokumen muncul di sini setelah disetujui di modul sumbernya (status Waiting Payment).' }}</p>
        </div>


        <ConfirmDialog v-if="history" :title="`Riwayat penolakan ${history.row.nomor}`" info @cancel="history = null">
            <p v-if="historyError" class="error" role="alert">{{ historyError }}</p>
            <p v-else-if="!history.items.length" class="muted">Belum ada penolakan.</p>
            <ul v-else class="rp-history"><li v-for="(h, i) in history.items" :key="i"><b>{{ h.batch }}</b> · {{ dateTime(h.tanggal) }} · {{ h.oleh || '—' }}<p>{{ h.alasan }}</p></li></ul>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.rp-cards { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin: 0 0 12px; }
@media (max-width: 900px) { .rp-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.rp-cards > div { display: grid; gap: 1px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-cards span { color: var(--ink-70); font-size: 12px; }
.rp-cards strong { color: var(--navy); font-size: 17px; line-height: 1.3; font-variant-numeric: tabular-nums; }
.rp-cards small { color: var(--ink-70); font-size: 12px; font-variant-numeric: tabular-nums; }
.rp-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 16px; border-bottom: 1px solid var(--line); font-size: 13px; }
.rp-bar.on { background: var(--orange-50); }
.rp-bar-actions { display: inline-flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
.rp-empty { margin: 0; padding: 18px 16px 22px; text-align: center; color: var(--ink-70); }
.rp-tax, .rp-pick { width: 18px; height: 18px; cursor: pointer; }
.rp-net { white-space: nowrap; }
.rp-reject { margin-top: 4px; padding: 3px 7px; border-left: 2px solid #9C2636; background: #FBEBE9; color: #9C2636; font-size: 11px; }
.rp-link { padding: 0; min-height: 0; border: 0; background: none; color: inherit; font: inherit; text-decoration: underline; cursor: pointer; }
.batch-card :deep(table.dataTable th) { padding: 8px; font-size: 11.5px; white-space: nowrap; }
.batch-card :deep(table.dataTable td) { padding: 7px 8px; font-size: 12.5px; vertical-align: middle; }
.batch-card :deep(td.rp-doc) { white-space: nowrap; }
.batch-card :deep(td.rp-desc) { min-width: 180px; }
.batch-card :deep(td.rp-money) { white-space: nowrap; }
.batch-card :deep(td.rp-center) { text-align: center; }
.rp-kat { display: inline-block; margin-bottom: 3px; padding: 2px 9px; border-radius: 999px; background: var(--navy); color: #fff; font-size: 10.5px; font-weight: 600; }
.rp-docnum { display: flex; align-items: center; gap: 6px; }
.rp-dates { display: grid; grid-template-columns: 68px auto; gap: 1px 8px; margin: 0; white-space: nowrap; }
.rp-dates :deep(dt), .rp-dates :deep(dd) { margin: 0; padding: 0; border: 0; background: none; }
.rp-dates :deep(dt) { color: var(--ink-70); font-size: 11px; font-weight: 600; }
.rp-history { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.rp-history p { margin: 4px 0 0; }
.num { font-variant-numeric: tabular-nums; }
</style>
