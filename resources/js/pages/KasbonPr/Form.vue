<script setup lang="ts">
// Form Kasbon dari PR (RE expense kasbon_form): No Dokumen, Tanggal, Keperluan, Nominal Kasbon (dihitung server dari item), Dokumen 1/2, Keterangan, Transfer ke (Bank, Nomor dan Nama Rekening),
// lalu "Kasbon PR Non PO": pilih No. PR dan isi harga satuan item. Qty dari PR dan terkunci; nominal selalu dihitung ulang server. Dipakai untuk tambah dan edit/revisi.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import DecimalMoneyInput from '../../components/DecimalMoneyInput.vue';
import CoaPicker from '../../components/CoaPicker.vue';
import DocList from '../../components/DocList.vue';
import MetodeChip from '../../components/MetodeChip.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { tanggal } from '../../types/prDepartemen';

type Item = { ref: number; nama: string; spec: string | null; qty: string; unit: string | null; harga: string };
type Pr = { jenis: string; id: number; no_pr: string; departemen: string | null; pembuat: string | null; tgl_pr: string; items: Item[]; nilai_pr: string; documents: { name: string; href: string }[] };
type Cand = { jenis: string; id: number; key: string; no_pr: string; departemen: string | null; pembuat: string | null; tgl_pr: string };
type Kasbon = { id: number; no_doc: string; jenis: string; id_pr: number; no_pr: string; tgl_doc: string; keperluan: string; keterangan: string; bank: string; no_rekening: string; nama_rekening: string;
    alasan_lebih: string | null; coa: string | null; nm_coa: string | null; phase: string; tolak_alasan: string | null; lines: { ref: number; harga: string }[]; lampiran: { id: number; name: string; href: string }[] };
const props = defineProps<{ kasbon: Kasbon | null; pr: Pr | null; jenis: { value: string; label: string }[]; today: string; limit: number }>();
const edit = !!props.kasbon;
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const form = useForm({ jenis_pr: props.kasbon?.jenis ?? '', id_pr: props.kasbon?.id_pr ?? 0, tgl_doc: props.kasbon?.tgl_doc?.slice(0, 10) ?? props.today, keperluan: props.kasbon?.keperluan ?? '',
    keterangan: props.kasbon?.keterangan ?? '', bank: props.kasbon?.bank ?? '', no_rekening: props.kasbon?.no_rekening ?? '', nama_rekening: props.kasbon?.nama_rekening ?? '', coa: props.kasbon?.coa ?? '',
    alasan_lebih: props.kasbon?.alasan_lebih ?? '', harga: {} as Record<string, string>, lampiran: [] as File[], keep_lampiran: (props.kasbon?.lampiran ?? []).map(l => l.id) });
const coaLabel = ref(props.kasbon?.coa ? `${props.kasbon.coa} - ${props.kasbon.nm_coa}` : '');
const jenisSel = ref(props.kasbon?.jenis ?? '');
const cands = ref<Cand[]>([]);
const prSel = ref(props.kasbon ? `${props.kasbon.jenis}:${props.kasbon.id_pr}` : '');
const pr = ref<Pr | null>(props.pr);
const loading = ref(false);
const loadError = ref('');
const error = ref('');
const files = reactive<{ f1: File | null; f2: File | null }>({ f1: null, f2: null });
const existing = ref(props.kasbon?.lampiran ?? []);
if (props.pr) for (const i of props.pr.items) form.harga[String(i.ref)] = props.kasbon?.lines.find(l => l.ref === i.ref)?.harga ?? i.harga;

const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
const lineTotal = (i: Item) => Math.round(num(i.qty) * num(form.harga[String(i.ref)]) * 100) / 100;
const nominal = computed(() => (pr.value ? pr.value.items.reduce((s, i) => s + lineTotal(i), 0) : 0));
const lebih = computed(() => !!pr.value && nominal.value > num(pr.value.nilai_pr) + 0.004);
const fmt = (v: string | number) => num(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const serverErrors = computed(() => ['id_pr', 'harga', 'lampiran', 'nomor', 'id'].map(k => err(k)).filter(Boolean));

async function loadCands() {
    cands.value = []; prSel.value = ''; pr.value = null; form.id_pr = 0; form.jenis_pr = jenisSel.value; loadError.value = ''; error.value = '';
    if (!jenisSel.value) return;
    loading.value = true;
    try {
        const res = await fetch(`${appUrl('/kasbon-pr/candidates')}?jenis=${encodeURIComponent(jenisSel.value)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        cands.value = (await res.json()).data as Cand[];
    } catch { loadError.value = 'Daftar PR gagal dimuat. Muat ulang halaman lalu coba lagi.'; } finally { loading.value = false; }
}
async function loadPr() {
    pr.value = null; form.harga = {}; error.value = ''; loadError.value = '';
    const c = cands.value.find(x => x.key === prSel.value);
    if (!c) { form.id_pr = 0; return; }
    form.id_pr = c.id;
    try {
        const res = await fetch(appUrl(`/kasbon-pr/pr/${c.jenis}/${c.id}`), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const d = (await res.json()) as Pr;
        for (const i of d.items) form.harga[String(i.ref)] = i.harga;
        pr.value = d;
    } catch { loadError.value = 'Data PR gagal dimuat. Muat ulang halaman lalu coba lagi.'; }
}
const pick = (slot: 'f1' | 'f2') => (e: Event) => { files[slot] = (e.target as HTMLInputElement).files?.[0] ?? null; error.value = ''; };
const drop = (id: number) => { form.keep_lampiran = form.keep_lampiran.filter(x => x !== id); existing.value = existing.value.filter(x => x.id !== id); };
const slots = computed(() => Math.max(0, 2 - existing.value.length));

// Urutan dan pesan sama dengan server supaya pengguna tidak melihat dua teks berbeda untuk kesalahan yang sama.
function check(): string {
    if (!form.jenis_pr || !form.id_pr || !pr.value) return 'No. PR wajib dipilih terlebih dahulu.';
    if (!form.tgl_doc) return 'Tanggal wajib diisi dengan tanggal yang valid.';
    if (!form.keperluan.trim()) return 'Keperluan tidak boleh kosong.';
    if (!form.keterangan.trim()) return 'Keterangan tidak boleh kosong.';
    if (!form.bank.trim()) return 'Bank tidak boleh kosong.';
    if (!form.no_rekening.trim()) return 'Nomor rekening tidak boleh kosong.';
    if (!form.nama_rekening.trim()) return 'Nama rekening tidak boleh kosong.';
    if (pr.value.items.some(i => num(form.harga[String(i.ref)]) <= 0)) return 'Harga satuan semua item harus diisi dengan angka lebih besar dari 0 (maksimal 15 digit, 2 desimal).';
    if (lebih.value && !form.alasan_lebih.trim()) return `Nominal kasbon (${rupiah(nominal.value)}) melebihi nilai PR (${rupiah(num(pr.value.nilai_pr))}); alasan wajib diisi.`;
    return '';
}
function save() {
    error.value = check();
    if (error.value) return;
    form.lampiran = [files.f1, files.f2].filter((f): f is File => !!f);
    if (!lebih.value) form.alasan_lebih = '';
    return confirmation.form(form, 'post', edit ? `/kasbon-pr/${props.kasbon!.id}` : '/kasbon-pr', { title: edit ? 'Simpan perubahan kasbon?' : 'Ajukan kasbon?',
        text: edit && props.kasbon!.phase !== 'menunggu_finance' ? 'Kasbon akan kembali menunggu approval Finance dari awal.' : 'Kasbon akan menunggu approval Finance, lalu Management.', confirmLabel: edit ? 'Ya, simpan' : 'Ya, ajukan' },
    { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head :title="edit ? `Edit Kasbon ${kasbon!.no_doc}` : 'Tambah Kasbon'" /><AppLayout title="Input Kasbon" full-width>
        <PageHead :title="edit ? `Edit Kasbon ${kasbon!.no_doc}` : 'Tambah Kasbon'"><Link class="btn btn-outline" :href="appUrl('/kasbon-pr')">Batal</Link></PageHead>
        <p v-if="kasbon && kasbon.phase.startsWith('ditolak') && kasbon.tolak_alasan" class="kp-reject" role="alert"><b>Alasan Penolakan!</b> {{ kasbon.tolak_alasan }}</p>
        <form class="batch-card kp-form" @submit.prevent="save">
            <div class="kp-grid">
                <label class="fld"><span>No Dokumen</span><input :value="kasbon?.no_doc ?? ''" readonly placeholder="Automatic" aria-readonly="true" /></label>
                <label class="fld"><span>Tanggal <i aria-hidden="true">*</i></span><input v-model="form.tgl_doc" type="date" required aria-required="true" :aria-invalid="!!err('tgl_doc')" /><small v-if="err('tgl_doc')" class="error">{{ err('tgl_doc') }}</small></label>
                <label class="fld"><span>Keperluan <i aria-hidden="true">*</i></span><input v-model="form.keperluan" maxlength="255" required placeholder="Keperluan" :aria-invalid="!!err('keperluan')" /><small v-if="err('keperluan')" class="error">{{ err('keperluan') }}</small></label>
                <label class="fld"><span>Nominal Kasbon</span><input :value="fmt(nominal)" readonly aria-readonly="true" class="kp-ro" /><small class="hint">Dihitung dari harga satuan x qty item PR.</small></label>
                <label class="fld"><span>Keterangan <i aria-hidden="true">*</i></span><textarea v-model="form.keterangan" rows="2" maxlength="500" required placeholder="Keterangan" :aria-invalid="!!err('keterangan')" /><small v-if="err('keterangan')" class="error">{{ err('keterangan') }}</small></label>
                <div class="fld"><span>COA</span><CoaPicker v-model="form.coa" v-model:label="coaLabel" url="/kasbon-pr/coa" aria-label="COA kasbon" /><small v-if="err('coa')" class="error">{{ err('coa') }}</small><small class="hint">Opsional; Finance dapat mengubahnya saat approval.</small></div>
            </div>

            <h3 class="kp-h">Dokumen</h3>
            <div class="kp-grid">
                <ul v-if="existing.length" class="kp-old kp-full"><li v-for="d in existing" :key="d.id"><a :href="appUrl(d.href)" class="file-dl code">{{ d.name }}</a><button type="button" class="kp-x" :aria-label="`Hapus ${d.name}`" @click="drop(d.id)">Hapus</button></li></ul>
                <div v-if="slots >= 1" class="fld"><span>Dokumen 1</span><div class="kp-file" :class="{ has: files.f1 }"><input type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" aria-label="Dokumen 1" @change="pick('f1')" /><span class="pick" aria-hidden="true">Pilih file</span><span class="name">{{ files.f1 ? files.f1.name : 'Belum ada file dipilih' }}</span></div></div>
                <div v-if="slots >= 2" class="fld"><span>Dokumen 2</span><div class="kp-file" :class="{ has: files.f2 }"><input type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" aria-label="Dokumen 2" @change="pick('f2')" /><span class="pick" aria-hidden="true">Pilih file</span><span class="name">{{ files.f2 ? files.f2.name : 'Belum ada file dipilih' }}</span></div></div>
            </div>

            <h3 class="kp-h">Transfer ke</h3>
            <div class="kp-grid kp-bank">
                <label class="fld"><span>Bank <i aria-hidden="true">*</i></span><input v-model="form.bank" maxlength="100" required placeholder="Bank" :aria-invalid="!!err('bank')" /><small v-if="err('bank')" class="error">{{ err('bank') }}</small></label>
                <label class="fld"><span>Nomor Rekening <i aria-hidden="true">*</i></span><input v-model="form.no_rekening" maxlength="50" required placeholder="Nomor Rekening" :aria-invalid="!!err('no_rekening')" /><small v-if="err('no_rekening')" class="error">{{ err('no_rekening') }}</small></label>
                <label class="fld"><span>Nama Rekening <i aria-hidden="true">*</i></span><input v-model="form.nama_rekening" maxlength="100" required placeholder="Nama Pemilik Rekening" :aria-invalid="!!err('nama_rekening')" /><small v-if="err('nama_rekening')" class="error">{{ err('nama_rekening') }}</small></label>
            </div>

            <h3 class="kp-h">Kasbon PR Non PO</h3>
            <div class="kp-grid">
                <label class="fld"><span>Jenis PR <i aria-hidden="true">*</i></span>
                    <select v-model="jenisSel" :disabled="edit" aria-label="Jenis PR" @change="loadCands"><option value="">Pilih jenis PR</option><option v-for="j in jenis" :key="j.value" :value="j.value">{{ j.label }}</option></select></label>
                <label class="fld"><span>No. PR <i aria-hidden="true">*</i></span>
                    <select v-if="!edit" v-model="prSel" :disabled="!jenisSel || loading" aria-label="No. PR" @change="loadPr"><option value="">- No PR -</option><option v-for="c in cands" :key="c.key" :value="c.key">{{ c.no_pr }} - {{ c.departemen }}</option></select>
                    <input v-else :value="kasbon!.no_pr" readonly aria-readonly="true" />
                    <small v-if="jenisSel && !loading && !edit && !cands.length" class="hint">Tidak ada PR {{ jenisSel }} yang menunggu kasbon (Disetujui, metode Kasbon, belum punya kasbon).</small>
                    <small v-if="cands.length >= limit" class="hint">Dibatasi {{ limit }} PR terbaru.</small></label>
            </div>
            <p v-if="loadError" class="error kp-pad" role="alert">{{ loadError }}</p>

            <template v-if="pr">
                <div class="kp-prinfo"><MetodeChip kind="jenis" :value="pr.jenis" :label="pr.jenis" /><span><b>{{ pr.no_pr }}</b> · {{ pr.departemen || '—' }} · {{ pr.pembuat || '—' }} · PR {{ tanggal(pr.tgl_pr) }}</span></div>
                <div class="kp-wrap"><table class="kp-table">
                    <thead><tr><th class="c">No.</th><th>Material Name</th><th class="r">Qty</th><th>Unit</th><th class="r">Harga Satuan</th><th class="r">Total</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in pr.items" :key="i.ref"><td class="c">{{ n + 1 }}</td><td class="up"><b>{{ i.nama }}</b><small v-if="i.spec" class="sub">{{ i.spec }}</small></td><td class="r">{{ fmt(i.qty) }}</td><td>{{ i.unit || '—' }}</td>
                            <td class="r in"><DecimalMoneyInput v-model="form.harga[String(i.ref)]" :max-digits="15" :decimals="2" :aria-label="`Harga satuan ${i.nama}`" /></td><td class="r">{{ fmt(lineTotal(i)) }}</td></tr>
                    </tbody>
                    <tfoot><tr><td colspan="5" class="r"><b>Grand Total</b></td><td class="r"><b>{{ fmt(nominal) }}</b></td></tr></tfoot>
                </table></div>
                <p class="kp-note">Nilai PR: <b>{{ rupiah(num(pr.nilai_pr)) }}</b></p>
                <label v-if="lebih" class="fld kp-lebih"><span>Alasan nominal melebihi nilai PR <i aria-hidden="true">*</i></span><textarea v-model="form.alasan_lebih" rows="2" maxlength="300" placeholder="Jelaskan mengapa nominal kasbon melebihi nilai PR" :aria-invalid="!!err('alasan_lebih')" /><small v-if="err('alasan_lebih')" class="error">{{ err('alasan_lebih') }}</small></label>
                <div v-if="pr.documents.length" class="kp-prdocs"><span>Dokumen PR</span><DocList :documents="pr.documents" /></div>
            </template>

            <p v-if="error" class="error kp-pad" role="alert">{{ error }}</p>
            <p v-for="m in serverErrors" :key="m" class="error kp-pad" role="alert">{{ m }}</p>
            <div class="kp-foot"><Link class="btn btn-outline" :href="appUrl('/kasbon-pr')">Batal</Link><button type="submit" class="btn btn-accent" :disabled="confirming || form.processing">Simpan</button></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.kp-form { padding: 16px; }
.kp-reject { margin: 0 0 12px; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.kp-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.kp-bank { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.kp-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld i { color: #C0392B; font-style: normal; }
.fld input, .fld select, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: not-allowed; }
.kp-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.hint { font-weight: 400; color: var(--ink-70); }
.kp-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.kp-file { position: relative; display: flex; align-items: center; gap: 10px; height: 44px; padding: 0 10px 0 6px; background: #fff; border: 1px solid #6F7F94; border-radius: 8px; min-width: 0; }
.kp-file:hover { border-color: var(--navy); }
.kp-file:focus-within { outline: 2px solid var(--navy); outline-offset: 2px; }
.kp-file input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
.kp-file .pick { flex: none; padding: 6px 12px; border-radius: 6px; background: var(--navy-50); color: var(--navy); font-size: 13px; font-weight: 600; }
.kp-file .name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; font-weight: 400; color: var(--ink-70); }
.kp-file.has .name { color: var(--ink); font-weight: 600; }
.kp-old { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; }
.kp-old li { display: flex; align-items: center; gap: 10px; }
.kp-x { box-sizing: border-box; min-height: 28px; margin: 0; padding: 2px 10px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; cursor: pointer; }
.kp-prinfo { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin: 14px 0 10px; font-size: 13px; }
.kp-wrap { overflow-x: auto; }
.kp-table { width: 100%; min-width: 760px; border-collapse: collapse; }
.kp-table th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.kp-table td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.kp-table tfoot td { background: var(--navy-50); }
.kp-table .c { text-align: center; width: 56px; } .kp-table .r { text-align: right; } .kp-table td.in { width: 200px; }
.kp-table td.in input { margin: 0; width: 100%; }
.kp-table .up { text-transform: uppercase; }
.kp-table .sub { display: block; font-size: 11px; color: var(--ink-70); font-weight: 400; text-transform: none; }
.kp-note { margin: 10px 0 0; font-size: 13px; color: var(--ink-70); }
.kp-lebih { margin-top: 12px; }
.kp-prdocs { display: grid; gap: 6px; margin-top: 14px; font-size: 13px; }
.kp-prdocs > span { font-weight: 600; }
.kp-pad { margin: 12px 0 0; }
.kp-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
@media (max-width: 900px) { .kp-grid, .kp-bank { grid-template-columns: 1fr; } }
</style>
