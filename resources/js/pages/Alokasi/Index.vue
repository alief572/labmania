<script setup lang="ts">
// Alokasi rekening koran (RE alokasi/index): filter tanggal dan bank, tabel transaksi bank dengan status alokasi, modal Upload Rekening Koran (pratinjau dulu, baru Proses),
// Tambah Alokasi Manual, Alokasi Split Transaksi, dan Detail Alokasi. Server membaca ulang berkas saat Proses; arah dana dan duplikat hanya peringatan.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Bank = { id: number; label: string; supported: boolean };
type Row = { id: number; no_alokasi: string; tanggal_transaksi: string; bank: string; keterangan: string; reference_no: string | null; nominal_debit: string; nominal_kredit: string; saldo: string; status: 'open' | 'sebagian' | 'selesai';
    sisa: string; jenis: { kode: number; label: string }[]; can_split: boolean };
type Split = Row & { arah: 'masuk' | 'keluar'; total: string; splits: { jenis: number; label: string; nominal: string }[]; jenis_options: { kode: number; label: string; arah: string }[] };
type Prev = { bank: { id: number; nama: string }; header: Record<string, string | null>; rows: { line: number; tanggal_transaksi: string; reference_no: string; keterangan: string; nominal_debit: number; nominal_kredit: number; saldo: number }[];
    errors: Record<string, string>; warnings: string[]; recent: { tanggal_transaksi: string; reference_no: string | null; keterangan: string; credit: string; debit: string; saldo: string }[] };
defineProps<{ canAdd: boolean; banks: Bank[]; jenis: { kode: number; label: string }[] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const f = reactive({ dari: '', sampai: '', bank: '', q: '' });
const filters = computed(() => ({ dari: f.dari, sampai: f.sampai, bank: f.bank }));
const columns = ['No.', 'Tanggal Transaksi Bank', 'Bank', 'Keterangan', 'Total Debit', 'Total Credit', 'Saldo Akhir', 'Status Alokasi', 'Action'].map((t, i) => ({ title: t, orderable: false, className: i >= 4 && i <= 6 ? 'dt-right' : undefined }));
const num = (v: string | number) => Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const reset = () => { f.dari = ''; f.sampai = ''; f.bank = ''; f.q = ''; };
const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');

// ---- Upload ----
const uploading = ref(false);
const upForm = useForm({ id_bank: '' as string | number, file: null as File | null });
const prev = ref<Prev | null>(null);
const prevError = ref('');
const loadingPrev = ref(false);
const errorCount = computed(() => Object.keys(prev.value?.errors ?? {}).length);
const canProcess = computed(() => !!prev.value && prev.value.rows.length > 0 && errorCount.value === 0);
function openUpload() { uploading.value = true; prev.value = null; prevError.value = ''; upForm.reset(); upForm.clearErrors(); }
let previewSeq = 0;
async function runPreview() {
    const my = ++previewSeq;
    prev.value = null; prevError.value = ''; upForm.clearErrors();
    if (!upForm.id_bank || !upForm.file) { loadingPrev.value = false; return; }
    loadingPrev.value = true;
    try {
        const body = new FormData(); body.append('id_bank', String(upForm.id_bank)); body.append('file', upForm.file);
        const res = await fetch(appUrl('/alokasi/preview'), { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf() } });
        const json = await res.json();
        if (my !== previewSeq) return;
        if (res.ok) prev.value = json as Prev;
        else prevError.value = json.errors ? Object.values(json.errors as Record<string, string[]>).flat().join(' ') : (json.message ?? 'Pratinjau gagal.');
    } catch { if (my === previewSeq) prevError.value = 'Pratinjau gagal. Periksa koneksi lalu coba lagi.'; } finally { if (my === previewSeq) loadingPrev.value = false; }
}
watch(() => upForm.id_bank, () => runPreview());
function onFile(e: Event) { upForm.file = (e.target as HTMLInputElement).files?.[0] ?? null; runPreview(); }
function process() {
    return confirmation.form(upForm, 'post', '/alokasi', { title: 'Proses rekening koran?', text: `${prev.value!.rows.length} transaksi disimpan dengan status Open.${prev.value!.warnings.length ? ' Perhatian: ada peringatan duplikat.' : ''}`, confirmLabel: 'Ya, proses' },
        { forceFormData: true, preserveScroll: true, onSuccess: () => { uploading.value = false; table.value?.reload(); } });
}

// ---- Manual ----
const manualOpen = ref(false);
const mForm = useForm({ id_bank: '' as string | number, tanggal_transaksi: '', keterangan: '', reference_no: '', cheque_no: '', nominal_debit: '', nominal_kredit: '', saldo: '' });
function openManual() { manualOpen.value = true; mForm.reset(); mForm.clearErrors(); }
function saveManual() {
    return confirmation.form(mForm, 'post', '/alokasi/manual', { title: 'Tambah alokasi manual?', text: 'Baris langsung berstatus Open. Debit dan Kredit tidak boleh sama-sama 0.', confirmLabel: 'Ya, tambah' },
        { preserveScroll: true, onSuccess: () => { manualOpen.value = false; table.value?.reload(); } });
}

// ---- Split ----
const splitting = ref<Split | null>(null);
const loadError = ref('');
const lines = ref<{ key: number; jenis: string; nominal: string }[]>([]);
const sForm = useForm({ splits: [] as { jenis: string; nominal: string }[] });
let seq = 0;
const opening = ref(false);
async function openSplit(row: Row) {
    if (opening.value) return;
    opening.value = true; loadError.value = '';
    try {
        const res = await fetch(appUrl(`/alokasi/${row.id}/split`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error();
        splitting.value = await res.json() as Split;
        lines.value = [{ key: ++seq, jenis: '', nominal: splitting.value.sisa }];
        sForm.clearErrors();
    } catch { loadError.value = 'Data transaksi tidak dapat dimuat. Coba lagi.'; } finally { opening.value = false; }
}
const totalSplit = computed(() => lines.value.reduce((s, l) => s + (Number(String(l.nominal).replace(/,/g, '')) || 0), 0));
const sisaSplit = computed(() => Math.round((Number(splitting.value?.sisa ?? 0) - totalSplit.value) * 100) / 100);
const splitOk = computed(() => lines.value.length > 0 && lines.value.every(l => !!l.jenis) && totalSplit.value > 0 && Math.abs(sisaSplit.value) <= 0.01);
const splitStatus = computed(() => (splitOk.value ? 'Sesuai ✓' : lines.value.some(l => !l.jenis) ? 'Jenis alokasi belum dipilih' : 'Nominal belum sama dengan transaksi'));
const warnings = computed(() => (splitting.value ? lines.value.filter(l => l.jenis).flatMap(l => {
    const o = splitting.value!.jenis_options.find(x => String(x.kode) === l.jenis);
    return o && o.arah !== 'dua' && o.arah !== splitting.value!.arah ? [`${o.label} lazimnya untuk dana ${o.arah}, transaksi ini dana ${splitting.value!.arah}.`] : [];
}) : []));
function saveSplit() {
    sForm.splits = lines.value.map(l => ({ jenis: l.jenis, nominal: String(l.nominal).replace(/,/g, '') }));
    return confirmation.form(sForm, 'post', `/alokasi/${splitting.value!.id}/split`, { title: 'Simpan alokasi transaksi?', text: warnings.value.length ? `Perhatian: ${warnings.value.join(' ')}` : 'Alokasi tidak dapat diubah setelah disimpan.', confirmLabel: 'Ya, simpan' },
        { preserveScroll: true, onSuccess: () => { splitting.value = null; table.value?.reload(); } });
}

// ---- Detail ----
const detail = ref<Split | null>(null);
async function openDetail(row: Row) {
    if (opening.value) return;
    opening.value = true; loadError.value = '';
    try {
        const res = await fetch(appUrl(`/alokasi/${row.id}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error();
        detail.value = await res.json() as Split;
    } catch { loadError.value = 'Detail tidak dapat dimuat.'; } finally { opening.value = false; }
}
const statusLabel = (s: string) => (s === 'open' ? 'Open' : s === 'sebagian' ? 'Sebagian' : 'Selesai');
</script>

<template>
    <Head title="Alokasi" /><AppLayout title="Alokasi" full-width>
        <PageHead title="Alokasi">
            <button v-if="canAdd" type="button" class="btn btn-accent" @click="openUpload">Upload Rekening Koran</button>
            <button v-if="canAdd" type="button" class="btn btn-outline" @click="openManual">Tambah Alokasi Manual</button>
        </PageHead>
        <p class="notice">Alokasikan setiap transaksi rekening koran ke jenisnya. Alokasi tidak membuat jurnal; Penerimaan Piutang, Unlocated, dan Deposit belum memiliki modul lanjutan.</p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="batch-card">
            <form class="al-bar" role="search" @submit.prevent>
                <label>Dari <input v-model="f.dari" type="date" aria-label="Dari tanggal" :max="f.sampai || undefined" /></label>
                <label>Sampai <input v-model="f.sampai" type="date" aria-label="Sampai tanggal" :min="f.dari || undefined" /></label>
                <label><span class="sr-only">Bank</span><select v-model="f.bank" aria-label="Bank"><option value="">Semua bank</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.label }}</option></select></label>
                <button type="button" class="btn btn-outline sm" @click="reset">Reset</button>
                <label class="al-search"><span class="sr-only">Cari</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari keterangan, referensi, no alokasi…" aria-label="Cari alokasi" /></label>
            </form>
            <ServerTable ref="table" url="/alokasi/data" label="Transaksi rekening koran" :keyword="f.q" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ tanggal(row.tanggal_transaksi) }}<small class="al-sub">{{ row.no_alokasi }}</small></template>
                <template #cell-2="{ row }">{{ row.bank }}</template>
                <template #cell-3="{ row }"><span class="al-ket" :title="row.keterangan">{{ row.keterangan }}</span><small v-if="row.reference_no" class="al-sub">Ref: {{ row.reference_no }}</small></template>
                <template #cell-4="{ row }">{{ Number(row.nominal_debit) ? num(row.nominal_debit) : '—' }}</template>
                <template #cell-5="{ row }">{{ Number(row.nominal_kredit) ? num(row.nominal_kredit) : '—' }}</template>
                <template #cell-6="{ row }">{{ num(row.saldo) }}</template>
                <template #cell-7="{ row }"><span class="badge" :class="row.status === 'selesai' ? 'st-disetujui' : row.status === 'sebagian' ? 'st-menunggu' : 'st-sebagian'">{{ statusLabel(row.status) }}</span>
                    <span v-for="j in row.jenis" :key="j.kode" class="al-jenis">{{ j.label }}</span><small v-if="row.status === 'sebagian'" class="al-sub">Sisa Rp {{ num(row.sisa) }}</small></template>
                <template #cell-8="{ row }"><div class="al-actions">
                    <button v-if="row.can_split && row.status !== 'selesai'" type="button" class="al-ic al-main" :disabled="opening" title="Alokasi" :aria-label="`Alokasi transaksi ${row.keterangan}`" @click="openSplit(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2" /><circle cx="12" cy="12" r="2.5" /></svg></button>
                    <button v-if="row.status !== 'open'" type="button" class="al-ic" title="Lihat detail" aria-label="Lihat detail alokasi" @click="openDetail(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="uploading" title="Upload Rekening Koran" size="xwide" :busy="upForm.processing || confirming" @cancel="uploading = false">
            <div class="al-form">
                <label>Bank <span class="req">*</span><select v-model="upForm.id_bank"><option value="">- Pilih bank -</option><option v-for="b in banks" :key="b.id" :value="b.id" :disabled="!b.supported">{{ b.label }}{{ b.supported ? '' : ' (format belum didukung)' }}</option></select></label>
                <label>File CSV <span class="req">*</span><input type="file" accept=".csv,.txt" @change="onFile" /></label>
            </div>
            <div class="al-warn" role="note"><b>PENTING: Ketentuan Format Tanggal File CSV.</b> Format benar: <code>31/07/2026</code> atau <code>2026-07-31</code>. Format salah: <code>08/05/2026</code> (terbaca 8 Mei) dan <code>07/31/2026</code>. Periksa tanggal di Excel sebelum menyimpan CSV. <b>Khusus BRI:</b> simpan file <code>.xlsx</code> e-Statement sebagai CSV tanpa mengubah format tanggal (<code>2026-07-31 15:55:51</code>) dan angka (<code>6500.00</code>).</div>
            <p v-if="loadingPrev" class="muted">Membaca berkas…</p>
            <p v-if="prevError || upForm.errors.file || upForm.errors.id_bank" class="error" role="alert">{{ prevError || upForm.errors.file || upForm.errors.id_bank }}</p>
            <template v-if="prev">
                <p v-for="w in prev.warnings" :key="w" class="al-dup" role="alert"><b>Peringatan:</b> {{ w }} Anda tetap dapat memproses.</p>
                <p class="al-sum">Rekening <b>{{ prev.header.account_no || '—' }}</b> · periode {{ prev.header.periode_from ? tanggal(prev.header.periode_from) : '—' }} s/d {{ prev.header.periode_to ? tanggal(prev.header.periode_to) : '—' }} · {{ prev.rows.length }} transaksi<template v-if="errorCount"> · <b class="bad">{{ errorCount }} galat</b></template></p>
                <p v-for="(m, line) in prev.errors" :key="line" class="error" role="alert">Baris {{ line }}: {{ m }}</p>
                <div class="al-wrap"><table class="al-t">
                    <thead><tr><th>No</th><th>Tanggal</th><th>Reference No</th><th>Description</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Saldo</th></tr></thead>
                    <tbody><tr v-for="(r, i) in prev.rows" :key="r.line"><td>{{ i + 1 }}</td><td>{{ tanggal(r.tanggal_transaksi) }}</td><td>{{ r.reference_no }}</td><td>{{ r.keterangan }}</td><td class="r">{{ r.nominal_debit ? num(r.nominal_debit) : '' }}</td><td class="r">{{ r.nominal_kredit ? num(r.nominal_kredit) : '' }}</td><td class="r">{{ num(r.saldo) }}</td></tr></tbody>
                </table></div>
                <h3 class="al-h">3 transaksi terakhir bank</h3>
                <div class="al-wrap"><table class="al-t">
                    <thead><tr><th>Tanggal Transaksi</th><th>Reference No</th><th>Description</th><th class="r">Credit</th><th class="r">Debit</th><th class="r">Balance</th></tr></thead>
                    <tbody><tr v-if="!prev.recent.length"><td colspan="6" class="c">Belum ada transaksi untuk bank ini.</td></tr>
                        <tr v-for="(r, i) in prev.recent" :key="i"><td>{{ tanggal(r.tanggal_transaksi) }}</td><td>{{ r.reference_no }}</td><td>{{ r.keterangan }}</td><td class="r">{{ num(r.credit) }}</td><td class="r">{{ num(r.debit) }}</td><td class="r">{{ num(r.saldo) }}</td></tr></tbody>
                </table></div>
            </template>
            <template #footer><div class="form-actions dialog-foot"><button type="button" :disabled="upForm.processing || confirming" @click="uploading = false">Batal</button>
                <button type="button" class="primary" :disabled="!canProcess || upForm.processing || confirming" @click="process">{{ upForm.processing ? 'Memproses…' : 'Proses' }}</button></div></template>
        </ConfirmDialog>

        <ConfirmDialog v-if="manualOpen" title="Tambah Alokasi Manual" confirm-label="Tambah" :busy="mForm.processing || confirming" @cancel="manualOpen = false" @confirm="saveManual">
            <div class="al-form">
                <label>Bank <span class="req">*</span><select v-model="mForm.id_bank"><option value="">- Pilih bank -</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.label }}</option></select><small v-if="mForm.errors.id_bank" class="error">{{ mForm.errors.id_bank }}</small></label>
                <label>Tanggal Transaksi <span class="req">*</span><input v-model="mForm.tanggal_transaksi" type="date" /><small v-if="mForm.errors.tanggal_transaksi" class="error">{{ mForm.errors.tanggal_transaksi }}</small></label>
                <label class="full">Keterangan <span class="req">*</span><input v-model="mForm.keterangan" maxlength="255" /><small v-if="mForm.errors.keterangan" class="error">{{ mForm.errors.keterangan }}</small></label>
                <label>No Referensi<input v-model="mForm.reference_no" maxlength="100" /></label>
                <label>Cheque No<input v-model="mForm.cheque_no" maxlength="100" /></label>
                <label>Debit (uang masuk)<DecimalMoneyInput v-model="mForm.nominal_debit" :max-digits="15" :decimals="2" aria-label="Debit" /></label>
                <label>Kredit (uang keluar)<DecimalMoneyInput v-model="mForm.nominal_kredit" :max-digits="15" :decimals="2" aria-label="Kredit" /></label>
                <label>Saldo<DecimalMoneyInput v-model="mForm.saldo" :max-digits="15" :decimals="2" aria-label="Saldo" /></label>
            </div>
            <p class="muted">Baris langsung berstatus Open. Debit dan Kredit tidak boleh sama-sama 0.</p>
            <p v-for="(m, k) in mForm.errors" :key="k" class="error" role="alert">{{ m }}</p>
        </ConfirmDialog>

        <ConfirmDialog v-if="splitting" title="Alokasi Split Transaksi" size="wide" :busy="sForm.processing || confirming" @cancel="splitting = null">
            <div class="al-wrap"><table class="al-t">
                <thead><tr><th>Tanggal Transaksi</th><th>Reference No</th><th>Description</th><th class="r">Total Debit</th><th class="r">Total Credit</th><th>Bank</th></tr></thead>
                <tbody><tr><td>{{ tanggal(splitting.tanggal_transaksi) }}</td><td>{{ splitting.reference_no || '—' }}</td><td>{{ splitting.keterangan }}</td><td class="r">{{ num(splitting.nominal_debit) }}</td><td class="r">{{ num(splitting.nominal_kredit) }}</td><td>{{ splitting.bank }}</td></tr></tbody>
            </table></div>
            <div class="al-wrap"><table class="al-t">
                <thead><tr><th>No</th><th>Jenis Alokasi</th><th class="r">Nominal</th><th>Aksi</th></tr></thead>
                <tbody><tr v-for="(l, i) in lines" :key="l.key"><td>{{ i + 1 }}</td>
                    <td><select v-model="l.jenis" :aria-label="`Jenis alokasi baris ${i + 1}`"><option value="">-- Pilih Jenis Alokasi --</option><option v-for="o in splitting.jenis_options" :key="o.kode" :value="String(o.kode)">{{ o.label }}</option></select></td>
                    <td class="r"><DecimalMoneyInput v-model="l.nominal" :max-digits="15" :decimals="2" :aria-label="`Nominal baris ${i + 1}`" /></td>
                    <td><button type="button" class="al-ic al-del" :disabled="lines.length < 2" :aria-label="`Hapus baris ${i + 1}`" @click="lines.splice(i, 1)">×</button></td></tr></tbody>
            </table></div>
            <button type="button" class="btn btn-outline sm" :disabled="lines.length >= 20" @click="lines.push({ key: ++seq, jenis: '', nominal: sisaSplit > 0 ? String(sisaSplit) : '' })">Tambah Baris</button>
            <dl class="al-tot"><div><dt>Total Dialokasikan</dt><dd>{{ num(totalSplit) }}</dd></div><div><dt>Sisa</dt><dd :class="{ bad: Math.abs(sisaSplit) > 0.01 }">{{ num(sisaSplit) }}</dd></div><div><dt>Status</dt><dd :class="splitOk ? 'ok' : 'bad'">{{ splitStatus }}</dd></div></dl>
            <p v-for="w in warnings" :key="w" class="al-dup" role="alert"><b>Peringatan:</b> {{ w }}</p>
            <p v-for="(m, k) in sForm.errors" :key="k" class="error" role="alert">{{ m }}</p>
            <template #footer><div class="form-actions dialog-foot"><button type="button" :disabled="sForm.processing || confirming" @click="splitting = null">Batal</button>
                <button type="button" class="primary" :disabled="!splitOk || sForm.processing || confirming" @click="saveSplit">{{ sForm.processing ? 'Memproses…' : 'Simpan' }}</button></div></template>
        </ConfirmDialog>

        <ConfirmDialog v-if="detail" title="Detail Alokasi" size="wide" info @cancel="detail = null">
            <div class="al-wrap"><table class="al-t">
                <thead><tr><th>Tanggal Transaksi</th><th>Reference No</th><th>Description</th><th class="r">Total Debit</th><th class="r">Total Credit</th><th>Bank</th></tr></thead>
                <tbody><tr><td>{{ tanggal(detail.tanggal_transaksi) }}</td><td>{{ detail.reference_no || '—' }}</td><td>{{ detail.keterangan }}</td><td class="r">{{ num(detail.nominal_debit) }}</td><td class="r">{{ num(detail.nominal_kredit) }}</td><td>{{ detail.bank }}</td></tr></tbody>
            </table></div>
            <div class="al-wrap"><table class="al-t">
                <thead><tr><th>No</th><th>Jenis Alokasi</th><th class="r">Nominal</th></tr></thead>
                <tbody><tr v-for="(s, i) in detail.splits" :key="i"><td>{{ i + 1 }}</td><td>{{ s.label }}</td><td class="r">{{ num(s.nominal) }}</td></tr></tbody>
                <tfoot><tr><th colspan="2" class="r">Total</th><th class="r">{{ num(Math.round(detail.splits.reduce((s, x) => s + Number(x.nominal), 0) * 100) / 100) }}</th></tr></tfoot>
            </table></div>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.al-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.al-bar label { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.al-bar input, .al-bar select { margin: 0; }
.al-bar select { min-width: 230px; }
.al-search { margin-left: auto; }
.al-search input { width: 280px; max-width: 100%; }
.al-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.al-ket { display: inline-block; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.al-jenis { display: inline-block; margin: 3px 4px 0 0; padding: 1px 8px; border-radius: 999px; background: #E9E4F7; color: #3F2A7A; font-size: 11px; font-weight: 600; }
.al-actions { display: flex; gap: 6px; }
.al-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 36px; height: 36px; min-width: 36px; min-height: 36px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; }
.al-ic:hover:not(:disabled), .al-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.al-main { background: var(--navy); color: #fff; }
.al-main:hover:not(:disabled) { background: #1d4572; color: #fff; }
.al-del { color: #9C2636; border-color: #E3B4BA; font-size: 18px; line-height: 1; }
.al-del:disabled { opacity: .45; cursor: not-allowed; }
.al-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; margin-bottom: 12px; }
.al-form label { display: block; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.al-form .full { grid-column: 1 / -1; }
.al-form input, .al-form select { margin: 5px 0 0; width: 100%; }
.al-form small { display: block; margin-top: 5px; }
.al-warn { margin: 0 0 12px; padding: 10px 14px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; font-size: 13px; }
.al-dup { margin: 8px 0; padding: 8px 12px; background: #FFF8E8; border: 1px solid #E8CF8E; border-left: 4px solid #D99A1E; border-radius: 6px; color: #6B4A00; font-size: 13px; }
.al-sum { margin: 10px 0; font-size: 13px; }
.bad { color: #9C2636; }
.ok { color: #1F6B4F; }
.al-h { margin: 16px 0 6px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--navy); }
.al-wrap { overflow-x: auto; margin-bottom: 10px; max-height: 320px; }
.al-t { width: 100%; min-width: 640px; border-collapse: collapse; }
.al-t th { position: sticky; top: 0; padding: 8px 10px; background: #F2F5F9; font-size: 12px; text-align: left; color: var(--navy); }
.al-t td { padding: 7px 10px; border-top: 1px solid var(--line); font-size: 13px; vertical-align: top; }
.al-t select { margin: 0; width: 100%; }
.al-t .r { text-align: right; white-space: nowrap; }
.al-t .c { text-align: center; }
.al-tot { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin: 12px 0 0; }
.al-tot div { padding: 8px 12px; border: 1px solid var(--line); border-radius: 6px; }
.al-tot dt { font-size: 12px; color: var(--ink-70); }
.al-tot dd { margin: 2px 0 0; font-weight: 700; }
@media (max-width: 800px) { .al-form, .al-tot { grid-template-columns: 1fr; } }
</style>
