<script setup lang="ts">
// Pilih PR untuk PO (RE purchase_order index_pr): jenis PR, filter Outstanding/Partial, centang PR, Clear Checked PR, Proses PO.
import { appUrl } from '../../composables/appUrl';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Pr = { id: number; no_pr: string; tgl_pr: string | null; requestor: string | null; jumlah: number; status: string };
const props = defineProps<{ jenis: string; jenisList: Record<string, string>; rows: Pr[] }>();
const status = ref('');
const keyword = ref('');
const picked = ref<number[]>([]);
watch(() => props.jenis, () => { picked.value = []; status.value = ''; });
const shown = computed(() => props.rows.filter(r => (!status.value || r.status === status.value)
    && (!keyword.value || `${r.no_pr} ${r.requestor ?? ''}`.toLowerCase().includes(keyword.value.toLowerCase()))));
const hidden = computed(() => picked.value.filter(id => !shown.value.some(r => r.id === id)).length);
function proses() {
    if (!picked.value.length) return;
    router.get(appUrl('/purchase-order/create'), { jenis: props.jenis, pr: picked.value.join(',') });
}
</script>

<template>
    <Head title="Pilih PR" /><AppLayout title="Purchase Order — Pilih PR" full-width>
        <PageHead title="Purchase Order / Pilih PR"><Link class="btn btn-outline" :href="appUrl('/purchase-order')">Back</Link></PageHead>
        <div class="batch-card">
            <div class="pp-tabs" role="group" aria-label="Jenis PR">
                <Link v-for="(label, key) in jenisList" :key="key" class="pp-tab" :class="{ on: key === jenis }" :aria-current="key === jenis ? 'true' : undefined" :href="appUrl(`/purchase-order/pilih-pr?jenis=${key}`)">PR {{ label }}</Link>
            </div>
            <div class="pp-bar">
                <select v-model="status" aria-label="Filter Status"><option value="">- Filter Status -</option><option value="Outstanding">Outstanding</option><option value="Partial">Partial</option></select>
                <input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PR atau requestor…" aria-label="Cari PR" />
                <span class="pp-grow" />
                <span v-if="hidden" class="pp-note" role="status">{{ hidden }} PR terpilih tersembunyi oleh filter</span>
                <button type="button" :disabled="!picked.length" @click="picked = []">Clear Checked PR</button>
                <button type="button" class="primary" :disabled="!picked.length" @click="proses">Proses PO ({{ picked.length }})</button>
            </div>
            <div class="table-wrap"><table class="pp-tbl" aria-label="PR belum selesai di-PO">
                <thead><tr><th>#</th><th>No PR</th><th>Tgl PR</th><th>Requestor</th><th class="r">Jumlah Barang</th><th>Status</th><th class="c">Action</th></tr></thead>
                <tbody>
                    <tr v-if="!shown.length"><td colspan="7" class="pp-empty">{{ rows.length ? 'Tidak ada PR yang cocok dengan filter atau pencarian.' : `Tidak ada PR ${jenisList[jenis]} bermetode PO yang menunggu dibuatkan PO.` }}</td></tr>
                    <tr v-for="(r, i) in shown" :key="r.id">
                        <td>{{ i + 1 }}</td><td><b>{{ r.no_pr }}</b></td><td>{{ r.tgl_pr ? dmy(r.tgl_pr) : '—' }}</td><td>{{ r.requestor || '—' }}</td><td class="r">{{ r.jumlah }}</td><td><span class="pp-st" :class="{ part: r.status === 'Partial' }">{{ r.status }}</span></td>
                        <td class="c"><input v-model="picked" type="checkbox" :value="r.id" :aria-label="`Pilih ${r.no_pr}`" /></td>
                    </tr>
                </tbody>
            </table></div>
        </div>
    </AppLayout>
</template>

<style scoped>
.pp-tabs { display: flex; gap: 4px; padding: 10px 16px 0; border-bottom: 1px solid var(--line); }
.pp-tab { padding: 9px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; font-weight: 600; color: var(--ink-70); text-decoration: none; }
.pp-tab.on { background: #fff; border-color: var(--line); color: var(--navy); margin-bottom: -1px; }
.pp-bar { display: flex; flex-wrap: wrap; gap: 8px; padding: 14px 16px; align-items: center; } .pp-bar select, .pp-bar input { margin: 0; width: auto; min-width: 200px; } .pp-bar button { margin: 0; }
.pp-grow { flex: 1; }
.pp-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.pp-tbl th, .pp-tbl td { padding: 8px 12px; border-bottom: 1px solid var(--line); text-align: left; } .pp-tbl th { background: var(--navy-50); }
.pp-tbl .r { text-align: right; } .pp-tbl .c { text-align: center; } .pp-tbl input { width: 18px; height: 18px; min-height: 0; margin: 0; }
.pp-empty { text-align: center; color: var(--ink-70); }
.pp-st { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 12px; background: #fff3cd; color: #7a5b00; } .pp-st.part { background: #e0ecff; color: #14304F; }
.pp-note { font-size: 12px; color: #9C2636; }
</style>
