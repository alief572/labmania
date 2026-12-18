<script setup lang="ts">
// Proses approval Pengajuan Periodik (RE pengajuan_rutin approval_form): tabel item read-only dengan dokumen dan rekening; toggle Approve atau Reject per item (Reject wajib alasan),
// tombol Approve semua dan Reject semua (alasan umum). Setiap item menunggu wajib diputuskan; keputusan tidak dapat diubah.
import { appUrl } from '../../composables/appUrl';
import { useLeaveGuard } from '../../composables/leaveGuard';
import { periodeLabel } from '../../composables/periode';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Item = { id: number; no_item: string; nama: string; coa: string; jadwal: string | null; budget: string; nilai: string; keterangan: string | null; bank: string; no_rekening: string; nama_rekening: string; status: string;
    reject_ket: string | null; revisi_dari: string | null; doc: { name: string; href: string } | null; chain: { no: string; note: string | null }[] };
const props = defineProps<{ batch: { id: number; no_doc: string; dept_name: string; periode: string; tanggal_doc: string; nilai_total: string; nama: string | null; items: Item[] }; canDecide: boolean; canApprove: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const waiting = computed(() => props.batch.items.filter(i => i.status === 'W'));
const decided = computed(() => props.batch.items.filter(i => i.status !== 'W'));
const dec = reactive<Record<number, { d: '' | 'A' | 'R'; note: string }>>(Object.fromEntries(waiting.value.map(i => [i.id, { d: '', note: '' }])));
const umum = ref('');
const error = ref('');
const snap = () => JSON.stringify([waiting.value.map(i => dec[i.id]), umum.value]);
const initial = snap();
const guard = useLeaveGuard(() => snap() !== initial);
const form = useForm<Record<string, any>>({ decisions: {}, umum: '' });
const nA = computed(() => waiting.value.filter(i => dec[i.id].d === 'A').length);
const nR = computed(() => waiting.value.filter(i => dec[i.id].d === 'R').length);
const nNone = computed(() => waiting.value.length - nA.value - nR.value);
const status = computed(() => (nNone.value ? 'Belum semua diputuskan' : nA.value && nR.value ? 'Partially Approved' : nR.value ? 'Rejected' : 'Approved'));
const num = (v: string | number) => Number(v) || 0;
const err = (k: string) => (form.errors as Record<string, string>)[k];
function all(d: 'A' | 'R') { for (const i of waiting.value) { dec[i.id].d = d; if (d === 'A') dec[i.id].note = ''; } error.value = ''; }
function set(i: Item, d: 'A' | 'R') { dec[i.id].d = d; if (d === 'A') dec[i.id].note = ''; error.value = ''; }
function check(): string {
    if (nNone.value) return `Masih ada ${nNone.value} item yang belum diputuskan.`;
    for (const i of waiting.value) if (dec[i.id].d === 'R' && !dec[i.id].note.trim() && !umum.value.trim()) return `Alasan reject wajib diisi untuk ${i.no_item} (atau isi alasan umum).`;
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.decisions = Object.fromEntries(waiting.value.map(i => [i.id, { d: dec[i.id].d, note: dec[i.id].d === 'R' ? dec[i.id].note : '' }]));
    form.umum = nR.value ? umum.value : '';
    guard.release();
    return confirmation.form(form, 'post', `/approval/pengajuan-periodik/${props.batch.id}`, { title: 'Simpan keputusan?', text: `${nA.value} item disetujui dan ${nR.value} ditolak. Keputusan tidak bisa diubah.`, confirmLabel: 'Ya, simpan keputusan' },
        { preserveScroll: true, onError: () => guard.arm() });
}
</script>

<template>
    <Head :title="`Proses ${batch.no_doc}`" /><AppLayout title="Approval Pengajuan Periodik" full-width>
        <PageHead :title="`Proses Approval ${batch.no_doc}`" :description="`${batch.dept_name} · periode ${periodeLabel(batch.periode)} · diajukan ${batch.nama || '—'} · ${tanggal(batch.tanggal_doc)}`">
            <Link class="btn btn-ghost" :href="appUrl('/approval/pengajuan-periodik')">← Kembali ke daftar approval</Link>
        </PageHead>
        <p v-if="!canDecide" class="notice"><span>{{ canApprove ? 'Anda mengajukan batch ini sendiri sehingga tidak dapat memutuskannya. Minta approver lain.' : 'Anda hanya dapat melihat batch ini; tidak punya hak Approve pada menu ini (Role & Permission).' }}</span></p>
        <form class="batch-card ps-form" @submit.prevent="save">
            <div class="ps-bulk" v-if="canDecide">
                <button type="button" class="btn btn-outline" @click="all('A')">Approve semua</button>
                <button type="button" class="btn btn-outline danger" @click="all('R')">Reject semua</button>
                <label v-if="nR" class="ps-umum"><span>Alasan reject umum</span><input v-model="umum" maxlength="1000" placeholder="Dipakai untuk item reject yang alasannya kosong" /></label>
            </div>
            <div class="ps-wrap"><table class="ps-table">
                <thead><tr><th>No. Item</th><th>Deskripsi</th><th>Jadwal</th><th class="r">Budget</th><th class="r">Perkiraan biaya</th><th>Keterangan</th><th>Dokumen</th><th>Bank</th><th>Keputusan</th></tr></thead>
                <tbody>
                    <tr v-for="i in waiting" :key="i.id" :class="{ rej: dec[i.id].d === 'R' }">
                        <td class="nw"><b class="code">{{ i.no_item }}</b><small v-if="i.revisi_dari" class="sub">Revisi dari {{ i.revisi_dari }}</small></td>
                        <td class="wide">{{ i.nama }}<small class="sub">{{ i.coa }}</small><small v-for="c in i.chain" :key="c.no" class="sub bad">{{ c.no }} ditolak: {{ c.note }}</small></td>
                        <td class="nw">{{ i.jadwal }}</td><td class="r nw">{{ num(i.budget).toLocaleString('id-ID') }}</td><td class="r nw"><b>{{ num(i.nilai).toLocaleString('id-ID') }}</b></td>
                        <td>{{ i.keterangan }}</td>
                        <td class="nw"><a v-if="i.doc" class="ps-view" :href="appUrl(i.doc.href) + '?preview=1'" target="_blank" rel="noopener" :title="i.doc.name">Lihat</a><span v-else class="muted">—</span></td>
                        <td>{{ i.bank }}<small class="sub">{{ i.no_rekening }} · {{ i.nama_rekening }}</small></td>
                        <td class="dec">
                            <div class="ps-seg" role="group" :aria-label="`Keputusan ${i.no_item}`"><button type="button" :class="{ ok: dec[i.id].d === 'A' }" :aria-pressed="dec[i.id].d === 'A'" :disabled="!canDecide" @click="set(i, 'A')">Approve</button>
                                <button type="button" :class="{ no: dec[i.id].d === 'R' }" :aria-pressed="dec[i.id].d === 'R'" :disabled="!canDecide" @click="set(i, 'R')">Reject</button></div>
                            <input v-if="dec[i.id].d === 'R'" v-model="dec[i.id].note" maxlength="1000" placeholder="Alasan reject" :aria-label="`Alasan reject ${i.no_item}`" />
                        </td>
                    </tr>
                    <tr v-for="i in decided" :key="i.id" class="done"><td class="nw"><b class="code">{{ i.no_item }}</b></td><td>{{ i.nama }}</td><td class="nw">{{ i.jadwal }}</td><td class="r nw">{{ num(i.budget).toLocaleString('id-ID') }}</td>
                        <td class="r nw">{{ num(i.nilai).toLocaleString('id-ID') }}</td><td>{{ i.keterangan }}</td><td></td><td></td><td>{{ i.status === 'A' ? 'Sudah disetujui' : `Sudah ditolak: ${i.reject_ket}` }}</td></tr>
                </tbody>
            </table></div>
            <div class="ps-sum"><span>Disetujui <b>{{ nA }}</b></span><span>Ditolak <b>{{ nR }}</b></span><span>Belum diputuskan <b>{{ nNone }}</b></span><span>Status batch <b>{{ status }}</b></span><span>Total {{ rupiah(num(batch.nilai_total)) }}</span></div>
            <p v-if="error" class="error ps-pad" role="alert">{{ error }}</p>
            <p v-if="err('decisions')" class="error ps-pad" role="alert">{{ err('decisions') }}</p>
            <p v-if="err('id')" class="error ps-pad" role="alert">{{ err('id') }}</p>
            <div class="ps-foot"><Link class="btn btn-outline" :href="appUrl('/approval/pengajuan-periodik')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="!canDecide || confirming || form.processing">Simpan keputusan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.ps-form { padding: 16px; margin-top: 14px; }
.ps-bulk { display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.ps-umum { display: grid; gap: 4px; flex: 1; min-width: 240px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.ps-umum input { margin: 0; width: 100%; }
.ps-wrap { overflow-x: auto; }
.ps-table { width: 100%; min-width: 1300px; border-collapse: collapse; }
.ps-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; white-space: nowrap; }
.ps-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.ps-table .r { text-align: right; } .ps-table .nw { white-space: nowrap; } .ps-table .wide { min-width: 220px; }
.ps-table .sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); font-weight: 400; } .ps-table .bad { color: #9C2636; }
.ps-table tr.done td { background: #F6F8FB; color: var(--ink-70); }
.ps-table tr.rej td { background: #FBEDEF; }
.ps-table td.dec { min-width: 200px; }
.ps-table td.dec input { margin: 8px 0 0; width: 100%; }
.ps-seg { display: inline-flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
.ps-seg button { min-height: 34px; padding: 4px 14px; border: 0; background: #fff; color: var(--navy); font-size: 13px; font-weight: 600; cursor: pointer; }
.ps-seg button.ok { background: #17623A; color: #fff; } .ps-seg button.no { background: #9C2636; color: #fff; }
.ps-seg button:disabled { opacity: .5; cursor: not-allowed; }
.ps-view { box-sizing: border-box; display: inline-flex; align-items: center; min-height: 30px; padding: 3px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; }
.ps-view:hover, .ps-view:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.ps-sum { display: flex; flex-wrap: wrap; gap: 8px 24px; margin-top: 14px; font-size: 13px; color: var(--ink-70); }
.ps-sum b { color: var(--ink); }
.ps-pad { margin: 12px 0 0; }
.ps-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
</style>
