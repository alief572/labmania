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
import PilihKasbonDialog from './PilihKasbonDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ mode: 'own' | 'all'; canAdd: boolean; canReport: boolean; lebih: Record<'belum' | 'proses' | 'selesai', number>; laporan: { id: number; nomor: string } | null;
    kembali: Record<'perlu' | 'verif' | 'selesai', number> | null; program: boolean; awal: { tab: string | null; sub: string | null } }>();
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
// Filter Jenis laporan hanya berarti bila laporan program ikut tampil (ESP-FR-10).
const jenis = ref('');
const columns = computed(() => ['#', 'No Dokumen', 'Tanggal', 'Nama Pemohon', 'Total Realisasi', 'Approval', 'Approval Date', 'Keterangan', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 4 ? 'dt-right' : undefined })));

const picking = ref(false);

// Tab Lebih Expense (ESP-FR-24): hanya memantau Request Payment.
const tab = ref<'laporan' | 'kembali' | 'lebih'>(props.awal.tab === 'kembali' && props.kembali ? 'kembali' : props.awal.tab === 'lebih' ? 'lebih' : 'laporan');
// Tab Pengembalian Kasbon (ESP-FR-21).
const subKembali = ref<'perlu' | 'verif' | 'selesai'>(props.awal.sub === 'verif' || props.awal.sub === 'selesai' ? props.awal.sub : 'perlu');
const subsKembali = [['perlu', 'Perlu Upload'], ['verif', 'Menunggu Verifikasi'], ['selesai', 'Selesai']] as const;
const kembaliColumns = ['#', 'No. Expense / No. Kasbon', 'Sumber', 'Keperluan / Pemohon', 'Tanggal Approval', 'Kelebihan Kasbon', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
const statusKembali = (s: string | null) => (s === 'selesai' ? { cls: 'st-disetujui', text: 'Selesai' } : s ? { cls: 'st-menunggu', text: 'Menunggu Verifikasi' } : { cls: 'st-menunggu', text: 'Menunggu Pengembalian' });
const sub = ref<'belum' | 'proses' | 'selesai'>('belum');
const subs = [['belum', 'Belum Diproses'], ['proses', 'Diproses'], ['selesai', 'Dibayar']] as const;
const lebihColumns = ['#', 'No. Expense / No. Kasbon', 'Sumber', 'Keperluan / Pemohon', 'Tanggal Approval', 'Hutang Expense', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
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
            <Link v-if="canAdd" class="btn btn-outline" :href="appUrl('/expense/create')">+ Tambah Expense</Link>
            <button v-if="canAdd || canReport" type="button" class="btn btn-accent" @click="picking = true">+ Tambah Expense Report</button>
        </PageHead>
        <p class="notice">{{ all ? 'Seluruh Direct Expense dan Expense Report beserta status approval Finance dan Management.' : 'Direct Expense dan Expense Report kasbon yang Anda ajukan. Dokumen yang ditolak dapat direvisi dan diajukan ulang; yang sudah lolos Finance tidak dapat diubah.' }}</p>
        <p v-if="laporan" class="notice el-saved" role="status"><span><b>{{ laporan.nomor }} tersimpan</b> dan menunggu approval Finance.</span>
            <Link class="btn btn-outline" :href="appUrl(`/expense-report/${laporan.id}?dari=expense`)">Lihat Laporan</Link></p>
        <div class="batch-card">
            <div class="el-tabs" role="group" aria-label="Jenis daftar">
                <button type="button" :class="{ on: tab === 'laporan' }" :aria-pressed="tab === 'laporan'" @click="tab = 'laporan'">Laporan Expense</button>
                <button v-if="kembali" type="button" :class="{ on: tab === 'kembali' }" :aria-pressed="tab === 'kembali'" @click="tab = 'kembali'">Pengembalian Kasbon <span v-if="kembali.perlu" class="el-count">{{ kembali.perlu }}</span></button>
                <button type="button" :class="{ on: tab === 'lebih' }" :aria-pressed="tab === 'lebih'" @click="tab = 'lebih'">Lebih Expense <span v-if="lebih.belum + lebih.proses" class="el-count">{{ lebih.belum + lebih.proses }}</span></button>
            </div>
            <div v-if="tab === 'kembali' && kembali" class="el-subs" role="group" aria-label="Status pengembalian">
                <button v-for="[k, label] in subsKembali" :key="k" type="button" :class="{ on: subKembali === k }" :aria-pressed="subKembali === k" @click="subKembali = k">{{ label }} ({{ kembali[k] }})</button>
            </div>
            <div v-if="tab === 'lebih'" class="el-subs" role="group" aria-label="Tahap pembayaran">
                <button v-for="[k, label] in subs" :key="k" type="button" :class="{ on: sub === k }" :aria-pressed="sub === k" @click="sub = k">{{ label }} ({{ lebih[k] }})</button>
            </div>
            <div class="el-bar"><label v-if="program && tab === 'laporan'" class="el-jenis"><span class="sr-only">Jenis laporan</span><select v-model="jenis"><option value="">Semua jenis</option><option value="direct">Direct Expense</option><option value="kasbon">Kasbon PR</option><option value="program">Pengajuan Biaya</option></select></label><label class="el-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no dokumen, no kasbon, informasi, nama…" aria-label="Cari expense" /></label></div>
            <template v-if="tab === 'kembali'">
                <ServerTable key="kembali" :url="appUrl('/expense/pengembalian/data')" label="Pengembalian Kasbon" :keyword="keyword" :filters="{ mode: props.mode, sub: subKembali }" :columns="kembaliColumns" refresh-on-visit>
                    <template #cell-0="{ number }">{{ number }}</template>
                    <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="el-sub">{{ row.no_kasbon }}</small></template>
                    <template #cell-2="{ row }">{{ row.sumber === 'program' ? 'Pengajuan Biaya' : 'Kasbon PR' }}<small v-if="row.program_nomor" class="el-sub">{{ row.program_nomor }}</small></template>
                    <template #cell-3="{ row }">{{ row.informasi }}<small class="el-sub">{{ row.nama }}</small><small v-if="row.kembali_catatan && !row.kembali_status" class="el-sub el-bad">Ditolak Finance: {{ row.kembali_catatan }}</small></template>
                    <template #cell-4="{ row }">{{ tanggal(row.approval_date) }}</template>
                    <template #cell-5="{ row }">{{ rupiah(Number(row.selisih)) }}</template>
                    <template #cell-6="{ row }"><span class="badge" :class="statusKembali(row.kembali_status).cls">{{ statusKembali(row.kembali_status).text }}</span></template>
                    <template #cell-7="{ row }"><Link class="btn sm" :class="row.can_send ? 'btn-accent' : 'btn-outline'" :href="appUrl(row.kembali_url)">{{ row.can_send ? 'Upload Bukti' : 'Lihat' }}</Link></template>
                </ServerTable>
                <p class="el-note">Laporan muncul di sini setelah disetujui dengan sisa kasbon: Kasbon PR oleh Management, Pengajuan Biaya oleh Finance.</p>
            </template>
            <template v-else-if="tab === 'lebih'">
                <ServerTable key="lebih" :url="appUrl('/expense/selisih/data')" label="Lebih Expense" :keyword="keyword" :filters="{ mode: props.mode, sub }" :columns="lebihColumns" refresh-on-visit>
                    <template #cell-0="{ number }">{{ number }}</template>
                    <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="el-sub">{{ row.no_kasbon }}</small></template>
                    <template #cell-2="{ row }">{{ row.sumber === 'program' ? 'Pengajuan Biaya' : 'Kasbon PR' }}<small v-if="row.program_nomor" class="el-sub">{{ row.program_nomor }}</small></template>
                    <template #cell-3="{ row }">{{ row.informasi }}<small class="el-sub">{{ row.nama }}</small></template>
                    <template #cell-4="{ row }">{{ tanggal(row.approval_date) }}</template>
                    <template #cell-5="{ row }">{{ rupiah(Math.abs(Number(row.selisih))) }}</template>
                    <template #cell-6="{ row }"><template v-if="row.sumber === 'program'"><span class="badge" :class="row.pill">{{ row.phase === 'selesai' ? 'Dibayar' : 'Menunggu Dibayar' }}</span><small v-if="row.reimburse_date" class="el-sub">{{ tanggal(row.reimburse_date) }}</small></template><template v-else><RpState :rp="row.rp" /><small v-if="row.rp?.alasan" class="el-sub el-bad">{{ row.rp.alasan }}</small></template></template>
                    <template #cell-7="{ row }"><Link class="btn sm" :class="row.can_pay ? 'btn-accent' : 'btn-outline'" :href="appUrl(row.view_url)">{{ row.can_pay ? 'Tandai Dibayar' : 'Lihat' }}</Link></template>
                </ServerTable>
                <p class="el-note">Lebih expense Kasbon PR dibayar Finance lewat Request Payment. Lebih expense Pengajuan Biaya ditandai dibayar oleh Finance di Expense List.</p>
            </template>
            <ServerTable v-else key="laporan" ref="table" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{ jenis }" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="el-sub">{{ row.jenis_label }}<template v-if="row.no_kasbon"> · {{ row.no_kasbon }}</template><template v-if="row.program_nomor"> · {{ row.program_nomor }}</template></small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '—' }}</template>
                <template #cell-4="{ row }">{{ rupiah(Number(row.total_expense)) }}</template>
                <template #cell-5="{ row }">{{ row.approver || '—' }}</template>
                <template #cell-6="{ row }">{{ tanggal(row.approval_date) }}</template>
                <template #cell-7="{ row }">{{ row.informasi }}</template>
                <template #cell-8="{ row }"><span class="badge" :class="row.pill">{{ row.phase_label }}</span>
                    <RpState :rp="row.rp" /><small v-if="row.selisih_note && !row.rp" class="el-sub">{{ row.selisih_note }}: {{ rupiah(Math.abs(Number(row.selisih))) }}</small>
                    <small v-if="row.tolak_alasan && row.phase.startsWith('ditolak')" class="el-sub el-bad">{{ row.tolak_alasan }}</small></template>
                <template #cell-9="{ row }"><div class="el-actions">
                    <a v-if="row.print_url" class="el-ic" :href="appUrl(row.print_url)" target="_blank" rel="noopener" title="Print" aria-label="Cetak expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z" /></svg></a>
                    <Link class="el-ic" :href="appUrl(row.view_url)" title="View" aria-label="Lihat expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg></Link>
                    <Link v-if="row.revisi_url" class="btn btn-accent sm" :href="appUrl(row.revisi_url)">Revisi</Link>
                    <Link v-if="row.can_edit" class="el-ic" :href="appUrl(row.edit_url)" title="Edit" aria-label="Edit expense">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg></Link>
                    <button v-if="row.can_cancel" type="button" class="el-ic el-del" title="Batalkan" aria-label="Batalkan expense" :disabled="confirming" @click="startCancel(row)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg></button>
                </div></template>
            </ServerTable>
        </div>

        <PilihKasbonDialog v-if="picking" :kasbon-pr="canAdd" :pengajuan="canReport" @close="picking = false" />

        <ConfirmDialog v-if="cancelling" :title="`Batalkan expense ${cancelling.no}`" confirm-label="Batalkan expense" danger :busy="form.processing || confirming" @cancel="cancelling = null" @confirm="send">
            <label class="el-reason">Alasan pembatalan <span class="req">*</span>
                <textarea v-model="form.alasan" rows="4" maxlength="1000" placeholder="Mengapa dokumen ini dibatalkan?" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" /></label>
            <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.el-jenis select { margin: 0; min-height: 38px; }
.el-bar { display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.el-search input { width: 320px; max-width: 100%; margin: 0; }
.el-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.el-bad { color: #9C2636; }
.el-actions { display: flex; gap: 6px; }
.el-ic { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); cursor: pointer; text-decoration: none; }
.el-ic:hover, .el-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.el-del { color: #9C2636; border-color: #E3B4BA; }
.el-del:hover, .el-del:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.el-saved { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.el-tabs { display: flex; gap: 4px; padding: 0 12px; border-bottom: 1px solid var(--line); overflow-x: auto; }
.el-tabs button { min-height: 44px; margin: 0; padding: 8px 16px; border: 0; border-bottom: 3px solid transparent; border-radius: 0; background: none; color: var(--ink-70); font-weight: 600; white-space: nowrap; cursor: pointer; }
.el-tabs button.on { border-bottom-color: var(--orange); color: var(--navy); }
.el-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 10px; background: var(--navy-50); color: var(--navy); font-size: 12px; }
.el-subs { display: flex; gap: 8px; flex-wrap: wrap; padding: 12px 16px 0; }
.el-subs button { min-height: 36px; margin: 0; padding: 4px 14px; border: 1px solid var(--line); border-radius: 18px; background: #fff; color: var(--navy); cursor: pointer; }
.el-subs button.on { background: var(--navy); border-color: var(--navy); color: #fff; }
.el-note { margin: 0; padding: 10px 16px 14px; font-size: 12px; color: var(--ink-70); }
.el-reason { display: grid; gap: 6px; font-weight: 600; }
.el-reason textarea { width: 100%; margin: 0; }
</style>
