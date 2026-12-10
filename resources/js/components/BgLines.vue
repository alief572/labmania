<script setup lang="ts">
// Baris perubahan satu BG (Budget Periodik / Approval Perubahan Budget): jenis (pill), nama item, rincian "sebelum → sesudah" per field, dan keputusan bila sudah ada.
type Line = {
    id: number; kind: string; kind_label: string; nama: string;
    after: { coa: string; tipe: string; jadwal: string; nilai: string; masa: string; status: string };
    changes: { field: string; label: string; before: string; after: string }[];
    decision: 'A' | 'R' | null; note: string; decided_date: string | null;
};
defineProps<{ lines: Line[] }>();
const pill: Record<string, string> = { new: 'st-menunggu', edit: 'st-final', off: 'st-ditolak', on: 'st-disetujui' };
</script>

<template>
    <ul class="bgl">
        <li v-for="l in lines" :key="l.id">
            <div class="bgl-head"><span class="badge" :class="pill[l.kind]">{{ l.kind_label }}</span><b>{{ l.nama }}</b>
                <span v-if="l.decision" class="badge" :class="l.decision === 'A' ? 'st-disetujui' : 'st-ditolak'">{{ l.decision === 'A' ? 'Approved' : 'Rejected' }}</span></div>
            <p v-if="l.kind === 'new'" class="bgl-detail"><span class="code">{{ l.after.coa }}</span> · {{ l.after.tipe }} · {{ l.after.jadwal }} · Rp {{ l.after.nilai }} · masa berlaku {{ l.after.masa }}</p>
            <ul v-else class="bgl-changes"><li v-for="c in l.changes" :key="c.field"><span>{{ c.label }}:</span> {{ c.before }} <i aria-hidden="true">→</i> <b>{{ c.after }}</b></li></ul>
            <p v-if="l.decision === 'R' && l.note" class="bgl-note">Alasan: {{ l.note }}</p>
        </li>
    </ul>
</template>

<style scoped>
.bgl { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.bgl li { padding-bottom: 8px; border-bottom: 1px dashed var(--line); }
.bgl li:last-child { border-bottom: 0; padding-bottom: 0; }
.bgl-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.bgl-detail, .bgl-note { margin: 4px 0 0; font-size: 13px; color: var(--ink-70); }
.bgl-note { color: #9C2636; }
.bgl-changes { list-style: none; margin: 4px 0 0; padding: 0; font-size: 13px; display: grid; gap: 2px; }
.bgl-changes span { color: var(--ink-70); }
.bgl-changes i { font-style: normal; color: var(--ink-50); padding: 0 4px; }
</style>
