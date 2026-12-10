<script setup lang="ts">
// Form item budget satu departemen (BP-FR-07 – BP-FR-12): edit di layar, lalu "Ajukan n perubahan" menghasilkan BG pending; master baru berubah setelah disetujui.
// Perbandingan di layar hanya untuk menghitung jumlah perubahan; server menghitung ulang dan memvalidasi semuanya.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import MoneyInput from '../../components/MoneyInput.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Master = { id: number; coa: string; coa_label: string; nama: string; tipe: 'bulan' | 'tahun'; tanggal: string; nilai: string; masa_berlaku: number; masa_awal: number; aktif: number; used: number;
    status: string; status_label: string; rej: { no: string; note: string } | null };
type Row = { id: number | null; coa: string; coa_label: string; nama: string; tipe: 'bulan' | 'tahun'; tanggal: string; nilai: string; masa_berlaku: number; masa_awal: number; aktif: number;
    used: number; status: string; status_label: string; rej: Master['rej'] };
const props = defineProps<{ dept: number; deptName: string; nextBg: string; pending: { no: string; count: number } | null; rows: Master[] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const locked = computed(() => props.pending !== null);
const blank = (): Row => ({ id: null, coa: '', coa_label: '', nama: '', tipe: 'bulan', tanggal: '1', nilai: '', masa_berlaku: 0, masa_awal: 0, aktif: 1, used: 0, status: 'baru', status_label: 'Baru', rej: null });
const original = props.rows.map(r => ({ ...r }));
const draft = ref<Row[]>(props.rows.length ? props.rows.map(r => ({ ...r })) : [blank()]);
type Payload = { id: number | null; coa: string; nama: string; tipe: string; tanggal: string; nilai: string; masa_berlaku: number; masa_awal: number; aktif: number };
const form = useForm({ rows: [] as Payload[] });
const message = ref('');

const num = (v: string | number) => Number(String(v).replace(/\./g, '').replace(/,/g, '')) || 0;
// "MM/DD/YYYY" <-> nilai <input type="date"> (YYYY-MM-DD); tahunnya tidak bermakna, jadwal tahunan hanya memakai bulan dan tanggal.
const toIso = (t: string) => { const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(t); return m ? `${m[3]}-${m[1]}-${m[2]}` : ''; };
const fromIso = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v); return m ? `${m[2]}/${m[3]}/${m[1]}` : ''; };
const blankNew = (r: Row) => r.id === null && !r.nama.trim() && num(r.nilai) <= 0;
const FIELDS = ['coa', 'nama', 'tipe', 'tanggal', 'masa_berlaku', 'masa_awal', 'aktif'] as const;
function changed(r: Row): boolean {
    if (blankNew(r)) return false;
    if (r.id === null) return true;
    const o = original.find(x => x.id === r.id);
    if (!o) return false;
    return FIELDS.some(k => String(o[k]).trim() !== String(r[k]).trim()) || Math.abs(num(o.nilai) - num(r.nilai)) >= 0.005;
}
const count = computed(() => draft.value.filter(changed).length);
const total = computed(() => draft.value.filter(r => r.aktif && !blankNew(r)).reduce((s, r) => s + num(r.nilai), 0));

const add = () => { if (draft.value.length < 300) draft.value.push(blank()); };
const drop = (i: number) => { draft.value.splice(i, 1); if (!draft.value.length) draft.value.push(blank()); };
const toggle = (r: Row) => { r.aktif = r.aktif ? 0 : 1; };
const reset = () => { draft.value = original.length ? original.map(r => ({ ...r })) : [blank()]; message.value = ''; form.clearErrors(); };
function setTipe(r: Row, tipe: 'bulan' | 'tahun') { r.tipe = tipe; r.tanggal = tipe === 'bulan' ? '1' : ''; }
function setMasa(r: Row, v: 'selalu' | 'terbatas') { r.masa_berlaku = v === 'selalu' ? 0 : Math.max(1, r.masa_berlaku || 1); }

function check(): string {
    const rows = draft.value.filter(r => !blankNew(r));
    if (!rows.length) return 'Isi minimal satu item budget sebelum mengajukan.';
    for (const r of rows) {
        if (!r.nama.trim()) return 'Nama barang / jasa wajib diisi.';
        if (num(r.nilai) <= 0) return `Perkiraan biaya "${r.nama.trim()}" harus lebih dari 0.`;
        if (r.masa_berlaku > 0 && r.masa_berlaku < r.used + (r.id === null ? r.masa_awal : 0)) return `Masa berlaku "${r.nama.trim()}" tidak boleh kurang dari ${r.used} kali.`;
        if (!r.coa) return `Post pengeluaran "${r.nama.trim()}" wajib dipilih.`;
    }
    return '';
}
function submit() {
    message.value = check();
    if (message.value) return;
    if (!count.value) { message.value = 'Tidak ada perubahan untuk disimpan.'; return; }
    form.rows = draft.value.map(r => ({ id: r.id, coa: r.coa, nama: r.nama, tipe: r.tipe, tanggal: r.tanggal, nilai: String(num(r.nilai)), masa_berlaku: r.masa_berlaku, masa_awal: r.masa_awal, aktif: r.aktif }));
    return confirmation.form(form, 'post', `/budget-periodik/${props.dept}`, { title: `Ajukan ${count.value} perubahan?`,
        text: `Perubahan diajukan sebagai ${props.nextBg} dan baru berlaku setelah disetujui di Approval Perubahan Budget. Selama menunggu, form ini terkunci.`, confirmLabel: 'Ajukan' });
}
</script>

<template>
    <Head :title="`Budget Periodik — ${deptName}`" /><AppLayout title="Budget Periodik" full-width>
        <PageHead :title="`Budget Pembayaran Periodik — ${deptName}`" :description="`Perubahan akan diajukan sebagai ${nextBg}`">
            <Link class="btn btn-ghost" :href="appUrl('/budget-periodik')">← Kembali</Link>
        </PageHead>
        <p v-if="pending" class="notice" role="status"><span>Masih ada perubahan <b>{{ pending.no }}</b> ({{ pending.count }} perubahan) yang menunggu <Link :href="appUrl('/approval/perubahan-budget')">Approval Perubahan Budget</Link>. Form dikunci sampai diputuskan.</span></p>
        <p v-if="!rows.length && !pending" class="notice">Departemen ini belum punya budget. Isi item di bawah lalu ajukan.</p>
        <form class="stack" @submit.prevent="submit">
            <section class="panel bpf">
                <div class="bpf-wrap"><table class="bpf-table">
                    <thead><tr><th class="c">#</th><th class="coa">Post Pengeluaran</th><th class="nm">Nama Barang / Jasa</th><th>Bulanan / Tahunan</th><th>Jadwal</th><th class="r">Perkiraan Biaya (Rp)</th><th class="masa">Masa Berlaku</th><th>Status</th><th class="c">Aksi</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in draft" :key="i" :class="{ off: r.id !== null && !r.aktif, dirty: changed(r) }">
                            <td class="c">{{ i + 1 }}</td>
                            <td><CoaPicker v-model="r.coa" v-model:label="r.coa_label" url="/budget-periodik/coa" :disabled="locked" :aria-label="`Post pengeluaran baris ${i + 1}`" /></td>
                            <td><textarea v-model="r.nama" rows="2" maxlength="500" :disabled="locked" :aria-label="`Nama baris ${i + 1}`" /></td>
                            <td><select :value="r.tipe" :disabled="locked" :aria-label="`Tipe baris ${i + 1}`" @change="setTipe(r, ($event.target as HTMLSelectElement).value as 'bulan' | 'tahun')"><option value="bulan">Bulanan</option><option value="tahun">Tahunan</option></select></td>
                            <td>
                                <input v-if="r.tipe === 'bulan'" v-model="r.tanggal" type="number" min="1" max="31" :disabled="locked" placeholder="Tanggal" :aria-label="`Tanggal bayar baris ${i + 1}`" />
                                <input v-else type="date" :value="toIso(r.tanggal)" :disabled="locked" :aria-label="`Tanggal bayar baris ${i + 1}`" @input="r.tanggal = fromIso(($event.target as HTMLInputElement).value)" />
                                <small class="bpf-sub">{{ r.tipe === 'bulan' ? 'Tiap bulan, tanggal ke-n' : 'Tiap tahun, pada tanggal ini' }}</small>
                            </td>
                            <td class="r"><MoneyInput v-model="r.nilai" :max-digits="15" :disabled="locked" :aria-label="`Perkiraan biaya baris ${i + 1}`" /></td>
                            <td class="masa">
                                <div class="bpf-seg" role="group" :aria-label="`Masa berlaku baris ${i + 1}`">
                                    <button type="button" :class="{ on: r.masa_berlaku === 0 }" :aria-pressed="r.masa_berlaku === 0" :disabled="locked" @click="setMasa(r, 'selalu')">Selalu</button>
                                    <button type="button" :class="{ on: r.masa_berlaku > 0 }" :aria-pressed="r.masa_berlaku > 0" :disabled="locked" @click="setMasa(r, 'terbatas')">Terbatas</button>
                                </div>
                                <div v-if="r.masa_berlaku > 0" class="bpf-limit">
                                    <label><span>Berlaku</span><span class="in"><input v-model.number="r.masa_berlaku" type="number" min="1" :disabled="locked" :aria-label="`Jumlah pembayaran baris ${i + 1}`" /><em>kali</em></span></label>
                                    <label v-if="r.id === null"><span>Sudah dibayar</span><span class="in"><input v-model.number="r.masa_awal" type="number" min="0" :disabled="locked" :aria-label="`Sudah dibayar baris ${i + 1}`" /><em>kali</em></span></label>
                                    <p v-else class="bpf-used">Terpakai <b>{{ r.used }}</b> dari {{ r.masa_berlaku }} kali</p>
                                </div>
                                <label v-else-if="r.id === null" class="bpf-limit bpf-solo"><span>Sudah dibayar</span><span class="in"><input v-model.number="r.masa_awal" type="number" min="0" :disabled="locked" :aria-label="`Sudah dibayar baris ${i + 1}`" /><em>kali</em></span></label>
                            </td>
                            <td><span class="badge" :class="r.status === 'aktif' ? 'st-disetujui' : r.status === 'baru' ? 'st-menunggu' : 'st-batal'">{{ r.id === null ? 'Baru' : r.aktif ? (r.status === 'selesai' ? 'Selesai' : 'Aktif') : 'Nonaktif' }}</span>
                                <small v-if="r.rej" class="bpf-sub bad">Pembayaran ditolak {{ r.rej.no }}</small></td>
                            <td class="c">
                                <button v-if="r.id === null" type="button" class="bpf-del" title="Hapus baris" :aria-label="`Hapus baris ${i + 1}`" :disabled="locked" @click="drop(i)">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6" /></svg></button>
                                <button v-else type="button" class="btn btn-outline sm" :disabled="locked" @click="toggle(r)">{{ r.aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </td>
                        </tr>
                    </tbody>
                </table></div>
                <div class="bpf-foot"><button type="button" :disabled="locked" @click="add">+ Tambah Item</button><p class="bpf-total">Budget item aktif: <b>{{ rupiah(total) }}</b> <small>(campuran bulanan dan tahunan)</small></p></div>
                <p v-if="message" class="error" role="alert">{{ message }}</p>
                <p v-for="(m, k) in form.errors" :key="k" class="error" role="alert">{{ m }}</p>
                <div class="form-actions"><button type="button" class="btn btn-outline" :disabled="locked || confirming || !count" @click="reset">Batalkan perubahan</button>
                    <button type="submit" class="btn btn-primary primary" :disabled="locked || confirming || form.processing || !count">Ajukan {{ count }} perubahan</button></div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.bpf { margin-top: 14px; }
.bpf-wrap { overflow-x: auto; padding-bottom: 150px; margin-bottom: -150px; }
.bpf-table { width: 100%; min-width: 1260px; border-collapse: collapse; }
.bpf-table th { padding: 9px 8px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.bpf-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
.bpf-table .c { text-align: center; width: 56px; } .bpf-table th.coa { width: 22%; } .bpf-table th.nm { width: 20%; } .bpf-table .r { text-align: right; width: 170px; }
.bpf-table tr.dirty td { background: #FFFBEF; }
.bpf-table tr.off td { opacity: .65; }
.bpf-table input, .bpf-table select, .bpf-table textarea { width: 100%; margin: 0; }
.bpf-sub { display: block; margin-top: 3px; font-size: 11px; color: var(--ink-70); }
.bpf-sub.bad { color: #9C2636; }
.bpf-table th.masa, .bpf-table td.masa { width: 270px; min-width: 260px; }
.bpf-seg { display: inline-flex; width: 100%; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: #fff; }
.bpf-seg button { flex: 1; padding: 8px 10px; border: 0; background: transparent; font-weight: 600; font-size: 13px; color: var(--navy); cursor: pointer; }
.bpf-seg button + button { border-left: 1px solid var(--line); }
.bpf-seg button.on { background: var(--navy); color: #fff; }
.bpf-seg button:disabled { cursor: not-allowed; opacity: .6; }
.bpf-limit { display: grid; gap: 8px; margin-top: 8px; padding: 10px 12px; background: #F6F8FB; border: 1px solid var(--line); border-radius: 8px; }
.bpf-limit label { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.bpf-limit label > span:first-child { white-space: nowrap; }
.bpf-limit .in { display: inline-flex; align-items: center; gap: 6px; font-weight: 400; }
.bpf-limit .in input { width: 76px; min-width: 76px; flex: none; text-align: right; }
.bpf-limit .in em { font-style: normal; color: var(--ink-70); white-space: nowrap; }
.bpf-solo { margin-top: 8px; display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.bpf-solo > span:first-child { white-space: nowrap; }
.bpf-used { grid-column: 1 / -1; margin: 0; font-size: 12px; color: var(--ink-70); }
.bpf-used b { color: var(--navy); }
.bpf-del { display: inline-grid; place-items: center; width: 34px; height: 34px; padding: 0; border: 1px solid #E3B4BA; border-radius: 8px; background: #fff; color: #9C2636; cursor: pointer; }
.bpf-del:hover:not(:disabled) { background: #FBEDEF; border-color: #9C2636; }
.bpf-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 12px; flex-wrap: wrap; }
.bpf-total { margin: 0; }
.bpf-total small { color: var(--ink-70); }
.form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
</style>
