<script setup lang="ts">
// Detail PO (RE view + approval_po po_approval): read-only; mode approval menampilkan Reject Reason dan tombol Approve/Reject.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { angka, badgeClass, money, type Po } from '../../types/purchaseOrder';

const props = defineProps<{ po: Po; mode: 'view' | 'approval' | 'closed'; back: string; canPrint: boolean; canDecide?: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const alasan = ref('');
const error = ref('');
const box = ref<HTMLTextAreaElement | null>(null);
const title = computed(() => ({ view: 'Purchase Order', approval: 'Approval PO', closed: 'Closed PO' })[props.mode]);
const info = computed(() => [
    ['Local / Import', props.po.loi], ['NO.PO', props.po.no_surat], ['Tanggal PO', dmy(props.po.tanggal)], ['Supplier', props.po.supplier],
    ['Currency', props.po.mata_uang === 'IDR' ? 'IDR' : `${props.po.mata_uang} (kurs ${angka(props.po.kurs)})`], ['Payment Term', props.po.term || '—'],
    ['Tanggal Diharapkan', props.po.tanggal_diharapkan ? dmy(props.po.tanggal_diharapkan) : '—'], ['Department', props.po.departemen || '—'],
    ['Dibuat Oleh', props.po.oleh || '—'], ['Revisi', String(props.po.revisi)],
    ...(props.po.disetujui_oleh ? [['Disetujui Oleh', `${props.po.disetujui_oleh} · ${dmy(props.po.disetujui_tgl ?? '')}`]] : []),
    ...(props.po.status === 'ditolak' ? [['Ditolak Oleh', props.po.ditolak_oleh ?? '—'], ['Reject Reason', props.po.alasan_tolak]] : []),
    ...(props.po.closed ? [['Ditutup Oleh', `${props.po.ditutup_oleh ?? '—'} · ${dmy(props.po.ditutup_tgl ?? '')}`], ['Closing PO Reason', props.po.alasan_close]] : []),
]);
function decide(aksi: 'approve' | 'reject') {
    if (aksi === 'reject' && !alasan.value.trim()) { error.value = 'Reject Reason harus diisi.'; box.value?.focus(); return; }
    error.value = '';
    confirmation.visit('post', `/approval-po/${props.po.id}`, { aksi, alasan: alasan.value, revisi: props.po.revisi },
        { title: aksi === 'approve' ? `Setujui ${props.po.no_surat}?` : `Tolak ${props.po.no_surat}?`, confirmLabel: aksi === 'approve' ? 'Ya, approve' : 'Ya, reject', danger: aksi === 'reject' });
}
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="`${title} / ${po.no_surat}`">
            <span class="po-st" :class="badgeClass(po.progress)">{{ po.progress }}</span>
            <a v-if="canPrint" class="btn btn-outline" :href="appUrl(`/purchase-order/${po.id}/print`)" target="_blank" rel="noopener">Print</a>
        </PageHead>
        <div class="batch-card po-form">
            <dl class="po-info"><div v-for="[k, v] in info" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div></dl>
            <div class="table-wrap"><table class="po-tbl" aria-label="Barang PO">
                <thead><tr><th>Item</th><th>Kode Produk</th><th>Description</th><th class="r">Qty PR</th><th class="r">PO Qty</th><th class="r">Diterima</th><th>Unit Measurement</th><th>Unit Packing</th><th class="r">Unit Price Exclude PPN</th><th>PPN</th><th class="r">Nilai Barang</th><th class="r">Nilai Discount</th><th class="r">Nilai PPN</th><th class="r">Total Barang + PPN</th><th>Note</th></tr></thead>
                <tbody>
                    <tr v-for="i in po.items" :key="i.id">
                        <td>{{ i.nama }}<small class="po-hint">{{ i.no_pr }}</small></td><td>{{ i.kode || '—' }}</td><td>{{ i.deskripsi || '—' }}</td><td class="r">{{ angka(i.qty_pr) }}</td><td class="r">{{ angka(i.qty) }}</td>
                        <td class="r">{{ angka(i.diterima) }}</td><td>{{ i.unit || '—' }}</td><td>{{ i.unit_packing ? `${i.unit_packing} (× ${angka(i.konversi)})` : '—' }}</td>
                        <td class="r">{{ money(i.harga) }}<small v-if="i.harga_acuan !== null" class="po-hint">Acuan {{ money(i.harga_acuan) }}</small></td>
                        <td>{{ i.ppn === 'Y' ? `PPN ${angka(i.ppn_persen)}%` : 'Non PPN' }}</td><td class="r">{{ money(i.gross) }}</td><td class="r">{{ money(i.disc_nilai) }} <small class="po-hint">{{ angka(i.disc_persen) }}%</small></td>
                        <td class="r">{{ money(i.ppn_nilai) }}</td><td class="r"><b>{{ money(i.total) }}</b></td><td>{{ i.note || '—' }}</td>
                    </tr>
                </tbody>
            </table></div>
            <div class="po-foot-grid">
                <div><b>Keterangan</b><p class="po-pre">{{ po.keterangan || '—' }}</p></div>
                <dl class="po-tot">
                    <div><dt>Sub Total (Exclude PPN &amp; Disc)</dt><dd>{{ money(po.subtotal) }}</dd></div><div><dt>Total Discount</dt><dd>{{ money(po.total_diskon) }}</dd></div>
                    <div><dt>Total PPN</dt><dd>{{ money(po.total_ppn) }}</dd></div><div><dt>Biaya Kirim</dt><dd>{{ money(po.biaya_kirim) }}</dd></div>
                    <div class="grand"><dt>Total Order</dt><dd>{{ po.mata_uang }} {{ money(po.grand_total) }}</dd></div>
                </dl>
            </div>
            
                <h3 class="po-h">Term of Payment (TOP)</h3>
                <div class="table-wrap"><table class="po-tbl" aria-label="Term of payment">
                    <thead><tr><th>Group TOP</th><th class="r">Progress (%)</th><th class="r">Value</th><th>Keterangan</th></tr></thead>
                    <tbody><tr v-if="!po.top.length"><td colspan="4">Belum ada TOP.</td></tr><tr v-for="(t, i) in po.top" :key="i"><td>{{ t.group_top }}</td><td class="r">{{ angka(t.persen) }}</td><td class="r">{{ money(t.nilai ?? 0) }}</td><td>{{ t.keterangan || '—' }}</td></tr></tbody>
                </table></div>

            <template v-if="mode === 'approval' && canDecide">
                <label class="po-ket"><span>Reject Reason <b class="req">* (wajib saat Reject)</b></span><textarea ref="box" v-model="alasan" rows="3" maxlength="500" :aria-invalid="!!error" aria-describedby="po-reject-err" /></label>
                <p v-if="error" id="po-reject-err" class="field-error" role="alert">{{ error }}</p>
            </template>
            <div class="po-actions">
                <template v-if="mode === 'approval' && canDecide">
                    <button type="button" class="btn btn-accent" :disabled="confirming" @click="decide('approve')">Approve</button>
                    <button type="button" class="po-del" :disabled="confirming" @click="decide('reject')">Reject</button>
                </template>
                <Link class="btn btn-outline" :href="appUrl(back)">Back</Link>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.po-form { padding: 20px 24px; display: grid; gap: 14px; }
.po-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0; margin: 0; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.po-info > div { display: flex; flex-direction: column; gap: 3px; padding: 10px 14px; border: 0; background: transparent; min-width: 0; }
.po-info dt { margin: 0; padding: 0; border: 0; font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ink-70); }
.po-info dd { margin: 0; padding: 0; border: 0; font-weight: 600; word-break: break-word; }
.po-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.po-tbl th, .po-tbl td { padding: 7px 8px; border: 1px solid var(--line); text-align: left; vertical-align: top; }
.po-tbl thead th { background: var(--navy); color: #fff; font-size: 12px; white-space: nowrap; } .po-tbl .r { text-align: right; }
.po-hint { display: block; color: var(--ink-70); font-size: 11px; }
.po-pre { white-space: pre-wrap; margin: 6px 0 0; }
.po-foot-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 420px); gap: 16px; align-items: start; }
.po-tot { margin: 0; border: 1px solid var(--line); border-radius: 8px; background: var(--navy-50); }
.po-tot > div { display: flex; justify-content: space-between; gap: 12px; padding: 8px 14px; border: 0; border-bottom: 1px solid var(--line); background: transparent; }
.po-tot > div:last-child { border-bottom: 0; } .po-tot dt, .po-tot dd { margin: 0; padding: 0; border: 0; } .po-tot dd { font-weight: 700; } .po-tot .grand { font-size: 16px; color: var(--navy); }
.po-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); }
.po-ket { display: grid; gap: 4px; font-weight: 700; font-size: 13px; } .po-ket textarea { margin: 0; font-weight: 400; }
.req { color: #9C2636; font-weight: 600; }
.po-actions { display: flex; gap: 8px; } .po-del { color: #9C2636; margin: 0; }
.po-st { display: inline-block; padding: 3px 12px; border-radius: 10px; font-size: 12px; background: #fff3cd; color: #7a5b00; }
.po-st.ok { background: #dff3e4; color: #1b5e20; } .po-st.bad { background: #fbe3e6; color: #9C2636; } .po-st.off { background: #e8ebf1; color: var(--ink-70); }
@media (max-width: 900px) { .po-foot-grid { grid-template-columns: 1fr; } }
</style>
