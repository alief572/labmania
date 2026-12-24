<script setup lang="ts">
import { appUrl } from '../../composables/appUrl';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import ExpenseDetailDialog from '../../components/ExpenseDetailDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useExpenseRowActions } from '../../composables/expenseRowActions';
import { onBeforeUnmount, reactive, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { money } from '../../types/salesOrder';
import { tglPanjang } from '../../composables/tanggal';
const props = defineProps<{ filters: Record<string, string>; counts: Record<string, number>; canApprove: boolean }>();
const f = reactive({ q: '', ...props.filters });
const { viewing, mode, open, canLog, historyUrl } = useExpenseRowActions();
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/pengajuan-biaya/approval'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
</script>
<template>
    <Head title="Approval Pengajuan" /><AppLayout title="Approval Pengajuan" full-width>
        <PageHead title="Approval Pengajuan" />
        <p v-if="!canApprove" class="notice">Anda dapat melihat daftar, tetapi tidak memiliki hak Approve atau peran yang diperlukan untuk menyetujui pengajuan.</p>
        <div class="batch-card">
            <div class="filters"><label class="grow">Cari<input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor pengajuan, program, pengaju…" /></label></div>
            <ServerTable :url="appUrl('/pengajuan-biaya/approval/data')" label="Approval Pengajuan" :keyword="filters.q || ''" :filters="filters" :columns="[{title:'No',orderable:false},{title:'No. Pengajuan',orderable:true},{title:'No. Program',orderable:true},{title:'Kategori / Jenis',orderable:true},{title:'Deskripsi / Item',orderable:true},{title:'Total',orderable:true,className:'dt-body-right'},{title:'Request By',orderable:true},{title:'Action',orderable:false}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code pb-nomor">{{ row.nomor }}</span><span v-if="Number(row.nominal_overbudget) > 0" class="tag tag-ob">Overbudget</span><small>{{ tglPanjang(row.tanggal) }}</small><small v-if="row.tgl_dibutuhkan">Dibutuhkan {{ tglPanjang(row.tgl_dibutuhkan) }}</small></template>
                <template #cell-2="{ row }"><span class="tag" :class="row.jenis_program === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ row.jenis_program === 'b2b' ? 'B2B' : 'Public' }}</span> <span class="code pb-nomor">{{ row.program_nomor }}</span><small>{{ row.judul }}</small></template>
                <template #cell-3="{ row }">{{ row.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}<br><span class="tag" :class="`tag-pb-${row.jenis}`">{{ row.jenis === 'direct_payment' ? 'Direct Payment' : 'Kasbon' }}</span></template>
                <template #cell-4="{ row }">{{ row.deskripsi }}<small v-if="Number(row.nominal_overbudget) > 0">Alasan overbudget: {{ row.alasan_overbudget }}</small></template>
                <template #cell-5="{ row }">{{ money(row.total) }}<small v-if="Number(row.nominal_overbudget) > 0">overbudget {{ money(row.nominal_overbudget) }}</small></template>
                <template #cell-6="{ row }">{{ row.pengaju }}</template>
                <template #cell-7="{ row }"><ActionMenu><button type="button" @click="open(row.id)">Lihat</button><button v-if="row.canApprove" type="button" @click="open(row.id, 'proses')">Proses (Setujui / Tolak)</button><template v-if="canLog"><div class="menu-sep" role="separator"></div><Link :href="historyUrl(row.id)">Lihat Riwayat</Link></template></ActionMenu></template>
            </ServerTable>
        </div>
        <ExpenseDetailDialog :id="viewing" :mode="mode" @close="viewing = null" />
    </AppLayout>
</template>
<style scoped>
.pb-nomor { white-space: nowrap; }
</style>
