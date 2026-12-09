<script setup lang="ts">
// Detail PR Departemen: informasi, status approval, item, dan panel keputusan Finance/Management (PRD-FR-09 – PRD-FR-11).
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import FileLink from '../../components/FileLink.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { statusClass, tanggal, type PrProgressData } from '../../types/prDepartemen';
type Item = { id: number; nm_barang: string; spec: string | null; qty: string; harga: string; qty_rev: string | null; harga_rev: string | null; coa: string; tanggal: string; keterangan: string | null; satuan: string | null };
type Pr = Record<string, string | number | null> & { id: number; no_pengajuan: string; no_pr: string | null; project_name: string; tingkat_pr: 'normal' | 'urgent'; departemen: string };
const props = defineProps<{ pr: Pr; items: Item[]; status: string; statusLabel: string; progress: PrProgressData; people: Record<string, string>; lampiran: { id: number; nama_file: string }[];
    can: { edit: boolean; close: boolean; finance: boolean; management: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const tahap = computed(() => (props.can.finance ? 'finance' : props.can.management ? 'management' : null));
const deciding = computed(() => tahap.value !== null);
const closing = ref(false);
const form = useForm({ items: props.items.map(i => ({ id: i.id, qty: String(Number(i.qty_rev ?? i.qty)), harga: String(Math.round(Number(i.harga_rev ?? i.harga))) })), catatan: '', alasan: '' });
const num = (v: string | number) => Number(String(v).replace(/,/g, '')) || 0;
const originalTotal = computed(() => props.items.reduce((s, i) => s + Math.round(Number(i.qty) * Number(i.harga)), 0));
const revisedTotal = computed(() => form.items.reduce((s, i) => s + Math.round(num(i.qty) * num(i.harga)), 0));
const hasRevision = computed(() => props.items.some(i => i.qty_rev !== null));
const who = (id: string | number | null) => (id ? props.people[String(id)] ?? `User #${id}` : '—');
const label = computed(() => props.pr.no_pr || props.pr.no_pengajuan);

function decide(aksi: 'setuju' | 'tolak') {
    if (!tahap.value) return;
    const name = tahap.value === 'finance' ? 'Finance' : 'Management';
    return confirmation.form(form, 'post', `/pr-departemen/${props.pr.id}/${tahap.value}/${aksi}`, {
        title: `${aksi === 'setuju' ? 'Setujui' : 'Tolak'} PR ${props.pr.no_pengajuan} (${name})?`,
        text: aksi === 'setuju' ? (tahap.value === 'finance' ? 'PR lanjut ke antrean Management.' : 'Nomor PR akan terbit.') : 'PR ditolak. Pembuat dapat mengedit dan mengajukan ulang ke Finance.',
        confirmLabel: aksi === 'setuju' ? 'Setujui' : 'Tolak', danger: aksi === 'tolak',
    });
}
</script>

<template>
    <Head :title="`PR Departemen ${label}`" /><AppLayout title="PR Departemen" full-width>
        <PageHead :title="`PR Departemen ${label}`" :description="pr.project_name">
            <Link class="btn btn-ghost" :href="appUrl('/pr-departemen')">← Daftar</Link>
            <a class="btn btn-outline" :href="appUrl(`/pr-departemen/${pr.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <Link v-if="can.edit" class="btn btn-outline" :href="appUrl(`/pr-departemen/${pr.id}/edit`)">Edit</Link>
            <button v-if="can.close" type="button" class="btn btn-outline danger" @click="closing = true">Close PR</button>
        </PageHead>

        <section class="card prd-card">
            <h2>Informasi</h2>
            <dl class="prd-dl">
                <div><dt>No Pengajuan</dt><dd class="code">{{ pr.no_pengajuan }}</dd></div>
                <div><dt>No PR</dt><dd>{{ pr.no_pr || 'Belum terbit' }}</dd></div>
                <div><dt>Departemen</dt><dd>{{ (pr.departemen || '').toUpperCase() }}</dd></div>
                <div><dt>Tingkat PR</dt><dd>{{ pr.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</dd></div>
                <div><dt>Dibuat oleh</dt><dd>{{ who(pr.created_by) }}</dd></div>
                <div><dt>Tanggal dibuat</dt><dd>{{ tanggal(String(pr.created_date)) }}</dd></div>
                <div><dt>Status</dt><dd><span class="badge" :class="statusClass(status)">{{ statusLabel }}</span></dd></div>
                <div><dt>Progress</dt><dd><PrProgress :progress="progress" /></dd></div>
                <div class="wide"><dt>Lampiran</dt><dd><template v-if="lampiran.length"><FileLink v-for="l in lampiran" :key="l.id" :href="`/documents/pr_departemen/${l.id}`" :name="l.nama_file" /> </template><span v-else class="muted">Tidak ada</span></dd></div>
            </dl>
            <p v-if="status === 'ditutup'" class="notice"><span><b>Ditutup</b> oleh {{ who(pr.closed_by) }} pada {{ tanggal(String(pr.closed_date)) }}. Alasan: {{ pr.alasan_close }}</span></p>
        </section>

        <section class="card prd-card">
            <h2>Status Approval</h2>
            <div class="prd-appr">
                <div>
                    <b>Finance</b>
                    <p v-if="pr.tolak_finance_by">Ditolak oleh {{ who(pr.tolak_finance_by) }} · {{ tanggal(String(pr.tolak_finance_date)) }}<br><span v-if="pr.alasan_tolak_finance">Alasan: {{ pr.alasan_tolak_finance }}</span></p>
                    <p v-else-if="pr.app_finance_by">Disetujui oleh {{ who(pr.app_finance_by) }} · {{ tanggal(String(pr.app_finance_date)) }}</p>
                    <p v-else class="muted">Menunggu</p>
                    <p v-if="pr.catatan_finance" class="muted">Catatan: {{ pr.catatan_finance }}</p>
                </div>
                <div>
                    <b>Management</b>
                    <p v-if="pr.tolak_management_by">Ditolak oleh {{ who(pr.tolak_management_by) }} · {{ tanggal(String(pr.tolak_management_date)) }}<br><span v-if="pr.alasan_tolak_management">Alasan: {{ pr.alasan_tolak_management }}</span></p>
                    <p v-else-if="pr.app_management_by">Disetujui oleh {{ who(pr.app_management_by) }} · {{ tanggal(String(pr.app_management_date)) }}</p>
                    <p v-else class="muted">Menunggu</p>
                    <p v-if="pr.catatan_management" class="muted">Catatan: {{ pr.catatan_management }}</p>
                </div>
            </div>
        </section>

        <section class="card prd-card">
            <h2>Detail Barang/Jasa</h2>
            <p v-if="deciding" class="hint">Anda boleh merevisi Qty dan Est Harga per item. Nilai yang diajukan tidak berubah; revisi disimpan terpisah.</p>
            <div class="table-wrap"><table class="prd-items">
                <thead><tr><th>#</th><th>Nama Barang/Jasa</th><th>Spec / Requirement</th><th class="money">Qty</th><th>Satuan</th><th>COA</th><th class="money">Est Harga</th><th class="money">Est Total</th><th>Tgl Dibutuhkan</th><th>Keterangan</th>
                    <template v-if="deciding"><th class="money">Qty Revisi</th><th class="money">Harga Revisi</th></template><template v-else-if="hasRevision"><th class="money">Qty Revisi</th><th class="money">Harga Revisi</th></template></tr></thead>
                <tbody>
                    <tr v-for="(i, n) in items" :key="i.id">
                        <td>{{ n + 1 }}</td><td class="up">{{ i.nm_barang }}</td><td class="up">{{ i.spec }}</td><td class="money">{{ Number(i.qty).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }}</td>
                        <td class="up">{{ i.satuan }}</td><td>{{ i.coa }}</td><td class="money">{{ money(i.harga) }}</td><td class="money">{{ money(Math.round(Number(i.qty) * Number(i.harga))) }}</td>
                        <td>{{ tanggal(i.tanggal) }}</td><td class="up">{{ i.keterangan }}</td>
                        <template v-if="deciding"><td class="money"><input v-model="form.items[n].qty" class="input qty" type="number" min="0" step="0.01" :aria-label="`Qty revisi item ${n + 1}`" /></td>
                            <td class="money"><input v-model="form.items[n].harga" class="input" type="number" min="0" step="1" :aria-label="`Harga revisi item ${n + 1}`" /></td></template>
                        <template v-else-if="hasRevision"><td class="money">{{ i.qty_rev === null ? '—' : Number(i.qty_rev).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }}</td><td class="money">{{ i.harga_rev === null ? '—' : money(i.harga_rev) }}</td></template>
                    </tr>
                </tbody>
                <tfoot><tr><td colspan="7" class="money">Total Estimasi</td><td class="money"><b>{{ money(originalTotal) }}</b></td><td :colspan="deciding || hasRevision ? 4 : 2" class="money"><template v-if="deciding">Total revisi <b>{{ money(revisedTotal) }}</b></template><template v-else-if="hasRevision">Total revisi <b>{{ money(Math.round(Number(pr.harga_rev))) }}</b></template></td></tr></tfoot>
            </table></div>
        </section>

        <section v-if="pr.bank_name || pr.bank_account_no || pr.bank_account_name" class="card prd-card">
            <h2>Informasi Bank</h2>
            <dl class="prd-dl"><div><dt>Nama Bank</dt><dd>{{ pr.bank_name }}</dd></div><div><dt>No. Rekening</dt><dd>{{ pr.bank_account_no }}</dd></div><div><dt>Atas Nama</dt><dd>{{ pr.bank_account_name }}</dd></div></dl>
        </section>

        <section v-if="deciding" class="card prd-card">
            <h2>Keputusan {{ tahap === 'finance' ? 'Finance' : 'Management' }}</h2>
            <div class="prd-grid">
                <label>Catatan <small class="muted">(opsional)</small><textarea v-model="form.catatan" class="input" rows="3" maxlength="2000" /></label>
                <label>Alasan tolak <small class="muted">(opsional)</small><textarea v-model="form.alasan" class="input" rows="3" maxlength="2000" /></label>
            </div>
            <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
            <div class="form-actions"><button type="button" class="btn btn-outline danger" :disabled="confirming || form.processing" @click="decide('tolak')">Tolak</button><button type="button" class="btn btn-primary primary" :disabled="confirming || form.processing" @click="decide('setuju')">Setujui</button></div>
        </section>
        <PrCloseDialog v-if="closing" :id="pr.id" :label="label" @cancel="closing = false" />
    </AppLayout>
</template>

<style scoped>
.prd-card { padding: 16px; margin-bottom: 16px; }
.prd-card h2 { font-size: 16px; margin: 0 0 12px; }
.prd-dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px 24px; margin: 0; }
.prd-dl dt { font-size: 12px; color: var(--ink-70); }
.prd-dl dd { margin: 2px 0 0; font-weight: 600; overflow-wrap: anywhere; }
.prd-dl .wide { grid-column: 1 / -1; }
.prd-appr { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; }
.prd-appr p { margin: 4px 0; }
.prd-items { width: 100%; min-width: 980px; border-collapse: collapse; }
.prd-items th, .prd-items td { padding: 6px; vertical-align: top; text-align: left; border-bottom: 1px solid var(--line); }
.prd-items .money { text-align: right; }
.prd-items .up { text-transform: uppercase; }
.prd-items .qty { width: 88px; }
.prd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; }
.prd-grid label { display: grid; gap: 4px; font-weight: 600; }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
</style>
