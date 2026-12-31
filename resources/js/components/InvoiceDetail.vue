<script setup lang="ts">
import { appUrl } from '../composables/appUrl';
import { ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import ConfirmDialog from './ConfirmDialog.vue';
import InvoiceAmounts from './InvoiceAmounts.vue';
import SalesOrderNotes from './SalesOrderNotes.vue';
import InvoiceJournal from './InvoiceJournal.vue';
import { money, type Snapshot, type SoNotes, type Journal } from '../types/salesOrder';
import { rangePanjang, tglPanjang } from '../composables/tanggal';
import { useConfirmedMutation } from '../composables/confirmedMutation';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
type InvoiceRow = { id: number; nomor: string; tanggal: string; tgl_jatuh_tempo: string; keterangan_tambahan: string | null; no_faktur: string | null; tgl_faktur?: string | null; perlakuan_ppn: string; status: string; termin_ke?: number | null; batal_alasan?: string; batal_date?: string; tanggal_bayar: string | null; keterangan_bayar: string | null; penjualan: string; dpp: string; ppn: string; biaya_lain: string; total_tagihan: string; piutang: string };
const props = defineProps<{ invoice: InvoiceRow; snapshot: Snapshot; journal: Journal[]; setor: { tanggal: string; nomor: string | null } | null; canManage: boolean; today: string; pembuat?: string; catatan?: SoNotes | null; initialAction?: string }>();
const emit=defineEmits<{saved:[];busy:[value:boolean]}>();
const fakturable = () => props.canManage && props.invoice.status==='invoiced' && !!props.snapshot.quotation.is_ppn;
const eligible = (value?:string) => value==='faktur' ? fakturable() : value==='keterangan' ? props.canManage : props.canManage && props.invoice.status==='invoiced' && (value==='pembayaran' ? !props.invoice.tanggal_bayar : value==='bukti-setor' && props.invoice.perlakuan_ppn==='WAPU' && BigInt(props.invoice.ppn)>0n && !props.setor);
const action = ref(eligible(props.initialAction) ? props.initialAction || '' : '');
const form = useForm({ tanggal: props.today, keterangan: '', nomor: '' });
const fakturForm = useForm({ no_faktur: props.invoice.no_faktur ?? '', tgl_faktur: props.invoice.tgl_faktur ?? props.invoice.tanggal });
const saveFaktur = () => confirmation.form(fakturForm, 'post', `/invoicing/${props.invoice.id}/faktur`, { title: 'Simpan Nomor Faktur?', text: `${props.invoice.nomor}: ${fakturForm.no_faktur}` }, { preserveScroll: true, onSuccess: () => { action.value = ''; emit('saved'); } });
const ketForm = useForm({ keterangan_tambahan: props.invoice.keterangan_tambahan ?? '' });
const saveKet = () => ketForm.post(appUrl(`/invoicing/${props.invoice.id}/keterangan`), { preserveScroll: true, onSuccess: () => { action.value = ''; emit('saved'); } });
const kepada = () => props.snapshot.quotation.kepada_nama || props.snapshot.company?.name_customer || '—';
const ppnLabel = () => !props.snapshot.quotation.is_ppn ? 'Tanpa PPN' : props.invoice.perlakuan_ppn === 'KB' ? 'Kawasan Berikat' : props.invoice.perlakuan_ppn === 'NONPKP' ? 'Non PKP' : props.invoice.perlakuan_ppn;
const coaPenjualan = () => { const j = props.journal.find((r) => r.jenis === 'invoice' && BigInt(String(r.credit).split('.')[0] || '0') > 0n && !/ppn/i.test(r.nama_coa)); return j ? `${j.no_coa} · ${j.nama_coa}` : '—'; };
const pesertaTeks = () => `${props.snapshot.peserta.length} — ${props.snapshot.peserta.map((p) => p.nama).join(', ')}`;
watch(()=>form.processing || fakturForm.processing || ketForm.processing || confirming.value,value=>emit('busy',value),{immediate:true});

const page = usePage();
const allowed = (menu: string) => ((page.props.permissions as Record<string, string[]>)?.[menu] || []).includes('View');
const save = () => confirmation.form(form, 'post', `/invoicing/${props.invoice.id}/${action.value}`, { title: action.value === 'pembayaran' ? 'Catat pelunasan penuh?' : 'Terima bukti setor WAPU?', text: `${props.invoice.nomor}: ${money(action.value === 'pembayaran' ? props.invoice.piutang : props.invoice.ppn)}. Pencatatan satu kali dan tidak dapat diedit.`, danger: true }, { preserveScroll: true, onSuccess: () => { action.value = ''; form.reset(); emit('saved'); } });
</script>
<template><div class="invoice-detail">
        <div class="row-actions"><a :href="appUrl(`/invoicing/${invoice.id}/pdf`)" target="_blank" rel="noopener">Print Invoice</a><a v-if="invoice.status === 'invoiced'" :href="appUrl(`/invoicing/${invoice.id}/kuitansi`)" target="_blank" rel="noopener">Print Kuitansi</a><button v-if="fakturable()" type="button" @click="action = 'faktur'; fakturForm.clearErrors()">{{ invoice.no_faktur ? 'Ubah' : 'Isi' }} Nomor Faktur</button><button v-if="canManage && !invoice.tanggal_bayar && invoice.status === 'invoiced'" type="button" @click="action = 'pembayaran'; form.clearErrors()">Catat Pembayaran</button><button v-if="canManage && invoice.status === 'invoiced' && invoice.perlakuan_ppn === 'WAPU' && BigInt(invoice.ppn) > 0n && !setor" type="button" @click="action = 'bukti-setor'; form.clearErrors()">Terima Bukti Setor WAPU</button></div>
        <section v-if="invoice.status === 'batal'" class="panel" role="status"><h2>Invoice Batal</h2><p>{{ tglPanjang(invoice.batal_date) }}: {{ invoice.batal_alasan }}</p><p>Nilai dan jurnal historis tetap tersimpan. Pembalikan jurnal dilakukan manual.</p></section>
        <section class="panel"><h2>Data Invoice</h2><dl class="kv-list">
            <dt>No. Program</dt><dd><span class="tag" :class="snapshot.program.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ snapshot.program.jenis === 'b2b' ? 'B2B' : 'Public' }}</span> <span class="code">{{ snapshot.program.nomor }}</span> · {{ snapshot.judul }}</dd>
            <dt>Jadwal</dt><dd>{{ rangePanjang(snapshot.program.tgl_mulai, snapshot.program.tgl_selesai) }} · {{ snapshot.program.waktu }} · {{ snapshot.program.lokasi }}</dd>
            <dt>Tanggal Invoice</dt><dd>{{ tglPanjang(invoice.tanggal) }}</dd>
            <dt>Jatuh Tempo</dt><dd>{{ tglPanjang(invoice.tgl_jatuh_tempo) }}</dd>
            <dt>Kepada</dt><dd>{{ kepada() }} <span class="tag">{{ snapshot.quotation.tujuan === 'company' ? 'Company' : 'Personal' }}</span></dd>
            <dt>Alamat</dt><dd class="pre">{{ snapshot.quotation.alamat || '—' }}</dd>
            <dt>Ditujukan</dt><dd>{{ snapshot.quotation.tujuan === 'company' ? snapshot.quotation.up_nama || '—' : kepada() }}</dd>
            <dt v-if="snapshot.quotation.is_ppn && snapshot.pembeli">Data Pembeli</dt><dd v-if="snapshot.quotation.is_ppn && snapshot.pembeli">{{ snapshot.pembeli.nama || kepada() }}<br>{{ snapshot.pembeli.alamat || '—' }}<br>{{ snapshot.pembeli.jenis }} {{ snapshot.pembeli.nomor || '—' }}</dd>
            <dt>No. Sales Order</dt><dd><Link v-if="allowed('sales_order')" :href="appUrl(`/sales-order/${snapshot.so.id}`)">{{ snapshot.so.nomor }}</Link><span v-else>{{ snapshot.so.nomor }}</span></dd>
            <dt>No. Penawaran</dt><dd><Link v-if="allowed('quotation_program')" :href="appUrl(`/quotation/${snapshot.quotation.id}`)">{{ snapshot.quotation.nomor }}</Link><span v-else>{{ snapshot.quotation.nomor }}</span> · {{ kepada() }}</dd>
            <dt>Peserta</dt><dd>{{ pesertaTeks() }}</dd>
            <dt>Perlakuan PPN</dt><dd>{{ ppnLabel() }}</dd>
            <dt>Nomor Faktur</dt><dd>{{ invoice.no_faktur || (snapshot.quotation.is_ppn ? 'Belum diisi' : '—') }}<template v-if="invoice.tgl_faktur"> ({{ tglPanjang(invoice.tgl_faktur) }})</template></dd>
            <dt>Keterangan tambahan</dt><dd class="pre"><template v-if="invoice.keterangan_tambahan">{{ invoice.keterangan_tambahan }}</template><span v-else class="muted">Tidak diisi (tidak dicetak)</span> <button v-if="canManage" type="button" class="btn btn-ghost sm" @click="action = 'keterangan'; ketForm.clearErrors()">Ubah</button></dd>
            <dt>Dibuat oleh</dt><dd>{{ pembuat || '—' }}</dd>
            <dt>COA Penjualan</dt><dd>{{ coaPenjualan() }}</dd>
            <dt v-if="invoice.termin_ke">Termin</dt><dd v-if="invoice.termin_ke">{{ invoice.termin_ke }}<template v-if="snapshot.termin"> dari {{ snapshot.termin.dari }} · {{ snapshot.termin.persen }}% · {{ snapshot.termin.keterangan }}</template></dd>
            <dt>Pembayaran</dt><dd>{{ invoice.tanggal_bayar ? `Dibayar ${tglPanjang(invoice.tanggal_bayar)}${invoice.keterangan_bayar ? ` · ${invoice.keterangan_bayar}` : ''}` : 'Belum dibayar' }}</dd>
            <dt v-if="setor">Bukti setor WAPU</dt><dd v-if="setor">{{ tglPanjang(setor.tanggal) }}<template v-if="setor.nomor"> · {{ setor.nomor }}</template></dd>
        </dl></section>
        <SalesOrderNotes v-if="catatan" :data="catatan" readonly />
        <section class="panel"><h2>Rincian Tagihan</h2><p>{{ snapshot.quotation.skema_harga === 'allin' ? 'All-in 1 company' : 'Satu Invoice per SO' }} · {{ snapshot.peserta.length }} peserta Deal · Harga {{ money(snapshot.quotation.skema_harga === 'allin' ? snapshot.quotation.harga_allin : snapshot.quotation.harga_peserta) }} · Diskon {{ money(snapshot.quotation.diskon) }}</p></section>
        <section class="panel"><h2>Perhitungan</h2><div class="invoice-amounts"><InvoiceAmounts :amounts="{ penjualan: invoice.penjualan, dpp: invoice.dpp, ppn: invoice.ppn, biaya_lain: invoice.biaya_lain, total_tagihan: invoice.total_tagihan, piutang: invoice.piutang }" :treatment="invoice.perlakuan_ppn" :taxed="!!snapshot.quotation.is_ppn" /></div></section>
        <section class="panel"><h2>Jurnal Invoice &amp; Bukti Setor</h2><InvoiceJournal :rows="journal" :program="snapshot.program.nomor" /></section>
        <ConfirmDialog v-if="action === 'faktur'" :title="invoice.no_faktur ? 'Ubah Nomor Faktur' : 'Isi Nomor Faktur'" confirm-label="Simpan" :busy="fakturForm.processing || confirming" @confirm="saveFaktur" @cancel="action = ''"><p>{{ invoice.nomor }}</p><label>Nomor Faktur<input v-model="fakturForm.no_faktur" maxlength="100" required /></label><label>Tanggal Faktur<input v-model="fakturForm.tgl_faktur" type="date" /></label><p v-for="e in fakturForm.errors" :key="e" class="error" role="alert">{{ e }}</p></ConfirmDialog>
        <ConfirmDialog v-else-if="action === 'keterangan'" title="Keterangan tambahan" confirm-label="Simpan" :busy="ketForm.processing" @confirm="saveKet" @cancel="action = ''"><p>{{ invoice.nomor }}</p><label>Keterangan tambahan (opsional)<textarea v-model="ketForm.keterangan_tambahan" rows="3" maxlength="500" placeholder="mis. No PO customer: PO/2026/123"></textarea></label><small class="muted">Kosongkan bila tidak perlu dicetak.</small><p v-for="e in ketForm.errors" :key="e" class="error" role="alert">{{ e }}</p></ConfirmDialog>
        <ConfirmDialog v-else-if="action" :title="action === 'pembayaran' ? 'Catat pelunasan penuh?' : 'Terima bukti setor WAPU?'" confirm-label="Simpan" :busy="form.processing || confirming" @confirm="save" @cancel="action = ''"><p>{{ invoice.nomor }} · {{ money(action === 'pembayaran' ? invoice.piutang : invoice.ppn) }}</p><p>Pencatatan satu kali dan tidak dapat diedit.</p><label>Tanggal<input v-model="form.tanggal" type="date" :max="today" required /></label><label v-if="action === 'pembayaran'">Keterangan<input v-model="form.keterangan" maxlength="100" /></label><label v-else>Nomor bukti setor (opsional)<input v-model="form.nomor" maxlength="100" /></label><p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p></ConfirmDialog>
</div></template>
