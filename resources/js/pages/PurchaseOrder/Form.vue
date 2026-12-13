<script setup lang="ts">
// Form PO (RE add_purchaseorder + Edit): header, tabel barang dengan centang, total, biaya kirim, dan TOP. Angka di layar hanya pratinjau; server menghitung ulang.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import NumberInput from '../../components/NumberInput.vue';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';
import { angka, money, round2, type Po } from '../../types/purchaseOrder';

type Line = { id_detail: number; no_pr: string; kode: string; nama: string; deskripsi: string; unit: string | null; unit_packing: string | null; konversi: string; qty_pr: string; sisa: string; harga_acuan: string | null };
type Row = { pilih: boolean; id_pr_detail: number; no_pr: string; kode: string; nama: string; unit: string | null; unit_packing: string | null; konversi: string; sisa: string; harga_acuan: string | null;
    qty: string; harga: string; ppn: 'Y' | 'N'; disc_mode: 'persen' | 'nilai'; disc_persen: string; disc_nilai: string; deskripsi: string; note: string };

const props = defineProps<{
    jenis: string; jenisLabel: string; lines: Line[]; po: Po | null; suppliers: { id: number; nama: string; alamat: string | null }[]; departments: { id: number; nama: string }[];
    topGroups: string[]; loiList: string[]; currencies: string[]; ppnPersen: number; today: string;
}>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const editing = computed(() => props.po !== null);
const oldDepts = (props.po?.departemen ?? '').split(', ').filter(Boolean);

type FormShape = { jenis: string; revisi: number; loi: string; departemen: number[]; mata_uang: string; kurs: string; tanggal: string; id_supplier: number | ''; term: string; tanggal_diharapkan: string; keterangan: string; biaya_kirim: string; rows: Row[]; top: { group_top: string; persen: string; keterangan: string }[]; items: Array<Record<string, string | number>> };
const form = useForm<FormShape>({
    jenis: props.jenis,
    revisi: props.po?.revisi ?? 0,
    loi: props.po?.loi ?? '',
    departemen: props.departments.filter(d => oldDepts.includes(d.nama)).map(d => d.id),
    mata_uang: props.po?.mata_uang ?? 'IDR',
    kurs: props.po && props.po.mata_uang !== 'IDR' ? props.po.kurs : '',
    tanggal: props.po?.tanggal ?? props.today,
    id_supplier: props.po?.id_supplier ?? '',
    term: props.po?.term ?? '',
    tanggal_diharapkan: props.po?.tanggal_diharapkan ?? '',
    keterangan: props.po?.keterangan ?? '',
    biaya_kirim: props.po ? String(Number(props.po.biaya_kirim)) : '',
    rows: (props.po
        ? props.po.items.map(i => ({ pilih: true, id_pr_detail: i.id_pr_detail, no_pr: i.no_pr, kode: i.kode, nama: i.nama, unit: i.unit, unit_packing: i.unit_packing, konversi: i.konversi, sisa: i.sisa ?? i.qty,
            harga_acuan: i.harga_acuan, qty: i.qty, harga: String(Number(i.harga)), ppn: i.ppn as 'Y' | 'N', disc_mode: (round2((Number(i.gross) * Number(i.disc_persen)) / 100) === Number(i.disc_nilai) ? 'persen' : 'nilai') as 'persen' | 'nilai', disc_persen: String(Number(i.disc_persen)), disc_nilai: String(Number(i.disc_nilai)), deskripsi: i.deskripsi, note: i.note }))
        : props.lines.map(l => ({ pilih: true, id_pr_detail: l.id_detail, no_pr: l.no_pr, kode: l.kode, nama: l.nama, unit: l.unit, unit_packing: l.unit_packing, konversi: l.konversi, sisa: l.sisa,
            harga_acuan: l.harga_acuan, qty: l.sisa, harga: l.harga_acuan ?? '', ppn: 'N' as const, disc_mode: 'persen' as const, disc_persen: '', disc_nilai: '', deskripsi: l.deskripsi, note: '' }))),
    top: props.po?.top.map(t => ({ group_top: t.group_top, persen: t.persen, keterangan: t.keterangan })) ?? [],
    items: [],
});

const calc = (r: Row) => {
    const gross = round2(Number(r.harga || 0) * Number(r.qty || 0));
    const disc = r.disc_mode === 'nilai' ? round2(Number(r.disc_nilai || 0)) : round2((gross * Number(r.disc_persen || 0)) / 100);
    const persen = r.disc_mode === 'nilai' ? (gross > 0 ? round2((disc * 100) / gross) : 0) : Number(r.disc_persen || 0);
    const ppn = r.ppn === 'Y' ? round2(((gross - disc) * props.ppnPersen) / 100) : 0;
    return { gross, disc, persen, ppn, total: round2(gross - disc + ppn) };
};
const picked = computed(() => form.rows.filter(r => r.pilih));
const totals = computed(() => {
    const t = picked.value.map(calc);
    const sum = (k: 'gross' | 'disc' | 'ppn') => round2(t.reduce((a, c) => a + c[k], 0));
    const sub = sum('gross'), disc = sum('disc'), ppn = sum('ppn');
    return { sub, disc, ppn, grand: round2(sub - disc + ppn + Number(form.biaya_kirim || 0)) };
});
const topTotal = computed(() => round2(form.top.reduce((a, t) => a + Number(t.persen || 0), 0)));
function setQty(r: Row, v: string) { r.qty = v !== '' && Number(v) > Number(r.sisa) ? r.sisa : v; }
const allPicked = computed({ get: () => form.rows.every(r => r.pilih), set: (v: boolean) => form.rows.forEach(r => { r.pilih = v; }) });
function setTopValue(i: number, v: string) { const g = totals.value.grand; form.top[i].persen = g > 0 && v !== '' ? String(round2((Number(v) * 100) / g)) : ''; }
const err = (k: string) => (form.errors as Record<string, string>)[k];

function submit() {
    form.clearErrors();
    const fail = (k: string, m: string) => { form.setError(k as never, m); void nextTick(() => { const el = document.querySelector<HTMLElement>('.po-form .field-error'); el?.scrollIntoView({ block: 'center' }); el?.closest('label, fieldset, .po-block')?.querySelector<HTMLElement>('input, select')?.focus(); }); };
    if (!form.loi) return fail('loi', 'Local / Import belum dipilih.');
    if (!form.tanggal) return fail('tanggal', 'Tanggal PO harus diisi.');
    if (!form.id_supplier) return fail('id_supplier', 'Supplier belum dipilih.');
    if (form.mata_uang !== 'IDR' && !Number(form.kurs)) return fail('kurs', 'Kurs harus diisi.');
    if (!picked.value.length) return fail('items', 'Pilih minimal satu barang.');
    if (picked.value.some(r => !Number(r.qty) || !Number(r.harga))) return fail('items', 'PO Qty dan Unit Price setiap barang terpilih harus lebih besar dari 0.');
    if (topTotal.value > 100) return fail('top', 'Total Progress TOP tidak boleh lebih dari 100%.');
    form.items = picked.value.map(r => ({ id_pr_detail: r.id_pr_detail, qty: r.qty, harga: r.harga, ppn: r.ppn, disc_mode: r.disc_mode, disc_persen: r.disc_persen, disc_nilai: r.disc_nilai, deskripsi: r.deskripsi, note: r.note }));
    return confirmation.form(form, 'post', props.po ? `/purchase-order/${props.po.id}` : '/purchase-order',
        { title: props.po ? 'Simpan revisi PO?' : 'Simpan PO?', text: props.po ? 'PO kembali menunggu approval.' : 'PO akan menunggu approval.', confirmLabel: 'Ya, simpan' }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="editing ? 'Edit Purchase Order' : 'Create Purchase Order'" /><AppLayout :title="editing ? 'Edit Purchase Order' : 'Create Purchase Order'" full-width>
        <PageHead :title="editing ? `Purchase Order / Edit ${po?.no_surat}` : `Purchase Order / Create PO (PR ${jenisLabel})`" />
        <form class="batch-card po-form" novalidate @submit.prevent="submit">
            <div class="po-head">
                <label><span>Local / Import <b class="req">*</b></span>
                    <select v-model="form.loi"><option value="">- Pilih -</option><option v-for="l in loiList" :key="l" :value="l">{{ l }}</option></select>
                    <small v-if="err('loi')" class="field-error" role="alert">{{ err('loi') }}</small></label>
                <fieldset class="po-dept"><legend>Department</legend>
                    <label v-for="d in departments" :key="d.id"><input v-model="form.departemen" type="checkbox" :value="d.id" /> {{ d.nama }}</label>
                    <span v-if="!departments.length" class="po-hint">Belum ada master departemen.</span>
                    <small v-if="err('departemen')" class="field-error" role="alert">{{ err('departemen') }}</small>
                </fieldset>
                <label><span>NO.PO</span><input :value="po?.no_surat ?? ''" readonly placeholder="Otomatis saat disimpan" /></label>
                <div class="po-stack">
                <label><span>Currency <b class="req">*</b></span>
                    <select v-model="form.mata_uang"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select>
                    <small v-if="err('mata_uang')" class="field-error" role="alert">{{ err('mata_uang') }}</small></label>
                <label v-if="form.mata_uang !== 'IDR'"><span>Kurs ke IDR <b class="req">*</b></span><NumberInput v-model="form.kurs" :decimals="4" />
                    <small v-if="err('kurs')" class="field-error" role="alert">{{ err('kurs') }}</small></label>
                </div>
                <label><span>Tanggal PO <b class="req">*</b></span><input v-model="form.tanggal" type="date" />
                    <small v-if="err('tanggal')" class="field-error" role="alert">{{ err('tanggal') }}</small></label>
                <label><span>Supplier <b class="req">*</b></span>
                    <select v-model="form.id_supplier"><option value="">- Select Supplier -</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.nama }}</option></select>
                    <small v-if="err('id_supplier')" class="field-error" role="alert">{{ err('id_supplier') }}</small></label>
                <label><span>Payment Term</span><input v-model="form.term" maxlength="150" /></label>
                <label><span>Tanggal Diharapkan</span><input v-model="form.tanggal_diharapkan" type="date" /></label>
            </div>

            <div class="table-wrap"><table class="po-tbl" aria-label="Barang PO">
                <thead><tr>
                    <th v-if="!editing"><input v-model="allPicked" type="checkbox" class="po-chk" aria-label="Pilih semua barang" /></th><th>Item</th><th>Kode Produk</th><th>Description</th><th class="r">Sisa PR</th><th class="r">PO Qty</th><th>Unit Measurement</th><th>Unit Packing</th>
                    <th class="r">Unit Price Exclude PPN</th><th>PPN</th><th class="r">Nilai Barang</th><th class="r">Disc %</th><th class="r">Nilai Discount</th><th class="r">Nilai PPN</th><th class="r">Total Barang + PPN</th><th>Note</th>
                </tr></thead>
                <tbody>
                    <tr v-for="r in form.rows" :key="r.id_pr_detail" :class="{ off: !r.pilih }">
                        <td v-if="!editing"><input v-model="r.pilih" type="checkbox" class="po-chk" :aria-label="`Pilih ${r.nama}`" /></td>
                        <td>{{ r.nama }}<small class="po-hint">{{ r.no_pr }}</small></td><td>{{ r.kode || '—' }}</td>
                        <td><input v-model="r.deskripsi" :disabled="!r.pilih" maxlength="500" :aria-label="`Description ${r.nama}`" /></td>
                        <td class="r">{{ angka(r.sisa) }}</td>
                        <td class="r"><NumberInput :model-value="r.qty" class="po-num" :disabled="!r.pilih" :aria-label="`PO Qty ${r.nama}`" @update:model-value="setQty(r, $event)" /></td>
                        <td>{{ r.unit || '—' }}</td><td>{{ r.unit_packing ? `${r.unit_packing} (× ${angka(r.konversi)})` : '—' }}</td>
                        <td class="r"><NumberInput v-model="r.harga" class="po-num wide" :disabled="!r.pilih" :aria-label="`Unit Price ${r.nama}`" />
                            <small v-if="r.harga_acuan !== null" class="po-hint">Acuan {{ money(r.harga_acuan) }}</small></td>
                        <td><select v-model="r.ppn" :disabled="!r.pilih" :aria-label="`PPN ${r.nama}`"><option value="N">Non PPN</option><option value="Y">PPN {{ ppnPersen }}%</option></select></td>
                        <td class="r">{{ money(r.pilih ? calc(r).gross : 0) }}</td>
                        <td class="r"><NumberInput :model-value="r.disc_mode === 'persen' ? r.disc_persen : String(calc(r).persen)" class="po-num" :disabled="!r.pilih" :aria-label="`Discount persen ${r.nama}`"
                            @update:model-value="r.disc_mode = 'persen'; r.disc_persen = $event" /></td>
                        <td class="r"><NumberInput :model-value="r.disc_mode === 'nilai' ? r.disc_nilai : String(calc(r).disc)" class="po-num wide" :disabled="!r.pilih" :aria-label="`Nilai discount ${r.nama}`"
                            @update:model-value="r.disc_mode = 'nilai'; r.disc_nilai = $event" /></td>
                        <td class="r">{{ money(r.pilih ? calc(r).ppn : 0) }}</td><td class="r"><b>{{ money(r.pilih ? calc(r).total : 0) }}</b></td>
                        <td><input v-model="r.note" :disabled="!r.pilih" maxlength="500" :aria-label="`Note ${r.nama}`" /></td>
                    </tr>
                </tbody>
            </table></div>
            <small v-if="err('items')" class="field-error" role="alert">{{ err('items') }}</small>

            <div class="po-foot-grid">
                <label class="po-ket"><span>Keterangan</span><textarea v-model="form.keterangan" rows="5" maxlength="2000" /></label>
                <dl class="po-tot">
                    <div><dt>Sub Total (Exclude PPN &amp; Disc)</dt><dd>{{ money(totals.sub) }}</dd></div>
                    <div><dt>Total Discount</dt><dd>{{ money(totals.disc) }}</dd></div>
                    <div><dt>Total PPN</dt><dd>{{ money(totals.ppn) }}</dd></div>
                    <div><dt><label for="po-kirim">Biaya Kirim</label></dt><dd><NumberInput id="po-kirim" v-model="form.biaya_kirim" class="po-num wide" placeholder="0" /></dd></div>
                    <div class="grand"><dt>Total Order</dt><dd>{{ form.mata_uang }} {{ money(totals.grand) }}</dd></div>
                </dl>
            </div>
            <p v-if="editing && po" class="po-hint">Dibuat {{ po.oleh || '—' }} {{ po.created_date ? dmy(po.created_date) : '' }} · revisi {{ po.revisi }}</p>

            <div class="po-block"><h3 class="po-h">Term of Payment (TOP)</h3><button type="button" @click="form.top.push({ group_top: '', persen: '', keterangan: '' })">+ Add TOP</button></div>
            <div class="table-wrap"><table class="po-tbl" aria-label="Term of payment">
                <thead><tr><th>Group TOP</th><th class="r">Progress (%)</th><th class="r">Value</th><th>Keterangan</th><th>Action</th></tr></thead>
                <tbody>
                    <tr v-if="!form.top.length"><td colspan="5" class="po-hint">Belum ada TOP.</td></tr>
                    <tr v-for="(t, i) in form.top" :key="i">
                        <td><select v-model="t.group_top" aria-label="Group TOP"><option value="">- Pilih -</option><option v-for="g in topGroups" :key="g" :value="g">{{ g }}</option></select></td>
                        <td class="r"><NumberInput v-model="t.persen" class="po-num" aria-label="Progress persen" /></td>
                        <td class="r"><NumberInput :model-value="t.persen === '' ? '' : String(round2((totals.grand * Number(t.persen)) / 100))" class="po-num wide" aria-label="Value TOP" @update:model-value="setTopValue(i, $event)" /></td>
                        <td><textarea v-model="t.keterangan" rows="1" maxlength="255" aria-label="Keterangan TOP" /></td>
                        <td><button type="button" class="po-del" @click="form.top.splice(i, 1)">Delete</button></td>
                    </tr>
                </tbody>
                <tfoot v-if="form.top.length"><tr><th>Total</th><th class="r">{{ angka(topTotal) }}%</th><th colspan="3" /></tr></tfoot>
            </table></div>
            <small v-if="err('top')" class="field-error" role="alert">{{ err('top') }}</small>

            <div class="po-actions">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming" :aria-busy="form.processing || confirming">Simpan</button>
                <Link class="btn btn-outline" :href="appUrl(editing ? '/purchase-order' : `/purchase-order/pilih-pr?jenis=${jenis}`)">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.po-form { padding: 20px 24px; display: grid; gap: 14px; }
.po-head { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; align-items: start; }
.po-head > label, .po-stack > label { display: grid; gap: 4px; font-weight: 700; font-size: 13px; }
.po-stack { display: grid; gap: 12px; } .po-head input, .po-head select { margin: 0; width: 100%; font-weight: 400; }
.po-head input[readonly] { background: #F1F3F6; } .req { color: #9C2636; }
.po-dept { display: flex; flex-wrap: wrap; gap: 6px 18px; border: 1px solid var(--line); border-radius: 8px; padding: 8px 12px; margin: 0; }
.po-dept legend { font-weight: 700; font-size: 13px; } .po-dept label { display: inline-flex; gap: 6px; align-items: center; } .po-dept input { width: auto; min-height: 0; margin: 0; }
.po-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.po-tbl th, .po-tbl td { padding: 7px 8px; border: 1px solid var(--line); text-align: left; vertical-align: middle; }
.po-tbl thead th { background: var(--navy); color: #fff; font-size: 12px; white-space: nowrap; } .po-tbl tfoot th { background: var(--navy-50); }
.po-tbl .r { text-align: right; } .po-tbl tr.off { opacity: .55; }
.po-tbl input, .po-tbl select { margin: 0; min-width: 110px; } .po-num { width: 90px; text-align: right; min-width: 80px !important; } .po-num.wide { width: 130px; }
.po-chk { width: 18px; height: 18px; min-height: 0; min-width: 0 !important; }
.po-hint { display: block; color: var(--ink-70); font-size: 11px; margin: 2px 0 0; }
.po-foot-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 420px); gap: 16px; align-items: start; }
.po-ket { display: grid; gap: 4px; font-weight: 700; font-size: 13px; } .po-ket textarea { margin: 0; font-weight: 400; }
.po-tot { margin: 0; border: 1px solid var(--line); border-radius: 8px; background: var(--navy-50); }
.po-tot > div { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 14px; border: 0; border-bottom: 1px solid var(--line); background: transparent; }
.po-tot > div:last-child { border-bottom: 0; } .po-tot dt, .po-tot dd { margin: 0; padding: 0; border: 0; } .po-tot dt { font-size: 13px; } .po-tot dd { font-weight: 700; } .po-tot .grand { font-size: 16px; color: var(--navy); }
.po-tot input { margin: 0; }
.po-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); }
.po-block { display: flex; justify-content: space-between; align-items: center; gap: 12px; } .po-block button { margin: 0; }
.po-tbl textarea { margin: 0; min-width: 160px; width: 100%; }
.po-del { margin: 0; min-height: 30px; padding: 0 10px; color: #9C2636; }
.po-actions { display: flex; gap: 8px; padding-top: 6px; }
@media (max-width: 900px) { .po-foot-grid, .po-head { grid-template-columns: 1fr; } }
</style>
