<script setup lang="ts">
// Form Pencatatan Petty Cash (RE expense_petty_cash pencatatan/form): kotak Budget / Budget Terpakai / Sisa Budget, header (No, Tanggal, Request By, Keterangan), tabel "Detail Item Pengeluaran"
// (COA dari detail master, Pengeluaran, Spesifikasi, Jumlah, Nominal, Total, Evidence), peringatan melebihi sisa budget, dan simulasi jurnal. Total selalu dihitung ulang server; di sini hanya pratinjau.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { rp, type Pencatatan, type Proof } from '../../types/pettyCash';

type Coa = { coa_code: string; jenis: string; label: string };
type Master = { id: number; nama: string; keterangan: string; coa_kas: string; budget: string; terpakai: string; sisa: string };
type L = { key: number; coa_code: string; pengeluaran: string; spesifikasi: string; jumlah: string; nominal: string; keep: Proof[]; files: File[] };
const props = defineProps<{ master: Master; coaOptions: Coa[]; pencatatan: Pencatatan | null; today: string; minDate: string; maxLines: number; maxFiles: number; maxJumlah: number }>();
const edit = !!props.pencatatan;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm<Record<string, any>>({ id_petty_cash: props.master.id, tanggal: props.pencatatan?.tanggal?.slice(0, 10) ?? props.today, request_by: props.pencatatan?.request_by ?? '',
    keterangan: props.pencatatan?.keterangan ?? '', lines: [] as Record<string, unknown>[], bukti: {} as Record<number, File[]> });
let seq = 0;
const blank = (): L => ({ key: ++seq, coa_code: '', pengeluaran: '', spesifikasi: '', jumlah: '1', nominal: '', keep: [], files: [] });
const lines = reactive<L[]>(props.pencatatan ? props.pencatatan.lines.map(l => ({ key: ++seq, coa_code: l.coa_code, pengeluaran: l.pengeluaran, spesifikasi: l.spesifikasi ?? '', jumlah: String(l.jumlah),
    nominal: l.nominal, keep: [...l.bukti], files: [] })) : [blank()]);
const error = ref('');
const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const lineTotal = (l: L) => Math.round(num(l.jumlah) * num(l.nominal) * 100) / 100;
const grand = computed(() => lines.reduce((s, l) => s + lineTotal(l), 0));
const sisa = computed(() => num(props.master.sisa));
const over = computed(() => grand.value > sisa.value);
const fmt = (v: number) => v.toLocaleString('id-ID', { maximumFractionDigits: 2 });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['id_petty_cash', 'lines', 'nomor', 'id'].map(k => err(k)).filter(Boolean));
const names = computed(() => Object.fromEntries(props.coaOptions.map(c => [c.coa_code, c.label])));

// Pilih COA mengisi "Pengeluaran" dengan jenis pengeluaran master bila masih kosong (RE form: autofill dari jenis_pengeluaran).
function onCoa(l: L) { if (!l.pengeluaran.trim()) l.pengeluaran = props.coaOptions.find(c => c.coa_code === l.coa_code)?.jenis ?? ''; }
const addLine = () => { if (lines.length < props.maxLines) lines.push(blank()); };
const removeLine = (i: number) => { if (lines.length > 1) lines.splice(i, 1); };
const pick = (l: L) => (e: Event) => {
    const input = e.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    error.value = '';
    const bad = files.find(f => !/\.(pdf|jpe?g|png|xls|xlsx)$/i.test(f.name) ? true : f.size > 5 * 1024 * 1024);
    if (files.length > props.maxFiles - l.keep.length) error.value = `Maksimal ${props.maxFiles} file evidence per baris item.`;
    else if (bad) error.value = !/\.(pdf|jpe?g|png|xls|xlsx)$/i.test(bad.name) ? `Format file "${bad.name}" tidak valid. Gunakan PDF, JPG, PNG, XLS, atau XLSX.` : `File "${bad.name}" melebihi batas 5 MB.`;
    if (error.value) { input.value = ''; l.files = []; return; }
    l.files = files;
};
const dropProof = (l: L, id: number) => { l.keep = l.keep.filter(p => p.id !== id); };
const jurnal = computed(() => [...lines.filter(l => l.coa_code && lineTotal(l) > 0).map(l => ({ coa: l.coa_code, nama: (names.value[l.coa_code] ?? '').replace(/^[^-]*-\s*/, ''), debit: lineTotal(l), kredit: 0 })),
    ...(grand.value > 0 ? [{ coa: props.master.coa_kas, nama: 'Kas Kecil', debit: 0, kredit: grand.value }] : [])]);

// Urutan dan pesan sama dengan server.
function check(): string {
    if (!form.tanggal) return 'Tanggal wajib diisi dengan tanggal yang valid.';
    if (form.tanggal > props.today) return 'Tanggal tidak boleh lebih dari hari ini.';
    if (!form.request_by.trim()) return 'Request By tidak boleh kosong.';
    for (const [i, l] of lines.entries()) {
        const n = i + 1;
        if (!l.coa_code) return `Baris ${n}: COA wajib dipilih dari daftar COA master petty cash.`;
        if (!l.pengeluaran.trim()) return `Baris ${n}: pengeluaran wajib diisi (maksimal 255 karakter).`;
        const j = num(l.jumlah);
        if (!Number.isInteger(j) || j < 1 || j > props.maxJumlah) return `Baris ${n}: jumlah harus bilangan bulat 1 sampai ${props.maxJumlah}.`;
        if (num(l.nominal) <= 0) return `Baris ${n}: nominal harus angka lebih besar dari 0 (maksimal 999.999.999, 2 desimal).`;
        if (l.keep.length + l.files.length === 0) return `Baris ${n}: bukti (evidence) wajib dilampirkan.`;
    }
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.lines = lines.map(l => ({ coa_code: l.coa_code, pengeluaran: l.pengeluaran, spesifikasi: l.spesifikasi, jumlah: l.jumlah, nominal: l.nominal, keep: l.keep.map(p => p.id) }));
    form.bukti = Object.fromEntries(lines.map((l, i) => [i, l.files]).filter(([, f]) => (f as File[]).length));
    return confirmation.form(form, 'post', edit ? `/petty-cash/${props.pencatatan!.id}` : '/petty-cash', { title: edit ? 'Simpan perubahan pencatatan?' : 'Simpan pencatatan?',
        text: over.value ? 'Grand Total melebihi sisa budget petty cash. Pencatatan tetap dapat disimpan sebagai draft.' : 'Pencatatan disimpan sebagai Draft dan dapat dibundel menjadi pelaporan.', confirmLabel: 'Ya, simpan' },
    { forceFormData: true, preserveScroll: true });
}
const heading = computed(() => (edit ? `Edit Pencatatan ${props.pencatatan!.no_pencatatan}` : 'Tambah Pencatatan'));
</script>

<template>
    <Head :title="heading" /><AppLayout title="Transaksi Petty Cash" full-width>
        <PageHead :title="heading" :description="master.nama"><Link class="btn btn-outline" :href="appUrl('/petty-cash')">Batal</Link></PageHead>
        <div class="pc-boxes">
            <div class="pc-box"><span>Budget</span><b>{{ rp(master.budget) }}</b></div>
            <div class="pc-box warn"><span>Budget Terpakai</span><b>{{ rp(master.terpakai) }}</b></div>
            <div class="pc-box ok"><span>Sisa Budget</span><b>{{ rp(master.sisa) }}</b></div>
        </div>
        <form class="batch-card pc-form" @submit.prevent="save">
            <div class="pc-grid">
                <label class="fld"><span>No Pencatatan</span><input :value="pencatatan?.no_pencatatan ?? ''" readonly placeholder="Auto-generated" aria-readonly="true" /></label>
                <label class="fld"><span>Tanggal <i aria-hidden="true">*</i></span><input v-model="form.tanggal" type="date" :min="minDate" :max="today" required :aria-invalid="!!err('tanggal')" /><small v-if="err('tanggal')" class="error">{{ err('tanggal') }}</small></label>
                <label class="fld"><span>Petty Cash</span><input :value="master.nama" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Request By <i aria-hidden="true">*</i></span><input v-model="form.request_by" maxlength="100" required placeholder="Nama peminta" :aria-invalid="!!err('request_by')" /><small v-if="err('request_by')" class="error">{{ err('request_by') }}</small></label>
                <label class="fld pc-full"><span>Keterangan</span><textarea v-model="form.keterangan" rows="2" maxlength="1000" placeholder="Keterangan (opsional)" /></label>
            </div>

            <h3 class="pc-h">Detail Item Pengeluaran</h3>
            <div class="pc-wrap"><table class="pc-table">
                <thead><tr><th class="c">No</th><th>COA <i>*</i></th><th>Pengeluaran <i>*</i></th><th>Spesifikasi</th><th class="r">Jumlah <i>*</i></th><th class="r">Nominal <i>*</i></th><th class="r">Total</th><th>Evidence <i>*</i></th><th class="c">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="(l, i) in lines" :key="l.key">
                        <td class="c">{{ i + 1 }}</td>
                        <td class="coa"><select v-model="l.coa_code" :aria-label="`COA baris ${i + 1}`" @change="onCoa(l)"><option value="">Pilih COA</option><option v-for="c in coaOptions" :key="c.coa_code" :value="c.coa_code">{{ c.label }}</option></select></td>
                        <td><input v-model="l.pengeluaran" maxlength="255" placeholder="Pengeluaran" :aria-label="`Pengeluaran baris ${i + 1}`" /></td>
                        <td><input v-model="l.spesifikasi" maxlength="255" placeholder="Spesifikasi" :aria-label="`Spesifikasi baris ${i + 1}`" /></td>
                        <td class="r q"><input v-model="l.jumlah" type="number" min="1" :max="maxJumlah" step="1" inputmode="numeric" :aria-label="`Jumlah baris ${i + 1}`" /></td>
                        <td class="r in"><DecimalMoneyInput v-model="l.nominal" :max-digits="9" :decimals="2" :aria-label="`Nominal baris ${i + 1}`" /></td>
                        <td class="r">{{ fmt(lineTotal(l)) }}</td>
                        <td class="bk">
                            <ul v-if="l.keep.length" class="pc-old"><li v-for="p in l.keep" :key="p.id"><a :href="appUrl(p.href)" class="file-dl code">{{ p.name }}</a><button type="button" class="pc-x" :aria-label="`Hapus ${p.name}`" @click="dropProof(l, p.id)">Hapus</button></li></ul>
                            <input v-if="l.keep.length < maxFiles" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx" :aria-label="`Evidence baris ${i + 1}`" @change="pick(l)($event)" />
                        </td>
                        <td class="c"><button type="button" class="pc-x" :disabled="lines.length < 2" :aria-label="`Hapus baris ${i + 1}`" @click="removeLine(i)">Hapus</button></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr><td colspan="6" class="r"><b>Grand Total</b></td><td class="r"><b>{{ fmt(grand) }}</b></td><td colspan="2"></td></tr>
                    <tr><td colspan="6" class="r">Budget</td><td class="r">{{ fmt(num(master.budget)) }}</td><td colspan="2"></td></tr>
                    <tr><td colspan="6" class="r">Sisa Budget</td><td class="r" :class="{ neg: over }">{{ fmt(sisa) }}</td><td colspan="2"></td></tr>
                </tfoot>
            </table></div>
            <div class="pc-addrow"><button type="button" class="btn btn-outline" :disabled="lines.length >= maxLines" @click="addLine">+ Tambah Baris</button><small class="hint">Maksimal {{ maxLines }} baris, {{ maxFiles }} evidence per baris (PDF, JPG, PNG, XLS, XLSX, maks 5 MB).</small></div>
            <p v-if="over" class="pc-over" role="alert"><b>Peringatan:</b> Grand Total ({{ rp(grand) }}) melebihi Sisa Budget ({{ rp(sisa) }}). Anda masih dapat menyimpan pencatatan ini.</p>

            <h3 class="pc-h">Simulasi Jurnal</h3>
            <div class="pc-wrap"><table class="pc-jur">
                <thead><tr><th>COA</th><th>Nama Account</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                <tbody>
                    <tr v-if="!jurnal.length"><td colspan="4" class="c">Isi COA dan nominal untuk melihat simulasi jurnal. Jurnal sebenarnya dibentuk saat pelaporan di-approve.</td></tr>
                    <tr v-for="(j, i) in jurnal" :key="i"><td>{{ j.coa }}</td><td>{{ j.nama }}</td><td class="r">{{ j.debit ? fmt(j.debit) : '' }}</td><td class="r">{{ j.kredit ? fmt(j.kredit) : '' }}</td></tr>
                </tbody>
            </table></div>

            <p v-if="error" class="error pc-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error pc-pad" role="alert">{{ m }}</p>
            <div class="pc-foot"><Link class="btn btn-outline" :href="appUrl('/petty-cash')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pc-boxes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 0 0 14px; }
.pc-box { display: grid; gap: 4px; padding: 14px 16px; border-radius: 8px; background: var(--navy); color: #fff; }
.pc-box span { font-size: 12px; opacity: .85; } .pc-box b { font-size: 20px; }
.pc-box.warn { background: #8A6414; } .pc-box.ok { background: #1F6B4F; }
.pc-form { padding: 16px; }
.pc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.pc-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld select, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.hint { font-weight: 400; color: var(--ink-70); }
.pc-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.pc-wrap { overflow-x: auto; }
.pc-table, .pc-jur { width: 100%; border-collapse: collapse; }
.pc-table { min-width: 1180px; } .pc-jur { min-width: 520px; }
.pc-table th, .pc-jur th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.pc-table th i { color: #FFD27A; font-style: normal; }
.pc-table td, .pc-jur td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pc-table tfoot td { background: var(--navy-50); }
.pc-table input, .pc-table select { margin: 0; width: 100%; }
.pc-table .c, .pc-jur .c { text-align: center; } .pc-table .r, .pc-jur .r { text-align: right; white-space: nowrap; }
.pc-table td.q { width: 90px; } .pc-table td.in { width: 170px; } .pc-table td.coa { width: 230px; } .pc-table td.bk { width: 220px; }
.pc-table .neg { color: #9C2636; font-weight: 700; }
.pc-old { margin: 0 0 6px; padding: 0; list-style: none; display: grid; gap: 4px; }
.pc-old li { display: flex; align-items: center; gap: 8px; font-size: 12px; }
.pc-x { box-sizing: border-box; min-height: 30px; min-width: 30px; margin: 0; padding: 2px 10px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; cursor: pointer; }
.pc-x:disabled { opacity: .45; cursor: not-allowed; }
.pc-addrow { display: flex; align-items: center; gap: 12px; margin-top: 10px; }
.pc-over { margin: 12px 0 0; padding: 10px 14px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.pc-pad { margin: 12px 0 0; }
.pc-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .pc-grid, .pc-boxes { grid-template-columns: 1fr; } }
</style>
