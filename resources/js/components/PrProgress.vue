<script setup lang="ts">
import type { PrProgressData } from '../types/prDepartemen';
// Progress PR: tiga tahap tetap dengan status teks (bukan hanya warna). Isi dihitung server (PrDepartemen::progress).
defineProps<{ progress: PrProgressData }>();
const stateText: Record<string, string> = { done: 'selesai', active: 'sedang berjalan', reject: 'ditolak', pending: 'belum' };
</script>

<template>
    <div class="prp">
        <ol class="prp-steps">
            <li v-for="s in progress.stages" :key="s.no" :class="`s-${s.state}`">
                <span class="dot" aria-hidden="true" /><span class="nm">{{ s.name }}</span><span class="sr-only"> ({{ stateText[s.state] }})</span>
            </li>
        </ol>
        <div class="prp-text" :class="`t-${progress.state}`">{{ progress.text }}</div>
        <small v-if="progress.reason" class="prp-meta">Alasan: {{ progress.reason }}</small>
        <small v-else-if="progress.meta" class="prp-meta">{{ progress.meta }}</small>
    </div>
</template>

<style scoped>
.prp { min-width: 210px; }
.prp-steps { display: flex; gap: 10px; list-style: none; margin: 0 0 4px; padding: 0; flex-wrap: wrap; }
.prp-steps li { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; color: var(--ink-70); }
.dot { width: 10px; height: 10px; border-radius: 50%; border: 2px solid var(--line); background: #fff; flex: none; }
.s-done .dot { background: var(--navy); border-color: var(--navy); }
.s-active .dot { background: var(--gold); border-color: var(--gold); }
.s-reject .dot { background: #9C2636; border-color: #9C2636; }
.s-reject .nm { color: #9C2636; font-weight: 700; }
.s-active .nm { color: var(--ink); font-weight: 700; }
.prp-text { font-size: 12px; font-weight: 600; }
.t-reject { color: #9C2636; }
.prp-meta { display: block; color: var(--ink-70); overflow-wrap: anywhere; }
</style>
