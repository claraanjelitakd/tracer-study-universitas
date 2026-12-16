<script setup>
/**
 * Komponen Indikator GU15: Hubungan Bidang Studi dengan Pekerjaan (Horizontal Match - F14).
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Tab "Komposisi Antarprodi": Grafik batang bertumpuk 100% komposisi keselarasan bidang (skala 1-5) per program studi.
 * 2. Tab "Horizontal Match Garis": Grafik garis tren persentase Horizontal Match per program studi.
 * (Tersedia pula konfigurasi pendukung heatmap dan donat tingkat universitas).
 *
 * Inti perhitungan:
 * - Pemetaan jawaban kuesioner F14 ke skala Likert 1-5 (1 = Tidak Sama Sekali s.d. 5 = Sangat Erat).
 * - Rumus Horizontal Match (IKU 1): ((Jumlah "Sangat Erat" + Jumlah "Erat") / Total Responden Prodi) x 100%.
 */
// Mengimpor helper computed dari Vue untuk menghitung nilai turunan secara reaktif saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen kontainer tab yang membungkus grafik, tabel, dan kartu analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor opsi dasar ECharts dan fungsi helper pemformatan angka/teks dari analyticsChartOptions.
import {
    baseOption,
    escapeHtml,
    formatNumber,
    formatPercentage,
    recordCategory,
    seriesLabel,
    seriesMetric,
} from '../analyticsChartOptions';

// Mendefinisikan props (input data dari komponen induk) untuk indikator keselarasan bidang studi (F14).
const props = defineProps({
    // Objek utama data grafik dari backend (berisi series, prodi_series, records, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori keselarasan yang sedang dipilih user untuk cross-filtering (menyorot 1 segmen dan meredupkan yang lain).
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap (disiapkan untuk konsistensi kontrak antar-komponen kategori).
    heatmapMode: { type: String, default: 'count' },
    // Status loading boolean; jika true maka kontainer menampilkan animasi memuat data.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event emit ('select' saat segmen/titik grafik diklik, 'reset' saat filter dikosongkan) ke induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array ringkasan kategori keselarasan tingkat universitas dari props.chart.series.
const series = computed(() => props.chart?.series || []);
// Mengambil array agregat per program studi yang sudah dihitung backend pada props.chart.prodi_series.
const prodiSeries = computed(() => props.chart?.prodi_series || []);
// Mengambil array daftar catatan detail responden dari props.chart.records untuk tabel atau fallback hitungan.
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah total responden valid dari summary.answered_count atau panjang records.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// -----------------------------------------------------------------------------
// STANDAR SKALA & WARNA KESELARASAN BIDANG STUDI (Mengadopsi Indikator 02)
// Skala Likert 1-5 resmi instrumen Tracer Study F14:
// 1 = Tidak Sama Sekali (Merah), 2 = Kurang Erat (Oranye), 3 = Cukup Erat (Kuning),
// 4 = Erat (Hijau Muda), 5 = Sangat Erat (Hijau Tua UKDW).
// -----------------------------------------------------------------------------
// Fungsi konversi teks jawaban kategori keselarasan menjadi angka skala Likert 1 sampai 5.
const getScaleLevel = (label) => {
    // Normalisasi teks ke huruf kecil dan hapus spasi berlebih agar pencocokan kata konsisten.
    const l = String(label || '').toLowerCase().trim();
    if (l.includes('sangat erat')) return 5;
    if (l === 'erat' || (l.includes('erat') && !l.includes('kurang') && !l.includes('cukup') && !l.includes('tidak'))) return 4;
    if (l.includes('cukup')) return 3;
    if (l.includes('kurang')) return 2;
    if (l.includes('tidak')) return 1;
    // Default skala 3 (Cukup Erat) jika teks tidak cocok dengan pola di atas.
    return 3;
};

// Kamus label deskripsi resmi untuk setiap tingkat skala Likert 1 sampai 5.
const scaleDescriptions = {
    1: 'Tidak Sama Sekali',
    2: 'Kurang Erat',
    3: 'Cukup Erat',
    4: 'Erat',
    5: 'Sangat Erat',
};

// Kamus pemetaan warna segmen untuk masing-masing tingkat skala keselarasan; ganti kode hex di sini untuk mengubah palet warna grafik.
const scaleColors = {
    1: '#B91C1C', // Merah - Tidak Sama Sekali
    2: '#EA580C', // Oranye - Kurang Erat
    3: '#FACC15', // Kuning Emas - Cukup Erat
    4: '#5EBA7D', // Hijau Muda - Erat
    5: '#1E6B37', // Hijau Tua - Sangat Erat
};

// Fungsi helper untuk mengambil kode warna hex berdasarkan teks label kategori keselarasan.
const getAlignmentColor = (label) => {
    const lvl = getScaleLevel(label);
    return scaleColors[lvl] || '#5EBA7D';
};

// -----------------------------------------------------------------------------
// 1. STACKED BAR ANTARPRODI (Desain & Palet Warna Indikator 02 + Vertical Scale Bar)
// -----------------------------------------------------------------------------
// Mengambil daftar unik nama program studi dari prodiSeries backend atau fallback dari records.
const prodis = computed(() => (
    prodiSeries.value.length > 0
        ? prodiSeries.value.map((item) => item.prodi)
        : [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))]
));
// Urutan tetap tingkat skala Likert dari 1 (kiri) hingga 5 (kanan) pada batang bertumpuk.
const orderedLevels = [1, 2, 3, 4, 5];

// Konfigurasi ECharts untuk grafik batang bertumpuk 100% komposisi keselarasan bidang per program studi.
const stackedOption = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Peta total responden per prodi sebagai pembagi persentase (dari backend atau hitung manual dari records).
    const prodiTotals = prodiSeries.value.length > 0
        ? Object.fromEntries(prodiSeries.value.map((p) => [p.prodi, p.total]))
        : Object.fromEntries(listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]));

    // Menyusun 5 seri batang bertumpuk untuk setiap level skala Likert (1 sampai 5).
    const seriesList = orderedLevels.map((lvl) => {
        // Nama kategori sesuai kamus scaleDescriptions.
        const catName = scaleDescriptions[lvl];
        // Menyusun data persentase dan jumlah responden untuk level skala ini di setiap prodi.
        const catData = listProdis.map((prodi) => {
            if (prodiSeries.value.length > 0) {
                const backendProdi = prodiSeries.value.find((item) => item.prodi === prodi);
                const backendItem = backendProdi?.items?.find((item) => getScaleLevel(item.label) === lvl);
                return {
                    value: backendItem?.percentage || 0,
                    count: backendItem?.count || 0,
                    total: backendProdi?.total || 0,
                    prodi,
                    category: catName,
                    scoreLevel: lvl,
                };
            }

            const count = records.value.filter((r) => {
                const p = r.nama_prodi || 'Tanpa prodi';
                return p === prodi && getScaleLevel(recordCategory(r)) === lvl;
            }).length;
            const total = Math.max(prodiTotals[prodi] || 0, 1);
            const pct = Number(((count / total) * 100).toFixed(1));
            return {
                value: pct,
                count,
                total,
                prodi,
                category: catName,
                scoreLevel: lvl,
            };
        });

        // Mengecek apakah segmen level ini sedang dipilih user (cross-filtering).
        const selected = !props.selectedLabel || props.selectedLabel === catName || getScaleLevel(props.selectedLabel) === lvl;

        // Mengembalikan objek seri batang bertumpuk ECharts untuk level skala ini.
        return {
            // Nama seri (misal "5 = Sangat Erat").
            name: `${lvl} = ${catName}`,
            // Tipe grafik batang ('bar').
            type: 'bar',
            // Menggabungkan ke tumpukan 'total' hingga 100%.
            stack: 'total',
            // Ketebalan maksimal batang horizontal (26px); ubah angka ini jika ingin batang lebih tebal/tipis.
            barMaxWidth: 26,
            // Pengaturan label persentase di dalam segmen batang.
            label: {
                show: true,
                position: 'inside',
                formatter: (param) => {
                    const val = Number(param.value ?? 0);
                    // Sembunyikan label jika persentase < 10% agar angka tidak bertumpuk di segmen sempit.
                    if (val < 10) return '';
                    return `${Math.round(val)}%`;
                },
                // Gunakan teks gelap (#1E293B) di atas segmen kuning (skala 3) dan putih (#FFFFFF) di warna lainnya.
                color: lvl === 3 ? '#1E293B' : '#FFFFFF',
                fontSize: 11,
                fontWeight: 700,
            },
            // Gaya visual segmen batang.
            itemStyle: {
                // Warna segmen diambil dari kamus scaleColors sesuai level skala (1..5).
                color: scaleColors[lvl],
                // Transparansi: 1 jika dipilih/netral, 0.22 (redup) jika skala lain sedang dipilih.
                opacity: selected ? 1 : 0.22,
                // Garis pemisah putih 1.5px antar segmen batang.
                borderColor: '#FFFFFF',
                borderWidth: 1.5,
            },
            data: catData,
        };
    });

    // Label sumbu Y menampilkan nama program studi dan jumlah sampel (n=...).
    const labels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Mengembalikan objek konfigurasi lengkap grafik batang bertumpuk ECharts.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(records.value.length),
        // Menonaktifkan legenda bawaan karena digantikan oleh Vertical Scale Bar di sisi kanan.
        legend: {
            show: false,
        },
        // Mengatur margin ruang kanvas; right: 210 memberi ruang lebar untuk Vertical Scale Bar di sisi kanan.
        grid: { left: 24, right: 210, top: 40, bottom: 48, containLabel: true },
        // Sumbu X: skala persentase 0% sampai 100%.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            name: 'Proporsi jawaban alumni',
            nameLocation: 'middle',
            nameGap: 30,
            axisLabel: { formatter: '{value}%', color: '#64748B', fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y: daftar program studi dari atas ke bawah (inverse: true).
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            // Lebar maksimal label prodi 170px dengan pembungkusan baris otomatis agar tidak terpotong.
            axisLabel: {
                color: '#1E293B',
                fontWeight: 500,
                fontSize: 12,
                width: 170,
                overflow: 'break',
            },
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Elemen grafis kustom untuk Vertical Scale Bar legenda skala penilaian 1-5 di sisi kanan kanvas.
        graphic: [
            {
                type: 'group',
                right: 18,
                top: 'middle',
                children: [
                    // Teks judul vertikal "Skala Penilaian" yang diputar -90 derajat.
                    {
                        type: 'text',
                        left: 0,
                        top: 110,
                        rotation: -Math.PI / 2,
                        style: {
                            text: 'Skala Penilaian',
                            fill: '#0F172A',
                            font: 'bold 11px Inter, sans-serif',
                            textAlign: 'center',
                        },
                    },

                    // Segmen 5: Hijau Tua - Sangat Erat (Skala 5).
                    {
                        type: 'text',
                        left: 18,
                        top: 15,
                        style: { text: '5', fill: '#0F172A', font: '600 11px Inter, sans-serif', textAlign: 'right' },
                    },
                    {
                        type: 'rect',
                        left: 28,
                        top: 0,
                        shape: { width: 22, height: 44 },
                        style: { fill: '#1E6B37', stroke: '#1E293B', lineWidth: 1 },
                    },
                    {
                        type: 'text',
                        left: 58,
                        top: 15,
                        style: { text: 'Sangat Erat', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 4: Hijau Muda - Erat (Skala 4).
                    {
                        type: 'text',
                        left: 18,
                        top: 59,
                        style: { text: '4', fill: '#0F172A', font: '600 11px Inter, sans-serif', textAlign: 'right' },
                    },
                    {
                        type: 'rect',
                        left: 28,
                        top: 44,
                        shape: { width: 22, height: 44 },
                        style: { fill: '#5EBA7D', stroke: '#1E293B', lineWidth: 1 },
                    },
                    {
                        type: 'text',
                        left: 58,
                        top: 59,
                        style: { text: 'Erat', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 3: Kuning - Cukup Erat (Skala 3).
                    {
                        type: 'text',
                        left: 18,
                        top: 103,
                        style: { text: '3', fill: '#0F172A', font: '600 11px Inter, sans-serif', textAlign: 'right' },
                    },
                    {
                        type: 'rect',
                        left: 28,
                        top: 88,
                        shape: { width: 22, height: 44 },
                        style: { fill: '#FACC15', stroke: '#1E293B', lineWidth: 1 },
                    },
                    {
                        type: 'text',
                        left: 58,
                        top: 103,
                        style: { text: 'Cukup Erat', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 2: Oranye - Kurang Erat (Skala 2).
                    {
                        type: 'text',
                        left: 18,
                        top: 147,
                        style: { text: '2', fill: '#0F172A', font: '600 11px Inter, sans-serif', textAlign: 'right' },
                    },
                    {
                        type: 'rect',
                        left: 28,
                        top: 132,
                        shape: { width: 22, height: 44 },
                        style: { fill: '#EA580C', stroke: '#1E293B', lineWidth: 1 },
                    },
                    {
                        type: 'text',
                        left: 58,
                        top: 147,
                        style: { text: 'Kurang Erat', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 1: Merah - Tidak Sama Sekali (Skala 1).
                    {
                        type: 'text',
                        left: 18,
                        top: 191,
                        style: { text: '1', fill: '#0F172A', font: '600 11px Inter, sans-serif', textAlign: 'right' },
                    },
                    {
                        type: 'rect',
                        left: 28,
                        top: 176,
                        shape: { width: 22, height: 44 },
                        style: { fill: '#B91C1C', stroke: '#1E293B', lineWidth: 1 },
                    },
                    {
                        type: 'text',
                        left: 58,
                        top: 191,
                        style: { text: 'Tidak Sama Sekali', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },
                ],
            },
        ],
        // Tooltip HTML saat kursor menyentuh segmen batang keselarasan bidang.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: (params) => {
                const d = params.data || {};
                return `
                    <div style="min-width: 170px;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;">
                            ${escapeHtml(d.prodi || params.name)}
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Tingkat Keselarasan: <strong style="color: #0F172A;">${escapeHtml(d.category || params.seriesName)}</strong>
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Proporsi di Prodi: <strong style="color: #0D542B; font-size: 13px;">${formatNumber(d.value, 1)}%</strong>
                        </div>
                        <div style="font-size: 11px; color: #64748B;">
                            Jumlah Alumni: <strong style="color: #334155;">${formatNumber(d.count, 0)} dari n=${formatNumber(d.total, 0)} alumni</strong>
                        </div>
                    </div>
                `;
            },
        },
        // Memasang 5 seri batang bertumpuk yang sudah dibangun pada seriesList.
        series: seriesList,
    };
});

// Data tabel tabulasi distribusi skala keselarasan bidang (skala 1 s.d. 5) per program studi.
const stackedTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Total Alumni (n)', align: 'right' },
        { key: 'sangat_erat', label: 'Sangat Erat (5)', align: 'right' },
        { key: 'erat', label: 'Erat (4)', align: 'right' },
        { key: 'cukup', label: 'Cukup Erat (3)', align: 'right' },
        { key: 'kurang', label: 'Kurang Erat (2)', align: 'right' },
        { key: 'tidak', label: 'Tidak Sama Sekali (1)', align: 'right' },
    ],
    rows: prodis.value.map((prodi) => {
        if (prodiSeries.value.length > 0) {
            const backendProdi = prodiSeries.value.find((item) => item.prodi === prodi);
            const total = backendProdi?.total || 0;
            const fmt = (lvl) => {
                const item = backendProdi?.items?.find((it) => getScaleLevel(it.label) === lvl);
                const cnt = item?.count || 0;
                const pct = item?.percentage || 0;
                return `${cnt} (${pct}%)`;
            };
            return {
                prodi,
                total: formatNumber(total, 0),
                sangat_erat: fmt(5),
                erat: fmt(4),
                cukup: fmt(3),
                kurang: fmt(2),
                tidak: fmt(1),
            };
        }

        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const total = rows.length;
        const countByLvl = (lvl) => rows.filter((r) => getScaleLevel(recordCategory(r)) === lvl).length;
        const fmtPct = (cnt) => `${cnt} (${total > 0 ? ((cnt / total) * 100).toFixed(1) : 0}%)`;

        return {
            prodi,
            total: formatNumber(total, 0),
            sangat_erat: fmtPct(countByLvl(5)),
            erat: fmtPct(countByLvl(4)),
            cukup: fmtPct(countByLvl(3)),
            kurang: fmtPct(countByLvl(2)),
            tidak: fmtPct(countByLvl(1)),
        };
    }),
}));

// -----------------------------------------------------------------------------
// 2. MATRIKS HEATMAP: Sebaran Keselarasan Bidang per Program Studi (Mengadopsi Indikator 02)
// -----------------------------------------------------------------------------
// Daftar nama kategori skala Likert terurut dari 1 sampai 5 untuk kolom heatmap.
const heatmapCategories = computed(() => orderedLevels.map((lvl) => scaleDescriptions[lvl]));

// Mengolah data matriks 2 dimensi (prodi x kategori skala) serta normalisasi intensitas warna 1-5 untuk heatmap.
const heatmapData = computed(() => {
    const listProdis = prodis.value;
    const cats = heatmapCategories.value;
    const prodiTotals = prodiSeries.value.length > 0
        ? Object.fromEntries(prodiSeries.value.map((p) => [p.prodi, p.total]))
        : Object.fromEntries(listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]));

    const rawValues = [];
    listProdis.forEach((prodi, yIndex) => {
        const backendProdi = prodiSeries.value.length > 0
            ? prodiSeries.value.find((item) => item.prodi === prodi)
            : null;

        cats.forEach((cat, xIndex) => {
            const lvl = xIndex + 1;
            let count = 0;
            let total = 0;
            let pct = 0;

            if (backendProdi) {
                const backendItem = backendProdi.items?.find((item) => getScaleLevel(item.label) === lvl);
                count = backendItem?.count || 0;
                pct = backendItem?.percentage || 0;
                total = backendProdi.total || 0;
            } else {
                count = records.value.filter((r) => {
                    const p = r.nama_prodi || 'Tanpa prodi';
                    return p === prodi && getScaleLevel(recordCategory(r)) === lvl;
                }).length;
                total = Math.max(prodiTotals[prodi] || 0, 1);
                pct = Number(((count / total) * 100).toFixed(1));
            }

            rawValues.push({
                value: [xIndex, yIndex, pct],
                prodi,
                category: cat,
                count,
                total,
            });
        });
    });

    // Persentase asli tetap dipakai untuk tooltip dan tabel; skor intensitas 1-5 dipakai untuk pewarnaan sel heatmap.
    const positivePercentages = rawValues
        .map((item) => item.value[2])
        .filter((percentage) => percentage > 0);
    const minPct = Math.min(...positivePercentages, 0);
    const maxPct = Math.max(...positivePercentages, 0);
    const values = rawValues.map((item) => {
        const percentage = item.value[2];
        const intensity = percentage <= 0
            ? 1
            : (maxPct === minPct ? 3 : Math.round(1 + ((percentage - minPct) / (maxPct - minPct)) * 4));

        return {
            ...item,
            rawPercentage: percentage,
            value: [item.value[0], item.value[1], intensity],
        };
    });

    return { values, maxPct, prodiTotals };
});

// Konfigurasi ECharts untuk grafik heatmap sebaran keselarasan bidang studi antarprodi.
const heatmapOption = computed(() => {
    const { values, prodiTotals } = heatmapData.value;
    const cats = heatmapCategories.value;
    const listProdis = prodis.value;
    const yLabels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    return {
        ...baseOption(records.value.length),
        // Mengatur margin ruang kanvas; top: 75 untuk label kolom di atas, right: 150 untuk visualMap di kanan.
        grid: { left: 20, right: 150, top: 75, bottom: 20, containLabel: true },
        // Sumbu X di bagian atas ('top') menampilkan 5 kategori skala Likert.
        xAxis: {
            type: 'category',
            position: 'top',
            data: cats,
            axisLabel: {
                rotate: -35,
                color: '#1E293B',
                fontSize: 11,
                fontWeight: 600,
                interval: 0,
            },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Sumbu Y menampilkan daftar program studi dari atas ke bawah.
        yAxis: {
            type: 'category',
            inverse: true,
            data: yLabels,
            axisLabel: { color: '#1E293B', width: 170, fontSize: 11, fontWeight: 500 },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Legenda warna kontinu dari merah (proporsi terendah) hingga hijau tua UKDW (proporsi tertinggi).
        visualMap: {
            type: 'continuous',
            min: 1,
            max: 5,
            precision: 0,
            orient: 'vertical',
            right: 18,
            top: 'middle',
            itemWidth: 18,
            itemHeight: 240,
            inRange: {
                color: ['#B91C1C', '#EF4444', '#E2F3E7', '#2F7D4A', '#0D542B'],
            },
            text: ['5 (Proporsi tertinggi)', '1 (Proporsi terendah)'],
            textGap: 10,
            textStyle: { color: '#1E293B', fontSize: 11, fontWeight: 600 },
        },
        // Tooltip HTML saat kursor menyentuh sel heatmap.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(data.prodi)}</div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Tingkat Keselarasan:</span> <strong>${escapeHtml(data.category)}</strong></div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Jumlah Alumni:</span> <strong>${formatNumber(data.count, 0)}</strong> (dari n=${data.total})</div>
                        <div class="text-slate-600"><span class="text-slate-500">Proporsi di Prodi:</span> <strong class="text-emerald-700 font-mono text-sm">${formatNumber(data.rawPercentage, 1)}%</strong></div>
                    </div>
                `;
            },
        },
        // Seri tunggal bertipe 'heatmap' dengan label persentase muncul saat sel di-hover (emphasis).
        series: [{
            name: 'Proporsi Keselarasan Bidang',
            type: 'heatmap',
            data: values,
            itemStyle: {
                borderColor: '#FFFFFF',
                borderWidth: 1.5,
            },
            label: {
                show: false,
            },
            emphasis: {
                focus: 'none',
                itemStyle: {
                    borderColor: '#FFFFFF',
                    borderWidth: 1.5,
                    shadowBlur: 0,
                    shadowColor: 'transparent',
                },
                label: {
                    show: true,
                    fontSize: 13,
                    fontWeight: 800,
                    formatter: ({ data }) => (data?.rawPercentage > 0 ? `${formatNumber(data.rawPercentage, 0)}%` : '-'),
                },
            },
        }],
    };
});

// Data tabel matriks sebaran keselarasan bidang per program studi.
const heatmapTable = computed(() => {
    const cats = heatmapCategories.value;
    const { values, prodiTotals } = heatmapData.value;

    const columns = [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Responden (n)', align: 'right' },
        ...cats.map((cat, i) => ({
            key: `cat_${i}`,
            label: cat,
            align: 'right',
        })),
    ];

    const rows = prodis.value.map((prodi) => {
        const row = {
            prodi,
            total: formatNumber(prodiTotals[prodi] || 0, 0),
        };
        cats.forEach((cat, i) => {
            const cell = values.find((v) => v.prodi === prodi && v.category === cat);
            const count = cell?.count ?? 0;
            const pct = cell?.rawPercentage ?? 0;
            row[`cat_${i}`] = `${formatNumber(count, 0)} (${pct}%)`;
        });
        return row;
    });

    return { columns, rows };
});

// -----------------------------------------------------------------------------
// 2. GRAFIK GARIS: Horizontal Match (Persentase Selaras) per Program Studi
// Menampilkan rumus dan rincian alumni Sangat Erat + Erat terhadap total responden
// -----------------------------------------------------------------------------
// Menghitung persentase Horizontal Match (akumulasi "Sangat Erat" + "Erat" dibagi total responden) per program studi.
const prodiMatchLineData = computed(() => {
    if (props.chart?.prodi_series) {
        // Memetakan agregat dari backend dan menghitung rumus persentase Horizontal Match (Sangat Erat + Erat) / Total.
        return props.chart.prodi_series.map((item) => {
            const sangatErat = item.items?.find((i) => String(i.label).toLowerCase().includes('sangat erat'))?.count || 0;
            const erat = item.items?.find((i) => {
                const l = String(i.label).toLowerCase();
                return l === 'erat' || (l.includes('erat') && !l.includes('kurang') && !l.includes('cukup') && !l.includes('tidak') && !l.includes('sangat'));
            })?.count || 0;
            const matchCount = Number(item.match_count ?? (sangatErat + erat));
            const total = Number(item.total || 0);
            const percentage = Number(item.match_percentage ?? (total > 0 ? Number(((matchCount / total) * 100).toFixed(1)) : 0));

            return {
                prodi: item.prodi,
                sangatErat,
                erat,
                count: matchCount,
                total,
                percentage,
                formula: `(${matchCount} ÷ ${total}) × 100%`,
            };
        });
    }

    // Fallback: hitung manual Horizontal Match dari records jika prodi_series backend tidak tersedia.
    return prodis.value.map((prodi) => {
        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const total = rows.length;
        const sangatErat = rows.filter((r) => String(recordCategory(r) || '').toLowerCase().includes('sangat erat')).length;
        const erat = rows.filter((r) => {
            const ans = String(recordCategory(r) || '').toLowerCase();
            return ans === 'erat' || (ans.includes('erat') && !ans.includes('kurang') && !ans.includes('cukup') && !ans.includes('tidak') && !ans.includes('sangat'));
        }).length;
        const matches = sangatErat + erat;
        const percentage = total > 0 ? Number(((matches / total) * 100).toFixed(1)) : 0;
        return {
            prodi,
            sangatErat,
            erat,
            count: matches,
            total,
            percentage,
            formula: `(${matches} ÷ ${total}) × 100%`,
        };
    }).sort((a, b) => b.percentage - a.percentage);
});

// Konfigurasi ECharts untuk grafik garis tren persentase Horizontal Match per program studi.
const lineMatchOption = computed(() => {
    const list = prodiMatchLineData.value;
    // Label sumbu X 2 baris: nama prodi dan jumlah sampel (n=...).
    const labels = list.map((i) => `${i.prodi}\n(n=${i.total})`);

    return {
        ...baseOption(validResponses.value),
        // Mengatur margin ruang kanvas; bottom: 80 memberi ruang label prodi yang dimiringkan 30 derajat.
        grid: { left: 24, right: 36, top: 28, bottom: 80, containLabel: true },
        // Sumbu X: daftar nama prodi dimiringkan 30 derajat agar tidak bertabrakan.
        xAxis: {
            type: 'category',
            data: labels,
            axisLabel: { color: '#334155', fontSize: 11, interval: 0, rotate: 30, lineHeight: 14 },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Sumbu Y: skala persentase Horizontal Match (0% - 100%).
        yAxis: {
            type: 'value',
            name: 'Persentase Horizontal Match (%)',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Tooltip HTML yang menampilkan persentase, jumlah alumni selaras, dan rumus kalkulasi IKU 1.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const item = list[params[0]?.dataIndex ?? 0] || {};
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(item.prodi)}</div>
                        <div class="text-slate-700 mb-0.5">Tingkat Keselarasan: <strong class="text-emerald-700">${item.percentage}%</strong></div>
                        <div class="text-slate-600 mb-0.5">Alumni Selaras: <strong>${item.count} dari ${item.total} responden</strong></div>
                        <div class="text-[11px] text-slate-500 border-t border-slate-100 pt-1 mt-1">
                            Rumus: (${item.sangatErat} Sangat Erat + ${item.erat} Erat) ÷ ${item.total} alumni = <strong>${item.percentage}%</strong>
                        </div>
                    </div>
                `;
            },
        },
        // Seri garis tunggal berwarna hijau UKDW (#0D542B) dengan label persentase di atas setiap titik simpul.
        series: [{
            name: 'Horizontal Match',
            type: 'line',
            data: list.map((i) => i.percentage),
            // Warna titik simpul: Hijau UKDW (#0D542B); ganti hex ini untuk mengubah warna titik.
            itemStyle: { color: '#0D542B' },
            // Gaya garis penghubung: tebal 3px, warna Hijau UKDW (#0D542B).
            lineStyle: { width: 3, color: '#0D542B' },
            symbol: 'circle',
            symbolSize: 8,
            emphasis: { scale: 1.5 },
            // Label persentase di atas titik simpul garis.
            label: {
                show: true,
                position: 'top',
                color: '#0D542B',
                fontWeight: 'bold',
                fontSize: 11,
                formatter: ({ value }) => `${value}%`,
            },
        }],
    };
});

// Data tabel rincian rumus dan persentase Horizontal Match tiap program studi.
const lineMatchTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'sangatEratDisplay', label: 'Sangat Erat (n)', align: 'right' },
        { key: 'eratDisplay', label: 'Erat (n)', align: 'right' },
        { key: 'countDisplay', label: 'Total Selaras (n)', align: 'right' },
        { key: 'totalDisplay', label: 'Responden (N)', align: 'right' },
        { key: 'formula', label: 'Rumus Kalkulasi', align: 'center' },
        { key: 'percentageDisplay', label: 'Keselarasan (%)', align: 'right' },
    ],
    rows: prodiMatchLineData.value.map((i) => ({
        prodi: i.prodi,
        sangatEratDisplay: formatNumber(i.sangatErat, 0),
        eratDisplay: formatNumber(i.erat, 0),
        countDisplay: formatNumber(i.count, 0),
        totalDisplay: formatNumber(i.total, 0),
        formula: i.formula,
        percentageDisplay: `${i.percentage}%`,
    })),
}));

// -----------------------------------------------------------------------------
// 3. DONUT CHART: Distribusi Kuesioner Tingkat Universitas
// -----------------------------------------------------------------------------
// Konfigurasi ECharts untuk grafik donat distribusi keselarasan bidang tingkat universitas.
const univDonutOption = computed(() => {
    const data = series.value.map((item, index) => {
        const label = seriesLabel(item);
        const count = seriesMetric(item);
        const selected = !props.selectedLabel || props.selectedLabel === label;
        return {
            name: label,
            value: count,
            percentage: item.percentage || 0,
            itemStyle: {
                color: getAlignmentColor(label, index),
                opacity: selected ? 1 : 0.22,
            },
        };
    });

    return {
        ...baseOption(validResponses.value),
        // Legenda horizontal di bagian bawah grafik donat.
        legend: {
            orient: 'horizontal',
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontSize: 11, fontWeight: 600 },
        },
        // Tooltip HTML saat kursor menyentuh potongan grafik donat.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>Jumlah: <strong>${formatNumber(data.value, 0)} alumni</strong><br>Proporsi: <strong>${formatPercentage(data.percentage)}</strong>`,
        },
        // Seri tunggal bertipe 'pie' dengan radius dalam-luar membentuk donat (44% - 70%).
        series: [{
            name: 'Distribusi Keselarasan',
            type: 'pie',
            radius: ['44%', '70%'],
            center: ['50%', '46%'],
            avoidLabelOverlap: true,
            itemStyle: {
                borderRadius: 4,
                borderColor: '#FFFFFF',
                borderWidth: 2,
            },
            label: {
                show: true,
                formatter: ({ data }) => `${formatPercentage(data.percentage)}`,
                fontSize: 11,
                fontWeight: 'bold',
                color: '#1E293B',
            },
            data,
        }],
    };
});

// Data tabel ringkasan distribusi keselarasan bidang tingkat universitas.
const univDonutTable = computed(() => ({
    columns: [
        { key: 'category', label: 'Tingkat Keselarasan Bidang (F14)' },
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    rows: series.value.map((item) => ({
        category: seriesLabel(item),
        count: formatNumber(seriesMetric(item), 0),
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// Narasi analisis dinamis Horizontal Match per program studi sesuai rumus baku IKU 1.
const dynamicHorizontalAnalysis = computed(() => {
    const list = prodiMatchLineData.value;
    if (list.length === 0) {
        return {
            title: 'Kilas Metodologi & Capaian Horizontal Match (IKU 1)',
            statusBadge: 'Rumus Resmi Dikti',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data keselarasan horizontal sedang dimuat.',
            detail: '',
        };
    }

    const top = list[0];
    const bottom = list[list.length - 1];
    const rincian = list.map((i, idx) => `${idx + 1}. ${i.prodi}: ${i.percentage}%`).join(', ');

    return {
        title: 'Kilas Metodologi & Capaian Horizontal Match (IKU 1)',
        statusBadge: 'Rumus Resmi Dikti',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Metodologi Perhitungan: Persentase Horizontal Match dihitung dari total alumni yang menyatakan pekerjaannya "Sangat Erat" atau "Erat" dengan bidang ilmu dibagi seluruh responden program studi terkait × 100% (baku mutu IKU 1). Capaian tertinggi diraih oleh ${top.prodi} (${top.percentage}%), sedangkan capaian terendah tercatat pada ${bottom.prodi} (${bottom.percentage}%).`,
        detail: `Rincian persentase keselarasan horizontal untuk seluruh program studi secara berurutan: ${rincian}.`,
    };
});

// Menyusun konfigurasi 2 tab visualisasi (Komposisi Antarprodi dan Horizontal Match Garis) untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Tab 1: Grafik batang bertumpuk 100% komposisi keselarasan bidang per program studi.
        key: 'stacked',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Komposisi Antarprodi',
        title: 'Komposisi keselarasan bidang per program studi',
        description: 'Perbandingan komposisi keselarasan bidang kerja antarprogram studi dengan skala penilaian 1-5 (mengadopsi desain & palet Indikator 02).',
        option: stackedOption.value,
        tableData: stackedTable.value,
        // Tinggi dinamis minimal 380px atau bertambah 36px per prodi agar batang tidak rapat.
        height: Math.max(380, prodis.value.length * 36 + 120),
        analysis: {
            title: 'Kilas Keselarasan Kurikulum & Karier',
            statusBadge: 'Distribusi Keselarasan',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: series.value[0]?.label
                ? `Kategori keselarasan horizontal dominan adalah "${series.value[0].label}" dengan proporsi ${formatPercentage(series.value[0].percentage)} (${series.value[0].count} alumni).`
                : 'Data keselarasan bidang pekerjaan tersaji lengkap.',
            detail: 'Setiap segmen menunjukkan proporsi alumni yang menilai bidang kerjanya selaras dengan keilmuan yang ditempuh selama masa studi di UKDW.',
        },
    },
    {
        // Tab 2: Grafik garis tren Horizontal Match (Sangat Erat + Erat) per program studi.
        key: 'line_match',
        chartType: 'percentage_line',
        tabLabel: 'Horizontal Match Garis',
        title: 'Tren Horizontal Match (Persentase Selaras) per Program Studi',
        description: 'Persentase keselarasan dihitung dari akumulasi alumni yang menjawab "Sangat Erat" dan "Erat" dibagi total responden di masing-masing program studi × 100% (standar baku IKU 1).',
        option: lineMatchOption.value,
        tableData: lineMatchTable.value,
        // Tinggi kanvas grafik tab 2 (400px); ubah angka ini untuk menyesuaikan tinggi grafik garis.
        height: 400,
        analysis: dynamicHorizontalAnalysis.value,
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu (GU15): merender header & switcher tab, Kilas Indikator, area grafik ECharts, dan panel/tabel Data serta meneruskan event klik (@select) dan reset (@reset) ke induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 15"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
