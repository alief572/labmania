<script setup lang="ts">
// Report › Profit Loss Penjualan (mockup mod-report.js): kartu ringkasan, plan vs aktual, tabel per program, rincian, Cetak, Export Excel.
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import ProfitLossCompare from '../../components/ProfitLossCompare.vue';
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';

type Angka = Record<'peserta' | 'pendapatan' | 'diskon' | 'refund' | 'bersih' | 'fixed' | 'variable' | 'biaya' | 'profit' | 'd_peserta' | 'd_diskon' | 'd_gratis' | 'd_lain' | 'n_gratis', number>;
type Row = { is_gratis: boolean; alasan_gratis: string | null; id: number; nomor: string; judul: string; jenis: string; customer: string; tgl_mulai: string; tgl_selesai: string; closed_date: string; closed_nama: string | null; harga: number; plan: Angka; akt: Angka };
type Detail = Row & {
    items: { kategori: string; item: string; luar: boolean; plan: number; akt: number }[];
    invoices: { id: number; nomor: string; tanggal: string; status: string; peserta: number; penjualan: number; ppn: number; biaya_lain: number; total: number; tanggal_bayar: string | null }[];
    refunds: { nomor: string; penerima: string; invoice: string; nominal: number }[];
    dokumen: { id: number; nomor: string; jenis: string; kategori: string; deskripsi: string; diajukan: number; id_er: number | null; nomor_er: string | null; status_er: string | null; aktual: number | null }[];
};
type Filters = { tahun: number | null; bulan: number | null; jenis: string; hasil: string; q: string };
const props = defineProps<{ filters: Filters; rows: Row[]; total: { plan: Angka; akt: Angka; program: number; rugi: number; gratis: number }; years: number[]; adaProgram: boolean }>();

const f = reactive({ tahun: props.filters.tahun ?? '', bulan: props.filters.bulan ?? '', jenis: props.filters.jenis, hasil: props.filters.hasil, q: props.filters.q });
const clean = () => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null).map(([k, v]) => [k, String(v)]));
const go = () => router.get(appUrl('/report/profit-loss'), clean(), { preserveState: true, preserveScroll: true, replace: true });
const exportUrl = computed(() => appUrl(`/report/profit-loss/export?${new URLSearchParams(clean())}`));
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => [f.tahun, f.bulan, f.jenis, f.hasil], () => { clearTimeout(timer); go(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
onBeforeUnmount(() => clearTimeout(timer));

const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const tanda = (d: number) => (d ? `${d > 0 ? '+' : '−'}${rupiah(Math.abs(d))}` : '0');
// naik = angka lebih besar lebih baik (pendapatan, profit); biaya sebaliknya.
const warna = (d: number, naik = true) => (!d ? 'muted' : (d > 0) === naik ? 'pos' : 'neg');
const margin = (a: Angka) => (a.bersih ? `${((a.profit / a.bersih) * 100).toFixed(1).replace('.', ',')}%` : '-');
const date = (iso?: string | null) => (iso ? new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const range = (a: string, b: string) => (!b || a === b ? date(a) : `${date(a)} – ${date(b)}`);
const waktu = (s?: string | null) => (s ? `${date(s)} ${s.slice(11, 16)}`.trim() : '—');
const orang = computed(() => props.total.akt.peserta - props.total.plan.peserta);

// Paginasi 10 baris per halaman seperti listBlock mockup; kartu ringkasan tetap menghitung semua baris terfilter.
const PER_PAGE = 10;
const halaman = ref(1);
const pages = computed(() => Math.max(1, Math.ceil(props.rows.length / PER_PAGE)));
const mulai = computed(() => (halaman.value - 1) * PER_PAGE);
const tampil = computed(() => props.rows.slice(mulai.value, mulai.value + PER_PAGE));
watch(() => props.rows, () => { halaman.value = 1; });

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
const jenisLabel = (j: string) => (j === 'b2b' ? 'B2B' : 'Public');
const kategori = (k: string) => (k === 'fixed' ? 'Fixed Cost' : 'Variable Cost');
</script>

<template>
    <Head title="Profit Loss Penjualan" />
    <AppLayout title="Profit Loss Penjualan" full-width>
        <PageHead title="Profit Loss Penjualan" description="Plan dan aktual per Penjualan Program yang sudah Closed. Laba kotor program, belum termasuk biaya manajemen."><a v-if="rows.length" class="btn btn-accent primary" data-tour="pl-xls" :href="exportUrl">Export Excel</a></PageHead>
        <div class="batch-card">
            <div v-if="!adaProgram" class="empty-state"><h2>Belum ada program Closed yang dapat Anda lihat</h2><p>Program masuk laporan setelah di-Close di <b>Manage Peserta</b>. Close hanya bisa dilakukan bila acara selesai, invoice dibayar, semua kasbon punya Expense Report Selesai, dan tidak ada pengajuan biaya yang menunggu.</p></div>
            <template v-else>
                <form class="toolbar" role="search" @submit.prevent="go">
                    <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="f.q" type="search" maxlength="100" placeholder="Cari program atau customer…" /></label>
                    <label><span class="sr-only">Tahun acara</span><select v-model="f.tahun"><option value="">Semua tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                    <label><span class="sr-only">Bulan acara</span><select v-model="f.bulan"><option value="">Semua bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                    <label><span class="sr-only">Jenis program</span><select v-model="f.jenis"><option value="">Public &amp; B2B</option><option value="public">Public</option><option value="b2b">B2B</option></select></label>
                    <label><span class="sr-only">Hasil</span><select v-model="f.hasil"><option value="">Untung &amp; rugi</option><option value="untung">Untung</option><option value="rugi">Rugi</option></select></label>
                </form>
                <section class="kpis pl-kpis" data-tour="pl-kpis" aria-label="Ringkasan">
                    <div class="kpi"><div class="kpi-l">Peserta</div><div class="kpi-v">{{ total.akt.peserta }}</div><div class="kpi-s">plan {{ total.plan.peserta }} · <span :class="orang < 0 ? 'neg' : 'pos'">{{ orang > 0 ? '+' : orang < 0 ? '−' : '' }}{{ Math.abs(orang) }}</span></div><div class="kpi-s">{{ total.program }} program</div></div>
                    <div class="kpi"><div class="kpi-l">Pendapatan Bersih</div><div class="kpi-v">{{ rupiah(total.akt.bersih) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.bersih) }} · <span :class="warna(total.akt.bersih - total.plan.bersih)">{{ tanda(total.akt.bersih - total.plan.bersih) }}</span></div><div class="kpi-s">setelah diskon {{ rupiah(total.akt.diskon) }} · refund {{ rupiah(total.akt.refund) }}</div></div>
                    <div class="kpi"><div class="kpi-l">Total Biaya</div><div class="kpi-v">{{ rupiah(total.akt.biaya) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.biaya) }} · <span :class="warna(total.akt.biaya - total.plan.biaya, false)">{{ tanda(total.akt.biaya - total.plan.biaya) }}</span></div><div class="kpi-s">fixed {{ rupiah(total.akt.fixed) }} · variable {{ rupiah(total.akt.variable) }}</div></div>
                    <div class="kpi" :class="total.akt.profit < 0 ? 'bad' : 'good'"><div class="kpi-l">Profit (Rugi)</div><div class="kpi-v">{{ rupiah(total.akt.profit) }}</div><div class="kpi-s">plan {{ rupiah(total.plan.profit) }} · <span :class="warna(total.akt.profit - total.plan.profit)">{{ tanda(total.akt.profit - total.plan.profit) }}</span></div><div class="kpi-s">margin {{ margin(total.akt) }} · {{ total.program - total.rugi - total.gratis }} untung, {{ total.rugi }} rugi<template v-if="total.gratis">, {{ total.gratis }} gratis</template></div></div>
                </section>
                <details class="pl-det" data-tour="pl-det"><summary>Ringkasan Plan vs Aktual per komponen</summary><ProfitLossCompare :plan="total.plan" :akt="total.akt" /></details>
                <p class="hint-line pl-cap">Angka tebal = aktual, angka kecil = plan. Klik nomor program untuk rincian invoice, refund, dan biaya per item.</p>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th class="num">No</th><th>Program</th><th class="money">Peserta</th><th class="money">Pendapatan Bersih</th><th class="money">Total Biaya</th><th class="money">Profit (Rugi)</th><th class="money">Selisih Profit</th><th class="money">Margin</th><th class="act">Aksi</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, n) in tampil" :key="r.id"><td class="num">{{ mulai + n + 1 }}</td>
                            <td class="pl-prog"><button type="button" class="pl-link code" data-tour="pl-view" @click="open(r.id)">{{ r.nomor }}</button>
                                <div class="pl-judul">{{ r.judul }}</div>
                                <div class="pl-meta"><span class="tag" :class="`tag-${r.jenis}`">{{ jenisLabel(r.jenis) }}</span> <span v-if="r.is_gratis" class="tag tag-gratis">Gratis</span> {{ range(r.tgl_mulai, r.tgl_selesai) }} · {{ r.customer }} · Closed {{ date(r.closed_date) }}<template v-if="r.is_gratis && r.alasan_gratis"><br>Gratis: {{ r.alasan_gratis }}</template></div></td>
                            <td class="money"><b>{{ r.akt.peserta }}</b><br><span class="muted">plan {{ r.plan.peserta }}</span></td>
                            <td class="money"><b>{{ rupiah(r.akt.bersih) }}</b><br><span class="muted">plan {{ rupiah(r.plan.bersih) }}</span><template v-if="r.akt.diskon"><br><span class="muted">diskon {{ rupiah(r.akt.diskon) }}</span></template></td>
                            <td class="money"><b>{{ rupiah(r.akt.biaya) }}</b><br><span class="muted">plan {{ rupiah(r.plan.biaya) }}</span></td>
                            <td class="money"><b :class="{ neg: r.akt.profit < 0 }">{{ rupiah(r.akt.profit) }}</b><br><span class="muted">plan {{ rupiah(r.plan.profit) }}</span></td>
                            <td class="money"><span :class="warna(r.akt.profit - r.plan.profit)">{{ tanda(r.akt.profit - r.plan.profit) }}</span></td>
                            <td class="money"><span v-if="r.is_gratis" class="muted">gratis</span><span v-else :class="{ neg: r.akt.profit < 0 }">{{ margin(r.akt) }}</span></td>
                            <td class="act"><ActionMenu><button type="button" @click="open(r.id)">Lihat Rincian</button><a :href="appUrl(`/report/profit-loss/${r.id}/pdf`)" target="_blank" rel="noopener">Cetak</a></ActionMenu></td></tr>
                        <tr v-if="!rows.length"><td colspan="9" class="empty">Tidak ada data yang cocok.</td></tr>
                    </tbody>
                    <!-- PL-FR-05: total semua baris terfilter (bukan hanya halaman ini), sama dengan kartu ringkasan. -->
                    <tfoot v-if="rows.length" class="pl-total">
                        <tr><td></td><td>Total {{ total.program }} program</td>
                            <td class="money"><b>{{ total.akt.peserta }}</b><br><span class="muted">plan {{ total.plan.peserta }}</span></td>
                            <td class="money"><b>{{ rupiah(total.akt.bersih) }}</b><br><span class="muted">plan {{ rupiah(total.plan.bersih) }}</span><template v-if="total.akt.diskon"><br><span class="muted">diskon {{ rupiah(total.akt.diskon) }}</span></template></td>
                            <td class="money"><b>{{ rupiah(total.akt.biaya) }}</b><br><span class="muted">plan {{ rupiah(total.plan.biaya) }}</span></td>
                            <td class="money"><b :class="{ neg: total.akt.profit < 0 }">{{ rupiah(total.akt.profit) }}</b><br><span class="muted">plan {{ rupiah(total.plan.profit) }}</span></td>
                            <td class="money"><span :class="warna(total.akt.profit - total.plan.profit)">{{ tanda(total.akt.profit - total.plan.profit) }}</span></td>
                            <td class="money"><span :class="{ neg: total.akt.profit < 0 }">{{ margin(total.akt) }}</span></td>
                            <td></td></tr>
                    </tfoot>
                </table></div>
                <div class="pager"><span>{{ rows.length ? `Menampilkan ${mulai + 1}–${mulai + tampil.length} dari ${rows.length} data` : '0 data' }}</span>
                    <div class="pg-btns"><button type="button" class="pg" :disabled="halaman === 1" aria-label="Sebelumnya" @click="halaman--">‹</button><button v-for="p in pages" :key="p" type="button" class="pg" :class="{ on: p === halaman }" :aria-current="p === halaman ? 'page' : undefined" @click="halaman = p">{{ p }}</button><button type="button" class="pg" :disabled="halaman === pages" aria-label="Berikutnya" @click="halaman++">›</button></div></div>
            </template>
        </div>
        <ConfirmDialog v-if="opened" :title="detail ? `Profit Loss ${detail.nomor}` : 'Profit Loss'" size="xwide" info @cancel="opened = false">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-else-if="!detail" role="status">Memuat rincian…</p>
            <template v-else>
                <p v-if="detail.is_gratis" class="notice"><b>Program gratis</b>{{ detail.alasan_gratis ? ` (${detail.alasan_gratis})` : '' }}: tidak ada invoice dan pendapatan, jadi profit = minus total biaya. Bandingkan biaya aktual dengan plan.</p>
                <p class="hint-line top">{{ detail.judul }} · <span class="tag" :class="`tag-${detail.jenis}`">{{ jenisLabel(detail.jenis) }}</span> {{ range(detail.tgl_mulai, detail.tgl_selesai) }} · {{ detail.customer }} · Closed oleh {{ detail.closed_nama || '—' }}, {{ waktu(detail.closed_date) }}</p>
                <h3 class="pl-h">1. Plan vs Aktual</h3>
                <ProfitLossCompare :plan="detail.plan" :akt="detail.akt" :harga="Number(detail.harga)" />
                <h3 class="pl-h">2. Invoice</h3>
                <div v-if="detail.invoices.length" class="table-wrap"><table class="table"><thead><tr><th>No. Invoice</th><th>Tanggal</th><th class="money">Peserta</th><th class="money">Penjualan</th><th class="money">PPN</th><th class="money">Biaya lain-lain</th><th class="money">Total Tagihan</th><th>Pembayaran</th></tr></thead><tbody>
                    <tr v-for="i in detail.invoices" :key="i.id" :class="{ 'is-off': i.status === 'batal' }"><td><Link v-if="allowed('invoicing')" class="code" :href="appUrl(`/invoicing/${i.id}`)">{{ i.nomor }}</Link><span v-else class="code">{{ i.nomor }}</span><template v-if="i.status === 'batal'"> <span class="badge off">Batal, tidak dihitung</span></template></td><td>{{ date(i.tanggal) }}</td><td class="money">{{ i.peserta }}</td><td class="money">{{ rupiah(i.penjualan) }}</td><td class="money">{{ rupiah(i.ppn) }}</td><td class="money">{{ rupiah(i.biaya_lain) }}</td><td class="money">{{ rupiah(i.total) }}</td><td>{{ i.tanggal_bayar ? `Dibayar ${date(i.tanggal_bayar)}` : 'Belum dibayar' }}</td></tr>
                </tbody></table></div>
                <p v-else class="muted">{{ detail.is_gratis ? 'Program gratis: tidak ada invoice.' : 'Belum ada invoice.' }}</p>
                <p class="hint-line">Pendapatan = kolom <b>Penjualan</b> (sebelum PPN). PPN dan biaya lain-lain tidak dihitung sebagai pendapatan.</p>
                <h3 class="pl-h">3. Refund selesai</h3>
                <div v-if="detail.refunds.length" class="table-wrap"><table class="table"><thead><tr><th>No. Refund</th><th>Peserta / Company</th><th>Invoice</th><th class="money">Nominal</th></tr></thead><tbody>
                    <tr v-for="x in detail.refunds" :key="x.nomor"><td class="code">{{ x.nomor }}</td><td>{{ x.penerima }}</td><td class="code">{{ x.invoice }}</td><td class="money">{{ rupiah(x.nominal) }}</td></tr>
                </tbody></table></div>
                <p v-else class="muted">Tidak ada Refund pada program ini.</p>
                <h3 class="pl-h">4. Biaya per item</h3>
                <div v-if="detail.items.length" class="table-wrap"><table class="table"><thead><tr><th>Kategori</th><th>Item</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead><tbody>
                    <tr v-for="(i, n) in detail.items" :key="n"><td>{{ kategori(i.kategori) }}</td><td>{{ i.item }} <span v-if="i.luar" class="tag tag-ob">di luar costing</span></td><td class="money">{{ rupiah(i.plan) }}</td><td class="money">{{ rupiah(i.akt) }}</td><td class="money"><span :class="warna(i.akt - i.plan, false)">{{ tanda(i.akt - i.plan) }}</span></td></tr>
                </tbody></table></div>
                <p v-else class="muted">Belum ada item biaya.</p>
                <h3 class="pl-h">5. Dokumen biaya</h3>
                <div v-if="detail.dokumen.length" class="table-wrap"><table class="table"><thead><tr><th>No. Pengajuan</th><th>Jenis</th><th>Kategori</th><th>Deskripsi</th><th class="money">Diajukan</th><th>Expense Report</th><th class="money">Aktual</th></tr></thead><tbody>
                    <tr v-for="d in detail.dokumen" :key="d.id"><td><Link v-if="allowed('pengajuan_biaya')" class="code" :href="appUrl(`/pengajuan-biaya/pengajuan/${d.id}`)">{{ d.nomor }}</Link><span v-else class="code">{{ d.nomor }}</span></td><td>{{ d.jenis === 'kasbon' ? 'Kasbon' : 'Direct Payment' }}</td><td>{{ kategori(d.kategori) }}</td><td>{{ d.deskripsi }}</td><td class="money">{{ rupiah(d.diajukan) }}</td>
                        <td><span v-if="d.jenis !== 'kasbon'" class="muted">Direct Payment, tanpa Expense Report</span><template v-else-if="d.nomor_er"><Link v-if="allowed('expense_report')" class="code" :href="appUrl(`/expense-report/${d.id_er}`)">{{ d.nomor_er }}</Link><span v-else class="code">{{ d.nomor_er }}</span><br><span class="badge" :class="d.status_er === 'Disetujui' ? 'st-paid' : 'st-menunggu'">{{ d.status_er }}</span></template><span v-else class="muted">Belum ada Expense Report</span></td>
                        <td class="money"><span v-if="d.aktual === null" class="badge off">Tidak dihitung</span><b v-else>{{ rupiah(d.aktual) }}</b></td></tr>
                </tbody></table></div>
                <p v-else class="muted">Belum ada pengajuan biaya yang Paid.</p>
            </template>
            <template #footer>
                <div class="form-actions dialog-foot">
                    <button type="button" @click="opened = false">Tutup</button>
                    <a v-if="detail" class="btn btn-primary" :href="appUrl(`/report/profit-loss/${detail.id}/pdf`)" target="_blank" rel="noopener">Cetak</a>
                </div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
/* Port mockup style.css: .pl-*, .inv-link. */
.toolbar label:not(.search) { display: contents; }
.toolbar select { width: auto; margin: 0; }
.toolbar .search input, .toolbar select { font-weight: 400; }
.pl-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); padding: 16px 16px 4px; }
/* Kartu hanya ringkasan, bukan tombol (beda dengan .kpi global). */
.pl-kpis .kpi { display: block; cursor: default; }
.pl-kpis .kpi:hover { transform: none; box-shadow: none; border-color: var(--line); border-top-color: var(--navy); }
.pl-kpis .kpi.bad:hover { border-top-color: var(--orange-600); }
.pl-kpis .kpi-v { font-size: 20px; overflow-wrap: anywhere; }
.pl-det { margin: 8px 16px 4px; border: 1px solid var(--line); border-radius: 8px; }
.pl-det summary { min-height: 0; padding: 9px 12px; font-size: 13px; font-weight: 600; }
.pl-det summary:hover { background: var(--navy-50); }
.pl-det[open] summary { border-bottom: 1px solid var(--line); }
.pl-det .table-wrap { border: 0; border-radius: 0; box-shadow: none; }
.pl-cap { margin: 10px 16px 8px; }
.batch-card > .table-wrap { border-top: 1px solid var(--line); }
.pl-prog { min-width: 240px; }
.pl-total td { border-top: 2px solid var(--navy-100); border-bottom: 0; background: var(--navy-50); font-weight: 700; }
.pl-total .muted { font-weight: 400; }
.pl-link { min-height: 24px; padding: 0; border: 0; background: none; color: var(--navy); font-size: 12.5px; }
.pl-link:hover { text-decoration: underline; }
.pl-judul { font-weight: 600; margin-top: 2px; }
.pl-meta { font-size: 12px; margin-top: 2px; color: var(--ink-50); }
.pl-h { font-size: 14px; margin: 18px 0 8px; color: var(--navy); }
.money, .code { white-space: nowrap; }
.money .muted { font-size: 11.5px; }
.muted { color: var(--ink-50); }
.pos { color: var(--navy); font-weight: 600; }
.neg { color: #8A6410; font-weight: 700; }
.tag.tag-ob { background: var(--orange-50); border-color: var(--orange-600); color: var(--ink); font-weight: 700; font-size: 10.5px; margin-left: 4px; }
@media (max-width: 1100px) { .pl-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .pl-kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
