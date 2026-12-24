<script setup lang="ts">
import TutorialButton from "../../../components/TutorialButton.vue";
import { appUrl } from '../../../composables/appUrl';
import CostingSimulation from "../../../components/CostingSimulation.vue";
import MoneyInput from "../../../components/MoneyInput.vue";
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import FormField from '../../../components/FormField.vue';
import { calc, rupiah, costQuantity } from '../../../composables/costing';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import { useProgramTransition } from '../../../composables/programTransition';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Line = { id_rate: number | null; tipe: 'fixed' | 'variable'; item: string; satuan: string | null; id_satuan: number; harga: number | string; is_manual: boolean };
type Program = { id: number | null; nomor: string | null; status: 'draft' | 'final' | 'batal'; paket: number | ''; durasi_hari: number | string; jam_pembelajaran: number | string | null; target_peserta: number | string; harga_jual_peserta: number | string; target_profit: number | string; biaya: Line[] };
type Product = { id: number; nomor: string; judul: string; aktif: number; produk: string | null; bidang: string | null; varian: string | null; sertifikat: string | null };
type Rate = { id: number; tipe: 'fixed' | 'variable'; item: string; id_satuan: number; default_cost: string | number; aktif: number; nama_satuan: string | null };
const props = defineProps<{ program: Program; products: Product[]; rates: Rate[]; satuan: { fixed: Record<string, number>; variable: Record<string, number> }; can: { edit: boolean; approve: boolean; cancel: boolean } }>();

const draft = props.program.status === 'draft';
const editable = draft && props.can.edit;
const form = useForm({
    paket: props.program.paket as number | '', durasi_hari: props.program.durasi_hari as number | string, jam_pembelajaran: (props.program.jam_pembelajaran ?? '') as number | string,
    target_peserta: props.program.target_peserta as number | string, harga_jual_peserta: props.program.harga_jual_peserta as number | string, target_profit: props.program.target_profit as number | string,
    biaya: props.program.biaya.map((b) => ({ ...b })) as Line[],
});
const err = (k: string) => (form.errors as Record<string, string>)[k];
const groups = [
    { tipe: 'fixed', satuan: 'Event', title: 'Fixed Cost / Event', nominal: 'Nominal / event' }, { tipe: 'fixed', satuan: 'Day', title: 'Fixed Cost / Day', nominal: 'Nominal / hari' },
    { tipe: 'variable', satuan: 'Peserta/Event', title: 'Variable Cost / Peserta / Event', nominal: 'Nominal / peserta' }, { tipe: 'variable', satuan: 'Peserta/Day', title: 'Variable Cost / Peserta / Day', nominal: 'Nominal / peserta / hari' },
] as const;
const groupSum = (g: (typeof groups)[number]) => form.biaya.filter((b) => b.tipe === g.tipe && b.satuan === g.satuan).reduce((t, b) => t + (Number(b.harga) || 0), 0);
const lineTotal = (b: Line) => (Number(b.harga) || 0) * costQuantity(b.tipe, b.satuan, form.durasi_hari, form.target_peserta);
const rowsTotal = (g: (typeof groups)[number]) => inGroup(g).reduce((t, { b }) => t + lineTotal(b), 0);
const defaultCost = (b: Line) => { const r = b.id_rate ? props.rates.find((x) => x.id === b.id_rate) : null; return r ? Math.round(Number(r.default_cost)) : null; };
const defaultText = (b: Line) => { if (b.is_manual) return 'Biaya lain (di luar Master Rate)'; const d = defaultCost(b); return d === null ? '' : `default ${rupiah(d)}${(Number(b.harga) || 0) !== d ? ', diubah' : ''}`; };
const inGroup = (g: (typeof groups)[number]) => form.biaya.map((b, index) => ({ b, index })).filter(({ b }) => b.tipe === g.tipe && b.satuan === g.satuan);
const result = computed(() => calc(form.durasi_hari, form.target_peserta, form.harga_jual_peserta, form.biaya));
const used = (rateId: number) => form.biaya.some((b) => b.id_rate === rateId);
const available = (g: (typeof groups)[number]) => props.rates.filter((r) => r.tipe === g.tipe && r.nama_satuan === g.satuan && r.aktif && !used(r.id));
const pick = ref<Record<string, string>>(Object.fromEntries(groups.map((g) => [g.title, ''])));
function addRate(g: (typeof groups)[number]) {
    const r = props.rates.find((x) => x.id === Number(pick.value[g.title]));
    if (!r) return;
    form.biaya.push({ id_rate: r.id, tipe: r.tipe, item: r.item, satuan: r.nama_satuan, id_satuan: r.id_satuan, harga: Math.round(Number(r.default_cost)), is_manual: false });
    pick.value[g.title] = '';
}
const addManual = (g: (typeof groups)[number]) => form.biaya.push({ id_rate: null, tipe: g.tipe, item: '', satuan: g.satuan, id_satuan: props.satuan[g.tipe][g.satuan], harga: '', is_manual: true });
function save() {
    return confirmation.form(form, props.program.id ? 'put' : 'post', props.program.id ? `/program/${props.program.id}` : '/program',
        { title: 'Simpan Draft Master Program?', text: props.program.nomor || 'Nomor dibuat otomatis saat disimpan.' }, { preserveScroll: true });
}
const warnings = computed(() => {
    const w: string[] = [];
    const kosong = form.biaya.filter((b) => b.harga === '' || b.harga === null || (b.is_manual && !String(b.item).trim())).map((b) => b.item || '(biaya lain tanpa nama)');
    if (kosong.length) w.push(`Nominal / nama belum diisi: ${kosong.join(', ')}.`);
    const hotel = ['Hotel Trainer **', 'Hotel Trainer ***'].map((n) => form.biaya.find((b) => b.item === n)).filter((b) => b && Number(b.harga) > 0);
    if (hotel.length === 2) w.push('Hotel Trainer ** dan *** keduanya terisi — biasanya cukup salah satu per program.');
    if (Number(form.target_peserta) && result.value.pendapatan) {
        if (result.value.profit < 0) w.push('Rugi — pendapatan belum menutup HPP.');
        if (result.value.bep === null) w.push('Titik impas tidak tercapai — harga per peserta belum menutup biaya variable per peserta.');
        else if (result.value.bep > Number(form.target_peserta)) w.push(`Titik impas ${result.value.bep} peserta, di atas jumlah peserta yang direncanakan (${form.target_peserta}).`);
        if (form.target_profit !== '' && result.value.profit < Number(form.target_profit)) w.push(`Profit ${rupiah(result.value.profit)} di bawah target profit ${rupiah(form.target_profit)}.`);
    }
    return w;
});
const statusLabel = { draft: 'Draft', final: 'Final', batal: 'Batal' } as const;
const { ask, busy, error: transitionError } = useProgramTransition(confirmation);
const isNew = !props.program.id;
const back = () => router.get(appUrl('/program'));
function revealInvalid(event: Event) {
    if (event.target instanceof HTMLElement) event.target.closest('details')?.setAttribute('open', '');
}
const hasPaket = computed(() => !!chosen.value);
const sumInfo = computed(() => (hasPaket.value ? `${chosen.value?.judul ?? ''} · ${Number(form.durasi_hari) || 0} hari · ${Number(form.target_peserta) || 0} peserta · ${rupiah(Number(form.harga_jual_peserta) || 0)}` : 'Paket Produk belum dipilih'));
const profitInfo = computed(() => (Number(form.target_peserta) && result.value.pendapatan ? `Profit ${rupiah(result.value.profit)}` : '—'));
const perPeserta = computed(() => (Number(form.target_peserta) ? rupiah(result.value.fixed / Number(form.target_peserta)) : '—'));
// Satu Product per Master Program (MP-FR-02, [MMB-1]); controller hanya mengirim Product aktif dan Product tersimpan.
const chosen = computed(() => props.products.find((p) => p.id === form.paket));
const lockText = computed(() => props.program.status === 'final'
    ? 'Master Program Final — terkunci dan tersedia di pilihan Penjualan Program. Penyesuaian harga/costing dilakukan di Penjualan Program. Master Program Final tidak dapat dibatalkan atau disalin; perubahan master: buat Master Program baru.'
    : props.program.status === 'batal' ? 'Master Program dibatalkan — tidak muncul lagi di pilihan Penjualan Program. Penjualan yang sudah terbentuk tidak terpengaruh.' : '');
</script>

<template>
    <Head :title="program.nomor ? `Master Program ${program.nomor}` : 'Buat Master Program'" />
    <AppLayout :title="program.nomor ? `Master Program ${program.nomor}` : 'Buat Master Program'" full-width>
        <div class="pf-formbar"><button type="button" class="kt-btn" @click="back">← Kembali</button><h1>{{ program.nomor ? `Master Program ${program.nomor}` : 'Buat Master Program' }}</h1><span class="ref">MP-FR-02 – MP-FR-10</span><TutorialButton /></div>
        <p v-if="lockText" class="notice">{{ lockText }}</p>
        <p v-if="warnings.length" class="notice" role="status"><span v-for="w in warnings" :key="w">{{ w }}<br /></span></p>
        <p v-if="transitionError" class="error" role="alert">{{ transitionError }}</p>
        <p v-if="err('program')" class="error" role="alert">{{ err('program') }}</p>

        <form class="sales-form" @submit.prevent="save" @invalid.capture="revealInvalid">
            <section class="csec" aria-labelledby="sec-header"><h2 id="sec-header" class="csec-h">Header</h2><div class="grid3">
                <label>No. master program<input :value="program.nomor || ''" placeholder="Otomatis saat disimpan" readonly /></label>
                <div><span class="field-label">Jenis</span><div class="static"><span class="muted">Umum — Public/B2B dipilih di Penjualan Program</span></div></div>
                <div><span class="field-label">Status</span><div class="static"><span class="badge" :class="`st-${program.status}`">{{ statusLabel[program.status] }}</span></div></div>
            </div></section>

            <details class="csec step" open>
                <summary id="sec-product" class="csec-h">1. Informasi Program<span class="step-sum">{{ sumInfo }}</span></summary>
                <fieldset class="step-body" :disabled="!editable" aria-labelledby="sec-product">
                    <FormField id="paket" label="Product" hint="Satu Master Program = satu Product. Penjualan Program dapat menggabungkan beberapa Master Program." :error="err('paket')" v-slot="{ describedBy, invalid }">
                        <select id="paket" v-model="form.paket" required :aria-invalid="invalid" :aria-describedby="describedBy">
                            <option value="">— Pilih Product aktif —</option>
                            <option v-for="p in products" :key="p.id" :value="p.id">{{ p.nomor }} — {{ p.judul }} · {{ p.varian ?? '—' }} · {{ p.sertifikat }}{{ p.aktif ? '' : ' (nonaktif)' }}</option>
                        </select>
                        <small v-if="chosen" class="hint">Produk: {{ chosen.produk }} · Bidang: {{ chosen.bidang }} · Varian: {{ chosen.varian ?? '—' }} · Sertifikat: {{ chosen.sertifikat }}</small>
                    </FormField>
                    <FormField id="jp" label="Jam Pembelajaran" hint="Menjadi nilai awal di Penjualan Program, masih dapat diubah di sana" :error="form.errors.jam_pembelajaran" v-slot="{ describedBy, invalid }">
                        <div class="input-unit"><input id="jp" v-model="form.jam_pembelajaran" type="number" min="1" step="1" inputmode="numeric" placeholder="mis. 16" required :aria-invalid="invalid" :aria-describedby="describedBy" /><span class="unit">JP</span></div>
                    </FormField>
                    <div class="sim-in">
                        <h3>Input simulasi <span class="muted">angka baseline; bisa disesuaikan per Penjualan Program tanpa mengubah master. Juga tampil di bagian 4.</span></h3>
                        <div class="grid4">
                            <FormField id="durasi" label="Durasi (hari)" :error="form.errors.durasi_hari" v-slot="{ describedBy, invalid }"><input id="durasi" v-model="form.durasi_hari" type="number" min="1" inputmode="numeric" required :aria-invalid="invalid" :aria-describedby="describedBy" /></FormField>
                            <FormField id="target" label="Target peserta" hint="default 10, dapat diubah" :error="form.errors.target_peserta" v-slot="{ describedBy, invalid }"><input id="target" v-model="form.target_peserta" type="number" min="1" inputmode="numeric" required :aria-invalid="invalid" :aria-describedby="describedBy" /></FormField>
                            <FormField id="harga" label="Harga jual standar / peserta (Rp)" :error="form.errors.harga_jual_peserta" v-slot="{ describedBy, invalid }"><MoneyInput id="harga" v-model="form.harga_jual_peserta" required :aria-invalid="invalid" :aria-describedby="describedBy" /></FormField>
                            <FormField id="tp" label="Target profit (opsional)" :error="form.errors.target_profit" v-slot="{ describedBy, invalid }"><MoneyInput id="tp" v-model="form.target_profit" :aria-invalid="invalid" :aria-describedby="describedBy" /></FormField>
                        </div>
                    </div>
                </fieldset>
            </details>

            <details v-for="(category, ci) in (['fixed', 'variable'] as const)" :key="category" class="csec step cost-section" open>
                <summary :id="`sec-${category}`" class="csec-h">{{ ci + 2 }}. {{ category === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}<span class="muted">{{ category === 'fixed' ? 'semua item aktif Master Rate langsung tampil dengan Default Cost; klik × pada item yang tidak dipakai (dapat ditambah lagi lewat + Tambah); item bernilai 0 tidak disimpan. Qty: event = 1, day = durasi.' : 'pilih item yang dipakai saja, isi nominal per peserta; item bernilai 0 tidak disimpan. Qty otomatis dari jumlah peserta dan durasi.' }}</span><span class="step-sum">Total {{ rupiah(category === 'fixed' ? result.fixed : result.totalVar) }}</span></summary>
                <fieldset class="step-body" :disabled="!editable" :aria-labelledby="`sec-${category}`">
                    <template v-for="g in groups.filter((g) => g.tipe === category)" :key="g.title">
                        <div v-if="editable || inGroup(g).length" class="cost-group">
                            <h3 class="csec-sub">{{ g.title }}<span v-if="!inGroup(g).length" class="muted"> — belum ada item</span></h3>
                            <div v-if="editable" class="pickrow">
                                <select v-model="pick[g.title]" :aria-label="`Tambah dari Master Rate ${g.title}`">
                                    <template v-if="available(g).length"><option value="">— Pilih item dari Master Rate —</option><option v-for="r in available(g)" :key="r.id" :value="r.id">{{ r.item }} · {{ rupiah(r.default_cost) }}</option></template>
                                    <option v-else value="" disabled>Semua item master sudah dipakai</option>
                                </select>
                                <button type="button" :disabled="!pick[g.title]" @click="addRate(g)">+ Tambah</button>
                                <button type="button" class="ghost" @click="addManual(g)">+ Biaya lain</button>
                            </div>
                            <div v-if="inGroup(g).length" class="table-wrap">
                                <table class="items">
                                    <caption class="sr-only">{{ g.title }}</caption>
                                    <thead><tr><th scope="col">Item</th><th scope="col" class="money">{{ g.nominal }}</th><th scope="col" class="money">Qty</th><th scope="col" class="money">Total</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                                    <tbody>
                                        <tr v-for="{ b, index } in inGroup(g)" :key="index">
                                            <td><input v-if="b.is_manual" v-model="b.item" maxlength="150" :aria-label="`Nama biaya lain ${index + 1}`" placeholder="Nama biaya lain" /><template v-else>{{ b.item }}<small v-if="rates.find((r) => r.id === b.id_rate && !r.aktif)"> (nonaktif)</small></template><small class="meta" :class="{ diff: defaultCost(b) !== null && (Number(b.harga) || 0) !== defaultCost(b) }">{{ defaultText(b) }}</small><p v-if="err(`biaya.${index}`)" class="error" role="alert">{{ err(`biaya.${index}`) }}</p></td>
                                            <td class="money"><MoneyInput v-model="b.harga" :aria-label="`Nominal ${b.item || 'biaya lain'}`" /></td>
                                            <td class="money">{{ costQuantity(b.tipe, b.satuan, form.durasi_hari, form.target_peserta) }}</td>
                                            <td class="money">{{ rupiah(lineTotal(b)) }}</td>
                                            <td><button v-if="editable" type="button" class="row-remove" :aria-label="`Hapus ${b.item || 'biaya lain'}`" @click="form.biaya.splice(index, 1)">×</button></td>
                                        </tr>
                                    </tbody>
                                    <tfoot><tr><td colspan="3" class="money"><b>Total</b></td><td class="money"><b>{{ rupiah(rowsTotal(g)) }}</b></td><td /></tr></tfoot>
                                </table>
                            </div>
                        </div>
                    </template>
                    <div v-if="category === 'fixed'" class="totals">
                        <div class="total-row"><span><strong>Total fixed cost</strong> <span class="muted">= event {{ rupiah(groupSum(groups[0])) }} + day {{ rupiah(groupSum(groups[1])) }} × {{ Number(form.durasi_hari) || 0 }} hari</span></span><strong>{{ rupiah(result.fixed) }}</strong></div>
                        <div class="total-row muted"><span>Fixed cost / peserta (target)</span><span>{{ perPeserta }}</span></div>
                    </div>
                    <div v-else class="totals">
                        <div class="total-row"><span>Biaya variable / peserta <span class="muted">= event {{ rupiah(groupSum(groups[2])) }} + day {{ rupiah(groupSum(groups[3])) }} × {{ Number(form.durasi_hari) || 0 }} hari</span></span><span>{{ rupiah(result.varPer) }}</span></div>
                        <div class="total-row"><span><strong>Total variable cost</strong> <span class="muted">= per peserta × target peserta</span></span><strong>{{ rupiah(result.totalVar) }}</strong></div>
                    </div>
                </fieldset>
            </details>

            <details class="csec step" open>
                <summary id="sec-sim" class="csec-h">4. Simulasi Hasil<span class="muted">apakah penjualan ini untung, dan berapa titik impasnya</span><span class="step-sum">{{ profitInfo }}</span></summary>
                <div class="step-body">
                    <fieldset class="step-body" :disabled="!editable"><div class="sim-in"><h3>Input simulasi <span class="muted">sama dengan bagian 1 — ubah di sini atau di bagian 1, keduanya ikut berubah</span></h3><div class="grid4">
                        <label>Durasi (hari)<input v-model="form.durasi_hari" type="number" min="1" required /></label>
                        <label>Target peserta<input v-model="form.target_peserta" type="number" min="1" required /></label>
                        <label>Harga jual standar / peserta (Rp)<MoneyInput v-model="form.harga_jual_peserta" required /></label>
                        <label>Target profit (opsional)<MoneyInput v-model="form.target_profit" /></label>
                    </div></div></fieldset>
                    <CostingSimulation :result="result" :participants="form.target_peserta" :price="form.harga_jual_peserta" :target-profit="form.target_profit" />
                    <p class="muted">Angka resmi dihitung ulang server saat simpan dan Finalkan.</p>
                </div>
            </details>

            <div class="form-actions page-actions">
                <Link :href="appUrl('/program')">{{ isNew ? 'Batal' : 'Kembali' }}</Link>
                <button v-if="draft && !isNew && can.cancel" type="button" class="danger" :disabled="busy || confirming" @click="ask(program.id!, 'batalkan')">Batalkan Program</button>
                <button v-if="editable" class="save-draft" :disabled="form.processing || confirming">{{ form.processing ? 'Menyimpan…' : 'Simpan Draft' }}</button>
                <button v-if="draft && !isNew && can.approve" type="button" class="primary" :disabled="busy || confirming" @click="ask(program.id!, 'finalkan')">Finalkan program</button>
                <Link v-if="program.status === 'final'" class="primary" :href="appUrl(`/penjualan-program/mulai?master=${program.id}`)">Buat Penjualan Program</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
/* Tata letak bagian form disamakan dengan Sales/Form.vue (mockup mod-program.js viewCostForm). */
.pf-formbar { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-bottom: 16px; }
.pf-formbar h1 { margin: 0; font-size: 20px; color: var(--navy); }
.pf-formbar :deep(.tour-btn) { margin-left: auto; }
.csec { border: 1px solid var(--line); border-radius: var(--radius); padding: 16px 18px; margin-bottom: 14px; background: var(--surface); box-shadow: var(--shadow); }
.csec-h { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0 0 14px; padding-bottom: 10px; border-bottom: 1px solid var(--line); color: var(--navy); font-size: 15px; font-weight: 700; }
summary.csec-h { cursor: pointer; min-height: 44px; list-style: none; }
summary.csec-h::-webkit-details-marker { display: none; }
summary.csec-h::before { content: '▾'; width: 16px; color: var(--ink-50); }
details:not([open]) > summary { margin: 0; padding-bottom: 0; border: 0; }
details:not([open]) > summary::before { content: '▸'; }
.csec-h .muted { font-size: 12.5px; font-weight: 400; }
.step-sum { display: none; margin-left: auto; color: var(--ink-70); font-size: 12.5px; font-weight: 500; }
details:not([open]) > summary .step-sum { display: inline; }
.step-body { border: 0; padding: 0; margin: 0; min-width: 0; }
.grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px 18px; }
.grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px 14px; }
.grid3 > *, .grid3 label, .grid4 > * { min-width: 0; }
.field-label, .sales-form label { font-size: 13px; font-weight: 600; }
.static { min-height: 44px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 13px; }
.input-unit { display: flex; align-items: center; gap: 8px; }
.input-unit input { flex: 1; min-width: 0; }
.unit { color: var(--ink-70); font-weight: 500; }
.sim-in { margin-top: 16px; padding: 12px 14px; border: 1px solid rgb(213 163 32 / .45); border-radius: 8px; background: var(--orange-50); }
.sim-in h3 { margin: 0 0 10px; color: var(--orange-600); font-size: 13px; }
.sim-in h3 .muted { font-weight: 400; }
.sim-in :deep(input) { border-color: rgb(184 138 18 / .55); font-weight: 600; }
.table-wrap { box-shadow: none; }
.cost-group + .cost-group { margin-top: 20px; }
.csec-sub { margin: 16px 0 8px; color: var(--navy); font-size: 13px; font-weight: 700; }
.csec-sub .muted { font-weight: 400; }
.pickrow { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 8px; }
.pickrow select { width: auto; min-width: min(280px, 100%); max-width: 100%; flex: 0 1 460px; }
.ghost { border-color: transparent; background: transparent; }
.items { min-width: 760px; table-layout: fixed; }
.items th { padding: 8px 10px; font-size: 12.5px; text-transform: none; letter-spacing: 0; }
.items th:nth-child(2) { width: 190px; }
.items th:nth-child(3) { width: 72px; }
.items th:nth-child(4) { width: 170px; }
.items th:last-child { width: 64px; }
.items td { padding: 7px 10px; }
.items td:first-child { overflow-wrap: anywhere; }
.items td.money { white-space: nowrap; }
.items td.money :deep(input) { width: 140px; max-width: 100%; display: inline-block; }
.row-remove { min-width: 44px; border: 0; background: transparent; color: #9C2636; padding: 4px 8px; font-size: 22px; line-height: 1; }
.total-row { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; }
.totals { margin-top: 10px; font-size: 13.5px; }
.page-actions { margin-top: 16px; }
@media (max-width: 760px) {
    .grid3, .grid4 { grid-template-columns: minmax(0, 1fr); }
    .step-sum { width: 100%; margin-left: 26px; }
    .pickrow select { flex-basis: 100%; }
}
</style>
