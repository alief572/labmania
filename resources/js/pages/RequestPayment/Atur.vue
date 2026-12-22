<script setup lang="ts">
// Atur Pembayaran (RP-FR-16 – RP-FR-19): susun transfer (1 pengajuan = 1 transfer, atau gabung), rekening tujuan, admin dan penanggungnya, lalu ajukan batch.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import PrintButton from '../../components/PrintButton.vue';
import TglDibutuhkan from '../../components/TglDibutuhkan.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { JENIS_LABEL, digits, previewTax, thousands, transferTotals, type RpAturDoc, type RpBearer } from '../../types/requestPayment';

type Doc = RpAturDoc & { note: string; files: File[]; fileError: string };
type Group = { id: number; docs: number[]; bank: string; no_rek: string; nama: string; admin: string; bearer: RpBearer; source: '' | 'doc' | 'edit' };
const props = defineProps<{ documents: RpAturDoc[]; banks: string[]; jenis: Record<string, string> }>();
const byId = reactive(Object.fromEntries(props.documents.map(d => [d.id, { ...d, note: d.deskripsi, files: [], fileError: '' }]))) as Record<number, Doc>;

// Transfer awal: 1 pengajuan = 1 transfer, rekening dari Pengajuan Biaya (bisa diedit).
let seq = 0;
function draft(docs: number[]): Group {
    const d = docs.length === 1 ? byId[docs[0]] : null;
    const has = !!(d && (d.bank || d.no_rekening || d.nama_rekening));
    return { id: ++seq, docs, bank: d?.bank ?? '', no_rek: d?.no_rekening ?? '', nama: d?.nama_rekening ?? '', admin: '', bearer: 'recipient', source: has ? 'doc' : '' };
}
const groups = ref<Group[]>(props.documents.map(d => draft([d.id])));
const picked = ref<number[]>([]);

const net = (id: number) => previewTax(byId[id].total, byId[id].ppn, byId[id].pph21, byId[id].pph23, byId[id].pph_base);
const sums = computed(() => groups.value.map(g => transferTotals(g.docs.reduce((sum, id) => sum + net(id).dibayarkan, 0), Number(digits(g.admin) || 0), g.bearer)));
const bankTotal = computed(() => sums.value.reduce((sum, s) => sum + s.bank, 0));
const sourceText = (g: Group) => g.source === 'doc' ? 'Terisi otomatis dari rekening di pengajuan, bisa diedit.' : g.source === 'edit' ? 'Diubah dari rekening di pengajuan.'
    : g.docs.length > 1 ? 'Transfer gabungan: isi ulang rekening tujuan.' : 'Pengajuan tidak membawa rekening: isi rekening tujuan.';
const heading = (g: Group) => g.nama.trim() ? `Transfer ke ${g.nama.trim()}` : `${g.docs.length > 1 ? 'Penerima pengajuan: ' : ''}${[...new Set(g.docs.map(id => byId[id].pemohon || '—'))].join(', ')}`;
const kinds = (g: Group) => [...new Set(g.docs.map(id => byId[id].kategori || JENIS_LABEL[byId[id].jenis] || byId[id].jenis))].join(' + ');
const taxed = (g: Group) => g.docs.some(id => byId[id].taxable);

function merge() {
    const sel = new Set(picked.value);
    if (sel.size < 2) return;
    const next: Group[] = [];
    let inserted = false;
    for (const g of groups.value) {
        if (!inserted && g.docs.some(id => sel.has(id))) { next.push(draft(groups.value.flatMap(x => x.docs).filter(id => sel.has(id)))); inserted = true; }
        const rest = g.docs.filter(id => !sel.has(id));
        if (!rest.length) continue;
        next.push(rest.length === g.docs.length ? g : rest.length === 1 ? draft(rest) : { ...g, docs: rest });
    }
    groups.value = next;
    picked.value = [];
}
function split(index: number) {
    const g = groups.value[index];
    groups.value.splice(index, 1, ...g.docs.map(id => draft([id])));
    picked.value = picked.value.filter(id => !g.docs.includes(id));
}
function edited(g: Group) { if (g.source === 'doc') g.source = 'edit'; }
function setAdmin(g: Group, event: Event) { g.admin = digits((event.target as HTMLInputElement).value); }

const fileTypes = /\.(pdf|jpe?g|png|docx|xlsx)$/i;
function pickFiles(doc: Doc, event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    doc.fileError = '';
    const bad = files.find(file => !fileTypes.test(file.name) || !file.size || file.size > 5 * 1024 * 1024);
    if (bad) doc.fileError = `${bad.name}: gunakan PDF, JPG, PNG, DOCX atau XLSX, maksimal 5 MB.`;
    else if (files.length > 5) doc.fileError = 'Maksimal 5 lampiran per pengajuan.';
    if (doc.fileError) { input.value = ''; doc.files = []; return; }
    doc.files = files;
}

const confirmation = useConfirmedMutation();
type ItemPayload = { id: number; ppn: boolean; pph21: boolean; pph23: boolean; keterangan_finance: string; lampiran: File[] };
type TransferPayload = { docs: number[]; bank: string; no_rek: string; nama: string; admin: string; bearer: RpBearer };
const form = useForm({ items: [] as ItemPayload[], transfers: [] as TransferPayload[] });
const localError = ref('');
const serverError = computed(() => Object.values(form.errors).flat().join(' '));
function problem(): string {
    for (const [i, g] of groups.value.entries()) {
        if (!g.bank.trim() || !g.no_rek.trim() || !g.nama.trim()) return `Transfer ${i + 1}: bank, no. rekening, dan nama penerima wajib diisi.`;
        if (!/^[\d.\s-]+$/.test(g.no_rek) || !/\d/.test(g.no_rek)) return `Transfer ${i + 1}: no. rekening harus berisi angka.`;
        if (!sums.value[i].valid) return `Transfer ${i + 1}: admin yang ditanggung penerima melebihi nominal transfer.`;
    }
    return '';
}
function submit() {
    localError.value = problem();
    form.clearErrors();
    if (localError.value) return;
    form.items = groups.value.flatMap(g => g.docs).map(id => ({ id, ppn: byId[id].ppn, pph21: byId[id].pph21, pph23: byId[id].pph23,
        keterangan_finance: byId[id].note.trim() === byId[id].deskripsi.trim() ? '' : byId[id].note.trim(), lampiran: byId[id].files }));
    form.transfers = groups.value.map(g => ({ docs: g.docs, bank: g.bank, no_rek: g.no_rek, nama: g.nama, admin: digits(g.admin), bearer: g.bearer }));
    return confirmation.form(form, 'post', '/request-payment', {
        title: `Ajukan ${props.documents.length} pengajuan dalam ${groups.value.length} transfer?`, confirmLabel: 'Ya, ajukan',
        text: `Total keluar bank ${rupiah(bankTotal.value)}. Pengajuan terkunci dalam satu batch sampai approver memutuskan.`,
    }, { forceFormData: true, preserveScroll: true });
}
const money = (v: number) => (v ? rupiah(v) : '-');
</script>

<template>
    <Head title="Atur Pembayaran" /><AppLayout title="Atur Pembayaran" full-width>
        <PageHead title="Atur Pembayaran"><Link class="btn btn-outline" :href="appUrl('/request-payment')">&larr; Kembali ke Request Payment</Link></PageHead>
        <p class="muted rp-sub">Pengajuan baru, belum diajukan.</p>
        <dl class="rp-sum" aria-label="Ringkasan pengajuan">
            <div><dt>Jumlah dokumen</dt><dd>{{ documents.length }}</dd></div>
            <div><dt>Jumlah transfer</dt><dd>{{ groups.length }}</dd></div>
            <div><dt>Total keluar bank</dt><dd>{{ rupiah(bankTotal) }}</dd></div>
        </dl>
        <p class="notice">Bawaan <b>1 pengajuan = 1 transfer</b>. Untuk membayar beberapa pengajuan sekaligus, centang pengajuannya lalu klik <b>Gabungkan jadi 1 transfer</b>; gabung dulu, baru isi rekening tujuan. Jenis pengajuan dan pemohon boleh berbeda. Transfer 1 pengajuan terisi otomatis dari rekening di Pengajuan Biaya dan bisa diedit; transfer gabungan dikosongkan dan diisi ulang.</p>
        <div class="rp-merge">
            <button type="button" class="btn btn-outline sm" :disabled="picked.length < 2" @click="merge">Gabungkan jadi 1 transfer</button>
            <span class="muted">{{ picked.length ? `${picked.length} pengajuan dicentang` : '' }}</span>
        </div>
        <form novalidate @submit.prevent="submit">
            <section v-for="(g, i) in groups" :key="g.id" class="rp-trf" :class="{ bad: !sums[i].valid }" :aria-label="`Transfer ${i + 1}`">
                <header class="rp-trf-head">
                    <span class="rp-tag">Transfer {{ i + 1 }}</span><b>{{ heading(g) }}</b>
                    <span class="muted">{{ g.docs.length > 1 ? 'Gabungan ' : '' }}{{ g.docs.length }} pengajuan &middot; {{ kinds(g) }}</span>
                    <button v-if="g.docs.length > 1" type="button" class="btn btn-outline sm" @click="split(i)">Pisahkan</button>
                </header>
                <div class="rp-trf-body">
                    <div class="rp-scroll">
                        <table>
                            <thead><tr><th>Pilih</th><th>No. pengajuan / jenis</th><th>Pemohon</th><th>Keperluan</th><th class="r">DPP</th><th v-if="taxed(g)" class="r">PPN</th><th v-if="taxed(g)" class="r">PPh 23</th><th v-if="taxed(g)" class="r">PPh 21</th><th class="r">Dibayarkan</th><th>Lampiran tambahan (opsional)</th></tr></thead>
                            <tbody>
                                <tr v-for="id in g.docs" :key="id">
                                    <td class="c"><input v-model="picked" type="checkbox" :value="id" :aria-label="`Pilih ${byId[id].nomor}`" /></td>
                                    <td><span class="rp-tag">{{ byId[id].kategori }}</span><b class="block rp-docnum"><PrintButton :url="byId[id].print_url" :label="byId[id].nomor" />{{ byId[id].nomor }}</b><small class="muted">{{ byId[id].program }}</small><TglDibutuhkan :value="byId[id].tgl_dibutuhkan" tandai /></td>
                                    <td>{{ byId[id].pemohon || '—' }}</td>
                                    <td class="note"><textarea v-model="byId[id].note" rows="3" maxlength="500" :aria-label="`Keperluan ${byId[id].nomor}`" /><small class="muted">Bisa dilengkapi. Dokumen sumber tetap memakai keterangan asli.</small></td>
                                    <td class="r">{{ rupiah(Number(byId[id].total)) }}</td>
                                    <td v-if="taxed(g)" class="r">{{ money(net(id).ppn) }}</td>
                                    <td v-if="taxed(g)" class="r">{{ byId[id].pph23 ? money(net(id).pph) : '-' }}</td>
                                    <td v-if="taxed(g)" class="r">{{ byId[id].pph21 ? money(net(id).pph) : '-' }}</td>
                                    <td class="r"><b>{{ rupiah(net(id).dibayarkan) }}</b></td>
                                    <td class="files">
                                        <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" :aria-label="`Lampiran ${byId[id].nomor}`" @change="pickFiles(byId[id], $event)" />
                                        <small v-if="byId[id].files.length" class="muted">{{ byId[id].files.length }} berkas</small><small v-else class="muted">Tidak wajib</small>
                                        <small v-if="byId[id].fileError" class="error" role="alert">{{ byId[id].fileError }}</small>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="rp-rek">
                        <p class="rp-src">{{ sourceText(g) }}</p>
                        <label><span>Bank tujuan <span class="req">*</span></span><input v-model="g.bank" :list="banks.length ? 'rp-banks' : undefined" maxlength="100" required placeholder="mis. BCA" @input="edited(g)" /></label>
                        <label><span>No. rekening <span class="req">*</span></span><input v-model="g.no_rek" inputmode="numeric" maxlength="80" required placeholder="angka, titik atau strip" @input="edited(g)" /></label>
                        <label><span>Nama penerima (a/n rekening) <span class="req">*</span></span><input v-model="g.nama" maxlength="160" required placeholder="sesuai buku tabungan" @input="edited(g)" /></label>
                    </div>
                    <div class="rp-admin">
                        <label>Nominal admin (1x per transfer)<input :value="thousands(g.admin)" class="r" inputmode="numeric" maxlength="19" placeholder="0" @input="setAdmin(g, $event)" /><small class="muted">Isi nominal sesuai bank, mis. 2.500 / 3.000 / 6.500 / 16.500. Kosong = tanpa admin.</small></label>
                        <fieldset :disabled="!Number(digits(g.admin))"><legend>Admin ditanggung</legend>
                            <label class="rad"><input v-model="g.bearer" type="radio" :name="`bear-${g.id}`" value="recipient" /> Penerima</label>
                            <label class="rad"><input v-model="g.bearer" type="radio" :name="`bear-${g.id}`" value="company" /> Perusahaan</label>
                        </fieldset>
                    </div>
                    <div class="rp-tot">
                        <div><small>Total dibayarkan</small>{{ rupiah(sums[i].net) }}</div>
                        <div class="ok"><small>Jumlah transfer ke penerima</small>{{ rupiah(Math.max(sums[i].transfer, 0)) }}</div>
                        <div><small>Total keluar bank</small>{{ rupiah(sums[i].bank) }}</div>
                    </div>
                    <p v-if="!sums[i].valid" class="error" role="alert">Admin yang ditanggung penerima melebihi nominal transfer.</p>
                </div>
            </section>
            <datalist id="rp-banks"><option v-for="b in banks" :key="b" :value="b" /></datalist>
            <p v-if="localError || serverError" class="error" role="alert">{{ localError || serverError }}</p>
            <div class="rp-foot">
                <span class="muted">Setelah diajukan, pengajuan masuk ke Approval Request Payment sebagai 1 batch.</span>
                <span class="rp-foot-actions">
                    <Link class="btn btn-outline" :href="appUrl('/request-payment')">Batal</Link>
                    <button type="submit" class="btn btn-accent" :disabled="form.processing || confirmation.pending.value">Ajukan untuk Approval</button>
                </span>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.rp-sub { margin: -6px 0 10px; }
.rp-sum { display: flex; flex-wrap: wrap; gap: 10px; margin: 0 0 12px; }
.rp-sum > div { flex: 1 1 170px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.rp-sum dt { color: var(--ink-70); font-size: 12px; }
.rp-sum dd { margin: 2px 0 0; color: var(--navy); font-size: 18px; font-weight: 700; font-variant-numeric: tabular-nums; }
.rp-merge { display: flex; align-items: center; gap: 10px; margin: 0 0 10px; }
.rp-trf { border: 1px solid var(--line); border-radius: 10px; background: var(--surface); margin: 0 0 14px; overflow: hidden; }
.rp-trf.bad { border-color: #9C2636; }
.rp-trf-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 10px 14px; background: var(--orange-50); border-bottom: 1px solid var(--line); }
.rp-tag { display: inline-block; padding: 2px 8px; border-radius: 6px; background: #E3EAF4; color: var(--navy); font-size: 12px; font-weight: 600; white-space: nowrap; }
.rp-trf-body { padding: 12px 14px 14px; display: grid; gap: 12px; }
.rp-scroll { overflow-x: auto; }
.rp-scroll table { width: 100%; border-collapse: collapse; }
.rp-scroll th, .rp-scroll td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.rp-scroll th { white-space: nowrap; font-size: 12px; letter-spacing: .03em; text-transform: uppercase; background: var(--navy); color: #fff; }
.rp-scroll .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.rp-scroll .c { text-align: center; }
.rp-scroll .block { display: block; margin-top: 4px; }
.rp-scroll .note { min-width: 240px; }
.rp-scroll .note textarea { width: 100%; margin: 0; }
.rp-scroll .files { min-width: 160px; }
.rp-scroll .files input { max-width: 210px; font-size: 12px; }
.rp-scroll small { display: block; }
.rp-rek { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; padding: 12px; border: 1px solid #F0DFB2; border-radius: 8px; background: #FFF8E8; }
.rp-rek label, .rp-admin label { display: grid; gap: 4px; font-size: 12px; font-weight: 600; }
.rp-rek input, .rp-admin input.r { margin: 0; }
.rp-src { grid-column: 1 / -1; margin: 0; color: #8A6D3B; font-size: 12px; }
.rp-admin { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 16px 40px; }
.rp-admin > label { flex: 0 1 300px; }
.rp-admin input.r { max-width: 300px; text-align: right; }
.rp-admin fieldset { border: 0; margin: 0; padding: 0; min-width: 0; font-size: 13px; }
.rp-admin legend { padding: 0; margin-bottom: 6px; font-size: 12px; font-weight: 600; }
.rp-admin fieldset:disabled { opacity: .55; }
.rp-admin .rad { display: inline-flex; flex-direction: row; align-items: center; gap: 6px; margin-right: 18px; font-size: 13px; font-weight: 400; cursor: pointer; }
.rp-admin .rad input[type='radio'] { width: 16px; height: 16px; min-height: 16px; margin: 0; padding: 0; accent-color: var(--navy); }
.rp-tot { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; padding: 10px 12px; border-radius: 8px; background: #F2F6FA; font-weight: 700; font-variant-numeric: tabular-nums; }
.rp-tot small { display: block; color: var(--ink-70); font-size: 11px; font-weight: 600; text-transform: uppercase; }
.rp-tot .ok { color: #1B6B3A; }
.rp-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0 4px; border-top: 1px solid var(--line); }
.rp-foot-actions { display: inline-flex; gap: 8px; }
</style>
