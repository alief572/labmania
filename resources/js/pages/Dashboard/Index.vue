<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { computed, reactive, ref } from 'vue';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { rupiah } from '../../composables/costing';


type Pj = { id: number; nomor: string; judul: string; jenis: string; lokasi: string | null; company: string | null; tgl_mulai: string | null; tgl_selesai: string | null; target: number; status: string };
type Todo = { type: 'mp' | 'pj'; id: number; nomor: string; judul: string; msg: string; warn: boolean };
const props = defineProps<{
    kpi: { final: number; public: number; b2b: number; pendapatan: number; peserta: number; profit: number; margin: number; draft: number; so: { total: number; open: number; siap: number; invoiced: number; gratis: number } };
    periode: { tahun: number | null; bulan: number | null }; years: number[]; jadwal: (Pj & { lewat: boolean })[]; jadwalTotal: number; todo: Todo[]; todoTotal: number; can: { master: boolean; sales: boolean; so: boolean };
}>();

const key = ref<'final' | 'pend' | 'prof' | 'draft' | 'so' | null>(null);
const totals = ref<Record<string, number>>({});
const titles = { final: 'Total Penjualan Program Final', pend: 'Total pendapatan', prof: 'Total profit', draft: 'Total masih Draft' } as const;
const FINAL_SRC = 'menu Daftar Penjualan Program, hanya yang berstatus Final (Draft dan Batal tidak dihitung). Angka rencana = isian Penjualan Program saat difinalkan.';
// Satu filter periode (tanggal mulai program) untuk seluruh Dashboard; disimpan di URL supaya tidak hilang saat dimuat ulang.
const periode = reactive<{ tahun: number | ''; bulan: number | '' }>({ tahun: props.periode.tahun ?? '', bulan: props.periode.bulan ?? '' });
const months = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('id-ID', { month: 'long' }));
const filtered = computed(() => !!(props.periode.tahun || props.periode.bulan));
const periodeLabel = computed(() => {
    const { tahun, bulan } = props.periode;
    if (bulan) return `${months[bulan - 1]} ${tahun ?? '(semua tahun)'}`;
    return tahun ? `Tahun ${tahun}` : 'Semua periode';
});
const query = () => Object.fromEntries(Object.entries(props.periode).filter(([, v]) => v).map(([k, v]) => [k, String(v)]));
const terapkan = () => router.get(appUrl('/'), Object.fromEntries(Object.entries(periode).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true });
function reset() { periode.tahun = ''; periode.bulan = ''; terapkan(); }
async function open(k: 'final' | 'pend' | 'prof' | 'draft' | 'so') {
    totals.value = {}; key.value = k;
    if (k !== 'so') return;
    sales.value = null; picked.value = null; soError.value = '';
    const response = await fetch(`${appUrl('/dashboard/kpi/so')}?${new URLSearchParams(query())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (response.ok) sales.value = (await response.json()).sales; else soError.value = 'Rincian tidak dapat dimuat.';
}
// Rencana vs aktual per Penjualan Program [DRA].
const kolom = { final: ['Peserta rencana', 'Peserta aktual', 'Selisih'], pend: ['Rencana', 'Aktual (bersih)', 'Selisih'], prof: ['Biaya rencana', 'Biaya aktual', 'Profit rencana', 'Profit aktual', 'Selisih profit'] } as const;
const columns = () => [
    { title: 'No', orderable: false }, { title: 'Penjualan Program', orderable: true }, { title: 'Status', orderable: false },
    ...(key.value && key.value !== 'draft' && key.value !== 'so' ? kolom[key.value] : []).map(title => ({ title, orderable: false, className: 'dt-body-right dt-head-right' })),
];
const selisih = (d: number, uang = true) => (d ? `${d > 0 ? '+' : '−'}${uang ? rupiah(Math.abs(d)) : Math.abs(d)}` : '0');
const selCls = (d: number) => (d ? (d > 0 ? 'pos' : 'neg') : 'muted');
const margin = (profit: number, dasar: number) => (dasar ? pct(Math.round((profit / dasar) * 1000) / 10) : '—');

type SoRow = { id: number; nomor: string; tanggal: string; program: string; judul: string; quotation: string; status: string; nilai: number };
type SalesRow = { id: number; nama: string; quotation: number; so: number; nilai: number; status: Record<string, number>; daftar: SoRow[] };
const SO_ST: [string, string][] = [['open', 'Belum siap invoice'], ['siap', 'Siap invoice'], ['invoiced', 'Invoiced'], ['gratis', 'Tanpa invoice (gratis)']];
const sales = ref<SalesRow[] | null>(null);
const picked = ref<SalesRow | null>(null);
const soError = ref('');
const jumlah = (f: (s: SalesRow) => number) => (sales.value ?? []).reduce((t, s) => t + f(s), 0);
const loaded = (result: { meta?: Record<string, unknown> }) => { totals.value = (result.meta?.totals ?? {}) as Record<string, number>; };
const tgl = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const range = (a: string | null, b: string | null) => (a && b && a !== b ? `${tgl(a)} – ${tgl(b)}` : a || b ? tgl((a || b) as string) : '—');
const where = (p: Pj) => (p.jenis === 'b2b' && p.company ? p.company : p.lokasi || '—');

const link = (t: Todo) => appUrl(t.type === 'mp' ? `/program/${t.id}` : `/sales/${t.id}`);
const pct = (v: number) => String(v).replace('.', ',') + '%';
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout title="Dashboard" full-width>
        <PageHead title="Dashboard" description="Ringkasan Master Program dan Penjualan Program. Angka adalah total Penjualan Program Final (rencana) pada periode yang dipilih, menurut tanggal mulai program." reference="FR-40 – FR-42" />
        <div class="dash-periode" role="group" aria-label="Periode Dashboard">
            <label><span class="sr-only">Tahun</span><select v-model="periode.tahun" @change="terapkan"><option value="">Semua tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label><span class="sr-only">Bulan</span><select v-model="periode.bulan" @change="terapkan"><option value="">Semua bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
            <button v-if="filtered" type="button" class="btn btn-outline sm" @click="reset">Tampilkan semua</button>
            <span class="muted" role="status">{{ periodeLabel }}</span>
        </div>
        <div class="kpis" role="list">
            <button type="button" class="kpi" role="listitem" @click="open('final')"><span class="kpi-l">Total Penjualan Program Final <small class="kpi-more">rincian ›</small></span><strong class="kpi-v">{{ kpi.final }}</strong><span class="kpi-s">Public {{ kpi.public }} · B2B {{ kpi.b2b }}</span></button>
            <button type="button" class="kpi" role="listitem" @click="open('pend')"><span class="kpi-l">Total pendapatan <small class="kpi-more">rincian ›</small></span><strong class="kpi-v">{{ rupiah(kpi.pendapatan) }}</strong><span class="kpi-s">Angka rencana: {{ kpi.peserta }} target peserta dari {{ kpi.final }} Penjualan Final</span></button>
            <button type="button" class="kpi" :class="kpi.profit < 0 ? 'bad' : 'good'" role="listitem" @click="open('prof')"><span class="kpi-l">Total profit <small class="kpi-more">rincian ›</small></span><strong class="kpi-v">{{ rupiah(kpi.profit) }}</strong><span class="kpi-s">Angka rencana: pendapatan − biaya (HPP) · margin {{ pct(kpi.margin) }}</span></button>
            <button type="button" class="kpi" :class="{ kwarn: kpi.draft }" role="listitem" @click="open('draft')"><span class="kpi-l">Total masih Draft <small class="kpi-more">rincian ›</small></span><strong class="kpi-v">{{ kpi.draft }}</strong><span class="kpi-s">Master Program + Penjualan Program belum Final</span></button>
            <button type="button" class="kpi" role="listitem" @click="open('so')"><span class="kpi-l">Total Sales Order <small class="kpi-more">rincian ›</small></span><strong class="kpi-v">{{ kpi.so.total }}</strong><span class="kpi-s">Belum siap invoice {{ kpi.so.open }} · Siap invoice {{ kpi.so.siap }} · Invoiced {{ kpi.so.invoiced }}<template v-if="kpi.so.gratis"> · Gratis {{ kpi.so.gratis }}</template></span></button>
        </div>

        <div class="dash-grid">
            <section class="panel dash-card" aria-labelledby="jadwal"><h2 id="jadwal">{{ filtered ? `Jadwal pelaksanaan · ${periodeLabel}` : 'Jadwal pelaksanaan' }} <small class="muted">Penjualan Program Final · klik baris untuk membuka</small></h2>
                <div v-if="jadwal.length" class="table-wrap"><table class="dash-jadwal">
                    <caption class="sr-only">Lima jadwal pelaksanaan</caption>
                    <thead><tr><th scope="col">Tanggal</th><th scope="col">Program</th><th scope="col">Jenis</th><th scope="col" class="money">Peserta</th></tr></thead>
                    <tbody><tr v-for="p in jadwal" :key="p.id" :class="{ 'dash-link': can.sales }" @click="can.sales && router.visit(appUrl(`/sales/${p.id}`))">
                        <td class="nowrap">{{ range(p.tgl_mulai, p.tgl_selesai) }}<small v-if="p.lewat" class="dash-lewat muted">Sudah lewat</small></td>
                        <td class="title"><Link v-if="can.sales" :href="appUrl(`/sales/${p.id}`)" @click.stop>{{ p.judul }}</Link><template v-else>{{ p.judul }}</template><small>{{ p.nomor }} · {{ where(p) }}</small></td>
                        <td><span class="tag" :class="`tag-${p.jenis}`">{{ p.jenis === 'b2b' ? 'B2B' : 'Public' }}</span></td><td class="money">{{ p.target }}</td>
                    </tr></tbody>
                </table></div>
                <p v-else class="empty">{{ filtered ? 'Tidak ada Penjualan Program Final pada periode ini.' : 'Belum ada Penjualan Program Final.' }}</p>
                <p v-if="jadwalTotal > jadwal.length" class="dash-empty">+{{ jadwalTotal - jadwal.length }} lainnya</p>
            </section>
            <section class="panel dash-card" aria-labelledby="tindakan"><h2 id="tindakan">Perlu tindakan</h2>
                <ul v-if="todo.length" class="dash-list">
                    <li v-for="t in todo" :key="`${t.type}-${t.id}-${t.msg}`" class="dash-link" @click="router.visit(link(t))"><Link :href="link(t)" @click.stop><span class="code">{{ t.nomor }}</span> {{ t.judul }}</Link><small :class="t.warn ? 'error' : 'muted'">{{ t.msg }}</small></li>
                </ul>
                <p v-else class="empty">Tidak ada yang perlu ditindaklanjuti.</p>
                <p v-if="todoTotal > todo.length" class="dash-empty">+{{ todoTotal - todo.length }} lainnya</p>
            </section>
        </div>

        <ConfirmDialog v-if="key" :title="key === 'so' ? (picked ? `Sales Order: ${picked.nama}` : 'Total Sales Order') : titles[key]" size="xwide" info @cancel="key = null">
            <p class="dash-src"><b>Periode:</b> {{ periodeLabel }}</p>
            <template v-if="key === 'so'">
                <p v-if="soError" class="error" role="alert">{{ soError }}</p>
                <p v-else-if="!sales" role="status">Memuat rincian…</p>
                <template v-else-if="picked">
                    <button type="button" class="btn btn-outline sm" @click="picked = null">← Semua sales</button>
                    <div v-if="picked.daftar.length" class="table-wrap"><table><thead><tr><th>Nomor SO</th><th>Program / Quotation</th><th>Status</th><th class="money">Nilai (sebelum PPN)</th></tr></thead><tbody>
                        <tr v-for="s in picked.daftar" :key="s.id"><td><Link v-if="can.so" class="code" :href="appUrl(`/sales-order/${s.id}`)">{{ s.nomor }}</Link><span v-else class="code">{{ s.nomor }}</span><br><span class="muted">{{ s.tanggal }}</span></td><td>{{ s.judul }}<br><span class="muted">{{ s.program }} · {{ s.quotation }}</span></td><td>{{ SO_ST.find(([k]) => k === s.status)?.[1] }}</td><td class="money">{{ rupiah(s.nilai) }}</td></tr>
                    </tbody></table></div>
                    <p v-else class="empty">Sales ini belum punya Sales Order. SO terbentuk saat quotation-nya Deal.</p>
                </template>
                <template v-else>
                    <p class="dash-src"><b>Sumber data:</b> menu <b>Sales Order</b>, SO yang berlaku. SO batal karena reschedule atau program batal tidak dihitung. Sales = Sales pada quotation sumber SO.</p>
                    <p class="dash-src"><b>Perbandingan:</b> quotation yang dibuat sales dibanding SO yang terbentuk (quotation Deal). Nilai SO sebelum PPN. Status mengikuti menu Sales Order (Invoiced = semua peserta Deal sudah ditagih). Klik nama sales untuk daftar SO-nya.</p>
                    <div class="table-wrap"><table><thead><tr><th>Sales</th><th class="money">Quotation</th><th class="money">SO</th><th class="money">Jadi SO</th><th v-for="[k, l] in SO_ST" :key="k" class="money">{{ l }}</th><th class="money">Nilai SO</th></tr></thead>
                        <tbody><tr v-for="s in sales" :key="s.id" class="dash-link" tabindex="0" role="button" :aria-label="`Lihat Sales Order ${s.nama}`" @click="picked = s" @keydown.enter.prevent="picked = s" @keydown.space.prevent="picked = s"><td>{{ s.nama }}<template v-if="!s.so"><br><span class="muted">Belum ada SO</span></template></td><td class="money">{{ s.quotation }}</td><td class="money"><b>{{ s.so }}</b></td><td class="money">{{ s.quotation ? pct(Math.round((s.so / s.quotation) * 100)) : '—' }}</td><td v-for="[k] in SO_ST" :key="k" class="money">{{ s.status[k] }}</td><td class="money">{{ rupiah(s.nilai) }}</td></tr></tbody>
                        <tfoot><tr><td><b>Total {{ sales.length }} sales</b></td><td class="money">{{ jumlah((s) => s.quotation) }}</td><td class="money">{{ jumlah((s) => s.so) }}</td><td></td><td v-for="[k] in SO_ST" :key="k" class="money">{{ jumlah((s) => s.status[k]) }}</td><td class="money">{{ rupiah(jumlah((s) => s.nilai)) }}</td></tr></tfoot></table></div>
                    <p class="dash-src muted">Klik baris untuk membuka daftar SO sales itu.</p>
                </template>
            </template>
            <template v-else-if="key === 'draft'">
                <p class="dash-src"><b>Sumber data:</b> menu <b>Daftar Master Program</b> dan <b>Daftar Penjualan Program</b> yang berstatus <b>Draft</b> (belum difinalkan). Klik nomor untuk melanjutkan.</p>
                <p class="dash-src">Tidak ada perbandingan rencana dan aktual: data Draft belum dijual, jadi belum punya angka aktual.</p>
                <section v-for="source in ['master', 'penjualan']" :key="source">
                    <h3>{{ source === 'master' ? 'Master Program Draft' : 'Penjualan Program Draft' }}</h3>
                    <ServerTable search-start :url="appUrl('/dashboard/kpi/draft/data')" :label="source + ' Draft'" :filters="{ source, ...query() }" :columns="[{ title: 'No', orderable: false }, { title: 'Program', orderable: true }]">
                        <template #cell-0="{ number }">{{ number }}</template>
                        <template #cell-1="{ row }"><Link v-if="source === 'master' ? can.master : can.sales" :href="appUrl(source === 'master' ? `/program/${row.id}` : `/sales/${row.id}`)">{{ row.nomor }}</Link><span v-else>{{ row.nomor }}</span><small>{{ row.judul }}</small></template>
                    </ServerTable>
                </section>
            </template>
            <template v-else>
                <p class="dash-src"><b>Sumber data:</b> {{ FINAL_SRC }}</p>
                <p v-if="key === 'pend'" class="dash-src"><b>Rumus rencana:</b> harga jual / peserta × target peserta, lalu dijumlah semua penjualan.</p>
                <p v-if="key === 'prof'" class="dash-src"><b>Rumus:</b> profit = pendapatan − biaya. Biaya rencana = HPP (Fixed Cost + Variable Cost di form Penjualan Program).</p>
                <p class="dash-src"><b>Aktual:</b> sama dengan Report Profit Loss. Peserta dan pendapatan dari invoice (sebelum PPN), dikurangi refund yang selesai; biaya dari Pengajuan Biaya yang sudah Paid dan terealisasi. Program berstatus <b>Berjalan</b> (belum Close) aktualnya belum lengkap.</p>
                <ServerTable search-start :key="key" :url="appUrl(`/dashboard/kpi/${key}/data`)" :label="titles[key]" :columns="columns()" :filters="query()" refresh-on-visit @loaded="loaded">
                    <template #cell-0="{ number }">{{ number }}</template>
                    <template #cell-1="{ row }"><Link v-if="can.sales" :href="appUrl(`/sales/${row.id}`)">{{ row.nomor }}</Link><span v-else>{{ row.nomor }}</span><small>{{ row.judul }}</small><small><span class="tag" :class="`tag-${row.jenis}`">{{ row.jenis === 'b2b' ? 'B2B' : 'Public' }}</span> {{ where(row) }} · {{ range(row.tgl_mulai, row.tgl_selesai) }}</small></template>
                    <template #cell-2="{ row }"><span class="badge" :class="row.closed ? 'st-deal' : 'st-draft'">{{ row.closed ? 'Closed' : 'Berjalan' }}</span></template>
                    <template #cell-3="{ row }"><template v-if="key === 'final'">{{ row.target }}</template><template v-else-if="key === 'pend'">{{ rupiah(row.pendapatan) }}<small>{{ rupiah(row.harga) }} × {{ row.target }}</small></template><template v-else>{{ rupiah(row.fixed + row.variable) }}</template></template>
                    <template #cell-4="{ row }"><template v-if="key === 'final'">{{ row.akt_peserta }}</template><template v-else-if="key === 'pend'">{{ rupiah(row.akt_bersih) }}<small v-if="row.akt_refund">invoice {{ rupiah(row.akt_pendapatan) }} − refund {{ rupiah(row.akt_refund) }}</small></template><template v-else>{{ rupiah(row.akt_biaya) }}</template></template>
                    <template #cell-5="{ row }"><span v-if="key === 'final'" :class="selCls(row.akt_peserta - row.target)">{{ selisih(row.akt_peserta - row.target, false) }}</span><span v-else-if="key === 'pend'" :class="selCls(row.akt_bersih - row.pendapatan)">{{ selisih(row.akt_bersih - row.pendapatan) }}</span><template v-else><span :class="{ error: row.profit < 0 }">{{ rupiah(row.profit) }}</span><small>margin {{ margin(row.profit, row.pendapatan) }}</small></template></template>
                    <template #cell-6="{ row }"><span :class="{ error: row.akt_profit < 0 }">{{ rupiah(row.akt_profit) }}</span><small>margin {{ margin(row.akt_profit, row.akt_bersih) }}</small></template>
                    <template #cell-7="{ row }"><span :class="selCls(row.akt_profit - row.profit)">{{ selisih(row.akt_profit - row.profit) }}</span></template>
                </ServerTable>
                <div class="dash-total" role="status"><b>Total {{ totals.count ?? 0 }} penjualan</b>
                    <template v-if="key === 'final'"><span>Peserta rencana {{ totals.target ?? 0 }}</span><span>aktual {{ totals.akt_peserta ?? 0 }}</span><span>Selisih <b :class="selCls((totals.akt_peserta ?? 0) - (totals.target ?? 0))">{{ selisih((totals.akt_peserta ?? 0) - (totals.target ?? 0), false) }}</b></span></template>
                    <template v-else-if="key === 'pend'"><span>Rencana {{ rupiah(totals.pendapatan ?? 0) }}</span><span>Aktual {{ rupiah(totals.akt_bersih ?? 0) }}</span><span>Selisih <b :class="selCls((totals.akt_bersih ?? 0) - (totals.pendapatan ?? 0))">{{ selisih((totals.akt_bersih ?? 0) - (totals.pendapatan ?? 0)) }}</b></span></template>
                    <template v-else><span>Biaya rencana {{ rupiah((totals.fixed ?? 0) + (totals.variable ?? 0)) }}</span><span>aktual {{ rupiah(totals.akt_biaya ?? 0) }}</span><span>Profit rencana {{ rupiah(totals.profit ?? 0) }}</span><span>aktual {{ rupiah(totals.akt_profit ?? 0) }}</span><span>Selisih <b :class="selCls((totals.akt_profit ?? 0) - (totals.profit ?? 0))">{{ selisih((totals.akt_profit ?? 0) - (totals.profit ?? 0)) }}</b></span></template>
                </div>
                <p class="dash-src muted">Klik nomor penjualan untuk membuka datanya.</p>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.dash-lewat { display: block; }
.dash-periode { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.dash-periode label { flex: 0 1 200px; margin: 0; }
/* HP: tiap jadwal jadi kartu supaya Jenis dan Peserta tidak tersembunyi di luar layar. */
@media (max-width: 600px) {
    .dash-jadwal, .dash-jadwal tbody { display: block; }
    .dash-jadwal thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .dash-jadwal tr { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 12px 0; border-bottom: 1px solid var(--line); }
    .dash-jadwal tr:last-child { border-bottom: 0; }
    .dash-jadwal td { padding: 0; border: 0; }
    .dash-jadwal td.title { order: -1; flex-basis: 100%; min-width: 0; }
    .dash-jadwal td.money { margin-left: auto; }
    .dash-jadwal td.money::after { content: ' peserta'; }
}
</style>
