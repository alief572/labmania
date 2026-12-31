<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import InvoiceDetail from '../../components/InvoiceDetail.vue';
import { tglPanjang } from '../../composables/tanggal';
type Detail = InstanceType<typeof InvoiceDetail>['$props'];
defineProps<{invoice:Detail['invoice'];snapshot:Detail['snapshot'];journal:Detail['journal'];setor:Detail['setor'];canManage:boolean;today:string;pembuat:string;catatan:Detail['catatan']}>();
</script>
<template><Head :title="invoice.nomor"/><AppLayout title="Invoice"><PageHead :title="invoice.nomor" :description="`${tglPanjang(invoice.tanggal)} · ${invoice.status==='batal'?'Batal':'Invoiced'} · ${invoice.tanggal_bayar?'Dibayar '+tglPanjang(invoice.tanggal_bayar):'Belum dibayar'}`" reference="IVC-FR-13"><Link :href="appUrl('/invoicing?tab=invoiced')">Kembali ke Invoicing</Link></PageHead><InvoiceDetail :invoice="invoice" :snapshot="snapshot" :journal="journal" :setor="setor" :can-manage="canManage" :today="today" :pembuat="pembuat" :catatan="catatan" /></AppLayout></template>
