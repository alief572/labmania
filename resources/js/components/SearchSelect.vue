<script setup lang="ts">
// Dropdown dengan kolom cari per huruf untuk daftar yang sudah ada di klien (QTN-FR-05 [CCQ]): cocok di bagian mana pun label, tanpa beda huruf besar/kecil.
import { computed, ref, useId, watch } from 'vue';
const props = defineProps<{ modelValue: string | null; options: { value: string; label: string }[]; id?: string; placeholder?: string; disabled?: boolean; required?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; change: [value: string] }>();
const open = ref(false);
const query = ref('');
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);
const list = `${useId()}-list`;
const label = computed(() => props.options.find((o) => o.value === props.modelValue)?.label ?? '');
const found = computed(() => { const q = query.value.trim().toLowerCase(); return q ? props.options.filter((o) => o.label.toLowerCase().includes(q)) : props.options; });
watch(query, () => { active.value = 0; });
function show() { if (props.disabled || open.value) return; query.value = ''; active.value = Math.max(0, props.options.findIndex((o) => o.value === props.modelValue)); open.value = true; }
function choose(value: string) { open.value = false; if (value !== props.modelValue) { emit('update:modelValue', value); emit('change', value); } }
function keys(event: KeyboardEvent) {
    if (event.key === 'Escape') { if (open.value) { event.preventDefault(); event.stopPropagation(); open.value = false; } return; }
    if (event.key === 'Enter') { if (open.value) { event.preventDefault(); const o = found.value[active.value]; if (o) choose(o.value); } return; }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    event.preventDefault();
    if (!open.value) { show(); return; }
    active.value = Math.min(found.value.length - 1, Math.max(0, active.value + (event.key === 'ArrowDown' ? 1 : -1)));
    document.getElementById(`${list}-${active.value}`)?.scrollIntoView({ block: 'nearest' });
}
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="search-select">
        <input :id="id" ref="input" class="input" type="text" role="combobox" autocomplete="off" :aria-expanded="open" :aria-controls="list" :aria-activedescendant="open && found.length ? `${list}-${active}` : undefined"
            :placeholder="placeholder" :disabled="disabled" :required="required && !modelValue" :value="open ? query : label"
            @focus="show" @click="show" @input="open = true; query = ($event.target as HTMLInputElement).value" @blur="open = false" @keydown="keys" />
        <ul v-if="open" :id="list" class="search-list" role="listbox">
            <li v-if="!found.length" class="search-msg">Tidak ada yang cocok.</li>
            <li v-for="(o, i) in found" :id="`${list}-${i}`" :key="o.value" role="option" :aria-selected="o.value === modelValue" :class="{ aktif: i === active }" @mousedown.prevent="choose(o.value)">{{ o.label }}</li>
        </ul>
    </div>
</template>

<style scoped>
.search-select { position: relative; flex: 1; min-width: 0; }
.search-select input { width: 100%; margin: 0; }
.search-list { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin: 2px 0 0; padding: 4px 0; list-style: none; max-height: 260px; overflow: auto; background: #fff; border: 1px solid var(--line); border-radius: 8px; box-shadow: var(--shadow); }
.search-list li { padding: 9px 12px; cursor: pointer; }
.search-list li:hover, .search-list li.aktif { background: var(--navy-50); }
.search-list li[aria-selected=true] { font-weight: 700; }
.search-msg { color: var(--ink-70); cursor: default !important; }
</style>
