<script setup>
/**
 * Komponen Indikator GU09 (Indikator 09): Lamaran, Respons, dan Wawancara (F6, F7, F7a).
 *
 * Jenis visualisasi:
 * - Grafik batang bertumpuk 100% horizontal (Pipeline per Prodi).
 * - Grafik batang bertumpuk 2-bar (Konversi Tahapan Rekrutmen).
 * - Grafik batang horizontal (Median Pipeline Universitas).
 * - Tabel pivot hubungan F6 vs F7, F7 vs F7a, dan F6 vs F7a.
 *
 * Tab yang tersedia di AnalyticsTabbedContainer:
 * 1. Pipeline per Prodi
 * 2. Konversi Tahapan
 * 3. Median Universitas
 * 4. Pivot Lamaran vs Respons
 * 5. Pivot Respons vs Wawancara
 * 6. Pivot Lamaran vs Wawancara
 *
 * Inti perhitungan:
 * Menghitung proporsi 100% stacked bar dari median F6/F7/F7a per prodi, rasio konversi
 * berbobot antar-tahap, median agregat universitas, serta statistik korelasi Spearman
 * dan regresi linier OLS pada tabel/scatter pendukung.
 */
// Mengimpor fungsi computed dari Vue untuk menghitung nilai turunan reaktif.
import { computed } from 'vue';
// Mengimpor kontainer tab analitik standar untuk merender grafik, tabel data, dan kartu analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor helper konfigurasi dasar ECharts dan pemformat angka/teks dari modul bersama.
import {
    // Mengimpor fungsi opsi dasar ECharts (font, animasi, tooltip default).
    baseOption,
    // Mengimpor fungsi sanitasi HTML agar karakter khusus di tooltip aman dirender.
    escapeHtml,
    // Mengimpor pemformat angka ribuan/desimal lokal Indonesia.
    formatNumber,
    // Mengimpor helper pembaca label kategori dari objek item seri.
    seriesLabel,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data dari komponen induk.
const props = defineProps({
    // Objek data pipeline lamaran dari backend (prodi_pipeline, conversion_stages, series, scatter, relation_tables, alumni_list).
    chart: { type: Object, default: () => ({}) },
    // Label kategori atau prodi yang sedang dipilih pengguna untuk cross-filtering.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap jika diteruskan oleh kontainer induk.
    heatmapMode: { type: String, default: 'count' },
    // Penanda status loading saat data sedang dimuat.
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering dan reset filter.
const emit = defineEmits(['select', 'reset']);

// Mengambil data scatter plot hubungan jumlah lamaran (F6) dan respons perusahaan (F7).
const scatter1 = computed(() => props.chart?.scatter_applications_responses || {});
// Mengambil data scatter plot hubungan respons perusahaan (F7) dan undangan wawancara (F7a).
const scatter2 = computed(() => props.chart?.scatter_responses_interviews || {});
// Mengambil data rasio konversi tahapan rekrutmen dari payload backend.
const conversion = computed(() => props.chart?.conversion_stages || {});
// Mengambil data seri ringkasan median tahapan lamaran tingkat universitas.
const series = computed(() => props.chart?.series || []);
// Mengambil daftar catatan responden individu dari payload backend.
const records = computed(() => props.chart?.records || []);
// Mengambil daftar lengkap alumni beserta nilai F6, F7, dan F7a untuk tabel dan ekspor.
const alumniList = computed(() => props.chart?.alumni_list || []);
// Mengambil total responden valid dari summary backend, atau panjang records sebagai cadangan.
const validResponses = computed(() => props.chart?.summary?.answered_count || props.chart?.summary?.response_count || records.value.length);

// Menyusun baris data alumni terpadu tanpa duplikasi kolom untuk kebutuhan tabel dan ekspor Excel.
const enrichedRows = computed(() => {
    const list = alumniList.value;
    // Jika alumniList tersedia, petakan 7 field kanonik per alumni; jika kosong, fallback ke records.
    if (list && list.length > 0) {
        return list.map((a) => ({
            nim: a.nim,
            nama: a.nama,
            nama_prodi: a.nama_prodi,
            ipk: a.ipk,
            f6: a.f6,
            f7: a.f7,
            f7a: a.f7a,
        }));
    }

    return records.value;
});

/**
 * Mendispersikan koordinat titik diskrit yang bertumpuk pada koordinat bulat yang sama
 * menggunakan algoritma Sunflower / Fermat spiral (radius r <= 0.32).
 */
function applyClusterJitter(points, xKey = 'f6', yKey = 'f7') {
    // Kembalikan array kosong jika tidak ada titik data.
    if (!points || !points.length) return [];

    // Mengelompokkan indeks titik berdasarkan koordinat bulat asli (rawX, rawY) agar titik bertumpuk bisa dideteksi.
    const groups = {};
    points.forEach((pt, idx) => {
        const rawX = Number(pt[xKey] ?? pt.value?.[0] ?? 0);
        const rawY = Number(pt[yKey] ?? pt.value?.[1] ?? 0);
        const key = `${rawX},${rawY}`;
        if (!groups[key]) groups[key] = [];
        groups[key].push(idx);
    });

    // Menyebar koordinat tiap titik dalam kelompok yang sama membentuk pola spiral Fermat agar tidak saling menutupi.
    return points.map((pt, idx) => {
        const rawX = Number(pt[xKey] ?? pt.value?.[0] ?? 0);
        const rawY = Number(pt[yKey] ?? pt.value?.[1] ?? 0);
        const key = `${rawX},${rawY}`;
        const group = groups[key] || [idx];
        const count = group.length;
        const posInGroup = group.indexOf(idx);

        let jx = 0;
        let jy = 0;
        if (count > 1) {
            // Golden angle dispersion: theta = i * 137.507764 deg (2.399963 rad).
            // Radius dibatasi maksimum 0.32 agar titik tidak melompat ke koordinat bilangan bulat berikutnya.
            const maxRadius = Math.min(0.32, 0.08 + (count * 0.01));
            const r = maxRadius * Math.sqrt((posInGroup + 0.5) / count);
            const theta = posInGroup * 2.399963;
            jx = r * Math.cos(theta);
            jy = r * Math.sin(theta);
        }

        // Mengembalikan titik beserta koordinat asli (rawX, rawY) untuk tooltip dan koordinat tergeser (value) untuk plot.
        return {
            ...pt,
            rawX,
            rawY,
            value: [
                Number((rawX + jx).toFixed(3)),
                Number((rawY + jy).toFixed(3)),
            ],
        };
    });
}

// -----------------------------------------------------------------------------
// 1. LINE CHART: Tahapan Lamaran per Program Studi (Gambar 4.7 Laporan Resmi)
// Data pipeline per program studi dan nilai median dihitung secara terpusat oleh backend.
// -----------------------------------------------------------------------------
// Mengambil array data pipeline rekrutmen per program studi dari backend.
const prodiPipelineData = computed(() => {
    if (props.chart?.prodi_pipeline && props.chart.prodi_pipeline.length > 0) {
        return props.chart.prodi_pipeline;
    }

    return [];
});

// -----------------------------------------------------------------------------
// STACKED BAR: Pipeline Rekrutmen per Prodi (100% Horizontal Stacked)
// Mengamati proporsi proses seleksi kerja: Mengirim Lamaran -> Direspons -> Diwawancara.
// - Merah (#B91C1C): Mengirim Lamaran (F6)
// - Kuning (#EAB308): Direspons (F7)
// - Hijau (#0D542B): Diwawancara (F7a)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts grafik batang bertumpuk 100% horizontal untuk pipeline rekrutmen per program studi.
const pipelineStackedBarOption = computed(() => {
    // Daftar data pipeline per prodi dari backend.
    const list = prodiPipelineData.value;
    // Urutan label 3 tahap rekrutmen pada legenda dan seri.
    const categories = ['Mengirim Lamaran', 'Direspons', 'Diwawancara'];
    // Kunci field nilai median/jumlah pada payload prodi_pipeline backend.
    const stageKeys = ['dilamar', 'merespon', 'wawancara'];
    // Warna batang tiap tahap: Merah (#B91C1C), Kuning Emas (#EAB308), Hijau UKDW (#0D542B). Ubah di baris ini untuk mengganti warna tahap.
    const colors = ['#B91C1C', '#EAB308', '#0D542B'];
    // Warna teks persentase di dalam segmen batang (teks gelap #1E293B di atas kuning agar kontras terbaca).
    const labelColors = ['#FFFFFF', '#1E293B', '#FFFFFF'];
    // Menghitung total gabungan 3 tahap per prodi untuk penyebut proporsi 100% stacked bar.
    const rows = list.map((item) => {
        const total = Number(item.dilamar || 0) + Number(item.merespon || 0) + Number(item.wawancara || 0);

        return { ...item, total };
    });

    // Fungsi helper memformat angka bulat ke atas.
    const fmtCount = (val) => {
        if (val === null || val === undefined) return '0';
        return formatNumber(Math.ceil(Number(val)), 0);
    };

    // Mengembalikan objek konfigurasi lengkap ECharts stacked bar.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah responden valid.
        ...baseOption(validResponses.value),
        // Legenda 3 tahap rekrutmen di bagian atas grafik; ubah top/itemGap/textStyle di sini jika ingin menyesuaikan legenda.
        legend: {
            data: categories,
            top: 8,
            left: 'center',
            icon: 'rect',
            itemWidth: 14,
            itemHeight: 12,
            itemGap: 18,
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 12 },
        },
        // Margin area plot grafik; top: 48 memberi jarak cukup untuk legenda di atas.
        grid: { left: 16, right: 48, top: 48, bottom: 28, containLabel: true },
        // Sumbu X (horizontal): proporsi persentase 0% sampai 100% dengan garis bantu putus-putus.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            axisLabel: { formatter: '{value}%', color: '#64748B' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar nama prodi beserta jumlah sampel responden `(n=...)`.
        yAxis: {
            type: 'category',
            inverse: true,
            data: rows.map((item) => `${item.prodi} (n=${item.count})`),
            axisLabel: { color: '#334155', width: 190, overflow: 'truncate', fontWeight: 500 },
        },
        // Tooltip HTML menampilkan jumlah perusahaan dan persentase tiap tahap saat batang disentuh kursor.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const item = rows[params[0]?.dataIndex ?? 0] || {};

                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(item.prodi)} (n=${item.count} alumni)</div>
                        ${categories.map((category, index) => {
                            const key = stageKeys[index];
                            const value = Number(item[key] || 0);
                            const percentage = item.total > 0 ? (value / item.total) * 100 : 0;

                            return `<div class="text-slate-600 mb-0.5">• ${category}: <strong>${fmtCount(value)} perusahaan (${formatNumber(percentage, 1)}%)</strong></div>`;
                        }).join('')}
                        <div class="text-[11px] text-slate-400 border-t border-slate-100 pt-1 mt-1">Klik batang untuk memfilter rincian alumni prodi ini.</div>
                    </div>
                `;
            },
        },
        // Menyusun 3 seri batang bertumpuk (`stack: 'pipeline'`) untuk masing-masing tahap seleksi.
        series: categories.map((category, index) => {
            const key = stageKeys[index];

            return {
                name: category,
                type: 'bar',
                stack: 'pipeline',
                // Menjaga urutan tumpukan dari kiri ke kanan: Mengirim Lamaran -> Direspons -> Diwawancara.
                stackOrder: index + 1,
                // Ketebalan maksimum batang (24px); ubah angka ini untuk menebalkan atau menipiskan batang.
                barMaxWidth: 24,
                // Warna segmen dari array `colors`, serta pembulatan sudut hanya di ujung paling kiri dan paling kanan.
                itemStyle: {
                    color: colors[index],
                    borderRadius: index === 0 ? [4, 0, 0, 4] : (index === categories.length - 1 ? [0, 4, 4, 0] : [0, 0, 0, 0]),
                },
                // Label persentase dan jumlah di dalam segmen (disembunyikan otomatis jika lebar segmen < 8%).
                label: {
                    show: true,
                    position: 'inside',
                    formatter: ({ data }) => {
                        const pct = data?.percentage;
                        const count = data?.count;
                        if (!pct || pct < 8) return '';
                        return `${Math.ceil(pct)}% (${fmtCount(count)})`;
                    },
                    color: labelColors[index],
                    fontWeight: 700,
                    fontSize: 10,
                },
                // Data segmen tiap prodi lengkap dengan persentase dan stageKey ('f6', 'f7', 'f7a').
                data: rows.map((item) => {
                    const value = Number(item[key] || 0);
                    const percentage = item.total > 0 ? (value / item.total) * 100 : 0;

                    return {
                        name: item.prodi,
                        prodi: item.prodi,
                        category,
                        stageKey: ['f6', 'f7', 'f7a'][index],
                        value: Number(percentage.toFixed(2)),
                        percentage,
                        count: value,
                    };
                }),
            };
        }),
    };
});

// Menyusun data tabel ringkas median dan rasio pipeline lamaran per program studi.
const pipelineLineTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'count', label: 'Responden (n)', align: 'right' },
        { key: 'dilamar', label: 'Median Dilamar (F6)', align: 'right' },
        { key: 'merespon', label: 'Median Merespon (F7)', align: 'right' },
        { key: 'wawancara', label: 'Median Wawancara (F7a)', align: 'right' },
        { key: 'rasio_respons', label: 'Tingkat Respons (%)', align: 'right' },
        { key: 'rasio_wawancara', label: 'Tingkat Wawancara (%)', align: 'right' },
    ],
    rows: prodiPipelineData.value.map((item) => {
        // Fungsi pemformat nilai median agar bilangan bulat tampil tanpa desimal.
        const fmt = (val) => {
            if (val === null || val === undefined) return '-';
            return val % 1 === 0 ? formatNumber(val, 0) : formatNumber(val, 1);
        };
        // Mengambil nilai median jumlah dilamar, direspons, dan wawancara per prodi.
        const dilamar = Number(item.dilamar || 0);
        const merespon = Number(item.merespon || 0);
        const wawancara = Number(item.wawancara || 0);
        // Rumus rasio konversi: tingkat respons = (merespon / dilamar) * 100%, tingkat wawancara = (wawancara / merespon) * 100%.
        const rasioResp = dilamar > 0 ? `${formatNumber((merespon / dilamar) * 100, 1)}%` : '-';
        const rasioIntv = merespon > 0 ? `${formatNumber((wawancara / merespon) * 100, 1)}%` : '-';

        return {
            prodi: item.prodi,
            count: formatNumber(item.count, 0),
            dilamar: fmt(item.dilamar),
            merespon: fmt(item.merespon),
            wawancara: fmt(item.wawancara),
            rasio_respons: rasioResp,
            rasio_wawancara: rasioIntv,
        };
    }),
}));

// -----------------------------------------------------------------------------
// 2. SCATTER PLOT 1: Lamaran vs Respons Perusahaan (F6 vs F7)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts scatter plot hubungan jumlah lamaran (F6) dan respons perusahaan (F7) beserta garis tren OLS.
const scatter1Option = computed(() => {
    const s1 = scatter1.value;
    // Menerapkan jitter spiral pada titik yang bertumpuk di koordinat bulat yang sama.
    const points = applyClusterJitter(s1.data || [], 'f6', 'f7');
    const trendline = s1.trendline;

    // Seri titik scatter alumni dengan efek sorot membesar saat kursor diarahkan.
    const seriesList = [
        {
            name: 'Alumni',
            type: 'scatter',
            symbolSize: 9,
            itemStyle: {
                opacity: 0.85,
                borderColor: '#FFFFFF',
                borderWidth: 1,
            },
            emphasis: {
                scale: 1.8,
                focus: 'self',
                itemStyle: {
                    borderColor: '#0D542B',
                    borderWidth: 2,
                    opacity: 1,
                },
            },
            data: points,
        },
    ];

    // Jika data garis tren regresi linier tersedia, tambahkan seri garis putus-putus hijau UKDW (#0D542B).
    if (trendline && trendline.start && trendline.end) {
        seriesList.push({
            name: 'Garis Tren',
            type: 'line',
            data: [trendline.start, trendline.end],
            showSymbol: false,
            lineStyle: {
                type: 'dashed',
                color: '#0D542B',
                width: 2.5,
            },
            tooltip: {
                show: true,
            },
        });
    }

    return {
        ...baseOption(),
        grid: { left: 45, right: 40, top: 40, bottom: 50, containLabel: true },
        legend: {
            show: true,
            top: 6,
            right: 40,
            data: [
                { name: 'Alumni', icon: 'circle' },
                { name: 'Garis Tren', icon: 'line', lineStyle: { type: 'dashed' } },
            ],
            textStyle: { color: '#475569', fontSize: 11, fontWeight: 500 },
        },
        xAxis: {
            type: 'value',
            name: 'Jumlah Perusahaan Dilamar (F6)',
            nameLocation: 'middle',
            nameGap: 30,
            nameTextStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            name: 'Jumlah Perusahaan Merespons (F7)',
            nameLocation: 'middle',
            nameGap: 36,
            nameTextStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        tooltip: {
            trigger: 'item',
            formatter: (params) => {
                if (params.seriesName === 'Garis Tren') {
                    if (!trendline) return '';
                    const sign = trendline.intercept >= 0 ? '+' : '-';
                    return `
                        <div class="font-sans text-xs">
                            <strong class="text-slate-900">Garis Tren Linier OLS</strong><br>
                            Persamaan: <code class="font-bold text-[#0D542B]">y = ${trendline.slope}x ${sign} ${Math.abs(trendline.intercept)}</code><br>
                            <span class="text-slate-500">Kemiringan (Slope): <strong>${trendline.slope}</strong></span>
                        </div>
                    `;
                }
                const d = params.data || {};
                const f6Val = d.rawX !== undefined ? d.rawX : d.f6;
                const f7Val = d.rawY !== undefined ? d.rawY : d.f7;
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(d.name || 'Alumni')} (${escapeHtml(d.nim || '-')})</div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Program Studi:</span> <strong>${escapeHtml(d.prodi || '-')}</strong></div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Perusahaan Dilamar (F6):</span> <strong>${formatNumber(f6Val, 0)}</strong></div>
                        <div class="text-slate-600"><span class="text-slate-500">Perusahaan Merespons (F7):</span> <strong>${formatNumber(f7Val, 0)}</strong></div>
                    </div>
                `;
            },
        },
        series: seriesList,
    };
});

// Menyusun tabel ringkasan statistik korelasi Spearman dan regresi OLS lamaran terhadap respons.
const legacyScatter1Table = computed(() => {
    // Mengambil data ringkasan, statistik korelasi, dan garis tren OLS untuk F6 vs F7.
    const s1 = scatter1.value;
    const summary = s1.summary || {};
    const stats = s1.stats || {};
    const trendline = s1.trendline;
    // Menentukan tanda operator (+ atau -) pada persamaan garis regresi y = mx + c.
    const sign = trendline?.intercept >= 0 ? '+' : '-';

    return {
        columns: [
            { key: 'metrik', label: 'Metrik Analisis' },
            { key: 'nilai', label: 'Nilai Statistik', align: 'right' },
            { key: 'keterangan', label: 'Keterangan & Interpretasi' },
        ],
        rows: [
            {
                metrik: 'Jumlah Alumni Valid (N)',
                nilai: formatNumber(summary.valid_n || 0, 0),
                keterangan: 'Responden dengan isian numerik valid pada F6 dan F7',
            },
            {
                metrik: 'Total Perusahaan Dilamar (F6)',
                nilai: formatNumber(summary.total_applications || 0, 0),
                keterangan: 'Akumulasi seluruh berkas lamaran yang dikirim alumni',
            },
            {
                metrik: 'Total Perusahaan Merespons (F7)',
                nilai: formatNumber(summary.total_responses || 0, 0),
                keterangan: 'Akumulasi seluruh respons balik dari perusahaan',
            },
            {
                metrik: 'Total Undangan Wawancara (F7a)',
                nilai: formatNumber(props.chart?.summary?.total_interviews || 0, 0),
                keterangan: 'Akumulasi total panggilan wawancara kerja yang diperoleh',
            },
            {
                metrik: 'Korelasi Spearman (ρ)',
                nilai: stats.rho !== null && stats.rho !== undefined ? formatNumber(stats.rho, 4) : '-',
                keterangan: Number(stats.rho) >= 0.7 ? 'Korelasi positif sangat kuat' : (Number(stats.rho) >= 0.5 ? 'Korelasi positif kuat' : 'Korelasi moderat'),
            },
            {
                metrik: 'Nilai Signifikansi (p-value)',
                nilai: stats.p_value !== null && stats.p_value !== undefined ? (stats.p_value < 0.001 ? '< 0,001' : formatNumber(stats.p_value, 4)) : '-',
                keterangan: (stats.p_value !== null && stats.p_value < 0.05) ? 'Signifikan secara statistik (p < 0,05)' : 'Tidak signifikan secara statistik',
            },
            {
                metrik: 'Persamaan Garis Tren',
                nilai: trendline ? `y = ${trendline.slope}x ${sign} ${Math.abs(trendline.intercept)}` : '-',
                keterangan: 'Regresi linier OLS (Slope dan intersep perbandingan lamaran)',
            },
        ],
    };
});

// -----------------------------------------------------------------------------
// 3. SCATTER PLOT 2: Respons vs Undangan Wawancara (F7 vs F7a)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts scatter plot hubungan respons perusahaan (F7) dan undangan wawancara (F7a) beserta garis tren OLS.
const scatter2Option = computed(() => {
    const s2 = scatter2.value;
    // Menerapkan jitter spiral pada titik bertumpuk koordinat (F7, F7a).
    const points = applyClusterJitter(s2.data || [], 'f7', 'f7a');
    const trendline = s2.trendline;

    // Seri titik scatter alumni.
    const seriesList = [
        {
            name: 'Alumni',
            type: 'scatter',
            symbolSize: 9,
            itemStyle: {
                opacity: 0.85,
                borderColor: '#FFFFFF',
                borderWidth: 1,
            },
            emphasis: {
                scale: 1.8,
                focus: 'self',
                itemStyle: {
                    borderColor: '#0D542B',
                    borderWidth: 2,
                    opacity: 1,
                },
            },
            data: points,
        },
    ];

    // Menambahkan garis tren OLS putus-putus hijau UKDW (#0D542B) jika data tersedia.
    if (trendline && trendline.start && trendline.end) {
        seriesList.push({
            name: 'Garis Tren',
            type: 'line',
            data: [trendline.start, trendline.end],
            showSymbol: false,
            lineStyle: {
                type: 'dashed',
                color: '#0D542B',
                width: 2.5,
            },
            tooltip: {
                show: true,
            },
        });
    }

    return {
        ...baseOption(),
        grid: { left: 45, right: 40, top: 40, bottom: 50, containLabel: true },
        legend: {
            show: true,
            top: 6,
            right: 40,
            data: [
                { name: 'Alumni', icon: 'circle' },
                { name: 'Garis Tren', icon: 'line', lineStyle: { type: 'dashed' } },
            ],
            textStyle: { color: '#475569', fontSize: 11, fontWeight: 500 },
        },
        xAxis: {
            type: 'value',
            name: 'Jumlah Perusahaan Merespons (F7)',
            nameLocation: 'middle',
            nameGap: 30,
            nameTextStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            name: 'Jumlah Undangan Wawancara (F7a)',
            nameLocation: 'middle',
            nameGap: 36,
            nameTextStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        tooltip: {
            trigger: 'item',
            formatter: (params) => {
                if (params.seriesName === 'Garis Tren') {
                    if (!trendline) return '';
                    const sign = trendline.intercept >= 0 ? '+' : '-';
                    return `
                        <div class="font-sans text-xs">
                            <strong class="text-slate-900">Garis Tren Linier OLS</strong><br>
                            Persamaan: <code class="font-bold text-[#0D542B]">y = ${trendline.slope}x ${sign} ${Math.abs(trendline.intercept)}</code><br>
                            <span class="text-slate-500">Kemiringan (Slope): <strong>${trendline.slope}</strong></span>
                        </div>
                    `;
                }
                const d = params.data || {};
                const f7Val = d.rawX !== undefined ? d.rawX : d.f7;
                const f7aVal = d.rawY !== undefined ? d.rawY : d.f7a;
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(d.name || 'Alumni')} (${escapeHtml(d.nim || '-')})</div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Program Studi:</span> <strong>${escapeHtml(d.prodi || '-')}</strong></div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Perusahaan Merespons (F7):</span> <strong>${formatNumber(f7Val, 0)}</strong></div>
                        <div class="text-slate-600"><span class="text-slate-500">Undangan Wawancara (F7a):</span> <strong>${formatNumber(f7aVal, 0)}</strong></div>
                    </div>
                `;
            },
        },
        series: seriesList,
    };
});

// Menyusun tabel ringkasan statistik korelasi dan regresi respons terhadap wawancara.
const legacyScatter2Table = computed(() => {
    // Mengambil data ringkasan, statistik korelasi, dan garis tren OLS untuk F7 vs F7a.
    const s2 = scatter2.value;
    const summary = s2.summary || {};
    const stats = s2.stats || {};
    const trendline = s2.trendline;
    // Menentukan tanda operator (+ atau -) pada persamaan garis regresi y = mx + c.
    const sign = trendline?.intercept >= 0 ? '+' : '-';

    return {
        columns: [
            { key: 'metrik', label: 'Metrik Analisis' },
            { key: 'nilai', label: 'Nilai Statistik', align: 'right' },
            { key: 'keterangan', label: 'Keterangan & Interpretasi' },
        ],
        rows: [
            {
                metrik: 'Jumlah Alumni Valid (N)',
                nilai: formatNumber(summary.valid_n || 0, 0),
                keterangan: 'Responden dengan isian numerik valid pada F7 dan F7a',
            },
            {
                metrik: 'Total Perusahaan Merespons (F7)',
                nilai: formatNumber(summary.total_responses || 0, 0),
                keterangan: 'Akumulasi respons diterima dari perusahaan',
            },
            {
                metrik: 'Total Undangan Wawancara (F7a)',
                nilai: formatNumber(summary.total_interviews || 0, 0),
                keterangan: 'Akumulasi total undangan wawancara yang diraih alumni',
            },
            {
                metrik: 'Total Perusahaan Dilamar (F6)',
                nilai: formatNumber(props.chart?.summary?.total_applications || 0, 0),
                keterangan: 'Akumulasi total lamaran terkirim dari seluruh lulusan',
            },
            {
                metrik: 'Korelasi Spearman (ρ)',
                nilai: stats.rho !== null && stats.rho !== undefined ? formatNumber(stats.rho, 4) : '-',
                keterangan: Number(stats.rho) >= 0.7 ? 'Korelasi positif sangat kuat' : (Number(stats.rho) >= 0.5 ? 'Korelasi positif kuat' : 'Korelasi moderat'),
            },
            {
                metrik: 'Nilai Signifikansi (p-value)',
                nilai: stats.p_value !== null && stats.p_value !== undefined ? (stats.p_value < 0.001 ? '< 0,001' : formatNumber(stats.p_value, 4)) : '-',
                keterangan: (stats.p_value !== null && stats.p_value < 0.05) ? 'Signifikan secara statistik (p < 0,05)' : 'Tidak signifikan secara statistik',
            },
            {
                metrik: 'Persamaan Garis Tren',
                nilai: trendline ? `y = ${trendline.slope}x ${sign} ${Math.abs(trendline.intercept)}` : '-',
                keterangan: 'Regresi linier OLS (Slope dan intersep konversi respons ke wawancara)',
            },
        ],
    };
});

// Mengambil data tabel pivot lamaran terhadap respons perusahaan yang sudah disusun backend.
const scatter1Table = computed(() => props.chart?.relation_tables?.applications_responses || {
    columns: [],
    rows: [],
    summary: { columns: [], rows: [] },
});

// Mengambil data tabel pivot respons perusahaan terhadap undangan wawancara dari backend.
const scatter2Table = computed(() => props.chart?.relation_tables?.responses_interviews || {
    columns: [],
    rows: [],
    summary: { columns: [], rows: [] },
});

// Mengambil data tabel pivot lamaran terhadap undangan wawancara dari backend.
const scatter3Table = computed(() => props.chart?.relation_tables?.applications_interviews || {
    columns: [],
    rows: [],
    summary: { columns: [], rows: [] },
});

// -----------------------------------------------------------------------------
// 4. BAR CHART: Persentase Konversi Tahapan Rekrutmen (2-Bar Stacked)
// -----------------------------------------------------------------------------
// Mengambil array tahapan konversi dari backend, atau mengembalikan 3 tahapan default bernilai nol jika belum ada data.
const conversionStagesData = computed(() => {
    // Memeriksa ketersediaan array tahapan konversi dari payload backend.
    const st = props.chart?.conversion_stages?.stages;
    if (Array.isArray(st) && st.length > 0) {
        return st;
    }

    return [
        { key: 'app_to_resp', label: 'Lamaran → Respons', from_count: 0, to_count: 0, percentage: 0 },
        { key: 'resp_to_intv', label: 'Respons → Wawancara', from_count: 0, to_count: 0, percentage: 0 },
        { key: 'app_to_intv', label: 'Lamaran → Wawancara', from_count: 0, to_count: 0, percentage: 0 },
    ];
});

// Opsi ECharts 2-bar stacked horizontal untuk rasio konversi agregat tingkat universitas.
// Memakai palet standar Masa Tunggu / UMP: Abu-abu (#CBD5E1) di kiri, Hijau UKDW (#0D542B) di kanan.
// Bar 1: Melamar -> Direspons (100% basis lamaran).
// Bar 2: Respons -> Diwawancara (100% basis respons).
const conversionBarOption = computed(() => {
    const stages = conversionStagesData.value;
    // Mengambil tahap 1 (Melamar -> Direspons) dan tahap 2 (Respons -> Diwawancara).
    const st1 = stages.find((s) => s.key === 'app_to_resp') || { from_count: 0, to_count: 0, percentage: 0 };
    const st2 = stages.find((s) => s.key === 'resp_to_intv') || { from_count: 0, to_count: 0, percentage: 0 };

    // Label kategori 2 baris pada sumbu Y beserta jumlah basis awal (n) tiap tahap.
    const stageCategories = [
        `1. Melamar → Direspons (n = ${formatNumber(st1.from_count || 0, 0)})`,
        `2. Respons → Diwawancara (n = ${formatNumber(st2.from_count || 0, 0)})`,
    ];

    // Menghitung persentase lolos dan persentase sisanya (belum tercapai) agar total tepat 100%.
    const pct1 = Number(st1.percentage || 0);
    const pct1Belum = Math.max(0, 100 - pct1);
    const pct2 = Number(st2.percentage || 0);
    const pct2Belum = Math.max(0, 100 - pct2);

    // Mengembalikan objek konfigurasi lengkap ECharts 2-bar stacked.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah alumni pada alumniList.
        ...baseOption(alumniList.value.length),
        // Legenda 2 status di bagian atas grafik; ubah top/itemGap/textStyle di sini jika ingin menyesuaikan legenda.
        legend: {
            data: ['Belum Tercapai / Belum Lolos', 'Berhasil Lolos (Direspons / Diwawancara)'],
            top: 8,
            left: 'center',
            icon: 'rect',
            itemWidth: 14,
            itemHeight: 12,
            itemGap: 18,
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 12 },
        },
        // Margin area plot grafik; ubah left/right/top/bottom jika label terpotong.
        grid: {
            left: 24,
            right: 48,
            top: 48,
            bottom: 36,
            containLabel: true,
        },
        // Sumbu X (horizontal): skala persentase 0% sampai 100%.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            name: 'Persentase Konversi (%)',
            nameLocation: 'middle',
            nameGap: 24,
            nameTextStyle: { color: '#64748B', fontSize: 11, fontWeight: 500 },
            axisLabel: {
                formatter: '{value}%',
                color: '#64748B',
                fontSize: 11,
            },
            splitLine: {
                lineStyle: { color: '#E2E8F0', type: 'dashed' },
            },
        },
        // Sumbu Y (vertikal): 2 nama tahapan konversi dari atas ke bawah.
        yAxis: {
            type: 'category',
            inverse: true,
            data: stageCategories,
            axisLabel: {
                color: '#334155',
                fontWeight: 600,
                fontSize: 12,
            },
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Tooltip HTML merinci persentase keberhasilan, jumlah lolos, belum tercapai, dan total basis awal.
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const idx = params?.[0]?.dataIndex ?? 0;
                const isStage1 = idx === 0;
                const st = isStage1 ? st1 : st2;
                const fromCount = Number(st.from_count || 0);
                const toCount = Number(st.to_count || 0);
                const belumCount = Math.max(0, fromCount - toCount);
                const pct = Number(st.percentage || 0);
                const pctBelum = Math.max(0, 100 - pct);

                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(stageCategories[idx])}</div>
                        <div class="text-slate-700 mb-1">Tingkat Keberhasilan: <strong class="text-emerald-700 font-mono">${formatNumber(pct, 1)}%</strong></div>
                        <div class="text-slate-600 mb-0.5">• Berhasil Lolos (Hijau): <strong>${formatNumber(toCount, 0)} (${formatNumber(pct, 1)}%)</strong></div>
                        <div class="text-slate-500 mb-0.5">• Belum Tercapai (Abu-abu): <strong>${formatNumber(belumCount, 0)} (${formatNumber(pctBelum, 1)}%)</strong></div>
                        <div class="text-[11px] text-slate-500 border-t border-slate-100 pt-1 mt-1">Total basis awal: <strong>${formatNumber(fromCount, 0)}</strong> (${isStage1 ? 'total lamaran dikirim' : 'total respons diterima'})</div>
                    </div>
                `;
            },
        },
        // Dua seri batang bertumpuk: seri pertama abu-abu (belum lolos) di kiri, seri kedua hijau UKDW (berhasil lolos) di kanan.
        series: [
            {
                name: 'Belum Tercapai / Belum Lolos',
                type: 'bar',
                stack: 'conversion_stack',
                // Ketebalan maksimum batang (28px); ubah angka ini untuk mengubah ketebalan batang.
                barMaxWidth: 28,
                itemStyle: {
                    // Warna segmen belum lolos: Slate abu-abu lembut (#CBD5E1). Ubah kode hex ini untuk mengganti warna.
                    color: '#CBD5E1',
                    borderRadius: [4, 0, 0, 4],
                },
                label: {
                    show: true,
                    position: 'inside',
                    // Sembunyikan teks persentase di dalam batang jika lebarnya < 10% agar tidak bertumpuk.
                    formatter: ({ value, data }) => value >= 10 ? `${Math.ceil(value)}% (${formatNumber(data?.count || 0, 0)})` : '',
                    color: '#1E293B',
                    fontWeight: 600,
                    fontSize: 11,
                },
                data: [
                    { value: Number(pct1Belum.toFixed(1)), count: Math.max(0, st1.from_count - st1.to_count) },
                    { value: Number(pct2Belum.toFixed(1)), count: Math.max(0, st2.from_count - st2.to_count) },
                ],
            },
            {
                name: 'Berhasil Lolos (Direspons / Diwawancara)',
                type: 'bar',
                stack: 'conversion_stack',
                barMaxWidth: 28,
                itemStyle: {
                    // Warna segmen berhasil lolos: Hijau UKDW (#0D542B). Ubah kode hex ini untuk mengganti warna.
                    color: '#0D542B',
                    borderRadius: [0, 4, 4, 0],
                },
                label: {
                    show: true,
                    position: 'inside',
                    formatter: ({ value, data }) => value >= 10 ? `${Math.ceil(value)}% (${formatNumber(data?.count || 0, 0)})` : '',
                    color: '#FFFFFF',
                    fontWeight: 600,
                    fontSize: 11,
                },
                data: [
                    { value: Number(pct1.toFixed(1)), count: st1.to_count },
                    { value: Number(pct2.toFixed(1)), count: st2.to_count },
                ],
            },
        ],
    };
});

// Menyusun data tabel rincian angka konversi tahapan rekrutmen universitas.
const conversionBarTable = computed(() => {
    // Mengambil data konversi tahap 1 (Melamar -> Direspons) dan tahap 2 (Respons -> Diwawancara).
    const stages = conversionStagesData.value;
    const st1 = stages.find((s) => s.key === 'app_to_resp') || { from_count: 0, to_count: 0, percentage: 0 };
    const st2 = stages.find((s) => s.key === 'resp_to_intv') || { from_count: 0, to_count: 0, percentage: 0 };

    // Definisi kolom tabel rincian konversi rekrutmen.
    const columns = [
        { key: 'tahapan', label: 'Tahapan Proses Rekrutmen' },
        { key: 'tahap_awal', label: 'Basis Awal (Penyebut)', align: 'right' },
        { key: 'belum_lolos', label: 'Belum Lolos (Abu-abu)', align: 'right' },
        { key: 'berhasil', label: 'Berhasil Lolos (Hijau)', align: 'right' },
        { key: 'persentase_total', label: 'Tingkat Keberhasilan (%)', align: 'right' },
        { key: 'keterangan', label: 'Interpretasi Hasil' },
    ];

    const tableRows = [
        {
            tahapan: '1. Melamar → Direspons',
            tahap_awal: formatNumber(st1.from_count, 0),
            belum_lolos: `${formatNumber(Math.max(0, st1.from_count - st1.to_count), 0)} (${formatNumber(100 - Number(st1.percentage || 0), 1)}%)`,
            berhasil: `${formatNumber(st1.to_count, 0)} (${formatNumber(st1.percentage, 1)}%)`,
            persentase_total: `${formatNumber(st1.percentage, 1)}%`,
            keterangan: 'Rasio berkas lamaran yang berhasil memperoleh tanggapan balik dari perusahaan.',
        },
        {
            tahapan: '2. Respons → Diwawancara',
            tahap_awal: formatNumber(st2.from_count, 0),
            belum_lolos: `${formatNumber(Math.max(0, st2.from_count - st2.to_count), 0)} (${formatNumber(100 - Number(st2.percentage || 0), 1)}%)`,
            berhasil: `${formatNumber(st2.to_count, 0)} (${formatNumber(st2.percentage, 1)}%)`,
            persentase_total: `${formatNumber(st2.percentage, 1)}%`,
            keterangan: 'Rasio perusahaan yang merespons dan berlanjut ke pemanggilan wawancara kerja.',
        },
    ];

    return {
        columns,
        rows: tableRows,
    };
});

// -----------------------------------------------------------------------------
// 5. BAR CHART: Median Tahapan Lamaran Universitas
// -----------------------------------------------------------------------------
// Konfigurasi ECharts grafik batang horizontal untuk median jumlah perusahaan per tahapan lamaran tingkat universitas.
const stagesBarOption = computed(() => {
    // Mengambil median tahap awal (lamaran F6) sebagai basis 100% (minimal 1 agar aman dari pembagian nol).
    const baseMedian = Math.max(1, Number(series.value[0]?.median || 0));
    // Memetakan setiap tahapan dari series backend menjadi item batang berwarna hijau UKDW (#0D542B).
    const list = series.value.map((item) => {
        // Menghitung pembulatan ke atas untuk nilai median dan persentasenya terhadap basis F6.
        const med = Number(item.median || 0);
        return {
            name: seriesLabel(item),
            value: Math.ceil(med),
            pct: Math.ceil((med / baseMedian) * 100),
            count: item.count,
            // Ubah kode hex '#0D542B' di baris ini jika ingin mengganti warna batang Median Universitas.
            itemStyle: { color: '#0D542B', borderRadius: [0, 4, 4, 0] },
        };
    });

    return {
        // Mewarisi opsi dasar ECharts dengan jumlah responden valid.
        ...baseOption(validResponses.value),
        // Margin area plot grafik; right: 110 memberi ruang cukup untuk label "100% (10)" di kanan batang terpanjang.
        grid: { left: 24, right: 110, top: 20, bottom: 44, containLabel: true },
        // Sumbu X (horizontal): skala median jumlah perusahaan dengan judul terpusat di bawah agar tidak terpotong di tepi kanan.
        xAxis: {
            type: 'value',
            name: 'Median Jumlah Perusahaan',
            nameLocation: 'middle',
            nameGap: 28,
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar nama tahapan lamaran beserta jumlah responden valid (n).
        yAxis: {
            type: 'category',
            inverse: true,
            data: list.map((i) => `${i.name} (n = ${formatNumber(i.count || 0, 0)})`),
            axisLabel: { color: '#334155', fontWeight: 600, fontSize: 12 },
        },
        // Tooltip HTML menampilkan nilai median dan jumlah responden valid saat kursor diarahkan ke batang.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const pt = params[0]?.data || {};
                return `<strong>${escapeHtml(pt.name)}</strong><br>Median: <strong>${formatNumber(pt.value, 1)} perusahaan</strong><br>Respon valid: ${formatNumber(pt.count, 0)} alumni`;
            },
        },
        // Seri batang horizontal tunggal dengan label nilai median di ujung kanan.
        series: [{
            name: 'Median',
            type: 'bar',
            // Ketebalan maksimum batang (32px); ubah angka ini untuk menebalkan atau menipiskan batang.
            barMaxWidth: 32,
            data: list,
            label: {
                show: true,
                position: 'right',
                fontWeight: 'bold',
                // Warna teks label angka kanan (#0D542B); ubah kode hex ini untuk mengganti warna label.
                color: '#0D542B',
                formatter: ({ value, data }) => `${data?.pct ?? 0}% (${formatNumber(Math.ceil(value), 0)})`,
            },
        }],
    };
});

// Menyusun data tabel median perusahaan per tahapan lamaran tingkat universitas.
const stagesBarTable = computed(() => ({
    columns: [
        { key: 'name', label: 'Tahapan Proses Lamaran' },
        { key: 'medianDisplay', label: 'Median Perusahaan', align: 'right' },
        { key: 'countDisplay', label: 'Responden Valid', align: 'right' },
    ],
    rows: series.value.map((item) => ({
        name: seriesLabel(item),
        medianDisplay: formatNumber(Math.ceil(Number(item.median || 0)), 0),
        countDisplay: formatNumber(item.count, 0),
    })),
}));

// -----------------------------------------------------------------------------
// Konfigurasi Views untuk Kontainer Terpadu (Stay & Zero Layout Shift)
// -----------------------------------------------------------------------------
// Menyusun 6 tab tampilan untuk komponen AnalyticsTabbedContainer (3 tab grafik + 3 tab tabel pivot).
// Membentuk ringkasan teks korelasi Spearman (rho dan p-value) tanpa menampilkan grafik scatter.
const formatSpearmanNote = (scatterObj) => {
    const stats = scatterObj?.stats || {};
    const summary = scatterObj?.summary || {};
    const rho = summary.rho ?? stats.rho;
    const pValue = summary.p_value ?? stats.p_value;

    if (rho === null || rho === undefined) {
        return 'Korelasi Spearman belum dapat dihitung karena pasangan data belum mencukupi.';
    }

    const absRho = Math.abs(Number(rho));
    const direction = Number(rho) >= 0 ? 'positif' : 'negatif';
    const strength = absRho >= 0.7 ? 'sangat kuat' : (absRho >= 0.5 ? 'kuat' : (absRho >= 0.3 ? 'moderat' : 'lemah'));
    const pLabel = pValue !== null && pValue !== undefined
        ? (Number(pValue) < 0.001 ? 'p < 0,001' : `p = ${formatNumber(pValue, 4)}`)
        : 'p = -';
    const sigLabel = pValue !== null && pValue !== undefined && Number(pValue) < 0.05
        ? 'signifikan secara statistik'
        : 'belum signifikan secara statistik';

    return `Korelasi Spearman ρ = ${formatNumber(rho, 4)} (${direction} ${strength}; ${pLabel}, ${sigLabel}).`;
};

const views = computed(() => {
    // Mengambil referensi ringkasan scatter dan 3 tahap konversi untuk narasi Kilas Indikator.
    const s1 = scatter1.value;
    const s2 = scatter2.value;
    const st0 = conversion.value?.stages?.[0] || {};
    const st1 = conversion.value?.stages?.[1] || {};
    const st2 = conversion.value?.stages?.[2] || {};

    return [
        {
            // Tab 1: Pipeline Rekrutmen per Program Studi (100% Stacked Bar).
            key: 'pipeline_prodi',
            chartType: 'grouped_horizontal_bar',
            tabLabel: 'Pipeline per Prodi',
            title: 'Pipeline Rekrutmen per Prodi',
            description: 'Proporsi median perusahaan dilamar, direspons, dan wawancara.',
            option: pipelineStackedBarOption.value,
            tableData: pipelineLineTable.value,
            // Tinggi kanvas grafik (480px); ubah angka ini untuk mengatur tinggi grafik Pipeline per Prodi.
            height: 480,
            analysis: {
                title: 'Kilas Efisiensi Rekrutmen Prodi',
                statusBadge: 'Pipeline Antarjurusan',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: 'Komparasi proporsi proses seleksi kerja dari tahap lamaran, respons perusahaan, hingga wawancara di masing-masing prodi.',
                detail: 'Proporsi bertumpuk memudahkan identifikasi disparitas efisiensi lamaran antarprogram studi.',
            },
        },
        {
            // Tab 2: Konversi Tahapan Rekrutmen (2-Bar Stacked).
            key: 'conversion_stages',
            chartType: 'horizontal_bar',
            tabLabel: 'Konversi Tahapan',
            title: 'Konversi Tahapan Rekrutmen',
            description: 'Rasio konversi tahapan proses rekrutmen dari lamaran hingga wawancara.',
            option: conversionBarOption.value,
            tableData: conversionBarTable.value,
            // Tinggi kanvas grafik (320px); ubah angka ini untuk mengatur tinggi grafik Konversi Tahapan.
            height: 320,
            analysis: {
                title: 'Kilas Efisiensi Konversi Rekrutmen',
                statusBadge: 'Konversi Berbobot',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: `Sebanyak ${formatNumber(st0.percentage, 1)}% lamaran berhasil memperoleh respons (${formatNumber(st0.to_count, 0)} dari ${formatNumber(st0.from_count, 0)} lamaran), dan ${formatNumber(st1.percentage, 1)}% dari respons tersebut berlanjut ke wawancara (${formatNumber(st1.to_count, 0)} dari ${formatNumber(st1.from_count, 0)} respons).`,
                detail: `Secara menyeluruh, rasio konversi lamaran langsung hingga wawancara adalah ${formatNumber(st2.percentage, 1)}% (${formatNumber(st2.to_count, 0)} dari ${formatNumber(st2.from_count, 0)} total lamaran). Lamaran vs Respons: ${formatSpearmanNote(s1)} Respons vs Wawancara: ${formatSpearmanNote(s2)}`,
            },
        },
        {
            // Tab 3: Median Pipeline Universitas (Horizontal Bar).
            key: 'stages',
            chartType: 'horizontal_bar',
            tabLabel: 'Median Universitas',
            title: 'Median Pipeline Universitas',
            description: 'Agregat median lamaran, respons, dan wawancara universitas.',
            option: stagesBarOption.value,
            tableData: stagesBarTable.value,
            // Tinggi kanvas grafik (320px); ubah angka ini untuk mengatur tinggi grafik Median Universitas.
            height: 320,
            analysis: {
                title: 'Kilas Rerata Universitas',
                statusBadge: 'Median Agregat',
                badgeClass: 'bg-slate-100 text-slate-700',
                lead: 'Rerata median universitas menunjukkan efisiensi pencarian kerja.',
                detail: 'Median wawancara yang mendekati respons menunjukkan probabilitas tinggi berlanjut ke tahap wawancara.',
            },
        },
        /*
         * Tab 4-6 (Pivot) dinonaktifkan sementara untuk presentasi.
         *
        {
            // Tab 4: Tabel Pivot Lamaran vs Respons (tanpa grafik).
            key: 'scatter_applications_responses',
            chartType: 'table',
            tabLabel: 'Pivot Lamaran vs Respons',
            title: 'Pivot Lamaran vs Respons',
            description: 'Tabel pivot perbandingan lamaran (F6) dan respons (F7) per program studi.',
            tableOnly: true,
            option: null,
            tableData: scatter1Table.value,
            analysis: {
                title: 'Kilas Lamaran dan Respons',
                statusBadge: `N = ${formatNumber(s1.summary?.valid_n || 0, 0)}`,
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: 'Perbandingan agregat lamaran terkirim dan respons perusahaan yang diterima alumni.',
                detail: `${formatSpearmanNote(s1)} Tabel pivot di bawah menyajikan distribusi per program studi.`,
            },
        },
        {
            // Tab 5: Tabel Pivot Respons vs Wawancara (tanpa grafik).
            key: 'scatter_responses_interviews',
            chartType: 'table',
            tabLabel: 'Pivot Respons vs Wawancara',
            title: 'Pivot Respons vs Wawancara',
            description: 'Tabel pivot perbandingan respons (F7) dan wawancara (F7a) per program studi.',
            tableOnly: true,
            option: null,
            tableData: scatter2Table.value,
            analysis: {
                title: 'Kilas Respons dan Wawancara',
                statusBadge: `N = ${formatNumber(s2.summary?.valid_n || 0, 0)}`,
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: 'Perbandingan agregat respons perusahaan terhadap undangan wawancara kerja yang diperoleh alumni.',
                detail: `${formatSpearmanNote(s2)} Tabel pivot di bawah menyajikan distribusi per program studi.`,
            },
        },
        {
            // Tab 6: Tabel Pivot Lamaran vs Wawancara (tanpa grafik).
            key: 'scatter_applications_interviews',
            chartType: 'table',
            tabLabel: 'Pivot Lamaran vs Wawancara',
            title: 'Pivot Lamaran vs Wawancara',
            description: 'Tabel pivot perbandingan lamaran (F6) dan undangan wawancara (F7a) per program studi.',
            tableOnly: true,
            option: null,
            tableData: scatter3Table.value,
            analysis: {
                title: 'Kilas Lamaran dan Wawancara',
                statusBadge: `N = ${formatNumber(props.chart?.summary?.answered_count || 0, 0)}`,
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: 'Rasio end-to-end dari seluruh berkas lamaran yang dikirim hingga panggilan wawancara kerja yang diperoleh alumni.',
                detail: 'Tabel pivot menyajikan distribusi median per program studi.',
            },
        },
        */
    ];
});
</script>

<template>
    <!-- Kontainer tab terpadu (AnalyticsTabbedContainer): merender header & switcher 6 tab, kartu ringkasan Kilas Indikator, area grafik ECharts, dan tab Tabel Data / Pivot -->
    <!-- Event @select meneruskan klik batang grafik ke komponen induk untuk cross-filtering -->
    <!-- Event @reset meneruskan permintaan hapus filter kembali ke komponen induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="enrichedRows"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 09"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
