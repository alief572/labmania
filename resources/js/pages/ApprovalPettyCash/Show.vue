<script setup lang="ts">
// Review Approval Pelaporan Petty Cash (RE expense_petty_cash approval/view): ringkasan, kontrol saldo (Dept Head Finance wajib memeriksa selisih), panel pencatatan dengan evidence,
// preview jurnal "dibentuk saat Approve", info refill Request Payment, lalu Approve atau Reject (alasan 10-500 karakter).
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import PettyCashReview from '../../components/PettyCashReview.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { rp, type Pelaporan } from '../../types/pettyCash';

const props = defineProps<{ pelaporan: Pelaporan; canDecide: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const rejecting = ref(false);
const form = useForm({ alasan: '' });
const approveForm = useForm({});
const error = ref('');
const diff = computed(() => props.pelaporan.selisih_saldo !== null && Number(props.pelaporan.selisih_saldo) !== 0);

function approve() {
    return confirmation.form(approveForm, 'post', `/approval/petty-cash/${props.pelaporan.id}/setuju`, { title: `Setujui pelaporan ${props.pelaporan.no_pelaporan}?`,
        text: `Jurnal beban dibentuk dan dokumen refill ${rp(props.pelaporan.grand_total)} dikirim ke Request Payment. Keputusan tidak bisa diubah.${diff.value ? ` Perhatian: ada selisih saldo ${rp(props.pelaporan.selisih_saldo)}.` : ''}`,
        confirmLabel: 'Ya, setujui' }, { preserveScroll: true });
}
function reject() {
    error.value = '';
    const n = form.alasan.trim().length;
    if (n < 10 || n > 500) { error.value = 'Alasan penolakan wajib diisi 10 sampai 500 karakter.'; return; }
    // Dialog alasan sudah menjadi konfirmasi (Submit Reject); tidak ada Swal kedua.
    form.post(appUrl(`/approval/petty-cash/${props.pelaporan.id}/tolak`), { preserveScroll: true, onSuccess: () => { rejecting.value = false; } });
}
</script>

<template>
    <Head :title="`Approval ${pelaporan.no_pelaporan}`" /><AppLayout title="Approval Pelaporan Petty Cash" full-width>
        <PageHead :title="`Approval Pelaporan ${pelaporan.no_pelaporan}`" :description="pelaporan.master"><Link class="btn btn-ghost" :href="appUrl('/approval/petty-cash')">← Kembali</Link></PageHead>
        <p v-if="diff" class="ar-warn" role="alert"><b>Perhatian:</b> ada selisih saldo petty cash. Dept Head Finance wajib memeriksa selisih ini sebelum memutuskan.</p>
        <PettyCashReview :p="pelaporan" journal-note="Preview jurnal (dibentuk saat Approve)" />
        <p v-if="pelaporan.status === 'waiting'" class="notice ar-note">Setelah disetujui, dokumen refill senilai {{ rp(pelaporan.grand_total) }} masuk ke Request Payment untuk mengisi kembali kas petty cash.</p>
        <div v-if="canDecide" class="ar-foot">
            <Link class="btn btn-outline" :href="appUrl('/approval/petty-cash')">Kembali</Link>
            <button type="button" class="btn btn-danger" :disabled="confirming" @click="rejecting = true; form.alasan = ''; error = ''">Reject</button>
            <button type="button" class="btn btn-accent" :disabled="confirming || approveForm.processing" @click="approve">Approve</button>
        </div>
        <p v-else-if="pelaporan.status === 'waiting'" class="notice ar-note">Anda tidak dapat memutuskan pelaporan ini (bukan approver yang ditunjuk, pembuat pelaporan, atau tanpa hak Approve).</p>

        <ConfirmDialog v-if="rejecting" :title="`Tolak pelaporan ${pelaporan.no_pelaporan}`" confirm-label="Submit Reject" danger :busy="form.processing || confirming" @cancel="rejecting = false" @confirm="reject">
            <label class="ar-reason">Alasan penolakan <span class="req">*</span>
                <textarea v-model="form.alasan" rows="4" maxlength="500" placeholder="Minimal 10 karakter" :aria-invalid="!!(error || form.errors.alasan)" @input="error = ''" /></label>
            <small class="ar-count">{{ form.alasan.length }}/500</small>
            <p v-if="error || form.errors.alasan" class="error" role="alert">{{ error || form.errors.alasan }}</p>
        </ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
.ar-warn { margin: 0 0 12px; padding: 12px 16px; background: #FFF8E8; border: 1px solid #E8CF8E; border-left: 4px solid #D99A1E; border-radius: 6px; color: #6B4A00; }
.ar-note { margin-top: 14px; }
.ar-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
.ar-reason { display: grid; gap: 6px; font-weight: 600; } .ar-reason textarea { width: 100%; margin: 0; }
.ar-count { display: block; text-align: right; color: var(--ink-70); }
</style>
