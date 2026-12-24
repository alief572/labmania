<script lang="ts">
export type JurnalRow = { coa: string; akun: string; desc: string; d: number; k: number; tone?: 'good' | 'warn' };
</script>
<script setup lang="ts">
// Preview jurnal di bawah form expense (ESP-FR-18). Hanya tampilan; jurnal resmi dibentuk server saat approval atau verifikasi.
import { computed } from 'vue';
import { rupiah } from '../composables/costing';
import { tanggal } from '../types/prDepartemen';

const props = defineProps<{ rows: JurnalRow[]; company: string; date: string; single?: boolean; hint?: string }>();
const sum = (key: 'd' | 'k') => props.rows.reduce((s, r) => s + r[key], 0);
const debit = computed(() => sum('d'));
const kredit = computed(() => sum('k'));
</script>

<template>
    <p v-if="!rows.length" class="jp-hint">{{ single ? 'Alokasi' : 'Jurnal' }} tampil setelah qty dan harga diisi.</p>
    <template v-else>
        <div class="jp-wrap"><table class="jp">
            <thead><tr><th>{{ single ? 'Tanggal' : 'Tanggal Jurnal' }}</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th>
                <th class="r">{{ single ? 'Nominal Alokasi' : 'Debit' }}</th><th v-if="!single" class="r">Kredit</th></tr></thead>
            <tbody><tr v-for="(r, i) in rows" :key="i" :class="r.tone"><td class="nw">{{ tanggal(date) }}</td><td class="nw">{{ r.coa }}</td><td>{{ company }}</td><td>{{ r.akun }}</td><td>{{ r.desc }}</td>
                <td class="r">{{ rupiah(r.d) }}</td><td v-if="!single" class="r">{{ rupiah(r.k) }}</td></tr></tbody>
            <tfoot><tr><td colspan="5"><b>{{ single ? 'Total Alokasi Biaya' : 'Total Balancing Jurnal' }}</b></td><td class="r"><b>{{ rupiah(debit) }}</b></td><td v-if="!single" class="r"><b>{{ rupiah(kredit) }}</b></td></tr></tfoot>
        </table></div>
        <p v-if="hint" class="jp-hint">{{ hint }}</p>
    </template>
</template>

<style scoped>
.jp-wrap { overflow-x: auto; }
.jp { width: 100%; min-width: 760px; border-collapse: collapse; }
.jp th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.jp td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; font-size: 13px; }
.jp th.r, .jp td.r { text-align: right; white-space: nowrap; }
.jp tfoot td { background: var(--navy-50); border-top: 2px solid var(--line); }
.jp tr.good td { background: #EEF7F1; }
.jp tr.warn td { background: var(--orange-50); }
.nw { white-space: nowrap; }
.jp-hint { margin: 8px 0 0; font-size: 12px; color: var(--ink-70); }
</style>
