<script setup>
/**
 * Komponen Grafik Universitas GU08 (Indikator 08): Waktu Memperoleh Pekerjaan (Instrumen F502 / F506).
 *
 * Jenis visualisasi:
 * - Multi-Line Quartile Chart (3 garis statistik: Kuartil 1 Q1, Median Q2, dan Kuartil 3 Q3) per program studi.
 *
 * Tab / mode yang tersedia:
 * - Dikelola melalui `AnalyticsTabbedContainer` dengan tab `Waktu Tunggu per Prodi` (`prodi_quartiles`),
 *   switcher mode `Grafik` dan `Data`, serta panel Drill-Down Inline alumni.
 *
 * Inti perhitungan:
 * - Mengelompokkan data waktu tunggu (bulan) per program studi, menyaring nilai valid >= 0, lalu
 *   menghitung Q1 (persentil ke-25), Median/Q2 (persentil ke-50), Q3 (persentil ke-75) dengan interpolasi
 *   linear, serta Rentang Interkuartil (`IQR = Q3 - Q1`).
 * - Garis Q1/Q3 dan kolom kuartil pada tabel hanya ditampilkan untuk prodi dengan sampel `n >= 4`.
 * - Program studi diurutkan dari median tercepat ke terlama (jika sama, jumlah responden terbanyak lebih dulu).
 */
// Mengimpor helper reaktif `computed` dari Vue agar data olahan otomatis diperbarui saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen wadah tab analitik terpadu (menangani tab Grafik, Data Tabel, dan panel Drill-Down).
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor fungsi bantuan grafik dan pemformatan dari `analyticsChartOptions.js`.
import {
    analyticsColors, // Aturan warna bersama semua grafik.
    baseOption, // Opsi dasar ECharts (font, grid default, animasi, tooltip dasar).
    escapeHtml, // Membersihkan karakter HTML agar tooltip aman dari XSS.
    formatNumber, // Memformat angka dengan pemisah ribuan/desimal Indonesia.
} from '../analyticsChartOptions';

// Mendefinisikan props yang diterima komponen ini dari panel induk `AnalyticsChartsPanel.vue`.
const props = defineProps({
    chart: { type: Object, default: () => ({}) }, // Payload data waktu tunggu dari backend (berisi `records`, `summary`, dan `prodi_stats`).
    selectedLabel: { type: String, default: '' }, // Label program studi yang sedang dipilih untuk cross-filter.
    heatmapMode: { type: String, default: 'count' }, // Mode tampilan heatmap jika dipakai oleh kontainer induk.
    loading: { type: Boolean, default: false }, // Status loading dari induk; jika true, grafik menampilkan indikator memuat.
});

// Mendefinisikan event yang dikirim komponen ini ke induk saat pengguna klik titik grafik (`select`) atau reset filter (`reset`).
const emit = defineEmits(['select', 'reset']);

// Mengambil array `records` (daftar individu alumni dengan data waktu tunggu dalam bulan) dari `props.chart`.
const records = computed(() => props.chart?.records || []);
// Mengambil median (Q2) masa tunggu tingkat universitas dari `props.chart.summary.median_months` (satuan bulan).
const medianMonths = computed(() => props.chart?.summary?.median_months || 0);
// Mengambil kuartil pertama (Q1 / 25% tercepat) tingkat universitas dari `props.chart.summary.p25_months`.
const p25Months = computed(() => props.chart?.summary?.p25_months || 0);
// Mengambil kuartil ketiga (Q3 / 75% ambang atas) tingkat universitas dari `props.chart.summary.p75_months`.
const p75Months = computed(() => props.chart?.summary?.p75_months || 0);

/**
 * Fungsi kalkulasi kuartil (Q1, Q2/Median, Q3, dan IQR) untuk deret nilai numerik
 */
const calculateQuartiles = (values) => {
    // Jika array kosong/null, kembalikan seluruh metrik bernilai 0 agar grafik tidak error.
    if (!values || !values.length) {
        return { q1: 0, median: 0, q3: 0, iqr: 0, min: 0, max: 0 };
    }
    // Menyaring hanya angka valid (>= 0) lalu mengurutkannya dari terkecil ke terbesar untuk perhitungan persentil.
    const sorted = [...values].filter((v) => Number.isFinite(v) && v >= 0).sort((a, b) => a - b);
    if (!sorted.length) {
        return { q1: 0, median: 0, q3: 0, iqr: 0, min: 0, max: 0 };
    }

    // Fungsi internal untuk menghitung nilai persentil ke-p menggunakan interpolasi linear.
    const percentile = (p) => {
        const index = (p / 100) * (sorted.length - 1); // Posisi indeks pecahan pada array terurut.
        const lower = Math.floor(index); // Indeks bawah terdekat.
        const upper = Math.ceil(index); // Indeks atas terdekat.
        const weight = index - lower; // Bobot interpolasi di antara indeks bawah dan atas.
        if (lower === upper) return sorted[lower]; // Jika pas di satu indeks, langsung ambil nilainya.
        return sorted[lower] * (1 - weight) + sorted[upper] * weight; // Interpolasi linear antara dua nilai terdekat.
    };

    const q1 = Number(percentile(25).toFixed(1)); // Kuartil 1 (persentil ke-25), dibulatkan 1 desimal.
    const median = Number(percentile(50).toFixed(1)); // Median / Kuartil 2 (persentil ke-50), dibulatkan 1 desimal.
    const q3 = Number(percentile(75).toFixed(1)); // Kuartil 3 (persentil ke-75), dibulatkan 1 desimal.
    const iqr = Number(Math.max(q3 - q1, 0).toFixed(1)); // Rentang Interkuartil (Q3 - Q1) untuk mengukur sebaran data.
    const min = sorted[0]; // Nilai waktu tunggu tercepat.
    const max = sorted[sorted.length - 1]; // Nilai waktu tunggu terlama.

    return { q1, median, q3, iqr, min, max }; // Mengembalikan objek metrik kuartil lengkap.
};

// Mengelompokkan data `records` per program studi dan menghitung metrik kuartilnya; jika backend sudah mengirim `prodi_stats`, langsung pakai data tersebut.
const prodiStats = computed(() => {
    if (props.chart?.prodi_stats) {
        return props.chart.prodi_stats; // Gunakan hasil agregasi langsung dari backend bila tersedia.
    }

    const prodiMap = new Map(); // Peta sementara untuk menampung array `months` per nama program studi.
    records.value.forEach((record) => {
        const prodi = record.nama_prodi || 'Tanpa prodi'; // Nama program studi dari record alumni.
        const val = Number(record.months); // Lama waktu tunggu kerja dalam bulan.
        if (Number.isFinite(val) && val >= 0) {
            if (!prodiMap.has(prodi)) {
                prodiMap.set(prodi, []);
            }
            prodiMap.get(prodi).push(val); // Masukkan nilai bulan ke kelompok prodi terkait.
        }
    });

    const list = []; // Daftar hasil statistik kuartil per prodi.
    prodiMap.forEach((vals, prodi) => {
        const q = calculateQuartiles(vals); // Hitung Q1, median, Q3, IQR untuk prodi ini.
        list.push({
            prodi, // Nama program studi.
            count: vals.length, // Jumlah sampel responden pada prodi ini.
            q1: q.q1, // Kuartil 1.
            median: q.median, // Median (Q2).
            q3: q.q3, // Kuartil 3.
            iqr: q.iqr, // Rentang Interkuartil.
            min: q.min, // Waktu tunggu minimum.
            max: q.max, // Waktu tunggu maksimum.
        });
    });

    // Mengurutkan program studi dari median tercepat ke terlama (jika sama, prodi dengan sampel lebih banyak diutamakan).
    return list.sort((a, b) => a.median - b.median || b.count - a.count);
});

// -----------------------------------------------------------------------------
// LINE & RANGE CHART: Waktu Tunggu per Prodi dengan Kuartil Q1, Q2 (Median), dan Q3
// -----------------------------------------------------------------------------
// Menyusun konfigurasi ECharts Multi-Line Chart untuk membandingkan Q1, Median (Q2), dan Q3 antar program studi.
const prodiChartOption = computed(() => {
    const data = prodiStats.value; // Mengambil daftar statistik kuartil per prodi yang sudah terurut.
    // Membentuk label sumbu X berisi nama program studi dan jumlah sampel `(n=...)` dalam 2 baris (`\n`).
    const labels = data.map((item) => `${item.prodi}\n(n=${item.count})`);

    // Membentuk array titik data untuk masing-masing garis seri kuartil; properti `name` dan `prodi` dipakai saat event klik/tooltip.
    // Kuartil Q1/Q3 hanya ditampilkan untuk prodi dengan sampel >= 4 agar kuartil bermakna secara statistik.
    const q1Values = data.map((item) => ({ value: item.count >= 4 ? item.q1 : null, name: item.prodi, prodi: item.prodi, category: 'Q1' }));
    const medianValues = data.map((item) => {
        const nearUpper = item.count >= 4 && (item.q3 - item.median) <= 0.8;
        return {
            value: item.median,
            name: item.prodi,
            prodi: item.prodi,
            category: 'Median',
            label: nearUpper ? { position: 'right', distance: 6 } : { position: 'top', distance: 6 },
        };
    });
    const q3Values = data.map((item) => ({ value: item.count >= 4 ? item.q3 : null, name: item.prodi, prodi: item.prodi, category: 'Q3' }));

    return {
        ...baseOption(records.value.length), // Mewarisi konfigurasi dasar ECharts dari `analyticsChartOptions.js`.
        // Mengatur legenda 3 garis kuartil di bagian paling atas tengah kanvas.
        legend: {
            data: ['Kuartil 1 (Q1: 25% Tercepat)', 'Median (Q2: Titik Tengah)', 'Kuartil 3 (Q3: 75% Ambang Atas)'], // Harus sama persis dengan properti `name` pada masing-masing objek di `series`.
            top: 0, // Posisi legenda menempel di tepi atas kanvas (px).
            left: 'center', // Posisi legenda rata tengah secara horizontal.
            icon: 'circle', // Bentuk ikon penanda di legenda berupa lingkaran.
            textStyle: { color: '#334155', fontSize: 11, fontWeight: 600 }, // Gaya teks legenda; ubah `color` atau `fontSize` di sini jika ingin menyesuaikan tampilan legenda.
        },
        // Mengatur margin area plot grafik; `bottom: 95` sengaja besar agar label nama prodi yang dimiringkan 30 derajat tidak terpotong.
        grid: { left: 16, right: 32, top: 40, bottom: 95, containLabel: true },
        // Mengatur sumbu X (horizontal) berupa daftar nama program studi.
        xAxis: {
            type: 'category', // Tipe sumbu kategori teks.
            data: labels, // Data label prodi 2 baris dari `labels`.
            axisLabel: {
                color: '#334155', // Warna teks nama prodi pada sumbu X; ubah kode hex ini untuk mengganti warna label prodi.
                fontSize: 11, // Ukuran font nama prodi (px).
                interval: 0, // Memaksa seluruh nama prodi tampil semua tanpa ada yang dilompati otomatis.
                rotate: 30, // Memiringkan label 30 derajat agar nama prodi panjang tidak saling bertabrakan.
                margin: 22, // Jarak antara garis sumbu X dan teks label yang dimiringkan (px).
                lineHeight: 14, // Jarak antarbaris antara nama prodi dan `(n=...)`.
            },
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis utama sumbu X (abu-abu hijau lembut).
        },
        // Mengatur sumbu Y (vertikal) sebagai skala waktu tunggu dalam bulan.
        yAxis: {
            type: 'value', // Tipe sumbu angka kontinu.
            min: 0, // Batas bawah sumbu Y selalu mulai dari 0 bulan.
            name: 'Waktu Tunggu (Bulan)', // Judul sumbu Y di bagian atas sumbu vertikal.
            axisLabel: { color: '#64748B' }, // Warna angka skala bulan pada sumbu Y; ganti kode hex di sini untuk mengubah warnanya.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu horizontal putus-putus abu-abu muda.
        },
        // Mengatur tooltip HTML kustom yang muncul saat kursor diarahkan ke titik prodi mana pun.
        tooltip: {
            ...baseOption().tooltip, // Mewarisi gaya dasar tooltip dari `analyticsChartOptions.js`.
            trigger: 'axis', // Memicu tooltip untuk seluruh seri (Q1, Q2, Q3) sekaligus pada prodi yang disentuh.
            formatter: (params) => {
                const item = data[params[0]?.dataIndex ?? 0] || {}; // Mengambil objek statistik lengkap prodi berdasarkan indeks titik yang disentuh.
                if (Number(item.count || 0) < 4) {
                    return `<strong>${escapeHtml(item.prodi)}</strong> (n=${item.count})<br>` +
                        `Median (Q2): <strong class="text-emerald-400">${formatNumber(item.median, 1)} bulan</strong><br>` +
                        `<span style="color:#94A3B8;">Kuartil (Q1/Q3/IQR) tidak ditampilkan karena jumlah responden (n=${item.count}) &lt; 4.</span>`;
                }
                const q1Dist = (item.median - item.q1).toFixed(1); // Selisih jarak dari Q1 ke Median.
                const q3Dist = (item.q3 - item.median).toFixed(1); // Selisih jarak dari Median ke Q3.
                return `<strong>${escapeHtml(item.prodi)}</strong> (n=${item.count})<br>` +
                    `Median (Q2): <strong class="text-emerald-400">${formatNumber(item.median, 1)} bulan</strong><br>` +
                    `Kuartil 1 (Q1): <strong>${formatNumber(item.q1, 1)} bulan</strong> (jarak ke median: ${q1Dist} bln)<br>` +
                    `Kuartil 3 (Q3): <strong>${formatNumber(item.q3, 1)} bulan</strong> (jarak ke median: ${q3Dist} bln)<br>` +
                    `Rentang Interkuartil (IQR): <strong>${formatNumber(item.iqr, 1)} bulan</strong>`;
            },
        },
        // Mengatur 3 seri grafik garis: Q1 (bawah), Median Q2 (tengah/utama), dan Q3 (atas).
        series: [
            {
                name: 'Kuartil 1 (Q1: 25% Tercepat)', // Nama seri Q1 (harus cocok dengan `legend.data`).
                type: 'line', // Jenis grafik garis.
                data: q1Values, // Sumber data titik Q1 per prodi.
                itemStyle: { color: analyticsColors.scaleFour }, // Warna titik simpul Q1 (hijau lembut). Ganti hex di sini untuk ubah warna titik Q1.
                lineStyle: { width: 2, type: 'dashed', color: analyticsColors.scaleFour }, // Garis putus-putus ketebalan 2px warna hijau lembut; ubah `color`/`width` di sini.
                symbol: 'circle', // Bentuk titik simpul lingkaran.
                symbolSize: 6, // Ukuran diameter titik simpul Q1 (px).
                label: {
                    show: true, // Tampilkan angka Q1 di dekat titik.
                    position: 'bottom', // Letakkan label Q1 di bawah titik agar tidak bertabrakan dengan label Median.
                    distance: 5, // Jarak label dari titik (px).
                    color: '#64748B', // Warna teks label Q1; ganti hex di sini untuk ubah warna teks Q1.
                    fontSize: 10, // Ukuran font label Q1 (px).
                    textBorderColor: '#FFFFFF',
                    textBorderWidth: 3,
                    formatter: ({ value }) => (value === null || value === undefined ? '' : `Q1: ${formatNumber(value, 1)}`), // Format teks label titik Q1.
                },
                labelLayout: { hideOverlap: true },
            },
            {
                name: 'Median (Q2: Titik Tengah)', // Nama seri utama Median Q2.
                type: 'line', // Jenis grafik garis.
                data: medianValues, // Sumber data titik Median per prodi.
                itemStyle: { color: '#1E6B37' }, // Warna titik simpul Median: Hijau UKDW. Ganti hex di sini untuk ubah warna titik Median.
                lineStyle: { width: 3.5, color: '#1E6B37' }, // Garis solid paling tebal (3.5px) agar Median menjadi fokus visual utama.
                symbol: 'circle', // Bentuk titik simpul lingkaran.
                symbolSize: 9, // Ukuran titik simpul lebih besar (9px) dibanding Q1/Q3 agar menonjol.
                label: {
                    show: true, // Tampilkan angka Median di atas atau kanan titik.
                    position: 'top', // Posisi default di atas titik simpul (di-override ke 'right' bila dekat Q3).
                    color: '#1E6B37', // Warna teks label Median: Hijau UKDW.
                    fontWeight: 700, // Cetak tebal agar menonjol.
                    fontSize: 11, // Ukuran font label Median (px).
                    textBorderColor: '#FFFFFF',
                    textBorderWidth: 3,
                    formatter: ({ value }) => `${formatNumber(value, 1)} bln`, // Format teks label Median.
                },
                labelLayout: { hideOverlap: true },
            },
            {
                name: 'Kuartil 3 (Q3: 75% Ambang Atas)', // Nama seri Q3.
                type: 'line', // Jenis grafik garis.
                data: q3Values, // Sumber data titik Q3 per prodi.
                itemStyle: { color: analyticsColors.scaleThree }, // Warna titik simpul Q3 (hijau sedang). Ganti hex di sini untuk ubah warna titik Q3.
                lineStyle: { width: 2, type: 'dotted', color: analyticsColors.scaleThree }, // Garis bertitik (dotted) ketebalan 2px warna hijau sedang.
                symbol: 'circle', // Bentuk titik simpul lingkaran.
                symbolSize: 6, // Ukuran diameter titik simpul Q3 (px).
                label: {
                    show: true, // Tampilkan angka Q3 di atas titik.
                    position: 'top', // Letakkan label di atas titik simpul Q3.
                    distance: 5,
                    color: '#475569', // Warna teks label Q3; ganti hex di sini untuk ubah warna teks Q3.
                    fontSize: 10, // Ukuran font label Q3 (px).
                    textBorderColor: '#FFFFFF',
                    textBorderWidth: 3,
                    formatter: ({ value }) => (value === null || value === undefined ? '' : `Q3: ${formatNumber(value, 1)}`), // Format teks label titik Q3.
                },
                labelLayout: { hideOverlap: true },
            },
        ],
    };
});

// Menyusun data tabel ringkas (tab "Data") untuk sebaran kuartil waktu tunggu kerja per program studi.
const prodiTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' }, // Kolom nama program studi.
        { key: 'q1', label: 'Kuartil 1 (Q1)', align: 'right' }, // Kolom Q1 rata kanan.
        { key: 'median', label: 'Median (Q2)', align: 'right' }, // Kolom Median rata kanan.
        { key: 'q3', label: 'Kuartil 3 (Q3)', align: 'right' }, // Kolom Q3 rata kanan.
        { key: 'iqr', label: 'Rentang Interkuartil (IQR)', align: 'right' }, // Kolom IQR rata kanan.
        { key: 'count', label: 'Responden (n)', align: 'right' }, // Kolom jumlah sampel responden prodi.
    ],
    rows: prodiStats.value.map((item) => ({
        prodi: item.prodi, // Nama program studi.
        q1: item.count >= 4 ? `${formatNumber(item.q1, 1)} bln` : '-', // Nilai Q1 (hanya untuk n >= 4).
        median: `${formatNumber(item.median, 1)} bln`, // Nilai Median dengan satuan bulan.
        q3: item.count >= 4 ? `${formatNumber(item.q3, 1)} bln` : '-', // Nilai Q3 (hanya untuk n >= 4).
        iqr: item.count >= 4 ? `${formatNumber(item.iqr, 1)} bln` : '-', // Nilai IQR (hanya untuk n >= 4).
        count: formatNumber(item.count, 0), // Jumlah responden valid prodi.
    })),
}));

// Menyusun konfigurasi `views` untuk dikirim ke `AnalyticsTabbedContainer`.
const views = computed(() => [
    {
        key: 'prodi_quartiles', // Identifier unik tab grafik kuartil prodi.
        chartType: 'quartile_line', // Penanda tipe grafik garis kuartil.
        tabLabel: 'Waktu Tunggu per Prodi', // Teks label tab.
        title: 'Sebaran waktu memperoleh pekerjaan per program studi', // Judul kartu grafik.
        description: 'Visualisasi median (Q2) disertai kuartil bawah (Q1) dan kuartil atas (Q3) untuk memperlihatkan dispersi dan jarak serapan kerja ke median.', // Subjudul penjelas.
        option: prodiChartOption.value, // Mengirim konfigurasi ECharts `prodiChartOption`.
        tableData: prodiTable.value, // Mengirim data tabel `prodiTable` untuk mode "Data".
        height: 420, // Tinggi kanvas grafik dalam pixel; ubah angka `420` ini jika ingin grafik lebih tinggi atau lebih pendek.
        analysis: {
            title: 'Kilas Dispersi Waktu Tunggu Alumni UKDW', // Judul kartu ringkasan narasi.
            statusBadge: 'Sebaran Kuartil Terpadu', // Teks lencana status di kanan kartu ringkasan.
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200', // Kelas warna Tailwind lencana status.
            lead: `Pada tingkat universitas, median masa tunggu alumni adalah ${formatNumber(medianMonths.value, 1)} bulan dengan rentang interkuartil Q1 sebesar ${formatNumber(p25Months.value, 1)} bulan dan Q3 sebesar ${formatNumber(p75Months.value, 1)} bulan.`, // Narasi utama tingkat universitas.
            // Fungsi IIFE untuk menghitung otomatis kisaran IQR tersempit dan terlebar antar prodi sebagai kalimat detail.
            detail: (() => {
                const stats = prodiStats.value.filter((p) => p.count > 0);
                if (stats.length === 0) return 'Data waktu tunggu antarprogram studi sedang dihimpun.';
                const minIqr = Math.min(...stats.map((s) => s.iqr)); // IQR terkecil di antara semua prodi.
                const maxIqr = Math.max(...stats.map((s) => s.iqr)); // IQR terbesar di antara semua prodi.
                const sortedByIqr = [...stats].sort((a, b) => b.iqr - a.iqr); // Urutkan dari IQR terbesar.
                const widest = sortedByIqr.slice(0, 2); // Ambil 2 prodi dengan dispersi terlebar.
                const widestText = widest.map((w) => `${w.prodi} ${formatNumber(w.iqr, 1)}`).join(' dan ');
                return `Rentang interkuartil (IQR) program studi berada pada kisaran ${formatNumber(minIqr, 1)} sampai ${formatNumber(maxIqr, 1)} bulan, dengan dispersi terlebar tercatat pada ${widestText} bulan. Jarak antarkuartil mencerminkan variasi dinamika transisi lulusan sebelum memperoleh pekerjaan.`;
            })(),
        },
        // Definisi kolom tabel drill-down alumni yang muncul di bawah grafik saat titik prodi diklik.
        drillDownColumns: [
            { key: 'nama', label: 'Nama Alumni' },
            { key: 'nim', label: 'NIM' },
            { key: 'nama_prodi', label: 'Program Studi' },
            { key: 'nama_perusahaan', label: 'Perusahaan / Tempat Kerja' },
            { key: 'months', label: 'Waktu Tunggu (Bulan)' },
        ],
    },
]);
</script>

<template>
    <!-- Wadah terpadu grafik & tabel: meneruskan `views` dan `records`, serta menyalurkan event klik titik prodi (`@select`) dan reset (`@reset`) ke induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 08"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
