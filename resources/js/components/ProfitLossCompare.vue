<script setup lang="ts">
// Tabel Plan / Aktual / Selisih (mockup mod-report.js plPva): dipakai ringkasan dan rincian program.
import { computed } from 'vue';
import { rupiah } from '../composables/costing';

type Angka = Record<'peserta' | 'pendapatan' | 'diskon' | 'refund' | 'bersih' | 'fixed' | 'variable' | 'biaya' | 'profit' | 'd_peserta' | 'd_diskon' | 'd_gratis' | 'd_lain' | 'n_gratis', number>;
// harga: harga jual per peserta; hanya rincian program yang mengisinya.
const props = defineProps<{ plan: Angka; akt: Angka; harga?: number }>();

// [kunci, label, naik]: naik = angka lebih besar lebih baik (pendapatan, profit); biaya sebaliknya.
const baris: [keyof Angka, string, boolean][] = [['peserta', 'Peserta', true], ['pendapatan', 'Pendapatan (sebelum PPN)', true], ['refund', 'Refund', false], ['bersih', 'Pendapatan Bersih', true],
    ['fixed', 'Biaya Fixed', false], ['variable', 'Biaya Variable', false], ['biaya', 'Total Biaya', false], ['profit', 'Profit (Rugi)', true]];
const tebal = ['bersih', 'biaya', 'profit'];
const nilai = (k: keyof Angka, v: number) => (k === 'peserta' ? String(v) : rupiah(v));
const tanda = (k: keyof Angka, d: number) => (d ? `${d > 0 ? '+' : '−'}${nilai(k, Math.abs(d))}` : '0');
const warna = (d: number, naik: boolean) => (!d ? 'muted' : (d > 0) === naik ? 'pos' : 'neg');
const margin = (a: Angka) => (a.bersih ? `${((a.profit / a.bersih) * 100).toFixed(1).replace('.', ',')}%` : '-');
const ket = computed(() => {
    const { plan: p, akt: a, harga } = props;
    const orang = a.peserta - p.peserta;
    const rumus = harga && orang ? `(${tanda('peserta', orang)} × ${rupiah(harga)}) ` : '';
    return { total: a.pendapatan - p.pendapatan, rumus };
});
</script>

<template>
    <div class="table-wrap"><table class="table pl-pva">
        <thead><tr><th>Komponen</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead>
        <tbody>
            <template v-for="[k, label, naik] in baris" :key="k">
                <!-- Keterangan selisih pendapatan berada tepat di bawah baris Pendapatan. -->
                <tr v-if="k === 'refund'" class="pl-ket"><td colspan="4">Selisih pendapatan <span :class="warna(ket.total, true)">{{ tanda('pendapatan', ket.total) }}</span>: jumlah peserta {{ ket.rumus }}<span :class="warna(akt.d_peserta, true)">{{ tanda('pendapatan', akt.d_peserta) }}</span>, diskon quotation <span :class="warna(akt.d_diskon, true)">{{ tanda('pendapatan', akt.d_diskon) }}</span><template v-if="akt.d_gratis">, peserta gratis {{ akt.n_gratis }} orang <span :class="warna(akt.d_gratis, true)">{{ tanda('pendapatan', akt.d_gratis) }}</span></template><template v-if="akt.d_lain">, harga paket / lainnya <span :class="warna(akt.d_lain, true)">{{ tanda('pendapatan', akt.d_lain) }}</span></template>.</td></tr>
                <tr :class="{ 'pl-strong': tebal.includes(k) }">
                    <td>{{ label }}</td>
                    <td class="money">{{ k === 'refund' ? '-' : nilai(k, plan[k]) }}</td>
                    <td class="money" :class="{ neg: k === 'profit' && akt.profit < 0 }">{{ nilai(k, akt[k]) }}</td>
                    <td class="money"><span v-if="k === 'refund'" class="muted">-</span><span v-else :class="warna(akt[k] - plan[k], naik)">{{ tanda(k, akt[k] - plan[k]) }}</span></td>
                </tr>
            </template>
            <tr><td>Margin</td><td class="money">{{ margin(plan) }}</td><td class="money">{{ margin(akt) }}</td><td></td></tr>
        </tbody>
    </table></div>
</template>

<style scoped>
.pl-pva th, .pl-pva td { padding-top: 6px; padding-bottom: 6px; }
.pl-strong td { font-weight: 700; border-top: 1px solid var(--navy-100); }
.pl-ket td { font-size: 12px; color: var(--ink-70); background: #F6F8FB; }
.money { white-space: nowrap; }
.pos { color: var(--navy); font-weight: 600; }
.neg { color: #8A6410; font-weight: 700; }
.muted { color: var(--ink-50); }
</style>
