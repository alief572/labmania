<script setup lang="ts">
// Blok total di bawah Detail Realisasi, urutan dan warna mengikuti mockup (ESP-FR-30). totalKasbon null = Direct Expense.
import { rupiah } from '../composables/costing';
import type { PphJenis } from '../composables/expensePajak';
import DecimalMoneyInput from './DecimalMoneyInput.vue';

const props = defineProps<{ totalKasbon: number | null; total: number; pajak: boolean; desimal?: number; error?: string }>();
const ppn = defineModel<string>('ppn', { required: true });
const pph = defineModel<string>('pph', { required: true });
const jenis = defineModel<PphJenis>('jenis', { required: true });
const n = (v: string) => Number(v) || 0;
const dibayar = () => props.total + n(ppn.value);
const selisih = () => Math.round(((props.totalKasbon ?? 0) - dibayar()) * 100) / 100;
const warna = () => ['sel', selisih() > 0 ? 'lebih' : selisih() < 0 ? 'kurang' : ''];
</script>

<template>
    <dl class="er-tot">
        <template v-if="totalKasbon !== null"><dt class="kas">Total Pengajuan Kasbon</dt><dd class="kas"><b>{{ rupiah(totalKasbon) }}</b></dd></template>
        <dt class="real">{{ totalKasbon !== null ? 'Total Realisasi Expense Report' : 'Total Pengeluaran (sebelum PPN)' }}</dt><dd class="real"><b>{{ rupiah(total) }}</b></dd>
        <template v-if="pajak">
            <dt><label for="er-ppn">PPN</label></dt><dd><DecimalMoneyInput id="er-ppn" v-model="ppn" :max-digits="13" :decimals="desimal ?? 2" /></dd>
            <dt>PPh <select v-model="jenis" aria-label="Jenis PPh"><option value="23">PPh 23</option><option value="21">PPh 21</option></select>
                <small>Dipotong dari pembayaran vendor. Centang Kena PPh pada item yang dipotong.</small></dt>
            <dd><DecimalMoneyInput v-model="pph" :max-digits="13" :decimals="desimal ?? 2" aria-label="Nominal PPh" /></dd>
            <dt>Total Biaya / DPP (Realisasi + PPh)</dt><dd><b>{{ rupiah(total + n(pph)) }}</b></dd>
            <dt>Total Dibayar ke Vendor (Realisasi + PPN)</dt><dd><b>{{ rupiah(total + n(ppn)) }}</b></dd>
            <template v-if="totalKasbon === null"><dt>Total Diganti ke Karyawan (Realisasi + PPN)</dt><dd><b>{{ rupiah(total + n(ppn)) }}</b></dd></template>
        </template>
        <template v-if="totalKasbon !== null">
            <dt :class="warna()"><span>{{ selisih() > 0 ? 'Lebih kasbon, harus dikembalikan' : selisih() < 0 ? 'Expense melebihi kasbon' : 'Sesuai kasbon' }}</span><small>Selisih: Kasbon - Dibayar ke Vendor</small></dt>
            <dd :class="warna()"><b>{{ rupiah(selisih()) }}</b></dd>
        </template>
    </dl>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
</template>

<style scoped>
.er-tot { display: grid; grid-template-columns: minmax(0, 1fr) minmax(150px, 240px); margin: 0; border-top: 1px solid var(--line); text-align: right; font-size: 13px; }
.er-tot dt, .er-tot dd { margin: 0; padding: 6px 12px; border-bottom: 1px solid var(--line); align-content: center; }
.er-tot dt { font-weight: 600; }
.er-tot small { display: block; font-weight: 400; font-size: 11px; }
.er-tot select { width: auto; margin: 0 0 0 6px; }
.er-tot :deep(input) { width: 100%; margin: 0; text-align: right; }
.er-tot .kas { background: var(--navy-50); color: var(--navy); }
.er-tot .real { background: var(--orange-50); }
.er-tot .sel { background: var(--navy-50); }
.er-tot .sel.lebih { background: var(--navy); color: #fff; }
.er-tot .sel.kurang { background: var(--orange); }
@media (pointer: fine) { .er-tot :deep(input), .er-tot select { height: 28px; min-height: 0; padding: 2px 6px; font-size: 12px; border-radius: 4px; } }
@media (max-width: 560px) { .er-tot { grid-template-columns: 1fr; text-align: left; } .er-tot dt { border-bottom: 0; padding-bottom: 0; } }
</style>
