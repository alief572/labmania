<script setup lang="ts">
// Form Direct Expense dan Expense Report dari Kasbon PR (RE expense form / form_report): No Dokumen, Tanggal, Informasi, Transfer ke, lalu baris realisasi
// (lihat ExpenseTabel). Expense Report Kasbon PR terkunci pada item kasbon (ESP-FR-28). Total, total kasbon, dan selisih selalu dihitung ulang server; di sini hanya pratinjau. Dipakai untuk tambah dan edit/revisi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ExpenseTabel, { fmt, lineTotal, num, type ExpenseLine, type Proof } from '../../components/ExpenseTabel.vue';
import JurnalPreview, { type JurnalRow } from '../../components/JurnalPreview.vue';
import ExpenseRingkasan from '../../components/ExpenseRingkasan.vue';
import { alokasiPph, barisPajak, type PajakAkun, type PphJenis } from '../../composables/expensePajak';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type KasbonLine = { id_kasbon_detail: number; deskripsi: string; spesifikasi: string | null; qty: string; harga: string; coa: string; nm_coa: string };
type Kasbon = { id: number; no_doc: string; no_pr: string; keperluan: string; nominal: string; tgl_doc: string; bank: string; no_rekening: string; nama_rekening: string; coa: string; nm_coa: string; terkunci: boolean; lines: KasbonLine[] };
type Expense = { id: number; no_doc: string; jenis: string; id_kasbon: number | null; no_kasbon: string | null; tgl_doc: string; informasi: string; bank: string | null; no_rekening: string | null; nama_rekening: string | null;
    total_kasbon: string; keterangan_selisih: string | null; phase: string; ppn: string; pph: string; pph_jenis: PphJenis; tolak_alasan: string | null;
    lines: { tanggal: string; deskripsi: string; spesifikasi: string | null; qty: string; harga: string; coa: string; nm_coa: string; keterangan: string | null; bukti: Proof[];
        id_kasbon_detail: number | null; kasbon_qty: string | null; kasbon_harga: string | null; kena_pph: boolean }[] };
const props = defineProps<{ expense: Expense | null; jenis: 'direct' | 'kasbon'; kasbon: Kasbon | null; today: string; maxLines: number; maxFiles: number; jurnal: { company: string; hutang: string; pajak: PajakAkun }; pajakSiap: boolean }>();
const edit = !!props.expense;
const isKasbon = props.jenis === 'kasbon';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm<Record<string, any>>({ jenis: props.jenis, id_kasbon: props.expense?.id_kasbon ?? 0, tgl_doc: props.expense?.tgl_doc?.slice(0, 10) ?? props.today, informasi: props.expense?.informasi ?? '',
    bank: props.expense?.bank ?? '', no_rekening: props.expense?.no_rekening ?? '', nama_rekening: props.expense?.nama_rekening ?? '', keterangan_selisih: props.expense?.keterangan_selisih ?? '',
    ppn: Number(props.expense?.ppn) ? props.expense!.ppn : '', pph: Number(props.expense?.pph) ? props.expense!.pph : '', pph_jenis: (props.expense?.pph_jenis ?? '23') as PphJenis,
    lines: [] as Record<string, unknown>[], bukti: {} as Record<number, File[]> });

// Dokumen lama (baris tanpa item kasbon) tetap memakai baris bebas, sama dengan server.
const terkunci = isKasbon && !!props.kasbon?.terkunci && props.kasbon.lines.length > 0 && (props.expense ? props.expense.lines.every(l => l.id_kasbon_detail) : true);
let seq = 0;
const blank = (): ExpenseLine => ({ key: ++seq, tanggal: props.today, deskripsi: '', spesifikasi: '', qty: '1', harga: '', coa: '', coaLabel: '', keterangan: '', keep: [], files: [], id_kasbon_detail: null, kasbon_qty: null, kasbon_harga: null, kena_pph: false });
// Item kasbon menjadi baris laporan; saat revisi, isian lama dipasang ke item yang sama dan COA mengikuti server.
const dariKasbon = (k: KasbonLine): ExpenseLine => {
    const lama = props.expense?.lines.find(l => l.id_kasbon_detail === k.id_kasbon_detail);
    return { ...blank(), tanggal: lama?.tanggal ?? props.today, deskripsi: k.deskripsi, spesifikasi: k.spesifikasi ?? '', qty: lama?.qty ?? k.qty, harga: lama?.harga ?? k.harga, coa: k.coa, coaLabel: `${k.coa} - ${k.nm_coa}`,
        keterangan: lama?.keterangan ?? '', keep: [...(lama?.bukti ?? [])], kena_pph: lama?.kena_pph ?? false, id_kasbon_detail: k.id_kasbon_detail, kasbon_qty: k.qty, kasbon_harga: k.harga };
};
const dariDokumen = (): ExpenseLine[] => props.expense!.lines.map(l => ({ ...blank(), tanggal: l.tanggal, deskripsi: l.deskripsi, spesifikasi: l.spesifikasi ?? '', qty: l.qty, harga: l.harga, coa: l.coa, coaLabel: `${l.coa} - ${l.nm_coa}`,
    keterangan: l.keterangan ?? '', keep: [...l.bukti], kena_pph: l.kena_pph }));
const lines = reactive<ExpenseLine[]>(terkunci ? props.kasbon!.lines.map(dariKasbon) : props.expense ? dariDokumen()
    : props.kasbon?.lines.length ? props.kasbon.lines.map(k => ({ ...blank(), deskripsi: k.deskripsi, spesifikasi: k.spesifikasi ?? '', qty: k.qty, harga: k.harga })) : [blank()]);
const kasbon = ref<Kasbon | null>(props.kasbon);
if (!edit && lines.length === 1) lines[0].kena_pph = true; // satu item: Kena PPh langsung tercentang, sama dengan Sendigs
const error = ref('');

const total = computed(() => lines.reduce((s, l) => s + lineTotal(l), 0));
const totalKasbon = computed(() => (isKasbon ? num(kasbon.value?.nominal ?? props.expense?.total_kasbon) : 0));
const dibayar = computed(() => Math.round((total.value + num(form.ppn)) * 100) / 100);
const selisih = computed(() => Math.round((totalKasbon.value - dibayar.value) * 100) / 100);
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['jenis', 'id_kasbon', 'lines', 'nomor', 'id'].map(k => err(k)).filter(Boolean));

// Expense Report dibuka dari modal pilih kasbon: rekening dan informasi terisi dari kasbon.
if (!edit && props.kasbon) {
    form.id_kasbon = props.kasbon.id; form.bank = props.kasbon.bank; form.no_rekening = props.kasbon.no_rekening; form.nama_rekening = props.kasbon.nama_rekening; form.informasi = props.kasbon.keperluan;
}
const addLine = () => { if (lines.length < props.maxLines) lines.push(blank()); };
const removeLine = (i: number) => { if (lines.length > 1) lines.splice(i, 1); };

// Preview jurnal (ESP-FR-18 – ESP-FR-20): baris sama dengan yang dibentuk ExpenseLap::journal saat approval Management.
const journal = computed<JurnalRow[]>(() => {
    if (!(total.value > 0)) return [];
    const bagi = alokasiPph(lines.map(lineTotal), lines.map(l => l.kena_pph), num(form.pph));
    const rows: JurnalRow[] = lines.map((l, i) => ({ coa: l.coa || '-', akun: l.coa ? l.coaLabel.replace(`${l.coa} - `, '') : 'COA belum dipilih',
        desc: l.deskripsi.trim() || 'Deskripsi belum diisi', d: lineTotal(l) + bagi[i], k: 0 })).filter(r => r.d > 0);
    const pajak = barisPajak(props.jurnal.pajak, num(form.ppn), num(form.pph), form.pph_jenis);
    if (pajak.ppn) rows.push(pajak.ppn);
    // Direct Expense hanya satu kolom nominal, jadi PPh yang dipotong tampil negatif.
    if (!isKasbon) return pajak.pph ? [...rows, { ...pajak.pph, d: -pajak.pph.k, k: 0 }] : rows;
    if (pajak.pph) rows.push(pajak.pph);
    const used = Math.min(totalKasbon.value, dibayar.value), nomor = kasbon.value?.no_doc ?? '';
    rows.push({ coa: kasbon.value?.coa || '-', akun: kasbon.value?.coa ? kasbon.value.nm_coa : 'COA kasbon belum diisi', desc: `Pelunasan kasbon ${nomor}`, d: 0, k: used });
    if (selisih.value < 0) rows.push({ coa: props.jurnal.hutang, akun: 'Hutang Reimburse', desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -selisih.value, tone: 'warn' });
    return rows;
});
const tanpaKena = computed(() => num(form.pph) > 0 && !lines.some(l => l.kena_pph && lineTotal(l) > 0));
const journalHint = computed(() => {
    const awas = tanpaKena.value ? 'PPh diisi, tetapi belum ada item yang dicentang Kena PPh.' : '';
    if (!isKasbon) return [awas, 'Alokasi mengikuti COA tiap baris.'].filter(Boolean).join(' ');
    const parts = awas ? [awas] : [];
    if (!kasbon.value?.coa) parts.push('Finance harus mengisi COA kasbon sebelum laporan ini dapat disetujui Management.');
    if (selisih.value > 0) parts.push(`Sisa kasbon ${rupiah(selisih.value)} tetap tercatat di akun kasbon sampai dikembalikan.`);
    return [...parts, 'Tanggal jurnal final mengikuti tanggal approval Management.'].join(' ');
});

// Urutan dan pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (isKasbon && !form.id_kasbon) return 'No. Kasbon wajib dipilih terlebih dahulu.';
    if (!form.tgl_doc) return 'Tanggal wajib diisi dengan tanggal yang valid.';
    if (!form.informasi.trim()) return 'Informasi tidak boleh kosong.';
    for (const [i, l] of lines.entries()) {
        const n = i + 1;
        if (!l.tanggal) return `Baris ${n}: tanggal wajib diisi dengan tanggal yang valid.`;
        if (!l.deskripsi.trim()) return `Baris ${n}: deskripsi wajib diisi (maksimal 500 karakter).`;
        if (!terkunci && num(l.qty) <= 0) return `Baris ${n}: qty harus angka lebih besar dari 0 (maksimal 13 digit, 2 desimal).`;
        if (!terkunci && num(l.harga) <= 0) return `Baris ${n}: harga harus angka lebih besar dari 0 (maksimal 13 digit, 2 desimal).`;
        if (!l.coa) return `Baris ${n}: COA wajib dipilih.`;
        if (isKasbon && lineTotal(l) > 0 && l.keep.length + l.files.length === 0) return `Baris ${n}: bukti wajib dilampirkan pada Expense Report.`;
    }
    if (!(total.value > 0)) return 'Total realisasi harus lebih dari 0.';
    if (num(form.pph) > total.value) return 'PPh tidak boleh lebih besar dari total realisasi.';
    if (tanpaKena.value) return 'PPh diisi, tetapi belum ada item yang dicentang Kena PPh.';
    if (isKasbon && selisih.value !== 0 && !form.keterangan_selisih.trim()) return selisih.value > 0 ? 'Keterangan wajib diisi karena ada kelebihan kasbon yang harus dikembalikan.' : 'Keterangan wajib diisi karena expense melebihi kasbon.';
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.lines = lines.map(l => ({ id_kasbon_detail: l.id_kasbon_detail, kena_pph: l.kena_pph ? 1 : 0, tanggal: l.tanggal, deskripsi: l.deskripsi, spesifikasi: l.spesifikasi, qty: l.qty, harga: l.harga, coa: l.coa, keterangan: l.keterangan, keep: l.keep.map(p => p.id) }));
    form.bukti = Object.fromEntries(lines.map((l, i) => [i, l.files]).filter(([, f]) => (f as File[]).length));
    if (!isKasbon || selisih.value === 0) form.keterangan_selisih = '';
    return confirmation.form(form, 'post', edit ? `/expense/${props.expense!.id}` : '/expense', { title: edit ? 'Simpan perubahan expense?' : 'Ajukan expense?',
        text: edit && props.expense!.phase !== 'menunggu_finance' ? 'Dokumen akan kembali menunggu approval Finance dari awal.' : 'Dokumen akan menunggu approval Finance, lalu Management.', confirmLabel: edit ? 'Ya, simpan' : 'Ya, ajukan' },
    { forceFormData: true, preserveScroll: true });
}
const heading = computed(() => `${edit ? 'Edit' : 'Tambah'} ${isKasbon ? 'Expense Report' : 'Expense'}${edit ? ` ${props.expense!.no_doc}` : ''}`);
</script>

<template>
    <Head :title="heading" /><AppLayout title="Input Expense" full-width>
        <PageHead :title="heading"><Link class="btn btn-outline" :href="appUrl('/expense')">Batal</Link></PageHead>
        <p v-if="expense && expense.phase.startsWith('ditolak') && expense.tolak_alasan" class="el-reject" role="alert"><b>Alasan Penolakan!</b> {{ expense.tolak_alasan }}</p>
        <form class="batch-card el-form" @submit.prevent="save">
            <div class="el-grid">
                <label class="fld"><span>No Dokumen</span><input :value="expense?.no_doc ?? ''" readonly placeholder="Automatic" aria-readonly="true" /></label>
                <label class="fld"><span>Tanggal <i aria-hidden="true">*</i></span><input v-model="form.tgl_doc" type="date" required :aria-invalid="!!err('tgl_doc')" /><small v-if="err('tgl_doc')" class="error">{{ err('tgl_doc') }}</small></label>
                <label v-if="isKasbon" class="fld"><span>No. Kasbon</span><input :value="kasbon?.no_doc ?? expense?.no_kasbon ?? ''" readonly aria-readonly="true" /></label>
                <label v-if="isKasbon" class="fld"><span>Total Kasbon</span><input :value="fmt(totalKasbon)" readonly aria-readonly="true" class="el-ro" /></label>
                <label class="fld el-full"><span>Informasi <i aria-hidden="true">*</i></span><input v-model="form.informasi" maxlength="250" required placeholder="Informasi / keperluan" :aria-invalid="!!err('informasi')" /><small v-if="err('informasi')" class="error">{{ err('informasi') }}</small></label>
            </div>

            <h3 class="el-h">Transfer ke</h3>
            <div class="el-grid el-bank">
                <label class="fld"><span>Bank</span><input v-model="form.bank" maxlength="100" placeholder="Bank" /></label>
                <label class="fld"><span>Nomor Rekening</span><input v-model="form.no_rekening" maxlength="50" placeholder="Nomor Rekening" /></label>
                <label class="fld"><span>Nama Rekening</span><input v-model="form.nama_rekening" maxlength="100" placeholder="Nama Pemilik Rekening" /></label>
            </div>

            <h3 class="el-h">Detail Realisasi</h3>
            <ExpenseTabel :lines="lines" :terkunci="terkunci" :wajib-bukti="isKasbon" :max-files="maxFiles" :pajak="pajakSiap" @remove="removeLine" />
            <div v-if="!terkunci" class="el-addrow"><button type="button" class="btn btn-outline" :disabled="lines.length >= maxLines" @click="addLine">+ Tambah Baris</button><small class="hint">Maksimal {{ maxLines }} baris, {{ maxFiles }} bukti per baris.</small></div>
            <ExpenseRingkasan v-model:ppn="form.ppn" v-model:pph="form.pph" v-model:jenis="form.pph_jenis" :total-kasbon="isKasbon ? totalKasbon : null" :total="total" :pajak="pajakSiap" :error="err('ppn') || err('pph')" />
            <p v-if="terkunci" class="el-note">Item, akun COA, dan spesifikasi mengikuti PR. Isi 0 pada Qty bila item tidak jadi dibeli. Maksimal {{ maxFiles }} bukti per baris.</p>
            <label v-if="isKasbon && selisih !== 0" class="fld el-sel-note"><span>Keterangan selisih <i aria-hidden="true">*</i></span><textarea v-model="form.keterangan_selisih" rows="2" maxlength="300" placeholder="Jelaskan selisih kasbon dan expense" :aria-invalid="!!err('keterangan_selisih')" /><small v-if="err('keterangan_selisih')" class="error">{{ err('keterangan_selisih') }}</small></label>

            <h3 class="el-h">{{ isKasbon ? 'Preview Jurnal Expense dan Pertanggungjawaban Kasbon' : 'Alokasi Akun Pembebanan (COA)' }}</h3>
            <JurnalPreview :rows="journal" :company="jurnal.company" :date="form.tgl_doc" :single="!isKasbon" :hint="journalHint" />

            <p v-if="error" class="error el-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error el-pad" role="alert">{{ m }}</p>
            <div class="el-foot"><Link class="btn btn-outline" :href="appUrl('/expense')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.el-form { padding: 16px; }
.el-reject { margin: 0 0 12px; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.el-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.el-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.el-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld select, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.el-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.hint { font-weight: 400; color: var(--ink-70); }
.el-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.el-addrow { display: flex; align-items: center; gap: 12px; margin-top: 10px; }
.el-note { margin: 10px 0 0; font-size: 13px; color: var(--ink-70); }
.el-sel-note { margin-top: 12px; }
.el-pad { margin: 12px 0 0; }
.el-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .el-grid, .el-bank { grid-template-columns: 1fr; } }
</style>
