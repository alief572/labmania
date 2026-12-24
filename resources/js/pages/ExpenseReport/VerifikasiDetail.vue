<script setup lang="ts">
// Verifikasi Pengembalian Kasbon satu laporan (mockup viewErVfd / erVerifDecide, ER-FR-10).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { tglPanjang } from '../../composables/tanggal';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { erBadge } from '../../composables/expenseReportStatus';
type Line = { tanggal: string; coa: string; company: string; akun: string; deskripsi: string; debit: string; kredit: string };
const props = defineProps<{
    report: { id: number; nomor: string; status: string; selisih: string; pemohon: string; kembali_bank: string; kembali_tanggal: string; verified_date: string | null; catatan_verifikasi: string | null };
    kasbon: { nomor: string }; program: { nomor: string }; files: { id: number; nama_file: string }[];
    journal: { pengembalian: Line[]; status_pengembalian: string }; today: string; canVerify: boolean;
}>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ checklist: [false, false, false] as boolean[], catatan: '' });
const nominal = computed(() => money(props.report.selisih));
const checks = computed(() => [`Nominal bukti transfer sama dengan piutang (${nominal.value})`, 'Tanggal transfer sesuai dengan yang diinput pemohon', `Dana sudah masuk di mutasi rekening ${props.report.kembali_bank}`]);
const posted = computed(() => props.journal.status_pengembalian === 'Posted');
// Sebelum diverifikasi jurnal masih draft bertanggal hari ini; sesudahnya bertanggal verifikasi.
const tanggalJurnal = computed(() => (posted.value ? props.report.verified_date ?? props.today : props.today));
const complete = computed(() => form.checklist.every(Boolean));
const noteError = ref('');
const back = appUrl('/expense-report/verifikasi');
const sum = (f: 'debit' | 'kredit') => props.journal.pengembalian.reduce((s, l) => s + Number(l[f]), 0);
function decide(ok: boolean) {
    noteError.value = '';
    if (ok && !complete.value) return;
    if (!ok && !form.catatan.trim()) { noteError.value = 'Isi catatan penolakan'; document.getElementById('er-catatan')?.focus(); return; }
    return confirmation.form(form, 'post', `/expense-report/${props.report.id}/verifikasi/${ok ? 'verifikasi' : 'tolak'}`, {
        title: `${ok ? 'Verifikasi & Simpan Jurnal' : 'Tolak, Minta Upload Ulang'} ${props.report.nomor}?`, confirmLabel: ok ? 'Verifikasi' : 'Tolak', danger: !ok,
        text: ok ? `Jurnal pengembalian ${nominal.value} disimpan final dan piutang ditutup.` : 'Pemohon diminta mengunggah ulang bukti transfer.',
    });
}
</script>
<template>
    <Head :title="`Verifikasi ${report.nomor}`" /><AppLayout title="Verifikasi Pengembalian Kasbon" full-width>
        <PageHead :title="`Verifikasi Pengembalian Kasbon: ${report.nomor}`" />
        <div class="er-two">
            <section class="card er-card">
                <div class="er-card-h"><b>Bukti dari Pemohon</b><span class="badge" :class="erBadge[report.status]">{{ report.status === 'selesai' ? 'Terverifikasi' : report.status === 'menunggu_verifikasi' ? 'Menunggu Verifikasi' : 'Menunggu Pengembalian' }}</span></div>
                <dl class="er-sum">
                    <div><dt>Pemohon</dt><dd>{{ report.pemohon }}</dd></div>
                    <div><dt>Nomor Program</dt><dd>{{ program.nomor }}</dd></div>
                    <div><dt>No. Kasbon</dt><dd><span class="er-tag">{{ kasbon.nomor }}</span></dd></div>
                    <div><dt>Bank tujuan</dt><dd>{{ report.kembali_bank }}</dd></div>
                    <div><dt>Tanggal transfer</dt><dd>{{ tglPanjang(report.kembali_tanggal) }}</dd></div>
                    <div><dt>Nominal</dt><dd><b>{{ nominal }}</b></dd></div>
                    <div><dt>Bukti</dt><dd><FileLink v-for="f in files" :key="f.id" :href="`/documents/expense_report/${f.id}`" :name="f.nama_file" /></dd></div>
                </dl>
            </section>
            <section class="card er-card">
                <div class="er-card-h"><b>Pencocokan Mutasi Rekening</b></div>
                <div class="er-pad er-foot">
                    <p class="hint">Cari baris ini di mutasi rekening bank. Ini data yang diharapkan dari isian pemohon, bukan data dari bank; pencocokan masih manual.</p>
                    <div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Rekening</th><th>Keterangan</th><th class="money">Kredit</th></tr></thead>
                        <tbody><tr><td class="nowrap">{{ tglPanjang(report.kembali_tanggal) }}</td><td>{{ report.kembali_bank }}</td><td>TRF masuk {{ report.pemohon }}</td><td class="money">{{ nominal }}</td></tr></tbody></table></div>
                    <fieldset class="er-chk"><legend>Checklist verifikasi</legend>
                        <label v-for="(c, n) in checks" :key="n"><input v-if="canVerify" v-model="form.checklist[n]" type="checkbox" /><input v-else type="checkbox" :checked="report.status === 'selesai'" disabled /> {{ c }}</label>
                    </fieldset>
                    <label v-if="canVerify" class="er-catatan">Catatan Finance (wajib bila ditolak)
                        <textarea id="er-catatan" v-model="form.catatan" class="input" rows="2" maxlength="2000" placeholder="Contoh: nominal pada bukti tidak sesuai mutasi…" :aria-invalid="!!noteError" @input="noteError = ''" />
                        <span v-if="noteError" class="error" role="alert">{{ noteError }}</span></label>
                    <p v-else-if="report.catatan_verifikasi">Catatan Finance: {{ report.catatan_verifikasi }}</p>
                </div>
            </section>
        </div>
        <section v-if="journal.pengembalian.length" class="card er-card">
            <div class="er-card-h"><b>Preview Jurnal Pengembalian Kasbon</b><span class="badge" :class="posted ? 'st-paid' : 'st-draft'">{{ posted ? `Posted ${tglPanjang(tanggalJurnal)}` : 'Draft: disimpan saat diverifikasi' }}</span></div>
            <div class="er-pad er-foot"><div class="table-wrap"><table class="er-jt"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="money">Debit</th><th class="money">Kredit</th></tr></thead>
                <tbody><tr v-for="(l, n) in journal.pengembalian" :key="n" :class="{ 'er-j-g': Number(l.debit) > 0 }"><td class="nowrap">{{ tglPanjang(tanggalJurnal) }}</td><td class="code">{{ l.coa }}</td><td>{{ l.company }}</td><td>{{ l.akun }}</td><td>{{ l.deskripsi }}</td><td class="money">{{ money(l.debit) }}</td><td class="money">{{ money(l.kredit) }}</td></tr></tbody>
                <tfoot><tr><td colspan="5"><b>Total Balancing Jurnal</b></td><td class="money"><b>{{ money(sum('debit')) }}</b></td><td class="money"><b>{{ money(sum('kredit')) }}</b></td></tr></tfoot></table></div>
                <p class="hint">Nomor COA masih placeholder.</p></div>
        </section>
        <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        <div class="er-actions">
            <template v-if="canVerify">
                <button type="button" class="btn btn-primary primary" :disabled="!complete || confirming || form.processing" @click="decide(true)">Verifikasi &amp; Simpan Jurnal</button>
                <button type="button" class="btn btn-outline" :disabled="confirming || form.processing" @click="decide(false)">Tolak, Minta Upload Ulang</button>
            </template>
            <Link class="btn btn-ghost" :href="back">← Kembali</Link>
        </div>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css: .er-two, .er-card-h, .summary, .er-chk, .er-jt. */
.er-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; align-items: start; }
.er-card { padding: 0; margin: 0 0 16px; overflow: hidden; }
.er-card-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 10px; }
.er-pad { padding-left: 16px; padding-right: 16px; }
.er-foot { padding-bottom: 14px; }
.er-sum { margin: 0 16px 14px; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
.er-sum > div { display: flex; justify-content: space-between; gap: 16px; padding: 8px 12px; font-size: 13px; }
.er-sum > div:nth-child(odd) { background: var(--navy-50); }
.er-sum dt, .er-sum dd { margin: 0; padding: 0; border: 0; }
.er-sum dd { text-align: right; font-weight: 600; overflow-wrap: anywhere; }
.er-tag { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.er-chk { display: grid; gap: 8px; margin: 12px 0; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; font-size: 13px; }
.er-chk label { display: flex; gap: 8px; align-items: flex-start; }
.er-chk input { width: 18px; height: 18px; min-height: 18px; flex: 0 0 18px; margin: 0; padding: 0; }
.er-catatan { display: grid; gap: 6px; font-size: 13px; font-weight: 600; }
.er-jt tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
.er-jt .er-j-g td { background: #EEF7F1; }
.er-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.money, .nowrap { white-space: nowrap; }
@media (max-width: 900px) { .er-two { grid-template-columns: minmax(0, 1fr); } }
</style>
