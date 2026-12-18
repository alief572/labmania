<script setup lang="ts">
// Detail Pelaporan Petty Cash (RE expense_petty_cash pelaporan/view): ringkasan, kontrol saldo tersimpan, alasan reject, panel pencatatan dengan evidence dan jurnal, riwayat.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import PettyCashReview from '../../components/PettyCashReview.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import type { Pelaporan } from '../../types/pettyCash';

defineProps<{ pelaporan: Pelaporan }>();
const dt = (v: string | null) => (v ? v.slice(0, 16).replace('T', ' ') : '');
</script>

<template>
    <Head :title="`Pelaporan ${pelaporan.no_pelaporan}`" /><AppLayout title="Pelaporan Petty Cash" full-width>
        <PageHead :title="`Pelaporan ${pelaporan.no_pelaporan}`" :description="pelaporan.master">
            <a class="btn btn-outline" :href="appUrl(`/petty-cash-pelaporan/${pelaporan.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <Link class="btn btn-ghost" :href="appUrl('/petty-cash-pelaporan')">← Kembali</Link>
        </PageHead>
        <PettyCashReview :p="pelaporan" />
        <section class="batch-card sh-log" aria-label="Riwayat">
            <h3>Riwayat</h3>
            <ul><li v-for="(l, i) in pelaporan.log" :key="i"><b>{{ l.label }}</b> oleh {{ l.by || '—' }} · {{ dt(l.date) }}<template v-if="l.note"> — {{ l.note }}</template></li></ul>
        </section>
    </AppLayout>
</template>

<style scoped>
.sh-log { margin-top: 16px; padding: 14px 16px; }
.sh-log h3 { margin: 0 0 8px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--navy); }
.sh-log ul { margin: 0; padding-left: 18px; display: grid; gap: 4px; font-size: 13px; }
</style>
