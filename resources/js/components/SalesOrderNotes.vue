<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ConfirmDialog from './ConfirmDialog.vue';
import FileLink from './FileLink.vue';
import { appUrl } from '../composables/appUrl';
import { tglWaktu } from '../composables/tanggal';
import type { SoNotes } from '../types/salesOrder';
// Catatan Request Invoice dan komentar (SO-FR-28, SO-FR-29): detail SO, Add Invoicing, dan Lihat Invoice (readonly).
const props = defineProps<{ data: SoNotes; readonly?: boolean }>();
const dialog = ref<'' | 'catatan' | 'riwayat' | 'komentar'>('');
const kini = computed(() => props.data.versi[props.data.versi.length - 1]);
const bisa = computed(() => props.data.bisa && !props.readonly);
const catatan = useForm({ catatan: '' });
const komentar = useForm<{ komentar: string; file: File | null }>({ komentar: '', file: null });
function tulis() { catatan.clearErrors(); catatan.catatan = kini.value?.teks ?? ''; dialog.value = 'catatan'; }
function tambah() { komentar.reset(); komentar.clearErrors(); dialog.value = 'komentar'; }
// preserveState: isian Add Invoicing yang belum disimpan tidak hilang.
const opsi = { preserveScroll: true, preserveState: true, onSuccess: () => { dialog.value = ''; } };
const simpan = () => catatan.post(appUrl(`/sales-order/${props.data.id}/catatan`), opsi);
const kirim = () => komentar.post(appUrl(`/sales-order/${props.data.id}/komentar`), { ...opsi, forceFormData: true });
const pilih = (e: Event) => { komentar.file = (e.target as HTMLInputElement).files?.[0] ?? null; };
</script>
<template>
    <section class="panel so-cat" aria-label="Catatan Request Invoice">
        <div class="so-cat-h"><h2>Catatan Request Invoice</h2><span v-if="kini" class="muted">{{ data.versi.length > 1 ? 'diubah' : 'ditulis' }} {{ kini.nama || '—' }} · {{ tglWaktu(kini.waktu) }}</span>
            <span class="so-cat-act"><button v-if="data.versi.length > 1" type="button" class="btn btn-ghost sm" @click="dialog = 'riwayat'">Riwayat ({{ data.versi.length }} versi)</button><button v-if="bisa" type="button" class="btn btn-outline sm" @click="tulis">{{ kini ? 'Ubah catatan' : 'Tulis catatan' }}</button></span></div>
        <p class="so-cat-isi" :class="{ kosong: !kini }"><template v-if="kini">{{ kini.teks }}</template><span v-else class="muted">Belum ada catatan.{{ bisa ? ' Tulis request khusus customer (mis. backdate) agar Finance dan tim lain dapat mengecek.' : '' }}</span></p>
        <div class="so-kom"><b>Komentar</b> <span class="muted">{{ data.komentar.length || 'belum ada' }}</span>
            <div v-for="k in data.komentar" :key="k.id" class="so-kom-i"><span class="muted">{{ k.nama || '—' }} · {{ tglWaktu(k.waktu) }}</span><p>{{ k.teks }}</p><FileLink v-if="k.nama_file" :href="`/documents/so_komentar/${k.id}`" :name="k.nama_file" /></div>
            <button v-if="bisa" type="button" class="btn btn-ghost sm" @click="tambah">+ Tambah komentar</button></div>
        <ConfirmDialog v-if="dialog === 'catatan'" :title="`Catatan Request Invoice: ${data.nomor}`" confirm-label="Simpan" :busy="catatan.processing" @cancel="dialog = ''" @confirm="simpan">
            <label>Catatan<textarea v-model="catatan.catatan" rows="5" maxlength="1000" required placeholder="mis. Customer minta invoice bertanggal 30-11-2026 (backdate)"></textarea></label><small class="muted">Versi sebelumnya tetap tersimpan di riwayat. User lain melihat penanda di daftar Sales Order dan Invoicing.</small>
            <p v-for="e in catatan.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </ConfirmDialog>
        <ConfirmDialog v-else-if="dialog === 'riwayat'" :title="`Riwayat Catatan: ${data.nomor}`" info @cancel="dialog = ''">
            <ol class="so-hist" reversed><li v-for="(v, n) in [...data.versi].reverse()" :key="v.id"><span class="muted">{{ v.nama || '—' }} · {{ tglWaktu(v.waktu) }}{{ n ? '' : ' · berlaku' }}</span><p>{{ v.teks }}</p></li></ol>
        </ConfirmDialog>
        <ConfirmDialog v-else-if="dialog === 'komentar'" :title="`Komentar: ${data.nomor}`" confirm-label="Kirim" :busy="komentar.processing" @cancel="dialog = ''" @confirm="kirim">
            <label>Komentar<textarea v-model="komentar.komentar" rows="4" maxlength="1000" required placeholder="mis. Request backdate tidak dapat dipenuhi karena …"></textarea></label>
            <label>Lampiran (opsional)<input type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" @change="pilih" /></label><small class="muted">PDF, JPG, PNG, DOC/DOCX, XLS/XLSX, maks. 5 MB</small>
            <p v-for="e in komentar.errors" :key="e" class="error" role="alert">{{ e }}</p>
        </ConfirmDialog>
    </section>
</template>
<style scoped>
.so-cat-h { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
.so-cat-h h2 { margin: 0; padding: 0; border: 0; font-size: 15px; }
.so-cat-act { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; }
.so-cat-isi { margin: 8px 0 12px; padding: 8px 10px; background: var(--orange-50); border-left: 3px solid var(--orange-600); border-radius: 4px; white-space: pre-line; overflow-wrap: anywhere; }
.so-cat-isi.kosong { background: transparent; border-left-color: var(--line); }
.so-kom { border-top: 1px solid var(--line); padding-top: 10px; }
.so-kom-i { margin: 8px 0; padding-left: 10px; border-left: 2px solid var(--line); }
.so-kom-i p, .so-hist p { margin: 2px 0; white-space: pre-line; overflow-wrap: anywhere; }
</style>
