<script setup>
/**
 * Komponen Indikator GU14: Pendapatan per Bulan dan Ambang 1,2x UMP Provinsi.
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Tab "Median & Kuartil Prodi": Grafik garis 3 kuartil (Q1, Median Q2, Q3) beserta min-max per program studi.
 * 2. Tab "Gaji vs Ambang UMP": Grafik batang bertumpuk 100% pemenuhan ambang 1,2x UMP per program studi.
 * 3. Tab "Status per Provinsi": Grafik batang bertumpuk 100% status pemenuhan ambang 1,2x UMP per provinsi penempatan.
 *
 * Inti perhitungan:
 * - Statistik lima angka pendapatan (Min, Q1, Median, Q3, Max) per program studi dari backend.
 * - Evaluasi kelayakan pendapatan alumni terhadap ambang batas 1,2x UMP provinsi tempat bekerja,
 *   termasuk daftar alumni yang belum memenuhi ambang beserta selisih kekurangan gaji (threshold - salary).
 */
// Mengimpor helper computed dan ref dari Vue untuk state reaktif dan nilai turunan otomatis.
import { computed, ref } from 'vue';
// Mengimpor kontainer tab terpadu untuk merender grafik ECharts, tabel, dan analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor opsi dasar ECharts dan helper pemformatan mata uang Rupiah, angka, serta persentase.
import {
    baseOption,
    escapeHtml,
    formatFullCurrency,
    formatNumber,
    formatPercentage,
} from '../analyticsChartOptions';

// Mendefinisikan props (input data dari komponen induk) untuk indikator pendapatan vs 1,2x UMP.
const props = defineProps({
    // Objek utama data grafik dari backend (berisi series kuartil prodi, ump_by_prodi, ump_by_province, records, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori yang sedang dipilih user untuk fitur cross-filtering antar grafik.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap (disiapkan untuk konsistensi kontrak antar-komponen kategori).
    heatmapMode: { type: String, default: 'count' },
    // Daftar tahun UMP yang tersedia untuk dipilih (dikirim dari induk).
    availableUmpYears: { type: Array, default: () => [] },
    // Tahun acuan UMP yang sedang aktif dipilih saat ini.
    selectedUmpYear: { type: String, default: '' },
    // Status loading boolean; jika true maka kontainer menampilkan animasi memuat data.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event emit ke induk: klik grafik ('select'), reset filter ('reset'), ubah tahun UMP ('change-ump-year'), dan pilih provinsi ('select-province').
const emit = defineEmits(['select', 'reset', 'change-ump-year', 'select-province']);

// Mengambil array catatan detail responden individu dari props.chart.records (dipakai di tabel alumni bawah UMP dan drill-down).
const records = computed(() => props.chart?.records || []);
// Mengambil objek ringkasan agregat capaian pendapatan dan pemenuhan ambang UMP dari props.chart.summary.
const summary = computed(() => props.chart?.summary || {});
// Menghitung jumlah total responden valid yang memiliki data pendapatan.
const validResponses = computed(() => records.value.length);

// -----------------------------------------------------------------------------
// 1. STATISTIK LENGKAP PENDAPATAN PER PRODI (Min, Q1, Median, Q3, Max)
// Menggabungkan 3 Garis: Q1, Median (Q2 di-highlight), dan Q3
// Data statistik kuartil dan rentang gaji dikalkulasi secara terpusat oleh backend.
// -----------------------------------------------------------------------------
// Memetakan data statistik lima angka (Min, Q1, Median, Q3, Max) per program studi dari props.chart.series.
const prodiSalaryStats = computed(() => {
    // Jika backend mengirim array series, konversi tiap field numerik gaji agar aman dari nilai null/string.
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

    // Kembalikan array kosong jika data series dari backend belum tersedia.
    return [];
});

// Mengambil daftar nama program studi dari prodiSalaryStats atau fallback unik dari records.
const prodisList = computed(() => {
    if (prodiSalaryStats.value.length > 0) {
        return prodiSalaryStats.value.map((i) => i.prodi);
    }
    return [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))];
});

// Konfigurasi ECharts untuk grafik 3 garis kuartil (Q1, Median Q2, Q3) pendapatan per program studi.
const prodiSalaryOption = computed(() => {
    // Mengambil daftar statistik kuartil per prodi yang sudah dipetakan di prodiSalaryStats.
    const list = prodiSalaryStats.value;
    // Menyusun label sumbu X 2 baris: nama prodi dan jumlah sampel (n=...).
    const labels = list.map((item) => `${item.prodi}\n(n=${item.count})`);

    // Mengembalikan objek konfigurasi lengkap grafik garis kuartil ECharts.
    return {
        // Mewarisi konfigurasi dasar ECharts termasuk total responden N.
        ...baseOption(validResponses.value),
        // Konfigurasi legenda 3 garis kuartil di bagian bawah grafik.
        legend: {
            // Nama item legenda harus sama persis dengan properti 'name' pada masing-masing objek di series.
            data: ['Kuartil 1 (Q1)', 'Median Pendapatan (Q2)', 'Kuartil 3 (Q3)'],
            // Posisi legenda menempel di tepi bawah kanvas.
            bottom: 0,
            // Bentuk ikon legenda berupa lingkaran kecil.
            icon: 'circle',
            // Gaya teks legenda: slate gelap (#334155), semi-bold, ukuran 11px.
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
        },
        // Mengatur margin ruang kanvas grafik; bottom: 96 memberi ruang ekstra untuk label prodi miring dan legenda bawah.
        grid: { left: 40, right: 36, top: 32, bottom: 96, containLabel: true },
        // Konfigurasi sumbu X (daftar program studi).
        xAxis: {
            // Tipe sumbu kategori untuk nama program studi.
            type: 'category',
            // Data label prodi beserta jumlah sampel (n=...).
            data: labels,
            // Pengaturan tampilan label prodi; ubah rotate/fontSize di sini jika label masih bertabrakan.
            axisLabel: {
                // Warna teks label sumbu X (slate gelap #334155).
                color: '#334155',
                // Ukuran huruf label sumbu X (11px).
                fontSize: 11,
                // Paksa tampilkan semua label prodi tanpa ada yang disembunyikan otomatis (interval: 0).
                interval: 0,
                // Putar label 30 derajat agar nama prodi panjang muat secara horizontal.
                rotate: 30,
                // Jarak antar baris pada label 2 baris (14px).
                lineHeight: 14,
            },
            // Warna garis sumbu X menggunakan slate terang (#CBD5E1).
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Konfigurasi sumbu Y (nominal pendapatan dalam Rupiah).
        yAxis: {
            // Tipe nilai numerik untuk nominal gaji.
            type: 'value',
            // Judul sumbu Y yang tampil vertikal di sisi kiri.
            name: 'Pendapatan (Rupiah)',
            // Posisi judul sumbu Y di tengah vertikal.
            nameLocation: 'middle',
            // Jarak judul sumbu Y dari angka nominal (92px) agar tidak menabrak tulisan Rp penuh.
            nameGap: 92,
            // Memformat angka sumbu Y menjadi format Rupiah penuh sesuai database (misal Rp 5.000.000).
            axisLabel: { color: '#64748B', formatter: formatFullCurrency },
            // Garis bantu horizontal putus-putus berwarna abu-abu lembut (#E2E8F0).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Konfigurasi tooltip HTML yang menampilkan lengkap 5 angka statistik (Max, Q3, Median, Q1, Min).
        tooltip: {
            // Mewarisi gaya dasar tooltip dari baseOption.
            ...baseOption().tooltip,
            // Pemicu berdasarkan sumbu ('axis') sehingga mengarahkan kursor ke satu prodi langsung menampilkan semua statistiknya.
            trigger: 'axis',
            // Fungsi pemformat isi HTML tooltip dengan escapeHtml dan formatFullCurrency.
            formatter: (params) => {
                // Mengambil data statistik lengkap prodi berdasarkan indeks sumbu X yang disorot.
                const item = list[params[0]?.dataIndex ?? 0] || {};
                // Merangkai blok HTML 5 angka statistik gaji.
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
        // Tiga seri garis kuartil gaji: Q1 (batas bawah 25%), Median Q2 (garis utama tengah), dan Q3 (batas atas 75%).
        series: [
            {
                // Nama seri Q1 (harus cocok dengan legend.data).
                name: 'Kuartil 1 (Q1)',
                // Tipe grafik garis.
                type: 'line',
                // Memetakan nilai Q1 beserta metadata prodi untuk klik drill-down.
                data: list.map((i) => ({ value: i.q1, name: i.prodi, prodi: i.prodi, category: 'Kuartil 1' })),
                // Warna titik simpul Q1: Slate sedang (#64748B); ganti hex ini untuk mengubah warna Q1.
                itemStyle: { color: '#64748B' },
                // Gaya garis Q1: tebal 2px, putus-putus ('dashed'), warna #64748B.
                lineStyle: { width: 2, type: 'dashed', color: '#64748B' },
                // Bentuk titik simpul lingkaran berdiameter 6px.
                symbol: 'circle',
                symbolSize: 6,
            },
            {
                // Nama seri utama Median Q2 (titik tengah sebaran gaji).
                name: 'Median Pendapatan (Q2)',
                // Tipe grafik garis.
                type: 'line',
                // Memetakan nilai median beserta metadata prodi untuk klik drill-down.
                data: list.map((i) => ({ value: i.median, name: i.prodi, prodi: i.prodi, category: 'Median' })),
                // Warna titik simpul Median: Hijau institusi UKDW (#0D542B); ganti hex ini untuk mengubah warna garis utama.
                itemStyle: { color: '#0D542B' },
                // Gaya garis Median: lebih tebal (3.5px) dan solid agar menonjol sebagai garis utama.
                lineStyle: { width: 3.5, color: '#0D542B' },
                // Bentuk titik simpul lingkaran lebih besar (9px) dan membesar 1.5x saat di-hover.
                symbol: 'circle',
                symbolSize: 9,
                emphasis: { scale: 1.5 },
                // Label nominal gaji median yang tampil permanen di atas setiap titik simpul.
                label: {
                    // Tampilkan label nominal median.
                    show: true,
                    // Posisi label di atas titik simpul dengan jarak 6px.
                    position: 'top',
                    distance: 6,
                    // Warna teks label Hijau UKDW (#0D542B), tebal, ukuran 10px.
                    color: '#0D542B',
                    fontWeight: 'bold',
                    fontSize: 10,
                    // Latar belakang label putih agar angka tetap terbaca jelas jika bersinggungan dengan garis Q3.
                    backgroundColor: '#FFFFFF',
                    borderRadius: 4,
                    padding: [2, 4],
                    // Memformat nominal gaji menjadi Rupiah penuh sesuai database (misal Rp 7.500.000).
                    formatter: ({ value }) => formatFullCurrency(value),
                },
                labelLayout: { hideOverlap: true },
            },
            {
                // Nama seri Q3 (batas 75% teratas).
                name: 'Kuartil 3 (Q3)',
                // Tipe grafik garis.
                type: 'line',
                // Memetakan nilai Q3 beserta metadata prodi.
                data: list.map((i) => ({ value: i.q3, name: i.prodi, prodi: i.prodi, category: 'Kuartil 3' })),
                // Warna titik simpul Q3: Slate gelap (#334155); ganti hex ini untuk mengubah warna Q3.
                itemStyle: { color: '#334155' },
                // Gaya garis Q3: tebal 2px, putus-putus ('dashed'), warna #334155.
                lineStyle: { width: 2, type: 'dashed', color: '#334155' },
                // Bentuk titik simpul lingkaran berdiameter 6px.
                symbol: 'circle',
                symbolSize: 6,
            },
        ],
    };
});

// Data tabel ringkasan statistik 5 angka pendapatan (Min, Q1, Median, Q3, Max) per program studi.
const prodiSalaryTable = computed(() => ({
    // Definisi kolom tabel; angka nominal diratakan ke kanan ('right').
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'count', label: 'Sampel (n)', align: 'right' },
        { key: 'min', label: 'Terendah (Min)', align: 'right' },
        { key: 'q1', label: 'Q1 (25%)', align: 'right' },
        { key: 'median', label: 'Median (Q2)', align: 'right' },
        { key: 'q3', label: 'Q3 (75%)', align: 'right' },
        { key: 'max', label: 'Tertinggi (Max)', align: 'right' },
    ],
    // Memetakan tiap prodi menjadi baris tabel dengan format Rupiah penuh (formatFullCurrency).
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
// Memetakan data persentase dan jumlah pemenuhan ambang 1,2x UMP per program studi dari props.chart.ump_by_prodi.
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

// Konfigurasi ECharts untuk grafik batang bertumpuk 100% pemenuhan ambang 1,2x UMP per program studi.
const prodiUmpOption = computed(() => {
    // Mengambil data pemenuhan UMP per prodi yang sudah dipetakan di prodiUmpData.
    const list = prodiUmpData.value;
    // Menyusun label sumbu Y berupa nama prodi beserta jumlah total alumni (n=...).
    const labels = list.map((i) => `${i.prodi} (n=${i.total})`);

    // Mengembalikan objek konfigurasi grafik batang bertumpuk ECharts.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(validResponses.value),
        // Palet tema urutan segmen: abu-abu (belum dibandingkan), merah (di bawah UMP), hijau tua (di atas UMP).
        themePalette: ['#CBD5E1', '#B91C1C', '#1E6B37'],
        // Konfigurasi legenda status pemenuhan UMP di bagian bawah grafik.
        legend: {
            data: ['Di atas 1,2× UMP', 'Di bawah 1,2× UMP', 'Belum dapat dibandingkan'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 12 },
        },
        // Mengatur margin ruang kanvas grafik; bottom: 56 memberi ruang untuk legenda bawah.
        grid: { left: 24, right: 36, top: 20, bottom: 56, containLabel: true },
        // Sumbu X: skala persentase 0% sampai 100%.
        xAxis: {
            type: 'value',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y: daftar program studi dari atas ke bawah (inverse: true).
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            // Lebar maksimal label 190px dengan pembungkusan baris otomatis agar nama prodi panjang tidak terpotong.
            axisLabel: { color: '#334155', fontSize: 11, width: 190, overflow: 'break' },
        },
        // Konfigurasi tooltip HTML saat kursor menyentuh salah satu segmen batang status UMP.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.prodi)}</strong><br>${escapeHtml(data.name)}: <strong>${data.count} alumni (${data.value}%)</strong><br>Total alumni prodi: n=${data.total}`;
            },
        },
        // Tiga seri batang bertumpuk horizontal: Di atas 1,2x UMP, Di bawah 1,2x UMP, dan Belum dapat dibandingkan.
        series: [
            {
                // Seri 1: Alumni dengan gaji memenuhi/melampaui 1,2x UMP.
                name: 'Di atas 1,2× UMP',
                type: 'bar',
                stack: 'total',
                // Urutan tumpukan ke-2 (paling kanan pada batang positif).
                stackOrder: 2,
                // Ketebalan maksimal batang (26px); ubah angka ini jika ingin batang lebih tebal/tipis.
                barMaxWidth: 26,
                // Warna segmen Hijau Tua (#1E6B37) dengan garis pemisah putih 1px.
                itemStyle: { color: '#1E6B37', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.meetsPct, count: i.meets, total: i.total, prodi: i.prodi, name: 'Di atas 1,2× UMP' })),
                // Label persentase di dalam segmen; hanya muncul jika >= 10% agar tidak bertabrakan.
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                // Seri 2: Alumni dengan gaji di bawah ambang 1,2x UMP.
                name: 'Di bawah 1,2× UMP',
                type: 'bar',
                stack: 'total',
                // Urutan tumpukan ke-1 (di tengah).
                stackOrder: 1,
                barMaxWidth: 26,
                // Warna segmen Merah (#B91C1C) dengan garis pemisah putih 1px.
                itemStyle: { color: '#B91C1C', borderColor: '#FFFFFF', borderWidth: 1 },
                data: list.map((i) => ({ value: i.belowPct, count: i.below, total: i.total, prodi: i.prodi, name: 'Di bawah 1,2× UMP' })),
                label: { show: true, position: 'inside', formatter: ({ data }) => data.value >= 10 ? `${data.value}%` : '', color: '#FFFFFF', fontWeight: 'bold', fontSize: 10 },
            },
            {
                // Seri 3: Alumni yang datanya belum dapat dibandingkan (misal provinsi atau UMP belum terpetakan).
                name: 'Belum dapat dibandingkan',
                type: 'bar',
                stack: 'total',
                // Urutan tumpukan ke-0 (paling kiri).
                stackOrder: 0,
                barMaxWidth: 26,
                // Warna segmen Slate Abu-abu (#CBD5E1) dengan teks label gelap (#1E293B) agar tetap kontras.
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

// Menyaring daftar alumni dari records yang statusnya secara eksplisit BELUM memenuhi ambang 1,2x UMP (meets_ump === false).
const alumniBelowUmp = computed(() => {
    return records.value.filter((r) => r.meets_ump === false);
});

// -----------------------------------------------------------------------------
// 3. TABEL & GRAFIK STATUS PEMENUHAN 1,2× UMP PER PROVINSI
// (Menggantikan peta spasial sesuai instruksi pengguna: list provinsi dan status pemenuhan)
// Agregat provinsi dan median pendapatan dikalkulasi secara terpusat oleh backend.
// -----------------------------------------------------------------------------
// Memetakan data agregat status pemenuhan ambang 1,2x UMP dan median gaji per provinsi dari props.chart.ump_by_province.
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

// Konfigurasi ECharts untuk grafik batang bertumpuk 100% pemenuhan ambang 1,2x UMP per provinsi penempatan.
const provinceOption = computed(() => {
    // Mengambil data statistik provinsi dari provinceStats.
    const list = provinceStats.value;
    // Menyusun label sumbu Y berupa nama provinsi dan jumlah alumni di provinsi tersebut (n=...).
    const labels = list.map((i) => `${i.province} (n=${i.total})`);

    // Mengembalikan objek konfigurasi grafik batang bertumpuk per provinsi.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(validResponses.value),
        // Palet tema urutan segmen: abu-abu (belum dibandingkan), merah (di bawah UMP), hijau tua (di atas UMP).
        themePalette: ['#CBD5E1', '#B91C1C', '#1E6B37'],
        // Konfigurasi legenda status pemenuhan UMP di bagian bawah grafik.
        legend: {
            data: ['Di atas 1,2× UMP', 'Di bawah 1,2× UMP', 'Belum dapat dibandingkan'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
        },
        // Mengatur margin ruang kanvas grafik.
        grid: { left: 24, right: 36, top: 20, bottom: 56, containLabel: true },
        // Sumbu X: skala persentase 0% sampai 100%.
        xAxis: {
            type: 'value',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y: daftar provinsi dari atas ke bawah (inverse: true).
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            // Lebar maksimal label provinsi 180px dengan pembungkusan baris otomatis.
            axisLabel: { color: '#334155', fontSize: 11, width: 180, overflow: 'break' },
        },
        // Tooltip HTML saat kursor menyentuh salah satu segmen batang provinsi.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.province)}</strong><br>${escapeHtml(data.name)}: <strong>${data.count} alumni (${data.value}%)</strong><br>Total alumni di provinsi ini: n=${data.total}`;
            },
        },
        // Tiga seri batang bertumpuk per provinsi dengan ketebalan maksimal 24px.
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
// Narasi analisis dinamis perbandingan median pendapatan antarprogram studi beserta deteksi nilai seri.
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

    // Urutkan prodi dari median tertinggi ke terendah lalu deteksi prodi dengan nilai seri (tie).
    const sorted = [...list].sort((a, b) => Number(b.median || 0) - Number(a.median || 0));
    const maxMedian = sorted[0]?.median;
    const minMedian = sorted[sorted.length - 1]?.median;
    const tops = sorted.filter((i) => Number(i.median) === Number(maxMedian));
    const bottoms = sorted.filter((i) => Number(i.median) === Number(minMedian));
    const topText = tops.map((i) => i.prodi).join(' dan ') + ` (${formatFullCurrency(maxMedian)})`;
    const bottomText = bottoms.map((i) => i.prodi).join(' dan ') + ` (${formatFullCurrency(minMedian)})`;
    const rincian = sorted.map((i, idx) => `${idx + 1}. ${i.prodi}: Median ${formatFullCurrency(i.median)} (Q1: ${formatFullCurrency(i.q1)}, Q3: ${formatFullCurrency(i.q3)})`).join(', ');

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

    // Urutkan berdasarkan persentase pemenuhan ambang tertinggi (gunakan jumlah meets sebagai pemecah seri).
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

    // Mengambil provinsi dengan jumlah penempatan alumni terbanyak (urutan pertama dari backend).
    const top = list[0];
    const rincian = list.slice(0, 5).map((p, idx) => `${idx + 1}. ${p.province}: ${p.meetsPct}% memenuhi (${p.total} alumni, median ${formatFullCurrency(p.medianSalary)})`).join(', ');

    return {
        title: 'Kilas Kelayakan Pendapatan per Provinsi',
        statusBadge: `${list.length} Provinsi`,
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Lulusan UKDW tersebar aktif di ${list.length} provinsi dengan konsentrasi penempatan terbesar di ${top.province} (${top.total} alumni · ${top.meetsPct}% memenuhi ambang 1,2× UMP).`,
        detail: `Rincian 5 provinsi penempatan terbanyak: ${rincian}. Tabel di bawah menyajikan daftar lengkap seluruh provinsi penempatan beserta status pemenuhan ambang.`,
    };
});

// Daftar definisi kolom untuk tabel drill-down saat pengguna mengklik titik/batang grafik.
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

// Menyusun daftar 3 tab visualisasi untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Tab 1: Grafik garis kuartil (Q1, Median, Q3) per program studi.
        key: 'prodi_salary_line',
        chartType: 'quartile_line',
        tabLabel: 'Median & Kuartil Prodi',
        title: 'Statistik pendapatan per bulan per program studi',
        description: 'Menampilkan diagram garis 3 parameter utama: Kuartil 1 (Q1), Median (Q2 di-highlight), dan Kuartil 3 (Q3) per program studi.',
        option: prodiSalaryOption.value,
        tableData: prodiSalaryTable.value,
        // Tinggi kanvas grafik tab 1 (470px); ubah angka ini untuk menyesuaikan tinggi grafik.
        height: 470,
        analysis: dynamicSalaryAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
    {
        // Tab 2: Grafik batang bertumpuk pemenuhan ambang 1,2x UMP per program studi.
        key: 'prodi_ump_bullet',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Gaji vs Ambang UMP',
        title: 'Persentase pemenuhan ambang 1,2× UMP per program studi',
        description: 'Perbandingan proporsi alumni yang berhasil melampaui ambang standar kelayakan pendapatan 1,2× UMP provinsi tempat bekerja.',
        option: prodiUmpOption.value,
        tableData: prodiUmpTable.value,
        // Tinggi dinamis minimal 380px atau bertambah 34px per prodi agar batang tidak rapat.
        height: Math.max(380, prodisList.value.length * 34 + 110),
        analysis: dynamicUmpProdiAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
    {
        // Tab 3: Grafik batang bertumpuk status pemenuhan ambang 1,2x UMP per provinsi penempatan.
        key: 'province_status',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Status per Provinsi',
        title: 'Status pemenuhan ambang 1,2× UMP per provinsi penempatan',
        description: 'Daftar provinsi tempat bekerja alumni beserta proporsi pemenuhan ambang 1,2× UMP, median pendapatan daerah, dan status kelayakan.',
        option: provinceOption.value,
        tableData: provinceStatusTable.value,
        // Tinggi dinamis minimal 380px atau bertambah 32px per jumlah provinsi agar semua provinsi terbaca jelas.
        height: Math.max(380, provinceStats.value.length * 32 + 100),
        analysis: dynamicProvinceAnalysis.value,
        drillDownColumns: salaryDrillDownCols,
    },
]);
</script>

<template>
    <!-- Wadah utama halaman indikator GU14: menumpuk kontainer grafik bertab dan tabel telusur alumni di bawah ambang UMP -->
    <div class="space-y-6">
        <!-- Kontainer Tabbed Terpadu: merender header & switcher tab, kartu Kilas Indikator, area grafik ECharts, serta panel/tabel Data & drill-down -->
        <AnalyticsTabbedContainer
            :views="views"
            :rows="records"
            :selected-label="selectedLabel"
            :loading="loading"
            indicator-badge="Indikator 14"
            @select="emit('select', $event)"
            @reset="emit('reset')"
        />

        <!-- Tabel Rincian Alumni yang BELUM Memenuhi Ambang 1,2x UMP (bersumber dari computed alumniBelowUmp) -->
        <div class="rounded-xl border border-amber-200 bg-amber-50/20 p-5 shadow-xs transition-all">
            <!-- Header kartu daftar telusur alumni di bawah ambang UMP -->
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

            <!-- Pembungkus tabel responsif agar bisa digulir horizontal di layar kecil -->
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <!-- Kepala tabel daftar alumni di bawah ambang 1,2x UMP -->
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
                    <!-- Isi baris tabel: mengulang setiap alumni pada alumniBelowUmp dengan key biodata_id -->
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
                            <!-- Menghitung selisih kekurangan gaji terhadap ambang batas 1,2x UMP (dijaga minimal 0) -->
                            <td class="px-3 py-2 text-right font-bold text-rose-700">
                                -{{ formatFullCurrency(Math.max(0, Number(r.threshold || 0) - Number(r.salary || 0))) }}
                            </td>
                        </tr>
                        <!-- Baris pesan kosong jika seluruh alumni sudah memenuhi ambang 1,2x UMP -->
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
