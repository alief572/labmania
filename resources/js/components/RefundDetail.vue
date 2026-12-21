<script setup lang="ts">
import FileLink from './FileLink.vue';
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { money } from '../types/salesOrder';
import { rangePanjang, tglWaktu } from '../composables/tanggal';
import MoneyInput from './MoneyInput.vue';
import { useConfirmedMutation } from '../composables/confirmedMutation';

// Detail satu Refund (RF-FR-03 sampai RF-FR-07). `mode` menentukan formulir yang tampil di bawah ringkasan:
// proses = catat transfer (Disetujui), keputusan = Setujui/Tolak (Menunggu), perbaiki = ajukan ulang (Ditolak), kosong = hanya lihat.
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const emit = defineEmits<{ saved: []; busy: [value: boolean] }>();
type History = { jenis: 'setujui' | 'tolak' | 'ajukan_ulang'; catatan: string | null; nominal_lama: string | null; nominal_baru: string | null; alasan_lama: string | null; alasan_baru: string | null; waktu: string; oleh: string | null };
const props = defineProps<{
    refund: { id: number; nomor: string; tanggal: string; sebab: string; alasan: string; status: string; nominal_tagihan: string; nominal_refund: string | null; bank: string | null; no_rekening: string | null; atas_nama: string | null; catatan: string | null; bukti_transfer_nama: string | null; selesai_date: string | null; selesai_oleh: string | null };
    program: { nomor: string; status: string; tgl_mulai: string; tgl_selesai: string };
    snapshot: { peserta: string | null; company: string | null; invoice: string; nomor_so: string; nomor_quotation: string; termin?: { invoice: string; termin_ke: number; piutang: string; bagian: string }[] | null };
    riwayat: History[]; maks: string; canManage: boolean; canAjukan: boolean; canApprove: boolean; closed: boolean;
    mode?: 'proses' | 'keputusan' | 'perbaiki' | null; returnToList?: boolean;
}>();
const STATUS: Record<string, string> = { menunggu: 'Menunggu Approval', disetujui: 'Disetujui, menunggu transfer', ditolak: 'Ditolak, perlu diperbaiki', selesai: 'Selesai' };
const SEBAB: Record<string, string> = { reschedule: 'Tidak ikut setelah reschedule', batal: 'Penjualan Program dibatalkan' };
const JENIS: Record<string, string> = { setujui: 'Disetujui', tolak: 'Ditolak', ajukan_ulang: 'Diajukan ulang' };
const modal = () => (props.returnToList ? '?modal=1' : '');
const lastReject = computed(() => [...props.riwayat].reverse().find((h) => h.jenis === 'tolak'));

const proses = useForm({ nominal_refund: props.refund.nominal_tagihan.replace(/\.0+$/, ''), bank: '', no_rekening: '', atas_nama: '', catatan: '', bukti: null as File | null });
const keputusan = useForm({ keputusan: 'setujui', catatan: '' });
const perbaiki = useForm({ alasan: props.refund.alasan, nominal: props.refund.nominal_tagihan.replace(/\.0+$/, ''), catatan: '' });
watch(() => proses.processing || keputusan.processing || perbaiki.processing || confirming.value, (value) => emit('busy', value), { immediate: true });

const saveProses = () => confirmation.form(proses, 'post', `/refund/${props.refund.id}${modal()}`, {
    title: `Selesaikan Refund ${props.refund.nomor}?`, text: `Nominal ${money(proses.nominal_refund)}. Transfer dilakukan di luar aplikasi; penyelesaian tidak dapat diedit.`, confirmLabel: 'Ya, simpan penyelesaian',
}, { forceFormData: true, onSuccess: () => emit('saved') });
const saveKeputusan = () => confirmation.form(keputusan, 'post', `/refund/${props.refund.id}/keputusan`, {
    title: `${keputusan.keputusan === 'setujui' ? 'Setujui' : 'Tolak'} Refund ${props.refund.nomor}?`,
    text: keputusan.keputusan === 'setujui' ? 'Refund lanjut ke Finance untuk ditransfer.' : 'Refund kembali ke Sales/Marketing untuk diperbaiki sesuai alasan.',
    confirmLabel: keputusan.keputusan === 'setujui' ? 'Ya, setujui' : 'Ya, tolak', danger: keputusan.keputusan === 'tolak',
}, { onSuccess: () => emit('saved') });
const savePerbaiki = () => confirmation.form(perbaiki, 'post', `/refund/${props.refund.id}/ajukan-ulang`, {
    title: `Ajukan ulang Refund ${props.refund.nomor}?`, text: 'Refund kembali ke Approval Refund untuk diputuskan.', confirmLabel: 'Ya, ajukan ulang',
}, { onSuccess: () => emit('saved') });
// Di modal tombol simpan ada di kaki dialog (mockup); di halaman penuh tombolnya ada di dalam formulir.
const form = ref<HTMLFormElement | null>(null);
const active = computed(() => !props.closed && ((props.mode === 'keputusan' && props.refund.status === 'menunggu' && props.canApprove)
    || (props.mode === 'perbaiki' && props.refund.status === 'ditolak' && props.canAjukan) || (props.mode === 'proses' && props.refund.status === 'disetujui' && props.canManage)));
// Ringkasan popup aksi hanya memuat baris yang dibutuhkan untuk memutuskan; View memuat semuanya.
const aksi = computed(() => (props.returnToList && active.value ? props.mode : null));
const setuju = computed(() => [...props.riwayat].reverse().find((h) => h.jenis === 'setujui'));
defineExpose({ active, submit: () => form.value?.requestSubmit() });
const errors = (form: { errors: Record<string, string> }) => Object.values(form.errors);
</script>

<template>
    <div class="refund-detail">
        <section class="refund-ringkas">
            <dl class="summary">
                <div v-if="!aksi"><dt>Status</dt><dd><span class="badge" :class="`st-${refund.status}`">{{ STATUS[refund.status] }}</span></dd></div>
                <div><dt>Peserta / Company</dt><dd>{{ snapshot.peserta || `${snapshot.company} (company)` }}</dd></div>
                <div v-if="aksi !== 'proses'"><dt>Sebab</dt><dd>{{ SEBAB[refund.sebab] ?? refund.sebab }}</dd></div>
                <div v-if="!aksi"><dt>Sales Order</dt><dd><span class="code">{{ snapshot.nomor_so }}</span> · quotation <span class="code">{{ snapshot.nomor_quotation }}</span></dd></div>
                <div><dt>Invoice</dt><dd><span class="code">{{ snapshot.invoice }}</span><template v-if="aksi === 'perbaiki'"> · {{ money(maks) }}</template> · sudah dibayar</dd></div>
                <div v-if="!aksi"><dt>Program</dt><dd><span class="code">{{ program.nomor }}</span> · {{ program.status === 'batal' ? 'program dibatalkan' : `jadwal ${rangePanjang(program.tgl_mulai, program.tgl_selesai)}` }}</dd></div>
                <div v-if="aksi !== 'perbaiki'"><dt>Nominal tagihan</dt><dd>{{ money(refund.nominal_tagihan) }}</dd></div>
                <div v-if="aksi !== 'perbaiki'"><dt>Alasan</dt><dd>{{ refund.alasan }}</dd></div>
                <div v-if="aksi === 'proses' && setuju"><dt>Disetujui</dt><dd>{{ setuju.oleh ?? '—' }} · {{ tglWaktu(setuju.waktu) }}</dd></div>
                <template v-if="!aksi">
                    <div v-for="(h, i) in riwayat" :key="i"><dt>{{ h.jenis === 'ajukan_ulang' ? 'Diajukan ulang' : 'Approval' }}</dt>
                        <dd>{{ h.jenis === 'ajukan_ulang' ? '' : `${JENIS[h.jenis]} · ` }}{{ h.oleh ?? '—' }} · {{ tglWaktu(h.waktu) }}<template v-if="h.catatan"> · {{ h.catatan }}</template>
                            <template v-if="h.jenis === 'ajukan_ulang' && h.nominal_lama !== h.nominal_baru"> · nominal {{ money(h.nominal_lama) }} → {{ money(h.nominal_baru) }}</template></dd></div>
                </template>
                <template v-if="refund.status === 'selesai'">
                    <div><dt>Transfer</dt><dd>{{ money(refund.nominal_refund || '0') }} · {{ refund.bank }} {{ refund.no_rekening }} a.n. {{ refund.atas_nama }} · bukti <FileLink :href="`/documents/refund/${refund.id}`" :name="refund.bukti_transfer_nama ?? 'transfer'" /></dd></div>
                    <div><dt>Diselesaikan</dt><dd>{{ refund.selesai_oleh ?? '—' }} · {{ tglWaktu(refund.selesai_date) }}</dd></div>
                    <div v-if="refund.catatan"><dt>Keterangan</dt><dd>{{ refund.catatan }}</dd></div>
                </template>
            </dl>
            <p v-if="snapshot.termin?.length" class="hint-line">Termin yang sudah dibayar:
                <template v-for="(t, i) in snapshot.termin" :key="t.invoice">{{ i ? '; ' : ' ' }}Termin {{ t.termin_ke }} ({{ t.invoice }}) {{ money(t.bagian) }}</template>.
                Termin yang belum dibayar dibatalkan.</p>
        </section>
        <p v-if="closed" class="notice">Program Closed; perubahan terkunci.</p>

        <form v-if="mode === 'keputusan' && refund.status === 'menunggu' && canApprove && !closed" ref="form" class="panel stack" @submit.prevent="saveKeputusan">
            <h2>Keputusan <span class="req" aria-hidden="true">*</span></h2>
            <fieldset class="konf-opsi"><legend class="sr-only">Keputusan</legend>
                <label class="chk"><input v-model="keputusan.keputusan" type="radio" name="keputusan" value="setujui" /> <span><b>Setujui</b> <span class="muted">refund lanjut ke Finance untuk ditransfer</span></span></label>
                <label class="chk"><input v-model="keputusan.keputusan" type="radio" name="keputusan" value="tolak" /> <span><b>Tolak</b> <span class="muted">kembali ke Sales/Marketing untuk diperbaiki sesuai alasan</span></span></label>
            </fieldset>
            <label>Catatan <span v-if="keputusan.keputusan === 'tolak'" class="req" aria-hidden="true">*</span><textarea v-model="keputusan.catatan" maxlength="300" rows="2" :required="keputusan.keputusan === 'tolak'" placeholder="Wajib bila ditolak" /></label>
            <p v-for="e in errors(keputusan)" :key="e" class="error" role="alert">{{ e }}</p>
            <button v-if="!returnToList" class="primary" :disabled="keputusan.processing || confirming">Simpan Keputusan</button>
        </form>

        <form v-if="mode === 'perbaiki' && refund.status === 'ditolak' && canAjukan && !closed" ref="form" class="panel stack" @submit.prevent="savePerbaiki">
            <h2>Perbaiki dan ajukan ulang</h2>
            <p v-if="lastReject" class="notice"><b>Ditolak</b> oleh {{ lastReject.oleh ?? '—' }} · {{ lastReject.waktu }}<br>Alasan: {{ lastReject.catatan }}</p>
            <label>Alasan refund <span class="req" aria-hidden="true">*</span><textarea v-model="perbaiki.alasan" maxlength="500" rows="2" required /></label>
            <label>Nominal tagihan <span class="req" aria-hidden="true">*</span><MoneyInput v-model="perbaiki.nominal" :max-digits="18" required /><small>Maksimal {{ money(maks) }} (nilai invoice).</small></label>
            <label>Catatan perbaikan <span class="req" aria-hidden="true">*</span><textarea v-model="perbaiki.catatan" maxlength="300" rows="2" required placeholder="Apa yang diperbaiki sesuai alasan penolakan" /></label>
            <p v-for="e in errors(perbaiki)" :key="e" class="error" role="alert">{{ e }}</p>
            <button v-if="!returnToList" class="primary" :disabled="perbaiki.processing || confirming">Ajukan ulang</button>
        </form>

        <form v-if="mode === 'proses' && refund.status === 'disetujui' && canManage && !closed" ref="form" class="panel stack" @submit.prevent="saveProses">
            <p class="hint-line top">Dana dikembalikan dengan transfer. Invoice tidak diedit dari sini; jurnal pengembalian dikerjakan Finance di akuntansi. Penyelesaian tidak dapat diedit.</p>
            <label>Nominal refund <span class="req" aria-hidden="true">*</span><MoneyInput v-model="proses.nominal_refund" :max-digits="18" required /><small>Sesuai S&amp;K, maksimal {{ money(refund.nominal_tagihan) }}.</small></label>
            <div class="form-grid"><label>Bank <span class="req" aria-hidden="true">*</span><input v-model="proses.bank" maxlength="50" required placeholder="mis. BCA" /></label><label>Nomor rekening <span class="req" aria-hidden="true">*</span><input v-model="proses.no_rekening" maxlength="30" inputmode="numeric" required /></label><label>Atas nama <span class="req" aria-hidden="true">*</span><input v-model="proses.atas_nama" maxlength="100" required /></label></div>
            <label>Keterangan<textarea v-model="proses.catatan" maxlength="500" placeholder="mis. dipotong biaya administrasi sesuai S&amp;K" /><small>Wajib diisi bila nominal refund kurang dari tagihan.</small></label>
            <label>Bukti transfer <span class="req" aria-hidden="true">*</span><small>PDF, JPG, PNG · maks. 5 MB</small><input type="file" accept=".pdf,.jpg,.jpeg,.png" required @change="proses.bukti = ($event.target as HTMLInputElement).files?.[0] || null" /></label>
            <p v-for="e in errors(proses)" :key="e" class="error" role="alert">{{ e }}</p>
            <button v-if="!returnToList" class="primary" :disabled="proses.processing || confirming">Selesaikan Refund</button>
        </form>
    </div>
</template>

<style scoped>
/* Ringkasan mengikuti .sum-row mockup: label kiri, nilai tebal rata kanan, baris ganjil berwarna. */
.summary > div { display: flex; justify-content: space-between; gap: 16px; padding: 8px 12px; border: 0; font-size: 13px; }
.summary > div:nth-child(odd) { background: var(--navy-50); }
.summary dt, .summary dd { padding: 0; border: 0; background: transparent; font-size: 13px; }
.summary dt { flex: none; color: var(--ink); font-weight: 400; }
.summary dd { min-width: 0; font-weight: 700; text-align: right; }
</style>
