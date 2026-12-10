<script setup lang="ts">
// Asset Planning, Rencana Pembelian Asset (AP-FR-01 – AP-FR-10): daftar server-side, modal tambah/ubah/lihat. Rencana yang ditolak bisa direvisi dan diajukan ulang dari level 1.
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

type Log = { aksi: string; label: string; by: string | null; date: string; note: string | null };
type Full = { id: number; code: string; nama_asset: string; id_dept: number; dept_name: string; tahun: number; bulan: number; coa: string; nm_coa: string; budget: string; qty: number;
    keterangan: string; phase: string; phase_label: string; tolak_alasan: string | null; by: string | null; at: string | null; can_edit: boolean; log: Log[] };
const props = defineProps<{ departments: { id: number; name: string }[]; bulan: string[]; tahun: number; minTahun: number; can: { add: boolean } }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const table = ref<InstanceType<typeof ServerTable> | null>(null);
const reload = () => table.value?.reload();
const mode = ref<'' | 'add' | 'edit' | 'view'>('');
const editingId = ref<number | null>(null);
const loadError = ref('');
const detail = ref<Full | null>(null);
const coaLabel = ref('');
const clientError = ref('');
const years = Array.from({ length: props.tahun + 1 - props.minTahun + 1 }, (_, i) => props.tahun + 1 - i);
const form = useForm({ id_dept: '' as string | number, nama_asset: '', bulan: '' as string | number, tahun: '' as string | number, coa: '', budget: '', qty: '', keterangan: '' });
const readonly = computed(() => mode.value === 'view');
const resubmit = computed(() => mode.value === 'edit' && !!detail.value && detail.value.phase !== 'menunggu_finance');
const pill = (phase: string) => (phase === 'disetujui' ? 'st-disetujui' : phase.startsWith('ditolak') ? 'st-ditolak' : 'st-menunggu');
const stamp = (v: string | null) => (v ? new Date(v.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

async function load(id: number): Promise<Full | null> {
    loadError.value = '';
    try {
        const res = await fetch(appUrl(`/asset-planning/${id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        return (await res.json()) as Full;
    } catch { loadError.value = 'Data rencana gagal dimuat. Muat ulang halaman lalu coba lagi.'; return null; }
}
async function open(m: 'add' | 'edit' | 'view', row?: { id: number }) {
    form.clearErrors(); clientError.value = ''; detail.value = null; editingId.value = row?.id ?? null;
    if (m === 'add') {
        form.reset(); form.tahun = props.tahun; coaLabel.value = ''; mode.value = m; return;
    }
    const d = await load(row!.id);
    if (!d) return;
    detail.value = d;
    form.id_dept = d.id_dept; form.nama_asset = d.nama_asset; form.bulan = d.bulan; form.tahun = d.tahun; form.coa = d.coa; coaLabel.value = `${d.coa} - ${d.nm_coa}`;
    form.budget = d.budget; form.qty = String(d.qty); form.keterangan = d.keterangan;
    mode.value = m;
}
function close() { mode.value = ''; editingId.value = null; detail.value = null; }
// Pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.id_dept) return 'Departemen harus dipilih dari daftar departemen aktif.';
    if (!form.nama_asset.trim()) return 'Nama asset harus diisi.';
    if (!form.bulan) return 'Bulan harus dipilih.';
    if (!form.tahun) return `Tahun harus antara ${props.minTahun} dan ${props.tahun + 1}.`;
    if (!form.coa) return 'COA harus dipilih.';
    if (!/^[1-9]\d{0,14}$/.test(String(form.budget))) return 'Budget harus berupa bilangan bulat lebih besar dari 0 (maksimal 15 digit).';
    if (!/^[1-9]\d{0,5}$/.test(String(form.qty))) return 'Qty harus berupa bilangan bulat lebih besar dari 0 (maksimal 6 digit).';
    return '';
}
function save() {
    clientError.value = check();
    if (clientError.value) return;
    const edit = mode.value === 'edit';
    return confirmation.form(form, edit ? 'put' : 'post', edit ? `/asset-planning/${editingId.value}` : '/asset-planning',
        { title: resubmit.value ? 'Revisi dan ajukan ulang?' : edit ? 'Simpan perubahan rencana?' : 'Ajukan rencana asset?',
            text: resubmit.value ? 'Rencana akan kembali menunggu approval Finance dari awal.' : edit ? 'Perubahan disimpan dan rencana tetap menunggu approval Finance.' : 'Rencana akan menunggu approval Finance, lalu Management.' },
        { preserveScroll: true, onSuccess: () => { close(); reload(); } });
}
const remove = (row: { id: number; code: string; nama_asset: string }) => confirmation.visit('delete', `/asset-planning/${row.id}`, {}, {
    title: 'Hapus rencana asset?', text: `${row.code} (${row.nama_asset}) akan dihapus dari daftar.`, confirmLabel: 'Ya, hapus', danger: true,
}, { preserveScroll: true, onSuccess: reload });
const columns = [{ title: 'No', orderable: false }, { title: 'Kode', orderable: true }, { title: 'Departemen', orderable: true }, { title: 'Nama Asset', orderable: true }, { title: 'Periode', orderable: true },
    { title: 'Budget', orderable: true, className: 'dt-right' }, { title: 'Qty', orderable: true, className: 'dt-right' }, { title: 'Status', orderable: true }, { title: 'Aksi', orderable: false }];
const title = computed(() => ({ add: 'Tambah Rencana Pembelian Asset', edit: resubmit.value ? 'Revisi Rencana Pembelian Asset' : 'Edit Rencana Pembelian Asset', view: 'Detail Rencana Pembelian Asset', '': '' })[mode.value]);
</script>

<template>
    <Head title="Asset Planning" />
    <AppLayout title="Asset Planning" full-width>
        <PageHead title="Rencana Pembelian Asset"><button v-if="can.add" type="button" class="primary" :disabled="confirming" @click="open('add')">+ Tambah</button></PageHead>
        <p class="notice">Rencana budget pembelian asset per departemen dan periode. Setiap rencana disetujui dua tingkat: Finance, lalu Management. Rencana yang ditolak dapat direvisi dan diajukan ulang.</p>
        <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
        <div class="filters"><label class="grow">Cari<input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode, nama asset, departemen, COA, pembuat…" /></label></div>
        <ServerTable ref="table" :url="appUrl('/asset-planning/data')" :columns="columns" :filters="{}" :keyword="keyword" label="Asset Planning" refresh-on-visit>
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row }"><span class="code"><b>{{ row.code }}</b></span></template>
            <template #cell-2="{ row }">{{ row.dept_name }}</template>
            <template #cell-3="{ row }"><strong>{{ row.nama_asset }}</strong><small class="ap-sub">{{ row.coa }} - {{ row.nm_coa }}</small></template>
            <template #cell-4="{ row }">{{ row.periode }}</template>
            <template #cell-5="{ row }">{{ rupiah(Number(row.budget)) }}</template>
            <template #cell-6="{ row }">{{ row.qty }}</template>
            <template #cell-7="{ row }"><span class="badge" :class="pill(row.phase)">{{ row.phase_label }}</span><small v-if="row.no_pr" class="ap-sub">PR {{ row.no_pr }}</small></template>
            <template #cell-8="{ row }"><ActionMenu>
                <button type="button" @click="open('view', row)">Lihat</button>
                <button v-if="row.can_edit" type="button" :disabled="confirming" @click="open('edit', row)">{{ row.phase === 'menunggu_finance' ? 'Edit' : 'Revisi' }}</button>
                <button v-if="row.can_delete" type="button" :disabled="confirming" @click="remove(row)">Hapus</button>
            </ActionMenu></template>
        </ServerTable>

        <ConfirmDialog v-if="mode" :title="title" size="wide" :info="readonly" :busy="form.processing || confirming" :confirm-label="resubmit ? 'Ajukan ulang' : mode === 'add' ? 'Ajukan' : 'Simpan'" @confirm="save" @cancel="close">
            <div v-if="detail && detail.tolak_alasan && detail.phase.startsWith('ditolak')" class="notice ap-reject"><span><b>{{ detail.phase_label }}:</b> {{ detail.tolak_alasan }}</span></div>
            <div v-if="detail" class="ap-meta"><span class="code"><b>{{ detail.code }}</b></span> <span class="badge" :class="pill(detail.phase)">{{ detail.phase_label }}</span>
                <small>Dibuat {{ stamp(detail.at) }} oleh {{ detail.by || '—' }}</small></div>
            <div class="ap-grid">
                <FormField id="apdept" label="Departemen" :error="form.errors.id_dept" v-slot="{ describedBy, invalid }">
                    <select id="apdept" v-model="form.id_dept" required :disabled="readonly" :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option value="" disabled>Pilih departemen</option>
                        <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        <option v-if="detail && !departments.some(d => d.id === detail!.id_dept)" :value="detail.id_dept">{{ detail.dept_name }} (nonaktif)</option>
                    </select>
                </FormField>
                <FormField id="apnama" label="Nama Asset" :error="form.errors.nama_asset" v-slot="{ describedBy, invalid }">
                    <input id="apnama" v-model="form.nama_asset" maxlength="200" required :disabled="readonly" placeholder="Contoh: Laptop Staf" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <FormField id="apbulan" label="Bulan" :error="form.errors.bulan" v-slot="{ describedBy, invalid }">
                    <select id="apbulan" v-model="form.bulan" required :disabled="readonly" :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option value="" disabled>Pilih bulan</option>
                        <option v-for="(b, i) in bulan" :key="i" :value="i + 1">{{ b }}</option>
                    </select>
                </FormField>
                <FormField id="aptahun" label="Tahun" :error="form.errors.tahun" v-slot="{ describedBy, invalid }">
                    <select id="aptahun" v-model="form.tahun" required :disabled="readonly" :aria-invalid="invalid" :aria-describedby="describedBy">
                        <option value="" disabled>Pilih tahun</option>
                        <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                    </select>
                </FormField>
                <div class="ap-full">
                    <FormField id="apcoa" label="COA" hint="Hanya COA yang terdaftar sebagai jenis Asset di Master COA." :error="form.errors.coa">
                        <CoaPicker v-model="form.coa" v-model:label="coaLabel" url="/asset-planning/coa" :disabled="readonly" required aria-label="COA asset" />
                    </FormField>
                </div>
                <FormField id="apbudget" label="Budget (total, Rp)" :error="form.errors.budget">
                    <MoneyInput v-model="form.budget" :max-digits="15" :disabled="readonly" aria-label="Budget" />
                </FormField>
                <FormField id="apqty" label="Qty" :error="form.errors.qty">
                    <MoneyInput v-model="form.qty" :max-digits="6" :disabled="readonly" aria-label="Qty" />
                </FormField>
                <div class="ap-full">
                    <FormField id="apket" label="Keterangan" :error="form.errors.keterangan" v-slot="{ describedBy, invalid }">
                        <textarea id="apket" v-model="form.keterangan" rows="2" maxlength="255" :disabled="readonly" :aria-invalid="invalid" :aria-describedby="describedBy" />
                    </FormField>
                </div>
            </div>
            <p v-if="clientError" class="error" role="alert">{{ clientError }}</p>
            <p v-else-if="(form.errors as Record<string, string>).id || (form.errors as Record<string, string>).nomor" class="error" role="alert">{{ (form.errors as Record<string, string>).id || (form.errors as Record<string, string>).nomor }}</p>
            <template v-if="detail">
                <h3 class="ap-h">Riwayat</h3>
                <ol class="ap-log"><li v-for="(l, i) in detail.log" :key="i"><b>{{ l.label }}</b> <small>{{ stamp(l.date) }} · {{ l.by || '—' }}</small><span v-if="l.note" class="ap-note">{{ l.note }}</span></li></ol>
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ap-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 20px; }
.ap-grid .field { margin: 0; }
.ap-full { grid-column: 1 / -1; }
.ap-sub { display: block; margin-top: 2px; font-size: 12px; color: var(--ink-70); }
.ap-meta { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin: 0 0 14px; }
.ap-meta small { color: var(--ink-70); }
.ap-reject { margin-bottom: 12px; }
.ap-h { margin: 22px 0 8px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 14px; color: var(--navy); }
.ap-log { margin: 0; padding-left: 18px; display: grid; gap: 6px; }
.ap-log small { color: var(--ink-70); }
.ap-note { display: block; margin-top: 2px; font-size: 13px; }
@media (max-width: 760px) { .ap-grid { grid-template-columns: 1fr; } }
</style>
