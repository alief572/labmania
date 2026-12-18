<script setup lang="ts">
// Detail PR Stok dan halaman Approval Management (PRS-FR-09 – PRS-FR-11). Saat approver memeriksa: dropdown Approve/Reject (+ Reason) dan kolom Setujui per barang.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import PrProgress from '../../components/PrProgress.vue';
import PrCloseDialog from '../../components/PrCloseDialog.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { statusClass, tanggal, type PrProgressData } from '../../types/prDepartemen';
type Item = { id: number; id_barang: number; qty: string; qty_pack: string; harga: string; kebutuhan: string; stok: string; status_app: 'N' | 'Y' | 'D'; note: string | null; id_stock: string | null; stock_name: string; spec: string | null; satuan: string | null; packing: string | null };
type Pr = Record<string, string | number | null> & { id: number; no_pr: string; no_pengajuan: string; tingkat_pr: 'normal' | 'urgent'; kategori: string };
const props = defineProps<{ pr: Pr; items: Item[]; status: string; statusLabel: string; progress: PrProgressData; people: Record<string, string>; can: { edit: boolean; close: boolean; decide: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const deciding = computed(() => props.can.decide);
const closing = ref(false);
const putusan = ref<'' | 'setuju' | 'tolak'>('');
const err = ref('');
const form = useForm({ setuju: props.items.map(i => i.id_barang), catatan: '', alasan: '' });
const who = (id: string | number | null) => (id ? props.people[String(id)] ?? `User #${id}` : '—');
const num = (v: string | number) => Number(String(v).replace(/,/g, '')) || 0;
const fmt = (v: string | number) => num(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const lineTotal = (i: Item) => Math.round(num(i.qty) * num(i.harga) * 100) / 100;
const total = computed(() => props.items.reduce((s, i) => s + lineTotal(i), 0));
const toggle = (id: number) => { form.setuju = form.setuju.includes(id) ? form.setuju.filter(x => x !== id) : [...form.setuju, id]; };
const badge = { N: ['Waiting', 'st-menunggu'], Y: ['Approved', 'st-disetujui'], D: ['Rejected', 'st-ditolak'] } as const;

function save() {
    err.value = '';
    if (!putusan.value) { err.value = 'Pilih Approve atau Reject terlebih dahulu.'; return; }
    if (putusan.value === 'tolak' && !form.alasan.trim()) { err.value = 'Reason wajib diisi saat Reject.'; return; }
    if (putusan.value === 'setuju' && !form.setuju.length) { err.value = 'Pilih minimal 1 barang yang disetujui, atau gunakan Reject.'; return; }
    const ok = putusan.value === 'setuju';
    if (!ok) form.setuju = [];
    return confirmation.form(form, 'post', `/pr-stok/${props.pr.id}/${putusan.value}`, { title: `${ok ? 'Setujui' : 'Tolak'} PR Stok ${props.pr.no_pr}?`,
        text: ok ? 'Barang yang tidak dicentang berstatus Rejected. PR lanjut ke tahap Metode Pembelian.' : 'PR ditolak. Pembuat dapat mengedit dan mengajukan ulang.', confirmLabel: ok ? 'Setujui' : 'Tolak', danger: !ok });
}
</script>

<template>
    <Head :title="`PR Stok ${pr.no_pr}`" /><AppLayout title="PR Stok" full-width>
        <PageHead :title="deciding ? 'Approve PR Stok Management' : `PR Stok ${pr.no_pr}`" :description="`${pr.no_pr} · ${pr.kategori}`">
            <Link class="btn btn-ghost" :href="appUrl(deciding ? '/pr-stok/approval' : '/pr-stok')">← {{ deciding ? 'Kembali' : 'Daftar' }}</Link>
            <template v-if="!deciding">
                <a class="btn btn-outline" :href="appUrl(`/pr-stok/${pr.id}/print`)" target="_blank" rel="noopener">Cetak</a>
                <Link v-if="can.edit" class="btn btn-outline" :href="appUrl(`/pr-stok/${pr.id}/edit`)">Edit</Link>
                <button v-if="can.close" type="button" class="btn btn-outline danger" @click="closing = true">Close PR</button>
            </template>
        </PageHead>
        <p v-if="status === 'ditutup'" class="notice"><span><b>Ditutup</b> oleh {{ who(pr.closed_by) }} pada {{ tanggal(String(pr.closed_date)) }}. Alasan: {{ pr.alasan_close }}</span></p>
        <form class="stack sd" @submit.prevent="save">
            <section class="panel">
                <h2 class="sd-h">Informasi PR</h2>
                <div class="sd-grid">
                    <div class="sd-row"><span class="sd-l">No. PR</span><div class="static code">{{ pr.no_pr }}</div></div>
                    <div class="sd-row"><span class="sd-l">No. Pengajuan</span><div class="static code">{{ pr.no_pengajuan }}</div></div>
                    <div class="sd-row"><span class="sd-l">Category</span><div class="static">{{ (pr.kategori || '').toUpperCase() }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tingkat PR</span><div class="static"><span class="badge" :class="pr.tingkat_pr === 'urgent' ? 'st-ditolak' : 'st-final'">{{ pr.tingkat_pr === 'urgent' ? 'Urgent' : 'Normal' }}</span></div></div>
                    <div class="sd-row"><span class="sd-l">Nama Pembuat PR</span><div class="static">{{ who(pr.created_by) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tgl Dibuat PR</span><div class="static">{{ tanggal(String(pr.tgl_pr)) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Tgl Dibutuhkan</span><div class="static">{{ tanggal(String(pr.tgl_dibutuhkan)) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Revisi</span><div class="static">{{ pr.no_rev }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nilai Budget</span><div class="static">{{ money(num(pr.nilai_budget as string)) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Nilai Pengajuan</span><div class="static">{{ money(num(pr.nilai_pengajuan as string)) }}</div></div>
                    <div class="sd-row"><span class="sd-l">Status</span><div class="static"><span class="badge" :class="statusClass(status)">{{ statusLabel }}</span></div></div>
                    <div class="sd-row sd-full"><span class="sd-l">Progress PR</span><PrProgress :progress="progress" /></div>
                </div>
            </section>
            <section class="panel">
                <h2 class="sd-h">Status Approval</h2>
                <div class="sd-box">
                    <div class="sd-box-t">Management</div>
                    <p v-if="pr.tolak_by" class="bad">Ditolak oleh {{ who(pr.tolak_by) }} · {{ tanggal(String(pr.tolak_date)) }}<br><span v-if="pr.alasan_tolak">Alasan: {{ pr.alasan_tolak }}</span></p>
                    <p v-else-if="pr.app_by" class="ok">Disetujui oleh {{ who(pr.app_by) }} · {{ tanggal(String(pr.app_date)) }}</p>
                    <span v-else class="sd-pill">Waiting</span>
                    <p v-if="pr.catatan_app" class="muted">Catatan: {{ pr.catatan_app }}</p>
                    <input v-if="deciding" v-model="form.catatan" type="text" maxlength="2000" placeholder="Keterangan..." aria-label="Keterangan Management" />
                </div>
                <div v-if="deciding" class="sd-grid sd-approve">
                    <div class="sd-row"><label class="sd-l" for="ps-putusan">Approve <i>*</i></label>
                        <select id="ps-putusan" v-model="putusan"><option value="">Select Approve</option><option value="setuju">Approve</option><option value="tolak">Reject</option></select></div>
                    <div v-if="putusan === 'tolak'" class="sd-row"><label class="sd-l" for="ps-alasan">Reason <i>*</i></label><textarea id="ps-alasan" v-model="form.alasan" rows="2" maxlength="2000" placeholder="Reason" /></div>
                </div>
                <p v-if="err" class="error" role="alert">{{ err }}</p>
            </section>
            <section class="panel">
                <h2 class="sd-h">Detail Barang / Jasa</h2>
                <p v-if="deciding && putusan === 'setuju'" class="hint">Centang barang yang disetujui. Barang yang tidak dicentang berstatus Rejected.</p>
                <div class="sd-wrap"><table class="sd-table">
                    <thead><tr><th v-if="deciding && putusan === 'setuju'">Setujui</th><th>#</th><th>Nama Barang</th><th>Spec</th><th>Kebutuhan</th><th>Stock</th><th>Qty Pack</th><th>Qty</th><th>Est Harga</th><th>Est Total Harga</th><th>Keterangan</th><th>Status</th></tr></thead>
                    <tbody><tr v-for="(i, n) in items" :key="i.id">
                        <td v-if="deciding && putusan === 'setuju'" class="c"><input type="checkbox" :checked="form.setuju.includes(i.id_barang)" :aria-label="`Setujui ${i.stock_name}`" @change="toggle(i.id_barang)" /></td>
                        <td class="c">{{ n + 1 }}</td><td class="up"><b>{{ i.stock_name }}</b><small v-if="i.id_stock" class="sub">{{ i.id_stock }}</small></td><td class="up">{{ i.spec || '—' }}</td>
                        <td class="r">{{ fmt(i.kebutuhan) }}</td><td class="r">{{ fmt(i.stok) }}</td>
                        <td class="r">{{ fmt(i.qty_pack) }} {{ (i.packing || '').toUpperCase() }}</td><td class="r">{{ fmt(i.qty) }} {{ (i.satuan || '').toUpperCase() }}</td>
                        <td class="r">{{ money(num(i.harga)) }}</td><td class="r total"><b>{{ money(lineTotal(i)) }}</b></td><td class="up">{{ i.note || '—' }}</td>
                        <td><span class="badge" :class="badge[i.status_app][1]">{{ badge[i.status_app][0] }}</span></td>
                    </tr></tbody>
                </table></div>
                <p class="sd-total">Total PR Keseluruhan: <b>{{ money(total) }}</b></p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div v-if="deciding" class="form-actions"><button type="submit" class="btn btn-primary primary" :disabled="confirming || form.processing">Save</button><Link class="btn btn-outline" :href="appUrl('/pr-stok/approval')">Back</Link></div>
            </section>
        </form>
        <PrCloseDialog v-if="closing" :id="pr.id" :label="pr.no_pr" base="/pr-stok" @cancel="closing = false" />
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
.sd-l i { color: #C0392B; font-style: normal; }
.sd .static { margin: 0; }
.sd-box { padding: 12px 14px; border: 1px solid var(--line); border-radius: 6px; background: #F6F8FB; display: grid; gap: 8px; justify-items: start; }
.sd-box-t { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-70); }
.sd-box input { width: 100%; margin: 0; }
.sd-box p { margin: 0; }
.sd-box .ok { color: #17623A; } .sd-box .bad { color: #9C2636; }
.sd-pill { padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; background: #E8A317; }
.sd-approve { margin-top: 16px; align-items: start; }
.sd-approve select, .sd-approve textarea { margin: 0; width: 100%; }
.hint { margin: 0 0 10px; font-size: 12px; color: var(--ink-70); }
.sd-wrap { overflow-x: auto; }
.sd-table { width: 100%; min-width: 1100px; border-collapse: collapse; }
.sd-table th { padding: 9px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: center; border: 1px solid rgba(255, 255, 255, .25); }
.sd-table td { padding: 8px; vertical-align: top; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.sd-table td.c { text-align: center; } .sd-table td.r { text-align: right; } .sd-table td.total { white-space: nowrap; background: #F6F8FB; }
.sd-table .up { text-transform: uppercase; }
.sd-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; }
.sd-total { margin: 14px 0 0; text-align: right; font-size: 16px; }
.sd-total b { color: var(--navy); }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
@media (max-width: 860px) { .sd-grid { grid-template-columns: 1fr; } .sd-row { grid-template-columns: 1fr; gap: 4px; } }
</style>
