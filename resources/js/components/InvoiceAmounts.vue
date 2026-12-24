<script setup lang="ts">
import { computed } from 'vue';
import { money } from '../types/salesOrder';
const props = defineProps<{ amounts: Record<string, string>; treatment: string; taxed: boolean }>();
const hasLain = computed(() => BigInt(String(props.amounts.biaya_lain || '0').split('.')[0] || '0') !== 0n);
const piutangNote = computed(() => props.treatment === 'WAPU' ? 'WAPU: PPN disetor sendiri oleh customer' : props.treatment === 'KB' ? 'Kawasan Berikat: tidak bayar PPN' : props.treatment === 'NONPKP' && props.taxed ? 'Non PKP: PPN tidak dipungut' : props.taxed ? `${props.treatment}: Total Tagihan` : 'Tanpa PPN');
</script>
<template>
    <dl>
        <dt><b>Penjualan</b><small>Nilai unit tagih setelah diskon</small></dt><dd>{{ money(amounts.penjualan) }}</dd>
        <dt><b>DPP</b><small>{{ taxed ? 'Penjualan × 11/12' : 'Quotation tanpa PPN' }}</small></dt><dd>{{ money(amounts.dpp) }}</dd>
        <dt><b>PPN</b><small>{{ !taxed ? 'Quotation tanpa PPN' : treatment === 'NONPKP' ? 'Non PKP: tidak dipungut' : 'DPP × 12%' }}</small></dt><dd>{{ money(amounts.ppn) }}</dd>
        <template v-if="hasLain"><dt><b>Biaya Lain-lain</b><small>Dari quotation, tanpa PPN</small></dt><dd>{{ money(amounts.biaya_lain) }}</dd></template>
        <dt><b>Total Tagihan</b><small>Penjualan + PPN{{ hasLain ? ' + Biaya Lain-lain' : '' }}</small></dt><dd>{{ money(amounts.total_tagihan) }}</dd>
        <dt><b>Piutang dicatat</b><small>{{ piutangNote }}</small></dt><dd><strong>{{ money(amounts.piutang) }}</strong></dd>
    </dl>
</template>
<style scoped>
dl { display: grid; grid-template-columns: minmax(0, 1fr) auto; margin: 0; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
dt, dd { margin: 0; padding: 12px 14px; border-bottom: 1px solid var(--line); }
dd { text-align: right; font-variant-numeric: tabular-nums; }
dt:nth-last-of-type(2), dd:nth-last-of-type(2) { font-weight: 700; background: var(--navy-50); color: var(--navy); }
dt:last-of-type, dd:last-of-type { border: 0; }
@media (max-width: 760px) { dt, dd { padding: 10px; } }
dt small { display: block; margin-top: 2px; font-weight: 400; color: var(--ink-70); }
</style>
