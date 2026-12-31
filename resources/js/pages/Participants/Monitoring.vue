<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ActionMenu from "../../components/ActionMenu.vue";
import ServerTable from "../../components/ServerTable.vue";
import { rangePanjang, tglPanjang } from '../../composables/tanggal';
import {Head,Link,router,useForm} from '@inertiajs/vue3';
import {onBeforeUnmount,reactive,ref,shallowRef,watch} from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import BnspDialog from '../../components/BnspDialog.vue';
import { appUrl as url } from '../../composables/appUrl';
import type {PageRows} from '../../types/salesOrder';
import type {OpsParticipant} from '../../types/operations';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const props=defineProps<{rows:PageRows<OpsParticipant>;filters:Record<string,string>;counts:Record<string,number>;canManage:boolean;canCertificates:boolean;canQuotation:boolean;canBnsp:boolean;years:number[];rescheduleCount:number|null}>();
const kirimLabel:Record<string,string>={belum:'Belum dikirim',soft:'Dikirim softcopy',hard:'Dikirim hardcopy'};
const bnsp=ref<OpsParticipant|null>(null),table=ref<InstanceType<typeof ServerTable>|null>(null);
const tableCounts = shallowRef(props.counts);
const f=reactive({q:'',tipe:'',tahun:'',bulan:'',tindak:'',...props.filters});
const followups:Record<string,string>={uninvoiced:'Belum dibuatkan invoice',pelatihan:'Sertifikat pelatihan belum dikirim',bnsp:'BNSP belum diterima',expired:'Sertifikat habis ≤90 hari'};
const editing=ref<OpsParticipant|null>(null),form=useForm({catatan_monitoring:''});
function save(){if(editing.value)return confirmation.form(form,'post',`/manage-peserta/peserta/${editing.value.id}/catatan`,{title:`Simpan catatan ${editing.value.nama}?`},{onSuccess:()=>editing.value=null});}
const search=()=>router.get(appUrl('/manage-peserta/monitoring'),f,{preserveState:true,preserveScroll:true,replace:true});
let timer:ReturnType<typeof setTimeout>|undefined;
watch(()=>[f.tipe,f.tahun,f.bulan,f.tindak],()=>{clearTimeout(timer);search();});
watch(()=>f.q,()=>{clearTimeout(timer);timer=setTimeout(search,300);});
onBeforeUnmount(()=>clearTimeout(timer));
const sisaHari=(iso:string)=>{const n=Math.ceil((new Date(`${iso.slice(0,10)}T00:00:00`).getTime()-new Date().setHours(0,0,0,0))/86400000);return n<0?`lewat ${-n} hari`:`${n} hari lagi`;};
const exportUrl=()=>appUrl('/manage-peserta/monitoring?'+new URLSearchParams({...f,export:'1'}).toString());
</script>
<template>
    <Head title="Monitoring Peserta"/><AppLayout title="Monitoring Peserta" full-width>
        <PageHead title="Monitoring Peserta" />
        <div class="mon-kpis" data-tour="stats"><button v-for="(label,key) in followups" :key="key" type="button" class="mon-kpi" :class="{ada:tableCounts[key]>0,on:f.tindak===key}" :aria-pressed="f.tindak===key" @click="f.tindak=f.tindak===key?'':key"><b>{{tableCounts[key]}}</b><span>{{label}}</span></button></div><div class="batch-card list-card mon-list"><nav class="tabs" aria-label="Monitoring Peserta"><Link :href="url('/manage-peserta/monitoring')" aria-current="page">Peserta</Link><Link :href="url('/manage-peserta/monitoring/reschedule')">Reschedule<span v-if="rescheduleCount" class="nav-count">{{ rescheduleCount }}</span></Link></nav>
        <form class="filters filters-compact" @submit.prevent="search">
            <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m16 16 4 4" /></svg><input v-model="f.q" type="search" maxlength="100" placeholder="Cari peserta, instansi, kontak, program, quotation, PIC, LSP, atau nomor sertifikat…" /></label>
            <a class="btn btn-outline sm mon-export" :href="exportUrl()">Export Excel</a>
            <label class="mon-baris"><span class="sr-only">Tipe</span><select v-model="f.tipe"><option value="">Semua tipe</option><option value="Pelatihan">Pelatihan ({{tableCounts['Pelatihan']}})</option><option value="Sertifikasi">Sertifikasi ({{tableCounts['Sertifikasi']}})</option><option value="Training &amp; Sertifikasi">Training &amp; Sertifikasi ({{tableCounts['Training & Sertifikasi']}})</option></select></label>
            <label><span class="sr-only">Tindak lanjut</span><select v-model="f.tindak"><option value="">Semua status</option><option v-for="(label,key) in followups" :key="key" :value="key">{{label}}</option></select></label>
            <label><span class="sr-only">Tahun</span><select v-model="f.tahun"><option value="">Semua tahun</option><option v-for="year in years" :key="year" :value="year">{{year}}</option></select></label>
            <label><span class="sr-only">Bulan</span><select v-model="f.bulan"><option value="">Semua bulan</option><option v-for="n in 12" :key="n" :value="String(n)">{{new Date(2026,n-1).toLocaleString('id-ID',{month:'long'})}}</option></select></label>
        </form>
        <ServerTable ref="table" @loaded="result=>{if(result.meta?.counts)tableCounts=result.meta.counts as typeof props.counts}" :keyword="filters.q || ''" :url="appUrl('/manage-peserta/monitoring/data')" label="Monitoring Peserta" :columns='[{"title":"No","orderable":false},{"title":"Peserta","orderable":true},{"title":"Program","orderable":true},{"title":"Invoice","orderable":false},{"title":"Sertifikat","orderable":true},{"title":"Action","orderable":false}]' :filters="{ ...filters }" refresh-on-visit>
            <template #cell-0="{ number }">{{ number }}</template>
            <template #cell-1="{ row: p }"><b>{{ p.nama }}</b><small>{{ [p.jabatan, p.instansi].filter(Boolean).join(' · ') }}</small><small>{{ p.no_wa || '—' }}</small><small>{{ p.email || '—' }}</small><small v-if="p.catatan_monitoring">Catatan: {{ p.catatan_monitoring }}</small></template>
            <template #cell-2="{ row: p }"><span class="code">{{ p.nomor_program }}</span> <span class="tag" :class="p.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ p.jenis === 'b2b' ? 'B2B' : 'Public' }}</span><span class="mon-judul">{{ p.judul }}</span><small>{{ rangePanjang(p.tgl_mulai, p.tgl_selesai) }} · {{ p.tipe }}</small><small><span class="code">{{ p.nomor_quotation }}</span> · PIC {{ p.sales || '—' }}</small></template>
            <template #cell-3="{ row: p }"><template v-if="p.invoice"><span class="code">{{ p.invoice }}</span><br></template><span class="badge" :class="p.pembayaran === 'Gratis' ? 'tag-gratis' : p.pembayaran === 'Dibayar' ? 'on' : p.invoice ? 'st-menunggu' : 'off'">{{ p.pembayaran }}</span></template>
            <template #cell-4="{ row: p }"><span class="mon-lbl">Pelatihan</span><span v-if="p.no_sertifikat" class="code">{{ p.no_sertifikat }}</span><span v-else class="muted">Belum terbit</span><br><span class="badge" :class="(p.status_kirim || 'belum') !== 'belum' ? 'on' : 'off'">{{ kirimLabel[p.status_kirim || 'belum'] || p.status_kirim }}</span><template v-if="p.tipe !== 'Pelatihan'"><span class="mon-lbl">LSP / BNSP</span><span class="badge" :class="p.hasil === 'kompeten' ? 'on' : 'off'">{{ p.hasil || 'Belum diuji' }}</span><small><span v-if="p.no_sertifikat_bnsp" class="code">{{ p.no_sertifikat_bnsp }}</span><template v-else>No. BNSP —</template><template v-if="p.sertifikat_berlaku"> · berlaku s.d. {{ tglPanjang(p.sertifikat_berlaku) }} ({{ sisaHari(p.sertifikat_berlaku) }})</template></small></template></template>
            <template #cell-5="{ row: p }"><ActionMenu><Link v-if="canQuotation" :href="appUrl(`/quotation/${p.id_quotation}`)">Lihat Quotation</Link><Link v-if="canCertificates" :href="appUrl(`/manage-peserta/${p.id_penjualan}?tab=sertifikat`)">Kelola Sertifikat</Link><button v-if="canBnsp && p.tipe !== 'Pelatihan'" type="button" @click="bnsp = p">Sertifikasi LSP/BNSP</button><a v-if="p.has_bnsp_file" :href="appUrl(`/documents/bnsp/${p.sertifikat_id}`)">Unduh BNSP</a><button v-if="canManage" type="button" :disabled="confirming" @click="editing=p;form.catatan_monitoring=p.catatan_monitoring || '';form.clearErrors()">Catatan</button></ActionMenu></template>
        </ServerTable>
        <BnspDialog v-if="bnsp" :peserta="bnsp" @close="bnsp = null" @saved="bnsp = null; table?.reload()" />
        </div>
        <ConfirmDialog v-if="editing" title="Catatan monitoring" :busy="form.processing || confirming" @cancel="editing=null" @confirm="save"><label>Catatan {{editing.nama}}<textarea v-model="form.catatan_monitoring" maxlength="500"/></label><p v-for="e in form.errors" :key="e" class="error" role="alert">{{e}}</p></ConfirmDialog>
    </AppLayout>
</template>

<style scoped>
/* Dua baris filter seperti mockup: pencarian lebar + Export, lalu empat pilihan. */
.mon-list .filters label.search { flex: 1 1 calc(100% - 170px); }
.mon-list .filters label select { width: 190px; }
.mon-list .filters .mon-export { margin-left: auto; }
.mon-judul, .mon-lbl { display: block; }
.mon-lbl { margin-top: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--ink-50); }
.mon-lbl:first-child { margin-top: 0; }
</style>
