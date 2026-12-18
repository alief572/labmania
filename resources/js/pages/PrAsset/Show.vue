<script setup lang="ts">
// Detail PR Asset (RE pr_asset view): informasi PR, data rencana asal, dokumen pendukung, status approval Management, Progress PR. Batalkan hanya saat menunggu approval.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import FileLink from '../../components/FileLink.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { statusClass, tanggal, type PrProgressData } from '../../types/prDepartemen';

type Pr = { id: number; no_pr: string; code_plan: string; nm_barang: string; dept_name: string; pembuat: string | null; tgl_pr: string; created_date: string; tgl_dibutuhkan: string; qty: number; nilai_pr: string;
    no_coa: string; nm_coa: string; dokumen_nama: string; status: string; status_label: string; progress: PrProgressData; alasan_tolak: string | null; app_by: number | null; app_date: string | null;
    catatan_app: string | null; tolak_by: number | null; tolak_date: string | null; closed_by: number | null; closed_date: string | null; alasan_close: string | null };
const props = defineProps<{ pr: Pr; people: Record<string, string>; plan: { periode: string; budget: string; qty: number; keterangan: string } | null; can: { cancel: boolean } }>();
const cancelling = ref(false);
const who = (id: string | number | null) => (id ? props.people[String(id)] ?? `User #${id}` : '—');
</script>

<template>
    <Head :title="`PR Asset ${pr.no_pr}`" /><AppLayout title="PR Asset" full-width>
        <PageHead :title="`PR Asset ${pr.no_pr}`" :description="`${pr.nm_barang} · ${pr.dept_name}`">
            <Link class="btn btn-ghost" :href="appUrl('/pr-asset')">← Daftar</Link>
            <a class="btn btn-outline" :href="appUrl(`/pr-asset/${pr.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <button v-if="can.cancel" type="button" class="btn btn-outline danger" @click="cancelling = true">Batalkan PR</button>
        </PageHead>
        <p v-if="pr.status === 'dibatalkan'" class="notice"><span><b>Dibatalkan</b> oleh {{ who(pr.closed_by) }} pada {{ tanggal(pr.closed_date) }}. Alasan: {{ pr.alasan_close }}</span></p>
        <div class="stack sd">
            <section class="panel">
                <h2 class="sd-h">Informasi PR</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">No. PR</span><div class="static code">{{ pr.no_pr }}</div></div>
                    <div class="sd-row"><span class="sd-l">Kode Rencana</span><div class="static code">{{ pr.code_plan }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Barang</span><div class="static sd-up">{{ pr.nm_barang }}</div></div>
                    <div class="sd-row"><span class="sd-l">Departemen</span><div class="static sd-up">{{ pr.dept_name }}</div></div>
                    <div class="sd-row"><span class="sd-l">COA</span><div class="static">{{ pr.no_coa }} - {{ pr.nm_coa }}</div></div>
                    <div class="sd-row"><span class="sd-l">Qty</span><div class="static">{{ pr.qty }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nilai PR</span><div class="static"><b>{{ rupiah(Number(pr.nilai_pr)) }}</b></div></div>
                    <div class="sd-row"><span class="sd-l">Tgl Dibutuhkan</span><div class="static">{{ tanggal(pr.tgl_dibutuhkan) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Pembuat PR</span><div class="static">{{ pr.pembuat || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tgl Dibuat PR</span><div class="static">{{ tanggal(pr.tgl_pr) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Dokumen Pendukung</span><div class="static"><FileLink :href="`/documents/pr_asset/${pr.id}`" :name="pr.dokumen_nama" /></div></div>
                    <div class="sd-row"><span class="sd-l">Status</span><div class="static"><span class="badge" :class="statusClass(pr.status)">{{ pr.status_label }}</span></div></div>
                    <div class="sd-row sd-full"><span class="sd-l">Progress PR</span><PrProgress :progress="pr.progress" /></div>
                </div>
            </section>
            <section v-if="plan" class="panel">
                <h2 class="sd-h">Rencana Asal ({{ pr.code_plan }})</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">Rencana Beli</span><div class="static">{{ plan.periode }}</div></div>
                    <div class="sd-row"><span class="sd-l">Budget</span><div class="static">{{ rupiah(Number(plan.budget)) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Qty Rencana</span><div class="static">{{ plan.qty }}</div></div>
                    <div class="sd-row"><span class="sd-l">Keterangan</span><div class="static">{{ plan.keterangan || '—' }}</div></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Status Approval</h2>
                <div class="sd-box">
                    <div class="sd-box-t">Management</div>
                    <p v-if="pr.tolak_by" class="bad">Ditolak oleh {{ who(pr.tolak_by) }} · {{ tanggal(pr.tolak_date) }}<br><span v-if="pr.alasan_tolak">Alasan: {{ pr.alasan_tolak }}</span></p>
                    <p v-else-if="pr.app_by" class="ok">Disetujui oleh {{ who(pr.app_by) }} · {{ tanggal(pr.app_date) }}</p>
                    <span v-else class="sd-pill">Waiting</span>
                    <p v-if="pr.catatan_app" class="muted">Catatan: {{ pr.catatan_app }}</p>
                </div>
            </section>
        </div>
        <PrCloseDialog v-if="cancelling" :id="pr.id" :label="pr.no_pr" base="/pr-asset" @cancel="cancelling = false" />
    </AppLayout>
</template>

<style scoped>
.sd { gap: 14px; margin-top: 14px; }
.sd > .panel { margin-top: 0; }
.sd-h { margin: 0 0 14px; padding: 0 0 8px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); border-bottom: 2px solid var(--navy); }
.sd-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 40px; }
.sd-row { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 12px; align-items: center; }
.sd-row.sd-full { grid-column: 1 / -1; align-items: start; }
.sd-l { font-size: 13px; font-weight: 700; }
.sd .static { margin: 0; }
.sd-up { text-transform: uppercase; }
.sd-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 6px; background: #F6F8FB; display: grid; gap: 8px; justify-items: start; }
.sd-box-t { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-70); }
.sd-box p { margin: 0; }
.sd-box .ok { color: #17623A; } .sd-box .bad { color: #9C2636; }
.sd-pill { padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; background: #E8A317; }
@media (max-width: 860px) { .sd-grid { grid-template-columns: 1fr; } .sd-row { grid-template-columns: 1fr; gap: 4px; } }
</style>
