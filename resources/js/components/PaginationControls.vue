<script setup>
/**
 * Kontrol pagination terpadu untuk tabel server-side Laravel dan tabel lokal.
 * Komponen ini menjaga label, format ringkasan, dan jumlah tombol halaman tetap
 * konsisten tanpa merender label HTML mentah dari paginator backend.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

// Kontrak payload paginator server dan state pagination lokal.
const props = defineProps({
    pagination: { type: Object, default: () => ({}) },
    currentPage: { type: Number, default: 1 },
    total: { type: Number, default: 0 },
    pageSize: { type: Number, default: 10 },
    summaryLabel: { type: String, default: 'data' },
    showSummary: { type: Boolean, default: true },
    // Memakai gaya tombol halaman grafik (kuning = aksi, hijau = halaman aktif).
    chartStyle: { type: Boolean, default: false },
});

// Event perubahan halaman untuk pagination lokal; pagination server memakai URL dari Laravel.
const emit = defineEmits(['update:currentPage']);

// Mendeteksi apakah payload berasal dari paginator Laravel.
const isServerPagination = computed(() => Array.isArray(props.pagination?.links));

// Menentukan halaman aktif dari paginator server atau state lokal.
const activePage = computed(() => Math.max(1, Number(isServerPagination.value ? props.pagination?.current_page : props.currentPage) || 1));

// Menentukan jumlah halaman dan total data dari sumber yang sedang dipakai.
const totalPages = computed(() => {
    if (isServerPagination.value) {
        return Math.max(1, Number(props.pagination?.last_page) || 1);
    }

    return Math.max(1, Math.ceil((Number(props.total) || 0) / Math.max(1, Number(props.pageSize) || 1)));
});

// Mengambil rentang data yang sedang terlihat untuk ringkasan pagination.
const range = computed(() => {
    if (isServerPagination.value) {
        return {
            from: Number(props.pagination?.from) || 0,
            to: Number(props.pagination?.to) || 0,
            total: Number(props.pagination?.total) || 0,
        };
    }

    const total = Number(props.total) || 0;
    const pageSize = Math.max(1, Number(props.pageSize) || 1);

    return {
        from: total > 0 ? ((activePage.value - 1) * pageSize) + 1 : 0,
        to: total > 0 ? Math.min(activePage.value * pageSize, total) : 0,
        total,
    };
});

// Menyusun nomor halaman ringkas agar paginator panjang tidak memenuhi layar.
const pageItems = computed(() => {
    const lastPage = totalPages.value;

    if (lastPage <= 7) {
        return Array.from({ length: lastPage }, (_, index) => index + 1);
    }

    const pages = new Set([1, lastPage, activePage.value - 1, activePage.value, activePage.value + 1]);

    if (activePage.value <= 3) {
        pages.add(2);
        pages.add(3);
        pages.add(4);
    }

    if (activePage.value >= lastPage - 2) {
        pages.add(lastPage - 1);
        pages.add(lastPage - 2);
        pages.add(lastPage - 3);
    }

    const orderedPages = [...pages].filter((page) => page >= 1 && page <= lastPage).sort((a, b) => a - b);
    const items = [];

    orderedPages.forEach((page, index) => {
        if (index > 0 && page - orderedPages[index - 1] > 1) {
            items.push(`ellipsis-${page}`);
        }

        items.push(page);
    });

    return items;
});

// Mengambil link numerik paginator server berdasarkan nomor halaman.
const serverPageLinks = computed(() => {
    const links = new Map();

    (props.pagination?.links || []).forEach((link) => {
        const page = Number.parseInt(String(link.label || '').replace(/[^0-9]/g, ''), 10);

        if (Number.isInteger(page) && page > 0) {
            links.set(page, link);
        }
    });

    return links;
});

// Mengambil link sebelumnya atau berikutnya tanpa mempertahankan label Inggris dari backend.
const directionalLink = (direction) => {
    const labelMatcher = direction === 'previous' ? /previous|sebelum/i : /next|berikut/i;
    const link = (props.pagination?.links || []).find((item) => labelMatcher.test(String(item.label || '')));

    if (link) {
        return link;
    }

    return {
        url: direction === 'previous' ? props.pagination?.prev_page_url : props.pagination?.next_page_url,
        active: false,
    };
};

// Memproses klik halaman lokal dengan batas aman agar tidak melewati halaman tersedia.
const goToLocalPage = (page) => {
    const nextPage = Math.min(Math.max(1, page), totalPages.value);

    if (nextPage !== activePage.value) {
        emit('update:currentPage', nextPage);
    }
};
</script>

<template>
    <nav
        v-if="totalPages > 1"
        class="flex flex-col gap-3 border-t border-slate-200 pt-3 text-xs text-slate-600 sm:flex-row sm:items-center sm:justify-end sm:gap-4"
        aria-label="Navigasi halaman tabel"
    >
        <span v-if="showSummary">
            Menampilkan <strong class="font-semibold text-slate-800">{{ range.from }}–{{ range.to }}</strong>
            dari <strong class="font-semibold text-slate-800">{{ range.total }}</strong> {{ summaryLabel }}
        </span>

        <div class="flex flex-wrap items-center gap-1.5">
            <template v-if="isServerPagination">
                <Link
                    v-if="directionalLink('previous').url"
                    :href="directionalLink('previous').url"
                    preserve-scroll
                    class="tombol tombol-sekunder tombol-kecil"
                >
                    Sebelumnya
                </Link>
                <span
                    v-else
                    class="tombol tombol-sekunder tombol-kecil" aria-disabled="true"
                >
                    Sebelumnya
                </span>

                <template v-for="item in pageItems" :key="item">
                    <span v-if="typeof item === 'string'" class="px-1.5 text-slate-400">…</span>
                    <Link
                        v-else-if="serverPageLinks.get(item)?.url"
                        :href="serverPageLinks.get(item).url"
                        preserve-scroll
                        class="tombol tombol-kecil tombol-halaman"
                        :class="{ 'tombol-halaman-aktif': serverPageLinks.get(item).active }"
                    >
                        {{ item }}
                    </Link>
                    <span
                        v-else
                        class="tombol tombol-kecil tombol-halaman" aria-disabled="true"
                    >
                        {{ item }}
                    </span>
                </template>

                <Link
                    v-if="directionalLink('next').url"
                    :href="directionalLink('next').url"
                    preserve-scroll
                    class="tombol tombol-sekunder tombol-kecil"
                >
                    Selanjutnya
                </Link>
                <span
                    v-else
                    class="tombol tombol-sekunder tombol-kecil" aria-disabled="true"
                >
                    Selanjutnya
                </span>
            </template>

            <template v-else>
                <button
                    type="button"
                    :class="chartStyle ? 'grafik-tombol' : 'tombol tombol-sekunder tombol-kecil'"
                    :disabled="activePage <= 1"
                    @click="goToLocalPage(activePage - 1)"
                >
                    Sebelumnya
                </button>
                <template v-for="item in pageItems" :key="item">
                    <span v-if="typeof item === 'string'" class="px-1.5 text-slate-400">…</span>
                    <button
                        v-else
                        type="button"
                        :class="chartStyle
                            ? ['grafik-halaman', { 'grafik-halaman-aktif': item === activePage }]
                            : ['tombol tombol-kecil tombol-halaman', { 'tombol-halaman-aktif': item === activePage }]"
                        :aria-current="item === activePage ? 'page' : undefined"
                        @click="goToLocalPage(item)"
                    >
                        {{ item }}
                    </button>
                </template>
                <button
                    type="button"
                    :class="chartStyle ? 'grafik-tombol' : 'tombol tombol-sekunder tombol-kecil'"
                    :disabled="activePage >= totalPages"
                    @click="goToLocalPage(activePage + 1)"
                >
                    Selanjutnya
                </button>
            </template>
        </div>
    </nav>
</template>
