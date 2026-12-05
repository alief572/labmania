<script setup lang="ts">
// Modal Ubah jadwal (mockup mod-program.js qtUbahJadwal, PJ-FR-36 / KRL-1): Penjualan Program Final tanpa quotation diubah langsung
// tanggal mulai, trainer, dan asisten per Master Program, tanpa H-7, alasan, atau evidence. Data dari /penjualan-program/{id}/ubah-jadwal?modal=1.
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import { appUrl } from '../composables/appUrl';

type Row = { id_master_program: number; nomor: string; judul: string; tgl_mulai: string; tgl_selesai: string; durasi_hari: number; id_trainer: number; id_asisten: number };
type Person = { id: number; nama: string; aktif: number | boolean };
type Data = { program: { id: number; nomor: string }; rows: Row[]; reason: string | null; canManage: boolean; minimum: string; trainers: Person[]; assistants: Person[] };
type Line = { id_master_program: number; tgl_mulai: string; id_trainer: number; id_asisten: number };

const props = defineProps<{ id: number | null }>();
const emit = defineEmits<{ close: [] }>();
const data = ref<Data | null>(null);
const lines = ref<Line[]>([]);
const loading = ref(false), error = ref('');
const invalid = ref<Record<number, string>>({});
const form = useForm<{ masters: Line[] }>({ masters: [] });
let controller: AbortController | undefined;

async function load(id: number) {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    loading.value = true; error.value = ''; data.value = null; invalid.value = {}; form.clearErrors();
    try {
        const response = await fetch(appUrl(`/penjualan-program/${id}/ubah-jadwal?modal=1`), { signal: current.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(response.status === 403 ? 'Anda tidak memiliki akses ke program ini.' : 'Data jadwal tidak dapat dimuat.');
        const json: Data = await response.json();
        if (current.signal.aborted) return;
        data.value = json;
        lines.value = json.rows.map(r => ({ id_master_program: r.id_master_program, tgl_mulai: r.tgl_mulai || '', id_trainer: r.id_trainer, id_asisten: r.id_asisten }));
    } catch (e) {
        if (!current.signal.aborted) error.value = e instanceof Error ? e.message : 'Data jadwal tidak dapat dimuat.';
    } finally {
        if (!current.signal.aborted) loading.value = false;
    }
}
watch(() => props.id, id => { if (id) load(id); }, { immediate: true });
onBeforeUnmount(() => controller?.abort());
function close() { if (form.processing) return; controller?.abort(); emit('close'); }

const multi = computed(() => (data.value?.rows.length ?? 0) > 1);
const canSave = computed(() => !!data.value && !data.value.reason && data.value.canManage);
const fmt = (d?: string | null) => (d ? new Date(`${d.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const range = (a?: string | null, b?: string | null) => (!a ? '—' : !b || a === b ? fmt(a) : `${fmt(a)} – ${fmt(b)}`);
const addDays = (iso: string, n: number) => { const d = new Date(`${iso}T00:00:00Z`); if (Number.isNaN(d.getTime())) return ''; d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
const clearErr = (i: number) => { delete invalid.value[i]; };
const label = (p: Person) => `${p.nama}${Number(p.aktif) ? '' : ' (nonaktif)'}`;

function save() {
    if (!data.value || !canSave.value) return;
    const rows = data.value.rows, min = data.value.minimum, err: Record<number, string> = {};
    lines.value.forEach((l, i) => {
        if (!l.tgl_mulai) err[i] = 'Isi tanggal mulai';
        else if (l.tgl_mulai !== rows[i].tgl_mulai && l.tgl_mulai < min) err[i] = 'Tidak boleh sebelum hari ini';
    });
    const changed = lines.value.filter((l, i) => l.tgl_mulai !== rows[i].tgl_mulai || l.id_trainer !== rows[i].id_trainer || l.id_asisten !== rows[i].id_asisten);
    if (!Object.keys(err).length && !changed.length) err[0] = 'Jadwal belum berubah: ganti tanggal, trainer, atau asisten';
    invalid.value = err;
    if (Object.keys(err).length) return;
    form.masters = changed;
    form.post(appUrl(`/penjualan-program/${data.value.program.id}/ubah-jadwal`), { preserveScroll: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <ConfirmDialog v-if="id" :title="data ? `Ubah jadwal ${data.program.nomor}` : 'Ubah jadwal'" :size="multi ? 'xwide' : 'wide'" :info="!canSave"
        :busy="form.processing" confirm-label="Simpan jadwal" @confirm="save" @cancel="close">
        <p v-if="loading" role="status">Memuat jadwal…</p>
        <p v-else-if="error" class="error" role="alert">{{ error }}</p>
        <template v-else-if="data">
            <p v-if="data.reason" class="notice" role="status"><span>{{ data.reason }}</span></p>
            <p v-else-if="!data.canManage" class="notice" role="status"><span>Anda tidak punya hak <b>Manage</b> di Daftar Penjualan Program.</span></p>
            <template v-else>
                <p class="hint uj-top">Program ini belum punya quotation, jadi <b>tanggal</b>, <b>trainer</b>, dan <b>asisten</b> dapat diubah langsung tanpa alasan dan evidence. Durasi, biaya, waktu, dan lokasi tetap. Setelah quotation pertama dibuat, perubahan jadwal harus lewat <b>Reschedule</b>.</p>
                <div class="table-wrap"><table class="rs-tbl">
                    <caption class="sr-only">Jadwal per {{ multi ? 'Master Program' : 'Program' }}</caption>
                    <thead><tr><th>{{ multi ? 'Master Program' : 'Program' }}</th><th>Tanggal mulai</th><th>Trainer</th><th>Asisten trainer</th></tr></thead>
                    <tbody><tr v-for="(r, i) in data.rows" :key="r.id_master_program">
                        <td><span class="code">{{ r.nomor }}</span> {{ r.judul }}<br><span class="muted">sekarang {{ range(r.tgl_mulai, r.tgl_selesai) }} · {{ r.durasi_hari || 1 }} hari</span></td>
                        <td :class="{ 'has-err': invalid[i] }"><input v-model="lines[i].tgl_mulai" class="input" type="date" :min="data.minimum" :aria-label="`Tanggal mulai ${r.nomor}`" :aria-invalid="!!invalid[i]" @input="clearErr(i)" />
                            <small v-if="invalid[i]" class="error">{{ invalid[i] }}</small><small v-else class="hint">selesai {{ lines[i].tgl_mulai ? fmt(addDays(lines[i].tgl_mulai, (r.durasi_hari || 1) - 1)) : '-' }}</small></td>
                        <td><select v-model="lines[i].id_trainer" class="input" :aria-label="`Trainer ${r.nomor}`" @change="clearErr(0)"><option v-for="x in data.trainers.filter(t => Number(t.aktif) || t.id === r.id_trainer)" :key="x.id" :value="x.id">{{ label(x) }}</option></select></td>
                        <td><select v-model="lines[i].id_asisten" class="input" :aria-label="`Asisten ${r.nomor}`" @change="clearErr(0)"><option v-for="x in data.assistants.filter(a => Number(a.aktif) || a.id === r.id_asisten)" :key="x.id" :value="x.id">{{ label(x) }}</option></select></td>
                    </tr></tbody>
                </table></div>
            </template>
            <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </template>
    </ConfirmDialog>
</template>

<style scoped>
/* Port mockup style.css 1626-1627 (.rs-tbl) dan p.hint.top. */
.uj-top { margin-top: 0; }
.rs-tbl td { vertical-align: top; }
.rs-tbl .input { min-width: 140px; width: 100%; }
.rs-tbl small { display: block; margin-top: 4px; }
.has-err .input { border-color: var(--orange-600); }
</style>
