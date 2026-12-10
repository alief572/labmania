<script setup lang="ts">
// Layar keputusan per baris (BP-FR-14, BR-APB-08), susunan mengikuti Sendigs: header (departemen, nomor, pengaju), tabel Item / Jenis perubahan / Sebelum / Sesudah dengan baris
// keputusan Approve|Reject di bawah tiap perubahan, dan bar aksi (ringkasan, Approve semua, Reject semua, Batal, Simpan). Semua baris bawaannya Approve; alasan wajib untuk Reject.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Line = { id: number; kind: string; kind_label: string; nama: string; item: string;
    after: { coa: string; tipe: string; jadwal: string; nilai: string; masa: string; status: string };
    changes: { field: string; label: string; before: string; after: string }[] };
const props = defineProps<{ bg: { no: string; dept_name: string; by: string | null; at: string | null; lines: Line[] }; own: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ decision: Object.fromEntries(props.bg.lines.map(l => [l.id, 'A'])) as Record<number, string>, note: Object.fromEntries(props.bg.lines.map(l => [l.id, ''])) as Record<number, string> });
const tried = ref(false);
const message = ref('');
const pill: Record<string, string> = { new: 'P', edit: 'W', off: 'R', on: 'A' };
const approved = computed(() => props.bg.lines.filter(l => form.decision[l.id] === 'A').length);
const rejected = computed(() => props.bg.lines.length - approved.value);
const setAll = (v: 'A' | 'R') => { props.bg.lines.forEach(l => { form.decision[l.id] = v; }); };
const noteMissing = (l: Line) => tried.value && form.decision[l.id] === 'R' && !form.note[l.id].trim();
const at = computed(() => (props.bg.at ? props.bg.at.slice(0, 16) : '-'));

function save() {
    tried.value = true;
    message.value = '';
    const missing = props.bg.lines.find(l => form.decision[l.id] === 'R' && !form.note[l.id].trim());
    if (missing) { message.value = 'Ada perubahan yang di-reject tanpa alasan.'; document.getElementById(`ap-note-${missing.id}`)?.focus(); return; }
    return confirmation.form(form, 'post', `/approval/perubahan-budget/${props.bg.no}`, { title: `Simpan keputusan ${props.bg.no}?`,
        text: `${approved.value} perubahan disetujui${approved.value ? ' dan langsung berlaku di master budget' : ''}, ${rejected.value} perubahan ditolak. Keputusan tidak bisa diubah setelah disimpan.`,
        confirmLabel: 'Simpan keputusan', danger: rejected.value > 0 && approved.value === 0 });
}
</script>

<template>
    <Head :title="`Proses ${bg.no}`" /><AppLayout title="Approval Perubahan Budget" full-width>
        <PageHead title="Approval Perubahan Budget" :reference="bg.no">
            <Link class="btn btn-ghost" :href="appUrl('/approval/perubahan-budget')">← Kembali ke daftar approval</Link>
        </PageHead>
        <p v-if="own" class="notice" role="status"><span>Anda yang mengajukan perubahan ini, jadi tidak dapat memutuskannya. Minta pemegang hak Approve lain untuk memprosesnya.</span></p>
        <form class="stack" @submit.prevent="save">
            <section class="panel ap-panel">
                <div class="ap-head">
                    <div><span class="ap-l">Departemen</span><div class="ap-ro">{{ bg.dept_name }}</div></div>
                    <div><span class="ap-l">No. Perubahan</span><div class="ap-ro code">{{ bg.no }}</div></div>
                    <div><span class="ap-l">Diajukan</span><div class="ap-ro">{{ at }} · {{ bg.by || '—' }}</div></div>
                </div>
                <div class="ap-wrap"><table class="ap-table">
                    <thead><tr><th class="c">#</th><th>Item</th><th>Jenis perubahan</th><th>Sebelum</th><th>Sesudah</th></tr></thead>
                    <tbody>
                        <template v-for="(l, i) in bg.lines" :key="l.id">
                            <tr :class="{ rej: form.decision[l.id] === 'R' }">
                                <td class="c">{{ i + 1 }}</td>
                                <td><b>{{ l.item }}</b><small class="sub">{{ l.after.coa }}</small></td>
                                <td><span class="ap-pill" :class="pill[l.kind]">{{ l.kind_label }}</span></td>
                                <td>
                                    <span v-if="l.kind === 'new'" class="v none">-</span>
                                    <div v-else class="diff"><div v-for="c in l.changes" :key="c.field" class="f"><small>{{ c.label }}</small><span class="v old">{{ c.before }}</span></div></div>
                                </td>
                                <td>
                                    <template v-if="l.kind === 'new'">
                                        <b>{{ l.nama }}</b>
                                        <div class="diff">
                                            <div class="f"><small>Tipe</small><span class="v new">{{ l.after.tipe }}</span></div>
                                            <div class="f"><small>Jadwal</small><span class="v new">{{ l.after.jadwal }}</span></div>
                                            <div class="f"><small>Biaya</small><span class="v new">{{ l.after.nilai }}</span></div>
                                            <div class="f"><small>Masa berlaku</small><span class="v new">{{ l.after.masa }}</span></div>
                                        </div>
                                    </template>
                                    <div v-else class="diff"><div v-for="c in l.changes" :key="c.field" class="f"><small>{{ c.label }}</small><span class="v new">{{ c.after }}</span></div></div>
                                </td>
                            </tr>
                            <tr class="decrow" :class="{ rej: form.decision[l.id] === 'R' }">
                                <td />
                                <td colspan="4">
                                    <div class="decbox"><span class="declbl">Keputusan</span>
                                        <div class="seg" role="group" :aria-label="`Keputusan perubahan ${i + 1}`">
                                            <button type="button" :class="{ on: form.decision[l.id] === 'A' }" :aria-pressed="form.decision[l.id] === 'A'" :disabled="own" @click="form.decision[l.id] = 'A'">Approve</button>
                                            <button type="button" :class="{ on: form.decision[l.id] === 'R', rejected: form.decision[l.id] === 'R' }" :aria-pressed="form.decision[l.id] === 'R'" :disabled="own" @click="form.decision[l.id] = 'R'">Reject</button>
                                        </div>
                                        <div v-if="form.decision[l.id] === 'R'" class="decnote">
                                            <textarea :id="`ap-note-${l.id}`" v-model="form.note[l.id]" rows="2" maxlength="1000" placeholder="Wajib diisi" :aria-label="`Alasan reject perubahan ${i + 1}`" :aria-invalid="noteMissing(l)" :disabled="own" />
                                            <p v-if="noteMissing(l)" class="error" role="alert">Isi alasan reject untuk perubahan ini.</p>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table></div>
                <p v-if="message" class="error" role="alert">{{ message }}</p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="actbar">
                    <div class="dsum">
                        <div><span class="sub">Disetujui</span><b>{{ approved }} perubahan</b></div>
                        <div><span class="sub">Ditolak</span><b>{{ rejected }} perubahan</b></div>
                    </div>
                    <span class="sp" />
                    <span class="hint">Perubahan yang disetujui langsung berlaku di master dan form pengajuan.</span>
                    <button type="button" class="btn btn-outline" :disabled="own || rejected === 0" @click="setAll('A')">Approve semua</button>
                    <button type="button" class="btn btn-outline danger" :disabled="own || approved === 0" @click="setAll('R')">Reject semua</button>
                    <Link class="btn btn-ghost" :href="appUrl('/approval/perubahan-budget')">Batal</Link>
                    <button type="submit" class="btn btn-primary primary" :disabled="own || confirming || form.processing">Simpan keputusan</button>
                </div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.ap-panel { border-top: 3px solid var(--navy); }
.ap-head { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
.ap-l { display: block; margin-bottom: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--ink-70); }
.ap-ro { min-height: 38px; display: flex; align-items: center; padding: 8px 12px; background: #F2F5F9; border: 1px solid var(--line); border-radius: 8px; font-size: 14px; overflow-wrap: anywhere; }
.ap-wrap { overflow-x: auto; }
.ap-table { width: 100%; border-collapse: collapse; min-width: 860px; }
.ap-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.ap-table td { padding: 10px; vertical-align: top; border-bottom: 1px solid var(--line); }
.ap-table .c { text-align: center; width: 48px; }
.ap-table tr.rej td { background: rgba(192, 57, 43, .06); }
.ap-table tr:not(.decrow) td { border-bottom: 0; }
.ap-table tr.decrow td { padding-top: 0; }
.sub { display: block; margin-top: 2px; font-size: 12px; color: var(--ink-70); font-weight: 400; }
.ap-pill { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 700; border: 1px solid transparent; white-space: nowrap; }
.ap-pill::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.ap-pill.W { background: #fdf0d5; color: #8a5200; border-color: #f1d49a; }
.ap-pill.A { background: #e1f3ea; color: #1e6b40; border-color: #b6e0c9; }
.ap-pill.R { background: #fbe3e0; color: #a8321f; border-color: #f3beb7; }
.ap-pill.P { background: #e3f0fa; color: #1f5f8b; border-color: #b9d7ee; }
.diff { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-top: 4px; }
.diff .f { display: flex; flex-direction: column; gap: 2px; }
.diff .f small { font-size: 10.5px; font-weight: 600; color: var(--ink-70); text-transform: uppercase; letter-spacing: .3px; }
.v { display: inline-block; width: fit-content; max-width: 100%; padding: 2px 9px; border-radius: 4px; font-size: 13px; font-weight: 600; line-height: 1.4; }
.v.old { background: #fbe9e7; color: #a8321f; }
.v.new { background: #e5f4ec; color: #1e6b40; }
.v.none { background: #F2F5F9; color: var(--ink-70); }
.decbox { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 10px 14px; padding: 2px 0 6px; }
.declbl { padding-top: 7px; font-size: 12px; font-weight: 700; color: var(--ink-70); }
.seg { display: inline-flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: #fff; }
.seg button { padding: 7px 16px; border: 0; background: transparent; cursor: pointer; font-size: 13px; color: var(--ink-70); }
.seg button + button { border-left: 1px solid var(--line); }
.seg button.on { background: #1B7F4B; color: #fff; font-weight: 700; }
.seg button.on.rejected { background: #9C2636; }
.seg button:disabled { cursor: not-allowed; opacity: .6; }
.decnote { flex: 1; min-width: 260px; max-width: 620px; }
.decnote textarea { width: 100%; margin: 0; }
.decnote .error { margin: 4px 0 0; }
.actbar { position: sticky; bottom: 0; z-index: 3; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 14px; padding: 12px 0 2px; background: #fff; border-top: 1px solid var(--line); box-shadow: 0 -8px 10px -10px rgba(0, 0, 0, .3); }
.actbar .sp { flex: 1; }
.dsum { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; }
.dsum > div { display: grid; gap: 1px; }
.hint { font-size: 12px; color: var(--ink-70); }
@media (max-width: 860px) { .ap-head { grid-template-columns: 1fr; } }
</style>
