<script setup lang="ts">
// Detail Kasbon (RE expense kasbon_view / kasbon_form_detail): informasi, transfer, item, dokumen, riwayat. Approver melihat panel keputusan: Finance memilih COA lalu Setujui,
// Management Setujui; Tolak wajib beralasan. Edit dan Batalkan hanya untuk pembuat saat kasbon masih menunggu Finance atau ditolak.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import DocList from '../../components/DocList.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type K = { id: number; no_doc: string; jenis: string; jenis_label: string; no_pr: string; tgl_doc: string; keperluan: string; keterangan: string; nominal: string; nilai_pr: string; alasan_lebih: string | null;
    bank: string; no_rekening: string; nama_rekening: string; coa: string | null; nm_coa: string | null; rp?: RpStateInfo | null; phase: string; phase_label: string; nama: string | null; dept_name: string | null; created_date: string;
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

// Panel keputusan approver.
const coa = ref(props.kasbon.coa ?? '');
const coaLabel = ref(props.kasbon.coa ? `${props.kasbon.coa} - ${props.kasbon.nm_coa}` : '');
const alasan = ref('');
const rejecting = ref(false);
const error = ref('');
const level = () => props.can.decide as 'finance' | 'management';
const label = () => (level() === 'finance' ? 'Finance' : 'Management');
function setuju() {
    error.value = '';
    if (level() === 'finance' && !coa.value) { error.value = 'COA kasbon harus dipilih Finance sebelum menyetujui.'; return; }
    return confirmation.visit('post', `/approval/kasbon-pr/${level()}/${props.kasbon.id}/setuju`, { coa: coa.value }, { title: `Setujui kasbon ${props.kasbon.no_doc}?`,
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
    <Head :title="`Kasbon ${kasbon.no_doc}`" /><AppLayout :title="can.decide ? `Approval Kasbon by ${label()}` : 'Kasbon'" full-width>
        <PageHead :title="can.decide ? `Approval Kasbon by ${label()}` : `Kasbon ${kasbon.no_doc}`" :description="`PR ${kasbon.no_pr} · ${kasbon.keperluan}`">
            <Link class="btn btn-ghost" :href="appUrl(can.decide ? `/approval/kasbon-pr/${can.decide}` : '/kasbon-pr')">← Kembali</Link>
        </PageHead>
        <p v-if="kasbon.phase === 'dibatalkan'" class="notice"><span><b>Dibatalkan</b> oleh {{ who(kasbon.closed_by) }} pada {{ stamp(kasbon.closed_date) }}. Alasan: {{ kasbon.alasan_close }}</span></p>
        <p v-if="kasbon.phase.startsWith('ditolak')" class="ks-reject" role="alert"><b>Alasan Penolakan!</b> {{ kasbon.tolak_alasan }} <small>({{ who(kasbon.tolak_by) }}, {{ stamp(kasbon.tolak_date) }})</small></p>

        <!-- Tata letak sama dengan form kasbon (RE expense kasbon_form): isian terkunci; Finance memilih COA di kolom COA, tombol Approve dan Reject di bawah. -->
        <form class="batch-card ks-form" @submit.prevent>
            <div class="ks-grid">
                <label class="fld"><span>No Dokumen</span><input :value="kasbon.no_doc" readonly aria-readonly="true" /></label>
                <div class="fld"><span>Status</span><div class="ks-doc"><span class="badge" :class="pill(kasbon.phase)">{{ kasbon.phase_label }}</span><RpState :rp="kasbon.rp" />
                    <small v-if="kasbon.app_finance_by" class="muted">&nbsp;Finance: {{ who(kasbon.app_finance_by) }} ({{ stamp(kasbon.app_finance_date) }})</small>
                    <small v-if="kasbon.app_management_by" class="muted">&nbsp;Management: {{ who(kasbon.app_management_by) }} ({{ stamp(kasbon.app_management_date) }})</small></div></div>
                <label class="fld"><span>Tanggal</span><input :value="tanggal(kasbon.tgl_doc)" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Keperluan</span><input :value="kasbon.keperluan" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Nominal Kasbon</span><input :value="`${fmt(kasbon.nominal)} (nilai PR ${fmt(kasbon.nilai_pr)})`" readonly aria-readonly="true" class="ks-ro" /></label>
                <div class="fld"><span>Dokumen 1</span><div class="ks-doc"><a v-if="kasbon.lampiran[0]" :href="appUrl(kasbon.lampiran[0].href)" class="file-dl code">{{ kasbon.lampiran[0].name }}</a><span v-else class="muted">—</span></div></div>
                <div class="fld"><span>Dokumen 2</span><div class="ks-doc"><a v-if="kasbon.lampiran[1]" :href="appUrl(kasbon.lampiran[1].href)" class="file-dl code">{{ kasbon.lampiran[1].name }}</a><span v-else class="muted">—</span></div></div>
                <label class="fld"><span>Keterangan</span><textarea :value="kasbon.keterangan" rows="2" readonly aria-readonly="true" /></label>
                <div class="fld"><span>COA<template v-if="can.decide === 'finance'"> <i aria-hidden="true">*</i></template></span>
                    <CoaPicker v-if="can.decide === 'finance'" v-model="coa" v-model:label="coaLabel" url="/approval/kasbon-pr/finance/coa" required aria-label="COA kasbon" />
                    <input v-else :value="kasbon.coa ? `${kasbon.coa} - ${kasbon.nm_coa}` : ''" readonly aria-readonly="true" placeholder="Dipilih Finance saat approval" /></div>
                <label v-if="kasbon.alasan_lebih" class="fld ks-full"><span>Alasan melebihi nilai PR</span><textarea :value="kasbon.alasan_lebih" rows="2" readonly aria-readonly="true" /></label>
            </div>

            <h3 class="ks-h">Transfer ke</h3>
            <div class="ks-grid ks-bank">
                <label class="fld"><span>Bank</span><input :value="kasbon.bank" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Nomor Rekening</span><input :value="kasbon.no_rekening" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Nama Rekening</span><input :value="kasbon.nama_rekening" readonly aria-readonly="true" /></label>
            </div>

            <h3 class="ks-h">Kasbon PR Non PO</h3>
            <div class="ks-grid">
                <label class="fld"><span>No. PR</span><input :value="`${kasbon.no_pr} (${kasbon.jenis_label})`" readonly aria-readonly="true" /></label>
                <label class="fld"><span>Departemen / Kategori</span><input :value="kasbon.dept_name || '—'" readonly aria-readonly="true" /></label>
            </div>
            <div class="sd-wrap"><table class="sd-table">
                <thead><tr><th class="c">No.</th><th>Material Name</th><th class="r">Qty</th><th>Unit</th><th class="r">Harga Satuan</th><th class="r">Total</th></tr></thead>
                <tbody><tr v-for="(l, n) in kasbon.lines" :key="l.id"><td class="c">{{ n + 1 }}</td><td class="ks-up"><b>{{ l.nm_barang }}</b><small v-if="l.spec" class="sub">{{ l.spec }}</small></td><td class="r">{{ fmt(l.qty) }}</td><td>{{ l.unit || '—' }}</td><td class="r">{{ fmt(l.harga) }}</td><td class="r">{{ fmt(l.total) }}</td></tr></tbody>
                <tfoot><tr><td colspan="5" class="r"><b>Grand Total</b></td><td class="r"><b>{{ fmt(kasbon.nominal) }}</b></td></tr></tfoot>
            </table></div>
            <div v-if="kasbon.pr_documents.length" class="ks-docs"><span>Dokumen PR</span><DocList :documents="kasbon.pr_documents" /></div>

            <p v-if="error" class="error ks-pad" role="alert">{{ error }}</p>
            <div class="ks-foot">
                <template v-if="can.decide">
                    <button type="button" class="btn btn-primary primary" :disabled="confirming" @click="setuju">Approve</button>
                    <button type="button" class="btn btn-outline danger" :disabled="confirming" @click="rejecting = true; alasan = ''; error = ''">Reject</button>
                </template>
                <Link class="btn btn-outline" :href="appUrl(can.decide ? `/approval/kasbon-pr/${can.decide}` : '/kasbon-pr')">Batal</Link>
            </div>
        </form>

        <section class="panel ks-riwayat">
            <h2 class="sd-h">Riwayat</h2>
            <ol class="ks-log"><li v-for="(l, i) in kasbon.log" :key="i"><b>{{ l.label }}</b><small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ks-note">{{ l.note }}</span></li></ol>
        </section>

        <ConfirmDialog v-if="rejecting" :title="`Reject kasbon ${kasbon.no_doc}`" confirm-label="Ya, tolak" danger :busy="confirming" @cancel="rejecting = false" @confirm="tolak">
            <label class="ks-field">Berikan alasan penolakan <span class="req">*</span>
                <textarea v-model="alasan" rows="4" maxlength="1000" placeholder="Tuliskan alasan anda" :aria-invalid="!!error" @input="error = ''" /></label>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ks-form { padding: 16px; margin-top: 14px; }
.ks-reject { margin: 12px 0 0; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.ks-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.ks-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.ks-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly], .fld textarea[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: default; }
.ks-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.ks-doc { display: flex; align-items: center; min-height: 44px; font-weight: 400; }
.ks-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.ks-up { text-transform: uppercase; }
.sd-h { margin: 0 0 14px; padding: 0 0 8px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); border-bottom: 2px solid var(--navy); }
.sd-wrap { overflow-x: auto; margin-top: 14px; }
.sd-table { width: 100%; min-width: 720px; border-collapse: collapse; }
.sd-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.sd-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.sd-table tfoot td { background: var(--navy-50); }
.sd-table .c { text-align: center; width: 56px; } .sd-table .r { text-align: right; }
.sd-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; text-transform: none; }
.ks-docs { display: grid; gap: 6px; margin-top: 14px; font-size: 13px; }
.ks-docs > span { font-weight: 600; }
.ks-pad { margin: 12px 0 0; }
.ks-foot { display: flex; justify-content: flex-start; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
.ks-riwayat { margin-top: 14px; }
.ks-field { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.ks-field textarea { margin: 0; width: 100%; }
.ks-log { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.ks-log li { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding-left: 12px; border-left: 3px solid var(--line); }
.ks-log small { color: var(--ink-70); text-align: right; }
.ks-note { grid-column: 1 / -1; margin-top: 2px; font-size: 13px; overflow-wrap: anywhere; }
@media (max-width: 900px) { .ks-grid, .ks-bank { grid-template-columns: 1fr; } }
</style>
