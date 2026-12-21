<script setup lang="ts">
// Isi detail pengajuan (mockup pbDetailBody): ringkasan, progres, item, riwayat. Aksi ada di ExpenseDetailDialog (pbView / pbProcess / pbPaid).
import { computed } from 'vue';
import FileLink from './FileLink.vue';
import { appUrl } from '../composables/appUrl';
import { rupiah as money } from '../composables/costing';
import { tglPanjang } from '../composables/tanggal';
import { progress, type OpsProgram, type ExpenseRow, type Budget } from '../types/operations';

export type ExpenseDetailProps = {
    header: ExpenseRow & { bank?: string; no_rekening?: string; nama_rekening?: string; paid_date?: string; paid_keterangan?: string; alasan_tolak?: string };
    program: OpsProgram & { jenis?: string };
    details: { id: number; id_penjualan_biaya: number | null; item: string; qty: string; harga: string; total: string; nominal_overbudget: string }[];
    files: { id: number; nama_file: string }[];
    budget: Budget;
    history: { action: string; description: string; created_date: string; oleh?: string | null }[];
    canApprove: boolean; canCancel: boolean; canPay: boolean; canPrint: boolean;
};
const props = withDefaults(defineProps<{ detail: ExpenseDetailProps; printable?: boolean }>(), { printable: true });
const h = computed(() => props.detail.header);
const overbudget = computed(() => Number(h.value.nominal_overbudget || 0));
const kategori = computed(() => (h.value.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost'));
const stopped = computed(() => ['ditolak', 'batal'].includes(h.value.status));
const steps = ['menunggu', 'disetujui', 'paid'];
function stepClass(step: string, i: number) {
    const at = stopped.value ? 0 : steps.indexOf(h.value.status);
    if (h.value.status === 'paid' || i < at) return 'done';
    return i === at ? (stopped.value ? 'x' : 'on') : '';
}
// Riwayat seperti mockup pbRiwayat: "Diajukan <b>Nama</b> · tanggal · keterangan"; nomor pengajuan di deskripsi log tidak diulang.
const histLabel: Record<string, string> = { Ajukan: 'Diajukan', 'Ajukan Ulang': 'Diajukan ulang', Setujui: 'Disetujui', Tolak: 'Ditolak', Batal: 'Dibatalkan', 'Tandai Paid': 'Paid, ditandai', Cetak: 'Dicetak' };
const histDate = (v: string) => { const d = new Date(v.replace(' ', 'T')); return Number.isNaN(d.getTime()) ? v : d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); };
function histNote(r: ExpenseDetailProps['history'][number]) {
    const at = r.description.indexOf(h.value.nomor);
    let note = (at >= 0 ? r.description.slice(at + h.value.nomor.length) : r.description).trim().replace(/^[:·-]\s*/, '').replace(/^\((.*)\)$/, '$1');
    if (r.action === 'Tolak' && !note && h.value.alasan_tolak) note = `alasan: ${h.value.alasan_tolak}`;
    if (r.action === 'Tandai Paid' && !note && h.value.paid_date) note = `tanggal bayar ${tglPanjang(h.value.paid_date)}${h.value.paid_keterangan ? ` · ${h.value.paid_keterangan}` : ''}`;
    return note;
}
const qty = (n: string) => Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 });

</script>

<template>
    <div class="pbd">
        <div class="pbd-sum">
            <div><span>No. Program</span><b><span class="tag">{{ detail.program.jenis === 'b2b' ? 'B2B' : 'Public' }}</span> <span class="code">{{ detail.program.nomor }}</span> · {{ detail.program.judul }}</b></div>
            <div><span>No. Pengajuan</span><b><span class="code">{{ h.nomor }}</span> <span class="tag" :class="`tag-pb-${h.jenis}`">{{ h.jenis === 'direct_payment' ? 'Direct Payment' : 'Kasbon' }}</span><span v-if="overbudget > 0" class="tag tag-ob">Overbudget</span> · {{ kategori }}</b></div>
            <div><span>Status</span><b><span class="badge" :class="`st-${h.status}`">{{ progress[h.status] }}</span></b></div>
            <div><span>Progres</span><b><ol class="pb-prog" :class="{ stop: stopped }" aria-label="Progres pengajuan">
                <li v-for="(s, i) in steps" :key="s" :class="stepClass(s, i)" :aria-current="s === h.status ? 'step' : undefined"><i></i><span>{{ i === 0 && stopped ? progress[h.status] : progress[s] }}</span></li>
            </ol></b></div>
            <div><span>Deskripsi</span><b>{{ h.deskripsi }}</b></div>
            <div><span>Request By</span><b>{{ h.pengaju }}</b></div>
            <div><span>Tanggal Dibutuhkan</span><b>{{ h.tgl_dibutuhkan ? tglPanjang(h.tgl_dibutuhkan) : '-' }}</b></div>
            <div v-if="overbudget > 0"><span>Overbudget</span><b><span class="pbd-ob">{{ money(overbudget) }}</span> <span class="muted">· dalam budget {{ money(Number(h.total) - overbudget) }}</span><br>Alasan: {{ h.alasan_overbudget }}</b></div>
            <div v-if="h.bank"><span>Rekening tujuan</span><b>{{ h.bank }} · {{ h.no_rekening }} · a.n. {{ h.nama_rekening }}</b></div>
            <div><span>Bukti</span><b><template v-if="detail.files.length"><FileLink v-for="f in detail.files" :key="f.id" :href="`/documents/expense/${f.id}`" :name="f.nama_file" /></template><template v-else>—</template></b></div>
            <div><span>Posisi budget {{ kategori }}</span><b>Budget {{ money(detail.budget.budget) }}<template v-if="Number(detail.budget.overbudget_disetujui) > 0"> (termasuk overbudget disetujui {{ money(detail.budget.overbudget_disetujui) }})</template> · Aktual {{ money(detail.budget.aktual) }} · Sisa {{ money(detail.budget.sisa) }}</b></div>
            <div v-if="h.paid_date"><span>Paid</span><b>{{ tglPanjang(h.paid_date) }}<template v-if="h.paid_keterangan"> · {{ h.paid_keterangan }}</template></b></div>
            <div v-if="h.alasan_tolak"><span>Alasan ditolak</span><b>{{ h.alasan_tolak }}</b></div>
        </div>
        <p v-if="detail.program.closed_date" class="notice">Program Closed; pengajuan existing ini tetap dapat diselesaikan.</p>

        <div class="table-wrap"><table><thead><tr><th>Item</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total</th><th v-if="overbudget > 0" class="money">Overbudget</th></tr></thead>
            <tbody><tr v-for="d in detail.details" :key="d.id"><td>{{ d.item }} <span v-if="!d.id_penjualan_biaya" class="tag tag-ob">di luar costing</span></td><td class="money">{{ qty(d.qty) }}</td><td class="money">{{ money(d.harga) }}</td><td class="money">{{ money(d.total) }}</td><td v-if="overbudget > 0" class="money"><span v-if="Number(d.nominal_overbudget)" class="pbd-ob">{{ money(d.nominal_overbudget) }}</span><template v-else>—</template></td></tr></tbody>
            <tfoot><tr><td colspan="3"><b>Total</b></td><td class="money"><b>{{ money(h.total) }}</b></td><td v-if="overbudget > 0" class="money"><b class="pbd-ob">{{ money(overbudget) }}</b></td></tr></tfoot>
        </table></div>

        <p class="qtn-h">Riwayat status</p>
        <ol v-if="detail.history.length" class="pb-hist">
            <li v-for="r in detail.history" :key="r.created_date + r.action">
                <span>{{ histLabel[r.action] ?? r.action }}</span>
                <b v-if="r.oleh">{{ r.oleh }}</b>
                <span class="pb-hist-sep" aria-hidden="true">·</span>
                <time :datetime="r.created_date">{{ histDate(r.created_date) }}</time>
                <template v-if="histNote(r)"><span class="pb-hist-sep" aria-hidden="true">·</span><span>{{ histNote(r) }}</span></template>
            </li>
        </ol>
        <p v-else class="hint">Belum ada riwayat.</p>

        <p v-if="detail.canPrint && printable" class="hint"><a class="btn btn-outline sm" :href="appUrl(`/pengajuan-biaya/pengajuan/${h.id}/print`)" target="_blank" rel="noopener">Print Pengajuan</a> Cetak rincian pengajuan beserta budget, aktual, dan sisa budget.</p>

    </div>
</template>

<style scoped>
/* Port mockup style.css: .sum-row (531-533), .pb-prog (1158-1172), .pb-hist (1200). */
.pbd-sum { margin: 0 0 14px; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
.pbd-sum > div { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 8px 12px; font-size: 13px; }
.pbd-sum > div:nth-child(odd) { background: var(--navy-50); }
.pbd-sum > div > span { flex: 0 0 auto; }
.pbd-sum b { text-align: right; overflow-wrap: anywhere; }
.pbd-sum b :deep(.file-link) { justify-content: flex-end; }
.pbd-ob { color: var(--orange-600); font-weight: 700; }
.pb-prog { display: flex; list-style: none; margin: 0 0 0 auto; padding: 0; min-width: 190px; max-width: 230px; }
.pb-prog li { flex: 1; position: relative; text-align: center; font-size: 10.5px; color: var(--ink-50); padding-top: 15px; line-height: 1.2; }
.pb-prog li i { position: absolute; top: 0; left: 50%; transform: translateX(-50%); width: 12px; height: 12px; border-radius: 50%; background: #fff; border: 2px solid var(--line); z-index: 1; }
.pb-prog li::before { content: ""; position: absolute; top: 5px; left: -50%; width: 100%; height: 2px; background: var(--line); }
.pb-prog li:first-child::before { display: none; }
.pb-prog li.done i { background: #2E8B57; border-color: #2E8B57; }
.pb-prog li.done i::after { content: "✓"; color: #fff; font: 700 8px/8px inherit; font-style: normal; display: block; text-align: center; }
.pb-prog li.done::before, .pb-prog li.on::before { background: #2E8B57; }
.pb-prog li.done span { color: #1D6B3A; font-weight: 600; }
.pb-prog li.on i { background: var(--orange); border-color: var(--orange); box-shadow: 0 0 0 2px var(--orange-50); }
.pb-prog li.on span { color: var(--ink); font-weight: 700; }
.pb-prog li.x i { background: var(--orange-600); border-color: var(--orange-600); }
.pb-prog li.x i::after { content: "×"; color: #fff; font: 700 10px/8px inherit; display: block; text-align: center; }
.pb-prog li.x span { color: var(--orange-600); font-weight: 700; }
.pb-prog.stop li:not(.x) { opacity: .45; }
.pb-hist { margin: 0 0 4px; padding-left: 20px; font-size: 13px; line-height: 1.7; }
.pb-hist li { padding: 2px 0; }
.pb-hist li > * + * { margin-left: .35em; }
.pb-hist time { color: var(--ink-50); font-variant-numeric: tabular-nums; }
.pb-hist-sep { color: var(--ink-50); }
.pbd tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
@media (max-width: 600px) { .pbd-sum > div { flex-direction: column; align-items: flex-start; gap: 2px; } .pbd-sum b { text-align: left; } .pb-prog { margin-left: 0; } }
</style>
