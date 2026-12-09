<script setup lang="ts">
import { appUrl } from '../../../composables/appUrl';
import { useConfirmedMutation } from '../../../composables/confirmedMutation';
import FileLink from '../../../components/FileLink.vue';
import FormField from '../../../components/FormField.vue';
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import PageHead from '../../../components/PageHead.vue';

const confirmation = useConfirmedMutation();
const { pending: confirming } = confirmation;

type Detail = { id_barang: number; id_stock: string | null; stock_name: string | null; spec: string | null; satuan: string | null; price_ref_before: string; price_ref_high_before: string;
    price_ref_new: string; price_ref_high_new: string; expired: number; price_ref_use_after: string };
const props = defineProps<{
    mode: 'view' | 'approval'; own?: boolean;
    header: { id: number; no_doc: string; nm_category: string | null; tanggal_doc: string; note: string | null; status: '0' | '1' | '2'; pembuat: string | null; rejected_reason: string | null };
    details: Detail[]; files: { id: number; file_name: string; file_type: string | null; file_size: number | null }[];
    statusLabel: Record<string, string>; can: { manage: boolean; approve: boolean };
}>();
const back = props.mode === 'approval' ? '/approval/price-sup' : '/master/price-sup';
const title = props.mode === 'approval' ? `Approval ${props.header.no_doc}` : `Pengajuan ${props.header.no_doc}`;
const badge = { '0': 'st-menunggu', '1': 'st-disetujui', '2': 'st-ditolak' }[props.header.status];
const rupiah = (v: string) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const expiredLabel = (n: number) => (n === 6 ? 'Semester' : n === 12 ? 'Tahunan' : `${n} Bulan`);
const size = (b: number | null) => (!b ? '-' : b >= 1048576 ? `${(b / 1048576).toFixed(2)} MB` : `${(b / 1024).toFixed(2)} KB`);

const reason = ref('');
const reasonError = ref('');
const decide = (action: 'approve' | 'reject') => {
    reasonError.value = action === 'reject' && !reason.value.trim() ? 'Harap masukkan alasan penolakan.' : '';
    if (reasonError.value) return;
    return confirmation.visit('post', `/approval/price-sup/${props.header.id}`, { action, reason: reason.value }, action === 'approve'
        ? { title: `Setujui ${props.header.no_doc}?`, text: 'Harga baru akan menggantikan harga referensi barang di Stock Master.', confirmLabel: 'Ya, setujui' }
        : { title: `Tolak ${props.header.no_doc}?`, text: reason.value, confirmLabel: 'Ya, tolak', danger: true });
};
</script>

<template>
    <Head :title="title" />
    <AppLayout :title="title" full-width>
        <PageHead :title="title">
            <Link class="button" :href="appUrl(back)">Kembali ke Daftar</Link>
            <Link v-if="mode === 'view' && can.manage && header.status !== '1'" class="button primary" :href="appUrl(`/master/price-sup/${header.id}/edit`)">Edit</Link>
        </PageHead>
        <section class="panel ps-head">
            <dl>
                <dt>No. Dokumen</dt><dd class="code">{{ header.no_doc }}</dd>
                <dt>Kategori</dt><dd>{{ header.nm_category ? header.nm_category.toUpperCase() : '-' }}</dd>
                <dt>Tanggal</dt><dd>{{ header.tanggal_doc }}</dd>
                <dt>Dibuat Oleh</dt><dd>{{ header.pembuat || '-' }}</dd>
                <dt>Status</dt><dd><span :class="['badge', badge]">{{ statusLabel[header.status] }}</span></dd>
                <dt>Catatan</dt><dd class="ps-note">{{ header.note || '-' }}</dd>
                <template v-if="header.rejected_reason"><dt>Alasan Reject</dt><dd class="ps-note">{{ header.rejected_reason }}</dd></template>
            </dl>
            <h3>File Evidence</h3>
            <p v-if="!files.length" class="muted">Tidak ada lampiran file.</p>
            <ul v-else class="ps-evidence">
                <li v-for="f in files" :key="f.id"><FileLink :href="`/documents/price_sup/${f.id}`" :name="f.file_name" /> <small>{{ (f.file_type || 'file').toUpperCase() }} · {{ size(f.file_size) }}</small></li>
            </ul>
        </section>

        <section class="panel">
            <h2>Rincian Barang</h2>
            <p v-if="!details.length" class="notice">Dokumen ini tidak punya rincian barang.</p>
            <div v-else class="table-wrap">
                <table>
                    <thead><tr><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th class="money">Lower Sebelum</th><th class="money">Higher Sebelum</th>
                        <th class="money">Lower Baru</th><th class="money">Higher Baru</th><th>Expired</th><th v-if="header.status === '1'" class="money">Harga Pakai</th></tr></thead>
                    <tbody>
                        <tr v-for="d in details" :key="d.id_barang">
                            <td class="code">{{ (d.id_stock || '-').toUpperCase() }}</td>
                            <td><strong>{{ (d.stock_name || 'Barang tidak ditemukan').toUpperCase() }}</strong><small v-if="d.spec" class="ps-spec">{{ d.spec }}</small></td>
                            <td>{{ d.satuan ? d.satuan.toUpperCase() : '-' }}</td>
                            <td class="money">{{ rupiah(d.price_ref_before) }}</td>
                            <td class="money">{{ rupiah(d.price_ref_high_before) }}</td>
                            <td class="money"><strong>Rp {{ rupiah(d.price_ref_new) }}</strong></td>
                            <td class="money"><strong>Rp {{ rupiah(d.price_ref_high_new) }}</strong></td>
                            <td>{{ expiredLabel(d.expired) }}</td>
                            <td v-if="header.status === '1'" class="money">{{ rupiah(d.price_ref_use_after) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="mode === 'approval' && header.status === '0'" class="panel">
            <h2>Keputusan Approval</h2>
            <p v-if="own" class="notice">Anda adalah pengaju dokumen ini, jadi tidak dapat memproses approval-nya.</p>
            <template v-else-if="can.approve">
                <p class="muted">Approve: harga baru menggantikan harga referensi barang, dan harga pakai mengikuti harga Higher baru.</p>
                <FormField id="ps-reason" label="Alasan Reject" hint="Wajib diisi bila menolak" :error="reasonError" v-slot="{ describedBy, invalid }">
                    <textarea id="ps-reason" v-model="reason" rows="3" maxlength="1000" :aria-invalid="invalid" :aria-describedby="describedBy" />
                </FormField>
                <div class="ps-actions">
                    <button type="button" class="danger" :disabled="confirming" @click="decide('reject')">Reject</button>
                    <button type="button" class="primary" :disabled="confirming" @click="decide('approve')">Approve</button>
                </div>
            </template>
            <p v-else class="muted">Anda tidak punya hak approve.</p>
        </section>
    </AppLayout>
</template>

<style scoped>
.ps-head { margin-top: 0; }
.ps-head dl { margin-top: 0; }
.ps-head h3 { margin: 16px 0 8px; font-size: 15px; }
.ps-note { white-space: pre-line; }
.ps-evidence { list-style: none; margin: 0; padding: 0; }
.ps-evidence li { padding: 4px 0; }
.ps-evidence small, .ps-spec { color: var(--ink-50); }
.ps-spec { display: block; }
.ps-actions { display: flex; justify-content: flex-end; gap: 12px; margin-top: 12px; }
</style>
