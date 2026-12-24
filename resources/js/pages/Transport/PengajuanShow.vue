<script setup lang="ts">
// Detail Pengajuan Transportasi (RE expense transport_req_view / transport_req_form mode _fin): isian terkunci. Approver Finance melihat tombol Approve dan Reject (Reject wajib beralasan).
// Header hanya berisi tombol Kembali; Print, Edit, dan Batalkan ada di daftar Pengajuan Transportasi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Row = { id: number; no_doc: string; tgl_doc: string; nopol: string; keperluan: string; rute: string; coa: string; nm_coa: string; bensin: string; tol: string; parkir: string; lainnya: string;
    km_awal: number; km_akhir: number | null; total_km: number; total: string; bukti: { name: string; href: string } | null };
type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type P = { id: number; no_doc: string; tgl_doc: string; date1: string; date2: string; bank: string; no_rekening: string; nama_rekening: string; total: string; jumlah_input: number; rp?: RpStateInfo | null; phase: string; phase_label: string;
    nama: string | null; app_finance_by: number | null; app_finance_date: string | null; catatan_finance: string | null; tolak_by: number | null; tolak_date: string | null; tolak_alasan: string | null; closed_by: number | null;
    closed_date: string | null; alasan_close: string | null; inputs: Row[]; log: Log[]; people: Record<string, string> };
const props = defineProps<{ pengajuan: P; can: { edit: boolean; cancel: boolean; decide: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const who = (id: string | number | null) => (id ? props.pengajuan.people[String(id)] ?? `User #${id}` : '—');
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase === 'ditolak' ? 'st-ditolak' : phase === 'dibatalkan' ? 'st-batal' : 'st-menunggu');
const num = (v: string | number) => Number(v) || 0;
const fmt = (v: number) => v.toLocaleString('id-ID', { maximumFractionDigits: 2 });
const sum = (k: 'bensin' | 'tol' | 'parkir' | 'lainnya' | 'total') => props.pengajuan.inputs.reduce((s, r) => s + num(r[k]), 0);
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');
const rejecting = ref(false);
const alasan = ref('');
const error = ref('');
function setuju() {
    return confirmation.visit('post', `/approval/transport/${props.pengajuan.id}/setuju`, {}, { title: `Setujui pengajuan ${props.pengajuan.no_doc}?`, text: 'Pengajuan menjadi Disetujui.', confirmLabel: 'Ya, setujui' }, { preserveScroll: true });
}
function tolak() {
    if (!alasan.value.trim()) { error.value = 'Alasan tolak harus diisi.'; return; }
    error.value = '';
    return confirmation.visit('post', `/approval/transport/${props.pengajuan.id}/tolak`, { alasan: alasan.value.trim() }, { title: `Tolak pengajuan ${props.pengajuan.no_doc}?`,
        text: 'Pengaju dapat merevisi dan mengajukan ulang.', confirmLabel: 'Ya, tolak', danger: true }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Pengajuan ${pengajuan.no_doc}`" /><AppLayout :title="can.decide ? 'Approval Transportasi' : 'Pengajuan Transportasi'" full-width>
        <PageHead :title="can.decide ? 'Approval Transportasi' : `Pengajuan ${pengajuan.no_doc}`" :description="`${pengajuan.no_doc} · ${tanggal(pengajuan.date1)} s/d ${tanggal(pengajuan.date2)}`">
            <Link class="btn btn-ghost" :href="appUrl(can.decide ? '/approval/transport' : '/transport-pengajuan')">← Kembali</Link>
        </PageHead>
        <p v-if="pengajuan.phase === 'dibatalkan'" class="notice"><span><b>Dibatalkan</b> oleh {{ who(pengajuan.closed_by) }} pada {{ stamp(pengajuan.closed_date) }}. Alasan: {{ pengajuan.alasan_close }}</span></p>
        <p v-if="pengajuan.phase === 'ditolak'" class="ps-reject" role="alert"><b>Alasan Penolakan!</b> {{ pengajuan.tolak_alasan }} <small>({{ who(pengajuan.tolak_by) }}, {{ stamp(pengajuan.tolak_date) }})</small></p>
        <form class="batch-card ps-form" @submit.prevent>
            <div class="ps-grid">
                <label class="fld"><span>No Dokumen</span><input :value="pengajuan.no_doc" readonly /></label>
                <div class="fld"><span>Status</span><div class="ps-st"><span class="badge" :class="pill(pengajuan.phase)">{{ pengajuan.phase_label }}</span><RpState :rp="pengajuan.rp" />
                    <small v-if="pengajuan.app_finance_by" class="muted">&nbsp;Finance: {{ who(pengajuan.app_finance_by) }} ({{ stamp(pengajuan.app_finance_date) }})</small></div></div>
                <label class="fld"><span>Tanggal</span><input :value="tanggal(pengajuan.tgl_doc)" readonly /></label>
                <label class="fld"><span>Nama Pemohon</span><input :value="pengajuan.nama || '—'" readonly /></label>
                <label class="fld"><span>Periode</span><input :value="`${tanggal(pengajuan.date1)} s/d ${tanggal(pengajuan.date2)}`" readonly /></label>
                <label class="fld"><span>Total</span><input :value="`${fmt(num(pengajuan.total))} (${pengajuan.jumlah_input} catatan)`" readonly class="ps-ro" /></label>
            </div>
            <h3 class="ps-h">Transfer ke</h3>
            <div class="ps-grid ps-bank">
                <label class="fld"><span>Bank</span><input :value="pengajuan.bank" readonly /></label>
                <label class="fld"><span>Nomor Rekening</span><input :value="pengajuan.no_rekening" readonly /></label>
                <label class="fld"><span>Nama Rekening</span><input :value="pengajuan.nama_rekening" readonly /></label>
            </div>
            <h3 class="ps-h">Detail Transportasi</h3>
            <div class="ps-wrap"><table class="ps-table">
                <thead><tr><th class="c">No.</th><th>Tanggal</th><th>No. Polisi</th><th>COA</th><th>Keperluan</th><th>Rute</th><th class="r">Bensin</th><th class="r">Tol</th><th class="r">Parkir</th><th class="r">Lain-Lain</th><th class="r">KM Awal</th><th class="r">KM Akhir</th><th class="r">Total KM</th><th class="r">Total</th><th>Bukti</th></tr></thead>
                <tbody><tr v-for="(r, i) in pengajuan.inputs" :key="r.id"><td class="c">{{ i + 1 }}</td><td class="nw">{{ tanggal(r.tgl_doc) }}<small class="sub">{{ r.no_doc }}</small></td><td class="nw">{{ r.nopol }}</td><td class="wide">{{ r.coa }}<small class="sub">{{ r.nm_coa }}</small></td><td class="wide">{{ r.keperluan }}</td><td class="wide">{{ r.rute }}</td>
                    <td class="r">{{ fmt(num(r.bensin)) }}</td><td class="r">{{ fmt(num(r.tol)) }}</td><td class="r">{{ fmt(num(r.parkir)) }}</td><td class="r">{{ fmt(num(r.lainnya)) }}</td><td class="r">{{ r.km_awal.toLocaleString('id-ID') }}</td><td class="r">{{ r.km_akhir?.toLocaleString('id-ID') ?? '-' }}</td>
                    <td class="r">{{ r.total_km.toLocaleString('id-ID') }}</td><td class="r"><b>{{ fmt(num(r.total)) }}</b></td><td class="ps-bk"><a v-if="r.bukti" class="ps-view" :href="appUrl(r.bukti.href) + '?preview=1'" target="_blank" rel="noopener" :title="r.bukti.name" :aria-label="`Lihat bukti ${r.no_doc}`"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" /><path d="M14 3v5h5" /></svg> Lihat</a><span v-else>-</span></td></tr></tbody>
                <tfoot><tr><td colspan="6" class="r"><b>Total</b></td><td class="r"><b>{{ fmt(sum('bensin')) }}</b></td><td class="r"><b>{{ fmt(sum('tol')) }}</b></td><td class="r"><b>{{ fmt(sum('parkir')) }}</b></td><td class="r"><b>{{ fmt(sum('lainnya')) }}</b></td>
                    <td colspan="3"></td><td class="r"><b>{{ fmt(sum('total')) }}</b></td><td></td></tr></tfoot>
            </table></div>
            <div v-if="can.decide" class="ps-foot">
                <button type="button" class="btn btn-primary primary" :disabled="confirming" @click="setuju">Approve</button>
                <button type="button" class="btn btn-outline danger" :disabled="confirming" @click="rejecting = true; alasan = ''; error = ''">Reject</button>
                <Link class="btn btn-outline" :href="appUrl('/approval/transport')">Batal</Link>
            </div>
        </form>
        <section class="panel ps-riwayat">
            <h2 class="ps-hh">Riwayat</h2>
            <ol class="ps-log"><li v-for="(l, i) in pengajuan.log" :key="i"><b>{{ l.label }}</b><small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ps-note">{{ l.note }}</span></li></ol>
        </section>
        <ConfirmDialog v-if="rejecting" :title="`Reject pengajuan ${pengajuan.no_doc}`" confirm-label="Ya, tolak" danger :busy="confirming" @cancel="rejecting = false" @confirm="tolak">
            <label class="ps-field">Berikan alasan penolakan <span class="req">*</span>
                <textarea v-model="alasan" rows="4" maxlength="1000" placeholder="Tuliskan alasan anda" :aria-invalid="!!error" @input="error = ''" /></label>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ps-form { padding: 16px; margin-top: 14px; }
.ps-reject { margin: 12px 0 0; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.ps-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.ps-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld input { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: default; }
.ps-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.ps-st { display: flex; align-items: center; min-height: 44px; font-weight: 400; }
.ps-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.ps-hh { margin: 0 0 14px; padding: 0 0 8px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); border-bottom: 2px solid var(--navy); }
.ps-wrap { overflow-x: auto; }
.ps-table { width: 100%; min-width: 1500px; border-collapse: collapse; }
.ps-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.ps-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.ps-table tfoot td { background: var(--navy-50); }
.ps-table th { white-space: nowrap; }
.ps-table .c { text-align: center; } .ps-table .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ps-table td.nw { white-space: nowrap; } .ps-table td.wide { min-width: 150px; } .ps-table td.ps-bk { white-space: nowrap; }
.ps-view { box-sizing: border-box; display: inline-flex; align-items: center; gap: 6px; min-height: 30px; padding: 3px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; }
.ps-view:hover, .ps-view:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.ps-table .sub { display: block; font-size: 11px; color: var(--ink-70); }
.ps-foot { display: flex; justify-content: flex-start; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
.ps-riwayat { margin-top: 14px; }
.ps-field { display: grid; gap: 5px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.ps-field textarea { margin: 0; width: 100%; }
.ps-log { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.ps-log li { display: grid; grid-template-columns: 1fr auto; gap: 0 12px; padding-left: 12px; border-left: 3px solid var(--line); }
.ps-log small { color: var(--ink-70); text-align: right; }
.ps-note { grid-column: 1 / -1; margin-top: 2px; font-size: 13px; overflow-wrap: anywhere; }
@media (max-width: 900px) { .ps-grid, .ps-bank { grid-template-columns: 1fr; } }
</style>
