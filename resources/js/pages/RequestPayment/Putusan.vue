<script setup lang="ts">
// Detail batch Request Payment dan keputusan (RP-FR-08 – RP-FR-10, RP-FR-20), susunan mengikuti layar approval Sendigs: Rincian Transfer (rekening tujuan bisa dikoreksi),
// lalu Akan Disetujui dengan tombol Reject per pengajuan, dan Akan Ditolak (bisa dibatalkan). Setuju menandai Pengajuan Biaya Paid; Reject mengembalikannya ke daftar Request.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL, TRANSFER_STATUS, transferTotals, type RpBatch, type RpItem, type RpTransfer } from '../../types/requestPayment';

const props = defineProps<{ batch: RpBatch; items: RpItem[]; transfers: RpTransfer[]; today: string; canDecide: boolean; back?: { url: string; label: string } }>();
const confirmation = useConfirmedMutation();
const form = useForm({
    keputusan: Object.fromEntries(props.items.map(i => [i.id, { keputusan: 'setuju', alasan: '' }])) as Record<number, { keputusan: 'setuju' | 'tolak'; alasan: string }>,
    tanggal_bayar: props.today, keterangan_bayar: '',
    transfer_accounts: Object.fromEntries(props.transfers.map(t => [t.id, { bank: t.bank, no_rek: t.no_rek, nama: t.nama }])) as Record<number, { bank: string; no_rek: string; nama: string }>,
});
const errorText = computed(() => Object.values(form.errors).flat().join(' '));
const transferNo = (item: RpItem) => props.transfers.find(t => t.id === item.id_rp_transfer)?.urutan ?? null;

// Pengelompokan pengajuan: saat memutuskan mengikuti pilihan di layar; sesudah selesai mengikuti keputusan tersimpan; sebelum itu semuanya menunggu.
const decided = computed(() => props.canDecide || props.batch.status === 'selesai');
const isApproved = (i: RpItem) => (props.canDecide ? form.keputusan[i.id]?.keputusan === 'setuju' : i.keputusan === 'disetujui');
const isRejected = (i: RpItem) => (props.canDecide ? form.keputusan[i.id]?.keputusan === 'tolak' : i.keputusan === 'ditolak');
const approved = computed(() => props.items.filter(isApproved));
const rejected = computed(() => props.items.filter(isRejected));
const waiting = computed(() => (decided.value ? [] : props.items));
const sumApproved = computed(() => approved.value.reduce((sum, i) => sum + Number(i.dibayarkan), 0));
const reasonOf = (i: RpItem) => (props.canDecide ? form.keputusan[i.id].alasan : i.alasan_tolak ?? '');

// Angka transfer: dari pengajuan yang disetujui (saat memutuskan atau sesudah selesai); sebelum itu dari semua pengajuan.
const basis = (items: RpItem[]): RpItem[] => (decided.value ? items.filter(isApproved) : items);
const rows = computed(() => props.transfers.map(t => {
    const items = props.items.filter(i => i.id_rp_transfer === t.id);
    const used = basis(items);
    const figures = transferTotals(used.reduce((sum, i) => sum + Number(i.dibayarkan), 0), Number(t.admin), t.bearer);
    const cancelled = decided.value ? !used.length : t.status === 'dibatalkan';
    return { t, items, figures, cancelled, account: props.canDecide ? form.transfer_accounts[t.id] : { bank: t.bank, no_rek: t.no_rek, nama: t.nama } };
}));
const totalKeluarBank = computed(() => rows.value.reduce((sum, r) => sum + (r.cancelled ? 0 : r.figures.bank), 0));

// Reject per pengajuan (alasan wajib) dan batalkan reject
const rejecting = ref<RpItem | null>(null);
const reason = ref('');
const reasonError = ref('');
function askReject(item: RpItem) { rejecting.value = item; reason.value = ''; reasonError.value = ''; }
function confirmReject() {
    if (!reason.value.trim()) { reasonError.value = 'Alasan reject wajib diisi.'; return; }
    if (rejecting.value) form.keputusan[rejecting.value.id] = { keputusan: 'tolak', alasan: reason.value.trim() };
    rejecting.value = null;
}
function undoReject(item: RpItem) { form.keputusan[item.id] = { keputusan: 'setuju', alasan: '' }; }

// Edit rekening tujuan
const editing = ref<RpTransfer | null>(null);
const draft = reactive({ bank: '', no_rek: '', nama: '' });
const draftError = ref('');
function askEdit(t: RpTransfer) { editing.value = t; Object.assign(draft, form.transfer_accounts[t.id]); draftError.value = ''; }
function applyEdit() {
    if (!draft.bank.trim() || !draft.no_rek.trim() || !draft.nama.trim()) { draftError.value = 'Bank, no. rekening, dan nama penerima wajib diisi.'; return; }
    if (!/^[\d.\s-]+$/.test(draft.no_rek) || !/\d/.test(draft.no_rek)) { draftError.value = 'No. rekening harus berisi angka.'; return; }
    if (editing.value) form.transfer_accounts[editing.value.id] = { bank: draft.bank.trim(), no_rek: draft.no_rek.trim(), nama: draft.nama.trim() };
    editing.value = null;
}
const corrected = (t: RpTransfer) => props.canDecide && (form.transfer_accounts[t.id].bank !== t.bank || form.transfer_accounts[t.id].no_rek !== t.no_rek || form.transfer_accounts[t.id].nama !== t.nama);

function problem(): string {
    if (!approved.value.length && !rejected.value.length) return 'Tidak ada pengajuan untuk diputuskan.';
    if (approved.value.length && !form.tanggal_bayar) return 'Tanggal bayar wajib diisi untuk pengajuan yang disetujui.';
    for (const r of rows.value) if (!r.cancelled && !r.figures.valid) return `Transfer ${r.t.urutan}: admin yang ditanggung penerima melebihi nominal transfer setelah pengajuan yang di-reject dikeluarkan.`;
    return '';
}
function save() {
    const message = problem();
    form.clearErrors();
    if (message) { form.setError('keputusan', message); return; }
    const cancelled = rows.value.filter(r => r.cancelled).length;
    return confirmation.form(form, 'post', `/approval/request-payment/${props.batch.id}`, {
        title: `Simpan keputusan ${props.batch.nomor}?`, confirmLabel: 'Ya, simpan', danger: rejected.value.length > 0 && !approved.value.length,
        text: `${approved.value.length} pengajuan disetujui dan ditandai Paid (${rupiah(sumApproved.value)}), ${rejected.value.length} di-reject dan kembali ke daftar Request`
            + `${cancelled ? `; ${cancelled} transfer dibatalkan` : ''}. Keputusan tidak dapat diubah.`,
    }, { preserveScroll: true });
}
const money = (v: string | number) => (Number(v) ? rupiah(Number(v)) : '-');
const waktu = (v: string | null) => (v ? `${tanggal(v)} ${v.slice(11, 16)}` : '—');
const lists = computed(() => [
    { key: 'ok', title: decided.value ? 'Akan Disetujui' : 'Pengajuan', list: decided.value ? approved.value : waiting.value,
        hint: props.canDecide ? 'item di tabel ini akan di-approve (ditandai Paid) saat disimpan' : props.batch.status === 'selesai' ? 'item yang disetujui dan sudah ditandai Paid' : 'menunggu keputusan approver' },
    { key: 'no', title: 'Akan Ditolak', list: rejected.value, hint: props.canDecide ? 'item di tabel ini akan kembali ke Request Payment dengan alasan reject' : 'item yang di-reject dan kembali ke Request Payment' },
]);
</script>

<template>
    <Head :title="`Request Payment ${batch.nomor}`" /><AppLayout :title="`Request Payment ${batch.nomor}`" full-width>
        <PageHead :title="`Request Payment ${batch.nomor}`"><Link class="btn btn-outline" :href="appUrl(back?.url ?? '/approval/request-payment')">{{ back?.label ?? 'Kembali ke antrean' }}</Link></PageHead>
        <div class="rp-head">
            <p class="muted">Diajukan {{ waktu(batch.submitted_date) }} oleh {{ batch.pengaju || '—' }}<template v-if="batch.decided_date"> · diputuskan {{ waktu(batch.decided_date) }} oleh {{ batch.pemutus || '—' }}</template>
                <span class="badge" :class="batch.status === 'menunggu' ? 'st-menunggu' : 'st-disetujui'">{{ batch.status === 'menunggu' ? 'Menunggu keputusan' : 'Selesai' }}</span></p>
            <div class="rp-stats" aria-label="Ringkasan batch">
                <div><span>Jumlah item</span><b>{{ items.length }}</b></div>
                <div><span>Jumlah transfer</span><b>{{ transfers.length }}</b></div>
                <div><span>Total dibayarkan</span><b>{{ rupiah(Number(batch.total_dibayarkan)) }}</b></div>
            </div>
        </div>
        <p v-if="batch.status === 'menunggu' && !canDecide" class="notice">Anda tidak dapat memutuskan batch ini: tidak punya hak <b>Approve</b>, atau batch diajukan oleh Anda / memuat pengajuan Anda sendiri.</p>

        <section v-if="rows.length" class="rp-sec">
            <h2 class="rp-h">Rincian Transfer <span class="rp-count">{{ rows.length }}</span>
                <small class="muted">— 1 baris = 1 kali transfer, mengikuti keputusan di bawah.<template v-if="canDecide"> Approver hanya bisa mengubah <b>rekening tujuan</b>.</template></small></h2>
            <div class="rp-scroll">
                <table class="rp-tbl">
                    <thead><tr><th>Transfer</th><th>Penerima / rekening tujuan</th><th>Dokumen</th><th class="r">Total dibayarkan</th><th class="r">Admin</th><th class="r">Jumlah transfer</th><th class="r">Total keluar bank</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.t.id" :class="{ off: r.cancelled }">
                            <td><span class="rp-tag dark">Transfer {{ r.t.urutan }}</span>
                                <span v-if="decided || r.t.status !== 'menunggu'" class="badge" :class="r.cancelled ? 'st-ditolak' : 'st-disetujui'">{{ r.cancelled ? TRANSFER_STATUS.dibatalkan : TRANSFER_STATUS.disetujui }}</span></td>
                            <td><b>{{ r.account.nama }}</b><small class="muted">{{ r.account.bank }} {{ r.account.no_rek }} a/n {{ r.account.nama }}</small>
                                <small v-if="corrected(r.t)" class="rp-corr">Rekening dikoreksi, berlaku saat keputusan disimpan.</small>
                                <button v-if="canDecide" type="button" class="btn btn-outline sm" @click="askEdit(r.t)">Edit rekening</button></td>
                            <td><span v-for="i in r.items" :key="i.id" class="block" :class="{ strike: decided && !isApproved(i) }">{{ i.nomor }}</span></td>
                            <td class="r">{{ rupiah(r.figures.net) }}</td>
                            <td class="r">{{ money(r.t.admin) }}<small v-if="Number(r.t.admin)" class="muted block">Ditanggung {{ BEARER_LABEL[r.t.bearer] }}</small></td>
                            <td class="r"><b class="ok" :class="{ bad: !r.figures.valid }">{{ rupiah(r.cancelled ? 0 : Math.max(r.figures.transfer, 0)) }}</b></td>
                            <td class="r">{{ rupiah(r.cancelled ? 0 : r.figures.bank) }}</td>
                        </tr>
                    </tbody>
                    <tfoot><tr><th colspan="6" class="r">Total keluar bank</th><th class="r">{{ rupiah(totalKeluarBank) }}</th></tr></tfoot>
                </table>
            </div>
        </section>

        <template v-for="s in lists" :key="s.key">
            <section v-if="s.key === 'ok' || s.list.length" class="rp-sec">
                <h2 class="rp-h">{{ s.title }} <span class="rp-count" :class="{ no: s.key === 'no' }">{{ s.list.length }}</span><small class="muted">— {{ s.hint }}</small></h2>
                <div class="rp-scroll">
                    <table class="rp-tbl">
                        <thead><tr><th>No. dokumen / kategori</th><th>Transfer</th><th>Request by</th><th>Keperluan</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPh 23</th><th class="r">PPh 21</th><th class="r">Dibayarkan</th><th v-if="s.key === 'no'">Alasan reject</th><th v-if="canDecide" class="c">Aksi</th></tr></thead>
                        <tbody>
                            <tr v-for="i in s.list" :key="i.id">
                                <td><span class="rp-tag">{{ JENIS_LABEL[i.jenis] ?? i.jenis }}</span><b class="block">{{ i.nomor }}</b><small class="muted">{{ i.program }}</small></td>
                                <td><span v-if="transferNo(i)" class="rp-tag dark">Transfer {{ transferNo(i) }}</span><span v-else class="muted">—</span></td>
                                <td>{{ i.pemohon || '—' }}</td>
                                <td class="note">{{ i.keterangan_finance || i.deskripsi }}<small v-if="i.keterangan_finance" class="muted block">Keterangan asli: {{ i.deskripsi }}</small>
                                    <small v-if="i.lampiran.length" class="block"><a v-for="f in i.lampiran" :key="f.id" :href="appUrl(`/documents/request_payment/${f.id}`)" target="_blank" rel="noopener" class="rp-file">{{ f.nama_file }}</a></small></td>
                                <td class="r">{{ rupiah(Number(i.dpp)) }}</td>
                                <td class="r">{{ money(i.nilai_ppn) }}</td>
                                <td class="r">{{ i.flag_pph23 ? money(i.nilai_pph) : '-' }}</td>
                                <td class="r">{{ i.flag_pph21 ? money(i.nilai_pph) : '-' }}</td>
                                <td class="r"><b>{{ rupiah(Number(i.dibayarkan)) }}</b></td>
                                <td v-if="s.key === 'no'" class="rp-reject">{{ reasonOf(i) || '—' }}</td>
                                <td v-if="canDecide" class="c"><button v-if="s.key === 'ok'" type="button" class="btn btn-outline sm danger" @click="askReject(i)">Reject</button><button v-else type="button" class="btn btn-outline sm" @click="undoReject(i)">Batalkan reject</button></td>
                            </tr>
                            <tr v-if="!s.list.length"><td :colspan="canDecide ? 10 : 9" class="empty">Semua pengajuan di-reject. Tidak ada yang akan disetujui.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <template v-if="canDecide">
            <div class="rp-pay">
                <label class="rp-f"><span>Tanggal bayar <span class="req">*</span></span><input v-model="form.tanggal_bayar" type="date" :max="today" /></label>
                <label class="rp-f grow"><span>Keterangan bayar</span><input v-model="form.keterangan_bayar" type="text" maxlength="150" placeholder="Opsional, mis. bukti transfer" /></label>
                <small class="muted">Berlaku untuk pengajuan yang disetujui; status Pengajuan Biaya menjadi Paid.</small>
            </div>
            <p v-if="errorText" class="error" role="alert">{{ errorText }}</p>
            <div class="rp-foot">
                <span class="muted">Item yang di-reject akan kembali ke Request Payment dengan alasan reject. Admin tetap 1x per transfer untuk item yang tersisa. · {{ approved.length }} disetujui · {{ rejected.length }} di-reject · Paid {{ rupiah(sumApproved) }}</span>
                <button type="button" class="btn btn-accent" :disabled="form.processing || confirmation.pending.value" @click="save">Simpan Keputusan</button>
            </div>
        </template>

        <ConfirmDialog v-if="rejecting" :title="`Reject ${rejecting.nomor}`" confirm-label="Reject" danger @cancel="rejecting = null" @confirm="confirmReject">
            <label class="rp-dlg">Alasan reject <span class="req">*</span>
                <textarea v-model="reason" rows="4" maxlength="1000" placeholder="Mengapa pengajuan ini di-reject? Alasan dicatat di riwayat penolakan." :aria-invalid="!!reasonError" @input="reasonError = ''" /></label>
            <p v-if="reasonError" class="error" role="alert">{{ reasonError }}</p>
        </ConfirmDialog>
        <ConfirmDialog v-if="editing" :title="`Edit rekening tujuan Transfer ${editing.urutan}`" confirm-label="Terapkan" @cancel="editing = null" @confirm="applyEdit">
            <div class="rp-dlg-grid">
                <label class="rp-dlg">Bank tujuan <span class="req">*</span><input v-model="draft.bank" maxlength="100" /></label>
                <label class="rp-dlg">No. rekening <span class="req">*</span><input v-model="draft.no_rek" inputmode="numeric" maxlength="80" /></label>
                <label class="rp-dlg">Nama penerima (a/n rekening) <span class="req">*</span><input v-model="draft.nama" maxlength="160" /></label>
            </div>
            <p v-if="draftError" class="error" role="alert">{{ draftError }}</p>
            <p class="muted">Perubahan baru tersimpan saat Simpan Keputusan.</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.rp-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 24px; margin: 0 0 8px; padding-bottom: 12px; border-bottom: 1px solid var(--line); }
.rp-head p { margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.rp-stats { display: flex; flex-wrap: wrap; gap: 28px; text-align: right; }
.rp-stats span { display: block; color: var(--ink-70); font-size: 11px; font-weight: 600; text-transform: uppercase; }
.rp-stats b { color: var(--navy); font-size: 18px; font-variant-numeric: tabular-nums; }
.rp-sec { margin: 18px 0 0; }
.rp-h { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 8px; font-size: 15px; color: var(--navy); }
.rp-h small { font-size: 13px; font-weight: 400; }
.rp-count { display: inline-grid; place-items: center; min-width: 22px; padding: 0 7px; border-radius: 999px; background: #E3EAF4; color: var(--navy); font-size: 12px; font-weight: 700; }
.rp-count.no { background: #F6DDE0; color: #9C2636; }
.rp-scroll { overflow-x: auto; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-tbl { width: 100%; border-collapse: collapse; }
.rp-tbl th { padding: 10px; background: var(--navy); color: #fff; font-size: 12px; letter-spacing: .03em; text-transform: uppercase; white-space: nowrap; text-align: left; }
.rp-tbl td { padding: 10px; border-top: 1px solid var(--line); vertical-align: top; }
.rp-tbl tfoot th { border-top: 1px solid var(--line); background: #E9EFF7; color: var(--navy); }
.rp-tbl .r { text-align: right; font-variant-numeric: tabular-nums; }
.rp-tbl .c { text-align: center; white-space: nowrap; }
.rp-tbl .block { display: block; }
.rp-tbl small { display: block; margin-top: 2px; }
.rp-tbl .note { min-width: 260px; }
.rp-tbl tr.off td { opacity: .55; }
.rp-tbl .strike { text-decoration: line-through; color: var(--ink-70); }
.rp-tbl .ok { color: #1B6B3A; }
.rp-tbl .ok.bad { color: #9C2636; }
.rp-tbl .empty { padding: 18px; text-align: center; color: var(--ink-70); }
.rp-tbl td > .btn { margin-top: 6px; }
.rp-tbl td .btn.danger { color: #9C2636; border-color: #D9A7AE; margin: 0; }
.rp-tag { display: inline-block; padding: 2px 8px; border-radius: 6px; background: #E3EAF4; color: var(--navy); font-size: 12px; font-weight: 600; white-space: nowrap; }
.rp-tag.dark { background: #4B3F9E; color: #fff; }
.rp-corr { color: #8A6D3B; }
.rp-reject { color: #9C2636; min-width: 160px; }
.rp-file { display: block; }
.rp-pay { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; margin: 18px 0 0; padding: 12px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-f { display: grid; gap: 4px; font-size: 12px; font-weight: 600; }
.rp-f input { margin: 0; }
.rp-f input[type='date'] { width: 180px; }
.rp-f.grow { flex: 1 1 260px; }
.rp-pay small { flex-basis: 100%; }
.rp-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px; padding: 12px 0 4px; border-top: 1px solid var(--line); }
.rp-foot > span { flex: 1 1 420px; }
.rp-dlg { display: grid; gap: 6px; font-weight: 600; }
.rp-dlg-grid { display: grid; gap: 12px; }
.rp-dlg input { margin: 0; }
</style>
