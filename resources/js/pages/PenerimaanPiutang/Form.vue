<script setup lang="ts">
// Form Penerimaan Piutang (RE penerimaan_uang add + consulting_process): pilih customer, PPh 23/PPh Final Disetor, centang invoice, lalu modal Penerimaan Piutang (Alokasi Penerimaan, Biaya Admin, Sisa Piutang,
// Kontrol, pratinjau jurnal). Server menghitung ulang semuanya, memeriksa sidik jari saldo, dan hanya menyimpan bila Kontrol 0.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Split = { id: number; nominal: string; bank: string; tanggal: string; keterangan: string };
type Inv = { id: number; nomor: string; tanggal: string; tax: string; penjualan: string; dpp: string; ppn: string; pph: string; tagihan: string; saldo: string };
type Acc = { code: string; name: string };
type Prev = { split: Split; pph23_dipotong: 'Y' | 'N'; fingerprint: string; accounts: Record<string, Acc>; max_admin: string; rows: Inv[] };
type Line = { id: number; nomor: string; tax: string; penjualan: string; dpp: string; ppn: string; pph: string; saldo: string; alok: string; admin: string; sisa: string };
const props = defineProps<{ split: Split; customers: { id: string; nama: string }[] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const customer = ref('');
const pph = ref<'' | 'Y' | 'N'>('');
const invoices = ref<Inv[]>([]);
const checked = ref<number[]>([]);
const loading = ref(false);
const msg = ref('');
const prev = ref<Prev | null>(null);
const lines = ref<Line[]>([]);
const previewing = ref(false);
const form = useForm({ id_split: props.split.id, pph23_dipotong: '' as string, fingerprint: '', items: [] as { id: number; penerimaan: string; biaya_admin: string; sisa_piutang: string; pph: string }[] });

const c = (v: string | number) => Math.round(Number(v || 0) * 100);
const dec = (cents: number) => (cents / 100).toFixed(2);
const en = (v: string | number) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 });
const idn = (cents: number) => (cents / 100).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');

async function loadInvoices(keep = false) {
    const before = keep ? [...checked.value] : [];
    checked.value = []; invoices.value = [];
    if (!customer.value) return;
    loading.value = true;
    try {
        const q = new URLSearchParams({ customer: customer.value, pph: pph.value || 'N' });
        const res = await fetch(appUrl(`/penerimaan-piutang/proses/${props.split.id}/invoice?${q}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('Daftar dokumen gagal dimuat.');
        invoices.value = (await res.json()).data;
        checked.value = before.filter(id => invoices.value.some(i => i.id === id));
    } catch (e) { msg.value = e instanceof Error ? e.message : 'Daftar dokumen gagal dimuat.'; } finally { loading.value = false; }
}
watch(customer, () => { pph.value = ''; msg.value = ''; loadInvoices(false); });
watch(pph, () => { if (customer.value) loadInvoices(true); });

async function process() {
    msg.value = '';
    if (!customer.value) return void (msg.value = 'Pilih customer terlebih dahulu.');
    if (!checked.value.length) return void (msg.value = 'Centang minimal satu invoice.');
    if (!pph.value) return void (msg.value = 'Pilih PPh 23/PPh Final Disetor: Dipotong atau Tidak Dipotong.');
    previewing.value = true;
    try {
        const res = await fetch(appUrl('/penerimaan-piutang/preview'), { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() }, body: JSON.stringify({ id_split: props.split.id, pph23_dipotong: pph.value, invoices: checked.value }) });
        const body = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(Object.values((body.errors ?? {}) as Record<string, string[]>).flat()[0] ?? body.message ?? 'Gagal memproses preview alokasi. Coba lagi nanti.');
        prev.value = body;
        lines.value = body.rows.map((r: Inv) => ({ id: r.id, nomor: r.nomor, tax: r.tax, penjualan: r.penjualan, dpp: r.dpp, ppn: r.ppn, pph: r.pph, saldo: r.saldo, alok: r.saldo, admin: '0.00', sisa: '0.00' }));
        form.clearErrors();
    } catch (e) { msg.value = e instanceof Error ? e.message : 'Gagal memproses preview alokasi. Coba lagi nanti.'; } finally { previewing.value = false; }
}
function closePreview() { prev.value = null; lines.value = []; form.clearErrors(); }
// Alokasi + Sisa = Saldo: mengubah salah satunya menghitung yang lain.
function setSisa(l: Line, v: string) { l.sisa = v; l.alok = dec(Math.max(0, c(l.saldo) - c(v))); }
function setAlok(l: Line, v: string) { l.alok = v; l.sisa = dec(Math.max(0, c(l.saldo) - c(v))); }
const cash = (l: Line) => c(l.saldo) - c(l.pph) - c(l.admin) - c(l.sisa);
const tot = computed(() => lines.value.reduce((a, l) => ({ saldo: a.saldo + c(l.saldo), pph: a.pph + c(l.pph), admin: a.admin + c(l.admin), sisa: a.sisa + c(l.sisa), alok: a.alok + c(l.alok) }), { saldo: 0, pph: 0, admin: 0, sisa: 0, alok: 0 }));
const masuk = computed(() => c(props.split.nominal));
const kontrol = computed(() => tot.value.saldo - tot.value.pph - tot.value.admin - tot.value.sisa - masuk.value);
const problems = computed(() => {
    const p: string[] = [];
    for (const l of lines.value) {
        if (c(l.alok) + c(l.sisa) !== c(l.saldo) || c(l.alok) <= 0) p.push(`Alokasi + sisa piutang harus sama dengan saldo ${l.nomor} dan alokasi lebih dari 0.`);
        if (c(l.pph) > c(l.saldo)) p.push(`PPh 23 melebihi piutang dagang ${l.nomor}.`);
        if (cash(l) < 0) p.push(`Penerimaan bank tidak boleh minus pada ${l.nomor}.`);
    }
    if (tot.value.admin > c(prev.value?.max_admin ?? '10000')) p.push('Total biaya admin melebihi batas maksimal Rp 10.000.');
    return [...new Set(p)];
});
type J = { coa: string; nama: string; ket: string; debit: number; kredit: number };
const journal = computed<J[]>(() => {
    const a = prev.value?.accounts ?? {};
    const out: J[] = [];
    for (const l of lines.value) {
        for (const [key, dr, cr] of [['bank', cash(l), 0], ['pph', c(l.pph), 0], ['admin', c(l.admin), 0], ['piutang', 0, c(l.saldo)], ['piutang', c(l.sisa), 0]] as [string, number, number][]) {
            if ((dr === 0 && cr === 0) || !a[key]) continue;
            out.push({ coa: a[key].code, nama: a[key].name, ket: `${a[key].name} - ${l.nomor}`, debit: dr, kredit: cr });
        }
    }
    return out;
});
const jd = computed(() => journal.value.reduce((s, j) => s + j.debit, 0));
const jk = computed(() => journal.value.reduce((s, j) => s + j.kredit, 0));
const ok = computed(() => kontrol.value === 0 && problems.value.length === 0 && jd.value === jk.value && lines.value.length > 0);

function submit() {
    if (!prev.value || !ok.value) return;
    form.pph23_dipotong = prev.value.pph23_dipotong;
    form.fingerprint = prev.value.fingerprint;
    form.items = lines.value.map(l => ({ id: l.id, penerimaan: l.alok, biaya_admin: l.admin, sisa_piutang: l.sisa, pph: l.pph }));
    return confirmation.form(form, 'post', '/penerimaan-piutang', { title: 'Konfirmasi', text: 'Simpan penerimaan piutang dan bentuk jurnal?', confirmLabel: 'Proses' }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Penerimaan Piutang Invoice" /><AppLayout title="Penerimaan Piutang Invoice" full-width>
        <PageHead title="Penerimaan Piutang Invoice" />
        <form class="batch-card pp-form" novalidate @submit.prevent="process">
            <div class="pp-grid">
                <div class="pp-fg"><label for="pp-customer">Nama Customer <span class="req">*</span></label>
                    <select id="pp-customer" v-model="customer"><option value="">- Pilih Customer -</option><option v-for="x in customers" :key="x.id" :value="x.id">{{ x.nama }}</option></select></div>
                <div class="pp-fg"><label for="pp-pph">PPh 23/PPh Final Disetor <span class="req">*</span></label>
                    <select id="pp-pph" v-model="pph"><option value="">- Pilih -</option><option value="Y">Dipotong PPh</option><option value="N">Tidak Dipotong PPh</option></select></div>
                <div class="pp-fg"><label>Tanggal &amp; Bank</label><input type="text" readonly :value="`${dmy(split.tanggal)} · ${split.bank}`" /></div>
                <div class="pp-fg"><label>Nominal Penerimaan Bank <span class="req">*</span></label><input type="text" readonly class="r" :value="idn(masuk)" /></div>
            </div>
            <div class="table-wrap"><table class="pp-tbl" aria-label="Daftar invoice">
                <thead><tr><th>Tgl Invoice</th><th>Nomor Invoice</th><th>TAX Code</th><th class="r">Penjualan</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPH 23</th><th class="r">Total Tagihan<br>(Penjualan + PPN)</th><th class="r">Total Tagihan<br>- PPH</th><th class="r">Saldo Piutang</th><th class="c">Action</th></tr></thead>
                <tbody>
                    <tr v-if="loading"><td colspan="11" class="empty">Memuat…</td></tr>
                    <tr v-else-if="!invoices.length"><td colspan="11" class="empty">No Data Found</td></tr>
                    <tr v-for="i in invoices" :key="i.id">
                        <td class="nw">{{ dmy(i.tanggal) }}</td><td class="nw">{{ i.nomor }}</td><td><span class="pp-tax">{{ i.tax }}</span></td><td class="r">{{ en(i.penjualan) }}</td><td class="r">{{ en(i.dpp) }}</td><td class="r">{{ en(i.ppn) }}</td>
                        <td class="r">{{ en(i.pph) }}</td><td class="r">{{ en(i.tagihan) }}</td><td class="r">{{ en(Number(i.tagihan) - Number(i.pph)) }}</td><td class="r">{{ en(i.saldo) }}</td>
                        <td class="c"><input v-model="checked" type="checkbox" :value="i.id" :aria-label="`Pilih ${i.nomor}`" /></td></tr>
                </tbody>
            </table></div>
            <p v-if="msg" class="field-error" role="alert">{{ msg }}</p>
            <div class="pp-foot">
                <Link class="btn pp-back" :href="appUrl('/penerimaan-piutang')">Back</Link>
                <button type="submit" class="btn pp-process" :disabled="previewing" :aria-busy="previewing">Process</button>
            </div>
        </form>

        <ConfirmDialog v-if="prev" title="Penerimaan Piutang" size="xwide" @cancel="closePreview">
            <div class="table-wrap"><table class="pp-tbl" aria-label="Alokasi penerimaan">
                <thead><tr><th>Nomor Invoice</th><th>TAX Code</th><th class="r">Penjualan</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPH 23</th><th class="r">Piutang Dagang<br>(Penjualan + PPN)</th><th class="r">Alokasi Penerimaan</th><th class="r">Biaya Admin</th><th class="r">Sisa Piutang</th></tr></thead>
                <tbody>
                    <tr v-for="l in lines" :key="l.id">
                        <td class="nw">{{ l.nomor }}</td><td><span class="pp-tax">{{ l.tax }}</span></td><td class="r">{{ en(l.penjualan) }}</td><td class="r">{{ en(l.dpp) }}</td><td class="r">{{ en(l.ppn) }}</td>
                        <td class="r"><DecimalMoneyInput v-if="prev.pph23_dipotong === 'Y'" v-model="l.pph" class="pp-in" /><span v-else>0,00</span></td>
                        <td class="r">{{ idn(c(l.saldo)) }}</td>
                        <td class="r"><DecimalMoneyInput :model-value="l.alok" class="pp-in" @update:model-value="setAlok(l, $event)" /></td>
                        <td class="r"><DecimalMoneyInput v-model="l.admin" class="pp-in" /></td>
                        <td class="r"><DecimalMoneyInput :model-value="l.sisa" class="pp-in" @update:model-value="setSisa(l, $event)" /></td></tr>
                </tbody>
                <tfoot>
                    <tr class="sum"><td colspan="5">Total</td><td class="r">{{ idn(tot.pph) }}</td><td class="r">{{ idn(tot.saldo) }}</td><td class="r">{{ idn(tot.alok) }}</td><td class="r">{{ idn(tot.admin) }}</td><td class="r">{{ idn(tot.sisa) }}</td></tr>
                    <tr class="sum"><td colspan="6">Total Piutang (Penjualan + PPN)</td><td class="r"><b>{{ idn(tot.saldo) }}</b></td><td colspan="3"></td></tr>
                    <tr class="sum"><td colspan="6">Uang Masuk</td><td class="r"><b>{{ idn(masuk) }}</b></td><td colspan="3"></td></tr>
                    <tr class="sum"><td colspan="6">Kontrol</td><td class="r"><b :class="kontrol === 0 ? 'ok' : 'bad'">{{ idn(kontrol) }}</b></td><td colspan="3" class="hint">(Piutang − PPH 23 − biaya admin − sisa piutang) − uang masuk</td></tr>
                </tfoot>
            </table></div>
            <p v-for="p in problems" :key="p" class="pp-alert bad" role="alert">{{ p }}</p>
            <p v-if="kontrol !== 0" class="pp-alert bad" role="alert">Kontrol belum 0. Sesuaikan alokasi, biaya admin, sisa piutang, atau pilihan invoice.</p>
            <p v-if="form.errors.items || form.errors.id_split || form.errors.pph23_dipotong" class="pp-alert bad" role="alert">{{ form.errors.items || form.errors.id_split || form.errors.pph23_dipotong }}</p>
            <p v-if="ok" class="pp-alert good" role="status"><b>Kontrol 0.</b> Periksa jurnal di bawah, lalu klik Proses untuk menyimpan.</p>
            <div class="table-wrap pp-journal"><table class="pp-tbl" aria-label="Pratinjau jurnal">
                <thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Account</th><th>Deskripsi</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead>
                <tbody>
                    <tr v-for="(j, n) in journal" :key="n"><td class="nw">{{ dmy(split.tanggal) }}</td><td>{{ j.coa }}</td><td>{{ j.nama }}</td><td>{{ j.ket }}</td><td class="r">{{ en(j.debit / 100) }}</td><td class="r">{{ en(j.kredit / 100) }}</td></tr>
                    <tr><td colspan="4" class="c"><b>Balancing</b></td><td class="r"><b>{{ en(jd / 100) }}</b></td><td class="r"><b>{{ en(jk / 100) }}</b></td></tr>
                </tbody>
            </table></div>
            <template #footer><div class="form-actions dialog-foot">
                <button type="button" class="primary" :disabled="!ok || confirming || form.processing" @click="submit">Proses</button>
                <button type="button" @click="closePreview">Batal</button>
            </div></template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pp-form { padding: 20px 24px; display: grid; gap: 14px; } .req { color: #9C2636; }
.pp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px 24px; }
.pp-fg { display: grid; gap: 4px; } .pp-fg label { font-weight: 700; font-size: 13px; } .pp-fg select, .pp-fg input { margin: 0; width: 100%; } .pp-fg input[readonly] { background: #F1F3F6; } .pp-fg input.r { text-align: right; }
.pp-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.pp-tbl th, .pp-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; vertical-align: middle; } .pp-tbl th { background: var(--navy-50); font-size: 12px; }
.pp-tbl .r { text-align: right; } .pp-tbl .c { text-align: center; } .pp-tbl .nw { white-space: nowrap; } .pp-tbl .empty { text-align: center; color: var(--ink-70); }
.pp-tbl tr.sum td { background: #F8FAFC; } .hint { color: var(--ink-70); font-size: 12px; }
.pp-tax { display: inline-block; padding: 1px 8px; border-radius: 4px; background: var(--navy-50); color: var(--navy); font-size: 11px; font-weight: 700; }
.pp-in { width: 130px; margin: 0; text-align: right; }
.ok { color: #1E7B3A; } .bad { color: #9C2636; }
.pp-alert { margin: 8px 0 0; padding: 8px 12px; border-radius: 6px; font-size: 13px; } .pp-alert.bad { background: #FBEAEC; color: #9C2636; } .pp-alert.good { background: #E7F4EA; color: #1E7B3A; }
.pp-journal { margin-top: 14px; }
.pp-foot { display: flex; gap: 8px; align-items: center; }
.pp-back { background: #9C2636; border-color: #9C2636; color: #fff; } .pp-back:hover { background: #7d1e2b; border-color: #7d1e2b; }
.pp-process { background: #2e7d32; border-color: #2e7d32; color: #fff; } .pp-process:hover:not(:disabled) { background: #256528; border-color: #256528; }
</style>
