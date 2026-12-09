<script setup lang="ts">
// Detail batch Request Payment dan keputusan per pengajuan (RP-FR-08 – RP-FR-10). Setuju menandai Pengajuan Biaya Paid; Tolak mengembalikan ke daftar Request.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { tanggal } from '../../types/prDepartemen';
import { JENIS_LABEL, KEPUTUSAN_LABEL, type RpBatch, type RpItem } from '../../types/requestPayment';

const props = defineProps<{ batch: RpBatch; items: RpItem[]; today: string; canDecide: boolean; back?: { url: string; label: string } }>();
const confirmation = useConfirmedMutation();
const form = useForm({
    keputusan: Object.fromEntries(props.items.map(i => [i.id, { keputusan: 'setuju', alasan: '' }])) as Record<number, { keputusan: 'setuju' | 'tolak'; alasan: string }>,
    tanggal_bayar: props.today, keterangan_bayar: '',
});
const approved = computed(() => props.items.filter(i => form.keputusan[i.id]?.keputusan === 'setuju'));
const rejected = computed(() => props.items.filter(i => form.keputusan[i.id]?.keputusan === 'tolak'));
const sumApproved = computed(() => approved.value.reduce((sum, i) => sum + Number(i.dibayarkan), 0));
const missingReason = computed(() => rejected.value.some(i => !form.keputusan[i.id].alasan.trim()));
const errorText = computed(() => Object.values(form.errors).flat().join(' '));
function all(verdict: 'setuju' | 'tolak') { for (const i of props.items) form.keputusan[i.id].keputusan = verdict; }
function save() {
    if (missingReason.value) { form.setError('keputusan', 'Alasan tolak wajib diisi untuk setiap pengajuan yang ditolak.'); return; }
    form.clearErrors();
    return confirmation.form(form, 'post', `/approval/request-payment/${props.batch.id}`, {
        title: `Simpan keputusan ${props.batch.nomor}?`, confirmLabel: 'Ya, simpan', danger: rejected.value.length > 0 && !approved.value.length,
        text: `${approved.value.length} pengajuan disetujui dan ditandai Paid (${rupiah(sumApproved.value)}), ${rejected.value.length} ditolak dan kembali ke daftar Request. Keputusan tidak dapat diubah.`,
    }, { preserveScroll: true });
}
const pajak = (i: RpItem) => [i.flag_ppn ? 'PPN 11%' : '', i.flag_pph21 ? 'PPh 21' : i.flag_pph23 ? 'PPh 23' : ''].filter(Boolean).join(' · ') || 'Tanpa pajak';
</script>

<template>
    <Head :title="`Request Payment ${batch.nomor}`" /><AppLayout :title="`Request Payment ${batch.nomor}`" full-width>
        <PageHead :title="`Request Payment ${batch.nomor}`"><Link class="btn btn-outline" :href="appUrl(back?.url ?? '/approval/request-payment')">{{ back?.label ?? 'Kembali ke antrean' }}</Link></PageHead>
        <dl class="rp-meta">
            <div><dt>Status</dt><dd><span class="badge" :class="batch.status === 'menunggu' ? 'st-menunggu' : 'st-disetujui'">{{ batch.status === 'menunggu' ? 'Menunggu keputusan' : 'Selesai' }}</span></dd></div>
            <div><dt>Diajukan</dt><dd>{{ tanggal(batch.submitted_date) }} · {{ batch.pengaju || '—' }}</dd></div>
            <div v-if="batch.decided_date"><dt>Diputuskan</dt><dd>{{ tanggal(batch.decided_date) }} · {{ batch.pemutus || '—' }}</dd></div>
            <div><dt>Total dibayarkan</dt><dd><b>{{ rupiah(Number(batch.total_dibayarkan)) }}</b> ({{ batch.jumlah_dokumen }} pengajuan)</dd></div>
        </dl>
        <p v-if="batch.status === 'menunggu' && !canDecide" class="notice">Anda tidak dapat memutuskan batch ini: tidak punya hak <b>Approve</b>, atau batch diajukan oleh Anda / memuat pengajuan Anda sendiri.</p>
        <div v-if="canDecide" class="rp-bar">
            <button type="button" @click="all('setuju')">Setujui semua</button><button type="button" @click="all('tolak')">Tolak semua</button>
            <label>Tanggal bayar <span class="req">*</span><input v-model="form.tanggal_bayar" type="date" :max="today" /></label>
            <label class="grow">Keterangan bayar<input v-model="form.keterangan_bayar" type="text" maxlength="150" placeholder="Opsional, mis. bukti transfer" /></label>
        </div>
        <div class="rp-table">
            <table>
                <thead><tr><th>Pengajuan</th><th>Rekening tujuan</th><th class="r">DPP</th><th>Pajak</th><th class="r">Dibayarkan</th><th>Keterangan Finance</th><th>Lampiran</th><th>Keputusan</th></tr></thead>
                <tbody>
                    <tr v-for="i in items" :key="i.id">
                        <td><b>{{ i.nomor }}</b><small class="muted">{{ JENIS_LABEL[i.jenis] }} · {{ i.program }} · {{ i.pemohon || '—' }}<br />{{ tanggal(i.tanggal) }} · {{ i.deskripsi }}</small></td>
                        <td><small>{{ i.bank }} · {{ i.no_rekening }}<br />{{ i.nama_rekening }}</small></td>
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
        <template v-if="canDecide">
            <p v-if="errorText" class="error" role="alert">{{ errorText }}</p>
            <div class="form-actions">
                <span class="muted">{{ approved.length }} disetujui · {{ rejected.length }} ditolak · Paid {{ rupiah(sumApproved) }}</span>
                <button type="button" class="primary" :disabled="form.processing || confirmation.pending.value" @click="save">Simpan Keputusan</button>
            </div>
        </template>
    </AppLayout>
</template>

<style scoped>
.rp-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 0 0 12px; }
.rp-meta > div { padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-meta dt { color: var(--ink-70); font-size: 12px; }
.rp-meta dd { margin: 2px 0 0; }
.rp-bar { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; margin: 0 0 12px; }
.rp-bar label { display: grid; gap: 4px; font-weight: 600; }
.rp-bar .grow { flex: 1 1 260px; }
.rp-table { overflow-x: auto; }
.rp-table table { width: 100%; border-collapse: collapse; }
.rp-table th, .rp-table td { padding: 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.rp-table .r { text-align: right; font-variant-numeric: tabular-nums; }
.rp-table small { display: block; }
.rp-decide { display: grid; gap: 6px; min-width: 190px; }
.rp-decide label { display: inline-flex; align-items: center; gap: 6px; }
.rp-files { list-style: none; margin: 0; padding: 0; }
.rp-reject { color: #9C2636; }
</style>
