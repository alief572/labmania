<script setup lang="ts">
// Form Input Transportasi (RE expense transport_form): No Dokumen, Tanggal, COA, blok Berangkat (No. Polisi, KM Awal), blok Pulang (Keperluan, Rute, Bensin, Tol, Parkir, Transport/Lain-Lain,
// KM Akhir, Dokumen, Keterangan). Total Transport dan Total KM hanya pratinjau; server menghitung ulang. Dipakai untuk tambah dan edit.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type T = { id: number; no_doc: string; tgl_doc: string; nopol: string; km_awal: number; km_akhir: number; rute: string; keperluan: string; bensin: string; tol: string; parkir: string; lainnya: string;
    coa: string; nm_coa: string; keterangan: string | null; bukti: { name: string; href: string } };
const props = defineProps<{ transport: T | null; today: string }>();
const edit = !!props.transport;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const t = props.transport;
const form = useForm<Record<string, any>>({ tgl_doc: t?.tgl_doc?.slice(0, 10) ?? props.today, coa: t?.coa ?? '', nopol: t?.nopol ?? '', km_awal: t ? String(t.km_awal) : '', km_akhir: t ? String(t.km_akhir) : '',
    keperluan: t?.keperluan ?? '', rute: t?.rute ?? '', bensin: t?.bensin ?? '', tol: t?.tol ?? '', parkir: t?.parkir ?? '', lainnya: t?.lainnya ?? '', keterangan: t?.keterangan ?? '', bukti: null as File | null });
const coaLabel = ref(t ? `${t.coa} - ${t.nm_coa}` : '');
const error = ref('');
const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const total = computed(() => ['bensin', 'tol', 'parkir', 'lainnya'].reduce((s, k) => s + num(form[k]), 0));
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['total', 'bukti', 'nomor', 'id'].map(k => err(k)).filter(Boolean));
const pick = (e: Event) => { form.bukti = (e.target as HTMLInputElement).files?.[0] ?? null; error.value = ''; };

// Urutan dan pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.tgl_doc) return 'Tanggal wajib diisi dengan tanggal yang valid.';
    if (form.tgl_doc > props.today) return 'Tanggal tidak boleh lebih dari hari ini.';
    if (!form.coa) return 'COA wajib dipilih.';
    if (!form.nopol.trim()) return 'No. Polisi tidak boleh kosong.';
    if (form.km_awal === '' || num(form.km_awal) < 0) return 'KM Awal harus angka bulat tidak negatif (maksimal 7 digit).';
    if (form.km_akhir === '' || num(form.km_akhir) < 0) return 'KM Akhir harus angka bulat tidak negatif (maksimal 7 digit).';
    if (num(form.km_akhir) < num(form.km_awal)) return 'KM Akhir tidak boleh lebih kecil dari KM Awal.';
    if (!form.rute.trim()) return 'Rute tidak boleh kosong.';
    if (!form.keperluan.trim()) return 'Keperluan tidak boleh kosong.';
    if (total.value <= 0) return 'Total transport harus lebih besar dari 0.';
    if (!edit && !form.bukti) return 'Dokumen bukti wajib diunggah.';
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    return confirmation.form(form, 'post', edit ? `/transport/${t!.id}` : '/transport', { title: edit ? 'Simpan perubahan transportasi?' : 'Simpan transportasi?',
        text: 'Catatan dapat diajukan lewat Pengajuan Transportasi setelah disimpan.', confirmLabel: 'Ya, simpan' }, { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head :title="edit ? `Edit Transportasi ${t!.no_doc}` : 'Tambah Transportasi'" /><AppLayout title="Input Transportasi" full-width>
        <PageHead :title="edit ? `Edit Transportasi ${t!.no_doc}` : 'Tambah Transportasi'"><Link class="btn btn-outline" :href="appUrl('/transport')">Batal</Link></PageHead>
        <form class="batch-card tr-form" @submit.prevent="save">
            <div class="tr-grid">
                <label class="fld"><span>No Dokumen</span><input :value="t?.no_doc ?? ''" readonly placeholder="Automatic" aria-readonly="true" /></label>
                <label class="fld"><span>Tanggal <i aria-hidden="true">*</i></span><input v-model="form.tgl_doc" type="date" :max="today" required placeholder="Tanggal Dokumen" :aria-invalid="!!err('tgl_doc')" /><small v-if="err('tgl_doc')" class="error">{{ err('tgl_doc') }}</small></label>
                <div class="fld"><span>COA <i aria-hidden="true">*</i></span><CoaPicker v-model="form.coa" v-model:label="coaLabel" url="/transport/coa" required aria-label="COA transportasi" /><small v-if="err('coa')" class="error">{{ err('coa') }}</small></div>
            </div>

            <fieldset class="tr-box tr-go">
                <legend>BERANGKAT :</legend>
                <div class="tr-grid">
                    <label class="fld"><span>No. Polisi</span><input v-model="form.nopol" maxlength="15" required placeholder="Nomor Polisi" :aria-invalid="!!err('nopol')" /><small v-if="err('nopol')" class="error">{{ err('nopol') }}</small></label>
                    <label class="fld"><span>KM. Awal</span><input v-model="form.km_awal" inputmode="numeric" maxlength="7" required placeholder="KM Awal" :aria-invalid="!!err('km_awal')" /><small v-if="err('km_awal')" class="error">{{ err('km_awal') }}</small></label>
                </div>
            </fieldset>

            <fieldset class="tr-box tr-back">
                <legend>PULANG :</legend>
                <div class="tr-grid">
                    <label class="fld"><span>Keperluan</span><input v-model="form.keperluan" maxlength="255" required placeholder="keperluan" :aria-invalid="!!err('keperluan')" /><small v-if="err('keperluan')" class="error">{{ err('keperluan') }}</small></label>
                    <label class="fld"><span>Rute</span><input v-model="form.rute" maxlength="150" required placeholder="Rute" :aria-invalid="!!err('rute')" /><small v-if="err('rute')" class="error">{{ err('rute') }}</small></label>
                    <div class="fld"><span>Bensin</span><DecimalMoneyInput v-model="form.bensin" :max-digits="13" :decimals="2" placeholder="Bensin" aria-label="Bensin" /><small v-if="err('bensin')" class="error">{{ err('bensin') }}</small></div>
                    <div class="fld"><span>Tol</span><DecimalMoneyInput v-model="form.tol" :max-digits="13" :decimals="2" placeholder="Tol" aria-label="Tol" /><small v-if="err('tol')" class="error">{{ err('tol') }}</small></div>
                    <div class="fld"><span>Parkir</span><DecimalMoneyInput v-model="form.parkir" :max-digits="13" :decimals="2" placeholder="Parkir" aria-label="Parkir" /><small v-if="err('parkir')" class="error">{{ err('parkir') }}</small></div>
                    <div class="fld"><span>Transport / Lain-Lain</span><DecimalMoneyInput v-model="form.lainnya" :max-digits="13" :decimals="2" placeholder="Lain-Lain" aria-label="Transport atau lain-lain" /><small v-if="err('lainnya')" class="error">{{ err('lainnya') }}</small></div>
                    <label class="fld"><span>KM. Akhir</span><input v-model="form.km_akhir" inputmode="numeric" maxlength="7" required placeholder="KM Akhir" :aria-invalid="!!err('km_akhir')" /><small v-if="err('km_akhir')" class="error">{{ err('km_akhir') }}</small></label>
                    <div class="fld"><span>Dokumen</span>
                        <div class="tr-file" :class="{ has: form.bukti }"><input type="file" accept=".pdf,.jpg,.jpeg,.png" aria-label="Dokumen bukti" @change="pick" /><span class="pick" aria-hidden="true">Pilih file</span><span class="name">{{ form.bukti ? form.bukti.name : 'Belum ada file dipilih' }}</span></div>
                        <a v-if="edit" :href="appUrl(t!.bukti.href)" class="file-dl code">{{ t!.bukti.name }}</a></div>
                    <label class="fld tr-full"><span>Keterangan</span><input v-model="form.keterangan" maxlength="250" placeholder="Keterangan" /></label>
                </div>
            </fieldset>

            <p v-if="error" class="error tr-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error tr-pad" role="alert">{{ m }}</p>
            <div class="tr-foot"><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan</button><Link class="btn btn-outline" :href="appUrl('/transport')">Batal</Link></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.tr-form { padding: 16px; }
.tr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.tr-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.tr-box { margin: 18px 0 0; padding: 12px 16px 16px; border: 1px solid; border-radius: 6px; min-width: 0; }
.tr-box legend { padding: 0 6px; font-size: 13px; font-weight: 700; color: var(--ink); }
.tr-go { border-color: #008D4C; }
.tr-back { border-color: #F39C12; }
.tr-file { position: relative; display: flex; align-items: center; gap: 10px; height: 44px; padding: 0 10px 0 6px; background: #fff; border: 1px solid #6F7F94; border-radius: 8px; min-width: 0; }
.tr-file:hover { border-color: var(--navy); }
.tr-file:focus-within { outline: 2px solid var(--navy); outline-offset: 2px; }
.tr-file input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
.tr-file .pick { flex: none; padding: 6px 12px; border-radius: 6px; background: var(--navy-50); color: var(--navy); font-size: 13px; font-weight: 600; }
.tr-file .name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; font-weight: 400; color: var(--ink-70); }
.tr-file.has .name { color: var(--ink); font-weight: 600; }
.tr-pad { margin: 12px 0 0; }
.tr-foot { display: flex; justify-content: flex-start; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .tr-grid { grid-template-columns: 1fr; } }
</style>
