<script setup lang="ts">
// Historical Alokasi (RE historical_alokasi): riwayat aksi alokasi (unggah, manual, split) per transaksi, baca saja.
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const f = reactive({ q: '', dari: '', sampai: '' });
const filters = computed(() => ({ dari: f.dari, sampai: f.sampai }));
const columns = ['No', 'Waktu', 'Aksi', 'No Alokasi', 'Transaksi', 'Deskripsi'].map(t => ({ title: t, orderable: false }));
const aksiLabel: Record<string, string> = { UPLOAD_REKENING: 'Upload Rekening', MANUAL_INSERT: 'Alokasi Manual', SPLIT_ALOKASI: 'Split Alokasi' };
const waktu = (v?: string | null) => (v ? `${tanggal(v)} ${v.slice(11, 16)}` : '—');
</script>

<template>
    <Head title="Historical Alokasi" /><AppLayout title="Historical Alokasi" full-width>
        <PageHead title="Historical Alokasi" />
        <div class="batch-card">
            <form class="hs-bar" @submit.prevent>
                <label>Dari <input v-model="f.dari" type="date" :max="f.sampai || undefined" /></label>
                <label>Sampai <input v-model="f.sampai" type="date" :min="f.dari || undefined" /></label>
                <label class="hs-search"><span class="sr-only">Cari</span><input v-model="f.q" type="search" maxlength="100" placeholder="Cari deskripsi, no alokasi, keterangan…" aria-label="Cari riwayat" /></label>
            </form>
            <ServerTable url="/alokasi/historical/data" label="Historical alokasi" :keyword="f.q" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }">{{ waktu(row.date) }}<small class="hs-sub">{{ row.oleh || '—' }}</small></template>
                <template #cell-2="{ row }"><span class="badge st-sebagian">{{ aksiLabel[row.aksi] ?? row.aksi }}</span></template>
                <template #cell-3="{ row }">{{ row.no_alokasi }}</template>
                <template #cell-4="{ row }">{{ tanggal(row.tanggal_transaksi) }}<small class="hs-sub" :title="row.keterangan">{{ row.keterangan }}</small></template>
                <template #cell-5="{ row }">{{ row.deskripsi }}</template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.hs-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.hs-bar label { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.hs-bar input { margin: 0; }
.hs-search { margin-left: auto; }
.hs-search input { width: 300px; max-width: 100%; }
.hs-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
