<script setup lang="ts">
// Record Request Payment (RP-FR-12, RP-FR-13), susunan mengikuti layar Record Sendigs: tab Pengajuan Baru (Batch) dan Per Transaksi (Approved). Baca saja;
// nilai pajak dan dibayarkan adalah nilai saat diajukan. Detail batch (rincian transfer dan keputusan) dibuka lewat tombol View.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import { postPdf } from '../../composables/pdf';
import PrintButton from '../../components/PrintButton.vue';
import TglDibutuhkan from '../../components/TglDibutuhkan.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { JENIS_LABEL } from '../../types/requestPayment';

const props = defineProps<{ filters: Record<string, string>; kategori: string[] }>();
const f = reactive({ tab: 'batch', q: '', dari: '', sampai: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
function visit(extra: Record<string, string> = {}) { router.get(appUrl('/record-request-payment'), { ...f, ...extra }, { preserveState: true, preserveScroll: true, replace: true }); }
watch(() => [f.q, f.dari, f.sampai], () => { clearTimeout(timer); timer = setTimeout(() => visit(), 300); });
onBeforeUnmount(() => clearTimeout(timer));
function pick(tab: 'batch' | 'pengajuan') { f.tab = tab; visit({ tab }); }
// Tab Per Transaksi hanya memuat pengajuan yang disetujui.
const itemFilters = () => ({ ...props.filters, keputusan: 'disetujui' });
const exportUrl = computed(() => appUrl(`/record-request-payment/export-item?${new URLSearchParams(Object.fromEntries(Object.entries({ q: f.q, dari: f.dari, sampai: f.sampai, keputusan: 'disetujui' }).filter(([, v]) => v))).toString()}`));
// Export Excel Beberapa PGJ (Sendigs: modal Export Beberapa PGJ): filter periode diputuskan, status bayar, kategori; PGJ dicentang lalu Excel Plan Cash Flow atau PDF Dokumen gabungan.
type ExportRow = { id: number; nomor: string; decided_date: string | null; count: number; all: number; paid: number; net: string };
const pad = (n: number) => String(n).padStart(2, '0');
const today = new Date();
const exp = reactive({ open: false, status: 'belum', dari: `${today.getFullYear()}-${pad(today.getMonth() + 1)}-01`, sampai: `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`, kategori: '' });
const expRows = ref<ExportRow[]>([]);
const expOff = ref<Record<number, boolean>>({});
const expError = ref('');
const expBusy = ref(false);
let expSeq = 0;
const expQuery = () => ({ dari: exp.dari, sampai: exp.sampai, status: exp.status, kategori: exp.kategori });
const expOn = computed(() => expRows.value.filter(r => !expOff.value[r.id]));
const expNet = computed(() => expOn.value.reduce((sum, r) => sum + Number(r.net), 0));
const expAll = computed({ get: () => expRows.value.length > 0 && expOn.value.length === expRows.value.length, set: (on: boolean) => { expOff.value = on ? {} : Object.fromEntries(expRows.value.map(r => [r.id, true])); } });
const expUrl = computed(() => appUrl(`/record-request-payment/export-pgj?${new URLSearchParams({ ...expQuery(), batches: expOn.value.map(r => r.id).join(',') }).toString()}`));
async function expLoad() {
    const token = ++expSeq;
    expOff.value = {}; expRows.value = []; expError.value = '';
    if (!exp.dari || !exp.sampai || exp.dari > exp.sampai) { expError.value = 'Isi periode tanggal diputuskan dengan benar untuk melihat PGJ yang akan diekspor.'; return; }
    try {
        const response = await fetch(appUrl(`/record-request-payment/export-pgj/data?${new URLSearchParams(expQuery()).toString()}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        const data = (await response.json()).batches as ExportRow[];
        if (token === expSeq) expRows.value = data;
    } catch { if (token === expSeq) expError.value = 'Gagal memuat daftar PGJ.'; }
}
function expOpen() { exp.open = true; expLoad(); }
watch(() => [exp.status, exp.dari, exp.sampai, exp.kategori], () => { if (exp.open) expLoad(); });
async function expPdf() {
    expBusy.value = true; expError.value = '';
    try { await postPdf('/record-request-payment/dokumen', { ...expQuery(), batches: expOn.value.map(r => r.id) }); } catch (e) { expError.value = (e as Error).message; } finally { expBusy.value = false; }
}
const expStatus = (r: ExportRow) => (!r.paid ? 'Belum dibayar' : r.paid === r.all ? 'Sudah dibayar' : `Sebagian (${r.paid} dari ${r.all} dibayar)`);
const waktu = (v: string | null) => (v ? `${tanggal(v)} ${v.slice(11, 16)}` : '—');
const batchColumns = ['No. Pengajuan', 'Tanggal Pengajuan', 'Tanggal Diputuskan', 'Jumlah Transfer', 'Total Dibayarkan', 'Status', 'Action'].map(title => ({ title, orderable: false }));
const itemColumns = ['No. Dokumen', 'Batch', 'Kategori', 'Pemohon', 'Deskripsi', 'Tanggal Bayar', 'DPP', 'PPN', 'PPh', 'Dibayarkan', 'Action'].map(title => ({ title, orderable: false }));
</script>

<template>
    <Head title="Record Request Payment" /><AppLayout title="Record Request Payment" full-width>
        <PageHead title="Record Request Payment"><a v-if="f.tab === 'pengajuan'" class="btn btn-outline" :href="exportUrl">Export Excel</a><button v-if="f.tab === 'batch'" type="button" class="btn btn-outline" @click="expOpen">Export Excel Beberapa PGJ</button></PageHead>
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
                <template #cell-6="{ row }"><div class="rp-act"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id}`)">View</Link>
                    <a class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id}/export`)" :aria-label="`Print Excel ${row.nomor}`" title="Rekap Excel batch">Print</a>
                    <a class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id}/dokumen`)" target="_blank" rel="noopener" :aria-label="`PDF Dokumen ${row.nomor}`" title="Gabungan dokumen sumber dan lampiran PDF">PDF Dokumen</a></div></template>
            </ServerTable>
            <ServerTable v-else key="pengajuan" :url="appUrl('/record-request-payment/data')" label="Record per transaksi" :keyword="filters.q || ''" :filters="itemFilters()" :columns="itemColumns" refresh-on-visit>
                <template #cell-0="{ row }"><span class="rp-docnum"><PrintButton :url="row.print_url" :label="row.nomor" /><span class="code"><b>{{ row.nomor }}</b></span></span></template>
                <template #cell-1="{ row }">{{ row.batch }}</template>
                <template #cell-2="{ row }"><span class="badge st-final">{{ JENIS_LABEL[row.jenis] ?? row.jenis }}</span></template>
                <template #cell-3="{ row }">{{ row.pemohon || '—' }}</template>
                <template #cell-4="{ row }">{{ row.deskripsi }}</template>
                <template #cell-5="{ row }">{{ tanggal(row.paid_date) }}<TglDibutuhkan :value="row.tgl_dibutuhkan" /></template>
                <template #cell-6="{ row }"><span class="num">{{ rupiah(Number(row.dpp)) }}</span></template>
                <template #cell-7="{ row }"><span class="num">{{ Number(row.nilai_ppn) ? rupiah(Number(row.nilai_ppn)) : '-' }}</span></template>
                <template #cell-8="{ row }"><span class="num">{{ Number(row.nilai_pph) ? rupiah(Number(row.nilai_pph)) : '-' }}</span></template>
                <template #cell-9="{ row }"><b class="num">{{ rupiah(Number(row.dibayarkan)) }}</b></template>
                <template #cell-10="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/record-request-payment/${row.id_batch}`)">View</Link></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="exp.open" title="Export Beberapa PGJ (Excel / PDF)" size="wide" info @cancel="exp.open = false">
            <p class="muted">Hanya PGJ yang sudah diputuskan. Format Excel mengikuti Plan Cash Flow (sama dengan Print per PGJ). PDF Dokumen berisi dokumen sumber dan lampiran PDF pada transfer yang cocok dengan filter.</p>
            <div class="rp-exp-filter">
                <label>Status Pembayaran<select v-model="exp.status" class="input"><option value="belum">Belum dibayar</option><option value="dibayar">Sudah dibayar</option><option value="">Semua</option></select></label>
                <label>Diputuskan dari *<input v-model="exp.dari" class="input" type="date" :max="exp.sampai || undefined" /></label>
                <label>Sampai *<input v-model="exp.sampai" class="input" type="date" :min="exp.dari || undefined" /></label>
                <label>Kategori<select v-model="exp.kategori" class="input"><option value="">Semua</option><option v-for="k in kategori" :key="k" :value="k">{{ k }}</option></select></label>
            </div>
            <p v-if="expError" class="error" role="alert">{{ expError }}</p>
            <p v-else-if="!expRows.length" class="muted" role="status">Tidak ada PGJ yang sesuai filter.</p>
            <template v-else>
                <label class="rp-exp-all"><input v-model="expAll" type="checkbox" /> Select all <span class="muted">({{ expOn.length }} dari {{ expRows.length }} PGJ dipilih)</span></label>
                <div class="rp-exp-list"><table class="rp-exp-tbl">
                    <thead><tr><th></th><th>No. Pengajuan</th><th>Diputuskan</th><th>Transfer ikut</th><th>Status PGJ</th><th class="r">Dibayarkan</th></tr></thead>
                    <tbody><tr v-for="r in expRows" :key="r.id"><td><input type="checkbox" :checked="!expOff[r.id]" :aria-label="`Pilih ${r.nomor}`" @change="expOff[r.id] = !($event.target as HTMLInputElement).checked" /></td>
                        <td><b>{{ r.nomor }}</b></td><td>{{ waktu(r.decided_date) }}</td><td>{{ r.count }} dari {{ r.all }}</td><td>{{ expStatus(r) }}</td><td class="r">{{ rupiah(Number(r.net)) }}</td></tr></tbody>
                </table></div>
                <p class="rp-exp-sum"><b>{{ expOn.length }} PGJ</b> · Total dibayarkan <b>{{ rupiah(expNet) }}</b></p>
            </template>
            <template #footer>
                <div class="form-actions dialog-foot">
                    <button type="button" @click="exp.open = false">Tutup</button>
                    <a class="btn btn-outline" :class="{ disabled: !expOn.length }" :href="expOn.length ? expUrl : undefined" :aria-disabled="!expOn.length">Export Excel</a>
                    <button type="button" class="primary" :disabled="!expOn.length || expBusy" @click="expPdf">{{ expBusy ? 'Memproses…' : 'Download PDF Dokumen' }}</button>
                </div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.num { font-variant-numeric: tabular-nums; }
.rp-exp-filter { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin: 12px 0; }
.rp-exp-filter label { display: grid; gap: 4px; font-size: 13px; }
.rp-exp-all { display: block; margin: 8px 0 6px; font-weight: 600; }
.rp-exp-list { max-height: 260px; overflow: auto; border: 1px solid var(--line, #dde3ea); }
.rp-exp-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.rp-exp-tbl th, .rp-exp-tbl td { padding: 6px 8px; border-bottom: 1px solid var(--line, #e5e9ef); text-align: left; }
.rp-exp-tbl .r { text-align: right; }
.rp-exp-sum { margin: 8px 0 0; font-size: 13px; }
a.btn.disabled { pointer-events: none; opacity: 0.5; }
.rp-act { display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; }
.rp-intro { flex: 1 1 100%; margin: 0; }
.rp-sub { display: block; margin-top: 2px; color: var(--ink-70); font-size: 12px; }
</style>
