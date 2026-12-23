<script setup lang="ts">
// Input Expense (dokumen sendiri) dan Expense List (semua): daftar server-side mengikuti mockup to-be. Cetak, Edit, dan Batalkan ada di halaman Lihat.
// Satu halaman untuk dua menu: mode 'own' (tombol Tambah Expense dan Tambah Expense Report) dan mode 'all' (tanpa tombol Tambah).
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import RpState, { type RpStateInfo } from '../../components/RpState.vue';
import PilihKasbonDialog from './PilihKasbonDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

const props = defineProps<{ mode: 'own' | 'all'; canAdd: boolean; canReport: boolean; lebih: Record<'belum' | 'proses' | 'selesai', number>; laporan: { id: number; nomor: string } | null;
    kembali: Record<'perlu' | 'verif' | 'selesai', number> | null; program: boolean; awal: { tab: string | null; sub: string | null } }>();
const keyword = ref('');
const all = computed(() => props.mode === 'all');
const title = computed(() => (all.value ? 'Expense List' : 'Input Expense'));
const url = computed(() => (all.value ? '/expense/semua/data' : '/expense/data'));
// Filter Jenis laporan hanya berarti bila laporan program ikut tampil (ESP-FR-10).
const jenis = ref('');
const columns = computed(() => ['No', 'No Dokumen', 'Tanggal', 'Nama Pemohon', 'Total Realisasi', 'Approval', 'Keterangan', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 4 ? 'dt-right' : undefined })));

const picking = ref(false);

// Tab Lebih Expense (ESP-FR-24): hanya memantau Request Payment.
const tab = ref<'laporan' | 'kembali' | 'lebih'>(props.awal.tab === 'kembali' && props.kembali ? 'kembali' : props.awal.tab === 'lebih' ? 'lebih' : 'laporan');
// Tab Pengembalian Kasbon (ESP-FR-21).
const subKembali = ref<'perlu' | 'verif' | 'selesai'>(props.awal.sub === 'verif' || props.awal.sub === 'selesai' ? props.awal.sub : 'perlu');
const subsKembali = [['perlu', 'Perlu Upload'], ['verif', 'Menunggu Verifikasi'], ['selesai', 'Selesai']] as const;
const kembaliColumns = ['No', 'No. Expense / No. Kasbon', 'Sumber', 'Keperluan / Pemohon', 'Tanggal Approval', 'Kelebihan Kasbon', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
const statusKembali = (s: string | null) => (s === 'selesai' ? { cls: 'st-disetujui', text: 'Selesai' } : s ? { cls: 'st-menunggu', text: 'Menunggu Verifikasi' } : { cls: 'st-menunggu', text: 'Menunggu Pengembalian' });
const sub = ref<'belum' | 'proses' | 'selesai'>('belum');
const subs = [['belum', 'Belum Diproses'], ['proses', 'Diproses'], ['selesai', 'Dibayar']] as const;
const lebihColumns = ['No', 'No. Expense / No. Kasbon', 'Sumber', 'Keperluan / Pemohon', 'Tanggal Approval', 'Hutang Expense', 'Status', 'Aksi'].map((t, i) => ({ title: t, orderable: false, className: i === 5 ? 'dt-right' : undefined }));
// Disetujui berwarna hijau seperti mockup; dokumen ditolak yang boleh diubah pemohon menampilkan Revisi.
const statusCls = (row: { pill: string; phase_label: string }) => (row.phase_label === 'Disetujui' ? 'st-paid' : row.pill);
const revisiUrl = (row: { revisi_url?: string | null; can_edit: boolean; terlambat?: boolean; edit_url: string | null; phase: string }) => row.revisi_url || (row.can_edit && row.phase.startsWith('ditolak') ? row.edit_url : null);
</script>

<template>
    <Head :title="title" /><AppLayout :title="title" full-width>
        <PageHead :title="title" :description="all ? 'Expense dan Expense Report dari semua pengaju.' : 'Expense dan Expense Report yang Anda ajukan.'">
            <Link v-if="canAdd" class="btn btn-outline" :href="appUrl('/expense/create')">+ Tambah Expense</Link>
            <button v-if="canAdd || canReport" type="button" class="btn btn-accent" @click="picking = true">+ Tambah Expense Report</button>
        </PageHead>
        <p v-if="laporan" class="notice el-saved" role="status"><span><b>{{ laporan.nomor }} tersimpan</b> dan menunggu approval Finance.</span>
            <Link class="btn btn-outline" :href="appUrl(`/expense-report/${laporan.id}?dari=expense`)">Lihat Laporan</Link></p>
        <div class="batch-card list-card">
            <div class="el-tabs" role="group" aria-label="Jenis daftar" data-tour="tabs">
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
            <div class="filters filters-compact el-bar">
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no dokumen, no kasbon, keterangan, nama…" aria-label="Cari expense" /></label>
                <label v-if="program && tab === 'laporan'"><span class="sr-only">Jenis laporan</span><select v-model="jenis"><option value="">Semua jenis</option><option value="direct">Direct Expense</option><option value="kasbon">Kasbon PR</option><option value="program">Pengajuan Biaya</option></select></label>
            </div>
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
            <ServerTable v-else key="laporan" :url="appUrl(url)" :label="title" :keyword="keyword" :filters="{ jenis }" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.no_doc }}</b></span><small class="el-sub">{{ row.jenis_label }}<template v-if="row.no_kasbon"> · {{ row.no_kasbon }}</template></small><small v-if="row.program_nomor" class="el-sub">{{ row.program_nomor }}</small></template>
                <template #cell-2="{ row }">{{ tanggal(row.tgl_doc) }}</template>
                <template #cell-3="{ row }">{{ row.nama || '-' }}</template>
                <template #cell-4="{ row }">{{ rupiah(Number(row.total_expense)) }}</template>
                <template #cell-5="{ row }">{{ row.approver || '-' }}<small v-if="row.approver && row.approval_date" class="el-sub">{{ tanggal(row.approval_date) }}</small></template>
                <template #cell-6="{ row }">{{ row.informasi }}<small v-if="row.tolak_alasan && row.phase.startsWith('ditolak')" class="el-sub el-bad">Alasan ditolak: {{ row.tolak_alasan }}</small></template>
                <template #cell-7="{ row }"><span class="badge" :class="statusCls(row)">{{ row.phase_label }}</span><span v-if="row.terlambat" class="badge st-ditolak" title="Dilaporkan lebih dari 7 hari setelah acara selesai">Terlambat</span>
                    <RpState :rp="row.rp" /><small v-if="row.selisih_note && !row.rp" class="el-sub">{{ row.selisih_note }} {{ rupiah(Math.abs(Number(row.selisih))) }}</small></template>
                <template #cell-8="{ row }"><Link v-if="revisiUrl(row)" data-tour="row-action" class="btn btn-accent sm" :href="appUrl(revisiUrl(row)!)" :aria-label="`Revisi ${row.no_doc}`">Revisi</Link>
                    <Link v-else data-tour="row-action" class="btn btn-outline sm" :href="appUrl(row.view_url)" :aria-label="`Lihat ${row.no_doc}`">Lihat</Link></template>
            </ServerTable>
        </div>

        <PilihKasbonDialog v-if="picking" :kasbon-pr="canAdd" :pengajuan="canReport" @close="picking = false" />

    </AppLayout>
</template>

<style scoped>
.el-bar { align-items: center; }
.el-bar select { margin: 0; }
/* app.css menjadikan tautan ".../create" tombol emas; di mockup tombol Tambah Expense bergaris saja. */
.page-head-actions > a.btn-outline[href$="/create"] { background: #fff; border-color: var(--navy-100); }
.page-head-actions > a.btn-outline[href$="/create"]:hover { background: var(--navy-50); border-color: var(--navy); }
.el-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.el-bad { color: #9C2636; }
.el-saved { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.el-tabs { display: flex; gap: 4px; padding: 0 12px; border-bottom: 1px solid var(--line); overflow-x: auto; }
.el-tabs button { min-height: 44px; margin: 0; padding: 8px 16px; border: 0; border-bottom: 3px solid transparent; border-radius: 0; background: none; color: var(--ink-70); font-weight: 600; white-space: nowrap; cursor: pointer; }
.el-tabs button.on { border-bottom-color: var(--orange); color: var(--navy); }
.el-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 10px; background: var(--navy-50); color: var(--navy); font-size: 12px; }
.el-subs { display: flex; gap: 8px; flex-wrap: wrap; padding: 12px 16px 0; }
.el-subs button { min-height: 36px; margin: 0; padding: 4px 14px; border: 1px solid var(--line); border-radius: 18px; background: #fff; color: var(--navy); cursor: pointer; }
.el-subs button.on { background: var(--navy); border-color: var(--navy); color: #fff; }
.el-note { margin: 0; padding: 10px 16px 14px; font-size: 12px; color: var(--ink-70); }
</style>
