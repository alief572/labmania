<script setup lang="ts">
// Status Request Payment sebuah dokumen sumber (Kasbon PR, Expense, Transport, Periodik): diturunkan dari Request Payment dan Payment, sumber tidak diubah.
// Ditolak menampilkan alasan terakhir; Dibayar menampilkan nomor PGJ dan Payment.
export type RpStateInfo = { state: string; label: string; pgj: string | null; payment: string | null; alasan: string | null };
defineProps<{ rp?: RpStateInfo | null }>();
</script>

<template>
    <small v-if="rp" class="rps" :class="`rps-${rp.state}`">
        Request Payment: <b>{{ rp.label }}</b><template v-if="rp.pgj"> · {{ rp.pgj }}</template><template v-if="rp.payment"> · {{ rp.payment }}</template>
        <span v-if="rp.state === 'ditolak' && rp.alasan" class="rps-why"> — {{ rp.alasan }}</span>
    </small>
</template>

<style scoped>
.rps { display: block; margin-top: 3px; font-size: 11px; color: var(--ink-70); }
.rps-ditolak { color: #9C2636; }
.rps-dibayar { color: #1F6B4F; }
.rps-why { font-weight: 400; }
</style>
