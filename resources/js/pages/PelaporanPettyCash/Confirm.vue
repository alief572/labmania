<script setup lang="ts">
// Konfirmasi Pelaporan Petty Cash sebelum Ajukan (RE expense_petty_cash pelaporan/confirm): ringkasan, Kontrol Saldo Petty Cash (saldo seharusnya dari server, saldo fisik diisi user,
// selisih + peringatan), panel per pencatatan dengan preview jurnal. Selisih ≠ 0 wajib beralasan.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import PettyCashReview from '../../components/PettyCashReview.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { rp, type Pelaporan } from '../../types/pettyCash';

const props = defineProps<{ pelaporan: Pelaporan }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ saldo_petty_cash: '', alasan_selisih: '' });
const error = ref('');
const k = computed(() => props.pelaporan.kontrol);
const fisik = computed(() => Number(String(form.saldo_petty_cash).replace(/,/g, '')));
const filled = computed(() => String(form.saldo_petty_cash).trim() !== '' && Number.isFinite(fisik.value));
const selisih = computed(() => (filled.value ? Math.round((fisik.value - Number(k.value.saldo)) * 100) / 100 : null));
const err = (key: string) => (form.errors as Record<string, string>)[key];

function submit() {
    error.value = '';
    if (!filled.value || fisik.value < 0) { error.value = 'Saldo Petty Cash wajib diisi angka 0 atau lebih (maksimal 13 digit, 2 desimal).'; return; }
    if (selisih.value !== 0 && !form.alasan_selisih.trim()) { error.value = `Alasan wajib diisi karena saldo petty cash berbeda dari saldo seharusnya (selisih ${selisih.value}).`; return; }
    return confirmation.form(form, 'post', `/petty-cash-pelaporan/${props.pelaporan.id}/ajukan`, { title: `Ajukan pelaporan ${props.pelaporan.no_pelaporan}?`,
        text: selisih.value === 0 ? 'Status akan berubah menjadi "Waiting Approval" dan pencatatan terkait tidak dapat diedit.' : `Ada selisih saldo ${rp(selisih.value)}. Approver akan memeriksa selisih ini.`, confirmLabel: 'Ya, ajukan' }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Ajukan ${pelaporan.no_pelaporan}`" /><AppLayout title="Pelaporan Petty Cash" full-width>
        <PageHead :title="`Ajukan Pelaporan ${pelaporan.no_pelaporan}`" :description="pelaporan.master"><Link class="btn btn-ghost" :href="appUrl('/petty-cash-pelaporan')">← Kembali</Link></PageHead>
        <PettyCashReview :p="pelaporan" />
        <form class="batch-card cf-box" @submit.prevent="submit">
            <h3>Kontrol Saldo Petty Cash</h3>
            <div class="cf-calc">
                <div><span>Total Budget (plafon)</span><b>{{ rp(k.budget) }}</b></div>
                <div><span>− Grand Total pelaporan ini</span><b>{{ rp(k.grand_total) }}</b></div>
                <div><span>− Pengeluaran lain belum di-refill</span><b>{{ rp(k.lain) }}</b></div>
                <div class="eq"><span>= Saldo seharusnya</span><b>{{ rp(k.saldo) }}</b></div>
            </div>
            <div class="cf-in">
                <label class="fld"><span>Saldo Petty Cash (hitung fisik) <i aria-hidden="true">*</i></span><DecimalMoneyInput v-model="form.saldo_petty_cash" :max-digits="13" :decimals="2" aria-label="Saldo petty cash hitung fisik" /></label>
                <div class="fld"><span>Selisih</span><div class="cf-sel" :class="selisih === null ? '' : selisih === 0 ? 'ok' : 'diff'">{{ selisih === null ? '—' : selisih === 0 ? 'Sesuai' : rp(selisih) }}</div></div>
            </div>
            <p v-if="selisih !== null && selisih !== 0" class="cf-warn" role="alert"><b>Peringatan:</b> uang fisik {{ selisih < 0 ? 'kurang' : 'lebih' }} dari saldo seharusnya. Jelaskan penyebab selisih; Dept Head Finance akan memeriksanya saat approval.</p>
            <label v-if="selisih !== null && selisih !== 0" class="fld"><span>Alasan selisih <i aria-hidden="true">*</i></span><textarea v-model="form.alasan_selisih" rows="2" maxlength="500" placeholder="Mengapa saldo berbeda?" :aria-invalid="!!err('alasan_selisih')" /></label>
            <p v-if="error || err('saldo_petty_cash') || err('alasan_selisih') || err('id')" class="error" role="alert">{{ error || err('saldo_petty_cash') || err('alasan_selisih') || err('id') }}</p>
            <div class="cf-foot"><Link class="btn btn-outline" :href="appUrl('/petty-cash-pelaporan')">Kembali</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Ajukan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.cf-box { margin-top: 16px; padding: 16px; display: grid; gap: 14px; }
.cf-box h3 { margin: 0; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--navy); }
.cf-calc { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.cf-calc div { display: grid; gap: 2px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 6px; background: #fff; }
.cf-calc span { font-size: 12px; color: var(--ink-70); } .cf-calc .eq { background: var(--navy-50); border-color: var(--navy); } .cf-calc b { color: var(--navy); }
.cf-in { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; } .fld textarea { margin: 0; width: 100%; }
.cf-sel { display: flex; align-items: center; min-height: 44px; padding: 0 12px; border-radius: 6px; background: #E9EDF3; font-weight: 700; color: var(--navy); }
.cf-sel.ok { background: #E3F3EA; color: #1F6B4F; } .cf-sel.diff { background: #FFF1D0; color: #6B4A00; }
.cf-warn { margin: 0; padding: 10px 14px; background: #FFF8E8; border: 1px solid #E8CF8E; border-left: 4px solid #D99A1E; border-radius: 6px; color: #6B4A00; }
.cf-foot { display: flex; justify-content: flex-end; gap: 8px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .cf-calc, .cf-in { grid-template-columns: 1fr; } }
</style>
