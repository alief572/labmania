<script setup lang="ts">
// Chip kategori PR (departemen, stok, asset) dan metode pembelian (kode '1' PO, '2' Kasbon, '3' Direct Payment), seperti badge berwarna di Sendigs.
// Teks selalu tampil, jadi arti tidak hanya bergantung pada warna.
defineProps<{ kind: 'jenis' | 'metode'; value: string; label: string }>();
</script>

<template>
    <span class="mchip" :class="`${kind}-${value}`">{{ label }}</span>
</template>

<style scoped>
.mchip { display: inline-block; padding: 2px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase; white-space: nowrap; }
.jenis-departemen { background: #DDF3E6; color: #17623A; }
.jenis-stok { background: #FCE4F3; color: #8A1F63; }
.jenis-asset { background: #E0F0FA; color: #1D5C85; }
.metode-1 { background: #FDE8E2; color: #8F2D12; }
.metode-2 { background: #FFF3D6; color: #7A5200; }
.metode-3 { background: #DDF3E6; color: #17623A; }
</style>
