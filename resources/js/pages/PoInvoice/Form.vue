<script setup lang="ts">
// Form Receive Invoice (RE add / add_pro / add_ret): angka termin read-only dari server, data invoice supplier, rekening, faktur pajak, berkas, dan pratinjau jurnal.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import PoJurnal from '../../components/PoJurnal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { money } from '../../types/purchaseOrder';

type Data = { id_po: number; id_top: number; no_po: string; supplier: string; group: string; persen: string; mata_uang: string; dpp: string; ppn: string; total: string; diskon: string; bank: string; no_rekening: string; nama_rekening: string; jurnal: { coa: string; nm_coa: string; keterangan: string; debit: string; kredit: string }[] };
const props = defineProps<{ data: Data; today: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const fileError = ref('');
type Shape = { id_po: number; id_top: number; tgl_terima: string; tgl_invoice: string; no_invoice_supplier: string; no_faktur_pajak: string; tgl_faktur_pajak: string; bank: string; no_rekening: string; nama_rekening: string; keterangan: string; berkas: File | null };
const form = useForm<Shape>({ id_po: props.data.id_po, id_top: props.data.id_top, tgl_terima: props.today, tgl_invoice: '', no_invoice_supplier: '', no_faktur_pajak: '', tgl_faktur_pajak: '',
    bank: props.data.bank, no_rekening: props.data.no_rekening, nama_rekening: props.data.nama_rekening, keterangan: '', berkas: null });
const err = (k: string) => (form.errors as Record<string, string>)[k];
function pick(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileError.value = file && file.size > 5 * 1024 * 1024 ? 'Berkas maksimal 5 MB.' : '';
    form.berkas = fileError.value ? null : file;
}
function submit() {
    form.clearErrors();
    const fail = (k: string, m: string) => { form.setError(k as never, m); void nextTick(() => document.querySelector<HTMLElement>(`[name="${k}"]`)?.focus()); };
    if (fileError.value) return void nextTick(() => document.querySelector<HTMLElement>('[name="berkas"]')?.focus());
    if (!form.tgl_terima) return fail('tgl_terima', 'Receive Invoice Date harus diisi.');
    if (!form.tgl_invoice) return fail('tgl_invoice', 'Invoice Date harus diisi.');
    if (!form.no_invoice_supplier.trim()) return fail('no_invoice_supplier', 'Nomor Invoice harus diisi.');
    const kosong = (['bank', 'no_rekening', 'nama_rekening'] as const).find(k => !form[k].trim());
    if (kosong) { form.setError('bank' as never, 'Bank, No. Bank dan Nama wajib diisi.'); void nextTick(() => document.querySelector<HTMLElement>(`[name="${kosong}"]`)?.focus()); return; }
    return confirmation.form(form, 'post', '/receive-invoice', { title: 'Buat invoice PO?', text: 'Invoice dan jurnalnya akan disimpan.', confirmLabel: 'Ya, buat' }, { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <Head title="Receive Invoice" /><AppLayout title="Receive Invoice" full-width>
        <PageHead :title="`Receive Invoice ${data.group} / ${data.no_po}`" />
        <form class="batch-card pi-form" novalidate @submit.prevent="submit">
            <div class="pi-grid">
                <label><span>Nomor PO</span><input :value="data.no_po" readonly /></label>
                <label><span>Nama Supplier</span><input :value="data.supplier" readonly /></label>
                <label><span>Receive Invoice Date <b class="req">*</b></span><input v-model="form.tgl_terima" name="tgl_terima" type="date" :max="today" /><small v-if="err('tgl_terima')" class="field-error" role="alert">{{ err('tgl_terima') }}</small></label>
                <label><span>Persentase {{ data.group }} (%)</span><input :value="data.persen" readonly /></label>
                <label><span>Invoice Date <b class="req">*</b></span><input v-model="form.tgl_invoice" name="tgl_invoice" type="date" :max="today" /><small v-if="err('tgl_invoice')" class="field-error" role="alert">{{ err('tgl_invoice') }}</small></label>
                <label><span>DPP</span><input :value="money(data.dpp)" readonly /></label>
                <label><span>Nomor Invoice <b class="req">*</b></span><input v-model="form.no_invoice_supplier" name="no_invoice_supplier" maxlength="100" /><small v-if="err('no_invoice_supplier')" class="field-error" role="alert">{{ err('no_invoice_supplier') }}</small></label>
                <label><span>Nilai PPN</span><input :value="money(data.ppn)" readonly /></label>
                <label><span>Nilai Disc</span><input :value="money(data.diskon)" readonly /></label>
                <label><span>Value {{ data.group }}</span><input :value="money(data.total)" readonly class="strong" /></label>
                <label><span>Currency</span><input :value="data.mata_uang" readonly /></label>
                <label><span>Upload Invoice</span><input type="file" name="berkas" accept=".pdf,.jpg,.jpeg,.png" :aria-invalid="!!fileError" @change="pick" /><small class="pi-hint">PDF/JPG/PNG, maksimal 5 MB.</small><small v-if="fileError || err('file')" class="field-error" role="alert">{{ fileError || err('file') }}</small></label>
                <label><span>Nomor Faktur Pajak</span><input v-model="form.no_faktur_pajak" name="no_faktur_pajak" maxlength="50" /><small v-if="err('no_faktur_pajak')" class="field-error" role="alert">{{ err('no_faktur_pajak') }}</small></label>
                <label><span>Tanggal Faktur Pajak</span><input v-model="form.tgl_faktur_pajak" name="tgl_faktur_pajak" type="date" :max="today" /><small v-if="err('tgl_faktur_pajak')" class="field-error" role="alert">{{ err('tgl_faktur_pajak') }}</small></label>
            </div>
            <fieldset class="pi-bank"><legend>Informasi Bank</legend>
                <label><span>Bank <b class="req">*</b></span><input v-model="form.bank" name="bank" maxlength="100" /></label>
                <label><span>No. Bank <b class="req">*</b></span><input v-model="form.no_rekening" name="no_rekening" maxlength="80" /></label>
                <label><span>Nama <b class="req">*</b></span><input v-model="form.nama_rekening" name="nama_rekening" maxlength="160" /></label>
                <small v-if="err('bank') || err('transfers')" class="field-error full" role="alert">{{ err('bank') || err('transfers') }}</small>
            </fieldset>
            <label class="pi-ket"><span>Keterangan</span><textarea v-model="form.keterangan" rows="3" maxlength="500" /><small v-if="err('keterangan')" class="field-error" role="alert">{{ err('keterangan') }}</small></label>
            <small v-if="err('id_top') || err('coa')" class="field-error" role="alert">{{ err('id_top') || err('coa') }}</small>
            <h3 class="pi-h">Jurnal Receive Invoice {{ data.group }}</h3>
            <PoJurnal :rows="data.jurnal" :tanggal="form.tgl_terima" />
            <div class="pi-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirming" :aria-busy="form.processing || confirming">Save</button>
                <Link class="btn btn-outline" :href="appUrl('/receive-invoice')">Back</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pi-form { padding: 20px 24px; display: grid; gap: 14px; }
.pi-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; align-items: start; }
.pi-grid label, .pi-bank label, .pi-ket { display: grid; gap: 4px; font-weight: 700; font-size: 13px; } .pi-form input, .pi-form textarea { margin: 0; width: 100%; font-weight: 400; }
.pi-form input[readonly] { background: #F1F3F6; } .pi-form input.strong { font-weight: 700; } .req { color: #9C2636; }
.pi-hint { color: var(--ink-70); font-size: 11px; font-weight: 400; }
.pi-bank { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; border: 1px solid var(--line); border-radius: 8px; padding: 10px 14px; margin: 0; } .pi-bank legend { font-weight: 700; font-size: 13px; } .full { grid-column: 1 / -1; }
.pi-h { margin: 4px 0 0; font-size: 16px; color: var(--navy); } .pi-foot { display: flex; gap: 8px; }
@media (max-width: 900px) { .pi-grid, .pi-bank { grid-template-columns: 1fr; } }
</style>
