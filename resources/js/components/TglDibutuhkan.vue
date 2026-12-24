<script setup lang="ts">
// Tanggal Dibutuhkan sebagai batas bayar. `tandai` dipakai untuk dokumen yang belum dibayar: terlewat (merah) atau tinggal 3 hari atau kurang (oranye).
import { computed } from 'vue';
import { tanggal } from '../types/prDepartemen';

const props = defineProps<{ value: string | null | undefined; tandai?: boolean; baris?: boolean }>();
const mark = computed(() => {
    if (!props.tandai || !props.value) return null;
    const now = new Date();
    const [y, m, d] = props.value.slice(0, 10).split('-').map(Number);
    const days = Math.round((Date.UTC(y, m - 1, d) - Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())) / 86400000);
    if (days < 0) return { cls: 'late', text: 'Lewat' };
    return days <= 3 ? { cls: 'soon', text: days === 0 ? 'Hari ini' : `${days} hari lagi` } : null;
});
</script>

<template>
    <!-- baris: dipakai di dalam daftar <dl> kolom Tanggal, sejajar dengan Diajukan dan Disetujui. -->
    <template v-if="value && baris"><dt>Dibutuhkan</dt><dd>{{ tanggal(value.slice(0, 10)) }} <em v-if="mark" :class="mark.cls">{{ mark.text }}</em></dd></template>
    <div v-else-if="value" class="tb"><span>Dibutuhkan</span> <b>{{ tanggal(value.slice(0, 10)) }}</b> <em v-if="mark" :class="mark.cls">{{ mark.text }}</em></div>
</template>

<style scoped>
.tb { margin-top: 4px; font-size: 12px; font-weight: 400; }
.tb span { color: var(--ink-70); font-size: 11px; }
.tb b { font-weight: 600; white-space: nowrap; }
em { display: inline-block; margin-left: 4px; padding: 0 6px; border-radius: 6px; font-style: normal; font-weight: 700; font-size: 11px; white-space: nowrap; }
em.late { background: #FBEDEF; color: #9C2636; }
em.soon { background: var(--orange-50); color: #7A3E00; }
</style>
