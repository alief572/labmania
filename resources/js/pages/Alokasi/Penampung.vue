<script setup lang="ts">
// Penampung alokasi per jenis (RE alokasi/penampung): daftar split yang ditujukan ke jenis ini, baca saja. Tujuan transaksi ditentukan lewat menu Alokasi.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { tanggal } from '../../types/prDepartemen';

defineProps<{ jenis: number; judul: string; base: string; banks: { id: number; label: string }[] }>();
const f = reactive({ dari: '', sampai: '', bank: '' });
const filters = computed(() => ({ dari: f.dari, sampai: f.sampai, bank: f.bank }));
const columns = ['No', 'Tanggal Transaksi', 'Referensi', 'Bank / Rekening', 'Keterangan', 'Nominal Alokasi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
const reset = () => { f.dari = ''; f.sampai = ''; f.bank = ''; };
</script>

<template>
    <Head :title="judul" /><AppLayout :title="judul" full-width>
        <PageHead :title="judul" />
        <p class="notice">Daftar alokasi rekening koran untuk jenis ini. Tentukan tujuan transaksi melalui menu <Link :href="appUrl('/alokasi')">Alokasi</Link>.</p>
        <div class="batch-card">
            <form class="pn-bar" @submit.prevent>
                <label>Dari tanggal <input v-model="f.dari" type="date" :max="f.sampai || undefined" /></label>
                <label>Sampai tanggal <input v-model="f.sampai" type="date" :min="f.dari || undefined" /></label>
                <label>Rekening bank <select v-model="f.bank"><option value="">Semua</option><option v-for="b in banks" :key="b.id" :value="b.id">{{ b.label }}</option></select></label>
                <button type="button" class="btn btn-outline sm" @click="reset">Reset</button>
            </form>
            <ServerTable :url="`/${base}/data`" :label="judul" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ tanggal(row.tanggal_transaksi) }}</template>
                <template #cell-2="{ row }">{{ row.reference_no || '—' }}</template>
                <template #cell-3="{ row }">{{ row.bank }}</template>
                <template #cell-4="{ row }">{{ row.keterangan }}</template>
                <template #cell-5="{ row }">{{ Number(row.nominal).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }}</template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.pn-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pn-bar label { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.pn-bar input, .pn-bar select { margin: 0; }
.pn-bar select { min-width: 230px; }
</style>
