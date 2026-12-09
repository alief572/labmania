<script setup lang="ts">
// Detail Payment (PAY-FR-14, PAY-FR-15): header, rencana vs aktual, dokumen, jurnal, bukti bayar, dan tombol voucher BBK. Baca saja.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { ACTUAL_BEARER_LABEL, type PayPlan } from '../../types/payment';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL } from '../../types/requestPayment';

type Diff = { label: string; rencana: string; aktual: string; beda: boolean };
type Journal = { id: number; coa: string; nm_coa: string; keterangan: string; debit: string; kredit: string };
const props = defineProps<{
    payment: Record<string, string | number | null>; plan: PayPlan; differences: Diff[]; jurnal: Journal[]; files: { id: number; nama_file: string }[];
    docs: { id: number; nomor: string; jenis: string; deskripsi: string; pemohon: string | null; dpp: string; nilai_ppn: string; nilai_pph: string; dibayarkan: string; coa_beban: string }[];
}>();
const p = computed(() => props.payment as Record<string, string>);
const money = (v: string | number) => (Number(v) ? rupiah(Number(v)) : '-');
const show = (d: Diff, v: string) => (d.label === 'Penanggung biaya bank' ? v : rupiah(Number(v)));
const totalDebit = computed(() => props.jurnal.reduce((s, r) => s + Number(r.debit), 0));
const totalCredit = computed(() => props.jurnal.reduce((s, r) => s + Number(r.kredit), 0));
</script>

<template>
    <Head :title="`Payment ${p.no_payment}`" /><AppLayout :title="`Payment ${p.no_payment}`" full-width>
        <PageHead :title="`Payment ${p.no_payment}`">
            <Link class="btn btn-outline" :href="appUrl('/record-payment')">&larr; Kembali ke Record Payment</Link>
            <a v-if="jurnal.length" class="btn btn-accent" :href="appUrl(`/record-payment/${p.id}/voucher`)" target="_blank" rel="noopener">Voucher BBK</a>
        </PageHead>
        <section class="pay-card" aria-label="Ringkasan">
            <dl class="pay-meta">
                <div><dt>No. Payment</dt><dd>{{ p.no_payment }}</dd></div>
                <div><dt>No. BBK</dt><dd>{{ p.bbk_no }}</dd></div>
                <div><dt>Tanggal bayar</dt><dd>{{ tanggal(p.tgl_bayar) }}</dd></div>
                <div><dt>No. Pengajuan</dt><dd>{{ p.batch }} · Transfer {{ p.urutan }}</dd></div>
                <div><dt>Bank pembayar</dt><dd>{{ p.bank_pembayar || '—' }} {{ p.rek_pembayar }}<small class="block muted">{{ p.nama_pembayar }}</small></dd></div>
                <div><dt>Transfer ke</dt><dd>{{ p.nama }}<small class="block muted">{{ p.bank_tujuan }} · {{ p.no_rek }}</small></dd></div>
                <div class="wide"><dt>Keterangan pembayaran</dt><dd>{{ p.keterangan || '—' }}</dd></div>
            </dl>
            <p v-if="files.length" class="pay-files"><b>Bukti bayar:</b>
                <a v-for="f in files" :key="f.id" :href="appUrl(`/documents/payment/${f.id}`)" target="_blank" rel="noopener">{{ f.nama_file }}</a></p>
        </section>
        <section class="pay-card" aria-label="Rencana dan aktual">
            <h2>Rencana vs aktual</h2>
            <div class="pay-scroll">
                <table>
                    <thead><tr><th>Komponen</th><th class="r">Request Payment (rencana)</th><th class="r">Payment (aktual)</th><th>Status</th></tr></thead>
                    <tbody>
                        <tr v-for="d in differences" :key="d.label" :class="{ diff: d.beda }">
                            <td>{{ d.label }}</td><td class="r">{{ show(d, d.rencana) }}</td><td class="r">{{ show(d, d.aktual) }}</td>
                            <td><span class="badge" :class="d.beda ? 'st-ditolak' : 'st-disetujui'">{{ d.beda ? 'Berbeda' : 'Sesuai' }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="pay-card" aria-label="Dokumen">
            <h2>Dokumen</h2>
            <div class="pay-scroll">
                <table>
                    <thead><tr><th>No. pengajuan</th><th>Jenis</th><th>Pemohon</th><th>Keperluan</th><th>Akun beban</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPh</th><th class="r">Dibayarkan</th></tr></thead>
                    <tbody>
                        <tr v-for="d in docs" :key="d.id"><td><b>{{ d.nomor }}</b></td><td>{{ JENIS_LABEL[d.jenis] ?? d.jenis }}</td><td>{{ d.pemohon || '—' }}</td><td>{{ d.deskripsi }}</td><td>{{ d.coa_beban }}</td>
                            <td class="r">{{ rupiah(Number(d.dpp)) }}</td><td class="r">{{ money(d.nilai_ppn) }}</td><td class="r">{{ money(d.nilai_pph) }}</td><td class="r"><b>{{ rupiah(Number(d.dibayarkan)) }}</b></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="pay-card" aria-label="Jurnal">
            <h2>Jurnal <small class="muted">staging, belum diposting</small></h2>
            <div class="pay-scroll">
                <table>
                    <thead><tr><th>No. akun</th><th>Nama akun</th><th>Keterangan</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                    <tbody><tr v-for="r in jurnal" :key="r.id"><td>{{ r.coa }}</td><td>{{ r.nm_coa }}</td><td>{{ r.keterangan }}</td><td class="r">{{ money(r.debit) }}</td><td class="r">{{ money(r.kredit) }}</td></tr></tbody>
                    <tfoot><tr><td colspan="3"><b>Total</b></td><td class="r"><b>{{ rupiah(totalDebit) }}</b></td><td class="r"><b>{{ rupiah(totalCredit) }}</b></td></tr></tfoot>
                </table>
            </div>
        </section>
        <p class="muted">Penanggung rencana {{ BEARER_LABEL[String(p.bearer)] }}, aktual {{ ACTUAL_BEARER_LABEL[String(p.actual_bearer)] ?? p.actual_bearer }}.</p>
    </AppLayout>
</template>

<style scoped>
.pay-card { margin: 0 0 14px; padding: 12px 14px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.pay-card h2 { margin: 0 0 10px; font-size: 15px; color: var(--navy); }
.pay-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px 20px; margin: 0; }
.pay-meta dt { color: var(--ink-70); font-size: 12px; }
.pay-meta dd { margin: 2px 0 0; font-weight: 600; }
.pay-meta .wide { grid-column: 1 / -1; }
.pay-files { display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 12px 0 0; }
.pay-scroll { overflow-x: auto; }
.pay-scroll table { width: 100%; border-collapse: collapse; }
.pay-scroll th, .pay-scroll td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.pay-scroll th { white-space: nowrap; font-size: 12px; letter-spacing: .03em; text-transform: uppercase; background: var(--navy); color: #fff; }
.pay-scroll tfoot td { border-bottom: 0; background: #F2F6FA; }
.pay-scroll .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pay-scroll tr.diff td { background: #FFF4E5; }
.block { display: block; }
</style>
