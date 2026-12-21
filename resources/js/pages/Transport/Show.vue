<script setup lang="ts">
// Detail Input Transportasi (RE expense transport_view): semua isian terkunci. Edit dan Hapus ada di daftar Input Transportasi.
import { appUrl } from '../../composables/appUrl';
import { rupiah } from '../../composables/costing';
import PageHead from '../../components/PageHead.vue';
import DocList from '../../components/DocList.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { tanggal } from '../../types/prDepartemen';

type T = { id: number; no_doc: string; tgl_doc: string; nopol: string; km_awal: number; km_akhir: number | null; total_km: number; rute: string; keperluan: string; bensin: string; tol: string; parkir: string;
    lainnya: string; total: string; coa: string; nm_coa: string; keterangan: string | null; nama: string | null; pengajuan_no: string | null; status: string; status_label: string; bukti: { name: string; href: string } | null };
defineProps<{ transport: T }>();
const pill = (s: string) => (s === 'disetujui' ? 'st-disetujui' : s === 'ditolak' ? 'st-ditolak' : 'st-menunggu');
</script>

<template>
    <Head :title="`Transportasi ${transport.no_doc}`" /><AppLayout title="Input Transportasi" full-width>
        <PageHead :title="`Transportasi ${transport.no_doc}`" :description="transport.keperluan"><Link class="btn btn-ghost" :href="appUrl('/transport')">← Kembali</Link></PageHead>
        <form class="batch-card tr-form" @submit.prevent>
            <div class="tr-grid">
                <label class="fld"><span>No Dokumen</span><input :value="transport.no_doc" readonly /></label>
                <div class="fld"><span>Status</span><div class="tr-st"><span class="badge" :class="pill(transport.status)">{{ transport.status_label }}</span><small v-if="transport.pengajuan_no" class="muted">&nbsp;Pengajuan {{ transport.pengajuan_no }}</small></div></div>
                <label class="fld"><span>Tanggal</span><input :value="tanggal(transport.tgl_doc)" readonly /></label>
                <label class="fld"><span>Nama</span><input :value="transport.nama || '—'" readonly /></label>
                <label class="fld tr-full"><span>COA</span><input :value="`${transport.coa} - ${transport.nm_coa}`" readonly /></label>
            </div>
            <h3 class="tr-h">Berangkat</h3>
            <div class="tr-grid">
                <label class="fld"><span>No. Polisi</span><input :value="transport.nopol" readonly /></label>
                <label class="fld"><span>KM Awal</span><input :value="transport.km_awal.toLocaleString('id-ID')" readonly /></label>
            </div>
            <h3 class="tr-h">Pulang</h3>
            <div class="tr-grid">
                <label class="fld"><span>Keperluan</span><input :value="transport.keperluan" readonly /></label>
                <label class="fld"><span>Rute</span><input :value="transport.rute" readonly /></label>
                <label class="fld"><span>Bensin</span><input :value="rupiah(Number(transport.bensin))" readonly class="tr-ro" /></label>
                <label class="fld"><span>Tol</span><input :value="rupiah(Number(transport.tol))" readonly class="tr-ro" /></label>
                <label class="fld"><span>Parkir</span><input :value="rupiah(Number(transport.parkir))" readonly class="tr-ro" /></label>
                <label class="fld"><span>Transport / Lain-Lain</span><input :value="rupiah(Number(transport.lainnya))" readonly class="tr-ro" /></label>
                <label class="fld"><span>KM Akhir</span><input :value="transport.km_akhir?.toLocaleString('id-ID') ?? '-'" readonly /></label>
                <label class="fld"><span>Total KM</span><input :value="transport.total_km.toLocaleString('id-ID')" readonly class="tr-ro" /></label>
                <label class="fld"><span>Total Transport</span><input :value="rupiah(Number(transport.total))" readonly class="tr-ro" /></label>
                <div class="fld"><span>Dokumen bukti</span><DocList :documents="transport.bukti ? [transport.bukti] : []" /></div>
                <label class="fld tr-full"><span>Keterangan</span><textarea :value="transport.keterangan ?? ''" rows="2" readonly /></label>
            </div>
        </form>
    </AppLayout>
</template>

<style scoped>
.tr-form { padding: 16px; margin-top: 14px; }
.tr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.tr-full { grid-column: 1 / -1; }
.fld { display: grid; gap: 5px; align-content: start; font-size: 12px; font-weight: 600; color: var(--ink-70); }
.fld input, .fld textarea { margin: 0; width: 100%; }
.fld input[readonly], .fld textarea[readonly] { background: #E9EDF3; color: var(--ink-70); cursor: default; }
.tr-ro { text-align: right; font-weight: 700; color: var(--navy) !important; }
.tr-st { display: flex; align-items: center; min-height: 44px; font-weight: 400; }
.tr-h { margin: 22px 0 10px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
@media (max-width: 900px) { .tr-grid { grid-template-columns: 1fr; } }
</style>
