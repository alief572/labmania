<script setup lang="ts">
// Expense Report kasbon Pengajuan Biaya yang dibuka dari Input Expense (ESP-FR-05, ESP-FR-16, ESP-FR-17): tampilan form Kasbon PR, aturan simpan dan approval tetap ER.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import MoneyInput from '../../components/MoneyInput.vue';
import JurnalPreview, { type JurnalRow } from '../../components/JurnalPreview.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Detail = { id: number; item: string; qty_kasbon: string; harga_kasbon: string; total_kasbon: string; qty: string; harga: string; keterangan: string; nota: { id: number; nama_file: string }[] };
type Coa = { coa: string; akun: string };
const props = defineProps<{ program: { nomor: string; judul: string }; kasbon: { id: number; nomor: string; tipe_biaya: string; deskripsi: string };
    details: Detail[]; report: { nomor: string; keterangan: string; alasan_selisih: string | null; alasan_tolak: string | null } | null; today: string;
    coa: Record<'biaya_fixed' | 'biaya_variable' | 'piutang_kasbon' | 'uang_muka_kasbon' | 'hutang_reimburse', Coa> & { company: string } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ asal: 'expense', keterangan: props.report?.keterangan ?? props.kasbon.deskripsi ?? '', alasan_selisih: props.report?.alasan_selisih ?? '',
    items: props.details.map(d => ({ id: d.id, qty: String(Number(d.qty)), harga: String(Math.round(Number(d.harga))), keterangan: d.keterangan ?? '' })), bukti: {} as Record<number, File[]> });
const kategori = props.kasbon.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost';
const fmt = (v: string | number) => Number(v).toLocaleString('id-ID');

// Total dan selisih dihitung ulang di server; angka di sini hanya tampilan.
const line = (n: number) => Math.round((Number(form.items[n].qty) || 0) * (Number(form.items[n].harga) || 0));
const totalKasbon = computed(() => props.details.reduce((s, d) => s + Math.round(Number(d.total_kasbon)), 0));
const total = computed(() => form.items.reduce((s, _i, n) => s + line(n), 0));
const diff = computed(() => totalKasbon.value - total.value);

// Sama dengan ExpenseReports::journal.
const journal = computed<JurnalRow[]>(() => {
    if (!(total.value > 0)) return [];
    const c = props.coa, cost = props.kasbon.tipe_biaya === 'fixed' ? c.biaya_fixed : c.biaya_variable, d = diff.value, nomor = props.kasbon.nomor;
    const out: JurnalRow[] = [{ ...cost, desc: `${cost.akun} (${nomor})`, d: total.value, k: 0 }];
    if (d > 0) out.push({ ...c.piutang_kasbon, desc: 'Piutang kelebihan kasbon (menunggu pengembalian)', d, k: 0, tone: 'good' });
    out.push({ ...c.uang_muka_kasbon, desc: `Penutupan uang muka ${nomor}`, d: 0, k: totalKasbon.value });
    if (d < 0) out.push({ ...c.hutang_reimburse, desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -d, tone: 'warn' });
    return out;
});

const picked = (n: number) => form.bukti[props.details[n].id] ?? [];
const hasNota = (n: number) => picked(n).length > 0 || props.details[n].nota.length > 0;
const error = ref('');
const pick = (id: number, e: Event) => {
    const input = e.target as HTMLInputElement, files = Array.from(input.files ?? []);
    const big = files.find(f => f.size > 2 * 1024 * 1024);
    input.value = '';
    error.value = big ? `${big.name} lebih dari 2 MB.` : '';
    if (!big && files.length) form.bukti[id] = [...(form.bukti[id] ?? []), ...files].slice(0, 10);
};
function save() {
    error.value = '';
    const missing = props.details.filter((_d, n) => line(n) > 0 && !hasNota(n));
    if (!form.keterangan.trim()) error.value = 'Informasi tidak boleh kosong.';
    else if (!(total.value > 0)) error.value = 'Total realisasi harus lebih dari 0.';
    else if (missing.length) error.value = `Bukti nota wajib diisi untuk setiap item. Belum ada bukti: ${missing.map(d => d.item).join(', ')}.`;
    if (error.value) return;
    return confirmation.form(form, 'post', `/expense-report/kasbon/${props.kasbon.id}`, { title: props.report ? 'Simpan revisi Expense Report?' : 'Ajukan Expense Report?',
        text: `Total realisasi ${rupiah(total.value)}. Laporan dikirim untuk approval Finance.`, confirmLabel: 'Ya, simpan' }, { forceFormData: true, preserveScroll: true });
}
const heading = `${props.report ? 'Revisi' : 'Tambah'} Expense Report`;
</script>

<template>
    <Head :title="heading" /><AppLayout title="Input Expense" active-url="/expense" full-width>
        <PageHead :title="heading" :description="`Realisasi kasbon ${kasbon.nomor} dari Pengajuan Biaya.`"><Link class="btn btn-outline" :href="appUrl('/expense')">Batal</Link></PageHead>
        <p v-if="report?.alasan_tolak" class="fp-reject" role="alert"><b>Alasan Penolakan!</b> {{ report.alasan_tolak }}</p>
        <form class="batch-card fp" novalidate @submit.prevent="save">
            <div class="fp-grid">
                <label class="fld"><span>No Dokumen</span><input :value="report?.nomor ?? ''" readonly placeholder="Automatic" /></label>
                <label class="fld"><span>Tanggal</span><input :value="today" type="date" readonly /></label>
                <label class="fld"><span>No. Kasbon</span><input :value="kasbon.nomor" readonly /></label>
                <label class="fld"><span>Total Kasbon</span><input :value="fmt(totalKasbon)" readonly class="fp-ro" /></label>
                <label class="fld"><span>Program</span><input :value="`${program.nomor} · ${program.judul}`" readonly /></label>
                <label class="fld"><span>Kategori</span><input :value="kategori" readonly /></label>
                <label class="fld fp-full"><span>Informasi <i aria-hidden="true">*</i></span><input v-model="form.keterangan" maxlength="2000" required placeholder="Informasi / keperluan" /></label>
            </div>

            <h3 class="fp-h">Detail Realisasi</h3>
            <div class="fp-wrap"><table class="fp-table">
                <thead><tr><th class="c">No.</th><th>Deskripsi</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Total</th><th>Bukti *</th><th>Keterangan</th></tr></thead>
                <tbody>
                    <tr v-for="(d, n) in details" :key="d.id">
                        <td class="c">{{ n + 1 }}</td>
                        <td><b>{{ d.item }}</b><small>Kasbon: {{ fmt(d.qty_kasbon) }} x {{ rupiah(d.harga_kasbon) }}</small></td>
                        <td class="r q"><input v-model="form.items[n].qty" type="number" min="0" max="99999999.99" step="0.5" :aria-label="`Qty realisasi ${d.item}`" /></td>
                        <td class="r in"><MoneyInput v-model="form.items[n].harga" :aria-label="`Harga realisasi ${d.item}`" /></td>
                        <td class="r">{{ rupiah(line(n)) }}</td>
                        <td class="bk">
                            <label class="btn btn-outline sm fp-up">{{ hasNota(n) ? 'Ganti Nota' : 'Unggah Nota' }}<input class="sr-only" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" :aria-label="`Bukti nota ${d.item}`" @change="pick(d.id, $event)" /></label>
                            <small v-if="picked(n).length">{{ picked(n).map(f => f.name).join(', ') }} <button type="button" class="fp-x" @click="delete form.bukti[d.id]">Batal pilihan</button></small>
                            <template v-else><FileLink v-for="f in d.nota" :key="f.id" :href="`/documents/expense_report/${f.id}`" :name="f.nama_file" /></template>
                            <small>JPG, PNG, PDF (maks. 2 MB)</small>
                        </td>
                        <td><input v-model="form.items[n].keterangan" maxlength="300" placeholder="Keterangan" :aria-label="`Keterangan ${d.item}`" /></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr><td colspan="4" class="r"><b>Total Expense</b></td><td class="r"><b>{{ rupiah(total) }}</b></td><td colspan="2"></td></tr>
                    <tr><td colspan="4" class="r"><b>Selisih (Kasbon - Expense)</b></td><td class="r"><b>{{ rupiah(diff) }}</b></td><td colspan="2">{{ diff > 0 ? 'Lebih kasbon: harus dikembalikan' : diff < 0 ? 'Expense melebihi kasbon: kurang bayar' : 'Sesuai' }}</td></tr>
                </tfoot>
            </table></div>
            <p class="fp-note">Item mengikuti kasbon. Isi 0 pada Qty bila item tidak jadi dibeli.</p>
            <label v-if="diff !== 0" class="fld fp-sel"><span>Keterangan selisih (opsional)</span><textarea v-model="form.alasan_selisih" rows="2" maxlength="2000" placeholder="Jelaskan selisih kasbon dan expense" /></label>

            <h3 class="fp-h">Preview Jurnal Expense dan Pertanggungjawaban Kasbon</h3>
            <JurnalPreview :rows="journal" :company="coa.company" :date="today" hint="Jurnal terbentuk setelah approval Finance. Nomor COA masih placeholder." />

            <p v-if="error" class="error fp-err" role="alert">{{ error }}</p>
            <p v-for="m in form.errors" :key="m" class="error fp-err" role="alert">{{ m }}</p>
            <div class="fp-foot"><Link class="btn btn-outline" :href="appUrl('/expense')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan Expense Report</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.fp { display: block; width: 100%; justify-items: stretch; padding: 16px; }
.fp-reject { margin: 0 0 12px; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-radius: 6px; color: #7B1C2A; }
.fp-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.fp-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.fp-ro { text-align: right; font-weight: 700; }
.fp-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.fp-wrap { overflow-x: auto; }
.fp-table { width: 100%; min-width: 900px; border-collapse: collapse; }
.fp-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.fp-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.fp-table tfoot td { background: var(--navy-50); }
.fp-table input { margin: 0; width: 100%; }
.fp-table .c { text-align: center; width: 56px; } .fp-table .r { text-align: right; }
.fp-table td.q { width: 90px; } .fp-table td.in { width: 150px; } .fp-table td.bk { width: 200px; }
.fp-table small { display: block; margin-top: 4px; font-size: 11px; color: var(--ink-70); }
.fp-up { position: relative; display: inline-flex; width: auto; cursor: pointer; }
/* Input file tetap bisa difokus keyboard tanpa melebarkan halaman. */
.fp-up input[type="file"] { position: absolute; width: 1px; height: 1px; min-height: 0; opacity: 0; }
.fp-up:focus-within { outline: 2px solid var(--orange); outline-offset: 2px; }
.fp-x { min-height: 28px; margin: 0; padding: 2px 8px; font-size: 11px; }
.fp-note { margin: 10px 0 0; font-size: 12px; color: var(--ink-70); }
.fp-sel { margin-top: 12px; }
.fp-err { margin: 12px 0 0; }
.fp-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .fp-grid { grid-template-columns: 1fr; } }
</style>
