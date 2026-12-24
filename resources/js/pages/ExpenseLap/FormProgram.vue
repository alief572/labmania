<script setup lang="ts">
// Expense Report kasbon Pengajuan Biaya yang dibuka dari Input Expense (ESP-FR-32): tampilan sama dengan form Kasbon PR, aturan simpan dan approval tetap ER.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import { alokasiPph, barisPajak, type PajakAkun, type PphJenis } from '../../composables/expensePajak';
import PageHead from '../../components/PageHead.vue';
import ExpenseTabel, { lineTotal, num, type ExpenseLine } from '../../components/ExpenseTabel.vue';
import ExpenseRingkasan from '../../components/ExpenseRingkasan.vue';
import JurnalPreview, { type JurnalRow } from '../../components/JurnalPreview.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Detail = { id: number; item: string; qty_kasbon: string; harga_kasbon: string; total_kasbon: string; qty: string; harga: string; keterangan: string; tanggal: string | null; kena_pph: boolean | null; coa: string; akun: string; nota: { id: number; nama_file: string }[] };
type Coa = { coa: string; akun: string };
const props = defineProps<{ program: { nomor: string; judul: string }; kasbon: { id: number; nomor: string; tipe_biaya: string; deskripsi: string; bank: string | null; no_rekening: string | null; nama_rekening: string | null };
    details: Detail[]; today: string; pajakSiap: boolean; akunPajak: PajakAkun;
    report: { nomor: string; keterangan: string; alasan_selisih: string | null; alasan_tolak: string | null; ppn?: string; pph?: string; pph_jenis?: PphJenis; bank?: string | null; no_rekening?: string | null; nama_rekening?: string | null } | null;
    coa: Record<'piutang_kasbon' | 'uang_muka_kasbon' | 'hutang_reimburse', Coa> & { company: string } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const kategori = props.kasbon.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost';
const bulat = (v: string | number | null | undefined) => (Number(v) ? String(Math.round(Number(v))) : '');
const form = useForm<Record<string, any>>({ asal: 'expense', keterangan: props.report?.keterangan ?? props.kasbon.deskripsi ?? '', alasan_selisih: props.report?.alasan_selisih ?? '',
    bank: props.report?.bank ?? props.kasbon.bank ?? '', no_rekening: props.report?.no_rekening ?? props.kasbon.no_rekening ?? '', nama_rekening: props.report?.nama_rekening ?? props.kasbon.nama_rekening ?? '',
    ppn: bulat(props.report?.ppn), pph: bulat(props.report?.pph), pph_jenis: (props.report?.pph_jenis ?? '23') as PphJenis, items: [] as Record<string, unknown>[], bukti: {} as Record<number, File[]> });
const lines = reactive<ExpenseLine[]>(props.details.map(d => ({ key: d.id, tanggal: d.tanggal ?? props.today, deskripsi: d.item, spesifikasi: '', qty: String(Number(d.qty)), harga: String(Math.round(Number(d.harga))),
    coa: d.coa, coaLabel: `${d.coa} - ${d.akun}`, keterangan: d.keterangan ?? '', keep: d.nota.map(f => ({ id: f.id, name: f.nama_file, href: `/documents/expense_report/${f.id}` })), files: [],
    id_kasbon_detail: d.id, kasbon_qty: d.qty_kasbon, kasbon_harga: d.harga_kasbon, kena_pph: d.kena_pph ?? props.details.length === 1 })));

// Total dan selisih dihitung ulang di server; angka di sini hanya tampilan.
const totalKasbon = computed(() => props.details.reduce((s, d) => s + Math.round(Number(d.total_kasbon)), 0));
const total = computed(() => lines.reduce((s, l) => s + Math.round(lineTotal(l)), 0));
const diff = computed(() => totalKasbon.value - total.value - num(form.ppn));
const tanpaKena = computed(() => num(form.pph) > 0 && !lines.some(l => l.kena_pph && lineTotal(l) > 0));

// Sama dengan ExpenseReports::journal.
const journal = computed<JurnalRow[]>(() => {
    if (!(total.value > 0)) return [];
    const c = props.coa, d = diff.value, nomor = props.kasbon.nomor, pph = num(form.pph);
    const pajak = barisPajak(props.akunPajak, num(form.ppn), pph, form.pph_jenis);
    const bagi = alokasiPph(lines.map(l => Math.round(lineTotal(l))), lines.map(l => l.kena_pph), pph);
    // Satu baris debit per akun, seperti di server.
    const biaya = new Map<string, { coa: string; akun: string; items: string[]; d: number }>();
    lines.forEach((l, i) => {
        const amount = Math.round(lineTotal(l)) + Math.round(bagi[i] ?? 0);
        if (!(amount > 0)) return;
        const g = biaya.get(l.coa) ?? { coa: l.coa, akun: props.details[i].akun, items: [], d: 0 };
        g.items.push(l.deskripsi);
        g.d += amount;
        biaya.set(l.coa, g);
    });
    const out: JurnalRow[] = [...biaya.values()].map(g => ({ coa: g.coa, akun: g.akun, desc: `${g.items.join(', ')} (${nomor})`, d: g.d, k: 0 }));
    if (pajak.ppn) out.push(pajak.ppn);
    if (pajak.pph) out.push(pajak.pph);
    if (d > 0) out.push({ ...c.piutang_kasbon, desc: 'Piutang kelebihan kasbon (menunggu pengembalian)', d, k: 0, tone: 'good' });
    out.push({ ...c.uang_muka_kasbon, desc: `Penutupan uang muka ${nomor}`, d: 0, k: totalKasbon.value });
    if (d < 0) out.push({ ...c.hutang_reimburse, desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -d, tone: 'warn' });
    return out;
});
const hint = computed(() => `${tanpaKena.value ? 'PPh diisi, tetapi belum ada item yang dicentang Kena PPh. ' : ''}Jurnal terbentuk setelah approval Finance. Akun biaya mengikuti COA di Master Rate.`);

const error = ref('');
function save() {
    error.value = '';
    const missing = lines.filter(l => lineTotal(l) > 0 && !l.files.length && !l.keep.length);
    const besar = lines.flatMap(l => l.files).find(f => f.size > 2 * 1024 * 1024);
    if (!form.keterangan.trim()) error.value = 'Informasi tidak boleh kosong.';
    else if (!(total.value > 0)) error.value = 'Total realisasi harus lebih dari 0.';
    else if (besar) error.value = `${besar.name} lebih dari 2 MB.`;
    else if (missing.length) error.value = `Bukti nota wajib diisi untuk setiap item. Belum ada bukti: ${missing.map(l => l.deskripsi).join(', ')}.`;
    else if (num(form.pph) > total.value) error.value = 'PPh tidak boleh lebih besar dari total realisasi.';
    else if (tanpaKena.value) error.value = 'PPh diisi, tetapi belum ada item yang dicentang Kena PPh.';
    if (error.value) return;
    form.items = lines.map(l => ({ id: l.id_kasbon_detail, tanggal: l.tanggal, qty: String(num(l.qty)), harga: String(Math.round(num(l.harga))), keterangan: l.keterangan, kena_pph: l.kena_pph ? 1 : 0 }));
    form.bukti = Object.fromEntries(lines.filter(l => l.files.length).map(l => [l.id_kasbon_detail, l.files]));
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
                <label class="fld"><span>Total Kasbon</span><input :value="rupiah(totalKasbon)" readonly class="fp-ro" /></label>
                <label class="fld"><span>Program</span><input :value="`${program.nomor} · ${program.judul}`" readonly /></label>
                <label class="fld"><span>Kategori</span><input :value="kategori" readonly /></label>
                <label class="fld fp-full"><span>Informasi <i aria-hidden="true">*</i></span><input v-model="form.keterangan" maxlength="2000" required placeholder="Informasi / keperluan" /></label>
            </div>
            <template v-if="pajakSiap">
                <h3 class="fp-h">Transfer ke</h3>
                <div class="fp-grid fp-bank">
                    <label class="fld"><span>Bank</span><input v-model="form.bank" maxlength="100" placeholder="Bank" /></label>
                    <label class="fld"><span>Nomor Rekening</span><input v-model="form.no_rekening" maxlength="50" placeholder="Nomor Rekening" /></label>
                    <label class="fld"><span>Nama Rekening</span><input v-model="form.nama_rekening" maxlength="100" placeholder="Nama Pemilik Rekening" /></label>
                </div>
            </template>

            <h3 class="fp-h">Detail Realisasi</h3>
            <ExpenseTabel :lines="lines" terkunci program wajib-bukti :max-files="10" :harga-desimal="0" :pajak="pajakSiap" />
            <ExpenseRingkasan v-model:ppn="form.ppn" v-model:pph="form.pph" v-model:jenis="form.pph_jenis" :total-kasbon="totalKasbon" :total="total" :pajak="pajakSiap" :desimal="0" />
            <p class="fp-note">Item mengikuti kasbon. Isi 0 pada Qty bila item tidak jadi dibeli. Bukti JPG, PNG, atau PDF, maksimal 2 MB per file; unggahan baru menggantikan nota lama.</p>
            <label v-if="diff !== 0" class="fld fp-sel"><span>Keterangan selisih (opsional)</span><textarea v-model="form.alasan_selisih" rows="2" maxlength="2000" placeholder="Jelaskan selisih kasbon dan expense" /></label>

            <h3 class="fp-h">Preview Jurnal Expense dan Pertanggungjawaban Kasbon</h3>
            <JurnalPreview :rows="journal" :company="coa.company" :date="today" :hint="hint" />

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
.fp-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.fp-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.fp-ro { text-align: right; font-weight: 700; }
.fp-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.fp-note { margin: 10px 0 0; font-size: 12px; color: var(--ink-70); }
.fp-sel { margin-top: 12px; }
.fp-err { margin: 12px 0 0; }
.fp-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .fp-grid, .fp-bank { grid-template-columns: 1fr; } }
</style>
