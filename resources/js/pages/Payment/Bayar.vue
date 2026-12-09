<script setup lang="ts">
// Form Bayar (PAY-FR-03 – PAY-FR-10): isi bank pembayar, tanggal, nominal aktual, biaya bank, bukti, dan akun beban per dokumen; pratinjau jurnal; simpan payment.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { ACTUAL_BEARER_LABEL, differs, type PayBank, type PayDoc, type PayPlan, type PayPreview, type PayTransfer } from '../../types/payment';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL, digits, thousands } from '../../types/requestPayment';

const props = defineProps<{ transfer: PayTransfer; docs: PayDoc[]; plan: PayPlan; banks: PayBank[]; today: string; bearers: Record<string, string>; maxFiles: number }>();
const whole = (v: string) => digits(String(Math.round(Number(v))));
const confirmation = useConfirmedMutation();
const form = useForm({
    bank: props.banks.length === 1 ? String(props.banks[0].id) : '', tgl_bayar: props.today, payment_bank: whole(props.plan.transfer), bank_charge: whole(props.transfer.admin),
    actual_bearer: props.transfer.bearer as string, keterangan: '', bukti: [] as File[],
    coa: Object.fromEntries(props.docs.map(d => [d.id, Object.keys(d.coa_options).length === 1 ? Object.keys(d.coa_options)[0] : ''])) as Record<number, string>,
});
const bankName = (b: PayBank) => `${b.nama_bank ?? 'Bank'} · ${b.rekening} · ${b.nama}`;
const received = computed(() => Number(form.payment_bank || 0));
const charge = computed(() => Number(form.bank_charge || 0));
const bankTotal = computed(() => received.value + charge.value);
const difference = computed(() => differs(props.plan, props.transfer.admin, props.transfer.bearer, form.payment_bank, form.bank_charge, form.actual_bearer));
const fileError = ref('');
function pickFiles(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    fileError.value = '';
    const bad = files.find(file => !/\.(pdf|jpe?g|png|docx|xlsx)$/i.test(file.name) || !file.size || file.size > 5 * 1024 * 1024);
    if (bad) fileError.value = `${bad.name}: gunakan PDF, JPG, PNG, DOCX atau XLSX, maksimal 5 MB.`;
    else if (files.length > props.maxFiles) fileError.value = `Maksimal ${props.maxFiles} bukti.`;
    if (fileError.value) { input.value = ''; form.bukti = []; return; }
    form.bukti = files;
}

const preview = ref<PayPreview | null>(null);
const previewError = ref('');
const loading = ref(false);
watch(() => [form.bank, form.tgl_bayar, form.payment_bank, form.bank_charge, form.actual_bearer, form.keterangan, JSON.stringify(form.coa)], () => { preview.value = null; previewError.value = ''; });
const payload = () => ({ bank: form.bank, tgl_bayar: form.tgl_bayar, payment_bank: form.payment_bank, bank_charge: form.bank_charge, actual_bearer: form.actual_bearer, keterangan: form.keterangan, coa: form.coa });
async function showJournal() {
    loading.value = true; previewError.value = ''; preview.value = null;
    try {
        const csrf = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.slice(11);
        const res = await fetch(appUrl(`/payment/bayar/${props.transfer.id}/preview`), { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf ?? '') }, body: JSON.stringify(payload()) });
        const body = await res.json();
        if (res.ok) preview.value = body as PayPreview;
        else previewError.value = body.errors ? Object.values(body.errors as Record<string, string[]>).flat().join(' ') : (body.message ?? 'Pratinjau jurnal gagal.');
    } catch { previewError.value = 'Pratinjau jurnal gagal. Coba lagi.'; }
    loading.value = false;
}
const totalDebit = computed(() => (preview.value?.rows ?? []).reduce((s, r) => s + Number(r.debit), 0));
const totalCredit = computed(() => (preview.value?.rows ?? []).reduce((s, r) => s + Number(r.kredit), 0));

const localError = ref('');
const serverError = computed(() => Object.values(form.errors).flat().join(' '));
function problem(): string {
    if (!form.bank) return 'Pilih bank pembayar.';
    if (!form.tgl_bayar) return 'Tanggal bayar wajib diisi.';
    if (!received.value) return 'Nominal diterima harus lebih dari 0.';
    if (form.actual_bearer === 'free' && charge.value) return 'Biaya bank harus 0 bila penanggung Gratis.';
    if (difference.value && !form.keterangan.trim()) return 'Keterangan pembayaran wajib diisi karena pembayaran berbeda dari rencana.';
    for (const d of props.docs) if (!form.coa[d.id]) return `Pilih akun beban untuk ${d.nomor}.`;
    if (!form.bukti.length) return 'Unggah minimal 1 bukti pembayaran.';
    return '';
}
function submit() {
    localError.value = problem();
    form.clearErrors();
    if (localError.value) return;
    return confirmation.form(form, 'post', `/payment/bayar/${props.transfer.id}`, {
        title: `Simpan payment ke ${props.transfer.nama}?`, confirmLabel: 'Ya, simpan payment',
        text: `Total keluar bank ${rupiah(bankTotal.value)}. Dokumen ditandai Paid dan jurnal disimpan; payment tidak dapat diubah.`,
    }, { forceFormData: true, preserveScroll: true });
}
const money = (v: string | number) => (Number(v) ? rupiah(Number(v)) : '-');
</script>

<template>
    <Head title="Bayar Transfer" /><AppLayout title="Bayar Transfer" full-width>
        <PageHead :title="`Bayar Transfer ${transfer.urutan} · ${transfer.batch}`"><Link class="btn btn-outline" :href="appUrl('/payment')">&larr; Kembali ke Payment</Link></PageHead>
        <dl class="pay-sum" aria-label="Rencana transfer">
            <div><dt>Jumlah dokumen</dt><dd>{{ docs.length }}</dd></div>
            <div><dt>Total dibayarkan</dt><dd>{{ rupiah(Number(plan.net)) }}</dd></div>
            <div><dt>Rencana ke penerima</dt><dd>{{ rupiah(Number(plan.transfer)) }}</dd></div>
            <div><dt>Rencana keluar bank</dt><dd>{{ rupiah(Number(plan.bank)) }}</dd></div>
        </dl>
        <section class="pay-card" aria-label="Rekening tujuan">
            <h2>Rekening tujuan</h2>
            <p><b>{{ transfer.nama }}</b> · {{ transfer.bank }} · {{ transfer.no_rek }}</p>
            <p class="muted">Admin rencana {{ Number(transfer.admin) ? rupiah(Number(transfer.admin)) + ', ditanggung ' + BEARER_LABEL[transfer.bearer] : 'tidak ada' }}.</p>
        </section>
        <form novalidate @submit.prevent="submit">
            <section class="pay-card" aria-label="Dokumen">
                <h2>Dokumen dalam transfer</h2>
                <div class="pay-scroll">
                    <table>
                        <thead><tr><th>No. pengajuan / jenis</th><th>Pemohon</th><th>Keperluan</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPh</th><th class="r">Dibayarkan</th><th>Akun beban <span class="req">*</span></th></tr></thead>
                        <tbody>
                            <tr v-for="d in docs" :key="d.id">
                                <td><span class="pay-tag">{{ JENIS_LABEL[d.jenis] ?? d.jenis }}</span><b class="block">{{ d.nomor }}</b><small class="muted">{{ tanggal(d.tanggal) }}</small></td>
                                <td>{{ d.pemohon || '—' }}</td>
                                <td>{{ d.deskripsi }}</td>
                                <td class="r">{{ rupiah(Number(d.dpp)) }}</td>
                                <td class="r">{{ money(d.nilai_ppn) }}</td>
                                <td class="r">{{ money(d.nilai_pph) }}<small v-if="Number(d.nilai_pph)" class="block muted">PPh {{ d.flag_pph21 ? '21' : '23' }}</small></td>
                                <td class="r"><b>{{ rupiah(Number(d.dibayarkan)) }}</b></td>
                                <td class="coa">
                                    <select v-model="form.coa[d.id]" :aria-label="`Akun beban ${d.nomor}`" :disabled="!Object.keys(d.coa_options).length">
                                        <option value="">— pilih akun —</option>
                                        <option v-for="(name, no) in d.coa_options" :key="no" :value="no">{{ no }} · {{ name }}</option>
                                    </select>
                                    <small v-if="!Object.keys(d.coa_options).length" class="error" role="alert">Master COA Expense untuk jenis ini belum diatur.</small>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="pay-card" aria-label="Pembayaran">
                <h2>Pembayaran</h2>
                <div class="pay-grid">
                    <label><span>Bank pembayar <span class="req">*</span></span>
                        <select v-model="form.bank"><option value="">— pilih rekening perusahaan —</option><option v-for="b in banks" :key="b.id" :value="String(b.id)">{{ bankName(b) }}</option></select>
                        <small v-if="!banks.length" class="error" role="alert">Belum ada rekening perusahaan aktif dengan COA bank di Master Bank.</small></label>
                    <label><span>Tanggal bayar <span class="req">*</span></span><input v-model="form.tgl_bayar" type="date" :max="today" /></label>
                    <label><span>Nominal diterima penerima <span class="req">*</span></span><input :value="thousands(form.payment_bank)" class="r" inputmode="numeric" maxlength="19" @input="form.payment_bank = digits(($event.target as HTMLInputElement).value)" /></label>
                    <label><span>Biaya bank (admin) aktual</span><input :value="thousands(form.bank_charge)" class="r" inputmode="numeric" maxlength="19" placeholder="0" @input="form.bank_charge = digits(($event.target as HTMLInputElement).value)" /></label>
                </div>
                <fieldset class="pay-bear"><legend>Biaya bank ditanggung</legend>
                    <label v-for="(label, key) in bearers" :key="key" class="rad"><input v-model="form.actual_bearer" type="radio" name="actual_bearer" :value="key" /> {{ ACTUAL_BEARER_LABEL[key] ?? label }}</label>
                </fieldset>
                <div class="pay-tot">
                    <div><small>Rencana keluar bank</small>{{ rupiah(Number(plan.bank)) }}</div>
                    <div class="ok"><small>Aktual keluar bank</small>{{ rupiah(bankTotal) }}</div>
                    <div :class="{ bad: difference }"><small>Selisih dari rencana</small>{{ rupiah(bankTotal - Number(plan.bank)) }}</div>
                </div>
                <label class="pay-note"><span>Keterangan pembayaran <span v-if="difference" class="req">* (pembayaran berbeda dari rencana)</span></span>
                    <textarea v-model="form.keterangan" rows="3" maxlength="2000" placeholder="mis. nomor referensi transfer atau alasan perbedaan" /></label>
                <label class="pay-note"><span>Bukti pembayaran <span class="req">*</span></span>
                    <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" @change="pickFiles" />
                    <small class="muted">PDF, JPG, PNG, DOCX atau XLSX, maksimal 5 MB, sampai {{ maxFiles }} berkas.</small>
                    <small v-if="fileError" class="error" role="alert">{{ fileError }}</small></label>
            </section>
            <section class="pay-card" aria-label="Pratinjau jurnal">
                <h2>Jurnal <button type="button" class="btn btn-outline sm" :disabled="loading" @click="showJournal">{{ loading ? 'Memuat…' : 'Pratinjau Jurnal' }}</button></h2>
                <p v-if="previewError" class="error" role="alert">{{ previewError }}</p>
                <p v-else-if="!preview" class="muted">Isi pembayaran dan akun beban, lalu klik Pratinjau Jurnal untuk memeriksa jurnal sebelum disimpan. Jurnal disimpan sebagai staging dan belum diposting.</p>
                <div v-else class="pay-scroll">
                    <table>
                        <thead><tr><th>No. akun</th><th>Nama akun</th><th>Keterangan</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                        <tbody>
                            <tr v-for="(r, i) in preview.rows" :key="i"><td>{{ r.coa }}</td><td>{{ r.nm_coa }}</td><td>{{ r.keterangan }}</td><td class="r">{{ money(r.debit) }}</td><td class="r">{{ money(r.kredit) }}</td></tr>
                        </tbody>
                        <tfoot><tr><td colspan="3"><b>Total</b></td><td class="r"><b>{{ rupiah(totalDebit) }}</b></td><td class="r"><b>{{ rupiah(totalCredit) }}</b></td></tr></tfoot>
                    </table>
                </div>
            </section>
            <p v-if="localError || serverError" class="error" role="alert">{{ localError || serverError }}</p>
            <div class="pay-foot">
                <span class="muted">Payment menerbitkan nomor BK dan BBK, menandai dokumen Paid, dan tidak dapat dibatalkan dari layar ini.</span>
                <span class="pay-actions">
                    <Link class="btn btn-outline" :href="appUrl('/payment')">Batal</Link>
                    <button type="submit" class="btn btn-accent" :disabled="form.processing || confirmation.pending.value">Simpan Payment</button>
                </span>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pay-sum { display: flex; flex-wrap: wrap; gap: 10px; margin: 0 0 12px; }
.pay-sum > div { flex: 1 1 170px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.pay-sum dt { color: var(--ink-70); font-size: 12px; }
.pay-sum dd { margin: 2px 0 0; color: var(--navy); font-size: 18px; font-weight: 700; font-variant-numeric: tabular-nums; }
.pay-card { margin: 0 0 14px; padding: 12px 14px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.pay-card h2 { display: flex; align-items: center; gap: 12px; margin: 0 0 10px; font-size: 15px; color: var(--navy); }
.pay-card p { margin: 0 0 4px; }
.pay-scroll { overflow-x: auto; }
.pay-scroll table { width: 100%; border-collapse: collapse; }
.pay-scroll th, .pay-scroll td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.pay-scroll th { white-space: nowrap; font-size: 12px; letter-spacing: .03em; text-transform: uppercase; background: var(--navy); color: #fff; }
.pay-scroll tfoot td { border-bottom: 0; background: #F2F6FA; }
.pay-scroll .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pay-scroll .block { display: block; margin-top: 4px; }
.pay-scroll .coa { min-width: 240px; }
.pay-scroll .coa select { width: 100%; margin: 0; }
.pay-tag { display: inline-block; padding: 2px 8px; border-radius: 6px; background: #E3EAF4; color: var(--navy); font-size: 12px; font-weight: 600; white-space: nowrap; }
.pay-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; }
.pay-grid label, .pay-note { display: grid; gap: 4px; font-size: 12px; font-weight: 600; }
.pay-grid input, .pay-grid select, .pay-note textarea { margin: 0; }
.pay-grid input.r { text-align: right; }
.pay-note { margin-top: 12px; }
.pay-bear { border: 0; margin: 12px 0 0; padding: 0; min-width: 0; font-size: 13px; }
.pay-bear legend { padding: 0; margin-bottom: 6px; font-size: 12px; font-weight: 600; }
.pay-bear .rad { display: inline-flex; flex-direction: row; align-items: center; gap: 6px; margin-right: 18px; font-size: 13px; font-weight: 400; cursor: pointer; }
.pay-bear .rad input[type='radio'] { width: 16px; height: 16px; min-height: 16px; margin: 0; padding: 0; accent-color: var(--navy); }
.pay-tot { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 12px; padding: 10px 12px; border-radius: 8px; background: #F2F6FA; font-weight: 700; font-variant-numeric: tabular-nums; }
.pay-tot small { display: block; color: var(--ink-70); font-size: 11px; font-weight: 600; text-transform: uppercase; }
.pay-tot .ok { color: #1B6B3A; }
.pay-tot .bad { color: #9C2636; }
.pay-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0 4px; border-top: 1px solid var(--line); }
.pay-actions { display: inline-flex; gap: 8px; }
</style>
