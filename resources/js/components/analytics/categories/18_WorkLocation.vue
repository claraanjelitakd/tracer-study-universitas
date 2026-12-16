<!-- (belum digunakan) -->
<!-- Komponen Indikator 18: Sebaran Wilayah Kerja Alumni. -->
<script setup>
/**
 * Komponen Indikator 18: Sebaran Wilayah Kerja Alumni.
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Horizontal Bar: Distribusi Provinsi Utama Tempat Bekerja (tab "Distribusi Provinsi")
 * 2. Treemap: Komposisi Wilayah Kerja (tab "Komposisi Bidang")
 * 3. Heatmap: Pola Antarprogram Studi (tab "Antar Prodi")
 * 4. Peta Interaktif MapLibre: Sebaran Geografis Provinsi (tab "Peta Wilayah")
 *
 * Inti perhitungan:
 * - Grafik distribusi provinsi dan treemap menggunakan agregasi jumlah alumni per provinsi
 *   pada `series` terhadap total responden valid (`validResponses`).
 * - Heatmap mengelompokkan `records` individu alumni berdasarkan `nama_prodi` dan provinsi kerja.
 * - Peta interaktif memetakan data `chart.regions` ke wilayah provinsi Indonesia.
 */
// Mengimpor computed dan defineAsyncComponent agar komponen peta dimuat hanya saat dibutuhkan.
import { computed, defineAsyncComponent } from 'vue';
// Mengimpor kontainer tab terpadu untuk grafik, tabel, dan filter klik.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor factory opsi ECharts (heatmap, horizontalBar, treemap) dari analyticsChartOptions.js.
import {
    heatmap,
    horizontalBar,
    treemap,
} from '../analyticsChartOptions';

// Memuat komponen peta MapLibre secara lazy/asynchronous agar bundle awal halaman analitik tetap ringan.
const AnalyticsMap = defineAsyncComponent(() => import('../AnalyticsMap.vue'));

// Mendefinisikan props yang diterima dari komponen induk analitik.
const props = defineProps({
    // Payload data indikator wilayah kerja dari backend (berisi series, records, regions, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label provinsi/kategori yang sedang dipilih user untuk cross-filter antar grafik.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan nilai sel pada heatmap: 'count' atau 'percentage'.
    heatmapMode: { type: String, default: 'count' },
    // Status loading untuk menampilkan skeleton saat data sedang diambil.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event klik: 'select' untuk klik grafik/tabel, 'reset' untuk hapus filter, 'select-province' untuk klik peta.
const emit = defineEmits(['select', 'reset', 'select-province']);

// Mengambil array series jumlah alumni per provinsi dari props.chart.
const series = computed(() => props.chart?.series || []);
// Mengambil array records data individu alumni untuk heatmap dan tabel drill-down.
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah responden valid dari summary backend, atau panjang records sebagai cadangan.
const validResponses = computed(() => props.chart?.summary?.answered_count || props.chart?.summary?.response_count || records.value.length);

// -----------------------------------------------------------------------------
// 1. HORIZONTAL BAR: Distribusi Provinsi Tempat Bekerja
// -----------------------------------------------------------------------------
// Memanggil factory horizontalBar() di analyticsChartOptions.js; ganti '#0D542B' di baris 54 jika ingin ubah warna batang.
const barChart = computed(() => horizontalBar(
    series.value, // Data jumlah alumni per provinsi dari backend.
    props.chart?.type, // Tipe indikator agar seriesMetric() tahu field nilai yang dibaca.
    props.selectedLabel, // Provinsi terpilih agar batang lain diredupkan (opacity 0.22).
    validResponses.value, // Total responden valid untuk tooltip dan label N valid.
    'Jumlah Alumni', // Judul sumbu X dan kolom nilai pada tabel.
    '#0D542B', // Warna solid batang (hijau UKDW); ubah kode hex ini untuk mengganti warna batang distribusi provinsi.
));
// Mengambil objek opsi ECharts batang horizontal.
const barOption = computed(() => barChart.value.option);
// Mengambil data tabel distribusi provinsi.
const barTable = computed(() => barChart.value.tableData);

// -----------------------------------------------------------------------------
// 2. TREEMAP: Komposisi Wilayah Karir Alumni
// -----------------------------------------------------------------------------
// Memanggil factory treemap() di analyticsChartOptions.js; warna blok dan label treemap diatur di fungsi treemap().
const treemapChart = computed(() => treemap(
    series.value, // Data wilayah kerja per provinsi.
    props.selectedLabel, // Wilayah aktif untuk sorotan blok treemap.
    validResponses.value, // Total responden valid untuk hitung persentase di tooltip dan tabel.
));
// Mengambil objek opsi ECharts treemap.
const treemapOption = computed(() => treemapChart.value.option);
// Mengambil data tabel komposisi treemap.
const treemapTable = computed(() => treemapChart.value.tableData);

// -----------------------------------------------------------------------------
// 3. HEATMAP: Pola Antarprogram Studi
// -----------------------------------------------------------------------------
// Memanggil factory heatmap() di analyticsChartOptions.js; warna sel dan sumbu diatur di fungsi heatmap().
const heatmapChart = computed(() => heatmap(
    records.value, // Data individu alumni untuk matriks program studi x provinsi kerja.
    props.selectedLabel, // Provinsi terpilih untuk sorotan kolom heatmap.
    props.heatmapMode, // Mode nilai sel ('count' atau 'percentage').
));
// Mengambil objek opsi ECharts heatmap.
const heatmapOption = computed(() => heatmapChart.value.option);
// Mengambil data tabel matriks heatmap.
const heatmapTable = computed(() => heatmapChart.value.tableData);
// Menghitung jumlah program studi unik untuk menentukan tinggi dinamis grafik heatmap.
const prodisCount = computed(() => new Set(records.value.map((r) => r.nama_prodi)).size);

// Menyusun daftar 4 tab visualisasi untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Kunci unik tab batang horizontal distribusi provinsi.
        key: 'distribution',
        // Penanda tipe grafik batang horizontal.
        chartType: 'horizontal_bar',
        // Teks tombol tab.
        tabLabel: 'Distribusi Provinsi',
        // Judul grafik.
        title: 'Distribusi provinsi tempat bekerja alumni',
        // Deskripsi singkat grafik.
        description: 'Daftar provinsi tempat perusahaan atau kantor alumni beroperasi.',
        // Opsi ECharts dari barOption.
        option: barOption.value,
        // Data tabel dari barTable.
        tableData: barTable.value,
        // Tinggi grafik dinamis: minimal 340px, maksimal 640px, bertambah 38px per provinsi; ubah angka ini untuk atur tinggi.
        height: Math.max(340, Math.min(series.value.length * 38 + 90, 640)),
        // Kartu narasi ringkas (Kilas) berdasarkan provinsi peringkat teratas di series[0].
        analysis: {
            title: 'Kilas Provinsi Pusat Kerja',
            statusBadge: 'Provinsi Utama',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: series.value[0]?.label ? `Provinsi dengan konsentrasi alumni tertinggi adalah ${series.value[0].label} (${series.value[0].count} alumni).` : 'Data wilayah kerja terdata lengkap.',
            detail: 'Menggambarkan jangkauan serapan geografis lulusan di tingkat regional dan nasional.',
        },
    },
    {
        // Kunci unik tab treemap.
        key: 'treemap',
        // Penanda tipe grafik treemap.
        chartType: 'treemap',
        // Teks tombol tab.
        tabLabel: 'Komposisi Bidang',
        // Judul grafik treemap.
        title: 'Komposisi wilayah karir alumni',
        // Deskripsi singkat treemap.
        description: 'Luas blok merefleksikan konsentrasi serapan alumni pada masing-masing daerah.',
        // Opsi ECharts dari treemapOption.
        option: treemapOption.value,
        // Data tabel dari treemapTable.
        tableData: treemapTable.value,
        // Tinggi tetap kanvas treemap dalam piksel; ubah 380 jika ingin lebih tinggi/pendek.
        height: 380,
        // Kartu narasi ringkas untuk treemap.
        analysis: {
            title: 'Kilas Kerapatan Regional',
            statusBadge: 'Peta Kerapatan',
            badgeClass: 'bg-slate-100 text-slate-700',
            lead: 'Visualisasi treemap membandingkan proporsi penyerapan kerja alumni di berbagai daerah administratif.',
            detail: 'Semakin besar luas bidang, semakin signifikan peran wilayah tersebut sebagai magnet karier lulusan.',
        },
    },
    {
        // Kunci unik tab heatmap antarprodi.
        key: 'heatmap',
        // Penanda tipe grafik heatmap.
        chartType: 'heatmap',
        // Teks tombol tab.
        tabLabel: 'Antar Prodi',
        // Judul grafik heatmap.
        title: 'Pola sebaran geografis antarprogram studi',
        // Deskripsi dinamis mengikuti mode jumlah atau persentase.
        description: props.heatmapMode === 'percentage'
            ? 'Intensitas dan angka sel menunjukkan persentase kategori dalam setiap program studi.'
            : 'Intensitas dan angka sel menunjukkan jumlah record pada setiap kategori dan program studi.',
        // Opsi ECharts dari heatmapOption.
        option: heatmapOption.value,
        // Data tabel dari heatmapTable.
        tableData: heatmapTable.value,
        // Tinggi dinamis heatmap: minimal 360px, maksimal 580px, bertambah 34px per prodi.
        height: Math.max(360, Math.min(prodisCount.value * 34 + 140, 580)),
        // Kartu narasi ringkas untuk heatmap.
        analysis: {
            title: 'Kilas Mobilitas Antarjurusan',
            statusBadge: 'Matriks Geografis',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: `Sebaran mobilitas alumni dari ${prodisCount.value} program studi menuju provinsi tujuan kerja.`,
            detail: 'Klik salah satu sel untuk melihat rincian alumni pada program studi dan provinsi terkait.',
        },
    },
    {
        // Kunci unik tab peta geografis.
        key: 'map',
        // Penanda tipe peta interaktif.
        chartType: 'map',
        // Teks tombol tab.
        tabLabel: 'Peta Wilayah',
        // Judul tab peta.
        title: 'Peta sebaran wilayah kerja alumni',
        // Deskripsi tab peta.
        description: 'Sebaran provinsi perusahaan tempat alumni berkarir. Klik wilayah untuk menelusuri data.',
        // Menandakan tab ini merender slot #map (AnalyticsMap), bukan kanvas ECharts standar.
        isMap: true,
        // Kartu narasi ringkas untuk peta spasial.
        analysis: {
            title: 'Kilas Peta Spasial Indonesia',
            statusBadge: 'Peta Geospasial',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Peta interaktif memetakan sebaran spasial alumni di seluruh kepulauan Indonesia.',
            detail: 'Klik suatu provinsi pada peta untuk menyaring data alumni yang berkarier di provinsi tersebut.',
        },
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu yang merender:
         - Header indikator & switcher tab (Distribusi Provinsi, Komposisi Bidang, Antar Prodi, Peta Wilayah)
         - Kartu ringkasan / Kilas Indikator dari properti `analysis` tiap view
         - Area grafik ECharts (bar, treemap, heatmap) serta event klik (@select) dan reset (@reset)
         - Panel/tabel Data ringkasan dan tabel drill-down inline dari `rows` (records) -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 18"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Area Peta Interaktif (pengganti kanvas ECharts): merender slot khusus saat tab 'Peta Wilayah' aktif. -->
        <template #map>
            <!-- Komponen peta MapLibre; menerima data regions dari backend dan memancarkan 'select-province' saat wilayah diklik. -->
            <AnalyticsMap
                :regions="chart.regions || []"
                metric-label="alumni"
                @province-selected="emit('select-province', $event)"
            />
        </template>
    </AnalyticsTabbedContainer>
</template>
