<script setup lang="ts">
// Pelaporan Petty Cash (RE expense_petty_cash pelaporan/index): daftar pelaporan dengan filter status, kolom Kontrol Saldo (Sesuai atau Selisih), alasan penolakan, dan aksi Ajukan, Detail, Cetak.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';
import { rp, statusPill } from '../../types/pettyCash';

const keyword = ref('');
const status = ref('');
const filters = computed(() => ({ status: status.value }));
const columns = ['No', 'No Pelaporan', 'Periode', 'Petty Cash', 'Pencatatan', 'Total Periode', 'Kontrol Saldo', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
const reset = () => { status.value = ''; keyword.value = ''; };
</script>

<template>
    <Head title="Pelaporan Petty Cash" /><AppLayout title="Pelaporan Petty Cash" full-width>
        <PageHead title="Pelaporan Petty Cash" />
        <p class="notice">Pelaporan dibuat dari <Link :href="appUrl('/petty-cash')">Transaksi Petty Cash</Link> (centang pencatatan lalu Buat Pelaporan). Pelaporan Draft diajukan setelah saldo petty cash dikonfirmasi.</p>
        <div class="batch-card">
            <div class="pl-bar">
                <label>Status <select v-model="status" aria-label="Filter status"><option value="">Semua</option><option value="draft">Draft</option><option value="waiting">Waiting Approval</option><option value="approved">Approved</option><option value="reject">Reject</option></select></label>
                <button type="button" class="btn btn-outline sm" @click="reset">Reset</button>
                <label class="pl-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no pelaporan, petty cash, pembuat…" aria-label="Cari pelaporan" /></label>
            </div>
            <ServerTable url="/petty-cash-pelaporan/data" label="Pelaporan petty cash" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pelaporan }}</b></span><small class="pl-sub">{{ row.nama }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.periode_start) }} s/d {{ tanggal(row.periode_end) }}</template>
                <template #cell-3="{ row }">{{ row.master }}</template>
                <template #cell-4="{ row }">{{ row.jumlah }}</template>
                <template #cell-5="{ row }">{{ rp(row.grand_total) }}</template>
                <template #cell-6="{ row }"><template v-if="row.selisih === null"><span class="pl-sub">—</span></template>
                    <span v-else class="pl-ks" :class="Number(row.selisih) === 0 ? 'ok' : 'diff'">{{ Number(row.selisih) === 0 ? 'Sesuai' : `Selisih ${Number(row.selisih) > 0 ? '+' : ''}${Number(row.selisih).toLocaleString('id-ID')}` }}</span></template>
                <template #cell-7="{ row }"><span class="badge" :class="statusPill(row.status)">{{ row.status_label }}</span>
                    <small v-if="row.alasan_reject" class="pl-bad"><b>Alasan penolakan:</b> {{ row.alasan_reject }}</small></template>
                <template #cell-8="{ row }"><div class="pl-actions">
                    <Link v-if="row.can_submit" class="btn btn-accent sm" :href="appUrl(`/petty-cash-pelaporan/${row.id}/konfirmasi`)">Ajukan</Link>
                    <Link class="btn btn-outline sm" :href="appUrl(`/petty-cash-pelaporan/${row.id}`)">Detail</Link>
                    <a class="btn btn-outline sm" :href="appUrl(`/petty-cash-pelaporan/${row.id}/print`)" target="_blank" rel="noopener">Cetak</a>
                </div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.pl-bar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pl-bar label { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.pl-bar select { margin: 0; min-width: 170px; }
.pl-search { margin-left: auto; } .pl-search input { width: 320px; max-width: 100%; margin: 0; }
.pl-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.pl-bad { display: block; margin-top: 4px; max-width: 260px; font-size: 11px; color: #9C2636; }
.pl-ks { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.pl-ks.ok { background: #E3F3EA; color: #1F6B4F; } .pl-ks.diff { background: #FFF1D0; color: #6B4A00; }
.pl-actions { display: flex; gap: 6px; flex-wrap: wrap; }
</style>
