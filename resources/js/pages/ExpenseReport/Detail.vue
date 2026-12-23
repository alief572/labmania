<script setup lang="ts">
// Tambah Expense Report langkah 2: Detail Program Kasbon (mockup viewErProg / erInfo, ER-FR-03).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import type { OpsProgram } from '../../types/operations';
type Kasbon = { terlambat?: boolean; id: number; nomor: string; deskripsi: string; tanggal: string; total: string; status: string; id_report: number | null; nomor_report: string | null };
defineProps<{ program: OpsProgram & { alamat_customer?: string | null }; cards: Record<string, { budget: string; on_process: string; rows: Kasbon[] }> }>();
// Warna status mengikuti mockup kasStatus: New abu, Waiting Approval oranye, Rejected abu gelap, Approved hijau.
const badge: Record<string, string> = { New: 'st-draft', 'Waiting Approval': 'st-menunggu', Approved: 'st-paid', Rejected: 'st-ditolak' };
const tgl = (iso?: string | null) => { if (!iso) return '—'; const d = new Date(`${iso.slice(0, 10)}T00:00:00`); return Number.isNaN(d.getTime()) ? iso : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }); };
const range = (a?: string | null, b?: string | null) => (!b || a === b ? tgl(a) : `${tgl(a)} s.d. ${tgl(b)}`);
</script>
<template>
    <Head title="Expense Report" /><AppLayout title="Expense Report" full-width>
        <PageHead title="Expense Report" />
        <section class="card er-card">
            <div class="er-card-h"><b>Detail Program Kasbon: {{ program.nomor }}</b><Link class="btn btn-ghost" :href="appUrl('/expense-report/create')">← Kembali ke Daftar Program</Link></div>
            <div class="er-info">
                <div><span>Nomor Program</span><b>{{ program.nomor }}</b></div>
                <div><span>Trainer</span>{{ program.tim?.trainer || '-' }}</div>
                <div><span>Customer</span>{{ program.jenis === 'b2b' ? program.tim?.company || '-' : 'Public' }}</div>
                <div><span>Sales</span>{{ program.tim?.sales.join(', ') || '-' }}</div>
                <div><span>Program</span>{{ program.judul }}</div>
                <div><span>Periode Pelaksanaan</span>{{ range(program.tgl_mulai, program.tgl_selesai) }}</div>
                <div class="wide"><span>Lokasi / Alamat</span>{{ program.lokasi || '-' }}<template v-if="program.jenis === 'b2b' && program.alamat_customer"> · {{ program.alamat_customer }}</template></div>
            </div>
        </section>
        <section v-for="(card, cat) in cards" :key="cat" class="card er-card">
            <div class="er-card-h"><b>{{ cat === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}</b>
                <div class="er-catbox"><div><small>Budget</small><b>{{ money(card.budget) }}</b></div><div class="op"><small>On Process</small><b>{{ money(card.on_process) }}</b></div></div></div>
            <div class="table-wrap"><table class="er-kas">
                <colgroup><col class="c-no"><col class="c-req"><col><col class="c-date"><col class="c-tot"><col class="c-st"><col class="c-opt"></colgroup>
                <thead><tr><th class="num">No</th><th>Req. Number</th><th>Description</th><th>Date</th><th class="money">Total</th><th>Status</th><th class="act">Option</th></tr></thead>
                <tbody>
                    <tr v-for="(k, n) in card.rows" :key="k.id"><td class="num">{{ n + 1 }}</td><td class="nowrap"><span class="code">{{ k.nomor }}</span><br v-if="k.terlambat"><span v-if="k.terlambat" class="badge st-ditolak" title="Lebih dari 7 hari setelah acara selesai">Terlambat</span></td><td>{{ k.deskripsi }}</td><td class="nowrap">{{ tgl(k.tanggal) }}</td><td class="money">{{ money(k.total) }}</td><td class="nowrap"><span class="badge" :class="badge[k.status]">{{ k.status }}</span></td>
                        <td class="act"><ActionMenu><Link v-if="k.status === 'New'" :href="appUrl(`/expense-report/kasbon/${k.id}/buat`)">Buat Expense Report</Link><Link v-else-if="k.status === 'Rejected'" :href="appUrl(`/expense-report/kasbon/${k.id}/buat`)">Revisi Expense Report</Link><Link v-else-if="k.id_report" :href="appUrl(`/expense-report/${k.id_report}`)">Lihat Expense ({{ k.nomor_report }})</Link></ActionMenu></td></tr>
                    <tr v-if="!card.rows.length"><td colspan="7" class="empty">Belum ada kasbon Paid di kategori ini.</td></tr>
                </tbody>
            </table></div>
        </section>
        <p class="hint">Arti status kasbon: <b>New</b> = belum dilaporkan, <b>Waiting Approval</b> = laporan menunggu approval Finance, <b>Approved</b> = laporan disetujui, <b>Rejected</b> = ditolak dan perlu revisi.</p>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css 1688-1739: .er-card-h, .er-info, .er-catbox, .er-kas, .card.er-gap. */
.er-card { padding: 0; margin-bottom: 20px; overflow: hidden; }
.er-card-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 10px; }
.er-info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; padding: 4px 16px 14px; }
.er-info > div { display: flex; flex-direction: column; gap: 2px; font-size: 13.5px; }
.er-info > div span { font-size: 12px; color: var(--ink-50); }
.er-info .wide { grid-column: 1 / -1; }
.er-catbox { display: flex; gap: 10px; }
.er-catbox > div { border: 1px solid var(--line); border-radius: 8px; padding: 6px 12px; display: flex; flex-direction: column; min-width: 140px; }
.er-catbox small { color: var(--ink-50); font-size: 11.5px; }
.er-catbox .op { background: var(--orange-50); }
.er-card .table-wrap { border: 0; border-radius: 0; }
.er-kas { table-layout: fixed; width: 100%; }
.er-kas .c-no { width: 44px; } .er-kas .c-req { width: 170px; } .er-kas .c-date { width: 150px; } .er-kas .c-tot { width: 140px; } .er-kas .c-st { width: 170px; } .er-kas .c-opt { width: 64px; }
.er-kas th.act, .er-kas td.act { text-align: right; padding-right: 14px; }
.er-kas td.empty { text-align: center; color: var(--ink-50); }
.nowrap { white-space: nowrap; }
@media (max-width: 900px) { .er-kas { table-layout: auto; } }
@media (max-width: 760px) { .er-info { grid-template-columns: 1fr; } }
</style>
