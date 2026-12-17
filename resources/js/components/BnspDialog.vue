<script setup lang="ts">
// Sertifikasi LSP / BNSP (MON-FR-08): diisi dari Monitoring Peserta; sertifikatnya diterbitkan lembaga, sistem hanya mencatat.
import { useForm } from '@inertiajs/vue3';
import ConfirmDialog from './ConfirmDialog.vue';
import { useConfirmedMutation } from '../composables/confirmedMutation';
import type { OpsParticipant } from '../types/operations';
const props = defineProps<{ peserta: OpsParticipant }>();
const emit = defineEmits<{ close: []; saved: [] }>();
const x = props.peserta;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ lsp: x.sertifikat_lsp || x.lsp || '', skema: x.skema || '', metode: x.metode || '', hasil: x.hasil || 'belum', no_sertifikat_bnsp: x.no_sertifikat_bnsp || '', berlaku_sampai: x.sertifikat_berlaku || x.tgl_habis_sertifikat || '',
    tgl_terima_bnsp: x.tgl_terima_bnsp || '', tgl_kirim_bnsp: x.tgl_kirim_bnsp || '', id_card: x.id_card || 'belum', bukti: null as File | null });
const save = () => confirmation.form(form, 'post', `/manage-peserta/peserta/${x.id}/bnsp`, { title: `Simpan sertifikasi ${x.nama}?`, text: 'Perubahan dicatat dalam riwayat peserta.' }, { forceFormData: true, preserveScroll: true, onSuccess: () => emit('saved') });
</script>
<template>
    <ConfirmDialog title="Sertifikasi LSP / BNSP" :busy="form.processing || confirming" @cancel="emit('close')" @confirm="save">
        <p>{{ x.nama }}</p>
        <div class="form-grid">
            <label>LSP<input v-model="form.lsp" maxlength="100" /></label>
            <label>Skema<input v-model="form.skema" maxlength="150" /></label>
            <label>Metode<select v-model="form.metode"><option value="">Belum diisi</option><option value="ukom">Uji Kompetensi</option><option value="porto">Portofolio</option></select></label>
            <label>Hasil<select v-model="form.hasil"><option value="belum">Belum diuji</option><option value="kompeten">Kompeten</option><option value="belum_kompeten">Belum Kompeten</option></select></label>
            <label>No. Sertifikat BNSP<input v-model="form.no_sertifikat_bnsp" maxlength="60" /></label>
            <label>Berlaku sampai<input v-model="form.berlaku_sampai" type="date" /></label>
            <label>Diterima dari LSP<input v-model="form.tgl_terima_bnsp" type="date" /></label>
            <label>Dikirim ke peserta<input v-model="form.tgl_kirim_bnsp" type="date" /></label>
            <label>ID Card<select v-model="form.id_card"><option value="belum">Belum</option><option value="sudah">Sudah</option></select></label>
            <label>File BNSP PDF/JPG/PNG, maks. 5 MB<input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="form.bukti = ($event.target as HTMLInputElement).files?.[0] || null" /></label>
        </div>
        <p v-for="e in form.errors" :key="e" class="error" role="alert">{{ e }}</p>
    </ConfirmDialog>
</template>
