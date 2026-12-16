<script setup>
/**
 * Halaman Business Intelligence Grafik Universitas memuat satu indikator per
 * permintaan, memperbarui data melalui HTTP JSON, dan mempertahankan konteks
 * eksplorasi pada tab Analisis, Grafik, serta Data.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, useHttp } from '@inertiajs/vue3';
import Sidebar from '../Components/Sidebar.vue';

// Panel visualisasi dimuat langsung agar kegagalan chunk async tidak membuat area grafik kosong.
import AnalyticsChartsPanel from '@/components/analytics/AnalyticsChartsPanel.vue';
import PaginationControls from '@/components/PaginationControls.vue';

// Data awal yang dikirim dari TracerAnalyticsController@index (via TracerAnalyticsService) melalui Inertia.
const props = defineProps({
    // Data pengguna yang sedang login dari Inertia shared props (berisi id, nama, role, kode_prodi).
    user: Object,
    // Payload analitik universitas dari backend (filters, chart_options, selected_chart, chart).
    analytics: {
        type: Object,
        default: () => ({ filters: {}, chart_options: [], selected_chart: 'response_rate', chart: {} }),
    },
});

// Menentukan apakah admin aktif boleh mengakses kanal kontak (WhatsApp/Email) alumni berdasarkan role & prodi.
const canContactRecord = (record) => {
    const role = props.user?.role; // Ambil peran user aktif.

    // Superadmin dan admin fakultas boleh menghubungi alumni lintas prodi.
    if (role === 'superadmin' || role === 'admin_fakultas') {
        return true;
    }

    // Admin prodi hanya boleh menghubungi alumni yang kode_prodi-nya sama dengan prodi yang dikelola.
    return role === 'admin_prodi'
        && String(props.user?.kode_prodi || '') === String(record?.kode_prodi || '');
};

// Menyimpan data analytics aktif di memori Vue, otomatis diperbarui saat user mengubah filter tanpa reload halaman.
const currentAnalytics = ref(props.analytics);

// Client HTTP dari Inertia v3 untuk mengambil data JSON secara asinkron dari endpoint /superadmin/analitik/data.
const analyticsRequest = useHttp({});

// Menyimpan pesan kesalahan jika request pengambilan data JSON gagal atau koneksi jaringan terputus.
const loadError = ref('');

// ID timer penunda (debounce) agar tidak mengirim request berulang saat dropdown/filter diklik beruntun.
let filterTimer = null;

// Kunci penyimpanan tab analitik agar pilihan Grafik/Data konsisten lintas indikator.
const ANALYTICS_PANEL_STORAGE_KEY = 'tracer.analytics.active-panel';

// Membaca tab terakhir dari localStorage dengan fallback aman untuk SSR atau browser tanpa localStorage.
const storedAnalyticsPanel = () => {
    if (typeof window === 'undefined') return 'charts'; // Fallback aman saat SSR.

    const storedPanel = window.localStorage.getItem(ANALYTICS_PANEL_STORAGE_KEY); // Ambil tab terakhir yang tersimpan.
    return ['charts', 'data'].includes(storedPanel) ? storedPanel : 'charts'; // Pastikan hanya nilai valid ('charts' atau 'data').
};

// Tab panel yang sedang aktif di tampilan: 'charts' (Grafik) atau 'data' (Data).
const activePanel = ref(storedAnalyticsPanel());

// Menyimpan tab aktif ke localStorage agar pergantian indikator tidak mengubah konteks pengguna.
watch(activePanel, (panel) => {
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(ANALYTICS_PANEL_STORAGE_KEY, panel);
    }
});

// Menyimpan elemen grafik yang diklik user untuk keperluan cross-filtering (misal: memilih kategori tertentu).
const selectedItem = ref(null);

// Menyimpan objek provinsi yang diklik user pada peta interaktif MapLibre.
const selectedProvince = ref(null);

// Mengatur status buka/tutup panel samping (Drawer) yang menampilkan rincian alumni hasil cross-filter.
const drawerOpen = ref(false);

// Mengatur visibilitas dan status buka/tutup bagian metodologi perhitungan indikator (default tersembunyi).
const methodologyOpen = ref(false);

// Nilai filter tahun lulusan aktif yang dipilih pengguna pada dropdown tahun (default: tahun aktif backend).
const selectedYear = ref(String(props.analytics?.filters?.selected_year || new Date().getFullYear()));

// Nilai filter tahun acuan UMP aktif (khusus digunakan pada indikator perbandingan gaji terhadap UMP).
const selectedUmpYear = ref(String(props.analytics?.filters?.selected_ump_year || ''));

// Nilai filter ID program studi aktif (kosong berarti mencakup seluruh universitas).
const selectedProdiId = ref(String(props.analytics?.filters?.selected_kode_prodi || ''));

// Nilai filter angkatan masuk (tahun masuk) aktif (default 'ALL' mencakup seluruh angkatan).
const selectedAngkatan = ref(String(props.analytics?.filters?.selected_angkatan || 'ALL'));

// Kunci indikator analitik aktif yang sedang ditampilkan (misal: 'wait_time', 'salary_vs_ump', 'response_rate').
const selectedChartKey = ref(String(props.analytics?.selected_chart || 'response_rate'));

// Kata kunci pencarian nama atau NIM alumni pada tab tabel data responden.
const tableSearch = ref('');

// Indeks kolom yang sedang digunakan sebagai dasar pengurutan data tabel responden.
const sortColumn = ref(0);

// Arah pengurutan tabel: 'asc' untuk urut naik (A-Z) atau 'desc' untuk urut turun (Z-A).
const sortDirection = ref('asc');

// Nomor halaman aktif pada paginasi tabel data responden.
const currentPage = ref(1);

// Batas jumlah baris data per halaman pada tabel responden (default: 20 baris).
const rowsPerPage = ref(20);

// Status filter tab kuesioner khusus indikator response rate: 'all', 'sudah', atau 'belum'.
const statusFilter = ref('all');

// Objek data indikator yang sedang aktif (berisi ringkasan summary, series grafik, dan records detail).
const chart = computed(() => currentAnalytics.value?.chart || {});

// Daftar seluruh opsi indikator analitik universitas yang tersedia dari backend.
const chartOptions = computed(() => currentAnalytics.value?.chart_options || []);

// Kunci indikator terpilih yang dikonfirmasi aktif oleh backend.
const selectedChart = computed(() => currentAnalytics.value?.selected_chart || 'response_rate');

// Daftar data responden individu untuk indikator aktif, bersumber dari database view backend.
const records = computed(() => chart.value.records || []);

// Status ketersediaan data indikator aktif (membedakan antara data tersedia vs belum ada jawaban valid).
const dataAvailability = computed(() => chart.value.data_availability || {
    status: records.value.length ? 'available' : 'no_valid_answers',
    population_count: 0,
    record_count: records.value.length,
    message: 'Belum ada data valid.',
});

// Menentukan apakah indikator aktif memiliki data valid yang siap ditampilkan ke layar.
const hasChartData = computed(() => dataAvailability.value.status === 'available');

// Daftar indikator laporan universitas (GU01-GU18), termasuk indikator IKU S1 dan rincian UMP.
const mandatoryChartKeys = [
    'response_rate',        // GU01: Partisipasi Tracer Study per Program Studi
    'iku_s1_aee',           // GU02: Angka Efisiensi Edukasi (AEE) Kelulusan Tepat Waktu S1
    'iku_s1_outcomes',      // GU03: Capaian Bobot Lulusan IKU S1 per Kategori Karier
    'iku_s1_ump_weighted',  // GU04: Audit Pendapatan Alumni terhadap 1,2x UMP & Bobot IKU
    'learning_methods',     // GU05: Penekanan Metode Pembelajaran (F21-F27)
    'job_search_start',     // GU06: Waktu Mulai Mencari Pekerjaan (F3)
    'job_search_methods',   // GU07: Saluran dan Metode Pencarian Kerja (F4)
    'wait_time',            // GU08: Waktu Tunggu Mendapatkan Pekerjaan Pertama (F502-F506)
    'application_pipeline', // GU09: Pipeline Lamaran, Respons, dan Wawancara (F6, F7, F7A)
    'employment_status',    // GU10: Status Pekerjaan Terkini (F8)
    'job_search_activity',  // GU11: Keaktifan Mencari Pekerjaan 4 Minggu Terakhir (F10)
    'workplace_type',       // GU12: Tipe dan Sektor Tempat Kerja (F11)
    'further_study',        // GU13: Profil Studi Lanjut & Sumber Pembiayaan (F12, F18)
    'salary_vs_ump',        // GU14: Perbandingan Gaji Pertama terhadap 1,2x UMP (F505)
    'field_alignment',      // GU15: Keselarasan Horizontal Bidang Studi (F14)
    'education_alignment',  // GU16: Keselarasan Vertikal Tingkat Pendidikan (F15)
    'mismatch_reasons',     // GU17: Alasan Ketidaksesuaian Pekerjaan (F16)
    'competency_gap',       // GU18: Gap Analysis Kompetensi Lulusan (F17)
];

// Opsi dropdown indikator laporan dengan nomor urut yang stabil.
const mandatoryOptions = computed(() => mandatoryChartKeys
    .map((key, index) => {
        const option = chartOptions.value.find((item) => item.key === key);
        return option ? { ...option, number: index + 1 } : null;
    })
    .filter(Boolean));

// Opsi indikator yang sedang aktif dibuka beserta nomor urutnya (untuk badge posisi grafik).
const activeChartOption = computed(() => {
    const found = mandatoryOptions.value.find((item) => item.key === selectedChartKey.value);
    return found || mandatoryOptions.value[0] || { number: 1, label: chart.value?.title || '' };
});

// Fungsi pemformat angka numerik dengan pemisah ribuan standar Indonesia (titik).
const formatNumber = (value, digits = 1) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: digits });

// Fungsi pemformat angka persentase dengan akhiran simbol persen (contoh: '85.4%').
const formatPercentage = (value) => `${formatNumber(value)}%`;

// Fungsi pemformat angka menjadi format mata uang Rupiah penuh (contoh: 'Rp 6.500.000').
const formatCurrency = (value) => value === null || value === undefined || value === ''
    ? '-'
    : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value));

// Mengambil nilai kategori tunggal dari suatu record untuk sinkronisasi cross-filter lintas visualisasi.
const recordCategory = (record) => record.answer || record.status || record.comparison || record.method || record.competency || record.kode_pertanyaan || '';

// Menyaring records responden alumni berdasarkan interaksi klik pada grafik sebelum filter status tab diterapkan.
const selectedRecordsBase = computed(() => {
    let result = records.value; // Mulai dari seluruh data responden indikator aktif.
    const selection = selectedItem.value; // Ambil objek elemen grafik yang diklik user (jika ada).

    // Jika ada provinsi yang diklik pada peta MapLibre, saring hanya alumni di provinsi tersebut.
    if (selectedProvince.value) {
        result = result.filter((record) => String(record.province_code || '') === String(selectedProvince.value.province_code || ''));
    }

    // Jika tidak ada kategori/elemen grafik yang dipilih, kembalikan seluruh data (atau hasil filter provinsi).
    if (!selection?.label) return result;
    // Filter khusus indikator Gaji vs 1,2x UMP (memenuhi / belum memenuhi ambang).
    if (selection.meets !== undefined) return result.filter((record) => Boolean(record.meets_ump) === Boolean(selection.meets));
    // Filter khusus indikator Waktu Tunggu berdasarkan rentang bulan min-max.
    if (selection.min !== undefined) {
        return result.filter((record) => Number(record.months) >= Number(selection.min)
            && Number(record.months) <= Number(selection.max ?? Number.POSITIVE_INFINITY));
    }
    // Filter khusus indikator Waktu Mulai Mencari Kerja (berdasarkan fase & segmen masa tunggu).
    if (selection.phase && selection.segmentKey) {
        const phaseTarget = String(selection.phase).toLowerCase();
        const segKey = String(selection.segmentKey);
        return result.filter((record) => {
            if (String(record.phase || '').toLowerCase() !== phaseTarget) return false;
            if (segKey === 'under_6_or_before') return record.segment_key === 'before_graduation' || record.segment_key === 'after_under_6';
            if (segKey === '6_to_12') return record.segment_key === 'after_6_to_12';
            if (segKey === 'over_12_or_not_searching') return record.segment_key === 'after_over_12' || record.segment_key === 'not_searching';
            if (segKey === 'unavailable') return record.segment_key === 'after_unavailable';
            return true;
        });
    }
    // Filter khusus indikator IKU S1 Outcomes berdasarkan role karier & tier bobot (1.0-1.2, 0.6-0.8, 0.2-0.5, 0.0).
    if (selection.tierKey && selection.role) {
        const roleTarget = String(selection.role).toLowerCase();
        const tierKey = String(selection.tierKey);
        return result.filter((record) => {
            if (String(record.career_category || '').toLowerCase() !== roleTarget) return false;
            const w = Number(record.weight || 0);
            if (tierKey === 'tier_high') return w === 1.0 || w === 1.2;
            if (tierKey === 'tier_mid') return w === 0.6 || w === 0.8;
            if (tierKey === 'tier_prop') return w >= 0.2 && w <= 0.5;
            if (tierKey === 'tier_00') return w === 0;
            return true;
        });
    }

    // Filter generik: cocokkan label klik dengan kategori jawaban, lalu nama/ID alumni, lalu nama prodi.
    const label = String(selection.label);
    const matchingCategory = result.filter((record) => recordCategory(record) === label);
    if (matchingCategory.length) return matchingCategory;

    const matchingPerson = result.filter((record) => record.nama === label || String(record.biodata_id || '') === String(selection.biodata_id || ''));
    if (matchingPerson.length) return matchingPerson;

    const matchingProdi = result.filter((record) => record.nama_prodi === label);
    return matchingProdi.length ? matchingProdi : result;
});

// Menghitung jumlah total alumni pada cakupan filter aktif.
const countSemua = computed(() => selectedRecordsBase.value.length);
// Menghitung jumlah alumni yang sudah mengisi kuesioner dari data tersaring.
const countSudah = computed(() => selectedRecordsBase.value.filter((record) => record.answered || record.status === 'Sudah Mengisi').length);
// Menghitung jumlah alumni yang belum mengisi kuesioner dari data tersaring.
const countBelum = computed(() => selectedRecordsBase.value.filter((record) => !record.answered && record.status !== 'Sudah Mengisi').length);

// Menyaring daftar records responden alumni berdasarkan interaksi klik pada grafik dan tab filter status ('all'/'sudah'/'belum').
const selectedRecords = computed(() => {
    let result = selectedRecordsBase.value;

    // Filter status Sudah/Belum Mengisi hanya berlaku pada indikator response_rate.
    if (chart.value.type === 'response_rate' && statusFilter.value !== 'all') {
        if (statusFilter.value === 'sudah') {
            result = result.filter((record) => record.answered || record.status === 'Sudah Mengisi');
        } else if (statusFilter.value === 'belum') {
            result = result.filter((record) => !record.answered && record.status !== 'Sudah Mengisi');
        }
    }

    return result;
});

// KPI ringkas menyesuaikan statistik aktual indikator aktif (4 kartu di atas grafik).
const kpiCards = computed(() => {
    const summary = chart.value.summary || {}; // Ambil objek summary statistik dari payload backend.

    // Kasus 1: Indikator Gaji vs 1,2x UMP -> tampilkan Median gaji, % Memenuhi, Di bawah ambang (n & %), dan Belum dapat dibandingkan (n & %).
    if (chart.value.type === 'salary') {
        const totalPop = Number(summary.population ?? ((Number(summary.comparable_count || 0) + Number(summary.not_comparable_count || 0)) || records.value.length));
        const comparable = Number(summary.comparable_count ?? 0);
        const meeting = Number(summary.meeting_count ?? 0);
        const below = Number(summary.below_count ?? 0);
        const notComparable = Number(summary.not_comparable_count ?? 0);
        const meetsPct = Number(summary.meeting_percentage ?? (comparable > 0 ? (meeting / comparable) * 100 : 0));
        const belowPct = comparable > 0 ? (below / comparable) * 100 : 0;
        const notComparablePct = totalPop > 0 ? (notComparable / totalPop) * 100 : 0;

        return [
            {
                key: 'salary_median',
                action: 'data',
                label: 'Median gaji',
                value: formatCurrency(summary.median_salary),
                note: `Dari ${formatNumber(totalPop, 0)} alumni (${formatNumber(comparable, 0)} dapat dibandingkan UMP)`,
                hint: 'Klik untuk melihat data gaji responden',
            },
            {
                key: 'salary_meets',
                action: 'filter_meets',
                meets: true,
                label: 'Memenuhi 1,2 × UMP',
                value: formatPercentage(meetsPct),
                note: `${formatNumber(meeting, 0)} dari ${formatNumber(comparable, 0)} alumni memenuhi ambang`,
                hint: 'Klik untuk menyaring alumni memenuhi UMP',
            },
            {
                key: 'salary_below',
                action: 'filter_meets',
                meets: false,
                label: 'Di bawah 1,2 × UMP',
                value: `${formatNumber(below, 0)} (${formatPercentage(belowPct)})`,
                note: `Dari ${formatNumber(comparable, 0)} data yang dapat dibandingkan`,
                hint: 'Klik untuk menyaring alumni belum memenuhi',
            },
            {
                key: 'salary_not_comp',
                action: 'data',
                label: 'Belum dapat dibandingkan',
                value: `${formatNumber(notComparable, 0)} (${formatPercentage(notComparablePct)})`,
                note: `Dari ${formatNumber(totalPop, 0)} alumni (gaji / provinsi / UMP belum lengkap)`,
                hint: 'Klik untuk melihat data alumni',
            },
        ];
    }

    // Kasus 2: Indikator Waktu Tunggu -> tampilkan Median, Kuartil Bawah (Q1), Kuartil Atas (Q3), dan Rentang Antarkuartil (IQR).
    if (chart.value.type === 'wait_time') {
        return [
            {
                key: 'wait_median',
                action: 'data',
                label: 'Median waktu tunggu',
                value: `${formatNumber(summary.median_months)} bulan`,
                note: `${formatNumber(summary.response_count, 0)} respon valid`,
                hint: 'Klik untuk melihat data responden',
            },
            {
                key: 'wait_p25',
                action: 'chart',
                label: 'Kuartil bawah',
                value: `${formatNumber(summary.p25_months)} bulan`,
                note: '25% alumni berada pada atau di bawah nilai ini',
                hint: 'Klik untuk fokus ke grafik sebaran',
            },
            {
                key: 'wait_p75',
                action: 'chart',
                label: 'Kuartil atas',
                value: `${formatNumber(summary.p75_months)} bulan`,
                note: '75% alumni berada pada atau di bawah nilai ini',
                hint: 'Klik untuk fokus ke grafik sebaran',
            },
            {
                key: 'wait_iqr',
                action: 'chart',
                label: 'Rentang antarkuartil',
                value: `${formatNumber(Number(summary.p75_months || 0) - Number(summary.p25_months || 0))} bulan`, // IQR = Q3 - Q1.
                note: 'Sebaran 50% data tengah',
                hint: 'Klik untuk fokus ke grafik sebaran',
            },
        ];
    }

    // Kasus 3: Indikator Response Rate -> tampilkan Populasi kohort, Sudah mengisi, Belum mengisi, dan Response rate (%).
    if (chart.value.type === 'response_rate') {
        const targetVal = Number(summary.target ?? 60.0); // Target standar partisipasi (default 60%).
        const gapVal = Number(summary.target_gap ?? 0);   // Selisih capaian terhadap target.
        const gapSign = gapVal >= 0 ? '+' : '';           // Tanda '+' jika melampaui target.
        return [
            {
                key: 'all',
                action: 'status_filter',
                label: 'Populasi kohort',
                value: formatNumber(summary.population, 0),
                note: 'Alumni pada filter aktif',
                hint: 'Klik untuk melihat semua alumni',
            },
            {
                key: 'sudah',
                action: 'status_filter',
                label: 'Sudah mengisi',
                value: formatNumber(summary.respondents, 0),
                note: 'Responden kuesioner universitas',
                hint: 'Klik untuk menyaring alumni sudah mengisi',
            },
            {
                key: 'belum',
                action: 'status_filter',
                label: 'Belum mengisi',
                value: formatNumber(summary.unanswered ?? (Number(summary.population || 0) - Number(summary.respondents || 0)), 0),
                note: 'Alumni belum berpartisipasi',
                hint: 'Klik untuk menyaring alumni belum mengisi',
            },
            {
                key: 'rate',
                action: 'chart',
                label: 'Response rate',
                value: formatPercentage(summary.response_rate),
                note: `Target: ${formatNumber(targetVal, 1)}% (Gap: ${gapSign}${formatNumber(gapVal, 1)}%) • Minimum Slovin: ${formatNumber(summary.minimum_respondents, 0)} responden`,
                hint: 'Klik untuk fokus ke grafik capaian',
            },
        ];
    }

    // Kasus 4: Indikator IKU S1 AEE (Kelulusan Tepat Waktu <= 4 Tahun).
    if (chart.value.type === 'iku_s1_aee') {
        const targetAee = Number(summary.status_target ?? 60);
        return [
            {
                key: 'aee_realization',
                action: 'chart',
                label: 'Realisasi AEE S1',
                value: summary.aee_realization === null || summary.aee_realization === undefined
                    ? '-'
                    : formatPercentage(summary.aee_realization),
                note: `${formatNumber(summary.on_time_count, 0)} dari ${formatNumber(summary.eligible_count, 0)} lulusan tepat waktu <= 4 thn (Target >= ${formatNumber(targetAee, 0)}%)`,
                hint: 'Klik untuk fokus ke grafik realisasi AEE per prodi',
            },
            {
                key: 'aee_valid',
                action: 'data',
                label: 'Lulusan valid',
                value: formatNumber(summary.eligible_count, 0),
                note: `Lulusan S1 di ${formatNumber(summary.program_count, 0)} program studi`,
                hint: 'Klik untuk melihat daftar lulusan',
            },
            {
                key: 'aee_on_time',
                action: 'data',
                label: 'Lulus tepat waktu',
                value: formatNumber(summary.on_time_count, 0),
                note: `Lewat waktu: ${formatNumber(summary.late_count ?? 0, 0)} lulusan`,
                hint: 'Klik untuk melihat daftar lulusan tepat waktu',
            },
            {
                key: 'aee_top_program',
                action: 'highlight',
                target: summary.top_program_label || '',
                label: 'Prodi capaian tertinggi',
                value: summary.top_program_label || '-',
                note: summary.top_program_aee === null || summary.top_program_aee === undefined
                    ? 'Belum ada prodi yang dapat dibandingkan'
                    : `Realisasi AEE ${formatPercentage(summary.top_program_aee)}`,
                hint: summary.top_program_label ? `Klik untuk menyorot ${summary.top_program_label}` : 'Belum ada capaian yang dapat dibandingkan',
            },
        ];
    }

    // Kasus 5: Indikator IKU S1 Audit Pendapatan & Masa Tunggu.
    if (chart.value.type === 'iku_s1_ump_weighted') {
        const totalEvaluated = Number(summary.population ?? records.value.length);
        const comparableCount = Number(summary.comparable_count ?? 0);
        const unavailableCount = Math.max(0, totalEvaluated - comparableCount);
        const validDenom = Number(summary.valid_respondents ?? 0);
        const weightedCount = Number(summary.weighted_respondents ?? validDenom);
        return [
            {
                key: 'ump_valid',
                action: 'data',
                label: 'Total lulusan S1',
                value: formatNumber(totalEvaluated, 0),
                note: `Penyebut IKU: ${formatNumber(validDenom, 0)} · Berbobot: ${formatNumber(weightedCount, 0)} alumni`,
                hint: 'Klik untuk melihat rincian responden',
            },
            {
                key: 'ump_above',
                action: 'chart',
                label: `Memenuhi >= 1,2× UMP (${summary.ump_year || '-'})`,
                value: `${formatNumber(summary.above_threshold_count, 0)} (${formatPercentage(summary.above_threshold_percentage)})`,
                note: `Dari ${formatNumber(comparableCount, 0)} alumni dengan data gaji & UMP provinsi`,
                hint: 'Lihat perbandingan UMP pada grafik',
            },
            {
                key: 'ump_below',
                action: 'chart',
                label: 'Di bawah / belum terbandingkan',
                value: `${formatNumber(summary.below_threshold_count ?? 0, 0)} di bawah UMP`,
                note: `${formatNumber(unavailableCount, 0)} alumni tanpa data gaji / UMP (non-kerja & studi)`,
                hint: 'Lihat rincian status UMP per kategori karier',
            },
            {
                key: 'ump_score',
                action: 'chart',
                label: 'Capaian bobot IKU 1',
                value: formatPercentage(summary.percentage),
                note: `Akumulasi ${formatNumber(summary.weighted_score, 1)} poin dari ${formatNumber(validDenom, 0)} penyebut IKU`,
                hint: 'Lihat rincian bobot per role',
            },
        ];
    }

    // Kasus 6: Indikator Gap Kompetensi (F17) -> hitung gap terbesar & gap terkecil.
    if (chart.value.type === 'competency') {
        const gapLabel = summary.largest_gap_label || summary.leading_category || '';
        const seriesList = chart.value.series || [];
        const sortedGaps = [...seriesList].sort((a, b) => Number(a.gap || 0) - Number(b.gap || 0)); // Urutkan dari selisih paling negatif/kecil.
        const minGapItem = sortedGaps[0];
        const minGapLabel = minGapItem?.label || minGapItem?.name || '';

        return [
            {
                key: 'comp_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(summary.answered_count, 0),
                note: 'Alumni dalam perhitungan gap',
                hint: 'Klik untuk melihat data responden',
            },
            {
                key: 'comp_largest_gap',
                action: 'highlight',
                target: gapLabel,
                label: 'Gap terbesar',
                value: gapLabel || '-',
                note: summary.largest_gap === undefined ? 'Lihat perbandingan pada grafik' : `Selisih ${formatNumber(summary.largest_gap, 2)}`,
                hint: gapLabel ? `Klik untuk menyorot kompetensi ${gapLabel}` : 'Lihat perbandingan',
            },
            {
                key: 'comp_smallest_gap',
                action: 'highlight',
                target: minGapLabel,
                label: 'Gap terkecil',
                value: minGapLabel || '-',
                note: minGapItem?.gap !== undefined ? `Selisih ${formatNumber(minGapItem.gap, 2)} (paling selaras)` : 'Kompetensi paling selaras',
                hint: minGapLabel ? `Klik untuk menyorot ${minGapLabel}` : 'Paling selaras',
            },
            {
                key: 'comp_dimensions',
                action: 'chart',
                label: 'Jumlah dimensi',
                value: formatNumber(seriesList.length, 0),
                note: summary.average_gap !== undefined && summary.average_gap !== null
                    ? `Kompetensi dibandingkan · rerata gap ${formatNumber(summary.average_gap, 2)}`
                    : 'Kompetensi yang dibandingkan',
                hint: 'Klik untuk fokus ke visualisasi grafik',
            },
        ];
    }

    // Kasus 7: Indikator Pipeline Lamaran (F6, F7, F7A) -> tampilkan responden valid, konversi tiap tahap rekrutmen, dan rasio akhir lamaran ke wawancara.
    if (chart.value.type === 'application_pipeline') {
        const stages = chart.value.conversion_stages?.stages || [];
        const appToResp = stages.find((s) => s.key === 'app_to_resp') || stages[0] || {};
        const respToIntv = stages.find((s) => s.key === 'resp_to_intv') || stages[1] || {};
        const appToIntv = stages.find((s) => s.key === 'app_to_intv') || stages[2] || {};
        const medianApps = summary.median_applications !== undefined && summary.median_applications !== null ? formatNumber(summary.median_applications, 0) : '-';
        const medianResp = summary.median_responses !== undefined && summary.median_responses !== null ? formatNumber(summary.median_responses, 0) : '-';
        const medianIntv = summary.median_interviews !== undefined && summary.median_interviews !== null ? formatNumber(summary.median_interviews, 0) : '-';

        return [
            {
                key: 'pipeline_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(summary.answered_count ?? records.value.length, 0),
                note: `Total ${formatNumber(summary.total_applications ?? 0, 0)} lamaran (median ${medianApps}/alumni)`,
                hint: 'Klik untuk melihat data responden',
            },
            {
                key: 'pipeline_app_to_resp',
                action: 'chart',
                label: 'Respons lamaran (F6 -> F7)',
                value: appToResp.percentage !== undefined ? formatPercentage(appToResp.percentage) : '-',
                note: `${formatNumber(appToResp.to_count ?? 0, 0)} dari ${formatNumber(appToResp.from_count ?? 0, 0)} lamaran (median ${medianResp} respons)`,
                hint: 'Klik untuk fokus ke grafik konversi',
            },
            {
                key: 'pipeline_resp_to_intv',
                action: 'chart',
                label: 'Lolos wawancara (F7 -> F7A)',
                value: respToIntv.percentage !== undefined ? formatPercentage(respToIntv.percentage) : '-',
                note: `${formatNumber(respToIntv.to_count ?? 0, 0)} dari ${formatNumber(respToIntv.from_count ?? 0, 0)} respons (median ${medianIntv} panggilan)`,
                hint: 'Klik untuk fokus ke grafik konversi',
            },
            {
                key: 'pipeline_app_to_intv',
                action: 'chart',
                label: 'Konversi akhir (F6 -> F7A)',
                value: appToIntv.percentage !== undefined ? formatPercentage(appToIntv.percentage) : '-',
                note: `${formatNumber(appToIntv.to_count ?? 0, 0)} wawancara dari ${formatNumber(appToIntv.from_count ?? 0, 0)} total lamaran`,
                hint: 'Klik untuk fokus ke grafik konversi',
            },
        ];
    }

    // Kasus 8: Indikator Metode Pembelajaran (F21-F27) -> tampilkan metode tertinggi, terendah, n, dan rerata skor.
    if (chart.value.type === 'learning_methods') {
        const seriesList = chart.value.series || [];
        const topMethod = summary.leading_category || seriesList[0]?.label || '';
        const topItem = seriesList.find((item) => item.label === topMethod) || seriesList[0] || {};
        const topScore = summary.leading_score !== undefined && summary.leading_score !== null ? summary.leading_score : (topItem.score ?? 3);
        const topAvg = Number(topItem.average ?? topScore);
        const topCount = Number(topItem.count ?? 0);
        const topHighCount = (topItem.distribution || [])
            .filter((d) => Number(d.score) >= 4)
            .reduce((acc, d) => acc + Number(d.count || 0), 0);
        const topHighPct = topCount > 0 ? (topHighCount / topCount) * 100 : 0;

        const leastMethod = summary.least_category || seriesList[seriesList.length - 1]?.label || '';
        const leastItem = seriesList.find((item) => item.label === leastMethod) || seriesList[seriesList.length - 1] || {};
        const leastScore = summary.least_score !== undefined && summary.least_score !== null ? summary.least_score : (leastItem.score ?? 3);
        const leastAvg = Number(leastItem.average ?? leastScore);
        const leastCount = Number(leastItem.count ?? 0);
        const leastHighCount = (leastItem.distribution || [])
            .filter((d) => Number(d.score) >= 4)
            .reduce((acc, d) => acc + Number(d.count || 0), 0);
        const leastHighPct = leastCount > 0 ? (leastHighCount / leastCount) * 100 : 0;

        const overallAvg = Number(summary.overall_score ?? summary.overall_score_int ?? 3);
        const overallLabel = summary.overall_score_label ?? 'Cukup Besar';
        const answeredCount = Number(summary.answered_count ?? records.value.length);

        return [
            {
                key: 'learning_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: `Alumni mengevaluasi ${formatNumber(seriesList.length || 7, 0)} metode (${formatNumber(records.value.length, 0)} penilaian)`,
                hint: 'Klik untuk melihat data responden',
            },
            {
                key: 'learning_top',
                action: 'highlight',
                target: topMethod,
                label: 'Penekanan tertinggi',
                value: topMethod || '-',
                note: `Rerata ${formatNumber(topAvg, 2)} / 5 (n = ${formatNumber(topCount, 0)}) · Skala 4-5: ${formatNumber(topHighCount, 0)} (${formatPercentage(topHighPct)})`,
                hint: topMethod ? `Klik untuk melihat rincian ${topMethod}` : 'Penekanan tertinggi',
            },
            {
                key: 'learning_least',
                action: 'highlight',
                target: leastMethod,
                label: 'Penekanan terendah',
                value: leastMethod || '-',
                note: `Rerata ${formatNumber(leastAvg, 2)} / 5 (n = ${formatNumber(leastCount, 0)}) · Skala 4-5: ${formatNumber(leastHighCount, 0)} (${formatPercentage(leastHighPct)})`,
                hint: leastMethod ? `Klik untuk melihat rincian ${leastMethod}` : 'Penekanan terendah',
            },
            {
                key: 'learning_overall',
                action: 'chart',
                label: 'Rerata skor universitas',
                value: `${formatNumber(overallAvg, 2)} / 5`,
                note: `Kategori: ${overallLabel} (Likert 1 - 5)`,
                hint: 'Klik untuk fokus ke visualisasi',
            },
        ];
    }

    // Kasus 9: Indikator IKU S1 Outcomes (Bekerja, Wirausaha, Studi Lanjut) -> tampilkan Skor IKU & rincian perolehan per jalur karier.
    if (chart.value.type === 'iku_s1_outcomes') {
        const seriesList = chart.value.series || [];
        const findCat = (label) => seriesList.find((item) => item.label === label) || {};
        const validDenom = Number(summary.valid_respondents ?? 0);
        const totalPop = Number(summary.population ?? 0);
        const weightedCount = Number(summary.weighted_respondents ?? validDenom);
        const totalPoints = Number(summary.weighted_score ?? 0);
        const ikuScore = Number(summary.percentage ?? 0);

        const karyawan = findCat('Karyawan');
        const founder = findCat('Founder / Co-Founder');
        const freelancer = findCat('Freelancer');
        const studi = findCat('Melanjutkan Pendidikan');

        const karyawanCount = Number(karyawan.count || 0);
        const karyawanPoints = Number(karyawan.weighted_score || 0);
        const karyawanIkuPct = Number(karyawan.percentage || 0);
        const karyawanPct = validDenom > 0 ? (karyawanCount / validDenom) * 100 : 0;

        const founderCount = Number(founder.count || 0);
        const founderPoints = Number(founder.weighted_score || 0);
        const freelancerCount = Number(freelancer.count || 0);
        const freelancerPoints = Number(freelancer.weighted_score || 0);
        const wirausahaCount = founderCount + freelancerCount;
        const wirausahaPct = validDenom > 0 ? (wirausahaCount / validDenom) * 100 : 0;

        const studiCount = Number(studi.count || 0);
        const studiPoints = Number(studi.weighted_score || 0);
        const studiIkuPct = Number(studi.percentage || 0);
        const studiPct = validDenom > 0 ? (studiCount / validDenom) * 100 : 0;

        return [
            {
                key: 'iku_score',
                action: 'data',
                label: 'Skor IKU 1 Institusi',
                value: formatPercentage(ikuScore),
                note: `${formatNumber(totalPoints, 1)} poin bobot · ${formatNumber(validDenom, 0)} penyebut IKU (${formatNumber(weightedCount, 0)} berbobot / ${formatNumber(totalPop, 0)} S1)`,
                hint: 'Klik untuk melihat rincian seluruh lulusan S1',
            },
            {
                key: 'iku_karyawan',
                action: 'highlight',
                target: 'Karyawan',
                label: 'Bekerja (Karyawan)',
                value: `${formatNumber(karyawanCount, 0)} (${formatPercentage(karyawanPct)})`,
                note: `${formatNumber(karyawanPoints, 1)} poin bobot · Kontribusi ${formatPercentage(karyawanIkuPct)} IKU`,
                hint: 'Klik untuk menyorot kategori Karyawan',
            },
            {
                key: 'iku_wirausaha',
                action: 'highlight',
                target: 'Founder / Co-Founder',
                label: 'Wirausaha (Founder & Freelancer)',
                value: `${formatNumber(wirausahaCount, 0)} (${formatPercentage(wirausahaPct)})`,
                note: `Founder ${formatNumber(founderCount, 0)} (${formatNumber(founderPoints, 1)} poin) · Freelancer ${formatNumber(freelancerCount, 0)} (${formatNumber(freelancerPoints, 1)} poin)`,
                hint: 'Klik untuk menyorot kategori Wirausaha',
            },
            {
                key: 'iku_studi',
                action: 'highlight',
                target: 'Melanjutkan Pendidikan',
                label: 'Melanjutkan Pendidikan',
                value: `${formatNumber(studiCount, 0)} (${formatPercentage(studiPct)})`,
                note: `${formatNumber(studiPoints, 1)} poin bobot · Kontribusi ${formatPercentage(studiIkuPct)} IKU`,
                hint: 'Klik untuk menyorot kategori Melanjutkan Pendidikan',
            },
        ];
    }

    // Kasus 10: Indikator Waktu Mulai Mencari Pekerjaan (F3) -> tampilkan fase sebelum lulus, sesudah lulus, dan tidak mencari kerja.
    if (chart.value.key === 'job_search_start') {
        const seriesList = chart.value.series || [];
        const totalResponses = Number(summary.response_count ?? records.value.length);
        const answeredCount = Number(summary.answered_count ?? totalResponses);
        const beforeCount = Number(summary.before_count ?? 0);
        const afterCount = Number(summary.after_count ?? 0);
        const notSearchingCount = Number(summary.not_searching_count ?? 0);
        const beforePct = Number(summary.before_percentage ?? 0);
        const afterPct = Number(summary.after_percentage ?? 0);
        const notSearchingPct = totalResponses > 0 ? (notSearchingCount / totalResponses) * 100 : 0;

        const topAfter = seriesList
            .filter((item) => item.phase_key === 'after_graduation')
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0))[0];

        return [
            {
                key: 'f3_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: 'Alumni dengan jawaban F3 terverifikasi',
                hint: 'Klik untuk melihat daftar responden F3',
            },
            {
                key: 'f3_before',
                action: 'highlight',
                target: 'Sebelum lulus',
                label: 'Mulai sebelum lulus',
                value: `${formatNumber(beforeCount, 0)} (${formatPercentage(beforePct)})`,
                note: 'Proaktif mencari kerja sebelum wisuda',
                hint: 'Klik untuk menyorot fase Sebelum lulus',
            },
            {
                key: 'f3_after',
                action: 'highlight',
                target: topAfter?.label || '',
                label: 'Mulai sesudah lulus',
                value: `${formatNumber(afterCount, 0)} (${formatPercentage(afterPct)})`,
                note: topAfter ? `Terbanyak: ${topAfter.label} (${formatNumber(topAfter.count, 0)})` : 'Mencari kerja setelah kelulusan',
                hint: 'Klik untuk menyorot rentang terbanyak sesudah lulus',
            },
            {
                key: 'f3_not_searching',
                action: 'highlight',
                target: 'Tidak mencari kerja',
                label: 'Tidak mencari kerja',
                value: `${formatNumber(notSearchingCount, 0)} (${formatPercentage(notSearchingPct)})`,
                note: 'Studi lanjut atau wirausaha mandiri',
                hint: 'Klik untuk menyorot Tidak mencari kerja',
            },
        ];
    }

    // Kasus 11: Indikator Cara Mencari Pekerjaan (F4 pilihan jamak) -> tampilkan responden unik, total pilihan, saluran terbanyak, dan paling sedikit.
    if (chart.value.key === 'job_search_methods') {
        const seriesList = chart.value.series || [];
        const answeredCount = Number(summary.answered_count ?? 0);
        const responseCount = Number(summary.response_count ?? 0);
        const sortedDesc = [...seriesList].filter((s) => Number(s.count || 0) > 0).sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const topItem = sortedDesc[0] || {};
        const lowItem = sortedDesc[sortedDesc.length - 1] || {};
        const totalChannelsCount = seriesList.length;

        return [
            {
                key: 'f4_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: `Total ${formatNumber(responseCount, 0)} pilihan saluran (pilihan jamak)`,
                hint: 'Klik untuk melihat data responden F4',
            },
            {
                key: 'f4_top',
                action: 'highlight',
                target: topItem.label || '',
                label: 'Saluran terbanyak',
                value: topItem.label || '-',
                note: topItem.count ? `${formatNumber(topItem.count, 0)} pilihan (${formatPercentage(topItem.percentage)} dari total pilihan)` : '-',
                hint: topItem.label ? `Klik untuk menyorot ${topItem.label}` : 'Saluran terbanyak',
            },
            {
                key: 'f4_low',
                action: 'highlight',
                target: lowItem.label || '',
                label: 'Saluran paling sedikit',
                value: lowItem.label || '-',
                note: lowItem.count ? `${formatNumber(lowItem.count, 0)} pilihan (${formatPercentage(lowItem.percentage)} dari total pilihan)` : '-',
                hint: lowItem.label ? `Klik untuk menyorot ${lowItem.label}` : 'Saluran paling sedikit',
            },
            {
                key: 'f4_coverage',
                action: 'chart',
                label: 'Cakupan saluran F4',
                value: `${formatNumber(sortedDesc.length, 0)} saluran`,
                note: totalChannelsCount > 0 && sortedDesc.length === totalChannelsCount
                    ? 'Seluruh opsi saluran F4 terisi alumni'
                    : `Dari ${formatNumber(totalChannelsCount, 0)} opsi saluran F4 tersedia`,
                hint: 'Klik untuk fokus ke grafik saluran',
            },
        ];
    }

    // Kasus 12: Indikator Status Pekerjaan dan IKU 1 (F8) -> tampilkan capaian awal IKU 1, Bekerja, Wiraswasta & Studi Lanjut, serta Belum Terserap.
    if (chart.value.key === 'employment_status') {
        const seriesList = chart.value.series || [];
        const findStatus = (label) => seriesList.find((item) => item.label === label) || { count: 0, percentage: 0 };

        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const ikuPositiveCount = Number(summary.iku1_positive_count ?? 0);
        const ikuPositivePct = Number(summary.iku1_positive_percentage ?? 0);

        const bekerja = findStatus('Bekerja');
        const wiraswasta = findStatus('Wiraswasta');
        const studi = findStatus('Melanjutkan pendidikan');
        const mencari = findStatus('Sedang mencari kerja');
        const belumMemungkinkan = findStatus('Belum memungkinkan bekerja');

        const wiraswastaStudiCount = Number(wiraswasta.count || 0) + Number(studi.count || 0);
        const wiraswastaStudiPct = answeredCount > 0 ? (wiraswastaStudiCount / answeredCount) * 100 : 0;

        const belumTerserapCount = Number(mencari.count || 0) + Number(belumMemungkinkan.count || 0);
        const belumTerserapPct = answeredCount > 0 ? (belumTerserapCount / answeredCount) * 100 : 0;

        return [
            {
                key: 'f8_iku1',
                action: 'data',
                label: 'Capaian IKU 1 (F8)',
                value: formatPercentage(ikuPositivePct),
                note: `${formatNumber(ikuPositiveCount, 0)} dari ${formatNumber(answeredCount, 0)} responden (Bekerja, Wiraswasta, Studi)`,
                hint: 'Klik untuk melihat rincian seluruh responden F8',
            },
            {
                key: 'f8_bekerja',
                action: 'highlight',
                target: 'Bekerja',
                label: 'Bekerja',
                value: `${formatNumber(bekerja.count, 0)} (${formatPercentage(bekerja.percentage)})`,
                note: 'Alumni terserap sebagai pekerja/karyawan',
                hint: 'Klik untuk menyorot kategori Bekerja',
            },
            {
                key: 'f8_wiraswasta_studi',
                action: 'highlight',
                target: 'Wiraswasta',
                label: 'Wiraswasta & Studi Lanjut',
                value: `${formatNumber(wiraswastaStudiCount, 0)} (${formatPercentage(wiraswastaStudiPct)})`,
                note: `Wiraswasta ${formatNumber(wiraswasta.count, 0)} (${formatPercentage(wiraswasta.percentage)}) · Studi ${formatNumber(studi.count, 0)} (${formatPercentage(studi.percentage)})`,
                hint: 'Klik untuk menyorot kategori Wiraswasta',
            },
            {
                key: 'f8_belum_terserap',
                action: 'highlight',
                target: 'Sedang mencari kerja',
                label: 'Belum Terserap Kerja',
                value: `${formatNumber(belumTerserapCount, 0)} (${formatPercentage(belumTerserapPct)})`,
                note: `Mencari kerja ${formatNumber(mencari.count, 0)} (${formatPercentage(mencari.percentage)}) · Belum memungkinkan ${formatNumber(belumMemungkinkan.count, 0)} (${formatPercentage(belumMemungkinkan.percentage)})`,
                hint: 'Klik untuk menyorot kategori Sedang mencari kerja',
            },
        ];
    }

    // Kasus 13: Indikator Keaktifan Mencari Pekerjaan (F10) -> kelompokkan status keaktifan 4 minggu terakhir agar langsung terbaca.
    if (chart.value.key === 'job_search_activity') {
        const seriesList = (chart.value.series || []).filter((item) => Number(item.count || 0) > 0);
        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const pctOf = (cnt) => (answeredCount > 0 ? (cnt / answeredCount) * 100 : 0);

        const waitingItems = seriesList.filter((item) => String(item.label || '').toLowerCase().includes('menunggu hasil'));
        const waitingCount = waitingItems.reduce((acc, item) => acc + Number(item.count || 0), 0);

        const activeItems = seriesList.filter((item) => /^ya\b/i.test(String(item.label || '').trim()));
        const activeCount = activeItems.reduce((acc, item) => acc + Number(item.count || 0), 0);
        const activeStartCount = activeItems
            .filter((item) => String(item.label || '').toLowerCase().includes('akan mulai bekerja'))
            .reduce((acc, item) => acc + Number(item.count || 0), 0);
        const activeUncertainCount = activeCount - activeStartCount;

        const lainnyaItem = seriesList.find((item) => String(item.label || '').toLowerCase().includes('lainnya'));
        const lainnyaCount = Number(lainnyaItem?.count || 0);
        const noItem = seriesList.find((item) => /^tidak$/i.test(String(item.label || '').trim()));
        const noCount = Number(noItem?.count || 0);
        const otherCount = lainnyaCount + noCount;

        return [
            {
                key: 'f10_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: `Dari ${formatNumber(seriesList.length, 0)} opsi F10 yang terisi`,
                hint: 'Klik untuk melihat daftar responden F10',
            },
            {
                key: 'f10_waiting',
                action: waitingItems[0]?.label ? 'highlight' : 'chart',
                target: waitingItems[0]?.label || '',
                label: 'Menunggu hasil lamaran',
                value: `${formatNumber(waitingCount, 0)} (${formatPercentage(pctOf(waitingCount))})`,
                note: 'Tidak melamar lagi, sedang menunggu respons',
                hint: waitingItems[0]?.label ? `Klik untuk menyorot ${waitingItems[0].label}` : 'Menunggu hasil',
            },
            {
                key: 'f10_active',
                action: activeItems[0]?.label ? 'highlight' : 'chart',
                target: activeItems[0]?.label || '',
                label: 'Aktif / akan mulai kerja',
                value: `${formatNumber(activeCount, 0)} (${formatPercentage(pctOf(activeCount))})`,
                note: `Mulai 2 minggu ${formatNumber(activeStartCount, 0)} · Belum pasti ${formatNumber(activeUncertainCount, 0)}`,
                hint: activeItems[0]?.label ? `Klik untuk menyorot ${activeItems[0].label}` : 'Aktif mencari kerja',
            },
            {
                key: 'f10_other',
                action: lainnyaItem?.label ? 'highlight' : 'chart',
                target: lainnyaItem?.label || '',
                label: 'Lainnya / tidak aktif',
                value: `${formatNumber(otherCount, 0)} (${formatPercentage(pctOf(otherCount))})`,
                note: `Lainnya ${formatNumber(lainnyaCount, 0)} (${formatPercentage(pctOf(lainnyaCount))}) · Tidak ${formatNumber(noCount, 0)}`,
                hint: lainnyaItem?.label ? `Klik untuk menyorot ${lainnyaItem.label}` : 'Opsi lainnya',
            },
        ];
    }

    // Kasus 14: Indikator Jenis Tempat Kerja (F11) -> tampilkan responden valid, sektor dominan, sektor kedua, dan sektor terendah lengkap dengan n & %.
    if (chart.value.key === 'workplace_type') {
        const seriesList = (chart.value.series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const topItem = seriesList[0] || {};
        const secondItem = seriesList.length > 2 ? (seriesList[1] || {}) : null;
        const lowItem = seriesList.length > 1 ? (seriesList[seriesList.length - 1] || {}) : {};

        return [
            {
                key: 'f11_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: `Dari ${formatNumber(seriesList.length, 0)} kategori instansi F11 terisi`,
                hint: 'Klik untuk melihat daftar responden F11',
            },
            {
                key: 'f11_top',
                action: topItem.label ? 'highlight' : 'chart',
                target: topItem.label || '',
                label: 'Sektor dominan',
                value: topItem.label || '-',
                note: topItem.count ? `${formatNumber(topItem.count, 0)} alumni (${formatPercentage(topItem.percentage)})` : '-',
                hint: topItem.label ? `Klik untuk menyorot ${topItem.label}` : 'Sektor dominan',
            },
            {
                key: 'f11_second',
                action: secondItem?.label ? 'highlight' : 'chart',
                target: secondItem?.label || '',
                label: secondItem ? 'Sektor kedua terbanyak' : 'Kategori terisi',
                value: secondItem ? secondItem.label : formatNumber(seriesList.length, 0),
                note: secondItem?.count
                    ? `${formatNumber(secondItem.count, 0)} alumni (${formatPercentage(secondItem.percentage)})`
                    : 'Kategori jenis tempat kerja aktif',
                hint: secondItem?.label ? `Klik untuk menyorot ${secondItem.label}` : 'Kategori terisi',
            },
            {
                key: 'f11_low',
                action: lowItem.label ? 'highlight' : 'chart',
                target: lowItem.label || '',
                label: 'Sektor terendah',
                value: lowItem.label || '-',
                note: lowItem.count ? `${formatNumber(lowItem.count, 0)} alumni (${formatPercentage(lowItem.percentage)})` : '-',
                hint: lowItem.label ? `Klik untuk menyorot ${lowItem.label}` : 'Sektor terendah',
            },
        ];
    }

    // Kasus 15: Indikator Studi Lanjut dan Sumber Pembiayaan (F12 & F18) -> tampilkan responden studi lanjut, jenjang dominan, sumber biaya utama, dan cakupan kategori.
    if (chart.value.key === 'further_study') {
        const degreeList = (chart.value.series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const fundingList = (chart.value.funding_series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));

        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const topDegree = degreeList[0] || {};
        const lowDegree = degreeList.length > 1 ? degreeList[degreeList.length - 1] : null;
        const topFunding = fundingList[0] || {};

        return [
            {
                key: 'f18_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: 'Alumni melanjutkan studi (F12 & F18)',
                hint: 'Klik untuk melihat daftar responden studi lanjut',
            },
            {
                key: 'f18_top_degree',
                action: topDegree.label ? 'highlight' : 'chart',
                target: topDegree.label || '',
                label: 'Jenjang dominan',
                value: topDegree.label || '-',
                note: topDegree.count
                    ? `${formatNumber(topDegree.count, 0)} (${formatPercentage(topDegree.percentage)})${lowDegree ? ` · terendah ${lowDegree.label} (${formatNumber(lowDegree.count, 0)})` : ''}`
                    : '-',
                hint: topDegree.label ? `Klik untuk menyorot jenjang ${topDegree.label}` : 'Jenjang dominan',
            },
            {
                key: 'f12_top_funding',
                action: 'chart',
                label: 'Sumber biaya utama',
                value: topFunding.label || '-',
                note: topFunding.count
                    ? `${formatNumber(topFunding.count, 0)} (${formatPercentage(topFunding.percentage)}) dari sumber biaya`
                    : 'Distribusi skema pembiayaan studi',
                hint: 'Klik untuk fokus ke grafik pembiayaan',
            },
            {
                key: 'f18_coverage',
                action: 'chart',
                label: 'Ragam jenjang & biaya',
                value: `${formatNumber(degreeList.length, 0)} jenjang · ${formatNumber(fundingList.length, 0)} biaya`,
                note: 'Kategori jenjang studi & skema pendanaan aktif',
                hint: 'Klik untuk melihat visualisasi grafik',
            },
        ];
    }

    // Kasus 16: Indikator Hubungan Bidang Studi dengan Pekerjaan (F14) -> tampilkan proporsi selaras (Sangat erat + Erat) vs lainnya.
    if (chart.value.key === 'field_alignment') {
        const seriesList = (chart.value.series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const findCat = (label) => seriesList.find((item) => String(item.label || '').toLowerCase() === label.toLowerCase()) || { count: 0, percentage: 0 };

        const sangatErat = findCat('Sangat erat');
        const erat = findCat('Erat');
        const cukup = findCat('Cukup erat');
        const kurang = findCat('Kurang erat');
        const tidak = findCat('Tidak sama sekali');

        const selarasCount = Number(sangatErat.count || 0) + Number(erat.count || 0);
        const selarasPct = answeredCount > 0 ? (selarasCount / answeredCount) * 100 : 0;
        const nonSelarasCount = Math.max(0, answeredCount - selarasCount);
        const nonSelarasPct = answeredCount > 0 ? (nonSelarasCount / answeredCount) * 100 : 0;
        const topItem = seriesList[0] || {};

        return [
            {
                key: 'f14_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: 'Alumni menjawab F14 (keselarasan bidang)',
                hint: 'Klik untuk melihat daftar responden F14',
            },
            {
                key: 'f14_selaras',
                action: 'highlight',
                target: Number(sangatErat.count || 0) >= Number(erat.count || 0) ? 'Sangat erat' : 'Erat',
                label: 'Selaras (Sangat erat & Erat)',
                value: `${formatNumber(selarasCount, 0)} (${formatPercentage(selarasPct)})`,
                note: `Sangat erat ${formatNumber(sangatErat.count, 0)} (${formatPercentage(sangatErat.percentage)}) · Erat ${formatNumber(erat.count, 0)} (${formatPercentage(erat.percentage)})`,
                hint: 'Klik untuk menyorot kategori selaras',
            },
            {
                key: 'f14_other',
                action: 'highlight',
                target: 'Cukup erat',
                label: 'Cukup / kurang / tidak selaras',
                value: `${formatNumber(nonSelarasCount, 0)} (${formatPercentage(nonSelarasPct)})`,
                note: `Cukup ${formatNumber(cukup.count, 0)} · Kurang ${formatNumber(kurang.count, 0)} · Tidak ${formatNumber(tidak.count, 0)}`,
                hint: 'Klik untuk menyorot kategori Cukup erat',
            },
            {
                key: 'f14_dominant',
                action: topItem.label ? 'highlight' : 'chart',
                target: topItem.label || '',
                label: 'Kategori dominan',
                value: topItem.label || '-',
                note: topItem.count ? `${formatNumber(topItem.count, 0)} alumni (${formatPercentage(topItem.percentage)})` : '-',
                hint: topItem.label ? `Klik untuk menyorot ${topItem.label}` : 'Kategori dominan',
            },
        ];
    }

    // Kasus 17: Indikator Keselarasan Tingkat Pendidikan (F15) -> tampilkan tingkat yang sama, deviasi jenjang, dan prodi paling selaras.
    if (chart.value.key === 'education_alignment') {
        const seriesList = (chart.value.series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const prodiList = [...(chart.value.prodi_series || [])]
            .filter((item) => Number(item.total || 0) > 0)
            .sort((a, b) => Number(b.match_percentage || 0) - Number(a.match_percentage || 0));
        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const findCat = (label) => seriesList.find((item) => String(item.label || '').toLowerCase() === label.toLowerCase()) || { count: 0, percentage: 0 };

        const same = findCat('Tingkat yang sama');
        const higher = findCat('Setingkat lebih tinggi');
        const lower = findCat('Setingkat lebih rendah');
        const noNeed = findCat('Tidak perlu pendidikan tinggi');
        const diffCount = Math.max(0, answeredCount - Number(same.count || 0));
        const diffPct = answeredCount > 0 ? (diffCount / answeredCount) * 100 : 0;
        const topProdi = prodiList[0] || null;

        return [
            {
                key: 'f15_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: 'Alumni menjawab F15 (keselarasan jenjang)',
                hint: 'Klik untuk melihat daftar responden F15',
            },
            {
                key: 'f15_same',
                action: 'highlight',
                target: 'Tingkat yang sama',
                label: 'Tingkat yang sama (Sesuai)',
                value: `${formatNumber(same.count, 0)} (${formatPercentage(same.percentage)})`,
                note: 'Pekerjaan sesuai jenjang pendidikan lulusan',
                hint: 'Klik untuk menyorot Tingkat yang sama',
            },
            {
                key: 'f15_diff',
                action: Number(higher.count || 0) >= Number(lower.count || 0) ? 'highlight' : 'chart',
                target: Number(higher.count || 0) >= Number(lower.count || 0) ? 'Setingkat lebih tinggi' : 'Setingkat lebih rendah',
                label: 'Tidak setingkat / lainnya',
                value: `${formatNumber(diffCount, 0)} (${formatPercentage(diffPct)})`,
                note: `Lebih tinggi ${formatNumber(higher.count, 0)} · Lebih rendah ${formatNumber(lower.count, 0)} · Tidak perlu ${formatNumber(noNeed.count, 0)}`,
                hint: 'Klik untuk menyorot kategori di grafik',
            },
            {
                key: 'f15_top_prodi',
                action: 'chart',
                label: 'Prodi paling selaras',
                value: topProdi?.prodi || '-',
                note: topProdi ? `${formatPercentage(topProdi.match_percentage)} sesuai tingkat yang sama` : 'Sebaran keselarasan per prodi',
                hint: 'Klik untuk fokus ke grafik per prodi',
            },
        ];
    }

    // Kasus 18: Indikator Alasan Ketidaksesuaian Pekerjaan (F16) -> pilihan jamak; tampilkan responden, total pilihan, alasan terbanyak & terendah.
    if (chart.value.key === 'mismatch_reasons') {
        const seriesList = (chart.value.series || [])
            .filter((item) => Number(item.count || 0) > 0)
            .sort((a, b) => Number(b.count || 0) - Number(a.count || 0));
        const answeredCount = Number(summary.answered_count ?? records.value.length);
        const responseCount = Number(summary.response_count ?? seriesList.reduce((acc, s) => acc + Number(s.count || 0), 0));
        const topItem = seriesList[0] || {};
        const lowItem = seriesList.length > 1 ? (seriesList[seriesList.length - 1] || {}) : {};
        const avgReasons = answeredCount > 0 ? responseCount / answeredCount : 0;

        return [
            {
                key: 'f16_valid',
                action: 'data',
                label: 'Responden valid',
                value: formatNumber(answeredCount, 0),
                note: `Total ${formatNumber(responseCount, 0)} pilihan alasan (pilihan jamak)`,
                hint: 'Klik untuk melihat daftar responden F16',
            },
            {
                key: 'f16_top',
                action: topItem.label ? 'highlight' : 'chart',
                target: topItem.label || '',
                label: 'Alasan terbanyak',
                value: topItem.label || '-',
                note: topItem.count ? `${formatNumber(topItem.count, 0)} pilihan (${formatPercentage(topItem.percentage)} dari total pilihan)` : '-',
                hint: topItem.label ? `Klik untuk menyorot ${topItem.label}` : 'Alasan terbanyak',
            },
            {
                key: 'f16_low',
                action: lowItem.label ? 'highlight' : 'chart',
                target: lowItem.label || '',
                label: 'Alasan paling sedikit',
                value: lowItem.label || '-',
                note: lowItem.count ? `${formatNumber(lowItem.count, 0)} pilihan (${formatPercentage(lowItem.percentage)} dari total pilihan)` : '-',
                hint: lowItem.label ? `Klik untuk menyorot ${lowItem.label}` : 'Alasan paling sedikit',
            },
            {
                key: 'f16_avg',
                action: 'chart',
                label: 'Rerata alasan / alumni',
                value: `${formatNumber(avgReasons, 1)} alasan`,
                note: `Dari ${formatNumber(seriesList.length, 0)} alasan F16 yang terisi`,
                hint: 'Klik untuk fokus ke grafik alasan',
            },
        ];
    }

    // Fallback Generik untuk indikator kategori lainnya (F3, F4, F8, F10, F11, F12, F14, F15, F16, dll).
    const rawSeriesList = chart.value.series || [];
    const activeSeriesList = rawSeriesList.filter((s) => (s.label || s.name) && Number(s.score ?? s.average ?? s.value ?? s.count ?? 0) > 0);
    const seriesList = activeSeriesList.length > 0 ? activeSeriesList : rawSeriesList;
    const dominantCategory = summary.leading_category || seriesList[0]?.label || ''; // Kategori dengan nilai/frekuensi tertinggi.

    // Urutkan seri dari nilai terendah ke tertinggi untuk mendapatkan kategori pembanding terendah.
    const sortedSeries = [...seriesList]
        .filter((s) => (s.label || s.name))
        .sort((a, b) => {
            const valA = Number(a.score ?? a.average ?? a.value ?? a.count ?? 0);
            const valB = Number(b.score ?? b.average ?? b.value ?? b.count ?? 0);
            return valA - valB;
        });
    const lowestItem = sortedSeries[0]; // Item paling rendah nilainya.
    const lowestCategory = lowestItem && (lowestItem.label || lowestItem.name) !== dominantCategory
        ? (lowestItem.label || lowestItem.name)
        : '';

    return [
        {
            key: 'generic_valid',
            action: 'data',
            label: 'Responden valid',
            value: formatNumber(summary.answered_count ?? summary.response_count ?? records.value.length, 0),
            note: 'Data yang masuk perhitungan',
            hint: 'Klik untuk melihat daftar data responden',
        },
        {
            key: 'generic_dominant',
            action: 'highlight',
            target: dominantCategory,
            label: 'Kategori dominan',
            value: dominantCategory || '-',
            note: summary.leading_percentage === undefined ? 'Berdasarkan nilai tertinggi' : `${formatPercentage(summary.leading_percentage)} dari respon valid`,
            hint: dominantCategory ? `Klik untuk menyorot kategori ${dominantCategory}` : 'Berdasarkan nilai tertinggi',
        },
        {
            key: 'generic_lowest',
            action: lowestCategory ? 'highlight' : 'chart',
            target: lowestCategory,
            label: lowestCategory ? 'Kategori terendah' : 'Proporsi dominan',
            value: lowestCategory || (summary.leading_percentage !== undefined ? formatPercentage(summary.leading_percentage) : '-'),
            note: lowestCategory
                ? (lowestItem.score !== undefined ? `Skor rata-rata ${formatNumber(lowestItem.score, 2)}` : 'Berdasarkan frekuensi/skor terendah')
                : 'Konsentrasi respon alumni',
            hint: lowestCategory ? `Klik untuk menyorot kategori ${lowestCategory}` : 'Konsentrasi respon',
        },
        {
            key: 'generic_categories',
            action: 'chart',
            label: 'Jumlah kategori',
            value: formatNumber(seriesList.length, 0),
            note: 'Kategori tersedia pada indikator',
            hint: 'Klik untuk fokus ke visualisasi grafik',
        },
    ];
});

// Mengecek apakah suatu kartu KPI sedang aktif/terpilih agar border-nya diberi sorotan hijau (#0D542B).
const isKpiCardActive = (card) => {
    if (!card) return false;
    if (card.action === 'status_filter') {
        return statusFilter.value === card.key && card.key !== 'rate'; // Aktif jika status filter cocok ('all'/'sudah'/'belum').
    }
    if (card.action === 'filter_meets') {
        return selectedItem.value?.meets === card.meets; // Aktif jika filter UMP cocok.
    }
    if (card.action === 'highlight') {
        return selectedItem.value?.label === card.target; // Aktif jika kategori yang disorot cocok.
    }
    if (card.action === 'data') {
        return activePanel.value === 'data'; // Aktif jika sedang membuka tab Data Alumni.
    }
    return false;
};

// Insight otomatis: menyusun kalimat ringkasan temuan utama dari angka hasil perhitungan backend.
const automaticInsights = computed(() => {
    const summary = chart.value.summary || {};
    const insights = [];

    // Insight khusus indikator Gaji vs 1,2x UMP.
    if (chart.value.type === 'salary') {
        insights.push(`${formatPercentage(summary.meeting_percentage)} dari alumni yang dapat dibandingkan telah mencapai ambang 1,2 kali UMP.`);
        insights.push(`${formatNumber(summary.below_count, 0)} alumni masih berada di bawah ambang dan perlu ditelusuri berdasarkan prodi, perusahaan, serta wilayah kerja.`);
        insights.push(`Rentang gaji valid berada pada ${formatCurrency(summary.lowest_salary)} sampai ${formatCurrency(summary.highest_salary)}, dengan median ${formatCurrency(summary.median_salary)}.`);
        return insights;
    }

    // Insight khusus indikator IKU S1 AEE.
    if (chart.value.type === 'iku_s1_aee') {
        insights.push(`AEE realisasi S1 tercatat ${formatPercentage(summary.aee_realization)} atau ${formatNumber(summary.on_time_count, 0)} dari ${formatNumber(summary.eligible_count, 0)} mahasiswa yang dihitung.`);
        insights.push(`Capaian normalisasi AEE PT adalah ${formatPercentage(summary.aee_pt)} dari ideal S1 ${formatPercentage(summary.aee_ideal)}.`);
        return insights;
    }

    // Insight khusus indikator IKU S1 Outcomes.
    if (chart.value.type === 'iku_s1_outcomes') {
        insights.push(`Capaian berbobot lulusan S1 adalah ${formatPercentage(summary.percentage)} dari ${formatNumber(summary.valid_respondents, 0)} responden valid.`);
        insights.push('Bobot dihitung dari masa tunggu, 1,2× UMP, posisi founder/freelancer, dan studi lanjut kurang dari satu tahun.');
        return insights;
    }

    // Insight khusus indikator Waktu Tunggu.
    if (chart.value.type === 'wait_time') {
        const faster = records.value.filter((record) => record.comparison === 'Lebih cepat').length;
        const slower = records.value.filter((record) => record.comparison === 'Lebih lama').length;
        insights.push(`Median waktu memperoleh pekerjaan adalah ${formatNumber(summary.median_months)} bulan dengan rentang tengah ${formatNumber(summary.p25_months)}–${formatNumber(summary.p75_months)} bulan.`);
        insights.push(`${formatNumber(faster, 0)} alumni lebih cepat dari median dan ${formatNumber(slower, 0)} alumni lebih lama dari median.`);
        return insights;
    }

    // Insight khusus indikator Response Rate.
    if (chart.value.type === 'response_rate') {
        insights.push(`Response rate universitas pada filter aktif adalah ${formatPercentage(summary.response_rate)} dari ${formatNumber(summary.population, 0)} alumni dalam kohort.`);
        const lowest = [...(chart.value.series || [])].sort((left, right) => Number(left.response_rate || 0) - Number(right.response_rate || 0))[0];
        if (lowest) insights.push(`${lowest.nama_prodi || lowest.label} memiliki response rate terendah, yaitu ${formatPercentage(lowest.response_rate)}.`);
        return insights;
    }

    // Insight khusus indikator IKU S1 UMP Berbobot.
    if (chart.value.type === 'iku_s1_ump_weighted') {
        insights.push(`${formatNumber(summary.above_threshold_count, 0)} dari ${formatNumber(summary.comparable_count, 0)} responden berada di atas ambang 1,2 kali UMP.`);
        insights.push(`Total skor bobot ${formatNumber(summary.weighted_score, 2)} dari ${formatNumber(summary.valid_respondents, 0)} responden valid; status aturan: ${summary.weight_confirmation_status || 'belum ditetapkan'}.`);
        return insights;
    }

    // Insight generik untuk indikator lainnya.
    if (summary.leading_category) insights.push(`${summary.leading_category} menjadi kategori terbesar dengan proporsi ${formatPercentage(summary.leading_percentage)}.`);
    insights.push(`${formatNumber(summary.answered_count ?? summary.response_count ?? records.value.length, 0)} responden valid menjadi dasar perhitungan indikator ini.`);
    insights.push('Perbandingan antarprogram studi dapat diperiksa pada grafik komposisi dan heatmap yang telah dinormalisasi.');
    return insights;
});

// Mengambil daftar kolom metode pembelajaran (F21-F27) untuk menyusun tabel pivot 1 baris per alumni.
const learningMethodColumns = computed(() => {
    if (chart.value.type !== 'learning_methods') return []; // Kosongkan jika indikator bukan learning_methods.
    if (Array.isArray(chart.value.series) && chart.value.series.length) {
        return chart.value.series.map((s) => ({
            key: s.key,
            label: s.label || s.key,
        }));
    }
    // Fallback daftar 7 metode standar jika series belum tersedia.
    return [
        { key: 'F21', label: 'Perkuliahan' },
        { key: 'F22', label: 'Demonstrasi' },
        { key: 'F23', label: 'Partisipasi dalam proyek riset' },
        { key: 'F24', label: 'Magang' },
        { key: 'F25', label: 'Praktikum' },
        { key: 'F26', label: 'Kerja Lapangan' },
        { key: 'F27', label: 'Diskusi' },
    ];
});

// Menentukan daftar nama kolom header tabel data responden secara dinamis berdasarkan tipe indikator aktif.
const tableColumns = computed(() => {
    if (chart.value.type === 'salary') return ['Nama', 'NIM', 'Program studi', 'Perusahaan', 'Provinsi', 'Gaji', 'Ambang 1,2 × UMP', 'Status'];
    if (chart.value.type === 'wait_time') return ['Nama', 'NIM', 'Program studi', 'Perusahaan', 'Bulan', 'Perbandingan'];
    if (chart.value.type === 'location') return ['Nama', 'NIM', 'Program studi', 'Perusahaan', 'Provinsi kerja'];
    if (chart.value.type === 'response_rate') return ['NIM', 'Nama Mahasiswa / Alumni', 'Program Studi', 'Tahun Lulus', 'Status Kuesioner', 'Waktu Respons', 'Perusahaan & Lokasi', 'Pekerjaan & Posisi', 'Skills'];
    if (chart.value.type === 'iku_s1_aee') return ['NIM', 'Nama', 'Program studi', 'Angkatan', 'Periode Masuk', 'Status', 'Dikecualikan', 'Lulus Tepat Waktu'];
    if (chart.value.type === 'iku_s1_outcomes') return ['NIM', 'Nama', 'Program studi', 'Kategori Karier', 'Sebelum Lulus', 'Masa Tunggu', 'Gaji', 'UMP', 'Bobot', 'Memenuhi'];
    if (chart.value.type === 'iku_s1_ump_weighted') return ['NIM', 'Nama', 'Program studi', 'Role Karier', 'Sebelum Lulus', 'Masa Tunggu', 'Gaji', 'Ambang 1,2× UMP', 'Bobot', 'Memenuhi'];
    if (chart.value.type === 'application_pipeline') return ['Nama', 'NIM', 'Program studi', 'Tahap', 'Jumlah'];
    if (chart.value.type === 'learning_methods') {
        return [
            'Nama',
            'NIM',
            'Program studi',
            ...learningMethodColumns.value.map((m) => m.label), // Kolom dinamis 7 metode pembelajaran.
            'Rata-rata Akhir',
        ];
    }
    if (chart.value.type === 'competency') return ['Nama', 'NIM', 'Program studi', 'Kompetensi', 'Saat lulus', 'Dibutuhkan', 'Gap'];
    if (selectedChart.value === 'workplace_type') return ['Nama', 'NIM', 'Program studi', 'Instansi', 'Nama Perusahaan', 'Jenis Instansi Lainnya'];
    return ['Nama', 'NIM', 'Program studi', 'Jawaban']; // Header default untuk indikator pilihan tunggal/ganda.
});

// Mengubah satu objek record responden menjadi array nilai sel yang sejajar dengan urutan header tabelColumns.
const tableCells = (record) => {
    if (chart.value.type === 'salary') return [record.nama, record.nim, record.nama_prodi, record.nama_perusahaan, record.province_name, formatCurrency(record.salary), formatCurrency(record.threshold), record.meets_ump ? 'Memenuhi' : 'Belum memenuhi'];
    if (chart.value.type === 'wait_time') return [record.nama, record.nim, record.nama_prodi, record.nama_perusahaan, `${formatNumber(record.months)} bulan`, record.comparison];
    if (chart.value.type === 'location') return [record.nama, record.nim, record.nama_prodi, record.nama_perusahaan, record.province_name];
    if (chart.value.type === 'response_rate') return [
        record.nim,
        record.nama,
        record.nama_prodi,
        record.tahun_lulus || '',
        record.answered ? 'Sudah Mengisi' : 'Belum Mengisi',
        record.last_response_at || '-',
        [record.nama_perusahaan || '-', record.head_office_lokasi || '-', record.domisili_saat_ini || '-'].join(' '),
        [record.bidang_pekerjaan || '-', record.divisi || '-', record.posisi_jabatan || '-'].join(' '),
        record.skills || '-',
    ];
    if (chart.value.type === 'iku_s1_aee') return [
        record.nim,
        record.nama,
        record.nama_prodi,
        record.angkatan_masuk || '-',
        record.tahun_akademik_masuk || '-',
        record.status_mahasiswa || '-',
        record.is_excluded ? 'Ya' : 'Tidak',
        record.is_lulus_tepat_waktu ? 'Ya' : 'Tidak',
    ];
    if (chart.value.type === 'iku_s1_outcomes') return [
        record.nim,
        record.nama,
        record.nama_prodi,
        record.career_category || '-',
        record.before_graduation === null || record.before_graduation === undefined ? '-' : record.before_graduation ? 'Ya' : 'Tidak',
        record.months === null || record.months === undefined ? '-' : `${formatNumber(record.months)} bulan`,
        formatCurrency(record.salary),
        formatCurrency(record.ump),
        formatNumber(record.weight, 2),
        record.qualifies ? 'Ya' : 'Tidak',
    ];
    if (chart.value.type === 'iku_s1_ump_weighted') return [
        record.nim,
        record.nama,
        record.nama_prodi,
        record.career_role || record.career_category || '-',
        record.before_graduation === null || record.before_graduation === undefined ? '-' : record.before_graduation ? 'Ya' : 'Tidak',
        record.months === null || record.months === undefined ? '-' : `${formatNumber(record.months)} bulan`,
        formatCurrency(record.salary),
        formatCurrency(record.threshold),
        formatNumber(record.weight, 2),
        record.qualifies ? 'Ya' : 'Tidak',
    ];
    if (chart.value.type === 'application_pipeline') return [record.nama, record.nim, record.nama_prodi, record.kode_pertanyaan, formatNumber(record.value)];
    if (chart.value.type === 'learning_methods') return [record.nama, record.nim, record.nama_prodi, record.method, formatNumber(record.score, 2)];
    if (chart.value.type === 'competency') return [record.nama, record.nim, record.nama_prodi, record.competency, formatNumber(record.graduation_score, 2), formatNumber(record.need_score, 2), formatNumber(record.gap, 2)];
    if (selectedChart.value === 'workplace_type') return [record.nama, record.nim, record.nama_prodi, record.answer || '-', record.nama_perusahaan || '-', record.jenis_perusahaan_lainnya || '-'];
    return [record.nama, record.nim, record.nama_prodi, record.answer || record.status];
};

// Menghasilkan daftar seluruh baris tabel responden setelah melalui pivot (jika metode belajar), pencarian kata kunci, dan sorting.
const tableRows = computed(() => {
    const query = tableSearch.value.trim().toLowerCase(); // Kata kunci pencarian huruf kecil.
    let rows;

    // Khusus learning_methods: gabungkan 7 baris metode milik 1 alumni menjadi 1 baris mendatar.
    if (chart.value.type === 'learning_methods') {
        const methods = learningMethodColumns.value;
        const alumniMap = new Map(); // Peta pengelompokan berdasarkan ID/NIM alumni.

        // Iterasi setiap record untuk mengisi skor masing-masing metode per alumni.
        selectedRecords.value.forEach((record) => {
            const id = record.biodata_id || record.nim || record.nama;
            if (!alumniMap.has(id)) {
                alumniMap.set(id, {
                    record,
                    scores: {},
                    total: 0,
                    count: 0,
                });
            }
            const entry = alumniMap.get(id);
            const scoreNum = Number(record.score);
            if (!isNaN(scoreNum) && scoreNum > 0) {
                const k = record.kode_pertanyaan || record.method;
                entry.scores[k] = scoreNum;
                if (record.method) entry.scores[record.method] = scoreNum;
                entry.total += scoreNum;
                entry.count += 1;
            }
        });

        // Ubah hasil pengelompokan Map menjadi array baris tabel lengkap dengan rata-rata akhir.
        rows = Array.from(alumniMap.values()).map(({ record, scores, total, count }) => {
            const avg = count > 0 ? (total / count).toFixed(2) : '-';
            const methodScores = methods.map((m) => {
                const val = scores[m.key] ?? scores[m.label];
                return val !== undefined ? String(val) : '-';
            });
            const cells = [
                record.nama || '-',
                record.nim || '-',
                record.nama_prodi || '-',
                ...methodScores,
                avg,
            ];
            return { record, cells };
        });
    } else {
        // Indikator selain learning_methods: 1 record = 1 baris tabel.
        rows = selectedRecords.value.map((record) => ({ record, cells: tableCells(record) }));
    }

    // Saring baris berdasarkan kecocokan kata kunci di kolom tabel maupun kontak (email/telepon).
    const filtered = rows.filter((row) => {
        if (!query) return true;
        const inCells = row.cells.some((cell) => String(cell ?? '').toLowerCase().includes(query));
        const inContact = String(row.record.email ?? '').toLowerCase().includes(query)
            || String(row.record.nomor_telepon ?? '').toLowerCase().includes(query);
        return inCells || inContact;
    });

    // Urutkan baris berdasarkan kolom sortColumn dan arah sortDirection (mendukung angka via numeric: true).
    return filtered.sort((left, right) => {
        const leftValue = left.cells[sortColumn.value] ?? '';
        const rightValue = right.cells[sortColumn.value] ?? '';
        const comparison = String(leftValue).localeCompare(String(rightValue), 'id', { numeric: true });
        return sortDirection.value === 'asc' ? comparison : -comparison;
    });
});

// Menghitung jumlah total halaman tabel berdasarkan total baris dan batas data per halaman (minimal 1).
const pageCount = computed(() => Math.max(Math.ceil(tableRows.value.length / Number(rowsPerPage.value)), 1));

// Mengambil potongan baris data khusus untuk nomor halaman yang sedang aktif saat ini (paginasi).
const paginatedRows = computed(() => tableRows.value.slice((currentPage.value - 1) * Number(rowsPerPage.value), currentPage.value * Number(rowsPerPage.value)));

// Menghitung rincian jumlah responden per prodi dari data yang tersaring (untuk panel samping Drawer).
const selectionBreakdown = computed(() => Object.entries(selectedRecords.value.reduce((groups, record) => {
    const key = record.nama_prodi || 'Tanpa prodi';
    groups[key] = (groups[key] || 0) + 1;
    return groups;
}, {})).map(([label, count]) => ({ label, count })).sort((left, right) => right.count - left.count));

// Menentukan prefix URL rute analitik (/prodi, /fakultas, /biro3, atau /superadmin) dari URL browser aktif.
const analyticsBaseUrl = computed(() => {
    if (typeof window !== 'undefined') {
        const path = window.location.pathname;
        if (path.startsWith('/prodi')) return '/prodi';
        if (path.startsWith('/fakultas')) return '/fakultas';
        if (path.startsWith('/biro3')) return '/biro3';
    }
    return '/superadmin';
});

// Membangun URL endpoint JSON `/{role}/analitik/data` dengan parameter query string (grafik, tahun, tahun_ump, kode_prodi, angkatan).
const analyticsDataUrl = (chartKey = selectedChartKey.value) => {
    const query = new URLSearchParams({ grafik: chartKey, tahun: selectedYear.value }); // Parameter wajib: key indikator & tahun lulusan.
    if (selectedUmpYear.value) query.set('tahun_ump', selectedUmpYear.value); // Opsional: tahun acuan UMP untuk indikator gaji.
    if (selectedProdiId.value) query.set('kode_prodi', selectedProdiId.value); // Opsional: filter kode program studi.
    if (selectedAngkatan.value && selectedAngkatan.value !== 'ALL') query.set('angkatan', selectedAngkatan.value); // Opsional: filter angkatan masuk.
    return `${analyticsBaseUrl.value}/analitik/data?${query.toString()}`;
};

// Memperbarui URL di address bar browser tanpa reload halaman agar kondisi filter bisa disalin/dibagikan.
const syncBrowserUrl = (chartKey) => {
    const url = analyticsDataUrl(chartKey).replace('/analitik/data', '/analitik'); // Ubah path API JSON ke path halaman Inertia.
    window.history.replaceState(window.history.state, '', url); // Perbarui address bar tanpa menambah history baru.
};

// Mengambil data indikator baru secara asinkron dari backend (`/{role}/analitik/data`) dan memperbarui state halaman tanpa reload.
const loadAnalytics = async (chartKey = selectedChartKey.value) => {
    analyticsRequest.cancel(); // Batalkan request HTTP sebelumnya jika user cepat mengganti filter.
    loadError.value = '';      // Bersihkan pesan error sebelumnya.

    // Kirim GET JSON ke endpoint `/{role}/analitik/data?grafik=...&tahun=...` menggunakan Inertia useHttp.
    await analyticsRequest.get(analyticsDataUrl(chartKey), {
        onSuccess: (data) => {
            currentAnalytics.value = data; // Simpan payload baru ke memori Vue.
            selectedChartKey.value = data.selected_chart; // Sinkronkan key indikator aktif dari server.
            selectedYear.value = String(data.filters?.selected_year || selectedYear.value); // Sinkronkan tahun lulusan.
            selectedUmpYear.value = String(data.filters?.selected_ump_year || selectedUmpYear.value); // Sinkronkan tahun UMP.
            selectedAngkatan.value = String(data.filters?.selected_angkatan || 'ALL'); // Sinkronkan angkatan masuk.
            selectedItem.value = null;     // Reset seleksi elemen grafik sebelumnya.
            selectedProvince.value = null; // Reset filter provinsi peta.
            statusFilter.value = 'all';    // Kembalikan filter status ke 'Semua'.
            drawerOpen.value = false;      // Tutup panel samping jika terbuka.
            currentPage.value = 1;         // Kembalikan paginasi tabel ke halaman 1.
            syncBrowserUrl(data.selected_chart); // Perbarui URL browser tanpa reload.
        },
        onHttpException: (response) => {
            selectedChartKey.value = selectedChart.value; // Kembalikan dropdown ke indikator sebelumnya jika gagal.
            loadError.value = `Data analitik gagal dimuat (HTTP ${response.status}).`; // Tampilkan kode status HTTP error.
        },
        onNetworkError: () => {
            selectedChartKey.value = selectedChart.value; // Kembalikan dropdown ke indikator sebelumnya jika koneksi putus.
            loadError.value = 'Koneksi terputus saat memuat data analitik.'; // Tampilkan pesan error jaringan.
        },
    });
};

// Menjadwalkan pengambilan data dengan jeda singkat (40ms debounce) agar tidak mengirim request bertubi-tubi.
const scheduleLoad = (chartKey = selectedChartKey.value, immediate = false) => {
    window.clearTimeout(filterTimer); // Hapus timer sebelumnya jika masih menunggu.
    if (immediate) {
        loadAnalytics(chartKey); // Langsung muat tanpa menunggu debounce (dipakai saat ganti indikator).
    } else {
        filterTimer = window.setTimeout(() => loadAnalytics(chartKey), 40); // Tunggu 40ms sebelum request.
    }
};

// State buka/tutup dropdown kustom Indikator Analisis.
const chartDropdownOpen = ref(false);
// Referensi elemen DOM dropdown indikator untuk mendeteksi klik di luar menu.
const chartDropdownRef = ref(null);

// Memilih indikator dari dropdown kustom, menutup menu, dan memuat grafik.
const selectChartOption = (key) => {
    selectedChartKey.value = key;
    chartDropdownOpen.value = false;
    scheduleLoad(key, true);
};

// Menutup dropdown kustom saat user klik di luar area pemilih indikator.
const handleChartDropdownOutside = (event) => {
    if (chartDropdownOpen.value && chartDropdownRef.value && !chartDropdownRef.value.contains(event.target)) {
        chartDropdownOpen.value = false;
    }
};

// Menutup dropdown kustom indikator ketika pengguna menekan tombol Escape.
const handleChartDropdownEscape = (event) => {
    if (event.key === 'Escape' && chartDropdownOpen.value) {
        chartDropdownOpen.value = false;
    }
};

// Mendaftarkan listener klik luar dan tombol Escape saat halaman selesai dipasang.
onMounted(() => {
    document.addEventListener('click', handleChartDropdownOutside);
    document.addEventListener('keydown', handleChartDropdownEscape);
});

// Membersihkan listener global saat komponen dilepas untuk mencegah kebocoran memori.
onBeforeUnmount(() => {
    document.removeEventListener('click', handleChartDropdownOutside);
    document.removeEventListener('keydown', handleChartDropdownEscape);
});

// Menangani pergantian indikator dari dropdown "Indikator analisis" di bar filter dan langsung memuat datanya.
const changeChart = (event) => {
    selectChartOption(event.target.value);
};

// Menangani aksi klik pada elemen data grafik untuk menyaring data responden dan memperbarui analisis inline.
const selectSeriesItem = (item) => {
    if (!item?.label || item?.label === 'Tanpa kategori') {
        selectedItem.value = null; // Reset jika klik tidak valid atau kategori kosong.
        drawerOpen.value = false;
        return;
    }
    selectedItem.value = item; // Simpan elemen grafik yang diklik untuk memfilter tabel.

    // Analisis dan rincian data drill-down sudah tampil secara inline tepat di bawah grafik tanpa perlu drawer samping.
    drawerOpen.value = false;
};

// Menangani aksi klik wilayah provinsi di peta MapLibre (klik ulang membatalkan filter provinsi).
const selectProvince = (province) => {
    selectedProvince.value = selectedProvince.value?.province_code === province.province_code ? null : province;
    selectedItem.value = selectedProvince.value ? { label: province.province_name } : null;
    drawerOpen.value = false;
};

// Memformat nomor telepon alumni menjadi link WhatsApp resmi (mengubah awalan '0' menjadi '62').
const formatWhatsAppUrl = (record) => {
    const raw = String(record.nomor_telepon || '').replace(/\D/g, ''); // Hapus semua karakter selain angka.
    if (!raw) return '';
    const formatted = raw.startsWith('0') ? '62' + raw.slice(1) : (raw.startsWith('62') ? raw : '62' + raw);
    const text = encodeURIComponent(`Halo ${record.nama || 'Alumni'}, kami dari Biro Alumni Tracer Study UKDW mengingatkan untuk mengisi kuesioner tracer study. Mohon kesediaannya untuk berpartisipasi. Terima kasih.`);
    return `https://wa.me/${formatted}?text=${text}`;
};

// Memformat alamat email alumni menjadi tautan `mailto:` dengan subjek & isi pengingat standar.
const formatEmailUrl = (record) => {
    if (!record.email) return '';
    const subject = encodeURIComponent('Tracer Study UKDW');
    const body = encodeURIComponent(`Halo ${record.nama || 'Alumni'},\n\nKami dari Biro Alumni Tracer Study UKDW memohon kesediaan Anda untuk melengkapi kuesioner Tracer Study.\n\nTerima kasih.`);
    return `mailto:${record.email}?subject=${subject}&body=${body}`;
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

// Membentuk URL halaman detail profil & jawaban kuesioner alumni sesuai peran admin yang sedang login.
const detailUrl = (record) => {
    const detailBaseUrl = analyticsBaseUrl.value === '/fakultas'
        ? '/fakultas/analitik'
        : ['/prodi', '/biro3'].includes(analyticsBaseUrl.value)
            ? `${analyticsBaseUrl.value}/analitik`
        : analyticsBaseUrl.value;

    return `${detailBaseUrl}/alumni/${record.biodata_id || record.user_id}`;
};

// Mengunduh file Excel response rate dari rute `/{role}/analitik/export-response-rate` sesuai status ('all'/'sudah'/'belum') dan filter aktif.
const downloadFilteredExcel = () => {
    const params = new URLSearchParams({
        tahun: selectedYear.value, // Filter tahun lulusan aktif.
        status: statusFilter.value === 'sudah' ? 'sudah' : (statusFilter.value === 'belum' ? 'belum' : 'all'), // Tab status kuesioner.
    });
    if (selectedProdiId.value) params.set('kode_prodi', selectedProdiId.value); // Opsional: filter kode prodi.
    window.location.href = `${analyticsBaseUrl.value}/analitik/export-response-rate?${params.toString()}`; // Picu unduhan file Excel.
};

// Mengunduh file Excel lengkap seluruh status dari rute `/{role}/analitik/export-response-rate` (Ringkasan, Sudah Mengisi, Belum Mengisi).
const downloadFullWorkbook = () => {
    const params = new URLSearchParams({
        tahun: selectedYear.value, // Filter tahun lulusan aktif.
        status: 'all',             // Sertakan semua status (sudah & belum mengisi).
    });
    if (selectedProdiId.value) params.set('kode_prodi', selectedProdiId.value); // Opsional: filter kode prodi.
    window.location.href = `${analyticsBaseUrl.value}/analitik/export-response-rate?${params.toString()}`; // Picu unduhan workbook Excel.
};

// Mengalihkan tampilan ke tab 'Data Alumni' dan otomatis mengisi kotak pencarian jika ada label filter.
const showDataPanel = (filterInfo = null) => {
    activePanel.value = 'data'; // Pindah ke tab Data Alumni.
    drawerOpen.value = false;   // Tutup drawer samping jika sedang terbuka.
    if (filterInfo) {
        if (typeof filterInfo === 'string') {
            tableSearch.value = filterInfo; // Isi pencarian dari string langsung.
        } else if (filterInfo?.label) {
            tableSearch.value = filterInfo.label; // Isi pencarian dari label item yang diklik.
        }
    }
};

// Membuka akordeon metodologi perhitungan di bawah halaman lalu menggulir layar ke sana dengan halus.
const showMethodology = async () => {
    methodologyOpen.value = true; // Buka elemen <details> metodologi.
    await nextTick(); // Tunggu DOM ter-render terbuka sebelum scroll.
    document.getElementById('analytics-methodology')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
};

// Mengurutkan kolom tabel data responden (klik ulang kolom yang sama membalik arah asc <-> desc).
const sortTable = (columnIndex) => {
    if (sortColumn.value === columnIndex) sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
    else {
        sortColumn.value = columnIndex; // Ganti kolom pengurutan ke kolom yang baru diklik.
        sortDirection.value = 'asc';    // Mulai dari urut naik (A-Z / 0-9).
    }
    currentPage.value = 1; // Kembalikan ke halaman 1 setelah urutan berubah.
};

// Mereset filter prodi, angkatan, dan tahun UMP ke nilai awal tanpa mengganti indikator yang sedang dibuka.
const resetGlobalFilters = () => {
    selectedProdiId.value = ''; // Kosongkan prodi agar kembali mencakup seluruh universitas.
    selectedAngkatan.value = 'ALL'; // Kembalikan filter angkatan ke semua angkatan.
    selectedUmpYear.value = String(currentAnalytics.value?.filters?.available_ump_years?.[0] || selectedYear.value); // Pilih tahun UMP terbaru.
    scheduleLoad(); // Muat ulang data dari backend.
};

// Kembalikan tabel ke halaman 1 setiap kali kata kunci pencarian, jumlah baris per halaman, atau filter status berubah.
watch([tableSearch, rowsPerPage, statusFilter], () => { currentPage.value = 1; });
// Jaga agar nomor halaman aktif tidak pernah melebihi jumlah total halaman setelah data tersaring.
watch(pageCount, () => { if (currentPage.value > pageCount.value) currentPage.value = pageCount.value; });
</script>

<template>
    <Head title="Grafik Universitas - Tracer Study" />

    <div class="min-h-screen bg-[#F5F7F8] text-slate-900 lg:flex min-w-[1280px]">
        <Sidebar :user="user" active-menu="analytics" />

        <main class="min-w-0 flex-1 lg:pl-72">
            <!-- Header ringkas menjaga fokus pada konteks universitas dan filter utama. -->
            <header class="border-b border-emerald-900/40 bg-[#0D542B] px-5 py-7 text-white sm:px-8">
                <div class="w-full">
                    <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-emerald-100">
                        <Link :href="`${analyticsBaseUrl.value}/dashboard`" class="font-semibold hover:text-white">Dashboard</Link>
                        <span class="text-emerald-300/70">/</span>
                        <span class="rounded bg-white/10 px-2 py-0.5 font-bold text-white">Grafik Universitas</span>
                    </div>
                    <div class="mt-5 flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
                        <div>
                            <h1 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Grafik Universitas</h1>
                            <p class="mt-2 max-w-2xl text-sm leading-6 text-emerald-100/90">Eksplorasi indikator tracer study dengan denominator, metodologi, dan data pembentuk yang dapat ditelusuri.</p>
                        </div>
                        <p class="text-xs text-emerald-100/90">Sumber aktif: Kuesioner Universitas dan Profil Alumni</p>
                    </div>
                </div>
            </header>

            <div class="mt-5 space-y-5 px-5 pb-8 sm:px-8 w-full">
                <!-- Global filter bar: memilih indikator dan menyaring data secara asinkron tanpa reload halaman penuh. -->
                <section class="bg-white p-5 shadow-lg shadow-slate-900/5">
                    <div class="grid gap-4 xl:grid-cols-[minmax(18rem,2fr)_9rem_10.5rem_minmax(12rem,1fr)_auto] xl:items-end">
                        <!-- Dropdown 1: Pemilih Indikator Analisis Utama (kustom agar indikator aktif ditandai highlight abu-abu) -->
                        <div ref="chartDropdownRef" class="relative block min-w-0">
                            <span class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                                Indikator analisis
                            </span>
                            <button
                                id="select-chart-key"
                                type="button"
                                :title="`${String(activeChartOption.number).padStart(2, '0')} · ${activeChartOption.label}`"
                                class="mt-2 flex w-full items-center justify-between gap-2 rounded bg-slate-100 px-3 py-3 text-left text-sm font-bold text-slate-900 outline-none transition-colors hover:bg-slate-200/70 focus:bg-white focus:ring-2 focus:ring-[#0D542B] cursor-pointer"
                                :aria-expanded="chartDropdownOpen"
                                @click="chartDropdownOpen = !chartDropdownOpen"
                            >
                                <span class="truncate">{{ String(activeChartOption.number).padStart(2, '0') }} &middot; {{ activeChartOption.label }}</span>
                                <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform" :class="{ 'rotate-180': chartDropdownOpen }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <!-- Panel Daftar Indikator: item aktif ditandai highlight abu-abu + garis kiri hijau UKDW -->
                            <div
                                v-if="chartDropdownOpen"
                                class="absolute left-0 z-50 mt-1.5 max-h-80 min-w-full w-max max-w-[calc(100vw-2.5rem)] sm:max-w-[36rem] overflow-y-auto rounded-lg border border-slate-200 bg-white py-1.5 shadow-xl"
                            >
                                <div class="px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-500 border-b border-slate-100">
                                    {{ mandatoryOptions.length }} indikator evaluasi wajib
                                </div>
                                <button
                                    v-for="option in mandatoryOptions"
                                    :key="option.key"
                                    type="button"
                                    class="flex w-full items-center px-3 py-2 text-left text-sm transition-colors cursor-pointer"
                                    :class="option.key === selectedChartKey
                                        ? 'bg-slate-200/80 font-extrabold text-slate-900 border-l-4 border-[#0D542B]'
                                        : 'text-slate-700 hover:bg-slate-100 font-medium'"
                                    @click="selectChartOption(option.key)"
                                >
                                    <span class="whitespace-normal leading-snug">{{ String(option.number).padStart(2, '0') }} &middot; {{ option.label }}</span>
                                </button>
                            </div>
                        </div>
                        <!-- Dropdown 2: Filter Tahun Lulusan (memicu scheduleLoad) -->
                        <label class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                            Tahun lulusan
                            <select id="select-year" name="year" v-model="selectedYear" class="mt-2 block w-full rounded bg-slate-100 px-3 py-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]" @change="scheduleLoad()">
                                <option v-for="year in currentAnalytics.filters?.available_years || []" :key="year" :value="String(year)">{{ year === 'ALL' ? 'Semua Tahun' : year }}</option>
                            </select>
                        </label>
                        <!-- Dropdown 3: Filter Angkatan Masuk (memicu scheduleLoad) -->
                        <label class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                            Angkatan masuk
                            <select id="select-angkatan" name="angkatan" v-model="selectedAngkatan" class="mt-2 block w-full rounded bg-slate-100 px-3 py-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]" @change="scheduleLoad()">
                                <option v-for="angkatan in currentAnalytics.filters?.available_angkatan || ['ALL']" :key="angkatan" :value="String(angkatan)">{{ angkatan === 'ALL' ? 'Semua Angkatan' : `Angkatan ${angkatan}` }}</option>
                            </select>
                        </label>
                        <!-- Dropdown 4: Filter Program Studi (kosong = seluruh universitas) -->
                        <label class="block min-w-0 text-xs font-bold uppercase tracking-wide text-slate-500">
                            Program studi
                            <select id="select-prodi" name="kode_prodi" v-model="selectedProdiId" class="mt-2 block w-full rounded bg-slate-100 px-3 py-3 text-sm font-bold normal-case text-slate-900 outline-none focus:bg-white focus:ring-2 focus:ring-[#0D542B]" @change="scheduleLoad()">
                                <option value="">Semua program studi</option>
                                <option v-for="prodi in currentAnalytics.filters?.prodis || []" :key="prodi.id" :value="String(prodi.id)">{{ prodi.nama }}</option>
                            </select>
                        </label>
                        <!-- Tombol Reset Filter: mengembalikan prodi dan angkatan ke seluruh universitas -->
                        <button type="button" class="whitespace-nowrap rounded bg-slate-100 px-4 py-3 text-sm font-bold text-slate-700 hover:bg-slate-200 cursor-pointer transition-colors" @click="resetGlobalFilters">Reset filter</button>
                    </div>
                    <!-- Indikator status loading request JSON atau pesan error jaringan -->
                    <div v-if="analyticsRequest.processing || loadError" class="mt-4 border-t border-slate-100 pt-3 text-sm">
                        <p v-if="analyticsRequest.processing" class="font-semibold text-[#0D542B]">Memperbarui indikator tanpa memuat ulang halaman.</p>
                        <p v-if="loadError" class="font-semibold text-[#B42318]">{{ loadError }}</p>
                    </div>
                </section>

                <!-- Identitas indikator dan kartu ringkasan KPI informatif tanpa aksi klik. -->
                <section class="bg-white p-5 sm:p-6 rounded-xl border border-slate-200">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div class="min-w-0">
                            <h2 class="text-xl font-extrabold text-slate-900 sm:text-2xl">{{ chart.title }}</h2>
                            <p class="mt-1 max-w-3xl text-xs sm:text-sm text-slate-500 leading-relaxed">{{ chart.subtitle }}</p>
                        </div>
                    </div>

                    <!-- Grid 4 Kartu KPI Ringkas (nilai utama, warna teks hijau #0D542B untuk 'sudah', dan keterangan) -->
                    <div
                        v-if="hasChartData"
                        class="mt-5 grid gap-3.5 w-full grid-cols-2 lg:grid-cols-4"
                    >
                        <!-- Render setiap kartu KPI dari computed kpiCards -->
                        <div
                            v-for="card in kpiCards"
                            :key="card.label"
                            class="relative bg-white rounded-xl p-4.5 border transition-colors duration-200 flex flex-col justify-between"
                            :class="isKpiCardActive(card)
                                ? 'border-[#0D542B] ring-2 ring-[#0D542B]/20 bg-emerald-50/15'
                                : 'border-slate-200'"
                        >
                            <div>
                                <!-- Judul kecil KPI di atas angka -->
                                <div class="flex items-center justify-between gap-1.5">
                                    <dt class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                        {{ card.label }}
                                    </dt>
                                </div>
                                <!-- Angka/nilai utama KPI (ukuran font mengecil otomatis jika teks panjang) -->
                                <dd
                                    class="mt-1.5 font-extrabold tracking-tight"
                                    :class="[
                                        card.key === 'sudah' ? 'text-[#0D542B]' : (card.key === 'belum' ? 'text-slate-800' : 'text-slate-900'),
                                        String(card.value || '').length > 18 ? 'text-sm sm:text-base leading-snug break-words whitespace-normal' : (String(card.value || '').length > 10 ? 'text-xl sm:text-2xl leading-tight break-words whitespace-normal' : 'text-2xl sm:text-3xl')
                                    ]"
                                    :title="card.value"
                                >
                                    {{ card.value }}
                                </dd>
                            </div>
                            <!-- Catatan kecil di bagian bawah kartu KPI -->
                            <div class="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                                <p class="text-slate-500 leading-relaxed line-clamp-2" :title="card.note">{{ card.note }}</p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Empty state: tampil jika data belum tersedia atau semua filter menghasilkan 0 respon valid -->
                <section v-if="!hasChartData" class="bg-white p-8 text-center rounded-xl border border-slate-200">
                    <p class="text-xs font-bold uppercase tracking-wide text-[#0D542B]">Status data indikator</p>
                    <h2 class="mt-2 text-xl font-extrabold">Data belum dapat divisualisasikan</h2>
                    <p class="mx-auto mt-2 max-w-2xl text-sm leading-6 text-slate-600">{{ dataAvailability.message }}</p>
                    <!-- Ringkasan jumlah populasi vs jawaban valid saat kosong -->
                    <div class="mx-auto mt-5 grid max-w-lg grid-cols-2 gap-3">
                        <div class="bg-slate-50 p-4 rounded-lg border border-slate-200"><p class="text-xs font-bold text-slate-500">Populasi terpilih</p><p class="mt-1 text-2xl font-extrabold text-[#0D542B]">{{ formatNumber(dataAvailability.population_count, 0) }}</p></div>
                        <div class="bg-slate-50 p-4 rounded-lg border border-slate-200"><p class="text-xs font-bold text-slate-500">Jawaban valid</p><p class="mt-1 text-2xl font-extrabold text-[#0D542B]">{{ formatNumber(dataAvailability.record_count, 0) }}</p></div>
                    </div>
                    <!-- Tombol reset filter saat data kosong -->
                    <button type="button" class="mt-5 rounded bg-slate-100 px-4 py-2.5 text-sm font-bold text-slate-800 hover:bg-slate-200 cursor-pointer transition-colors" @click="resetGlobalFilters">Reset filter</button>
                </section>

                <template v-else>
                    <!-- Navigasi 2 Tab Utama Halaman: 'Grafik Analitik' (activePanel='charts') dan 'Data Alumni' (activePanel='data') -->
                    <nav class="flex gap-1 bg-white p-1.5 rounded-xl border border-slate-200" role="tablist" aria-label="Tampilan analitik">
                        <button v-for="panel in [{ key: 'charts', label: 'Grafik Analitik' }, { key: 'data', label: 'Data Alumni' }]" :key="panel.key" type="button" role="tab" :aria-selected="activePanel === panel.key" class="flex-1 rounded-lg px-4 py-2.5 text-sm font-bold transition-all cursor-pointer" :class="activePanel === panel.key ? 'bg-[#0D542B] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'" @click="activePanel = panel.key">{{ panel.label }}</button>
                    </nav>

                    <!-- Panel 1: Tampilan Grafik ECharts Utama (diarahkan melalui AnalyticsChartsPanel) -->
                    <section v-if="activePanel === 'charts'">
                        <!-- Skeleton loading animasi pulse selama request JSON ke backend berlangsung -->
                        <div
                            v-if="analyticsRequest.processing"
                            class="rounded-xl border border-slate-200 bg-white p-6"
                            aria-live="polite"
                            aria-busy="true"
                        >
                            <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-4">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wide text-[#0D542B]">Memuat indikator</p>
                                    <p class="mt-1 text-sm text-slate-500">Data grafik sedang diperbarui sesuai filter pilihan.</p>
                                </div>
                                <span class="h-2.5 w-24 animate-pulse rounded-full bg-slate-200" aria-hidden="true"></span>
                            </div>
                            <div class="mt-6 space-y-4" aria-hidden="true">
                                <div v-for="width in ['w-11/12', 'w-8/12', 'w-10/12', 'w-7/12', 'w-9/12']" :key="width" class="h-8 animate-pulse rounded bg-slate-100" :class="width"></div>
                            </div>
                        </div>

                        <!-- Komponen Hub Grafik: merender file kategori 01..21 sesuai prop :selected-chart -->
                        <AnalyticsChartsPanel
                            v-else
                            :chart="chart"
                            :user="user"
                            :selected-chart="selectedChart"
                            :selected-year="selectedYear"
                            :selected-label="selectedItem?.label || ''"
                            :available-ump-years="currentAnalytics.filters?.available_ump_years || []"
                            :selected-ump-year="selectedUmpYear"
                            :loading="false"
                            @select-category="selectSeriesItem"
                            @select-province="selectProvince"
                            @change-ump-year="selectedUmpYear = String($event); scheduleLoad()"
                            @show-data="activePanel = 'data'"
                            @show-methodology="showMethodology"
                        />
                    </section>

                    <!-- Panel 2: Tampilan Data Alumni (tabel detail responden + pencarian + sorting + paginasi + ekspor Excel) -->
                    <section v-else class="bg-white p-5 sm:p-6 rounded-xl border border-slate-200">
                        <!-- Header bagian tabel data & tombol Download Excel -->
                        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-[#0D542B]">Detail Data Responden</p>
                                <h2 class="mt-1 text-xl font-extrabold text-slate-900">{{ formatNumber(tableRows.length, 0) }} baris data sesuai filter</h2>
                                <p class="mt-1 text-xs text-slate-500">Data kuesioner individual terhubung langsung dengan profil master alumni.</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <!-- Tombol Download Excel khusus saat indikator response_rate aktif -->
                                <button
                                    v-if="chart.type === 'response_rate'"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#0D542B] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#0A4322] transition-colors cursor-pointer"
                                    @click="downloadFilteredExcel"
                                    title="Unduh seluruh data responden alumni sesuai filter aktif dalam format Excel"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    <span>Download Excel ({{ formatNumber(tableRows.length, 0) }})</span>
                                </button>
                            </div>
                        </div>

                        <!-- Tab status kuesioner khusus indikator response rate -->
                        <div v-if="chart.type === 'response_rate'" class="mt-5 flex border-b border-slate-200 text-sm">
                            <button
                                type="button"
                                class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2"
                                :class="statusFilter === 'all' ? 'border-[#0D542B] text-[#0D542B]' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                @click="statusFilter = 'all'; currentPage = 1"
                            >
                                Semua ({{ formatNumber(countSemua, 0) }})
                            </button>
                            <button
                                type="button"
                                class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2"
                                :class="statusFilter === 'sudah' ? 'border-[#0D542B] text-[#0D542B]' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                @click="statusFilter = 'sudah'; currentPage = 1"
                            >
                                Sudah Mengisi ({{ formatNumber(countSudah, 0) }})
                            </button>
                            <button
                                type="button"
                                class="px-4 py-2.5 text-xs font-bold transition-colors border-b-2"
                                :class="statusFilter === 'belum' ? 'border-[#0D542B] text-[#0D542B]' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                @click="statusFilter = 'belum'; currentPage = 1"
                            >
                                Belum Mengisi ({{ formatNumber(countBelum, 0) }})
                            </button>
                        </div>

                        <!-- Bar pencarian dan filter aktif -->
                        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex-1 max-w-md">
                                <label class="sr-only">Cari alumni</label>
                                <div class="relative">
                                    <input
                                        id="table-search-input"
                                        name="table_search"
                                        v-model="tableSearch"
                                        type="search"
                                        class="block w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2 text-xs text-slate-900 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-1 focus:ring-[#0D542B]"
                                        placeholder="Cari nama, NIM, atau program studi..."
                                    />
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label for="table-rows-per-page" class="text-xs text-slate-500 flex items-center gap-2">
                                    <span>Per halaman:</span>
                                    <select id="table-rows-per-page" name="rows_per_page" v-model="rowsPerPage" class="rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold outline-none focus:border-[#0D542B]">
                                        <option :value="10">10</option>
                                        <option :value="20">20</option>
                                        <option :value="50">50</option>
                                        <option :value="100">100</option>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <!-- Banner filter aktif dari interaksi grafik -->
                        <div v-if="selectedItem || selectedProvince" class="mt-3 flex items-center justify-between rounded-lg bg-emerald-50 px-3.5 py-2 text-xs text-emerald-900 border border-emerald-200">
                            <span>Filter grafik aktif: <strong>{{ selectedProvince?.province_name || selectedItem?.label }}</strong></span>
                            <button type="button" class="font-bold underline hover:text-emerald-700" @click="selectedItem = null; selectedProvince = null">Hapus filter grafik</button>
                        </div>

                        <!-- Tabel data detail -->
                        <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                            <!-- Tabel Terstruktur Khusus Response Rate -->
                            <table v-if="chart.type === 'response_rate'" class="min-w-full text-left text-xs divide-y divide-slate-200">
                                <thead>
                                    <tr class="bg-slate-100 text-slate-700 font-semibold">
                                        <th class="px-3 py-3 text-center w-12">No</th>
                                        <th class="px-3 py-3 cursor-pointer hover:bg-slate-200" @click="sortTable(0)">
                                            NIM <span v-if="sortColumn === 0">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="px-3 py-3 cursor-pointer hover:bg-slate-200" @click="sortTable(1)">
                                            Nama Mahasiswa / Alumni <span v-if="sortColumn === 1">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="px-3 py-3 cursor-pointer hover:bg-slate-200" @click="sortTable(2)">
                                            Program Studi <span v-if="sortColumn === 2">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="px-3 py-3 text-center cursor-pointer hover:bg-slate-200" @click="sortTable(3)">
                                            Tahun Lulus <span v-if="sortColumn === 3">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="px-3 py-3 text-center cursor-pointer hover:bg-slate-200" @click="sortTable(4)">
                                            Status Kuesioner <span v-if="sortColumn === 4">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="px-3 py-3 text-center cursor-pointer hover:bg-slate-200" @click="sortTable(5)">
                                            Waktu Respons <span v-if="sortColumn === 5">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                        <th class="min-w-[240px] px-3 py-3">Perusahaan &amp; Lokasi</th>
                                        <th class="min-w-[220px] px-3 py-3">Pekerjaan &amp; Posisi</th>
                                        <th class="min-w-[220px] px-3 py-3">Skills</th>
                                        <th class="px-3 py-3 text-center w-28">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <tr
                                        v-for="(row, index) in paginatedRows"
                                        :key="row.record.biodata_id ? `alumni-${row.record.biodata_id}` : index"
                                        class="hover:bg-slate-50 transition-colors"
                                    >
                                        <td class="px-3 py-2.5 text-center text-slate-400 font-mono">
                                            {{ (currentPage - 1) * rowsPerPage + index + 1 }}
                                        </td>
                                        <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap">
                                            {{ row.record.nim }}
                                        </td>
                                        <td class="px-3 py-2.5 font-semibold text-slate-800 whitespace-nowrap">
                                            {{ row.record.nama }}
                                        </td>
                                        <td class="px-3 py-2.5 text-slate-600 whitespace-nowrap">
                                            {{ row.record.nama_prodi }}
                                        </td>
                                        <td class="px-3 py-2.5 text-center text-slate-600 whitespace-nowrap">
                                            {{ row.record.tahun_lulus }}
                                        </td>
                                        <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                            <span
                                                v-if="row.record.answered || row.record.status === 'Sudah Mengisi'"
                                                class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200"
                                            >
                                                Sudah Mengisi
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                                            >
                                                Belum Mengisi
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 text-center text-slate-500 whitespace-nowrap font-mono text-[11px]">
                                            {{ row.record.last_response_at || '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 align-top text-slate-700">
                                            <div class="space-y-1 leading-relaxed">
                                                <p><span class="font-semibold text-slate-500">Perusahaan:</span> {{ row.record.nama_perusahaan || '-' }}</p>
                                                <p><span class="font-semibold text-slate-500">Head office:</span> {{ row.record.head_office_lokasi || '-' }}</p>
                                                <p><span class="font-semibold text-slate-500">Lokasi saat ini:</span> {{ row.record.domisili_saat_ini || '-' }}</p>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2.5 align-top text-slate-700">
                                            <div class="space-y-1 leading-relaxed">
                                                <p><span class="font-semibold text-slate-500">Bidang:</span> {{ row.record.bidang_pekerjaan || '-' }}</p>
                                                <p><span class="font-semibold text-slate-500">Unit:</span> {{ row.record.divisi || '-' }}</p>
                                                <p><span class="font-semibold text-slate-500">Posisi:</span> {{ row.record.posisi_jabatan || '-' }}</p>
                                            </div>
                                        </td>
                                        <td class="max-w-xs whitespace-normal px-3 py-2.5 align-top leading-relaxed text-slate-700">
                                            {{ row.record.skills || '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                            <div class="inline-flex items-center justify-center gap-1">
                                                <!-- Detail Profil & Kuesioner -->
                                                <Link
                                                    :href="detailUrl(row.record)"
                                                    class="p-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                                                    title="Lihat Detail Alumni & Kuesioner"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                    </svg>
                                                </Link>

                                                <!-- Profil LinkedIn hanya tersedia dari konteks analitik. -->
                                                <a
                                                    v-if="isValidLinkedInProfileUrl(row.record.linkedin_url)"
                                                    :href="row.record.linkedin_url"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="p-1.5 text-slate-600 hover:text-[#0A66C2] hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                                                    title="Buka profil LinkedIn"
                                                >
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                        <path d="M20.45 20.45h-3.56v-5.58c0-1.33-.03-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.68H9.34V9h3.42v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.32 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM3.54 9h3.56v11.45H3.54V9z" />
                                                    </svg>
                                                </a>

                                                <!-- WhatsApp -->
                                                <a
                                                    v-if="canContactRecord(row.record) && row.record.nomor_telepon"
                                                    :href="formatWhatsAppUrl(row.record)"
                                                    target="_blank"
                                                    class="p-1.5 text-slate-600 hover:text-emerald-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                                                    title="Hubungi via WhatsApp"
                                                >
                                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24">
                                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z" />
                                                    </svg>
                                                </a>
                                                <button
                                                    v-else
                                                    type="button"
                                                    disabled
                                                    class="cursor-not-allowed rounded p-1.5 text-slate-300"
                                                    title="Nomor WhatsApp tidak tersedia"
                                                    aria-label="Nomor WhatsApp tidak tersedia"
                                                >
                                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z" />
                                                    </svg>
                                                </button>

                                                <!-- Email -->
                                                <a
                                                    v-if="canContactRecord(row.record) && row.record.email"
                                                    :href="formatEmailUrl(row.record)"
                                                    class="p-1.5 text-slate-600 hover:text-sky-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                                                    title="Kirim Email Pengingat"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                    </svg>
                                                </a>
                                                <button
                                                    v-else
                                                    type="button"
                                                    disabled
                                                    class="cursor-not-allowed rounded p-1.5 text-slate-300"
                                                    title="Email tidak tersedia"
                                                    aria-label="Email tidak tersedia"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!paginatedRows.length">
                                        <td colspan="11" class="px-3 py-10 text-center text-slate-500">
                                            Tidak ada data alumni yang cocok dengan pencarian dan filter aktif.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <!-- Tabel Generik untuk Indikator Lainnya -->
                            <table v-else class="min-w-full text-left text-xs divide-y divide-slate-200">
                                <thead>
                                    <tr class="bg-slate-100 text-slate-700 font-semibold">
                                        <th
                                            v-for="(column, index) in tableColumns"
                                            :key="column"
                                            class="whitespace-nowrap px-3 py-3"
                                            :class="{
                                                'text-center': chart.type === 'learning_methods' && index >= 3,
                                            }"
                                        >
                                            <button type="button" class="font-bold text-slate-700 hover:text-slate-900" @click="sortTable(index)">
                                                {{ column }} <span v-if="sortColumn === index">{{ sortDirection === 'asc' ? '↑' : '↓' }}</span>
                                            </button>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <tr v-for="(row, index) in paginatedRows" :key="row.record.biodata_id ? `${row.record.biodata_id}-${index}` : index" class="hover:bg-slate-50 transition-colors">
                                        <td
                                            v-for="(cell, cellIndex) in row.cells"
                                            :key="cellIndex"
                                            class="whitespace-nowrap px-3 py-2.5 text-slate-600"
                                            :class="{
                                                'font-semibold text-slate-900': cellIndex === 0,
                                                'text-center font-mono': chart.type === 'learning_methods' && cellIndex >= 3,
                                                'font-bold text-[#0D542B] bg-emerald-50/50': chart.type === 'learning_methods' && cellIndex === row.cells.length - 1,
                                            }"
                                        >
                                            {{ cell }}
                                        </td>
                                    </tr>
                                    <tr v-if="!paginatedRows.length">
                                        <td :colspan="tableColumns.length" class="px-3 py-10 text-center text-slate-500">
                                            Tidak ada data yang cocok dengan pencarian dan filter aktif.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination tabel indikator mengikuti kontrol bersama. -->
                        <PaginationControls
                            :total="tableRows.length"
                            :current-page="currentPage"
                            :page-size="rowsPerPage"
                            summary-label="baris"
                            @update:current-page="currentPage = $event"
                        />
                    </section>
                </template>

                <!-- Akordeon Sumber dan Metodologi Perhitungan Lengkap (rumus matematika, view SQL, dan tabel database) -->
                <details id="analytics-methodology" :open="methodologyOpen" class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs" @toggle="methodologyOpen = $event.target.open">
                    <!-- Kepala akordeon yang bisa diklik untuk buka/tutup rincian rumus -->
                    <summary class="cursor-pointer select-none flex items-center justify-between gap-3">
                        <div>
                            <span class="text-xs font-extrabold uppercase tracking-wider text-[#0D542B]">Sumber dan metodologi perhitungan</span>
                            <p class="mt-0.5 text-xs text-slate-500">Rumus matematis, sumber tabel database, view SQL, serta metodologi spesifik untuk setiap grafik pada indikator {{ chart.title }}.</p>
                        </div>
                        <span class="rounded border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            {{ methodologyOpen ? 'Sembunyikan' : 'Tampilkan Rincian' }}
                        </span>
                    </summary>

                    <div class="mt-5 space-y-5 border-t border-slate-100 pt-5">
                        <!-- 1. Ringkasan Rumus Utama, Denominator, Tipe Data & Basis Persentase -->
                        <div class="grid gap-4 lg:grid-cols-12">
                            <div class="lg:col-span-7 rounded-lg border border-emerald-200/80 bg-emerald-50/30 p-4">
                                <dt class="text-xs font-extrabold uppercase tracking-wider text-[#0D542B]">Rumus Perhitungan Utama Indikator</dt>
                                <dd class="mt-2 rounded-md border border-emerald-200/60 bg-white p-3 font-mono text-xs sm:text-sm font-semibold leading-relaxed text-slate-900">
                                    {{ chart.methodology?.formula || '-' }}
                                </dd>
                                <p v-if="chart.methodology?.formula_detail" class="mt-2 text-xs leading-relaxed text-slate-600">
                                    Rincian formula: <span class="font-mono text-slate-800">{{ chart.methodology.formula_detail }}</span>
                                </p>
                                <div class="mt-3 grid gap-3 sm:grid-cols-2 text-xs">
                                    <div>
                                        <span class="font-bold text-slate-700">Denominator (Pembagi):</span>
                                        <p class="mt-0.5 leading-relaxed text-slate-600">{{ chart.methodology?.denominator || '-' }}</p>
                                    </div>
                                    <div>
                                        <span class="font-bold text-slate-700">Basis Persentase / Skala:</span>
                                        <p class="mt-0.5 leading-relaxed text-slate-600">{{ chart.metadata?.percentage_basis || '-' }}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="lg:col-span-5 rounded-lg border border-slate-200 bg-slate-50/70 p-4 flex flex-col justify-between space-y-3 text-xs">
                                <div>
                                    <dt class="font-extrabold uppercase tracking-wider text-slate-700">Tipe Statistik &amp; Missing Data</dt>
                                    <dd class="mt-1.5 leading-relaxed text-slate-600">
                                        <strong class="text-slate-900">{{ chart.metadata?.data_type || '-' }}.</strong>
                                        Terdapat <strong class="text-slate-900">{{ formatNumber(chart.metadata?.missing_count, 0) }} alumni</strong> pada populasi kohort yang belum masuk ke dalam perhitungan indikator ini.
                                    </dd>
                                </div>
                                <div class="border-t border-slate-200/80 pt-2.5">
                                    <dt class="font-bold text-slate-700">Ringkasan Sumber Data:</dt>
                                    <dd class="mt-1 break-words font-mono text-[11px] leading-relaxed text-slate-600">
                                        {{ chart.methodology?.source || '-' }}
                                    </dd>
                                </div>
                                <div class="border-t border-slate-200/80 pt-2 text-[11px] text-slate-500">
                                    Waktu kompilasi data: <span class="font-semibold text-slate-700">{{ chart.metadata?.generated_at ? new Date(chart.metadata.generated_at).toLocaleString('id-ID') : '-' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Rumus Perhitungan Spesifik per Grafik / Tab Visualisasi -->
                        <div v-if="chart.methodology?.charts?.length" class="space-y-2.5">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">
                                Rumus &amp; Sumber Spesifik per Grafik Visualisasi ({{ chart.methodology.charts.length }} Grafik)
                            </h4>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div
                                    v-for="subChart in chart.methodology.charts"
                                    :key="subChart.key"
                                    class="rounded-lg border border-slate-200 bg-slate-50/50 p-3.5 flex flex-col justify-between gap-2"
                                >
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-extrabold text-slate-900">{{ subChart.title }}</span>
                                            <span class="rounded bg-emerald-50 border border-emerald-200 px-2 py-0.5 font-mono text-[10px] font-bold text-[#0D542B]">
                                                {{ subChart.key }}
                                            </span>
                                        </div>
                                        <div class="mt-2 rounded border border-slate-200 bg-white px-2.5 py-2 font-mono text-xs leading-relaxed text-slate-800">
                                            {{ subChart.formula }}
                                        </div>
                                    </div>
                                    <div class="text-[11px] text-slate-500">
                                        <span class="font-bold text-slate-700">Sumber Tabel / View:</span>
                                        <span class="ml-1 font-mono text-slate-600">{{ subChart.source }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Rincian Tabel Database, Kolom Pembentuk & SQL Views -->
                        <div v-if="chart.methodology?.tables?.length || chart.methodology?.views?.length" class="space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">
                                    Daftar Tabel Database &amp; Kolom Pembentuk Indikator
                                </h4>
                                <div v-if="chart.methodology?.views?.length" class="flex flex-wrap items-center gap-1.5 text-xs">
                                    <span class="font-bold text-slate-600">SQL Views Aktif:</span>
                                    <span
                                        v-for="viewName in chart.methodology.views"
                                        :key="viewName"
                                        class="rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-mono text-[11px] font-bold text-[#0D542B]"
                                    >
                                        {{ viewName }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="chart.methodology?.tables?.length" class="overflow-x-auto rounded-lg border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                                    <thead class="bg-slate-50 font-bold text-slate-700">
                                        <tr>
                                            <th class="px-3.5 py-2.5 w-56">Nama Tabel Database</th>
                                            <th class="px-3.5 py-2.5 w-72">Kolom yang Digunakan</th>
                                            <th class="px-3.5 py-2.5">Peran dalam Perhitungan Indikator</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        <tr v-for="tbl in chart.methodology.tables" :key="tbl.table" class="hover:bg-slate-50/70">
                                            <td class="px-3.5 py-2 font-mono font-bold text-[#0D542B] whitespace-nowrap">{{ tbl.table }}</td>
                                            <td class="px-3.5 py-2 font-mono text-slate-700">{{ tbl.columns }}</td>
                                            <td class="px-3.5 py-2 text-slate-600">{{ tbl.role }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </details>
            </div>
        </main>

        <!-- Drawer samping drill-down (opsional): tampil di sisi kanan saat drawerOpen=true tanpa menutup grafik di belakang -->
        <div v-if="drawerOpen" class="fixed inset-0 z-50 flex justify-end bg-slate-950/30" @click.self="drawerOpen = false">
            <aside class="h-full w-full max-w-xl overflow-y-auto bg-white p-5 shadow-2xl sm:p-7" aria-label="Detail selection grafik">
                <!-- Header drawer: menampilkan breadcrumb pilihan & tombol Tutup -->
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-5">
                    <div>
                        <p class="text-xs font-bold text-slate-500">Semua data / {{ selectedProvince?.province_name || selectedItem?.label }}</p>
                        <h2 class="mt-2 text-2xl font-extrabold text-slate-950">Detail pilihan</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ formatNumber(selectedRecords.length, 0) }} record membentuk selection ini.</p>
                    </div>
                    <button type="button" class="rounded bg-slate-100 px-3 py-2 text-sm font-bold text-slate-700" @click="drawerOpen = false">Tutup</button>
                </div>
                <!-- Daftar 8 program studi terbanyak pada selection aktif -->
                <section class="mt-6">
                    <h3 class="text-sm font-extrabold uppercase tracking-wide text-[#0D542B]">Sebaran program studi</h3>
                    <div class="mt-3 space-y-2">
                        <div v-for="item in selectionBreakdown.slice(0, 8)" :key="item.label" class="flex items-center justify-between gap-3 bg-slate-50 px-3 py-2.5 text-sm"><span class="font-semibold text-slate-700">{{ item.label }}</span><span class="font-extrabold text-[#0D542B]">{{ formatNumber(item.count, 0) }}</span></div>
                    </div>
                </section>
                <!-- Cuplikan 8 contoh alumni pembentuk selection aktif -->
                <section class="mt-7">
                    <h3 class="text-sm font-extrabold uppercase tracking-wide text-[#0D542B]">Contoh data pembentuk</h3>
                    <div class="mt-3 divide-y divide-slate-100">
                        <div v-for="record in selectedRecords.slice(0, 8)" :key="`${record.biodata_id}-${record.kode_pertanyaan || record.answer || record.status}`" class="py-3">
                            <p class="font-bold text-slate-900">{{ record.nama }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ record.nim }} · {{ record.nama_prodi }} · {{ recordCategory(record) || record.nama_perusahaan || record.province_name }}</p>
                        </div>
                        <p v-if="!selectedRecords.length" class="py-8 text-center text-sm text-slate-500">Tidak ada detail individu pada selection ini.</p>
                    </div>
                </section>
                <!-- Tombol pindah ke tab Data Alumni untuk melihat seluruh baris yang sudah tersaring -->
                <button type="button" class="mt-7 w-full rounded bg-[#0D542B] px-4 py-3 text-sm font-bold text-white" @click="showDataPanel">Buka seluruh data terfilter</button>
            </aside>
        </div>
    </div>
</template>

<style>
@media print {
    /* Sembunyikan elemen navigasi dan kontrol saat cetak ke PDF */
    header,
    nav,
    aside,
    button,
    .no-print,
    #analytics-filter-section,
    .lg\:pl-72 {
        padding-left: 0 !important;
    }
    aside,
    nav[role="tablist"],
    .no-print {
        display: none !important;
    }
    body, main {
        background-color: #ffffff !important;
        color: #000000 !important;
        font-size: 11pt !important;
    }
    .min-w-\[1280px\] {
        min-width: 100% !important;
    }
    .shadow-lg, .shadow-md, .shadow-sm, .shadow-2xs, .border {
        box-shadow: none !important;
        border-color: #e2e8f0 !important;
    }
    /* Pastikan grafik dan tabel tidak terpotong canggung antar halaman */
    figure, table, section {
        break-inside: avoid;
        page-break-inside: avoid;
    }
}
</style>
