<script setup lang="ts">
// Approval Expense Report (mockup viewErAppr / listErAppr, ER-FR-07): kolom acuan digabung per kelompok, Review membuka halaman penuh.
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { rupiah as money } from '../../composables/costing';
const props = defineProps<{ filters: Record<string, string>; counts: Record<string, number>; canApprove: boolean }>();
const f = reactive({ q: '', ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/expense-report/approval'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
// Tag selisih seperti mockup erSelTag: positif = Lebih Kasbon, negatif = Lebih Expense.
const sel = (v: string | number) => { const d = Number(v); return d > 0 ? { cls: 'kas', text: `Lebih Kasbon ${money(d)}` } : d < 0 ? { cls: 'exp', text: `Lebih Expense ${money(-d)}` } : { cls: 'bal', text: 'Balance' }; };
</script>
<template>
    <Head title="Approval Expense Report" /><AppLayout title="Approval Expense Report" full-width>
        <PageHead title="Approval Expense Report" />
        <div v-if="!canApprove" class="notice"><span>Anda dapat melihat daftar, tetapi tidak punya hak <b>Approve</b> di Approval Expense Report (Role &amp; Permission).</span></div>
        <div class="batch-card">
            <form class="toolbar er-toolbar" role="search" @submit.prevent><label class="search"><span class="sr-only">Cari laporan</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg><input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor expense, kasbon, program, pemohon…" /></label></form>
            <ServerTable :url="appUrl('/expense-report/approval/data')" label="Approval Expense Report" :keyword="filters.q || ''" :filters="filters" :columns="[{title:'No',orderable:false},{title:'Nomor Expense / Pengajuan',orderable:true},{title:'Program / Customer',orderable:true},{title:'Sales / Trainer',orderable:false},{title:'Keterangan',orderable:true},{title:'Tahap',orderable:false},{title:'Selisih',orderable:true},{title:'Action',orderable:false,className:'er-act'}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code"><b>{{ row.nomor }}</b></span><br><span class="er-tag">{{ row.nomor_kasbon }}</span><br><span class="muted">Pengajuan {{ row.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}</span></template>
                <template #cell-2="{ row }"><span class="code">{{ row.program_nomor }}</span><br>{{ row.judul }}<br><span class="muted">{{ row.jenis_program === 'b2b' ? row.tim?.company || '-' : 'Public' }}</span></template>
                <template #cell-3="{ row }">{{ row.tim?.sales?.length ? row.tim.sales.join(', ') : '-' }}<br><span class="muted">{{ row.tim?.trainer || '-' }}</span></template>
                <template #cell-4="{ row }"><div class="er-ket">{{ row.keterangan }}<br><span class="muted">{{ row.pemohon }}</span></div></template>
                <template #cell-5><span class="badge st-menunggu">Menunggu Finance</span></template>
                <template #cell-6="{ row }"><span class="er-sel" :class="sel(row.selisih).cls">{{ sel(row.selisih).text }}</span></template>
                <template #cell-7="{ row }"><Link class="btn btn-outline sm" :href="appUrl(`/expense-report/${row.id}?dari=approval`)">Review</Link></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>
<style scoped>
/* Port mockup style.css: .er-tag, .er-sel, .er-ket, .er-act. */
.batch-card :deep(.er-tag) { display: inline-block; border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; font: 600 12px/1.5 var(--mono, monospace); background: var(--bg); white-space: nowrap; }
.batch-card :deep(.er-sel) { display: inline-block; border-radius: 6px; padding: 2px 8px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.batch-card :deep(.er-sel.kas) { background: #E3F1E8; color: #1D6B3A; }
.batch-card :deep(.er-sel.exp) { background: var(--orange-50); color: #7A3E00; }
.batch-card :deep(.er-sel.bal) { background: var(--navy-50); color: var(--navy); }
.batch-card :deep(.er-ket) { max-width: 260px; overflow-wrap: anywhere; }
.batch-card :deep(th.er-act), .batch-card :deep(td.er-act) { width: 1%; white-space: nowrap; text-align: right; padding-right: 14px; }
.er-toolbar { align-items: center; }
.er-toolbar .search { flex: 1 1 320px; max-width: 460px; }
@media (max-width: 600px) { .er-toolbar .search { flex-basis: 100%; max-width: none; } }
</style>
