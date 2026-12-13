<script setup lang="ts">
// Detail Invoice PO (RE view / view_pro / view_ret): read-only, unduh berkas, dan jurnal yang tersimpan.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import PoJurnal from '../../components/PoJurnal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { money } from '../../types/purchaseOrder';

type Inv = { id: number; no_invoice: string; no_po: string; supplier: string; group: string; persen: string; mata_uang: string; tgl_terima: string; tgl_invoice: string; no_invoice_supplier: string; no_faktur_pajak: string; tgl_faktur_pajak: string | null; dpp: string; ppn: string; diskon: string; total: string; bank: string; no_rekening: string; nama_rekening: string; keterangan: string; status: string; no_payment: string | null; file_nama: string | null; jurnal: { coa: string; nm_coa: string; keterangan: string; debit: string; kredit: string }[] };
const props = defineProps<{ inv: Inv }>();
const info = computed(() => [
    ['Nomor PO', props.inv.no_po], ['Nama Supplier', props.inv.supplier], ['No. Purchase Invoice', props.inv.no_invoice], ['Nomor Invoice', props.inv.no_invoice_supplier],
    ['Receive Invoice Date', dmy(props.inv.tgl_terima)], ['Invoice Date', dmy(props.inv.tgl_invoice)], [`Persentase ${props.inv.group} (%)`, props.inv.persen], ['Currency', props.inv.mata_uang],
    ['DPP', money(props.inv.dpp)], ['Nilai PPN', money(props.inv.ppn)], ['Nilai Disc', money(props.inv.diskon)], [`Value ${props.inv.group}`, money(props.inv.total)], ['No. Payment', props.inv.no_payment || '—'],
    ['Nomor Faktur Pajak', props.inv.no_faktur_pajak || '—'], ['Tanggal Faktur Pajak', props.inv.tgl_faktur_pajak ? dmy(props.inv.tgl_faktur_pajak) : '—'],
    ['Keterangan', props.inv.keterangan || '—'],
]);
const bank = computed(() => [['Bank', props.inv.bank], ['No. Bank', props.inv.no_rekening], ['Nama', props.inv.nama_rekening]]);
</script>

<template>
    <Head title="Detail Invoice PO" /><AppLayout title="Detail Invoice PO" full-width>
        <PageHead :title="`Receive Invoice / ${inv.no_invoice}`">
            <span class="pi-st">{{ inv.status }}</span>
            <a v-if="inv.file_nama" class="btn btn-outline" :href="appUrl(`/receive-invoice/${inv.id}/file`)">Download {{ inv.file_nama }}</a>
        </PageHead>
        <div class="batch-card pi-form">
            <dl class="pi-info"><div v-for="[k, v] in info" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div></dl>
            <h3 class="pi-h">Informasi Bank</h3>
            <dl class="pi-info bank"><div v-for="[k, v] in bank" :key="k"><dt>{{ k }}</dt><dd>{{ v }}</dd></div></dl>
            <h3 class="pi-h">Jurnal</h3>
            <PoJurnal :rows="inv.jurnal" :tanggal="inv.tgl_terima" />
            <div><Link class="btn btn-outline" :href="appUrl('/receive-invoice')">Back</Link></div>
        </div>
    </AppLayout>
</template>

<style scoped>
.pi-form { padding: 20px 24px; display: grid; gap: 14px; }
.pi-info.bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
@media (max-width: 700px) { .pi-info, .pi-info.bank { grid-template-columns: 1fr !important; } }
.pi-info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; margin: 0; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.pi-info > div { display: flex; flex-direction: column; gap: 3px; padding: 10px 14px; border: 0; background: transparent; min-width: 0; }
.pi-info dt { margin: 0; padding: 0; border: 0; font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ink-70); }
.pi-info dd { margin: 0; padding: 0; border: 0; font-weight: 600; word-break: break-word; }
.pi-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); }
.pi-st { display: inline-block; padding: 3px 12px; border-radius: 10px; font-size: 12px; background: #e8ebf1; color: var(--navy); }
</style>
