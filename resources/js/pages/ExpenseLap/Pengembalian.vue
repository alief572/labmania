<script setup lang="ts">
// Pengembalian lebih kasbon satu Expense Report Kasbon PR (ESP-FR-22, ESP-FR-23): pemohon mengunggah bukti, Finance memverifikasi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import JurnalPreview, { type JurnalRow } from '../../components/JurnalPreview.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Bank = { id: number; label: string; coa: string };
const props = defineProps<{ expense: { id: number; no_doc: string; no_kasbon: string; nama: string; informasi: string; total_kasbon: string; total_expense: string; selisih: string };
    kembali: { status: string | null; id_bank: number | null; bank: string | null; coa_bank: string | null; tanggal: string | null; nominal: string | null; catatan: string | null; verified_date: string | null; files: { id: number; name: string; href: string }[] };
    banks: Bank[]; akunKasbon: { coa: string; nama: string }; company: string; today: string; from: 'expense' | 'verifikasi'; can: { send: boolean; verify: boolean; own_blocked: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const sisa = Number(props.expense.selisih);
const form = useForm({ id_bank: '' as number | '', tanggal: props.today, nominal: String(sisa), bukti: [] as File[] });
const decide = useForm({ checklist: [] as string[], catatan: '' });
const error = ref('');

const nominal = computed(() => (props.can.send ? Number(String(form.nominal).replace(/,/g, '')) || 0 : Number(props.kembali.nominal ?? sisa)));
const beda = computed(() => {
    if (!(nominal.value > 0)) return 'Isi nominal lebih dari 0';
    const d = Math.round((nominal.value - sisa) * 100) / 100;
    return d ? `${d < 0 ? 'Kurang' : 'Lebih'} ${rupiah(Math.abs(d))} dari sisa kasbon ${rupiah(sisa)}` : 'Sama dengan sisa kasbon';
});
const bank = computed(() => props.banks.find(b => b.id === Number(form.id_bank)));
const bankLabel = computed(() => (props.can.send ? bank.value?.label : props.kembali.bank) ?? '');
const journal = computed<JurnalRow[]>(() => (nominal.value > 0 ? [
    { coa: (props.can.send ? bank.value?.coa : props.kembali.coa_bank) || '-', akun: bankLabel.value || 'Pilih bank tujuan', desc: `Pengembalian kelebihan kasbon ${props.expense.no_kasbon}`, d: nominal.value, k: 0, tone: 'good' },
    { coa: props.akunKasbon.coa, akun: props.akunKasbon.nama, desc: `Pelunasan sisa kasbon ${props.expense.no_kasbon}`, d: 0, k: nominal.value },
] : []));
const badge = computed(() => (props.kembali.status === 'selesai' ? { cls: 'st-disetujui', text: 'Selesai' } : props.kembali.status ? { cls: 'st-menunggu', text: 'Menunggu Verifikasi' } : { cls: 'st-menunggu', text: 'Menunggu Pengembalian' }));
const checks = computed(() => [`Dana masuk (${rupiah(nominal.value)}) sesuai dengan sisa kasbon (${rupiah(sisa)})`, 'Tanggal transfer sesuai dengan yang diinput pemohon', `Dana sudah masuk di mutasi rekening ${props.kembali.bank ?? ''}`]);

function pick(e: Event) {
    const files = Array.from((e.target as HTMLInputElement).files ?? []);
    const big = files.find(f => f.size > 2 * 1024 * 1024);
    error.value = big ? `${big.name} lebih dari 2 MB.` : '';
    form.bukti = big ? [] : files;
}
function send() {
    error.value = !form.id_bank ? 'Pilih bank tujuan transfer.' : !form.tanggal ? 'Isi tanggal transfer.' : !(nominal.value > 0) ? 'Nominal transfer harus lebih dari 0.' : !form.bukti.length ? 'Unggah minimal satu bukti transfer.' : '';
    if (error.value) return;
    return confirmation.form(form, 'post', `/expense/${props.expense.id}/pengembalian`, { title: 'Kirim bukti transfer?', text: `${rupiah(nominal.value)} ke ${bankLabel.value}. ${beda.value}.`, confirmLabel: 'Ya, kirim' }, { forceFormData: true, preserveScroll: true });
}
const verify = () => confirmation.form(decide, 'post', `/expense/${props.expense.id}/pengembalian/verifikasi`, { title: 'Verifikasi pengembalian?', text: `Jurnal ${rupiah(nominal.value)} disimpan dan laporan menjadi Selesai.`, confirmLabel: 'Ya, verifikasi' }, { preserveScroll: true });
function reject() {
    error.value = decide.catatan.trim() ? '' : 'Catatan Finance wajib diisi bila bukti ditolak.';
    if (error.value) return;
    return confirmation.form(decide, 'post', `/expense/${props.expense.id}/pengembalian/tolak`, { title: 'Tolak bukti transfer?', text: 'Pemohon diminta mengunggah ulang.', confirmLabel: 'Ya, tolak', danger: true }, { preserveScroll: true });
}
const back = appUrl(props.from === 'verifikasi' ? '/expense-report/verifikasi?sumber=kasbon_pr' : '/expense?tab=kembali');
</script>

<template>
    <Head title="Pengembalian Kasbon" /><AppLayout :title="from === 'verifikasi' ? 'Verifikasi Pengembalian Kasbon' : 'Input Expense'" :active-url="from === 'verifikasi' ? '/expense-report/verifikasi' : '/expense'" full-width>
        <PageHead :title="`Pengembalian Kasbon: ${expense.no_doc}`" :description="can.verify ? 'Cocokkan bukti dari pemohon dengan mutasi rekening.' : 'Transfer sisa kasbon ke rekening perusahaan, lalu unggah buktinya.'"><Link class="btn btn-outline" :href="back">Kembali</Link></PageHead>
        <p v-if="kembali.catatan && !kembali.status" class="pg-reject" role="alert"><b>Bukti sebelumnya ditolak Finance.</b> Catatan: {{ kembali.catatan }}</p>
        <p v-if="can.own_blocked" class="notice">Anda tidak dapat memverifikasi pengembalian untuk laporan sendiri.</p>

        <section class="batch-card pg">
            <div class="pg-head"><h3>Informasi Laporan</h3><span class="badge" :class="badge.cls">{{ badge.text }}</span></div>
            <dl class="pg-info">
                <div><dt>No. Expense</dt><dd>{{ expense.no_doc }}</dd></div><div><dt>No. Kasbon</dt><dd>{{ expense.no_kasbon }}</dd></div><div><dt>Pemohon</dt><dd>{{ expense.nama }}</dd></div>
                <div><dt>Total Kasbon</dt><dd>{{ rupiah(Number(expense.total_kasbon)) }}</dd></div><div><dt>Total Realisasi</dt><dd>{{ rupiah(Number(expense.total_expense)) }}</dd></div><div><dt>Harus Dikembalikan</dt><dd><b>{{ rupiah(sisa) }}</b></dd></div>
            </dl>
        </section>

        <form v-if="can.send" class="batch-card pg" novalidate @submit.prevent="send">
            <h3>Transfer ke Rekening Perusahaan</h3>
            <div class="pg-grid">
                <label class="fld"><span>Bank Pengembalian <i aria-hidden="true">*</i></span><select v-model="form.id_bank"><option value="">Pilih bank</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.label }}</option></select>
                    <small>{{ banks.length ? 'Rekening diambil dari Master Bank.' : 'Master Bank belum berisi rekening dengan COA. Minta Finance menambahkannya.' }}</small></label>
                <label class="fld"><span>Tanggal Transfer <i aria-hidden="true">*</i></span><input v-model="form.tanggal" type="date" :max="today" /></label>
                <label class="fld"><span>Nominal Transfer <i aria-hidden="true">*</i></span><DecimalMoneyInput v-model="form.nominal" :max-digits="15" :decimals="2" aria-label="Nominal Transfer" /><small aria-live="polite">{{ beda }}</small></label>
                <label class="fld pg-full"><span>Upload Bukti Transfer Balik <i aria-hidden="true">*</i></span><input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" @change="pick" /><small>JPG, PNG, PDF (maks. 2 MB)</small></label>
            </div>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-for="m in form.errors" :key="m" class="error" role="alert">{{ m }}</p>
            <div class="pg-foot"><Link class="btn btn-outline" :href="back">Kembali</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Kirim Bukti Transfer</button></div>
        </form>

        <section v-else-if="kembali.status" class="batch-card pg">
            <h3>Bukti dari Pemohon</h3>
            <dl class="pg-info">
                <div><dt>Bank tujuan</dt><dd>{{ kembali.bank }}</dd></div><div><dt>Tanggal transfer</dt><dd>{{ tanggal(kembali.tanggal) }}</dd></div>
                <div><dt>Nominal ditransfer</dt><dd><b>{{ rupiah(nominal) }}</b><small v-if="nominal !== sisa" class="pg-beda">{{ beda }}</small></dd></div>
                <div class="pg-full"><dt>Bukti</dt><dd class="pg-files"><FileLink v-for="f in kembali.files" :key="f.id" :href="f.href" :name="f.name" /></dd></div>
            </dl>
        </section>

        <section class="batch-card pg">
            <h3>Preview Jurnal Pengembalian Kasbon</h3>
            <JurnalPreview :rows="journal" :company="company" :date="kembali.verified_date && kembali.status === 'selesai' ? kembali.verified_date.slice(0, 10) : today"
                :hint="kembali.status === 'selesai' ? 'Jurnal sudah disimpan.' : 'Jurnal disimpan setelah Finance memverifikasi.'" />
        </section>

        <section v-if="can.verify" class="batch-card pg">
            <h3>Verifikasi Finance</h3>
            <fieldset class="pg-check"><legend>Checklist verifikasi</legend><label v-for="(c, i) in checks" :key="i"><input v-model="decide.checklist" type="checkbox" :value="String(i)" /> {{ c }}</label></fieldset>
            <label class="fld"><span>Catatan Finance (wajib bila ditolak)</span><textarea v-model="decide.catatan" rows="2" maxlength="2000" /></label>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-for="m in decide.errors" :key="m" class="error" role="alert">{{ m }}</p>
            <div class="pg-foot"><button type="button" class="btn btn-outline pg-no" :disabled="confirming || decide.processing" @click="reject">Tolak</button>
                <button type="button" class="btn btn-accent" :disabled="confirming || decide.processing || decide.checklist.length < checks.length" @click="verify">Verifikasi</button></div>
        </section>
    </AppLayout>
</template>

<style scoped>
.pg { display: block; width: 100%; justify-items: stretch; padding: 16px; margin-bottom: 16px; }
.pg h3 { margin: 0 0 12px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.pg-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.pg-info { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px 20px; margin: 0; }
.pg-info dt { font-size: 12px; color: var(--ink-70); }
.pg-info dd { margin: 2px 0 0; }
.pg-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px 20px; }
.pg-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld select, .fld textarea { margin: 0; width: 100%; }
.fld small { font-weight: 400; }
.pg-files { display: flex; flex-wrap: wrap; gap: 10px; }
.pg-beda { display: block; color: #9C2636; }
.pg-check { display: grid; gap: 8px; margin: 0 0 12px; padding: 0; border: 0; }
.pg-check label { display: flex; align-items: center; gap: 8px; min-height: 32px; }
.pg-check input { width: auto; margin: 0; }
.pg-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
.pg-no { color: #9C2636; border-color: #E3B4BA; }
.pg-reject { margin: 0 0 12px; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-radius: 6px; color: #7B1C2A; }
@media (max-width: 900px) { .pg-info, .pg-grid { grid-template-columns: 1fr; } }
</style>
