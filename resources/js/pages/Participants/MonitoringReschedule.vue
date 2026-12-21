<script setup lang="ts">
// Monitoring Peserta › tab Reschedule (MON-FR-07): hanya memantau; proses konfirmasi ulang, Deal ulang, dan refund tetap di Quotation dan Refund.
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import { appUrl } from '../../composables/appUrl';

type Row = { id: number; id_penjualan: number; id_quotation: number; nama: string; instansi: string | null; no_wa: string | null; nomor_program: string; judul: string; lama: [string, string] | null; baru: [string, string];
    nomor_quotation: string; sales: string | null; pembayaran: string; invoice: string | null; status: string; kelompok: string; refund: string | null };
const props = defineProps<{ rows: Row[]; canQuotation: boolean; canRefund: boolean }>();
const q = ref('');
const program = ref('');
const kelompok = ref('');
const ringkasan: [string, string][] = [['belum', 'Belum menjawab'], ['perlu', 'Perlu diproses di Quotation'], ['refund', 'Refund berjalan'], ['selesai', 'Selesai']];
const programs = computed(() => [...new Map(props.rows.map((r) => [String(r.id_penjualan), `${r.nomor_program} · ${r.judul}`])).entries()]);
const dasar = computed(() => {
    const cari = q.value.trim().toLowerCase();
    return props.rows.filter((r) => (!program.value || String(r.id_penjualan) === program.value)
        && (!cari || [r.nama, r.instansi, r.nomor_program, r.judul, r.nomor_quotation, r.sales, r.refund].join(' ').toLowerCase().includes(cari)));
});
const tampil = computed(() => dasar.value.filter((r) => !kelompok.value || r.kelompok === kelompok.value));
const date = (iso?: string | null) => (iso ? new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const range = (r?: [string, string] | null) => (!r ? '—' : !r[1] || r[0] === r[1] ? date(r[0]) : `${date(r[0])} – ${date(r[1])}`);
</script>

<template>
    <Head title="Monitoring Peserta" />
    <AppLayout title="Monitoring Peserta" full-width>
        <PageHead title="Monitoring Peserta" />
        <div class="batch-card">
            <nav class="tabs" aria-label="Monitoring Peserta"><Link :href="appUrl('/manage-peserta/monitoring')">Peserta</Link><Link :href="appUrl('/manage-peserta/monitoring/reschedule')" aria-current="page">Reschedule<span v-if="rows.length" class="nav-count">{{ rows.length }}</span></Link></nav>
            <p v-if="!rows.length" class="dash-empty">Belum ada peserta reschedule. Peserta muncul di sini setelah tanggal Penjualan Program diubah dan quotation naik revisi.</p>
            <template v-else>
                <div class="mon-kpis"><button v-for="[key, label] in ringkasan" :key="key" type="button" class="mon-kpi" :class="{ on: kelompok === key }" :aria-pressed="kelompok === key" @click="kelompok = kelompok === key ? '' : key"><b>{{ dasar.filter((r) => r.kelompok === key).length }}</b><span>{{ label }}</span></button></div>
                <form class="filters" @submit.prevent><label class="grow">Cari<input v-model="q" type="search" maxlength="100" placeholder="Cari peserta, instansi, program, quotation, Sales, atau nomor refund…" /></label><label>Program<select v-model="program"><option value="">Semua program</option><option v-for="[id, label] in programs" :key="id" :value="id">{{ label }}</option></select></label></form>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th class="num">No</th><th>Peserta</th><th>Program</th><th>Quotation</th><th>Pembayaran</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, n) in tampil" :key="r.id"><td class="num">{{ n + 1 }}</td>
                            <td>{{ r.nama }}<br><span class="muted">{{ r.instansi }} · {{ r.no_wa }}</span></td>
                            <td><span class="code">{{ r.nomor_program }}</span><br>{{ r.judul }}<br><span class="muted">Lama: <s>{{ range(r.lama) }}</s></span><br>Baru: {{ range(r.baru) }}</td>
                            <td><span class="code">{{ r.nomor_quotation }}</span><br><span class="muted">{{ r.sales }}</span></td>
                            <td>{{ r.pembayaran }}<br><span class="code muted">{{ r.invoice }}</span></td>
                            <td>{{ r.status }}</td>
                            <td><ActionMenu v-if="canQuotation || (canRefund && r.refund)"><Link v-if="canQuotation" :href="appUrl(`/quotation/${r.id_quotation}`)">Buka di Quotation</Link><Link v-if="canRefund && r.refund" :href="appUrl('/refund')">Lihat Refund</Link></ActionMenu></td></tr>
                        <tr v-if="!tampil.length"><td colspan="7">Tidak ada peserta yang cocok dengan filter.</td></tr>
                    </tbody>
                </table></div>
            </template>
        </div>
    </AppLayout>
</template>
