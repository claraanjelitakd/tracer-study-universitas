<script setup>
/**
 * Komponen Indikator 11: Pendapatan per Bulan dan Ambang 1,2× UMP Provinsi.
 *
 * Mengelola visualisasi pendapatan alumni dengan standar analitik mendalam:
 * 1. Line/Bar: Median Gaji per Program Studi (Lengkap dengan Min, Q1, Median, Q3, Max, nama tidak terpotong)
 * 2. Bar per Prodi: Pemenuhan Ambang 1,2× UMP per Jurusan beserta daftar alumni belum memenuhi ambang
 * 3. Peta Spasial Interaktif: Sebaran provinsi kerja, jumlah alumni, dan perbandingan UMP
 */
import { computed, ref } from 'vue';
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
import {
    baseOption,
    escapeHtml,
    formatCompactCurrency,
    formatFullCurrency,
    formatNumber,
    formatPercentage,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, tahun UMP, dan status loading
const props = defineProps({
    chart: { type: Object, default: () => ({}) },
    selectedLabel: { type: String, default: '' },
    heatmapMode: { type: String, default: 'count' },
    availableUmpYears: { type: Array, default: () => [] },
    selectedUmpYear: { type: String, default: '' },
    loading: { type: Boolean, default: false },
});

// Event seleksi data, perubahan tahun UMP, dan klik provinsi
const emit = defineEmits(['select', 'reset', 'change-ump-year', 'select-province']);

// Ekstraksi catatan responden dan ringkasan
const records = computed(() => props.chart?.records || []);
// Ringkasan agregat capaian pendapatan dan pemenuhan ambang UMP.
const summary = computed(() => props.chart?.summary || {});
// Jumlah total responden valid yang memiliki data pendapatan.
const validResponses = computed(() => records.value.length);

// -----------------------------------------------------------------------------
// 1. STATISTIK LENGKAP PENDAPATAN PER PRODI (Min, Q1, Median, Q3, Max)
// Menggabungkan 3 Garis: Q1, Median (Q2 di-highlight), dan Q3
// Data statistik kuartil dan rentang gaji dikalkulasi secara terpusat oleh backend.
// -----------------------------------------------------------------------------
// Data statistik lima angka (Min, Q1, Median, Q3, Max) pendapatan per program studi.
const prodiSalaryStats = computed(() => {
    if (props.chart?.series && props.chart.series.length > 0) {
        return props.chart.series.map((item) => ({
            prodi: item.label,
            count: Number(item.count || 0),
            min: Number(item.min_salary || 0),
            q1: Number(item.q1_salary || 0),
            median: Number(item.median_salary || 0),
            q3: Number(item.q3_salary || 0),
            max: Number(item.max_salary || 0),
        }));
    }

    return [];
});

// Daftar nama program studi yang tersedia pada data statistik gaji.
const prodisList = computed(() => {
    if (prodiSalaryStats.value.length > 0) {
        return prodiSalaryStats.value.map((i) => i.prodi);
    }
    return [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))];
});

// Konfigurasi grafik garis kuartil (Q1, Median, Q3) pendapatan per program studi.
const prodiSalaryOption = computed(() => {
    const list = prodiSalaryStats.value;
    // Label sumbu X: nama prodi dan jumlah sampel responden (n=...).
    const labels = list.map((item) => `${item.prodi}\n(n=${item.count})`);

    return {
        ...baseOption(validResponses.value),
        // Legenda tiga garis kuartil pendapatan di bagian bawah grafik.
        legend: {
            data: ['Kuartil 1 (Q1)', 'Median Pendapatan (Q2)', 'Kuartil 3 (Q3)'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
        },
        grid: { left: 36, right: 36, top: 32, bottom: 96, containLabel: true },
        // Sumbu X: nama prodi dimiringkan 30 derajat agar tidak bertabrakan.
        xAxis: {
            type: 'category',
            data: labels,
            axisLabel: {
                color: '#334155',
                fontSize: 11,
                interval: 0,
                rotate: 30,
                lineHeight: 14,
            },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Sumbu Y: nominal gaji dalam Rupiah (diformat ringkas misal Rp 5 jt).
        yAxis: {
            type: 'value',
            name: 'Pendapatan (Rupiah)',
            nameLocation: 'middle',
            nameGap: 62,
            axisLabel: { color: '#64748B', formatter: formatCompactCurrency },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Tooltip HTML menampilkan 5 angka statistik gaji (Max, Q3, Median, Q1, Min).
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const item = list[params[0]?.dataIndex ?? 0] || {};
                return `
                    <div class="space-y-1">
                        <p class="font-extrabold text-sm border-b pb-1 text-slate-800">${escapeHtml(item.prodi)} (n=${item.count})</p>
                        <p class="text-xs">Tertinggi (Max): <strong>${formatFullCurrency(item.max)}</strong></p>
                        <p class="text-xs text-slate-700">Kuartil 3 (Q3): <strong>${formatFullCurrency(item.q3)}</strong></p>
                        <p class="text-xs text-[#0D542B]"><strong>Median (Q2): ${formatFullCurrency(item.median)}</strong></p>
                        <p class="text-xs text-slate-500">Kuartil 1 (Q1): <strong>${formatFullCurrency(item.q1)}</strong></p>
                        <p class="text-xs">Terendah (Min): <strong>${formatFullCurrency(item.min)}</strong></p>
                    </div>
                `;
            },
        },
        // Tiga seri garis kuartil gaji: Q1 (abu-abu putus-putus), Median Q2 (hijau UKDW tebal), Q3 (slate gelap putus-putus).
        series: [
            {
                name: 'Kuartil 1 (Q1)', // Garis batas 25% terbawah: Slate (#64748B) putus-putus.
                type: 'line',
                data: list.map((i) => ({ value: i.q1, name: i.prodi, prodi: i.prodi, category: 'Kuartil 1' })),
                itemStyle: { color: '#64748B' },
                lineStyle: { width: 2, type: 'dashed', color: '#64748B' },
                symbol: 'circle',
                symbolSize: 6,
            },
            {
                name: 'Median Pendapatan (Q2)', // Garis utama titik tengah gaji: Hijau UKDW (#0D542B) tebal 3.5px.
                type: 'line',
                data: list.map((i) => ({ value: i.median, name: i.prodi, prodi: i.prodi, category: 'Median' })),
                itemStyle: { color: '#0D542B' },
                lineStyle: { width: 3.5, color: '#0D542B' },
                symbol: 'circle',
                symbolSize: 9,
                emphasis: { scale: 1.5 },
                label: {
                    show: true,
                    position: 'top',
                    distance: 6,
                    color: '#0D542B',
                    fontWeight: 'bold',
                    fontSize: 10,
                    backgroundColor: '#FFFFFF', // Latar label putih agar angka tidak tertabrak garis.
                    borderRadius: 4,
                    padding: [2, 4],
                    formatter: ({ value }) => formatCompactCurrency(value),
                },
            },
            {
                name: 'Kuartil 3 (Q3)', // Garis batas 75% teratas: Slate gelap (#334155) putus-putus.
                type: 'line',
                data: list.map((i) => ({ value: i.q3, name: i.prodi, prodi: i.prodi, category: 'Kuartil 3' })),
                itemStyle: { color: '#334155' },
                lineStyle: { width: 2, type: 'dashed', color: '#334155' },
                symbol: 'circle',
                symbolSize: 6,
            },
        ],
    };
});

// Data tabel ringkasan statistik pendapatan (Min, Q1, Median, Q3, Max) per prodi.
const prodiSalaryTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'count', label: 'Sampel (n)', align: 'right' },
        { key: 'min', label: 'Terendah (Min)', align: 'right' },
        { key: 'q1', label: 'Q1 (25%)', align: 'right' },
        { key: 'median', label: 'Median (Q2)', align: 'right' },
        { key: 'q3', label: 'Q3 (75%)', align: 'right' },
        { key: 'max', label: 'Tertinggi (Max)', align: 'right' },
    ],
    rows: prodiSalaryStats.value.map((item) => ({
        prodi: item.prodi,
        count: formatNumber(item.count, 0),
        min: formatFullCurrency(item.min),
        q1: formatFullCurrency(item.q1),
        median: formatFullCurrency(item.median),
        q3: formatFullCurrency(item.q3),
        max: formatFullCurrency(item.max),
    })),
}));

// -----------------------------------------------------------------------------
// 2. GAJI VS AMBANG 1,2× UMP PER PROGRAM STUDI & RINCIAN ALUMNI
// Data pemenuhan ambang per program studi dipasok langsung oleh backend.
// -----------------------------------------------------------------------------
// Data persentase pemenuhan ambang 1,2x UMP untuk masing-masing program studi.
const prodiUmpData = computed(() => {
    if (props.chart?.ump_by_prodi && props.chart.ump_by_prodi.length > 0) {
        return props.chart.ump_by_prodi.map((item) => ({
            prodi: item.label,
            total: Number(item.total || 0),
            meets: Number(item.meets || 0),
            below: Number(item.below || 0),
            notComparable: Number(item.not_comparable || 0),
            meetsPct: Number(item.meets_percentage || 0),
            belowPct: Number(item.below_percentage || 0),
            notComparablePct: Number(item.not_comparable_percentage || 0),
        }));
    }

    return [];
});

// Konfigurasi grafik batang bertumpuk pemenuhan ambang 1,2x UMP per prodi.
const prodiUmpOption = computed(() => {
    const list = prodiUmpData.value;
    const labels = list.map((i) => `${i.prodi} (n=${i.total})`);

    return {
        ...baseOption(validResponses.value),
        // Urutan baca kiri ke kanan: belum dapat dibandingkan, di bawah ambang, lalu di atas ambang.
        themePalette: ['#CBD5E1', '#B91C1C', '#1E6B37'],
        legend: {
            data: ['Di atas 1,2× UMP', 'Di bawah 1,2× UMP', 'Belum dapat dibandingkan'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 12 },
        },
        grid: { left: 24, right: 36, top: 20, bottom: 56, containLabel: true },
        xAxis: {
            type: 'value',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            axisLabel: { color: '#334155', fontSize: 11, width: 190, overflow: 'break' },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.prodi)}</strong><br>${escapeHtml(data.name)}: <strong>${data.count} alumni (${data.value}%)</strong><br>Total alumni prodi: n=${data.total}`;
            },
        },
        series: [
            {
                name: 'Di atas 1,2× UMP',
                type: 'bar',
                stack: 'total',
                stackOrder: 2,
                barMaxWidth: 26,
                itemStyle: { color: '#1E6B37', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.meetsPct, count: i.meets, total: i.total, prodi: i.prodi, name: 'Di atas 1,2× UMP' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                name: 'Di bawah 1,2× UMP',
                type: 'bar',
                stack: 'total',
                stackOrder: 1,
                barMaxWidth: 26,
                itemStyle: { color: '#B91C1C', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.belowPct, count: i.below, total: i.total, prodi: i.prodi, name: 'Di bawah 1,2× UMP' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                name: 'Belum dapat dibandingkan',
                type: 'bar',
                stack: 'total',
                stackOrder: 0,
                barMaxWidth: 26,
                itemStyle: { color: '#CBD5E1', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.notComparablePct, count: i.notComparable, total: i.total, prodi: i.prodi, name: 'Belum dapat dibandingkan' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#1E293B', fontWeight: 'bold', fontSize: 10 },
            },
        ],
    };
});

// Data tabel pemenuhan ambang 1,2x UMP per program studi.
const prodiUmpTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Total Alumni (n)', align: 'right' },
        { key: 'meets', label: 'Di atas 1,2× UMP', align: 'right' },
        { key: 'below', label: 'Di bawah 1,2× UMP', align: 'right' },
        { key: 'notComparable', label: 'Belum dapat dibandingkan', align: 'right' },
    ],
    rows: prodiUmpData.value.map((i) => ({
        prodi: i.prodi,
        total: formatNumber(i.total, 0),
        meets: `${i.meets} (${formatPercentage(i.meetsPct)})`,
        below: `${i.below} (${formatPercentage(i.belowPct)})`,
        notComparable: `${i.notComparable} (${formatPercentage(i.notComparablePct)})`,
    })),
}));

// Rincian spesifik alumni yang BELUM memenuhi ambang 1,2x UMP
const alumniBelowUmp = computed(() => {
    return records.value.filter((r) => r.meets_ump === false);
});

// -----------------------------------------------------------------------------
// 3. TABEL & GRAFIK STATUS PEMENUHAN 1,2× UMP PER PROVINSI
// (Menggantikan peta spasial sesuai instruksi pengguna: list provinsi dan status pemenuhan)
// Agregat provinsi dan median pendapatan dikalkulasi secara terpusat oleh backend.
// -----------------------------------------------------------------------------
// Data agregat status pemenuhan ambang 1,2x UMP dan median gaji per provinsi.
const provinceStats = computed(() => {
    if (props.chart?.ump_by_province && props.chart.ump_by_province.length > 0) {
        return props.chart.ump_by_province.map((item) => ({
            province: item.label,
            total: Number(item.total || 0),
            meets: Number(item.meets || 0),
            below: Number(item.below || 0),
            notComparable: Number(item.not_comparable || 0),
            meetsPct: Number(item.meets_percentage || 0),
            belowPct: Number(item.below_percentage || 0),
            notComparablePct: Number(item.not_comparable_percentage || 0),
            medianSalary: Number(item.median_salary || 0),
            statusLabel: item.status_label || 'Perlu Perhatian',
        }));
    }

    return [];
});

// Konfigurasi grafik batang bertumpuk pemenuhan ambang 1,2x UMP per provinsi.
const provinceOption = computed(() => {
    const list = provinceStats.value;
    const labels = list.map((i) => `${i.province} (n=${i.total})`);

    return {
        ...baseOption(validResponses.value),
        // Urutan baca kiri ke kanan: belum dapat dibandingkan, di bawah ambang, lalu di atas ambang.
        themePalette: ['#CBD5E1', '#B91C1C', '#1E6B37'],
        legend: {
            data: ['Di atas 1,2× UMP', 'Di bawah 1,2× UMP', 'Belum dapat dibandingkan'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
        },
        grid: { left: 24, right: 36, top: 20, bottom: 56, containLabel: true },
        xAxis: {
            type: 'value',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            axisLabel: { color: '#334155', fontSize: 11, width: 180, overflow: 'break' },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.province)}</strong><br>${escapeHtml(data.name)}: <strong>${data.count} alumni (${data.value}%)</strong><br>Total alumni di provinsi ini: n=${data.total}`;
            },
        },
        series: [
            {
                name: 'Di atas 1,2× UMP',
                type: 'bar',
                stack: 'total',
                stackOrder: 2,
                barMaxWidth: 24,
                itemStyle: { color: '#1E6B37', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.meetsPct, count: i.meets, total: i.total, province: i.province, name: 'Di atas 1,2× UMP' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                name: 'Di bawah 1,2× UMP',
                type: 'bar',
                stack: 'total',
                stackOrder: 1,
                barMaxWidth: 24,
                itemStyle: { color: '#B91C1C', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.belowPct, count: i.below, total: i.total, province: i.province, name: 'Di bawah 1,2× UMP' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                name: 'Belum dapat dibandingkan',
                type: 'bar',
                stack: 'total',
                stackOrder: 0,
                barMaxWidth: 24,
                itemStyle: { color: '#CBD5E1', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.notComparablePct, count: i.notComparable, total: i.total, province: i.province, name: 'Belum dapat dibandingkan' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#1E293B', fontWeight: 'bold', fontSize: 10 },
            },
        ],
    };
});

// Data tabel lengkap status kelayakan pendapatan per provinsi penempatan.
const provinceStatusTable = computed(() => ({
    columns: [
        { key: 'province', label: 'Provinsi Penempatan' },
        { key: 'total', label: 'Alumni (n)', align: 'right' },
        { key: 'meetsDisplay', label: 'Di atas 1,2× UMP', align: 'right' },
        { key: 'belowDisplay', label: 'Di bawah 1,2× UMP', align: 'right' },
        { key: 'notComparableDisplay', label: 'Belum dapat dibandingkan', align: 'right' },
        { key: 'percentageDisplay', label: '% Memenuhi', align: 'right' },
        { key: 'medianDisplay', label: 'Median Gaji', align: 'right' },
        { key: 'status', label: 'Status Kelayakan', align: 'center' },
    ],
    rows: provinceStats.value.map((p) => ({
        province: p.province,
        total: formatNumber(p.total, 0),
        meetsDisplay: `${p.meets} alumni`,
        belowDisplay: `${p.below} alumni`,
        notComparableDisplay: `${p.notComparable} alumni`,
        percentageDisplay: `${p.meetsPct}%`,
        medianDisplay: formatFullCurrency(p.medianSalary),
        status: p.statusLabel,
    })),
}));

// -----------------------------------------------------------------------------
// ANALISIS DINAMIS BERDASARKAN DATA AKTUAL
// -----------------------------------------------------------------------------
// Narasi analisis dinamis perbandingan median pendapatan antarprogram studi.
const dynamicSalaryAnalysis = computed(() => {
    const list = prodiSalaryStats.value;
    if (list.length === 0) {
        return {
            title: 'Kilas Capaian Finansial Alumni',
            statusBadge: 'Distribusi Lengkap',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data pendapatan alumni sedang dimuat.',
            detail: '',
        };
    }

    // Urutkan berdasarkan median dari tertinggi ke terendah serta deteksi nilai seri.
    const sorted = [...list].sort((a, b) => Number(b.median || 0) - Number(a.median || 0));
    const maxMedian = sorted[0]?.median;
    const minMedian = sorted[sorted.length - 1]?.median;
    const tops = sorted.filter((i) => Number(i.median) === Number(maxMedian));
    const bottoms = sorted.filter((i) => Number(i.median) === Number(minMedian));
    const topText = tops.map((i) => i.prodi).join(' dan ') + ` (${formatFullCurrency(maxMedian)})`;
    const bottomText = bottoms.map((i) => i.prodi).join(' dan ') + ` (${formatFullCurrency(minMedian)})`;
    const rincian = sorted.map((i, idx) => `${idx + 1}. ${i.prodi}: Median ${formatCompactCurrency(i.median)} (Q1: ${formatCompactCurrency(i.q1)}, Q3: ${formatCompactCurrency(i.q3)})`).join(', ');

    return {
        title: 'Kilas Capaian Finansial Alumni',
        statusBadge: 'Distribusi Lengkap',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Distribusi pendapatan alumni per program studi menunjukkan perbandingan sebaran 5 angka statistik. Program studi dengan median pendapatan tertinggi adalah ${topText}, sedangkan terendah adalah ${bottomText}.`,
        detail: `Rincian median dan rentang interkuartil (Q1 - Q3) seluruh program studi: ${rincian}.`,
    };
});

// Narasi analisis dinamis tingkat pemenuhan ambang 1,2x UMP per program studi.
const dynamicUmpProdiAnalysis = computed(() => {
    const list = prodiUmpData.value;
    if (list.length === 0) {
        return {
            title: 'Kilas Kelayakan Pendapatan Wilayah',
            statusBadge: 'Standar 1,2× UMP',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data pemenuhan ambang UMP sedang dimuat.',
            detail: '',
        };
    }

    // Urutkan berdasarkan persentase pemenuhan ambang tertinggi dan tangani kondisi seri.
    const sorted = [...list].sort((a, b) => {
        const diff = Number(b.meetsPct || 0) - Number(a.meetsPct || 0);
        if (diff !== 0) return diff;
        return Number(b.meets || 0) - Number(a.meets || 0);
    });
    const maxPct = sorted[0]?.meetsPct;
    const minPct = sorted[sorted.length - 1]?.meetsPct;
    const tops = sorted.filter((i) => Number(i.meetsPct) === Number(maxPct));
    const bottoms = sorted.filter((i) => Number(i.meetsPct) === Number(minPct));
    const topText = tops.map((i) => `${i.prodi} (${i.meetsPct}%)`).join(' dan ');
    const bottomText = bottoms.map((i) => `${i.prodi} (${i.meetsPct}%)`).join(' dan ');
    const rincian = sorted.map((i, idx) => `${idx + 1}. ${i.prodi}: ${i.meetsPct}% (${i.meets}/${i.total} alumni)`).join(', ');

    return {
        title: 'Kilas Kelayakan Pendapatan Wilayah',
        statusBadge: 'Standar 1,2× UMP',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Sebanyak ${formatPercentage(summary.value.meeting_percentage || 0)} alumni yang dapat dibandingkan telah memenuhi atau melampaui ambang 1,2× UMP provinsi tempat bekerja. Program studi dengan tingkat pemenuhan tertinggi adalah ${topText}, sedangkan terendah adalah ${bottomText}.`,
        detail: `Rincian persentase pemenuhan ambang 1,2× UMP per program studi: ${rincian}. Terdapat ${alumniBelowUmp.value.length} alumni yang belum memenuhi ambang.`,
    };
});

// Narasi analisis dinamis kelayakan pendapatan alumni per provinsi penempatan.
const dynamicProvinceAnalysis = computed(() => {
    const list = provinceStats.value;
    if (list.length === 0) {
        return {
            title: 'Kilas Kelayakan per Provinsi',
            statusBadge: 'Sebaran Provinsi',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data penempatan provinsi sedang dimuat.',
            detail: '',
        };
    }

    const top = list[0];
    const rincian = list.slice(0, 5).map((p, idx) => `${idx + 1}. ${p.province}: ${p.meetsPct}% memenuhi (${p.total} alumni, median ${formatCompactCurrency(p.medianSalary)})`).join(', ');

    return {
        title: 'Kilas Kelayakan Pendapatan per Provinsi',
        statusBadge: `${list.length} Provinsi`,
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Lulusan UKDW tersebar aktif di ${list.length} provinsi dengan konsentrasi penempatan terbesar di ${top.province} (${top.total} alumni · ${top.meetsPct}% memenuhi ambang 1,2× UMP).`,
        detail: `Rincian 5 provinsi penempatan terbanyak: ${rincian}. Tabel di bawah menyajikan daftar lengkap seluruh provinsi penempatan beserta status pemenuhan ambang.`,
    };
});

// Konfigurasi views untuk kontainer terpadu: Bebas Scatter, Bebas Boxplot, Rapi & Utuh
const salaryDrillDownCols = [
    { key: 'nama', label: 'Nama Alumni' },
    { key: 'nim', label: 'NIM' },
    { key: 'nama_prodi', label: 'Program Studi' },
    { key: 'nama_perusahaan', label: 'Perusahaan / Tempat Kerja' },
    { key: 'province_name', label: 'Provinsi Kerja' },
    { key: 'salary', label: 'Gaji / Pendapatan' },
    { key: 'ump', label: 'UMP Provinsi' },
    { key: 'meets_ump', label: 'Status 1,2× UMP' },
];

// Daftar tab visualisasi grafik dan tabel untuk kontainer indikator pendapatan.
const views = computed(() => [
    {
        key: 'prodi_salary_line',
        chartType: 'quartile_line',
        tabLabel: 'Median & Kuartil Prodi',
        title: 'Statistik pendapatan per bulan per program studi',
        description: 'Menampilkan diagram garis 3 parameter utama: Kuartil 1 (Q1), Median (Q2 di-highlight), dan Kuartil 3 (Q3) per program studi.',
        option: prodiSalaryOption.value,
        tableData: prodiSalaryTable.value,
        height: 470,
        analysis: dynamicSalaryAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
    {
        key: 'prodi_ump_bullet',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Gaji vs Ambang UMP',
        title: 'Persentase pemenuhan ambang 1,2× UMP per program studi',
        description: 'Perbandingan proporsi alumni yang berhasil melampaui ambang standar kelayakan pendapatan 1,2× UMP provinsi tempat bekerja.',
        option: prodiUmpOption.value,
        tableData: prodiUmpTable.value,
        height: Math.max(380, prodisList.value.length * 34 + 110),
        analysis: dynamicUmpProdiAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
    {
        key: 'province_status',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Status per Provinsi',
        title: 'Status pemenuhan ambang 1,2× UMP per provinsi penempatan',
        description: 'Daftar provinsi tempat bekerja alumni beserta proporsi pemenuhan ambang 1,2× UMP, median pendapatan daerah, dan status kelayakan.',
        option: provinceOption.value,
        tableData: provinceStatusTable.value,
        height: Math.max(380, provinceStats.value.length * 32 + 100),
        analysis: dynamicProvinceAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
]);
</script>

<template>
    <div class="space-y-6">
        <!-- Kontainer Tabbed Terpadu -->
        <AnalyticsTabbedContainer
            :views="views"
            :rows="records"
            :selected-label="selectedLabel"
            :loading="loading"
            indicator-badge="Indikator 14"
            @select="emit('select', $event)"
            @reset="emit('reset')"
        />

        <!-- Tabel Rincian Alumni yang BELUM Memenuhi Ambang 1,2x UMP -->
        <div class="rounded-xl border border-amber-200 bg-amber-50/20 p-5 shadow-xs transition-all">
            <div class="flex flex-col gap-2 border-b border-amber-200/60 pb-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-amber-600 px-2.5 py-0.5 text-xs font-bold text-white">
                            Data Telusur Ambang
                        </span>
                        <h4 class="text-sm font-extrabold text-slate-900">
                            Daftar Alumni Belum Memenuhi 1,2× UMP ({{ alumniBelowUmp.length }} Alumni)
                        </h4>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        Menampilkan identitas alumni, program studi, provinsi lokasi kerja, pendapatan aktual, serta ambang batas UMP daerah.
                    </p>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-amber-100/50 text-[11px] font-bold uppercase text-amber-950">
                        <tr>
                            <th class="px-3 py-2.5">Alumni</th>
                            <th class="px-3 py-2.5">Program Studi</th>
                            <th class="px-3 py-2.5">Perusahaan / Lokasi</th>
                            <th class="px-3 py-2.5 text-right">Gaji Aktual</th>
                            <th class="px-3 py-2.5 text-right">Ambang 1,2× UMP</th>
                            <th class="px-3 py-2.5 text-right">Selisih Kekurangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100/60 text-slate-800">
                        <tr v-for="r in alumniBelowUmp" :key="r.biodata_id" class="hover:bg-amber-50/60">
                            <td class="px-3 py-2 font-semibold">
                                {{ r.nama }}
                                <span class="block text-[10px] text-slate-400 font-normal">NIM: {{ r.nim }}</span>
                            </td>
                            <td class="px-3 py-2">{{ r.nama_prodi }}</td>
                            <td class="px-3 py-2">
                                <span class="font-medium text-slate-900">{{ r.nama_perusahaan || '-' }}</span>
                                <span class="block text-[10px] text-[#0D542B]">{{ r.workplace_nama_provinsi || r.province_name || '-' }}</span>
                            </td>
                            <td class="px-3 py-2 text-right font-bold text-slate-900">
                                {{ formatFullCurrency(r.salary) }}
                            </td>
                            <td class="px-3 py-2 text-right font-medium text-slate-600">
                                {{ formatFullCurrency(r.threshold) }}
                            </td>
                            <td class="px-3 py-2 text-right font-bold text-rose-700">
                                -{{ formatFullCurrency(Math.max(0, Number(r.threshold || 0) - Number(r.salary || 0))) }}
                            </td>
                        </tr>
                        <tr v-if="alumniBelowUmp.length === 0">
                            <td colspan="6" class="px-3 py-6 text-center text-slate-500">
                                Seluruh alumni yang dapat dibandingkan telah memenuhi atau melampaui ambang 1,2× UMP.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
