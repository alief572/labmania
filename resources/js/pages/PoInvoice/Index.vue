<script setup lang="ts">
// Receive Invoice PO (RE purchase_order_payment index_incoming + list_dp/pro/ret): tab per grup TOP, filter Supplier, terima invoice, lihat, dan batal.
import { appUrl } from '../../composables/appUrl';
import { useConfirmedMutation } from '../../composables/confirmedMutation';
import { dmy } from '../../composables/dateDmy';
import PageHead from '../../components/PageHead.vue';
import ServerTable from '../../components/ServerTable.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { money } from '../../types/purchaseOrder';

type Row = { id: number | null; id_po: number; id_top: number; no_po: string; no_invoice: string | null; no_invoice_supplier: string | null; no_payment: string | null; supplier: string; tanggal_po: string; keterangan: string; persen: string; nilai: string; status: string; alasan: string | null; dapat_ditagih: boolean; dapat_dibatalkan: boolean };
const props = defineProps<{ groups: Record<string, string>; suppliers: { id: number; nama: string }[]; canAdd: boolean; canCancel: boolean }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
// Tab dan filter supplier diingat selama sesi browser, agar tidak kembali ke DP sesudah Save, View, atau Back.
const saved = JSON.parse(sessionStorage.getItem('po-invoice') || '{}') as { group?: string; supplier?: string };
const group = ref(saved.group && saved.group in props.groups ? saved.group : Object.keys(props.groups)[0]);
const draft = ref(saved.supplier ?? '');
const applied = ref(saved.supplier ?? '');
watch([group, applied], () => sessionStorage.setItem('po-invoice', JSON.stringify({ group: group.value, supplier: applied.value })));
// Penolakan saat membuka form (COA hilang, termin tidak lagi bisa ditagih) kembali ke daftar ini sebagai errors.
const page = usePage();
const failure = computed(() => { const e = page.props.errors as Record<string, string>; return e.coa || e.id_top || e.batal || ''; });
const keyword = ref('');
const columns = ['No', 'No. PO', 'No. Purchase Invoice', 'No. Invoice', 'No. Payment', 'Nama Supplier', 'Tanggal PO', 'Keterangan', 'Status', 'Action'].map((t, i) => ({ title: t, orderable: [1, 6].includes(i) }));
const filters = computed(() => ({ group: group.value, supplier: applied.value }));
const statusClass = (s: string) => (s === 'Lunas' ? 'ok' : s === 'Batal' ? 'off' : s === 'Ditolak RP' ? 'bad' : 'wait');
function cancel(row: Row) {
    confirmation.visit('post', `/receive-invoice/${row.id}/batal`, {}, { title: `Batalkan ${row.no_invoice}?`, text: 'Jurnal invoice yang belum diposting ikut dihapus.', confirmLabel: 'Ya, batalkan', danger: true }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Receive Invoice" /><AppLayout title="Receive Invoice" full-width>
        <PageHead title="Receive Invoice" />
        <p v-if="failure" class="notice" role="alert">{{ failure }}</p>
        <div class="batch-card">
            <div class="pi-tabs" role="group" aria-label="Jenis invoice">
                <button v-for="(label, key) in groups" :key="key" type="button" :aria-pressed="group === key" :class="{ on: group === key }" @click="group = String(key)">{{ label }}</button>
            </div>
            <form class="pi-bar" @submit.prevent="applied = draft">
                <label><span>Supplier</span><select v-model="draft"><option value="">- Pilih Supplier -</option><option v-for="s in suppliers" :key="s.id" :value="String(s.id)">{{ s.nama }}</option></select></label>
                <button type="submit" class="primary">Cari</button>
                <span class="pi-grow" />
                <input v-model="keyword" type="search" maxlength="100" placeholder="Cari no PO, no invoice, supplier…" aria-label="Cari invoice" />
            </form>
            <ServerTable url="/receive-invoice/data" label="Receive invoice" :keyword="keyword" :filters="filters" :columns="columns" refresh-on-visit>
                <template #cell-0="{ number }">{{ number }}</template>
                <template #cell-1="{ row }"><b>{{ row.no_po }}</b><small class="pi-sub">{{ row.persen }}% · Rp {{ money(row.nilai) }}</small></template>
                <template #cell-2="{ row }">{{ row.no_invoice || '—' }}</template>
                <template #cell-3="{ row }">{{ row.no_invoice_supplier || '—' }}</template>
                <template #cell-4="{ row }">{{ row.no_payment || '—' }}</template>
                <template #cell-5="{ row }">{{ row.supplier }}</template>
                <template #cell-6="{ row }">{{ dmy(row.tanggal_po) }}</template>
                <template #cell-7="{ row }">{{ row.keterangan || '—' }}</template>
                <template #cell-8="{ row }"><span class="pi-st" :class="statusClass(row.status)">{{ row.status }}</span><small v-if="row.alasan" class="pi-sub">{{ row.alasan }}</small></template>
                <template #cell-9="{ row }"><div class="pi-actions">
                    <Link v-if="canAdd && row.dapat_ditagih" class="pi-ic accent" :href="appUrl(`/receive-invoice/create?po=${row.id_po}&top=${row.id_top}`)" :aria-label="`Terima invoice ${row.no_po}`">Terima Invoice</Link>
                    <Link v-if="row.id" class="pi-ic" :href="appUrl(`/receive-invoice/${row.id}`)" :aria-label="`View ${row.no_invoice}`">View</Link>
                    <button v-if="canCancel && row.dapat_dibatalkan" type="button" class="pi-ic danger" :disabled="confirming" :aria-label="`Batal ${row.no_invoice}`" @click="cancel(row as unknown as Row)">Batal</button>
                </div></template>
            </ServerTable>
        </div>
    </AppLayout>
</template>

<style scoped>
.pi-tabs { display: flex; flex-wrap: wrap; gap: 4px; padding: 10px 16px 0; border-bottom: 1px solid var(--line); }
.pi-tabs button { margin: 0; min-height: 0; padding: 9px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; background: transparent; color: var(--ink-70); font-weight: 600; cursor: pointer; }
.pi-tabs button.on { background: #fff; border-color: var(--line); color: var(--navy); margin-bottom: -1px; }
.pi-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; padding: 14px 16px; border-bottom: 1px solid var(--line); }
.pi-bar label { display: grid; gap: 4px; font-size: 12px; font-weight: 700; } .pi-bar select, .pi-bar input { margin: 0; min-width: 240px; } .pi-bar button { margin: 0; } .pi-grow { flex: 1; }
.pi-sub { display: block; margin-top: 2px; font-size: 11px; color: var(--ink-70); }
.pi-st { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 12px; white-space: nowrap; background: #fff3cd; color: #7a5b00; }
.pi-st.ok { background: #dff3e4; color: #1b5e20; } .pi-st.bad { background: #fbe3e6; color: #9C2636; } .pi-st.off { background: #e8ebf1; color: var(--ink-70); }
.pi-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.pi-ic { display: inline-grid; place-items: center; min-height: 30px; margin: 0; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; }
.pi-ic:hover, .pi-ic:focus-visible { background: var(--navy-50); border-color: var(--navy); } .pi-ic.accent { background: var(--navy); color: #fff; border-color: var(--navy); } .pi-ic.danger { color: #9C2636; }
</style>
