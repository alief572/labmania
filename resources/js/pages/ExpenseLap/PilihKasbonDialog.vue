<script setup lang="ts">
// Popup Tambah Expense Report (ESP-FR-01 – ESP-FR-09): tab Kasbon PR dan Pengajuan Biaya; hanya tab yang boleh dibuat pengguna yang tampil.
import { appUrl } from '../../composables/appUrl';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { router } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ kasbonPr: boolean; pengajuan: boolean }>();
defineEmits<{ close: [] }>();

type Row = { id: number; nomor: string; sub: string; tgl: string; kolom: string[]; total: number };
type Key = 'kpr' | 'pb';
type State = { rows: Row[]; loading: boolean; error: string };
const PER_PAGE = 10;
const sources = {
    kpr: { label: 'Kasbon PR', url: '/expense/kasbon', heads: ['Keperluan', 'Keterangan'], search: 'Cari no kasbon, no PR, keperluan…',
        empty: 'Belum ada Kasbon PR yang perlu dilaporkan.', help: 'Kasbon PR muncul di sini setelah dibayar.',
        map: (k: any): Row => ({ id: k.id, nomor: k.no_doc, sub: `PR ${k.no_pr}`, tgl: k.tgl_doc, kolom: [k.keperluan, k.keterangan], total: Number(k.nominal) }) },
    pb: { label: 'Pengajuan Biaya', url: '/expense-report/kasbon-terbuka', heads: ['Program', 'Keperluan', 'Pengaju'], search: 'Cari no kasbon, program, keperluan…',
        empty: 'Belum ada kasbon Pengajuan Biaya yang perlu dilaporkan.', help: 'Kasbon program muncul di sini setelah berstatus Paid. Direct Payment tidak memerlukan Expense Report.',
        map: (k: any): Row => ({ id: k.id, nomor: k.nomor, sub: '', tgl: k.tanggal, kolom: [`${k.program_nomor} · ${k.program_judul} · ${k.kategori}`, k.keperluan, k.pengaju ?? '—'], total: Number(k.total) }) },
};
const keys = ([props.kasbonPr && 'kpr', props.pengajuan && 'pb'].filter(Boolean)) as Key[];
const data = reactive<Record<Key, State>>({ kpr: { rows: [], loading: true, error: '' }, pb: { rows: [], loading: true, error: '' } });
const tab = ref<Key>(keys[0]);
const q = ref('');
const page = ref(1);
let chosen = false;

async function load(key: Key) {
    Object.assign(data[key], { loading: true, error: '' });
    try {
        const res = await fetch(appUrl(sources[key].url), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        data[key].rows = ((await res.json()).data as unknown[]).map(sources[key].map);
    } catch { data[key].error = `Data ${sources[key].label} gagal diambil.`; } finally { data[key].loading = false; }
}
// Tab pertama yang berisi kasbon dibuka otomatis (Q-ESP-04), selama pengguna belum memilih sendiri.
Promise.all(keys.map(load)).then(() => { if (!chosen) tab.value = keys.find(k => data[k].rows.length) ?? keys[0]; });

const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();
    return data[tab.value].rows.filter(r => !term || [r.nomor, r.sub, r.tgl, ...r.kolom].some(v => String(v ?? '').toLowerCase().includes(term)));
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER_PAGE)));
const shown = computed(() => filtered.value.slice((page.value - 1) * PER_PAGE, page.value * PER_PAGE));

function open(key: Key) { chosen = true; tab.value = key; q.value = ''; page.value = 1; }
async function move(e: KeyboardEvent) {
    const i = keys.indexOf(tab.value);
    const next = { ArrowLeft: i - 1, ArrowRight: i + 1, Home: 0, End: keys.length - 1 }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    open(keys[(next + keys.length) % keys.length]);
    await nextTick();
    document.getElementById(`pk-t-${tab.value}`)?.focus();
}
function proses(r: Row) {
    if (tab.value === 'pb') router.get(appUrl(`/expense-report/kasbon/${r.id}/buat`), { asal: 'expense' });
    else router.get(appUrl('/expense/create'), { jenis: 'kasbon', kasbon: r.id });
}
</script>

<template>
    <ConfirmDialog title="Tambah Expense Report" size="xwide" info @cancel="$emit('close')">
        <p class="pk-hint">Pilih kasbon yang akan dilaporkan.</p>
        <div class="pk-tabs" role="tablist" aria-label="Sumber kasbon">
            <button v-for="k in keys" :id="`pk-t-${k}`" :key="k" type="button" role="tab" aria-controls="pk-panel" :aria-selected="tab === k" :tabindex="tab === k ? 0 : -1" :class="{ on: tab === k }" @click="open(k)" @keydown="move">
                {{ sources[k].label }} <span v-if="!data[k].loading && !data[k].error" class="pk-count">{{ data[k].rows.length }}</span></button>
        </div>
        <div id="pk-panel" role="tabpanel" :aria-labelledby="`pk-t-${tab}`">
            <div class="pk-bar"><input v-model="q" type="search" maxlength="100" :placeholder="sources[tab].search" :aria-label="`Cari ${sources[tab].label}`" @input="page = 1" /></div>
            <div v-if="data[tab].loading" class="pk-info" role="status"><b>Memuat {{ sources[tab].label }}…</b></div>
            <div v-else-if="data[tab].error" class="pk-info" role="alert"><b>{{ data[tab].error }}</b><p>Periksa koneksi, lalu coba lagi.</p><button type="button" class="btn btn-outline" @click="load(tab)">Coba lagi</button></div>
            <div v-else-if="!data[tab].rows.length" class="pk-info"><b>{{ sources[tab].empty }}</b><p>{{ sources[tab].help }}</p></div>
            <div v-else-if="!filtered.length" class="pk-info"><b>Tidak ada kasbon yang cocok dengan “{{ q.trim() }}”.</b><p>Coba nomor kasbon atau kata lain.</p></div>
            <template v-else>
                <div class="pk-wrap"><table class="pk">
                    <thead><tr><th class="c">#</th><th>No. Kasbon</th><th>Tanggal</th><th v-for="h in sources[tab].heads" :key="h">{{ h }}</th><th class="r">Jumlah (Rp)</th><th class="c">Aksi</th></tr></thead>
                    <tbody><tr v-for="(r, i) in shown" :key="r.id">
                        <td class="c">{{ (page - 1) * PER_PAGE + i + 1 }}</td><td><b>{{ r.nomor }}</b><small v-if="r.sub">{{ r.sub }}</small></td><td>{{ tanggal(r.tgl) }}</td>
                        <td v-for="(v, n) in r.kolom" :key="n">{{ v }}</td><td class="r"><b>{{ r.total.toLocaleString('id-ID') }}</b></td>
                        <td class="c"><button type="button" class="btn btn-accent sm" :aria-label="`Proses Report ${r.nomor}`" @click="proses(r)">Proses Report</button></td></tr></tbody>
                </table></div>
                <div class="pk-foot"><span>Menampilkan {{ (page - 1) * PER_PAGE + 1 }} sampai {{ Math.min(page * PER_PAGE, filtered.length) }} dari {{ filtered.length }} kasbon</span>
                    <span v-if="pages > 1" class="pk-pager"><button type="button" :disabled="page <= 1" @click="page--">Sebelumnya</button><span>{{ page }} / {{ pages }}</span><button type="button" :disabled="page >= pages" @click="page++">Berikutnya</button></span></div>
            </template>
        </div>
    </ConfirmDialog>
</template>

<style scoped>
.pk-hint { margin: 0 0 10px; color: var(--ink-70); }
.pk-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--line); margin-bottom: 12px; overflow-x: auto; }
.pk-tabs button { min-height: 44px; margin: 0; padding: 8px 16px; border: 0; border-bottom: 3px solid transparent; border-radius: 0; background: none; color: var(--ink-70); font-weight: 600; white-space: nowrap; cursor: pointer; }
.pk-tabs button.on { border-bottom-color: var(--orange); color: var(--navy); }
.pk-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 10px; background: var(--navy-50); color: var(--navy); font-size: 12px; }
.pk-bar { display: flex; justify-content: flex-start; margin-bottom: 10px; }
.pk-bar input { width: 320px; max-width: 100%; margin: 0; }
.pk-info { padding: 28px 12px; text-align: center; }
.pk-info p { margin: 6px 0 12px; color: var(--ink-70); }
.pk-wrap { overflow-x: auto; }
.pk { width: 100%; min-width: 760px; border-collapse: collapse; }
.pk th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.pk td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pk .c { text-align: center; } .pk .r { text-align: right; }
.pk small { display: block; font-size: 11px; color: var(--ink-70); }
.pk-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 12px; font-size: 13px; color: var(--ink-70); }
.pk-pager { display: inline-flex; align-items: center; gap: 10px; }
.pk-pager button { min-height: 36px; padding: 4px 14px; }
</style>
