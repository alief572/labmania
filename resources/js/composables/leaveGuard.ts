import { router } from '@inertiajs/vue3';
import { onBeforeUnmount } from 'vue';

/**
 * Peringatan "perubahan belum disimpan" (padanan PJ.guard Sendigs): menahan pindah halaman Inertia dan menutup tab bila isian berubah.
 * `dirty()` dipanggil setiap kali; panggil `release()` tepat sebelum menyimpan supaya kunjungan hasil simpan tidak ikut diblokir.
 */
export function useLeaveGuard(dirty: () => boolean) {
    let released = false;
    const text = 'Tinggalkan halaman ini? Isian yang belum disimpan akan hilang.';
    const stop = router.on('before', event => {
        if (released || !dirty()) return;
        if (!window.confirm(text)) event.preventDefault();
    });
    const unload = (e: BeforeUnloadEvent) => { if (!released && dirty()) { e.preventDefault(); e.returnValue = ''; } };
    window.addEventListener('beforeunload', unload);
    onBeforeUnmount(() => { stop(); window.removeEventListener('beforeunload', unload); });

    return { release: () => { released = true; }, arm: () => { released = false; } };
}
