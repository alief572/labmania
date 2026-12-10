<script setup lang="ts">
// Detail PR Departemen untuk approval (PRD-FR-09 – PRD-FR-11). Tata letak mengikuti form input PR (panel bernomor, tabel item satu baris per barang) dan ditambah
// bagian approval: progress, revisi Qty/Est Harga per item (hanya untuk approver tahap berjalan), status Finance/Management, dan panel keputusan.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import MoneyInput from '../../components/MoneyInput.vue';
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
const showRevision = computed(() => deciding.value || hasRevision.value);
const revLine = (i: Item) => Math.round(Number(i.qty_rev ?? i.qty) * Number(i.harga_rev ?? i.harga));
const revInput = (n: number) => Math.round(num(form.items[n].qty) * num(form.items[n].harga));
const tahapLabel = computed(() => (tahap.value === 'finance' ? 'Finance' : 'Management'));
const who = (id: string | number | null) => (id ? props.people[String(id)] ?? `User #${id}` : '—');
const label = computed(() => props.pr.no_pr || props.pr.no_pengajuan);

const putusan = ref<'' | 'setuju' | 'tolak'>('');
const putusanError = ref('');
const kenaTolak = (id: string | number | null) => !!id;
const stageStatus = (by: string | number | null, tolak: string | number | null) => (tolak ? 'rejected' : by ? 'approved' : 'waiting');
const stageLabel = { waiting: 'Waiting', approved: 'Approved', rejected: 'Rejected' } as const;
const ext = (n: string) => n.split('.').pop()?.toLowerCase() ?? '';
const canPreview = (n: string) => ['pdf', 'png', 'jpg', 'jpeg'].includes(ext(n));
const isImage = (n: string) => ['png', 'jpg', 'jpeg'].includes(ext(n));
function save() {
    putusanError.value = '';
    if (!putusan.value) { putusanError.value = 'Pilih Approve atau Reject terlebih dahulu.'; return; }
    if (putusan.value === 'tolak' && !form.alasan.trim()) { putusanError.value = 'Reason wajib diisi saat Reject.'; return; }
    return decide(putusan.value);
}

function decide(aksi: 'setuju' | 'tolak') {
    if (!tahap.value) return;
    if (aksi === 'setuju') form.alasan = '';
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
        <PageHead :title="deciding ? `Approve PR Departemen ${tahapLabel}` : `PR Departemen ${label}`" :description="deciding ? `${label} · ${pr.project_name}` : pr.project_name">
            <Link class="btn btn-ghost" :href="appUrl(deciding ? `/pr-departemen/approval/${tahap}` : '/pr-departemen')">← {{ deciding ? 'Kembali' : 'Daftar' }}</Link>
            <a v-if="!deciding" class="btn btn-outline" :href="appUrl(`/pr-departemen/${pr.id}/print`)" target="_blank" rel="noopener">Cetak</a>
            <Link v-if="can.edit && !deciding" class="btn btn-outline" :href="appUrl(`/pr-departemen/${pr.id}/edit`)">Edit</Link>
            <button v-if="can.close && !deciding" type="button" class="btn btn-outline danger" @click="closing = true">Close PR</button>
        </PageHead>
        <p v-if="status === 'ditutup'" class="notice"><span><b>Ditutup</b> oleh {{ who(pr.closed_by) }} pada {{ tanggal(String(pr.closed_date)) }}. Alasan: {{ pr.alasan_close }}</span></p>

        <form v-if="deciding" class="stack sd" @submit.prevent="save">
            <section class="panel">
                <h2 class="sd-h">Informasi PR</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">Department <i>*</i></span><div class="static up">{{ pr.departemen }}</div></div>
                    <div class="sd-row"><span class="sd-l">Project Name</span><div class="static">{{ pr.project_name }}</div></div>
                    <div class="sd-row"><span class="sd-l">No. Pengajuan</span><div class="static code">{{ pr.no_pengajuan }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tingkat PR</span><div class="static"><span class="badge" :class="pr.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ pr.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></div></div>
                    <div class="sd-row"><span class="sd-l">Nama Pembuat PR</span><div class="static">{{ who(pr.created_by) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tgl Dibuat PR</span><div class="static">{{ tanggal(String(pr.created_date)) }}</div></div>
                    <div class="sd-row sd-full"><span class="sd-l">Dokumen Terlampir</span>
                        <ul v-if="lampiran.length" class="prd-files" aria-label="Lampiran"><li v-for="l in lampiran" :key="l.id"><FileLink :href="`/documents/pr_departemen/${l.id}`" :name="l.nama_file" /></li></ul>
                        <span v-else class="muted">Tidak ada lampiran.</span></div>
                </div>
            </section>

            <section class="panel">
                <h2 class="sd-h">Status Approval</h2>
                <div class="sd-stage">
                    <div class="sd-box">
                        <div class="sd-box-t">Finance</div>
                        <span class="sd-pill" :class="stageStatus(pr.app_finance_by, pr.tolak_finance_by)">{{ stageLabel[stageStatus(pr.app_finance_by, pr.tolak_finance_by)] }}</span>
                        <p v-if="pr.app_finance_by || kenaTolak(pr.tolak_finance_by)" class="muted sd-by">{{ who(pr.app_finance_by || pr.tolak_finance_by) }} · {{ tanggal(String(pr.app_finance_by ? pr.app_finance_date : pr.tolak_finance_date)) }}</p>
                        <input v-if="tahap === 'finance'" v-model="form.catatan" type="text" maxlength="2000" placeholder="Keterangan..." aria-label="Keterangan Finance" />
                        <p v-else-if="pr.catatan_finance" class="muted sd-by">{{ pr.catatan_finance }}</p>
                    </div>
                    <div class="sd-box">
                        <div class="sd-box-t">Management</div>
                        <span class="sd-pill" :class="stageStatus(pr.app_management_by, pr.tolak_management_by)">{{ stageLabel[stageStatus(pr.app_management_by, pr.tolak_management_by)] }}</span>
                        <p v-if="pr.app_management_by || kenaTolak(pr.tolak_management_by)" class="muted sd-by">{{ who(pr.app_management_by || pr.tolak_management_by) }} · {{ tanggal(String(pr.app_management_by ? pr.app_management_date : pr.tolak_management_date)) }}</p>
                        <input v-if="tahap === 'management'" v-model="form.catatan" type="text" maxlength="2000" placeholder="Keterangan..." aria-label="Keterangan Management" />
                        <p v-else-if="pr.catatan_management" class="muted sd-by">{{ pr.catatan_management }}</p>
                    </div>
                </div>
                <div class="sd-grid sd-approve">
                    <div class="sd-row">
                        <label class="sd-l" for="sd-putusan">Approve <i>*</i></label>
                        <select id="sd-putusan" v-model="putusan"><option value="">Select Approve</option><option value="setuju">Approve</option><option value="tolak">Reject</option></select>
                    </div>
                    <div v-if="putusan === 'tolak'" class="sd-row sd-reason">
                        <label class="sd-l" for="sd-alasan">Reason <i>*</i></label>
                        <textarea id="sd-alasan" v-model="form.alasan" rows="2" maxlength="2000" placeholder="Reason" />
                    </div>
                </div>
                <p v-if="putusanError" class="error" role="alert">{{ putusanError }}</p>
            </section>

            <section class="panel">
                <h2 class="sd-h">Detail Barang / Jasa</h2>
                <div class="sd-wrap"><table class="sd-table">
                    <thead><tr><th>#</th><th>Nama Barang/Jasa</th><th>Spec/ Requirement</th><th>Qty</th><th>Satuan</th><th>COA</th><th>Est Harga</th><th>Est Total Harga</th><th>Tanggal Dibutuhkan</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in items" :key="i.id">
                            <td class="c">{{ n + 1 }}</td>
                            <td class="up">{{ i.nm_barang }}</td>
                            <td class="up">{{ i.spec || '—' }}</td>
                            <td class="r">{{ Number(form.items[n].qty).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }}</td>
                            <td class="up">{{ i.satuan || '—' }}</td>
                            <td>{{ i.coa }}</td>
                            <td class="r">{{ money(num(form.items[n].harga)) }}</td>
                            <td class="r total"><b>{{ money(revInput(n)) }}</b></td>
                            <td class="nw">{{ tanggal(i.tanggal) }}</td>
                            <td class="up">{{ i.keterangan || '—' }}</td>
                        </tr>
                    </tbody>
                </table></div>
                <p class="sd-total">Total PR Keseluruhan: <b>{{ money(revisedTotal) }}</b></p>
            </section>

            <section class="panel">
                <h2 class="sd-h">Informasi Bank</h2>
                <div v-if="pr.bank_name || pr.bank_account_no || pr.bank_account_name" class="sd-bank">
                    <div class="sd-row"><span class="sd-l">Bank <i>*</i></span><div class="static">{{ pr.bank_name || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">No Rekening <i>*</i></span><div class="static">{{ pr.bank_account_no || '—' }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nama Rekening <i>*</i></span><div class="static">{{ pr.bank_account_name || '—' }}</div></div>
                </div>
                <p v-else class="muted">Tidak diisi.</p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary primary" :disabled="confirming || form.processing">Save</button>
                    <Link class="btn btn-outline" :href="appUrl(`/pr-departemen/approval/${tahap}`)">Back</Link>
                </div>
            </section>

            <section class="panel">
                <h2 class="sd-h">Lampiran Dokumen PR ({{ lampiran.length }} File)</h2>
                <p v-if="!lampiran.length" class="muted">Tidak ada lampiran.</p>
                <div v-for="l in lampiran" :key="l.id" class="sd-file">
                    <div class="sd-file-h"><b class="code">{{ l.nama_file }}</b><a class="btn btn-outline sm" :href="appUrl(`/documents/pr_departemen/${l.id}`)">Buka / Download</a></div>
                    <img v-if="isImage(l.nama_file)" :src="appUrl(`/documents/pr_departemen/${l.id}?preview=1`)" :alt="l.nama_file" loading="lazy" />
                    <iframe v-else-if="canPreview(l.nama_file)" :src="appUrl(`/documents/pr_departemen/${l.id}?preview=1`)" :title="l.nama_file" loading="lazy" />
                    <p v-else class="muted">Pratinjau tidak tersedia untuk tipe file ini. Gunakan Buka / Download.</p>
                </div>
            </section>
        </form>

        <div v-else class="stack prd-show">
            <section class="panel">
                <h2><span class="section-number">1</span> Data PR</h2>
                <div class="prd-grid3">
                    <div><span class="field-label">No. Pengajuan</span><div class="static code">{{ pr.no_pengajuan }}</div></div>
                    <div><span class="field-label">No. PR</span><div class="static">{{ pr.no_pr || 'Belum terbit' }}</div></div>
                    <div><span class="field-label">Tanggal</span><div class="static">{{ tanggal(String(pr.created_date)) }}</div></div>
                    <div><span class="field-label">Tingkat PR</span><div class="static"><span class="badge" :class="pr.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ pr.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></div></div>
                    <div><span class="field-label">Departemen</span><div class="static">{{ (pr.departemen || '').toUpperCase() }}</div></div>
                    <div><span class="field-label">Dibuat oleh</span><div class="static">{{ who(pr.created_by) }}</div></div>
                    <div class="span2"><span class="field-label">Keterangan PR</span><div class="static">{{ pr.project_name }}</div></div>
                    <div><span class="field-label">Status</span><div class="static"><span class="badge" :class="statusClass(status)">{{ statusLabel }}</span></div></div>
                    <div class="span3 prd-progress"><span class="field-label">Progress PR</span><PrProgress :progress="progress" /></div>
                </div>
            </section>

            <section class="panel">
                <div class="prd-h"><h2><span class="section-number">2</span> Barang/Jasa</h2></div>
                <div class="prd-wrap"><table class="prd-items" :class="{ rev: showRevision }">
                    <colgroup><col class="c-no" /><col class="c-nama" /><col class="c-qty" /><col class="c-coa" /><col class="c-price" /><col class="c-total" /><col class="c-ket" />
                        <template v-if="showRevision"><col class="c-rqty" /><col class="c-rprice" /><col class="c-rtotal" /></template></colgroup>
                    <thead><tr><th class="num">No.</th><th>Nama Barang/Jasa &amp; Spec</th><th class="money">Qty</th><th>COA</th><th class="money">Est Harga</th><th class="money">Est Total</th><th>Dibutuhkan &amp; Keterangan</th>
                        <template v-if="showRevision"><th class="money rv">Qty Revisi</th><th class="money rv">Harga Revisi</th><th class="money rv">Total Revisi</th></template></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in items" :key="i.id">
                            <td class="num">{{ n + 1 }}</td>
                            <td><b class="up">{{ i.nm_barang }}</b><small v-if="i.spec" class="sub up">{{ i.spec }}</small></td>
                            <td class="money">{{ Number(i.qty).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }} <small class="up">{{ i.satuan }}</small></td>
                            <td>{{ i.coa }}</td>
                            <td class="money">{{ money(i.harga) }}</td><td class="money total"><b>{{ money(Math.round(Number(i.qty) * Number(i.harga))) }}</b></td>
                            <td>{{ tanggal(i.tanggal) }}<small v-if="i.keterangan" class="sub up">{{ i.keterangan }}</small></td>
                            <template v-if="deciding">
                                <td class="rv"><input v-model="form.items[n].qty" class="money" type="number" min="0" step="0.01" :aria-label="`Qty revisi item ${n + 1}`" /></td>
                                <td class="rv"><MoneyInput v-model="form.items[n].harga" :aria-label="`Harga revisi item ${n + 1}`" /></td>
                                <td class="money total rv"><b>{{ money(revInput(n)) }}</b></td>
                            </template>
                            <template v-else-if="hasRevision">
                                <td class="money rv">{{ i.qty_rev === null ? '—' : Number(i.qty_rev).toLocaleString('id-ID', { maximumFractionDigits: 2 }) }}</td>
                                <td class="money rv">{{ i.harga_rev === null ? '—' : money(i.harga_rev) }}</td>
                                <td class="money total rv"><b>{{ i.qty_rev === null && i.harga_rev === null ? '—' : money(revLine(i)) }}</b></td>
                            </template>
                        </tr>
                    </tbody>
                    <tfoot><tr><td colspan="5" class="money">Total Estimasi</td><td class="money total"><b>{{ money(originalTotal) }}</b></td><td />
                        <template v-if="showRevision"><td colspan="2" class="money rv">Total Revisi</td><td class="money total rv"><b>{{ money(deciding ? revisedTotal : Math.round(Number(pr.harga_rev))) }}</b></td></template></tr></tfoot>
                </table></div>
            </section>

            <section class="panel">
                <h2><span class="section-number">3</span> Rekening &amp; Lampiran</h2>
                <div class="prd-account-grid">
                    <div class="prd-account">
                        <p class="hint">Rekening tujuan pembayaran.</p>
                        <template v-if="pr.bank_name || pr.bank_account_no || pr.bank_account_name">
                            <div><span class="field-label">Nama Bank</span><div class="static">{{ pr.bank_name || '—' }}</div></div>
                            <div><span class="field-label">No. Rekening</span><div class="static">{{ pr.bank_account_no || '—' }}</div></div>
                            <div><span class="field-label">Atas Nama</span><div class="static">{{ pr.bank_account_name || '—' }}</div></div>
                        </template>
                        <p v-else class="muted">Tidak diisi.</p>
                    </div>
                    <div>
                        <span class="field-label">Lampiran</span>
                        <ul v-if="lampiran.length" class="prd-files" aria-label="Lampiran"><li v-for="l in lampiran" :key="l.id"><FileLink :href="`/documents/pr_departemen/${l.id}`" :name="l.nama_file" /></li></ul>
                        <p v-else class="muted">Tidak ada lampiran.</p>
                    </div>
                </div>
            </section>

            <section class="panel">
                <h2><span class="section-number">4</span> Status Approval</h2>
                <div class="prd-appr">
                    <div class="prd-appr-box" :class="{ now: tahap === 'finance' }">
                        <b>Finance</b>
                        <p v-if="pr.tolak_finance_by" class="bad">Ditolak oleh {{ who(pr.tolak_finance_by) }} · {{ tanggal(String(pr.tolak_finance_date)) }}<br><span v-if="pr.alasan_tolak_finance">Alasan: {{ pr.alasan_tolak_finance }}</span></p>
                        <p v-else-if="pr.app_finance_by" class="ok">Disetujui oleh {{ who(pr.app_finance_by) }} · {{ tanggal(String(pr.app_finance_date)) }}</p>
                        <p v-else class="muted">Menunggu</p>
                        <p v-if="pr.catatan_finance" class="muted">Catatan: {{ pr.catatan_finance }}</p>
                    </div>
                    <div class="prd-appr-box" :class="{ now: tahap === 'management' }">
                        <b>Management</b>
                        <p v-if="pr.tolak_management_by" class="bad">Ditolak oleh {{ who(pr.tolak_management_by) }} · {{ tanggal(String(pr.tolak_management_date)) }}<br><span v-if="pr.alasan_tolak_management">Alasan: {{ pr.alasan_tolak_management }}</span></p>
                        <p v-else-if="pr.app_management_by" class="ok">Disetujui oleh {{ who(pr.app_management_by) }} · {{ tanggal(String(pr.app_management_date)) }}</p>
                        <p v-else class="muted">Menunggu</p>
                        <p v-if="pr.catatan_management" class="muted">Catatan: {{ pr.catatan_management }}</p>
                    </div>
                </div>
            </section>

        </div>
        <PrCloseDialog v-if="closing" :id="pr.id" :label="label" @cancel="closing = false" />
    </AppLayout>
</template>

<style scoped>
.prd-show { gap: 14px; margin-top: 14px; }
.prd-show > .panel { margin-top: 0; }
.prd-show > .panel > h2, .prd-h h2 { display: flex; align-items: center; margin: 0 0 14px; padding: 0; border: 0; font-size: 15px; color: var(--navy); }
.prd-h { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
.prd-h h2 { margin: 0; }
.field-label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 600; }
.prd-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: start; }
.prd-grid3 .span2 { grid-column: span 2; }
.prd-grid3 .span3 { grid-column: 1 / -1; }
.prd-grid3 .static { margin-top: 0; overflow-wrap: anywhere; }
.prd-progress { padding-top: 4px; border-top: 1px solid var(--line); }
.hint { display: block; margin: 4px 0 0; font-size: 12px; color: var(--ink-70); }
.hint.top { margin: 0 0 12px; }
/* Tabel item muat satu halaman tanpa gulir ke samping: kolom berpersentase, nama+spec, qty+satuan, dan tanggal+keterangan ditumpuk dalam satu sel, teks panjang turun baris. */
.prd-wrap { width: 100%; overflow-x: visible; }
.prd-items { table-layout: fixed; width: 100%; border-collapse: collapse; }
.prd-items th, .prd-items td { padding: 8px 6px; vertical-align: middle; text-align: left; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.prd-items th { white-space: normal; line-height: 1.25; }
.prd-items .money { text-align: right; font-variant-numeric: tabular-nums; }
.prd-items .up { text-transform: uppercase; }
.prd-items .sub { display: block; margin-top: 2px; color: var(--ink-70); font-size: 12px; font-weight: 400; }
.prd-items td input, .prd-items td :deep(.money-input), .prd-items td :deep(input) { width: 100%; min-width: 0; margin-top: 0; padding-left: 8px; padding-right: 8px; }
.prd-items .c-no { width: 4%; } .prd-items .c-nama { width: 26%; } .prd-items .c-qty { width: 9%; } .prd-items .c-coa { width: 22%; }
.prd-items .c-price { width: 12%; } .prd-items .c-total { width: 12%; } .prd-items .c-ket { width: 15%; }
.prd-items.rev .c-no { width: 3%; } .prd-items.rev .c-nama { width: 17%; } .prd-items.rev .c-qty { width: 7%; } .prd-items.rev .c-coa { width: 14%; }
.prd-items.rev .c-price { width: 9%; } .prd-items.rev .c-total { width: 9%; } .prd-items.rev .c-ket { width: 12%; }
.prd-items.rev .c-rqty { width: 8%; } .prd-items.rev .c-rprice { width: 12%; } .prd-items.rev .c-rtotal { width: 9%; }
.prd-items td.num { color: var(--ink-50); text-align: center; }
.prd-items td.total { white-space: nowrap; }
.prd-items .rv { background: var(--navy-50); }
.prd-items tfoot td { border-top: 2px solid var(--line); background: var(--navy-50); font-weight: 600; }
@media (max-width: 900px) {
    .prd-items, .prd-items thead, .prd-items tbody, .prd-items tfoot, .prd-items tr, .prd-items td { display: block; width: 100%; }
    .prd-items colgroup, .prd-items thead { display: none; }
    .prd-items tr { padding: 8px 0; border-bottom: 2px solid var(--line); }
    .prd-items td { border: 0; padding: 3px 6px; text-align: left !important; }
}
.prd-account-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; align-items: start; }
.prd-account { display: grid; gap: 12px; }
.prd-account .hint { margin: 0; }
.prd-files { list-style: none; margin: 0; padding: 0; }
/* Tampilan approval ala Sendigs: judul seksi biru berunderline, baris label-kiri/isi-kanan, tabel header biru, pratinjau lampiran. */
.sd { gap: 14px; margin-top: 14px; }
.sd > .panel { margin-top: 0; }
.sd-h { margin: 0 0 14px; padding: 0 0 8px; font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); border-bottom: 2px solid var(--navy); }
.sd-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 40px; }
.sd-row { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 12px; align-items: center; }
.sd-row.sd-full { grid-column: 1 / -1; align-items: start; }
.sd-l { font-size: 13px; font-weight: 700; }
.sd-l i { color: #C0392B; font-style: normal; }
.sd .static { margin: 0; }
.sd-stage { display: grid; gap: 12px; }
.sd-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 6px; background: #F6F8FB; display: grid; gap: 8px; justify-items: start; }
.sd-box-t { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-70); }
.sd-box input { width: 100%; margin: 0; }
.sd-by { margin: 0; font-size: 12px; }
.sd-pill { padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; color: white; }
.sd-pill.waiting { background: #E8A317; } .sd-pill.approved { background: #1E8449; } .sd-pill.rejected { background: #C0392B; }
.sd-approve { margin-top: 16px; align-items: start; }
.sd-approve select, .sd-approve textarea { margin: 0; width: 100%; }
.sd-approve .sd-row:first-child { grid-template-columns: 170px minmax(0, 260px); }
.sd-reason { align-items: start; }
.sd-wrap { overflow-x: auto; }
.sd-table { width: 100%; min-width: 1080px; border-collapse: collapse; }
.sd-table th { padding: 9px 8px; background: var(--navy); color: white; font-size: 12px; text-align: center; border: 1px solid rgba(255, 255, 255, .25); }
.sd-table td { padding: 8px; vertical-align: top; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.sd-table td.c { text-align: center; } .sd-table td.r { text-align: right; } .sd-table td.nw { white-space: nowrap; }
.sd-table td.total { white-space: nowrap; background: #F6F8FB; }
.sd-table .up { text-transform: uppercase; }
.sd-total { margin: 14px 0 0; text-align: right; font-size: 16px; }
.sd-total b { color: var(--navy); }
.sd-bank { display: grid; gap: 12px; max-width: 720px; }
.sd-file { margin-top: 12px; border: 1px solid var(--line); border-radius: 6px; overflow: hidden; max-width: 820px; }
.sd-file-h { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 12px; background: #F6F8FB; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.sd-file img { display: block; max-width: 100%; margin: 0 auto; }
.sd-file iframe { display: block; width: 100%; height: 560px; border: 0; }
.sd-file p { margin: 12px; }
@media (max-width: 860px) { .sd-grid { grid-template-columns: 1fr; } .sd-row, .sd-approve { grid-template-columns: 1fr; gap: 4px; } }
.prd-files li { padding: 6px 0; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.prd-appr { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
.prd-appr-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 8px; }
.prd-appr-box.now { border-color: var(--navy); background: var(--navy-50); }
.prd-appr-box p { margin: 6px 0 0; }
.prd-appr-box .ok { color: #17623A; }
.prd-appr-box .bad { color: #9C2636; }
.prd-grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
.prd-grid2 label { display: grid; gap: 4px; font-size: 13px; font-weight: 600; }
.prd-grid2 textarea { margin: 0; }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
@media (max-width: 860px) { .prd-grid3, .prd-account-grid { grid-template-columns: 1fr; } .prd-grid3 .span2, .prd-grid3 .span3 { grid-column: auto; } }
</style>
