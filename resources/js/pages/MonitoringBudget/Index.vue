<script setup lang="ts">
// Monitoring Budget (mockup mod-pengajuan-biaya.js viewMb/listMb, MB-FR-01 – MB-FR-09): satu kartu berisi tab, toolbar (cari + filter),
// KPI, tabel per tab, dan pager; Export Excel di kepala halaman mengikuti filter aktif.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah } from '../../composables/costing';
type Filters = { tab: string; tahun: number | null; bulan: number | null; program: number | null; kategori: string; status: string; ob_status: string; q: string; page: number };
type Summary = { program: number; budget: number; overbudget_disetujui: number; overbudget_menunggu: number; diajukan: number; diajukan_kasbon: number; diajukan_dp: number; dibayar: number; realisasi: number; kasbon_belum: number; kasbon_belum_nominal: number; kasbon_terlambat: number; aktual: number; sisa: number; serapan: number; lebih_expense: number };
const props = defineProps<{ filters: Filters; summary: Summary; rows: Record<string, any>[]; total: number; pages: number; perPage: number; lateDays: number; programs: { id: number; nomor: string; judul?: string }[]; years: number[] }>();
const f = reactive({ tahun: props.filters.tahun ?? '', bulan: props.filters.bulan ?? '', program: props.filters.program ?? '', kategori: props.filters.kategori, status: props.filters.status, ob_status: props.filters.ob_status, q: props.filters.q });
const clean = (extra: Record<string, unknown> = {}) => Object.fromEntries(Object.entries({ ...f, tab: props.filters.tab, ...extra }).filter(([k, v]) => v !== '' && v !== null && v !== undefined && !(k === 'kategori' && v === 'all')));
const go = (extra: Record<string, unknown> = {}) => router.get(appUrl('/pengajuan-biaya/monitoring'), clean({ page: 1, ...extra }), { preserveState: true, preserveScroll: true, replace: true });
const qs = (extra: Record<string, unknown> = {}) => new URLSearchParams(Object.entries(clean(extra)).map(([k, v]) => [k, String(v)])).toString();
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => [f.tahun, f.bulan, f.program, f.kategori, f.status, f.ob_status], () => { clearTimeout(timer); go(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => go(), 300); });
onBeforeUnmount(() => clearTimeout(timer));

const tab = computed(() => props.filters.tab);
const tabs: [string, string][] = [['program', 'Per Program'], ['kasbon', 'Per Kasbon'], ['item', 'Per Item'], ['riwayat', 'Riwayat Overbudget']];
// Pindah tab: pencarian dikosongkan (placeholder dan isi yang dicari berbeda per tab), filter status hanya dibawa ke tab pemiliknya.
const tabUrl = (key: string) => appUrl(`/pengajuan-biaya/monitoring?${qs({ tab: key, page: undefined, q: undefined, status: key === 'kasbon' ? f.status : undefined, ob_status: key === 'riwayat' ? f.ob_status : undefined })}`);
const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const placeholder = computed(() => (tab.value === 'item' ? 'Cari program atau item…' : tab.value === 'riwayat' ? 'Cari nomor pengajuan, program, alasan, pengaju…' : 'Cari nomor program, kasbon, deskripsi, pemohon…'));
// Status laporan kasbon (mockup MB_ST) dan status overbudget (MB_OB_ST).
const MB_ST: [string, string][] = [['', 'Semua status laporan'], ['terlambat', 'Terlambat dilaporkan'], ['belum', 'Belum dilaporkan'], ['menunggu', 'Menunggu Approval Finance'], ['ditolak', 'Ditolak (revisi)'],
    ['menunggu_pengembalian', 'Menunggu Pengembalian'], ['menunggu_verifikasi', 'Menunggu Verifikasi'], ['menunggu_reimburse', 'Menunggu Dibayar'], ['selesai', 'Selesai']];
const MB_OB_ST: [string, string][] = [['', 'Semua status'], ['menunggu', 'Menunggu Approval'], ['disetujui', 'Disetujui (Waiting Payment / Paid)'], ['ditolak', 'Ditolak'], ['batal', 'Batal']];

const serap = (v: number) => Math.round(v * 100);
const date = (iso: string | null | undefined, month: 'short' | 'long' = 'short') => { if (!iso) return '—'; const d = new Date(`${String(iso).slice(0, 10)}T00:00:00`); return Number.isNaN(d.getTime()) ? String(iso) : d.toLocaleDateString('id-ID', { day: 'numeric', month, year: 'numeric' }); };
const range = (a?: string | null, b?: string | null) => (!a ? '—' : !b || a === b ? date(a) : `${date(a)} – ${date(b)}`);
// Badge Expense Report (mockup ER_CLS): menunggu → kuning, ditolak → abu, sudah disetujui → biru, dibayar/selesai → hijau.
const erClass = (s: string | null) => (s === 'menunggu' ? 'st-menunggu' : s === 'ditolak' ? 'st-ditolak' : s === 'menunggu_reimburse' || s === 'selesai' ? 'st-paid' : 'st-disetujui');
const pbClass = (s: string) => ({ menunggu: 'st-menunggu', disetujui: 'st-disetujui', paid: 'st-paid', ditolak: 'st-ditolak', batal: 'st-batal' })[s] ?? 'st-draft';
const from = computed(() => (props.total ? (props.filters.page - 1) * props.perPage + 1 : 0));
const to = computed(() => Math.min(props.total, from.value + props.rows.length - 1));
const cols = computed(() => ({ program: 8, kasbon: 8, item: 7, riwayat: 7 })[tab.value] ?? 8);
</script>
<template>
    <Head title="Monitoring Budget" /><AppLayout title="Monitoring Budget" full-width>
        <PageHead title="Monitoring Budget"><a class="btn btn-accent" :href="appUrl(`/pengajuan-biaya/monitoring/export?${qs({ page: undefined })}`)">Export Excel</a></PageHead>
        <div class="batch-card">
            <nav class="tabs" aria-label="Laporan Monitoring Budget"><Link v-for="[key, label] in tabs" :key="key" :href="tabUrl(key)" :aria-current="tab === key ? 'page' : undefined">{{ label }}</Link></nav>
            <form class="toolbar" role="search" @submit.prevent="go()">
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg>
                    <input v-model="f.q" class="input" type="search" maxlength="100" :placeholder="placeholder" /></label>
                <label><span class="sr-only">Filter tahun program</span><select v-model="f.tahun" class="input sm"><option value="">Semua tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                <label><span class="sr-only">Filter bulan program</span><select v-model="f.bulan" class="input sm"><option value="">Semua bulan</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
                <label><span class="sr-only">Filter program</span><select v-model="f.program" class="input sm mb-prog-filter"><option value="">Semua program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{ p.nomor }}<template v-if="p.judul"> · {{ p.judul }}</template></option></select></label>
                <label><span class="sr-only">Filter kategori</span><select v-model="f.kategori" class="input sm"><option value="all">Fixed &amp; Variable Cost</option><option value="fixed">Fixed Cost</option><option value="variable">Variable Cost</option></select></label>
                <label v-if="tab === 'kasbon'"><span class="sr-only">Filter status laporan</span><select v-model="f.status" class="input sm"><option v-for="[v, l] in MB_ST" :key="v" :value="v">{{ l }}</option></select></label>
                <label v-if="tab === 'riwayat'"><span class="sr-only">Filter status overbudget</span><select v-model="f.ob_status" class="input sm"><option v-for="[v, l] in MB_OB_ST" :key="v" :value="v">{{ l }}</option></select></label>
            </form>
            <section class="kpis mb-kpis" aria-label="Ringkasan">
                <div class="kpi"><div class="kpi-l">Budget</div><div class="kpi-v">{{ rupiah(summary.budget) }}</div><div class="kpi-s">{{ summary.program }} program<template v-if="summary.overbudget_disetujui"> · termasuk overbudget {{ rupiah(summary.overbudget_disetujui) }}</template></div></div>
                <div class="kpi"><div class="kpi-l">Diajukan</div><div class="kpi-v">{{ rupiah(summary.diajukan) }}</div><div class="kpi-s">Kasbon {{ rupiah(summary.diajukan_kasbon) }} · DP {{ rupiah(summary.diajukan_dp) }}</div></div>
                <div class="kpi"><div class="kpi-l">Realisasi</div><div class="kpi-v">{{ rupiah(summary.realisasi) }}</div><div class="kpi-s">Dibayar {{ rupiah(summary.dibayar) }}</div></div>
                <div class="kpi" :class="{ bad: summary.kasbon_belum_nominal > 0 }"><div class="kpi-l">Kasbon belum dilaporkan</div><div class="kpi-v">{{ rupiah(summary.kasbon_belum_nominal) }}</div><div class="kpi-s">{{ summary.kasbon_belum }} kasbon<template v-if="summary.kasbon_terlambat"> · <b>{{ summary.kasbon_terlambat }} terlambat</b></template></div></div>
                <div class="kpi" :class="summary.sisa < 0 ? 'bad' : 'good'"><div class="kpi-l">Sisa Budget</div><div class="kpi-v">{{ rupiah(summary.sisa) }}</div><div class="kpi-s">serapan {{ serap(summary.serapan) }}%</div></div>
            </section>
            <div class="table-wrap"><table class="table">
                <template v-if="tab === 'program'"><thead><tr><th class="num">No</th><th>Program</th><th class="money">Budget</th><th class="money">Diajukan</th><th class="money">Dibayar</th><th class="money">Realisasi</th><th class="money">Selisih Kasbon</th><th class="money">Sisa Budget</th></tr></thead><tbody>
                    <tr v-for="(r, n) in rows" :key="r.id"><td class="num">{{ from + n }}</td>
                        <td><Link class="btn btn-ghost sm code" :href="appUrl(`/pengajuan-biaya/monitoring?${qs({ tab: 'kasbon', program: r.id, page: undefined, q: undefined, status: undefined, ob_status: undefined })}`)" :title="`Lihat kasbon ${r.nomor}`">{{ r.nomor }}</Link><br>{{ r.judul }}<br><span class="muted">{{ range(r.tgl_mulai, r.tgl_selesai) }} · {{ r.customer }}</span></td>
                        <td class="money">{{ rupiah(r.budget) }}<template v-if="r.overbudget_disetujui"><br><span class="tag tag-ob">Overbudget</span><br><span class="pb-obnom">{{ rupiah(r.overbudget_disetujui) }}</span></template><template v-if="r.overbudget_menunggu"><br><span class="muted">menunggu {{ rupiah(r.overbudget_menunggu) }}</span></template></td>
                        <td class="money">{{ rupiah(r.diajukan) }}<br><span class="muted">Kasbon {{ rupiah(r.diajukan_kasbon) }}</span><br><span class="muted">DP {{ rupiah(r.diajukan_dp) }}</span></td>
                        <td class="money">{{ rupiah(r.dibayar) }}</td>
                        <td class="money">{{ rupiah(r.realisasi) }}<template v-if="r.kasbon_belum_nominal"><br><span class="neg">belum dilaporkan {{ rupiah(r.kasbon_belum_nominal) }}</span></template></td>
                        <td class="money"><template v-if="r.lebih_kasbon"><span class="er-sel kas">Lebih Kasbon</span><br>{{ rupiah(r.lebih_kasbon) }}</template><br v-if="r.lebih_kasbon && r.lebih_expense"><template v-if="r.lebih_expense"><span class="er-sel exp">Lebih Expense</span><br>{{ rupiah(r.lebih_expense) }}</template><span v-if="!r.lebih_kasbon && !r.lebih_expense" class="muted">-</span></td>
                        <td class="money"><b :class="{ neg: r.sisa < 0 }">{{ rupiah(r.sisa) }}</b><template v-if="r.sisa_karena_lebih_expense"><br><span class="er-sel exp">karena Lebih Expense</span></template><br><span class="mb-bar" aria-hidden="true"><i :style="{ width: Math.min(100, Math.max(0, serap(r.serapan))) + '%' }" /></span><span class="muted">serapan {{ serap(r.serapan) }}%</span></td></tr></tbody></template>
                <template v-else-if="tab === 'kasbon'"><thead><tr><th class="num">No</th><th>No. Kasbon / Pemohon</th><th>Program / Kategori</th><th class="money">Kasbon</th><th class="money">Realisasi</th><th class="money">Selisih</th><th>Expense Report</th><th>Umur</th></tr></thead><tbody>
                    <tr v-for="(r, n) in rows" :key="r.id"><td class="num">{{ from + n }}</td>
                        <td><span class="code"><b>{{ r.nomor }}</b></span><br>{{ r.pemohon }}<br><span class="muted">Paid {{ date(r.paid_date) }}</span></td>
                        <td class="mb-ket"><span class="code">{{ r.program }}</span><br><span class="muted">{{ r.kategori }} · {{ r.deskripsi }}</span></td>
                        <td class="money">{{ rupiah(r.kasbon) }}</td>
                        <td class="money"><template v-if="r.realisasi !== null">{{ rupiah(r.realisasi) }}</template><span v-else class="muted">-</span></td>
                        <td class="money"><template v-if="r.tipe === 'Lebih Kasbon'"><span class="er-sel kas">Lebih Kasbon</span><br>{{ rupiah(Math.abs(r.selisih)) }}</template><template v-else-if="r.tipe === 'Lebih Expense'"><span class="er-sel exp">Lebih Expense</span><br>{{ rupiah(Math.abs(r.selisih)) }}</template><span v-else-if="r.tipe" class="er-sel bal">Balance</span><span v-else class="muted">-</span></td>
                        <td><template v-if="r.expense_report"><span class="code">{{ r.expense_report }}</span><br><span class="badge" :class="erClass(r.status_er_kode)">{{ r.status_er }}</span></template><span v-else class="badge st-draft">Belum dilaporkan</span></td>
                        <td class="nowrap">{{ r.umur ?? '-' }} hari<template v-if="r.terlambat"><br><span class="badge st-ditolak mb-late">Terlambat</span></template></td></tr></tbody></template>
                <template v-else-if="tab === 'item'"><thead><tr><th class="num">No</th><th>Program</th><th>Item</th><th class="money">Budget</th><th class="money">Diajukan</th><th class="money">Realisasi</th><th class="money">Sisa</th></tr></thead><tbody>
                    <tr v-for="(r, n) in rows" :key="n"><td class="num">{{ from + n }}</td>
                        <td><span class="code">{{ r.program }}</span><br><span class="muted">{{ r.kategori }}</span></td>
                        <td>{{ r.item }}<span v-if="r.di_luar_costing" class="tag tag-ob">di luar costing</span></td>
                        <td class="money">{{ rupiah(r.budget) }}<template v-if="r.overbudget"><br><span class="pb-obnom">+ overbudget {{ rupiah(r.overbudget) }}</span></template></td>
                        <td class="money">{{ rupiah(r.diajukan) }}</td><td class="money">{{ rupiah(r.realisasi) }}</td>
                        <td class="money"><b :class="{ neg: r.sisa < 0 }">{{ rupiah(r.sisa) }}</b></td></tr></tbody></template>
                <template v-else><thead><tr><th class="num">No</th><th class="nowrap">Tanggal / No. Pengajuan</th><th>Program / Kategori</th><th>Pengaju</th><th class="money">Pengajuan / Overbudget</th><th>Alasan</th><th>Keputusan</th></tr></thead><tbody>
                    <tr v-for="(r, n) in rows" :key="r.id" :class="{ 'is-off': r.status === 'batal' }"><td class="num">{{ from + n }}</td>
                        <td class="nowrap">{{ date(r.tanggal, 'long') }}<br><span class="code">{{ r.nomor }}</span><br><span class="tag" :class="r.jenis === 'Kasbon' ? 'tag-b2b' : 'tag-public'">{{ r.jenis }}</span></td>
                        <td><span class="code">{{ r.program }}</span><br><span class="muted">{{ r.kategori }}</span></td>
                        <td>{{ r.pengaju }}</td>
                        <td class="money">{{ rupiah(r.total) }}<br><span class="tag tag-ob">Overbudget</span><br><b class="pb-obnom">{{ rupiah(r.overbudget) }}</b></td>
                        <td class="mb-ket">{{ r.alasan }}</td>
                        <td><span class="badge" :class="pbClass(r.status)">{{ r.status_label }}</span><br><span class="muted mb-kep">{{ r.detail }}</span></td></tr></tbody></template>
                <tbody v-if="!rows.length"><tr><td :colspan="cols" class="empty">Tidak ada data yang cocok.</td></tr></tbody>
            </table></div>
            <div class="pager"><span>{{ total ? `Menampilkan ${from}–${to} dari ${total} data` : '0 data' }}</span>
                <nav class="pg-btns" aria-label="Halaman"><button type="button" class="pg" :disabled="filters.page <= 1" aria-label="Sebelumnya" @click="go({ page: filters.page - 1 })">‹</button>
                    <button v-for="p in pages" :key="p" type="button" class="pg" :class="{ on: p === filters.page }" :aria-current="p === filters.page ? 'page' : undefined" @click="go({ page: p })">{{ p }}</button>
                    <button type="button" class="pg" :disabled="filters.page >= pages" aria-label="Berikutnya" @click="go({ page: filters.page + 1 })">›</button></nav></div>
        </div>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css: .mb-kpis, .mb-bar, .er-sel, .tag-ob, .pb-obnom. KPI di sini hanya ringkasan, bukan tombol. */
.toolbar label:not(.search) { display: contents; }
.toolbar select { width: auto; max-width: 260px; }
.mb-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; padding: 14px 16px 12px; }
.mb-kpis .kpi { cursor: default; } .mb-kpis .kpi:hover { transform: none; box-shadow: none; border-color: var(--line); }
.mb-kpis .kpi-v { font-size: 19px; overflow-wrap: anywhere; }
.money { white-space: nowrap; text-align: right; } .nowrap { white-space: nowrap; } .num { width: 44px; }
.neg { color: var(--orange-600); }
.mb-ket, .mb-kep { white-space: pre-line; } .mb-ket { max-width: 280px; }
.er-sel { display: inline-block; border-radius: 6px; padding: 2px 8px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.er-sel.kas { background: #E3F1E8; color: #1D6B3A; } .er-sel.exp { background: var(--orange-50); color: #7A3E00; } .er-sel.bal { background: var(--navy-50); color: var(--navy); }
.tag.tag-ob { background: var(--orange-50); border-color: var(--orange-600); color: var(--ink); font-weight: 700; font-size: 10.5px; margin-left: 4px; }
td.money .tag-ob { margin-left: 0; }
.pb-obnom { color: #7A5A08; font-weight: 600; }
.mb-bar { display: block; height: 6px; border-radius: 3px; background: var(--line); margin: 4px 0 2px auto; width: 110px; overflow: hidden; } .mb-bar i { display: block; height: 100%; background: var(--navy); }
.mb-late { margin-top: 4px; }
@media (max-width: 1100px) { .mb-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 600px) { .mb-kpis { grid-template-columns: 1fr; } }
</style>
