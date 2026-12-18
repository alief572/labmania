<script setup lang="ts">
import DecimalMoneyInput from '../../../components/DecimalMoneyInput.vue';
import { appUrl } from '../../../composables/appUrl';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';
import FormField from '../../../components/FormField.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Item = { id: number; kode: string | null; nama: string | null; spec: string | null; satuan: string | null; price_ref: string; price_ref_high: string; new: { low: string; high: string; expired: number } | null };
const props = defineProps<{
    header: { id: number; no_doc: string; tanggal_doc: string; note: string | null; status: string } | null;
    category: { id: number; nama: string | null }; items: Item[]; files: { id: number; file_name: string }[]; expiredOptions: number[]; today: string;
}>();
const title = props.header ? `Edit Pengajuan ${props.header.no_doc}` : 'Tambah Pengajuan Harga Supplier';
// Harga ditampilkan tanpa desimal nol (mis. "15000"), kosong bila 0.
const plain = (v: string | undefined) => { const n = Number(v ?? 0); return n > 0 ? String(n) : ''; };
const form = useForm({
    id_category: props.category.id, tanggal_doc: props.header?.tanggal_doc ?? props.today, note: props.header?.note ?? '',
    items: props.items.map((i) => ({ id_barang: i.id, price_ref_new: plain(i.new?.low), price_ref_high_new: plain(i.new?.high), expired: i.new?.expired ?? 1 })),
    evidence: [] as File[],
});
const err = (k: string) => (form.errors as Record<string, string>)[k];
const rupiah = (v: string) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const filled = (i: number) => Number(String(form.items[i].price_ref_new).replace(/,/g, '')) > 0 || Number(String(form.items[i].price_ref_high_new).replace(/,/g, '')) > 0;
const filledCount = computed(() => form.items.filter((_, i) => filled(i)).length);
const expiredLabel = (n: number) => (n === 6 ? 'Semester (6 bulan)' : n === 12 ? 'Tahunan (12 bulan)' : `${n} Bulan`);

const fileErrors = ref<string[]>([]);
function pickFiles(e: Event) {
    const input = e.target as HTMLInputElement;
    fileErrors.value = [];
    for (const file of Array.from(input.files ?? [])) {
        if (!/\.(pdf|jpe?g|png)$/i.test(file.name)) fileErrors.value.push(`${file.name}: hanya PDF, JPG, atau PNG.`);
        else if (file.size > 5 * 1024 * 1024) fileErrors.value.push(`${file.name}: maksimal 5 MB.`);
        else if (form.evidence.length >= 10) fileErrors.value.push(`${file.name}: maksimal 10 berkas.`);
        else if (!form.evidence.some((f) => f.name === file.name && f.size === file.size)) form.evidence.push(file);
    }
    input.value = '';
}
const message = ref('');
function submit() {
    message.value = !filledCount.value ? 'Silakan masukkan minimal 1 harga baru barang yang diajukan.'
        : (!form.evidence.length && !props.files.length) ? 'Lampirkan minimal satu file evidence.' : '';
    if (message.value) return;
    return confirmation.form(form, 'post', props.header ? `/master/price-sup/${props.header.id}` : '/master/price-sup', {
        title: 'Konfirmasi Pengajuan', text: `${filledCount.value} barang diajukan harga baru. Dokumen akan menunggu approval.`, confirmLabel: 'Ya, kirim pengajuan',
    }, { forceFormData: true });
}
</script>

<template>
    <Head :title="title" />
    <AppLayout :title="title" full-width>
        <PageHead :title="title"><Link class="button" :href="appUrl('/master/price-sup')">Kembali ke Daftar</Link></PageHead>
        <p v-if="header?.status === '2'" class="notice">Dokumen ini sebelumnya ditolak. Menyimpan perubahan mengirimnya kembali ke antrean approval.</p>
        <form class="ps-form" @submit.prevent="submit">
            <fieldset :disabled="confirming">
                <section class="panel">
                    <h2>Informasi Pengajuan</h2>
                    <div class="form-grid ps-grid">
                        <FormField id="ps-no" label="No. Dokumen" hint="Dibuat otomatis saat disimpan" v-slot="{ describedBy }">
                            <input id="ps-no" :value="header?.no_doc ?? 'PRC-STK-…'" readonly :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="ps-cat" label="Kategori" v-slot="{ describedBy }">
                            <input id="ps-cat" :value="(category.nama ?? 'Kategori dihapus').toUpperCase()" readonly :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="ps-date" label="Tanggal Dokumen" :error="err('tanggal_doc')" v-slot="{ describedBy, invalid }">
                            <input id="ps-date" v-model="form.tanggal_doc" type="date" required :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="ps-note" class="span2" label="Catatan" :error="err('note')" v-slot="{ describedBy, invalid }">
                            <textarea id="ps-note" v-model="form.note" rows="2" maxlength="2000" :aria-invalid="invalid" :aria-describedby="describedBy" />
                        </FormField>
                        <FormField id="ps-files" class="span2" label="File Evidence" hint="PDF, JPG, atau PNG; maksimal 5 MB per file dan 10 file" :error="err('evidence') || fileErrors.join(' ')" v-slot="{ describedBy, invalid }">
                            <input id="ps-files" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" :aria-invalid="invalid" :aria-describedby="describedBy" @change="pickFiles" />
                        </FormField>
                    </div>
                    <ul v-if="form.evidence.length || files.length" class="ps-files">
                        <li v-for="(f, i) in form.evidence" :key="f.name + i">{{ f.name }} <small>{{ Math.max(1, Math.round(f.size / 1024)) }} KB · baru</small>
                            <button type="button" :aria-label="`Hapus ${f.name}`" @click="form.evidence.splice(i, 1)">Hapus</button></li>
                        <li v-for="f in files" :key="f.id" :class="{ off: form.evidence.length }">{{ f.file_name }} <small>{{ form.evidence.length ? 'akan diganti file baru' : 'terlampir' }}</small></li>
                    </ul>
                </section>

                <section class="panel">
                    <h2>Harga Baru Barang Stok <small>({{ filledCount }} dari {{ items.length }} barang diisi)</small></h2>
                    <p v-if="!items.length" class="notice">Tidak ada barang stok aktif di kategori ini.</p>
                    <div v-else class="table-wrap">
                        <table class="ps-table">
                            <thead>
                                <tr><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th class="money">Harga Aktif Lower</th><th class="money">Harga Aktif Higher</th>
                                    <th>Harga Baru Lower</th><th>Harga Baru Higher</th><th>Expired</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="(it, i) in items" :key="it.id" :class="{ 'ps-filled': filled(i) }">
                                    <td class="code">{{ (it.kode || '-').toUpperCase() }}</td>
                                    <td><strong>{{ (it.nama || '').toUpperCase() }}</strong><small v-if="it.spec" class="ps-spec">{{ it.spec }}</small></td>
                                    <td>{{ it.satuan || '-' }}</td>
                                    <td class="money">{{ rupiah(it.price_ref) }}</td>
                                    <td class="money">{{ rupiah(it.price_ref_high) }}</td>
                                    <td><DecimalMoneyInput v-model="form.items[i].price_ref_new" :aria-label="`Harga baru lower ${it.nama}`" placeholder="0" /></td>
                                    <td><DecimalMoneyInput v-model="form.items[i].price_ref_high_new" :aria-label="`Harga baru higher ${it.nama}`" placeholder="0" /></td>
                                    <td><select v-model.number="form.items[i].expired" :aria-label="`Masa berlaku ${it.nama}`"><option v-for="n in expiredOptions" :key="n" :value="n">{{ expiredLabel(n) }}</option></select></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="err('items')" class="error" role="alert">{{ err('items') }}</p>
                </section>
            </fieldset>
            <p v-if="message" class="notice" role="alert">{{ message }}</p>
            <div class="form-actions ps-actions">
                <Link class="button" :href="appUrl('/master/price-sup')">Batal</Link>
                <button type="submit" class="primary" :disabled="confirming || form.processing || !items.length">Kirim Pengajuan</button>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.ps-form > fieldset { margin: 0; padding: 0; border: 0; }
.ps-form .panel:first-child { margin-top: 0; }
.ps-form .panel > h2 { margin: 0 0 16px; }
.ps-form .panel > h2 small { font-weight: 400; color: var(--ink-50); font-size: 13px; }
.ps-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.ps-form :deep(.field) { margin: 0; }
.ps-files { list-style: none; margin: 12px 0 0; padding: 0; }
.ps-files li { display: flex; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.ps-files li.off { opacity: .6; text-decoration: line-through; }
.ps-files small { color: var(--ink-50); }
.ps-table input, .ps-table select { width: 100%; min-width: 110px; }
.ps-table .ps-filled td { background: var(--orange-50); }
.ps-spec { display: block; color: var(--ink-50); }
.ps-actions { display: flex; justify-content: flex-end; gap: 12px; }
@media (max-width: 760px) { .ps-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
