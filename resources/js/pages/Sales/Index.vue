<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import QuotationCreateModal from '../../components/QuotationCreateModal.vue';
import CancelProgramDialog from '../../components/CancelProgramDialog.vue';
import UbahJadwalDialog from '../../components/UbahJadwalDialog.vue';

import ActionMenu from "../../components/ActionMenu.vue";

import ServerTable from "../../components/ServerTable.vue";

import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';

import AppLayout from '../../layouts/AppLayout.vue';

import { rupiah } from '../../composables/costing';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { finalizeConfirmation } from '../../composables/salesFinalize';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Row = { can_add_quotation?: boolean; is_gratis?: number | boolean; alasan_gratis?: string | null; masters?: { nomor: string; tgl_mulai: string; tgl_selesai: string; trainer_nama: string | null; target_peserta: number | null; lokasi: string | null; waktu: string | null }[]; reschedulable: boolean; ubah_jadwal?: boolean; closed_date: string | null; warnings: string[]; deal_master?: { nomor: string; deal: number; target: number }[]; costing: {total_hpp: number; pendapatan: number; profit: number; bep_peserta: number | null }; durasi_hari: number; id: number; reschedule_count: number; nomor: string; master_nomor: string; jenis: string; judul: string; name_customer: string | null; tgl_mulai: string; tgl_selesai: string; lokasi: string; jam_pembelajaran: number | null; trainer_nama: string | null; asisten_nama: string | null; status: string; peserta_deal: number; target_peserta: number; harga_jual_peserta: string };

const props = defineProps<{ rows: { data: Row[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null }; filters: Record<string, string>; can: { add: boolean; manage: boolean; approve: boolean; cancel: boolean; quotation: boolean }; years: number[] }>();

const f = reactive({ q: '', jenis: '', status: '', tahun: '', bulan: '', ...props.filters });

const search = () => router.get(appUrl('/penjualan-program'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null)), { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => [f.jenis, f.status, f.tahun, f.bulan], () => { clearTimeout(timer); search(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(search, 300); });
onBeforeUnmount(() => clearTimeout(timer));
const STATUS_LABEL: Record<string, string> = { draft: 'Draft', final: 'Final', batal: 'Batal' };
const bulan = (n: number) => new Date(2026, n - 1).toLocaleString('id-ID', { month: 'long' });
const fmt = (d?: string) => (d ? new Date(`${d.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const range = (a?: string, b?: string) => (!b || a === b ? fmt(a) : `${fmt(a)} – ${fmt(b)}`);

const transition = useForm({});
const cancelling = ref<Row | null>(null);
const ubahJadwal = ref<number | null>(null);
const quoteProgram = ref<number | null>(null);
// Menu aksi dikelompokkan seperti mockup gearGroups: lihat & cetak, proses, batalkan, riwayat.
const page = usePage();
const canLog = computed(() => ((page.props.permissions as Record<string, string[]>)?.activity_log ?? []).includes('View'));
const canQuote = (p: Row) => p.can_add_quotation && props.can.quotation;
const hasProcess = (p: Row) => canQuote(p) || (props.can.manage && (p.ubah_jadwal || p.reschedulable));
function process(row:Row,action:'finalkan') {
    transition.clearErrors();
    return confirmation.form(transition,'post',`/penjualan-program/${row.id}/${action}`,finalizeConfirmation({
        nomor:row.nomor, judul:row.judul, jenis:row.jenis, company:row.name_customer, masters:row.masters?.map((m)=>m.nomor),
        durasi:row.durasi_hari, target:row.target_peserta, harga:Number(row.harga_jual_peserta), pendapatan:row.costing.pendapatan, hpp:row.costing.total_hpp, profit:row.costing.profit, bep:row.costing.bep_peserta, gratis:!!row.is_gratis, alasan:row.alasan_gratis,
    }),{preserveScroll:true});
}
</script>

<template>

    <Head title="Penjualan Program" /><AppLayout title="Penjualan Program" full-width>

        <PageHead title="Daftar Penjualan Program"><Link data-tour-next="qtStart" v-if="can.add" class="primary" :href="appUrl('/penjualan-program/mulai')">+ Buat Penjualan Program</Link></PageHead>

        <div class="batch-card">
        <form class="toolbar tb-list" role="search" @submit.prevent="search">
            <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor, program, atau lokasi…" /></label>
            <label><span class="sr-only">Filter jenis</span><select v-model="f.jenis" class="input sm"><option value="">Semua jenis</option><option value="public">Public</option><option value="b2b">B2B</option></select></label>
            <label><span class="sr-only">Filter status</span><select v-model="f.status" class="input sm"><option value="">Semua status</option><option v-for="(label, st) in STATUS_LABEL" :key="st" :value="st">{{ label }}</option></select></label>
            <label><span class="sr-only">Filter tahun</span><select v-model="f.tahun" class="input sm"><option value="">Semua tahun</option><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label><span class="sr-only">Filter bulan</span><select v-model="f.bulan" class="input sm"><option value="">Semua bulan</option><option v-for="n in 12" :key="n" :value="n">{{ bulan(n) }}</option></select></label>
        </form>

        <ServerTable class="list-mid" :url="appUrl('/penjualan-program/data')" label="Daftar Penjualan Program" :columns='[{"title": "No", "orderable": false, "className": ""}, {"title": "Nomor", "orderable": true, "className": ""}, {"title": "Jenis", "orderable": true, "className": ""}, {"title": "Master Program", "orderable": true, "className": "list-title"}, {"title": "Pelaksanaan", "orderable": true, "className": ""}, {"title": "Target peserta", "orderable": true, "className": "dt-body-right"}, {"title": "Harga jual / peserta", "orderable": true, "className": "dt-body-right"}, {"title": "Status", "orderable": true, "className": ""}, {"title": "Action", "orderable": false, "className": ""}]' :filters="{ ...filters }" :keyword="f.q" refresh-on-visit ><template #cell-0="{ row: p, number }">{{ number }}</template><template #cell-1="{ row: p, number }"><Link class="code nomor" :href="appUrl(`/penjualan-program/${p.id}`)">{{ p.nomor }}</Link></template><template #cell-2="{ row: p, number }"><span class="tag" :class="p.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ p.jenis === 'b2b' ? 'B2B' : 'Public' }}</span><small v-if="p.jenis === 'b2b' && p.name_customer">{{ p.name_customer }}</small></template><template #cell-3="{ row: p, number }">{{ p.judul }}<small>{{ p.master_nomor }}</small></template><template #cell-4="{ row: p, number }">{{ range(p.tgl_mulai, p.tgl_selesai) }}<template v-if="p.jam_pembelajaran"> · {{ p.jam_pembelajaran }} JP</template><template v-if="p.masters && p.masters.length > 1"><small>{{ p.lokasi }} · {{ p.masters.length }} Master Program</small><small v-for="m in p.masters" :key="m.nomor"><span class="code">{{ m.nomor }}</span> {{ m.tgl_mulai ? range(m.tgl_mulai, m.tgl_selesai) : '—' }} · {{ m.trainer_nama || '—' }}<template v-if="m.lokasi && m.lokasi !== p.lokasi"> · {{ m.lokasi }}</template></small></template><small v-else>{{ p.lokasi }} · Trainer: {{ p.trainer_nama || "Belum diisi" }} · Asisten: {{ p.asisten_nama || "Belum diisi" }}</small><template v-if="p.reschedule_count"><br><span class="badge st-draft">Reschedule {{ p.reschedule_count }}×</span></template></template><template #cell-5="{ row: p, number }"><template v-if="p.deal_master?.length"><small v-for="m in p.deal_master" :key="m.nomor" class="nowrap"><span class="code">{{ m.nomor }}</span> <template v-if="p.status==='final'">deal <b>{{ m.deal }}</b> / </template>{{ m.target }}</small></template><template v-else>{{ p.target_peserta }}<small v-if="p.status==='final'">Deal {{ p.peserta_deal }}</small></template></template><template #cell-6="{ row: p, number }"><template v-if="p.is_gratis"><span class="tag tag-gratis">Gratis</span><small v-if="p.alasan_gratis">{{ p.alasan_gratis }}</small></template><template v-else>{{ rupiah(p.harga_jual_peserta) }}</template></template><template #cell-7="{ row: p, number }"><span class="badge" :class="`st-${p.status}`">{{ STATUS_LABEL[p.status] ?? p.status }}</span><small v-if="p.status === 'final'">→ Quotation</small></template><template #cell-8="{ row: p, number }"><ActionMenu><Link :href="appUrl(`/penjualan-program/${p.id}`)">{{ p.status==='draft' && can.manage ? "Edit" : "Lihat" }}</Link><a v-if="p.status==='final'" :href="appUrl(`/penjualan-program/${p.id}/pdf`)" target="_blank" rel="noopener">Cetak Surat Penawaran</a><button v-if="p.status==='draft' && !p.closed_date && can.approve" type="button" :disabled="confirming" @click="process(p,'finalkan')">Finalkan</button><template v-if="hasProcess(p)"><div class="menu-sep" role="separator"></div><button v-if="canQuote(p)" type="button" @click="quoteProgram = p.id">+ Buat Quotation</button><button v-if="p.ubah_jadwal && can.manage" type="button" @click="ubahJadwal = p.id">Ubah jadwal</button><Link v-if="p.reschedulable && can.manage" :href="appUrl(`/penjualan-program/${p.id}/reschedule`)">Reschedule</Link></template><template v-if="(p.status==='draft' || p.status==='final') && !p.closed_date && can.cancel"><div class="menu-sep" role="separator"></div><button type="button" class="danger" :disabled="confirming" @click="cancelling=p">Batalkan</button></template><template v-if="canLog"><div class="menu-sep" role="separator"></div><Link :href="appUrl(`/activity-log?ref_table=penjualan_program&ref_id=${p.id}`)">Lihat Riwayat</Link></template></ActionMenu></template></ServerTable>
        </div>

        <p v-for="error in transition.errors" :key="error" class="error" role="alert">{{error}}</p>
        <CancelProgramDialog v-if="cancelling" :id="cancelling.id" :nomor="cancelling.nomor" @close="cancelling=null" />
        <QuotationCreateModal v-if="quoteProgram" :program-id="quoteProgram" @close="quoteProgram = null" />
        <UbahJadwalDialog :id="ubahJadwal" @close="ubahJadwal = null" />
    </AppLayout>

</template>

