<script setup lang="ts">
// Input Expense (dokumen sendiri) dan Expense List (semua) (RE expense/index tab Laporan Expense): daftar server-side, badge status, aksi Print, View, Edit, dan Batalkan.
// Satu halaman untuk dua menu: mode 'own' (tombol Tambah Expense dan Tambah Expense Report) dan mode 'all' (tanpa tombol Tambah).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ mode: 'own' | 'all'; canAdd: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const cancelling = ref<{ id: number; no: string } | null>(null);
const form = useForm({ alasan: '' });
const error = ref('');
const all = computed(() => props.mode === 'all');
const title = computed(() => (all.value ? 'Expense List' : 'Input Expense'));
const url = computed(() => (all.value ? '/expense/semua/data' : '/expense/data'));
const columns = computed(() => ['#', 'No Dokumen', 'Tanggal', 'Nama Pemohon', 'Total Realisasi', 'Approval', 'Approval Date', 'Keterangan', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 4 ? 'dt-right' : undefined })));
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');

// Modal "Pilih Kasbon untuk Dibuatkan Expense Report" (RE expense/index data_add_report): kasbon Approved milik pengaju yang belum dilaporkan, cari + urut terbaru + 10 baris per halaman.
type Kasbon = { id: number; no_doc: string; no_pr: string; keperluan: string; keterangan: string; nominal: string; tgl_doc: string };
const picking = ref(false);
const kasbon = ref<Kasbon[]>([]);
const kasbonLoading = ref(false);
const kasbonError = ref('');
const kasbonQ = ref('');
const kasbonPage = ref(1);
const PER_PAGE = 10;
const kasbonRows = computed(() => {
    const q = kasbonQ.value.trim().toLowerCase();
    return kasbon.value.filter(k => !q || [k.no_doc, k.no_pr, k.keperluan, k.keterangan, k.tgl_doc].some(v => (v ?? '').toLowerCase().includes(q)))
        .sort((a, b) => b.tgl_doc.localeCompare(a.tgl_doc) || b.no_doc.localeCompare(a.no_doc));
});
const kasbonPages = computed(() => Math.max(1, Math.ceil(kasbonRows.value.length / PER_PAGE)));
const kasbonShown = computed(() => kasbonRows.value.slice((kasbonPage.value - 1) * PER_PAGE, kasbonPage.value * PER_PAGE));
async function openPicker() {
    picking.value = true; kasbonQ.value = ''; kasbonPage.value = 1; kasbonError.value = ''; kasbonLoading.value = true;
    try {
        const res = await fetch(appUrl('/expense/kasbon'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        kasbon.value = (await res.json()).data as Kasbon[];
    } catch { kasbonError.value = 'Gagal mengambil data kasbon dari server.'; } finally { kasbonLoading.value = false; }
}
const proses = (k: Kasbon) => router.get(appUrl('/expense/create'), { jenis: 'kasbon', kasbon: k.id });
function startCancel(row: { id: number; no_doc: string }) { cancelling.value = { id: row.id, no: row.no_doc }; form.alasan = ''; error.value = ''; form.clearErrors(); }
function send() {
    error.value = '';
    if (!form.alasan.trim()) { error.value = 'Alasan pembatalan wajib diisi.'; return; }
    return confirmation.form(form, 'post', `/expense/${cancelling.value!.id}/batal`, { title: `Batalkan expense ${cancelling.value!.no}?`,
        text: 'Dokumen dibatalkan dan tidak dapat dibuka kembali; kasbon yang dilaporkan dilepas sehingga dapat dilaporkan ulang.', confirmLabel: 'Ya, batalkan', danger: true },
    { preserveScroll: true, onSuccess: () => { cancelling.value = null; table.value?.reload(); } });
}
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="title">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/expense/create')">+ Tambah Expense</Link>
            <button v-if="canAdd" type="button" class="btn btn-outline" @click="openPicker">+ Tambah Expense Report</button>
        </PageHead>
        <p class="notice">{{ all ? 'Seluruh Direct Expense dan Expense Report beserta status approval Finance dan Management.' : 'Direct Expense dan Expense Report kasbon yang Anda ajukan. Dokumen yang ditolak dapat direvisi dan diajukan ulang; yang sudah lolos Finance tidak dapat diubah.' }}</p>
        <div class="batch-card">
            <div class="el-bar"><label class="el-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no dokumen, no kasbon, informasi, nama…" aria-label="Cari expense" /></label></div>
            <ServerTable ref="table" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{}" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="el-sub">{{ row.jenis_label }}<template v-if="row.no_kasbon"> · {{ row.no_kasbon }}</template></small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ rupiah(Number(row.total_expense)) }}</template>
                <template #cell-5="{ row }">{{ row.approver || '—' }}</template>
                <template #cell-6="{ row }">{{ tanggal(row.approval_date) }}</template>
                <template #cell-7="{ row }">{{ row.informasi }}</template>
                <template #cell-8="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span>
                    <RpState :rp="row.rp" /><small v-if="row.selisih_note && !row.rp" class="el-sub">{{ row.selisih_note }}: {{ rupiah(Math.abs(Number(row.selisih))) }}</small>
                    <small v-if="row.phase.startsWith('ditolak') && row.tolak_alasan" class="el-sub el-bad">{{ row.tolak_alasan }}</small></template>
                <template #cell-9="{ row }"><div class="el-actions">
                    <a class="el-ic" :href="appUrl(`/expense/${row.id}/print`)" target="_blank" rel="noopener" title="Print" aria-label="Cetak expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="el-ic" :href="appUrl(`/expense/${row.id}`)" title="View" aria-label="Lihat expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.can_edit" class="el-ic" :href="appUrl(`/expense/${row.id}/edit`)" title="Edit" aria-label="Edit expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_cancel" type="button" class="el-ic el-del" title="Batalkan" aria-label="Batalkan expense" :disabled="confirming" @click="startCancel(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="picking" title="Pilih Kasbon untuk Dibuatkan Expense Report" size="xwide" info @cancel="picking = false">
            <div class="el-pick-bar"><label class="el-search"><span class="sr-only">Cari kasbon</span><input v-model="kasbonQ" type="search" maxlength="100" placeholder="Cari no kasbon, no PR, keperluan…" aria-label="Cari kasbon" @input="kasbonPage = 1" /></label></div>
            <p v-if="kasbonError" class="error" role="alert">{{ kasbonError }}</p>
            <div class="el-pick-wrap"><table class="el-pick">
                <thead><tr><th class="c">#</th><th>No. Kasbon</th><th>Tanggal</th><th>Keperluan</th><th>Keterangan</th><th class="r">Jumlah (Rp)</th><th class="c">Aksi</th></tr></thead>
                <tbody>
                    <tr v-if="kasbonLoading"><td colspan="7" class="c">Memuat…</td></tr>
                    <tr v-else-if="!kasbonShown.length"><td colspan="7" class="c">Tidak ada kasbon Approved yang belum dilaporkan.</td></tr>
                    <tr v-for="(k, i) in kasbonShown" :key="k.id"><td class="c">{{ (kasbonPage - 1) * PER_PAGE + i + 1 }}</td><td><b>{{ k.no_doc }}</b><small class="el-sub">PR {{ k.no_pr }}</small></td><td>{{ tanggal(k.tgl_doc) }}</td>
                        <td>{{ k.keperluan }}</td><td>{{ k.keterangan }}</td><td class="r"><b class="el-amt">{{ Number(k.nominal).toLocaleString('id-ID') }}</b></td>
                        <td class="c"><button type="button" class="btn btn-accent sm" @click="proses(k)">Proses Report</button></td></tr>
                </tbody>
            </table></div>
            <div class="el-pick-foot"><span>{{ kasbonRows.length ? `Menampilkan ${(kasbonPage - 1) * PER_PAGE + 1} sampai ${Math.min(kasbonPage * PER_PAGE, kasbonRows.length)} dari ${kasbonRows.length} kasbon` : 'Tidak ada data' }}</span>
                <span class="el-pager"><button type="button" :disabled="kasbonPage <= 1" @click="kasbonPage--">Sebelumnya</button><span>{{ kasbonPage }} / {{ kasbonPages }}</span><button type="button" :disabled="kasbonPage >= kasbonPages" @click="kasbonPage++">Berikutnya</button></span></div>
        </ConfirmDialog>

        <ConfirmDialog v-if="cancelling" :title="`Batalkan expense ${cancelling.no}`" confirm-label="Batalkan expense" danger :busy="form.processing || confirming" @cancel="cancelling = null" @confirm="send">
            <label class="el-reason">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="form.alasan" rows="4" maxlength="1000" placeholder="Mengapa dokumen ini dibatalkan?" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" /></label>
            <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.el-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.el-search input { width: 320px; max-width: 100%; margin: 0; }
.el-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.el-bad { color: #9C2636; }
.el-actions { display: flex; gap: 6px; }
.el-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.el-ic:hover, .el-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.el-del { color: #9C2636; border-color: #E3B4BA; }
.el-del:hover, .el-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.el-pick-bar { display: flex; justify-content: flex-end; margin-bottom: 10px; }
.el-pick-bar input { width: 320px; max-width: 100%; margin: 0; }
.el-pick-wrap { overflow-x: auto; }
.el-pick { width: 100%; min-width: 760px; border-collapse: collapse; }
.el-pick th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.el-pick td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.el-pick .c { text-align: center; } .el-pick .r { text-align: right; }
.el-amt { color: var(--navy); }
.el-pick-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 12px; font-size: 13px; color: var(--ink-70); }
.el-pager { display: inline-flex; align-items: center; gap: 10px; }
.el-pager button { min-height: 36px; padding: 4px 14px; }
.el-reason { display: grid; gap: 6px; font-weight: 600; }
.el-reason textarea { width: 100%; margin: 0; }
</style>
