<script setup lang="ts">
// Input angka format Indonesia (ribuan titik, desimal koma). Nilai model selalu bentuk kanonik bertitik desimal, mis. "1500.5".
import { ref, watch } from 'vue';

const props = withDefaults(defineProps<{ modelValue: string | number; decimals?: number }>(), { decimals: 2 });
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const format = (v: string | number) => {
    const s = String(v ?? '');
    if (s === '') return '';
    const [a, b] = s.split('.');
    return a.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (b !== undefined ? `,${b}` : '');
};
const parse = (text: string) => {
    const [a, ...rest] = text.replace(/\./g, '').replace(/[^\d,]/g, '').split(',');
    const int = a.replace(/^0+(?=\d)/, '');
    // Bilangan bulat: koma dan sesudahnya dibuang, bukan disimpan sebagai "1.".
    return rest.length && props.decimals > 0 ? `${int || '0'}.${rest.join('').slice(0, props.decimals)}` : int;
};
const text = ref(format(props.modelValue));
watch(() => props.modelValue, v => { if (parse(text.value) !== String(v ?? '')) text.value = format(v); });

function input(event: Event) {
    const el = event.target as HTMLInputElement;
    const before = el.value.slice(0, el.selectionStart ?? el.value.length).replace(/[^\d,]/g, '').length;
    const value = parse(el.value);
    const shown = format(value);
    text.value = shown;
    el.value = shown;
    let pos = 0;
    for (let seen = 0; pos < shown.length && seen < before; pos++) if (/[\d,]/.test(shown[pos])) seen++;
    el.setSelectionRange(pos, pos);
    emit('update:modelValue', value);
}
</script>

<template>
    <input :value="text" inputmode="decimal" autocomplete="off" @input="input" />
</template>
