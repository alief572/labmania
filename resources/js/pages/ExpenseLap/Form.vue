<script setup lang="ts">
// Form Direct Expense dan Expense Report dari Kasbon PR (RE expense form / form_report): No Dokumen, Tanggal, Informasi, Transfer ke, lalu baris realisasi
// (Tanggal, Deskripsi, Qty, Harga, COA, Bukti, Keterangan). Total, total kasbon, dan selisih selalu dihitung ulang server; di sini hanya pratinjau. Dipakai untuk tambah dan edit/revisi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import JurnalPreview, { type JurnalRow } from '../../components/JurnalPreview.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Proof = { id: number; name: string; href: string };
type Line = { key: number; tanggal: string; deskripsi: string; qty: string; harga: string; coa: string; coaLabel: string; keterangan: string; keep: Proof[]; files: File[] };
type Kasbon = { id: number; no_doc: string; no_pr: string; keperluan: string; nominal: string; tgl_doc: string; bank: string; no_rekening: string; nama_rekening: string; coa: string; nm_coa: string; lines: { deskripsi: string; qty: string; harga: string }[] };
type Expense = { id: number; no_doc: string; jenis: string; id_kasbon: number | null; no_kasbon: string | null; tgl_doc: string; informasi: string; bank: string | null; no_rekening: string | null; nama_rekening: string | null;
    total_kasbon: string; keterangan_selisih: string | null; phase: string; tolak_alasan: string | null;
    lines: { tanggal: string; deskripsi: string; qty: string; harga: string; coa: string; nm_coa: string; keterangan: string | null; bukti: Proof[] }[] };
const props = defineProps<{ expense: Expense | null; jenis: 'direct' | 'kasbon'; kasbon: Kasbon | null; today: string; maxLines: number; maxFiles: number; jurnal: { company: string; hutang: string } }>();
const edit = !!props.expense;
const isKasbon = props.jenis === 'kasbon';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm<Record<string, any>>({ jenis: props.jenis, id_kasbon: props.expense?.id_kasbon ?? 0, tgl_doc: props.expense?.tgl_doc?.slice(0, 10) ?? props.today, informasi: props.expense?.informasi ?? '',
    bank: props.expense?.bank ?? '', no_rekening: props.expense?.no_rekening ?? '', nama_rekening: props.expense?.nama_rekening ?? '', keterangan_selisih: props.expense?.keterangan_selisih ?? '',
    lines: [] as Record<string, unknown>[], bukti: {} as Record<number, File[]> });

let seq = 0;
const blank = (): Line => ({ key: ++seq, tanggal: props.today, deskripsi: '', qty: '1', harga: '', coa: '', coaLabel: '', keterangan: '', keep: [], files: [] });
const lines = reactive<Line[]>(props.expense ? props.expense.lines.map(l => ({ key: ++seq, tanggal: l.tanggal, deskripsi: l.deskripsi, qty: l.qty, harga: l.harga, coa: l.coa, coaLabel: `${l.coa} - ${l.nm_coa}`,
    keterangan: l.keterangan ?? '', keep: [...l.bukti], files: [] })) : [blank()]);
const kasbon = ref<Kasbon | null>(props.kasbon);
const loadError = ref('');
const error = ref('');

const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const lineTotal = (l: Line) => Math.round(num(l.qty) * num(l.harga) * 100) / 100;
const total = computed(() => lines.reduce((s, l) => s + lineTotal(l), 0));
const totalKasbon = computed(() => (isKasbon ? num(kasbon.value?.nominal ?? props.expense?.total_kasbon) : 0));
const selisih = computed(() => Math.round((totalKasbon.value - total.value) * 100) / 100);
const fmt = (v: string | number) => num(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['jenis', 'id_kasbon', 'lines', 'nomor', 'id'].map(k => err(k)).filter(Boolean));

// Expense Report dibuka dari modal pilih kasbon: baris kasbon menjadi usulan realisasi (qty dan harga boleh diubah, baris boleh ditambah).
if (!edit && props.kasbon) {
    form.id_kasbon = props.kasbon.id; form.bank = props.kasbon.bank; form.no_rekening = props.kasbon.no_rekening; form.nama_rekening = props.kasbon.nama_rekening; form.informasi = props.kasbon.keperluan;
    lines.splice(0, lines.length, ...props.kasbon.lines.map(l => ({ ...blank(), deskripsi: l.deskripsi, qty: l.qty, harga: l.harga })));
}
const addLine = () => { if (lines.length < props.maxLines) lines.push(blank()); };
const removeLine = (i: number) => { if (lines.length > 1) lines.splice(i, 1); };
const pick = (l: Line) => (e: Event) => { const t = e.target as HTMLInputElement; l.files = Array.from(t.files ?? []).slice(0, props.maxFiles - l.keep.length); error.value = ''; };
const dropProof = (l: Line, id: number) => { l.keep = l.keep.filter(p => p.id !== id); };

// Preview jurnal (ESP-FR-18 – ESP-FR-20): baris sama dengan yang dibentuk ExpenseLap::journal saat approval Management.
const journal = computed<JurnalRow[]>(() => {
    if (!(total.value > 0)) return [];
    const rows: JurnalRow[] = lines.filter(l => lineTotal(l) > 0).map(l => ({ coa: l.coa || '-', akun: l.coa ? l.coaLabel.replace(`${l.coa} - `, '') : 'COA belum dipilih',
        desc: l.deskripsi.trim() || 'Deskripsi belum diisi', d: lineTotal(l), k: 0 }));
    if (!isKasbon) return rows;
    const used = Math.min(totalKasbon.value, total.value), nomor = kasbon.value?.no_doc ?? '';
    rows.push({ coa: kasbon.value?.coa || '-', akun: kasbon.value?.coa ? kasbon.value.nm_coa : 'COA kasbon belum diisi', desc: `Pelunasan kasbon ${nomor}`, d: 0, k: used });
    if (selisih.value < 0) rows.push({ coa: props.jurnal.hutang, akun: 'Hutang Reimburse', desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -selisih.value, tone: 'warn' });
    return rows;
});
const journalHint = computed(() => {
    if (!isKasbon) return 'Alokasi mengikuti COA tiap baris.';
    const parts = [];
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
        if (num(l.qty) <= 0) return `Baris ${n}: qty harus angka lebih besar dari 0 (maksimal 13 digit, 2 desimal).`;
        if (num(l.harga) <= 0) return `Baris ${n}: harga harus angka lebih besar dari 0 (maksimal 13 digit, 2 desimal).`;
        if (!l.coa) return `Baris ${n}: COA wajib dipilih.`;
        if (isKasbon && l.keep.length + l.files.length === 0) return `Baris ${n}: bukti wajib dilampirkan pada Expense Report.`;
    }
    if (isKasbon && selisih.value !== 0 && !form.keterangan_selisih.trim()) return selisih.value > 0 ? 'Keterangan wajib diisi karena ada kelebihan kasbon yang harus dikembalikan.' : 'Keterangan wajib diisi karena expense melebihi kasbon.';
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.lines = lines.map(l => ({ tanggal: l.tanggal, deskripsi: l.deskripsi, qty: l.qty, harga: l.harga, coa: l.coa, keterangan: l.keterangan, keep: l.keep.map(p => p.id) }));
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
            <div class="el-wrap"><table class="el-table">
                <thead><tr><th class="c">No.</th><th>Tanggal</th><th>Deskripsi</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Total</th><th>COA</th><th>Bukti<template v-if="isKasbon"> *</template></th><th>Keterangan</th><th class="c">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="(l, i) in lines" :key="l.key">
                        <td class="c">{{ i + 1 }}</td>
                        <td><input v-model="l.tanggal" type="date" :aria-label="`Tanggal baris ${i + 1}`" /></td>
                        <td><input v-model="l.deskripsi" maxlength="500" placeholder="Deskripsi" :aria-label="`Deskripsi baris ${i + 1}`" /></td>
                        <td class="r q"><DecimalMoneyInput v-model="l.qty" :max-digits="13" :decimals="2" :aria-label="`Qty baris ${i + 1}`" /></td>
                        <td class="r in"><DecimalMoneyInput v-model="l.harga" :max-digits="13" :decimals="2" :aria-label="`Harga baris ${i + 1}`" /></td>
                        <td class="r">{{ fmt(lineTotal(l)) }}</td>
                        <td class="coa"><CoaPicker v-model="l.coa" v-model:label="l.coaLabel" url="/expense/coa" :aria-label="`COA baris ${i + 1}`" /></td>
                        <td class="bk">
                            <ul v-if="l.keep.length" class="el-old"><li v-for="p in l.keep" :key="p.id"><a :href="appUrl(p.href)" class="file-dl code">{{ p.name }}</a><button type="button" class="el-x" :aria-label="`Hapus ${p.name}`" @click="dropProof(l, p.id)">Hapus</button></li></ul>
                            <input v-if="l.keep.length < maxFiles" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" :aria-label="`Bukti baris ${i + 1}`" @change="pick(l)($event)" />
                        </td>
                        <td><input v-model="l.keterangan" maxlength="300" placeholder="Keterangan" :aria-label="`Keterangan baris ${i + 1}`" /></td>
                        <td class="c"><button type="button" class="el-x" :disabled="lines.length < 2" :aria-label="`Hapus baris ${i + 1}`" @click="removeLine(i)">Hapus</button></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr><td colspan="5" class="r"><b>Total Expense</b></td><td class="r"><b>{{ fmt(total) }}</b></td><td colspan="4"></td></tr>
                    <tr v-if="isKasbon"><td colspan="5" class="r"><b>Selisih (Kasbon - Expense)</b></td><td class="r"><b>{{ fmt(selisih) }}</b></td>
                        <td colspan="4" class="el-sel">{{ selisih > 0 ? 'Lebih kasbon: harus dikembalikan' : selisih < 0 ? 'Expense melebihi kasbon: kurang bayar' : 'Sesuai' }}</td></tr>
                </tfoot>
            </table></div>
            <div class="el-addrow"><button type="button" class="btn btn-outline" :disabled="lines.length >= maxLines" @click="addLine">+ Tambah Baris</button><small class="hint">Maksimal {{ maxLines }} baris, {{ maxFiles }} bukti per baris.</small></div>
            <p class="el-note">Total: <b>{{ rupiah(total) }}</b></p>
            <label v-if="isKasbon && selisih !== 0" class="fld el-sel-note"><span>Keterangan selisih <i aria-hidden="true">*</i></span><textarea v-model="form.keterangan_selisih" rows="2" maxlength="300" placeholder="Jelaskan selisih kasbon dan expense" :aria-invalid="!!err('keterangan_selisih')" /><small v-if="err('keterangan_selisih')" class="error">{{ err('keterangan_selisih') }}</small></label>

            <h3 class="el-h">{{ isKasbon ? 'Preview Jurnal Expense dan Pertanggungjawaban Kasbon' : 'Alokasi Akun Pembebanan (COA)' }}</h3>
            <JurnalPreview :rows="journal" :company="jurnal.company" :date="form.tgl_doc" :single="!isKasbon" :hint="journalHint" />

            <p v-if="loadError" class="error el-pad" role="alert">{{ loadError }}</p>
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
.el-wrap { overflow-x: auto; }
.el-table { width: 100%; min-width: 1180px; border-collapse: collapse; }
.el-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.el-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.el-table tfoot td { background: var(--navy-50); }
.el-table input { margin: 0; width: 100%; }
.el-table .c { text-align: center; width: 56px; } .el-table .r { text-align: right; }
.el-table td.q { width: 90px; } .el-table td.in { width: 150px; } .el-table td.coa { width: 220px; } .el-table td.bk { width: 200px; }
.el-old { margin: 0 0 6px; padding: 0; list-style: none; display: grid; gap: 4px; }
.el-old li { display: flex; align-items: center; gap: 8px; font-size: 12px; }
.el-x { box-sizing: border-box; min-height: 28px; min-width: 28px; margin: 0; padding: 2px 10px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; cursor: pointer; }
.el-x:disabled { opacity: .45; cursor: not-allowed; }
.el-sel { font-size: 12px; color: var(--ink-70); }
.el-addrow { display: flex; align-items: center; gap: 12px; margin-top: 10px; }
.el-note { margin: 10px 0 0; font-size: 13px; color: var(--ink-70); }
.el-sel-note { margin-top: 12px; }
.el-pad { margin: 12px 0 0; }
.el-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .el-grid, .el-bank { grid-template-columns: 1fr; } }
</style>
