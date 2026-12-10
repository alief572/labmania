<script setup lang="ts">
import { computed } from 'vue';
import type { PrProgressData } from '../types/prDepartemen';
// Progress PR: bar tiga tahap (PR — Finance, PR — Direktur, Metode Pembelian) dengan titik berwarna di sepanjang garis, nama tahap aktif, label status, dan catatan.
// Status tidak hanya warna: teks tahap dan label dibaca pembaca layar. Isi dihitung server (PrDepartemen::progress).
const props = defineProps<{ progress: PrProgressData }>();
const stateText: Record<string, string> = { done: 'selesai', active: 'sedang berjalan', reject: 'ditolak', pending: 'belum' };
const total = computed(() => Math.max(props.progress.stages.length - 1, 1));
// Garis terisi sampai titik tahap berjalan (tahap 1 = 0%, tahap terakhir = 100%).
const fill = computed(() => `${Math.min(Math.max(props.progress.stage - 1, 0) / total.value, 1) * 100}%`);
const current = computed(() => props.progress.stages.find(s => s.no === props.progress.stage)?.name ?? '');
</script>

<template>
    <div class="prp">
        <div class="prp-bar" role="img" :aria-label="`Tahap ${progress.stage} dari ${progress.stages.length}: ${current}, ${stateText[progress.state]}`">
            <span class="line" aria-hidden="true"><span class="fill" :class="`f-${progress.state}`" :style="{ width: fill }" /></span>
            <ol class="steps">
                <li v-for="s in progress.stages" :key="s.no" :class="`s-${s.state}`" :title="`${s.name} (${stateText[s.state]})`"><span class="dot" aria-hidden="true" /></li>
            </ol>
        </div>
        <div class="prp-stage">{{ current }}</div>
        <span class="prp-badge" :class="`t-${progress.state}`">{{ progress.text }}</span>
        <small v-if="progress.reason" class="prp-meta">Alasan: {{ progress.reason }}</small>
        <small v-else-if="progress.meta" class="prp-meta">{{ progress.meta }}</small>
    </div>
</template>

<style scoped>
.prp { min-width: 210px; display: grid; gap: 4px; justify-items: start; }
.prp-bar { position: relative; width: 100%; height: 14px; }
.line { position: absolute; left: 6px; right: 6px; top: 6px; height: 2px; border-radius: 2px; background: var(--line); }
.fill { display: block; height: 100%; border-radius: 2px; background: #1B7F4B; }
.fill.f-reject { background: #1B7F4B; }
.steps { position: relative; display: flex; justify-content: space-between; margin: 0; padding: 0; list-style: none; }
.dot { display: block; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #C9D2DE; background: #fff; box-sizing: border-box; }
.s-done .dot { background: #1B7F4B; border-color: #1B7F4B; }
.s-active .dot { background: #D99A1E; border-color: #D99A1E; }
.s-reject .dot { background: #9C2636; border-color: #9C2636; }
.prp-stage { font-size: 12px; font-weight: 700; color: var(--ink); }
.prp-badge { display: inline-block; padding: 2px 9px; border-radius: 6px; font-size: 11px; font-weight: 600; background: #FFF3D6; color: #7A5200; }
.t-reject { background: #FBE3E6; color: #9C2636; }
.t-done { background: #DDF3E6; color: #17623A; }
.prp-meta { display: block; color: var(--ink-70); font-size: 11px; overflow-wrap: anywhere; }
</style>
