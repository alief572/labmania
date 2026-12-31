<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHead from '../../components/PageHead.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import ReadyInvoice from '../../components/ReadyInvoice.vue';
import SalesOrderNotes from '../../components/SalesOrderNotes.vue';
import { money, type Snapshot, type SoNotes, type Tagihan } from '../../types/salesOrder';
import { rangePanjang, tglPanjang, tglWaktu } from '../../composables/tanggal';
defineProps<Omit<Snapshot, 'perlakuan_ppn'> & { catatan: SoNotes | null; gratis: boolean; tagihan: Tagihan | null; calc: Record<string, string>; closed: boolean; canManage: boolean; canInvoice: boolean; pendingReconfirmation: boolean; exited: {id:number;nama:string;keluar_jenis:string;keluar_alasan:string}[]; revisions: {revisi:number;created_date:string}[]; invoice: { id: number; nomor: string } | null; termin?: { urutan: number; persen: string; keterangan: string }[]; invoices?: { id: number; nomor: string; termin_ke: number | null; total_tagihan: string; tanggal_bayar: string | null }[]; documents: { id: number; nama_file: string; ukuran_byte: number; created_date: string; nm_lengkap: string }[]; companyConfirmation: { id: number; surat_konfirmasi_nama: string } | null }>();
const page = usePage();
const LANGKAH: Record<string, string> = {
    open: 'Periksa isi Sales Order dan surat konfirmasi peserta. Bila sudah benar, tandai Siap dibuatkan invoice.',
    siap: 'Sales Order sudah siap. Finance membuat invoice di menu Invoicing, tab Uninvoiced.',
    invoiced: 'Semua peserta Deal sudah ditagih.',
    gratis: 'Gratis: Sales Order dipakai sebagai konfirmasi pesanan dan dasar Surat Tugas, tanpa invoice.',
    batal: 'Tidak ada. Sales Order ini sudah batal.',
};
const stage = (so: { status: string; status_tampil?: string }, invoice: unknown) => (so.status === 'batal' ? 'batal' : so.status_tampil === 'Tanpa invoice (gratis)' ? 'gratis' : so.status_tampil === 'Invoiced' ? 'invoiced' : so.status === 'siap' ? 'siap' : 'open');
const badgeClass = (so: { status: string; status_tampil?: string }) => (so.status === 'batal' ? 'st-batal' : so.status_tampil === 'Invoiced' ? 'st-deal' : so.status === 'siap' ? 'st-terkirim' : 'st-draft');
const allowed = (menu: string) => ((page.props.permissions as Record<string, string[]>)?.[menu] || []).includes('View');
</script>
<template>
    <Head :title="so.nomor" />
    <AppLayout title="Sales Order">
        <PageHead :title="`Sales Order ${so.nomor}`" :description="`${quotation.kepada_nama} · ${(produk[0]?.judul) ?? ''} · ${(produk[0]?.varian) ?? ''} · program ${program.nomor}`" reference="SO-FR-05"><Link data-tour-next="soProg" :href="appUrl(`/sales-order/program/${program.id}`)">← Sales Order {{ program.nomor }}</Link></PageHead>
        <p v-for="e in $page.props.errors" :key="String(e)" class="error" role="alert">{{ e }}</p>
        <div class="so-detail">
        <section class="panel qv-panel" data-tour="status" aria-label="Status Sales Order">
            <div class="qv-panel-top"><span class="badge" :class="so.status === 'batal' ? 'st-batal' : stage(so, invoice) === 'invoiced' ? 'st-deal' : so.status === 'siap' ? 'st-terkirim' : 'st-draft'">{{ so.status_tampil }}</span><span v-if="closed" class="badge st-draft">Program Closed</span></div>
            <p class="qv-next"><span class="muted">Langkah berikutnya:</span> {{ LANGKAH[stage(so, invoice)] }}</p>
            <p v-if="so.status === 'batal'" class="notice">{{ so.batal_sebab === 'program' ? 'Batal karena Penjualan Program dibatalkan' : 'Batal karena reschedule program' }}. Saat batal: {{ so.batal_peserta ?? 0 }} peserta · {{ money(so.batal_nilai ?? 0) }}. Rincian di bawah mengikuti data quotation saat ini.</p>
            <p v-if="so.status === 'open' && tagihan?.kurang.length" class="notice">Data tagihan belum lengkap: {{ tagihan.kurang.join(', ') }}. <Link :href="appUrl(tagihan.url)">Lengkapi di {{ tagihan.master }} ({{ tagihan.nama }})</Link></p>
            <div class="row-actions"><ReadyInvoice v-if="canManage && so.status === 'open' && tagihan" :so="{ ...so, tagihan, ada_catatan: !!catatan?.versi.length }" :kepada="quotation.kepada_nama" :count="peserta.length" :total="calc.grand_total!" /><a class="primary" :href="appUrl(`/sales-order/${so.id}/pdf`)" target="_blank" rel="noopener">Print Out SO</a><Link v-if="allowed('quotation_program')" :href="appUrl(`/quotation/${quotation.id}`)">Buka quotation</Link></div>
        </section>
        <SalesOrderNotes v-if="catatan" :data="catatan" />
        <section v-if="termin?.length" class="panel"><h2>Pembayaran TOP</h2><p>{{ termin.length }} termin, satu termin satu invoice.</p>
            <div class="table-wrap"><table><caption class="sr-only">Termin dan invoice</caption><thead><tr><th>Termin</th><th>Persentase</th><th>Keterangan</th><th>Invoice</th><th class="money">Total tagihan</th><th>Pembayaran</th></tr></thead>
                <tbody><tr v-for="t in termin" :key="t.urutan">
                    <td class="num">{{ t.urutan }}</td><td>{{ Number(t.persen) }}%</td><td>{{ t.keterangan }}</td>
                    <template v-for="i in [(invoices ?? []).find((x) => x.termin_ke === t.urutan)]" :key="t.urutan"><template v-if="i"><td><Link v-if="allowed('invoicing')" class="code" :href="appUrl(`/invoicing/${i.id}`)">{{ i.nomor }}</Link><span v-else class="code">{{ i.nomor }}</span></td><td class="money">{{ money(i.total_tagihan) }}</td><td><span class="badge" :class="i.tanggal_bayar ? 'st-paid' : 'st-draft'">{{ i.tanggal_bayar ? 'Dibayar' : 'Belum dibayar' }}</span></td></template><template v-else><td class="muted" colspan="3">Belum ditagih</td></template></template>
                </tr></tbody></table></div></section>
        <div class="kv-grid">
            <section class="panel"><h2><span class="section-number">1</span> Data Sales Order</h2><dl class="kv-list">
                <dt>Nomor SO</dt><dd class="code">{{ so.nomor }}</dd>
                <dt>Tanggal</dt><dd>{{ tglPanjang(so.tanggal) }}</dd>
                <dt>Revisi</dt><dd>{{ so.status === 'batal' ? (so.batal_sebab === 'program' ? 'Batal karena Penjualan Program dibatalkan' : 'Batal karena reschedule program') : quotation.revisi ? `rev${quotation.revisi} · Deal ulang setelah reschedule` : 'Belum pernah direvisi' }}</dd>
                <dt>Status</dt><dd><span class="badge" :class="badgeClass(so)">{{ so.status_tampil }}</span><template v-if="so.siap_date"> <span class="muted">{{ so.siap_nama }} · {{ tglWaktu(so.siap_date) }}</span></template></dd>
                <dt>Dari quotation</dt><dd><span class="code">{{ quotation.nomor }}</span> · Deal</dd>
                <dt>Sales</dt><dd>{{ sales || '—' }}</dd>
                <dt>Penjualan Program</dt><dd><span class="code">{{ program.nomor }}</span> <span class="tag" :class="program.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ program.jenis === 'b2b' ? 'B2B' : 'Public' }}</span></dd>
            </dl></section>
            <section class="panel"><h2><span class="section-number">2</span> Ditujukan Kepada</h2><dl class="kv-list">
                <dt>Tujuan</dt><dd><span class="tag" :class="quotation.tujuan === 'company' ? 'tag-b2b' : 'tag-public'">{{ quotation.tujuan === 'company' ? 'Company' : 'Personal' }}</span></dd>
                <dt>Kepada</dt><dd>{{ quotation.kepada_nama || '—' }}</dd>
                <dt>u.p.</dt><dd>{{ quotation.tujuan === 'company' ? quotation.up_nama || '—' : quotation.kepada_nama || '—' }}</dd>
                <dt>Alamat</dt><dd class="pre">{{ quotation.alamat || '—' }}</dd>
                <template v-if="company && !gratis"><dt>Perlakuan PPN</dt><dd>{{ ({ PKP: 'PKP', WAPU: 'WAPU', KB: 'Kawasan Berikat', NONPKP: 'Non PKP' } as Record<string, string>)[company.perlakuan_ppn ?? ''] || 'Belum dilengkapi' }}</dd></template>
            </dl></section>
        </div>
        <section class="panel"><h2><span class="section-number">3</span> Program</h2><dl class="kv-list">
            <dt>Paket</dt><dd>{{ produk.map((k) => `${k.nomor} · ${k.judul}`).join(' + ') }}</dd>
            <dt>Varian</dt><dd>{{ produk.map((k) => k.varian).filter(Boolean).join(' + ') || '—' }}</dd>
            <dt>Sertifikat</dt><dd>{{ produk.map((k) => k.sertifikat).filter(Boolean).join(' + ') || '—' }}</dd>
            <dt>Jadwal</dt><dd>{{ rangePanjang(program.tgl_mulai, program.tgl_selesai) }}<template v-if="program.waktu"> · {{ program.waktu }}</template> ({{ program.durasi_hari }} hari · {{ program.jam_pembelajaran }} JP)</dd>
            <dt>Lokasi</dt><dd>{{ program.lokasi || '—' }}</dd>
            <dt v-if="program.jenis === 'b2b'">Skema harga</dt><dd v-if="program.jenis === 'b2b'">{{ quotation.skema_harga === 'allin' ? 'All-in 1 company' : 'Per peserta' }}</dd>
        </dl><p v-if="allowed('penjualan_program')"><a class="btn btn-outline sm" :href="appUrl(`/penjualan-program/${program.id}/reschedule#riwayat-reschedule`)">Lihat riwayat reschedule</a></p></section>
        <section class="panel"><h2><span class="section-number">4</span> Harga <span class="muted">dari peserta Deal</span></h2><dl class="kv-totals"><template v-if="gratis"><dt class="grand">Total Sales Order <span class="muted">{{ calc.n_peserta }} peserta deal</span></dt><dd class="grand">Gratis</dd><dt>Program ini tidak dipungut biaya.</dt><dd></dd></template><template v-else>
            <template v-if="quotation.skema_harga === 'allin'"><dt>Harga all-in <span class="muted">{{ calc.n_peserta }} peserta deal<template v-if="Number(calc.n_tambahan)"> · tambahan {{ calc.n_tambahan }} peserta {{ money(calc.tambahan) }}</template></span></dt><dd>{{ money(calc.subtotal) }}</dd><dt>Diskon <span class="muted">Rupiah total</span></dt><dd>− {{ money(calc.diskon) }}</dd></template>
            <template v-else><dt>Subtotal <span class="muted">{{ calc.n_peserta }} peserta deal × {{ money(quotation.harga_peserta) }}</span></dt><dd>{{ money(calc.subtotal) }}</dd><dt>Diskon <span class="muted">{{ calc.n_peserta }} × {{ money(quotation.diskon) }}</span></dt><dd>− {{ money(calc.diskon) }}</dd></template>
            <dt>Setelah diskon</dt><dd>{{ money(calc.dpp) }}</dd>
            <dt>PPN <span v-if="quotation.is_ppn">{{ Number(quotation.ppn_persen ?? 11) }}%</span><span v-else class="muted">(tidak dikenakan)</span></dt><dd>{{ money(calc.ppn) }}</dd>
            <dt>Biaya lain-lain</dt><dd>{{ money(calc.biaya_lain) }}</dd>
            <dt class="grand">Total Sales Order</dt><dd class="grand">{{ money(calc.grand_total) }}</dd>
        </template></dl></section>
        <section class="panel"><h2><span class="section-number">5</span> Dokumen Deal <span class="muted">dokumen dari customer yang diunggah saat quotation ditandai Deal</span></h2><p>{{ quotation.dokumen_keterangan }}</p><ul><li v-for="d in documents" :key="d.id"><a :href="appUrl(`/sales-order/${so.id}/documents/quotation/${d.id}?preview=1`)" target="_blank" rel="noopener">{{ d.nama_file }}</a> · {{ Math.ceil(d.ukuran_byte / 1024) }} KB · {{ d.nm_lengkap }} · {{ d.created_date }} <a :href="appUrl(`/sales-order/${so.id}/documents/quotation/${d.id}`)">Unduh</a></li></ul></section>
        <section class="panel"><h2><span class="section-number">6</span> Peserta Deal &amp; Confirmation Letter <span class="muted">surat bertanda tangan yang diunggah calon peserta lewat link Konfirmasi Kehadiran</span></h2><a :href="appUrl(`/sales-order/${so.id}/letters`)" target="_blank" rel="noopener">Confirmation Letter (semua peserta Deal)</a><div class="table-wrap"><table><caption class="sr-only">Peserta Deal</caption><thead><tr><th class="num">No</th><th>Peserta</th><th>Instansi</th><th>Kontak</th><th>Masuk lewat</th><th>Confirmation Letter</th></tr></thead><tbody><tr v-for="(p, n) in peserta" :key="p.id"><td class="num">{{ n + 1 }}</td><td><b>{{ p.nama }}</b><small>{{ p.jabatan }}</small></td><td>{{ p.instansi }}</td><td>{{ p.email }}<small>{{ p.no_wa || p.no_hp }}</small></td><td>{{ program.jenis === 'b2b' ? 'Daftar PIC' : p.sumber }}<small>{{ p.tgl_isi }}</small></td><td><template v-if="program.jenis === 'b2b' && companyConfirmation"><a :href="appUrl(`/sales-order/${so.id}/documents/company-confirmation/${companyConfirmation.id}?preview=1`)" target="_blank" rel="noopener">Lihat surat Company</a> · <a :href="appUrl(`/sales-order/${so.id}/documents/company-confirmation/${companyConfirmation.id}`)">Unduh</a></template><template v-else-if="p.surat_konfirmasi"><a :href="appUrl(`/sales-order/${so.id}/documents/confirmation/${p.id}?preview=1`)" target="_blank" rel="noopener">Lihat</a> · <a :href="appUrl(`/sales-order/${so.id}/documents/confirmation/${p.id}`)">Unduh</a></template><span v-else>Belum tersedia</span></td></tr></tbody></table></div></section>
        <section v-if="exited.length" class="panel"><h2>Peserta Keluar</h2><p v-for="p in exited" :key="p.id">{{ p.nama }}: {{ p.keluar_jenis }}. {{ p.keluar_alasan }}</p></section><section v-if="revisions.length" class="panel"><h2>Riwayat revisi Sales Order</h2><p v-for="r in revisions" :key="r.revisi"><a :href="appUrl(`/quotation/${quotation.id}/revisi/${r.revisi}/so`)" target="_blank" rel="noopener">Versi {{ r.revisi || 'awal' }}</a> {{ r.created_date }}</p></section><section class="panel"><h2><span class="section-number">7</span> Invoice <span v-if="so.status === 'open' && !gratis" class="muted">belum dapat dibuat: Sales Order belum ditandai siap</span></h2><p v-if="gratis" class="hint-line">Gratis: tidak ada invoice.</p><template v-else-if="invoice"><p v-for="i in (invoices?.length ? invoices : [invoice])" :key="i.id"><Link v-if="allowed('invoicing')" :href="appUrl(`/invoicing/${i.id}`)">{{ i.nomor }}</Link><template v-else>{{ i.nomor }}</template></p></template><Link v-if="(!invoice || (termin?.length && termin.some(t => !invoices?.some(i => i.termin_ke === t.urutan)))) && !gratis && canInvoice && !pendingReconfirmation && peserta.length && so.status === 'siap'" :href="appUrl(`/invoicing/create?id_sales_order=${so.id}`)">{{ invoice ? 'Buat Invoice termin berikutnya' : 'Buat Invoice' }}</Link><p v-else-if="!invoice && pendingReconfirmation">Menunggu seluruh konfirmasi ulang peserta Deal tuntas.</p><p v-else-if="!gratis && !invoice && so.status !== 'batal'" class="hint-line">{{ so.status === 'siap' ? 'Siap dibuatkan invoice. Invoice dibuat Finance di menu Invoicing, tab Uninvoiced.' : 'Tandai Siap dibuatkan invoice agar Sales Order ini muncul di Invoicing.' }}</p></section>
        </div>
    </AppLayout>
</template>
