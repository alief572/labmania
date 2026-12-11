<script setup lang="ts">
// Form Pengajuan Pembayaran Periodik (RE pengajuan_rutin input_form): header (Departemen, Periode, No. Batch, Tanggal) lalu satu baris per item master Budget Periodik departemen itu.
// Isi Perkiraan biaya (maksimal sama dengan budget) pada item yang diajukan; baris kosong diabaikan. Baris terkunci (sudah diajukan di periode itu) tampil nonaktif di bawah.
// Dipakai untuk tambah dan edit. Server membaca ulang master, memeriksa status baris, dan membatasi nilai; angka di sini hanya pratinjau.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import { useLeaveGuard } from '../../composables/leaveGuard';
import { periodeLabel } from '../../composables/periode';
import PageHead from '../../components/PageHead.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Row = { id: number; coa: string; nama: string; tipe: string; jadwal: string; nilai: string; masa_berlaku: number; state: string; tag: string; tahunan: boolean;
    lock: { no_item: string | null; no_batch: string | null; last: boolean } | null; back: { id: number; no_item: string; note: string | null; nilai: string } | null;
    bank: string; no_rekening: string; nama_rekening: string; own: { no_item: string; nilai: string; ket: string; doc: { name: string; href: string } | null } | null };
const props = defineProps<{ batch: { id: number; no_doc: string; tanggal_doc: string } | null; dept: { id: number; nama: string }; periode: string; periods: { value: string; label: string }[]; rows: Row[];
    hidden: number; today: string }>();
const edit = !!props.batch;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const active = computed(() => props.rows.filter(r => r.state !== 'lock'));
const locked = computed(() => props.rows.filter(r => r.state === 'lock'));

const form = useForm<Record<string, any>>({ departement: props.dept.id, periode: props.periode, biaya: {} as Record<number, string>, ket: {} as Record<number, string>, bank: {} as Record<number, string>,
    no_rekening: {} as Record<number, string>, nama_rekening: {} as Record<number, string>, doc: {} as Record<number, File> });
const files = reactive<Record<number, File | null>>({});
for (const r of props.rows) {
    // Item ditolak yang diajukan ulang memakai nominal pengajuan sebelumnya sebagai nilai awal (seperti Sendigs).
    form.biaya[r.id] = r.own?.nilai ?? r.back?.nilai ?? '';
    form.ket[r.id] = r.own?.ket ?? '';
    form.bank[r.id] = r.bank;
    form.no_rekening[r.id] = r.no_rekening;
    form.nama_rekening[r.id] = r.nama_rekening;
}
const chosen = computed(() => active.value.filter(r => num(form.biaya[r.id]) > 0));
const total = computed(() => chosen.value.reduce((s, r) => s + num(form.biaya[r.id]), 0));
const over = (r: Row) => num(form.biaya[r.id]) > num(r.nilai);
// Hanya item yang dipilih yang dikirim; payload dibentuk di transform supaya isian baris lain tidak hilang bila server menolak.
form.transform(d => {
    const ids = chosen.value.map(r => r.id);
    const only = (k: string) => Object.fromEntries(ids.map(id => [id, d[k][id]]));
    return { departement: d.departement, periode: d.periode, biaya: only('biaya'), ket: only('ket'), bank: only('bank'), no_rekening: only('no_rekening'), nama_rekening: only('nama_rekening'),
        doc: Object.fromEntries(ids.filter(id => files[id]).map(id => [id, files[id] as File])) };
});
const snap = () => JSON.stringify([form.biaya, form.ket, form.bank, form.no_rekening, form.nama_rekening, Object.keys(files).filter(k => files[Number(k)])]);
const initial = snap();
const dirty = () => snap() !== initial;
const guard = useLeaveGuard(dirty);
const error = ref('');
const closeError = ref('');
const confirmOpen = ref(false);
const closing = ref<{ id: number; no: string } | null>(null);
const closeForm = useForm({ note: '' });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['biaya', 'ket', 'bank', 'no_rekening', 'nama_rekening', 'doc', 'periode', 'departement', 'nomor', 'id'].map(k => err(k)).filter(Boolean));
const pick = (r: Row) => (e: Event) => { files[r.id] = (e.target as HTMLInputElement).files?.[0] ?? null; };
const itemNo = (r: Row) => (r.own ? r.own.no_item : num(form.biaya[r.id]) > 0 ? 'Nomor saat disimpan' : 'Otomatis saat biaya diisi');
const removed = computed(() => (edit ? props.rows.filter(r => r.own && !(num(form.biaya[r.id]) > 0)).map(r => r.own!.no_item) : []));

function changePeriode(e: Event) {
    const v = (e.target as HTMLSelectElement).value;
    if (dirty() && !window.confirm('Mengganti periode memuat ulang daftar item dan mengosongkan isian. Lanjutkan?')) { (e.target as HTMLSelectElement).value = props.periode; return; }
    guard.release();
    router.get(appUrl('/pengajuan-periodik/create'), { dept: props.dept.id, periode: v });
}
function check(): string {
    if (!chosen.value.length) return 'Isi perkiraan biaya minimal satu item sebelum menyimpan.';
    for (const r of chosen.value) {
        if (over(r)) return `Perkiraan biaya "${r.nama}" tidak boleh melebihi budget (${rupiah(num(r.nilai))}).`;
        if (!String(form.bank[r.id]).trim()) return `Bank "${r.nama}" wajib diisi.`;
        if (!/^[0-9][0-9 .\-]{2,49}$/.test(String(form.no_rekening[r.id]).trim())) return `Nomor rekening "${r.nama}" tidak valid.`;
        if (!String(form.nama_rekening[r.id]).trim()) return `Nama rekening "${r.nama}" wajib diisi.`;
    }
    return '';
}
function ask() { error.value = check(); if (!error.value) confirmOpen.value = true; }
// Dialog ringkasan di atas adalah satu-satunya konfirmasi; hasil simpan tampil lewat pesan sukses layout, galat server tampil di bawah form.
function save() {
    confirmOpen.value = false;
    guard.release();
    form.post(appUrl(edit ? `/pengajuan-periodik/${props.batch!.id}` : '/pengajuan-periodik'), { forceFormData: true, preserveScroll: true, onError: () => guard.arm() });
}
function sendClose() {
    closeError.value = '';
    if (!closeForm.note.trim()) { closeError.value = 'Alasan wajib diisi.'; return; }
    guard.release();
    return confirmation.form(closeForm, 'post', `/pengajuan-periodik/item/${closing.value!.id}/tutup`, { title: `Tutup item ${closing.value!.no}?`, text: 'Item tidak akan diajukan ulang.', confirmLabel: 'Ya, tutup', danger: true },
        { preserveScroll: true, onSuccess: () => { closing.value = null; router.reload(); }, onError: () => guard.arm() });
}
</script>

<template>
    <Head :title="edit ? `Edit Batch ${batch!.no_doc}` : 'Pengajuan Pembayaran Periodik'" /><AppLayout title="Pengajuan Pembayaran Periodik" full-width>
        <PageHead title="Pengajuan Pembayaran Periodik" :description="edit ? `Edit ${batch!.no_doc}` : 'Buat batch baru'"><Link class="btn btn-ghost" :href="appUrl('/pengajuan-periodik')">← Kembali ke daftar pengajuan</Link></PageHead>
        <form class="batch-card pf-form" @submit.prevent="ask">
            <div class="pf-grid">
                <label class="fld"><span>Departemen <i aria-hidden="true">*</i></span><input :value="dept.nama" readonly aria-readonly="true" /><small class="hint">{{ edit ? 'Departemen batch tidak bisa diubah.' : 'Dipilih dari tombol + New di daftar pengajuan.' }}</small></label>
                <label class="fld"><span>Periode pembayaran <i aria-hidden="true">*</i></span>
                    <select v-if="!edit" :value="periode" aria-label="Periode pembayaran" @change="changePeriode"><option v-for="p in periods" :key="p.value" :value="p.value">{{ p.label }}</option></select>
                    <input v-else :value="periodeLabel(periode)" readonly aria-readonly="true" /><small class="hint">{{ edit ? 'Periode batch tidak bisa diubah.' : 'Bulan ini sampai dua bulan ke depan.' }}</small></label>
                <label class="fld"><span>No. Batch</span><input :value="batch?.no_doc ?? 'Auto (BP-yymm-NNN)'" readonly aria-readonly="true" /><small class="hint">No. item dibuat otomatis per item (PI-YYYY-NNNNN).</small></label>
                <label class="fld"><span>Tanggal</span><input :value="tanggal(batch?.tanggal_doc ?? today)" readonly aria-readonly="true" /></label>
            </div>

            <div class="pf-wrap"><table class="pf-table">
                <thead><tr><th class="c">#</th><th>No. Item</th><th>Deskripsi</th><th>Jadwal Pembayaran</th><th class="r">Budget</th><th class="r">Perkiraan Biaya</th><th>Keterangan</th><th>Dokumen</th><th>Bank / No Rek / Nama</th></tr></thead>
                <tbody>
                    <tr v-if="!rows.length"><td colspan="9" class="c">Tidak ada item aktif untuk departemen ini.</td></tr>
                    <tr v-for="(r, i) in active" :key="r.id" :class="{ picked: num(form.biaya[r.id]) > 0 }">
                        <td class="c">{{ i + 1 }}</td>
                        <td class="nw"><span :class="r.own ? 'code' : 'muted'">{{ itemNo(r) }}</span></td>
                        <td class="wide"><b>{{ r.nama }}</b><small class="sub">{{ r.coa }}<template v-if="r.tahunan"> · <span class="chip">Tahunan</span></template></small>
                            <small v-if="r.tag" class="sub"><span class="chip">{{ r.tag }}</span></small>
                            <template v-if="r.back"><small class="sub bad">Ditolak di {{ r.back.no_item }}<template v-if="r.back.note">: {{ r.back.note }}</template></small><button type="button" class="pf-x" @click="closing = { id: r.back.id, no: r.back.no_item }; closeForm.note = ''; closeError = ''">Tidak diajukan ulang</button></template></td>
                        <td class="nw">{{ r.jadwal }}</td>
                        <td class="r nw">{{ num(r.nilai).toLocaleString('id-ID') }}</td>
                        <td class="in"><DecimalMoneyInput v-model="form.biaya[r.id]" :max-digits="13" :decimals="2" :aria-invalid="over(r)" :aria-label="`Perkiraan biaya ${r.nama}`" /><small v-if="over(r)" class="sub bad">Melebihi budget</small></td>
                        <td class="in"><input v-model="form.ket[r.id]" maxlength="400" placeholder="Keterangan" :aria-label="`Keterangan ${r.nama}`" /></td>
                        <td class="in"><input type="file" accept=".pdf,.jpg,.jpeg,.png" :aria-label="`Dokumen ${r.nama}`" @change="pick(r)($event)" /><a v-if="r.own?.doc" :href="appUrl(r.own.doc.href)" class="file-dl code">{{ r.own.doc.name }}</a></td>
                        <td class="in bank"><input v-model="form.bank[r.id]" maxlength="100" placeholder="Nama bank" :aria-label="`Bank ${r.nama}`" /><input v-model="form.no_rekening[r.id]" maxlength="50" placeholder="No rekening" :aria-label="`Nomor rekening ${r.nama}`" />
                            <input v-model="form.nama_rekening[r.id]" maxlength="100" placeholder="Nama pemilik" :aria-label="`Nama rekening ${r.nama}`" /></td>
                    </tr>
                    <tr v-for="r in locked" :key="r.id" class="lock">
                        <td class="c">—</td><td class="nw code">{{ r.lock?.no_item ?? '—' }}</td>
                        <td class="wide"><b>{{ r.nama }}</b><small class="sub">{{ r.coa }}</small><small class="sub"><span class="chip">{{ r.lock?.last ? 'Pembayaran terakhir sedang menunggu approval' : `Sudah diajukan di periode ini${r.lock?.no_item ? ` (${r.lock.no_item})` : ''}` }}</span></small></td>
                        <td class="nw">{{ r.jadwal }}</td><td class="r nw">{{ num(r.nilai).toLocaleString('id-ID') }}</td><td colspan="4" class="muted">Terkunci</td>
                    </tr>
                </tbody>
                <tfoot><tr><td colspan="5" class="r"><b>Total ({{ chosen.length }} dari {{ active.length }} item)</b></td><td class="r nw"><b>{{ rupiah(total) }}</b></td><td colspan="3"></td></tr></tfoot>
            </table></div>
            <p v-if="hidden" class="pf-note">{{ hidden }} item tidak ditampilkan (nonaktif, masa berlaku habis, atau sudah ditutup). Lihat di <Link :href="appUrl('/budget-periodik')">Budget Pembayaran Periodik</Link>.</p>

            <p v-if="error" class="error pf-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error pf-pad" role="alert">{{ m }}</p>
            <div class="pf-foot"><span class="pf-total">Total: <b>{{ rupiah(total) }}</b> dari {{ chosen.length }} item</span><Link class="btn btn-outline" :href="appUrl('/pengajuan-periodik')">Batal</Link>
                <button type="submit" class="btn btn-accent" :disabled="confirming || form.processing || !chosen.length">{{ edit ? 'Simpan perubahan' : 'Simpan' }}</button></div>
        </form>

        <ConfirmDialog v-if="confirmOpen" :title="edit ? `Simpan perubahan ${batch!.no_doc}?` : `Ajukan ${chosen.length} item untuk approval?`" :confirm-label="edit ? 'Simpan perubahan' : 'Ajukan'" :busy="form.processing" size="wide" @cancel="confirmOpen = false" @confirm="save">
            <p class="pf-cap">{{ dept.nama }} · periode {{ periodeLabel(periode) }}<template v-if="edit"> · {{ batch!.no_doc }}</template></p>
            <div class="pf-wrap"><table class="pf-sum"><thead><tr><th>No. Item</th><th>Deskripsi</th><th>Dokumen</th><th class="r">Perkiraan biaya</th></tr></thead>
                <tbody><tr v-for="r in chosen" :key="r.id"><td class="nw"><span :class="r.own ? 'code' : 'muted'">{{ r.own ? r.own.no_item : 'Nomor saat disimpan' }}</span></td><td>{{ r.nama }}<small v-if="form.ket[r.id]" class="sub">{{ form.ket[r.id] }}</small></td>
                    <td>{{ files[r.id]?.name ?? r.own?.doc?.name ?? '—' }}</td><td class="r nw">{{ rupiah(num(form.biaya[r.id])) }}</td></tr></tbody></table></div>
            <p class="pf-cap"><b>Total {{ rupiah(total) }}</b> dari {{ chosen.length }} item.<template v-if="removed.length"> Dikeluarkan dari batch: {{ removed.join(', ') }}.</template></p>
            <p class="pf-cap muted">Setelah disimpan, setiap item menunggu approval. Item yang disetujui lanjut ke Request Payment.</p>
        </ConfirmDialog>
        <ConfirmDialog v-if="closing" :title="`Tutup item ${closing.no}`" confirm-label="Tutup item" danger :busy="closeForm.processing || confirming" @cancel="closing = null" @confirm="sendClose">
            <label class="fld">Alasan tidak diajukan ulang <span class="req">*</span><textarea v-model="closeForm.note" rows="3" maxlength="500" @input="closeError = ''" /></label>
            <p v-if="closeError || closeForm.errors.note" class="error" role="alert">{{ closeError || closeForm.errors.note }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pf-form { padding: 16px; }
.pf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; margin-bottom: 18px; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld select, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.hint { font-weight: 400; color: var(--ink-70); }
.pf-wrap { overflow-x: auto; }
.pf-table { width: 100%; min-width: 1180px; border-collapse: collapse; }
.pf-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; white-space: nowrap; }
.pf-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pf-table tfoot td { background: var(--navy-50); }
.pf-table tr.picked td { background: #FBF7EA; }
.pf-table .c { text-align: center; width: 48px; } .pf-table .r { text-align: right; } .pf-table .nw { white-space: nowrap; } .pf-table .wide { min-width: 220px; }
.pf-table td.in { min-width: 150px; } .pf-table td.in input { margin: 0; width: 100%; }
.pf-table td.bank { min-width: 190px; } .pf-table td.bank input + input { margin-top: 6px; }
.pf-table .sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); font-weight: 400; }
.pf-table .bad { color: #9C2636; }
.chip { display: inline-block; padding: 1px 8px; border-radius: 999px; background: var(--navy-50); color: var(--navy); font-size: 11px; font-weight: 600; }
.pf-table tr.lock td { background: #F6F8FB; color: var(--ink-70); }
.pf-x { box-sizing: border-box; display: block; min-height: 28px; margin: 6px 0 0; padding: 2px 10px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; cursor: pointer; }
.pf-note { margin: 10px 0 0; font-size: 13px; color: var(--ink-70); }
.pf-pad { margin: 12px 0 0; }
.pf-foot { position: sticky; bottom: 0; z-index: 5; display: flex; justify-content: flex-end; align-items: center; gap: 8px; margin: 18px -16px -16px; padding: 12px 16px; background: #fff; border-top: 1px solid var(--line); }
.pf-total { margin-right: auto; font-size: 13px; color: var(--ink-70); }
.pf-total b { color: var(--ink); }
.pf-sum { width: 100%; min-width: 520px; border-collapse: collapse; }
.pf-sum th { padding: 7px 8px; background: var(--navy-50); color: var(--navy); font-size: 12px; text-align: left; }
.pf-sum td { padding: 7px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pf-sum .r { text-align: right; } .pf-sum .nw { white-space: nowrap; }
.pf-sum .sub { display: block; font-size: 11px; color: var(--ink-70); }
.pf-cap { margin: 8px 0; font-size: 13px; }
@media (max-width: 900px) { .pf-grid { grid-template-columns: 1fr; } }
</style>
