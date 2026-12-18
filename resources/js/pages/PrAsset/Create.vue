<script setup lang="ts">
// Add PR Assets (RE pr_asset add_pr): daftar rencana asset yang Disetujui dan belum ber-PR. Tombol + membuka baris isian (Tgl Dibutuhkan dan Dokumen Pendukung wajib);
// Qty dan Nilai PR terkunci karena dibaca server dari rencana. Satu permintaan multipart membuat PR dan menyimpan dokumen sekaligus.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Plan = { id: number; code_plan: string; nama_asset: string; dept_name: string; periode: string; coa: string; nm_coa: string; budget: string; qty: number; keterangan: string; approver: string | null; approved_at: string | null };
const props = defineProps<{ plans: Plan[]; today: string }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const keyword = ref('');
const size = ref(10);
const page = ref(1);
const open = ref<number | null>(null);
const row = reactive<{ tgl: string; file: File | null; error: string }>({ tgl: '', file: null, error: '' });
const form = useForm({ id_plan: 0, tgl_dibutuhkan: '', dokumen: null as File | null });
const filtered = computed(() => {
    const t = keyword.value.trim().toLowerCase();
    return t ? props.plans.filter(p => `${p.code_plan} ${p.nama_asset} ${p.dept_name} ${p.coa} ${p.nm_coa} ${p.approver ?? ''}`.toLowerCase().includes(t)) : props.plans;
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / size.value)));
const shown = computed(() => filtered.value.slice((page.value - 1) * size.value, page.value * size.value));
watch([keyword, size], () => { page.value = 1; });
function toggle(id: number) {
    open.value = open.value === id ? null : id;
    row.tgl = ''; row.file = null; row.error = ''; form.clearErrors();
}
const pick = (e: Event) => { row.file = (e.target as HTMLInputElement).files?.[0] ?? null; row.error = ''; };
const size5mb = (f: File) => `${(f.size / 1024 / 1024).toFixed(f.size < 1024 * 1024 ? 2 : 1)} MB`;
// Pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!row.file) return 'Dokumen pendukung wajib diunggah.';
    if (!row.tgl) return 'Tanggal dibutuhkan wajib diisi dengan tanggal yang valid.';
    if (row.tgl < props.today) return 'Tanggal dibutuhkan tidak boleh sebelum hari ini.';
    return '';
}
function submit(p: Plan) {
    row.error = check();
    if (row.error) return;
    form.id_plan = p.id; form.tgl_dibutuhkan = row.tgl; form.dokumen = row.file;
    return confirmation.form(form, 'post', '/pr-asset', { title: `Buat PR dari rencana ${p.code_plan}?`,
        text: 'PR akan menunggu approval Management. Qty dan Nilai PR mengikuti rencana asset dan tidak dapat diubah.', confirmLabel: 'Ya, buat PR' }, { forceFormData: true, preserveScroll: true });
}
const serverErrors = (): string[] => ['id_plan', 'tgl_dibutuhkan', 'dokumen', 'nomor'].map(k => (form.errors as Record<string, string>)[k]).filter(Boolean);
</script>

<template>
    <Head title="Add PR Assets" /><AppLayout title="PR Asset" full-width>
        <PageHead title="Add PR Assets"><Link class="btn btn-outline" :href="appUrl('/pr-asset')">Back</Link></PageHead>
        <p class="notice">Pilih rencana asset yang sudah disetujui (Finance dan Management) lalu buat PR-nya. Satu rencana hanya dapat memiliki satu PR aktif; bila PR ditolak atau dibatalkan, rencana muncul lagi di daftar ini.</p>
        <div class="batch-card">
            <div class="ap-bar">
                <label class="ap-search"><span>Live Search :</span><input v-model="keyword" type="search" maxlength="100" placeholder="Cari kode, nama barang, department, COA…" aria-label="Cari rencana asset" /></label>
                <label class="ap-size"><span>Records Per Page</span><select v-model.number="size"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
            </div>
            <div class="ap-wrap"><table class="ap-table">
                <colgroup><col class="w-no"><col><col class="w-dept"><col class="w-qty"><col class="w-by"><col class="w-date"><col class="w-opt"></colgroup>
                <thead><tr><th class="c">#</th><th>Nama Barang</th><th>Department</th><th class="c">Qty</th><th>Created By</th><th>Created Date</th><th class="c">Option</th></tr></thead>
                <tbody>
                    <tr v-if="!shown.length"><td colspan="7" class="empty">{{ plans.length ? 'Tidak ada rencana yang cocok.' : 'Tidak ada rencana asset yang siap dibuatkan PR.' }}</td></tr>
                    <template v-for="(p, i) in shown" :key="p.id">
                        <tr class="main" :class="{ on: open === p.id }">
                            <td class="c">{{ (page - 1) * size + i + 1 }}</td>
                            <td><b class="up">{{ p.nama_asset }}</b><small class="sub code">{{ p.code_plan }}</small></td>
                            <td class="up">{{ p.dept_name }}</td>
                            <td class="c">{{ p.qty }}</td>
                            <td>{{ p.approver || '—' }}</td>
                            <td>{{ tanggal(p.approved_at) }}</td>
                            <td class="c"><button type="button" class="ap-plus" :aria-expanded="open === p.id" :title="open === p.id ? 'Tutup' : 'Buka dan isi PR'" :aria-label="`${open === p.id ? 'Tutup' : 'Buka'} rencana ${p.code_plan}`" @click="toggle(p.id)">{{ open === p.id ? '−' : '+' }}</button></td>
                        </tr>
                        <tr v-if="open === p.id" class="child">
                            <td colspan="7">
                                <div class="ap-card">
                                    <section class="ap-sec">
                                        <h3>Detail rencana</h3>
                                        <div class="ap-facts">
                                            <div><span>Budget</span><b>{{ rupiah(Number(p.budget)) }}</b></div>
                                            <div><span>Rencana Beli</span><b>{{ p.periode }}</b></div>
                                            <div class="coa"><span>COA</span><b>{{ p.coa }} - {{ p.nm_coa }}</b></div>
                                            <div class="ket"><span>Keterangan</span><b>{{ p.keterangan || '—' }}</b></div>
                                        </div>
                                    </section>
                                    <section class="ap-sec">
                                        <h3>Data PR</h3>
                                        <div class="ap-fill">
                                            <div class="fld"><label :for="`pa-qty-${p.id}`">Qty</label><input :id="`pa-qty-${p.id}`" :value="p.qty" readonly aria-readonly="true" /></div>
                                            <div class="fld"><label :for="`pa-nilai-${p.id}`">Nilai PR</label><input :id="`pa-nilai-${p.id}`" :value="rupiah(Number(p.budget))" readonly aria-readonly="true" /></div>
                                            <div class="fld"><label :for="`pa-tgl-${p.id}`"><span>Tgl Dibutuhkan <i aria-hidden="true">*</i></span></label>
                                                <input :id="`pa-tgl-${p.id}`" v-model="row.tgl" type="date" :min="today" required aria-required="true" @input="row.error = ''" /></div>
                                            <div class="fld grow"><label :for="`pa-doc-${p.id}`"><span>Dokumen Pendukung <i aria-hidden="true">*</i></span></label>
                                                <div class="ap-file" :class="{ has: row.file }">
                                                    <input :id="`pa-doc-${p.id}`" type="file" required aria-required="true" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" @change="pick" />
                                                    <span class="pick" aria-hidden="true">Pilih file</span>
                                                    <span class="name" :title="row.file?.name">{{ row.file ? row.file.name : 'Belum ada file dipilih' }}</span>
                                                    <small v-if="row.file" class="size">{{ size5mb(row.file) }}</small>
                                                </div>
                                                <small class="hint">PDF, JPG, PNG, DOC(X), atau XLS(X). Maksimal 5 MB.</small>
                                            </div>
                                            <button type="button" class="ap-go" :disabled="confirming || form.processing" title="Tambahkan PR" aria-label="Tambahkan PR" @click="submit(p)">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
                                                <span>Buat PR</span></button>
                                        </div>
                                        <p v-if="row.error" class="error" role="alert">{{ row.error }}</p>
                                        <p v-for="m in serverErrors()" :key="m" class="error" role="alert">{{ m }}</p>
                                    </section>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table></div>
            <div class="ap-foot">
                <span>Menampilkan {{ filtered.length ? (page - 1) * size + 1 : 0 }}–{{ Math.min(page * size, filtered.length) }} dari {{ filtered.length }} data</span>
                <span class="ap-pager"><button type="button" :disabled="page <= 1" @click="page--">Sebelumnya</button><b>{{ page }} / {{ pages }}</b><button type="button" :disabled="page >= pages" @click="page++">Berikutnya</button></span>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.ap-bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.ap-search, .ap-size { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.ap-search input { width: 320px; max-width: 100%; margin: 0; }
.ap-size select { width: 76px; margin: 0; }
.ap-wrap { overflow-x: auto; }
.ap-table { width: 100%; min-width: 860px; border-collapse: collapse; table-layout: fixed; }
.ap-table .w-no { width: 56px; } .ap-table .w-dept { width: 22%; } .ap-table .w-qty { width: 70px; } .ap-table .w-by { width: 16%; } .ap-table .w-date { width: 130px; } .ap-table .w-opt { width: 80px; }
.ap-table th { padding: 10px 12px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.ap-table td { padding: 12px; border-bottom: 1px solid var(--line); vertical-align: middle; overflow-wrap: anywhere; }
.ap-table .c { text-align: center; }
.ap-table .up { text-transform: uppercase; }
.ap-table .sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); font-weight: 400; }
.ap-table .empty { padding: 28px; text-align: center; color: var(--ink-70); }
.ap-table tr.on td { background: var(--navy-50); border-bottom-color: transparent; }
.ap-table tr.child > td { padding: 0 16px 16px; background: var(--navy-50); }
.ap-plus { box-sizing: border-box; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid var(--navy); border-radius: 6px; background: #fff; color: var(--navy); font-size: 18px; line-height: 1; font-weight: 700; cursor: pointer; }
.ap-plus:hover, .ap-plus[aria-expanded='true'] { background: var(--navy); color: #fff; }

.ap-card { display: grid; gap: 14px; padding: 16px; background: #fff; border: 1px solid var(--line); border-radius: 10px; }
.ap-sec h3 { margin: 0 0 10px; font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--navy); }
.ap-facts { display: grid; grid-template-columns: 1fr 1fr 2fr; gap: 10px; }
.ap-facts > div { display: grid; gap: 2px; align-content: start; padding: 10px 14px; background: var(--navy-50); border-radius: 8px; }
.ap-facts .ket { grid-column: 1 / -1; }
.ap-facts span { font-size: 12px; color: var(--ink-70); }
.ap-facts b { font-size: 14px; overflow-wrap: anywhere; }
.ap-facts > div:first-child b { color: var(--navy); }

.ap-fill { display: grid; grid-template-columns: 90px 170px 180px minmax(240px, 1fr) auto; gap: 14px; align-items: start; }
.fld { display: grid; gap: 5px; min-width: 0; align-content: start; }
.fld label { font-size: 12px; font-weight: 600; color: var(--ink-70); white-space: nowrap; }
.fld label i { color: #C0392B; font-style: normal; }
.fld input { margin: 0; width: 100%; height: 44px; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.fld .hint { font-size: 11px; color: var(--ink-70); }
.ap-file { position: relative; display: flex; align-items: center; gap: 10px; height: 44px; padding: 0 10px 0 6px; background: #fff; border: 1px solid #6F7F94; border-radius: 8px; min-width: 0; }
.ap-file:hover { border-color: var(--navy); }
.ap-file:focus-within { outline: 2px solid var(--navy); outline-offset: 2px; }
.ap-file input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
.ap-file .pick { flex: none; padding: 6px 12px; border-radius: 6px; background: var(--navy-50); color: var(--navy); font-size: 13px; font-weight: 600; }
.ap-file .name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; color: var(--ink-70); }
.ap-file.has .name { color: var(--ink); font-weight: 600; }
.ap-file .size { flex: none; font-size: 11px; color: var(--ink-70); }
.ap-go { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 44px; margin-top: 21px; padding: 0 18px; border: 0; border-radius: 8px; background: #1B7F4B; color: #fff; font-weight: 600; cursor: pointer; white-space: nowrap; }
.ap-go:hover:not(:disabled) { background: #17623A; }
.ap-go:disabled { opacity: .6; cursor: not-allowed; }

.ap-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 16px; font-size: 13px; color: var(--ink-70); }
.ap-pager { display: inline-flex; align-items: center; gap: 10px; }
.ap-pager button { padding: 6px 12px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-weight: 600; cursor: pointer; }
.ap-pager button:disabled { opacity: .5; cursor: not-allowed; }
@media (max-width: 1100px) { .ap-fill { grid-template-columns: 1fr 1fr; } .fld.grow { grid-column: 1 / -1; } .ap-go { grid-column: 1 / -1; margin-top: 0; } .ap-facts { grid-template-columns: 1fr 1fr; } .ap-facts .coa { grid-column: 1 / -1; } }
</style>
