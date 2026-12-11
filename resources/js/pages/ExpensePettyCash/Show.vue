<script setup lang="ts">
// Detail Pencatatan Petty Cash (RE expense_petty_cash pencatatan/view): kotak budget, header terkunci, tabel item dengan evidence, preview jurnal. Edit dan Hapus ada di daftar.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import DocList from '../../components/DocList.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { tanggal } from '../../types/prDepartemen';
import { rp, statusPill, type Pencatatan } from '../../types/pettyCash';

defineProps<{ pencatatan: Pencatatan }>();
</script>

<template>
    <Head :title="`Pencatatan ${pencatatan.no_pencatatan}`" /><AppLayout title="Transaksi Petty Cash" full-width>
        <PageHead :title="`Pencatatan ${pencatatan.no_pencatatan}`" :description="pencatatan.master"><Link class="btn btn-ghost" :href="appUrl('/petty-cash')">← Kembali</Link></PageHead>
        <div class="pc-boxes">
            <div class="pc-box"><span>Budget</span><b>{{ rp(pencatatan.budget.budget) }}</b></div>
            <div class="pc-box warn"><span>Budget Terpakai</span><b>{{ rp(pencatatan.budget.terpakai) }}</b></div>
            <div class="pc-box ok"><span>Sisa Budget</span><b>{{ rp(pencatatan.budget.sisa) }}</b></div>
        </div>
        <form class="batch-card pc-form" @submit.prevent>
            <div class="pc-grid">
                <label class="fld"><span>No Pencatatan</span><input :value="pencatatan.no_pencatatan" readonly /></label>
                <div class="fld"><span>Status</span><div class="pc-st"><span class="badge" :class="statusPill(pencatatan.status)">{{ pencatatan.status_label }}</span><small v-if="pencatatan.no_pelaporan" class="muted">&nbsp;Pelaporan {{ pencatatan.no_pelaporan }}</small></div></div>
                <label class="fld"><span>Tanggal</span><input :value="tanggal(pencatatan.tanggal)" readonly /></label>
                <label class="fld"><span>Request By</span><input :value="pencatatan.request_by" readonly /></label>
                <label class="fld"><span>Dibuat oleh</span><input :value="pencatatan.nama || '—'" readonly /></label>
                <label class="fld"><span>Grand Total</span><input :value="rp(pencatatan.grand_total)" readonly class="pc-ro" /></label>
                <label class="fld pc-full"><span>Keterangan</span><textarea :value="pencatatan.keterangan ?? ''" rows="2" readonly /></label>
            </div>
            <h3 class="pc-h">Detail Item Pengeluaran</h3>
            <div class="pc-wrap"><table class="pc-table">
                <thead><tr><th class="c">No</th><th>COA</th><th>Pengeluaran</th><th>Spesifikasi</th><th class="r">Jumlah</th><th class="r">Nominal</th><th class="r">Total</th><th>Evidence</th></tr></thead>
                <tbody>
                    <tr v-for="(l, i) in pencatatan.lines" :key="l.id"><td class="c">{{ i + 1 }}</td><td>{{ l.coa_code }} - {{ l.nm_coa }}</td><td>{{ l.pengeluaran }}</td><td>{{ l.spesifikasi || '—' }}</td>
                        <td class="r">{{ l.jumlah }}</td><td class="r">{{ Number(l.nominal).toLocaleString('id-ID') }}</td><td class="r">{{ Number(l.total).toLocaleString('id-ID') }}</td><td><DocList :documents="l.bukti" /></td></tr>
                </tbody>
                <tfoot>
                    <tr><td colspan="6" class="r"><b>Grand Total</b></td><td class="r"><b>{{ Number(pencatatan.grand_total).toLocaleString('id-ID') }}</b></td><td></td></tr>
                    <tr><td colspan="6" class="r">Budget</td><td class="r">{{ Number(pencatatan.budget.budget).toLocaleString('id-ID') }}</td><td></td></tr>
                    <tr><td colspan="6" class="r">Sisa Budget</td><td class="r">{{ Number(pencatatan.budget.sisa).toLocaleString('id-ID') }}</td><td></td></tr>
                </tfoot>
            </table></div>
            <h3 class="pc-h">Preview Jurnal</h3>
            <p class="hint">Jurnal sebenarnya dibentuk saat pelaporan di-approve.</p>
            <div class="pc-wrap"><table class="pc-jur">
                <thead><tr><th>COA</th><th>Nama Account</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                <tbody><tr v-for="(j, i) in pencatatan.jurnal" :key="i"><td>{{ j.coa }}</td><td>{{ j.nm_coa }}</td><td class="r">{{ Number(j.debit) ? Number(j.debit).toLocaleString('id-ID') : '' }}</td><td class="r">{{ Number(j.kredit) ? Number(j.kredit).toLocaleString('id-ID') : '' }}</td></tr></tbody>
            </table></div>
        </form>
    </AppLayout>
</template>

<style scoped>
.pc-boxes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 0 0 14px; }
.pc-box { display: grid; gap: 4px; padding: 14px 16px; border-radius: 8px; background: var(--navy); color: #fff; }
.pc-box span { font-size: 12px; opacity: .85; } .pc-box b { font-size: 20px; }
.pc-box.warn { background: #8A6414; } .pc-box.ok { background: #1F6B4F; }
.pc-form { padding: 16px; }
.pc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.pc-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly], .fld textarea[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: default; }
.pc-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.pc-st { display: flex; align-items: center; min-height: 44px; font-weight: 400; }
.hint { margin: 0 0 8px; color: var(--ink-70); font-size: 12px; }
.pc-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
.pc-wrap { overflow-x: auto; }
.pc-table, .pc-jur { width: 100%; border-collapse: collapse; }
.pc-table { min-width: 900px; } .pc-jur { min-width: 520px; }
.pc-table th, .pc-jur th { padding: 9px 10px; background: var(--navy); color: #fff; font-size: 12px; text-align: left; }
.pc-table td, .pc-jur td { padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.pc-table tfoot td { background: var(--navy-50); }
.pc-table .c { text-align: center; width: 48px; } .pc-table .r, .pc-jur .r { text-align: right; white-space: nowrap; }
@media (max-width: 900px) { .pc-grid, .pc-boxes { grid-template-columns: 1fr; } }
</style>
