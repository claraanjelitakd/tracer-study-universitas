<script setup>
/**
 * Hub visualisasi Grafik Program Studi.
 *
 * Mengarahkan bagian instrumen Program Studi ke sembilan komponen kategori,
 * sehingga halaman GrafikProdi hanya menangani filter, tab, dan rincian data.
 * Opsi ECharts yang berulang berada di `prodiChartOptions.js`, sedangkan
 * aturan tab dan tampilan tiap bagian tetap terlihat langsung di kategorinya.
 */
// Mengimpor helper computed dan defineAsyncComponent (lazy loading komponen) dari Vue 3.
import { computed, defineAsyncComponent, watch } from 'vue';
// Mengimpor komponen bagian 01 secara langsung (sering menjadi halaman pembuka default).
import InterestAndContribution from './categories/01_InterestAndContribution.vue';
// Mengimpor renderer generik untuk pertanyaan pilihan ganda/tunggal.
import ChoiceQuestionsChart from './ChoiceQuestionsChart.vue';

// Komponen bagian 02 dimuat saat dipilih agar bundle awal tetap kecil.
const LearningExperience = defineAsyncComponent(() => import('./categories/02_LearningExperience.vue'));
// Komponen bagian 03 dimuat saat dipilih agar bundle awal tetap kecil.
const StudyProgramValues = defineAsyncComponent(() => import('./categories/03_StudyProgramValues.vue'));
// Komponen bagian 04 dimuat saat dipilih agar bundle awal tetap kecil.
const AvailableFacilities = defineAsyncComponent(() => import('./categories/04_AvailableFacilities.vue'));
// Komponen bagian 05 dimuat saat dipilih agar bundle awal tetap kecil.
const LecturersAndStaff = defineAsyncComponent(() => import('./categories/05_LecturersAndStaff.vue'));
// Komponen bagian 06 dimuat saat dipilih agar bundle awal tetap kecil.
const CoursesOffered = defineAsyncComponent(() => import('./categories/06_CoursesOffered.vue'));
// Komponen bagian 07 dimuat saat dipilih agar bundle awal tetap kecil.
const OverallSatisfaction = defineAsyncComponent(() => import('./categories/07_OverallSatisfaction.vue'));
// Komponen bagian 08 dimuat saat dipilih agar bundle awal tetap kecil.
const StudyProgramRecommendation = defineAsyncComponent(() => import('./categories/08_StudyProgramRecommendation.vue'));
// Komponen bagian 09 dimuat saat dipilih agar bundle awal tetap kecil.
const HopesAndFeedback = defineAsyncComponent(() => import('./categories/09_HopesAndFeedback.vue'));

// Kontrak payload grafik aktif dan daftar visualisasi yang telah dihitung backend.
const props = defineProps({
    // Daftar butir grafik/pertanyaan dari section prodi yang sedang dipilih.
    items: { type: Array, default: () => [] },
    // Nomor urut section kuesioner prodi (1 s.d. 9) untuk memilih komponen kategori.
    sectionOrder: { type: Number, default: 0 },
    // Tipe grafik khusus dari backend ('text' untuk Word Cloud, 'choice' untuk pilihan ganda).
    chartType: { type: String, default: '' },
});

// Event pemilihan elemen grafik diteruskan ke halaman untuk drill-down responsden.
const emit = defineEmits(['select', 'context-change', 'visualization-change']);

// Peta urutan section (1-9) ke komponen visualisasi kategori GP01-GP09.
const categoryComponents = {
    1: InterestAndContribution,      // GP01: Minat & Kontribusi Alumni.
    2: LearningExperience,           // GP02: Pengalaman Belajar.
    3: StudyProgramValues,           // GP03: Internalisasi Nilai Program Studi.
    4: AvailableFacilities,          // GP04: Fasilitas Pembelajaran.
    5: LecturersAndStaff,            // GP05: Dosen & Tenaga Kependidikan.
    6: CoursesOffered,               // GP06: Kurikulum & Mata Kuliah.
    7: OverallSatisfaction,          // GP07: Kepuasan terhadap Program Studi.
    8: StudyProgramRecommendation,   // GP08: Rekomendasi Program Studi.
    9: HopesAndFeedback,             // GP09: Harapan & Masukan (Word Cloud).
};

// Menentukan komponen Vue mana yang akan dirender berdasarkan tipe grafik atau nomor urut section.
const activeComponent = computed(() => {
    // Jika tipe pertanyaan adalah teks bebas ('text'), langsung gunakan komponen Word Cloud (HopesAndFeedback).
    if (props.chartType === 'text') {
        return HopesAndFeedback;
    }

    // Jika tipe pertanyaan adalah pilihan ('choice'), gunakan komponen grafik batang pilihan (ChoiceQuestionsChart).
    if (props.chartType === 'choice') {
        return ChoiceQuestionsChart;
    }

    // Selain itu, cari berdasarkan nomor urut section (1-9); jika tidak ketemu pakai fallback StudyProgramValues (Likert).
    return categoryComponents[props.sectionOrder] || StudyProgramValues;
});

// Pemancar tunggal menjaga kontrak event semua kategori tetap sama.
const handleSelect = (selection) => emit('select', selection);
// Mengirim pertanyaan aktif agar KPI halaman mengikuti tab yang sedang dibaca.
const handleContextChange = (item) => emit('context-change', item);
// Meneruskan tampilan aktif ('chart' atau 'word_cloud') ke halaman induk.
const handleVisualizationChange = (value) => emit('visualization-change', value);
// Bagian tanpa tab Word Cloud selalu kembali dianggap menampilkan grafik.
watch(activeComponent, () => emit('visualization-change', 'chart'));
</script>

<template>
    <!-- Satu kategori bagian dimount pada satu waktu agar grafik dan analisisnya tidak bertabrakan. -->
    <section class="min-w-0">
        <component :is="activeComponent" :items="items" @select="handleSelect" @context-change="handleContextChange" @visualization-change="handleVisualizationChange" />
    </section>
</template>
