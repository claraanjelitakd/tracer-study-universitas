<script setup>
/**
 * Halaman Business Intelligence Grafik Evaluasi Atasan (Pengguna Lulusan).
 *
 * Mengadopsi arsitektur terpadu Grafik Universitas & Grafik Prodi:
 * 1. Fokus Indikator Tunggal (One Focused Indicator at a Time) melalui selektor terpadu:
 *    - Indikator 01: Evaluasi Aspek Kinerja Lulusan (Horizontal Stacked Bar 100% Skala Likert 1-5)
 *    - Indikator 02: Tingkat Kesiapan Kerja Alumni (Horizontal Stacked Bar Distribusi Kesiapan)
 * 2. Interaktivitas Klik & Cross-Filtering Dinamis ("Don't Make Me Think"):
 *    - Saat batang atau segmen pilihan jawaban diklik, tabel responden di bawahnya langsung
 *      menyaring alumni, atasan langsung, dan perusahaan pembentuk data tersebut secara instan.
 * 3. Bebas Emotikon/Emoji dan Mengikuti Palet Institusional UKDW (#0D542B).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Sidebar from '../Components/Sidebar.vue';
import AnalyticsEChart from '@/components/analytics/AnalyticsEChart.vue';
import AnalyticsFocusBanner from '@/components/analytics/AnalyticsFocusBanner.vue';
import AnalyticsDownloadIcon from '@/components/analytics/AnalyticsDownloadIcon.vue';
import PaginationControls from '@/components/PaginationControls.vue';
import {
    baseOption,
    escapeHtml,
    formatNumber,
    cardRoundingNote,
    formatCardPercentage,
} from '@/components/analytics/analyticsChartOptions';
import { generateAnalyticsPdf } from '@/utils/analyticsPdfExporter';
import { exportToCsv } from '@/utils/csvExporter';

// Props awal berisi payload evaluasi atasan dari `AtasanAnalyticsController` via `AtasanAnalyticsService::build()`.
const props = defineProps({
    // Data admin yang sedang login (dari Auth session, menentukan `analyticsBaseUrl` prefix role).
    user: { type: Object, default: () => ({}) },
    // Payload analitik evaluasi pengguna lulusan:
    // `{ filters: { selected_year, selected_kode_prodi, available_years, prodis }, summary: { population, submitted, pending, response_rate, average_score }, question_stats: [], readiness: {}, prodi_metrics: [], records: [], has_data: boolean }`.
    analytics: { type: Object, default: () => ({ filters: {}, summary: {}, question_stats: [], records: [] }) },
});

// Menyimpan payload aktif agar filter dapat memperbarui grafik tanpa reload penuh.
const currentAnalytics = ref(props.analytics);
// Menandai proses pemuatan data JSON.
const isLoading = ref(false);
// Menyimpan pesan error yang dapat dibaca pengguna.
const loadError = ref('');
// Menahan request agar perubahan filter berurutan tidak membuat banyak query.
let filterTimer = null;

// Filter tahun lulusan, angkatan masuk, dan program studi yang aktif.
const selectedYear = ref(String(props.analytics?.filters?.selected_year || 'ALL'));
// State untuk menyimpan filter angkatan masuk alumni yang dipilih.
const selectedAngkatan = ref(String(props.analytics?.filters?.selected_angkatan || 'ALL'));
// State untuk menyimpan filter program studi yang dipilih.
const selectedProdiId = ref(String(props.analytics?.filters?.selected_kode_prodi || ''));

// Kunci penyimpanan tab analitik agar pilihan Grafik/Data konsisten lintas indikator.
const ANALYTICS_PANEL_STORAGE_KEY = 'tracer.analytics.atasan.active-panel';

// Membaca tab terakhir dengan fallback aman untuk SSR atau browser tanpa localStorage.
const storedAnalyticsPanel = () => {
    if (typeof window === 'undefined') return 'charts';
    const storedPanel = window.localStorage.getItem(ANALYTICS_PANEL_STORAGE_KEY);
    return ['charts', 'data'].includes(storedPanel) ? storedPanel : 'charts';
};

// Panel navigasi utama: 'charts' (Grafik & Analisis) atau 'data' (Data Responden).
const activePanel = ref(storedAnalyticsPanel());

// Menyimpan tab aktif ke localStorage.
watch(activePanel, (panel) => {
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(ANALYTICS_PANEL_STORAGE_KEY, panel);
    }
});

// Mengambil bagian payload yang dipakai bersama oleh kartu, grafik, dan tabel.
const filters = computed(() => currentAnalytics.value?.filters || {});
// Mengambil ringkasan statistik evaluasi atasan dari payload aktif.
const summary = computed(() => currentAnalytics.value?.summary || {});
// Mengambil daftar statistik jawaban per butir pertanyaan evaluasi.
const questionStats = computed(() => currentAnalytics.value?.question_stats || []);
// Mengambil data distribusi tingkat kesiapan kerja alumni.
const readiness = computed(() => currentAnalytics.value?.readiness || {});
// Mengambil daftar seluruh catatan responden evaluasi atasan.
const records = computed(() => currentAnalytics.value?.records || []);
// Menentukan apakah payload memiliki data evaluasi yang dapat ditampilkan.
const hasData = computed(() => Boolean(currentAnalytics.value?.has_data));

// Daftar butir pertanyaan berjenis Likert 5 poin yang memiliki jawaban valid.
const likertItems = computed(() => questionStats.value.filter((item) => item.type === 'likert_5' && item.valid_count > 0));

// Opsi daftar indikator utama evaluasi atasan dihitung dinamis dari data instrumen.
const indicatorOptions = computed(() => [
    {
        key: 'kinerja',
        code: 'Indikator 01',
        title: 'Evaluasi Aspek Kinerja Lulusan',
        label: 'Evaluasi Aspek Kinerja Lulusan',
        badge: `${likertItems.value.length || 13} Butir Kompetensi`,
        shortLabel: 'Kinerja Lulusan',
        description: `Distribusi penilaian atasan langsung terhadap ${likertItems.value.length || 13} butir aspek kompetensi alumni pada skala Likert 1-5.`,
    },
    {
        key: 'kesiapan',
        code: 'Indikator 02',
        title: 'Tingkat Kesiapan Kerja Alumni',
        label: 'Tingkat Kesiapan Kerja Alumni',
        badge: 'Adaptasi Kerja',
        shortLabel: 'Kesiapan Kerja',
        description: 'Distribusi kesiapan alumni saat pertama kali mulai bekerja dan beradaptasi di lingkungan profesional.',
    },
]);

// Indikator aktif yang dipilih pengguna.
const selectedIndicatorKey = ref('kinerja');
// Mengambil metadata indikator evaluasi atasan yang sedang dipilih.
const currentIndicator = computed(() => indicatorOptions.value?.find((i) => i.key === selectedIndicatorKey.value) || indicatorOptions.value?.[0] || {});

// State buka/tutup dropdown kustom Pilih Indikator.
const indicatorDropdownOpen = ref(false);
const indicatorDropdownRef = ref(null);

// Memilih indikator dari dropdown kustom dan menutup menu.
const selectIndicatorOption = (key) => {
    selectedIndicatorKey.value = key;
    indicatorDropdownOpen.value = false;
};

// Menutup dropdown kustom saat user klik di luar area pemilih indikator atau menekan Escape.
const handleIndicatorDropdownOutside = (event) => {
    if (indicatorDropdownOpen.value && indicatorDropdownRef.value && !indicatorDropdownRef.value.contains(event.target)) {
        indicatorDropdownOpen.value = false;
    }
};

const handleIndicatorDropdownEscape = (event) => {
    if (event.key === 'Escape' && indicatorDropdownOpen.value) {
        indicatorDropdownOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', handleIndicatorDropdownOutside);
    document.addEventListener('keydown', handleIndicatorDropdownEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleIndicatorDropdownOutside);
    document.removeEventListener('keydown', handleIndicatorDropdownEscape);
});

// Mode visualisasi dalam indikator aktif: 'chart' (Visualisasi) atau 'table' (Data Ringkasan Tabulasi).
const activeViewMode = ref('chart');

// State cross-filtering: elemen grafik yang sedang diklik user.
const selectedItem = ref(null);

// State pencarian dan paginasi untuk tabel data responden.
const tableSearch = ref('');
// Nomor halaman aktif pada paginasi tabel data responden.
const currentPage = ref(1);
// Jumlah baris data yang ditampilkan per halaman pada tabel responden.
const rowsPerPage = ref(15);

// Reset seleksi elemen grafik saat indikator utama berubah.
watch(selectedIndicatorKey, () => {
    selectedItem.value = null;
    currentPage.value = 1;
});

// Ringkasan aspek kinerja dengan nilai tertinggi dan area peningkatan.
const performanceHighlights = computed(() => {
    const items = [...likertItems.value];
    if (items.length === 0) {
        return { highest: null, lowest: null, overallAverage: null };
    }

    items.sort((a, b) => (b.average ?? 0) - (a.average ?? 0));
    const highest = items[0];
    const lowest = items[items.length - 1];
    const totalScore = items.reduce((acc, curr) => acc + (curr.average ?? 0), 0);
    const overallAverage = Number((totalScore / items.length).toFixed(1));

    return { highest, lowest, overallAverage };
});

// Ringkasan tingkat kesiapan kerja alumni.
const readinessHighlights = computed(() => {
    const distribution = readiness.value?.distribution || [];
    const total = distribution.reduce((sum, item) => sum + (item.count || 0), 0);
    if (total === 0) {
        return { readyRate: 0, topLabel: '-', total: 0 };
    }

    const readyCount = distribution
        .filter((item) => ['sangat siap', 'cukup siap'].includes(String(item.label || '').trim().toLowerCase()))
        .reduce((sum, item) => sum + (item.count || 0), 0);

    const sorted = [...distribution].sort((a, b) => (b.count || 0) - (a.count || 0));

    return {
        readyRate: Number(((readyCount / total) * 100).toFixed(1)),
        topLabel: sorted[0]?.label || '-',
        total,
    };
});

// -----------------------------------------------------------------------------
// STANDAR SKALA & WARNA LIKERT EVALUASI ATASAN (Mengadopsi Indikator 02)
// 1 = Sangat Kurang (Merah), 2 = Kurang (Oranye), 3 = Cukup (Kuning),
// 4 = Baik (Hijau Muda), 5 = Sangat Baik (Hijau Tua UKDW).
// Urutan array 1 -> 5 agar tumpukan batang horizontal dimulai dari kiri (Level 1).
// -----------------------------------------------------------------------------
const likertScaleLevels = [
    { level: 1, label: 'Sangat Kurang', color: '#B91C1C' }, // Merah tegas.
    { level: 2, label: 'Kurang', color: '#EA580C' },        // Oranye gelap.
    { level: 3, label: 'Cukup', color: '#FACC15' },         // Kuning cerah.
    { level: 4, label: 'Baik', color: '#5EBA7D' },          // Hijau sedang.
    { level: 5, label: 'Sangat Baik', color: '#1E6B37' },   // Hijau primer UKDW.
];

// Mengonversi label teks jawaban menjadi angka tingkat skala Likert 1 sampai 5.
const getLikertLevelFromLabel = (label) => {
    const l = String(label || '').toLowerCase().trim();
    if (!l) return 3;

    // Level 1: Sangat Kurang / Sangat Rendah / Tidak Sama Sekali
    if (l.includes('sangat kurang') || l.includes('sangat rendah') || l.includes('tidak') || l.includes('sangat kecil')) {
        return 1;
    }
    // Level 5: Sangat Baik / Sangat Tinggi / Sangat Besar
    if (l.includes('sangat baik') || l.includes('sangat tinggi') || l.includes('sangat besar') || l.includes('sangat mampu')) {
        return 5;
    }
    // Level 2: Kurang / Rendah / Kecil
    if (l.includes('kurang') || l.includes('rendah') || l.includes('kecil') || l.includes('jarang')) {
        return 2;
    }
    // Level 3: Cukup / Sedang
    if (l.includes('cukup') || l.includes('sedang')) {
        return 3;
    }
    // Level 4: Baik / Tinggi / Besar (setelah melewati filter 'sangat' dan 'kurang')
    if (l.includes('baik') || l.includes('tinggi') || l.includes('besar') || l.includes('mampu')) {
        return 4;
    }

    return 3;
};

// -----------------------------------------------------------------------------
// 1. GRAFIK INDIKATOR 01: STACKED BAR ASPEK KINERJA LULUSAN
// Sumbu Y = Aspek Kinerja, Sumbu X = Jumlah Respon Atasan (n), Segmen = Skala Likert 1-5 (%)
// Legenda diposisikan di sisi kanan grafik dengan warna yang sinkron 100%.
// -----------------------------------------------------------------------------
const kinerjaStackedOption = computed(() => {
    const items = likertItems.value;
    const aspectNames = items.map((item) => `${item.label || item.aspek} (n=${item.valid_count})`);

    const seriesList = likertScaleLevels.map((scale) => {
        const data = items.map((item) => {
            const dist = item.distribution || [];
            const matchedDist = dist.find((d) => getLikertLevelFromLabel(d.label) === scale.level);
            const count = matchedDist ? matchedDist.count : 0;
            const total = item.valid_count > 0 ? item.valid_count : 1;
            const percentage = Number(((count / total) * 100).toFixed(1));

            const isSelected = !selectedItem.value
                || (selectedItem.value.type === 'aspek_opsi'
                    && selectedItem.value.kode === item.kode
                    && selectedItem.value.level === scale.level);

            return {
                value: count,
                count,
                total: item.valid_count,
                percentage,
                aspek: item.label || item.aspek,
                kode: item.kode,
                scaleLevel: scale.level,
                scaleLabel: scale.label,
                itemStyle: {
                    color: scale.color,
                    opacity: isSelected ? 1 : 0.25,
                    borderColor: '#FFFFFF',
                    borderWidth: 1.5,
                },
            };
        });

        return {
            name: `${scale.level} - ${scale.label}`,
            type: 'bar',
            stack: 'total',
            stackOrder: scale.level,
            barMaxWidth: 26,
            itemStyle: {
                color: scale.color,
            },
            label: { show: true, position: 'inside' }, // Isi, ukuran, dan warna angka diatur terpusat di normalizeAnalyticsOption().
            data,
        };
    });

    return {
        ...baseOption(summary.value.submitted || 0),
        themePalette: likertScaleLevels.map((s) => s.color),
        legend: {
            show: true,
            orient: 'vertical',
            right: 16,
            top: 'middle',
            icon: 'rect',
            itemWidth: 14,
            itemHeight: 12,
            itemGap: 12,
            data: [
                '5 - Sangat Baik',
                '4 - Baik',
                '3 - Cukup',
                '2 - Kurang',
                '1 - Sangat Kurang',
            ],
            textStyle: { color: '#334155', fontSize: 11, fontWeight: 600 },
        },
        grid: { left: 24, right: 180, top: 20, bottom: 36, containLabel: true },
        xAxis: {
            type: 'value',
            min: 0,
            minInterval: 1,
            name: 'Jumlah respon atasan (n)',
            nameLocation: 'middle',
            nameGap: 24,
            axisLabel: {
                formatter: (val) => Math.round(val),
                color: '#64748B',
                fontSize: 11,
            },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            data: aspectNames,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            axisLabel: {
                color: '#1E293B',
                fontSize: 11,
                fontWeight: 600,
                width: 230,
                overflow: 'break',
                lineHeight: 14,
            },
        },
        tooltip: {
            trigger: 'item',
            formatter: (params) => {
                const d = params.data || {};
                if (!d.aspek || d.scaleLevel === undefined) return '';
                return `
                    <div style="min-width: 200px; font-family: inherit;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;">
                            ${escapeHtml(d.aspek)}
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Penilaian: <strong style="color: #0F172A;">${escapeHtml(d.scaleLabel)}</strong>
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Jumlah Respon: <strong style="color: #0D542B; font-size: 13px;">${formatNumber(d.count, 0)} atasan</strong>
                        </div>
                        <div style="font-size: 11px; color: #64748B;">
                            Proporsi: <strong style="color: #334155;">${formatNumber(d.percentage, 1)}%</strong> dari total ${formatNumber(d.total, 0)} atasan
                        </div>
                        <div style="margin-top: 6px; padding-top: 4px; border-top: 1px dashed #E2E8F0; font-size: 10px; color: #0D542B; font-weight: 600;">
                            Klik batang untuk menyaring responden alumni
                        </div>
                    </div>
                `;
            },
        },
        series: seriesList,
    };
});

// Tabel Ringkasan Aspek Kinerja untuk Tab Data Ringkasan.
const kinerjaSummaryTable = computed(() => {
    const items = likertItems.value;
    const columns = [
        { key: 'aspek', label: 'Aspek Kompetensi' },
        { key: 'valid_count', label: 'Total Respon (n)', align: 'right' },
        { key: 'average', label: 'Rata-rata Skor (1-5)', align: 'center' },
        { key: 'sangat_baik', label: 'Sangat Baik (5)', align: 'right' },
        { key: 'baik', label: 'Baik (4)', align: 'right' },
        { key: 'cukup', label: 'Cukup (3)', align: 'right' },
        { key: 'kurang', label: 'Kurang (2)', align: 'right' },
        { key: 'sangat_kurang', label: 'Sangat Kurang (1)', align: 'right' },
    ];

    const rows = items.map((item) => {
        const dist = item.distribution || [];
        const total = item.valid_count > 0 ? item.valid_count : 1;
        const getPct = (lvl) => {
            const m = dist.find((d) => getLikertLevelFromLabel(d.label) === lvl);
            const cnt = m ? m.count : 0;
            return `${cnt} (${((cnt / total) * 100).toFixed(1)}%)`;
        };

        return {
            aspek: item.label || item.aspek,
            valid_count: formatNumber(item.valid_count, 0),
            average: item.average ? `${item.average} / 5` : '-',
            sangat_baik: getPct(5),
            baik: getPct(4),
            cukup: getPct(3),
            kurang: getPct(2),
            sangat_kurang: getPct(1),
        };
    });

    return { columns, rows };
});

// -----------------------------------------------------------------------------
// 2. GRAFIK INDIKATOR 02: KESIAPAN KERJA ALUMNI (HORIZONTAL BAR DENGAN PERSENTASE)
// Sumbu Y = Kategori Kesiapan, Sumbu X = Jumlah Jawaban Atasan, Label = Persentase (%)
// -----------------------------------------------------------------------------
// Kamus warna semantik untuk 4 tingkat kesiapan kerja alumni.
const readinessColors = {
    'sangat siap': '#1E6B37', // Hijau institusi UKDW: Sangat siap.
    'cukup siap': '#5EBA7D',  // Hijau lembut: Cukup siap.
    'kurang siap': '#EA580C', // Oranye: Kurang siap.
    'tidak siap': '#B91C1C',  // Merah: Tidak siap.
};

// Menyusun konfigurasi grafik batang horizontal distribusi tingkat kesiapan kerja alumni.
const readinessOption = computed(() => {
    const distribution = readiness.value?.distribution || [];
    const total = distribution.reduce((sum, item) => sum + (item.count || 0), 0);
    const labels = distribution.map((item) => item.label);
    const counts = distribution.map((item) => item.count);

    // Susun data batang per kategori kesiapan beserta warna dan status sorotan klik.
    const seriesData = distribution.map((item) => {
        const count = Number(item.count || 0);
        const pct = total > 0 ? Number(((count / total) * 100).toFixed(1)) : 0;
        const norm = String(item.label || '').trim().toLowerCase();
        const barColor = readinessColors[norm] || '#5EBA7D';
        const isSelected = !selectedItem.value
            || (selectedItem.value.type === 'kesiapan' && selectedItem.value.label.toLowerCase() === norm);

        return {
            name: item.label,
            value: count,
            percentage: pct,
            total,
            itemStyle: {
                color: barColor, // Warna batang mengikuti readinessColors.
                opacity: isSelected ? 1 : 0.25, // Redupkan kategori lain jika ada yang sedang diklik.
                borderRadius: [0, 4, 4, 0], // Sudut kanan batang dibulatkan 4px.
            },
        };
    });

    return {
        ...baseOption(total),
        grid: { left: 24, right: 84, top: 20, bottom: 36, containLabel: true },
        // Sumbu X: jumlah alumni yang dinilai atasan (bilangan bulat).
        xAxis: {
            type: 'value',
            minInterval: 1,
            name: 'Jumlah alumni dinilai (n)',
            nameLocation: 'middle',
            nameGap: 24,
            axisLabel: { color: '#64748B', fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y: daftar kategori tingkat kesiapan kerja.
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            axisLabel: { color: '#1E293B', fontSize: 12, fontWeight: 600 },
        },
        // Tooltip HTML menampilkan jumlah respon, proporsi %, dan petunjuk klik filter.
        tooltip: {
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `
                    <div style="font-family: inherit; font-size: 12px;">
                        <div style="font-weight: 700; color: #0F172A; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 4px;">
                            ${escapeHtml(data.name)}
                        </div>
                        <div style="color: #475569;">Jumlah Respon: <strong style="color: #0D542B;">${formatNumber(data.value, 0)} alumni</strong></div>
                        <div style="color: #475569;">Proporsi: <strong style="color: #0F172A;">${data.percentage}%</strong> dari ${formatNumber(data.total, 0)} atasan</div>
                        <div style="margin-top: 4px; font-size: 10px; color: #0D542B; font-weight: 600;">Klik batang untuk menyaring responden alumni</div>
                    </div>
                `;
            },
        },
        // Seri batang horizontal tunggal dengan label persentase di sebelah kanan batang.
        series: [{
            name: 'Kesiapan Kerja',
            type: 'bar',
            data: seriesData,
            barWidth: 26,
            label: {
                show: true,
                position: 'right',
                formatter: ({ data }) => `${formatNumber(data.percentage, 1)}% (${formatNumber(data.value, 0)})`,
                color: '#1E293B',
                fontWeight: 700,
                fontSize: 11,
                distance: 6,
            },
        }],
    };
});

// Tabel Ringkasan Kesiapan Kerja untuk Tab Data Ringkasan.
const readinessSummaryTable = computed(() => {
    const distribution = readiness.value?.distribution || [];
    const total = distribution.reduce((sum, item) => sum + (item.count || 0), 0);

    return {
        columns: [
            { key: 'label', label: 'Tingkat Kesiapan Kerja' },
            { key: 'count', label: 'Jumlah Alumni Dinilai (n)', align: 'right' },
            { key: 'percentage', label: 'Proporsi (%)', align: 'right' },
        ],
        rows: distribution.map((item) => {
            const count = Number(item.count || 0);
            const pct = total > 0 ? ((count / total) * 100).toFixed(1) : 0;
            return {
                label: item.label,
                count: formatNumber(count, 0),
                percentage: `${pct}%`,
            };
        }),
    };
});

// -----------------------------------------------------------------------------
// EVENT HANDLER KLIK GRAFIK & CROSS-FILTERING REAKTIF
// -----------------------------------------------------------------------------
const handleChartSelect = (params) => {
    if (!params) return;

    if (selectedIndicatorKey.value === 'kinerja') {
        const d = params.data;
        if (d && d.kode && d.scaleLevel) {
            if (selectedItem.value?.type === 'aspek_opsi'
                && selectedItem.value.kode === d.kode
                && selectedItem.value.level === d.scaleLevel) {
                selectedItem.value = null;
            } else {
                selectedItem.value = {
                    type: 'aspek_opsi',
                    kode: d.kode,
                    aspek: d.aspek,
                    level: d.scaleLevel,
                    opsi: d.scaleLabel,
                };
            }
        }
    } else if (selectedIndicatorKey.value === 'kesiapan') {
        const label = params.name || params.data?.name;
        if (label) {
            if (selectedItem.value?.type === 'kesiapan' && selectedItem.value.label === label) {
                selectedItem.value = null;
            } else {
                selectedItem.value = {
                    type: 'kesiapan',
                    label,
                };
            }
        }
    }

    currentPage.value = 1;
};

// Reset seleksi filter grafik aktif.
const resetSelection = () => {
    selectedItem.value = null;
    currentPage.value = 1;
};

// Label deskriptif filter grafik aktif untuk ditampilkan pada banner context.
const selectedFilterLabel = computed(() => {
    const sel = selectedItem.value;
    if (!sel) return '';
    if (sel.type === 'aspek_opsi') return `${sel.aspek} · Nilai: ${sel.opsi}`;
    if (sel.type === 'kesiapan') return `Kesiapan Kerja: ${sel.label}`;
    return '';
});

// Mengambil jawaban evaluasi atasan untuk kode pertanyaan tertentu (toleran prefix EVA_).
const getRecordAnswer = (record, kode) => {
    if (!record?.answers || !kode) return '';
    return record.answers[kode]
        || record.answers[`EVA_${kode}`]
        || record.answers[kode.replace(/^EVA_/, '')]
        || '';
};

// Menyaring records berdasarkan filter grafik aktif (cross-filtering saat batang kinerja/kesiapan diklik).
const selectedRecords = computed(() => {
    const list = records.value; // Daftar seluruh responden evaluasi atasan.
    const sel = selectedItem.value; // Objek item grafik yang sedang dipilih user.
    if (!sel) return list; // Jika belum ada yang diklik, kembalikan semua data.

    // Kasus 1: Jika user mengklik segmen skor Likert pada grafik Kinerja Lulusan.
    if (sel.type === 'aspek_opsi') {
        return list.filter((r) => {
            const rawAns = getRecordAnswer(r, sel.kode);
            if (!rawAns) return false;

            // Cocokkan berdasarkan level skala (1-5) atau label teks pilihannya.
            return getLikertLevelFromLabel(rawAns) === Number(sel.level)
                || String(rawAns).trim().toLowerCase() === String(sel.opsi).trim().toLowerCase();
        });
    }

    // Kasus 2: Jika user mengklik batang kategori pada grafik Kesiapan Kerja.
    if (sel.type === 'kesiapan') {
        return list.filter((r) => {
            const rawAns = getRecordAnswer(r, 'tingkat_kesiapan_kerja');
            return String(rawAns).trim().toLowerCase() === String(sel.label).trim().toLowerCase();
        });
    }

    return list;
});

// Menyaring tabel data responden berdasarkan kata kunci pencarian (nama, NIM, prodi, perusahaan, atau nama atasan).
const filteredRecords = computed(() => {
    const list = selectedRecords.value;
    const query = tableSearch.value.trim().toLowerCase();
    if (!query) return list;

    return list.filter((r) => [r.nama, r.nim, r.nama_prodi, r.nama_perusahaan, r.nama_atasan]
        .some((val) => String(val || '').toLowerCase().includes(query)));
});

// Menghitung jumlah total halaman paginasi tabel responden (minimal 1).
const totalPages = computed(() => Math.max(1, Math.ceil(filteredRecords.value.length / rowsPerPage.value)));
// Mengambil potongan data responden sesuai halaman aktif dan batas baris per halaman.
const paginatedRecords = computed(() => {
    const start = (currentPage.value - 1) * rowsPerPage.value;
    return filteredRecords.value.slice(start, start + rowsPerPage.value);
});

// Reset halaman paginasi ke halaman 1 jika kata kunci pencarian atau jumlah baris per halaman berubah.
watch([tableSearch, rowsPerPage], () => {
    currentPage.value = 1;
});
// Menjaga nomor halaman aktif agar tidak melebihi total halaman yang tersedia.
watch(totalPages, () => {
    if (currentPage.value > totalPages.value) currentPage.value = totalPages.value;
});

// Menentukan prefix URL dasar rute analitik (/prodi, /fakultas, /biro3, atau /superadmin) dari URL browser aktif.
const analyticsBaseUrl = computed(() => {
    if (typeof window !== 'undefined') {
        const path = window.location.pathname;
        if (path.startsWith('/prodi')) return '/prodi';
        if (path.startsWith('/fakultas')) return '/fakultas';
        if (path.startsWith('/biro3')) return '/biro3';
    }
    return '/superadmin';
});

// Membentuk URL halaman detail profil & kuesioner alumni sesuai peran admin yang sedang login.
const detailUrl = (record) => {
    const detailBaseUrl = analyticsBaseUrl.value === '/fakultas'
        ? '/fakultas/analitik'
        : ['/prodi', '/biro3'].includes(analyticsBaseUrl.value)
            ? `${analyticsBaseUrl.value}/analitik`
        : analyticsBaseUrl.value;

    return `${detailBaseUrl}/alumni/${record.biodata_id}`;
};

// Memvalidasi URL LinkedIn agar hanya tautan HTTP/HTTPS ke domain `linkedin.com` yang boleh diklik.
const isValidLinkedInProfileUrl = (value) => {
    if (!value) return false;
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) && /(^|\.)linkedin\.com$/i.test(url.hostname);
    } catch {
        return false;
    }
};

// Memuat payload JSON baru secara asinkron (dengan jeda debounce 250ms) saat filter tahun atau prodi berubah.
const scheduleLoad = () => {
    clearTimeout(filterTimer); // Batalkan timer sebelumnya agar tidak mengirim banyak request bertumpuk.
    filterTimer = setTimeout(async () => {
        isLoading.value = true; // Tampilkan status loading di UI.
        loadError.value = '';   // Bersihkan pesan error sebelumnya.
        selectedItem.value = null; // Reset filter klik grafik sebelumnya.
        const params = new URLSearchParams({
            tahun: selectedYear.value,
            angkatan: selectedAngkatan.value,
            kode_prodi: selectedProdiId.value,
        });

        try {
            // Ambil JSON data evaluasi atasan dari endpoint `/analitik-atasan/data`.
            const response = await fetch(`${analyticsBaseUrl.value}/analitik-atasan/data?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error('analytics-request-failed');
            }
            currentAnalytics.value = await response.json(); // Perbarui state data halaman.
            selectedAngkatan.value = String(currentAnalytics.value?.filters?.selected_angkatan || 'ALL');
            currentPage.value = 1; // Kembalikan paginasi ke halaman 1.
        } catch (error) {
            console.error('Gagal memuat grafik evaluasi atasan:', error);
            loadError.value = 'Gagal memuat data grafik evaluasi atasan.';
        } finally {
            isLoading.value = false; // Matikan status loading.
        }
    }, 250);
};

// Mengembalikan filter ke tahun lulusan terakhir, semua angkatan ('ALL'), dan program studi default, lalu memuat ulang data.
const resetFilters = () => {
    const latestYear = (filters.value.available_years || []).find((year) => year !== 'ALL') || 'ALL';
    selectedYear.value = String(latestYear);
    selectedAngkatan.value = 'ALL';
    selectedProdiId.value = props.user?.role === 'admin_prodi' && props.user?.kode_prodi ? String(props.user.kode_prodi) : '';
    selectedItem.value = null;
    tableSearch.value = '';
    currentPage.value = 1;
    scheduleLoad();
};

// Mengunduh berkas laporan PDF analisis lengkap evaluasi atasan beserta gambar grafik dan tabel ringkasan.
const printCategoryReport = () => {
    // Ambil gambar PNG base64 dari komponen AnalyticsEChart lewat ref.
    const chartBase64 = echartRef.value?.getImageDataUrl ? echartRef.value.getImageDataUrl() : null;

    let headers = [];
    let rows = [];

    // Susun header & baris tabel PDF sesuai indikator aktif ('kinerja' vs 'kesiapan').
    if (selectedIndicatorKey.value === 'kinerja') {
        headers = (kinerjaSummaryTable.value?.columns || []).map((c) => c.label);
        rows = (kinerjaSummaryTable.value?.rows || []).map((r) => [
            r.aspek || '-',
            formatNumber(r.valid_count || 0, 0),
            String(r.average ?? '-'),
            String(r.sangat_baik ?? 0),
            String(r.baik ?? 0),
            String(r.cukup ?? 0),
            String(r.kurang ?? 0),
            String(r.sangat_kurang ?? 0),
        ]);
    } else {
        headers = (readinessSummaryTable.value?.columns || []).map((c) => c.label);
        rows = (readinessSummaryTable.value?.rows || []).map((r) => [
            r.label || '-',
            formatNumber(r.count || 0, 0),
            String(r.percentage ?? '-'),
        ]);
    }

    const titleText = currentIndicator.value?.label || 'Evaluasi Pengguna Lulusan (Atasan)';
    const summaryNarrative = selectedIndicatorKey.value === 'kinerja'
        ? `Rata-rata agregat skor kinerja alumni: ${performanceHighlights.value.overallAverage || '-'} / 5. Aspek tertinggi: ${performanceHighlights.value.highest?.aspek || '-'} (${performanceHighlights.value.highest?.average || '-'}/5). Fokus peningkatan: ${performanceHighlights.value.lowest?.aspek || '-'} (${performanceHighlights.value.lowest?.average || '-'}/5).`
        : `Ringkasan evaluasi pengguna lulusan berdasarkan ${formatNumber(summary.value?.submitted || 0, 0)} respon atasan.`;

    const prodiText = selectedProdiId.value
        ? ((filters.value.prodis || []).find((p) => String(p.id) === String(selectedProdiId.value))?.nama_prodi || 'Program Studi Terpilih')
        : 'Semua Program Studi';

    // Panggil utility PDF exporter untuk membuat dan mengunduh file PDF.
    generateAnalyticsPdf({
        title: titleText,
        subtitle: 'Laporan Evaluasi Kepuasan Pengguna Lulusan UKDW',
        cohortYear: selectedYear.value === 'ALL' ? 'Semua Tahun' : selectedYear.value,
        scopeName: prodiText,
        summaryText: summaryNarrative,
        chartImageBase64: chartBase64,
        tableHeaders: headers,
        tableRows: rows,
        fileName: `Laporan_Evaluasi_Atasan_${selectedIndicatorKey.value}_${selectedYear.value}`,
    });
};

// Mengunduh data responden (sesuai pilihan grafik dan pencarian) beserta jawaban tiap aspek.
const handleDownloadExcel = () => {
    const questions = [
        ...likertItems.value.map((item) => ({ kode: item.kode, label: item.label || item.aspek })),
        { kode: 'tingkat_kesiapan_kerja', label: 'Tingkat Kesiapan Kerja' },
    ];
    const columns = [
        { key: 'nim', label: 'NIM' },
        { key: 'nama', label: 'Nama Alumni' },
        { key: 'nama_prodi', label: 'Program Studi' },
        { key: 'nama_perusahaan', label: 'Perusahaan / Instansi' },
        { key: 'nama_atasan', label: 'Nama Atasan Langsung' },
        { key: 'average_score', label: 'Rata-rata Skor' },
        ...questions.map(({ kode, label }) => ({ key: `jawaban_${kode}`, label })),
    ];
    const rows = filteredRecords.value.map((record) => ({
        ...record,
        ...Object.fromEntries(questions.map(({ kode }) => [`jawaban_${kode}`, getRecordAnswer(record, kode)])),
    }));
    exportToCsv(columns, rows, `data-evaluasi-atasan-${selectedIndicatorKey.value}-${selectedYear.value}.csv`.toLowerCase());
};

// Referensi komponen EChart untuk memanggil downloadPng() dan getImageDataUrl().
const echartRef = ref(null);

// Mengunduh visualisasi grafik evaluasi atasan yang sedang aktif sebagai gambar PNG.
const handleDownloadChart = () => {
    if (activeViewMode.value !== 'chart') activeViewMode.value = 'chart'; // Pastikan mode grafik aktif sebelum ekspor.
    setTimeout(() => {
        const safeTitle = `grafik-evaluasi-atasan-${currentIndicator.value?.code || 'chart'}`.toLowerCase();
        echartRef.value?.downloadPng(safeTitle);
    }, 120);
};

// Menjaga state lokal tetap mengikuti props ketika halaman Inertia dinavigasi ulang.
watch(() => props.analytics, (value) => {
    currentAnalytics.value = value;
    selectedYear.value = String(value?.filters?.selected_year || 'ALL');
    selectedAngkatan.value = String(value?.filters?.selected_angkatan || 'ALL');
    selectedProdiId.value = String(value?.filters?.selected_kode_prodi || '');
}, { deep: true });

// Bersihkan timer debounce saat komponen dihancurkan agar tidak terjadi memory leak.
onBeforeUnmount(() => {
    clearTimeout(filterTimer);
});
</script>

<template>
    <Head title="Grafik Evaluasi Atasan - Tracer Study" />

    <div class="min-h-screen bg-[#F5F7F8] text-slate-900 lg:flex min-w-[1280px]">
        <Sidebar :user="user" active-menu="analytics-atasan" />

        <main class="min-w-0 flex-1 lg:pl-72">
            <!-- Header hijau institusi UKDW -->
            <header class="border-b border-emerald-900/40 bg-[#0D542B] px-5 py-7 text-white sm:px-8">
                <div class="w-full">
                    <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-emerald-100">
                        <Link :href="`${analyticsBaseUrl}/dashboard`" class="font-semibold hover:text-white">Dashboard</Link>
                        <span class="text-emerald-300/70">/</span>
                        <span class="rounded bg-white/10 px-2 py-0.5 font-bold text-white">Grafik Evaluasi Atasan</span>
                    </div>
                    <div class="mt-5 flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
                        <div class="min-w-0">
                            <h1 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Grafik Evaluasi Atasan</h1>
                            <p class="mt-2 max-w-3xl text-sm leading-6 text-emerald-100/90">Visualisasi komprehensif jawaban atasan langsung dan pengguna lulusan mengenai kinerja, kompetensi, dan kesiapan alumni di tempat kerja.</p>
                        </div>
                        <p class="text-xs text-emerald-100/90">Sumber aktif: Kuesioner Evaluasi Pengguna Lulusan</p>
                    </div>
                </div>
            </header>

            <div class="mt-5 space-y-5 px-5 pb-8 sm:px-8 w-full">
                <!-- Filter Bar Standar dengan Pemilih Indikator Terpadu -->
                <section class="bg-white p-5 shadow-lg shadow-slate-900/5 rounded-xl border border-slate-200">
                    <div class="grid gap-4 xl:grid-cols-[minmax(16rem,1.8fr)_minmax(13rem,1.2fr)_10rem_11rem_auto] xl:items-end">
                        <!-- Dropdown 1: Pemilih Indikator Evaluasi Atasan (kustom agar indikator aktif ditandai highlight abu-abu) -->
                        <div ref="indicatorDropdownRef" class="relative block min-w-0">
                            <span class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                                Pilih Indikator
                            </span>
                            <button
                                id="select-atasan-indicator"
                                type="button"
                                class="mt-2 flex h-11 w-full items-center justify-between gap-2 rounded-lg bg-slate-100 px-3 text-left text-sm font-bold text-slate-900 outline-none transition-colors hover:bg-slate-200/70 focus:bg-white focus:ring-2 focus:ring-[#0D542B] cursor-pointer"
                                :aria-expanded="indicatorDropdownOpen"
                                @click="indicatorDropdownOpen = !indicatorDropdownOpen"
                            >
                                <span class="truncate">{{ currentIndicator.code }}: {{ currentIndicator.title }}</span>
                                <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform" :class="{ 'rotate-180': indicatorDropdownOpen }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <!-- Panel Daftar Indikator: item aktif ditandai highlight abu-abu + garis kiri hijau UKDW -->
                            <div
                                v-if="indicatorDropdownOpen"
                                class="absolute left-0 z-50 mt-1.5 min-w-full w-max max-w-[min(92vw,34rem)] max-h-80 overflow-y-auto rounded-lg border border-slate-200 bg-white py-1.5 shadow-xl"
                            >
                                <div class="px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-500 border-b border-slate-100">
                                    {{ indicatorOptions.length }} indikator evaluasi atasan
                                </div>
                                <button
                                    v-for="opt in indicatorOptions"
                                    :key="opt.key"
                                    type="button"
                                    class="flex w-full items-center px-3 py-2 text-left text-sm leading-snug transition-colors cursor-pointer"
                                    :class="opt.key === selectedIndicatorKey
                                        ? 'bg-slate-200/80 font-extrabold text-slate-900 border-l-4 border-[#0D542B]'
                                        : 'text-slate-700 hover:bg-slate-100 font-medium'"
                                    @click="selectIndicatorOption(opt.key)"
                                >
                                    <span class="whitespace-normal">{{ opt.code }}: {{ opt.title }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Dropdown 2: Filter Program Studi (memicu scheduleLoad untuk ambil ulang JSON dari backend) -->
                        <label class="block min-w-0 text-xs font-bold uppercase tracking-wide text-slate-500">
                            Program Studi
                            <select
                                v-model="selectedProdiId"
                                class="mt-2 block h-11 w-full rounded-lg bg-slate-100 px-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]"
                                @change="scheduleLoad"
                            >
                                <option value="">Semua program studi</option>
                                <option v-for="prodi in filters.prodis || []" :key="prodi.id" :value="String(prodi.id)">
                                    {{ prodi.nama_prodi }}
                                </option>
                            </select>
                        </label>

                        <!-- Filter Tahun Lulusan -->
                        <label class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                            Tahun Lulusan
                            <select
                                v-model="selectedYear"
                                class="mt-2 block h-11 w-full rounded-lg bg-slate-100 px-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]"
                                @change="scheduleLoad"
                            >
                                <option v-for="year in filters.available_years || ['ALL']" :key="year" :value="String(year)">
                                    {{ year === 'ALL' ? 'Semua Tahun' : year }}
                                </option>
                            </select>
                        </label>

                        <!-- Filter Angkatan Masuk -->
                        <label class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                            Angkatan Masuk
                            <select
                                v-model="selectedAngkatan"
                                class="mt-2 block h-11 w-full rounded-lg bg-slate-100 px-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]"
                                @change="scheduleLoad"
                            >
                                <option v-for="angkatan in filters.available_angkatan || ['ALL']" :key="angkatan" :value="String(angkatan)">
                                    {{ angkatan === 'ALL' ? 'Semua Angkatan' : `Angkatan ${angkatan}` }}
                                </option>
                            </select>
                        </label>

                        <!-- Tombol Reset -->
                        <button
                            type="button"
                            class="grafik-tombol grafik-tombol-filter"
                            @click="resetFilters"
                        >
                            Reset filter
                        </button>
                    </div>

                    <div v-if="isLoading || loadError" class="mt-4 border-t border-slate-100 pt-3 text-sm">
                        <p v-if="isLoading" class="font-semibold text-[#0D542B]">Memperbarui data evaluasi atasan...</p>
                        <p v-if="loadError" class="font-semibold text-rose-700">{{ loadError }}</p>
                    </div>
                </section>

                <!-- Kartu KPI Ringkasan -->
                <section class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-5">
                        <div
                            v-for="card in [
                                { label: 'Populasi Evaluasi', value: formatNumber(summary.population), note: 'Undangan pada filter aktif' },
                                { label: 'Sudah Mengisi', value: formatNumber(summary.submitted), note: 'Evaluasi masuk dan valid' },
                                { label: 'Belum Mengisi', value: formatNumber(summary.pending), note: 'Menunggu jawaban atasan' },
                                { label: 'Response Rate', value: formatCardPercentage(summary.response_rate), exact: summary.response_rate, note: 'Evaluasi masuk / populasi' },
                                { label: 'Rata-rata Skor', value: summary.average_score ? `${summary.average_score} / 5` : '-', note: 'Skor agregat aspek Likert' },
                            ]"
                            :key="card.label"
                            class="flex min-h-28 flex-col justify-between rounded-xl border border-slate-200 bg-white p-4"
                        >
                            <div>
                                <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ card.label }}</dt>
                                <div class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                    <dd class="text-2xl font-extrabold tracking-tight text-slate-900">{{ card.value }}</dd>
                                    <p v-if="cardRoundingNote(card.exact)" class="whitespace-nowrap text-[11px] text-slate-500">{{ cardRoundingNote(card.exact) }}</p>
                                </div>
                            </div>
                            <p class="mt-2 min-h-12 2xl:min-h-0 border-t border-slate-100 pt-2 text-xs leading-relaxed text-slate-500">{{ card.note }}</p>
                        </div>
                    </div>
                </section>

                <!-- State Kosong bila Belum Ada Data -->
                <section v-if="!hasData" class="rounded-xl border border-slate-200 bg-white p-8 text-center">
                    <h2 class="text-xl font-extrabold">Belum ada evaluasi atasan pada filter ini</h2>
                    <p class="mt-2 text-sm text-slate-600">Grafik akan terisi otomatis setelah atasan mengirimkan evaluasi pengguna lulusan.</p>
                </section>

                <template v-else>
                    <!-- Navigasi Tab Utama: Grafik & Analisis vs Data Responden -->
                    <nav class="grafik-pilihan" role="tablist" aria-label="Tampilan evaluasi atasan">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activePanel === 'charts'"
                            class="grafik-pilihan-item flex-1"
                            :class="{ 'grafik-pilihan-aktif': activePanel === 'charts' }"
                            @click="activePanel = 'charts'"
                        >
                            Grafik & Analisis
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="activePanel === 'data'"
                            class="grafik-pilihan-item flex-1"
                            :class="{ 'grafik-pilihan-aktif': activePanel === 'data' }"
                            @click="activePanel = 'data'"
                        >
                            Data Responden ({{ selectedRecords.length }})
                        </button>
                    </nav>

                    <!-- TAB 1: GRAFIK & ANALISIS TERPADU -->
                    <div v-if="activePanel === 'charts'" class="space-y-5">
                        <!-- Kontainer Terpadu Indikator Tunggal (Sesuai Standar Grafik Univ & Prodi) -->
                        <article class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                            <!-- Header Indikator & Toggle Tampilan -->
                            <div class="border-b border-slate-100 pb-4">
                                <div class="flex flex-col justify-between gap-3 xl:flex-row xl:items-center">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="grafik-label">
                                                {{ currentIndicator.code }}
                                            </span>
                                            <span class="grafik-label">
                                                {{ currentIndicator.badge }}
                                            </span>
                                        </div>
                                        <h2 class="mt-2 text-xl font-extrabold text-slate-900 sm:text-2xl">
                                            {{ currentIndicator.title }}
                                        </h2>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-500 sm:text-sm">
                                            {{ currentIndicator.description }}
                                        </p>
                                    </div>

                                    <!-- Bilah Aksi Terpadu: Grafik | Data | Unduh Grafik | Unduh Excel | Laporan PDF -->
                                    <div class="grafik-aksi no-print self-start xl:shrink-0 xl:self-auto">
                                        <div class="grafik-pilihan" role="group" aria-label="Pilihan tampilan">
                                            <button
                                                type="button"
                                                class="grafik-pilihan-item"
                                                :class="{ 'grafik-pilihan-aktif': activeViewMode === 'chart' }"
                                                :aria-pressed="activeViewMode === 'chart'"
                                                @click="activeViewMode = 'chart'"
                                            >
                                                Grafik
                                            </button>
                                            <button
                                                type="button"
                                                class="grafik-pilihan-item"
                                                :class="{ 'grafik-pilihan-aktif': activeViewMode === 'table' }"
                                                :aria-pressed="activeViewMode === 'table'"
                                                @click="activeViewMode = 'table'"
                                            >
                                                Data
                                            </button>
                                        </div>
                                        <button
                                            type="button"
                                            class="grafik-tombol"
                                            @click="handleDownloadChart"
                                            title="Unduh gambar grafik saat ini (PNG)"
                                        >
                                            <AnalyticsDownloadIcon type="grafik" />
                                            Unduh Grafik
                                        </button>
                                        <button
                                            type="button"
                                            class="grafik-tombol"
                                            @click="handleDownloadExcel"
                                            title="Unduh data responden evaluasi atasan sesuai pilihan aktif (Excel/CSV)"
                                        >
                                            <AnalyticsDownloadIcon type="excel" />
                                            Unduh Excel
                                        </button>
                                        <button
                                            type="button"
                                            class="grafik-tombol"
                                            @click="printCategoryReport"
                                            title="Unduh laporan analisis lengkap kategori ini (PDF)"
                                        >
                                            <AnalyticsDownloadIcon type="pdf" />
                                            Laporan PDF
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- BANNER FILTER GRAFIK AKTIF (CROSS-FILTERING FEEDBACK) -->
                            <AnalyticsFocusBanner v-if="selectedItem" class="mt-4" :label="selectedFilterLabel" :note="`${selectedRecords.length} alumni dinilai`" @reset="resetSelection" />

                            <!-- TAMPILAN GRAFIK VISUAL (ACTIVE VIEW MODE = 'CHART') -->
                            <div v-if="activeViewMode === 'chart'" class="mt-5">
                                <!-- Indikator 01: Evaluasi Aspek Kinerja (Horizontal Stacked Bar 100%) -->
                                <div v-if="selectedIndicatorKey === 'kinerja'" class="min-h-[500px]">
                                    <AnalyticsEChart
                                        :ref="el => { if (el) echartRef = el; }"
                                        :option="kinerjaStackedOption"
                                        :loading="isLoading"
                                        :height="Math.max(480, likertItems.length * 52)"
                                        aria-label="Grafik distribusi aspek kinerja alumni"
                                        @select="handleChartSelect"
                                    />
                                </div>

                                <!-- Indikator 02: Tingkat Kesiapan Kerja (Horizontal Bar dengan Jumlah & %) -->
                                <div v-else-if="selectedIndicatorKey === 'kesiapan'" class="min-h-[380px]">
                                    <AnalyticsEChart
                                        :ref="el => { if (el) echartRef = el; }"
                                        :option="readinessOption"
                                        :loading="isLoading"
                                        :height="360"
                                        aria-label="Grafik distribusi kesiapan kerja alumni"
                                        @select="handleChartSelect"
                                    />
                                </div>

                                <!-- KILAS INDIKATOR (APPLE WEATHER STYLE - BEBAS AI SLOP) -->
                                <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:p-5">
                                    <p class="text-xs font-bold uppercase tracking-wider text-[#0D542B]">
                                        Kilas Analisis {{ currentIndicator.shortLabel }}
                                    </p>

                                    <!-- Kilas Kinerja -->
                                    <div v-if="selectedIndicatorKey === 'kinerja'" class="mt-3 grid gap-4 sm:grid-cols-3">
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Rata-rata Agregat</p>
                                            <p class="mt-1 text-2xl font-extrabold text-[#0D542B]">
                                                {{ performanceHighlights.overallAverage ?? '-' }} <span class="text-xs font-semibold text-slate-400">/ 5</span>
                                            </p>
                                            <p class="mt-1 text-xs text-slate-500">Dari {{ likertItems.length }} butir kompetensi yang dinilai.</p>
                                        </div>
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Aspek Skor Tertinggi</p>
                                            <p class="mt-1 truncate text-sm font-extrabold text-slate-900" :title="performanceHighlights.highest?.aspek">
                                                {{ performanceHighlights.highest?.aspek || '-' }}
                                            </p>
                                            <p class="mt-1 text-xs font-bold text-emerald-800">Skor {{ performanceHighlights.highest?.average ?? '-' }} / 5</p>
                                        </div>
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Fokus Peningkatan</p>
                                            <p class="mt-1 truncate text-sm font-extrabold text-slate-900" :title="performanceHighlights.lowest?.aspek">
                                                {{ performanceHighlights.lowest?.aspek || '-' }}
                                            </p>
                                            <p class="mt-1 text-xs font-bold text-slate-700">Skor {{ performanceHighlights.lowest?.average ?? '-' }} / 5</p>
                                        </div>
                                    </div>

                                    <!-- Kilas Kesiapan -->
                                    <div v-else class="mt-3 grid gap-4 sm:grid-cols-3">
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Tingkat Kesiapan Positif</p>
                                            <div class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                                <p class="text-2xl font-extrabold text-[#0D542B]">{{ formatCardPercentage(readinessHighlights.readyRate) }}</p>
                                                <p v-if="cardRoundingNote(readinessHighlights.readyRate)" class="whitespace-nowrap text-[11px] text-slate-500">{{ cardRoundingNote(readinessHighlights.readyRate) }}</p>
                                            </div>
                                            <p class="mt-1 text-xs text-slate-500">Alumni dinilai Sangat Siap atau Cukup Siap.</p>
                                        </div>
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Pilihan Terbanyak</p>
                                            <p class="mt-1 text-lg font-extrabold text-slate-900">{{ readinessHighlights.topLabel }}</p>
                                            <p class="mt-1 text-xs text-slate-500">Frekuensi respons paling dominan.</p>
                                        </div>
                                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Evaluasi Kesiapan</p>
                                            <p class="mt-1 text-2xl font-extrabold text-slate-900">{{ formatNumber(readinessHighlights.total) }}</p>
                                            <p class="mt-1 text-xs text-slate-500">Respon valid yang tercatat.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        <!-- TAMPILAN DATA RINGKASAN TABULASI (ACTIVE VIEW MODE = 'TABLE') -->
                        <div v-else class="mt-5 overflow-x-auto rounded-lg border border-slate-200">
                            <table class="tabel-admin w-full min-w-[720px] text-left text-xs">
                                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                                    <tr v-if="selectedIndicatorKey === 'kinerja'">
                                        <th v-for="col in kinerjaSummaryTable.columns" :key="col.key" class="px-3.5 py-3" :class="col.align === 'right' ? 'text-right' : (col.align === 'center' ? 'text-center' : 'text-left')">
                                            {{ col.label }}
                                        </th>
                                    </tr>
                                    <tr v-else>
                                        <th v-for="col in readinessSummaryTable.columns" :key="col.key" class="px-3.5 py-3" :class="col.align === 'right' ? 'text-right' : 'text-left'">
                                            {{ col.label }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <!-- Baris Kinerja -->
                                    <template v-if="selectedIndicatorKey === 'kinerja'">
                                        <tr v-for="row in kinerjaSummaryTable.rows" :key="row.aspek" class="hover:bg-slate-50">
                                            <td class="px-3.5 py-2.5 font-bold text-slate-800">{{ row.aspek }}</td>
                                            <td class="px-3.5 py-2.5 text-right font-semibold text-slate-600">{{ row.valid_count }}</td>
                                            <td class="px-3.5 py-2.5 text-center font-extrabold text-[#0D542B]">{{ row.average }}</td>
                                            <td class="px-3.5 py-2.5 text-right text-slate-700">{{ row.sangat_baik }}</td>
                                            <td class="px-3.5 py-2.5 text-right text-slate-700">{{ row.baik }}</td>
                                            <td class="px-3.5 py-2.5 text-right text-slate-700">{{ row.cukup }}</td>
                                            <td class="px-3.5 py-2.5 text-right text-slate-700">{{ row.kurang }}</td>
                                            <td class="px-3.5 py-2.5 text-right text-slate-700">{{ row.sangat_kurang }}</td>
                                        </tr>
                                    </template>

                                    <!-- Baris Kesiapan -->
                                    <template v-else>
                                        <tr v-for="row in readinessSummaryTable.rows" :key="row.label" class="hover:bg-slate-50">
                                            <td class="px-3.5 py-2.5 font-bold text-slate-800">{{ row.label }}</td>
                                            <td class="px-3.5 py-2.5 text-right font-semibold text-slate-600">{{ row.count }}</td>
                                            <td class="px-3.5 py-2.5 text-right font-extrabold text-[#0D542B]">{{ row.percentage }}</td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                            <!-- SEAMLESS INLINE CONTEXT TABLE (DON'T MAKE ME THINK) -->
                            <!-- Muncul mulus tepat di bawah grafik untuk menampilkan responden pembentuk elemen grafik -->
                            <div class="mt-8 border-t border-slate-200 pt-6">
                                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                    <div>
                                        <h3 class="text-base font-extrabold text-slate-900">
                                            Daftar Responden Alumni & Atasan
                                            <span v-if="selectedItem" class="ml-1 text-xs font-semibold text-[#0D542B]">
                                                ({{ selectedFilterLabel }})
                                            </span>
                                        </h3>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ selectedItem ? 'Menampilkan alumni yang membentuk segmen grafik terpilih.' : 'Daftar seluruh evaluasi pengguna lulusan yang masuk pada filter aktif.' }}
                                        </p>
                                    </div>

                                    <div class="w-full sm:w-72">
                                        <input
                                            v-model="tableSearch"
                                            type="text"
                                            placeholder="Cari nama, NIM, atasan, instansi..."
                                            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 outline-none placeholder:text-slate-400 focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B]"
                                        />
                                    </div>
                                </div>

                                <!-- Tabel Inline Responden -->
                                <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                                    <table class="tabel-admin w-full min-w-[760px] text-left text-xs">
                                        <thead class="border-b border-slate-200 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                                            <tr>
                                                <th class="w-12 px-3.5 py-3 text-center">No</th>
                                                <th class="px-3.5 py-3">Nama Alumni & NIM</th>
                                                <th class="px-3.5 py-3">Program Studi</th>
                                                <th class="px-3.5 py-3">Perusahaan / Instansi</th>
                                                <th class="px-3.5 py-3">Nama Atasan Langsung</th>
                                                <th v-if="selectedItem?.type === 'aspek_opsi'" class="px-3.5 py-3 text-center">Nilai Aspek</th>
                                                <th v-else-if="selectedItem?.type === 'kesiapan'" class="px-3.5 py-3 text-center">Kesiapan Kerja</th>
                                                <th v-else class="px-3.5 py-3 text-center">Rata-rata Skor</th>
                                                <th class="px-3.5 py-3 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <tr v-for="(record, idx) in paginatedRecords" :key="record.evaluasi_id" class="hover:bg-slate-50">
                                                <td class="px-3.5 py-2.5 text-center font-mono text-slate-400">
                                                    {{ (currentPage - 1) * rowsPerPage + idx + 1 }}
                                                </td>
                                                <td class="px-3.5 py-2.5">
                                                    <div class="font-bold text-slate-900">{{ record.nama || '-' }}</div>
                                                    <div class="font-mono text-[11px] text-slate-500">{{ record.nim || '-' }}</div>
                                                </td>
                                                <td class="px-3.5 py-2.5 font-medium text-slate-700">
                                                    {{ record.nama_prodi || '-' }}
                                                </td>
                                                <td class="px-3.5 py-2.5 text-slate-800">
                                                    {{ record.nama_perusahaan || '-' }}
                                                </td>
                                                <td class="px-3.5 py-2.5 font-medium text-slate-800">
                                                    {{ record.nama_atasan || '-' }}
                                                </td>
                                                <!-- Kolom Nilai Reaktif Sesuai Pilihan Grafik -->
                                                <td v-if="selectedItem?.type === 'aspek_opsi'" class="px-3.5 py-2.5 text-center">
                                                    <span class="grafik-label">
                                                        {{ getRecordAnswer(record, selectedItem.kode) || selectedItem.opsi }}
                                                    </span>
                                                </td>
                                                <td v-else-if="selectedItem?.type === 'kesiapan'" class="px-3.5 py-2.5 text-center">
                                                    <span class="grafik-label">
                                                        {{ getRecordAnswer(record, 'tingkat_kesiapan_kerja') || selectedItem.label }}
                                                    </span>
                                                </td>
                                                <td v-else class="px-3.5 py-2.5 text-center font-extrabold text-[#0D542B]">
                                                    {{ record.average_score ? `${record.average_score} / 5` : '-' }}
                                                </td>
                                                <td class="px-3.5 py-2.5 text-center">
                                                    <Link
                                                        :href="detailUrl(record)"
                                                        class="grafik-tombol grafik-tombol-kecil"
                                                    >
                                                        Detail
                                                    </Link>
                                                </td>
                                            </tr>
                                            <tr v-if="paginatedRecords.length === 0">
                                                <td :colspan="selectedItem ? 8 : 7" class="px-4 py-8 text-center text-slate-500">
                                                    Tidak ada data responden yang sesuai dengan filter atau kata kunci pencarian.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Kontrol Paginasi -->
                                <div class="mt-4 flex flex-col items-center justify-end gap-3 sm:flex-row sm:gap-4">
                                    <div class="text-xs text-slate-500">
                                        Menampilkan {{ paginatedRecords.length ? (currentPage - 1) * rowsPerPage + 1 : 0 }} - {{ Math.min(currentPage * rowsPerPage, filteredRecords.length) }} dari {{ filteredRecords.length }} responden
                                    </div>
                                    <PaginationControls
                                        chart-style
                                        :current-page="currentPage"
                                        :total="filteredRecords.length"
                                        :page-size="rowsPerPage"
                                        :show-summary="false"
                                        @update:current-page="currentPage = $event"
                                    />
                                </div>
                            </div>
                        </article>
                    </div>

                    <!-- TAB 2: DATA RESPONDEN LENGKAP -->
                    <section v-else class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end border-b border-slate-100 pb-4">
                            <div>
                                <h2 class="text-xl font-extrabold text-slate-900">Data Responden Evaluasi Atasan</h2>
                                <p class="mt-1 text-xs text-slate-500">Daftar lengkap respon kuesioner evaluasi pengguna lulusan yang masuk dan terverifikasi.</p>
                            </div>
                            <div class="w-full sm:w-80">
                                <input
                                    v-model="tableSearch"
                                    type="text"
                                    placeholder="Cari nama, NIM, atasan, instansi..."
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 outline-none placeholder:text-slate-400 focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B]"
                                />
                            </div>
                        </div>

                        <!-- Banner Filter Grafik Aktif jika Ada -->
                        <AnalyticsFocusBanner v-if="selectedItem" class="mt-4" :label="selectedFilterLabel" :note="`${selectedRecords.length} alumni dinilai`" @reset="resetSelection" />

                        <!-- Tabel Utama Data Responden -->
                        <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                            <table class="tabel-admin w-full min-w-[800px] text-left text-xs">
                                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="w-12 px-3.5 py-3 text-center">No</th>
                                        <th class="px-3.5 py-3">Nama Alumni & NIM</th>
                                        <th class="px-3.5 py-3">Program Studi</th>
                                        <th class="px-3.5 py-3">Perusahaan / Instansi</th>
                                        <th class="px-3.5 py-3">Nama Atasan Langsung</th>
                                        <th class="px-3.5 py-3 text-center">Rata-rata Skor</th>
                                        <th class="px-3.5 py-3 text-center">LinkedIn</th>
                                        <th class="px-3.5 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="(record, idx) in paginatedRecords" :key="record.evaluasi_id" class="hover:bg-slate-50">
                                        <td class="px-3.5 py-2.5 text-center font-mono text-slate-400">
                                            {{ (currentPage - 1) * rowsPerPage + idx + 1 }}
                                        </td>
                                        <td class="px-3.5 py-2.5">
                                            <div class="font-bold text-slate-900">{{ record.nama || '-' }}</div>
                                            <div class="font-mono text-[11px] text-slate-500">{{ record.nim || '-' }}</div>
                                        </td>
                                        <td class="px-3.5 py-2.5 font-medium text-slate-700">
                                            {{ record.nama_prodi || '-' }}
                                        </td>
                                        <td class="px-3.5 py-2.5 text-slate-800">
                                            {{ record.nama_perusahaan || '-' }}
                                        </td>
                                        <td class="px-3.5 py-2.5 font-medium text-slate-800">
                                            {{ record.nama_atasan || '-' }}
                                        </td>
                                        <td class="px-3.5 py-2.5 text-center font-extrabold text-[#0D542B]">
                                            {{ record.average_score ? `${record.average_score} / 5` : '-' }}
                                        </td>
                                        <td class="px-3.5 py-2.5 text-center">
                                            <a
                                                v-if="isValidLinkedInProfileUrl(record.linkedin_url)"
                                                :href="record.linkedin_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="tombol tombol-sekunder tombol-kecil"
                                            >
                                                Profil
                                            </a>
                                            <span v-else class="text-slate-400">-</span>
                                        </td>
                                        <td class="px-3.5 py-2.5 text-center">
                                            <Link
                                                :href="detailUrl(record)"
                                                class="grafik-tombol grafik-tombol-kecil"
                                            >
                                                Detail
                                            </Link>
                                        </td>
                                    </tr>
                                    <tr v-if="paginatedRecords.length === 0">
                                        <td colspan="8" class="px-4 py-8 text-center text-slate-500">
                                            Tidak ada data responden yang sesuai dengan filter atau kata kunci pencarian.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Kontrol Paginasi -->
                        <div class="mt-4 flex flex-col items-center justify-end gap-3 sm:flex-row sm:gap-4">
                            <div class="text-xs text-slate-500">
                                Menampilkan {{ paginatedRecords.length ? (currentPage - 1) * rowsPerPage + 1 : 0 }} - {{ Math.min(currentPage * rowsPerPage, filteredRecords.length) }} dari {{ filteredRecords.length }} responden
                            </div>
                            <PaginationControls
                                chart-style
                                :current-page="currentPage"
                                :total="filteredRecords.length"
                                :page-size="rowsPerPage"
                                :show-summary="false"
                                @update:current-page="currentPage = $event"
                            />
                        </div>
                    </section>
                </template>
            </div>
        </main>
    </div>
</template>

<style>
@media print {
    /* Sembunyikan elemen navigasi, sidebar, dan kontrol UI interaktif */
    aside,
    nav,
    header,
    .no-print,
    button,
    select,
    input {
        display: none !important;
    }

    body,
    html {
        background: #FFFFFF !important;
        color: #0F172A !important;
        font-size: 11pt !important;
    }

    main {
        padding-left: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }

    /* Hilangkan shadow berlebih dan pastikan border tercetak rapi */
    .shadow-sm,
    .shadow-md,
    .shadow-lg {
        box-shadow: none !important;
    }

    .border,
    .border-slate-200 {
        border-color: #CBD5E1 !important;
    }

    /* Pastikan pemotongan halaman proporsional */
    section {
        page-break-inside: avoid;
        margin-bottom: 1.5rem !important;
    }
}
</style>
