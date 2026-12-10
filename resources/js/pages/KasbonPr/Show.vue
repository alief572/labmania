<script setup lang="ts">
// Detail Kasbon (RE expense kasbon_view / kasbon_form_detail): informasi, transfer, item, dokumen, riwayat. Approver melihat panel keputusan: Finance memilih COA lalu Setujui,
// Management Setujui; Tolak wajib beralasan. Edit dan Batalkan hanya untuk pembuat saat kasbon masih menunggu Finance atau ditolak.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import DocList from '../../components/DocList.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type K = { id: number; no_doc: string; jenis: string; jenis_label: string; no_pr: string; tgl_doc: string; keperluan: string; keterangan: string; nominal: string; nilai_pr: string; alasan_lebih: string | null;
    bank: string; no_rekening: string; nama_rekening: string; coa: string | null; nm_coa: string | null; phase: string; phase_label: string; nama: string | null; dept_name: string | null; created_date: string;
    app_finance_by: number | null; app_finance_date: string | null; catatan_finance: string | null; app_management_by: number | null; app_management_date: string | null; catatan_management: string | null;
    tolak_by: number | null; tolak_date: string | null; tolak_alasan: string | null; closed_by: number | null; closed_date: string | null; alasan_close: string | null;
    lines: { id: number; nm_barang: string; spec: string | null; qty: string; unit: string | null; harga: string; total: string }[]; lampiran: { name: string; href: string }[];
    pr_documents: { name: string; href: string }[]; log: Log[]; people: Record<string, string> };
const props = defineProps<{ kasbon: K; can: { edit: boolean; cancel: boolean; decide: 'finance' | 'management' | null } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const who = (id: string | number | null) => (id ? props.kasbon.people[String(id)] ?? `User #${id}` : '—');
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : phase === 'dibatalkan' ? 'st-batal' : 'st-menunggu');
const fmt = (v: string | number) => (Number(v) || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

const cancelling = ref(false);
const cancelForm = useForm({ alasan: '' });
const cancelError = ref('');
function sendCancel() {
    cancelError.value = '';
    if (!cancelForm.alasan.trim()) { cancelError.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(cancelForm, 'post', `/kasbon-pr/${props.kasbon.id}/batal`, { title: `Batalkan kasbon ${props.kasbon.no_doc}?`,
        text: 'Kasbon dibatalkan dan PR dapat dibuatkan kasbon baru. Tindakan ini tidak dapat dibuka kembali.', confirmLabel: 'Ya, batalkan', danger: true }, { preserveScroll: true });
}

// Panel keputusan approver.
const coa = ref('');
const coaLabel = ref('');
const catatan = ref('');
const alasan = ref('');
const rejecting = ref(false);
const error = ref('');
const alasanBox = ref<HTMLTextAreaElement | null>(null);
const level = () => props.can.decide as 'finance' | 'management';
const label = () => (level() === 'finance' ? 'Finance' : 'Management');
async function startReject() { rejecting.value = true; error.value = ''; await nextTick(); alasanBox.value?.focus(); }
function cancelReject() { rejecting.value = false; alasan.value = ''; error.value = ''; }
function setuju() {
    error.value = '';
    if (level() === 'finance' && !coa.value) { error.value = 'COA kasbon harus dipilih Finance sebelum menyetujui.'; return; }
    return confirmation.visit('post', `/approval/kasbon-pr/${level()}/${props.kasbon.id}/setuju`, { coa: coa.value, catatan: catatan.value.trim() }, { title: `Setujui kasbon ${props.kasbon.no_doc}?`,
        text: level() === 'finance' ? 'Kasbon diteruskan ke approval Management dengan COA yang dipilih.' : 'Kasbon menjadi Approved dan lanjut ke tahap Request Payment.', confirmLabel: 'Ya, setujui' }, { preserveScroll: true });
}
function tolak() {
    if (!alasan.value.trim()) { error.value = 'Alasan tolak harus diisi.'; return; }
    error.value = '';
    return confirmation.visit('post', `/approval/kasbon-pr/${level()}/${props.kasbon.id}/tolak`, { alasan: alasan.value.trim() }, { title: `Tolak kasbon ${props.kasbon.no_doc}?`,
        text: 'Pengaju dapat merevisi dan mengajukan ulang dari approval Finance.', confirmLabel: 'Ya, tolak', danger: true }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Kasbon ${kasbon.no_doc}`" /><AppLayout title="Kasbon" full-width>
        <PageHead :title="`Kasbon ${kasbon.no_doc}`" :description="`PR ${kasbon.no_pr} · ${kasbon.keperluan}`">
            <Link class="btn btn-ghost" :href="appUrl(can.decide ? `/approval/kasbon-pr/${can.decide}` : '/kasbon-pr')">← Kembali</Link>
            <a class="btn btn-outline" :href="appUrl(`/kasbon-pr/${kasbon.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <Link v-if="can.edit" class="btn btn-outline" :href="appUrl(`/kasbon-pr/${kasbon.id}/edit`)">{{ kasbon.phase === 'menunggu_finance' ? 'Edit' : 'Revisi' }}</Link>
            <button v-if="can.cancel" type="button" class="btn btn-outline danger" @click="cancelling = true; cancelForm.alasan = ''; cancelError = ''">Batalkan</button>
        </PageHead>
        <p v-if="kasbon.phase === 'dibatalkan'" class="notice"><span><b>Dibatalkan</b> oleh {{ who(kasbon.closed_by) }} pada {{ stamp(kasbon.closed_date) }}. Alasan: {{ kasbon.alasan_close }}</span></p>
        <p v-if="kasbon.phase.startsWith('ditolak')" class="ks-reject" role="alert"><b>Alasan Penolakan!</b> {{ kasbon.tolak_alasan }} <small>({{ who(kasbon.tolak_by) }}, {{ stamp(kasbon.tolak_date) }})</small></p>

        <div class="stack sd">
            <section class="panel">
                <h2 class="sd-h">Informasi Kasbon</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">No. Kasbon</span><div class="static code">{{ kasbon.no_doc }}</div></div>
                    <div class="sd-row"><span class="sd-l">Status</span><div class="static"><span class="badge" :class="pill(kasbon.phase)">{{ kasbon.phase_label }}</span></div></div>
                    <div class="sd-row"><span class="sd-l">No. PR</span><div class="static code">{{ kasbon.no_pr }} <MetodeChip kind="jenis" :value="kasbon.jenis" :label="kasbon.jenis_label" /></div></div>
                    <div class="sd-row"><span class="sd-l">Departemen / Kategori</span><div class="static ks-up">{{ kasbon.dept_name || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Pembuat</span><div class="static">{{ kasbon.nama || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tanggal Kasbon</span><div class="static">{{ tanggal(kasbon.tgl_doc) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Keperluan</span><div class="static">{{ kasbon.keperluan }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nominal Kasbon</span><div class="static"><b>{{ rupiah(Number(kasbon.nominal)) }}</b> <small>(nilai PR {{ rupiah(Number(kasbon.nilai_pr)) }})</small></div></div>
                    <div class="sd-row"><span class="sd-l">COA</span><div class="static">{{ kasbon.coa ? `${kasbon.coa} - ${kasbon.nm_coa}` : 'Dipilih Finance saat approval' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Keterangan</span><div class="static">{{ kasbon.keterangan }}</div></div>
                    <div v-if="kasbon.alasan_lebih" class="sd-row sd-full"><span class="sd-l">Alasan melebihi nilai PR</span><div class="static">{{ kasbon.alasan_lebih }}</div></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Transfer ke</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">Bank</span><div class="static">{{ kasbon.bank }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nomor Rekening</span><div class="static">{{ kasbon.no_rekening }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Rekening</span><div class="static">{{ kasbon.nama_rekening }}</div></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Kasbon PR Non PO</h2>
                <div class="sd-wrap"><table class="sd-table">
                    <thead><tr><th class="c">No.</th><th>Material Name</th><th class="r">Qty</th><th>Unit</th><th class="r">Harga Satuan</th><th class="r">Total</th></tr></thead>
                    <tbody><tr v-for="(l, n) in kasbon.lines" :key="l.id"><td class="c">{{ n + 1 }}</td><td class="ks-up"><b>{{ l.nm_barang }}</b><small v-if="l.spec" class="sub">{{ l.spec }}</small></td><td class="r">{{ fmt(l.qty) }}</td><td>{{ l.unit || '—' }}</td><td class="r">{{ fmt(l.harga) }}</td><td class="r">{{ fmt(l.total) }}</td></tr></tbody>
                    <tfoot><tr><td colspan="5" class="r"><b>Grand Total</b></td><td class="r"><b>{{ fmt(kasbon.nominal) }}</b></td></tr></tfoot>
                </table></div>
                <div v-if="kasbon.lampiran.length || kasbon.pr_documents.length" class="ks-docs">
                    <div v-if="kasbon.lampiran.length"><span>Dokumen kasbon</span><DocList :documents="kasbon.lampiran" /></div>
                    <div v-if="kasbon.pr_documents.length"><span>Dokumen PR</span><DocList :documents="kasbon.pr_documents" /></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Status Approval</h2>
                <div class="ks-appr">
                    <div class="sd-box"><div class="sd-box-t">Finance</div>
                        <p v-if="kasbon.app_finance_by" class="ok">Disetujui oleh {{ who(kasbon.app_finance_by) }} · {{ stamp(kasbon.app_finance_date) }}</p>
                        <span v-else-if="kasbon.phase === 'menunggu_finance'" class="sd-pill">Waiting</span><span v-else class="muted">—</span>
                        <p v-if="kasbon.catatan_finance" class="muted">Catatan: {{ kasbon.catatan_finance }}</p></div>
                    <div class="sd-box"><div class="sd-box-t">Management</div>
                        <p v-if="kasbon.app_management_by" class="ok">Disetujui oleh {{ who(kasbon.app_management_by) }} · {{ stamp(kasbon.app_management_date) }}</p>
                        <span v-else-if="kasbon.phase === 'menunggu_management'" class="sd-pill">Waiting</span><span v-else class="muted">—</span>
                        <p v-if="kasbon.catatan_management" class="muted">Catatan: {{ kasbon.catatan_management }}</p></div>
                </div>
                <template v-if="can.decide">
                    <div class="ks-decide">
                        <h3>Keputusan {{ label() }}</h3>
                        <div v-if="level() === 'finance' && !rejecting" class="ks-field"><label>COA kasbon <i aria-hidden="true">*</i></label>
                            <CoaPicker v-model="coa" v-model:label="coaLabel" :url="`/approval/kasbon-pr/finance/coa`" required aria-label="COA kasbon" /></div>
                        <div v-if="!rejecting" class="ks-field"><label for="ks-cat">Catatan (opsional)</label><input id="ks-cat" v-model="catatan" maxlength="1000" placeholder="Catatan persetujuan" /></div>
                        <div v-else class="ks-field ks-red"><label for="ks-alasan">Alasan tolak <em>(wajib)</em></label>
                            <textarea id="ks-alasan" ref="alasanBox" v-model="alasan" rows="3" maxlength="1000" placeholder="Jelaskan alasan kasbon ini ditolak" :aria-invalid="!!error" /></div>
                        <p v-if="error" class="error" role="alert">{{ error }}</p>
                        <div class="ks-btns">
                            <template v-if="!rejecting"><button type="button" class="btn btn-outline danger" :disabled="confirming" @click="startReject">Tolak</button>
                                <button type="button" class="btn btn-primary primary" :disabled="confirming" @click="setuju">Setujui</button></template>
                            <template v-else><button type="button" class="btn btn-outline" @click="cancelReject">Batal</button>
                                <button type="button" class="btn btn-primary primary ks-solid" :disabled="confirming" @click="tolak">Konfirmasi tolak</button></template>
                        </div>
                    </div>
                </template>
            </section>
            <section class="panel">
                <h2 class="sd-h">Riwayat</h2>
                <ol class="ks-log"><li v-for="(l, i) in kasbon.log" :key="i"><b>{{ l.label }}</b><small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ks-note">{{ l.note }}</span></li></ol>
            </section>
        </div>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan kasbon ${kasbon.no_doc}`" confirm-label="Batalkan kasbon" danger :busy="cancelForm.processing || confirming" @cancel="cancelling = false" @confirm="sendCancel">
            <label class="ks-field">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="cancelForm.alasan" rows="4" maxlength="1000" placeholder="Mengapa kasbon ini dibatalkan?" :aria-invalid="!!(cancelError || cancelForm.errors.alasan)" @input="cancelError = ''" /></label>
            <p v-if="cancelError || cancelForm.errors.alasan" class="error" role="alert">{{ cancelError || cancelForm.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.sd { gap: 14px; margin-top: 14px; }
.sd > .panel { margin-top: 0; }
.sd-h { margin: 0 0 14px; padding: 0 0 8px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); border-bottom: 2px solid var(--navy); }
.sd-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 40px; }
.sd-row { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 12px; align-items: center; }
.sd-row.sd-full { grid-column: 1 / -1; align-items: start; }
.sd-l { font-size: 13px; font-weight: 700; }
.sd .static { margin: 0; }
.ks-up { text-transform: uppercase; }
.ks-reject { margin: 12px 0 0; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.sd-wrap { overflow-x: auto; }
.sd-table { width: 100%; min-width: 720px; border-collapse: collapse; }
.sd-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.sd-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.sd-table tfoot td { background: var(--navy-50); }
.sd-table .c { text-align: center; width: 56px; } .sd-table .r { text-align: right; }
.sd-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; text-transform: none; }
.ks-docs { display: flex; flex-wrap: wrap; gap: 24px; margin-top: 14px; font-size: 13px; }
.ks-docs > div { display: grid; gap: 6px; }
.ks-docs span { font-weight: 600; }
.ks-appr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.sd-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 6px; background: #F6F8FB; display: grid; gap: 8px; justify-items: start; align-content: start; }
.sd-box-t { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-70); }
.sd-box p { margin: 0; }
.sd-box .ok { color: #17623A; }
.sd-pill { padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; background: #E8A317; }
.ks-decide { margin-top: 16px; padding: 14px; border: 1px solid var(--line); border-radius: 8px; display: grid; gap: 12px; }
.ks-decide h3 { margin: 0; font-size: 14px; color: var(--navy); }
.ks-field { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.ks-field i { color: #C0392B; font-style: normal; }
.ks-field input, .ks-field textarea { margin: 0; width: 100%; }
.ks-red { padding: 12px; background: #FBEDEF; border: 1px solid #E3B4BA; border-radius: 8px; }
.ks-red label { color: #9C2636; }
.ks-red em { font-weight: 400; font-style: normal; }
.ks-btns { display: flex; justify-content: flex-end; gap: 8px; }
.ks-solid { background: #9C2636; border-color: #9C2636; }
.ks-log { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.ks-log li { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding-left: 12px; border-left: 3px solid var(--line); }
.ks-log small { color: var(--ink-70); text-align: right; }
.ks-note { grid-column: 1 / -1; margin-top: 2px; font-size: 13px; overflow-wrap: anywhere; }
@media (max-width: 860px) { .sd-grid, .ks-appr { grid-template-columns: 1fr; } .sd-row { grid-template-columns: 1fr; gap: 4px; } }
</style>
