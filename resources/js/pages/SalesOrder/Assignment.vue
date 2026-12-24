<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import { rangePanjang, tglPanjang } from '../../composables/tanggal';
import type { Program, Product, Company } from '../../types/salesOrder';
const props = defineProps<{ surat: { id: number; nomor: string; tanggal: string; status: string; id_penjualan: number }; program: Program; judul: string; produk: Product[]; trainer: { nama: string; bidang_keahlian: string; no_telp: string; email: string | null; alamat: string }; asisten: { nama: string; jabatan: string; telp: string; email: string }; company: Company | null; jumlah_so: number; peserta_deal: number; tim?: { nomor: string; judul: string; tgl_mulai: string; tgl_selesai: string; trainer: { nama: string } | null; asisten: { nama: string } | null }[] }>();
const badge = () => (props.surat.status === 'diganti' ? ['st-draft', 'Diganti'] : props.surat.status === 'batal' ? ['st-batal', 'Batal'] : ['st-terkirim', 'Berlaku']);
const penjelasan = () => (props.surat.status === 'diganti'
    ? 'Surat ini sudah diganti oleh surat baru karena reschedule. Isinya tetap jadwal dan tim saat surat ini terbit.'
    : props.surat.status === 'batal' ? 'Surat tidak berlaku karena Penjualan Program dibatalkan.' : 'Surat penugasan trainer dan asisten untuk program ini.');
</script>
<template>
    <Head :title="surat.nomor" />
    <AppLayout title="Surat Kerja Trainer">
        <PageHead :title="`Surat Kerja Trainer ${surat.nomor}`" :description="`${trainer.nama || 'Trainer belum dipilih'} · ${judul} · program ${program.nomor}`" reference="SO-FR-13">
            <Link :href="appUrl('/sales-order?tab=surat')">← Surat Kerja Trainer</Link>
        </PageHead>
        <div class="so-detail">
            <section class="panel qv-panel" aria-label="Status surat">
                <div class="qv-panel-top"><span class="badge" :class="badge()[0]">{{ badge()[1] }}</span></div>
                <p class="qv-next"><span class="muted">{{ penjelasan() }}</span></p>
                <div class="row-actions"><a class="btn btn-primary" :href="appUrl(`/surat-kerja-trainer/${surat.id}/pdf`)" target="_blank" rel="noopener">Print Out Surat Kerja</a><Link class="btn btn-outline" data-tour-next="soProg" :href="appUrl(`/sales-order/program/${surat.id_penjualan}`)">Lihat Sales Order program</Link></div>
            </section>
            <div class="kv-grid">
                <section class="panel"><h2><span class="section-number">1</span> Data Surat</h2><dl class="kv-list">
                    <dt>Nomor</dt><dd class="code">{{ surat.nomor }}</dd>
                    <dt>Tanggal</dt><dd>{{ tglPanjang(surat.tanggal) }}</dd>
                    <dt>Penjualan Program</dt><dd><span class="code">{{ program.nomor }}</span> <span class="tag" :class="program.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ program.jenis === 'b2b' ? 'B2B' : 'Public' }}</span></dd>
                </dl></section>
                <section class="panel"><h2><span class="section-number">2</span> Trainer <span class="muted">dari Master Trainer</span></h2><dl class="kv-list">
                    <dt>Nama</dt><dd>{{ trainer.nama || '—' }}</dd>
                    <dt>Bidang keahlian</dt><dd>{{ trainer.bidang_keahlian || '—' }}</dd>
                    <dt>Telepon</dt><dd>{{ trainer.no_telp || '—' }}</dd>
                    <dt>Email</dt><dd>{{ trainer.email || '—' }}</dd>
                    <dt>Alamat</dt><dd class="pre">{{ trainer.alamat || '—' }}</dd>
                </dl></section>
            </div>
            <section v-if="tim?.length" class="panel"><h2><span class="section-number">3</span> Tim per Master Program <span class="muted">tiap Master Program punya jadwal, trainer, dan asisten sendiri</span></h2>
                <div class="table-wrap"><table>
                    <caption class="sr-only">Tim per Master Program</caption>
                    <thead><tr><th>Master Program</th><th>Jadwal</th><th>Trainer</th><th>Asisten</th></tr></thead>
                    <tbody><tr v-for="m in tim" :key="m.nomor"><td><span class="code">{{ m.nomor }}</span> {{ m.judul }}</td><td>{{ rangePanjang(m.tgl_mulai, m.tgl_selesai) }}</td><td>{{ m.trainer?.nama || '—' }}</td><td>{{ m.asisten?.nama || '—' }}</td></tr></tbody>
                </table></div>
            </section>
            <section v-else class="panel"><h2><span class="section-number">3</span> Asisten trainer <span class="muted">dari Master User</span></h2><dl class="kv-list">
                <dt>Nama</dt><dd>{{ asisten.nama || '—' }}</dd>
                <dt>Role</dt><dd>{{ asisten.jabatan || '—' }}</dd>
                <dt>Telepon</dt><dd>{{ asisten.telp || '—' }}</dd>
            </dl></section>
            <section class="panel"><h2><span class="section-number">4</span> Program yang ditugaskan</h2><dl class="kv-list">
                <dt>Paket</dt><dd>{{ produk.map((k) => `${k.nomor} · ${k.judul}`).join(" + ") || judul }}</dd>
                <dt>Varian</dt><dd>{{ produk.map((k) => k.varian).filter(Boolean).join(' + ') || '—' }}</dd>
                <dt>Sertifikat</dt><dd>{{ produk.map((k) => k.sertifikat).filter(Boolean).join(' + ') || '—' }}</dd>
                <dt>Jadwal</dt><dd>{{ rangePanjang(program.tgl_mulai, program.tgl_selesai) }}<template v-if="program.waktu"> · {{ program.waktu }}</template> ({{ program.durasi_hari }} hari)</dd>
                <dt>Lokasi</dt><dd>{{ program.lokasi || '—' }}</dd>
                <template v-if="program.jenis === 'b2b' && company"><dt>Company</dt><dd>{{ company.name_customer }}</dd></template>
                <dt>Peserta deal</dt><dd>{{ peserta_deal }} peserta dari {{ jumlah_so }} Sales Order</dd>
            </dl></section>
        </div>
    </AppLayout>
</template>
