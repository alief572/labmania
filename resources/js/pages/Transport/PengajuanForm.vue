<script setup lang="ts">
// Form Pengajuan Transportasi (RE expense transport_req_form): No Dokumen, Tanggal, Periode (Dari/Sampai), Transfer ke, lalu tombol Generate memuat catatan Input Transportasi milik pengaju pada periode itu
// yang belum diajukan. Pengaju dapat membuang baris; total selalu dihitung ulang server dari catatan yang terikat. Dipakai untuk tambah dan edit/revisi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Row = { id: number; no_doc: string; tgl_doc: string; nopol: string; keperluan: string; rute: string; coa: string; nm_coa: string; bensin: string; tol: string; parkir: string; lainnya: string;
    km_awal: number; km_akhir: number | null; total_km: number; total: string; bukti: { name: string; href: string } | null };
type P = { id: number; no_doc: string; tgl_doc: string; date1: string; date2: string; bank: string; no_rekening: string; nama_rekening: string; phase: string; tolak_alasan: string | null; inputs: Row[] };
const props = defineProps<{ pengajuan: P | null; today: string; max: number }>();
const edit = !!props.pengajuan;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const p = props.pengajuan;
const form = useForm<Record<string, any>>({ tgl_doc: p?.tgl_doc?.slice(0, 10) ?? props.today, date1: p?.date1?.slice(0, 10) ?? '', date2: p?.date2?.slice(0, 10) ?? '', bank: p?.bank ?? '', no_rekening: p?.no_rekening ?? '',
    nama_rekening: p?.nama_rekening ?? '', ids: [] as number[] });
const rows = ref<Row[]>(p ? [...p.inputs] : []);
const loading = ref(false);
const loadError = ref('');
const error = ref('');
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['ids', 'nomor', 'id'].map(k => err(k)).filter(Boolean));
const num = (v: string | number) => Number(v) || 0;
const sum = (k: 'bensin' | 'tol' | 'parkir' | 'lainnya' | 'total') => rows.value.reduce((s, r) => s + num(r[k]), 0);
const sumKm = computed(() => rows.value.reduce((s, r) => s + r.total_km, 0));
const fmt = (v: number) => v.toLocaleString('id-ID', { maximumFractionDigits: 2 });

async function generate() {
    loadError.value = ''; error.value = '';
    if (!form.date1 || !form.date2) { loadError.value = 'Periode wajib diisi sebelum Generate.'; return; }
    if (form.date1 > form.date2) { loadError.value = 'Periode akhir tidak boleh lebih awal dari periode awal.'; return; }
    loading.value = true;
    try {
        const res = await fetch(`${appUrl('/transport-pengajuan/kandidat')}?date1=${form.date1}&date2=${form.date2}${edit ? `&id=${p!.id}` : ''}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const data = (await res.json()).data as Row[];
        rows.value = data.slice(0, props.max);
        if (!data.length) loadError.value = 'Tidak ada catatan transportasi yang belum diajukan pada periode ini.';
    } catch { loadError.value = 'Data transportasi gagal dimuat. Muat ulang halaman lalu coba lagi.'; } finally { loading.value = false; }
}
const removeRow = (i: number) => rows.value.splice(i, 1);

// Urutan dan pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.tgl_doc) return 'Tanggal wajib diisi dengan tanggal yang valid.';
    if (!form.date1) return 'Periode awal wajib diisi dengan tanggal yang valid.';
    if (!form.date2) return 'Periode akhir wajib diisi dengan tanggal yang valid.';
    if (form.date1 > form.date2) return 'Periode akhir tidak boleh lebih awal dari periode awal.';
    if (!rows.value.length) return 'Pilih minimal satu catatan transportasi (klik Generate).';
    if (!form.bank.trim()) return 'Bank tidak boleh kosong.';
    if (!form.no_rekening.trim()) return 'Nomor rekening tidak boleh kosong.';
    if (!form.nama_rekening.trim()) return 'Nama rekening tidak boleh kosong.';
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.ids = rows.value.map(r => r.id);
    return confirmation.form(form, 'post', edit ? `/transport-pengajuan/${p!.id}` : '/transport-pengajuan', { title: edit ? 'Simpan perubahan pengajuan?' : 'Ajukan transportasi?',
        text: edit && p!.phase !== 'menunggu_finance' ? 'Pengajuan akan kembali menunggu approval Finance dari awal.' : 'Pengajuan akan menunggu approval Finance.', confirmLabel: edit ? 'Ya, simpan' : 'Ya, ajukan' }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="edit ? `Edit Pengajuan ${p!.no_doc}` : 'Tambah Pengajuan Transportasi'" /><AppLayout title="Pengajuan Transportasi" full-width>
        <PageHead :title="edit ? `Edit Pengajuan ${p!.no_doc}` : 'Tambah Pengajuan Transportasi'"><Link class="btn btn-outline" :href="appUrl('/transport-pengajuan')">Batal</Link></PageHead>
        <p v-if="p && p.phase === 'ditolak' && p.tolak_alasan" class="pf-reject" role="alert"><b>Alasan Penolakan!</b> {{ p.tolak_alasan }}</p>
        <form class="batch-card pf-form" @submit.prevent="save">
            <div class="pf-grid">
                <label class="fld"><span>No Dokumen</span><input :value="p?.no_doc ?? ''" readonly placeholder="Automatic" aria-readonly="true" /></label>
                <label class="fld"><span>Tanggal <i aria-hidden="true">*</i></span><input v-model="form.tgl_doc" type="date" required :aria-invalid="!!err('tgl_doc')" /><small v-if="err('tgl_doc')" class="error">{{ err('tgl_doc') }}</small></label>
                <label class="fld"><span>Periode dari <i aria-hidden="true">*</i></span><input v-model="form.date1" type="date" required :aria-invalid="!!err('date1')" /><small v-if="err('date1')" class="error">{{ err('date1') }}</small></label>
                <label class="fld"><span>Periode sampai <i aria-hidden="true">*</i></span><input v-model="form.date2" type="date" required :aria-invalid="!!err('date2')" /><small v-if="err('date2')" class="error">{{ err('date2') }}</small></label>
            </div>
            <h3 class="pf-h">Transfer ke</h3>
            <div class="pf-grid pf-bank">
                <label class="fld"><span>Bank <i aria-hidden="true">*</i></span><input v-model="form.bank" maxlength="100" required placeholder="Bank" :aria-invalid="!!err('bank')" /><small v-if="err('bank')" class="error">{{ err('bank') }}</small></label>
                <label class="fld"><span>Nomor Rekening <i aria-hidden="true">*</i></span><input v-model="form.no_rekening" maxlength="50" required placeholder="Nomor Rekening" :aria-invalid="!!err('no_rekening')" /><small v-if="err('no_rekening')" class="error">{{ err('no_rekening') }}</small></label>
                <label class="fld"><span>Nama Rekening <i aria-hidden="true">*</i></span><input v-model="form.nama_rekening" maxlength="100" required placeholder="Nama Pemilik Rekening" :aria-invalid="!!err('nama_rekening')" /><small v-if="err('nama_rekening')" class="error">{{ err('nama_rekening') }}</small></label>
            </div>

            <h3 class="pf-h">Detail Transportasi</h3>
            <div class="pf-gen"><button type="button" class="btn btn-primary primary" :disabled="loading" @click="generate">{{ loading ? 'Memuat…' : 'Generate' }}</button><small class="hint">Memuat catatan Input Transportasi Anda pada periode itu yang belum diajukan (maksimal {{ max }}). Generate ulang mengganti daftar di bawah.</small></div>
            <p v-if="loadError" class="error pf-pad" role="alert">{{ loadError }}</p>
            <div class="pf-wrap"><table class="pf-table">
                <thead><tr><th class="c">No.</th><th>Tanggal</th><th>No. Polisi</th><th>COA</th><th>Keperluan</th><th>Rute</th><th class="r">Bensin</th><th class="r">Tol</th><th class="r">Parkir</th><th class="r">Lain-Lain</th><th class="r">KM Awal</th><th class="r">KM Akhir</th><th class="r">Total KM</th><th class="r">Total</th><th>Bukti</th><th class="c">Aksi</th></tr></thead>
                <tbody>
                    <tr v-if="!rows.length"><td colspan="16" class="c">Belum ada catatan. Isi periode lalu klik Generate.</td></tr>
                    <tr v-for="(r, i) in rows" :key="r.id"><td class="c">{{ i + 1 }}</td><td class="nw">{{ tanggal(r.tgl_doc) }}<small class="sub">{{ r.no_doc }}</small></td><td class="nw">{{ r.nopol }}</td><td class="wide">{{ r.coa }}<small class="sub">{{ r.nm_coa }}</small></td><td class="wide">{{ r.keperluan }}</td><td class="wide">{{ r.rute }}</td>
                        <td class="r">{{ fmt(num(r.bensin)) }}</td><td class="r">{{ fmt(num(r.tol)) }}</td><td class="r">{{ fmt(num(r.parkir)) }}</td><td class="r">{{ fmt(num(r.lainnya)) }}</td><td class="r">{{ r.km_awal.toLocaleString('id-ID') }}</td><td class="r">{{ r.km_akhir?.toLocaleString('id-ID') ?? '-' }}</td>
                        <td class="r">{{ r.total_km.toLocaleString('id-ID') }}</td><td class="r"><b>{{ fmt(num(r.total)) }}</b></td><td class="pf-bk"><a v-if="r.bukti" class="pf-view" :href="appUrl(r.bukti.href) + '?preview=1'" target="_blank" rel="noopener" :title="r.bukti.name" :aria-label="`Lihat bukti ${r.no_doc}`"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" /><path d="M14 3v5h5" /></svg> Lihat</a><span v-else>-</span></td>
                        <td class="c"><button type="button" class="pf-x" :title="`Buang ${r.no_doc}`" :aria-label="`Buang ${r.no_doc}`" @click="removeRow(i)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6" /></svg></button></td></tr>
                </tbody>
                <tfoot><tr><td colspan="6" class="r"><b>Total</b></td><td class="r"><b>{{ fmt(sum('bensin')) }}</b></td><td class="r"><b>{{ fmt(sum('tol')) }}</b></td><td class="r"><b>{{ fmt(sum('parkir')) }}</b></td><td class="r"><b>{{ fmt(sum('lainnya')) }}</b></td>
                    <td colspan="2"></td><td class="r"><b>{{ sumKm.toLocaleString('id-ID') }}</b></td><td class="r"><b>{{ fmt(sum('total')) }}</b></td><td colspan="2"></td></tr></tfoot>
            </table></div>
            <p class="pf-note">Total pengajuan: <b>{{ rupiah(sum('total')) }}</b> dari {{ rows.length }} catatan.</p>

            <p v-if="error" class="error pf-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error pf-pad" role="alert">{{ m }}</p>
            <div class="pf-foot"><Link class="btn btn-outline" :href="appUrl('/transport-pengajuan')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pf-form { padding: 16px; }
.pf-reject { margin: 0 0 12px; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.pf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.pf-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.hint { font-weight: 400; color: var(--ink-70); }
.pf-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.pf-gen { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; }
.pf-wrap { overflow-x: auto; }
.pf-table { width: 100%; min-width: 1500px; border-collapse: collapse; }
.pf-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.pf-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pf-table tfoot td { background: var(--navy-50); }
.pf-table th { white-space: nowrap; }
.pf-table .c { text-align: center; } .pf-table .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.pf-table td.nw { white-space: nowrap; } .pf-table td.wide { min-width: 150px; } .pf-table td.pf-bk { white-space: nowrap; }
.pf-view { box-sizing: border-box; display: inline-flex; align-items: center; gap: 6px; min-height: 30px; padding: 3px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; }
.pf-view:hover, .pf-view:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.pf-table .sub { display: block; font-size: 11px; color: var(--ink-70); }
.pf-x { box-sizing: border-box; display: inline-grid; place-items: center; width: 30px; height: 30px; min-width: 30px; min-height: 30px; margin: 0; padding: 0; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; cursor: pointer; }
.pf-x:hover, .pf-x:focus-visible { background: #FBEDEF; border-color: #9C2636; }
.pf-note { margin: 10px 0 0; font-size: 13px; color: var(--ink-70); }
.pf-pad { margin: 12px 0 0; }
.pf-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .pf-grid, .pf-bank { grid-template-columns: 1fr; } }
</style>
