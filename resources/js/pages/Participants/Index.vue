<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import PageHead from '../../components/PageHead.vue';

import ServerTable from "../../components/ServerTable.vue";

import ActionMenu from "../../components/ActionMenu.vue";

import {Head,Link,router,usePage} from '@inertiajs/vue3';

import {computed,onBeforeUnmount,reactive,watch} from 'vue';

import AppLayout from '../../layouts/AppLayout.vue';

import type {OpsProgram} from '../../types/operations';
import { rangePanjang } from '../../composables/tanggal';

// Baris tabel dimuat ServerTable dari /manage-peserta/data; halaman hanya membawa filter, jumlah tab, dan hak Manage.
const props=defineProps<{filters:Record<string,string>;canManage:boolean;counts:Record<string,number>}>();

const f=reactive({q:'',jenis:'',tab:'ongoing',...props.filters});

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const search = () => router.get(appUrl('/manage-peserta'), { ...f, tab: props.filters.tab || 'ongoing' }, { preserveState:true, preserveScroll:true, replace:true });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.jenis, () => { clearTimeout(timer); search(); });
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(search, 300); });
onBeforeUnmount(() => clearTimeout(timer));
function closeProgram(p: OpsProgram) { return confirmation.visit('post', `/manage-peserta/${p.id}/close`, {}, { title:`Close Program ${p.nomor}?`, text:['Program tidak dapat dibuka kembali. Quotation, Invoice, serta pengajuan biaya baru akan dikunci.', ...(p.warnings || []), ...(p.blockers || [])].join('\n'), danger:true, confirmLabel:'Ya, Close Program' }); }
// Lihat Riwayat (LOG-FR-02): hanya untuk yang boleh membuka Activity Log, sama seperti Master Data.
const page=usePage();
const canLog=computed(()=>((page.props.permissions as Record<string,string[]>)?.activity_log ?? []).includes('View'));
</script>

<template><Head title="Manage Peserta"/><AppLayout title="Manage Peserta" full-width><PageHead title="Manage Peserta" /><div class="batch-card list-card"><nav class="tabs" aria-label="Status program"><Link :href="appUrl('/manage-peserta?tab=ongoing')" :aria-current="(filters.tab || 'ongoing')==='ongoing'?'page':undefined">On going<span class="nav-count">{{counts.ongoing}}</span></Link><Link :href="appUrl('/manage-peserta?tab=selesai')" :aria-current="filters.tab==='selesai'?'page':undefined">Selesai<span class="nav-count">{{counts.selesai}}</span></Link></nav><form class="filters filters-compact" @submit.prevent="search"><label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor, judul program, lokasi, atau trainer…" /></label><label><span class="sr-only">Jenis</span><select v-model="f.jenis"><option value="">Public &amp; B2B</option><option value="public">Program Public</option><option value="b2b">Program B2B</option></select></label></form><ServerTable :keyword="filters.q || ''" :url="appUrl('/manage-peserta/data')" label="Manage Peserta" :columns='[{"title": "No", "orderable": false, "className": ""}, {"title": "No. Program", "orderable": true, "className": ""}, {"title": "Judul Program", "orderable": false, "className": ""}, {"title": "Jenis", "orderable": true, "className": ""}, {"title": "Tanggal & Lokasi", "orderable": true, "className": ""}, {"title": "Trainer", "orderable": false, "className": ""}, {"title": "Peserta (Deal / Target)", "orderable": true, "className": "dt-body-right"}, {"title": "Status", "orderable": false, "className": ""}, {"title": "Action", "orderable": false, "className": ""}]' :filters="{ ...filters }" refresh-on-visit ><template #cell-0="{ row: p, number }">{{ number }}</template><template #cell-1="{ row: p, number }"><span class="code">{{ p.nomor }}</span></template><template #cell-2="{ row: p, number }"><b>{{ p.judul }}</b><small v-if="p.jenis==='b2b'">{{ p.company || "—" }}</small></template><template #cell-3="{ row: p, number }"><span class="tag" :class="p.jenis==='b2b'?'tag-b2b':'tag-public'">{{ p.jenis==='b2b'?'B2B':'Public' }}</span></template><template #cell-4="{ row: p, number }">{{ rangePanjang(p.tgl_mulai, p.tgl_selesai) }}<small>{{ p.lokasi || "—" }}</small></template><template #cell-5="{ row: p, number }">{{ p.trainer || "—" }}</template><template #cell-6="{ row: p, number }"><template v-if="p.deal_master?.length"><span v-for="m in p.deal_master" :key="m.nomor" class="mp-deal"><span class="code">{{ m.nomor }}</span> deal <b>{{ m.deal }}</b> / {{ m.target }}</span></template><template v-else><b>{{ p.peserta }}</b> / {{ p.target_peserta }}</template></template><template #cell-7="{ row: p, number }"><span class="badge" :class="p.closed_date?'off':p.operational_status==='Acara selesai'?'st-selesai':'on'">{{ p.operational_status }}</span><small v-if="p.siap_close">siap Close</small></template><template #cell-8="{ row: p, number }"><ActionMenu><Link data-tour-next="mpstDetail" :href="appUrl(`/manage-peserta/${p.id}`)">Lihat Peserta</Link><Link :href="appUrl(`/manage-peserta/${p.id}?tab=sertifikat`)">Kelola Sertifikat</Link><a :href="appUrl(`/manage-peserta/${p.id}/excel`)">Export Excel</a><Link v-if="canLog" :href="appUrl(`/activity-log?ref_table=penjualan_program&ref_id=${p.id}`)">Lihat Riwayat</Link><button v-if="canManage && !p.closed_date" :disabled="confirming" type="button" class="danger" @click="closeProgram(p)">Close Program</button></ActionMenu></template></ServerTable></div></AppLayout></template>

<style scoped>
.mp-deal { display: block; white-space: nowrap; }
</style>
