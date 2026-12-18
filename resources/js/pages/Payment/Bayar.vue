<script setup lang="ts">
// Form Bayar (PAY-FR-03 – PAY-FR-10), susunan mengikuti Transfer Payment Sendigs: banner admin, isian dua kolom, tabel dokumen dengan ringkasan total,
// akun beban per dokumen otomatis dari Master COA Expense (akun pertama jenis itu, tanpa pilihan), unggah bukti (seret dan letakkan), lalu jurnal yang dihitung ulang otomatis saat isian berubah. Simpan payment memakai konfirmasi.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import PrintButton from '../../components/PrintButton.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { ACTUAL_BEARER_LABEL, differs, type PayBank, type PayDoc, type PayPlan, type PayPreview, type PayReadiness, type PayTransfer } from '../../types/payment';
import { tanggal } from '../../types/prDepartemen';
import { BEARER_LABEL, JENIS_LABEL, digits, thousands } from '../../types/requestPayment';

const props = defineProps<{ transfer: PayTransfer; docs: PayDoc[]; plan: PayPlan; banks: PayBank[]; today: string; bearers: Record<string, string>; maxFiles: number; readiness: PayReadiness[] }>();
const whole = (v: string) => digits(String(Math.round(Number(v))));
const confirmation = useConfirmedMutation();
const form = useForm({
    bank: props.banks.length === 1 ? String(props.banks[0].id) : '', tgl_bayar: props.today, payment_bank: whole(props.plan.transfer), bank_charge: whole(props.transfer.admin),
    actual_bearer: props.transfer.bearer as string, keterangan: '', bukti: [] as File[],
    coa: Object.fromEntries(props.docs.map(d => [d.id, Object.keys(d.coa_options)[0] ?? ''])) as Record<number, string>,
});
const bankName = (b: PayBank) => `${b.nama_bank ?? 'Bank'} · ${b.rekening} · ${b.nama}`;
const checking = ref(false);
// Setelah master diisi di tab lain: muat ulang hanya data prasyarat, lalu isi akun beban dan bank otomatis seperti saat halaman dibuka.
function recheck() {
    checking.value = true;
    router.reload({ only: ['readiness', 'docs', 'banks'], onFinish: () => { checking.value = false; } });
}
watch(() => props.docs, docs => { for (const d of docs) if (!form.coa[d.id]) form.coa[d.id] = Object.keys(d.coa_options)[0] ?? ''; });
watch(() => props.banks, banks => { if (!form.bank && banks.length === 1) form.bank = String(banks[0].id); });
const fileSize = (b: number) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
const received = computed(() => Number(form.payment_bank || 0));
const charge = computed(() => Number(form.bank_charge || 0));
const bankTotal = computed(() => received.value + charge.value);
const difference = computed(() => differs(props.plan, props.transfer.admin, props.transfer.bearer, form.payment_bank, form.bank_charge, form.actual_bearer));
const fileError = ref('');
const dragging = ref(false);
function setFiles(files: File[]) {
    fileError.value = '';
    const bad = files.find(file => !/\.(pdf|jpe?g|png|docx|xlsx)$/i.test(file.name) || !file.size || file.size > 5 * 1024 * 1024);
    if (bad) fileError.value = `${bad.name}: gunakan PDF, JPG, PNG, DOCX atau XLSX, maksimal 5 MB.`;
    else if (files.length > props.maxFiles) fileError.value = `Maksimal ${props.maxFiles} bukti.`;
    if (fileError.value) return;
    form.bukti = files;
}
function pickFiles(event: Event) {
    const input = event.target as HTMLInputElement;
    setFiles(Array.from(input.files ?? []));
    input.value = '';
}
function dropFiles(event: DragEvent) { dragging.value = false; setFiles(Array.from(event.dataTransfer?.files ?? [])); }
const removeFile = (i: number) => { form.bukti = form.bukti.filter((_, k) => k !== i); };

const preview = ref<PayPreview | null>(null);
const previewError = ref('');
const loading = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => [form.bank, form.tgl_bayar, form.payment_bank, form.bank_charge, form.actual_bearer, form.keterangan, JSON.stringify(form.coa)], () => { clearTimeout(timer); timer = setTimeout(showJournal, 400); });
onMounted(showJournal);
onBeforeUnmount(() => clearTimeout(timer));
const payload = () => ({ bank: form.bank, tgl_bayar: form.tgl_bayar, payment_bank: form.payment_bank, bank_charge: form.bank_charge, actual_bearer: form.actual_bearer, keterangan: form.keterangan, coa: form.coa });
async function showJournal() {
    loading.value = true; previewError.value = '';
    try {
        const csrf = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.slice(11);
        const res = await fetch(appUrl(`/payment/bayar/${props.transfer.id}/preview`), { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf ?? '') }, body: JSON.stringify(payload()) });
        const body = await res.json();
        if (res.ok) preview.value = body as PayPreview;
        else { preview.value = null; previewError.value = body.errors ? Object.values(body.errors as Record<string, string[]>).flat().join(' ') : (body.message ?? 'Pratinjau jurnal gagal.'); }
    } catch { preview.value = null; previewError.value = 'Pratinjau jurnal gagal. Coba lagi.'; }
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
    for (const d of props.docs) if (!d.fixed_coa && !form.coa[d.id]) return `Akun beban untuk ${d.nomor} belum diatur di Master COA Expense.`;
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
const sum = (key: 'nilai_ppn' | 'nilai_pph') => props.docs.reduce((t, d) => t + Number(d[key]), 0);
const money = (v: string | number) => (Number(v) ? rupiah(Number(v)) : '-');
</script>

<template>
    <Head title="Bayar Transfer" /><AppLayout title="Bayar Transfer" full-width>
        <PageHead :title="`Bayar Transfer ${transfer.urutan} · ${transfer.batch}`" description="Isi pembayaran, periksa jurnal, lalu simpan payment."><Link class="btn btn-outline" :href="appUrl('/payment')">&larr; Kembali ke Payment</Link></PageHead>
        <form class="pay-page" novalidate @submit.prevent="submit">
            <div v-if="readiness.length" class="pay-ready" role="alert">
                <b>Lengkapi data master dulu sebelum membayar</b>
                <ul>
                    <li v-for="(r, i) in readiness" :key="r.kode + i">
                        <span>{{ r.pesan }}</span>
                        <a v-if="r.link && r.boleh" class="btn btn-outline sm" :href="appUrl(r.link)" target="_blank" rel="noopener">Buka halaman master</a>
                        <small v-else-if="r.link" class="muted">Anda tidak punya akses ke halaman itu, minta admin mengisinya.</small>
                    </li>
                </ul>
                <button type="button" class="btn btn-outline sm" :disabled="checking" @click="recheck">{{ checking ? 'Memeriksa…' : 'Periksa ulang' }}</button>
            </div>
            <div class="pay-banner" role="status">
                <b v-if="Number(transfer.admin)">Admin ditanggung {{ BEARER_LABEL[transfer.bearer].toLowerCase() }} – {{ rupiah(Number(transfer.admin)) }}</b><b v-else>Tidak ada biaya admin pada rencana</b>
                <span>dari {{ transfer.batch }} / Transfer {{ transfer.urutan }}</span>
            </div>

            <div class="pay-cols">
                <div class="pay-fields">
                    <label><span>Tgl Bayar <i class="req">*</i></span><b>:</b><input v-model="form.tgl_bayar" type="date" :max="today" /></label>
                    <label class="top"><span>Keterangan Pembayaran <i v-if="difference" class="req">*</i></span><b>:</b>
                        <textarea v-model="form.keterangan" rows="3" maxlength="2000" :placeholder="difference ? 'Wajib diisi: pembayaran berbeda dari rencana' : 'mis. nomor referensi transfer'" /></label>
                </div>
                <div class="pay-fields">
                    <label><span>Request By / Supplier</span><b>:</b><input :value="transfer.nama" readonly /></label>
                    <label><span>Pilih Bank <i class="req">*</i></span><b>:</b>
                        <select v-model="form.bank"><option value="">- Pilih Bank -</option><option v-for="b in banks" :key="b.id" :value="String(b.id)">{{ bankName(b) }}</option></select></label>
                    <p v-if="!banks.length" class="error pay-hint" role="alert">Belum ada rekening perusahaan aktif dengan COA bank di Master Bank.</p>
                    <label><span>Transfer ke</span><b>:</b><input :value="`${transfer.bank} ${transfer.no_rek} a/n ${transfer.nama} · ${rupiah(Number(plan.transfer))}`" readonly /></label>
                    <label><span>Admin aktual sesuai bukti bayar</span><b>:</b>
                        <select v-model="form.actual_bearer"><option v-for="(label, key) in bearers" :key="key" :value="key">{{ ACTUAL_BEARER_LABEL[key] ?? label }}{{ key === transfer.bearer ? ' (sesuai pengajuan)' : '' }}</option></select></label>
                    <label><span>Payment Bank <i class="req">*</i></span><b>:</b>
                        <input :value="thousands(form.payment_bank)" class="r" inputmode="numeric" maxlength="19" @input="form.payment_bank = digits(($event.target as HTMLInputElement).value)" /></label>
                    <p class="pay-hint">Terisi otomatis = nominal transfer ke penerima. Ubah hanya kalau bukti bayar beda.</p>
                </div>
            </div>

            <div class="pay-scroll">
                <table>
                    <thead><tr><th>Request By / Supplier</th><th>Nomor Dokumen</th><th class="r">DPP</th><th class="r">PPN</th><th class="r">PPh 23</th><th class="r">PPh 21</th><th class="r">Dibayarkan</th></tr></thead>
                    <tbody>
                        <tr v-for="d in docs" :key="d.id">
                            <td>{{ transfer.nama }}<small class="block muted">Request by: {{ d.pemohon || '—' }}</small><small v-if="d.deskripsi" class="block muted">Keperluan: {{ d.deskripsi }}</small></td>
                            <td class="doc"><span class="rp-docnum"><PrintButton :url="d.print_url" :label="d.nomor" /><b>{{ d.nomor }}</b></span><small class="block muted">{{ JENIS_LABEL[d.jenis] ?? d.jenis }} · {{ tanggal(d.tanggal) }}</small></td>
                            <td class="r">{{ rupiah(Number(d.dpp)) }}</td>
                            <td class="r">{{ money(d.nilai_ppn) }}</td>
                            <td class="r">{{ d.flag_pph23 ? money(d.nilai_pph) : '-' }}</td>
                            <td class="r">{{ d.flag_pph21 ? money(d.nilai_pph) : '-' }}</td>
                            <td class="r"><b>{{ rupiah(Number(d.dibayarkan)) }}</b></td>
                        </tr>
                    </tbody>
                </table>
                <p class="pay-lock">Angka sama dengan Request Payment (DPP + PPN − PPh = Dibayarkan) dan terkunci dari pengajuan.</p>
                <dl class="pay-sums">
                    <div><dt>Total Payment</dt><dd>{{ rupiah(Number(plan.net)) }}</dd></div>
                    <div><dt>Transfer ke penerima <small>(= Payment Bank)</small></dt><dd>{{ rupiah(received) }}</dd></div>
                    <div class="inp"><dt>Bank Charge <small>(biaya transfer yang dipotong bank)</small>
                        <small class="block">Default {{ rupiah(Number(transfer.admin)) }} = admin dari Request Payment. Dijurnal Cr Bank terpisah dari transfer. Bisa diedit sesuai bukti bayar.</small></dt>
                        <dd><input :value="thousands(form.bank_charge)" class="r" inputmode="numeric" maxlength="19" placeholder="0" aria-label="Bank charge" @input="form.bank_charge = digits(($event.target as HTMLInputElement).value)" /></dd></div>
                    <div><dt>Total keluar bank <small>(transfer + bank charge)</small></dt><dd>{{ rupiah(bankTotal) }}</dd></div>
                    <div :class="{ bad: difference }"><dt>Selisih dari rencana ({{ rupiah(Number(plan.bank)) }})</dt><dd>{{ rupiah(bankTotal - Number(plan.bank)) }}</dd></div>
                    <div><dt>Administrasi Bank</dt><dd>{{ rupiah(charge) }}</dd></div>
                    <div><dt>PPh</dt><dd>{{ rupiah(sum('nilai_pph')) }}</dd></div>
                    <div><dt>PPn</dt><dd>{{ rupiah(sum('nilai_ppn')) }}</dd></div>
                </dl>
            </div>

            <p v-if="localError || serverError" class="error pay-err" role="alert">{{ localError || serverError }}</p>

            <h2 class="pay-h">Upload Bukti Bayar <i class="req">*</i></h2>
            <label class="pay-drop" :class="{ on: dragging }" @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="dropFiles">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 16V5m0 0-4 4m4-4 4 4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3" /></svg>
                <b>Tarik &amp; letakkan file bukti bayar di sini, atau <u>pilih file</u></b>
                <small>Mendukung JPG, JPEG, PNG, PDF, DOCX, XLSX (maks. {{ maxFiles }} file, 5 MB per file)</small>
                <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" @change="pickFiles" />
            </label>
            <p v-if="fileError" class="error" role="alert">{{ fileError }}</p>
            <ul v-if="form.bukti.length" class="pay-files">
                <li v-for="(file, i) in form.bukti" :key="file.name + i"><span>{{ file.name }}</span><small class="muted">{{ fileSize(file.size) }}</small><button type="button" class="pay-del" @click="removeFile(i)">Hapus</button></li>
            </ul>

            <h2 class="pay-h">Jurnal</h2>
            <p class="pay-note">No Transaksi (No Payment) dan No BBK ditetapkan saat disimpan. Jurnal dihitung ulang otomatis setiap isian berubah dan disimpan sebagai staging (belum diposting).</p>
            <p v-if="previewError" class="pay-warn" role="status">{{ previewError }}</p>
            <div class="pay-scroll" :aria-busy="loading">
                <table>
                    <thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Account</th><th>Keterangan</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                    <tbody>
                        <tr v-if="!preview"><td colspan="6" class="muted c">{{ loading ? 'Menghitung jurnal…' : 'Jurnal muncul setelah bank dan akun beban dipilih.' }}</td></tr>
                        <tr v-for="(r, i) in preview?.rows ?? []" :key="i"><td>{{ tanggal(form.tgl_bayar) }}</td><td>{{ r.coa }}</td><td>{{ r.nm_coa }}</td><td>{{ r.keterangan }}</td><td class="r">{{ money(r.debit) }}</td><td class="r">{{ money(r.kredit) }}</td></tr>
                    </tbody>
                    <tfoot v-if="preview"><tr><td colspan="4" class="c"><b>Balancing</b></td><td class="r"><b>{{ rupiah(totalDebit) }}</b></td><td class="r"><b>{{ rupiah(totalCredit) }}</b></td></tr></tfoot>
                </table>
            </div>
            <p class="pay-note">Jurnal per dokumen walau transfernya digabung. Bank dikredit 2 baris per transfer: TRF (Payment Bank) dan BIAYA TRANSFER (Bank Charge). Baris bernilai 0 tidak diposting. Payment menerbitkan nomor BK dan BBK serta menandai dokumen Paid.</p>

            <div class="pay-foot">
                <button type="submit" class="btn btn-accent" :disabled="form.processing || confirmation.pending.value || readiness.length > 0" :title="readiness.length ? 'Lengkapi data master terlebih dahulu' : undefined">Simpan Payment</button>
                <small v-if="readiness.length" class="muted pay-foot-note">Lengkapi data master terlebih dahulu.</small>
                <Link class="btn btn-outline" :href="appUrl('/payment')">Kembali</Link>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pay-page { display: grid; gap: 14px; padding: 16px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
.pay-banner { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: baseline; padding: 12px 16px; border-radius: 8px; background: #E4F1FB; border: 1px solid #B9D9F0; color: #14304F; }
.pay-banner span { font-size: 12px; }
.pay-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 8px 40px; align-items: start; }
.pay-fields { display: grid; gap: 10px; }
.pay-fields label { display: grid; grid-template-columns: minmax(150px, 220px) 12px minmax(0, 1fr); align-items: center; gap: 6px; font-size: 13px; font-weight: 600; }
.pay-fields label.top { align-items: start; }
.pay-fields label.top b { padding-top: 8px; }
.pay-fields input, .pay-fields select, .pay-fields textarea { margin: 0; width: 100%; }
.pay-fields input[readonly] { background: #EEF1F5; }
.pay-fields input.r { text-align: right; }
.pay-hint { margin: -4px 0 0 244px; color: var(--ink-70); font-size: 12px; }
.req { color: #B3261E; font-style: normal; }
.pay-scroll { overflow-x: auto; }
.pay-scroll table { width: 100%; border-collapse: collapse; }
.pay-scroll th, .pay-scroll td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
.pay-scroll th { white-space: nowrap; font-size: 12px; letter-spacing: .03em; text-transform: uppercase; background: var(--navy); color: #fff; }
.pay-scroll tfoot td { border-bottom: 0; background: var(--navy); color: #fff; }
.pay-scroll .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pay-scroll th.r { text-align: right; }
.pay-scroll .c { text-align: center; }
.pay-scroll .doc { white-space: nowrap; }
.pay-scroll .block { display: block; margin-top: 2px; }
.pay-scroll .coa { min-width: 240px; }
.pay-scroll .coa select { width: 100%; margin: 0; }
.pay-lock { margin: 8px 4px; color: var(--ink-70); font-size: 12px; }
.pay-sums { margin: 0; }
.pay-sums > div { display: grid; grid-template-columns: 1fr minmax(180px, 240px); gap: 12px; align-items: center; padding: 8px 10px; border-top: 1px solid var(--line); }
.pay-sums > div:nth-child(even) { background: #F6F8FB; }
.pay-sums dt { margin: 0; padding: 0; border: 0; text-align: right; color: var(--ink); font-size: 13px; font-weight: 500; }
.pay-sums dt small { color: var(--ink-70); font-size: 11px; font-weight: 400; }
.pay-sums dt small.block { display: block; margin-top: 2px; }
.pay-sums dd { margin: 0; padding: 0; border: 0; background: none; text-align: right; font-variant-numeric: tabular-nums; }
.pay-sums .inp input { width: 100%; margin: 0; text-align: right; }
.pay-sums .bad dd, .pay-sums .bad dt { color: #9C2636; font-weight: 700; }
.pay-err { margin: 0; text-align: right; }
.pay-h { margin: 6px 0 0; font-size: 15px; color: var(--navy); }
.pay-drop { position: relative; display: grid; justify-items: center; gap: 6px; max-width: 640px; padding: 22px 16px; border: 2px dashed #6B8DB5; border-radius: 10px; background: #F7FAFD; text-align: center; cursor: pointer; }
.pay-drop.on { background: #E4F1FB; border-color: var(--navy); }
.pay-drop svg { width: 38px; height: 38px; color: #2F6FA8; }
.pay-drop small { color: var(--ink-70); font-size: 12px; }
.pay-drop input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.pay-files { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; max-width: 640px; }
.pay-files li { display: flex; align-items: center; gap: 10px; padding: 6px 10px; border: 1px solid var(--line); border-radius: 8px; }
.pay-files li span { flex: 1; overflow-wrap: anywhere; font-size: 13px; }
.pay-del { padding: 4px 12px; border: 1px solid #B3261E; border-radius: 8px; background: #C62828; color: #fff; font-size: 12px; font-weight: 600; cursor: pointer; }
.pay-del:hover { background: #A71D1D; }
.pay-del:focus-visible { outline: 2px solid #B3261E; outline-offset: 2px; }
.pay-note { margin: 0; color: var(--ink-70); font-size: 12px; }
.pay-ready { display: grid; gap: 8px; justify-items: start; padding: 12px 16px; border-radius: 8px; background: #FDECEA; border: 1px solid #F1B8B2; color: #7A1C14; }
.pay-ready ul { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; }
.pay-ready li { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; font-size: 13px; }
.pay-foot-note { align-self: center; }
.pay-warn { margin: 0; padding: 8px 12px; border-radius: 8px; background: #FFF6E5; border: 1px solid #F0D49A; color: #6B4A00; font-size: 13px; }
.pay-foot { display: flex; gap: 8px; padding-top: 4px; }
@media (max-width: 720px) { .pay-cols { grid-template-columns: 1fr; } .pay-fields label { grid-template-columns: 1fr; } .pay-fields label b { display: none; } .pay-hint { margin-left: 0; } }
</style>
