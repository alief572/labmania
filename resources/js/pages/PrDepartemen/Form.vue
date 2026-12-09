<script setup lang="ts">
// Tambah / Edit PR Departemen (PRD-FR-01 – PRD-FR-08). Total hanya tampilan; server menghitung ulang dan memvalidasi semuanya.
// Tata letak mengikuti form pengajuan Pengajuan Biaya: panel bernomor, item dua baris per barang agar tidak perlu gulir ke samping.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import MoneyInput from '../../components/MoneyInput.vue';
import FileLink from '../../components/FileLink.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { tanggal } from '../../types/prDepartemen';
type Item = { nm_barang: string; spec: string; qty: string; id_satuan: number; id_coa: number; harga: string; tanggal: string; keterangan: string };
type Pr = { id: number; no_pengajuan: string; id_departemen: number; project_name: string; tingkat_pr: 'normal' | 'urgent'; bank_name: string | null; bank_account_no: string | null; bank_account_name: string | null };
const props = defineProps<{
    pr: Pr | null; items: { nm_barang: string; spec: string | null; qty: string; id_satuan: number; id_coa: number; harga: string; tanggal: string; keterangan: string | null }[];
    lampiran: { id: number; nama_file: string }[]; departemen: { id: number; kode: string; nama: string }[]; satuan: { id: number; code: string; nama: string }[];
    coa: { id: number; label: string }[]; lockedDepartemen: number | null; today: string;
}>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const blank = (): Item => ({ nm_barang: '', spec: '', qty: '1', id_satuan: 0, id_coa: 0, harga: '', tanggal: '', keterangan: '' });
const form = useForm({
    id_departemen: props.lockedDepartemen ?? props.pr?.id_departemen ?? 0, project_name: props.pr?.project_name ?? '', tingkat_pr: props.pr?.tingkat_pr ?? 'normal',
    bank_name: props.pr?.bank_name ?? '', bank_account_no: props.pr?.bank_account_no ?? '', bank_account_name: props.pr?.bank_account_name ?? '',
    items: (props.items.length ? props.items.map(i => ({ nm_barang: i.nm_barang, spec: i.spec ?? '', qty: String(Number(i.qty)), id_satuan: i.id_satuan, id_coa: i.id_coa,
        harga: String(Math.round(Number(i.harga))), tanggal: String(i.tanggal).slice(0, 10), keterangan: i.keterangan ?? '' })) : [blank()]) as Item[],
    lampiran: [] as File[], keep_lampiran: props.lampiran.map(l => l.id),
});
const num = (v: string | number) => Number(String(v).replace(/,/g, '')) || 0;
const line = (i: number) => Math.round(num(form.items[i].qty) * num(form.items[i].harga));
const total = computed(() => form.items.reduce((s, _x, i) => s + line(i), 0));
const locked = computed(() => props.lockedDepartemen !== null);
const lockedName = computed(() => props.departemen.find(d => d.id === props.lockedDepartemen)?.nama ?? '—');
const editing = computed(() => props.pr !== null);
const message = ref('');
const addRow = () => { if (form.items.length < 100) form.items.push(blank()); };
const dropRow = (i: number) => { if (form.items.length > 1) form.items.splice(i, 1); };
const release = (id: number) => { form.keep_lampiran = form.keep_lampiran.filter(k => k !== id); };

// Tipe dan batas sama dengan server (PrDepartemen::FILE_TYPES, 5 MB, 20 berkas); server tetap memeriksa isi berkas.
const fileErrors = ref<string[]>([]);
function pickFiles(event: Event) {
    const input = event.target as HTMLInputElement;
    fileErrors.value = [];
    for (const file of Array.from(input.files ?? [])) {
        if (!/\.(pdf|jpe?g|png|xlsx?)$/i.test(file.name)) fileErrors.value.push(`${file.name}: gunakan PDF, JPG, PNG, XLS, atau XLSX.`);
        else if (!file.size) fileErrors.value.push(`${file.name}: berkas kosong.`);
        else if (file.size > 5 * 1024 * 1024) fileErrors.value.push(`${file.name}: ukuran melebihi 5 MB.`);
        else if (form.lampiran.length >= 20) fileErrors.value.push(`${file.name}: maksimal 20 berkas.`);
        else form.lampiran.push(file);
    }
    input.value = '';
}

// Pesan sama dengan server (BR-01) supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.id_departemen) return 'Departemen wajib dipilih.';
    if (!form.project_name.trim()) return 'Keterangan PR wajib diisi.';
    if (!form.items.length) return 'Item barang harus diisi minimal 1 item sebelum menyimpan.';
    for (const [i, it] of form.items.entries()) {
        const n = i + 1;
        if (!it.nm_barang.trim()) return `Nama Barang/Jasa pada item ke-${n} harus diisi.`;
        if (!it.id_coa) return `COA pada item ke-${n} wajib dipilih.`;
        if (!(num(it.qty) > 0)) return `Qty pada item ke-${n} harus diisi dan lebih dari 0.`;
        if (!(num(it.harga) > 0)) return `Est Harga pada item ke-${n} harus diisi dan lebih dari 0.`;
        if (!it.id_satuan) return `Satuan pada item ke-${n} wajib dipilih.`;
        if (!it.tanggal) return `Tanggal dibutuhkan pada item ke-${n} wajib diisi.`;
    }
    return '';
}
function submit() {
    message.value = check();
    if (message.value) return;
    return confirmation.form(form, 'post', props.pr ? `/pr-departemen/${props.pr.id}` : '/pr-departemen', {
        title: props.pr ? `Simpan perubahan ${props.pr.no_pengajuan}?` : 'Simpan PR Departemen?',
        text: `Total estimasi ${money(total.value)}. PR dikirim ke antrean approval Finance${props.pr ? ' dari awal' : ''}.`, confirmLabel: 'Ya, simpan',
    }, { forceFormData: true });
}
</script>

<template>
    <Head :title="editing ? 'Edit PR Departemen' : 'Tambah PR Departemen'" /><AppLayout title="PR Departemen" full-width>
        <PageHead :title="editing ? `Edit PR Departemen ${pr?.no_pengajuan}` : 'Tambah PR Departemen'" />
        <div v-if="editing" class="notice" role="status"><span>Menyimpan perubahan mengganti seluruh item, mereset approval, dan mengembalikan PR ke antrean Finance.</span></div>
        <form class="stack prd-form" novalidate @submit.prevent="submit">
            <section class="panel">
                <h2><span class="section-number">1</span> Data PR</h2>
                <div class="prd-grid3">
                    <div><span class="field-label">No. Pengajuan</span><div class="static">{{ pr?.no_pengajuan ?? 'Otomatis saat disimpan' }}</div></div>
                    <div><span class="field-label">Tanggal</span><div class="static">{{ tanggal(today) }}</div></div>
                    <label>Tingkat PR<select v-model="form.tingkat_pr"><option value="normal">Normal</option><option value="urgent">Urgent</option></select></label>
                    <div v-if="locked"><span class="field-label">Departemen</span><div class="static">{{ lockedName }}</div><small class="hint">Mengikuti departemen akun Anda.</small></div>
                    <label v-else>Departemen <span class="req">*</span>
                        <select v-model.number="form.id_departemen" required :aria-invalid="message === 'Departemen wajib dipilih.'">
                            <option :value="0" disabled>Pilih departemen</option>
                            <option v-for="d in departemen" :key="d.id" :value="d.id">{{ d.nama }}</option>
                        </select></label>
                    <label class="span2">Keterangan PR <span class="req">*</span><input v-model="form.project_name" maxlength="100" placeholder="Untuk apa PR ini?" required /></label>
                </div>
            </section>

            <section class="panel">
                <div class="prd-h"><h2><span class="section-number">2</span> Barang/Jasa</h2><button type="button" class="btn btn-outline sm" :disabled="form.items.length >= 100" @click="addRow">+ Tambah Barang</button></div>
                <p v-if="!coa.length" class="notice"><span>Daftar COA PR Departemen masih kosong. Minta administrator mengisinya di Pengaturan › COA PR Departemen.</span></p>
                <div class="table-wrap"><table class="prd-items">
                    <colgroup><col class="c-no" /><col class="c-nama" /><col class="c-spec" /><col class="c-qty" /><col class="c-unit" /><col class="c-coa" /><col class="c-price" /><col class="c-total" /><col class="c-date" /><col class="c-ket" /><col class="c-act" /></colgroup>
                    <thead><tr><th class="num">No.</th><th>Nama Barang/Jasa <span class="req">*</span></th><th>Spec</th><th class="money">Qty <span class="req">*</span></th><th>Satuan <span class="req">*</span></th><th>COA <span class="req">*</span></th>
                        <th class="money">Est Harga <span class="req">*</span></th><th class="money">Est Total</th><th>Tgl Dibutuhkan <span class="req">*</span></th><th>Keterangan</th><th><span class="sr-only">Hapus</span></th></tr></thead>
                    <tbody>
                        <tr v-for="(it, i) in form.items" :key="i">
                            <td class="num">{{ i + 1 }}</td>
                            <td><input v-model="it.nm_barang" maxlength="255" :aria-label="`Nama barang item ${i + 1}`" required /></td>
                            <td><input v-model="it.spec" maxlength="100" :aria-label="`Spesifikasi item ${i + 1}`" /></td>
                            <td><input v-model="it.qty" class="money" type="number" min="0" step="0.01" :aria-label="`Qty item ${i + 1}`" required /></td>
                            <td><select v-model.number="it.id_satuan" :aria-label="`Satuan item ${i + 1}`"><option :value="0">Pilih</option><option v-for="s in satuan" :key="s.id" :value="s.id">{{ s.code }}</option></select></td>
                            <td><select v-model.number="it.id_coa" :aria-label="`COA item ${i + 1}`"><option :value="0">Pilih COA</option><option v-for="c in coa" :key="c.id" :value="c.id">{{ c.label }}</option></select></td>
                            <td><MoneyInput v-model="it.harga" :aria-label="`Est harga item ${i + 1}`" /></td>
                            <td class="money total"><b>{{ money(line(i)) }}</b></td>
                            <td><input v-model="it.tanggal" type="date" :aria-label="`Tanggal dibutuhkan item ${i + 1}`" required /></td>
                            <td><input v-model="it.keterangan" :aria-label="`Keterangan item ${i + 1}`" /></td>
                            <td class="act"><button type="button" class="btn btn-ghost sm" :disabled="form.items.length === 1" :aria-label="`Hapus item ${i + 1}`" title="Hapus barang" @click="dropRow(i)">×</button></td>
                        </tr>
                    </tbody>
                    <tfoot><tr><td colspan="7" class="money">Total Estimasi</td><td class="money total"><b>{{ money(total) }}</b></td><td colspan="3" /></tr></tfoot>
                </table></div>
            </section>

            <section class="panel">
                <h2><span class="section-number">3</span> Rekening &amp; Lampiran</h2>
                <div class="prd-account-grid">
                    <div class="prd-account">
                        <p class="hint">Rekening tujuan pembayaran (opsional).</p>
                        <label>Nama Bank<input v-model="form.bank_name" maxlength="100" /></label>
                        <label>No. Rekening<input v-model="form.bank_account_no" maxlength="50" inputmode="numeric" /></label>
                        <label>Atas Nama<input v-model="form.bank_account_name" maxlength="100" /></label>
                    </div>
                    <div>
                        <span class="field-label">Lampiran <small class="muted">(opsional)</small></span>
                        <label class="prd-drop"><input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx" aria-label="Unggah lampiran PR" aria-describedby="prd-file-hint" @change="pickFiles" />
                            <span><b>Tarik &amp; letakkan file di sini</b> atau klik untuk memilih file<small id="prd-file-hint">PDF, JPG, PNG, XLS, XLSX · maks. 5 MB per file, 20 file</small></span></label>
                        <ul v-if="fileErrors.length" class="error" role="alert"><li v-for="e in fileErrors" :key="e">{{ e }}</li></ul>
                        <ul v-if="form.lampiran.length || lampiran.length" class="prd-files" aria-label="Lampiran">
                            <li v-for="(f, i) in form.lampiran" :key="f.name + i"><span>{{ f.name }} <small class="muted">{{ Math.max(1, Math.round(f.size / 1024)) }} KB · baru</small></span>
                                <button type="button" class="btn btn-ghost sm" :aria-label="`Hapus ${f.name}`" @click="form.lampiran.splice(i, 1)">Hapus</button></li>
                            <li v-for="l in lampiran" :key="l.id" :class="{ off: !form.keep_lampiran.includes(l.id) }">
                                <FileLink :href="`/documents/pr_departemen/${l.id}`" :name="l.nama_file" />
                                <button v-if="form.keep_lampiran.includes(l.id)" type="button" class="btn btn-ghost sm" @click="release(l.id)">Lepas</button>
                                <small v-else class="muted">Dilepas saat disimpan</small>
                            </li>
                        </ul>
                        <p v-else class="hint">Belum ada file.</p>
                    </div>
                </div>
            </section>

            <p v-if="message" class="error" role="alert">{{ message }}</p>
            <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
            <div class="form-actions"><Link class="btn btn-outline" :href="appUrl('/pr-departemen')">Kembali</Link><button type="submit" class="primary" :disabled="confirming || form.processing">{{ editing ? 'Simpan Perubahan' : 'Simpan' }}</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.prd-form { gap: 14px; margin-top: 14px; }
.prd-form > .panel { margin-top: 0; }
.prd-form > .panel > h2, .prd-h h2 { display: flex; align-items: center; margin: 0 0 14px; padding: 0; border: 0; font-size: 15px; color: var(--navy); }
.prd-h { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
.prd-h h2 { margin: 0; }
.prd-form label, .field-label { font-size: 13px; font-weight: 600; }
.field-label { display: block; margin-bottom: 6px; }
.prd-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: start; }
.prd-grid3 .span2 { grid-column: span 2; }
.prd-grid3 .static { margin-top: 0; }
.hint { display: block; margin: 4px 0 0; font-size: 12px; color: var(--ink-70); }
/* Satu baris per barang; lebar kolom tetap agar input tidak saling mendesak. Di bawah ~1330px tabel bergulir di dalam panel. */
.prd-items { table-layout: fixed; min-width: 1290px; }
.prd-items th, .prd-items td { padding: 8px 6px; vertical-align: middle; }
.prd-items th { white-space: normal; line-height: 1.25; }
.prd-items td input, .prd-items td select, .prd-items td :deep(.money-input) { width: 100%; margin-top: 0; padding-left: 8px; padding-right: 8px; }
.prd-items .c-no { width: 44px; } .prd-items .c-nama { width: 18%; } .prd-items .c-spec { width: 11%; } .prd-items .c-qty { width: 80px; }
.prd-items .c-unit { width: 96px; } .prd-items .c-coa { width: 19%; } .prd-items .c-price { width: 130px; } .prd-items .c-total { width: 120px; }
.prd-items .c-date { width: 150px; } .prd-items .c-ket { width: 13%; } .prd-items .c-act { width: 48px; }
.prd-items td.num { color: var(--ink-50); text-align: center; }
.prd-items td.total { white-space: nowrap; }
.prd-items td.act { text-align: center; }
.prd-items td.act .btn { min-width: 32px; padding: 4px 8px; font-size: 18px; line-height: 1; }
.prd-items tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); font-weight: 600; }
.prd-account-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; align-items: start; }
.prd-account { display: grid; gap: 12px; }
.prd-account .hint { margin: 0; }
.prd-drop { position: relative; display: grid; place-items: center; min-height: 150px; padding: 16px; border: 1.5px dashed var(--navy-100); border-radius: 8px; text-align: center; cursor: pointer; font-weight: 400; }
.prd-drop:hover { border-color: var(--navy); }
.prd-drop:focus-within { outline: 3px solid #84610A; outline-offset: 3px; }
.prd-drop input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
.prd-drop small { display: block; margin-top: 8px; color: var(--ink-70); }
.prd-files { list-style: none; margin: 10px 0 0; padding: 0; }
.prd-files li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.prd-files li.off { opacity: .6; text-decoration: line-through; }
ul.error { margin: 8px 0 0; padding-left: 18px; }
.prd-form > .form-actions { display: flex; align-items: center; justify-content: flex-end; flex-wrap: wrap; gap: 12px; margin-top: 0; }
@media (max-width: 860px) { .prd-grid3, .prd-account-grid { grid-template-columns: 1fr; } .prd-grid3 .span2 { grid-column: auto; } }
</style>
