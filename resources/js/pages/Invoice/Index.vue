<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import InvoiceDetail from '../../components/InvoiceDetail.vue';
import { computed, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import { money } from '../../types/salesOrder';
import { rangePanjang, tglPanjang } from '../../composables/tanggal';
const props = defineProps<{ filters:Record<string,string>;tab:string;counts:{uninvoiced:number;invoiced:number};programs:{id:number;nomor:string}[];years:number[];canAdd:boolean }>();
const tableCounts=shallowRef(props.counts);
const f=reactive({q:'',jenis:'',tahun:'',program:'',perlakuan_ppn:'',pembayaran:'',status:'',...props.filters});
const values=()=>({...f,tab:props.tab});
const search=()=>router.get(appUrl('/invoicing'),values(),{preserveState:true,preserveScroll:true,replace:true});
let timer:ReturnType<typeof setTimeout>|undefined;
watch(()=>[f.jenis,f.tahun,f.program,f.perlakuan_ppn,f.pembayaran,f.status],()=>{clearTimeout(timer);search();});
watch(()=>f.q,()=>{clearTimeout(timer);timer=setTimeout(search,300);});
const excel=computed(()=>appUrl('/invoicing/excel?'+new URLSearchParams(Object.entries(values()).filter(([,value])=>value!=='')).toString()));
type Detail=Pick<InstanceType<typeof InvoiceDetail>['$props'],'invoice'|'snapshot'|'journal'|'setor'|'canManage'|'today'|'pembuat'|'catatan'>;
const opened=ref(false),loading=ref(false),error=ref(''),detail=ref<Detail|null>(null),initialAction=ref('');
let requestController:AbortController|undefined;
async function open(id:number,action=''){
    requestController?.abort();const controller=new AbortController();requestController=controller;
    opened.value=true;loading.value=true;error.value='';detail.value=null;initialAction.value=action;
    try{const response=await fetch(appUrl(`/invoicing/${id}?modal=1`),{signal:controller.signal,headers:{Accept:'application/json'}});if(!response.ok)throw new Error('Detail Invoice tidak dapat dimuat.');const data=await response.json();if(!controller.signal.aborted)detail.value=data;}
    catch(e){if(!controller.signal.aborted)error.value=e instanceof Error?e.message:'Detail Invoice tidak dapat dimuat.';}
    finally{if(!controller.signal.aborted)loading.value=false;}
}
const busy=ref(false);
function close(){if(busy.value)return;requestController?.abort();opened.value=false;}
onBeforeUnmount(()=>{clearTimeout(timer);requestController?.abort();});
const ppnLabel=(p:{perlakuan_ppn?:string;is_ppn?:boolean|number})=>p.perlakuan_ppn===''?'Perlakuan PPN belum diisi':!p.perlakuan_ppn||p.perlakuan_ppn==='NON'||p.is_ppn===false?'Tanpa PPN':p.perlakuan_ppn==='KB'?'Kawasan Berikat':p.perlakuan_ppn==='NONPKP'?'Non PKP':p.perlakuan_ppn;
const invoicedColumns=[{title:'No',orderable:false},{title:'No. Invoice',orderable:true},{title:'No. Sales Order',orderable:true},{title:'No. Quotation',orderable:true},{title:'Customer',orderable:false},{title:'PPN',orderable:true},{title:'Total',orderable:true,className:'dt-body-right'},{title:'Status bayar',orderable:true},{title:'Action',orderable:false}];
const uninvoicedColumns=[{title:'No',orderable:false},{title:'No. Sales Order',orderable:true},{title:'No. Quotation',orderable:true},{title:'Customer',orderable:true},{title:'Program',orderable:false},{title:'Sales',orderable:true},{title:'Pembayaran',orderable:false},{title:'Nilai quotation',orderable:false,className:'dt-body-right'},{title:'Status',orderable:true},{title:'Action',orderable:false}];
</script>
<template>
    <Head title="Invoicing"/><AppLayout title="Invoicing" full-width>
        <PageHead title="Invoicing"><a :href="excel">Excel</a></PageHead>
        <p v-for="e in $page.props.errors" :key="String(e)" class="error" role="alert">{{e}}</p>
        <div class="batch-card">
            <nav class="tabs" aria-label="Status Invoicing"><Link :href="appUrl('/invoicing')" :aria-current="tab==='uninvoiced'?'page':undefined">Uninvoiced<span class="nav-count">{{tableCounts.uninvoiced}}</span></Link><Link :href="appUrl('/invoicing?tab=invoiced')" :aria-current="tab==='invoiced'?'page':undefined">Invoiced<span class="nav-count">{{tableCounts.invoiced}}</span></Link></nav>
            <form class="toolbar" role="search" @submit.prevent="search">
                <label class="search"><span class="sr-only">Cari</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg><input v-model="f.q" class="input" type="search" maxlength="100" placeholder="Cari nomor program, invoice, quotation, customer, sales…"/></label>
                <label><span class="sr-only">Filter jenis program</span><select v-model="f.jenis" class="input sm" @change="f.program=''"><option value="">Public &amp; B2B</option><option value="public">Program Public</option><option value="b2b">Program B2B</option></select></label>
                <label><span class="sr-only">Filter program</span><select v-model="f.program" class="input sm"><option value="">Semua program</option><option v-for="p in programs" :key="p.id" :value="p.id">{{p.nomor}}</option></select></label>
                <label><span class="sr-only">{{tab==='invoiced'?'Filter tahun invoice':'Filter tahun quotation'}}</span><select v-model="f.tahun" class="input sm"><option value="">Semua tahun</option><option v-for="year in years" :key="year" :value="year">{{year}}</option></select></label>
                <template v-if="tab==='invoiced'">
                    <label><span class="sr-only">Filter perlakuan PPN</span><select v-model="f.perlakuan_ppn" class="input sm"><option value="">Semua PPN</option><option>PKP</option><option>WAPU</option><option value="NONPKP">Non PKP</option><option value="KB">Kawasan Berikat</option></select></label>
                    <label><span class="sr-only">Filter status invoice</span><select v-model="f.status" class="input sm"><option value="">Semua status</option><option value="invoiced">Aktif</option><option value="batal">Batal</option></select></label>
                    <label><span class="sr-only">Filter pembayaran</span><select v-model="f.pembayaran" class="input sm"><option value="">Semua pembayaran</option><option value="belum">Belum dibayar</option><option value="lunas">Lunas</option></select></label>
                </template>
            </form>
            <ServerTable v-if="tab==='uninvoiced'" class="ivc-table" :url="appUrl('/invoicing/data')" label="Uninvoiced" :keyword="filters.q || ''" :columns="uninvoicedColumns" :filters="{...filters,tab}" refresh-on-visit @loaded="result=>{if(result.meta?.counts)tableCounts=result.meta.counts as typeof props.counts}">
                <template #cell-0="{number}">{{number}}</template>
                <template #cell-1="{row:p}"><span class="code">{{p.nomor_so}}</span> <span v-if="p.penanda" class="tag tag-notif">{{p.penanda}}</span><small>{{tglPanjang(p.tanggal)}}</small></template>
                <template #cell-2="{row:p}"><span class="code">{{p.nomor_quotation}}</span><small>{{tglPanjang(p.tanggal_quotation)}}</small></template>
                <template #cell-3="{row:p}"><span class="tag">{{p.tujuan==='company'?'Company':'Personal'}}</span> {{p.kepada_nama}}<small>{{ppnLabel(p)}}</small></template>
                <template #cell-4="{row:p}">{{p.judul}}<small><span class="tag" :class="p.jenis==='b2b'?'tag-b2b':'tag-public'">{{p.jenis==='b2b'?'B2B':'Public'}}</span> {{rangePanjang(p.tgl_mulai,p.tgl_selesai)}}<template v-if="p.lokasi"> · {{p.lokasi}}</template></small></template>
                <template #cell-5="{row:p}">{{p.sales_nama||'—'}}</template>
                <template #cell-6="{row:p}"><template v-if="p.pembayaran?.cara==='top'">TOP {{p.pembayaran.jumlah}} termin<small v-if="p.pembayaran.berikutnya">Berikutnya Termin {{p.pembayaran.berikutnya}} ({{p.pembayaran.persen}}%)</small></template><template v-else>Full payment<small>{{p.jenis==='b2b'?'1 invoice ke company':`${p.jumlah_peserta} peserta deal`}}</small></template></template>
                <template #cell-7="{row:p}">{{money(p.total_tagihan)}}</template>
                <template #cell-8="{row:p}"><span class="badge">{{p.pending?'Menunggu konfirmasi ulang':p.closed_date?'Closed':'Uninvoiced'}}</span></template>
                <template #cell-9="{row:p}"><ActionMenu v-if="canAdd && !p.closed_date && !p.pending"><Link :href="appUrl(`/invoicing/create?id_sales_order=${p.id}`)">Add Invoicing</Link><Link v-if="p.tagihan?.kurang.length" :href="appUrl(p.tagihan.url)">Lengkapi {{ p.tagihan.kurang.join(', ') }} di {{ p.tagihan.master }}</Link></ActionMenu></template>
            </ServerTable>
            <ServerTable v-else class="ivc-table" :url="appUrl('/invoicing/data')" label="Invoiced" :keyword="filters.q || ''" :columns="invoicedColumns" :filters="{...filters,tab}" refresh-on-visit @loaded="result=>{if(result.meta?.counts)tableCounts=result.meta.counts as typeof props.counts}">
                <template #cell-0="{number}">{{number}}</template>
                <template #cell-1="{row:p}"><button type="button" class="inv-link code" @click="open(p.id)">{{p.nomor}}</button><small>{{tglPanjang(p.tanggal)}}<template v-if="p.termin_ke"> · Termin {{p.termin_ke}}<template v-if="p.termin"> dari {{p.termin.dari}}</template></template></small></template>
                <template #cell-2="{row:p}"><span class="code">{{p.nomor_so}}</span> <span v-if="p.penanda" class="tag tag-notif">{{p.penanda}}</span> <span v-if="p.status_so==='batal'" class="badge st-keluar">Batal</span><small>{{tglPanjang(p.tanggal_so)}}</small></template>
                <template #cell-3="{row:p}"><span class="code">{{p.nomor_quotation}}</span><small>{{tglPanjang(p.tanggal_quotation)}}</small></template>
                <template #cell-4="{row:p}"><span class="tag">{{p.tujuan==='company'?'Company':'Personal'}}</span> {{p.kepada_nama}}<small>{{p.jumlah_peserta}} peserta</small></template>
                <template #cell-5="{row:p}">{{ppnLabel(p)}}<small><template v-if="p.no_faktur">Faktur {{p.no_faktur}}</template><span v-else-if="p.is_ppn && p.status!=='batal'" class="neg">Nomor faktur belum diisi</span><template v-else>Tanpa faktur</template><template v-if="p.perlakuan_ppn==='WAPU'"> · {{p.setor_tanggal?'setor '+tglPanjang(p.setor_tanggal):'bukti setor belum'}}</template></small></template>
                <template #cell-6="{row:p}">{{money(p.total_tagihan)}}<small v-if="p.piutang!==p.total_tagihan">Piutang {{money(p.piutang)}}</small></template>
                <template #cell-7="{row:p}"><template v-if="p.status==='batal'"><span class="badge st-keluar">Batal</span><small v-if="p.batal_date">{{tglPanjang(p.batal_date)}}</small></template><template v-else-if="p.tanggal_bayar"><span class="badge st-deal">Dibayar</span><small>{{tglPanjang(p.tanggal_bayar)}}</small></template><b v-else>Belum dibayar</b><template v-if="p.resched && p.status!=='batal'"><br><span class="badge" :class="p.resched.menunggu?'st-menunggu':'st-deal'">Reschedule rev{{p.resched.revisi}}</span><small>{{p.resched.menunggu ? 'menunggu konfirmasi ulang' : 'ikut jadwal baru'}}</small></template></template>
                <template #cell-8="{row:p}"><ActionMenu><button type="button" @click="open(p.id)">Lihat Invoice</button><a :href="appUrl(`/invoicing/${p.id}/pdf`)" target="_blank" rel="noopener">Print Invoice</a><a v-if="p.status==='invoiced'" :href="appUrl(`/invoicing/${p.id}/kuitansi`)" target="_blank" rel="noopener">Print Kuitansi</a><button v-if="p.canManage && p.is_ppn" type="button" @click="open(p.id,'faktur')">{{p.no_faktur?'Ubah':'Isi'}} Nomor Faktur</button><button v-if="p.canManage" type="button" @click="open(p.id,'keterangan')">Ubah Keterangan Tambahan</button><button v-if="p.canManage && !p.tanggal_bayar" type="button" @click="open(p.id,'pembayaran')">Catat Pembayaran</button><button v-if="p.canManage && p.perlakuan_ppn==='WAPU' && BigInt(p.ppn)>0n && !p.setor_id" type="button" @click="open(p.id,'bukti-setor')">Terima Bukti Setor WAPU</button><Link :href="appUrl(`/invoicing/${p.id}`)">Buka halaman detail</Link></ActionMenu></template>
            </ServerTable>
        </div>
        <ConfirmDialog v-if="opened" :busy="busy" :title="detail?.invoice.nomor || 'Invoice'" confirm-label="Tutup" @confirm="close" @cancel="close"><p v-if="loading" role="status">Memuat detail…</p><p v-else-if="error" class="error" role="alert">{{error}}</p><InvoiceDetail v-else-if="detail" :key="detail.invoice.id" v-bind="detail" :initial-action="initialAction" @busy="busy=$event" @saved="busy=false;close()" /></ConfirmDialog>
    </AppLayout>
</template>
<style scoped>
/* Mockup to-be: toolbar satu baris (label hanya untuk pembaca layar), nomor invoice sebagai tautan polos, isi sel rata tengah. */
.toolbar { align-items: center; }
.toolbar label:not(.search) { display: contents; }
.toolbar .search, .toolbar .search input { height: 44px; margin: 0; }
.toolbar .search { min-width: 240px; }
.toolbar select { width: auto; max-width: 220px; margin: 0; }
.ivc-table :deep(tbody td), .ivc-table :deep(tbody td.dt-type-numeric) { vertical-align: middle; }
.inv-link { padding: 2px 0; border: 0; background: none; cursor: pointer; white-space: nowrap; text-align: left; font: inherit; font-family: ui-monospace, "Cascadia Mono", Consolas, "Courier New", monospace; font-weight: 600; font-size: 12.5px; color: var(--navy); text-decoration: underline dotted var(--line); text-underline-offset: 3px; }
.inv-link:hover { text-decoration: underline solid var(--navy); }
.inv-link:focus-visible { outline: 3px solid rgba(213, 163, 32, .6); outline-offset: 2px; border-radius: 3px; }
</style>
