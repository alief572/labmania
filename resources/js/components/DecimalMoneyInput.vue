<script setup lang="ts">
import { ref, watch } from 'vue';
// Input nominal dengan pemisah ribuan otomatis dan desimal (format Indonesia: titik ribuan, koma desimal). Nilai yang dikirim ke form memakai titik desimal ("3500.5"),
// sama dengan yang diterima server. Untuk nominal bulat tanpa desimal pakai MoneyInput.
const props = withDefaults(defineProps<{ modelValue: string | number | null | undefined; maxDigits?: number; decimals?: number }>(), { maxDigits: 13, decimals: 2 });
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const group = (digits: string) => digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
function toText(value: string | number | null | undefined): string {
    const [int, dec] = String(value ?? '').replace(/,/g, '').split('.');
    if (!int && !dec) return '';
    return group((int || '0').replace(/^0+(?=\d)/, '')) + (dec ? `,${dec}` : '');
}
const text = ref(toText(props.modelValue));
// Koma di akhir ("15.000,") dikirim tanpa titik desimal agar lolos validasi server.
const toValue = (t: string) => t.replace(/\./g, '').replace(',', '.').replace(/\.$/, '');
// Perubahan dari luar (reset, muat ulang) menimpa teks; ketikan sendiri yang berakhir "," atau ",0" tidak ditimpa.
watch(() => props.modelValue, v => { if (Number(toValue(text.value) || 0) !== Number(String(v ?? '').replace(/,/g, '') || 0)) text.value = toText(v); });

function clean(raw: string): string {
    let [int, ...rest] = raw.replace(/[^\d,]/g, '').split(',');
    int = int.replace(/^0+(?=\d)/, '').slice(0, props.maxDigits);
    const hasComma = rest.length > 0 && props.decimals > 0;
    return group(int) + (hasComma ? `,${rest.join('').slice(0, props.decimals)}` : '');
}
function input(event: Event) {
    if ((event as InputEvent).isComposing) return;
    const el = event.target as HTMLInputElement;
    const position = el.selectionStart ?? el.value.length;
    const significant = el.value.slice(0, position).replace(/[^\d,]/g, '').length;
    text.value = clean(el.value);
    el.value = text.value;
    let caret = 0, count = 0;
    while (caret < el.value.length && count < significant) {
        if (/[\d,]/.test(el.value[caret])) count++;
        caret++;
    }
    el.setSelectionRange(caret, caret);
    emit('update:modelValue', toValue(text.value));
}
// Titik pada keyboard numerik dianggap koma desimal bila belum ada koma.
function keydown(event: KeyboardEvent) {
    const el = event.target as HTMLInputElement;
    if (event.key === '.' && props.decimals > 0 && !el.value.includes(',')) {
        event.preventDefault();
        el.setRangeText(',', el.selectionStart ?? el.value.length, el.selectionEnd ?? el.value.length, 'end');
        input(event);
    }
}
</script>

<template>
    <input type="text" inputmode="decimal" class="money-input" :value="text" @input="input" @keydown="keydown" @compositionend="input" />
</template>

<style scoped>
.money-input { text-align: right; font-variant-numeric: tabular-nums; }
</style>
