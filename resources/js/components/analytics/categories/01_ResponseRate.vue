<script setup>
/**
 * Komponen Grafik Universitas GU01 (Indikator 01): Response Rate Universitas dan Program Studi.
 *
 * Jenis visualisasi:
 * - Stacked Horizontal Bar Chart partisipasi alumni per program studi (panjang batang = total populasi,
 *   segmen abu-abu = belum mengisi, segmen berwarna = sudah mengisi sesuai status target).
 * - Dilengkapi mode tabulasi Data dan panel Drill-Down Inline responden alumni di bawah grafik.
 *
 * Tab / mode yang tersedia:
 * - Mode utama: `Grafik` (visualisasi ECharts interaktif) dan `Data` (tabel ringkasan capaian per prodi).
 * - Filter inline drill-down: `Semua`, `Sudah Mengisi`, dan `Belum Mengisi` beserta pencarian nama/NIM.
 *
 * Inti perhitungan:
 * - Persentase response rate dihitung dari `(respondents / population) * 100` dan selisih target dari
 *   `response_rate - target` (ambang default 60%, kategori >= target, 30%-<target, dan <30%).
 * - Pengurutan prodi dapat dibalik (tertinggi ke terendah atau sebaliknya) melalui state `sortAsc`.
 */
// Mengimpor helper reaktif Vue (`computed`, `ref`, `watch`) untuk mengelola state lokal dan data turunan grafik.
import { computed, ref, watch } from 'vue';
// Mengimpor komponen `Link` dari Inertia untuk navigasi SPA ke halaman detail profil alumni.
import { Link } from '@inertiajs/vue3';
// Mengimpor komponen pembungkus kanvas ECharts yang menangani resize otomatis, event klik (`@select`), dan ekspor PNG.
import AnalyticsEChart from '../AnalyticsEChart.vue';
// Mengimpor komponen kontrol paginasi untuk tabel rincian responden alumni di bawah grafik.
import PaginationControls from '@/components/PaginationControls.vue';
// Mengimpor helper konfigurasi ECharts, sanitasi HTML, format angka, dan palet warna dari `analyticsChartOptions.js`.
import {
    baseOption, // Opsi dasar ECharts (font, grid default, animasi, tooltip dasar).
    escapeHtml, // Membersihkan karakter HTML agar tooltip aman dari XSS.
    formatNumber, // Memformat angka dengan pemisah ribuan/desimal Indonesia.
    responseRatePalette, // Palet warna baku Response Rate (Hijau UKDW & Abu-abu Slate).
} from '../analyticsChartOptions';
// Mengimpor utilitas generator PDF untuk tombol "Laporan PDF".
import { generateAnalyticsPdf } from '@/utils/analyticsPdfExporter';

// Mendefinisikan props yang diterima komponen ini dari panel induk (`AnalyticsChartsPanel.vue` / `GrafikUniv.vue`).
const props = defineProps({
    // Data pengguna yang sedang login dari Inertia shared props (dipakai untuk cek hak akses tombol hubungi WA/Email).
    user: { type: Object, default: null },
    // Payload data grafik Response Rate dari backend (berisi `summary`, `series` per prodi, dan `records` alumni).
    chart: { type: Object, default: () => ({}) },
    // Tahun kelulusan yang sedang dipilih pada filter atas halaman (misal '2024' atau 'ALL').
    selectedYear: { type: String, default: '' },
    // Label prodi yang sedang dipilih dari luar komponen untuk sinkronisasi cross-filter.
    selectedLabel: { type: String, default: '' },
    // Penanda status loading saat data sedang diambil ulang dari backend.
    loading: { type: Boolean, default: false },
});

// Menentukan apakah aksi kontak (WhatsApp/Email) boleh muncul untuk alumni ini berdasarkan role admin yang login.
const canContactRecord = (record) => {
    const role = props.user?.role; // Mengambil role user aktif ('superadmin', 'admin_fakultas', 'admin_prodi', dll).

    // Superadmin dan Admin Fakultas boleh menghubungi alumni dari prodi mana saja.
    if (role === 'superadmin' || role === 'admin_fakultas') {
        return true;
    }

    // Admin Prodi hanya boleh menghubungi alumni yang berasal dari program studinya sendiri (`kode_prodi` harus cocok).
    return role === 'admin_prodi'
        && String(props.user?.kode_prodi || '') === String(record?.kode_prodi || '');
};

// Mendefinisikan event yang dikirim komponen ini ke induk saat batang grafik diklik (`select`), direset (`reset`), atau tampil data (`show-data`).
const emit = defineEmits(['select', 'reset', 'show-data']);

// State untuk menyimpan nama program studi yang sedang diklik pada grafik (kosong = tampilkan seluruh universitas).
const selectedProdiName = ref('');
// State untuk menyaring status pengisian alumni pada tabel di bawah grafik ('all', 'sudah', atau 'belum').
const selectedStatus = ref('all'); // 'all', 'sudah', atau 'belum'

// State tab grafik aktif (default 'ranking'; juga mendukung 'stacked' untuk mode 100% bertumpuk).
const activeChartTab = ref('ranking');
// Label jenis grafik yang ditampilkan pada kotak alasan pemilihan di bawah grafik.
const activeChartType = 'Batang partisipasi alumni';
// Penjelasan singkat alasan pemilihan visualisasi batang partisipasi untuk pembaca laporan.
const activeChartReason = 'Panjang batang menunjukkan total alumni; segmen abu-abu di sisi kiri menunjukkan alumni yang belum mengisi, sedangkan segmen berwarna menunjukkan alumni yang sudah mengisi.';

// State arah pengurutan capaian prodi pada grafik (`false` = tertinggi ke terendah, `true` = terendah ke tertinggi).
const sortAsc = ref(false);

// State mode tampilan utama kartu: `'chart'` (grafik visual ECharts) atau `'table'` (tabel ringkasan tabulasi prodi).
const activeViewMode = ref('chart');

// Referensi ke instance komponen `AnalyticsEChart` agar bisa memanggil metode `downloadPng()` dan `getImageDataUrl()`.
const echartRef = ref(null);

// Fungsi handler tombol "Unduh Grafik" untuk mengekspor kanvas ECharts menjadi berkas gambar PNG.
const handleDownloadChart = () => {
    if (activeViewMode.value !== 'chart') activeViewMode.value = 'chart'; // Pindah ke mode grafik dulu jika sedang berada di mode tabel.
    // Menunggu 120ms agar kanvas ECharts selesai dirender sebelum diekspor ke PNG.
    setTimeout(() => {
        echartRef.value?.downloadPng('grafik-tingkat-partisipasi-alumni'); // Memanggil metode ekspor PNG bawaan `AnalyticsEChart`.
    }, 120);
};

// Fungsi handler tombol "Laporan PDF" untuk menyusun dan mengunduh laporan lengkap (gambar grafik + narasi + tabel).
const handleDownloadPdf = () => {
    // Mengambil gambar grafik PNG base64 langsung dari kanvas ECharts melalui ref `echartRef`.
    const chartBase64 = echartRef.value?.getImageDataUrl ? echartRef.value.getImageDataUrl() : null;

    // Daftar header kolom tabel ringkasan prodi yang akan dicetak di dalam PDF.
    const headers = ['No', 'Program Studi', 'Populasi (N)', 'Sudah Mengisi', 'Belum Mengisi', 'Response Rate', 'Target', 'Gap Target', 'Status Capaian'];

    // Mengurutkan baris prodi mengikuti arah sorting grafik yang sedang aktif (`sortAsc`).
    const sortedList = [...displaySeries.value].sort((a, b) => sortAsc.value ? a.response_rate - b.response_rate : b.response_rate - a.response_rate);

    // Memetakan setiap objek prodi menjadi array string untuk baris tabel PDF.
    const rows = sortedList.map((item, idx) => [
        idx + 1, // Nomor urut.
        item.nama_prodi || '-', // Nama program studi.
        formatNumber(item.population, 0), // Total populasi alumni prodi.
        formatNumber(item.respondents, 0), // Jumlah alumni yang sudah mengisi.
        formatNumber(item.unanswered, 0), // Jumlah alumni yang belum mengisi.
        `${formatNumber(item.response_rate, 1)}%`, // Persentase response rate.
        `${formatNumber(item.target, 0)}%`, // Target standar prodi.
        `${item.target_gap >= 0 ? '+' : ''}${formatNumber(item.target_gap, 1)}%`, // Selisih terhadap target.
        getParticipationStatus(item).label || '-', // Label status capaian.
    ]);

    // Menggabungkan judul, kalimat utama, dan detail narasi Kilas Indikator menjadi satu paragraf ringkasan PDF.
    const summaryNarrative = [
        naturalSummary.value?.title ? `${naturalSummary.value.title}:` : '',
        naturalSummary.value?.lead || '',
        naturalSummary.value?.detail || '',
    ].filter(Boolean).join(' ');

    // Memanggil generator PDF resmi aplikasi (`analyticsPdfExporter.js`).
    generateAnalyticsPdf({
        title: '01. Response Rate Universitas',
        subtitle: 'Tingkat Partisipasi Pengisian Tracer Study Alumni Antar Program Studi',
        cohortYear: activeYear.value,
        scopeName: selectedProdiName.value ? `Fokus: ${selectedProdiName.value}` : 'Seluruh Program Studi',
        summaryText: summaryNarrative,
        chartImageBase64: chartBase64,
        tableHeaders: headers,
        tableRows: rows,
        fileName: `Laporan_Analisis_Response_Rate_${String(activeYear.value).replace(/[^a-zA-Z0-9_-]/g, '_')}`,
    });
};

// State kata kunci pencarian cepat pada tabel drill-down responden di bawah grafik.
const searchQuery = ref('');
// State nomor halaman aktif pada paginasi tabel responden.
const currentPage = ref(1);
// State jumlah baris data per halaman pada tabel responden (default 10 baris).
const rowsPerPage = ref(10);
// State untuk mengontrol apakah tabel rincian responden perlu dibuka paksa saat batang diklik.
const forceShowTable = ref(true);

// Mengambil array `series` (agregasi per program studi) dari `props.chart`.
const series = computed(() => props.chart?.series || []);
// Mengambil array `records` (daftar individu alumni) dari `props.chart`.
const records = computed(() => props.chart?.records || []);
// Menentukan label tahun kelulusan aktif yang sedang dianalisis ('Semua Tahun' jika 'ALL').
const activeYear = computed(() => props.selectedYear === 'ALL'
    ? 'Semua Tahun'
    : (props.selectedYear || records.value[0]?.tahun_lulus || String(new Date().getFullYear())));

// Mengambil target response rate dinamis dari `props.chart.summary.target` (default 60%).
const currentTarget = computed(() => {
    return Number(props.chart?.summary?.target ?? 60.0);
});

// Seri response rate sudah diagregasi oleh backend; Vue langsung menggunakannya untuk tampilan.
const displaySeries = computed(() => series.value);

// Mencari objek statistik program studi yang sedang dipilih secara aktif (`selectedProdiName`).
const selectedProdiItem = computed(() => {
    if (!selectedProdiName.value) return null;
    return displaySeries.value.find((item) => item.nama_prodi === selectedProdiName.value) || null;
});

// Mereset halaman paginasi tabel ke halaman 1 setiap kali prodi terpilih, status, atau kata kunci pencarian berubah.
watch([selectedProdiName, selectedStatus, searchQuery], () => {
    currentPage.value = 1;
});

// Menyinkronkan state lokal jika `props.selectedLabel` diubah atau direset dari komponen induk (`GrafikUniv`).
watch(() => props.selectedLabel, (newVal) => {
    if (!newVal && selectedProdiName.value) {
        selectedProdiName.value = ''; // Kosongkan prodi terpilih.
        selectedStatus.value = 'all'; // Kembalikan status ke 'Semua'.
        forceShowTable.value = false;
    } else if (newVal && newVal !== selectedProdiName.value) {
        const matched = displaySeries.value.find((item) => item.nama_prodi === newVal);
        if (matched) {
            selectedProdiName.value = matched.nama_prodi; // Fokuskan ke prodi yang cocok.
            forceShowTable.value = true;
        }
    }
});

// -----------------------------------------------------------------------------
// KARTU RINGKASAN ALAMI (Daily Summary Ala Apple iOS Weather)
// Berganti secara cerdas menyesuaikan mode grafik yang aktif:
// 1. Mode 100% Stacked Bar: Fokus pada Komposisi Responden (Sudah vs Belum Mengisi)
// 2. Mode Ranking & Target: Fokus pada Evaluasi Capaian terhadap Ambang Standar Dinamis
// -----------------------------------------------------------------------------
// Menyusun narasi ringkasan otomatis yang menyesuaikan tab aktif dan program studi yang dipilih.
const naturalSummary = computed(() => {
    const sum = props.chart?.summary || {}; // Objek ringkasan universitas dari backend.
    const pop = Number(sum.population || 0); // Total populasi alumni.
    const resp = Number(sum.respondents || 0); // Total responden yang sudah mengisi.
    const unans = Number(sum.unanswered ?? Math.max(pop - resp, 0)); // Total alumni yang belum mengisi.
    const rate = Number(sum.response_rate || 0); // Persentase response rate universitas.
    const unansRate = pop > 0 ? Number(((unans / pop) * 100).toFixed(1)) : 0; // Persentase belum mengisi.
    const year = activeYear.value; // Label tahun kohort aktif.

    // Mengurutkan prodi dari response rate tertinggi ke terendah untuk mencari peringkat pertama & terbawah.
    const list = [...displaySeries.value].sort((a, b) => b.response_rate - a.response_rate);
    const highest = list[0]; // Prodi dengan capaian tertinggi.
    const lowest = list[list.length - 1]; // Prodi dengan capaian terendah.
    const totalProdi = list.length; // Total jumlah program studi.

    // --- ANALISIS MODE 1: 100% STACKED BAR (DISTRIBUSI KOMPOSISI) ---
    if (activeChartTab.value === 'stacked') {
        if (selectedProdiItem.value) {
            const p = selectedProdiItem.value;
            return {
                title: `Kilas Komposisi · ${p.nama_prodi}`,
                statusBadge: `${formatNumber(p.response_rate, 1)}% Responden`,
                badgeClass: 'bg-white text-[#0D542B] border border-[#0D542B]/30',
                lead: `Dari populasi ${formatNumber(p.population, 0)} alumni ${p.nama_prodi} kohort ${year}, tercatat ${formatNumber(p.respondents, 0)} alumni (${formatNumber(p.response_rate, 1)}%) telah mengisi kuesioner dan ${formatNumber(p.unanswered, 0)} alumni (${formatNumber(p.unanswered_rate, 1)}%) belum mengisi.`,
                detail: `Proporsi alumni yang belum mengisi kuesioner pada program studi ini sebesar ${formatNumber(p.unanswered_rate, 1)}%. Gunakan daftar responden di bawah untuk menghubungi alumni yang belum berpartisipasi.`,
            };
        }

        return {
            title: `Kilas Komposisi Partisipasi Kohort ${year} · Distribusi Komposisi`,
            statusBadge: 'Distribusi Komposisi',
            badgeClass: 'bg-white text-slate-700 border border-slate-300',
            lead: `Dari total ${formatNumber(pop, 0)} alumni kohort ${year}, tercatat ${formatNumber(resp, 0)} alumni (${formatNumber(rate, 1)}%) telah berpartisipasi mengisi kuesioner, sementara ${formatNumber(unans, 0)} alumni (${formatNumber(unansRate, 1)}%) masih berstatus belum mengisi.`,
            detail: highest && lowest && highest.nama_prodi !== lowest.nama_prodi
                ? `Komposisi responden tertinggi diraih oleh ${highest.nama_prodi} (${formatNumber(highest.response_rate, 1)}%), sedangkan proporsi belum mengisi terbanyak berada pada ${lowest.nama_prodi} (${formatNumber(lowest.unanswered_rate, 1)}% / ${formatNumber(lowest.unanswered, 0)} alumni). Klik segmen batang untuk menyaring data.`
                : 'Klik segmen batang untuk melihat komposisi detail masing-masing program studi.',
        };
    }

    // Ringkasan mode default: mengikuti program studi yang sedang dipilih atau seluruh universitas.
    if (selectedProdiItem.value) {
        const p = selectedProdiItem.value;
        const rankIndex = list.findIndex((item) => item.nama_prodi === p.nama_prodi) + 1;
        return {
            title: `Kilas Ranking · ${p.nama_prodi}`,
            statusBadge: `${formatNumber(p.response_rate, 1)}% Response Rate`,
            badgeClass: 'bg-white text-[#0D542B] border border-[#0D542B]/30',
            lead: `Program studi ${p.nama_prodi} menempati peringkat ${rankIndex} dari ${totalProdi} program studi dengan response rate ${formatNumber(p.response_rate, 1)}%.`,
            detail: `Sebanyak ${formatNumber(p.respondents, 0)} dari ${formatNumber(p.population, 0)} alumni tercatat sebagai responden valid.`,
        };
    }

    return {
        title: `Kilas Ranking Response Rate · ${year}`,
        statusBadge: `${formatNumber(rate, 1)}% Response Rate`,
        badgeClass: 'bg-white text-[#0D542B] border border-[#0D542B]/30',
        lead: `Response rate universitas tercatat ${formatNumber(rate, 1)}% atau ${formatNumber(resp, 0)} dari ${formatNumber(pop, 0)} alumni.`,
        detail: highest && lowest && highest.nama_prodi !== lowest.nama_prodi
            ? `Capaian tertinggi berada pada ${highest.nama_prodi} (${formatNumber(highest.response_rate, 1)}%; ${formatNumber(highest.respondents, 0)}/${formatNumber(highest.population, 0)} alumni), sementara ${lowest.nama_prodi} berada pada peringkat terbawah (${formatNumber(lowest.response_rate, 1)}%; ${formatNumber(lowest.respondents, 0)}/${formatNumber(lowest.population, 0)} alumni).`
            : 'Klik batang untuk melihat rincian alumni pada program studi yang dipilih.',
    };
});

// -----------------------------------------------------------------------------
// 1. GRAFIK 100% STACKED HORIZONTAL BAR (Sudah vs Belum per Program Studi)
// Palet warna harmonis: Hijau Institusi UKDW (#0D542B) & Neutral Soft Slate (#94A3B8)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts untuk grafik Stacked Bar 100% (persentase Belum Mengisi vs Sudah Mengisi per prodi).
const stackedBarOption = computed(() => {
    // Mengurutkan daftar prodi berdasarkan `response_rate` sesuai tombol `sortAsc`.
    const list = [...displaySeries.value].sort((a, b) => {
        return sortAsc.value ? a.response_rate - b.response_rate : b.response_rate - a.response_rate;
    });
    // Mengambil daftar nama prodi sebagai label sumbu Y.
    const prodiNames = list.map((item) => item.nama_prodi);

    return {
        ...baseOption(), // Mewarisi konfigurasi dasar grafik (font, animasi, tooltip dasar) dari `analyticsChartOptions.js`.
        themePalette: responseRatePalette, // Menyimpan palet warna khusus response rate ke metadata opsi.
        // Mengatur legenda di bagian atas grafik untuk membedakan segmen Belum Mengisi dan Sudah Mengisi.
        legend: {
            data: ['Belum Mengisi', 'Sudah Mengisi'], // Harus sama persis dengan properti `name` pada masing-masing objek di `series`.
            top: 6, // Jarak legenda dari tepi atas kanvas grafik (px).
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 12 }, // Gaya teks legenda; ubah `color` atau `fontSize` di sini.
        },
        // Mengatur margin area plot grafik; `containLabel: true` agar label nama prodi yang panjang tidak terpotong di kiri.
        grid: { left: 16, right: 36, top: 44, bottom: 20, containLabel: true },
        // Mengatur sumbu X (horizontal) berupa nilai persentase 0% sampai 100%.
        xAxis: {
            type: 'value', // Tipe sumbu angka kontinu.
            min: 0, // Batas kiri 0%.
            max: 100, // Batas kanan 100%.
            axisLabel: { formatter: '{value}%', color: '#64748B', fontSize: 11 }, // Label angka % warna slate; ubah `color`/`fontSize` di sini.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus abu-abu sangat muda.
        },
        // Mengatur sumbu Y (vertikal) berupa daftar nama program studi.
        yAxis: {
            type: 'category', // Tipe sumbu kategori teks.
            data: prodiNames, // Daftar nama prodi dari `prodiNames`.
            inverse: true, // Membalik urutan agar prodi peringkat pertama tampil di baris paling atas.
            axisLabel: { color: '#1E293B', fontWeight: 500, width: 170, overflow: 'truncate', fontSize: 12 }, // Label nama prodi dipotong titik-titik jika melebihi 170px.
            axisTick: { show: false }, // Menyembunyikan garis strip kecil pada sumbu Y.
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis vertikal utama sumbu Y.
        },
        // Mengatur tooltip HTML kustom saat kursor diarahkan ke batang prodi.
        tooltip: {
            trigger: 'axis', // Memicu tooltip untuk seluruh sumbu (menampilkan kedua status sekaligus).
            axisPointer: { type: 'shadow' }, // Efek sorotan bayangan di belakang baris prodi yang disentuh.
            formatter: (params) => {
                const prodi = params[0]?.name;
                const item = list.find((s) => s.nama_prodi === prodi);
                if (!item) return '';
                return `
                    <div style="font-family: inherit; font-size: 12px; line-height: 1.5;">
                        <!-- Judul tooltip nama prodi (#0F172A) dengan garis pemisah (#E2E8F0) -->
                        <div style="font-weight: 700; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 6px; color: #0F172A;">${escapeHtml(prodi)}</div>
                        <!-- Baris total populasi kohort alumni (#475569) -->
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #475569;"><span>Populasi Kohort:</span><strong>${formatNumber(item.population, 0)} alumni</strong></div>
                        <!-- Baris jumlah & persentase alumni Belum Mengisi (#64748B) -->
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #64748B; margin-top: 2px;"><span>Belum Mengisi:</span><strong>${formatNumber(item.unanswered, 0)} alumni (${formatNumber(item.unanswered_rate, 1)}%)</strong></div>
                        <!-- Baris jumlah & persentase alumni Sudah Mengisi (Hijau UKDW #0D542B) -->
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #0D542B; margin-top: 2px;"><span>Sudah Mengisi:</span><strong>${formatNumber(item.respondents, 0)} alumni (${formatNumber(item.response_rate, 1)}%)</strong></div>
                    </div>
                `;
            },
        },
        // Mengatur dua seri batang bertumpuk (`stack: 'total'`): Belum Mengisi di kiri, Sudah Mengisi di kanan.
        series: [
            {
                name: 'Belum Mengisi', // Nama seri kiri (harus cocok dengan `legend.data`).
                type: 'bar', // Jenis grafik batang horizontal.
                stack: 'total', // Menggabungkan dua seri dalam satu batang penuh 100%.
                stackOrder: 0, // Urutan 0 = diletakkan di sisi paling kiri batang.
                barMaxWidth: 26, // Ketebalan maksimal batang (px); ubah nilai ini untuk ubah tebal batang.
                itemStyle: {
                    color: responseRatePalette[1], // Warna segmen Belum Mengisi dari palet (`#94A3B8`); ganti nilai ini untuk ubah warna batang.
                    borderRadius: (params) => {
                        const row = list[params.dataIndex];
                        return (row?.response_rate === 0) ? [3, 3, 3, 3] : [3, 0, 0, 3]; // Membulatkan sudut kiri (atau semua sudut jika segmen kanan 0%).
                    },
                    opacity: (params) => {
                        if (!selectedProdiName.value) return 1; // Normal 100% jika tidak ada prodi yang dipilih.
                        if (params.name === selectedProdiName.value) {
                            return selectedStatus.value === 'sudah' ? 0.35 : 1; // Redupkan segmen ini jika user mengklik segmen 'sudah'.
                        }
                        return 0.22; // Redupkan prodi lain yang tidak diklik.
                    },
                },
                label: {
                    show: true, // Tampilkan persentase di dalam segmen batang.
                    position: 'inside', // Posisi teks di dalam segmen.
                    formatter: ({ value }) => (value >= 10 ? `${formatNumber(value, 1)}%` : ''), // Tampilkan hanya jika >= 10% agar tidak berhimpitan.
                    color: '#0F172A', // Warna teks angka persentase di segmen abu-abu; ubah hex di sini.
                    fontWeight: 600,
                    fontSize: 10,
                },
                data: list.map((item) => ({
                    name: item.nama_prodi,
                    value: item.unanswered_rate,
                    kode_prodi: item.kode_prodi,
                    series_status: 'belum', // Metadata status yang dikirim saat segmen diklik.
                })),
            },
            {
                name: 'Sudah Mengisi', // Nama seri kanan (harus cocok dengan `legend.data`).
                type: 'bar',
                stack: 'total',
                stackOrder: 1, // Urutan 1 = diletakkan di sisi kanan segmen Belum Mengisi.
                barMaxWidth: 26, // Ketebalan maksimal batang (px).
                itemStyle: {
                    color: '#0D542B', // Warna segmen Sudah Mengisi: Hijau UKDW; ubah hex di sini untuk mengganti warna.
                    borderRadius: (params) => {
                        const row = list[params.dataIndex];
                        return (row?.unanswered_rate === 0) ? [3, 3, 3, 3] : [0, 3, 3, 0]; // Membulatkan sudut kanan (atau semua sudut jika segmen kiri 0%).
                    },
                    opacity: (params) => {
                        if (!selectedProdiName.value) return 1;
                        if (params.name === selectedProdiName.value) {
                            return selectedStatus.value === 'belum' ? 0.35 : 1; // Redupkan segmen ini jika user mengklik segmen 'belum'.
                        }
                        return 0.22;
                    },
                },
                label: {
                    show: true,
                    position: 'inside',
                    formatter: ({ value }) => (value >= 10 ? `${formatNumber(value, 1)}%` : ''),
                    color: '#FFFFFF', // Warna teks angka persentase di segmen hijau: Putih agar kontras.
                    fontWeight: 600,
                    fontSize: 10,
                },
                data: list.map((item) => ({
                    name: item.nama_prodi,
                    value: item.response_rate,
                    kode_prodi: item.kode_prodi,
                    series_status: 'sudah', // Metadata status yang dikirim saat segmen diklik.
                })),
            },
        ],
    };
});

// -----------------------------------------------------------------------------
// 2. GRAFIK RANKING RESPONSE RATE & CAPAIAN TERHADAP TARGET STANDAR DINAMIS
// Garis target menggunakan slate tegas (#334155), batang di bawah target slate (#64748B)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts grafik ranking response rate (%) disertai garis target vertikal (`markLine`).
const rankingChartOption = computed(() => {
    // Mengurutkan daftar prodi berdasarkan `response_rate` sesuai toggle `sortAsc`.
    const list = [...displaySeries.value].sort((a, b) => {
        return sortAsc.value ? a.response_rate - b.response_rate : b.response_rate - a.response_rate;
    });
    // Mengambil daftar nama prodi sebagai label sumbu Y.
    const prodiNames = list.map((item) => item.nama_prodi);

    return {
        ...baseOption(), // Mewarisi konfigurasi dasar grafik dari `analyticsChartOptions.js`.
        themePalette: responseRatePalette,
        // Margin area plot; `right: 48` memberi ruang agar label persentase di ujung kanan batang tidak terpotong.
        grid: { left: 16, right: 48, top: 24, bottom: 20, containLabel: true },
        // Sumbu X: skala persentase 0% - 100%.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            axisLabel: { formatter: '{value}%', color: '#64748B', fontSize: 11 }, // Label angka %: Slate (#64748B).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus (#E2E8F0).
        },
        // Sumbu Y: daftar nama prodi (terurut dari atas ke bawah).
        yAxis: {
            type: 'category',
            data: prodiNames,
            inverse: true,
            axisLabel: { color: '#1E293B', fontWeight: 500, width: 170, overflow: 'truncate', fontSize: 12 }, // Label nama prodi: Slate tua (#1E293B).
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Garis sumbu Y (#CBD5E1).
        },
        // Tooltip HTML saat kursor diarahkan ke batang prodi.
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const prodi = params[0]?.name;
                const item = list.find((s) => s.nama_prodi === prodi);
                if (!item) return '';
                const gapSign = item.target_gap >= 0 ? '+' : ''; // Tambahkan tanda '+' jika melampaui target.
                return `
                    <div style="font-family: inherit; font-size: 12px; line-height: 1.5;">
                        <div style="font-weight: 700; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 6px; color: #0F172A;">${escapeHtml(prodi)}</div>
                        <div style="display: flex; justify-content: space-between; gap: 16px;"><span>Response Rate:</span><strong>${formatNumber(item.response_rate, 1)}%</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #475569;"><span>Responden (N):</span><strong>${formatNumber(item.respondents, 0)} dari ${formatNumber(item.population, 0)}</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #7A5B00;"><span>Target Standar:</span><strong>${formatNumber(item.target, 1)}%</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; font-weight: 700; color: ${item.target_gap >= 0 ? '#0D542B' : '#7A5B00'};">
                            <span>Selisih Target:</span><strong>${gapSign}${formatNumber(item.target_gap, 1)}%</strong>
                        </div>
                    </div>
                `;
            },
        },
        // Seri batang horizontal tunggal dengan warna dinamis sesuai capaian target.
        series: [
            {
                name: 'Response Rate (%)',
                type: 'bar',
                barMaxWidth: 26, // Ketebalan maksimal batang (px).
                itemStyle: {
                    borderRadius: [0, 4, 4, 0], // Sudut kanan batang dibulatkan 4px.
                    color: (params) => {
                        const row = list[params.dataIndex];
                        return participationColor(row); // Warna batang ditentukan fungsi `participationColor` (Hijau/Kuning/Merah).
                    },
                    opacity: (params) => {
                        if (!selectedProdiName.value) return 1;
                        return params.name === selectedProdiName.value ? 1 : 0.28; // Redupkan prodi lain jika ada prodi terpilih.
                    },
                },
                label: {
                    show: true,
                    position: 'right', // Label angka & rasio N tampil di kanan ujung batang.
                    color: '#1E293B',
                    fontWeight: 600,
                    fontSize: 11,
                    formatter: ({ value, data }) => `${formatNumber(value, 1)}% · N ${formatNumber(data?.respondents, 0)}/${formatNumber(data?.population, 0)}`,
                },
                // Garis vertikal batas target standar universitas (putus-putus Slate #334155).
                markLine: {
                    symbol: 'none', // Tanpa ikon panah/lingkaran di ujung garis target.
                    lineStyle: { color: '#334155', type: 'dashed', width: 1.5 }, // Warna & ketebalan garis target; ubah di sini.
                    label: {
                        formatter: `Target ${formatNumber(currentTarget.value, 1)}%`,
                        position: 'insideEndTop',
                        color: '#334155',
                        fontWeight: 'bold',
                        fontSize: 10,
                    },
                    data: [{ xAxis: currentTarget.value }], // Posisi garis vertikal tepat pada nilai `currentTarget`.
                },
                data: list.map((item) => ({
                    name: item.nama_prodi,
                    value: item.response_rate,
                    kode_prodi: item.kode_prodi,
                    respondents: item.respondents,
                    population: item.population,
                    series_status: 'all',
                    itemStyle: {
                    color: participationColor(item),
                    },
                })),
            },
        ],
    };
});

// Fungsi penentu status dan warna capaian partisipasi berdasarkan ambang target standar:
// Hijau : rate >= target (default 60%) -> Memenuhi Target
// Kuning: rate >= 30% && rate < target -> Perlu Ditingkatkan
// Merah : rate < 30% -> Perlu Perhatian
const getParticipationStatus = (rate) => {
    // Jika backend sudah mengirim `status_label` pada objek prodi, langsung gunakan kontrak status dari backend.
    if (rate && typeof rate === 'object' && rate.status_label) {
        return {
            key: rate.status_key,
            label: rate.status_label,
            meaning: rate.status_meaning,
            color: rate.status_color,
            badgeClass: rate.status_key === 'met'
                ? 'bg-emerald-50 text-[#0D542B] border-emerald-300'
                : (rate.status_key === 'warning' ? 'bg-amber-50 text-amber-700 border-amber-300' : 'bg-red-50 text-red-700 border-red-300'),
        };
    }

    const numRate = Number(rate || 0); // Nilai numerik persentase response rate.
    const targetVal = Number(currentTarget.value || 60); // Ambang target aktif (default 60%).

    if (numRate >= targetVal) {
        return {
            key: 'met',
            label: 'Memenuhi Target',
            meaning: `${formatNumber(targetVal, 0)}% atau lebih`,
            color: '#0D542B', // Hijau Institusi UKDW; ubah hex di sini untuk mengubah warna status memenuhi target.
            badgeClass: 'bg-emerald-50 text-[#0D542B] border-emerald-300',
        };
    }
    if (numRate >= 30) {
        return {
            key: 'warning',
            label: 'Perlu Ditingkatkan',
            meaning: `30% hingga kurang dari ${formatNumber(targetVal, 0)}%`,
            color: '#D97706', // Kuning/Amber; ubah hex di sini untuk mengubah warna status perlu ditingkatkan.
            badgeClass: 'bg-amber-50 text-amber-700 border-amber-300',
        };
    }
    return {
        key: 'danger',
        label: 'Perlu Perhatian',
        meaning: 'Kurang dari 30%',
        color: '#DC2626', // Merah; ubah hex di sini untuk mengubah warna status perlu perhatian.
        badgeClass: 'bg-red-50 text-red-700 border-red-300',
    };
};

// Fungsi pembantu ringkas untuk mengambil kode warna hex status partisipasi dari `getParticipationStatus`.
const participationColor = (rate) => {
    return getParticipationStatus(rate).color;
};

// Grafik utama mode default yang dirender di UI: panjang batang = total alumni (orang), segmen kiri = belum mengisi, segmen kanan = sudah mengisi (berwarna sesuai status capaian).
const participationBarOption = computed(() => {
    // Mengurutkan daftar prodi berdasarkan `response_rate` sesuai toggle `sortAsc`.
    const list = [...displaySeries.value].sort((a, b) => {
        return sortAsc.value ? a.response_rate - b.response_rate : b.response_rate - a.response_rate;
    });
    // Mencari populasi maksimum di antara seluruh prodi untuk menentukan batas atas sumbu X (diberi ruang 5%).
    const maxPopulation = Math.max(...list.map((item) => Number(item.population) || 0), 10);

    return {
        ...baseOption(), // Mewarisi konfigurasi dasar ECharts dari `analyticsChartOptions.js`.
        grid: { left: 18, right: 36, top: 20, bottom: 48, containLabel: true }, // Margin area plot; `bottom: 48` memberi ruang untuk judul sumbu X, `containLabel: true` agar nama prodi tidak terpotong.
        // Mengatur sumbu X (horizontal) sebagai jumlah alumni dalam satuan orang.
        xAxis: {
            type: 'value', // Tipe sumbu angka kontinu.
            min: 0, // Mulai dari 0 orang.
            max: Math.ceil(maxPopulation * 1.05), // Batas kanan ditambah 5% dari populasi terbesar agar batang tidak menempel tepi kanan.
            name: 'Jumlah alumni (orang)', // Judul sumbu X di bagian bawah grafik.
            nameLocation: 'middle', // Posisi judul di tengah garis sumbu X.
            nameGap: 30, // Jarak antara angka skala X dan judul (px).
            axisLabel: { color: '#64748B', fontSize: 11 }, // Warna angka jumlah orang pada sumbu X: Slate (#64748B).
            splitLine: { lineStyle: { color: '#E2E8F0' } }, // Garis bantu vertikal abu-abu sangat muda (#E2E8F0).
        },
        // Mengatur sumbu Y (vertikal) berupa daftar nama program studi; prodi yang sedang dipilih disorot hijau UKDW dan cetak tebal.
        yAxis: {
            type: 'category', // Tipe sumbu kategori teks.
            data: list.map((item) => item.nama_prodi), // Daftar nama prodi dari `list`.
            inverse: true, // Membalik urutan agar prodi peringkat pertama tampil paling atas.
            axisLabel: {
                color: (val) => selectedProdiName.value === val ? '#0D542B' : '#1E293B', // Warna teks prodi: Hijau UKDW jika sedang aktif dipilih, Slate tua jika tidak.
                fontWeight: (val) => selectedProdiName.value === val ? 800 : 500, // Cetak ekstra tebal jika prodi sedang aktif dipilih.
                width: 170, // Lebar maksimal teks nama prodi (px) sebelum dipotong titik-titik.
                overflow: 'truncate', // Memotong teks panjang dengan '...' jika melebihi 170px.
                fontSize: 12, // Ukuran font nama prodi (px).
            },
            axisTick: { show: false }, // Menyembunyikan garis strip kecil pada sumbu Y.
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis vertikal utama sumbu Y.
        },
        // Mengatur tooltip HTML lengkap dengan status capaian target, belum mengisi, sudah mengisi, dan rasio N.
        tooltip: {
            trigger: 'axis', // Memicu tooltip untuk satu baris prodi sekaligus.
            axisPointer: { type: 'shadow' }, // Efek sorotan bayangan di belakang baris prodi yang disentuh.
            formatter: (params) => {
                const prodi = params[0]?.name;
                const item = list.find((entry) => entry.nama_prodi === prodi);
                if (!item) return '';

                const status = getParticipationStatus(item); // Mengambil status & warna capaian prodi ini.
                const targetVal = Number(item.target || currentTarget.value);
                return `
                    <div style="font-family: inherit; font-size: 12px; line-height: 1.5;">
                        <div style="font-weight: 700; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 6px; color: #0F172A;">${escapeHtml(prodi)}</div>
                        <div style="display: flex; justify-content: space-between; gap: 16px;"><span>Partisipasi:</span><strong>${formatNumber(item.response_rate, 1)}%</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; margin: 2px 0;"><span>Status Capaian:</span><strong style="color: ${status.color};">${escapeHtml(status.label)}</strong></div>
                        <div style="font-size: 11px; color: #64748B; margin-bottom: 4px;">(${escapeHtml(status.meaning)})</div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #64748B;"><span>Belum mengisi:</span><strong>${formatNumber(item.unanswered, 0)} alumni</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: ${status.color};"><span>Sudah mengisi:</span><strong>${formatNumber(item.respondents, 0)} alumni</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #475569;"><span>N:</span><strong>${formatNumber(item.respondents, 0)}/${formatNumber(item.population, 0)}</strong></div>
                        <div style="display: flex; justify-content: space-between; gap: 16px; color: #64748B; font-size: 11px; margin-top: 4px; border-top: 1px dashed #E2E8F0; padding-top: 4px;"><span>Target:</span><span>${formatNumber(targetVal, 0)}% </span></div>
                    </div>
                `;
            },
        },
        // Mengatur dua seri batang bertumpuk (`stack: 'population'`): Belum Mengisi (kiri, abu-abu) + Sudah Mengisi (kanan, berwarna sesuai status).
        series: [
            {
                name: 'Belum Mengisi', // Nama segmen kiri: jumlah alumni yang belum mengisi kuesioner.
                type: 'bar', // Jenis grafik batang horizontal.
                stack: 'population', // Menggabungkan kedua seri menjadi satu batang total populasi.
                stackOrder: 0, // Urutan 0 = diletakkan di sisi kiri batang.
                barMaxWidth: 28, // Ketebalan maksimal batang (px); ubah angka ini untuk mengatur tebal batang.
                itemStyle: {
                    color: '#CBD5E1', // Warna default batang Belum Mengisi: Abu-abu slate muda (#CBD5E1); ubah hex di sini.
                    borderRadius: (params) => {
                        const row = list[params.dataIndex];
                        return (row?.respondents === 0) ? [3, 3, 3, 3] : [3, 0, 0, 3]; // Membulatkan sudut kiri segmen.
                    },
                    opacity: (params) => !selectedProdiName.value || params.name === selectedProdiName.value ? 1 : 0.28, // Redupkan prodi lain jika ada yang dipilih.
                },
                label: {
                    show: true, // Tampilkan angka jumlah/persentase belum mengisi di dalam segmen abu-abu.
                    position: 'inside', // Posisi label di tengah segmen.
                    color: '#0F172A', // Warna teks angka di dalam segmen abu-abu: Slate gelap.
                    fontWeight: 700,
                    fontSize: 10,
                    formatter: ({ data }) => {
                        if (!data || !data.value || data.value <= 0) return '';
                        const unans = Number(data.value);
                        const pop = Number(data.population || 0);
                        const rate = pop > 0 ? formatNumber((unans / pop) * 100, 1) : '0';
                        const ratio = maxPopulation > 0 ? (unans / maxPopulation) : 0;
                        // Sesuaikan panjang label dengan lebar visual segmen terhadap sumbu X agar teks tidak meluber keluar batang.
                        if (ratio >= 0.20) {
                            return `${rate}% (${unans})`;
                        }
                        if (ratio >= 0.09) {
                            return `${rate}%`;
                        }
                        return ratio >= 0.04 ? `${unans}` : '';
                    },
                },
                data: list.map((item) => ({
                    name: item.nama_prodi,
                    value: item.unanswered,
                    respondents: item.respondents,
                    population: item.population,
                    kode_prodi: item.kode_prodi,
                    series_status: 'belum', // Penanda status 'belum' saat segmen ini diklik user.
                    itemStyle: {
                        color: '#CBD5E1', // Warna batang per item (override): Abu-abu slate muda.
                        borderRadius: (item.respondents === 0) ? [3, 3, 3, 3] : [3, 0, 0, 3],
                        opacity: !selectedProdiName.value || item.nama_prodi === selectedProdiName.value ? 1 : 0.22,
                        borderWidth: selectedProdiName.value === item.nama_prodi ? 2 : 0, // Garis tepi 2px saat prodi ini sedang aktif dipilih.
                        borderColor: '#475569',
                    },
                })),
            },
            {
                name: 'Sudah Mengisi', // Nama segmen kanan: jumlah alumni yang sudah mengisi kuesioner.
                type: 'bar',
                stack: 'population',
                stackOrder: 1, // Urutan 1 = diletakkan di sisi kanan segmen Belum Mengisi.
                barMaxWidth: 28, // Ketebalan maksimal batang (px).
                itemStyle: {
                    borderRadius: (params) => {
                        const row = list[params.dataIndex];
                        return (row?.unanswered === 0) ? [3, 3, 3, 3] : [0, 3, 3, 0];
                    },
                    color: (params) => {
                        const row = list[params.dataIndex];
                        return participationColor(row); // Warna dinamis: Hijau (#0D542B), Kuning (#D97706), atau Merah (#DC2626).
                    },
                    opacity: (params) => !selectedProdiName.value || params.name === selectedProdiName.value ? 1 : 0.28,
                },
                label: {
                    show: true,
                    position: 'inside',
                    color: '#FFFFFF', // Warna teks angka di dalam segmen berwarna: Putih agar kontras.
                    fontWeight: 700,
                    fontSize: 11,
                    formatter: ({ data }) => {
                        if (!data) return '';
                        const rawResp = Number(data.respondents || 0);
                        if (rawResp <= 0) return '';
                        const rate = formatNumber(data.response_rate, 1);
                        const resp = formatNumber(rawResp, 0);
                        const pop = formatNumber(data.population, 0);
                        const ratio = maxPopulation > 0 ? (rawResp / maxPopulation) : 0;
                        // Tampilkan rasio lengkap hanya jika segmen cukup lebar (>= 24% sumbu X); jika sempit, tampilkan persentase atau angka saja agar tidak meluber.
                        if (ratio >= 0.24) {
                            return `${rate}% (${resp}/${pop})`;
                        }
                        if (ratio >= 0.10) {
                            return `${rate}%`;
                        }
                        return ratio >= 0.04 ? `${resp}` : '';
                    },
                },
                data: list.map((item) => ({
                    name: item.nama_prodi,
                    value: item.respondents,
                    response_rate: item.response_rate,
                    target: item.target,
                    respondents: item.respondents,
                    population: item.population,
                    kode_prodi: item.kode_prodi,
                    series_status: 'sudah', // Penanda status 'sudah' saat segmen ini diklik user.
                    itemStyle: {
                        color: participationColor(item), // Warna per item mengikuti status capaian target prodi.
                        borderRadius: (item.unanswered === 0) ? [3, 3, 3, 3] : [0, 3, 3, 0],
                        opacity: !selectedProdiName.value || item.nama_prodi === selectedProdiName.value ? 1 : 0.22,
                        borderWidth: selectedProdiName.value === item.nama_prodi ? 2 : 0, // Garis tepi hijau 2px saat prodi aktif dipilih.
                        borderColor: '#0D542B',
                    },
                })),
            },
        ],
    };
});

// Fungsi handler saat pengguna mengklik salah satu segmen batang grafik ECharts.
const handleChartClick = (params) => {
    const prodi = params.name || params.data?.name; // Mengambil nama program studi dari titik/batang yang diklik.
    if (!prodi) return;

    // Menentukan status segmen yang diklik ('belum', 'sudah', atau 'all').
    const seriesStatus = params.data?.series_status || (params.seriesName === 'Belum Mengisi' ? 'belum' : (params.seriesName === 'Sudah Mengisi' ? 'sudah' : 'all'));

    // Jika pengguna mengklik ulang segmen & prodi yang persis sama, reset seleksi kembali ke seluruh universitas.
    if (selectedProdiName.value === prodi && selectedStatus.value === seriesStatus) {
        resetSelection();
        return;
    }

    selectedProdiName.value = prodi; // Set fokus ke prodi yang diklik.
    selectedStatus.value = seriesStatus; // Saring tabel inline sesuai segmen ('belum' atau 'sudah') yang diklik.
    forceShowTable.value = true; // Pastikan tabel drill-down terbuka.
    emit('select', { label: prodi, status: seriesStatus, kode_prodi: params.data?.kode_prodi }); // Kirim event seleksi ke panel induk.
};

// Fungsi untuk mereset seluruh seleksi grafik dan filter pencarian tabel kembali ke kondisi awal.
const resetSelection = () => {
    selectedProdiName.value = ''; // Kosongkan prodi terpilih.
    selectedStatus.value = 'all'; // Kembalikan filter status ke 'Semua'.
    searchQuery.value = ''; // Kosongkan input pencarian tabel.
    currentPage.value = 1; // Kembalikan paginasi ke halaman 1.
    emit('reset'); // Beritahu komponen induk bahwa filter telah direset.
};

// -----------------------------------------------------------------------------
// LOGIKA DATA TABLE INLINE ("Don't Make Me Think" - Tanpa Pindah Tab)
// -----------------------------------------------------------------------------
// Menyaring daftar `records` alumni berdasarkan prodi yang sedang dipilih (atau semua prodi jika tidak ada seleksi).
const recordsInScope = computed(() => {
    if (!selectedProdiName.value) return records.value;
    return records.value.filter((r) => r.nama_prodi === selectedProdiName.value);
});

// Menghitung total semua alumni dalam cakupan prodi aktif untuk tombol segmented "Semua (...)".
const countAllScope = computed(() => recordsInScope.value.length);
// Menghitung jumlah alumni yang sudah mengisi kuesioner dalam cakupan aktif untuk tombol "Sudah Mengisi (...)".
const countSudahScope = computed(() => recordsInScope.value.filter((r) => Boolean(r.answered) || r.status === 'Sudah Mengisi').length);
// Menghitung jumlah alumni yang belum mengisi kuesioner dalam cakupan aktif untuk tombol "Belum Mengisi (...)".
const countBelumScope = computed(() => recordsInScope.value.filter((r) => !r.answered && r.status !== 'Sudah Mengisi').length);

// Menyaring `recordsInScope` lebih lanjut berdasarkan tab status (`selectedStatus`) dan kata kunci pencarian (`searchQuery`).
const filteredInlineRecords = computed(() => {
    let list = recordsInScope.value;

    if (selectedStatus.value === 'sudah') {
        list = list.filter((r) => Boolean(r.answered) || r.status === 'Sudah Mengisi');
    } else if (selectedStatus.value === 'belum') {
        list = list.filter((r) => !r.answered && r.status !== 'Sudah Mengisi');
    }

    if (searchQuery.value.trim()) {
        const query = searchQuery.value.trim().toLowerCase();
        list = list.filter((r) => {
            const nameMatch = String(r.nama || '').toLowerCase().includes(query);
            const nimMatch = String(r.nim || '').toLowerCase().includes(query);
            const prodiMatch = String(r.nama_prodi || '').toLowerCase().includes(query);
            return nameMatch || nimMatch || prodiMatch;
        });
    }

    return list;
});

// Menghitung total halaman paginasi tabel drill-down inline (minimal 1 halaman).
const totalPages = computed(() => {
    return Math.max(1, Math.ceil(filteredInlineRecords.value.length / rowsPerPage.value));
});

// Memotong daftar `filteredInlineRecords` sesuai nomor halaman aktif (`currentPage`) dan ukuran halaman (`rowsPerPage`).
const paginatedInlineRecords = computed(() => {
    const start = (currentPage.value - 1) * rowsPerPage.value;
    return filteredInlineRecords.value.slice(start, start + rowsPerPage.value);
});

// State untuk mengontrol tampil/sembunyinya panel tabel drill-down inline (default tampil).
const isTableVisible = ref(true);

// Fungsi pembentuk tautan WhatsApp resmi (`wa.me`) dengan pesan pengingat pengisian tracer study.
const formatWhatsAppUrl = (record) => {
    const raw = String(record.nomor_telepon || '').replace(/\D/g, '');
    if (!raw) return '';
    const formatted = raw.startsWith('0') ? '62' + raw.slice(1) : (raw.startsWith('62') ? raw : '62' + raw);
    const text = encodeURIComponent(`Halo ${record.nama || 'Alumni'}, kami dari Biro Alumni Tracer Study UKDW mengingatkan untuk mengisi kuesioner tracer study. Mohon kesediaannya untuk berpartisipasi. Terima kasih.`);
    return `https://wa.me/${formatted}?text=${text}`;
};

// Fungsi pembentuk tautan `mailto:` untuk mengirim email pengingat pengisian tracer study ke alumni.
const formatEmailUrl = (record) => {
    if (!record.email) return '';
    const subject = encodeURIComponent('Tracer Study UKDW');
    const body = encodeURIComponent(`Halo ${record.nama || 'Alumni'},\n\nKami dari Biro Alumni Tracer Study UKDW memohon kesediaan Anda untuk melengkapi kuesioner Tracer Study.\n\nTerima kasih.`);
    return `mailto:${record.email}?subject=${subject}&body=${body}`;
};

// Mendeteksi prefix rute URL berdasarkan peran pengguna yang sedang membuka halaman di browser.
const routePrefix = computed(() => {
    if (typeof window !== 'undefined') {
        const path = window.location.pathname;
        if (path.startsWith('/prodi')) return 'prodi';
        if (path.startsWith('/fakultas')) return 'fakultas';
        if (path.startsWith('/biro3')) return 'biro3';
    }
    return 'superadmin';
});

// Membentuk URL halaman detail profil & jawaban kuesioner alumni sesuai `routePrefix` peran aktif.
const detailUrl = (record) => {
    const detailPrefix = routePrefix.value === 'fakultas'
        ? 'fakultas/analitik'
        : ['prodi', 'biro3'].includes(routePrefix.value)
            ? `${routePrefix.value}/analitik`
        : routePrefix.value;

    return `/${detailPrefix}/alumni/${record.biodata_id || record.user_id}`;
};

// Fungsi handler untuk mengunduh file Excel Response Rate dari endpoint server-side sesuai filter aktif.
const downloadExcel = (statusTarget = null) => {
    const statusParam = statusTarget || selectedStatus.value || 'all';
    const prodiIdParam = selectedProdiItem.value?.kode_prodi || '';
    // Gunakan tahun aktif dari filter; jika kosong, endpoint menafsirkan ALL.
    const yearParam = activeYear.value || 'ALL';

    const url = `/${routePrefix.value}/analitik/export-response-rate?tahun=${encodeURIComponent(yearParam)}&kode_prodi=${encodeURIComponent(prodiIdParam)}&status=${encodeURIComponent(statusParam)}`;
    window.location.href = url;
};

// Fungsi handler tombol "Unduh Semua Data (Excel)" untuk mengunduh file Excel multi-sheet seluruh data periode tanpa batasan prodi.
const downloadAllDataExcel = () => {
    const yearParam = props.selectedYear || activeYear.value || 'ALL';
    const url = `/${routePrefix.value}/analitik/export-all-data?tahun=${encodeURIComponent(yearParam)}`;
    window.location.href = url;
};
</script>

<template>
    <div class="space-y-4">
        <!-- Kartu Container Grafik ECharts Interaktif Terpadu -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <!-- Header grafik tunggal dengan informasi target yang selalu terlihat -->
            <div class="flex flex-col justify-between gap-4 border-b border-slate-100 pb-4 sm:flex-row sm:items-center">
                <div class="min-h-[46px]">
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-white px-2 py-0.5 text-xs font-bold text-[#0D542B] border border-[#0D542B]/25">Indikator 01</span>
                        <h3 class="text-base font-extrabold text-slate-900">
                            Partisipasi Tracer Study per Program Studi
                        </h3>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        Panjang batang menunjukkan total alumni. Warna batang menunjukkan capaian terhadap target partisipasi, dan abu-abu menunjukkan alumni yang belum mengisi.
                    </p>
                </div>

                <!-- Bilah Aksi Terpadu: Grafik | Data | Unduh Grafik | Laporan PDF -->
                <div class="flex flex-wrap items-center gap-1 rounded-lg bg-slate-100 p-1 border border-slate-200 shrink-0 self-start sm:self-auto no-print text-xs">
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 font-bold transition-all cursor-pointer whitespace-nowrap"
                        :class="activeViewMode === 'chart' ? 'bg-white text-slate-900 shadow-xs border border-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                        @click="activeViewMode = 'chart'"
                    >
                        Grafik
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 font-bold transition-all cursor-pointer whitespace-nowrap"
                        :class="activeViewMode === 'table' ? 'bg-white text-slate-900 shadow-xs border border-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                        @click="activeViewMode = 'table'"
                    >
                        Data
                    </button>
                    <span class="mx-0.5 h-3.5 w-px bg-slate-300"></span>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 font-medium text-slate-700 hover:bg-white hover:text-[#0D542B] transition-all cursor-pointer whitespace-nowrap"
                        @click="handleDownloadChart"
                        title="Unduh gambar grafik saat ini (PNG)"
                    >
                        Unduh Grafik
                    </button>
                    <span class="mx-0.5 h-3.5 w-px bg-slate-300"></span>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 font-medium text-slate-700 hover:bg-white hover:text-[#0D542B] transition-all cursor-pointer whitespace-nowrap"
                        @click="handleDownloadPdf"
                        title="Unduh laporan analisis lengkap kategori ini (PDF)"
                    >
                        Laporan PDF
                    </button>
                    <span class="mx-0.5 h-3.5 w-px bg-slate-300"></span>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 font-semibold text-[#0D542B] hover:bg-white transition-all cursor-pointer whitespace-nowrap"
                        @click="downloadAllDataExcel"
                        title="Unduh seluruh data periode ini (Excel multi-sheet tanpa batasan prodi)"
                    >
                        Unduh Semua Data (Excel)
                    </button>
                </div>
            </div>

            <!-- TAMPILAN 1: MODE DATA RINGKASAN TABULASI -->
            <div v-if="activeViewMode === 'table'" class="mt-4 space-y-4">
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full text-left text-xs divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-slate-700 font-semibold">
                            <tr>
                                <th class="px-3.5 py-2.5 text-center w-12">No</th>
                                <th class="px-3.5 py-2.5">Program Studi</th>
                                <th class="px-3.5 py-2.5 text-right">Populasi (N)</th>
                                <th class="px-3.5 py-2.5 text-right">Sudah Mengisi</th>
                                <th class="px-3.5 py-2.5 text-right">Belum Mengisi</th>
                                <th class="px-3.5 py-2.5 text-right">Response Rate</th>
                                <th class="px-3.5 py-2.5 text-right">Target</th>
                                <th class="px-3.5 py-2.5 text-right">Gap Target</th>
                                <th class="px-3.5 py-2.5 text-center">Status Capaian</th>
                                <th class="px-3.5 py-2.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr
                                v-for="(item, idx) in [...displaySeries].sort((a, b) => sortAsc ? a.response_rate - b.response_rate : b.response_rate - a.response_rate)"
                                :key="item.kode_prodi || idx"
                                class="hover:bg-slate-50/70 transition-colors"
                                :class="selectedProdiName === item.nama_prodi ? 'bg-emerald-50/40 font-semibold' : ''"
                            >
                                <td class="px-3.5 py-2 text-center text-slate-400 font-mono">{{ idx + 1 }}</td>
                                <td class="px-3.5 py-2 font-medium text-slate-900 whitespace-nowrap">{{ item.nama_prodi }}</td>
                                <td class="px-3.5 py-2 text-right font-mono text-slate-700">{{ formatNumber(item.population, 0) }}</td>
                                <td class="px-3.5 py-2 text-right font-mono font-bold text-[#0D542B]">{{ formatNumber(item.respondents, 0) }}</td>
                                <td class="px-3.5 py-2 text-right font-mono text-slate-600">{{ formatNumber(item.unanswered, 0) }}</td>
                                <td class="px-3.5 py-2 text-right font-mono font-bold text-slate-900">{{ formatNumber(item.response_rate, 1) }}%</td>
                                <td class="px-3.5 py-2 text-right font-mono text-slate-500">{{ formatNumber(item.target, 0) }}%</td>
                                <td class="px-3.5 py-2 text-right font-mono" :class="item.target_gap >= 0 ? 'text-[#0D542B] font-semibold' : 'text-amber-700 font-semibold'">
                                    {{ item.target_gap >= 0 ? '+' : '' }}{{ formatNumber(item.target_gap, 1) }}%
                                </td>
                                <td class="px-3.5 py-2 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border"
                                        :class="getParticipationStatus(item).badgeClass"
                                    >
                                        {{ getParticipationStatus(item).label }}
                                    </span>
                                </td>
                                <td class="px-3.5 py-2 text-center whitespace-nowrap">
                                    <button
                                        type="button"
                                        class="rounded border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 hover:text-[#0D542B] cursor-pointer transition-colors"
                                        @click="selectedProdiName = item.nama_prodi; activeViewMode = 'chart'; forceShowTable = true"
                                    >
                                        Lihat Responden
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAMPILAN 2: MODE GRAFIK VISUAL -->
            <div v-else>
                <!-- Toolbar Kontrol: Toggle Urutan & Aksi Unduh Cepat -->
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        @click="sortAsc = !sortAsc"
                    >
                        <span>Urutan:</span>
                        <span class="font-bold text-[#0D542B]">{{ sortAsc ? 'Terendah → Tertinggi' : 'Tertinggi → Terendah' }}</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="selectedProdiName"
                            type="button"
                            class="rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer transition-colors"
                            @click="resetSelection"
                        >
                            Kembali ke Analisis Keseluruhan
                        </button>
                    </div>
                </div>

                <!-- Legenda Keterangan Warna Capaian Target -->
                <div class="mt-3 flex flex-wrap items-center gap-x-3.5 gap-y-2 rounded-lg bg-slate-50 border border-slate-200 px-3.5 py-2 text-xs text-slate-700">
                    <span class="font-bold text-slate-900 pr-3 border-r border-slate-300">Target Universitas: {{ formatNumber(currentTarget, 0) }}%</span>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 rounded-xs bg-[#CBD5E1]"></span>
                        <span><strong>Abu-abu:</strong> Belum Mengisi</span>
                    </div>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 rounded-xs bg-[#0D542B]"></span>
                        <span><strong>Hijau:</strong> &ge; {{ formatNumber(currentTarget, 0) }}% (Memenuhi Target)</span>
                    </div>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 rounded-xs bg-[#D97706]"></span>
                        <span><strong>Kuning:</strong> 30%–&lt;{{ formatNumber(currentTarget, 0) }}% (Perlu Ditingkatkan)</span>
                    </div>
                    <span class="text-slate-300 hidden sm:inline">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="inline-block h-3 w-3 rounded-xs bg-[#DC2626]"></span>
                        <span><strong>Merah:</strong> &lt; 30% (Perlu Perhatian)</span>
                    </div>
                </div>

                <!-- Banner Informasi Status Fokus Grafik (Inline Tepat di Atas Visual) -->
                <div
                    v-if="selectedProdiName"
                    class="mt-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-xl border border-[#0D542B]/30 bg-emerald-50/50 px-4 py-3 text-slate-800 shadow-2xs animate-in fade-in duration-200"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="h-2.5 w-2.5 rounded-full bg-[#0D542B] shrink-0 animate-pulse"></span>
                        <div class="min-w-0">
                            <span class="text-xs text-slate-500 font-medium block">Analisis Sedang Terfokus:</span>
                            <span class="text-sm font-extrabold text-[#0D542B] truncate block">
                                Program Studi {{ selectedProdiName }}
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 inline-flex items-center gap-1.5 rounded-lg border border-[#0D542B]/40 bg-white px-3 py-1.5 text-xs font-bold text-[#0D542B] hover:bg-[#0D542B] hover:text-white transition-all cursor-pointer shadow-2xs"
                        @click="resetSelection"
                    >
                        <span>&times;</span>
                        <span>Kembali ke Analisis Keseluruhan</span>
                    </button>
                </div>

                <!-- Area Render Grafik ECharts Responsif -->
                <div class="mt-4">
                    <!-- Grafik tunggal response rate dengan target dinamis -->
                    <div class="space-y-4">
                        <AnalyticsEChart
                            ref="echartRef"
                            :option="participationBarOption"
                            :height="Math.max(400, displaySeries.length * 36 + 70)"
                            :loading="loading"
                            aria-label="Grafik partisipasi tracer study per program studi"
                            @select="handleChartClick"
                        />
                        <p class="px-1 text-xs leading-relaxed text-slate-500">
                            <span class="font-semibold text-slate-700">Caption:</span>
                            Partisipasi alumni per program studi. Segmen abu-abu di sisi kiri menunjukkan alumni yang belum mengisi kuesioner (beserta jumlahnya), sedangkan segmen berwarna di sisi kanan menunjukkan alumni yang sudah mengisi (persentase dan rasio responden terhadap total alumni).
                        </p>

                        <!-- Kartu Ringkasan / Kilas Indikator Partisipasi -->
                        <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                    {{ naturalSummary.title }}
                                </span>
                                <div class="flex items-center gap-2">
                                    <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="naturalSummary.badgeClass">
                                        {{ naturalSummary.statusBadge }}
                                    </span>
                                    <button
                                        v-if="selectedProdiName"
                                        type="button"
                                        class="rounded border border-slate-200 bg-white px-2.5 py-0.5 text-[11px] font-bold text-[#0D542B] hover:bg-emerald-50 cursor-pointer transition-colors"
                                        @click="resetSelection"
                                    >
                                        Kembali ke Analisis Keseluruhan
                                    </button>
                                </div>
                            </div>
                            <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                                {{ naturalSummary.lead }}
                            </p>
                            <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                                {{ naturalSummary.detail }}
                            </p>
                            <p class="mt-2 border-t border-slate-200/70 pt-2 text-xs text-slate-500 leading-relaxed">
                                <span class="font-semibold text-[#0D542B]">Alasan pemilihan ({{ activeChartType }}):</span>
                                {{ activeChartReason }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ------------------------------------------------------------------- -->
        <!-- DATA TABLE DRILL-DOWN INLINE ("Don't Make Me Think")               -->
        <!-- Tampil langsung saat batang grafik diklik, tanpa perlu pindah tab   -->
        <!-- ------------------------------------------------------------------- -->
        <div
            v-if="isTableVisible"
            class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs transition-all"
        >
            <!-- Header Panel Data Drill-Down -->
            <div class="flex flex-col justify-between gap-4 border-b border-slate-100 pb-4 lg:flex-row lg:items-center">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-white px-2 py-0.5 text-xs font-bold text-[#0D542B] border border-[#0D542B]/25">
                            Data Responden
                        </span>
                        <h4 class="text-base font-extrabold text-slate-900">
                            {{ selectedProdiName ? `Rincian Program Studi: ${selectedProdiName}` : `Seluruh Alumni Kohort ${activeYear}` }}
                        </h4>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        Menampilkan {{ formatNumber(filteredInlineRecords.length, 0) }} alumni sesuai filter aktif.
                    </p>
                </div>

                <!-- Segmented Control Status Pengisian -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex rounded-lg bg-slate-100 p-1 text-xs">
                        <button
                            type="button"
                            class="rounded-md px-3 py-1 font-bold transition-all cursor-pointer"
                            :class="selectedStatus === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            @click="selectedStatus = 'all'"
                        >
                            Semua ({{ countAllScope }})
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-3 py-1 font-bold transition-all cursor-pointer"
                            :class="selectedStatus === 'sudah' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            @click="selectedStatus = 'sudah'"
                        >
                            Sudah Mengisi ({{ countSudahScope }})
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-3 py-1 font-bold transition-all cursor-pointer"
                            :class="selectedStatus === 'belum' ? 'bg-[#D6A928] text-[#0F172A] shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            @click="selectedStatus = 'belum'"
                        >
                            Belum Mengisi ({{ countBelumScope }})
                        </button>
                    </div>

                    <!-- Tombol Reset Prodi / Sembunyikan -->
                    <button
                        v-if="selectedProdiName"
                        type="button"
                        class="rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-bold text-[#0D542B] hover:bg-emerald-50 cursor-pointer transition-colors"
                        @click="resetSelection"
                    >
                        Tampilkan Seluruh Program Studi
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-200 cursor-pointer transition-colors"
                        @click="isTableVisible = !isTableVisible"
                    >
                        {{ isTableVisible ? 'Sembunyikan Tabel' : 'Tampilkan Tabel' }}
                    </button>
                </div>
            </div>

            <!-- Toolbar Pencarian Cepat -->
            <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="w-full max-w-sm">
                    <input
                        id="inline-search-alumni"
                        name="inline_search_alumni"
                        v-model="searchQuery"
                        type="search"
                        class="block w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-1 focus:ring-[#0D542B]"
                        placeholder="Cari nama atau NIM alumni..."
                    />
                </div>
                <div class="text-xs text-slate-500">
                    {{ formatNumber(filteredInlineRecords.length, 0) }} total data
                </div>
            </div>

            <!-- Tabel Data Responden -->
            <div class="mt-3 overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full text-left text-xs divide-y divide-slate-200">
                    <thead>
                        <tr class="bg-slate-50 text-slate-700 font-semibold">
                            <th class="px-3 py-2.5">NIM</th>
                            <th class="px-3 py-2.5">Nama Alumni</th>
                            <th v-if="!selectedProdiName" class="px-3 py-2.5">Program Studi</th>
                            <th class="min-w-[240px] px-3 py-2.5">Perusahaan &amp; Lokasi</th>
                            <th class="min-w-[220px] px-3 py-2.5">Pekerjaan &amp; Posisi</th>
                            <th class="min-w-[220px] px-3 py-2.5">Skills</th>
                            <th class="px-3 py-2.5 text-center">Status Kuesioner</th>
                            <th class="px-3 py-2.5 text-center">Waktu Respons</th>
                            <th class="px-3 py-2.5 text-center w-28">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr
                            v-for="(record, index) in paginatedInlineRecords"
                            :key="record.biodata_id || record.nim || index"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-3 py-2 font-mono text-slate-700 whitespace-nowrap">
                                {{ record.nim }}
                            </td>
                            <td class="px-3 py-2 font-semibold text-slate-800 whitespace-nowrap">
                                {{ record.nama }}
                            </td>
                            <td v-if="!selectedProdiName" class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                {{ record.nama_prodi }}
                            </td>
                            <td class="px-3 py-2 align-top text-slate-700">
                                <div class="space-y-1 leading-relaxed">
                                    <p><span class="font-semibold text-slate-500">Perusahaan:</span> {{ record.nama_perusahaan || '-' }}</p>
                                    <p><span class="font-semibold text-slate-500">Head office:</span> {{ record.head_office_lokasi || '-' }}</p>
                                    <p><span class="font-semibold text-slate-500">Lokasi saat ini:</span> {{ record.domisili_saat_ini || '-' }}</p>
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-slate-700">
                                <div class="space-y-1 leading-relaxed">
                                    <p><span class="font-semibold text-slate-500">Bidang:</span> {{ record.bidang_pekerjaan || '-' }}</p>
                                    <p><span class="font-semibold text-slate-500">Unit:</span> {{ record.divisi || '-' }}</p>
                                    <p><span class="font-semibold text-slate-500">Posisi:</span> {{ record.posisi_jabatan || '-' }}</p>
                                </div>
                            </td>
                            <td class="max-w-xs whitespace-normal px-3 py-2 align-top leading-relaxed text-slate-700">
                                {{ record.skills || '-' }}
                            </td>
                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                <span
                                    v-if="record.answered || record.status === 'Sudah Mengisi'"
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200"
                                >
                                    Sudah Mengisi
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200"
                                >
                                    Belum Mengisi
                                </span>
                            </td>
                            <td class="px-3 py-2 text-center text-slate-500 whitespace-nowrap font-mono text-[11px]">
                                {{ record.last_response_at || '-' }}
                            </td>
                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1">
                                    <!-- Detail Profil -->
                                    <Link
                                        :href="detailUrl(record)"
                                        class="p-1 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded transition-colors"
                                        title="Lihat Detail Alumni"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </Link>

                                    <!-- WhatsApp Pengingat -->
                                    <a
                                        v-if="canContactRecord(record) && record.nomor_telepon"
                                        :href="formatWhatsAppUrl(record)"
                                        target="_blank"
                                        class="p-1 text-slate-600 hover:text-emerald-700 hover:bg-slate-100 rounded transition-colors"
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
                                        class="cursor-not-allowed rounded p-1 text-slate-300"
                                        title="Nomor WhatsApp tidak tersedia"
                                        aria-label="Nomor WhatsApp tidak tersedia"
                                    >
                                        <svg class="h-4 w-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z" />
                                        </svg>
                                    </button>

                                    <!-- Email Pengingat -->
                                    <a
                                        v-if="canContactRecord(record) && record.email"
                                        :href="formatEmailUrl(record)"
                                        class="p-1 text-slate-600 hover:text-sky-700 hover:bg-slate-100 rounded transition-colors"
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
                                        class="cursor-not-allowed rounded p-1 text-slate-300"
                                        title="Email tidak tersedia"
                                        aria-label="Email tidak tersedia"
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!paginatedInlineRecords.length">
                            <td :colspan="selectedProdiName ? 9 : 10" class="px-3 py-8 text-center text-slate-500">
                                Tidak ada data alumni yang cocok dengan pencarian atau status terpilih.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination tabel responden mengikuti kontrol bersama. -->
            <PaginationControls
                :total="filteredInlineRecords.length"
                :current-page="currentPage"
                :page-size="rowsPerPage"
                summary-label="data alumni"
                @update:current-page="currentPage = $event"
            />
        </div>

        <!-- Panel saat tabel disembunyikan pengguna -->
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-4 text-center">
            <button
                type="button"
                class="rounded-lg bg-[#0D542B] px-4 py-2 text-xs font-bold text-white hover:bg-[#0A4322] cursor-pointer transition-colors"
                @click="isTableVisible = true"
            >
                Tampilkan Rincian Data Responden ({{ formatNumber(filteredInlineRecords.length, 0) }} Alumni)
            </button>
        </div>

    </div>
</template>
