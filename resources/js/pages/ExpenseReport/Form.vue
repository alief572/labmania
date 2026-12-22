<script setup lang="ts">
// Tambah / Revisi Expense Report (mockup viewErForm + erBind, ER-FR-04 – ER-FR-06).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import MoneyInput from '../../components/MoneyInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import type { OpsProgram } from '../../types/operations';
type Detail = { id: number; item: string; qty_kasbon: string; harga_kasbon: string; total_kasbon: string; qty: string; harga: string; keterangan: string; coa: string; akun: string; nota: { id: number; nama_file: string }[] };
type Coa = { coa: string; akun: string };
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const props = defineProps<{ program: OpsProgram & { alamat_customer?: string | null }; kasbon: { id: number; nomor: string; tipe_biaya: string; pengaju: string; deskripsi: string };
    details: Detail[]; report: { nomor: string; keterangan: string; alasan_selisih: string | null; alasan_tolak: string | null } | null; today: string;
    coa: Record<'piutang_kasbon' | 'uang_muka_kasbon' | 'hutang_reimburse', Coa> & { company: string } }>();
const form = useForm({ keterangan: props.report?.keterangan ?? '', alasan_selisih: props.report?.alasan_selisih ?? '',
    items: props.details.map(d => ({ id: d.id, qty: String(Number(d.qty)), harga: String(Math.round(Number(d.harga))), keterangan: d.keterangan ?? '' })), bukti: {} as Record<number, File[]> });
const kategori = props.kasbon.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost';
const tgl = (iso?: string | null) => { if (!iso) return '—'; const d = new Date(`${iso.slice(0, 10)}T00:00:00`); return Number.isNaN(d.getTime()) ? iso : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }); };
const range = (a?: string | null, b?: string | null) => (!b || a === b ? tgl(a) : `${tgl(a)} s.d. ${tgl(b)}`);

// Total, selisih, dan tipe dihitung ulang di server; angka di sini hanya tampilan.
const line = (n: number) => Math.round((Number(form.items[n].qty) || 0) * (Number(form.items[n].harga) || 0));
const totalKasbon = computed(() => props.details.reduce((s, d) => s + Math.round(Number(d.total_kasbon)), 0));
const totalReal = computed(() => form.items.reduce((s, _i, n) => s + line(n), 0));
const diff = computed(() => totalKasbon.value - totalReal.value);
const selTag = computed(() => diff.value > 0 ? { cls: 'kas', text: `Lebih Kasbon ${money(diff.value)}` } : diff.value < 0 ? { cls: 'exp', text: `Lebih Expense ${money(-diff.value)}` } : { cls: 'bal', text: 'Balance' });
const selNote = computed(() => diff.value > 0 ? 'Sisa kasbon yang harus dikembalikan pemohon' : diff.value < 0 ? 'Kekurangan yang diganti perusahaan (reimburse)' : 'Pengeluaran aktual sama dengan kasbon');
const picked = (n: number) => form.bukti[props.details[n].id] ?? [];
const hasNota = (n: number) => picked(n).length > 0 || props.details[n].nota.length > 0;
const notaText = (n: number) => picked(n).map(f => f.name).join(', ') || (props.details[n].nota.length ? '' : line(n) > 0 ? 'Bukti nota wajib diisi' : '-');

// Preview jurnal (mockup erJrows / erJtable).
const journal = computed(() => {
    const d = diff.value, nomor = props.kasbon.nomor;
    const out: { coa: string; akun: string; desc: string; d: number; k: number; cls?: string }[] = [];
    // Satu baris debit per akun, seperti di server.
    const biaya = new Map<string, { coa: string; akun: string; items: string[]; d: number }>();
    props.details.forEach((x, i) => {
        if (!(line(i) > 0)) return;
        const g = biaya.get(x.coa) ?? { coa: x.coa, akun: x.akun, items: [], d: 0 };
        g.items.push(x.item);
        g.d += line(i);
        biaya.set(x.coa, g);
    });
    out.push(...[...biaya.values()].map(g => ({ coa: g.coa, akun: g.akun, desc: `${g.items.join(', ')} (${nomor})`, d: g.d, k: 0 })));
    if (d > 0) out.push({ ...props.coa.piutang_kasbon, desc: 'Piutang kelebihan kasbon (menunggu pengembalian)', d, k: 0, cls: 'g' });
    out.push({ ...props.coa.uang_muka_kasbon, desc: `Penutupan uang muka ${nomor}`, d: 0, k: totalKasbon.value });
    if (d < 0) out.push({ ...props.coa.hutang_reimburse, desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -d, cls: 'r' });
    return out;
});
const jSum = (key: 'd' | 'k') => journal.value.reduce((s, x) => s + x[key], 0);

// Validasi simpan seperti mockup (ER-FR-05); baris tanpa nota ditandai setelah percobaan simpan.
const tried = ref(false), ketError = ref(''), itemError = ref('');
const missing = computed(() => form.items.map((_i, n) => n).filter(n => line(n) > 0 && !hasNota(n)));
const pick = (id: number, e: Event) => {
    const input = e.target as HTMLInputElement, files = Array.from(input.files ?? []);
    const big = files.find(f => f.size > 2 * 1024 * 1024);
    input.value = '';
    if (big) { itemError.value = `${big.name} lebih dari 2 MB.`; return; }
    if (files.length) form.bukti[id] = [...(form.bukti[id] ?? []), ...files].slice(0, 10);
};
function submit() {
    tried.value = true; ketError.value = ''; itemError.value = '';
    if (!form.keterangan.trim()) ketError.value = 'Keterangan laporan wajib diisi';
    if (!(totalReal.value > 0)) itemError.value = 'Total realisasi harus lebih dari 0.';
    else if (missing.value.length) itemError.value = `Bukti nota wajib diisi untuk setiap item. Belum ada bukti: ${missing.value.map(n => props.details[n].item).join(', ')}.`;
    if (ketError.value || itemError.value) return;
    return confirmation.form(form, 'post', `/expense-report/kasbon/${props.kasbon.id}`, { title: props.report ? 'Simpan revisi Expense Report?' : 'Simpan Laporan Expense?',
        text: `Total realisasi ${money(totalReal.value)} (${selTag.value.text}). Laporan dikirim untuk approval Finance.`, confirmLabel: 'Ya, simpan' }, { forceFormData: true });
}
const back = appUrl(`/expense-report/program/${props.program.id}`);
</script>
<template>
    <Head title="Expense Report" /><AppLayout title="Expense Report" full-width>
        <PageHead title="Expense Report" :description="`${report ? 'Revisi' : 'Tambah'} laporan realisasi kasbon ${kasbon.nomor}.`" />
        <div v-if="report?.alasan_tolak" class="notice er-rev" role="status"><span><b>Ditolak Finance.</b> Catatan: {{ report.alasan_tolak }}. Perbaiki laporan lalu simpan ulang untuk masuk approval dari awal.</span></div>
        <form novalidate @submit.prevent="submit">
            <section class="card er-card">
                <div class="er-card-h"><b>Program: {{ program.nomor }}</b><Link class="btn btn-ghost" :href="back">← Kembali ke Kategori Program</Link></div>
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
                    <label>No. Expense<input class="input" :value="report ? report.nomor : 'Otomatis saat disimpan'" readonly /></label>
                    <label>Tanggal<input class="input" :value="tgl(today)" readonly /></label>
                    <div class="er-field"><span>No. Kasbon</span><div class="er-static"><span class="er-tag">{{ kasbon.nomor }}</span> <span class="tag">{{ kategori }}</span></div></div>
                    <label class="span3"><span>Keterangan Laporan <span class="req">*</span></span><textarea v-model="form.keterangan" class="input" rows="2" maxlength="2000" placeholder="Tuliskan keterangan laporan expense…" :aria-invalid="!!ketError" @input="ketError = ''" />
                        <span v-if="ketError" class="error" role="alert">{{ ketError }}</span></label>
                </div>
            </section>

            <div class="er-sum" aria-label="Ringkasan selisih">
                <div><small>Total Kasbon Awal</small><div class="er-big">{{ money(totalKasbon) }}</div><div class="muted">Kasbon yang telah dicairkan</div></div>
                <div><small>Total Realisasi Aktual</small><div class="er-big">{{ money(totalReal) }}</div><div class="muted">Rincian pengeluaran yang dilaporkan</div></div>
                <div aria-live="polite"><small>Status Selisih <span class="er-sel" :class="selTag.cls">{{ selTag.text }}</span></small><div class="er-big">{{ money(Math.abs(diff)) }}</div><div class="muted">{{ selNote }}</div></div>
            </div>

            <section class="card er-card">
                <div class="er-card-h"><b>Rincian Item Realisasi: {{ kategori }}</b><span class="muted">Isi Qty dan Nominal pada kolom Realisasi Aktual</span></div>
                <div class="table-wrap"><table class="er-in">
                    <thead><tr><th rowspan="2">No.</th><th rowspan="2">Nama Item</th><th colspan="3" class="grp">Kasbon (Pagu Awal)</th><th colspan="3" class="grp">Expense Report (Realisasi Aktual)</th><th rowspan="2">Bukti Nota <span class="req">*</span></th><th rowspan="2">Keterangan</th></tr>
                        <tr><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="(d, n) in details" :key="d.id" :class="{ 'er-miss': tried && line(n) > 0 && !hasNota(n) }">
                            <td>{{ n + 1 }}</td><td>{{ d.item }}</td><td class="money">{{ Number(d.qty_kasbon).toLocaleString('id-ID') }}</td><td class="money">{{ money(d.harga_kasbon) }}</td><td class="money">{{ money(d.total_kasbon) }}</td>
                            <td class="money"><input v-model="form.items[n].qty" class="input sm er-qty" type="number" min="0" max="99999999.99" step="0.5" :aria-label="`Qty realisasi ${d.item}`" required /></td>
                            <td class="money"><MoneyInput v-model="form.items[n].harga" class="er-nom" :aria-label="`Nominal realisasi ${d.item}`" required /></td>
                            <td class="money"><b>{{ money(line(n)) }}</b></td>
                            <td><label class="btn btn-outline sm er-upload">{{ hasNota(n) ? 'Tambah Nota' : 'Unggah Nota' }}<input class="sr-only" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" :aria-label="`Bukti nota ${d.item}`" @change="pick(d.id, $event)" /></label>
                                <div v-if="notaText(n)" class="hint">{{ notaText(n) }}</div><FileLink v-for="f in (form.bukti[d.id] ? [] : d.nota)" :key="f.id" :href="`/documents/expense_report/${f.id}`" :name="f.nama_file" />
                                <button v-if="form.bukti[d.id]" type="button" class="btn btn-ghost sm" @click="delete form.bukti[d.id]">Batal pilihan</button>
                                <span v-if="form.bukti[d.id] && d.nota.length" class="hint">Unggahan baru menggantikan nota lama.</span>
                                <span class="hint">JPG, PNG, PDF (maks. 2 MB)</span></td>
                            <td><textarea v-model="form.items[n].keterangan" class="input sm er-ket" rows="2" maxlength="300" placeholder="Catatan pengeluaran…" :aria-label="`Keterangan ${d.item}`" /></td>
                        </tr>
                    </tbody>
                    <tfoot><tr><td colspan="4" class="money">Total Pagu Kasbon</td><td class="money"><b>{{ money(totalKasbon) }}</b></td><td colspan="2" class="money">Total Realisasi Expense</td><td class="money"><b>{{ money(totalReal) }}</b></td><td class="money">Selisih Netto</td><td class="money"><b>{{ money(diff) }}</b></td></tr></tfoot>
                </table></div>
                <p v-if="itemError" class="error er-pad" role="alert">{{ itemError }}</p>
                <div class="er-two er-pad er-foot">
                    <div class="er-rule"><b>Ketentuan Penyelesaian Selisih Kasbon</b><br>Jika timbul <b>Kelebihan Kasbon</b>, laporan dicatat sebagai piutang. Setelah laporan disetujui Finance, pemohon mengembalikan sisa uang lewat tab <i>Pengembalian Kasbon</i> dan Finance memverifikasi bukti transfernya.<br>Jika timbul <b>Kekurangan Kasbon (Reimburse)</b>, kekurangan dibayar perusahaan ke pemohon setelah laporan disetujui Finance (tab <i>Lebih Expense</i>).</div>
                    <label>Keterangan Kurang Bayar / Alasan Selisih<textarea v-model="form.alasan_selisih" class="input" rows="4" maxlength="2000" placeholder="Opsional: tuliskan penjelasan bila pengeluaran berbeda dari kasbon" /></label>
                </div>
            </section>

            <section class="card er-card">
                <div class="er-card-h"><b>Preview Jurnal Akuntansi Expense</b><span class="badge st-draft">Preview: jurnal terbentuk setelah approval Finance</span></div>
                <div class="er-pad er-foot">
                    <div class="table-wrap"><table class="er-jt"><thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th><th class="money">Debit</th><th class="money">Kredit</th></tr></thead>
                        <tbody><tr v-for="(j, n) in journal" :key="n" :class="j.cls ? `er-j-${j.cls}` : ''"><td class="nowrap">{{ tgl(today) }}</td><td class="code">{{ j.coa }}</td><td>{{ coa.company }}</td><td>{{ j.akun }}</td><td>{{ j.desc }}</td><td class="money">{{ money(j.d) }}</td><td class="money">{{ money(j.k) }}</td></tr></tbody>
                        <tfoot><tr><td colspan="5"><b>Total Balancing Jurnal</b></td><td class="money"><b>{{ money(jSum('d')) }}</b></td><td class="money"><b>{{ money(jSum('k')) }}</b></td></tr></tfoot>
                    </table></div>
                    <p class="hint">Akun biaya mengikuti COA di Master Rate.</p>
                </div>
            </section>

            <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
            <div class="form-actions er-actions"><Link class="btn btn-ghost" :href="back">← Kembali ke Kategori Program</Link><button type="submit" class="btn btn-primary primary" :disabled="form.processing || confirming">Simpan Laporan Expense</button></div>
        </form>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css 1664-1739: .er-card-h, .er-info, .er-sum, .er-big, .er-sel, .er-two, .er-rule, .er-in, .er-jt, .er-tag. */
.er-card { padding: 0; margin-bottom: 20px; overflow: hidden; }
.er-card-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 16px 10px; }
.er-pad { padding-left: 16px; padding-right: 16px; }
.er-foot { padding-bottom: 14px; }
.er-info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; padding: 4px 16px 14px; }
.er-info > div { display: flex; flex-direction: column; gap: 2px; font-size: 13.5px; }
.er-info > div span { font-size: 12px; color: var(--ink-50); }
.er-info .wide { grid-column: 1 / -1; }
.er-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px 16px; padding-bottom: 16px; }
.er-grid3 label, .er-field, .er-two label { display: grid; gap: 6px; font-size: 13px; font-weight: 600; align-content: start; }
.er-grid3 .span3 { grid-column: 1 / -1; }
.er-static { min-height: 38px; display: flex; align-items: center; gap: 6px; font-weight: 400; }
.er-tag { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.er-sum { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 0 0 16px; }
.er-sum > div { background: #fff; border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; }
.er-sum small { color: var(--ink-50); font-size: 12px; }
.er-big { font-size: 22px; font-weight: 700; margin: 4px 0 2px; font-variant-numeric: tabular-nums; }
.er-sel { display: inline-block; border-radius: 6px; padding: 2px 8px; font-size: 12px; font-weight: 700; white-space: nowrap; margin-left: 4px; }
.er-sel.kas { background: #E3F1E8; color: #1D6B3A; }
.er-sel.exp { background: var(--orange-50); color: #7A3E00; }
.er-sel.bal { background: var(--navy-50); color: var(--navy); }
.er-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-top: 12px; }
.er-rule { background: var(--navy-50); border-radius: 8px; padding: 10px 12px; font-size: 13px; line-height: 1.55; }
.er-card .table-wrap { border-radius: 0; }
.er-in th.grp { text-align: center; border-bottom: 1px solid var(--line); }
.er-in th, .er-in td { padding-left: 8px; padding-right: 8px; }
.er-in td { vertical-align: top; }
.er-in tr.er-miss td { background: var(--orange-50); }
.er-in .er-qty { width: 72px; min-width: 0; text-align: right; }
.er-in :deep(.er-nom), .er-in :deep(.money-input) { width: 124px; min-width: 0; }
.er-in .er-ket { width: 150px; min-width: 0; }
.er-upload { position: relative; cursor: pointer; white-space: nowrap; display: inline-flex; width: auto; }
.er-upload input[type="file"] { position: absolute; width: 1px; height: 1px; min-height: 0; opacity: 0; }
.er-upload:focus-within { outline: 2px solid var(--orange); outline-offset: 2px; }
.er-in .hint { display: block; margin: 4px 0 0; font-size: 12px; }
.er-in tfoot td, .er-jt tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); }
.er-jt .er-j-g td { background: #EEF7F1; }
.er-jt .er-j-r td { background: var(--orange-50); }
.money, .nowrap { white-space: nowrap; }
.er-rev { margin-bottom: 16px; }
.er-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: flex-end; }
.er-grid3 textarea { width: 100%; resize: vertical; }
@media (max-width: 760px) { .er-info, .er-sum, .er-two, .er-grid3 { grid-template-columns: 1fr; } }
</style>
