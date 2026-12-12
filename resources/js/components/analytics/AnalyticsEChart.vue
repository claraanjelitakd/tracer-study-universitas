<script setup>
/**
 * Wrapper Apache ECharts untuk seluruh visualisasi analitik universitas.
 * Komponen ini mengelola lifecycle, resize, loading, dan event interaksi agar
 * setiap indikator tidak membuat implementasi chart engine sendiri.
 */
// Mengimpor helper lifecycle dan reaktivitas dari Vue 3.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
// Mengimpor inti library Apache ECharts (tree-shaking agar ukuran bundle ringan).
import * as echarts from 'echarts/core';
// Mengimpor jenis-jenis grafik ECharts yang dipakai di seluruh halaman analitik.
import {
    BarChart,     // Grafik batang (vertikal, horizontal, stacked).
    BoxplotChart, // Grafik box plot sebaran kuartil.
    CustomChart,  // Grafik custom polygon/garis (misal segitiga Gap Analysis).
    FunnelChart,  // Grafik corong konversi tahapan.
    HeatmapChart, // Grafik matriks warna antarprodi.
    LineChart,    // Grafik garis tren & kuartil.
    PieChart,     // Grafik lingkaran / donat.
    RadarChart,   // Grafik jaring laba-laba 7 dimensi.
    SankeyChart,  // Grafik diagram alur (Sankey).
    ScatterChart, // Grafik sebaran titik (scatter plot).
    TreemapChart, // Grafik kotak proporsi (treemap).
} from 'echarts/charts';
// Mengimpor komponen pendukung UI di dalam kanvas ECharts.
import {
    AriaComponent,      // Dukungan aksesibilitas screen reader.
    DataZoomComponent,  // Fitur zoom dan geser sumbu grafik.
    DatasetComponent,   // Pengelola dataset terstruktur.
    GraphicComponent,   // Elemen gambar/teks custom (misal legenda skala vertikal).
    GridComponent,      // Area kotak plot sumbu X dan Y.
    LegendComponent,    // Kotak legenda seri grafik.
    MarkLineComponent,  // Garis batas target putus-putus (markLine).
    RadarComponent,     // Sistem koordinat poligon radar.
    TitleComponent,     // Judul dan subjudul grafik.
    ToolboxComponent,   // Alat bantu tambahan bawaan ECharts.
    TooltipComponent,   // Kotak popup informasi saat kursor diarahkan ke grafik.
    TransformComponent, // Transformasi data internal ECharts.
    VisualMapComponent, // Skala gradien warna untuk heatmap/visualMap.
} from 'echarts/components';
// Mengimpor fitur tata letak label anti-tabrakan dan transisi animasi halus.
import { LabelLayout, UniversalTransition } from 'echarts/features';
// Mengimpor renderer berbasis HTML5 Canvas (lebih cepat untuk ribuan titik data).
import { CanvasRenderer } from 'echarts/renderers';
// Mengimpor fungsi normalisasi tema/warna standar UKDW dari analyticsChartOptions.js.
import { normalizeAnalyticsOption } from './analyticsChartOptions';

// Registrasi hanya mencakup tipe chart dan fitur yang dipakai dashboard.
echarts.use([
    AriaComponent,
    BarChart,
    BoxplotChart,
    CanvasRenderer,
    CustomChart,
    DataZoomComponent,
    DatasetComponent,
    FunnelChart,
    GraphicComponent,
    GridComponent,
    HeatmapChart,
    LabelLayout,
    LegendComponent,
    LineChart,
    MarkLineComponent,
    PieChart,
    RadarChart,
    RadarComponent,
    SankeyChart,
    ScatterChart,
    TitleComponent,
    ToolboxComponent,
    TooltipComponent,
    TransformComponent,
    TreemapChart,
    UniversalTransition,
    VisualMapComponent,
]);

// Props menerima opsi ECharts murni dari komponen kategori grafik (01..21) atau pemanggil agar wrapper tetap reusable di semua grafik.
const props = defineProps({
    // Objek konfigurasi lengkap ECharts (berisi series, xAxis, yAxis, tooltip, legend, grid, visualMap, warna, dll).
    option: { type: Object, required: true },
    // Tinggi kanvas grafik dalam piksel (Number, default 380) atau CSS string (misal '400px').
    height: { type: [Number, String], default: 380 },
    // Penanda status loading (Boolean) untuk menampilkan animasi spinner bawaan ECharts.
    loading: { type: Boolean, default: false },
    // Label aksesibilitas (String) untuk pembaca layar (screen reader) pada elemen grafik.
    ariaLabel: { type: String, default: 'Grafik analitik interaktif' },
});

// Event yang dipancarkan ke komponen induk saat user berinteraksi dengan grafik.
const emit = defineEmits([
    'select',        // Dipicu saat batang/titik/segmen grafik diklik (untuk drill-down data).
    'legend-change', // Dipicu saat item legenda diklik untuk menyembunyikan/menampilkan seri.
    'zoom-change',   // Dipicu saat area zoom grafik digeser atau diubah.
    'hover',         // Dipicu saat kursor diarahkan ke elemen grafik.
    'hover-out',     // Dipicu saat kursor meninggalkan elemen grafik.
]);

// Referensi elemen DOM <div> tempat kanvas ECharts dipasang.
const chartElement = ref(null);
// Instance aktif ECharts yang dibuat oleh echarts.init().
let chartInstance = null;
// Observer untuk mendeteksi perubahan lebar/tinggi container secara responsif.
let resizeObserver = null;
// Penghitung percobaan ulang jika container belum memiliki lebar/tinggi saat mount.
let dimensionRetryCount = 0;

// Menghormati preferensi reduced motion pada sistem operasi pengguna (matikan animasi jika user mengaktifkannya).
const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

// Merender atau memperbarui konfigurasi grafik ke kanvas ECharts tanpa membuat ulang instance.
const renderChart = async () => {
    // Tunggu DOM Vue selesai diperbarui sebelum membaca ukuran elemen container.
    await nextTick();
    // Jika elemen DOM grafik belum terpasang, hentikan proses render.
    if (!chartElement.value) return;

    // Hindari inisialisasi jika elemen belum memiliki dimensi (misal saat tersembunyi pada tab lain).
    if (chartElement.value.clientWidth === 0 || chartElement.value.clientHeight === 0) {
        // Coba ulang maksimal 3 frame untuk mengatasi mount setelah transisi atau layout async.
        if (dimensionRetryCount < 3) {
            dimensionRetryCount += 1;
            requestAnimationFrame(() => renderChart());
        }
        return;
    }

    // Reset penghitung percobaan ulang karena ukuran container sudah valid.
    dimensionRetryCount = 0;

    // Jika instance ECharts belum dibuat, inisialisasi sekali lalu pasang seluruh listener interaksi.
    if (!chartInstance) {
        chartInstance = echarts.init(chartElement.value, null, { renderer: 'canvas' });
        chartInstance.on('click', (params) => emit('select', params));               // Teruskan event klik batang/titik ke induk.
        chartInstance.on('mouseover', (params) => emit('hover', params));           // Teruskan event kursor masuk ke induk.
        chartInstance.on('mouseout', (params) => emit('hover-out', params));        // Teruskan event kursor keluar ke induk.
        chartInstance.on('legendselectchanged', (params) => emit('legend-change', params)); // Teruskan perubahan legenda.
        chartInstance.on('datazoom', (params) => emit('zoom-change', params));      // Teruskan perubahan zoom grafik.
    }

    // Terapkan normalisasi tema UKDW, tetapi siapkan fallback ke opsi asli jika normalisasi gagal.
    let normalizedOption = props.option;
    try {
        normalizedOption = normalizeAnalyticsOption(props.option);
    } catch (error) {
        console.error('[AnalyticsEChart] Gagal menormalisasi opsi grafik.', error);
    }

    // Gabungkan pengaturan animasi (350ms saat awal, 280ms saat update) dengan opsi grafik yang sudah dinormalisasi.
    const chartOption = {
        // Aktifkan animasi hanya jika pengguna tidak mengaktifkan preferensi reduced motion.
        animation: !prefersReducedMotion(),
        // Durasi animasi render awal dalam milidetik (0 jika reduced motion aktif).
        animationDuration: prefersReducedMotion() ? 0 : 350,
        // Durasi animasi saat data/opsi diperbarui dalam milidetik.
        animationDurationUpdate: prefersReducedMotion() ? 0 : 280,
        // Kurva percepatan animasi pembaruan grafik agar terasa halus.
        animationEasingUpdate: 'cubicOut',
        // Sebarkan seluruh konfigurasi seri, sumbu, dan tooltip yang telah dinormalisasi.
        ...normalizedOption,
    };

    // Terapkan opsi ke ECharts; notMerge: true memastikan seri lama yang tidak dipakai ikut dibersihkan.
    try {
        chartInstance.setOption(chartOption, { notMerge: true });
    } catch (error) {
        // Catat error ke konsol agar mudah ditelusuri jika ada opsi chart yang tidak valid.
        console.error('[AnalyticsEChart] Gagal merender opsi grafik, memakai opsi asli.', error);
        chartInstance.clear(); // Bersihkan kanvas jika opsi normalisasi error, lalu render ulang pakai props.option asli.
        chartInstance.setOption({
            animation: !prefersReducedMotion(),
            animationDuration: prefersReducedMotion() ? 0 : 350,
            animationDurationUpdate: prefersReducedMotion() ? 0 : 280,
            animationEasingUpdate: 'cubicOut',
            ...props.option,
        }, { notMerge: true });
    }
    // Sinkronkan status spinner loading setelah opsi diterapkan.
    syncLoading();
};

// Menampilkan atau menyembunyikan overlay loading bawaan ECharts sesuai prop `loading`.
const syncLoading = () => {
    if (!chartInstance) return;

    // Jika sedang memuat data, tampilkan overlay loading dengan warna tema UKDW.
    if (props.loading) {
        chartInstance.showLoading('default', {
            text: 'Memperbarui data', // Teks label yang muncul di tengah overlay loading.
            color: '#0D542B',         // Warna ikon spinner: Hijau UKDW.
            textColor: '#334155',     // Warna teks label loading: Slate gelap.
            maskColor: 'rgba(255, 255, 255, 0.78)', // Latar overlay putih semi-transparan.
        });
        return;
    }

    // Sembunyikan overlay loading ketika data sudah selesai dimuat.
    chartInstance.hideLoading();
};

// Mengembalikan zoom, legenda, dan selection internal grafik ke kondisi awal.
const reset = () => {
    // Kirim aksi restore bawaan ECharts untuk mengembalikan zoom/seleksi ke awal.
    chartInstance?.dispatchAction({ type: 'restore' });
    // Render ulang grafik agar konfigurasi kembali bersih.
    renderChart();
};

// Mengunduh chart sebagai gambar PNG dengan latar belakang putih (#FFFFFF) dan resolusi 2x agar tajam.
const downloadPng = (filename = 'grafik-tracer-study') => {
    if (!chartInstance) return;

    // Buat elemen <a> sementara untuk memicu unduhan file gambar dari browser.
    const link = document.createElement('a');
    link.download = `${filename}.png`; // Nama file hasil unduhan PNG.
    link.href = chartInstance.getDataURL({ type: 'png', pixelRatio: 2, backgroundColor: '#FFFFFF' }); // Ekspor kanvas ke base64 PNG resolusi 2x.
    link.click(); // Jalankan klik otomatis untuk mengunduh file.
};

// Mengembalikan data URL base64 gambar grafik untuk disematkan pada berkas laporan PDF.
const getImageDataUrl = () => {
    if (!chartInstance) return null;
    return chartInstance.getDataURL({ type: 'png', pixelRatio: 2, backgroundColor: '#FFFFFF' });
};

// Mengaktifkan atau menonaktifkan seluruh item legend yang tersedia pada grafik.
const toggleLegend = () => {
    if (!chartInstance) return;

    const option = chartInstance.getOption(); // Ambil konfigurasi aktif ECharts.
    const names = (option.series || []).map((item) => item.name).filter(Boolean); // Kumpulkan semua nama seri.
    names.forEach((name) => chartInstance.dispatchAction({ type: 'legendToggleSelect', name })); // Toggle tampil/sembunyi tiap seri.
};

// Memaksa resize grafik setelah container masuk mode fullscreen atau ukuran layout berubah.
const resize = () => {
    // Jika instance belum sempat terbuat karena container baru saja muncul, langsung render ulang.
    if (!chartInstance && chartElement.value && chartElement.value.clientWidth > 0) {
        renderChart();
        return;
    }
    // Sesuaikan ukuran kanvas ECharts mengikuti ukuran container terbarunya.
    chartInstance?.resize();
};

// Timer debounce (penunda) agar resize tidak dipanggil berulang kali dalam hitungan milidetik.
let resizeTimer = null;
// Menyimpan lebar terakhir container untuk mendeteksi apakah perubahan ukuran cukup signifikan.
let lastWidth = 0;
// Menyimpan tinggi terakhir container untuk mencegah resize loop / getaran grafik.
let lastHeight = 0;

// Menangani perubahan ukuran container dengan debounce 80ms untuk mencegah resize loop / getaran grafik.
const handleResize = () => {
    if (!chartElement.value) return;
    const { clientWidth, clientHeight } = chartElement.value;
    // Abaikan perubahan ukuran mikro (< 2px) agar kanvas tidak bergetar terus-menerus.
    if (Math.abs(clientWidth - lastWidth) < 2 && Math.abs(clientHeight - lastHeight) < 2) {
        return;
    }
    // Simpan dimensi terbaru sebagai pembanding berikutnya.
    lastWidth = clientWidth;
    lastHeight = clientHeight;

    // Batalkan timer sebelumnya lalu jadwalkan resize baru setelah 80ms stabil.
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
        resize();
    }, 80);
};

// Hook lifecycle saat komponen pertama kali dipasang ke DOM: render grafik & pasang ResizeObserver.
onMounted(() => {
    renderChart();
    resizeObserver = new ResizeObserver(handleResize); // Pantau perubahan lebar/tinggi container secara otomatis.
    if (chartElement.value) resizeObserver.observe(chartElement.value);
});

// Pantau perubahan objek `option` secara mendalam (deep) agar grafik otomatis diperbarui saat data/filter berubah.
watch(() => props.option, renderChart, { deep: true });
// Pantau prop `loading` (termasuk saat komponen baru dibuat) untuk menampilkan/menyembunyikan spinner.
watch(() => props.loading, syncLoading, { immediate: true });

// Hook lifecycle sebelum komponen dihancurkan: bersihkan timer, observer, dan instance ECharts agar tidak bocor memori.
onBeforeUnmount(() => {
    if (resizeTimer) clearTimeout(resizeTimer); // Hentikan timer resize yang masih tertunda.
    resizeObserver?.disconnect();               // Putuskan pemantauan ResizeObserver.
    chartInstance?.dispose();                   // Hancurkan instance kanvas ECharts.
    chartInstance = null;                       // Kosongkan referensi instance.
});

// Mengekspos method ke komponen induk agar bisa memanggil downloadPng, getImageDataUrl, reset, resize, atau toggleLegend lewat ref.
defineExpose({ downloadPng, getImageDataUrl, reset, resize, toggleLegend });
</script>

<template>
    <!-- Container chart memiliki tinggi eksplisit dan overflow-hidden agar ECharts stabil tanpa osilasi scrollbar. -->
    <!-- ref="chartElement" mengikat elemen DOM ini ke instance ECharts; :style mengatur tinggi tetap; role="img" dan :aria-label mendukung aksesibilitas. -->
    <div
        ref="chartElement"
        class="w-full overflow-hidden"
        :style="{ height: typeof height === 'number' ? `${height}px` : height, minHeight: typeof height === 'number' ? `${height}px` : height }"
        role="img"
        :aria-label="ariaLabel"
    ></div>
</template>
