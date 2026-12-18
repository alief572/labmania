<script setup lang="ts">
// Ikon cetak dokumen sumber Request Payment (pola Sendigs: kotak teal; abu-abu bila sumber tidak punya dokumen cetak).
import { appUrl } from '../composables/appUrl';

defineProps<{ url?: string | null; label: string }>();
</script>

<template>
    <a v-if="url" class="rp-print" :href="appUrl(url)" target="_blank" rel="noopener" title="Cetak" :aria-label="`Cetak ${label}`">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6" /><rect x="6" y="14" width="12" height="7" /><path d="M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2" /></svg>
    </a>
    <span v-else class="rp-print off" title="Tidak ada dokumen cetak" role="img" :aria-label="`Tidak ada dokumen cetak untuk ${label}`">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6" /><rect x="6" y="14" width="12" height="7" /><path d="M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2" /></svg>
    </span>
</template>

<style scoped>
.rp-print { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; flex-shrink: 0; border-radius: 4px; background: #36a2b0; color: #fff; vertical-align: middle; }
.rp-print svg { width: 14px; height: 14px; }
a.rp-print:hover { background: #2a838f; }
.rp-print.off { background: #b0bec5; opacity: 0.5; }
</style>
