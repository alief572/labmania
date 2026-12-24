<script lang="ts">
export type Proof = { id: number; name: string; href: string };
export type ExpenseLine = { key: number; tanggal: string; deskripsi: string; spesifikasi: string; qty: string; harga: string; coa: string; coaLabel: string; keterangan: string; keep: Proof[]; files: File[];
    id_kasbon_detail: number | null; kasbon_qty: string | null; kasbon_harga: string | null; kena_pph: boolean };
export const num = (v: string | number | null | undefined) => Number(String(v ?? '').replace(/,/g, '')) || 0;
export const lineTotal = (l: ExpenseLine) => Math.round(num(l.qty) * num(l.harga) * 100) / 100;
export const fmt = (v: string | number | null | undefined) => num(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
</script>
<script setup lang="ts">
// Tabel Detail Realisasi (ESP-FR-27 – ESP-FR-32). terkunci: baris mengikuti item kasbon, kasbon awal di samping realisasi; selain itu baris bebas.
// program: laporan Pengajuan Biaya (bukti lama tidak dihapus satu per satu; unggahan baru menggantikannya).
import { appUrl } from '../composables/appUrl';
import CoaPicker from './CoaPicker.vue';
import DecimalMoneyInput from './DecimalMoneyInput.vue';

const props = defineProps<{ lines: ExpenseLine[]; terkunci: boolean; wajibBukti: boolean; maxFiles: number; pajak: boolean; program?: boolean; hargaDesimal?: number }>();
const emit = defineEmits<{ remove: [index: number] }>();
// Menambah pilihan baru ke yang sudah dipilih, sampai batas bukti per baris; nama yang sama tidak diulang.
function pick(l: ExpenseLine, e: Event) {
    const t = e.target as HTMLInputElement;
    const baru = Array.from(t.files ?? []).filter(f => !l.files.some(x => x.name === f.name && x.size === f.size));
    l.files = [...l.files, ...baru].slice(0, props.maxFiles - (props.program ? 0 : l.keep.length));
    t.value = '';
}
</script>

<template>
    <div class="et-wrap"><table class="et" :class="{ bebas: !terkunci }">
        <thead>
            <template v-if="terkunci">
                <tr><th class="c" rowspan="2">No</th><th rowspan="2">Akun COA</th><th rowspan="2">Barang / Jasa</th><th rowspan="2">Spesifikasi</th><th rowspan="2">Tanggal</th><th colspan="3" class="c kas">Kasbon Awal</th>
                    <th colspan="3" class="c real">Realisasi Expense Report</th><th v-if="pajak" rowspan="2" class="c real">Kena PPh</th><th rowspan="2" class="c">Bukti<template v-if="wajibBukti"> *</template></th><th rowspan="2">Keterangan</th></tr>
                <tr><th class="r kas">Qty</th><th class="r kas">Harga</th><th class="r kas">Total</th><th class="r real2">Qty</th><th class="r real2">Harga</th><th class="r real2">Total</th></tr>
            </template>
            <tr v-else><th class="c">No</th><th>Tanggal</th><th>COA</th><th>Deskripsi</th><th>Spesifikasi</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Total</th><th v-if="pajak" class="c">Kena PPh</th><th class="c">Bukti<template v-if="wajibBukti"> *</template></th>
                <th>Keterangan</th><th class="c">Aksi</th></tr>
        </thead>
        <tbody>
            <tr v-for="(l, i) in lines" :key="l.key">
                <td class="c">{{ i + 1 }}</td>
                <template v-if="terkunci">
                    <td><b class="et-coa">{{ l.coa }}</b><small>{{ l.coaLabel.replace(`${l.coa} - `, '') }}</small></td>
                    <td><b>{{ l.deskripsi }}</b></td>
                    <td>{{ l.spesifikasi || '-' }}</td>
                </template>
                <td class="in tgl"><input v-model="l.tanggal" type="date" :aria-label="`Tanggal baris ${i + 1}`" /></td>
                <template v-if="!terkunci">
                    <td class="in coa"><CoaPicker v-model="l.coa" v-model:label="l.coaLabel" url="/expense/coa" :aria-label="`COA baris ${i + 1}`" /></td>
                    <td class="in txt"><input v-model="l.deskripsi" maxlength="500" placeholder="Deskripsi" :aria-label="`Deskripsi baris ${i + 1}`" /></td>
                    <td class="in txt"><input v-model="l.spesifikasi" maxlength="200" placeholder="Spesifikasi" :aria-label="`Spesifikasi baris ${i + 1}`" /></td>
                </template>
                <template v-else><td class="r kas">{{ fmt(l.kasbon_qty) }}</td><td class="r kas">{{ fmt(l.kasbon_harga) }}</td><td class="r kas">{{ fmt(num(l.kasbon_qty) * num(l.kasbon_harga)) }}</td></template>
                <td class="in q"><DecimalMoneyInput v-model="l.qty" :max-digits="13" :decimals="2" :aria-label="`Qty baris ${i + 1}`" /></td>
                <td class="in hrg"><DecimalMoneyInput v-model="l.harga" :max-digits="13" :decimals="hargaDesimal ?? 2" :aria-label="`Harga baris ${i + 1}`" /></td>
                <td class="r"><b>{{ fmt(lineTotal(l)) }}</b></td>
                <td v-if="pajak" class="c"><input v-model="l.kena_pph" type="checkbox" class="et-kena" :aria-label="`Kena PPh baris ${i + 1}`" /></td>
                <td class="in c bk">
                    <ul v-if="l.keep.length" class="et-old"><li v-for="p in l.keep" :key="p.id"><a :href="appUrl(p.href)" class="file-dl code">{{ p.name }}</a>
                        <button v-if="!program" type="button" class="et-x" :aria-label="`Hapus ${p.name}`" @click="l.keep = l.keep.filter(x => x.id !== p.id)">Hapus</button></li></ul>
                    <label v-if="program || l.keep.length < maxFiles" class="et-file">
                        <svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M1 3.5C1 2.7 1.7 2 2.5 2H6l1.5 2h6c.8 0 1.5.7 1.5 1.5v7c0 .8-.7 1.5-1.5 1.5h-11C1.7 14 1 13.3 1 12.5z" /></svg>Pilih File
                        <input type="file" multiple :accept="program ? '.pdf,.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx'" :aria-label="`Pilih file bukti baris ${i + 1}`" @change="pick(l, $event)" />
                    </label>
                    <small v-for="f in l.files" :key="f.name" class="et-new">{{ f.name }}</small>
                    <button v-if="l.files.length" type="button" class="et-x" :aria-label="`Batalkan file terpilih baris ${i + 1}`" @click="l.files = []">Batalkan</button>
                </td>
                <td class="in txt"><input v-model="l.keterangan" maxlength="300" placeholder="Keterangan" :aria-label="`Keterangan baris ${i + 1}`" /></td>
                <td v-if="!terkunci" class="c"><button type="button" class="et-x" :disabled="lines.length < 2" :aria-label="`Hapus baris ${i + 1}`" @click="emit('remove', i)">Hapus</button></td>
            </tr>
        </tbody>
    </table></div>
</template>

<style scoped>
.et-wrap { overflow-x: auto; }
.et { width: 100%; min-width: 1100px; border-collapse: collapse; }
/* Daftar COA menggantung di bawah isian; ruang tambahan selama terbuka supaya tidak terpotong area geser. */
.et-wrap:has(:deep(.coa-list)) { padding-bottom: 240px; }
.et.bebas th, .et.bebas td:not(.in) { padding-left: 6px; padding-right: 6px; }
.et.bebas :deep(input:not([type=file]):not([type=checkbox])) { min-width: 80px; }
.et.bebas td.coa { min-width: 170px; }
/* Satu garis rata untuk judul, teks, dan isian: teks 11px dari tepi sel = 4px sel + 1px garis + 6px dalam isian. */
.et th { padding: 6px 11px; background: var(--navy); color: #fff; font-size: 11px; text-align: left; text-transform: uppercase; vertical-align: bottom; }
.et th.kas { background: var(--navy-100); color: var(--ink); }
.et th.real { background: var(--orange); color: var(--ink); }
.et th.real2 { background: var(--orange-50); color: var(--ink); }
.et td { padding: 10px 11px 6px; border-bottom: 1px solid var(--line); vertical-align: top; font-size: 12.5px; }
.et td.in { padding: 5px 4px; }
.et td.kas { background: var(--navy-50); white-space: nowrap; }
.et th.c, .et td.c { text-align: center; }
.et th.r, .et td.r { text-align: right; white-space: nowrap; }
.et td small { display: block; font-size: 11px; color: var(--ink-70); }
.et-coa { font-family: var(--mono); }
.et :deep(input:not([type=file]):not([type=checkbox])) { width: 100%; min-width: 96px; margin: 0; }
.et td.q :deep(input) { min-width: 56px; }
.et td.hrg :deep(input) { min-width: 96px; }
.et td.tgl input { min-width: 124px; }
.et td.coa { min-width: 190px; }
.et-file { position: relative; display: inline-flex; align-items: center; justify-content: center; gap: 5px; width: 100%; min-height: 36px; padding: 0 8px; border-radius: 6px; background: var(--navy); color: #fff; font-weight: 600; white-space: nowrap; cursor: pointer; }
.et-file:hover { background: var(--navy-700); }
.et-file:focus-within { outline: 2px solid var(--orange); outline-offset: 2px; }
.et-file svg { width: 12px; height: 12px; flex: none; }
.et-file input { position: absolute; inset: 0; width: 100%; opacity: 0; cursor: pointer; }
.et-new { overflow-wrap: anywhere; }
.et-old { margin: 0 0 6px; padding: 0; list-style: none; display: grid; gap: 4px; }
.et-old li { display: flex; align-items: center; justify-content: center; gap: 6px; }
.et-x { box-sizing: border-box; min-height: 28px; min-width: 28px; margin: 3px 0 0; padding: 2px 8px; border: 1px solid #E3B4BA; border-radius: 6px; background: #fff; color: #9C2636; font-size: 12px; white-space: nowrap; cursor: pointer; }
.et-x:disabled { opacity: .45; cursor: not-allowed; }
/* Isian padat seukuran mockup hanya untuk mouse; layar sentuh tetap memakai ukuran sentuh. */
@media (pointer: fine) {
    .et-kena { width: 16px; height: 16px; min-height: 0; }
    .et :deep(input:not([type=file]):not([type=checkbox])) { height: 28px; min-height: 0; padding: 2px 6px; font-size: 12px; border-radius: 4px; }
    .et-file { min-height: 28px; font-size: 11.5px; }
}
</style>
