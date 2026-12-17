<script setup lang="ts">
// Report › Profit Loss Penjualan (mockup mod-report.js): kartu ringkasan, plan vs aktual, tabel per program, rincian, Cetak, Export Excel.
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';

type Angka = Record<'peserta' | 'pendapatan' | 'diskon' | 'refund' | 'bersih' | 'fixed' | 'variable' | 'biaya' | 'profit' | 'd_peserta' | 'd_diskon' | 'd_lain', number>;
type Row = { id: number; nomor: string; judul: string; jenis: string; customer: string; tgl_mulai: string; tgl_selesai: string; closed_date: string; closed_nama: string | null; plan: Angka; akt: Angka };
type Detail = Row & {
    items: { kategori: string; item: string; luar: boolean; plan: number; akt: number }[];
    invoices: { id: number; nomor: string; tanggal: string; status: string; peserta: number; penjualan: number; ppn: number; biaya_lain: number; total: number; tanggal_bayar: string | null }[];
    refunds: { nomor: string; penerima: string; invoice: string; nominal: number }[];
    dokumen: { id: number; nomor: string; jenis: string; kategori: string; deskripsi: string; diajukan: number; id_er: number | null; nomor_er: string | null; status_er: string | null; aktual: number | null }[];
};
type Filters = { tahun: number | null; bulan: number | null; jenis: string; hasil: string; q: string };
const props = defineProps<{ filters: Filters; rows: Row[]; total: { plan: Angka; akt: Angka; program: number; rugi: number }; years: number[]; adaProgram: boolean }>();

const f = reactive({ tahun: props.filters.tahun ?? '', bulan: props.filters.bulan ?? '', jenis: props.filters.jenis, hasil: props.filters.hasil, q: props.filters.q });
const clean = () => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null).map(([k, v]) => [k, String(v)]));
const go = () => router.get(appUrl('/report/profit-loss'), clean(), { preserveState: true, preserveScroll: true, replace: true });
const exportUrl = computed(() => appUrl(`/report/profit-loss/export?${new URLSearchParams(clean())}`));
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => [f.tahun, f.bulan, f.jenis, f.hasil], () => { clearTimeout(timer); go(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));

const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
// [kunci, label, naik]: naik = angka lebih besar lebih baik (pendapatan, profit); biaya sebaliknya.
const baris: [keyof Angka, string, boolean][] = [['peserta', 'Peserta', true], ['pendapatan', 'Pendapatan (sebelum PPN)', true], ['refund', 'Refund', false], ['bersih', 'Pendapatan Bersih', true],
    ['fixed', 'Biaya Fixed', false], ['variable', 'Biaya Variable', false], ['biaya', 'Total Biaya', false], ['profit', 'Profit (Rugi)', true]];
const nilai = (k: keyof Angka, v: number) => (k === 'peserta' ? String(v) : rupiah(v));
const tanda = (k: keyof Angka, d: number) => (d ? `${d > 0 ? '+' : '−'}${nilai(k, Math.abs(d))}` : '0');
const warna = (d: number, naik: boolean) => (!d ? 'muted' : (d > 0) === naik ? '' : 'neg');
const margin = (a: Angka) => (a.bersih ? `${((a.profit / a.bersih) * 100).toFixed(1).replace('.', ',')}%` : '-');
const date = (iso?: string | null) => (iso ? new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const range = (a: string, b: string) => (!b || a === b ? date(a) : `${date(a)} – ${date(b)}`);
const ket = (p: Angka, a: Angka) => `Selisih pendapatan ${tanda('pendapatan', a.pendapatan - p.pendapatan)}: jumlah peserta ${tanda('pendapatan', a.d_peserta)}, diskon quotation ${tanda('pendapatan', a.d_diskon)}${a.d_lain ? `, harga paket / lainnya ${tanda('pendapatan', a.d_lain)}` : ''}.`;

const page = usePage();
const allowed = (menu: string) => ((page.props.permissions as Record<string, string[]>)?.[menu] || []).includes('View');
const opened = ref(false);
const detail = ref<Detail | null>(null);
const error = ref('');
async function open(id: number) {
    opened.value = true; detail.value = null; error.value = '';
    const response = await fetch(appUrl(`/report/profit-loss/${id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (response.ok) detail.value = await response.json(); else error.value = 'Rincian tidak dapat dimuat.';
}
const kategori = (k: string) => (k === 'fixed' ? 'Fixed Cost' : 'Variable Cost');
</script>

<template>
    <Head title="Profit Loss Penjualan" />
    <AppLayout title="Profit Loss Penjualan" full-width>
        <PageHead title="Profit Loss Penjualan" description="Plan dan aktual per Penjualan Program yang sudah Closed. Laba kotor program, belum termasuk biaya manajemen."><a v-if="rows.length" class="btn btn-accent" :href="exportUrl">Export Excel</a></PageHead>
        <div class="batch-card">
            <div v-if="!adaProgram" class="pl-kosong"><h2>Belum ada program Closed yang dapat Anda lihat</h2><p>Program masuk laporan setelah di-Close di Manage Peserta.</p></div>
            <template v-else>
                <form class="toolbar" role="search" @submit.prevent="go">
                    <label class="search"><span class="sr-only">Cari</span><input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari program atau customer…" /></label>
                    <label><span class="sr-only">Tahun acara</span><select v-model="f.tahun" class="input sm"><option value="">Semua tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                    <label><span class="sr-only">Bulan acara</span><select v-model="f.bulan" class="input sm"><option value="">Semua bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                    <label><span class="sr-only">Jenis program</span><select v-model="f.jenis" class="input sm"><option value="">Public &amp; B2B</option><option value="public">Public</option><option value="b2b">B2B</option></select></label>
                    <label><span class="sr-only">Hasil</span><select v-model="f.hasil" class="input sm"><option value="">Untung &amp; rugi</option><option value="untung">Untung</option><option value="rugi">Rugi</option></select></label>
                </form>
                <section class="kpis" aria-label="Ringkasan">
                    <div class="kpi"><div class="kpi-l">Peserta</div><div class="kpi-v">{{ total.akt.peserta }}</div><div class="kpi-s">plan {{ total.plan.peserta }} · {{ total.program }} program</div></div>
                    <div class="kpi"><div class="kpi-l">Pendapatan Bersih</div><div class="kpi-v">{{ rupiah(total.akt.bersih) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.bersih) }}</div><div class="kpi-s">setelah diskon {{ rupiah(total.akt.diskon) }} · refund {{ rupiah(total.akt.refund) }}</div></div>
                    <div class="kpi"><div class="kpi-l">Total Biaya</div><div class="kpi-v">{{ rupiah(total.akt.biaya) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.biaya) }}</div><div class="kpi-s">fixed {{ rupiah(total.akt.fixed) }} · variable {{ rupiah(total.akt.variable) }}</div></div>
                    <div class="kpi" :class="total.akt.profit < 0 ? 'bad' : 'good'"><div class="kpi-l">Profit (Rugi)</div><div class="kpi-v">{{ rupiah(total.akt.profit) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.profit) }}</div><div class="kpi-s">margin {{ margin(total.akt) }} · {{ total.program - total.rugi }} untung, {{ total.rugi }} rugi</div></div>
                </section>
                <details class="pl-det"><summary>Ringkasan Plan vs Aktual per komponen</summary>
                    <div class="table-wrap"><table class="table"><thead><tr><th>Komponen</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead><tbody>
                        <tr v-for="[k, label, naik] in baris" :key="k"><td>{{ label }}</td><td class="money">{{ k === 'refund' ? '-' : nilai(k, total.plan[k]) }}</td><td class="money">{{ nilai(k, total.akt[k]) }}</td><td class="money" :class="warna(total.akt[k] - total.plan[k], naik)">{{ k === 'refund' ? '-' : tanda(k, total.akt[k] - total.plan[k]) }}</td></tr>
                        <tr><td>Margin</td><td class="money">{{ margin(total.plan) }}</td><td class="money">{{ margin(total.akt) }}</td><td></td></tr>
                    </tbody></table></div>
                    <p class="hint-line">{{ ket(total.plan, total.akt) }}</p>
                </details>
                <p class="hint-line">Angka tebal = aktual, angka kecil = plan. Klik nomor program untuk rincian.</p>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th class="num">No</th><th>Program</th><th class="money">Peserta</th><th class="money">Pendapatan Bersih</th><th class="money">Total Biaya</th><th class="money">Profit (Rugi)</th><th class="money">Selisih Profit</th><th class="money">Margin</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, n) in rows" :key="r.id"><td class="num">{{ n + 1 }}</td>
                            <td><button type="button" class="link code" @click="open(r.id)">{{ r.nomor }}</button><br>{{ r.judul }}<br><span class="muted">{{ r.jenis === 'b2b' ? 'B2B' : 'Public' }} · {{ range(r.tgl_mulai, r.tgl_selesai) }} · {{ r.customer }} · Closed {{ date(r.closed_date) }}</span></td>
                            <td class="money"><b>{{ r.akt.peserta }}</b><br><span class="muted">plan {{ r.plan.peserta }}</span></td>
                            <td class="money"><b>{{ rupiah(r.akt.bersih) }}</b><br><span class="muted">plan {{ rupiah(r.plan.bersih) }}</span><template v-if="r.akt.diskon"><br><span class="muted">diskon {{ rupiah(r.akt.diskon) }}</span></template></td>
                            <td class="money"><b>{{ rupiah(r.akt.biaya) }}</b><br><span class="muted">plan {{ rupiah(r.plan.biaya) }}</span></td>
                            <td class="money"><b :class="{ neg: r.akt.profit < 0 }">{{ rupiah(r.akt.profit) }}</b><br><span class="muted">plan {{ rupiah(r.plan.profit) }}</span></td>
                            <td class="money" :class="warna(r.akt.profit - r.plan.profit, true)">{{ tanda('profit', r.akt.profit - r.plan.profit) }}</td>
                            <td class="money" :class="{ neg: r.akt.profit < 0 }">{{ margin(r.akt) }}</td>
                            <td><ActionMenu><button type="button" @click="open(r.id)">Lihat Rincian</button><a :href="appUrl(`/report/profit-loss/${r.id}/pdf`)" target="_blank" rel="noopener">Cetak</a></ActionMenu></td></tr>
                        <tr v-if="!rows.length"><td colspan="9">Tidak ada program yang cocok dengan filter.</td></tr>
                    </tbody>
                </table></div>
            </template>
        </div>
        <ConfirmDialog v-if="opened" :title="detail ? `Profit Loss ${detail.nomor}` : 'Profit Loss'" size="xwide" info @cancel="opened = false">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-else-if="!detail" role="status">Memuat rincian…</p>
            <template v-else>
                <p class="hint-line">{{ detail.judul }} · {{ range(detail.tgl_mulai, detail.tgl_selesai) }} · {{ detail.customer }} · Closed oleh {{ detail.closed_nama || '—' }}, {{ date(detail.closed_date) }}</p>
                <a class="btn btn-outline" :href="appUrl(`/report/profit-loss/${detail.id}/pdf`)" target="_blank" rel="noopener">Cetak</a>
                <h3>1. Plan vs Aktual</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>Komponen</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead><tbody>
                    <tr v-for="[k, label, naik] in baris" :key="k"><td>{{ label }}</td><td class="money">{{ k === 'refund' ? '-' : nilai(k, detail.plan[k]) }}</td><td class="money">{{ nilai(k, detail.akt[k]) }}</td><td class="money" :class="warna(detail.akt[k] - detail.plan[k], naik)">{{ k === 'refund' ? '-' : tanda(k, detail.akt[k] - detail.plan[k]) }}</td></tr>
                    <tr><td>Margin</td><td class="money">{{ margin(detail.plan) }}</td><td class="money">{{ margin(detail.akt) }}</td><td></td></tr>
                </tbody></table></div>
                <p class="hint-line">{{ ket(detail.plan, detail.akt) }}</p>
                <h3>2. Invoice</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>No. Invoice</th><th>Tanggal</th><th class="money">Peserta</th><th class="money">Penjualan</th><th class="money">PPN</th><th class="money">Biaya lain-lain</th><th class="money">Total Tagihan</th><th>Pembayaran</th></tr></thead><tbody>
                    <tr v-for="i in detail.invoices" :key="i.id" :class="{ muted: i.status === 'batal' }"><td><Link v-if="allowed('invoicing')" class="code" :href="appUrl(`/invoicing/${i.id}`)">{{ i.nomor }}</Link><span v-else class="code">{{ i.nomor }}</span><template v-if="i.status === 'batal'"><br>Batal, tidak dihitung</template></td><td>{{ date(i.tanggal) }}</td><td class="money">{{ i.peserta }}</td><td class="money">{{ rupiah(i.penjualan) }}</td><td class="money">{{ rupiah(i.ppn) }}</td><td class="money">{{ rupiah(i.biaya_lain) }}</td><td class="money">{{ rupiah(i.total) }}</td><td>{{ i.tanggal_bayar ? `Dibayar ${date(i.tanggal_bayar)}` : 'Belum dibayar' }}</td></tr>
                    <tr v-if="!detail.invoices.length"><td colspan="8">Belum ada invoice.</td></tr>
                </tbody></table></div>
                <h3>3. Refund selesai</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>No. Refund</th><th>Peserta / Company</th><th>Invoice</th><th class="money">Nominal</th></tr></thead><tbody>
                    <tr v-for="x in detail.refunds" :key="x.nomor"><td class="code">{{ x.nomor }}</td><td>{{ x.penerima }}</td><td class="code">{{ x.invoice }}</td><td class="money">{{ rupiah(x.nominal) }}</td></tr>
                    <tr v-if="!detail.refunds.length"><td colspan="4">Tidak ada Refund pada program ini.</td></tr>
                </tbody></table></div>
                <h3>4. Biaya per item</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>Kategori</th><th>Item</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead><tbody>
                    <tr v-for="(i, n) in detail.items" :key="n"><td>{{ kategori(i.kategori) }}</td><td>{{ i.item }} <span v-if="i.luar" class="tag tag-ob">di luar costing</span></td><td class="money">{{ rupiah(i.plan) }}</td><td class="money">{{ rupiah(i.akt) }}</td><td class="money" :class="warna(i.akt - i.plan, false)">{{ tanda('biaya', i.akt - i.plan) }}</td></tr>
                    <tr v-if="!detail.items.length"><td colspan="5">Belum ada item biaya.</td></tr>
                </tbody></table></div>
                <h3>5. Dokumen biaya</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>No. Pengajuan</th><th>Jenis</th><th>Kategori</th><th>Deskripsi</th><th class="money">Diajukan</th><th>Expense Report</th><th class="money">Aktual</th></tr></thead><tbody>
                    <tr v-for="d in detail.dokumen" :key="d.id"><td><Link v-if="allowed('pengajuan_biaya')" class="code" :href="appUrl(`/pengajuan-biaya/pengajuan/${d.id}`)">{{ d.nomor }}</Link><span v-else class="code">{{ d.nomor }}</span></td><td>{{ d.jenis === 'kasbon' ? 'Kasbon' : 'Direct Payment' }}</td><td>{{ kategori(d.kategori) }}</td><td>{{ d.deskripsi }}</td><td class="money">{{ rupiah(d.diajukan) }}</td>
                        <td><span v-if="d.jenis !== 'kasbon'" class="muted">Direct Payment, tanpa Expense Report</span><template v-else-if="d.nomor_er"><Link v-if="allowed('expense_report')" class="code" :href="appUrl(`/expense-report/${d.id_er}`)">{{ d.nomor_er }}</Link><span v-else class="code">{{ d.nomor_er }}</span><br>{{ d.status_er }}</template><span v-else class="muted">Belum ada Expense Report</span></td>
                        <td class="money">{{ d.aktual === null ? 'Tidak dihitung' : rupiah(d.aktual) }}</td></tr>
                    <tr v-if="!detail.dokumen.length"><td colspan="7">Belum ada pengajuan biaya yang Paid.</td></tr>
                </tbody></table></div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pl-det { margin: 12px 0; }
.pl-det summary { cursor: pointer; font-weight: 600; min-height: 32px; }
.pl-kosong { padding: 24px; text-align: center; }
</style>
