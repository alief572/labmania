<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import { appUrl } from '../composables/appUrl';
import { money, type Order } from '../types/salesOrder';
import { useConfirmedMutation } from '../composables/confirmedMutation';
const props = defineProps<{ so: Order; kepada: string; count: number; total: string }>();
const form = useForm({ catatan: '' });
const asking = ref(false);
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const warning = ref(false);
const save = () => { if (props.so.tagihan?.kurang.length) warning.value = true; else asking.value = true; };
const kirim = () => confirmation.form(form, 'post', `/sales-order/${props.so.id}/siap-invoice`, {
    title: `Tandai ${props.so.nomor} Siap invoice?`, text: `${props.kepada}: ${props.count} peserta Deal, ${money(props.total)}. Status Siap invoice tidak dapat dibatalkan.`,
    confirmLabel: 'Ya, siap invoice', danger: true,
}, { preserveScroll: true, onSuccess: () => { asking.value = false; } });
</script>
<template>
    <button type="button" :disabled="confirming || form.processing" @click="save">Siap dibuatkan invoice</button>
    <ConfirmDialog v-if="asking" :title="`Siap dibuatkan invoice: ${so.nomor}`" confirm-label="Lanjut" :busy="confirming || form.processing" @cancel="asking = false" @confirm="kirim">
        <p>{{ kepada }}: {{ count }} peserta Deal, {{ money(total) }}.</p>
        <label v-if="!so.ada_catatan">Catatan Request Invoice (opsional)<textarea v-model="form.catatan" rows="3" maxlength="1000" placeholder="mis. Customer minta invoice bertanggal akhir bulan (backdate)"></textarea><small class="muted">Dapat diubah nanti di detail SO; setiap perubahan tersimpan di riwayat.</small></label>
    </ConfirmDialog>
    <ConfirmDialog v-if="warning && so.tagihan" title="Data tagihan belum lengkap" info @cancel="warning = false">
        <p>{{ so.nomor }} belum bisa ditandai Siap invoice. Lengkapi di {{ so.tagihan.master }} ({{ so.tagihan.nama }}):</p>
        <ul><li v-for="k in so.tagihan.kurang" :key="k">{{ k }}</li></ul>
        <Link class="btn btn-outline" :href="appUrl(so.tagihan.url)">Lengkapi di {{ so.tagihan.master }}</Link>
    </ConfirmDialog>
    <p v-for="error in form.errors" :key="error" class="error" role="alert">{{ error }}</p>
</template>
