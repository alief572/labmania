<script setup lang="ts">
import ConfirmDialog from './ConfirmDialog.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useConfirmedMutation } from '../composables/confirmedMutation';
// Close PR (PRD-FR-12): alasan wajib, PR hilang dari daftar dan antrean, tidak ada buka kembali.
const props = withDefaults(defineProps<{ id: number; label: string; base?: string }>(), { base: '/pr-departemen' });
const emit = defineEmits<{ cancel: [] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ alasan: '' });
const error = ref('');
function send() {
    error.value = '';
    if (!form.alasan.trim()) { error.value = 'Alasan closing wajib diisi'; return; }
    return confirmation.form(form, 'post', `${props.base}/${props.id}/close`, { title: `Close PR ${props.label}?`,
        text: 'PR hilang dari daftar dan antrean approval, dan tidak dapat dibuka kembali.', confirmLabel: 'Ya, close', danger: true }, { onSuccess: () => emit('cancel') });
}
</script>

<template>
    <ConfirmDialog :title="`Closing PR ${label}`" confirm-label="Close PR" danger :busy="form.processing || confirming" @cancel="emit('cancel')" @confirm="send">
        <label class="pr-close">Alasan closing <span class="req">*</span>
            <textarea v-model="form.alasan" class="input" rows="4" maxlength="1000" placeholder="Mengapa PR ini ditutup?" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" />
        </label>
        <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
    </ConfirmDialog>
</template>

<style scoped>
.pr-close { display: grid; gap: 6px; font-weight: 600; }
</style>
