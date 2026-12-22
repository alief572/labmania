<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import OverbudgetDetailDialog from '../../components/OverbudgetDetailDialog.vue';
import { appUrl } from '../../composables/appUrl';
import { money } from '../../types/salesOrder';
import { tglPanjang } from '../../composables/tanggal';

const props = defineProps<{ filters: Record<string, string>; canApprove: boolean }>();
const f = reactive({ q: '', ...props.filters });
const viewing = ref<number | null>(null), mode = ref<'lihat' | 'proses'>('lihat');
const open = (id: number, as: 'lihat' | 'proses' = 'lihat') => { mode.value = as; viewing.value = id; };
let timer: ReturnType<typeof setTimeout> | undefined;
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(() => router.get(appUrl('/approval/overbudget'), f, { preserveState: true, preserveScroll: true, replace: true }), 300); });
onBeforeUnmount(() => clearTimeout(timer));
</script>
<template>
    <Head title="Approval Over Budget" /><AppLayout title="Approval Over Budget" full-width>
        <PageHead title="Approval Over Budget" />
        <p v-if="!canApprove" class="notice">Anda dapat melihat daftar, tetapi tidak memiliki hak Approve atau peran yang diperlukan untuk menyetujui request.</p>
        <div class="batch-card">
            <div class="filters"><label class="grow">Cari<input v-model="f.q" type="search" maxlength="100" placeholder="Cari nomor request, program, pengaju…" /></label></div>
            <ServerTable :url="appUrl('/approval/overbudget/data')" label="Approval Over Budget" :keyword="filters.q || ''" :filters="filters" :columns="[{title:'No',orderable:false},{title:'No. Request',orderable:true},{title:'No. Program',orderable:true},{title:'Kategori',orderable:true},{title:'Total',orderable:true,className:'dt-body-right'},{title:'Request By',orderable:true},{title:'Action',orderable:false}]" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><span class="code ob-nomor">{{ row.nomor }}</span><small>{{ tglPanjang(row.tanggal) }}</small></template>
                <template #cell-2="{ row }"><span class="tag" :class="row.jenis_program === 'b2b' ? 'tag-b2b' : 'tag-public'">{{ row.jenis_program === 'b2b' ? 'B2B' : 'Public' }}</span> <span class="code ob-nomor">{{ row.program_nomor }}</span><small>{{ row.judul }}</small></template>
                <template #cell-3="{ row }">{{ row.tipe_biaya === 'fixed' ? 'Fixed Cost' : 'Variable Cost' }}</template>
                <template #cell-4="{ row }">{{ money(row.total) }}</template>
                <template #cell-5="{ row }">{{ row.pengaju }}</template>
                <template #cell-6="{ row }"><ActionMenu><button type="button" @click="open(row.id)">Lihat</button><button v-if="row.canApprove" type="button" @click="open(row.id, 'proses')">Proses (Setujui / Tolak)</button></ActionMenu></template>
            </ServerTable>
        </div>
        <OverbudgetDetailDialog :id="viewing" :mode="mode" @close="viewing = null" />
    </AppLayout>
</template>
<style scoped>
.ob-nomor { white-space: nowrap; }
</style>
