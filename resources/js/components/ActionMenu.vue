<script lang="ts">
let nextMenuId = 0;
</script>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
// DataTables renders cells as independent Vue roots, where useId() starts over.
const id = `action-menu-${++nextMenuId}`;
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const expanded = ref(false);
function position(event: Event) {
    expanded.value = (event as ToggleEvent).newState === 'open';
    if (!expanded.value || !trigger.value || !panel.value) return;
    const rect = trigger.value.getBoundingClientRect();
    panel.value.style.left = `${Math.max(8, Math.min(rect.right - panel.value.offsetWidth, window.innerWidth - panel.value.offsetWidth - 8))}px`;
    panel.value.style.top = `${Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - panel.value.offsetHeight - 8))}px`;
}
function close() { panel.value?.hidePopover(); }
function chosen(event: MouseEvent) {
    if ((event.target as HTMLElement).closest('button, a')) close();
}
function scrolled(event: Event) { if (event.target !== panel.value) close(); }
onMounted(() => { window.addEventListener('resize', close); window.addEventListener('scroll', scrolled, true); });
onBeforeUnmount(() => { window.removeEventListener('resize', close); window.removeEventListener('scroll', scrolled, true); });
</script>

<template>
    <button data-tour="row-action" ref="trigger" type="button" class="gear" :class="{ open: expanded }" :popovertarget="id" :aria-expanded="expanded" aria-label="Buka aksi baris" title="Aksi">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
    </button>
    <div :id="id" ref="panel" popover="auto" class="action-popover" @toggle="position" @click="chosen"><slot /></div>
</template>
