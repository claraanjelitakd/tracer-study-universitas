<script setup>
/**
 * Komponen Grafik Universitas GU06 (Indikator 06): Waktu Mulai Mencari Pekerjaan (Instrumen F3).
 *
 * Jenis visualisasi:
 * - Horizontal Stacked Bar Chart berbasis jumlah alumni pada 3 fase pencarian kerja
 *   (`Sebelum lulus`, `Setelah lulus`, `Tidak mencari kerja`) dengan 4 segmen kanonik masa tunggu.
 *
 * Tab / mode yang tersedia:
 * - Dikelola melalui `AnalyticsTabbedContainer` dengan tab `Rentang Waktu Bertumpuk` (`timing_stacked`),
 *   switcher mode `Grafik` dan `Data`, serta panel Drill-Down Inline alumni.
 *
 * Inti perhitungan:
 * - Mengagregasi jumlah alumni per fase dan segmen masa tunggu (`after_unavailable`, `after_over_12` +
 *   `not_searching`, `after_6_to_12`, serta `after_under_6` + `before_graduation`).
 * - Menghitung persentase tiap segmen terhadap total alumni pada fase terkait dan membulatkan batas
 *   maksimum sumbu X ke kelipatan 10 terdekat.
 */
// Mengimpor helper reaktif `computed` dari Vue agar nilai olahan otomatis diperbarui saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen wadah tab analitik terpadu (menangani tab Grafik, Data Tabel, dan panel Drill-Down).
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor fungsi bantuan grafik dan pemformatan dari `analyticsChartOptions.js`.
import {
    baseOption, // Opsi dasar ECharts (font, grid default, animasi, tooltip dasar).
    escapeHtml, // Membersihkan karakter HTML agar tooltip aman dari XSS.
    formatNumber, // Memformat angka dengan pemisah ribuan/desimal Indonesia.
    formatPercentage, // Memformat angka persentase agar seragam.
    seriesLabel, // Mengambil label utama item seri dari backend.
    seriesMetric, // Mengambil nilai metrik (jumlah alumni) item seri dari backend.
} from '../analyticsChartOptions';

// Mendefinisikan props yang diterima komponen ini dari panel induk `AnalyticsChartsPanel.vue`.
const props = defineProps({
    chart: { type: Object, default: () => ({}) }, // Payload data F3 dari backend (berisi `series`, `records`, `summary`, `timing_stack_groups`, dll).
    selectedLabel: { type: String, default: '' }, // Label kategori yang sedang dipilih untuk cross-filter antar grafik.
    heatmapMode: { type: String, default: 'count' }, // Mode tampilan heatmap jika dipakai oleh kontainer induk.
    loading: { type: Boolean, default: false }, // Status loading dari induk; jika true, grafik menampilkan indikator memuat.
});

// Mendefinisikan event yang dikirim komponen ini ke induk saat pengguna klik batang grafik (`select`) atau reset filter (`reset`).
const emit = defineEmits(['select', 'reset']);

// Mengambil array `series` (daftar rentang waktu mulai mencari kerja F3) dari `props.chart`.
const series = computed(() => props.chart?.series || []);
// Mengambil array `records` (daftar individu alumni responden F3) dari `props.chart` untuk keperluan drill-down.
const records = computed(() => props.chart?.records || []);
// Menghitung total responden valid dari `props.chart.summary.answered_count`, atau panjang `records` jika tidak tersedia.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// Mengambil jumlah alumni yang mulai mencari kerja sebelum kelulusan dari ringkasan backend.
const beforeCount = computed(() => {
    return Number(props.chart?.summary?.before_count || 0);
});

// Mengambil jumlah alumni yang mulai mencari kerja setelah kelulusan dari ringkasan backend.
const afterCount = computed(() => {
    return Number(props.chart?.summary?.after_count || 0);
});

// Mengambil total jawaban F3 sebagai pembagi tunggal seluruh rentang waktu dari ringkasan backend.
const totalTimingCount = computed(() => Number(props.chart?.summary?.response_count || 0));

// Mengambil jumlah alumni yang memilih "Tidak mencari kerja" dari ringkasan backend (0 jika `series` kosong).
const notSearchingCount = computed(() => series.value
    .length > 0 ? Number(props.chart?.summary?.not_searching_count || 0) : 0);

// Mengambil persentase alumni yang mencari kerja sebelum lulus (diformat 1 angka di belakang koma).
const beforePercentage = computed(() => {
    return Number(props.chart?.summary?.before_percentage || 0).toFixed(1);
});

// Mengambil persentase alumni yang mencari kerja setelah lulus (diformat 1 angka di belakang koma).
const afterPercentage = computed(() => {
    return Number(props.chart?.summary?.after_percentage || 0).toFixed(1);
});

// Fungsi pembantu untuk mengekstrak fase, rentang waktu, dan kunci segmen dari item seri backend.
const classifyTimingRange = (item) => {
    return {
        phase: item?.phase || seriesLabel(item), // Fase utama: 'Sebelum lulus', 'Setelah lulus', atau 'Tidak mencari kerja'.
        range: item?.range || '', // Sub-rentang waktu (misal '< 2 bulan', '2–6 bulan', '> 6 bulan').
        segmentKey: item?.segment_key || item?.phase_key || 'unknown', // Kunci segmen kanonik untuk pengelompokan stacked bar.
    };
};

// Mengagregasi data rentang waktu sebelum/setelah lulus serta kategori tidak mencari kerja.
const timingRangeRows = computed(() => {
    if (props.chart?.timing_range_rows) {
        return props.chart.timing_range_rows; // Gunakan data teragregasi langsung dari backend bila sudah disediakan.
    }

    // Urutan baku kategori fase dan rentang waktu yang ditampilkan pada grafik.
    const order = [
        ['Sebelum lulus', '< 2 bulan'],
        ['Sebelum lulus', '2–6 bulan'],
        ['Sebelum lulus', '> 6 bulan'],
        ['Setelah lulus', '< 2 bulan'],
        ['Setelah lulus', '2–6 bulan'],
        ['Setelah lulus', '> 6 bulan'],
        ['Tidak mencari kerja', ''],
    ];
    // Membuat Map awal dengan nilai 0 agar urutan kategori selalu konsisten.
    const grouped = new Map(order.map(([phase, range]) => [`${phase}|${range}`, { phase, range, count: 0 }]));

    // Menjumlahkan metrik setiap item `series` ke kelompok fase|rentang yang sesuai.
    series.value.forEach((item) => {
        const classification = classifyTimingRange(item);
        const key = `${classification.phase}|${classification.range}`;
        if (!grouped.has(key)) grouped.set(key, { ...classification, count: 0 });
        grouped.get(key).count += seriesMetric(item);
    });

    // Menyaring hanya kategori yang terisi (> 0) lalu membentuk label 2 baris dan persentase.
    return [...grouped.values()]
        .filter((item) => item.count > 0)
        .map((item) => ({
            ...item,
            label: item.range ? `${item.phase}\n${item.range}` : item.phase,
            percentage: totalTimingCount.value > 0 ? Number(((item.count / totalTimingCount.value) * 100).toFixed(1)) : 0,
        }));
});

// Konfigurasi ECharts diagram batang vertikal hijau untuk distribusi rentang waktu mulai mencari kerja.
const timingRangeOption = computed(() => ({
    ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts dari `analyticsChartOptions.js`.
    grid: { left: 64, right: 36, top: 28, bottom: 92, containLabel: true }, // Margin area plot; `bottom: 92` memberi ruang untuk label kategori 2 baris.
    // Mengatur sumbu X (horizontal) berupa daftar kategori fase dan rentang waktu.
    xAxis: {
        type: 'category', // Tipe sumbu kategori teks.
        data: timingRangeRows.value.map((item) => item.label), // Sumber label sumbu X dari `timingRangeRows`.
        axisLabel: { color: '#334155', fontWeight: '600', interval: 0, lineHeight: 16 }, // Warna teks kategori (`#334155`); `interval: 0` agar semua label tampil.
    },
    // Mengatur sumbu Y (vertikal) berupa skala persentase alumni 0% - 100%.
    yAxis: {
        type: 'value', // Tipe sumbu angka kontinu.
        max: 100, // Batas atas sumbu Y selalu 100%.
        name: 'Persentase Alumni', // Judul sumbu Y.
        nameLocation: 'middle', // Posisi judul di tengah garis sumbu Y.
        nameGap: 46, // Jarak antara angka skala Y dan teks judul (px).
        axisLabel: { formatter: '{value}%' }, // Menambahkan simbol '%' pada angka skala Y.
        splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu horizontal putus-putus abu-abu muda.
    },
    // Mengatur tooltip HTML kustom saat kursor diarahkan ke batang rentang waktu.
    tooltip: {
        ...baseOption().tooltip, // Mewarisi gaya kotak tooltip dasar.
        trigger: 'axis', // Tooltip muncul saat menyentuh kolom sumbu X.
        axisPointer: { type: 'shadow' }, // Efek sorotan bayangan di belakang batang yang disentuh.
        formatter: (params) => {
            const item = timingRangeRows.value[params[0]?.dataIndex]; // Mengambil data kategori berdasarkan indeks batang.
            return item ? `<strong>${escapeHtml(item.phase)}${item.range ? ` · ${escapeHtml(item.range)}` : ''}</strong><br>Jumlah: <strong>${formatNumber(item.count, 0)} alumni</strong><br>Proporsi: <strong>${formatNumber(item.percentage, 1)}%</strong>` : '';
        },
    },
    // Mengatur seri batang vertikal tunggal.
    series: [{
        name: 'Alumni', // Nama seri ECharts.
        type: 'bar', // Jenis grafik batang vertikal.
        barMaxWidth: 52, // Lebar maksimal batang (px); ubah nilai ini jika ingin batang lebih ramping atau lebar.
        itemStyle: { color: '#0D542B', borderRadius: [5, 5, 0, 0] }, // Warna batang hijau UKDW (`#0D542B`) dengan sudut atas membulat 5px; ganti `color` di sini untuk ubah warna batang.
        data: timingRangeRows.value.map((item) => ({ value: item.percentage, count: item.count, phase: item.phase, range: item.range })), // Data nilai persentase per kategori.
        label: {
            show: true, // Menampilkan angka persentase di atas batang.
            position: 'top', // Posisi label tepat di atas ujung batang.
            formatter: ({ data }) => `${formatNumber(data.value, 1)}%`, // Format angka 1 desimal + '%'.
            color: '#0D542B', // Warna teks label persentase; ubah hex ini untuk mengubah warna angka di atas batang.
            fontWeight: 'bold', // Cetak tebal agar mudah dibaca.
        },
    }],
}));

// Menyusun data tabel ringkas yang mengikuti urutan rentang waktu pada diagram batang.
const timingRangeTable = computed(() => ({
    columns: [
        { key: 'label', label: 'Rentang Waktu Mulai Mencari' }, // Kolom fase & rentang waktu.
        { key: 'count', label: 'Jumlah Alumni', align: 'right' }, // Kolom jumlah alumni rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' }, // Kolom persentase rata kanan.
    ],
    rows: timingRangeRows.value.map((item) => ({
        label: item.range ? `${item.phase} · ${item.range}` : item.phase,
        count: formatNumber(item.count, 0),
        percentage: `${formatNumber(item.percentage, 1)}%`,
    })),
}));

// Definisi 4 segmen kanonik masa tunggu (Abu-abu kiri -> Merah -> Kuning -> Hijau kanan) untuk grafik stacked horizontal.
const timingStackSegments = [
    {
        key: 'unavailable', // Kunci segmen untuk data masa tunggu yang belum tersedia.
        label: 'Masa tunggu tidak tersedia', // Label lengkap untuk tooltip dan tabel.
        shortLabel: 'Belum Tersedia', // Label singkat.
        color: '#CBD5E1', // Warna batang segmen 0 (paling kiri): Abu-abu slate muda; ubah hex ini untuk ganti warna segmen.
        labelColor: '#0F172A', // Warna teks angka di atas batang abu-abu: Slate gelap agar kontras.
        stackOrder: 0, // Urutan tumpukan ke-0 (paling kiri).
        getCount: (group) => Number(group.counts?.['after_unavailable'] || 0), // Mengambil jumlah alumni dari key `after_unavailable`.
    },
    {
        key: 'over_12_or_not_searching', // Kunci segmen untuk masa tunggu >= 12 bulan atau tidak mencari kerja.
        label: '≥12 bulan / Tidak mencari kerja', // Label lengkap untuk tooltip dan tabel.
        shortLabel: '≥12 bulan', // Label singkat.
        color: '#DC2626', // Warna batang segmen 1: Merah (indikator masa tunggu lama); ubah hex ini untuk ganti warna segmen.
        labelColor: '#FFFFFF', // Warna teks angka di atas batang merah: Putih.
        stackOrder: 1, // Urutan tumpukan ke-1.
        getCount: (group) => Number(group.counts?.['after_over_12'] || 0) + Number(group.counts?.['not_searching'] || 0), // Gabungan `after_over_12` dan `not_searching`.
    },
    {
        key: '6_to_12', // Kunci segmen untuk masa tunggu menengah 6-12 bulan.
        label: '6–12 bulan', // Label lengkap untuk tooltip dan tabel.
        shortLabel: '6–<12 bulan (Menengah)', // Label singkat.
        color: '#D97706', // Warna batang segmen 2: Kuning/Amber (menengah); ubah hex ini untuk ganti warna segmen.
        labelColor: '#FFFFFF', // Warna teks angka di atas batang kuning: Putih.
        stackOrder: 2, // Urutan tumpukan ke-2.
        getCount: (group) => Number(group.counts?.['after_6_to_12'] || 0), // Mengambil jumlah alumni dari key `after_6_to_12`.
    },
    {
        key: 'under_6_or_before', // Kunci segmen untuk masa tunggu cepat < 6 bulan atau sebelum lulus.
        label: '<6 bulan / Sebelum Lulus', // Label lengkap untuk tooltip dan tabel.
        shortLabel: '<6 bulan / Sebelum Lulus (Utama)', // Label singkat.
        color: '#0D542B', // Warna batang segmen 3 (paling kanan): Hijau UKDW (target utama); ubah hex ini untuk ganti warna segmen.
        labelColor: '#FFFFFF', // Warna teks angka di atas batang hijau: Putih.
        stackOrder: 3, // Urutan tumpukan ke-3 (paling kanan).
        getCount: (group) => Number(group.counts?.['after_under_6'] || 0) + Number(group.counts?.['before_graduation'] || 0), // Gabungan `after_under_6` dan `before_graduation`.
    },
];

// Fungsi pemformat label persentase di dalam segmen batang agar tidak menumpuk pada segmen yang terlalu sempit.
const formatStackPercentageLabel = ({ data }) => {
    const count = Number(data?.count || 0); // Jumlah alumni pada segmen ini.
    const total = Number(data?.total || 0); // Total alumni pada satu baris fase.
    const percentage = Number(data?.percentage || 0); // Persentase segmen terhadap total baris fase.
    const axisMax = Number(data?.axisMax || 0); // Batas maksimum sumbu X untuk mengukur rasio lebar visual segmen.
    if (!count || percentage < 7) return ''; // Jangan tampilkan label jika kosong atau persentasenya < 7%.

    const widthRatio = axisMax > 0 ? (count / axisMax) : (percentage / 100); // Perkiraan proporsi lebar segmen terhadap lebar penuh sumbu X.

    // Sembunyikan label jika lebar visual segmen terlalu sempit (< 6% lebar grafik) agar teks tidak meluber keluar segmen.
    if (widthRatio < 0.06 || (axisMax >= 40 && count < 3)) {
        return '';
    }

    // Jika segmen cukup lebar (>= 14% lebar grafik dan >= 15% dari total baris), tampilkan persentase beserta rasio (count/total).
    if (widthRatio >= 0.14 && percentage >= 15 && total > 0) {
        return `${formatPercentage(percentage)} (${formatNumber(count, 0)}/${formatNumber(total, 0)})`;
    }

    return formatPercentage(percentage); // Untuk segmen sedang, tampilkan persentasenya saja.
};

// Mengagregasi data menjadi tepat 3 baris fase ('Sebelum lulus', 'Setelah lulus', 'Tidak mencari kerja') dengan panjang batang berbasis jumlah alumni.
const timingStackGroups = computed(() => {
    if (props.chart?.timing_stack_groups) {
        return props.chart.timing_stack_groups; // Gunakan hasil agregasi backend bila tersedia.
    }

    // Daftar kunci segmen legacy untuk inisialisasi jumlah awal 0.
    const legacyKeys = ['before_graduation', 'after_under_6', 'after_6_to_12', 'after_over_12', 'after_unavailable', 'not_searching'];
    const groups = [
        { phase: 'Sebelum lulus', counts: Object.fromEntries(legacyKeys.map((k) => [k, 0])) },
        { phase: 'Setelah lulus', counts: Object.fromEntries(legacyKeys.map((k) => [k, 0])) },
        { phase: 'Tidak mencari kerja', counts: Object.fromEntries(legacyKeys.map((k) => [k, 0])) },
    ];

    // Mengakumulasi metrik setiap item `series` ke kelompok fase yang sesuai.
    series.value.forEach((item) => {
        const classification = classifyTimingRange(item);
        const group = groups.find((candidate) => candidate.phase === classification.phase) || groups[2];
        group.counts[classification.segmentKey] = (group.counts[classification.segmentKey] || 0) + seriesMetric(item);
    });

    return groups;
});

// Konfigurasi ECharts diagram batang horizontal bertumpuk berbasis jumlah alumni (grafik utama yang tampil di tab).
const timingStackedOption = computed(() => {
    const rows = timingStackGroups.value; // Mengambil 3 kelompok fase dari `timingStackGroups`.
    // Menghitung total alumni terbanyak di antara 3 fase, lalu membulatkan batas maksimum sumbu X ke kelipatan 10 terdekat.
    const maxVal = Math.max(1, ...rows.map((group) => Object.values(group.counts).reduce((total, count) => total + count, 0)));
    const axisMax = Math.max(10, Math.ceil(maxVal / 10) * 10);

    return {
        ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts dari `analyticsChartOptions.js`.
        themePalette: timingStackSegments.map((segment) => segment.color), // Menyimpan palet warna segmen ke metadata opsi.
        grid: { left: 24, right: 60, top: 20, bottom: 44, containLabel: true }, // Margin area plot; `bottom: 44` untuk judul sumbu X, `containLabel: true` agar nama fase di kiri tidak terpotong.
        // Mengatur sumbu X (horizontal) berupa jumlah alumni dalam satuan orang.
        xAxis: {
            type: 'value', // Tipe sumbu angka kontinu.
            min: 0, // Mulai dari 0 alumni.
            max: axisMax, // Batas kanan sumbu X otomatis kelipatan 10 di atas nilai tertinggi.
            name: 'Jumlah alumni (orang)', // Judul sumbu X di bagian bawah.
            nameLocation: 'middle', // Posisi judul di tengah sumbu X.
            nameGap: 30, // Jarak judul dari angka skala sumbu X (px).
            nameTextStyle: { color: '#64748B' }, // Warna teks judul sumbu X.
            axisLabel: { formatter: (value) => formatNumber(value, 0), color: '#64748B' }, // Warna & format angka skala sumbu X; ubah `color` di sini untuk mengganti warna angka sumbu X.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus abu-abu muda.
        },
        // Mengatur sumbu Y (vertikal) berupa 3 fase pencarian kerja.
        yAxis: {
            type: 'category', // Tipe sumbu kategori teks.
            inverse: true, // Membalik urutan agar 'Sebelum lulus' (indeks 0) tampil di baris paling atas.
            data: rows.map((group) => group.phase), // Mengambil label fase dari `rows`.
            axisLabel: { color: '#334155', fontWeight: 600, fontSize: 12 }, // Warna & ukuran teks fase di sumbu Y; ubah `color`/`fontSize` di sini.
            axisTick: { show: false }, // Menyembunyikan garis strip kecil pada sumbu Y agar lebih bersih.
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis vertikal utama sumbu Y.
        },
        legend: { show: false }, // Legenda bawaan ECharts disembunyikan karena sudah digantikan legenda HTML kustom di slot `#before-chart`.
        // Mengatur tooltip HTML kustom saat kursor menyentuh salah satu batang fase.
        tooltip: {
            ...baseOption().tooltip, // Mewarisi gaya kotak tooltip dasar.
            trigger: 'axis', // Menampilkan semua segmen pada fase yang disentuh sekaligus.
            axisPointer: { type: 'shadow' }, // Sorotan bayangan di belakang baris fase yang disentuh.
            formatter: (params) => {
                const group = rows[params[0]?.dataIndex]; // Mengambil data fase berdasarkan indeks baris.
                if (!group) return '';

                const total = Object.values(group.counts).reduce((sum, count) => sum + count, 0); // Total alumni pada fase ini.
                const lines = params
                    .filter((param) => Number(param.value) > 0) // Hanya tampilkan segmen yang nilainya > 0.
                    .map((param) => {
                        const count = Number(param.value) || 0;
                        const percentage = total > 0 ? (count / total) * 100 : 0;
                        return `${escapeHtml(param.seriesName)}: <strong>${formatPercentage(percentage)}</strong> (${formatNumber(count, 0)} alumni)`;
                    });

                return `<strong>${escapeHtml(group.phase)}</strong> (Total: ${formatNumber(total, 0)} alumni)<br>${lines.join('<br>')}`;
            },
        },
        // Membentuk 4 seri batang bertumpuk secara otomatis dari array `timingStackSegments`.
        series: timingStackSegments.map((segment) => ({
            name: segment.label, // Nama seri segmen untuk tooltip.
            type: 'bar', // Jenis grafik batang horizontal (karena `yAxis` bertipe `category`).
            stack: 'total', // Menumpuk ke-4 seri dalam satu batang yang sama.
            stackOrder: segment.stackOrder, // Urutan penumpukan dari kiri (0) ke kanan (3).
            barMaxWidth: 30, // Ketebalan maksimal batang dalam pixel; ubah nilai ini jika ingin batang lebih tebal atau ramping.
            itemStyle: { color: segment.color }, // Warna segmen diambil dari `timingStackSegments`; ubah hex di array `timingStackSegments` untuk ganti warna.
            data: rows.map((group) => {
                const count = segment.getCount(group); // Jumlah alumni pada segmen & fase ini.
                const total = Object.values(group.counts).reduce((sum, value) => sum + value, 0); // Total alumni pada fase ini.
                const percentage = total > 0 ? (count / total) * 100 : 0; // Persentase segmen terhadap fase.

                return {
                    name: group.phase, // Nama fase untuk pencocokan seleksi.
                    category: segment.label, // Label kategori segmen untuk drill-down.
                    segmentKey: segment.key, // Kunci segmen kanonik.
                    phase: group.phase, // Fase pencarian kerja.
                    value: count, // Nilai panjang segmen (jumlah alumni).
                    count, // Disimpan untuk formatter label & tooltip.
                    total, // Disimpan untuk formatter label.
                    percentage, // Disimpan untuk formatter label.
                    axisMax, // Disimpan untuk menghitung rasio lebar visual segmen.
                };
            }),
            label: {
                show: true, // Menampilkan persentase di dalam segmen batang.
                position: 'inside', // Posisi label di dalam segmen.
                formatter: formatStackPercentageLabel, // Menggunakan fungsi `formatStackPercentageLabel` agar segmen sempit tidak berhimpitan.
                color: segment.labelColor, // Warna teks label diambil dari `segment.labelColor`.
                fontWeight: 700, // Ketebalan huruf bold.
                fontSize: 10, // Ukuran font label di dalam segmen (px).
            },
        })),
    };
});

// Menyusun data tabel ringkas (tab "Data") mengikuti 4 kategori kanonik masa tunggu per fase pencarian.
const timingStackedTable = computed(() => ({
    columns: [
        { key: 'phase', label: 'Fase Pencarian' }, // Kolom fase pencarian kerja.
        { key: 'segment', label: 'Kategori Masa Tunggu' }, // Kolom kategori segmen masa tunggu.
        { key: 'count', label: 'Jumlah Alumni', align: 'right' }, // Kolom jumlah alumni rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' }, // Kolom persentase rata kanan.
    ],
    rows: timingStackGroups.value.flatMap((group) => {
        const total = Object.values(group.counts).reduce((sum, count) => sum + count, 0);

        return timingStackSegments
            .filter((segment) => segment.getCount(group) > 0) // Hanya tampilkan segmen yang memiliki data (> 0).
            .map((segment) => ({
                phase: group.phase,
                segment: segment.label,
                count: formatNumber(segment.getCount(group), 0),
                percentage: `${formatPercentage(total > 0 ? (segment.getCount(group) / total) * 100 : 0)}`,
            }));
    }),
}));

// -----------------------------------------------------------------------------
// 1. DIVERGING BAR: Posisi Waktu terhadap Kelulusan (Skala Natural Tanpa Tanda +/-)
// -----------------------------------------------------------------------------
// Menyiapkan data untuk grafik batang divergen (kiri = sebelum lulus, kanan = setelah lulus).
const divergingData = computed(() => {
    if (props.chart?.diverging_rows) {
        return props.chart.diverging_rows; // Gunakan data backend jika tersedia.
    }

    return series.value.map((item) => {
        const rawLabel = seriesLabel(item);
        const naturalLabel = item.full_label || item.label || rawLabel;
        const shortLabel = item.short_label || naturalLabel;
        const isBefore = item.phase_key === 'before_graduation'; // Penanda apakah kategori ini sebelum lulus.
        const count = seriesMetric(item);
        const val = count * (isBefore ? -1 : 1); // Nilai negatif mengarah ke kiri (sebelum lulus), positif ke kanan (setelah lulus).
        const selected = !props.selectedLabel || props.selectedLabel === rawLabel;
        return {
            name: rawLabel,
            naturalLabel,
            shortLabel,
            displayLabel: `${shortLabel} (${isBefore ? 'Sebelum' : 'Setelah'})`,
            value: val,
            absoluteValue: count,
            percentage: validResponses.value > 0 ? ((count / validResponses.value) * 100).toFixed(1) : 0,
            itemStyle: {
                color: isBefore ? '#64748B' : '#0D542B', // Abu-abu slate untuk sebelum lulus, hijau UKDW untuk setelah lulus.
                opacity: selected ? 1 : 0.22, // Redupkan batang yang tidak dipilih saat difilter.
                borderRadius: isBefore ? [4, 0, 0, 4] : [0, 4, 4, 0], // Membulatkan ujung luar batang kiri/kanan.
            },
        };
    });
});

// Konfigurasi ECharts untuk grafik batang divergen posisi waktu pencarian kerja terhadap kelulusan.
const divergingOption = computed(() => ({
    ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts.
    grid: { left: 110, right: 36, top: 28, bottom: 48, containLabel: true }, // Margin area plot grafik divergen.
    // Sumbu X menampilkan nilai absolut tanpa tanda minus meskipun batang sebelum lulus mengarah ke kiri.
    xAxis: {
        type: 'value',
        name: 'Jumlah Alumni',
        nameLocation: 'center',
        nameGap: 30,
        axisLabel: { formatter: (value) => Math.abs(value) }, // Menghilangkan tanda negatif pada label sumbu X.
        splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
    },
    // Sumbu Y menampilkan daftar kategori waktu pencarian kerja.
    yAxis: {
        type: 'category',
        data: divergingData.value.map((i) => i.displayLabel),
        axisLabel: {
            fontSize: 12,
            fontWeight: '600',
            color: '#334155', // Warna teks kategori sumbu Y.
        },
    },
    // Tooltip HTML menampilkan nilai absolut dan fase kelulusan.
    tooltip: {
        ...baseOption().tooltip,
        formatter: ({ data }) => `<strong>${escapeHtml(data.naturalLabel)}</strong><br>Jumlah: <strong>${formatNumber(data.absoluteValue, 0)} alumni (${data.percentage}%)</strong><br>Kategori: ${data.value < 0 ? 'Inisiatif sebelum kelulusan' : 'Setelah dinyatakan lulus'}`,
    },
    // Seri batang divergen.
    series: [{
        name: 'Alumni',
        type: 'bar',
        data: divergingData.value,
        label: {
            show: true,
            formatter: ({ data }) => formatNumber(data.absoluteValue, 0), // Tampilkan angka absolut di dalam batang.
            position: 'inside',
            color: '#FFFFFF',
            fontWeight: 'bold',
            fontSize: 11,
        },
    }],
}));

// Menyusun data tabel ringkas untuk visualisasi grafik batang divergen.
const divergingTable = computed(() => ({
    columns: [
        { key: 'naturalLabel', label: 'Rentang Waktu Mulai Mencari' },
        { key: 'timing', label: 'Fase Kelulusan' },
        { key: 'count', label: 'Jumlah Alumni', align: 'right' },
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    rows: divergingData.value.map((item) => ({
        naturalLabel: item.naturalLabel,
        timing: item.value < 0 ? 'Sebelum Kelulusan' : 'Setelah Kelulusan',
        count: formatNumber(item.absoluteValue, 0),
        percentage: `${item.percentage}%`,
    })),
}));

// -----------------------------------------------------------------------------
// 2. BAR CHART: Distribusi Kategori Waktu Mulai (Skala Natural Terurut)
// -----------------------------------------------------------------------------
// Mengurutkan kategori waktu mulai mencari kerja dari jumlah terbanyak ke paling sedikit.
const sortedCategories = computed(() => {
    if (props.chart?.sorted_categories) {
        return props.chart.sorted_categories; // Gunakan data terurut dari backend jika tersedia.
    }

    return [...series.value]
        .map((item) => {
            const rawLabel = seriesLabel(item);
            const naturalLabel = item.full_label || item.label || rawLabel;
            const val = seriesMetric(item);
            const selected = !props.selectedLabel || props.selectedLabel === rawLabel;
            return {
                name: rawLabel,
                naturalLabel,
                value: val,
                percentage: validResponses.value > 0 ? ((val / validResponses.value) * 100).toFixed(1) : 0,
                itemStyle: {
                    color: item.phase_key === 'before_graduation' ? '#64748B' : '#0D542B', // Slate untuk sebelum lulus, hijau UKDW untuk setelah lulus.
                    opacity: selected ? 1 : 0.22,
                    borderRadius: [0, 4, 4, 0],
                },
            };
        })
        .sort((a, b) => b.value - a.value); // Urutkan menurun berdasarkan jumlah alumni.
});

// Konfigurasi ECharts grafik batang horizontal distribusi kategori waktu mulai mencari kerja.
const distributionBarOption = computed(() => {
    const rows = [...sortedCategories.value].reverse(); // Dibalik agar kategori terbanyak tampil di bagian atas sumbu Y.
    return {
        ...baseOption(validResponses.value),
        grid: { left: 160, right: 60, top: 16, bottom: 32, containLabel: true },
        xAxis: { type: 'value', name: 'Jumlah Alumni', splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: {
            type: 'category',
            data: rows.map((i) => i.naturalLabel),
            axisLabel: { fontSize: 11, color: '#334155' },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const item = rows[params[0]?.dataIndex];
                if (!item) return '';
                return `<strong>${escapeHtml(item.naturalLabel)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong><br>Proporsi: <strong>${item.percentage}%</strong>`;
            },
        },
        series: [{
            name: 'Jumlah Alumni',
            type: 'bar',
            barMaxWidth: 24,
            data: rows,
            label: {
                show: true,
                position: 'right',
                formatter: ({ data }) => `${formatNumber(data.value, 0)} (${data.percentage}%)`,
                fontSize: 10,
                color: '#475569',
            },
        }],
    };
});

// Menyusun data tabel untuk grafik distribusi kategori waktu mulai mencari kerja.
const distributionBarTable = computed(() => ({
    columns: [
        { key: 'naturalLabel', label: 'Kategori Waktu Mulai Mencari' },
        { key: 'count', label: 'Jumlah Alumni', align: 'right' },
        { key: 'percentage', label: 'Proporsi', align: 'right' },
    ],
    rows: sortedCategories.value.map((item) => ({
        naturalLabel: item.naturalLabel,
        count: formatNumber(item.value, 0),
        percentage: `${item.percentage}%`,
    })),
}));

// Menyusun konfigurasi `views` untuk dikirim ke komponen `AnalyticsTabbedContainer`.
const views = computed(() => [
    {
        key: 'timing_stacked', // Identifier unik tab grafik batang bertumpuk.
        chartType: 'stacked_horizontal', // Menandai tipe grafik sebagai batang horizontal bertumpuk.
        tabLabel: 'Rentang Waktu Bertumpuk', // Teks label tab.
        title: 'Sebaran rentang waktu mulai mencari pekerjaan', // Judul kartu grafik.
        description: 'Panjang bar menunjukkan jumlah alumni; label segmen menunjukkan persentase dalam fase pencarian kerja.', // Subjudul penjelas.
        option: timingStackedOption.value, // Mengirim konfigurasi ECharts `timingStackedOption`.
        tableData: timingStackedTable.value, // Mengirim data tabel `timingStackedTable` untuk mode "Data".
        height: 380, // Tinggi kanvas grafik dalam pixel; ubah angka `380` ini untuk mengubah tinggi grafik.
        analysis: {
            title: 'Kilas Kesiapan Karir Alumni UKDW', // Judul kartu ringkasan narasi.
            statusBadge: 'Perilaku Kesiapan', // Teks lencana status di kanan kartu ringkasan.
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200', // Kelas warna Tailwind lencana status.
            lead: `Sebanyak ${formatNumber(beforeCount.value, 0)} alumni (${beforePercentage.value}%) mulai mencari kerja sebelum lulus, ${formatNumber(afterCount.value, 0)} alumni (${afterPercentage.value}%) setelah lulus, dan ${formatNumber(notSearchingCount.value, 0)} alumni tidak mencari kerja.`, // Kalimat utama ringkasan dinamis.
            detail: 'Sebelum lulus dan tidak mencari kerja tidak dipecah lagi. Hanya fase setelah lulus yang dibagi menjadi <6 bulan, 6–12 bulan, dan >12 bulan agar keterlambatan masuk kerja terlihat jelas.', // Penjelasan detail pembagian segmen.
            reason: 'Dipilih sebagai Stacked Bar Chart berbasis jumlah agar panjang batang langsung menunjukkan banyaknya alumni dan warna hanya menjelaskan fase atau rentang masa tunggu.', // Alasan metodologis pemilihan jenis grafik.
        },
        // Definisi kolom tabel drill-down alumni yang muncul di bawah grafik saat segmen batang diklik.
        drillDownColumns: [
            { key: 'nama', label: 'Nama Alumni' },
            { key: 'nim', label: 'NIM' },
            { key: 'nama_prodi', label: 'Program Studi' },
            { key: 'nama_perusahaan', label: 'Perusahaan / Tempat Kerja' },
            { key: 'category', label: 'Fase / Rentang Waktu' },
            { key: 'months', label: 'Waktu Tunggu (Bulan)' },
        ],
    },
]);
</script>

<template>
    <!-- Wadah terpadu grafik & tabel: meneruskan `views` dan `records`, serta menyalurkan event klik segmen batang (`@select`) dan reset (`@reset`) ke induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 06"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Slot legenda warna kustom tepat di atas area kanvas grafik agar arti warna segmen langsung terbaca -->
        <template #before-chart="{ view }">
            <div v-if="view?.key === 'timing_stacked'" class="mb-3">
                <div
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
                        <span><strong>Merah:</strong> &ge;12 bulan</span>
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
