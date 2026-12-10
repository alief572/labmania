<script setup lang="ts">
import { appUrl } from '../composables/appUrl';
import { onBeforeUnmount, ref } from 'vue';
// Pemilih satu COA: menampilkan semua COA GL level 5 dan menyaringnya lewat server saat mengetik. v-model = nomor COA; label dikirim lewat v-model:label agar tampil "kode - nama".
// url: endpoint pencarian yang mengembalikan { data: [{ no, label }], error? }.
const props = defineProps<{ modelValue: string; label?: string; url: string; placeholder?: string; disabled?: boolean; ariaLabel?: string; required?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; 'update:label': [value: string] }>();
type Opt = { no: string; label: string };
const open = ref(false);
const query = ref('');
const options = ref<Opt[]>([]);
const error = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
let seq = 0;
onBeforeUnmount(() => { clearTimeout(timer); controller?.abort(); });

// Hanya respons permintaan terakhir yang dipakai: permintaan lama dibatalkan dan, bila sempat selesai, diabaikan lewat nomor urut
// (tanpa ini hasil pencarian "kas" bisa menimpa hasil "kas kecil" yang datang lebih dulu).
function search() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        controller?.abort();
        controller = new AbortController();
        const mine = ++seq;
        try {
            const res = await fetch(`${appUrl(props.url)}?q=${encodeURIComponent(query.value.trim())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
            const body = await res.json();
            if (mine !== seq) return;
            error.value = body.error ?? '';
            options.value = body.data ?? [];
        } catch (e) {
            if (mine === seq && (e as Error).name !== 'AbortError') error.value = 'COA tidak dapat dimuat. Coba lagi.';
        }
    }, 250);
}
function focus() { open.value = true; query.value = ''; search(); }
function choose(o: Opt) { emit('update:modelValue', o.no); emit('update:label', o.label); open.value = false; }
</script>

<template>
    <div class="coa-picker">
        <input type="text" autocomplete="off" role="combobox" :aria-expanded="open" :aria-label="ariaLabel" :required="required" :disabled="disabled" :placeholder="placeholder ?? 'Cari nomor atau nama COA…'"
            :value="open ? query : (label || modelValue)" @focus="focus" @input="query = ($event.target as HTMLInputElement).value; search()" @blur="open = false" @keydown.esc="open = false" />
        <ul v-if="open" class="coa-list" role="listbox">
            <li v-if="error" class="coa-msg">{{ error }}</li>
            <li v-else-if="!options.length" class="coa-msg">Tidak ada COA yang cocok.</li>
            <li v-for="o in options" :key="o.no" role="option" :aria-selected="o.no === modelValue" @mousedown.prevent="choose(o)">{{ o.label }}</li>
        </ul>
    </div>
</template>

<style scoped>
.coa-picker { position: relative; }
.coa-picker input { width: 100%; margin: 0; }
.coa-list { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin: 2px 0 0; padding: 4px 0; list-style: none; max-height: 240px; overflow: auto; background: #fff; border: 1px solid var(--line); border-radius: 8px; box-shadow: var(--shadow); }
.coa-list li { padding: 7px 12px; cursor: pointer; font-size: 13px; }
.coa-list li[role=option]:hover { background: var(--navy-50); }
.coa-list li[aria-selected=true] { font-weight: 700; }
.coa-msg { color: var(--ink-70); cursor: default !important; }
</style>
