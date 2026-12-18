<script setup lang="ts">
// Approval PR Asset Management (RE pr_asset approval_management, satu tingkat): tab Menunggu approval dengan baris keputusan per PR (COA, Qty, Nilai PR, Tgl Dibutuhkan, ACTION,
// REASON REJECT, tombol centang hijau) dan tab Riwayat keputusan. Reject wajib beralasan dan melepas rencana asset.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { statusClass, tanggal } from '../../types/prDepartemen';

type Row = { id: number; no_pr: string; nm_barang: string; dept_name: string; pembuat: string | null; tgl_pr: string; created_date: string; tgl_dibutuhkan: string; qty: number; nilai_pr: string;
    no_coa: string; nm_coa: string; status: string; status_label: string; alasan_tolak: string | null; can_decide: boolean };
defineProps<{ canApprove: boolean; filters: Record<string, string> }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const tab = ref<'wait' | 'rec'>('wait');
const keyword = ref('');
const rows = ref<Row[]>([]);
const loading = ref(false);
const loadError = ref('');
const act = reactive<Record<number, string>>({});
const reason = reactive<Record<number, string>>({});
const rowError = reactive<Record<number, string>>({});
let controller: AbortController | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;

async function load() {
    controller?.abort();
    controller = new AbortController();
    loading.value = true; loadError.value = '';
    try {
        const res = await fetch(`${appUrl('/pr-asset/approval/data')}?tab=wait&q=${encodeURIComponent(keyword.value.trim())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
        if (!res.ok) throw new Error(String(res.status));
        rows.value = (await res.json()).data as Row[];
    } catch (e) {
        if ((e as Error).name !== 'AbortError') loadError.value = 'Data antrean gagal dimuat. Muat ulang halaman lalu coba lagi.';
    } finally { loading.value = false; }
}
onMounted(load);
onBeforeUnmount(() => { controller?.abort(); clearTimeout(timer); });
watch(keyword, () => { if (tab.value === 'wait') { clearTimeout(timer); timer = setTimeout(load, 300); } });
function switchTab(t: 'wait' | 'rec') { tab.value = t; keyword.value = ''; if (t === 'wait') load(); }

function save(r: Row) {
    rowError[r.id] = '';
    const a = act[r.id];
    if (!a) { rowError[r.id] = 'Pilih Approve atau Reject terlebih dahulu.'; return; }
    if (a === 'tolak' && !(reason[r.id] ?? '').trim()) { rowError[r.id] = 'Alasan reject wajib diisi.'; return; }
    const ok = a === 'setuju';
    return confirmation.visit('post', `/pr-asset/approval/${r.id}/${a}`, { alasan: (reason[r.id] ?? '').trim() }, { title: `${ok ? 'Setujui' : 'Tolak'} PR ${r.no_pr}?`,
        text: ok ? 'PR menjadi Disetujui dan lanjut ke tahap Metode Pembelian.' : 'PR ditolak dan rencana asset dilepas sehingga dapat dibuatkan PR baru.', confirmLabel: ok ? 'Ya, setujui' : 'Ya, tolak', danger: !ok },
    { preserveScroll: true, onSuccess: () => { delete act[r.id]; delete reason[r.id]; load(); } });
}
const rec = ['#', 'No PR', 'Tanggal PR', 'Nama Barang', 'PR By', 'Status', 'Alasan / Catatan', 'Option'].map(title => ({ title, orderable: false }));
const recFilters = { tab: 'rec' };
</script>

<template>
    <Head title="Approval PR Asset Management" /><AppLayout title="Approval PR Asset Management" full-width>
        <PageHead title="Approval PR Asset by Management" />
        <p v-if="!canApprove" class="notice"><span>Anda dapat melihat antrean dan riwayat, tetapi tidak punya hak <b>Approve</b> pada menu ini (Role &amp; Permission).</span></p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="batch-card">
            <div class="aq-head">
                <div class="aq-tabs" role="tablist" aria-label="Daftar PR Asset">
                    <button type="button" role="tab" :aria-selected="tab === 'wait'" :class="{ on: tab === 'wait' }" @click="switchTab('wait')">Menunggu approval<span class="aq-count">{{ rows.length }}</span></button>
                    <button type="button" role="tab" :aria-selected="tab === 'rec'" :class="{ on: tab === 'rec' }" @click="switchTab('rec')">Riwayat keputusan</button>
                </div>
                <label class="aq-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PR, nama barang, departemen, pembuat…" /></label>
            </div>

            <div v-if="tab === 'wait'" class="aq-wrap"><table class="aq-table">
                <thead><tr><th class="c">#</th><th>No PR</th><th>Tanggal PR</th><th>Nama Barang</th><th>PR By</th><th>PR Date</th><th>Status</th><th class="c">Option</th></tr></thead>
                <tbody>
                    <tr v-if="loading && !rows.length"><td colspan="8" class="empty">Memuat data…</td></tr>
                    <tr v-else-if="!rows.length"><td colspan="8" class="empty">Tidak ada PR yang menunggu approval.</td></tr>
                    <template v-for="(r, i) in rows" :key="r.id">
                        <tr class="main">
                            <td class="c">{{ i + 1 }}</td>
                            <td><span class="code"><b>{{ r.no_pr }}</b></span></td>
                            <td>{{ tanggal(r.tgl_pr) }}</td>
                            <td class="up"><b>{{ r.nm_barang }}</b><small class="sub">{{ r.dept_name }}</small></td>
                            <td>{{ r.pembuat || '—' }}</td>
                            <td>{{ tanggal(r.created_date) }}</td>
                            <td><span class="badge" :class="statusClass(r.status)">{{ r.status_label }}</span></td>
                            <td class="c"><Link class="aq-ic" :href="appUrl(`/pr-asset/${r.id}`)" title="Detail" :aria-label="`Detail ${r.no_pr}`">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link></td>
                        </tr>
                        <tr class="sub-row">
                            <td colspan="8">
                                <div class="aq-sub">
                                    <div><span>COA</span><b class="up">{{ r.no_coa }} - {{ r.nm_coa }}</b></div>
                                    <div><span>Qty Barang</span><b>{{ r.qty }}</b></div>
                                    <div><span>Nilai PR</span><b>{{ rupiah(Number(r.nilai_pr)) }}</b></div>
                                    <div><span>Tgl Dibutuhkan</span><b>{{ tanggal(r.tgl_dibutuhkan) }}</b></div>
                                    <template v-if="r.can_decide">
                                        <label>Action<select v-model="act[r.id]" :aria-label="`Action ${r.no_pr}`" @change="rowError[r.id] = ''"><option :value="undefined">Pilih…</option><option value="setuju">APPROVE</option><option value="tolak">REJECT</option></select></label>
                                        <label>Reason Reject<input v-model="reason[r.id]" type="text" maxlength="1000" placeholder="Reason" :aria-label="`Reason reject ${r.no_pr}`" @input="rowError[r.id] = ''" /></label>
                                        <button type="button" class="aq-go" :disabled="confirming" title="Simpan keputusan" :aria-label="`Simpan keputusan ${r.no_pr}`" @click="save(r)">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg></button>
                                    </template>
                                    <p v-else class="aq-note">{{ canApprove ? 'Anda tidak dapat memproses PR yang Anda buat sendiri.' : 'Tanpa hak Approve.' }}</p>
                                </div>
                                <p v-if="rowError[r.id]" class="error" role="alert">{{ rowError[r.id] }}</p>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table></div>

            <ServerTable v-else :url="appUrl('/pr-asset/approval/data')" label="Riwayat keputusan" :keyword="keyword" :filters="recFilters" :columns="rec" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_pr }}</b></span></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_pr) }}</template>
                <template #cell-3="{ row }"><span class="up">{{ row.nm_barang }}</span><small class="sub">{{ row.dept_name }}</small></template>
                <template #cell-4="{ row }">{{ row.pembuat || '—' }}</template>
                <template #cell-5="{ row }"><span class="badge" :class="statusClass(row.status)">{{ row.status_label }}</span><small class="sub">{{ tanggal(row.keputusan_date) }}</small></template>
                <template #cell-6="{ row }">{{ row.alasan_tolak || row.catatan_app || '—' }}</template>
                <template #cell-7="{ row }"><Link class="aq-ic" :href="appUrl(`/pr-asset/${row.id}`)" title="Detail" :aria-label="`Detail ${row.no_pr}`">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.aq-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.aq-tabs { display: inline-flex; gap: 4px; padding: 4px; background: #F2F5F9; border-radius: 10px; }
.aq-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 0; border-radius: 8px; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.aq-tabs button:hover:not(.on) { background: #E4EAF2; }
.aq-tabs button.on { background: var(--navy); color: #fff; }
.aq-count { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #D99A1E; color: #fff; font-size: 12px; text-align: center; }
.aq-search input { width: 320px; max-width: 100%; margin: 0; }
.aq-wrap { overflow-x: auto; }
.aq-table { width: 100%; border-collapse: collapse; }
.aq-table th { padding: 10px 12px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.aq-table td { padding: 10px 12px; vertical-align: middle; }
.aq-table .c { text-align: center; }
.aq-table .empty { padding: 28px; text-align: center; color: var(--ink-70); }
.aq-table tr.main td { border-top: 1px solid var(--line); }
.aq-table tr.sub-row td { padding: 0 12px 12px; border-bottom: 1px solid var(--line); background: #F6F8FB; }
.up { text-transform: uppercase; }
.sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); font-weight: 400; text-transform: none; }
.aq-sub { display: grid; grid-template-columns: minmax(180px, 1.6fr) 80px 140px 130px 150px minmax(160px, 1.4fr) auto; gap: 12px; align-items: end; padding-top: 10px; }
.aq-sub > div, .aq-sub label { display: grid; gap: 3px; }
.aq-sub span, .aq-sub label { font-size: 12px; font-weight: 600; color: var(--ink-70); }
.aq-sub b { font-size: 13px; color: var(--ink); overflow-wrap: anywhere; }
.aq-sub select, .aq-sub input { margin: 0; width: 100%; }
.aq-note { grid-column: 1 / -1; margin: 0; font-size: 13px; color: var(--ink-70); }
.aq-go { display: inline-grid; place-items: center; width: 42px; height: 42px; padding: 0; border: 0; border-radius: 8px; background: #1B7F4B; color: #fff; cursor: pointer; }
.aq-go:hover:not(:disabled) { background: #17623A; }
.aq-go:disabled { opacity: .6; cursor: not-allowed; }
.aq-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); text-decoration: none; }
.aq-ic:hover, .aq-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
@media (max-width: 1100px) { .aq-sub { grid-template-columns: 1fr 1fr; } .aq-go { width: 100%; } }
</style>
