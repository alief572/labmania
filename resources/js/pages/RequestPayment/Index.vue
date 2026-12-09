<script setup lang="ts">
// Request Payment (RP-FR-01 – RP-FR-06, RP-FR-11): Pengajuan Biaya Waiting Payment dipilih, diberi pajak, lalu diajukan sebagai batch PGJ.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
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

const columns = ['Pilih', '#', 'Nomor Pengajuan', 'Program', 'Jenis', 'Pemohon', 'Tanggal', 'Deskripsi', 'Total (DPP)', 'PPN 11%', 'PPh 23 2%', 'PPh 21 2,5%', 'Dibayarkan', 'Disetujui', 'Penolakan Terakhir', 'Action'].map(title => ({ title, orderable: false }));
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
const net = (row: RpRow) => previewTax(row.total, flags(row.id).ppn, flags(row.id).pph21, flags(row.id).pph23);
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
function toggle(row: RpRow, on: boolean) {
    notice.value = '';
    if (!on) { delete selected.value[row.id]; return; }
    if (chosen.value.length >= MAX_DOCS) { notice.value = `Maksimal ${MAX_DOCS} pengajuan per batch.`; return; }
    selected.value[row.id] = row;
}
function pickPage(on: boolean) {
    for (const row of rowsOnPage.value) toggle(row, on);
    document.querySelectorAll<HTMLInputElement>('input.rp-pick').forEach(box => { box.checked = !!selected.value[Number(box.dataset.id)]; });
}
function clearAll() { selected.value = {}; document.querySelectorAll<HTMLInputElement>('input.rp-pick').forEach(box => { box.checked = false; }); }

// Dialog Atur & Ajukan
const confirmation = useConfirmedMutation();
const form = useForm({ items: [] as { id: number; ppn: boolean; pph21: boolean; pph23: boolean; keterangan_finance: string; lampiran: File[] }[] });
const arranging = ref(false);
function arrange() {
    form.items = chosen.value.map(r => ({ id: r.id, ...flags(r.id), keterangan_finance: '', lampiran: [] }));
    form.clearErrors();
    arranging.value = true;
}
const fileErrors = reactive<Record<number, string>>({});
function pickFiles(item: { id: number; lampiran: File[] }, event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    fileErrors[item.id] = '';
    const bad = files.find(file => !/\.(pdf|jpe?g|png|docx|xlsx)$/i.test(file.name) || !file.size || file.size > 5 * 1024 * 1024);
    if (bad) fileErrors[item.id] = `${bad.name}: gunakan PDF, JPG, PNG, DOCX atau XLSX, maksimal 5 MB.`;
    else if (files.length > 5) fileErrors[item.id] = 'Maksimal 5 lampiran per pengajuan.';
    if (fileErrors[item.id]) { input.value = ''; item.lampiran = []; return; }
    item.lampiran = files;
}
function calc(item: { id: number; ppn: boolean; pph21: boolean; pph23: boolean }) { return previewTax(selected.value[item.id].total, item.ppn, item.pph21, item.pph23); }
const grandTotal = computed(() => form.items.reduce((sum, i) => sum + calc(i).dibayarkan, 0));
const errorText = computed(() => Object.values(form.errors).flat().join(' '));
function submit() {
    return confirmation.form(form, 'post', '/request-payment', { title: `Ajukan ${form.items.length} pengajuan?`,
        text: 'Pengajuan akan terkunci dalam satu batch sampai approver memutuskan.', confirmLabel: 'Ya, ajukan' },
    { forceFormData: true, preserveScroll: true, onSuccess: () => { arranging.value = false; clearAll(); tax.value = {}; } });
}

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
        <PageHead title="Request Payment" />
        <p class="notice">Daftar Pengajuan Biaya berstatus <strong>Waiting Payment</strong> yang belum diajukan. Pilih beberapa pengajuan, atur pajak, lalu ajukan sebagai satu batch <strong>PGJ</strong> untuk diputuskan approver.</p>
        <div v-if="summary" class="rp-cards" aria-label="Ringkasan daftar">
            <div><span>Jumlah pengajuan</span><strong>{{ summary.jumlah }}</strong></div>
            <div><span>Total DPP</span><strong>{{ rupiah(Number(summary.total)) }}</strong></div>
            <div v-for="(label, key) in jenis" :key="key"><span>{{ label }}</span><strong>{{ summary.per_jenis[key]?.jumlah ?? 0 }}</strong><small>{{ rupiah(Number(summary.per_jenis[key]?.total ?? 0)) }}</small></div>
        </div>
        <div class="batch-card">
            <form class="toolbar rp-toolbar" role="search" @submit.prevent>
                <label class="search"><span class="sr-only">Cari pengajuan</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor, program, pemohon, deskripsi…" /></label>
                <label><span class="sr-only">Filter jenis</span><select v-model="f.jenis" class="input sm"><option value="">Semua jenis</option><option v-for="(label, key) in jenis" :key="key" :value="key">{{ label }}</option></select></label>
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
                    <button type="button" class="btn btn-accent" :disabled="!chosen.length" @click="arrange">Atur &amp; Ajukan</button>
                </span>
                <span v-if="notice" class="error" role="alert">{{ notice }}</span>
            </div>
            <ServerTable :url="appUrl('/request-payment/data')" label="Pengajuan Biaya siap bayar" :keyword="filters.q || ''" :filters="filters" :columns="columns" refresh-on-visit @loaded="loaded">
                <template #cell-0="{ row }"><input v-if="canAdd" class="rp-pick" type="checkbox" :data-id="row.id" :checked="!!selected[row.id]" :aria-label="`Pilih ${row.nomor}`" @change="toggle(row, ($event.target as HTMLInputElement).checked)" /></template>
                <template #cell-1="{ number }">{{ number }}</template>
                <template #cell-2="{ row }"><span class="code"><b>{{ row.nomor }}</b></span></template>
                <template #cell-3="{ row }">{{ row.program }}</template>
                <template #cell-4="{ row }"><span class="badge st-final">{{ JENIS_LABEL[row.jenis] ?? row.jenis }}</span></template>
                <template #cell-5="{ row }">{{ row.pemohon || '—' }}</template>
                <template #cell-6="{ row }">{{ tanggal(row.tanggal) }}</template>
                <template #cell-7="{ row }">{{ row.deskripsi }}</template>
                <template #cell-8="{ row }"><span class="num">{{ rupiah(Number(row.total)) }}</span></template>
                <template #cell-9="{ row }"><input v-if="canAdd" class="rp-tax" type="checkbox" :data-id="row.id" data-k="ppn" :checked="flags(row.id).ppn" :aria-label="`PPN ${row.nomor}`" @change="setTax(row, 'ppn', $event)" /></template>
                <template #cell-10="{ row }"><input v-if="canAdd" class="rp-tax" type="checkbox" :data-id="row.id" data-k="pph23" :checked="flags(row.id).pph23" :aria-label="`PPh 23 ${row.nomor}`" @change="setTax(row, 'pph23', $event)" /></template>
                <template #cell-11="{ row }"><input v-if="canAdd" class="rp-tax" type="checkbox" :data-id="row.id" data-k="pph21" :checked="flags(row.id).pph21" :aria-label="`PPh 21 ${row.nomor}`" @change="setTax(row, 'pph21', $event)" /></template>
                <template #cell-12="{ row }"><b class="num rp-net" :data-id="row.id">{{ rupiah(net(row).dibayarkan) }}</b></template>
                <template #cell-13="{ row }">{{ tanggal(row.approved_date) }}</template>
                <template #cell-14="{ row }"><span v-if="row.alasan_tolak_terakhir" class="rp-reject">{{ row.alasan_tolak_terakhir }}</span><span v-else class="muted">—</span></template>
                <template #cell-15="{ row }"><button type="button" class="btn btn-outline sm" @click="openHistory(row)">Riwayat</button></template>
            </ServerTable>
            <p v-if="summary && !summary.jumlah" class="rp-empty">{{ hasFilter ? 'Tidak ada pengajuan yang cocok dengan filter ini.' : 'Belum ada Pengajuan Biaya yang menunggu pembayaran. Pengajuan muncul di sini setelah disetujui di menu Pengajuan Biaya (status Waiting Payment).' }}</p>
        </div>

        <ConfirmDialog v-if="arranging" title="Atur Pembayaran" size="xwide" confirm-label="Ajukan" :busy="form.processing || confirmation.pending.value" @cancel="arranging = false" @confirm="submit">
            <p class="muted">Pajak diatur di tabel Request Payment (kolom PPN, PPh 23, PPh 21) dan dihitung ulang oleh server, dibulatkan ke atas ke rupiah penuh. Di sini lengkapi keterangan dan lampiran.</p>
            <div class="rp-table">
                <table>
                    <thead><tr><th>Pengajuan</th><th>Rekening tujuan</th><th class="r">DPP</th><th>PPN 11%</th><th>Potongan PPh</th><th class="r">Dibayarkan</th><th>Keterangan Finance</th><th>Lampiran</th></tr></thead>
                    <tbody>
                        <tr v-for="(item, i) in form.items" :key="item.id">
                            <td><b>{{ selected[item.id].nomor }}</b><small class="muted">{{ JENIS_LABEL[selected[item.id].jenis] }} · {{ selected[item.id].pemohon || '—' }}</small></td>
                            <td><small>{{ selected[item.id].bank }} · {{ selected[item.id].no_rekening }}<br />{{ selected[item.id].nama_rekening }}</small></td>
                            <td class="r">{{ rupiah(Number(selected[item.id].total)) }}</td>
                            <td>{{ item.ppn ? rupiah(calc(item).ppn) : '—' }}</td>
                            <td>{{ item.pph21 ? `PPh 21 · ${rupiah(calc(item).pph)}` : item.pph23 ? `PPh 23 · ${rupiah(calc(item).pph)}` : '—' }}</td>
                            <td class="r"><b>{{ rupiah(calc(item).dibayarkan) }}</b></td>
                            <td><input v-model="item.keterangan_finance" type="text" maxlength="500" :aria-label="`Keterangan ${selected[item.id].nomor}`" placeholder="Opsional" /></td>
                            <td><input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" :aria-label="`Lampiran ${selected[item.id].nomor}`" @change="pickFiles(item, $event)" /><small v-if="item.lampiran.length" class="muted">{{ item.lampiran.length }} berkas</small><small v-if="fileErrors[item.id]" class="error" role="alert">{{ fileErrors[item.id] }}</small><small v-if="form.errors[`items.${i}.lampiran`]" class="error" role="alert">{{ form.errors[`items.${i}.lampiran`] }}</small></td>
                        </tr>
                    </tbody>
                    <tfoot><tr><th colspan="5" class="r">Total dibayarkan</th><th class="r">{{ rupiah(grandTotal) }}</th><th colspan="2"></th></tr></tfoot>
                </table>
            </div>
            <p v-if="errorText" class="error" role="alert">{{ errorText }}</p>
        </ConfirmDialog>

        <ConfirmDialog v-if="history" :title="`Riwayat penolakan ${history.row.nomor}`" info @cancel="history = null">
            <p v-if="historyError" class="error" role="alert">{{ historyError }}</p>
            <p v-else-if="!history.items.length" class="muted">Belum ada penolakan.</p>
            <ul v-else class="rp-history"><li v-for="(h, i) in history.items" :key="i"><b>{{ h.batch }}</b> · {{ dateTime(h.tanggal) }} · {{ h.oleh || '—' }}<p>{{ h.alasan }}</p></li></ul>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.rp-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 12px; }
.rp-cards > div { display: grid; gap: 1px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-cards span { color: var(--ink-70); font-size: 12px; }
.rp-cards strong { color: var(--navy); font-size: 17px; line-height: 1.3; font-variant-numeric: tabular-nums; }
.rp-cards small { color: var(--ink-70); font-size: 12px; font-variant-numeric: tabular-nums; }
.rp-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 16px; border-bottom: 1px solid var(--line); font-size: 13px; }
.rp-bar.on { background: var(--orange-50); }
.rp-bar-actions { display: inline-flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
.rp-empty { margin: 0; padding: 18px 16px 22px; text-align: center; color: var(--ink-70); }
.rp-table { overflow-x: auto; }
.rp-table table { width: 100%; border-collapse: collapse; }
.rp-table th, .rp-table td { padding: 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.rp-table th { white-space: nowrap; font-size: 12px; color: var(--ink-70); }
.rp-table input[type='text'] { width: 100%; min-width: 170px; margin: 0; }
.rp-table input[type='file'] { max-width: 210px; font-size: 12px; }
.rp-table .r { text-align: right; font-variant-numeric: tabular-nums; }
.rp-table small { display: block; }
.rp-tax, .rp-pick { width: 18px; height: 18px; cursor: pointer; }
.rp-net { white-space: nowrap; }
.rp-reject { color: #9C2636; }
.rp-history { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.rp-history p { margin: 4px 0 0; }
.num { font-variant-numeric: tabular-nums; }
</style>
