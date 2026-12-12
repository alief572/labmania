<script setup lang="ts">
// Modal detail jurnal (RE jurnal_all workspace): metadata, baris jurnal, GRAND TOTAL, pesan balance, dan tombol Posting bila boleh.
import { appUrl } from '../composables/appUrl';
import { useConfirmedMutation } from '../composables/confirmedMutation';
import { dmy } from '../composables/dateDmy';
import ConfirmDialog from './ConfirmDialog.vue';
import { onMounted, ref } from 'vue';
import { idr, type Detail } from '../types/jurnalAll';

const props = defineProps<{ base: string; target: { no: string; jenis: string }; canPost?: boolean }>();
const emit = defineEmits<{ close: []; posted: [] }>();
const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;
const detail = ref<Detail | null>(null);
const loading = ref(true);
const error = ref('');

onMounted(async () => {
    try {
        const res = await fetch(appUrl(`${props.base}/detail?${new URLSearchParams({ no: props.target.no, jenis: props.target.jenis })}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status === 403 ? 'Anda tidak memiliki akses untuk melihat detail ini.' : res.status === 404 ? 'Jurnal tidak ditemukan. Muat ulang halaman.' : 'Detail tidak dapat dimuat. Muat ulang halaman lalu coba lagi.');
        detail.value = await res.json();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Koneksi terputus. Coba lagi.'; } finally { loading.value = false; }
});
function post() {
    if (!detail.value) return;
    confirmation.visit('post', '/jurnal-all/post', { no: detail.value.no_transaksi, jenis: detail.value.jenis_transaksi },
        { title: 'Posting jurnal ke accounting?', text: `Jurnal ${detail.value.no_transaksi} akan ditulis ke accounting dan tidak dapat diubah lagi.`, confirmLabel: 'Ya, posting' }, { onSuccess: () => emit('posted') });
}
</script>

<template>
    <ConfirmDialog title="Detail Jurnal" size="xwide" info @cancel="emit('close')">
        <p v-if="loading" class="notice" role="status">Memuat detail…</p>
        <p v-else-if="error" class="notice" role="alert">{{ error }}</p>
        <template v-else-if="detail">
            <dl class="jd-dl">
                <div><dt>No. Transaksi</dt><dd>{{ detail.no_transaksi }}</dd></div><div><dt>Jenis</dt><dd>{{ detail.jenis_label }}<template v-if="detail.tipe"> ({{ detail.tipe }})</template></dd></div>
                <div><dt>Tgl Jurnal</dt><dd>{{ dmy(detail.tanggal) }}</dd></div><div><dt>Status</dt><dd><span class="jd-st" :class="{ ok: detail.posted }">{{ detail.status }}</span></dd></div>
                <template v-if="detail.posted">
                    <div><dt>No. Jurnal Accounting</dt><dd>{{ detail.no_accounting }}</dd></div><div><dt>Tgl Posting</dt><dd>{{ dmy(detail.tgl_posting) }}</dd></div><div><dt>Diposting Oleh</dt><dd>{{ detail.posted_by || '—' }}</dd></div>
                </template>
            </dl>
            <div class="table-wrap"><table class="jd-tbl" aria-label="Baris jurnal">
                <thead><tr><th>Tanggal</th><th>No. COA</th><th>Nama COA</th><th>Keterangan</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
                <tbody>
                    <tr v-for="(b, i) in detail.baris" :key="i"><td>{{ dmy(b.tanggal) }}</td><td>{{ b.coa }}</td><td>{{ b.nama || '—' }}</td><td>{{ b.keterangan || '—' }}</td><td class="r">{{ idr(b.debit) }}</td><td class="r">{{ idr(b.kredit) }}</td></tr>
                </tbody>
                <tfoot><tr><th colspan="4">GRAND TOTAL</th><th class="r">{{ idr(detail.total_debit) }}</th><th class="r">{{ idr(detail.total_kredit) }}</th></tr></tfoot>
            </table></div>
            <p v-if="detail.balance" class="jd-msg ok" role="status">Jurnal balance.</p>
            <p v-else class="jd-msg bad" role="alert">Jurnal tidak balance (debit ≠ kredit) atau nominal tidak valid.<template v-if="!detail.posted"> Posting tidak tersedia.</template></p>
            <ul v-if="!detail.posted && detail.alasan.length" class="jd-why" role="alert"><li v-for="a in detail.alasan" :key="a">{{ a }}</li></ul>
        </template>
        <template #footer>
            <div class="form-actions dialog-foot">
                <button type="button" @click="emit('close')">Tutup</button>
                <button v-if="canPost && detail?.dapat_diposting" type="button" class="primary" :disabled="confirming" @click="post">{{ confirming ? 'Memproses…' : 'Posting' }}</button>
            </div>
        </template>
    </ConfirmDialog>
</template>

<style scoped>
.jd-dl { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0; margin: 0 0 16px; padding: 4px 0; background: var(--navy-50); border: 1px solid var(--line); border-radius: 8px; }
.jd-dl > div { display: flex; flex-direction: column; justify-content: center; gap: 4px; min-width: 0; padding: 10px 16px; border: 0; border-left: 1px solid var(--line); background: transparent; }
.jd-dl > div:nth-child(4n + 1) { border-left: 0; }
.jd-dl > div:nth-child(n + 5) { border-top: 1px solid var(--line); }
.jd-dl dt { margin: 0; padding: 0; border: 0; font-size: 11px; font-weight: 600; letter-spacing: .04em; color: var(--ink-70); text-transform: uppercase; }
.jd-dl dd { margin: 0; padding: 0; border: 0; min-height: 22px; font-size: 14px; font-weight: 600; word-break: break-word; display: flex; align-items: center; }
@media (max-width: 900px) { .jd-dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } .jd-dl > div:nth-child(n) { border-left: 0; border-top: 0; } .jd-dl > div:nth-child(even) { border-left: 1px solid var(--line); } .jd-dl > div:nth-child(n + 3) { border-top: 1px solid var(--line); } }
.jd-st { display: inline-block; padding: 2px 10px; border-radius: 10px; background: #fff3cd; color: #7a5b00; font-size: 12px; } .jd-st.ok { background: #dff3e4; color: #1b5e20; }
.jd-tbl { width: 100%; border-collapse: collapse; font-size: 13px; }
.jd-tbl th, .jd-tbl td { padding: 7px 9px; border: 1px solid var(--line); text-align: left; } .jd-tbl thead th { background: var(--navy); color: #fff; } .jd-tbl tfoot th { background: var(--navy-50); }
.jd-tbl .r { text-align: right; white-space: nowrap; }
.jd-msg { margin: 10px 0 0; font-weight: 600; } .jd-msg.ok { color: #1b5e20; } .jd-msg.bad { color: #9C2636; }
.jd-why { margin: 8px 0 0; padding-left: 18px; color: #9C2636; font-size: 13px; }
</style>
