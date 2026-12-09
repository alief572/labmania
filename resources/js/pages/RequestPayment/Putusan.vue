<script setup lang="ts">
// Detail batch Request Payment dan keputusan per pengajuan (RP-FR-08 – RP-FR-10, RP-FR-20). Pengajuan dikelompokkan per transfer; approver dapat mengoreksi
// rekening tujuan. Setuju menandai Pengajuan Biaya Paid; Tolak mengembalikan ke daftar Request. Total transfer mengikuti pengajuan yang disetujui.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL, KEPUTUSAN_LABEL, TRANSFER_STATUS, transferTotals, type RpBatch, type RpItem, type RpTransfer } from '../../types/requestPayment';

const props = defineProps<{ batch: RpBatch; items: RpItem[]; transfers: RpTransfer[]; today: string; canDecide: boolean; back?: { url: string; label: string } }>();
const confirmation = useConfirmedMutation();
const form = useForm({
    keputusan: Object.fromEntries(props.items.map(i => [i.id, { keputusan: 'setuju', alasan: '' }])) as Record<number, { keputusan: 'setuju' | 'tolak'; alasan: string }>,
    tanggal_bayar: props.today, keterangan_bayar: '',
    transfer_accounts: Object.fromEntries(props.transfers.map(t => [t.id, { bank: t.bank, no_rek: t.no_rek, nama: t.nama }])) as Record<number, { bank: string; no_rek: string; nama: string }>,
});
const approved = computed(() => props.items.filter(i => form.keputusan[i.id]?.keputusan === 'setuju'));
const rejected = computed(() => props.items.filter(i => form.keputusan[i.id]?.keputusan === 'tolak'));
const sumApproved = computed(() => approved.value.reduce((sum, i) => sum + Number(i.dibayarkan), 0));
const missingReason = computed(() => rejected.value.some(i => !form.keputusan[i.id].alasan.trim()));
const errorText = computed(() => Object.values(form.errors).flat().join(' '));
function all(verdict: 'setuju' | 'tolak') { for (const i of props.items) form.keputusan[i.id].keputusan = verdict; }

// Pengajuan per transfer (pengajuan lama tanpa transfer ditampung satu kelompok tanpa rekening).
const groups = computed(() => {
    const out: { transfer: RpTransfer | null; items: RpItem[] }[] = props.transfers.map(t => ({ transfer: t, items: props.items.filter(i => i.id_rp_transfer === t.id) }));
    const orphan = props.items.filter(i => !i.id_rp_transfer || !props.transfers.some(t => t.id === i.id_rp_transfer));
    if (orphan.length) out.push({ transfer: null, items: orphan });
    return out;
});
// Dasar angka transfer: keputusan di layar (saat memutuskan), pengajuan yang disetujui (batch selesai), atau semua pengajuan (menunggu).
function basis(items: RpItem[]): RpItem[] {
    if (props.canDecide) return items.filter(i => form.keputusan[i.id]?.keputusan === 'setuju');
    return props.batch.status === 'selesai' ? items.filter(i => i.keputusan === 'disetujui') : items;
}
const figures = (g: { transfer: RpTransfer | null; items: RpItem[] }) => g.transfer
    ? transferTotals(basis(g.items).reduce((sum, i) => sum + Number(i.dibayarkan), 0), Number(g.transfer.admin), g.transfer.bearer) : null;
const verdict = (g: { transfer: RpTransfer | null; items: RpItem[] }) => (basis(g.items).length ? 'Disetujui' : 'Dibatalkan');

function problem(): string {
    if (missingReason.value) return 'Alasan tolak wajib diisi untuk setiap pengajuan yang ditolak.';
    for (const g of groups.value) {
        if (!g.transfer) continue;
        const a = form.transfer_accounts[g.transfer.id];
        if (!a.bank.trim() || !a.no_rek.trim() || !a.nama.trim()) return `Transfer ${g.transfer.urutan}: bank, no. rekening, dan nama penerima wajib diisi.`;
        if (!/^[\d.\s-]+$/.test(a.no_rek) || !/\d/.test(a.no_rek)) return `Transfer ${g.transfer.urutan}: no. rekening harus berisi angka.`;
        const f = figures(g);
        if (f && basis(g.items).length && !f.valid) return `Transfer ${g.transfer.urutan}: admin yang ditanggung penerima melebihi nominal transfer setelah pengajuan yang ditolak dikeluarkan.`;
    }
    return '';
}
function save() {
    const message = problem();
    form.clearErrors();
    if (message) { form.setError('keputusan', message); return; }
    const cancelled = groups.value.filter(g => g.transfer && !basis(g.items).length).length;
    return confirmation.form(form, 'post', `/approval/request-payment/${props.batch.id}`, {
        title: `Simpan keputusan ${props.batch.nomor}?`, confirmLabel: 'Ya, simpan', danger: rejected.value.length > 0 && !approved.value.length,
        text: `${approved.value.length} pengajuan disetujui dan ditandai Paid (${rupiah(sumApproved.value)}), ${rejected.value.length} ditolak dan kembali ke daftar Request`
            + `${cancelled ? `; ${cancelled} transfer dibatalkan` : ''}. Keputusan tidak dapat diubah.`,
    }, { preserveScroll: true });
}
const pajak = (i: RpItem) => [i.flag_ppn ? 'PPN 11%' : '', i.flag_pph21 ? 'PPh 21' : i.flag_pph23 ? 'PPh 23' : ''].filter(Boolean).join(' · ') || 'Tanpa pajak';
const heading = (g: { transfer: RpTransfer | null; items: RpItem[] }) => (g.transfer ? `Transfer ${g.transfer.urutan} · ${g.transfer.nama}` : 'Pengajuan tanpa transfer');
</script>

<template>
    <Head :title="`Request Payment ${batch.nomor}`" /><AppLayout :title="`Request Payment ${batch.nomor}`" full-width>
        <PageHead :title="`Request Payment ${batch.nomor}`"><Link class="btn btn-outline" :href="appUrl(back?.url ?? '/approval/request-payment')">{{ back?.label ?? 'Kembali ke antrean' }}</Link></PageHead>
        <div class="rp-meta">
            <div><span class="k">Status</span><span class="v"><span class="badge" :class="batch.status === 'menunggu' ? 'st-menunggu' : 'st-disetujui'">{{ batch.status === 'menunggu' ? 'Menunggu keputusan' : 'Selesai' }}</span></span></div>
            <div><span class="k">Diajukan</span><span class="v">{{ tanggal(batch.submitted_date) }} · {{ batch.pengaju || '—' }}</span></div>
            <div v-if="batch.decided_date"><span class="k">Diputuskan</span><span class="v">{{ tanggal(batch.decided_date) }} · {{ batch.pemutus || '—' }}</span></div>
            <div><span class="k">Total dibayarkan (saat diajukan)</span><span class="v"><b>{{ rupiah(Number(batch.total_dibayarkan)) }}</b> · {{ batch.jumlah_dokumen }} pengajuan · {{ transfers.length }} transfer</span></div>
        </div>
        <p v-if="batch.status === 'menunggu' && !canDecide" class="notice">Anda tidak dapat memutuskan batch ini: tidak punya hak <b>Approve</b>, atau batch diajukan oleh Anda / memuat pengajuan Anda sendiri.</p>
        <div v-if="canDecide" class="rp-bar">
            <span class="rp-quick"><button type="button" class="btn btn-outline sm" @click="all('setuju')">Setujui semua</button><button type="button" class="btn btn-outline sm" @click="all('tolak')">Tolak semua</button></span>
            <label class="rp-f"><span>Tanggal bayar <span class="req">*</span></span><input v-model="form.tanggal_bayar" type="date" :max="today" /></label>
            <label class="rp-f grow"><span>Keterangan bayar</span><input v-model="form.keterangan_bayar" type="text" maxlength="150" placeholder="Opsional, mis. bukti transfer" /></label>
        </div>
        <section v-for="(g, n) in groups" :key="g.transfer?.id ?? `x${n}`" class="rp-trf">
            <header class="rp-trf-head">
                <b>{{ heading(g) }}</b><span class="muted">{{ g.items.length }} pengajuan</span>
                <span v-if="g.transfer && canDecide" class="badge" :class="verdict(g) === 'Disetujui' ? 'st-disetujui' : 'st-ditolak'">{{ verdict(g) }}</span>
                <span v-else-if="g.transfer" class="badge" :class="g.transfer.status === 'dibatalkan' ? 'st-ditolak' : g.transfer.status === 'disetujui' ? 'st-disetujui' : 'st-menunggu'">{{ TRANSFER_STATUS[g.transfer.status] }}</span>
            </header>
            <div class="rp-table">
                <table>
                    <thead><tr><th>Pengajuan</th><th class="r">DPP</th><th>Pajak</th><th class="r">Dibayarkan</th><th>Keterangan Finance</th><th>Lampiran</th><th>Keputusan</th></tr></thead>
                    <tbody>
                        <tr v-for="i in g.items" :key="i.id">
                            <td><b>{{ i.nomor }}</b><small class="muted">{{ JENIS_LABEL[i.jenis] }} · {{ i.program }} · {{ i.pemohon || '—' }}<br />{{ tanggal(i.tanggal) }} · {{ i.deskripsi }}</small></td>
                            <td class="r">{{ rupiah(Number(i.dpp)) }}</td>
                            <td><small>{{ pajak(i) }}<template v-if="Number(i.nilai_ppn)"><br />PPN {{ rupiah(Number(i.nilai_ppn)) }}</template><template v-if="Number(i.nilai_pph)"><br />Potong {{ rupiah(Number(i.nilai_pph)) }}</template></small></td>
                            <td class="r"><b>{{ rupiah(Number(i.dibayarkan)) }}</b></td>
                            <td>{{ i.keterangan_finance || '—' }}</td>
                            <td><ul v-if="i.lampiran.length" class="rp-files"><li v-for="f in i.lampiran" :key="f.id"><a :href="appUrl(`/documents/request_payment/${f.id}`)" target="_blank" rel="noopener">{{ f.nama_file }}</a></li></ul><span v-else class="muted">—</span></td>
                            <td v-if="canDecide" class="rp-decide">
                                <label><input v-model="form.keputusan[i.id].keputusan" type="radio" :name="`k${i.id}`" value="setuju" /> Setuju</label>
                                <label><input v-model="form.keputusan[i.id].keputusan" type="radio" :name="`k${i.id}`" value="tolak" /> Tolak</label>
                                <textarea v-if="form.keputusan[i.id].keputusan === 'tolak'" v-model="form.keputusan[i.id].alasan" rows="2" maxlength="1000" placeholder="Alasan tolak (wajib)" :aria-label="`Alasan tolak ${i.nomor}`" />
                            </td>
                            <td v-else><span class="badge" :class="i.keputusan === 'ditolak' ? 'st-ditolak' : i.keputusan === 'disetujui' ? 'st-disetujui' : 'st-menunggu'">{{ KEPUTUSAN_LABEL[i.keputusan] }}</span><small v-if="i.alasan_tolak" class="rp-reject">{{ i.alasan_tolak }}</small></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template v-if="g.transfer">
                <div class="rp-rek">
                    <template v-if="canDecide">
                        <label><span>Bank tujuan</span><input v-model="form.transfer_accounts[g.transfer.id].bank" maxlength="100" /></label>
                        <label><span>No. rekening</span><input v-model="form.transfer_accounts[g.transfer.id].no_rek" inputmode="numeric" maxlength="80" /></label>
                        <label><span>Nama penerima (a/n rekening)</span><input v-model="form.transfer_accounts[g.transfer.id].nama" maxlength="160" /></label>
                    </template>
                    <template v-else>
                        <div class="rp-kv"><span class="k">Bank tujuan</span><b>{{ g.transfer.bank }}</b></div>
                        <div class="rp-kv"><span class="k">No. rekening</span><b>{{ g.transfer.no_rek }}</b></div>
                        <div class="rp-kv"><span class="k">Nama penerima</span><b>{{ g.transfer.nama }}</b></div>
                    </template>
                    <div class="rp-kv"><span class="k">Admin bank</span><b>{{ Number(g.transfer.admin) ? rupiah(Number(g.transfer.admin)) : 'Tanpa admin' }}</b><span v-if="Number(g.transfer.admin)" class="sub">Ditanggung {{ BEARER_LABEL[g.transfer.bearer] }}</span></div>
                    <p v-if="canDecide" class="rp-hint">Rekening tujuan boleh dikoreksi sebelum menyimpan keputusan.</p>
                </div>
                <div v-if="figures(g)" class="rp-tot" :class="{ bad: !figures(g)!.valid }">
                    <div><small>Total dibayarkan{{ canDecide ? ' (yang disetujui)' : batch.status === 'selesai' ? ' (yang disetujui)' : '' }}</small>{{ rupiah(figures(g)!.net) }}</div>
                    <div class="ok"><small>Jumlah transfer ke penerima</small>{{ rupiah(Math.max(figures(g)!.transfer, 0)) }}</div>
                    <div><small>Total keluar bank</small>{{ rupiah(figures(g)!.bank) }}</div>
                </div>
                <p v-if="figures(g) && !figures(g)!.valid" class="error" role="alert">Admin yang ditanggung penerima melebihi nominal transfer setelah pengajuan yang ditolak dikeluarkan.</p>
            </template>
        </section>
        <template v-if="canDecide">
            <p v-if="errorText" class="error" role="alert">{{ errorText }}</p>
            <div class="rp-foot">
                <span class="muted">{{ approved.length }} disetujui · {{ rejected.length }} ditolak · Paid {{ rupiah(sumApproved) }}</span>
                <button type="button" class="btn btn-accent" :disabled="form.processing || confirmation.pending.value" @click="save">Simpan Keputusan</button>
            </div>
        </template>
    </AppLayout>
</template>

<style scoped>
.rp-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 0 0 12px; }
.rp-meta > div { display: grid; gap: 4px; align-content: start; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-meta .k { color: var(--ink-70); font-size: 12px; }
.rp-meta .v { color: var(--ink); }
.rp-bar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; margin: 0 0 14px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-quick { display: inline-flex; gap: 8px; }
.rp-f { display: grid; gap: 4px; font-size: 12px; font-weight: 600; }
.rp-f input { margin: 0; }
.rp-f input[type='date'] { width: 180px; }
.rp-f.grow { flex: 1 1 260px; }
.rp-trf { border: 1px solid var(--line); border-radius: 10px; background: var(--surface); margin: 0 0 14px; overflow: hidden; }
.rp-trf-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 10px 14px; background: var(--orange-50); border-bottom: 1px solid var(--line); }
.rp-table { overflow-x: auto; padding: 0 6px; }
.rp-table table { width: 100%; border-collapse: collapse; }
.rp-table th, .rp-table td { padding: 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.rp-table th { white-space: nowrap; font-size: 12px; color: var(--ink-70); }
.rp-table .r { text-align: right; font-variant-numeric: tabular-nums; }
.rp-table small { display: block; }
.rp-decide { display: grid; gap: 6px; min-width: 190px; }
.rp-decide label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer; }
.rp-decide input[type='radio'] { width: 16px; height: 16px; min-height: 16px; margin: 0; padding: 0; accent-color: var(--navy); }
.rp-files { list-style: none; margin: 0; padding: 0; }
.rp-reject { color: #9C2636; }
.rp-rek { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px 16px; margin: 12px 14px 0; padding: 12px; border: 1px solid #F0DFB2; border-radius: 8px; background: #FFF8E8; }
.rp-rek label { display: grid; gap: 4px; font-size: 12px; font-weight: 600; }
.rp-rek input { margin: 0; }
.rp-kv { display: grid; gap: 2px; align-content: start; }
.rp-kv .k { color: var(--ink-70); font-size: 11px; font-weight: 600; text-transform: uppercase; }
.rp-kv .sub { color: var(--ink-70); font-size: 12px; }
.rp-hint { grid-column: 1 / -1; margin: 0; color: var(--ink-70); font-size: 12px; }
.rp-tot { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin: 12px 14px 14px; padding: 10px 12px; border-radius: 8px; background: #F2F6FA; font-weight: 700; font-variant-numeric: tabular-nums; }
.rp-tot.bad { background: #FBEAEC; }
.rp-tot small { display: block; color: var(--ink-70); font-size: 11px; font-weight: 600; text-transform: uppercase; }
.rp-tot .ok { color: #1B6B3A; }
.rp-trf .error { margin: 0 14px 12px; }
.rp-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0 4px; border-top: 1px solid var(--line); }
</style>
