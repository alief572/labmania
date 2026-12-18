<script setup lang="ts">
// Halaman penuh untuk tautan langsung; daftar membuka isi yang sama sebagai modal (ExpenseDetailDialog).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ExpenseDetail, { type ExpenseDetailProps } from '../../components/ExpenseDetail.vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
const props = defineProps<ExpenseDetailProps>();
</script>
<template>
    <Head :title="header.nomor" /><AppLayout title="Pengajuan Biaya">
        <PageHead :title="`${header.jenis === 'direct_payment' ? 'Direct Payment' : 'Kasbon'} ${header.nomor}`" :description="program.judul"><Link :href="appUrl(`/pengajuan-biaya/program/${program.id}?kategori=${header.tipe_biaya}`)">Program {{ program.nomor }}</Link></PageHead>
        <section class="panel"><ExpenseDetail :detail="props" /></section>
    </AppLayout>
</template>
