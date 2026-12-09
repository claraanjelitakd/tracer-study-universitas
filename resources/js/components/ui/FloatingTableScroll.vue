<script setup>
/**
 * Komponen global pengguliran horizontal melayang (Floating Table Scroll).
 *
 * Otomatis mendeteksi kontainer tabel `.overflow-x-auto` yang sedang terlihat
 * di viewport dan memiliki overflow horizontal, lalu menyediakan kontrol
 * geser kiri/kanan beserta slider posisi tanpa harus menggulir ke bawah tabel.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

// Referensi elemen kontainer tabel yang sedang aktif di viewport.
const activeContainer = ref(null);
// Status visibilitas bar melayang dan posisi gulir horizontal saat ini.
const isVisible = ref(false);
// State untuk menyimpan posisi gulir horizontal tabel saat ini.
const scrollLeft = ref(0);
// State untuk menyimpan batas maksimum jarak gulir horizontal tabel.
const maxScroll = ref(0);

let rafId = null;
let mutationObserver = null;
let resizeObserver = null;

/**
 * Memilih kontainer `.overflow-x-auto` yang sedang berada di area pandang layar
 * dan memiliki konten lebih lebar dari area tampilnya.
 */
const findVisibleOverflowContainer = () => {
    const candidates = document.querySelectorAll('.overflow-x-auto');
    const viewportHeight = window.innerHeight;
    let bestElement = null;
    let bestVisibleHeight = 0;

    candidates.forEach((el) => {
        if (el.scrollWidth <= el.clientWidth + 12) {
            return;
        }

        const rect = el.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) {
            return;
        }

        // Hitung tinggi area tabel yang sedang terlihat di layar.
        const visibleTop = Math.max(rect.top, 0);
        const visibleBottom = Math.min(rect.bottom, viewportHeight);
        const visibleHeight = visibleBottom - visibleTop;

        // Tampilkan kontrol melayang jika tabel terlihat cukup besar dan scrollbar bawahnya belum di ujung atas layar.
        if (visibleHeight > 100 && visibleHeight > bestVisibleHeight) {
            bestVisibleHeight = visibleHeight;
            bestElement = el;
        }
    });

    return bestElement;
};

/**
 * Menyinkronkan state posisi scroll dengan elemen kontainer aktif.
 */
const syncScrollState = () => {
    const target = findVisibleOverflowContainer();

    if (activeContainer.value && activeContainer.value !== target) {
        activeContainer.value.removeEventListener('scroll', handleContainerScroll);
    }

    activeContainer.value = target;

    if (!target) {
        isVisible.value = false;
        scrollLeft.value = 0;
        maxScroll.value = 0;
        return;
    }

    target.addEventListener('scroll', handleContainerScroll, { passive: true });
    scrollLeft.value = Math.round(target.scrollLeft);
    maxScroll.value = Math.max(0, Math.round(target.scrollWidth - target.clientWidth));
    isVisible.value = maxScroll.value > 12;
};

/**
 * Memperbarui posisi slider saat pengguna menggulir tabel secara manual.
 */
const handleContainerScroll = () => {
    if (!activeContainer.value) {
        return;
    }
    scrollLeft.value = Math.round(activeContainer.value.scrollLeft);
    maxScroll.value = Math.max(0, Math.round(activeContainer.value.scrollWidth - activeContainer.value.clientWidth));
};

/**
 * Menjadwalkan evaluasi ulang container agar hemat performa saat scroll/resize.
 */
const scheduleSync = () => {
    if (rafId !== null) {
        return;
    }
    rafId = window.requestAnimationFrame(() => {
        rafId = null;
        syncScrollState();
    });
};

/**
 * Menggeser tabel ke kiri atau kanan secara halus.
 */
const scrollByStep = (direction) => {
    if (!activeContainer.value) {
        return;
    }
    const step = Math.max(260, Math.round(activeContainer.value.clientWidth * 0.55));
    activeContainer.value.scrollBy({
        left: direction * step,
        behavior: 'smooth',
    });
};

/**
 * Menggeser tabel langsung ke posisi sesuai tarikan slider.
 */
const handleRangeInput = (event) => {
    if (!activeContainer.value) {
        return;
    }
    const nextLeft = Number(event.target.value || 0);
    activeContainer.value.scrollLeft = nextLeft;
    scrollLeft.value = nextLeft;
};

onMounted(() => {
    syncScrollState();
    window.addEventListener('scroll', scheduleSync, { passive: true });
    window.addEventListener('resize', scheduleSync, { passive: true });

    mutationObserver = new MutationObserver(scheduleSync);
    mutationObserver.observe(document.body, {
        childList: true,
        subtree: true,
    });

    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(scheduleSync);
        resizeObserver.observe(document.body);
    }
});

onBeforeUnmount(() => {
    if (activeContainer.value) {
        activeContainer.value.removeEventListener('scroll', handleContainerScroll);
    }
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
    }
    window.removeEventListener('scroll', scheduleSync);
    window.removeEventListener('resize', scheduleSync);
    mutationObserver?.disconnect();
    resizeObserver?.disconnect();
});
</script>

<template>
    <!-- Bar pengguliran horizontal melayang di bagian bawah layar saat tabel lebar aktif di viewport -->
    <transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-4 opacity-0"
        enter-to-class="translate-y-0 opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="translate-y-0 opacity-100"
        leave-to-class="translate-y-4 opacity-0"
    >
        <div
            v-if="isVisible"
            class="fixed bottom-5 left-1/2 -translate-x-1/2 z-40 pointer-events-none"
        >
            <div class="pointer-events-auto flex items-center gap-2 rounded-full border border-slate-300/90 bg-white/95 backdrop-blur-xs px-3 py-1.5 shadow-lg ring-1 ring-slate-900/5">
                <button
                    type="button"
                    @click="scrollByStep(-1)"
                    :disabled="scrollLeft <= 2"
                    class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 hover:text-[#0D542B] transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    title="Geser tabel ke kiri"
                >
                    &lsaquo; Kiri
                </button>

                <input
                    type="range"
                    min="0"
                    :max="maxScroll"
                    :value="scrollLeft"
                    @input="handleRangeInput"
                    aria-label="Posisi gulir horizontal tabel"
                    class="h-1.5 w-28 sm:w-44 cursor-pointer accent-[#0D542B]"
                />

                <button
                    type="button"
                    @click="scrollByStep(1)"
                    :disabled="scrollLeft >= maxScroll - 2"
                    class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 hover:text-[#0D542B] transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    title="Geser tabel ke kanan"
                >
                    Kanan &rsaquo;
                </button>
            </div>
        </div>
    </transition>
</template>
