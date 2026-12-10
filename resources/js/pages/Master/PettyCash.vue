<script setup lang="ts">
// Master Petty Cash (PCM-FR-01 – PCM-FR-09): daftar server-side, modal tambah/ubah/lihat dengan baris detail COA biaya + nominal, total budget dihitung ulang server.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import MoneyInput from '../../components/MoneyInput.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FormField from '../../components/FormField.vue';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Row = { id: number; nama: string; keterangan: string; coa_petty_cash: string; coa_label: string; total_budget: string };
type Line = { coa_code: string; coa_label: string; jenis_pengeluaran: string; nominal: string };
type Full = { id: number; nama: string; keterangan: string; coa_petty_cash: string; coa_label: string; total_budget: string; detail: Line[] };
defineProps<{ label: string; can: { add: boolean; manage: boolean; delete: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const mode = ref<'' | 'add' | 'edit' | 'view'>('');
const editingId = ref<number | null>(null);
const loadError = ref('');
const form = useForm({ nama: '', keterangan: '', coa_petty_cash: '', detail: [] as { coa_code: string; jenis_pengeluaran: string; nominal: string }[] });
const coaLabel = ref('');
const lines = ref<Line[]>([]);
const blank = (): Line => ({ coa_code: '', coa_label: '', jenis_pengeluaran: '', nominal: '' });
const num = (v: string) => Number(String(v).replace(/\./g, '')) || 0;
const total = computed(() => lines.value.reduce((s, l) => s + num(l.nominal), 0));
const readonly = computed(() => mode.value === 'view');
const clientError = ref('');

async function open(m: 'add' | 'edit' | 'view', row?: Row) {
    form.clearErrors(); clientError.value = ''; loadError.value = '';
    editingId.value = row?.id ?? null;
    if (m === 'add') {
        form.nama = ''; form.keterangan = ''; form.coa_petty_cash = ''; coaLabel.value = ''; lines.value = [blank()]; mode.value = m; return;
    }
    try {
        const res = await fetch(appUrl(`/master/petty-cash/${row!.id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const d = (await res.json()) as Full;
        form.nama = d.nama; form.keterangan = d.keterangan; form.coa_petty_cash = d.coa_petty_cash; coaLabel.value = d.coa_label;
        lines.value = d.detail.length ? d.detail.map(x => ({ ...x })) : [blank()];
        mode.value = m;
    } catch { loadError.value = 'Data master gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
function close() { mode.value = ''; editingId.value = null; }
const addLine = () => { if (lines.value.length < 200) lines.value.push(blank()); };
function dropLine(i: number) {
    if (lines.value.length === 1) { clientError.value = 'Minimal harus ada 1 baris detail.'; return; }
    lines.value.splice(i, 1);
}
// Pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.nama.trim()) return 'Nama petty cash harus diisi.';
    if (!form.keterangan.trim()) return 'Keterangan harus diisi.';
    if (!form.coa_petty_cash) return 'COA Petty Cash harus dipilih.';
    for (const [i, l] of lines.value.entries()) {
        if (!l.coa_code) return `COA pada baris ${i + 1} harus dipilih.`;
        if (!l.jenis_pengeluaran.trim()) return `Jenis pengeluaran pada baris ${i + 1} harus diisi.`;
        if (num(l.nominal) <= 0) return `Nominal pada baris ${i + 1} harus berupa bilangan bulat lebih besar dari 0 (maksimal 15 digit).`;
    }
    return '';
}
function save() {
    clientError.value = check();
    if (clientError.value) return;
    form.detail = lines.value.map(l => ({ coa_code: l.coa_code, jenis_pengeluaran: l.jenis_pengeluaran, nominal: String(num(l.nominal)) }));
    const edit = mode.value === 'edit';
    return confirmation.form(form, edit ? 'put' : 'post', edit ? `/master/petty-cash/${editingId.value}` : '/master/petty-cash',
        { title: 'Simpan master petty cash?', text: 'Total budget dihitung dari jumlah nominal semua baris detail.' }, { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: Row) => confirmation.visit('delete', `/master/petty-cash/${row.id}`, {}, {
    title: 'Hapus master petty cash?', text: `${row.nama} akan dihapus dari daftar master aktif.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'Nama', orderable: true }, { title: 'Keterangan', orderable: true }, { title: 'COA Petty Cash', orderable: true }, { title: 'Aksi', orderable: false }];
const title = computed(() => ({ add: 'Tambah Master Petty Cash', edit: 'Edit Master Petty Cash', view: 'Detail Master Petty Cash', '': '' })[mode.value]);
</script>

<template>
    <Head :title="label" />
    <AppLayout :title="label" full-width>
        <PageHead :title="label"><button v-if="can.add" type="button" class="primary" :disabled="confirming" @click="open('add')">+ Tambah</button></PageHead>
        <p class="notice">Kelola master petty cash: tentukan akun kas (COA Petty Cash) dan COA biaya beserta nominal budget masing-masing. Total budget dihitung otomatis dari jumlah semua nominal.</p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="filters"><label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari nama, keterangan, atau kode COA…" /></label></div>
        <ServerTable ref="table" :url="appUrl('/master/petty-cash/data')" :columns="columns" :filters="{}" :keyword="keyword" :label="label">
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><strong>{{ row.nama }}</strong></template>
            <template #cell-2="{ row }">{{ row.keterangan }}</template>
            <template #cell-3="{ row }"><span class="code">{{ row.coa_label }}</span></template>
            <template #cell-4="{ row }"><ActionMenu>
                <button type="button" @click="open('view', row)">Lihat</button>
                <button v-if="can.manage" type="button" @click="open('edit', row)" :disabled="confirming">Edit</button>
                <button v-if="can.delete" type="button" @click="remove(row)" :disabled="confirming">Hapus</button>
            </ActionMenu></template>
        </ServerTable>

        <ConfirmDialog v-if="mode" :title="title" size="xwide" :info="readonly" :busy="form.processing || confirming" @confirm="save" @cancel="close">
            <div class="pc-head">
                <FormField id="pcnama" label="Nama" :error="form.errors.nama" v-slot="{ describedBy, invalid }">
                    <input id="pcnama" v-model="form.nama" maxlength="100" required :disabled="readonly" placeholder="Contoh: Petty Cash Kantor" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="pcket" label="Keterangan" :error="form.errors.keterangan" v-slot="{ describedBy, invalid }">
                    <input id="pcket" v-model="form.keterangan" maxlength="255" required :disabled="readonly" placeholder="Contoh: Operasional kantor" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <div class="pc-full">
                    <FormField id="pccoa" label="COA Petty Cash" hint="Akun kas utama: Kredit di jurnal pencatatan, Debit di jurnal refill." :error="form.errors.coa_petty_cash || (form.errors as Record<string, string>).coa">
                        <CoaPicker v-model="form.coa_petty_cash" v-model:label="coaLabel" url="/master/petty-cash/coa" :disabled="readonly" required aria-label="COA Petty Cash" />
                    </FormField>
                </div>
            </div>
            <h3 class="pc-h">Detail COA</h3>
            <div class="pc-wrap"><table class="pc-table">
                <thead><tr><th class="c">No</th><th class="coa">COA</th><th>Jenis Pengeluaran</th><th class="r">Nominal (Rp)</th><th v-if="!readonly" class="c">Aksi</th></tr></thead>
                <tbody><tr v-for="(l, i) in lines" :key="i">
                    <td class="c">{{ i + 1 }}</td>
                    <td><CoaPicker v-model="l.coa_code" v-model:label="l.coa_label" url="/master/petty-cash/coa" :disabled="readonly" :aria-label="`COA baris ${i + 1}`" /></td>
                    <td><input v-model="l.jenis_pengeluaran" maxlength="255" :disabled="readonly" :aria-label="`Jenis pengeluaran baris ${i + 1}`" /></td>
                    <td class="r"><MoneyInput v-model="l.nominal" :max-digits="15" :disabled="readonly" :aria-label="`Nominal baris ${i + 1}`" /></td>
                    <td v-if="!readonly" class="c"><button type="button" class="pc-del" :aria-label="`Hapus baris ${i + 1}`" title="Hapus baris" @click="dropLine(i)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6" /></svg></button></td>
                </tr></tbody>
            </table></div>
            <button v-if="!readonly" type="button" class="pc-add" @click="addLine">+ Tambah Baris</button>
            <p class="pc-total">Total Budget: <b>{{ rupiah(total) }}</b></p>
            <p v-if="clientError" class="error" role="alert">{{ clientError }}</p>
            <p v-else-if="form.errors.detail" class="error" role="alert">{{ form.errors.detail }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.pc-head { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 20px; }
.pc-head .field { margin: 0; }
.pc-head input { margin-bottom: 0; }
.pc-full { grid-column: 1 / -1; }
.pc-h { margin: 24px 0 10px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 14px; color: var(--navy); }
.pc-wrap { overflow: visible; }
.pc-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.pc-table th { padding: 10px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.pc-table th:first-child { border-radius: 8px 0 0 0; } .pc-table th:last-child { border-radius: 0 8px 0 0; }
.pc-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.pc-table th.c, .pc-table td.c { text-align: center; width: 56px; }
.pc-table th.coa { width: 36%; }
.pc-table th.r, .pc-table td.r { text-align: right; width: 190px; }
.pc-table td input { width: 100%; margin: 0; }
.pc-del { display: inline-grid; place-items: center; width: 34px; height: 34px; padding: 0; border: 1px solid #E3B4BA; border-radius: 8px; background: #fff; color: #9C2636; cursor: pointer; }
.pc-del:hover { background: #FBEDEF; border-color: #9C2636; }
.pc-add { margin-top: 12px; }
.pc-total { margin: 16px 0 0; padding: 12px 16px; background: var(--navy-50); border-radius: 8px; text-align: right; font-size: 15px; }
@media (max-width: 760px) { .pc-head { grid-template-columns: 1fr; } }
</style>
