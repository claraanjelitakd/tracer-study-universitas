<script setup>
/**
 * Komponen Indikator 15: Alasan Mengambil Pekerjaan Tidak Sesuai Pendidikan (F16).
 *
 * Mengadopsi Gambar 4.16 Laporan Tracer Study UKDW:
 * 1. Horizontal Bar: Opsi instrumen kuesioner F16 yang benar-benar memiliki data
 * 2. Tabel Lengkap Tabulasi Alasan & Isian Lainnya
 */
import { computed } from 'vue';
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
import {
    baseOption,
    escapeHtml,
    formatNumber,
    formatPercentage,
    recordCategory,
    seriesLabel,
    seriesMetric,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data.
const props = defineProps({
    chart: { type: Object, default: () => ({}) },
    selectedLabel: { type: String, default: '' },
    heatmapMode: { type: String, default: 'count' },
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering.
const emit = defineEmits(['select', 'reset']);

// Ekstraksi data seri dan catatan responden.
const series = computed(() => props.chart?.series || []);
// Data baris detail responden untuk tabel dan filter lintas grafik.
const records = computed(() => props.chart?.records || []);
// Jumlah responden valid yang menjawab instrumen alasan ketidaksesuaian.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// -----------------------------------------------------------------------------
// 1. HORIZONTAL BAR: Opsi F16 yang memiliki respons (Gambar 4.16 PDF Laporan Resmi)
// -----------------------------------------------------------------------------
// Konfigurasi grafik batang horizontal distribusi alasan mengambil pekerjaan tidak sesuai pendidikan (F16).
const barOption = computed(() => {
    // Balik urutan agar opsi dengan frekuensi terbesar berada di paling atas sumbu Y.
    const rows = [...series.value].map((item) => {
        const label = seriesLabel(item);
        const count = seriesMetric(item);
        const selected = !props.selectedLabel || props.selectedLabel === label;
        return {
            name: label,
            value: count,
            percentage: item.percentage || 0,
            itemStyle: {
                color: '#0D542B', // Warna batang alasan: Hijau institusi UKDW (#0D542B).
                opacity: selected ? 1 : 0.22, // Redupkan alasan lain jika ada satu alasan yang dipilih.
                borderRadius: [0, 4, 4, 0],
            },
        };
    }).reverse();

    return {
        ...baseOption(validResponses.value),
        grid: {
            left: 20,
            right: 64,
            top: 24,
            bottom: 30,
            containLabel: true,
        },
        // Sumbu X: jumlah alumni (skala horizontal).
        xAxis: {
            type: 'value',
            name: 'Jumlah Alumni',
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y: daftar teks alasan dari kuesioner F16.
        yAxis: {
            type: 'category',
            data: rows.map((r) => r.name),
            axisLabel: {
                width: 340, // Ruang lebar agar kalimat panjang opsi tidak terpotong.
                overflow: 'break',
                fontSize: 11,
                lineHeight: 14,
                color: '#334155', // Warna teks alasan: Slate gelap (#334155).
            },
        },
        // Tooltip HTML menampilkan jumlah pilihan dan proporsi saat batang disentuh.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const item = rows[params[0]?.dataIndex];
                if (!item) return '';
                return `<strong>${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong><br>Proporsi: <strong>${formatPercentage(item.percentage)}</strong>`;
            },
        },
        // Seri batang horizontal tunggal dengan label angka di ujung kanan batang.
        series: [{
            name: 'Jumlah Alumni',
            type: 'bar',
            barMaxWidth: 22,
            data: rows,
            label: {
                show: true,
                position: 'right',
                formatter: ({ data }) => data.value > 0 ? `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})` : '0',
                fontSize: 10,
                color: '#475569',
            },
        }],
    };
});

// Data tabel ringkasan distribusi alasan ketidaksesuaian (F16).
const barTable = computed(() => ({
    columns: [
        { key: 'name', label: 'Alasan Mengambil Pekerjaan (Instrumen F16)' },
        { key: 'count', label: 'Jumlah Responden (n)', align: 'right' },
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    rows: series.value.map((item) => ({
        name: seriesLabel(item),
        count: formatNumber(seriesMetric(item), 0),
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// Rincian alumni yang mengisi teks tambahan pada opsi Lainnya.
const lainnyaRecords = computed(() => {
    return records.value.filter((record) => {
        const detail = String(record.detail || '').trim();
        const answer = String(record.answer || '').trim();
        const detailIsReal = detail !== '' && !['lainnya', 'other'].includes(detail.toLowerCase());
        const answerHasDetail = /^(?:lainnya|other)\s*:\s*.+$/i.test(answer);

        return detailIsReal || answerHasDetail;
    });
});

// Data tabel rincian alumni yang mengisi alasan tambahan pada opsi Lainnya.
const lainnyaTable = computed(() => ({
    columns: [
        { key: 'nim', label: 'NIM' },
        { key: 'nama', label: 'Nama Alumni' },
        { key: 'nama_prodi', label: 'Program Studi' },
        { key: 'answer', label: 'Isian Alasan' },
    ],
    rows: lainnyaRecords.value.map((r) => ({
        nim: r.nim || '-',
        nama: r.nama || '-',
        nama_prodi: r.nama_prodi || '-',
        answer: r.detail || r.answer || 'Lainnya',
    })),
}));

// Konfigurasi views untuk kontainer terpadu
const views = computed(() => {
    const list = [
        {
            key: 'reasons_distribution',
            chartType: 'horizontal_bar',
            tabLabel: 'Distribusi Alasan',
            title: 'Alasan mengambil pekerjaan yang tidak sesuai pendidikan',
            description: 'Respon alumni terhadap alasan mengambil pekerjaan yang tidak sesuai pendidikan.',
            option: barOption.value,
            tableData: barTable.value,
            height: Math.max(560, series.value.length * 38 + 90),
            analysis: {
                title: 'Kilas Analisis Alasan Ketidaksesuaian',
                statusBadge: 'Alasan Ketidaksesuaian',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: (() => {
                    const sorted = [...series.value].filter((s) => (s.count || 0) > 0).sort((a, b) => (b.count || 0) - (a.count || 0));
                    const top = sorted[0];
                    if (!top) return 'Data alasan ketidaksesuaian tersaji lengkap.';
                    const nextList = sorted.slice(1);
                    const nextCount = nextList[0]?.count;
                    const nextTies = nextCount !== undefined ? nextList.filter((s) => s.count === nextCount) : [];
                    const nextText = nextTies.length > 0
                        ? `, disusul oleh ${nextTies.map((s) => `"${s.label}"`).join(' dan ')} masing-masing ${nextCount} pilihan (${formatPercentage(nextTies[0].percentage)})`
                        : '';
                    return `Alasan terbanyak yang disampaikan alumni adalah "${top.label}" dengan ${top.count} pilihan (${formatPercentage(top.percentage)})${nextText}.`;
                })(),
                detail: 'Instrumen F16 bersifat pilihan ganda (multiple choice) di mana responden dapat memilih lebih dari satu alasan yang mendasari keputusan bekerja di luar bidang pendidikan.',
            },
        },
    ];

    if (lainnyaRecords.value.length > 0) {
        list.push({
            key: 'lainnya_detail',
            chartType: 'word_cloud',
            tabLabel: `Awan Kata Lainnya (${lainnyaRecords.value.length})`,
            title: 'Awan Kata (Word Cloud) Alasan Ketidaksesuaian Lainnya',
            description: 'Visualisasi frekuensi kata kunci dari pertimbangan personal dan alasan alternatif yang disampaikan alumni pada instrumen F16.',
            wordCloudTitle: 'Awan Kata (Word Cloud) Alasan Mengambil Pekerjaan Lainnya',
            wordCloudSubtitle: 'Visualisasi kata kunci dari motivasi kerja alumni di luar opsi baku instrumen F16.',
            wordCloudRecords: lainnyaRecords.value,
            option: barOption.value,
            tableData: lainnyaTable.value,
            height: 380,
            analysis: {
                title: 'Kilas Isian Bebas F16',
                statusBadge: 'Word Cloud',
                badgeClass: 'bg-amber-50 text-amber-800 border border-amber-200',
                lead: `Terdapat ${lainnyaRecords.value.length} alumni yang mencantumkan penjelasan alasan khusus di luar opsi baku yang diolah dalam bentuk awan kata.`,
                detail: 'Membantu universitas memahami motivasi unik karir alumni dalam dinamika pasar tenaga kerja modern seperti peluang bisnis, fleksibilitas kerja, dan pengembangan minat baru.',
            },
        });
    }

    return list;
});
</script>

<template>
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 17"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
