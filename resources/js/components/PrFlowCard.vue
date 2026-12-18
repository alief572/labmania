<script setup lang="ts">
// Kartu alur PR di atas daftar (mengikuti Sendigs): tahap utama, cabang Direct Payment dan Kasbon, plus legenda titik Progress PR.
// Tahap utama dan keterangannya dikirim pemanggil karena berbeda per jenis PR (PR Departemen dua tingkat, PR Stok satu tingkat).
defineProps<{ title: string; stages: { name: string; hint?: string }[]; note?: string }>();
</script>

<template>
    <aside class="flow" :aria-label="title">
        <b>{{ title }}</b>
        <p class="line"><template v-for="(s, i) in stages" :key="s.name"><span v-if="i" class="arr" aria-hidden="true">→</span><code>{{ s.name }}</code><small v-if="s.hint">{{ s.hint }}</small></template></p>
        <ul class="branch">
            <li><span class="tag">jika Direct Payment</span> <span class="arr" aria-hidden="true">→</span> <code>Request Payment</code> <small>(langsung, tanpa approval tambahan — tahap final)</small></li>
            <li><span class="tag">jika Kasbon</span> <span class="arr" aria-hidden="true">→</span> <code>Kasbon — Finance</code> <span class="arr" aria-hidden="true">→</span> <code>Kasbon — Direktur</code> <span class="arr" aria-hidden="true">→</span> <code>Request Payment</code> <small>(setelah 2 level kasbon approve — tahap final)</small></li>
        </ul>
        <p v-if="note" class="note">{{ note }}</p>
    </aside>
    <ul class="legend" aria-label="Keterangan titik progress">
        <li><i class="d" />Belum sampai tahap ini</li><li><i class="d active" />Sedang berjalan / menunggu</li><li><i class="d done" />Selesai tahap ini</li><li><i class="d reject" />Ditolak</li>
    </ul>
</template>

<style scoped>
.flow { margin: 0 0 12px; padding: 12px 16px; background: #fff; border: 1px solid var(--line); border-left: 4px solid var(--navy); border-radius: 6px; font-size: 13px; display: grid; gap: 8px; }
.flow p { margin: 0; }
.line { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.flow code { padding: 2px 8px; background: #F2F5F9; border-radius: 4px; font-size: 12px; }
.flow small { color: var(--ink-70); }
.arr { color: var(--ink-50); }
.branch { list-style: none; margin: 0; padding: 0 0 0 14px; border-left: 2px dashed var(--line); display: grid; gap: 8px; }
.branch li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.tag { padding: 2px 10px; border-radius: 999px; background: #FDF1D4; color: #8A5A00; font-size: 12px; font-weight: 700; }
.note { color: var(--ink-70); font-size: 12px; }
.legend { display: flex; gap: 16px; list-style: none; margin: 0 0 8px; padding: 0; font-size: 12px; color: var(--ink-70); flex-wrap: wrap; }
.legend li { display: inline-flex; align-items: center; gap: 5px; }
.d { width: 10px; height: 10px; border-radius: 50%; border: 2px solid var(--line); background: #fff; display: inline-block; }
.d.done { background: #1B7F4B; border-color: #1B7F4B; }
.d.active { background: #D99A1E; border-color: #D99A1E; }
.d.reject { background: #9C2636; border-color: #9C2636; }
</style>
