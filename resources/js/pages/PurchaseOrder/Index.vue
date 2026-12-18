<script setup lang="ts">
// Purchase Order (RE purchase_order index): daftar PO yang belum closed, Create PO, View, Print, Edit (revisi), dan Close PO.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { badgeClass, money, type ListRow } from '../../types/purchaseOrder';

defineProps<{ canAdd: boolean; canEdit: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const columns = ['#', 'No PO', 'No PR', 'No Incoming', 'Tanggal PO', 'Progress PO', 'PO', 'Harga PO', 'Revisi', 'Keterangan', 'Reject Reason', 'Dibuat Oleh', 'Dibuat Tgl', 'Action']
    .map((t, i) => ({ title: t, orderable: [1, 4].includes(i), className: i === 7 ? 'dt-right' : undefined }));
const closing = ref<ListRow | null>(null);
const form = reactive({ alasan: '', penerimaan: '' });
const error = ref('');

function openClose(row: ListRow) { closing.value = row; form.alasan = ''; form.penerimaan = ''; error.value = ''; }
function submitClose() {
    const row = closing.value;
    if (!row) return;
    if (!form.alasan.trim()) return void (error.value = 'Closing PO Reason harus diisi.');
    if (row.jenis_kode !== 'stok' && !form.penerimaan) return void (error.value = 'Pilih apakah barang sudah diterima atau sisa dibatalkan.');
    error.value = '';
    confirmation.visit('post', `/purchase-order/${row.id}/close`, { alasan: form.alasan, penerimaan: form.penerimaan },
        { title: `Close ${row.no_surat}?`, text: 'PO yang sudah di-close tidak dapat diubah lagi.', confirmLabel: 'Ya, close', danger: true }, { preserveScroll: true, onSuccess: () => { closing.value = null; } });
}
</script>

<template>
    <Head title="Purchase Order" /><AppLayout title="Purchase Order" full-width>
        <PageHead title="Purchase Order">
            <Link v-if="canAdd" class="btn btn-accent" :href="appUrl('/purchase-order/pilih-pr')">+ Create PO</Link>
        </PageHead>
        <div class="batch-card">
            <div class="po-bar"><label class="po-search"><span class="sr-only">Cari</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PO, supplier, no PR…" aria-label="Cari purchase order" /></label></div>
            <ServerTable url="/purchase-order/data" label="Purchase order" :keyword="keyword" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.no_surat }}</b><small class="po-sub">{{ row.supplier }}</small></template>
                <template #cell-2="{ row }">{{ row.no_pr || '—' }}<small class="po-sub">{{ row.jenis }}</small></template>
                <template #cell-3="{ row }">{{ row.no_incoming || '—' }}</template>
                <template #cell-4="{ row }">{{ dmy(row.tanggal) }}</template>
                <template #cell-5="{ row }"><span class="po-st" :class="badgeClass(row.progress)">{{ row.progress }}</span></template>
                <template #cell-6="{ row }"><span class="po-st" :class="badgeClass(row.penerimaan)">{{ row.penerimaan }}</span></template>
                <template #cell-7="{ row }">{{ row.mata_uang }} {{ money(row.total) }}</template>
                <template #cell-8="{ row }">{{ row.revisi }}</template>
                <template #cell-9="{ row }">{{ row.keterangan || '—' }}</template>
                <template #cell-10="{ row }">{{ row.alasan_tolak || '—' }}</template>
                <template #cell-11="{ row }">{{ row.oleh || '—' }}</template>
                <template #cell-12="{ row }">{{ row.created_date ? dmy(row.created_date, true) : '—' }}</template>
                <template #cell-13="{ row }"><div class="po-actions">
                    <Link class="po-ic" :href="appUrl(`/purchase-order/${row.id}`)" title="View" :aria-label="`View ${row.no_surat}`">View</Link>
                    <a class="po-ic" :href="appUrl(`/purchase-order/${row.id}/print`)" target="_blank" rel="noopener" title="Print" :aria-label="`Print ${row.no_surat}`">Print</a>
                    <Link v-if="canEdit && row.dapat_diubah" class="po-ic" :href="appUrl(`/purchase-order/${row.id}/edit`)" :aria-label="`Edit ${row.no_surat}`">Edit</Link>
                    <button v-if="canEdit" type="button" class="po-ic danger" :aria-label="`Close ${row.no_surat}`" @click="openClose(row as unknown as ListRow)">Close</button>
                </div></template>
            </ServerTable>
        </div>

        <ConfirmDialog v-if="closing" title="Closing PO" :busy="confirming" @cancel="closing = null">
            <label class="po-f"><span>No. PO</span><input :value="closing.no_surat" disabled aria-label="No. PO" /></label>
            <label class="po-f"><span>Closing PO Reason <b class="req">*</b></span><textarea v-model="form.alasan" rows="3" maxlength="500" aria-label="Closing PO Reason" /></label>
            <fieldset v-if="closing.jenis_kode !== 'stok'" class="po-fs">
                <legend>Barang dari PO ini</legend>
                <label><input v-model="form.penerimaan" type="radio" name="penerimaan" value="diterima" /> Barang sudah diterima (qty PR tetap terpakai)</label>
                <label><input v-model="form.penerimaan" type="radio" name="penerimaan" value="batal" /> Batalkan sisa (qty PR bisa di-PO lagi)</label>
            </fieldset>
            <p v-else class="po-hint">Qty yang belum diterima akan dilepas dan PR bisa di-PO lagi.</p>
            <p v-if="error" class="field-error" role="alert">{{ error }}</p>
            <template #footer>
                <div class="form-actions dialog-foot">
                    <button type="button" @click="closing = null">Cancel</button>
                    <button type="button" class="primary danger" :disabled="confirming" @click="submitClose">{{ confirming ? 'Memproses…' : 'Close It!' }}</button>
                </div>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.po-bar { display: flex; justify-content: flex-end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.po-search input { width: 320px; max-width: 100%; margin: 0; }
.po-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.po-st { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 12px; white-space: nowrap; background: #fff3cd; color: #7a5b00; }
.po-st.ok { background: #dff3e4; color: #1b5e20; } .po-st.bad { background: #fbe3e6; color: #9C2636; } .po-st.off { background: #e8ebf1; color: var(--ink-70); }
.po-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.po-ic { box-sizing: border-box; display: inline-grid; place-items: center; min-height: 30px; margin: 0; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; }
.po-ic:hover, .po-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); } .po-ic.danger { color: #9C2636; }
.po-f { display: grid; gap: 4px; margin-bottom: 10px; font-weight: 600; } .po-f input[readonly] { background: #F1F3F6; } .req { color: #9C2636; }
.po-fs { border: 1px solid var(--line); border-radius: 8px; display: grid; gap: 6px; padding: 10px 12px; } .po-fs input { width: auto; min-height: 0; margin: 0 6px 0 0; }
.po-hint { color: var(--ink-70); font-size: 13px; }
</style>
