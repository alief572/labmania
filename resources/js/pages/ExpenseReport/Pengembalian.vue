<script setup lang="ts">
// Pengembalian Kasbon oleh pemohon (mockup viewErUp, ER-FR-09): Informasi Laporan, form transfer balik, preview jurnal draft.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import type { OpsProgram } from '../../types/operations';
type Line = { tanggal: string; coa: string; company: string; akun: string; deskripsi: string; debit: string; kredit: string };
type Bank = { coa: string; akun: string };
const props = defineProps<{
    report: { id: number; nomor: string; total_kasbon: string; total_realisasi: string; selisih: string; catatan_ditolak: string | null };
    kasbon: { nomor: string }; program: OpsProgram; journal: { pengembalian: Line[] }; today: string;
    banks: Bank[]; coaPiutang: { coa: string; akun: string }; company: string; asal: 'expense' | null;
}>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ asal: props.asal ?? '', kembali_bank: '', kembali_tanggal: props.today, bukti: [] as File[] });
const local = ref<Record<string, string>>({});
const clear = (k: string) => { delete local.value[k]; };
const err = (k: string) => local.value[k] || form.errors[k as keyof typeof form.errors];
const back = appUrl(props.asal === 'expense' ? '/expense?tab=kembali' : '/expense-report?tab=pengembalian');
const n = computed(() => Number(props.report.selisih));
const tgl = (iso?: string | null) => { if (!iso) return '—'; const d = new Date(`${iso.slice(0, 10)}T00:00:00`); return Number.isNaN(d.getTime()) ? iso : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }); };

// Preview jurnal ikut bank yang dipilih (mockup erJkembali); server membentuk jurnal yang sama dari config COA saat bukti dikirim.
const rows = computed(() => {
    const b = props.banks.find((x) => x.akun === form.kembali_bank);
    return [
        { coa: b?.coa ?? '-', akun: b?.akun ?? '(pilih bank)', deskripsi: `Pengembalian kelebihan kasbon ${props.kasbon.nomor}`, debit: n.value, kredit: 0, g: true },
        { coa: props.coaPiutang.coa, akun: props.coaPiutang.akun, deskripsi: `Pelunasan piutang kelebihan kasbon (${props.kasbon.nomor})`, debit: 0, kredit: n.value, g: false },
    ];
});

function pick(e: Event) {
    const input = e.target as HTMLInputElement, files = Array.from(input.files ?? []);
    const big = files.find((f) => f.size > 2 * 1024 * 1024);
    input.value = '';
    delete local.value.bukti;
    if (big) { local.value.bukti = `${big.name} lebih dari 2 MB`; return; }
    form.bukti = [...form.bukti, ...files].slice(0, 10);
}
function submit() {
    const e: Record<string, string> = {};
    if (!form.kembali_bank) e.kembali_bank = 'Pilih bank tujuan transfer';
    if (!form.kembali_tanggal) e.kembali_tanggal = 'Isi tanggal transfer';
    if (!form.bukti.length) e.bukti = 'Upload minimal satu bukti transfer';
    local.value = e;
    if (Object.keys(e).length) return;
    confirmation.form(form, 'post', `/expense-report/${props.report.id}/pengembalian`, { title: 'Kirim bukti transfer balik?', text: `Nominal ${money(n.value)} ke ${form.kembali_bank} dikirim ke Finance untuk diverifikasi.`, confirmLabel: 'Kirim Bukti' }, { forceFormData: true });
}
</script>
<template>
    <Head title="Pengembalian Kasbon" /><AppLayout title="Pengembalian Kasbon" :active-url="asal === 'expense' ? '/expense' : undefined" full-width>
        <PageHead :title="`Pengembalian Kasbon: ${report.nomor}`" />
        <div v-if="report.catatan_ditolak" class="notice er-rev" role="status"><span><b>Bukti sebelumnya ditolak Finance.</b> Catatan: {{ report.catatan_ditolak }}. Silakan upload ulang bukti yang sesuai.</span></div>
        <form novalidate @submit.prevent="submit">
            <section class="card er-card">
                <div class="er-card-h"><b>Informasi Laporan</b><span class="badge st-menunggu">Menunggu Pengembalian</span></div>
                <div class="er-grid3 er-pad">
                    <label>No. Expense<input class="input" :value="report.nomor" readonly /></label>
                    <label>Nomor Program<input class="input" :value="program.nomor" readonly /></label>
                    <div class="er-field"><span>No. Kasbon</span><div class="er-static"><span class="er-tag">{{ kasbon.nomor }}</span></div></div>
                    <label>Total Kasbon<input class="input money-ro" :value="money(report.total_kasbon)" readonly /></label>
                    <label>Total Realisasi<input class="input money-ro" :value="money(report.total_realisasi)" readonly /></label>
                    <label>Harus Dikembalikan<input class="input money-ro er-strong" :value="money(n)" readonly /></label>
                </div>
            </section>
            <section class="card er-card">
                <div class="er-card-h"><b>Pengembalian Kelebihan Kasbon (Transfer ke Rekening Perusahaan)</b></div>
                <div class="er-grid3 er-pad">
                    <label :class="{ 'has-err': err('kembali_bank') }"><span>Bank Pengembalian (Tujuan Transfer) <span class="req">*</span></span>
                        <select v-model="form.kembali_bank" class="input" :aria-invalid="!!err('kembali_bank')" @change="clear('kembali_bank')"><option value="">- Pilih Bank -</option><option v-for="b in banks" :key="b.akun" :value="b.akun">{{ b.akun }}</option></select>
                        <small v-if="err('kembali_bank')" class="error">{{ err('kembali_bank') }}</small><small v-else class="hint">Daftar rekening perusahaan contoh</small></label>
                    <label :class="{ 'has-err': err('kembali_tanggal') }"><span>Tanggal Transfer <span class="req">*</span></span>
                        <input v-model="form.kembali_tanggal" class="input" type="date" :max="today" :aria-invalid="!!err('kembali_tanggal')" @input="clear('kembali_tanggal')" />
                        <small v-if="err('kembali_tanggal')" class="error">{{ err('kembali_tanggal') }}</small></label>
                    <label>Nominal Transfer<input class="input money-ro er-strong" :value="money(n)" readonly /><small class="hint">Harus sama dengan jumlah yang harus dikembalikan.</small></label>
                    <div class="er-field span3" :class="{ 'has-err': err('bukti') }"><span>Upload Bukti Transfer Balik <span class="req">*</span></span>
                        <div class="er-upwrap"><label class="btn btn-outline sm er-upload">{{ form.bukti.length ? 'Tambah Bukti' : 'Unggah Bukti' }}<input class="sr-only" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" aria-label="Upload bukti transfer balik" @change="pick" /></label>
                            <span class="hint">{{ form.bukti.length ? form.bukti.map((f) => f.name).join(', ') : 'Belum ada file' }}</span><button v-if="form.bukti.length" type="button" class="btn btn-ghost sm" @click="form.bukti = []">Batal pilihan</button></div>
                        <small v-if="err('bukti')" class="error">{{ err('bukti') }}</small><small v-else class="hint">JPG, PNG, PDF (maks. 2 MB)</small></div>
                </div>
            </section>
            <section class="card er-card">
                <div class="er-card-h"><b>Preview Jurnal Pengembalian Kasbon</b><span class="badge st-draft">Draft: disimpan setelah verifikasi Finance</span></div>
                <div class="er-pad">
                    <div class="table-wrap"><table class="er-jt"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="money">Debit</th><th class="money">Kredit</th></tr></thead>
                        <tbody><tr v-for="(l, i) in rows" :key="i" :class="{ 'er-j-g': l.g }"><td class="nowrap">{{ tgl(today) }}</td><td class="code">{{ l.coa }}</td><td>{{ company }}</td><td>{{ l.akun }}</td><td>{{ l.deskripsi }}</td><td class="money">{{ money(l.debit) }}</td><td class="money">{{ money(l.kredit) }}</td></tr></tbody>
                        <tfoot><tr><td colspan="5"><b>Total Balancing Jurnal</b></td><td class="money"><b>{{ money(n) }}</b></td><td class="money"><b>{{ money(n) }}</b></td></tr></tfoot></table></div>
                    <p class="hint">Nomor COA masih placeholder.</p>
                </div>
                <p class="hint er-pad er-foot">Jurnal pengembalian terbentuk saat bukti dikirim (draft) dan disimpan final setelah Finance memverifikasi.</p>
            </section>
            <p v-for="e in Object.entries(form.errors).filter(([k]) => !['kembali_bank', 'kembali_tanggal', 'bukti'].includes(k)).map(([, v]) => v)" :key="e" class="error" role="alert">{{ e }}</p>
            <div class="er-actions"><Link class="btn btn-ghost" :href="back">← Kembali</Link><button type="submit" class="btn btn-primary" :disabled="form.processing || confirming">Kirim Bukti Transfer</button></div>
        </form>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css: .er-card-h, .er-pad, .grid3, .er-tag, .er-jt, .money-ro, .er-strong. */
.er-card { padding: 0; margin-bottom: 20px; overflow: hidden; }
.er-card-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 10px; }
.er-pad { padding-left: 16px; padding-right: 16px; }
.er-foot { margin-top: 0; padding-bottom: 14px; }
.er-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px 16px; padding-bottom: 16px; }
.er-grid3 label, .er-field { display: grid; gap: 6px; font-size: 13px; font-weight: 600; align-content: start; }
.er-grid3 .span3 { grid-column: 1 / -1; }
.er-grid3 small { font-weight: 400; }
.er-static { min-height: 38px; display: flex; align-items: center; gap: 6px; }
.er-tag { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.money-ro { text-align: right; }
.er-strong { font-weight: 700; }
.er-upwrap { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-weight: 400; }
.er-upload { position: relative; cursor: pointer; white-space: nowrap; display: inline-flex; width: auto; }
.er-upload input[type="file"] { position: absolute; width: 1px; height: 1px; min-height: 0; opacity: 0; }
.er-upload:focus-within { outline: 2px solid var(--orange); outline-offset: 2px; }
.has-err .input { border-color: var(--orange-600); }
.er-card .table-wrap { border-radius: 0; }
.er-jt tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
.er-jt .er-j-g td { background: #EEF7F1; }
.er-rev { margin-bottom: 16px; }
.er-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: flex-end; }
.money, .nowrap { white-space: nowrap; }
@media (max-width: 760px) { .er-grid3 { grid-template-columns: 1fr; } }
</style>
