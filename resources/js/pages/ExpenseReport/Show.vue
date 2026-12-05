<script setup lang="ts">
// Lihat / Review approval Expense Report (mockup viewErApd + erDecide, ER-FR-07, ER-FR-08). Verifikasi pengembalian dan reimburse
// tetap di halaman ini sebagai dialog, karena alurnya diteruskan dari sini.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import type { OpsProgram } from '../../types/operations';
type Line = { tanggal: string; coa: string; company: string; akun: string; deskripsi: string; debit: string; kredit: string };
type Detail = { id: number; item: string; qty_kasbon: string; harga_kasbon: string; total_kasbon: string; qty: string; harga: string; total: string; keterangan: string | null; nota: { id: number; nama_file: string }[] };
type History = { aksi: string; catatan: string | null; waktu: string; oleh: string | null };
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const props = defineProps<{ report: Record<string, any>; kasbon: { id: number; nomor: string; tipe_biaya: string; deskripsi?: string }; program: OpsProgram & { alamat_customer?: string | null }; details: Detail[]; history: History[];
    returns: { id: number; nama_file: string }[]; journal: { expense: Line[]; pengembalian: Line[]; status: string; status_pengembalian: string }; labels: Record<string, string>;
    can: { approve: boolean; revise: boolean; return: boolean; verify: boolean; pay: boolean } }>();

const page = usePage();
const fromApproval = computed(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('dari') === 'approval');
const back = computed(() => appUrl(fromApproval.value ? '/expense-report/approval' : '/expense-report'));
const reviewing = computed(() => props.can.approve);
const kategori = props.kasbon.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost';
const tgl = (iso?: string | null) => { if (!iso) return '—'; const d = new Date(`${String(iso).slice(0, 10)}T00:00:00`); return Number.isNaN(d.getTime()) ? String(iso) : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }); };
const waktu = (v: string) => String(v).slice(0, 16);
const range = (a?: string | null, b?: string | null) => (!b || a === b ? tgl(a) : `${tgl(a)} s.d. ${tgl(b)}`);
const qty = (v: string | number) => Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });

// Status laporan (mockup ER_ST / ER_CLS).
const statusCls: Record<string, string> = { menunggu: 'st-menunggu', ditolak: 'st-ditolak', menunggu_pengembalian: 'st-disetujui', menunggu_verifikasi: 'st-disetujui', menunggu_reimburse: 'st-paid', selesai: 'st-paid' };
const posted = computed(() => props.journal.status === 'Posted');

// Alur Approval (mockup st('Pemohon', log) / st('Finance', erCycle)): Pemohon = aksi terakhir pemohon, Finance = aksi Finance setelahnya.
const aksiLabel: Record<string, string> = { ajukan: 'Submit', revisi: 'Submit ulang (revisi)', setujui: 'Approve', tolak: 'Reject', kirim_bukti: 'Kirim bukti pengembalian', verifikasi: 'Verifikasi', tolak_verifikasi: 'Tolak verifikasi', reimburse: 'Reimburse dibayar' };
const pemohonAksi = ['ajukan', 'revisi', 'kirim_bukti'];
const timeline = computed(() => {
    const lastPemohon = props.history.reduce((at, h, i) => (pemohonAksi.includes(h.aksi) ? i : at), -1);
    const p = lastPemohon >= 0 ? props.history[lastPemohon] : null;
    const f = props.history.slice(lastPemohon + 1).filter(h => !pemohonAksi.includes(h.aksi)).pop() ?? null;
    const item = (role: string, h: History | null, waiting: boolean) => ({ role, cls: h ? (['tolak', 'tolak_verifikasi'].includes(h.aksi) ? 'rej' : 'ok') : waiting ? 'cur' : '',
        text: h ? `${aksiLabel[h.aksi] ?? h.aksi} · ${waktu(h.waktu)}` : waiting ? 'Menunggu keputusan' : '-', note: h?.catatan ?? '', by: h?.oleh ?? '' });
    return [item('Pemohon', p, false), item('Finance', f, ['menunggu', 'menunggu_verifikasi'].includes(props.report.status))];
});

const selisih = computed(() => Number(props.report.selisih));
const kasbonLebih = computed(() => Math.max(0, selisih.value)), expenseLebih = computed(() => Math.max(0, -selisih.value));
const kontrol = computed(() => Number(props.report.total_kasbon) - Number(props.report.total_realisasi) - selisih.value);
const noBon = computed(() => props.details.filter(d => Number(d.total) > 0 && !d.nota.length).length);
const sum = (lines: Line[], f: 'debit' | 'kredit') => lines.reduce((s, l) => s + Number(l[f]), 0);
const after = computed(() => selisih.value > 0 ? `Jika disetujui, jurnal disimpan final dan piutang ${money(selisih.value)} muncul di tab Pengembalian Kasbon milik pemohon (Perlu Upload).`
    : selisih.value < 0 ? `Jika disetujui, jurnal disimpan final dan hutang expense ${money(-selisih.value)} masuk tab Lebih Expense untuk dibayar ke pemohon.` : 'Jika disetujui, jurnal disimpan final dan laporan selesai.');

// Approve / Reject dari halaman (mockup erDecide); verifikasi & reimburse lewat dialog.
const form = useForm({ alasan_tolak: '', catatan: '', checklist: [false, false, false] as boolean[], reimburse_date: '', reimburse_keterangan: '' });
const noteError = ref('');
const decide = (ok: boolean) => {
    noteError.value = '';
    if (!ok && !form.alasan_tolak.trim()) { noteError.value = 'Alasan reject wajib diisi'; document.getElementById('er-note')?.focus(); return; }
    return confirmation.form(form, 'post', `/expense-report/${props.report.id}/${ok ? 'setujui' : 'tolak'}`, { title: `${ok ? 'Approve' : 'Reject'} ${props.report.nomor}?`,
        text: ok ? after.value : 'Laporan kembali ke pemohon untuk direvisi.', confirmLabel: ok ? 'Approve' : 'Reject', danger: !ok }, { onSuccess: () => form.reset() });
};
const action = ref('');
const checks = ['Nominal transfer sama dengan piutang kasbon', 'Tanggal transfer sesuai', 'Dana sudah masuk di mutasi rekening'];
const url = (k: string) => ({ verifikasi: 'verifikasi/verifikasi', 'tolak-verifikasi': 'verifikasi/tolak', reimburse: 'reimburse' }[k]);
const title = (k: string) => ({ verifikasi: 'Verifikasi & Simpan Jurnal', 'tolak-verifikasi': 'Tolak, Minta Upload Ulang', reimburse: 'Tandai Dibayar' }[k] ?? '');
const send = (kind = action.value) => confirmation.form(form, 'post', `/expense-report/${props.report.id}/${url(kind)}`, { title: `${title(kind)} ${props.report.nomor}?`, danger: kind === 'tolak-verifikasi' },
    { onSuccess: () => { action.value = ''; form.reset(); } });
const start = (kind: string) => { form.clearErrors(); action.value = kind; };
</script>
<template>
    <Head :title="report.nomor" /><AppLayout :title="fromApproval ? 'Approval Expense Report' : 'Expense Report'" full-width>
        <PageHead :title="`${reviewing ? 'Approval ' : ''}Expense Report: ${report.nomor}`" :description="kasbon.deskripsi || ''" />
        <div v-if="report.status === 'ditolak' && report.alasan_tolak" class="notice er-gap" role="status"><span><b>Ditolak Finance.</b> Catatan: {{ report.alasan_tolak }}</span></div>

        <section class="card er-card">
            <div class="er-card-h"><b>Alur Approval</b><span class="badge" :class="statusCls[report.status]">{{ labels[report.status] }}</span></div>
            <ol class="er-tl"><li v-for="t in timeline" :key="t.role" :class="t.cls"><b>{{ t.role }}</b><span>{{ t.text }}<template v-if="t.by"> · {{ t.by }}</template></span><i v-if="t.note">{{ t.note }}</i></li></ol>
        </section>

        <section class="card er-card">
            <div class="er-card-h"><b>Program: {{ program.nomor }}</b></div>
            <div class="er-info">
                <div><span>Nomor Program</span><b>{{ program.nomor }}</b></div>
                <div><span>Trainer</span>{{ program.tim?.trainer || '-' }}</div>
                <div><span>Customer</span>{{ program.jenis === 'b2b' ? program.tim?.company || '-' : 'Public' }}</div>
                <div><span>Sales</span>{{ program.tim?.sales.join(', ') || '-' }}</div>
                <div><span>Program</span>{{ program.judul }}</div>
                <div><span>Periode Pelaksanaan</span>{{ range(program.tgl_mulai, program.tgl_selesai) }}</div>
                <div class="wide"><span>Lokasi / Alamat</span>{{ program.lokasi || '-' }}<template v-if="program.jenis === 'b2b' && program.alamat_customer"> · {{ program.alamat_customer }}</template></div>
            </div>
            <div class="er-grid3 er-pad">
                <label>No. Expense<input class="input" :value="report.nomor" readonly /></label>
                <div class="er-field"><span>Nomor Pengajuan (Kasbon)</span><div class="er-static"><span class="er-tag">{{ kasbon.nomor }}</span> <span class="tag">{{ kategori }}</span></div></div>
                <label>Pemohon<input class="input" :value="report.pemohon" readonly /></label>
                <div class="er-field span3"><span>Keterangan Laporan</span><div class="er-static">{{ report.keterangan }}</div></div>
                <div v-if="report.alasan_selisih" class="er-field span3"><span>Alasan Selisih</span><div class="er-static">{{ report.alasan_selisih }}</div></div>
            </div>
        </section>

        <section class="card er-card">
            <div class="er-card-h"><b>Rincian Item Realisasi: {{ kategori }}</b></div>
            <div v-if="noBon" class="notice er-pad er-nobon"><span><b>{{ noBon }} item belum punya bukti nota.</b> Pertimbangkan reject dan minta pemohon melengkapi bukti.</span></div>
            <div class="table-wrap"><table class="er-in">
                <thead><tr><th rowspan="2">No.</th><th rowspan="2">Nama Item</th><th colspan="3" class="grp">Kasbon (Pagu Awal)</th><th colspan="3" class="grp">Expense Report (Realisasi Aktual)</th><th rowspan="2">Bukti Nota</th><th rowspan="2">Keterangan</th></tr>
                    <tr><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th></tr></thead>
                <tbody><tr v-for="(d, n) in details" :key="d.id"><td>{{ n + 1 }}</td><td>{{ d.item }}</td><td class="money">{{ qty(d.qty_kasbon) }}</td><td class="money">{{ money(d.harga_kasbon) }}</td><td class="money">{{ money(d.total_kasbon) }}</td>
                    <td class="money">{{ qty(d.qty) }}</td><td class="money">{{ money(d.harga) }}</td><td class="money">{{ money(d.total) }}</td>
                    <td><template v-if="d.nota.length"><FileLink v-for="f in d.nota" :key="f.id" :href="`/documents/expense_report/${f.id}`" :name="f.nama_file" /></template><span v-else-if="Number(d.total) > 0" class="neg">Belum ada bukti</span><template v-else>-</template></td>
                    <td><template v-if="d.keterangan">{{ d.keterangan }}</template><span v-else class="muted">-</span></td></tr></tbody>
            </table></div>
            <div class="er-totbox"><div>Total Kasbon <b>{{ money(report.total_kasbon) }}</b></div><div>Kelebihan Kasbon <b>{{ money(kasbonLebih) }}</b></div><div>Total Expense Report <b>{{ money(report.total_realisasi) }}</b></div>
                <div>Kelebihan Expense <b>{{ money(expenseLebih) }}</b></div><div>Selisih <b>{{ money(selisih) }}</b></div><div>Kontrol <b>{{ money(kontrol) }}</b></div></div>
        </section>

        <section class="card er-card">
            <div class="er-card-h"><b>Jurnal</b><span class="badge" :class="posted ? 'st-paid' : 'st-draft'">{{ posted ? `Posted ${tgl(report.approved_date)}` : 'Preview: disimpan setelah approval Finance' }}</span></div>
            <div class="er-pad er-foot">
                <div class="table-wrap"><table class="er-jt"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="money">Debit</th><th class="money">Kredit</th></tr></thead>
                    <tbody><tr v-for="(l, n) in journal.expense" :key="n" :class="{ 'er-j-g': l.akun.includes('Piutang') && Number(l.debit) > 0, 'er-j-r': l.akun.includes('Hutang') }"><td class="nowrap">{{ tgl(l.tanggal) }}</td><td class="code">{{ l.coa }}</td><td>{{ l.company }}</td><td>{{ l.akun }}</td><td>{{ l.deskripsi }}</td><td class="money">{{ money(l.debit) }}</td><td class="money">{{ money(l.kredit) }}</td></tr></tbody>
                    <tfoot><tr><td colspan="5"><b>Total Balancing Jurnal</b></td><td class="money"><b>{{ money(sum(journal.expense, 'debit')) }}</b></td><td class="money"><b>{{ money(sum(journal.expense, 'kredit')) }}</b></td></tr></tfoot>
                </table></div>
                <p class="hint">Nomor COA masih placeholder.</p>
                <template v-if="journal.pengembalian.length">
                    <p class="er-sub"><b>Jurnal Pengembalian Kasbon</b> <span class="badge" :class="journal.status_pengembalian === 'Posted' ? 'st-paid' : 'st-draft'">{{ journal.status_pengembalian }}</span></p>
                    <div class="table-wrap"><table class="er-jt"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="money">Debit</th><th class="money">Kredit</th></tr></thead>
                        <tbody><tr v-for="(l, n) in journal.pengembalian" :key="n"><td class="nowrap">{{ tgl(l.tanggal) }}</td><td class="code">{{ l.coa }}</td><td>{{ l.company }}</td><td>{{ l.akun }}</td><td>{{ l.deskripsi }}</td><td class="money">{{ money(l.debit) }}</td><td class="money">{{ money(l.kredit) }}</td></tr></tbody></table></div>
                </template>
            </div>
        </section>

        <section v-if="report.kembali_upload_date" class="card er-card"><div class="er-card-h"><b>Bukti Pengembalian</b></div>
            <div class="er-pad er-foot"><p>{{ report.kembali_bank }} · transfer {{ tgl(report.kembali_tanggal) }} · dikirim {{ tgl(report.kembali_upload_date) }} · {{ money(kasbonLebih) }}</p>
                <FileLink v-for="f in returns" :key="f.id" :href="`/documents/expense_report/${f.id}`" :name="f.nama_file" /><p v-if="report.catatan_verifikasi">Catatan Finance: {{ report.catatan_verifikasi }}</p></div></section>
        <section v-if="report.status === 'selesai' && report.reimburse_date" class="card er-card"><div class="er-card-h"><b>Reimburse</b></div>
            <p class="er-pad er-foot">Dibayar {{ tgl(report.reimburse_date) }} oleh {{ report.reimburser }}<template v-if="report.reimburse_keterangan"> · {{ report.reimburse_keterangan }}</template></p></section>

        <template v-if="reviewing">
            <div class="notice er-gap"><span>{{ after }}</span></div>
            <section class="card er-card er-pad er-reason"><label for="er-note">Reject Reason</label><textarea id="er-note" v-model="form.alasan_tolak" class="input" rows="3" maxlength="2000" placeholder="Wajib diisi bila Reject" :aria-invalid="!!noteError" @input="noteError = ''" />
                <span v-if="noteError" class="error" role="alert">{{ noteError }}</span></section>
        </template>
        <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        <div class="form-actions er-actions">
            <Link class="btn btn-ghost" :href="back">← Back</Link>
            <template v-if="reviewing"><button type="button" class="btn btn-outline" :disabled="confirming" @click="decide(false)">Reject</button><button type="button" class="btn btn-primary primary" :disabled="confirming" @click="decide(true)">Approve</button></template>
            <Link v-if="can.revise" class="btn btn-primary primary" :href="appUrl(`/expense-report/kasbon/${kasbon.id}/buat`)">Revisi Expense Report</Link>
            <Link v-if="can.return" class="btn btn-primary primary" :href="appUrl(`/expense-report/${report.id}/pengembalian`)">Upload Bukti Pengembalian</Link>
            <template v-if="can.verify"><button type="button" class="btn btn-outline" :disabled="confirming" @click="start('tolak-verifikasi')">Tolak, Minta Upload Ulang</button><button type="button" class="btn btn-primary primary" :disabled="confirming" @click="start('verifikasi')">Verifikasi & Simpan Jurnal</button></template>
            <button v-if="can.pay" type="button" class="btn btn-primary primary" :disabled="confirming" @click="start('reimburse')">Tandai Dibayar</button>
        </div>

        <ConfirmDialog v-if="action" :title="title(action)" :busy="form.processing || confirming" @cancel="action = ''" @confirm="send()">
            <template v-if="action === 'verifikasi'"><fieldset class="stack"><legend>Checklist verifikasi</legend><label v-for="(c, n) in checks" :key="n"><input v-model="form.checklist[n]" type="checkbox" /> {{ c }}</label></fieldset><label>Catatan Finance (opsional)<textarea v-model="form.catatan" maxlength="2000" /></label></template>
            <label v-if="action === 'tolak-verifikasi'">Catatan Finance (wajib)<textarea v-model="form.catatan" maxlength="2000" required /></label>
            <template v-if="action === 'reimburse'"><p>Dibayar ke rekening kasbon pemohon sebesar {{ money(expenseLebih) }}.</p><label>Tanggal bayar (wajib)<input v-model="form.reimburse_date" type="date" required /></label><label>Keterangan<input v-model="form.reimburse_keterangan" maxlength="150" /></label></template>
            <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css 1664-1739: .er-card-h, .er-tl, .er-info, .er-in, .er-totbox, .er-jt, .er-tag. */
.er-card { padding: 0; margin-bottom: 20px; overflow: hidden; }
.er-gap { margin-bottom: 20px; }
.er-card-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 10px; }
.er-pad { padding-left: 16px; padding-right: 16px; }
.er-foot { padding-bottom: 14px; }
.er-tl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; list-style: none; margin: 0; padding: 0 16px 14px; }
.er-tl li { border: 1px solid var(--line); border-radius: 8px; padding: 8px 12px; display: flex; flex-direction: column; gap: 2px; font-size: 13px; }
.er-tl li.ok { border-color: #2E8B57; background: #E3F1E8; }
.er-tl li.rej { border-color: var(--orange-600); background: var(--orange-50); }
.er-tl li.cur { border-color: var(--orange); box-shadow: 0 0 0 2px var(--orange-50); }
.er-info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; padding: 4px 16px 14px; }
.er-info > div { display: flex; flex-direction: column; gap: 2px; font-size: 13.5px; }
.er-info > div span { font-size: 12px; color: var(--ink-50); }
.er-info .wide { grid-column: 1 / -1; }
.er-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px 16px; padding-bottom: 16px; }
.er-grid3 label, .er-field { display: grid; gap: 6px; font-size: 13px; font-weight: 600; align-content: start; }
.er-grid3 .span3 { grid-column: 1 / -1; }
.er-static { min-height: 38px; display: flex; align-items: center; gap: 6px; font-weight: 400; overflow-wrap: anywhere; }
.er-tag { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.er-nobon { margin: 0 16px 10px; }
.er-card .table-wrap { border-radius: 0; }
.er-in th.grp { text-align: center; border-bottom: 1px solid var(--line); }
.er-in th, .er-in td { padding-left: 8px; padding-right: 8px; }
.er-in td { vertical-align: top; }
.neg { color: var(--orange-600); font-weight: 600; }
.er-totbox { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 18px; padding: 10px 16px 14px; font-size: 13px; }
.er-totbox b { float: right; font-variant-numeric: tabular-nums; }
.er-jt tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
.er-jt .er-j-g td { background: #EEF7F1; }
.er-jt .er-j-r td { background: var(--orange-50); }
.er-sub { display: flex; gap: 8px; align-items: center; margin: 16px 0 8px; }
.er-reason { display: grid; gap: 6px; padding-top: 14px; padding-bottom: 14px; font-size: 13px; font-weight: 600; }
.er-reason textarea { width: 100%; resize: vertical; font-weight: 400; }
.er-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: flex-end; }
.money, .nowrap { white-space: nowrap; }
@media (max-width: 760px) { .er-info, .er-tl, .er-totbox, .er-grid3 { grid-template-columns: 1fr; } }
</style>
