<script setup lang="ts">
// Detail Penerimaan Piutang (RE detail_page): ringkasan, tabel per invoice, jurnal dengan baris Balancing, dan Rollback bila jurnal masih draf.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

type Item = { id: number; nomor: string; tax: string; pph: string; saldo: string; alok: string; admin: string; sisa: string; lunas: boolean };
type Row = { id: number; no_surat: string; tanggal: string; bank: string; keterangan: string; customer: string; pph: string; nominal: string; uang_masuk: string; total_pph: string; kontrol: string; posted: boolean; can_rollback: boolean;
    items: Item[]; jurnal: { tanggal: string; coa: string; nama: string; keterangan: string; debit: string; kredit: string }[]; total_debit: string; total_kredit: string };
const props = defineProps<{ row: Row; can: { delete: boolean } }>();
const confirmation = useConfirmedMutation();
const en = (v: string) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 });
const idn = (v: string) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function rollback() {
    confirmation.visit('post', `/penerimaan-piutang/${props.row.id}/rollback`, {}, { title: 'Konfirmasi', text: 'Rollback penerimaan ini? Saldo piutang dan sisa alokasi bank akan dipulihkan.', confirmLabel: 'Ya, rollback', danger: true });
}
</script>

<template>
    <Head title="Penerimaan Piutang" /><AppLayout title="Penerimaan Piutang" full-width>
        <PageHead title="Penerimaan Piutang" />
        <div class="batch-card pp-show">
            <div class="pp-crumb"><Link :href="appUrl('/penerimaan-piutang') + '#tab_report'">Report Penerimaan</Link> / Detail</div>
            <dl class="pp-kv">
                <div><dt>Customer</dt><dd>{{ row.customer }}</dd></div>
                <div><dt>Nomor Penerimaan</dt><dd>{{ row.no_surat }}</dd></div>
                <div><dt>Tanggal rekening koran</dt><dd>{{ dmy(row.tanggal) }}</dd></div>
                <div><dt>Bank</dt><dd>{{ row.bank }}</dd></div>
                <div><dt>Status</dt><dd><span class="pp-lbl">Used</span></dd></div>
                <div><dt>PPh 23</dt><dd>{{ row.pph === 'Potong PPh 23' ? 'Dipotong' : 'Tidak dipotong' }}</dd></div>
                <div><dt>Uang masuk</dt><dd>Rp {{ idn(row.uang_masuk) }}</dd></div>
                <div><dt>Total PPh 23</dt><dd>Rp {{ idn(row.total_pph) }}</dd></div>
                <div><dt>Kontrol</dt><dd :class="Number(row.kontrol) === 0 ? 'ok' : 'bad'">{{ idn(row.kontrol) }}</dd></div>
            </dl>
            <div class="table-wrap"><table class="pp-tbl" aria-label="Daftar invoice penerimaan">
                <thead><tr><th>Nomor Invoice</th><th>TAX Code</th><th class="r">PPH 23</th><th class="r">Piutang Dagang</th><th class="r">Alokasi Penerimaan</th><th class="r">Biaya Admin</th><th class="r">Sisa Piutang</th><th>Status</th></tr></thead>
                <tbody><tr v-for="i in row.items" :key="i.id"><td>{{ i.nomor }}</td><td><span class="pp-tax">{{ i.tax }}</span></td><td class="r">{{ en(i.pph) }}</td><td class="r">{{ en(i.saldo) }}</td><td class="r">{{ en(i.alok) }}</td><td class="r">{{ en(i.admin) }}</td><td class="r">{{ en(i.sisa) }}</td>
                    <td><span class="pp-lbl" :class="{ part: !i.lunas }">{{ i.lunas ? 'Lunas' : 'Sisa piutang' }}</span></td></tr></tbody>
            </table></div>
            <h3 class="pp-h">Jurnal Penerimaan Piutang</h3>
            <p v-if="!row.jurnal.length" class="pp-muted">Belum ada baris jurnal untuk penerimaan ini.</p>
            <div v-else class="table-wrap"><table class="pp-tbl" aria-label="Jurnal penerimaan">
                <thead><tr><th>Tanggal Jurnal</th><th>COA</th><th>Nama Account</th><th>Deskripsi</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead>
                <tbody>
                    <tr v-for="(j, n) in row.jurnal" :key="n"><td class="nw">{{ dmy(j.tanggal) }}</td><td>{{ j.coa }}</td><td>{{ j.nama }}</td><td>{{ j.keterangan }}</td><td class="r">{{ en(j.debit) }}</td><td class="r">{{ en(j.kredit) }}</td></tr>
                    <tr><td colspan="4" class="c"><b>Balancing</b></td><td class="r"><b>{{ en(row.total_debit) }}</b></td><td class="r"><b>{{ en(row.total_kredit) }}</b></td></tr>
                </tbody>
            </table></div>
            <div class="pp-foot">
                <Link class="btn pp-back" :href="appUrl('/penerimaan-piutang') + '#tab_report'">Back</Link>
                <button v-if="can.delete && row.can_rollback" type="button" class="btn pp-rb" @click="rollback">Rollback</button>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.pp-show { padding: 20px 24px; display: grid; gap: 14px; } .pp-crumb { font-size: 13px; color: var(--ink-70); }
.pp-kv { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 8px 20px; margin: 0; }
.pp-kv dt { font-size: 11px; color: var(--ink-70); text-transform: uppercase; } .pp-kv dd { margin: 0; font-weight: 600; word-break: break-word; }
.ok { color: #1E7B3A; } .bad { color: #9C2636; }
.pp-lbl { display: inline-block; padding: 2px 10px; border-radius: 10px; background: #E7F4EA; color: #1E7B3A; font-size: 12px; font-weight: 700; } .pp-lbl.part { background: #fff3cd; color: #7a5b00; }
.pp-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.pp-tbl th, .pp-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .pp-tbl th { background: var(--navy-50); font-size: 12px; }
.pp-tbl .r { text-align: right; } .pp-tbl .c { text-align: center; } .pp-tbl .nw { white-space: nowrap; }
.pp-tax { display: inline-block; padding: 1px 8px; border-radius: 4px; background: var(--navy-50); color: var(--navy); font-size: 11px; font-weight: 700; }
.pp-h { margin: 6px 0 0; font-size: 16px; color: var(--navy); } .pp-muted { color: var(--ink-70); margin: 0; }
.pp-foot { display: flex; gap: 8px; }
.pp-back { background: #9C2636; border-color: #9C2636; color: #fff; } .pp-back:hover { background: #7d1e2b; border-color: #7d1e2b; }
.pp-rb { background: #fff; border-color: #9C2636; color: #9C2636; } .pp-rb:hover { background: #9C2636; color: #fff; }
</style>
