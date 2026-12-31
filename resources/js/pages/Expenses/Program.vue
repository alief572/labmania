<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import ExpenseBudget from '../../components/ExpenseBudget.vue';
import ServerTable from "../../components/ServerTable.vue";
import FileLink from '../../components/FileLink.vue';
import MoneyInput from "../../components/MoneyInput.vue";
import ActionMenu from "../../components/ActionMenu.vue";
import ExpenseDetailDialog from '../../components/ExpenseDetailDialog.vue';
import OverbudgetForm from '../../components/OverbudgetForm.vue';
import OverbudgetDetailDialog from '../../components/OverbudgetDetailDialog.vue';
import { useExpenseRowActions } from '../../composables/expenseRowActions';
import {Head,Link,useForm} from '@inertiajs/vue3';
import {computed,ref} from 'vue';
import TutorialButton from '../../components/TutorialButton.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import {rupiah as money} from '../../composables/costing';
import {progress,type OpsProgram,type Budget} from '../../types/operations';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { rangeSingkat, tglPanjang } from '../../composables/tanggal';
type Revision={header:{id:number;nomor:string;tgl_dibutuhkan:string|null;jenis:string;deskripsi:string;alasan_tolak:string|null;bank:string|null;no_rekening:string|null;nama_rekening:string|null};details:{id_penjualan_biaya:number|null;id_ob_detail:number|null;item:string;qty:string;harga:string}[];files:{id:number;nama_file:string}[]};
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const { viewing, mode, open, canLog, historyUrl, cancel, cancelling } = useExpenseRowActions();
const props=defineProps<{program:OpsProgram;category:string;budget:Budget;budgets:Record<string,Budget>;canAdd:boolean;notTeam:boolean;lastAccount:{bank:string;no_rekening:string;nama_rekening:string}|null;creating:string|null;revision?:Revision|null;requestBy:string;today:string}>();
// Item yang dapat dipilih: item costing dan item baru dari Request Over Budget yang disetujui; selain itu ajukan Request Over Budget dulu.
// Edit pengajuan Ditolak: isian lama dipakai; item luar costing lama tidak dibawa.
const lama=props.revision?.header;
const pilihan=props.budget.items.filter(i=>i.id_penjualan_biaya||i.id_ob_detail);
const sama=(d:{id_penjualan_biaya:number|null;id_ob_detail:number|null},i:{id_penjualan_biaya:number|null;id_ob_detail:number|null})=>d.id_penjualan_biaya?d.id_penjualan_biaya===i.id_penjualan_biaya:!!d.id_ob_detail&&d.id_ob_detail===i.id_ob_detail;
const items=pilihan.map(i=>{const d=props.revision?.details.find(x=>sama(x,i));return {key:i.key,item:i.item,qty:d?.qty??'0',harga:d?.harga??i.harga};});
const tidakDibawa=(props.revision?.details??[]).filter(d=>!pilihan.some(i=>sama(d,i))).map(d=>d.item);
const obViewing=ref<number|null>(null);
const obStatus:Record<string,string>={menunggu:'Menunggu Approval',disetujui:'Disetujui',ditolak:'Ditolak',batal:'Batal'};
const obCancel=(row:{id:number;nomor:string;total:string})=>confirmation.visit('post',`/pengajuan-biaya/overbudget/${row.id}/batal`,{},{title:'Batalkan request?',confirmLabel:'Batalkan',danger:true,text:`Batalkan ${row.nomor} (${money(row.total)})? Tindakan ini tidak dapat diurungkan.`},{preserveScroll:true});
const form=useForm({tgl_dibutuhkan:(lama?.tgl_dibutuhkan??'')>=props.today?lama?.tgl_dibutuhkan??'':'',tipe_biaya:props.category,jenis:lama?.jenis??'',deskripsi:lama?.deskripsi??'',bank:lama?.bank??'',no_rekening:lama?.no_rekening??'',nama_rekening:lama?.nama_rekening??'',bukti:[] as File[],hapus_lampiran:[] as number[],items});
const sisaBukti=computed(()=>(props.revision?.files.length??0)-form.hapus_lampiran.length);
// Jenis belum terpilih saat form dibuka (PB-FR-05); rekening baru diisi setelah jenis dipilih (mockup pbSetJenis).
const pilihJenis=(jenis:'kasbon'|'direct_payment')=>{const akun=jenis==='kasbon'?props.lastAccount:null;form.bank=akun?.bank || '';form.no_rekening=akun?.no_rekening || '';form.nama_rekening=akun?.nama_rekening || (jenis==='kasbon'?props.requestBy:'');};
const sisaQty=(key:string)=>{const b=props.budget.items.find(x=>x.key===key);return b?`${b.satuan||'Item tambahan'} · sisa qty ${Math.max(0,Number(b.qty)-Number(b.qty_terpakai)).toLocaleString('id-ID',{maximumFractionDigits:2})}`:'';};
const lineTotal=(i:{qty:string;harga:string})=>Math.round(Number(i.qty)*Number(i.harga)*100)/100;
const total=computed(()=>form.items.reduce((n,i)=>n+lineTotal(i),0));
// Tampilan saja; server menolak total yang melebihi sisa kategori.
const lebih=computed(()=>Math.max(0,Math.round((total.value-Math.max(0,Number(props.budget.sisa)))*100)/100));
const submit=()=>confirmation.form(form,'post',lama?`/pengajuan-biaya/pengajuan/${lama.id}/ajukan-ulang`:`/pengajuan-biaya/program/${props.program.id}/pengajuan`,{title:lama?`Ajukan ulang ${lama.nomor}?`:'Ajukan biaya program?',text:`${props.program.nomor}: ${money(total.value)}. Pengajuan dikirim untuk approval.`,confirmLabel:'Ya, ajukan'},{forceFormData:true});
const exceeded=(i:{key:string;qty:string;harga:string})=>Number(i.qty)*Number(i.harga)>Number(props.budget.items.find(b=>b.key===i.key)?.sisa || 0);
const sisaItem=(key:string)=>money(props.budget.items.find(b=>b.key===key)?.sisa || 0);
</script>
<template>
    <Head :title="program.nomor" /><AppLayout title="Pengajuan Biaya" full-width>
        <div v-if="creating" class="pf-formbar"><Link class="btn btn-ghost sm" :href="appUrl(`/pengajuan-biaya/program/${program.id}`)">← Kembali</Link><h1>{{ creating === 'overbudget' ? 'Request Over Budget' : revision ? `Edit Pengajuan ${revision.header.nomor}` : 'Add Pengajuan' }} — {{category==='fixed'?'Fixed Cost':'Variable Cost'}}</h1><TutorialButton /></div>
        <div v-else class="pf-formbar"><Link :href="appUrl('/pengajuan-biaya')">← Kembali</Link><h1>Pengajuan {{ program.nomor }}</h1><TutorialButton /></div>
        <section class="panel pb-head">
            <dl class="pb-kvs">
                <div><dt>No. Program</dt><dd><span class="code">{{ program.nomor }}</span> <span class="tag" :class="program.jenis === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ program.jenis === 'b2b' ? 'B2B' : 'Public' }}</span></dd></div>
                <div><dt>Sales (quotation selain Batal)</dt><dd>{{ program.tim?.sales.join(', ') || 'Belum ada quotation' }}</dd></div>
                <div><dt>Customer</dt><dd>{{ program.jenis === 'b2b' ? program.tim?.company || '—' : 'Public' }}</dd></div>
                <div><dt>Trainer</dt><dd>{{ program.tim?.trainer || '—' }}</dd></div>
                <div><dt>Asisten</dt><dd>{{ program.tim?.asisten || '—' }}</dd></div>
                <div><dt>Dibuat oleh</dt><dd>{{ program.tim?.pembuat || '—' }}</dd></div>
                <div><dt>Program</dt><dd>{{ program.judul }}</dd></div>
                <div><dt>Waktu</dt><dd>{{ rangeSingkat(program.tgl_mulai, program.tgl_selesai) }}<template v-if="program.waktu"> · {{ program.waktu }}</template></dd></div>
                <div><dt>Lokasi</dt><dd>{{ program.lokasi || '—' }}</dd></div>
                <div><dt>Durasi · Target peserta</dt><dd>{{ program.durasi_hari }} hari · {{ program.target_peserta }} peserta</dd></div>
            </dl>
        </section>
        <p v-if="program.closed_date" class="notice">Program Closed; pengajuan baru terkunci. Pengajuan existing tetap dapat diselesaikan.</p><p v-if="notTeam && !creating" class="notice">Anda bukan tim program ini. Akses mengikuti role dan izin yang diberikan.</p>
        <template v-if="!creating">
            <section v-for="(categoryBudget, cat) in budgets" :key="cat" class="panel">
                <div class="pb-blok-h">
                    <h2>Pengajuan {{ cat === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}</h2>
                    <div class="kpis pb-kpis"><div v-for="(label, field) in {budget:'Budget',aktual:'Aktual',sisa:'Sisa Budget'}" :key="field" class="kpi" :class="{bad:field==='sisa' && Number(categoryBudget.sisa)<=0,good:field==='sisa' && Number(categoryBudget.sisa)>0}"><span class="kpi-l">{{label}}</span><strong class="kpi-v">{{money(categoryBudget[field])}}</strong><small v-if="field==='budget' && Number(categoryBudget.overbudget_disetujui)>0">termasuk overbudget disetujui {{money(categoryBudget.overbudget_disetujui)}}</small><small v-if="field==='aktual'">waiting approval + waiting payment + paid</small><small v-if="field==='aktual' && Number(categoryBudget.lebih_expense)>0" class="pb-lebih">Lebih Expense {{money(categoryBudget.lebih_expense)}}</small><small v-if="field==='sisa' && Number(categoryBudget.overbudget_menunggu)>0">Overbudget menunggu approval {{money(categoryBudget.overbudget_menunggu)}}</small></div></div>
                </div>
                <div class="pb-btns"><template v-if="canAdd"><Link class="btn btn-accent sm" data-tour-next="pbForm" :href="appUrl(`/pengajuan-biaya/program/${program.id}?kategori=${cat}&buat=pengajuan`)">+ Add Pengajuan</Link><Link class="btn btn-outline sm" :href="appUrl(`/pengajuan-biaya/program/${program.id}?kategori=${cat}&buat=overbudget`)">+ Request Over Budget</Link><span class="hint">Jenis Kasbon / Direct Payment dipilih di form</span></template><span v-else class="hint">{{ program.closed_date ? 'Program sudah Closed — tidak dapat diajukan lagi.' : 'Anda tidak punya hak Add Pengajuan Biaya (Role & Permission).' }}</span></div>
                <ServerTable :url="appUrl(`/pengajuan-biaya/program/${program.id}/data`)" :label="`${cat} pengajuan`" :filters="{kategori:cat}" keyword="" :columns="[{title:'No',orderable:false},{title:'No. Pengajuan',orderable:true},{title:'Deskripsi',orderable:true},{title:'Total',orderable:true,className:'dt-body-right'},{title:'Jenis',orderable:true},{title:'Request By',orderable:true},{title:'Status',orderable:true},{title:'Tanggal',orderable:true},{title:'Dibutuhkan',orderable:true},{title:'Option',orderable:false}]" refresh-on-visit>
                    <template #cell-0="{number}">{{number}}</template><template #cell-1="{row:h}"><span class="code pb-nomor" :class="{'is-off':['batal','ditolak'].includes(h.status)}">{{h.nomor}}</span><span v-if="Number(h.nominal_overbudget)>0" class="tag tag-ob">Overbudget</span></template><template #cell-2="{row:h}">{{h.deskripsi}}</template><template #cell-3="{row:h}">{{money(h.total)}}<small v-if="Number(h.nominal_overbudget)>0">overbudget {{money(h.nominal_overbudget)}}</small></template><template #cell-4="{row:h}"><span class="tag" :class="`tag-pb-${h.jenis}`">{{h.jenis==='direct_payment'?'Direct Payment':'Kasbon'}}</span></template><template #cell-5="{row:h}">{{h.pengaju}}</template><template #cell-6="{row:h}"><span class="badge" :class="`st-${h.status}`">{{progress[h.status]}}</span></template><template #cell-7="{row:h}">{{tglPanjang(h.tanggal)}}</template><template #cell-8="{row:h}">{{h.tgl_dibutuhkan?tglPanjang(h.tgl_dibutuhkan):'-'}}</template><template #cell-9="{row:h}"><ActionMenu><button type="button" @click="open(h.id)">Lihat</button><a v-if="['disetujui','paid'].includes(h.status)" :href="appUrl(`/pengajuan-biaya/pengajuan/${h.id}/print`)" target="_blank" rel="noopener">Print Pengajuan</a><Link v-if="h.canRevise && !program.closed_date" :href="appUrl(`/pengajuan-biaya/program/${program.id}?buat=pengajuan&revisi=${h.id}`)">Edit &amp; Ajukan Ulang</Link><template v-if="h.canCancel"><div class="menu-sep" role="separator"></div><button type="button" class="danger" :disabled="cancelling" @click="cancel(h)">Batalkan</button></template><template v-if="canLog"><div class="menu-sep" role="separator"></div><Link :href="historyUrl(h.id)">Lihat Riwayat</Link></template></ActionMenu></template>
                </ServerTable>
                <h3 class="ob-h">Request Over Budget</h3>
                <ServerTable :url="appUrl(`/pengajuan-biaya/program/${program.id}/overbudget/data`)" :label="`${cat} over budget`" :filters="{kategori:cat}" keyword="" :columns="[{title:'No',orderable:false},{title:'No. Request',orderable:true},{title:'Total',orderable:true,className:'dt-body-right'},{title:'Request By',orderable:true},{title:'Status',orderable:true},{title:'Tanggal',orderable:true},{title:'Option',orderable:false}]" refresh-on-visit>
                    <template #cell-0="{number}">{{number}}</template><template #cell-1="{row:h}"><span class="code pb-nomor" :class="{'is-off':['batal','ditolak'].includes(h.status)}">{{h.nomor}}</span></template><template #cell-2="{row:h}">{{money(h.total)}}</template><template #cell-3="{row:h}">{{h.pengaju}}</template><template #cell-4="{row:h}"><span class="badge" :class="`st-${h.status}`">{{obStatus[h.status]}}</span></template><template #cell-5="{row:h}">{{tglPanjang(h.tanggal)}}</template><template #cell-6="{row:h}"><ActionMenu><button type="button" @click="obViewing=h.id">Lihat</button><template v-if="h.canCancel"><div class="menu-sep" role="separator"></div><button type="button" class="danger" :disabled="confirming" @click="obCancel(h)">Batalkan</button></template></ActionMenu></template>
                </ServerTable>
            </section>
        </template>
        <OverbudgetForm v-else-if="creating === 'overbudget'" :program="program" :category="category" :budget="budget" />
        <section v-else>
            <form class="stack pb-form" @submit.prevent="submit">
                <p v-if="revision?.header.alasan_tolak" class="notice"><b>Alasan ditolak:</b> {{ revision.header.alasan_tolak }}</p>
                <section class="panel"><h2><span class="section-number">1</span> Data Pengajuan</h2>
                    <div class="pb-data-grid">
                        <fieldset class="pb-jenis"><legend>Jenis Pengajuan *</legend><div class="pb-radios">
                            <label class="pb-radio" :class="{on:form.jenis==='kasbon'}"><input v-model="form.jenis" type="radio" name="jenis" value="kasbon" required :disabled="!!revision" @change="pilihJenis('kasbon')" /><span><b>Kasbon</b><small>uang muka ke rekening pengaju</small></span></label>
                            <label class="pb-radio" :class="{on:form.jenis==='direct_payment'}"><input v-model="form.jenis" type="radio" name="jenis" value="direct_payment" required :disabled="!!revision" @change="pilihJenis('direct_payment')" /><span><b>Direct Payment</b><small>bayar langsung ke rekening vendor / penerima</small></span></label>
                        </div></fieldset>
                        <div><span class="field-label">Kategori</span><div class="static">{{category==='fixed'?'Fixed Cost':'Variable Cost'}}</div></div>
                        <div><span class="field-label">Request By</span><div class="static">{{requestBy}}</div><small v-if="notTeam" class="pb-team-warning">Anda bukan tim program ini. Akses mengikuti role dan izin yang diberikan.</small></div>
                        <label>Tanggal<input :value="tglPanjang(today)" readonly /></label><label>Tanggal Dibutuhkan *<input v-model="form.tgl_dibutuhkan" type="date" :min="today" required aria-describedby="pb-butuh-help" /><small id="pb-butuh-help">Paling lambat dibayarkan.</small></label>
                        <label class="pb-description">Deskripsi / Keterangan *<textarea v-model="form.deskripsi" maxlength="2000" rows="2" placeholder="Deskripsi / Keterangan" required /></label>
                    </div>
                </section>
                <section class="panel"><h2><span class="section-number">2</span> Informasi Pengajuan</h2><ExpenseBudget :budget="budget" /><p class="hint">Budget dari Penjualan Program Final — Event = 1, Day = durasi, Peserta/Event = target peserta, Peserta/Day = peserta × durasi. Terpakai = pengajuan Waiting Approval + disetujui. Request Over Budget yang disetujui menambah budget.</p></section>
                <section class="panel"><h2><span class="section-number">3</span> Pengajuan</h2><div class="table-wrap"><table data-tour="table"><thead><tr><th>No.</th><th>Item</th><th class="money">Sisa item</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total Pengajuan</th></tr></thead><tbody>
                    <tr v-for="(i,n) in form.items" :key="i.key"><td>{{n+1}}</td><td>{{i.item}}<small>{{ sisaQty(i.key) }}</small><small v-if="Number(i.qty)>0 && exceeded(i)">Melebihi sisa item; diperbolehkan selama sisa kategori cukup.</small></td><td class="money">{{sisaItem(i.key)}}</td><td><input v-model="i.qty" class="money" :aria-label="`Qty ${i.item}`" type="number" min="0" max="99999999.99" step="0.01" required /></td><td><MoneyInput v-model="i.harga" :aria-label="`Harga ${i.item}`" required /></td><td class="money">{{money(lineTotal(i))}}</td></tr>
                </tbody><tfoot><tr><th colspan="5">Grand Total</th><td class="money">{{money(total)}}</td></tr><tr><th colspan="5">Sisa kategori</th><td class="money">{{money(Number(budget.sisa))}}</td></tr><tr><th colspan="5">Sisa kategori setelah pengajuan</th><td class="money">{{money(Math.round((Number(budget.sisa)-total)*100)/100)}}</td></tr></tfoot></table></div>
                    <p v-if="tidakDibawa.length" class="notice">Item lama tidak dibawa karena belum punya budget: {{ tidakDibawa.join(', ') }}. Ajukan lewat Request Over Budget.</p>
                    <p class="hint">Budget dicek per kategori. Bila total melebihi sisa kategori atau butuh item baru, ajukan Request Over Budget dan tunggu disetujui.</p>
                    <div v-if="lebih>0" class="notice pb-over" role="alert"><b>Melebihi sisa budget {{money(lebih)}}</b><Link class="btn btn-outline sm" :href="appUrl(`/pengajuan-biaya/program/${program.id}?kategori=${category}&buat=overbudget`)">Ajukan Request Over Budget</Link></div></section>
                <section class="panel"><h2><span class="section-number">4</span> {{form.jenis==='direct_payment'?'Rekening Penerima & Bukti Tagihan':'Rekening Tujuan & Bukti'}}</h2><p v-if="!form.jenis" class="hint">Pilih jenis pengajuan dahulu.</p><div class="pb-account-grid">
                    <div class="pb-account"><label>Bank *<input v-model="form.bank" maxlength="50" required /></label><label>No. Rekening *<input v-model="form.no_rekening" maxlength="30" required /></label><label>Nama Rekening *<input v-model="form.nama_rekening" maxlength="100" required /></label></div>
                    <div><span class="field-label">{{form.jenis==='direct_payment'?'Bukti Tagihan *':'Bukti Penggunaan (opsional untuk Kasbon)'}}</span><ul v-if="revision?.files.length" class="pb-old-files"><li v-for="f in revision.files" :key="f.id"><FileLink :href="`/documents/expense/${f.id}`" :name="f.nama_file" /><label><input v-model="form.hapus_lampiran" type="checkbox" :value="f.id" /> Hapus</label></li></ul><label class="pb-drop"><input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" :required="form.jenis==='direct_payment' && sisaBukti<=0" :aria-label="form.jenis==='direct_payment'?'Unggah bukti tagihan':'Unggah bukti penggunaan'" aria-describedby="pb-file-help" @change="form.bukti=Array.from(($event.target as HTMLInputElement).files || [])" /><span><b>Tarik &amp; letakkan file di sini</b> atau klik untuk memilih file<small id="pb-file-help">PDF, JPG, PNG · maks. 5 MB per file</small></span></label><p class="hint" aria-live="polite">{{form.bukti.length?form.bukti.map(f=>f.name).join(', '):'Belum ada file'}}</p></div>
                </div></section>
                <p v-for="e in form.errors" :key="e" class="error" role="alert">{{e}}</p><div class="form-actions" data-tour="form-actions"><Link class="btn btn-outline" :href="appUrl(`/pengajuan-biaya/program/${program.id}`)">Back</Link><button class="primary" :disabled="form.processing || confirming || total<=0 || lebih>0">{{ revision ? 'Ajukan Ulang' : 'Save' }}</button></div>
            </form>
        </section>
        <ExpenseDetailDialog :id="viewing" :mode="mode" @close="viewing=null" />
        <OverbudgetDetailDialog :id="obViewing" @close="obViewing=null" />
    </AppLayout>
</template>

<style scoped>
.pb-head { margin-bottom: 14px; }
.pb-nomor { white-space: nowrap; }
.pb-head > .pb-kvs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 28px; margin: 0; }
.pb-kvs > div { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 10px; font-size: 13px; align-items: baseline; }
.pb-kvs dt, .pb-kvs dd { padding: 0; border: 0; }
.pb-kvs dt { color: var(--ink-70); font-weight: 600; }
.pb-kvs dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
.pb-blok-h { display: grid; grid-template-columns: minmax(180px, 1fr) minmax(0, 2.2fr); gap: 16px; align-items: center; margin-bottom: 12px; }
.pb-blok-h h2 { margin: 0; font-size: 15px; color: var(--navy); }
.pb-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.pb-kpis .kpi { min-width: 0; cursor: default; }
.pb-kpis .kpi:hover { transform: none; box-shadow: none; }
.pb-kpis .kpi-v { overflow-wrap: anywhere; }
.ob-h { margin: 18px 0 8px; font-size: 14px; color: var(--navy); }
.pb-btns { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
.pb-old-files { display: grid; gap: 6px; margin: 0 0 10px; padding: 0; list-style: none; }
.pb-old-files li { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.pb-old-files label { display: flex; align-items: center; gap: 6px; font-weight: 400; }
.pb-old-files input { width: 18px; min-height: 18px; margin: 0; }
.pb-lebih { color: var(--orange-600); font-weight: 600; }
.tag-ob { margin-left: 6px; background: var(--orange-50); color: var(--orange-600); }
.pb-over { display: grid; gap: 8px; margin-top: 12px; }
.pb-over small { display: block; }
.panel > .server-table { margin-top: 0; padding: 0; border: 0; border-radius: 0; box-shadow: none; }
/* minmax(0,1fr): tabel lebar digulir di dalam .table-wrap, tidak melebarkan halaman di HP. */
.pb-form { grid-template-columns: minmax(0, 1fr); gap: 14px; margin-top: 14px; }
.pb-form > .panel { margin-top: 0; }
.pb-form > .form-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; }
.pb-form > .panel > h2 { display: flex; align-items: center; margin: 0 0 14px; padding: 0; border: 0; font-size: 15px; }
.pb-data-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: start; }
.pb-jenis { grid-column: span 2; margin: 0; padding: 0; border: 0; }
.pb-jenis legend, .pb-form label, .field-label { font-size: 13px; font-weight: 600; }
.pb-jenis legend, .field-label { display: block; margin-bottom: 6px; }
.pb-radios { display: flex; gap: 10px; flex-wrap: wrap; }
.pb-radio { display: flex; align-items: center; gap: 8px; padding: 8px 12px; border: 1px solid var(--line); border-radius: 8px; cursor: pointer; }
.pb-radio.on { border-color: var(--navy); background: var(--navy-50); }
.pb-radio input { width: 18px; height: 18px; min-height: 18px; flex: 0 0 18px; margin: 0; padding: 0; }
.pb-radio small { margin-left: 6px; color: var(--ink-70); font-weight: 400; }
.pb-description { grid-column: 1 / -1; }
.pb-description textarea { min-height: 64px; }
.pb-team-warning { display: block; margin-top: 6px; color: var(--orange-600); }
.pb-account-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; align-items: start; }
.pb-account { display: grid; gap: 12px; }
.pb-drop { position: relative; display: grid; place-items: center; min-height: 150px; padding: 16px; border: 1.5px dashed var(--navy-100); border-radius: 8px; text-align: center; cursor: pointer; }
.pb-drop:hover { border-color: var(--navy); }
.pb-drop:focus-within { outline: 3px solid #84610A; outline-offset: 3px; }
.pb-drop input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
.pb-drop small { display: block; margin-top: 8px; font-weight: 400; color: var(--ink-70); }
.pb-form :deep(.table-wrap) { margin-top: 0; }
.pb-form :deep(tfoot th), .pb-form :deep(tfoot td) { border-top: 2px solid var(--line); background: var(--navy-50); }
.pb-form :deep(td > input.money), .pb-form :deep(td > .money-input) { display: block; width: 120px; margin-left: auto; }
@media (max-width: 860px) { .pb-data-grid, .pb-account-grid { grid-template-columns: 1fr; } .pb-jenis { grid-column: auto; } .pb-data-grid > [aria-hidden] { display: none; } }
@media (max-width: 1100px) { .pb-blok-h, .pb-head > .pb-kvs { grid-template-columns: 1fr; } }
@media (max-width: 600px) { .pb-kvs > div { grid-template-columns: 1fr; gap: 2px; } .pb-kpis { grid-template-columns: 1fr; } }
</style>
