<script setup lang="ts">
// Layar keputusan per baris (BP-FR-14, BR-APB-08): semua baris bawaannya Setuju; alasan wajib untuk Tolak. Keputusan atomik dan final.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Line = { id: number; kind: string; kind_label: string; nama: string; after: { coa: string; tipe: string; jadwal: string; nilai: string; masa: string; status: string };
    changes: { field: string; label: string; before: string; after: string }[] };
const props = defineProps<{ bg: { no: string; dept_name: string; by: string | null; at: string | null; lines: Line[] }; own: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ decision: Object.fromEntries(props.bg.lines.map(l => [l.id, 'A'])) as Record<number, string>, note: Object.fromEntries(props.bg.lines.map(l => [l.id, ''])) as Record<number, string> });
const message = ref('');
const pill: Record<string, string> = { new: 'st-menunggu', edit: 'st-final', off: 'st-ditolak', on: 'st-disetujui' };
const approved = computed(() => props.bg.lines.filter(l => form.decision[l.id] === 'A').length);
const rejected = computed(() => props.bg.lines.length - approved.value);
const setAll = (v: 'A' | 'R') => { props.bg.lines.forEach(l => { form.decision[l.id] = v; }); };
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

function save() {
    message.value = '';
    const missing = props.bg.lines.find(l => form.decision[l.id] === 'R' && !form.note[l.id].trim());
    if (missing) { message.value = `Alasan wajib diisi untuk perubahan "${missing.nama}" yang ditolak.`; document.getElementById(`ap-note-${missing.id}`)?.focus(); return; }
    return confirmation.form(form, 'post', `/approval/perubahan-budget/${props.bg.no}`, { title: `Simpan keputusan ${props.bg.no}?`,
        text: `${approved.value} perubahan disetujui dan langsung berlaku di master, ${rejected.value} ditolak. Keputusan tidak dapat diubah setelah disimpan.`, confirmLabel: 'Simpan keputusan', danger: rejected.value > 0 && approved.value === 0 });
}
</script>

<template>
    <Head :title="`Proses ${bg.no}`" /><AppLayout title="Approval Perubahan Budget" full-width>
        <PageHead :title="`Proses approval ${bg.no}`" :description="`${bg.dept_name} · diajukan ${stamp(bg.at)} oleh ${bg.by || '—'}`">
            <Link class="btn btn-ghost" :href="appUrl('/approval/perubahan-budget')">← Kembali</Link>
        </PageHead>
        <p v-if="own" class="notice" role="status"><span>Anda yang mengajukan perubahan ini, jadi tidak dapat memutuskannya. Minta pemegang hak Approve lain untuk memprosesnya.</span></p>
        <form class="stack" @submit.prevent="save">
            <section class="panel">
                <div class="ap-bar"><span>{{ approved }} disetujui · {{ rejected }} ditolak dari {{ bg.lines.length }} perubahan</span>
                    <span class="ap-bar-actions"><button type="button" class="btn btn-outline sm" :disabled="own" @click="setAll('A')">Setujui semua</button><button type="button" class="btn btn-outline sm danger" :disabled="own" @click="setAll('R')">Tolak semua</button></span></div>
                <ul class="ap-lines">
                    <li v-for="(l, i) in bg.lines" :key="l.id" :class="{ rej: form.decision[l.id] === 'R' }">
                        <div class="ap-line-head"><span class="n">{{ i + 1 }}</span><span class="badge" :class="pill[l.kind]">{{ l.kind_label }}</span><b>{{ l.nama }}</b></div>
                        <p v-if="l.kind === 'new'" class="ap-detail"><span class="code">{{ l.after.coa }}</span> · {{ l.after.tipe }} · {{ l.after.jadwal }} · Rp {{ l.after.nilai }} · masa berlaku {{ l.after.masa }} · {{ l.after.status }}</p>
                        <ul v-else class="ap-ch"><li v-for="c in l.changes" :key="c.field"><span>{{ c.label }}:</span> {{ c.before }} <i aria-hidden="true">→</i> <b>{{ c.after }}</b></li></ul>
                        <div class="ap-decide">
                            <label><input v-model="form.decision[l.id]" type="radio" :name="`d${l.id}`" value="A" :disabled="own" /> Setuju</label>
                            <label><input v-model="form.decision[l.id]" type="radio" :name="`d${l.id}`" value="R" :disabled="own" /> Tolak</label>
                            <input v-if="form.decision[l.id] === 'R'" :id="`ap-note-${l.id}`" v-model="form.note[l.id]" maxlength="1000" placeholder="Alasan penolakan (wajib)" :aria-label="`Alasan tolak ${l.nama}`" :disabled="own" />
                        </div>
                    </li>
                </ul>
                <p v-if="message" class="error" role="alert">{{ message }}</p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="form-actions"><Link class="btn btn-outline" :href="appUrl('/approval/perubahan-budget')">Batal</Link><button type="submit" class="btn btn-primary primary" :disabled="own || confirming || form.processing">Simpan keputusan</button></div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.ap-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; padding: 10px 14px; background: var(--navy-50); border-radius: 8px; font-size: 13px; }
.ap-bar-actions { display: flex; gap: 8px; }
.ap-lines { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.ap-lines > li { padding: 12px 14px; border: 1px solid var(--line); border-radius: 8px; border-left: 4px solid #1B7F4B; }
.ap-lines > li.rej { border-left-color: #9C2636; background: #FFF9FA; }
.ap-line-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.ap-line-head .n { display: inline-grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; background: var(--navy); color: #fff; font-size: 12px; }
.ap-detail { margin: 6px 0 0; font-size: 13px; color: var(--ink-70); }
.ap-ch { margin: 6px 0 0; padding: 0; list-style: none; font-size: 13px; display: grid; gap: 2px; }
.ap-ch span { color: var(--ink-70); }
.ap-ch i { font-style: normal; color: var(--ink-50); padding: 0 4px; }
.ap-decide { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-top: 10px; }
.ap-decide label { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; }
.ap-decide input[type=text], .ap-decide input:not([type]) { flex: 1 1 280px; margin: 0; }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
</style>
