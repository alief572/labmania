<script setup lang="ts">
// Tabel jurnal Receive Invoice (pratinjau di form dan detail), dengan baris Balancing.
import { computed } from 'vue';
import { dmy } from '../composables/dateDmy';
import { money } from '../types/purchaseOrder';

const props = defineProps<{ rows: { coa: string; nm_coa: string; keterangan: string; debit: string; kredit: string }[]; tanggal?: string }>();
const total = (k: 'debit' | 'kredit') => computed(() => props.rows.reduce((a, r) => a + Number(r[k]), 0));
const debit = total('debit');
const kredit = total('kredit');
</script>

<template>
    <p v-if="tanggal" class="pj-date">Tanggal Jurnal: <b>{{ dmy(tanggal) }}</b></p>
    <div class="table-wrap"><table class="pj-tbl" aria-label="Jurnal">
        <thead><tr><th>COA</th><th>Nama COA</th><th>Deskripsi</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
        <tbody>
            <tr v-if="!rows.length"><td colspan="5">Jurnal tidak ditemukan (sudah dibatalkan).</td></tr>
            <tr v-for="(r, i) in rows" :key="i"><td>{{ r.coa }}</td><td>{{ r.nm_coa }}</td><td>{{ r.keterangan }}</td><td class="r">{{ money(r.debit) }}</td><td class="r">{{ money(r.kredit) }}</td></tr>
        </tbody>
        <tfoot v-if="rows.length"><tr><th colspan="3">Balancing {{ Math.abs(debit - kredit) < 0.005 ? '✓' : '✗' }}</th><th class="r">{{ money(debit) }}</th><th class="r">{{ money(kredit) }}</th></tr></tfoot>
    </table></div>
</template>

<style scoped>
.pj-date { margin: 0 0 6px; font-size: 13px; }
.pj-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.pj-tbl th, .pj-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .pj-tbl thead th { background: var(--navy); color: #fff; font-size: 12px; } .pj-tbl tfoot th { background: var(--navy-50); }
.pj-tbl .r { text-align: right; white-space: nowrap; }
</style>
