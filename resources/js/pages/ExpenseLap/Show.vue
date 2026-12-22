<script setup lang="ts">
// Detail Expense (RE expense view): informasi, transfer, baris realisasi dengan bukti, status approval, riwayat. Approver melihat panel keputusan:
// Setujui atau Tolak (wajib beralasan). Edit dan Batalkan hanya untuk pembuat saat dokumen masih menunggu Finance atau ditolak.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import DocList from '../../components/DocList.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type E = { id: number; no_doc: string; jenis: string; jenis_label: string; no_kasbon: string | null; tgl_doc: string; informasi: string; bank: string | null; no_rekening: string | null; nama_rekening: string | null;
    total_kasbon: string; total_expense: string; ppn: string; pph: string; pph_jenis: string; selisih: string; keterangan_selisih: string | null; selisih_note: string | null; rp?: RpStateInfo | null; phase: string; phase_label: string; nama: string | null; created_date: string;
    app_finance_by: number | null; app_finance_date: string | null; catatan_finance: string | null; app_management_by: number | null; app_management_date: string | null; catatan_management: string | null;
    tolak_by: number | null; tolak_date: string | null; tolak_alasan: string | null; closed_by: number | null; closed_date: string | null; alasan_close: string | null;
    lines: { id: number; tanggal: string; deskripsi: string; qty: string; harga: string; total: string; coa: string; nm_coa: string; keterangan: string | null; spesifikasi: string | null; kena_pph: boolean; kasbon_qty: string | null; kasbon_harga: string | null; bukti: { name: string; href: string }[] }[];
    log: Log[]; people: Record<string, string> };
const props = defineProps<{ expense: E; can: { edit: boolean; cancel: boolean; decide: 'finance' | 'management' | null } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const who = (id: string | number | null) => (id ? props.expense.people[String(id)] ?? `User #${id}` : '—');
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : phase === 'dibatalkan' ? 'st-batal' : 'st-menunggu');
const fmt = (v: string | number) => (Number(v) || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

const cancelling = ref(false);
const cancelForm = useForm({ alasan: '' });
const cancelError = ref('');
function sendCancel() {
    cancelError.value = '';
    if (!cancelForm.alasan.trim()) { cancelError.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(cancelForm, 'post', `/expense/${props.expense.id}/batal`, { title: `Batalkan expense ${props.expense.no_doc}?`,
        text: 'Dokumen dibatalkan dan tidak dapat dibuka kembali; kasbon yang dilaporkan dilepas.', confirmLabel: 'Ya, batalkan', danger: true }, { preserveScroll: true });
}

// Panel keputusan approver.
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
    return confirmation.visit('post', `/approval/expense/${level()}/${props.expense.id}/setuju`, { catatan: catatan.value.trim() }, { title: `Setujui expense ${props.expense.no_doc}?`,
        text: level() === 'finance' ? 'Dokumen diteruskan ke approval Management.' : 'Dokumen menjadi Disetujui.', confirmLabel: 'Ya, setujui' }, { preserveScroll: true });
}
function tolak() {
    if (!alasan.value.trim()) { error.value = 'Alasan tolak harus diisi.'; return; }
    error.value = '';
    return confirmation.visit('post', `/approval/expense/${level()}/${props.expense.id}/tolak`, { alasan: alasan.value.trim() }, { title: `Tolak expense ${props.expense.no_doc}?`,
        text: 'Pengaju dapat merevisi dan mengajukan ulang dari approval Finance.', confirmLabel: 'Ya, tolak', danger: true }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Expense ${expense.no_doc}`" /><AppLayout title="Expense" full-width>
        <PageHead :title="`${expense.jenis_label} ${expense.no_doc}`" :description="expense.informasi">
            <Link class="btn btn-ghost" :href="appUrl(can.decide ? `/approval/expense/${can.decide}` : '/expense')">← Kembali</Link>
            <a class="btn btn-outline" :href="appUrl(`/expense/${expense.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <Link v-if="can.edit" class="btn btn-outline" :href="appUrl(`/expense/${expense.id}/edit`)">{{ expense.phase === 'menunggu_finance' ? 'Edit' : 'Revisi' }}</Link>
            <button v-if="can.cancel" type="button" class="btn btn-outline danger" @click="cancelling = true; cancelForm.alasan = ''; cancelError = ''">Batalkan</button>
        </PageHead>
        <p v-if="expense.phase === 'dibatalkan'" class="notice"><span><b>Dibatalkan</b> oleh {{ who(expense.closed_by) }} pada {{ stamp(expense.closed_date) }}. Alasan: {{ expense.alasan_close }}</span></p>
        <p v-if="expense.phase.startsWith('ditolak')" class="ex-reject" role="alert"><b>Alasan Penolakan!</b> {{ expense.tolak_alasan }} <small>({{ who(expense.tolak_by) }}, {{ stamp(expense.tolak_date) }})</small></p>

        <div class="stack sd">
            <section class="panel">
                <h2 class="sd-h">Informasi</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">No. Dokumen</span><div class="static code">{{ expense.no_doc }}</div></div>
                    <div class="sd-row"><span class="sd-l">Status</span><div class="static"><span class="badge" :class="pill(expense.phase)">{{ expense.phase_label }}</span><RpState :rp="expense.rp" /></div></div>
                    <div class="sd-row"><span class="sd-l">Jenis</span><div class="static">{{ expense.jenis_label }}</div></div>
                    <div v-if="expense.no_kasbon" class="sd-row"><span class="sd-l">No. Kasbon</span><div class="static code">{{ expense.no_kasbon }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Pemohon</span><div class="static">{{ expense.nama || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tanggal</span><div class="static">{{ tanggal(expense.tgl_doc) }}</div></div>
                    <div class="sd-row sd-full"><span class="sd-l">Informasi</span><div class="static">{{ expense.informasi }}</div></div>
                </div>
            </section>
            <section v-if="expense.bank || expense.no_rekening || expense.nama_rekening" class="panel">
                <h2 class="sd-h">Transfer ke</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">Bank</span><div class="static">{{ expense.bank || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nomor Rekening</span><div class="static">{{ expense.no_rekening || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Rekening</span><div class="static">{{ expense.nama_rekening || '—' }}</div></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Detail Realisasi</h2>
                <div class="sd-wrap"><table class="sd-table">
                    <thead><tr><th class="c">No.</th><th>Tanggal</th><th>Deskripsi</th><th>COA</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Total</th><th>Bukti</th></tr></thead>
                    <tbody><tr v-for="(l, n) in expense.lines" :key="l.id"><td class="c">{{ n + 1 }}</td><td>{{ tanggal(l.tanggal) }}</td>
                        <td>{{ l.deskripsi }}<small v-if="l.spesifikasi" class="sub">Spesifikasi: {{ l.spesifikasi }}</small><small v-if="l.kasbon_qty !== null" class="sub">Kasbon awal: {{ fmt(l.kasbon_qty) }} x {{ fmt(l.kasbon_harga ?? 0) }}</small><small v-if="l.kena_pph" class="sub">Kena PPh</small><small v-if="l.keterangan" class="sub">{{ l.keterangan }}</small></td><td>{{ l.coa }} - {{ l.nm_coa }}</td>
                        <td class="r">{{ fmt(l.qty) }}</td><td class="r">{{ fmt(l.harga) }}</td><td class="r">{{ fmt(l.total) }}</td><td><DocList :documents="l.bukti" /></td></tr></tbody>
                    <tfoot>
                        <tr><td colspan="6" class="r"><b>Total Expense</b></td><td class="r"><b>{{ fmt(expense.total_expense) }}</b></td><td></td></tr>
                        <template v-if="Number(expense.ppn) || Number(expense.pph)"><tr><td colspan="6" class="r">PPN</td><td class="r">{{ fmt(expense.ppn) }}</td><td></td></tr>
                            <tr><td colspan="6" class="r">PPh {{ expense.pph_jenis }} (dipotong)</td><td class="r">{{ fmt(expense.pph) }}</td><td></td></tr>
                            <tr><td colspan="6" class="r">Total Dibayar ke Vendor (Realisasi + PPN)</td><td class="r">{{ fmt(Number(expense.total_expense) + Number(expense.ppn)) }}</td><td></td></tr></template>
                        <template v-if="expense.jenis === 'kasbon'">
                            <tr><td colspan="6" class="r"><b>Total Kasbon</b></td><td class="r"><b>{{ fmt(expense.total_kasbon) }}</b></td><td></td></tr>
                            <tr><td colspan="6" class="r"><b>Selisih (Kasbon - Expense)</b></td><td class="r"><b>{{ fmt(expense.selisih) }}</b></td><td>{{ expense.selisih_note || '' }}</td></tr>
                        </template>
                    </tfoot>
                </table></div>
                <p v-if="expense.keterangan_selisih" class="ex-sel"><b>Keterangan selisih:</b> {{ expense.keterangan_selisih }}</p>
                <p class="ex-sum">Total expense <b>{{ rupiah(Number(expense.total_expense)) }}</b></p>
            </section>
            <section class="panel">
                <h2 class="sd-h">Status Approval</h2>
                <div class="ex-appr">
                    <div class="sd-box"><div class="sd-box-t">Finance</div>
                        <p v-if="expense.app_finance_by" class="ok">Disetujui oleh {{ who(expense.app_finance_by) }} · {{ stamp(expense.app_finance_date) }}</p>
                        <span v-else-if="expense.phase === 'menunggu_finance'" class="sd-pill">Waiting</span><span v-else class="muted">—</span>
                        <p v-if="expense.catatan_finance" class="muted">Catatan: {{ expense.catatan_finance }}</p></div>
                    <div class="sd-box"><div class="sd-box-t">Management</div>
                        <p v-if="expense.app_management_by" class="ok">Disetujui oleh {{ who(expense.app_management_by) }} · {{ stamp(expense.app_management_date) }}</p>
                        <span v-else-if="expense.phase === 'menunggu_management'" class="sd-pill">Waiting</span><span v-else class="muted">—</span>
                        <p v-if="expense.catatan_management" class="muted">Catatan: {{ expense.catatan_management }}</p></div>
                </div>
                <template v-if="can.decide">
                    <div class="ex-decide">
                        <h3>Keputusan {{ label() }}</h3>
                        <div v-if="!rejecting" class="ex-field"><label for="ex-cat">Catatan (opsional)</label><input id="ex-cat" v-model="catatan" maxlength="1000" placeholder="Catatan persetujuan" /></div>
                        <div v-else class="ex-field ex-red"><label for="ex-alasan">Alasan tolak <em>(wajib)</em></label>
                            <textarea id="ex-alasan" ref="alasanBox" v-model="alasan" rows="3" maxlength="1000" placeholder="Jelaskan alasan dokumen ini ditolak" :aria-invalid="!!error" /></div>
                        <p v-if="error" class="error" role="alert">{{ error }}</p>
                        <div class="ex-btns">
                            <template v-if="!rejecting"><button type="button" class="btn btn-outline danger" :disabled="confirming" @click="startReject">Tolak</button>
                                <button type="button" class="btn btn-primary primary" :disabled="confirming" @click="setuju">Setujui</button></template>
                            <template v-else><button type="button" class="btn btn-outline" @click="cancelReject">Batal</button>
                                <button type="button" class="btn btn-primary primary ex-solid" :disabled="confirming" @click="tolak">Konfirmasi tolak</button></template>
                        </div>
                    </div>
                </template>
            </section>
            <section class="panel">
                <h2 class="sd-h">Riwayat</h2>
                <ol class="ex-log"><li v-for="(l, i) in expense.log" :key="i"><b>{{ l.label }}</b><small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ex-note">{{ l.note }}</span></li></ol>
            </section>
        </div>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan expense ${expense.no_doc}`" confirm-label="Batalkan expense" danger :busy="cancelForm.processing || confirming" @cancel="cancelling = false" @confirm="sendCancel">
            <label class="ex-field">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="cancelForm.alasan" rows="4" maxlength="1000" placeholder="Mengapa dokumen ini dibatalkan?" :aria-invalid="!!(cancelError || cancelForm.errors.alasan)" @input="cancelError = ''" /></label>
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
.ex-reject { margin: 12px 0 0; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.sd-wrap { overflow-x: auto; }
.sd-table { width: 100%; min-width: 900px; border-collapse: collapse; }
.sd-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.sd-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.sd-table tfoot td { background: var(--navy-50); }
.sd-table .c { text-align: center; width: 56px; } .sd-table .r { text-align: right; }
.sd-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; }
.ex-sel { margin: 10px 0 0; font-size: 13px; }
.ex-sum { margin: 8px 0 0; font-size: 13px; color: var(--ink-70); }
.ex-appr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.sd-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 6px; background: #F6F8FB; display: grid; gap: 8px; justify-items: start; align-content: start; }
.sd-box-t { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-70); }
.sd-box p { margin: 0; }
.sd-box .ok { color: #17623A; }
.sd-pill { padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; background: #E8A317; }
.ex-decide { margin-top: 16px; padding: 14px; border: 1px solid var(--line); border-radius: 8px; display: grid; gap: 12px; }
.ex-decide h3 { margin: 0; font-size: 14px; color: var(--navy); }
.ex-field { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.ex-field input, .ex-field textarea { margin: 0; width: 100%; }
.ex-red { padding: 12px; background: #FBEDEF; border: 1px solid #E3B4BA; border-radius: 8px; }
.ex-red label { color: #9C2636; }
.ex-red em { font-weight: 400; font-style: normal; }
.ex-btns { display: flex; justify-content: flex-end; gap: 8px; }
.ex-solid { background: #9C2636; border-color: #9C2636; }
.ex-log { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.ex-log li { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding-left: 12px; border-left: 3px solid var(--line); }
.ex-log small { color: var(--ink-70); text-align: right; }
.ex-note { grid-column: 1 / -1; margin-top: 2px; font-size: 13px; overflow-wrap: anywhere; }
@media (max-width: 860px) { .sd-grid, .ex-appr { grid-template-columns: 1fr; } .sd-row { grid-template-columns: 1fr; gap: 4px; } }
</style>
