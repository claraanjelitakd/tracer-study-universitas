<!-- Komponen Indikator IKU S1 Audit UMP, Masa Tunggu, dan Bobot IKU. -->
<script setup>
/**
 * Komponen Grafik Universitas GU04 - Indikator IKU S1 Audit UMP, Masa Tunggu, dan Bobot IKU.
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Stacked Horizontal Bar: Komposisi Status Pendapatan terhadap 1,2x UMP (tab "Status UMP")
 * 2. Stacked Horizontal Bar: Distribusi Masa Tunggu per Role Karier (tab "Masa Tunggu")
 *
 * Inti perhitungan:
 * - Seluruh klasifikasi, agregasi, persentase, dan bobot berasal dari backend (`role_stats`, `wait_stats`, `summary`).
 * - Tab "Status UMP" membandingkan pendapatan/gaji alumni terhadap ambang batas 1,2x UMP provinsi
 *   (Di atas 1,2x UMP, Di bawah 1,2x UMP, dan Belum dapat dibandingkan).
 * - Tab "Masa Tunggu" mengelompokkan durasi tunggu kerja menjadi 4 segmen
 *   (<6 bulan / Sebelum Lulus, 6–<12 bulan, >=12 bulan, dan Belum Tersedia).
 * - Tabel dan Kilas Indikator merangkum jumlah responden terbandingkan, tingkat pemenuhan 1,2x UMP,
 *   akumulasi Sigma Bobot, serta rata-rata bobot IKU S1.
 */
// Mengimpor computed dari Vue untuk menghitung opsi grafik dan tabel secara reaktif saat props berubah.
import { computed } from 'vue';
// Mengimpor kontainer tab terpadu yang merender grafik ECharts, tabel data, dan event klik.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor palet warna, baseOption ECharts, dan formatter angka/persentase dari analyticsChartOptions.js.
import {
    analyticsColors,
    baseOption,
    formatNumber,
    formatPercentage,
} from '../analyticsChartOptions';

// Mendefinisikan props yang diterima dari komponen induk analitik.
const props = defineProps({
    // Payload indikator UMP & masa tunggu dari backend berisi records, role_stats, wait_stats, dan summary.
    chart: { type: Object, default: () => ({}) },
    // Label role karier/segmen yang sedang dipilih user untuk cross-filter tabel drill-down.
    selectedLabel: { type: String, default: '' },
    // Status loading untuk menampilkan skeleton saat data dimuat.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event klik 'select' (pilih batang/segmen) dan 'reset' (hapus filter) ke komponen induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array records detail individu alumni dari payload backend untuk tabel drill-down.
const records = computed(() => props.chart?.records || []);
// Mengambil objek summary agregasi pemenuhan UMP dan skor bobot IKU dari backend.
const summary = computed(() => props.chart?.summary || {});

// Palet warna 3 segmen status UMP (Abu-abu kiri -> Merah tengah -> Hijau kanan); ubah kode hex di sini untuk ganti warna.
const umpStatusColors = {
    unavailable: '#CBD5E1', // Abu-abu slate muda: gaji/UMP belum dapat dibandingkan.
    below: '#DC2626',       // Merah: pendapatan di bawah ambang 1,2x UMP provinsi.
    above: '#0D542B',       // Hijau UKDW: pendapatan memenuhi >= 1,2x UMP provinsi.
};

// Urutan baku role karier dari atas ke bawah agar tampilan tab Status UMP dan Masa Tunggu selalu seragam.
const CANONICAL_ROLE_ORDER = [
    'Karyawan',
    'Founder / Co-Founder',
    'Freelancer',
    'Wirausaha Lainnya',
    'Melanjutkan Pendidikan',
    'Tidak memenuhi klasifikasi',
];

// Fungsi helper untuk mencari indeks urutan role karier di CANONICAL_ROLE_ORDER (role tak dikenal ditaruh di urutan 99).
const getRoleSortIndex = (role) => {
    // Mencari posisi role pada daftar urutan baku.
    const idx = CANONICAL_ROLE_ORDER.indexOf(role);
    return idx === -1 ? 99 : idx;
};

// Fungsi formatter label di dalam segmen batang bertumpuk; menyembunyikan label jika segmen terlalu sempit agar tidak tumpang tindih.
const formatStackPercentageLabel = ({ data }) => {
    // Jumlah alumni pada segmen batang.
    const count = Number(data?.count || 0);
    // Total responden pada baris role karier terkait.
    const total = Number(data?.total || 0);
    // Persentase segmen terhadap total role karier.
    const percentage = Number(data?.percentage || 0);
    // Batas maksimum sumbu X untuk mengukur proporsi lebar segmen.
    const axisMax = Number(data?.axisMax || 0);
    if (!count || percentage < 7) return '';

    // Rasio lebar segmen relatif terhadap sumbu X grafik.
    const widthRatio = axisMax > 0 ? (count / axisMax) : (percentage / 100);

    // Jika segmen terlalu sempit (< 6% lebar chart atau kurang dari 3 responden pada skala besar), sembunyikan label
    if (widthRatio < 0.06 || (axisMax >= 40 && count < 3)) {
        return '';
    }

    // Jika segmen cukup lebar (>= 8% lebar chart dan >= 12% dari total baris), tampilkan persentase dan rasio jumlah
    if (widthRatio >= 0.08 && percentage >= 12 && total > 0) {
        return `${formatPercentage(percentage)} (${formatNumber(count, 0)}/${formatNumber(total, 0)})`;
    }

    // Jika sedang, tampilkan hanya persentase agar ringkas dan tidak menabrak batas bar
    return formatPercentage(percentage);
};

// Memetakan role_stats dari backend (tanpa hitung ulang records) dan mengurutkannya sesuai CANONICAL_ROLE_ORDER.
const roleStats = computed(() => [...(props.chart?.role_stats || [])]
    .map((item) => ({
        ...item,
        role: item.label,
        count: Number(item.count || 0),
        weightedScore: Number(item.weighted_score || 0),
        weightedCount: Number(item.weighted_count || 0),
        averageWeight: Number(item.average_weight || 0),
        above: Number(item.above_count || 0),
        below: Number(item.below_count || 0),
        unavailable: Number(item.unavailable_count || 0),
        abovePercentage: Number(item.above_percentage || 0),
        belowPercentage: Number(item.below_percentage || 0),
        unavailablePercentage: Number(item.unavailable_percentage || 0),
    }))
    .sort((a, b) => getRoleSortIndex(a.role) - getRoleSortIndex(b.role)));

// Computed opsi ECharts untuk Tab 1: Grafik batang bertumpuk Status UMP per Role Karier.
const umpCompositionOption = computed(() => {
    // Mengambil data roleStats yang sudah terurut.
    const rows = roleStats.value;
    // Nama 3 segmen bertumpuk dari kiri ke kanan.
    const categories = ['Belum dapat dibandingkan', 'Di bawah 1,2× UMP', 'Di atas 1,2× UMP'];
    // Urutan warna segmen diambil dari umpStatusColors.
    const colors = [umpStatusColors.unavailable, umpStatusColors.below, umpStatusColors.above];
    // Warna teks di dalam masing-masing segmen (gelap untuk abu-abu, putih untuk merah & hijau).
    const labelColors = ['#0F172A', '#FFFFFF', '#FFFFFF'];
    // Mencari total responden terbanyak di satu role untuk batas sumbu X.
    const maxTotal = Math.max(1, ...rows.map((item) => item.count));
    // Membulatkan batas atas sumbu X ke kelipatan 10 terdekat (minimal 10).
    const axisMax = Math.max(10, Math.ceil(maxTotal / 10) * 10);

    return {
        // Mewarisi opsi dasar ECharts beserta total records untuk label N valid.
        ...baseOption(records.value.length),
        // Mengunci palet warna tema agar normalizer global mempertahankan urutan Abu-abu -> Merah -> Hijau.
        themePalette: colors,
        // Menyembunyikan legend bawaan ECharts karena legenda sudah ditampilkan dengan HTML di slot #before-chart.
        legend: { show: false },
        // Mengatur margin area plot; containLabel: true memastikan nama role di sumbu Y tidak terpotong.
        grid: { left: 24, right: 80, top: 20, bottom: 44, containLabel: true },
        // Sumbu X (horizontal): nilai jumlah alumni dari 0 hingga axisMax.
        xAxis: { type: 'value', min: 0, max: axisMax, name: 'Jumlah alumni (orang)', nameLocation: 'middle', nameGap: 30, axisLabel: { formatter: (value) => formatNumber(value, 0), color: '#64748B' }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        // Sumbu Y (vertikal): daftar role karier beserta n (inverse: true agar role pertama di atas), lebar label maks 235px.
        yAxis: { type: 'category', inverse: true, data: rows.map((item) => `${item.role} (n = ${formatNumber(item.count || 0, 0)})`), axisLabel: { color: '#334155', fontWeight: 500, width: 235, overflow: 'truncate' }, axisTick: { show: false } },
        // Tooltip saat kursor diarahkan ke batang role: menampilkan jumlah dan persentase ketiga status UMP.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                // Mengambil baris roleStats sesuai indeks batang yang disorot kursor.
                const item = rows[params?.[0]?.dataIndex];
                if (!item) return '';

                return `${item.role}<br/>Di atas 1,2× UMP (Memenuhi): ${item.above} (${formatPercentage(item.abovePercentage)})<br/>Di bawah 1,2× UMP: ${item.below} (${formatPercentage(item.belowPercentage)})<br/>Belum dapat dibandingkan: ${item.unavailable} (${formatPercentage(item.unavailablePercentage)})<br/>Total responden: ${item.count}`;
            },
        },
        // Membangun 3 seri batang bertumpuk (Belum dapat dibandingkan, Di bawah 1,2x UMP, Di atas 1,2x UMP).
        series: categories.map((category, index) => ({
            // Nama segmen.
            name: category,
            // Tipe grafik batang.
            type: 'bar',
            // Grup tumpukan yang sama agar menyatu dalam satu batang horizontal.
            stack: 'total',
            // Urutan segmen dari kiri (0) ke kanan (2).
            stackOrder: index,
            // Ketebalan maksimal batang 26px; ubah angka ini untuk mengubah ketebalan batang.
            barMaxWidth: 26,
            // Warna segmen dari array colors.
            itemStyle: { color: colors[index] },
            // Label persentase di dalam segmen memakai formatStackPercentageLabel dan warna dari labelColors.
            label: { show: true, position: 'inside', formatter: formatStackPercentageLabel, color: labelColors[index], fontWeight: 700, fontSize: 10 },
            // Memetakan nilai jumlah dan persentase per role untuk tiap segmen.
            data: rows.map((item) => ({
                name: item.role,
                category,
                value: category === categories[0] ? item.unavailable : category === categories[1] ? item.below : item.above,
                count: category === categories[0] ? item.unavailable : category === categories[1] ? item.below : item.above,
                total: item.count,
                percentage: category === categories[0] ? item.unavailablePercentage : category === categories[1] ? item.belowPercentage : item.abovePercentage,
                role: item.role,
                axisMax,
            })),
        })),
    };
});

// Mengambil array wait_stats dari backend dan mengurutkannya sesuai CANONICAL_ROLE_ORDER.
const waitStats = computed(() => [...(props.chart?.wait_stats || [])]
    .sort((a, b) => getRoleSortIndex(a.role) - getRoleSortIndex(b.role)));

// Computed opsi ECharts untuk Tab 2: Grafik batang bertumpuk Distribusi Masa Tunggu per Role Karier.
const waitTimeOption = computed(() => {
    // Mengambil data waitStats yang sudah terurut.
    const rows = waitStats.value;
    // Definisi 4 segmen masa tunggu (Abu-abu kiri -> Merah -> Kuning -> Hijau kanan).
    // Kalau mau ganti warna atau teks label kategori masa tunggu, edit properti color/textColor/label di sini.
    const segmentDefs = [
        {
            key: 'unavailable',
            label: 'Belum Tersedia',
            color: '#CBD5E1',
            textColor: '#0F172A',
            stackOrder: 0,
            getCount: (item) => Number(item.counts?.['Masa Tunggu Tidak Tersedia'] || 0),
        },
        {
            key: 'over_12',
            label: '≥12 bulan (Tidak Berbobot)',
            color: '#DC2626',
            textColor: '#FFFFFF',
            stackOrder: 1,
            getCount: (item) => Number(item.counts?.['≥12 bulan'] || 0),
        },
        {
            key: '6_to_12',
            label: '6–<12 bulan (Menengah)',
            color: '#D97706',
            textColor: '#FFFFFF',
            stackOrder: 2,
            getCount: (item) => Number(item.counts?.['6–<12 bulan'] || 0),
        },
        {
            key: 'under_6_or_before',
            label: '<6 bulan / Sebelum Lulus (Utama)',
            color: '#0D542B',
            textColor: '#FFFFFF',
            stackOrder: 3,
            // Menggabungkan kategori 'Sebelum Lulus' dan '<6 bulan' menjadi satu segmen hijau utama.
            getCount: (item) => Number(item.counts?.['Sebelum Lulus'] || 0) + Number(item.counts?.['<6 bulan'] || 0),
        },
    ];
    // Mencari total responden terbesar di satu role untuk batas sumbu X.
    const maxTotal = Math.max(1, ...rows.map((item) => item.total));
    // Membulatkan batas atas sumbu X ke kelipatan 10 terdekat (minimal 10).
    const axisMax = Math.max(10, Math.ceil(maxTotal / 10) * 10);

    return {
        // Mewarisi opsi dasar ECharts.
        ...baseOption(records.value.length),
        // Mengunci palet warna 4 segmen masa tunggu.
        themePalette: segmentDefs.map((s) => s.color),
        // Menyembunyikan legend bawaan ECharts karena legenda sudah dibuat di slot #before-chart.
        legend: { show: false },
        // Mengatur margin area plot; containLabel: true agar label sumbu tidak terpotong.
        grid: { left: 24, right: 80, top: 20, bottom: 44, containLabel: true },
        // Sumbu X (horizontal): jumlah alumni dari 0 hingga axisMax.
        xAxis: { type: 'value', min: 0, max: axisMax, name: 'Jumlah alumni (orang)', nameLocation: 'middle', nameGap: 30, axisLabel: { formatter: (value) => formatNumber(value, 0), color: '#64748B' }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        // Sumbu Y (vertikal): daftar role karier beserta n (inverse: true agar role pertama di atas), lebar label maks 235px.
        yAxis: { type: 'category', inverse: true, data: rows.map((item) => `${item.role} (n = ${formatNumber(item.total || 0, 0)})`), axisLabel: { color: '#334155', fontWeight: 500, width: 235, overflow: 'truncate' }, axisTick: { show: false } },
        // Tooltip saat hover: menampilkan rincian 5 kategori masa tunggu asli dari backend beserta persentasenya.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                // Mengambil baris waitStats sesuai indeks batang yang disorot kursor.
                const item = rows[params?.[0]?.dataIndex];
                if (!item) return '';
                // Daftar 5 kategori masa tunggu asli dari backend untuk ditampilkan di tooltip.
                const rawCategories = ['Sebelum Lulus', '<6 bulan', '6–<12 bulan', '≥12 bulan', 'Masa Tunggu Tidak Tersedia'];

                return `${item.role}<br/>${rawCategories.map((category) => `${category}: ${item.counts[category]} (${formatPercentage(item.percentages?.[category] || 0)})`).join('<br/>')}<br/>Total responden: ${item.total}`;
            },
        },
        // Membangun 4 seri batang bertumpuk masa tunggu dari segmentDefs.
        series: segmentDefs.map((seg) => ({
            // Nama segmen.
            name: seg.label,
            // Tipe grafik batang.
            type: 'bar',
            // Grup tumpukan yang sama.
            stack: 'total',
            // Urutan segmen dari kiri (0) ke kanan (3).
            stackOrder: seg.stackOrder,
            // Ketebalan maksimal batang 26px; ubah angka ini untuk mengubah ketebalan batang.
            barMaxWidth: 26,
            // Warna segmen dari segmentDefs.
            itemStyle: { color: seg.color },
            // Label persentase di dalam segmen memakai formatStackPercentageLabel dan warna dari seg.textColor.
            label: { show: true, position: 'inside', formatter: formatStackPercentageLabel, color: seg.textColor, fontWeight: 700, fontSize: 10 },
            // Memetakan jumlah dan persentase masa tunggu per role untuk tiap segmen.
            data: rows.map((item) => {
                // Jumlah alumni pada segmen masa tunggu ini.
                const count = seg.getCount(item);
                // Total responden pada role karier terkait.
                const total = Number(item.total || 0);
                // Persentase segmen terhadap total role karier (1 desimal).
                const pct = total > 0 ? Number(((count / total) * 100).toFixed(1)) : 0;

                return {
                    name: item.role,
                    category: seg.label,
                    value: count,
                    count,
                    total,
                    percentage: pct,
                    role: item.role,
                    axisMax,
                };
            }),
        })),
    };
});

// Menyusun tabel ringkasan Status UMP & Bobot IKU per role karier dari roleStats.
const tableData = computed(() => ({
    columns: [
        { key: 'name', label: 'Role Karier' },
        { key: 'count', label: 'Responden', align: 'right' },
        { key: 'above_count', label: 'Di Atas 1,2× UMP', align: 'right' },
        { key: 'below_count', label: 'Di Bawah 1,2× UMP', align: 'right' },
        { key: 'unavailable_count', label: 'Belum Terbandingkan', align: 'right' },
        { key: 'weighted_score', label: 'Σ Bobot', align: 'right' },
        { key: 'average_weight', label: 'Rata-rata Bobot', align: 'right' },
    ],
    rows: roleStats.value.map((item) => ({
        name: item.role,
        count: formatNumber(item.count, 0),
        above_count: formatNumber(item.above, 0),
        below_count: formatNumber(item.below, 0),
        unavailable_count: formatNumber(item.unavailable, 0),
        weighted_score: formatNumber(item.weightedScore, 2),
        average_weight: formatNumber(item.averageWeight, 2),
    })),
}));

// Menyusun tabel pivot ringkasan distribusi masa tunggu per role karier dari waitStats.
const waitTableData = computed(() => ({
    columns: [
        { key: 'name', label: 'Role Karier' },
        { key: 'total', label: 'Responden', align: 'right' },
        { key: 'before', label: 'Sebelum Lulus', align: 'right' },
        { key: 'under_6', label: '<6 Bulan', align: 'right' },
        { key: 'under_12', label: '6–<12 Bulan', align: 'right' },
        { key: 'over_12', label: '≥12 Bulan', align: 'right' },
        { key: 'unavailable', label: 'Tidak Tersedia', align: 'right' },
    ],
    rows: waitStats.value.map((item) => {
        // Total responden pada role karier terkait.
        const total = Number(item.total || 0);
        // Helper untuk memformat sel masa tunggu: menampilkan jumlah dan persentase, atau '0' jika kosong.
        const fmt = (cat) => {
            // Jumlah alumni pada kategori masa tunggu `cat`.
            const cnt = Number(item.counts?.[cat] || 0);
            // Persentase kategori masa tunggu `cat` dari backend.
            const pct = Number(item.percentages?.[cat] || 0);
            return cnt > 0 ? `${formatNumber(cnt, 0)} (${formatPercentage(pct)})` : '0';
        };

        return {
            name: item.role,
            total: formatNumber(total, 0),
            before: fmt('Sebelum Lulus'),
            under_6: fmt('<6 bulan'),
            under_12: fmt('6–<12 bulan'),
            over_12: fmt('≥12 bulan'),
            unavailable: fmt('Masa Tunggu Tidak Tersedia'),
        };
    }),
}));

// Menyusun kartu narasi ringkas "Kilas Pendapatan, Masa Tunggu, dan Bobot IKU S1" dari summary backend.
const analysis = computed(() => {
    // Total seluruh record alumni yang ditampilkan.
    const totalRecords = records.value.length;
    // Jumlah alumni yang gajinya dapat dibandingkan dengan ambang 1,2x UMP provinsi.
    const comparable = Number(summary.value.comparable_count || 0);
    // Jumlah alumni dengan pendapatan >= 1,2x UMP.
    const above = Number(summary.value.above_threshold_count || 0);
    // Jumlah alumni dengan pendapatan < 1,2x UMP.
    const below = Number(summary.value.below_threshold_count || 0);
    // Jumlah alumni yang datanya belum dapat dibandingkan dengan 1,2x UMP.
    const unavailable = Math.max(0, totalRecords - comparable);
    // Persentase pemenuhan ambang >= 1,2x UMP dari summary backend.
    const pct = summary.value.above_threshold_percentage || 0;

    return {
        title: 'Kilas Pendapatan, Masa Tunggu, dan Bobot IKU S1',
        statusBadge: `${formatPercentage(pct)} di atas ambang`,
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `${formatNumber(totalRecords, 0)} lulusan ditampilkan; ${formatNumber(comparable, 0)} dapat dibandingkan (${formatNumber(above, 0)} di atas, ${formatNumber(below, 0)} di bawah, ${formatNumber(unavailable, 0)} belum), dengan tingkat pemenuhan ambang ${formatPercentage(pct)}.`,
        detail: `Total skor bobot ${formatNumber(summary.value.weighted_score, 2)} dari ${formatNumber(summary.value.valid_respondents, 0)} responden bekerja, berwirausaha, atau studi lanjut (${formatNumber(summary.value.weighted_respondents ?? summary.value.valid_respondents, 0)} berbobot). Baris tanpa bobot tetap ditampilkan agar alasan tidak memenuhi dapat ditelusuri.`,
    };
});

// Menyusun 2 tab visualisasi ('Status UMP' dan 'Masa Tunggu') beserta kolom drill-down alumni masing-masing.
const views = computed(() => [
    {
        key: 'ump-composition',
        chartType: 'stacked_horizontal',
        tabLabel: 'Status UMP',
        title: 'Komposisi Status Pendapatan terhadap 1,2× UMP',
        description: 'Panjang bar menunjukkan jumlah alumni; label segmen menunjukkan persentase dalam role karier.',
        option: umpCompositionOption.value,
        tableData: tableData.value,
        // Tinggi grafik dinamis: minimal 340px, maksimal 620px, bertambah 54px per role; ubah angka ini untuk atur tinggi.
        height: Math.max(340, Math.min(roleStats.value.length * 54 + 110, 620)),
        analysis: analysis.value,
        drillDownColumns: [
            { key: 'nim', label: 'NIM' },
            { key: 'nama', label: 'Nama Alumni' },
            { key: 'nama_prodi', label: 'Program Studi' },
            { key: 'career_category', label: 'Role Karier' },
            { key: 'nama_perusahaan', label: 'Perusahaan / Kampus S2' },
            { key: 'months', label: 'Masa Tunggu' },
            { key: 'salary', label: 'Pendapatan/Gaji' },
            { key: 'ump', label: 'UMP' },
            { key: 'salary_comparison', label: 'Status UMP' },
            { key: 'weight', label: 'Bobot IKU' },
        ],
    },
    {
        key: 'wait-time',
        chartType: 'stacked_horizontal',
        tabLabel: 'Masa Tunggu',
        title: 'Distribusi Masa Tunggu per Role Karier',
        description: 'Panjang bar menunjukkan jumlah alumni; label segmen menunjukkan persentase dalam role karier.',
        option: waitTimeOption.value,
        tableData: waitTableData.value,
        // Tinggi grafik dinamis: minimal 360px, maksimal 650px, bertambah 54px per role; ubah angka ini untuk atur tinggi.
        height: Math.max(360, Math.min(waitStats.value.length * 54 + 120, 650)),
        analysis: analysis.value,
        drillDownColumns: [
            { key: 'nim', label: 'NIM' },
            { key: 'nama', label: 'Nama Alumni' },
            { key: 'nama_prodi', label: 'Program Studi' },
            { key: 'career_category', label: 'Role Karier' },
            { key: 'nama_perusahaan', label: 'Perusahaan / Kampus S2' },
            { key: 'months', label: 'Masa Tunggu' },
            { key: 'salary', label: 'Pendapatan/Gaji' },
            { key: 'ump', label: 'UMP' },
            { key: 'salary_comparison', label: 'Status UMP' },
            { key: 'weight', label: 'Bobot IKU' },
        ],
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu yang merender:
         - Header indikator & switcher tab (Status UMP, Masa Tunggu)
         - Kartu ringkasan / Kilas Indikator (analysis)
         - Area grafik ECharts (stacked horizontal bar) serta event klik (@select) dan reset (@reset)
         - Panel/tabel Data ringkasan per role dan tabel drill-down inline alumni -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="IKU S1"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Slot di atas area grafik ECharts: legenda warna dinamis sesuai tab aktif (view.key). -->
        <template #before-chart="{ view }">
            <div class="mb-3">
                <!-- Legenda Status UMP jika tab aktif adalah Status UMP (Urutan Kiri ke Kanan: Abu-abu -> Merah -> Hijau) -->
                <div
                    v-if="view?.key === 'ump-composition'"
                    class="flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs text-slate-700"
                >
                    <span class="font-bold text-slate-900 pr-3 border-r border-slate-300">Status Pendapatan vs 1,2× UMP:</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#CBD5E1]"></span>
                        <span><strong>Abu-abu:</strong> Belum dapat dibandingkan</span>
                    </span>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#DC2626]"></span>
                        <span><strong>Merah:</strong> Di bawah 1,2× UMP</span>
                    </span>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#0D542B]"></span>
                        <span><strong>Hijau:</strong> Di atas 1,2× UMP (Memenuhi)</span>
                    </span>
                </div>

                <!-- Legenda Masa Tunggu jika tab aktif adalah Masa Tunggu (Urutan Kiri ke Kanan: Abu-abu -> Merah -> Kuning -> Hijau) -->
                <div
                    v-else-if="view?.key === 'wait-time'"
                    class="flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs text-slate-700"
                >
                    <span class="font-bold text-slate-900 pr-3 border-r border-slate-300">Kategori Masa Tunggu:</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#CBD5E1]"></span>
                        <span><strong>Abu-abu:</strong> Belum Tersedia</span>
                    </span>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#DC2626]"></span>
                        <span><strong>Merah:</strong> &ge;12 bulan (Tidak Berbobot)</span>
                    </span>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#D97706]"></span>
                        <span><strong>Kuning:</strong> 6–&lt;12 bulan (Menengah)</span>
                    </span>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-xs bg-[#0D542B]"></span>
                        <span><strong>Hijau:</strong> &lt;6 bulan / Sebelum Lulus (Utama)</span>
                    </span>
                </div>
            </div>
        </template>
    </AnalyticsTabbedContainer>
</template>
