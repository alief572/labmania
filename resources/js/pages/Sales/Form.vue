<script setup lang="ts">
import TutorialButton from "../../components/TutorialButton.vue";
import { appUrl } from '../../composables/appUrl';
import CostingSimulation from "../../components/CostingSimulation.vue";
import MoneyInput from "../../components/MoneyInput.vue";
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import UbahJadwalDialog from '../../components/UbahJadwalDialog.vue';
import CancelProgramDialog from '../../components/CancelProgramDialog.vue';
import { calc, combine, rupiah, rupiahInput, costQuantity } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { finalizeConfirmation } from '../../composables/salesFinalize';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
type Cost = { id_rate: number | null; tipe: 'fixed' | 'variable'; item: string; id_satuan: number; nama_satuan: string | null; harga: number | string; is_manual: number | boolean };
type Program = { ubah_jadwal?: boolean; reschedulable?: boolean; id: number | null; nomor: string; status: string; closed_date: string | null; jenis: string; id_master_program: number | ''; id_customer: string; id_trainer: number | ''; id_asisten: number | ''; tgl_mulai: string; tgl_selesai: string; waktu: string; lokasi: string; jam_pembelajaran: number | string; durasi_hari: number; target_peserta: number; harga_jual_peserta: number | string; target_profit: number | string; biaya: Cost[]; lokasi_sama?: boolean | number; is_gratis?: boolean | number; alasan_gratis?: string | null };
type Master = { id: number; nomor: string; judul: string; durasi_hari?: number; jam_pembelajaran: number; target_peserta: number; harga_jual_peserta: string; target_profit: string; biaya: Cost[] };
// Satu Master Program dalam penjualan (PJ-FR-32): jadwal, tim, harga, dan biayanya sendiri.
type Part = { id_master_program: number | ''; judul?: string; tgl_mulai: string; tgl_selesai: string; jam_pembelajaran: number | string; id_trainer: number | ''; id_asisten: number | ''; harga_jual_peserta: number | string; target_profit: number | string; biaya: Cost[]; target_peserta: number | string; lokasi: string; waktu: string };
type Rate = { id: number; tipe: 'fixed' | 'variable'; item: string; id_satuan: number; nama_satuan: string; default_cost: string };
type Actual = { total_hpp: number; pendapatan: number; profit: number; margin: number };
const props = defineProps<{ program: Program; masters: Master[]; companies: { id_customer: string; name_customer: string }[]; trainers: { id: number; nama: string }[]; assistants: { id: number; nama: string; role: string | null }[]; rates: Rate[]; units: { id: number; nama: string }[]; can: { edit: boolean; approve: boolean; cancel: boolean }; jenisLocked: boolean; actual: { peserta: number; rencana: Actual; aktual: Actual } | null }>();
const money = (v: unknown) => Math.round(Number(v) || 0);
const cleanCosts = (list: Cost[]) => list.map((b) => ({ ...b, harga: money(b.harga) })) as Cost[];
const savedParts: Part[] = ((props.program as unknown as { masters?: Part[] }).masters ?? []).map((m) => ({ ...m, target_peserta: m.target_peserta ?? props.program.target_peserta, lokasi: m.lokasi ?? '', waktu: m.waktu ?? '', harga_jual_peserta: money(m.harga_jual_peserta), target_profit: money(m.target_profit), biaya: cleanCosts(m.biaya ?? []) }));
const form = useForm({ ...props.program, is_gratis: !!props.program.is_gratis, alasan_gratis: props.program.alasan_gratis ?? '', lokasi_sama: !(props.program.lokasi_sama === false || props.program.lokasi_sama === 0), harga_jual_peserta: money(props.program.harga_jual_peserta) as number | string, target_profit: money(props.program.target_profit) as number | string, biaya: cleanCosts(props.program.biaya) });
// parts = semua Master Program; field datar form.* (jadwal, tim, harga, biaya) memegang yang sedang tampil, seperti mockup pfStore/pfLoad.
const parts = ref<Part[]>(savedParts.length ? savedParts : []);
const current = ref(0);
const ACTIVE = ['id_master_program', 'tgl_mulai', 'tgl_selesai', 'jam_pembelajaran', 'id_trainer', 'id_asisten', 'harga_jual_peserta', 'target_profit', 'biaya', 'target_peserta'] as const;
// Lokasi dan waktu hanya milik Master Program bila centang "sama semua" dilepas (PJ-FR-39).
const activeKeys = (): string[] => (form.lokasi_sama ? [...ACTIVE] : [...ACTIVE, 'lokasi', 'waktu']);
const copy = (from: unknown, to: unknown) => activeKeys().forEach((k) => { (to as Record<string, unknown>)[k] = (from as Record<string, unknown>)[k]; });
function store() { if (parts.value.length) copy(form, parts.value[current.value]); }
function load(i: number) { store(); current.value = i; copy(parts.value[i], form); }
if (parts.value.length) copy(parts.value[0], form);
function toggleSama() { if (!form.lokasi_sama) parts.value.forEach((p) => { p.lokasi = form.lokasi ?? ''; p.waktu = form.waktu ?? ''; }); }
// Program gratis (PJ-FR-41): harga semua Master Program Rp0; centang dilepas = kembali ke harga Master Program.
function toggleGratis() {
    store();
    parts.value.forEach((p) => { p.harga_jual_peserta = form.is_gratis ? 0 : money(masterById(p.id_master_program)?.harga_jual_peserta); p.target_profit = form.is_gratis ? 0 : money(masterById(p.id_master_program)?.target_profit); });
    if (!form.is_gratis) form.alasan_gratis = '';
    if (parts.value.length) copy(parts.value[current.value], form);
}
const editable = props.program.status === 'draft' && !props.program.closed_date && props.can.edit;
const errors = computed(() => Object.values(form.errors));
const masterById = (id: number | '') => props.masters.find((m) => m.id === Number(id));
// Master Program pertama (penjualan baru): jadwal dan tim kosong, JP, harga, dan biaya disalin dari Master Program.
function source() {
    const m = masterById(form.id_master_program);
    if (!m || props.program.id) return;
    form.jam_pembelajaran = m.jam_pembelajaran; form.target_peserta = m.target_peserta; form.lokasi_sama = true;
    form.harga_jual_peserta = form.is_gratis ? 0 : money(m.harga_jual_peserta); form.target_profit = form.is_gratis ? 0 : money(m.target_profit);
    form.biaya = cleanCosts(m.biaya);
    parts.value = [{ id_master_program: m.id, judul: m.judul, tgl_mulai: '', tgl_selesai: '', jam_pembelajaran: m.jam_pembelajaran, id_trainer: '', id_asisten: '', harga_jual_peserta: form.harga_jual_peserta, target_profit: form.target_profit, biaya: form.biaya, target_peserta: form.target_peserta, lokasi: form.lokasi ?? '', waktu: form.waktu ?? '' }];
    current.value = 0;
}
// Dibuka dari Master Program Final (?master=): isi dari master itu, sama seperti memilih manual.
if (!props.program.id && props.program.id_master_program) source();
// Master Program tambahan (PJ-FR-32, [JUM-2]): tanggal, trainer, dan asisten kosong dan dipilih sendiri; JP dan costing disalin.
const addPick = ref<number | ''>('');
function addMaster() {
    const m = masterById(addPick.value); addPick.value = '';
    if (!m || !parts.value.length || parts.value.some((x) => Number(x.id_master_program) === m.id)) return;
    store();
    parts.value.push({ id_master_program: m.id, judul: m.judul, tgl_mulai: '', tgl_selesai: '', jam_pembelajaran: m.jam_pembelajaran, id_trainer: '', id_asisten: '', harga_jual_peserta: form.is_gratis ? 0 : money(m.harga_jual_peserta), target_profit: form.is_gratis ? 0 : money(m.target_profit), biaya: cleanCosts(m.biaya), target_peserta: m.target_peserta, lokasi: form.lokasi ?? '', waktu: form.waktu ?? '' });
    load(parts.value.length - 1);
}
function removeMaster(i: number) {
    if (parts.value.length < 2) return;
    store(); parts.value.splice(i, 1);
    load(Math.min(i === current.value ? 0 : current.value > i ? current.value - 1 : current.value, parts.value.length - 1));
}
const partDays = (p: Part) => (p.tgl_mulai && p.tgl_selesai ? Math.max(1, (Date.parse(p.tgl_selesai) - Date.parse(p.tgl_mulai)) / 86400000 + 1 || 1) : 1);
const usedIds = computed(() => parts.value.map((p) => Number(p.id_master_program)));
const addOptions = computed(() => props.masters.filter((m) => !usedIds.value.includes(m.id)));
const multi = computed(() => parts.value.length > 1);
// Hitungan per Master Program: biaya per hari memakai durasi Master Program itu (PJ-FR-32). Baris aktif dibaca dari form agar ikut terisi saat diketik.
const liveParts = computed<Part[]>(() => parts.value.map((p, i) => (i === current.value ? { ...p, id_trainer: form.id_trainer, id_asisten: form.id_asisten, jam_pembelajaran: form.jam_pembelajaran, target_peserta: form.target_peserta, ...(form.lokasi_sama ? {} : { lokasi: form.lokasi, waktu: form.waktu }), tgl_mulai: form.tgl_mulai, tgl_selesai: form.tgl_selesai, harga_jual_peserta: form.harga_jual_peserta, target_profit: form.target_profit, biaya: form.biaya } : p)));
const partCalc = (p: Part) => calc(partDays(p), p.target_peserta, rupiahInput(p.harga_jual_peserta), p.biaya.map((b) => ({ ...b, harga: rupiahInput(b.harga), satuan: b.nama_satuan })));
// Biaya per peserta tiap program dihitung pada 1 peserta, lalu digabung sebanding target masing-masing.
const programResult = computed(() => combine(liveParts.value.map((p) => {
    const c = calc(partDays(p), 1, 0, p.biaya.map((b) => ({ ...b, harga: rupiahInput(b.harga), satuan: b.nama_satuan })));
    return { fixed: c.fixed, varPer: c.varPer, harga: rupiahInput(p.harga_jual_peserta), target: Number(p.target_peserta) || 0 };
})));
const targetText = computed(() => (liveParts.value.length > 1 ? liveParts.value.map((p) => p.target_peserta || 0).join(' / ') : String(form.target_peserta)));
const programTarget = computed(() => liveParts.value.reduce((t, p) => t + rupiahInput(p.target_profit), 0));
// Summary Nilai Program [SNP] (PJ-FR-35): hanya tampilan, memakai hitungan per Master Program yang sama dengan PJ-FR-32.
const summaryRows = computed(() => liveParts.value.map((p) => {
    const c = partCalc(p), tp = p.target_profit === '' || p.target_profit == null ? null : rupiahInput(p.target_profit);
    return { p, c, harga: rupiahInput(p.harga_jual_peserta), tp };
}));
const summaryTotal = computed(() => {
    const r = summaryRows.value, sum = (f: (x: (typeof r)[number]) => number) => r.reduce((t, x) => t + f(x), 0);
    return { harga: sum((x) => x.harga), fixed: sum((x) => x.c.fixed), totalVar: sum((x) => x.c.totalVar), hpp: sum((x) => x.c.hpp), pendapatan: sum((x) => x.c.pendapatan), profit: sum((x) => x.c.profit), tp: r.some((x) => x.tp != null) ? sum((x) => x.tp ?? 0) : null };
});
const summarySchedule = computed(() => {
    const mulai = liveParts.value.map((p) => p.tgl_mulai).filter(Boolean).sort(), selesai = liveParts.value.map((p) => p.tgl_selesai).filter(Boolean).sort();
    return { mulai: mulai[0] ?? '', selesai: selesai[selesai.length - 1] ?? '', jp: liveParts.value.reduce((t, p) => t + (Number(p.jam_pembelajaran) || 0), 0) };
});
const margin = (profit: number, pendapatan: number) => (pendapatan > 0 ? `${(profit / pendapatan * 100).toFixed(1).replace('.', ',')}%` : '—');
const fmtTgl = (d?: string | null) => (d ? new Date(`${d.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const fmtRange = (a?: string | null, b?: string | null) => (!a ? '—' : !b || a === b ? fmtTgl(a) : `${fmtTgl(a)} – ${fmtTgl(b)}`);
const partRange = (p: Part) => (p.tgl_mulai ? fmtRange(p.tgl_mulai, p.tgl_selesai) : '');
const days = computed(() => Math.max(1, (Date.parse(form.tgl_selesai) - Date.parse(form.tgl_mulai)) / 86400000 + 1 || 1));
const result = computed(() => calc(days.value, form.target_peserta, rupiahInput(form.harga_jual_peserta), form.biaya.map((b) => ({ ...b, harga: rupiahInput(b.harga), satuan: b.nama_satuan }))));
const activeLabel = computed(() => (multi.value ? (masterById(form.id_master_program)?.nomor ?? '') : ''));
const pick = ref<Record<string, number | ''>>({ Event: '', Day: '', 'Peserta/Event': '', 'Peserta/Day': '' });
function addRate(unitName: string) {
    const r = props.rates.find((r) => r.id === Number(pick.value[unitName]) && r.nama_satuan === unitName); if (!r || form.biaya.some((b) => b.id_rate === r.id)) return;
    form.biaya.push({ id_rate: r.id, tipe: r.tipe, item: r.item, id_satuan: r.id_satuan, nama_satuan: r.nama_satuan, harga: Math.round(Number(r.default_cost)), is_manual: false }); pick.value[unitName] = '';
}
function costRows(category: 'fixed' | 'variable', unitName: string) {
    return form.biaya.map((b, i) => ({ b, i })).filter(({ b }) => b.tipe === category && (b.nama_satuan === unitName || (!b.nama_satuan && unitName === (category === 'fixed' ? 'Event' : 'Peserta/Event'))));
}
const defaultCost = (b: Cost) => { const r = b.id_rate ? props.rates.find((x) => x.id === b.id_rate) : null; return r ? Math.round(Number(r.default_cost)) : null; };
const defaultText = (b: Cost) => { if (b.is_manual) return 'Biaya lain (di luar Master Rate)'; const d = defaultCost(b); return d === null ? '' : `default ${rupiah(d)}${rupiahInput(b.harga) !== d ? ', diubah' : ''}`; };
function revealInvalid(event: Event) {
    if (event.target instanceof HTMLElement) event.target.closest('details')?.setAttribute('open', '');
}
function save() {
    store();
    const payload = parts.value.map((p) => ({ id_master_program: p.id_master_program, tgl_mulai: p.tgl_mulai, tgl_selesai: p.tgl_selesai, jam_pembelajaran: p.jam_pembelajaran, id_trainer: p.id_trainer, id_asisten: p.id_asisten, harga_jual_peserta: p.harga_jual_peserta, target_profit: p.target_profit, biaya: p.biaya }));
    (form as unknown as { masters: unknown }).masters = payload.map((row, i) => ({ ...row, target_peserta: parts.value[i].target_peserta, lokasi: form.lokasi_sama ? null : parts.value[i].lokasi, waktu: form.lokasi_sama ? null : parts.value[i].waktu }));
    // Target program = target Master Program terbesar; server menghitung ulang dari baris Master Program.
    form.transform((data) => ({ ...data, target_peserta: multi.value ? programResult.value.target : data.target_peserta }));
    return confirmation.form(form, props.program.id ? 'put' : 'post', props.program.id ? `/penjualan-program/${props.program.id}` : '/penjualan-program', { title: 'Simpan Draft Penjualan Program?', text: props.program.nomor || 'Nomor dibuat otomatis saat disimpan.' }, { preserveState: 'errors' });
}
const STATUS_LABEL: Record<string, string> = { draft: 'Draft', final: 'Final', batal: 'Batal' };
const isNew = !props.program.id;
const b2bProgram = computed(() => form.jenis === 'b2b');
const lockText = computed(() => props.program.status === 'final'
    ? 'Penjualan Program Final — terkunci. Buat Quotation dari menu Quotation (' + (b2bProgram.value ? 'ke Company penjualan' : 'ke Company atau Personal') + ') — persiapan invoice dengan peserta yang sudah fix.' + scheduleText.value
    : props.program.status === 'batal' ? 'Penjualan Program dibatalkan dan tidak dapat diubah.' : '');
const minusDays = (iso: string, n: number) => { const d = new Date(`${iso.slice(0, 10)}T00:00:00Z`); d.setUTCDate(d.getUTCDate() - n); return d.toISOString().slice(0, 10); };
// Kalimat jadwal mengikuti mockup lockInfo: Ubah jadwal sebelum ada quotation, Reschedule sampai H-7 setelahnya.
const scheduleText = computed(() => {
    const p = props.program;
    if (p.closed_date) return ' Program sudah Closed, jadi jadwal tidak dapat di-reschedule.';
    if (p.ubah_jadwal) return ' Belum ada quotation, jadi jadwal, trainer, dan asisten dapat diubah langsung lewat Ubah jadwal tanpa alasan dan evidence.';
    const batas = p.tgl_mulai ? fmtTgl(minusDays(p.tgl_mulai, 7)) : '';
    if (p.reschedulable) return batas ? ` Jadwal, trainer, dan asisten masih dapat diubah lewat Reschedule sampai ${batas} (H-7).` : ' Jadwal, trainer, dan asisten masih dapat diubah lewat Reschedule sampai H-7 tanggal mulai.';
    return batas ? ` Batas reschedule H-7 (${batas}) sudah lewat, jadi jadwal tidak dapat diubah lagi.` : ' Batas reschedule H-7 sudah lewat, jadi jadwal tidak dapat diubah lagi.';
});
const ubahJadwal = ref(false);
const transition = useForm({});
const cancelling = ref(false);
function status(kind: 'finalkan') {
    const r = multi.value ? programResult.value : result.value;
    const judul = multi.value ? parts.value.map((p) => masterById(p.id_master_program)?.judul ?? '').join(' + ') : (masterById(form.id_master_program)?.judul ?? '');
    return confirmation.form(transition, 'post', `/penjualan-program/${props.program.id}/${kind}`, finalizeConfirmation({
        nomor: props.program.nomor, judul, jenis: form.jenis, company: props.companies.find((c) => c.id_customer === form.id_customer)?.name_customer,
        masters: liveParts.value.map((p) => `${masterById(p.id_master_program)?.nomor ?? ''} ${rupiah(rupiahInput(p.harga_jual_peserta))}`),
        durasi: days.value, target: multi.value ? programResult.value.target : Number(form.target_peserta) || 0, harga: multi.value ? summaryTotal.value.harga : rupiahInput(form.harga_jual_peserta), pendapatan: r.pendapatan, hpp: r.hpp, profit: r.profit, bep: r.bep, gratis: form.is_gratis, alasan: form.alasan_gratis,
    }), { preserveState: 'errors' });
}
</script>
<template>
    <Head :title="program.nomor || 'Buat Penjualan Program'" />
    <AppLayout title="Penjualan Program" full-width>
        <div class="pf-formbar">
            <Link class="back-link" :href="appUrl('/penjualan-program')">← Kembali</Link>
            <h1>{{ program.nomor ? 'Penjualan Program ' + program.nomor : 'Buat Penjualan Program ' + (b2bProgram ? 'B2B' : 'Public') }}</h1>
            <span class="ref">PJ-FR-04 – PJ-FR-10</span>
            <TutorialButton />
        </div>
        <p v-if="lockText" class="notice">{{ lockText }}</p>
        <ul v-if="errors.length" class="error" role="alert"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
        <form class="sales-form" @submit.prevent="save" @invalid.capture="revealInvalid">
            <section class="csec" aria-labelledby="sales-header">
                <h2 id="sales-header" class="csec-h">Header</h2>
                <div class="grid3">
                    <label>No. penjualan<input :value="program.nomor || ''" placeholder="otomatis saat disimpan" readonly /></label>
                    <div><span class="field-label">Jenis penjualan</span><div class="static"><span class="tag">{{ form.jenis === 'b2b' ? 'B2B' : 'Public' }}</span><span v-if="!b2bProgram && form.is_gratis" class="tag tag-gratis">Gratis</span></div></div>
                    <div><span class="field-label">Status</span><div class="static"><span class="badge" :class="'st-' + program.status">{{ STATUS_LABEL[program.status] ?? program.status }}{{ program.closed_date ? ' · Closed' : '' }}</span></div></div>
                </div>
            </section>

            <section v-if="parts.length" class="csec pj-mps-block" aria-labelledby="sales-masters" data-tour="table">
                <h2 id="sales-masters" class="csec-h">Master Program <span class="muted">satu penjualan boleh berisi lebih dari satu Master Program; tanggal, Jam Pembelajaran, trainer, asisten (bagian 1) dan costing (bagian 2 – 4) diisi per Master Program. Klik nama Master Program untuk menampilkan isiannya.</span></h2>
                <div class="table-wrap">
                    <table class="pj-mps">
                        <caption class="sr-only">Master Program dalam penjualan</caption>
                        <thead><tr><th>Master Program</th><th>Jadwal &amp; tim</th><th class="money">Harga jual / peserta</th><th class="money">HPP</th><th class="money">Profit</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody>
                            <tr v-for="(p, i) in liveParts" :key="String(p.id_master_program)" :class="{ on: i === current }">
                                <td><button type="button" class="pj-mp-btn" :aria-current="i === current ? 'true' : undefined" @click="load(i)"><span class="code">{{ masterById(p.id_master_program)?.nomor }}</span> {{ p.judul ?? masterById(p.id_master_program)?.judul }}</button><span v-if="i === current" class="tag">tampil di bawah</span></td>
                                <td><template v-if="p.tgl_mulai">{{ partRange(p) }} · {{ partDays(p) }} hari · {{ p.jam_pembelajaran }} JP</template><span v-else class="muted">Tanggal belum diisi</span><small>{{ trainers.find(t => t.id === Number(p.id_trainer))?.nama ?? 'Trainer —' }} · {{ assistants.find(a => a.id === Number(p.id_asisten))?.nama ?? 'Asisten —' }} · target {{ p.target_peserta || '—' }}<template v-if="multi && !form.lokasi_sama"> · {{ p.lokasi || 'lokasi belum diisi' }} · {{ p.waktu || 'jam belum diisi' }}</template></small></td>
                                <td class="money">{{ form.is_gratis ? 'Gratis' : rupiah(rupiahInput(p.harga_jual_peserta)) }}</td><td class="money">{{ rupiah(partCalc(p).hpp) }}</td><td class="money" :class="{ neg: !form.is_gratis && partCalc(p).profit < 0 }">{{ form.is_gratis ? '—' : rupiah(partCalc(p).profit) }}</td>
                                <td><button v-if="editable && multi" type="button" class="row-remove" :aria-label="'Hapus ' + masterById(p.id_master_program)?.nomor + ' dari penjualan ini'" @click="removeMaster(i)">Hapus</button></td>
                            </tr>
                        </tbody>
                        <tfoot v-if="multi"><tr><th>Total program<small>{{ parts.length }} Master Program</small></th><td>{{ liveParts.reduce((t, p) => t + (Number(p.jam_pembelajaran) || 0), 0) }} JP<small>target {{ targetText }}</small></td><td class="money"><b>{{ form.is_gratis ? 'Gratis' : rupiah(summaryTotal.harga) }}</b></td><td class="money"><b>{{ rupiah(programResult.hpp) }}</b></td><td class="money" :class="{ neg: !form.is_gratis && programResult.profit < 0 }"><b>{{ form.is_gratis ? '—' : rupiah(programResult.profit) }}</b></td><td /></tr></tfoot>
                    </table>
                </div>
                <div v-if="editable" class="pickrow"><select v-model="addPick" aria-label="Tambah Master Program" @change="addMaster"><option value="">+ Tambah Master Program Final…</option><option v-for="m in addOptions" :key="m.id" :value="m.id">{{ m.nomor }} — {{ m.judul }} · {{ rupiah(m.harga_jual_peserta) }}</option></select></div>
                <p v-if="editable" class="hint">Master Program tambahan: pilih tanggal, trainer, dan asistennya sendiri (klik namanya). Harga jual / peserta di quotation = jumlah harga semua Master Program; peserta ikut semua Master Program. Target peserta diisi per Master Program; lokasi dan waktu dapat sama untuk semua atau diisi per Master Program. Jadwal program = tanggal mulai paling awal s.d. selesai paling akhir.</p>
            </section>

            <details class="csec step" open>
                <summary id="sales-information" class="csec-h">1. Informasi Penjualan<span class="step-sum">{{ targetText }} peserta · {{ form.is_gratis ? 'Gratis' : `${rupiah(multi ? summaryTotal.harga : form.harga_jual_peserta)} / peserta` }}</span></summary>
                <fieldset class="step-body" :disabled="!editable || form.processing" aria-labelledby="sales-information">
                    <div class="grid3">
                        <div v-if="parts.length"><span class="field-label">{{ multi ? 'Master Program (costing yang tampil)' : 'Master Program' }}</span><div class="static"><span class="code">{{ masterById(form.id_master_program)?.nomor }}</span> {{ masterById(form.id_master_program)?.judul }}</div></div>
                        <label v-else>Master Program<select v-model="form.id_master_program" required :disabled="!!program.id" @change="source"><option value="">— Pilih Master Program Final —</option><option v-for="m in masters" :key="m.id" :value="m.id">{{ m.nomor }} · {{ m.judul }}</option></select></label>
                        <label v-if="form.jenis === 'b2b'">Company<select v-model="form.id_customer" required><option value="">— Pilih Company aktif —</option><option v-for="c in companies" :key="c.id_customer" :value="c.id_customer">{{ c.id_customer }} — {{ c.name_customer }}</option></select><small class="hint">dari Master Company</small></label>
                        <div v-if="!b2bProgram" :class="{ span2: !form.is_gratis }"><span class="field-label">Program gratis</span><label class="chk static"><input v-model="form.is_gratis" type="checkbox" @change="toggleGratis" /> Program ini gratis (tidak dipungut biaya)</label><small class="hint">Harga jual semua Master Program menjadi Rp0 dan terkunci. Quotation tetap dibuat untuk pendaftaran peserta, tanpa harga dan tanpa invoice.</small></div>
                        <label v-if="!b2bProgram && form.is_gratis">Alasan program gratis (opsional)<input v-model="form.alasan_gratis" maxlength="150" placeholder="mis. Promosi produk baru" /><small class="hint">Tampil di daftar Penjualan Program dan Report Profit Loss</small></label>
                        <p v-if="multi" class="hint span3 mp-aktif-note">Tanggal, Jam Pembelajaran, trainer, asisten,<template v-if="!form.lokasi_sama"> lokasi, waktu,</template> dan target peserta di bawah milik <b>{{ activeLabel }}</b>. Pilih Master Program lain di tabel untuk mengisinya.</p>
                        <div v-if="multi" class="span3"><span class="field-label">Lokasi dan waktu</span><label class="chk"><input v-model="form.lokasi_sama" type="checkbox" @change="toggleSama" /> Semua Master Program di lokasi dan waktu yang sama</label></div>
                        <label>Tanggal mulai<input v-model="form.tgl_mulai" type="date" required /></label>
                        <label>Tanggal selesai<input v-model="form.tgl_selesai" type="date" :min="form.tgl_mulai" required /><small class="hint">durasi = selesai − mulai + 1 hari</small></label>
                        <label>Waktu{{ multi && !form.lokasi_sama ? ' (Master Program ini)' : '' }}<input v-model="form.waktu" maxlength="50" placeholder="mis. 09.00–15.15 WIB" /><small class="hint">Jam pelaksanaan; tercetak di Penawaran &amp; Formulir Konfirmasi</small></label>
                        <label>Jam Pembelajaran<div class="input-unit"><input v-model="form.jam_pembelajaran" type="number" min="1" required aria-label="Jam Pembelajaran" placeholder="mis. 16" /><span class="unit">JP</span></div><small class="hint">Nilai awal dari Master Program; tercetak di Penawaran quotation</small></label>
                        <label>Lokasi acara{{ multi && !form.lokasi_sama ? ' (Master Program ini)' : '' }}<input v-model="form.lokasi" maxlength="150" placeholder="mis. Offline Bekasi" /></label>
                        <label>Trainer<select v-model="form.id_trainer" required><option value="">— Pilih Trainer —</option><option v-for="t in trainers" :key="t.id" :value="t.id">{{ t.nama }}</option></select><small class="hint">Dari Master Trainer aktif; satu trainer per event. Dipakai untuk Surat Kerja Trainer.</small></label>
                        <label>Asisten trainer<select v-model="form.id_asisten" required><option value="">— Pilih Asisten trainer —</option><option v-for="a in assistants" :key="a.id" :value="a.id">{{ a.nama }}{{ a.role ? ' · ' + a.role : '' }}</option></select><small class="hint">Staf LabMania dari Master User; ikut tercetak di Surat Tugas.</small></label>
                    </div>
                    <div class="sim-in">
                        <h3>Input simulasi <span class="muted">terisi dari {{ masterById(form.id_master_program)?.nomor ?? 'Master Program' }}; perubahan hanya berlaku di penjualan ini. Juga tampil di bagian 4.</span></h3>
                        <div class="grid4">
                            <label>Durasi (hari)<input :value="days" type="number" readonly /><small class="hint">otomatis dari tanggal{{ masterById(form.id_master_program)?.durasi_hari ? ` · master: ${masterById(form.id_master_program)?.durasi_hari} hari` : '' }}</small></label>
                            <label>Target peserta{{ multi ? ' (Master Program ini)' : '' }}<input v-model="form.target_peserta" type="number" :min="form.jenis === 'b2b' ? 10 : 1" required /><small v-if="masterById(form.id_master_program)" class="hint">master: {{ masterById(form.id_master_program)?.target_peserta }}{{ form.jenis === 'b2b' ? ' · B2B minimal 10' : '' }}</small></label>
                            <label>Harga jual / peserta (Rp)<MoneyInput v-model="form.harga_jual_peserta" :disabled="form.is_gratis" required /><small v-if="form.is_gratis" class="hint">Program gratis: Rp0, tidak dapat diubah</small><small v-else-if="masterById(form.id_master_program)" class="hint">master: {{ rupiah(Number(masterById(form.id_master_program)?.harga_jual_peserta)) }}</small></label>
                            <label>Target profit (opsional)<MoneyInput v-model="form.target_profit" :disabled="form.is_gratis" /><small v-if="form.is_gratis" class="hint">Tidak dipakai pada program gratis</small></label>
                        </div>
                    </div>
                </fieldset>
            </details>

            <p v-if="program.id && program.status === 'final'"><Link :href="appUrl('/penjualan-program/' + program.id + '/reschedule')">Reschedule / Riwayat</Link></p>
            <details v-for="(category, ci) in (['fixed', 'variable'] as const)" :key="category" class="csec step cost-section" open>
                <summary :id="'sales-' + category" class="csec-h">{{ ci + 2 }}. {{ category === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}<span v-if="multi" class="code">{{ activeLabel }}</span><span class="muted">{{ category === 'fixed' ? 'disalin dari Master Program; nominal, item, dan biaya lain dapat diubah; item bernilai 0 tidak disimpan. Qty: event = 1, day = durasi.' : 'pilih item yang dipakai saja, isi nominal per peserta; item bernilai 0 tidak disimpan. Qty otomatis dari jumlah peserta dan durasi.' }}</span><span class="step-sum">Total {{ rupiah(category === 'fixed' ? result.fixed : result.totalVar) }}</span></summary>
                <fieldset class="step-body" :disabled="!editable || form.processing" :aria-labelledby="'sales-' + category">
                    <div v-for="unitName in (category === 'fixed' ? ['Event', 'Day'] : ['Peserta/Event', 'Peserta/Day'])" :key="unitName" class="cost-group">
                        <h3 class="csec-sub">{{ category === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }} / {{ unitName }}<span v-if="!costRows(category, unitName).length" class="muted"> — belum ada item</span></h3>
                        <div v-if="editable" class="pickrow">
                            <select v-model="pick[unitName]" :aria-label="'Tambah dari Master Rate ' + unitName"><option value="">— Pilih item dari Master Rate —</option><option v-for="r in rates.filter(r => r.tipe === category && r.nama_satuan === unitName && !form.biaya.some(b => b.id_rate === r.id))" :key="r.id" :value="r.id">{{ r.item }} · {{ rupiah(r.default_cost) }}</option></select>
                            <button type="button" :disabled="!pick[unitName]" @click="addRate(unitName)">+ Tambah</button>
                            <button type="button" class="ghost" @click="form.biaya.push({ id_rate: null, tipe: category, item: '', id_satuan: units.find(u => u.nama === unitName)?.id || 0, nama_satuan: unitName, harga: '', is_manual: true })">+ Biaya lain</button>
                        </div>
                        <div v-if="costRows(category, unitName).length" class="table-wrap">
                            <table class="items">
                                <caption class="sr-only">{{ category === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }} / {{ unitName }}</caption>
                                <thead><tr><th>Item</th><th class="money">{{ unitName.endsWith('Day') ? 'Nominal / hari' : 'Nominal / event' }}{{ category === 'variable' ? ' / peserta' : '' }}</th><th class="money">Qty</th><th class="money">Total</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                                <tbody>
                                    <tr v-for="{ b, i } in costRows(category, unitName)" :key="i">
                                        <td><input v-if="b.is_manual" v-model="b.item" :aria-label="'Item ' + (i + 1)" placeholder="Nama biaya lain" maxlength="150" required /><span v-else>{{ b.item }}</span><small class="meta" :class="{ diff: defaultCost(b) !== null && rupiahInput(b.harga) !== defaultCost(b) }">{{ defaultText(b) }}</small></td>
                                        <td class="money"><MoneyInput v-model="b.harga" :aria-label="'Nominal ' + b.item" required /></td>
                                        <td class="money">{{ costQuantity(b.tipe, b.nama_satuan, days, form.target_peserta) }}</td>
                                        <td class="money">{{ rupiah(rupiahInput(b.harga) * costQuantity(b.tipe, b.nama_satuan, days, form.target_peserta)) }}</td>
                                        <td><button v-if="editable" type="button" class="row-remove" :aria-label="'Hapus ' + b.item" @click="form.biaya.splice(i, 1)">×</button></td>
                                    </tr>
                                </tbody>
                                <tfoot><tr><td colspan="3" class="money"><b>Total</b></td><td class="money"><b>{{ rupiah(costRows(category, unitName).reduce((total, { b }) => total + rupiahInput(b.harga) * costQuantity(b.tipe, b.nama_satuan, days, form.target_peserta), 0)) }}</b></td><td /></tr></tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="totals"><div class="total-row"><strong>Total {{ category === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}</strong><strong>{{ rupiah(category === 'fixed' ? result.fixed : result.totalVar) }}</strong></div></div>
                </fieldset>
            </details>

            <details class="csec step" open>
                <summary id="sales-simulation" class="csec-h">4. Simulasi Hasil<span v-if="multi" class="code">{{ activeLabel }}</span><span class="muted">apakah penjualan ini untung, dan berapa titik impasnya</span><span class="step-sum">{{ form.is_gratis ? `Total biaya ${rupiah((multi ? programResult : result).hpp)}` : `Profit ${rupiah((multi ? programResult : result).profit)}` }}</span></summary>
                <div class="step-body">
                    <div class="sim-in"><h3>Input simulasi <span class="muted">sama dengan bagian 1 — ubah di sini atau di bagian 1, keduanya ikut berubah</span></h3><div class="grid4">
                        <label>Durasi (hari)<input :value="days" type="number" readonly /><small class="hint">otomatis dari tanggal{{ masterById(form.id_master_program)?.durasi_hari ? ` · master: ${masterById(form.id_master_program)?.durasi_hari} hari` : '' }}</small></label>
                        <label>Target peserta{{ multi ? ' (Master Program ini)' : '' }}<input v-model="form.target_peserta" type="number" :min="form.jenis === 'b2b' ? 10 : 1" :disabled="!editable || form.processing" required /><small v-if="masterById(form.id_master_program)" class="hint">master: {{ masterById(form.id_master_program)?.target_peserta }}{{ form.jenis === 'b2b' ? ' · B2B minimal 10' : '' }}</small></label>
                        <label>Harga jual / peserta (Rp)<MoneyInput v-model="form.harga_jual_peserta" :disabled="!editable || form.processing || form.is_gratis" required /><small v-if="form.is_gratis" class="hint">Program gratis: Rp0, tidak dapat diubah</small><small v-else-if="masterById(form.id_master_program)" class="hint">master: {{ rupiah(Number(masterById(form.id_master_program)?.harga_jual_peserta)) }}</small></label>
                        <label>Target profit (opsional)<MoneyInput v-model="form.target_profit" :disabled="!editable || form.processing || form.is_gratis" /><small v-if="form.is_gratis" class="hint">Tidak dipakai pada program gratis</small></label>
                    </div></div>
                    <p v-if="multi" class="hint">Ringkasan seluruh program ({{ parts.length }} Master Program): pendapatan, HPP, dan profit = jumlah semua Master Program pada targetnya masing-masing; biaya per hari memakai durasi tiap Master Program.</p>
                    <CostingSimulation :gratis="form.is_gratis" :alasan="form.alasan_gratis" :result="multi ? programResult : result" :participants="multi ? programResult.target : form.target_peserta" :price="multi ? programResult.price : form.harga_jual_peserta" :target-profit="multi ? programTarget : form.target_profit" />
                    <p v-if="!form.is_gratis && ((multi ? programResult : result).profit < 0 || ((multi ? programResult : result).bep ?? Infinity) > Number(multi ? programResult.target : form.target_peserta))" class="notice">Target belum mencapai titik impas.</p>
                </div>
            </details>

            <details v-if="multi" class="csec step" open>
                <summary id="sales-summary" class="csec-h">5. Summary Nilai Program<span class="step-sum">Profit program {{ rupiah(programResult.profit) }}</span></summary>
                <div class="step-body">
                    <p class="hint">Gabungan {{ parts.length }} Master Program: rincian per Master Program dan simulasi nilai program.</p>
                    <dl class="sum-head">
                        <div><dt>Jadwal program</dt><dd>{{ fmtRange(summarySchedule.mulai, summarySchedule.selesai) }} · {{ summarySchedule.jp }} JP</dd></div>
                        <div><dt>Target peserta</dt><dd>{{ targetText }} peserta <span class="muted">(per Master Program)</span></dd></div>
                        <div><dt>Harga jual / peserta di quotation</dt><dd>{{ form.is_gratis ? 'Gratis' : rupiah(summaryTotal.harga) }}</dd></div>
                    </dl>
                    <div class="table-wrap">
                        <table class="pj-sum">
                            <caption class="sr-only">Rincian nilai per Master Program</caption>
                            <thead><tr><th>Master Program</th><th>Jadwal</th><th class="money">Target</th><th class="money">Harga jual / peserta</th><th class="money">Fixed Cost</th><th class="money">Variable Cost</th><th class="money">HPP</th><template v-if="!form.is_gratis"><th class="money">Pendapatan</th><th class="money">Profit</th><th class="money">Margin</th><th class="money">Target profit</th></template></tr></thead>
                            <tbody>
                                <tr v-for="r in summaryRows" :key="String(r.p.id_master_program)">
                                    <td><span class="code">{{ masterById(r.p.id_master_program)?.nomor }}</span> {{ r.p.judul ?? masterById(r.p.id_master_program)?.judul }}</td>
                                    <td class="nowrap"><template v-if="r.p.tgl_mulai">{{ partRange(r.p) }}</template><span v-else class="muted">—</span><small v-if="!form.lokasi_sama">{{ r.p.lokasi || '—' }} · {{ r.p.waktu || '—' }}</small></td>
                                    <td class="money">{{ r.p.target_peserta || 0 }}</td><td class="money">{{ rupiah(r.harga) }}</td><td class="money">{{ rupiah(r.c.fixed) }}</td><td class="money">{{ rupiah(r.c.totalVar) }}</td><td class="money">{{ rupiah(r.c.hpp) }}</td><template v-if="!form.is_gratis"><td class="money">{{ rupiah(r.c.pendapatan) }}</td>
                                    <td class="money" :class="{ neg: r.c.profit < 0 }">{{ rupiah(r.c.profit) }}</td><td class="money">{{ margin(r.c.profit, r.c.pendapatan) }}</td><td class="money"><template v-if="r.tp != null">{{ rupiah(r.tp) }}</template><span v-else class="muted">—</span></td></template>
                                </tr>
                            </tbody>
                            <tfoot><tr>
                                <th colspan="2">Total program <small>{{ parts.length }} Master Program</small></th>
                                <td class="money"><b>{{ targetText }}</b></td><td class="money"><b>{{ rupiah(summaryTotal.harga) }}</b></td><td class="money"><b>{{ rupiah(summaryTotal.fixed) }}</b></td><td class="money"><b>{{ rupiah(summaryTotal.totalVar) }}</b></td><td class="money"><b>{{ rupiah(summaryTotal.hpp) }}</b></td><template v-if="!form.is_gratis"><td class="money"><b>{{ rupiah(summaryTotal.pendapatan) }}</b></td>
                                <td class="money" :class="{ neg: summaryTotal.profit < 0 }"><b>{{ rupiah(summaryTotal.profit) }}</b></td><td class="money"><b>{{ margin(summaryTotal.profit, summaryTotal.pendapatan) }}</b></td><td class="money"><b>{{ summaryTotal.tp == null ? '—' : rupiah(summaryTotal.tp) }}</b></td></template>
                            </tr></tfoot>
                        </table>
                    </div>
                    <p class="hint">Fixed Cost dijumlah apa adanya dari tiap Master Program. Bila ada biaya yang dipakai bersama (mis. lokasi yang sama), sesuaikan nominalnya di Fixed Cost Master Program terkait (klik namanya di tabel atas).</p>
                    <h3 class="csec-sub">Simulasi nilai program (gabungan)</h3>
                    <CostingSimulation :gratis="form.is_gratis" :alasan="form.alasan_gratis" :result="programResult" :participants="programResult.target" :price="programResult.price" :target-profit="programTarget" />
                </div>
            </details>
            <p v-for="e in transition.errors" :key="e" class="error" role="alert">{{ e }}</p>
            <div class="form-actions page-actions">
                <Link :href="appUrl('/penjualan-program')">{{ isNew ? 'Batal' : 'Kembali' }}</Link>
                <button v-if="program.id && (program.status === 'draft' || program.status === 'final') && !program.closed_date && can.cancel" type="button" class="danger" :disabled="confirming" @click="cancelling = true">Batalkan</button>
                <button v-if="editable" class="save-draft" :disabled="form.processing || confirming">{{ form.processing ? 'Menyimpan…' : 'Simpan Draft' }}</button>
                <button v-if="program.id && program.status === 'draft' && can.approve" type="button" class="primary" :disabled="confirming" @click="status('finalkan')">Finalkan → Quotation</button>
                <button v-if="program.ubah_jadwal && can.edit" type="button" @click="ubahJadwal = true">Ubah jadwal</button>
                <Link v-else-if="program.reschedulable && can.edit" :href="appUrl('/penjualan-program/' + program.id + '/reschedule')">Reschedule</Link>
                <Link v-if="program.status === 'final'" :href="appUrl('/quotation/batch/' + program.id)">Quotation</Link>
                <a v-if="program.status === 'final'" class="primary" :href="appUrl('/penjualan-program/' + program.id + '/pdf')" target="_blank" rel="noopener">Cetak Surat Penawaran</a>
            </div>
        </form>
        <section v-if="actual" class="panel"><h2>Rencana vs Aktual</h2><p>Aktual berdasarkan {{ actual.peserta }} peserta Deal dan harga Penjualan Program.</p><div class="table-wrap"><table><thead><tr><th>Perhitungan</th><th>Rencana</th><th>Aktual</th><th>Selisih</th></tr></thead><tbody><tr><th>Peserta</th><td class="money">{{ program.target_peserta }}</td><td class="money">{{ actual.peserta }}</td><td class="money">{{ actual.peserta - program.target_peserta }}</td></tr><tr v-for="[field, label] in ([['total_hpp', 'HPP'], ['pendapatan', 'Pendapatan'], ['profit', 'Profit']] as const)" :key="field"><th>{{ label }}</th><td class="money">{{ rupiah(actual.rencana[field]) }}</td><td class="money">{{ rupiah(actual.aktual[field]) }}</td><td class="money">{{ rupiah(actual.aktual[field] - actual.rencana[field]) }}</td></tr></tbody></table></div></section>
        <CancelProgramDialog v-if="cancelling && program.id" :id="program.id" :nomor="program.nomor" @close="cancelling = false" />
        <UbahJadwalDialog v-if="ubahJadwal && program.id" :id="program.id" @close="ubahJadwal = false" />
    </AppLayout>
</template>

<style scoped>
.pf-formbar { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-bottom: 16px; }
.pf-formbar h1 { margin: 0; font-size: 20px; color: var(--navy); }
.pf-formbar :deep(.tour-btn) { margin-left: auto; }
.back-link { display: inline-flex; align-items: center; min-height: 44px; text-decoration: none; font-weight: 600; }
.csec { border: 1px solid var(--line); border-radius: var(--radius); padding: 16px 18px; margin-bottom: 14px; background: var(--surface); box-shadow: var(--shadow); }
.csec-h { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0 0 14px; padding-bottom: 10px; border-bottom: 1px solid var(--line); color: var(--navy); font-size: 15px; font-weight: 700; }
summary.csec-h { cursor: pointer; min-height: 44px; list-style: none; }
summary.csec-h::-webkit-details-marker { display: none; }
summary.csec-h::before { content: '▾'; width: 16px; color: var(--ink-50); }
details:not([open]) > summary { margin: 0; padding-bottom: 0; border: 0; }
details:not([open]) > summary::before { content: '▸'; }
.step-sum { display: none; margin-left: auto; color: var(--ink-70); font-size: 12.5px; font-weight: 500; }
details:not([open]) > summary .step-sum { display: inline; }
.step-body { border: 0; padding: 0; margin: 0; min-width: 0; }
.grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px 18px; }
.grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px 14px; }
.grid3 > *, .grid3 label { min-width: 0; }
.grid3 .span2 { grid-column: span 2; }
.span3 { grid-column: 1 / -1; }
.field-label, .sales-form label { font-size: 13px; font-weight: 600; }
.static { min-height: 44px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 13px; }
.input-unit { display: flex; align-items: center; gap: 8px; }
.input-unit input { flex: 1; min-width: 0; }
.unit { color: var(--ink-70); font-weight: 500; }
.sim-in { margin-top: 16px; padding: 12px 14px; border: 1px solid rgb(213 163 32 / .45); border-radius: 8px; background: var(--orange-50); }
.sim-in h3 { margin: 0 0 10px; color: var(--orange-600); font-size: 13px; }
.sim-in :deep(input) { border-color: rgb(184 138 18 / .55); font-weight: 600; }
.pj-mps { min-width: 1000px; table-layout: fixed; }
.pj-mps th:nth-child(2) { width: 220px; }
.pj-mps th.money { width: 150px; }
.pj-mps th:last-child { width: 96px; }
.pj-mps td { vertical-align: top; }
.pj-mps .money { white-space: nowrap; }
.pj-mps tr.on td { background: var(--navy-50); }
.pj-mp-btn { display: block; width: 100%; border: 0; padding: 4px 0; background: transparent; text-align: left; white-space: normal; overflow-wrap: anywhere; line-height: 1.6; }
.pj-mps .tag { margin-top: 6px; }
.sum-head { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 18px; margin: 0 0 14px; }
.sum-head dt { color: var(--ink-70); font-size: 12.5px; }
.sum-head dd { margin: 2px 0 0; font-weight: 600; }
.pj-sum { min-width: 1100px; }
.pj-sum .money { white-space: nowrap; text-align: right; }
.pj-sum .nowrap { white-space: nowrap; }
.pj-sum tfoot th, .pj-sum tfoot td { border-top: 2px solid var(--line); }
.pj-mps-block > .pickrow { margin-top: 12px; margin-bottom: 0; }
.table-wrap { box-shadow: none; }
.cost-group + .cost-group { margin-top: 20px; padding-top: 0; border-top: 0; }
.csec-sub { margin: 16px 0 8px; color: var(--navy); font-size: 13px; font-weight: 700; }
.csec-sub .muted { font-weight: 400; }
.pickrow { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 8px; }
.pickrow select { width: auto; min-width: min(280px, 100%); max-width: 100%; flex: 0 1 460px; }
.ghost { border-color: transparent; background: transparent; }
.items { min-width: 760px; table-layout: fixed; }
.items th { padding: 8px 10px; font-size: 12.5px; text-transform: none; letter-spacing: 0; }
.items th:nth-child(2) { width: 190px; }
.items th:nth-child(3) { width: 72px; }
.items th:nth-child(4) { width: 170px; }
.items th:last-child { width: 64px; }
.items td { padding: 7px 10px; }
.items td:first-child { overflow-wrap: anywhere; }
.items td.money { white-space: nowrap; }
.items td.money :deep(input) { width: 140px; max-width: 100%; display: inline-block; }
.row-remove { min-width: 44px; border: 0; background: transparent; color: #9C2636; padding: 4px 8px; }
.items .row-remove { font-size: 22px; line-height: 1; }
.total-row { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; }
.totals { margin-top: 10px; font-size: 13.5px; }
.page-actions { margin-top: 16px; }
@media (max-width: 760px) {
    .grid3, .grid4, .sum-head { grid-template-columns: minmax(0, 1fr); }
    .grid3 .span2 { grid-column: auto; }
    .step-sum { width: 100%; margin-left: 26px; }
    .pickrow select { flex-basis: 100%; }
}
</style>
