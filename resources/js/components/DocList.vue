<script setup lang="ts">
import { appUrl } from '../composables/appUrl';
import { computed, ref } from 'vue';
// Daftar dokumen satu PR: satu berkas per baris, nama dipotong dengan elipsis (nama lengkap di tooltip), tautan unduh privat lewat /documents.
// Bila lebih dari `max`, sisanya dilipat di balik tombol "lainnya" supaya baris tabel tetap ringkas.
const props = withDefaults(defineProps<{ documents: { name: string; href: string }[]; max?: number }>(), { max: 3 });
const open = ref(false);
const shown = computed(() => (open.value ? props.documents : props.documents.slice(0, props.max)));
const hidden = computed(() => Math.max(0, props.documents.length - props.max));
</script>

<template>
    <span v-if="!documents.length" class="dl-empty">—</span>
    <div v-else class="dl">
        <ul class="dl-list">
            <li v-for="d in shown" :key="d.href">
                <a :href="appUrl(d.href)" class="dl-item" :title="`Unduh ${d.name}`">
                    <svg class="dl-ic" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" /><path d="M14 3v5h5" /></svg>
                    <span class="dl-name">{{ d.name }}</span>
                    <svg class="dl-dl" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14" /></svg>
                </a>
            </li>
        </ul>
        <button v-if="hidden" type="button" class="dl-more" :aria-expanded="open" @click="open = !open">{{ open ? 'Ringkas' : `+${hidden} dokumen lainnya` }}</button>
    </div>
</template>

<style scoped>
.dl-empty { color: var(--ink-70); }
.dl { display: grid; gap: 4px; justify-items: start; min-width: 0; max-width: 100%; }
.dl-list { display: grid; gap: 4px; margin: 0; padding: 0; list-style: none; max-width: 100%; }
.dl-item { box-sizing: border-box; display: inline-flex; align-items: center; gap: 6px; max-width: 260px; padding: 3px 8px; border: 1px solid var(--line); border-radius: 6px; background: #fff; color: var(--navy); font-size: 12px; text-decoration: none; }
.dl-item:hover, .dl-item:focus-visible { background: var(--navy-50); border-color: var(--navy); }
.dl-ic, .dl-dl { flex: none; opacity: .75; }
.dl-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dl-more { box-sizing: border-box; min-height: 28px; margin: 0; padding: 2px 8px; border: 0; border-radius: 6px; background: transparent; color: var(--navy); font-size: 12px; font-weight: 600; text-decoration: underline; cursor: pointer; }
.dl-more:hover, .dl-more:focus-visible { background: var(--navy-50); }
</style>
