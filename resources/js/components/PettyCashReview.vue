<script setup lang="ts">
// Ringkasan, kontrol saldo, dan panel per pencatatan (item, bukti, jurnal) untuk Konfirmasi, Detail Pelaporan, dan Review Approval Petty Cash
// (RE expense_petty_cash partials/pc_review.php: pc_summary, pc_kontrol, pc_panel). Hanya baca; isian saldo ada di halaman Konfirmasi.
import DocList from './DocList.vue';
import { tanggal } from '../types/prDepartemen';
import { rp, statusPill, type Pelaporan } from '../types/pettyCash';

defineProps<{ p: Pelaporan; journalNote?: string }>();
</script>

<template>
    <div class="pcr">
        <div class="pcr-sum">
            <div><span>No Pelaporan</span><b>{{ p.no_pelaporan }}</b></div>
            <div><span>Petty Cash</span><b>{{ p.master }}</b></div>
            <div><span>Periode</span><b>{{ tanggal(p.periode_start) }} s/d {{ tanggal(p.periode_end) }}</b></div>
            <div><span>Pembuat</span><b>{{ p.nama || '—' }}</b></div>
            <div><span>Jumlah Pencatatan</span><b>{{ p.pencatatan.length }} item</b></div>
            <div><span>Grand Total</span><b>{{ rp(p.grand_total) }}</b></div>
            <div><span>Sisa Budget</span><b>{{ rp(p.kontrol.saldo) }}</b></div>
            <div><span>Status</span><span class="badge" :class="statusPill(p.status)">{{ p.status_label }}</span></div>
            <div v-if="p.refill"><span>Refill</span><b>{{ p.refill.nomor }}</b><small>{{ p.refill.status === 'paid' ? `Dibayar ${tanggal(p.refill.paid_date)}` : 'Menunggu Request Payment' }}</small></div>
        </div>
        <p v-if="p.status === 'reject' && p.alasan_reject" class="pcr-reject" role="alert"><b>Alasan penolakan:</b> {{ p.alasan_reject }}</p>

        <p v-if="p.saldo_petty_cash === null && p.status !== 'draft'" class="pcr-old" role="status">Pelaporan lama, dibuat sebelum ada field Saldo Petty Cash.</p>
        <section v-if="p.saldo_petty_cash !== null" class="pcr-kontrol" :class="{ diff: Number(p.selisih_saldo) !== 0 }" aria-label="Kontrol saldo petty cash">
            <h3>Kontrol Saldo Petty Cash</h3>
            <dl>
                <div><dt>Total Budget (plafon)</dt><dd>{{ rp(p.kontrol.budget) }}</dd></div>
                <div><dt>− Grand Total pelaporan ini</dt><dd>{{ rp(p.kontrol.grand_total) }}</dd></div>
                <div><dt>− Pengeluaran lain yang belum di-refill</dt><dd>{{ rp(p.kontrol.lain) }}</dd></div>
                <div><dt>= Saldo seharusnya</dt><dd>{{ rp(p.saldo_seharusnya) }}</dd></div>
                <div><dt>Saldo Petty Cash (hitung fisik)</dt><dd>{{ rp(p.saldo_petty_cash) }}</dd></div>
                <div><dt>Selisih</dt><dd>{{ Number(p.selisih_saldo) === 0 ? 'Sesuai' : rp(p.selisih_saldo) }}</dd></div>
            </dl>
            <p v-if="Number(p.selisih_saldo) !== 0" class="pcr-warn" role="alert"><b>Peringatan:</b> uang fisik {{ Number(p.selisih_saldo) < 0 ? 'kurang' : 'lebih' }} dari saldo seharusnya ({{ rp(Math.abs(Number(p.selisih_saldo))) }}).</p>
            <p v-if="p.alasan_selisih" class="pcr-why"><b>Alasan selisih:</b> {{ p.alasan_selisih }}</p>
        </section>

        <h3 class="pcr-h">Detail Pencatatan</h3>
        <p v-if="!p.pencatatan.length" class="notice">Tidak ada pencatatan dalam pelaporan ini.</p>

        <section v-for="c in p.pencatatan" :key="c.id" class="pcr-panel">
            <header><b>{{ c.no_pencatatan }}</b><span>{{ tanggal(c.tanggal) }} · {{ c.request_by }}</span><span class="pcr-tot">{{ rp(c.grand_total) }}</span></header>
            <p v-if="c.keterangan" class="pcr-ket">{{ c.keterangan }}</p>
            <div class="pcr-wrap"><table>
                <thead><tr><th class="c">No</th><th>COA</th><th>Pengeluaran</th><th>Spesifikasi</th><th class="r">Jumlah</th><th class="r">Nominal</th><th class="r">Total</th><th>Evidence</th></tr></thead>
                <tbody><tr v-for="(l, i) in c.lines" :key="l.id">
                    <td class="c">{{ i + 1 }}</td><td>{{ l.coa_code }} - {{ l.nm_coa }}</td><td>{{ l.pengeluaran }}</td><td>{{ l.spesifikasi || '—' }}</td>
                    <td class="r">{{ l.jumlah }}</td><td class="r">{{ Number(l.nominal).toLocaleString('id-ID') }}</td><td class="r">{{ Number(l.total).toLocaleString('id-ID') }}</td>
                    <td><DocList :documents="l.bukti" /></td>
                </tr></tbody>
            </table></div>
            <details v-if="c.jurnal" class="pcr-jur" :open="p.status !== 'approved'">
                <summary>{{ p.status === 'approved' ? 'Jurnal' : (journalNote || 'Preview jurnal (dibentuk saat Approve)') }}</summary>
                <table>
                    <thead><tr><th>COA</th><th>Nama Account</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                    <tbody><tr v-for="(j, i) in c.jurnal" :key="i"><td>{{ j.coa }}</td><td>{{ j.nm_coa }}</td><td class="r">{{ Number(j.debit).toLocaleString('id-ID') }}</td><td class="r">{{ Number(j.kredit).toLocaleString('id-ID') }}</td></tr></tbody>
                    <tfoot><tr><td colspan="2"><b>Balancing</b> <small>{{ c.jurnal.reduce((s, j) => s + Number(j.debit), 0) === c.jurnal.reduce((s, j) => s + Number(j.kredit), 0) ? 'Debit dan kredit seimbang.' : 'Debit dan kredit TIDAK seimbang.' }}</small></td>
                        <td class="r"><b>{{ c.jurnal.reduce((s, j) => s + Number(j.debit), 0).toLocaleString('id-ID') }}</b></td><td class="r"><b>{{ c.jurnal.reduce((s, j) => s + Number(j.kredit), 0).toLocaleString('id-ID') }}</b></td></tr></tfoot>
                </table>
            </details>
        </section>
    </div>
</template>

<style scoped>
.pcr-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 20px; padding: 14px 16px; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.pcr-sum div { display: grid; gap: 2px; align-content: start; }
.pcr-sum span:first-child { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--ink-70); }
.pcr-sum small { font-size: 11px; color: var(--ink-70); }
.pcr-reject { margin: 12px 0 0; padding: 12px 16px; background: #FBEDEF; border: 1px solid #E3B4BA; border-left: 4px solid #9C2636; border-radius: 6px; color: #7B1C2A; }
.pcr-kontrol { margin-top: 14px; padding: 12px 16px; border: 1px solid var(--line); border-left: 4px solid var(--navy); border-radius: 6px; background: #fff; }
.pcr-kontrol.diff { border-left-color: #D99A1E; background: #FFF8E8; }
.pcr-kontrol h3 { margin: 0 0 8px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--navy); }
.pcr-kontrol dl { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin: 0; }
.pcr-kontrol dt { font-size: 12px; color: var(--ink-70); } .pcr-kontrol dd { margin: 2px 0 0; font-weight: 700; color: var(--navy); }
.pcr-why { margin: 10px 0 0; font-size: 13px; }
.pcr-warn { margin: 10px 0 0; padding: 8px 12px; background: #FFF1D0; border-radius: 6px; color: #6B4A00; font-size: 13px; }
.pcr-old { margin: 12px 0 0; padding: 10px 14px; background: var(--navy-50); border: 1px solid var(--line); border-radius: 6px; font-size: 13px; }
.pcr-h { margin: 18px 0 0; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--navy); }
.pcr-panel { margin-top: 16px; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: #fff; }
.pcr-panel > header { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding: 10px 14px; background: var(--navy); color: #fff; }
.pcr-panel > header span { font-size: 13px; opacity: .9; } .pcr-tot { margin-left: auto; font-weight: 700; opacity: 1 !important; }
.pcr-ket { margin: 0; padding: 10px 14px 0; font-size: 13px; color: var(--ink-70); }
.pcr-wrap { overflow-x: auto; }
.pcr-panel table { width: 100%; min-width: 760px; border-collapse: collapse; }
.pcr-panel th { padding: 8px 10px; background: #F2F5F9; font-size: 12px; text-align: left; color: var(--navy); }
.pcr-panel td { padding: 8px 10px; border-top: 1px solid var(--line); vertical-align: top; font-size: 13px; }
.pcr-panel .c { text-align: center; width: 48px; } .pcr-panel .r { text-align: right; white-space: nowrap; }
.pcr-jur { padding: 8px 14px 12px; border-top: 1px solid var(--line); }
.pcr-jur summary { cursor: pointer; font-size: 12px; font-weight: 600; color: var(--navy); }
.pcr-jur table { margin-top: 8px; min-width: 0; }
@media (max-width: 900px) { .pcr-sum, .pcr-kontrol dl { grid-template-columns: 1fr 1fr; } }
</style>
