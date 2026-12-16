<script setup>
/**
 * Komponen Indikator GU10 (Indikator 10): Status Pekerjaan Alumni & IKU 1 (F8).
 *
 * Jenis visualisasi:
 * - Grafik batang horizontal (Proporsi Universitas).
 * - Grafik batang bertumpuk 100% horizontal dengan legenda skala 1-5 (Komposisi Prodi).
 * - Opsi konfigurasi diagram Sankey cadangan (`sankeyOption`) untuk alur prodi ke status.
 *
 * Tab yang tersedia di AnalyticsTabbedContainer:
 * 1. Proporsi Universitas
 * 2. Komposisi Prodi
 *
 * Inti perhitungan:
 * Menyaring kategori status aktif (> 0 responden), menghitung persentase tiap status
 * per prodi (count / total * 100), menentukan urutan tumpukan ordinal 1-5, serta
 * menyediakan panel drill-down kontekstual (Pendidikan, Bekerja, Wiraswasta, Umum)
 * yang menyesuaikan kolom tabel berdasarkan kategori yang diklik.
 */
// Mengimpor computed (nilai turunan reaktif) dan ref dari Vue.
import { computed, ref } from 'vue';
// Mengimpor komponen kontainer tab analitik standar untuk merender grafik, tabel, dan kartu analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor helper palet, konfigurasi dasar ECharts, dan pemformat angka/teks dari modul bersama.
import {
    // Mengimpor palet skala warna ordinal 5 tingkat (indeks 0 merah hingga indeks 4 hijau tua).
    analyticsScalePalette,
    // Mengimpor fungsi opsi dasar ECharts (font, animasi, tooltip default).
    baseOption,
    // Mengimpor fungsi sanitasi HTML untuk mengamankan teks pada tooltip.
    escapeHtml,
    // Mengimpor pemformat angka ribuan lokal Indonesia.
    formatNumber,
    // Mengimpor pemformat persentase dengan simbol %.
    formatPercentage,
    // Mengimpor helper pembaca kategori standar dari objek record responden.
    recordCategory,
    // Mengimpor helper pembaca label kategori dari objek item seri.
    seriesLabel,
    // Mengimpor helper pembaca nilai jumlah responden dari objek item seri.
    seriesMetric,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data dari komponen induk.
const props = defineProps({
    // Objek data status pekerjaan F8 dari backend (series, prodi_series, records, summary).
    chart: { type: Object, default: () => ({}) },
    // Label status pekerjaan yang sedang diklik/dipilih untuk cross-filtering dan panel drill-down bawah.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap jika diteruskan oleh kontainer induk.
    heatmapMode: { type: String, default: 'count' },
    // Penanda status loading saat data sedang diambil.
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering dan reset filter.
const emit = defineEmits(['select', 'reset']);

// Mengambil array ringkasan jumlah dan persentase per status pekerjaan tingkat universitas.
const series = computed(() => props.chart?.series || []);
// Mengambil daftar catatan responden individu lengkap dengan detail perusahaan, usaha, atau studi lanjut.
const records = computed(() => props.chart?.records || []);
// Mengambil total responden valid dari summary backend, atau panjang records sebagai cadangan.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// Peta warna ordinal bersama Indikator 02: status paling positif memakai hijau tua dan status paling rendah memakai merah.
// Jika ingin mengganti warna status tertentu, ubah indeks analyticsScalePalette atau ganti dengan kode hex di baris terkait.
const statusColorMap = {
    // Hijau Tua (#1E6B37) untuk status Bekerja.
    'Bekerja': analyticsScalePalette[4],
    // Hijau Muda (#5EBA7D) untuk status Wiraswasta.
    'Wiraswasta': analyticsScalePalette[3],
    // Kuning Emas (#FACC15) untuk status Melanjutkan pendidikan.
    'Melanjutkan pendidikan': analyticsScalePalette[2],
    // Oranye (#EA580C) untuk status Sedang mencari kerja.
    'Sedang mencari kerja': analyticsScalePalette[1],
    // Merah (#B91C1C) untuk status Belum memungkinkan bekerja.
    'Belum memungkinkan bekerja': analyticsScalePalette[0],
};

// Fungsi helper untuk mengambil warna batang dan legenda sesuai label status (fallback ke slate #475569).
const getStatusColor = (label) => statusColorMap[label] || '#475569';

// Peta urutan eksplisit untuk menjaga posisi tumpukan (stack) dari status terendah (1) menuju paling terserap (5).
const statusStackOrderMap = {
    'Belum memungkinkan bekerja': 1,
    'Sedang mencari kerja': 2,
    'Melanjutkan pendidikan': 3,
    'Wiraswasta': 4,
    'Bekerja': 5,
};

// Fungsi helper untuk mengambil nomor urut tumpukan grafik stacked bar berdasarkan label status.
const getStatusStackOrder = (label) => statusStackOrderMap[label] || 99;

// Komponen ECharts `graphic` berupa legenda skala vertikal 1-5 di sisi kanan grafik Komposisi Prodi.
// Menyamakan pola baca legenda skala vertikal dengan Indikator 02.
const employmentStatusScaleLegend = [{
    // Grup kontainer elemen grafis yang ditempatkan di kanan tengah area kanvas.
    type: 'group',
    right: 18,
    top: 'middle',
    children: [
        // Judul vertikal "Status pekerjaan" yang diputar 90 derajat di sisi paling kiri legenda.
        {
            type: 'text',
            left: 0,
            top: 112,
            rotation: -Math.PI / 2,
            style: {
                text: 'Status pekerjaan',
                fill: '#0F172A',
                font: 'bold 11px Inter, sans-serif',
                textAlign: 'center',
            },
        },
        // Angka skala 5 dan kotak warna + label untuk status 'Bekerja'.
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
            style: { fill: analyticsScalePalette[4], stroke: '#1E293B', lineWidth: 1 },
        },
        {
            type: 'text',
            left: 58,
            top: 15,
            style: { text: 'Bekerja', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
        },
        // Angka skala 4 dan kotak warna + label untuk status 'Wiraswasta'.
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
            style: { fill: analyticsScalePalette[3], stroke: '#1E293B', lineWidth: 1 },
        },
        {
            type: 'text',
            left: 58,
            top: 59,
            style: { text: 'Wiraswasta', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
        },
        // Angka skala 3 dan kotak warna + label untuk status 'Lanjut studi'.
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
            style: { fill: analyticsScalePalette[2], stroke: '#1E293B', lineWidth: 1 },
        },
        {
            type: 'text',
            left: 58,
            top: 103,
            style: { text: 'Lanjut studi', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
        },
        // Angka skala 2 dan kotak warna + label untuk status 'Mencari kerja'.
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
            style: { fill: analyticsScalePalette[1], stroke: '#1E293B', lineWidth: 1 },
        },
        {
            type: 'text',
            left: 58,
            top: 147,
            style: { text: 'Mencari kerja', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
        },
        // Angka skala 1 dan kotak warna + label untuk status 'Belum memungkinkan'.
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
            style: { fill: analyticsScalePalette[0], stroke: '#1E293B', lineWidth: 1 },
        },
        {
            type: 'text',
            left: 58,
            top: 191,
            style: { text: 'Belum memungkinkan', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
        },
    ],
}];

// Kamus deskripsi makna persentase untuk setiap kategori status pekerjaan (IKU 1) pada tooltip dan kartu ringkasan.
const statusMeaningMap = {
    'Bekerja': 'Persentase alumni yang telah terserap di dunia kerja sebagai profesional, pegawai, atau karyawan swasta/BUMN/pemerintah.',
    'Wiraswasta': 'Persentase alumni yang mendirikan usaha mandiri, merintis startup teknologi, atau mengembangkan usaha milik keluarga.',
    'Melanjutkan pendidikan': 'Persentase alumni yang memutuskan melanjutkan studi formal ke jenjang lebih tinggi (Magister/S2, Doktoral/S3, atau Pendidikan Profesi/Spesialis).',
    'Sedang mencari kerja': 'Persentase alumni yang saat ini aktif dalam proses pencarian pekerjaan dan mengirimkan lamaran ke berbagai instansi/perusahaan.',
    'Belum memungkinkan bekerja': 'Persentase alumni yang untuk sementara waktu belum memungkinkan bekerja karena fokus keluarga, kesehatan, atau jeda persiapan karir.',
};

// Fungsi helper untuk mengambil kalimat penjelasan makna kategori status pekerjaan.
const getStatusMeaning = (label) => statusMeaningMap[label] || `Proporsi alumni dengan kategori aktivitas ${label}.`;

// -----------------------------------------------------------------------------
// 1. BAR CHART: Proporsi Status Pekerjaan Universitas (Horizontal Bar)
// Hanya menampilkan kategori yang memiliki isi (>0 responden) sesuai arahan pengguna.
// -----------------------------------------------------------------------------
// Menyaring kategori status pekerjaan yang memiliki jumlah > 0 lalu mengurutkan naik agar kategori terbanyak di paling atas.
const activeSeries = computed(() => {
    return series.value
        .filter((item) => seriesMetric(item) > 0)
        .sort((a, b) => seriesMetric(a) - seriesMetric(b));
});

// Konfigurasi ECharts grafik batang horizontal untuk proporsi status pekerjaan tingkat universitas.
const barOption = computed(() => {
    // Daftar seri aktif yang sudah difilter dan diurutkan.
    const list = activeSeries.value;
    // Memetakan setiap status menjadi objek batang lengkap dengan warna dari statusColorMap dan status seleksi.
    const data = list.map((item) => {
        // Mengambil label status pekerjaan.
        const label = seriesLabel(item);
        // Mengambil jumlah alumni pada status tersebut.
        const count = seriesMetric(item);
        // Mengecek apakah status ini sedang dipilih (atau tidak ada filter aktif).
        const selected = !props.selectedLabel || props.selectedLabel === label;
        // Mengembalikan objek titik data batang ECharts.
        return {
            // Nama status di sumbu Y.
            name: label,
            // Panjang batang (jumlah alumni).
            value: count,
            // Persentase responden untuk label kanan dan tooltip.
            percentage: item.percentage || 0,
            // Gaya visual batang individual.
            itemStyle: {
                // Warna batang mengikuti pemetaan semantik di statusColorMap; ubah di statusColorMap jika ingin mengganti warna.
                color: getStatusColor(label),
                // Opasitas penuh (1) jika aktif, redup (0.22) jika status lain sedang dipilih.
                opacity: selected ? 1 : 0.22,
                // Membulatkan sudut kanan batang sebesar 4px.
                borderRadius: [0, 4, 4, 0],
            },
        };
    });

    // Menghitung tinggi kanvas dinamis; ubah angka minimum (300) atau pengali baris (48) untuk mengatur tinggi grafik.
    const chartHeight = Math.max(300, data.length * 48 + 60);

    // Mengembalikan objek konfigurasi lengkap ECharts.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah responden valid.
        ...baseOption(validResponses.value),
        // Margin area plot grafik; ubah left/right/top/bottom jika label status atau angka kanan terpotong.
        grid: {
            left: 20,
            right: 110,
            top: 24,
            bottom: 36,
            containLabel: true,
        },
        // Sumbu X (horizontal): skala nilai numerik jumlah alumni.
        xAxis: {
            type: 'value',
            name: 'Jumlah Alumni',
            nameLocation: 'middle',
            nameGap: 24,
            axisLabel: { color: '#64748B', fontSize: 11 },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar nama kategori status pekerjaan.
        yAxis: {
            type: 'category',
            data: data.map((d) => d.name),
            axisLabel: {
                width: 220,
                overflow: 'break',
                fontSize: 11,
                lineHeight: 14,
                color: '#334155',
                fontWeight: 500,
            },
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Tooltip HTML menampilkan persentase, jumlah alumni, dan keterangan makna status IKU 1.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const item = data[params[0]?.dataIndex];
                if (!item) return '';
                const meaning = getStatusMeaning(item.name);
                return `
                    <div style="font-family: inherit; font-size: 12px; line-height: 1.5; min-width: 220px; max-width: 320px;">
                        <div style="font-weight: 700; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 6px; color: #0F172A; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                            <span>${escapeHtml(item.name)}</span>
                            <span style="font-size: 13px; font-weight: 800; color: #0D542B;">${formatPercentage(item.percentage)}</span>
                        </div>
                        <div style="color: #334155; margin-bottom: 2px;">
                            Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong> (dari total ${formatNumber(validResponses.value, 0)} responden valid)
                        </div>
                        <div style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed #E2E8F0; font-size: 11px; color: #475569; line-height: 1.45;">
                            <strong style="color: #0D542B;">Keterangan:</strong> ${escapeHtml(meaning)}
                        </div>
                    </div>
                `;
            },
        },
        // Seri batang horizontal tunggal dengan label jumlah dan persentase di ujung kanan batang.
        series: [{
            name: 'Jumlah Alumni',
            type: 'bar',
            // Ketebalan maksimum batang (24px); ubah angka ini untuk menebalkan atau menipiskan batang.
            barMaxWidth: 24,
            data,
            label: {
                show: true,
                position: 'right',
                distance: 8,
                formatter: ({ data }) => `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})`,
                fontSize: 11,
                fontWeight: 700,
                color: '#0F172A',
            },
        }],
        // Tinggi kanvas dinamis untuk pembungkus grafik.
        _dynamicHeight: chartHeight,
    };
});

// Menyusun kolom dan baris tabel ringkasan proporsi status pekerjaan tingkat universitas.
const barTable = computed(() => ({
    columns: [
        { key: 'status', label: 'Status Aktivitas Alumni' },
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    rows: activeSeries.value.map((item) => ({
        status: seriesLabel(item),
        count: formatNumber(seriesMetric(item), 0),
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// -----------------------------------------------------------------------------
// 2. STACKED BAR: Komposisi Status per Program Studi (Dilengkapi n & %)
// -----------------------------------------------------------------------------
// Mengambil daftar unik nama program studi dari catatan responden.
const prodis = computed(() => [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))]);
// Mengambil distribusi status per program studi yang sudah diagregasi oleh backend.
const prodiSeries = computed(() => props.chart?.prodi_series || []);
// Alias referensi data agregat status pekerjaan per program studi.
const prodiStatusSeries = prodiSeries;
// Menyusun daftar kategori status yang tersedia dengan urutan tetap dari risiko tertinggi (merah) ke serapan tertinggi (hijau).
const statusCategories = computed(() => {
    const statusOrder = [
        'Belum memungkinkan bekerja',
        'Sedang mencari kerja',
        'Melanjutkan pendidikan',
        'Wiraswasta',
        'Bekerja',
    ];
    const available = new Set(series.value.map((item) => item.label));

    return statusOrder.filter((label) => available.has(label));
});

// Konfigurasi ECharts grafik batang bertumpuk 100% horizontal untuk komposisi status per program studi.
const stackedOption = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Daftar kategori status terurut dari terendah ke tertinggi.
    const cats = statusCategories.value;

    // Peta total responden tiap program studi (dari backend prodiStatusSeries atau hitung manual dari records).
    const prodiTotals = Object.fromEntries(listProdis.map((p) => [
        p,
        prodiStatusSeries.value.find((item) => item.prodi === p)?.total
            ?? records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length,
    ]));

    // Membentuk satu seri batang bertumpuk untuk setiap kategori status pekerjaan.
    const seriesList = cats.map((cat) => {
        // Menyusun data persentase per program studi untuk kategori status ini.
        const catData = listProdis.map((prodi) => {
            // Mengambil item agregat backend jika tersedia untuk pasangan (prodi, status).
            const backendItem = prodiStatusSeries.value.find((item) => item.prodi === prodi)?.items?.find((item) => item.label === cat);
            // Menghitung jumlah alumni pada prodi dan kategori terkait (fallback ke filter records).
            const count = backendItem?.count ?? records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            // Menghindari pembagian nol dengan batas minimum 1.
            const total = Math.max(prodiTotals[prodi], 1);
            // Rumus persentase komposisi prodi: (count / total) * 100 dibulatkan 1 desimal.
            const pct = backendItem?.percentage ?? Number(((count / total) * 100).toFixed(1));
            return {
                value: pct,
                count,
                total,
                prodi,
                category: cat,
            };
        });

        // Mengecek apakah kategori status ini sedang dipilih (atau belum ada filter aktif).
        const selected = !props.selectedLabel || props.selectedLabel === cat;

        // Mengembalikan konfigurasi seri batang bertumpuk untuk status ini.
        return {
            name: cat,
            type: 'bar',
            stack: 'total',
            // Menjaga urutan tumpukan konsisten sesuai peta statusStackOrderMap.
            stackOrder: getStatusStackOrder(cat),
            // Ketebalan maksimum batang (28px); ubah angka ini untuk mengatur ketebalan batang.
            barMaxWidth: 28,
            // Label persentase di dalam segmen batang (ditampilkan jika persentase >= 2%).
            label: {
                show: true,
                position: 'inside',
                formatter: (params) => {
                    return params.value >= 2 ? `${formatNumber(params.value, 1)}%` : '';
                },
                fontSize: 10,
                // Menggunakan teks gelap di atas warna kuning emas 'Melanjutkan pendidikan' agar tetap terbaca jelas.
                color: cat === 'Melanjutkan pendidikan' ? '#1E293B' : '#FFFFFF',
                fontWeight: 600,
            },
            // Gaya visual segmen batang: warna dari statusColorMap dengan border putih 1px antar-segmen.
            itemStyle: {
                color: getStatusColor(cat),
                opacity: selected ? 1 : 0.22,
                borderColor: '#FFFFFF',
                borderWidth: 1,
            },
            data: catData,
        };
    });

    // Label sumbu Y menampilkan nama program studi beserta jumlah sampel responden `(n=...)`.
    const labels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Mengembalikan objek konfigurasi lengkap ECharts stacked bar.
    return {
        // Mewarisi opsi dasar ECharts.
        ...baseOption(validResponses.value),
        // Palet tema mengikuti urutan seri aktual agar kategori tetap berwarna sama saat filter menghilangkan kategori lain.
        themePalette: cats.map((category) => getStatusColor(category)),
        // Legenda bawaan ECharts dimatikan karena digantikan legenda skala vertikal `graphic` di kanan.
        legend: {
            show: false,
        },
        // Margin area plot; right: 244 menyediakan ruang cukup untuk legenda skala vertikal di kanan.
        grid: { left: 24, right: 244, top: 24, bottom: 32, containLabel: true },
        // Sumbu X (horizontal): skala 0% sampai 100% dengan garis bantu putus-putus.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            axisLabel: { formatter: '{value}%', color: '#64748B', fontSize: 11 },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar program studi dari atas ke bawah.
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            axisLabel: {
                color: '#334155',
                fontSize: 11,
                width: 200,
                overflow: 'truncate',
            },
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Tooltip HTML menampilkan nama prodi, persentase, status, jumlah alumni, dan keterangan makna status.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                const meaning = getStatusMeaning(data.category);
                return `
                    <div style="font-family: inherit; font-size: 12px; line-height: 1.5; min-width: 240px; max-width: 340px;">
                        <div style="font-weight: 700; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 6px; color: #0F172A; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                            <span>${escapeHtml(data.prodi)}</span>
                            <span style="font-size: 13px; font-weight: 800; color: #0D542B;">${data.value}%</span>
                        </div>
                        <div style="color: #334155; margin-bottom: 2px;">
                            Status: <strong>${escapeHtml(data.category)}</strong>
                        </div>
                        <div style="color: #475569; margin-bottom: 4px;">
                            Jumlah: <strong>${data.count} alumni</strong> (dari total ${data.total} responden di prodi ini)
                        </div>
                        <div style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed #E2E8F0; font-size: 11px; color: #475569; line-height: 1.45;">
                            <strong style="color: #0D542B;">Keterangan Persentase:</strong> ${data.value}% responden ${escapeHtml(data.prodi)} tercatat berstatus ${escapeHtml(data.category).toLowerCase()}. ${escapeHtml(meaning)}
                        </div>
                    </div>
                `;
            },
        },
        // Menempelkan legenda skala vertikal 1-5 di sisi kanan grafik.
        graphic: employmentStatusScaleLegend,
        // Daftar seri batang bertumpuk per status pekerjaan.
        series: seriesList,
    };
});

// Menyusun data tabel tabulasi komposisi status pekerjaan per program studi.
const stackedTable = computed(() => ({
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Total Responden (n)', align: 'right' },
        { key: 'bekerja', label: 'Bekerja', align: 'right' },
        { key: 'wiraswasta', label: 'Wiraswasta', align: 'right' },
        { key: 'studi', label: 'Lanjut Studi', align: 'right' },
        { key: 'lainnya', label: 'Lainnya / Mencari', align: 'right' },
    ],
    // Menggunakan prodiStatusSeries backend jika tersedia; jika tidak, menghitung agregat manual dari records.
    rows: prodiStatusSeries.value.length > 0
        ? prodiStatusSeries.value.map((item) => {
            // Helper pembaca jumlah responden per label status dari item prodi.
            const getCount = (label) => item.items.find((status) => status.label === label)?.count || 0;
            // Mengambil jumlah masing-masing kategori utama dan sisa kategori lainnya.
            const countBek = getCount('Bekerja');
            const countWir = getCount('Wiraswasta');
            const countStu = getCount('Melanjutkan pendidikan');
            const countLain = Math.max(0, item.total - countBek - countWir - countStu);

            // Rumus persentase masing-masing status terhadap total responden prodi.
            const pctBek = item.total > 0 ? (countBek / item.total) * 100 : 0;
            const pctWir = item.total > 0 ? (countWir / item.total) * 100 : 0;
            const pctStu = item.total > 0 ? (countStu / item.total) * 100 : 0;
            const pctLain = item.total > 0 ? (countLain / item.total) * 100 : 0;

            return {
                prodi: item.prodi,
                total: formatNumber(item.total, 0),
                bekerja: `${countBek} (${formatPercentage(pctBek)})`,
                wiraswasta: `${countWir} (${formatPercentage(pctWir)})`,
                studi: `${countStu} (${formatPercentage(pctStu)})`,
                lainnya: `${countLain} (${formatPercentage(pctLain)})`,
            };
        })
        : prodis.value.map((prodi) => {
        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const total = rows.length;
        const countBek = rows.filter((r) => recordCategory(r) === 'Bekerja').length;
        const countWir = rows.filter((r) => recordCategory(r) === 'Wiraswasta').length;
        const countStu = rows.filter((r) => recordCategory(r) === 'Melanjutkan pendidikan').length;
        const countOth = total - (countBek + countWir + countStu);

        return {
            prodi,
            total: formatNumber(total, 0),
            bekerja: `${countBek} (${formatPercentage(total ? (countBek / total) * 100 : 0)})`,
            wiraswasta: `${countWir} (${formatPercentage(total ? (countWir / total) * 100 : 0)})`,
            studi: `${countStu} (${formatPercentage(total ? (countStu / total) * 100 : 0)})`,
            lainnya: `${countOth} (${formatPercentage(total ? (countOth / total) * 100 : 0)})`,
        };
        }),
}));

// -----------------------------------------------------------------------------
// 3. SANKEY DIAGRAM: Aliran Program Studi ke Status Pekerjaan (Rapi & Bebas Clipping)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts diagram Sankey untuk memetakan aliran alumni dari program studi ke status pekerjaan.
const sankeyOption = computed(() => {
    const prodiNames = prodis.value;
    const catNames = statusCategories.value;

    // Menyusun simpul (nodes): simpul prodi berwarna hijau UKDW (#0D542B) dan simpul status mengikuti statusColorMap.
    const nodes = [
        ...prodiNames.map((name) => ({ name, itemStyle: { color: '#0D542B' } })),
        ...catNames.map((name) => ({ name, itemStyle: { color: getStatusColor(name) } })),
    ];

    // Menyusun garis aliran (links) antara tiap prodi dan status pekerjaan yang memiliki jumlah > 0.
    const links = [];
    prodiNames.forEach((prodi) => {
        catNames.forEach((cat) => {
            const count = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            if (count > 0) {
                links.push({
                    source: prodi,
                    target: cat,
                    value: count,
                    lineStyle: {
                        color: getStatusColor(cat),
                        opacity: 0.35,
                    },
                });
            }
        });
    });

    return {
        ...baseOption(validResponses.value),
        tooltip: {
            trigger: 'item',
            formatter: ({ data }) => {
                if (data.source && data.target) {
                    return `<strong>${escapeHtml(data.source)} &rarr; ${escapeHtml(data.target)}</strong><br>Jumlah: <strong>${formatNumber(data.value, 0)} alumni</strong>`;
                }
                return `<strong>${escapeHtml(data.name)}</strong>`;
            },
        },
        series: [{
            type: 'sankey',
            layout: 'none',
            left: 20,
            right: 180,
            top: 24,
            bottom: 24,
            nodeWidth: 18,
            nodeGap: 16,
            draggable: false,
            emphasis: { focus: 'adjacency' },
            data: nodes,
            links,
            label: {
                position: 'right',
                color: '#334155',
                fontSize: 11,
                fontWeight: 600,
            },
            lineStyle: {
                curveness: 0.5,
            },
        }],
    };
});

// Data tabel untuk tampilan Sankey yang merujuk ke tabel komposisi program studi.
const sankeyTable = computed(() => stackedTable.value);

// Kamus analisis dinamis untuk memperbarui kartu ringkasan saat pengguna mengarahkan kursor (hover) atau mengklik segmen status.
const donutAnalysisMap = computed(() => {
    const map = {};
    series.value.forEach((item) => {
        const label = seriesLabel(item);
        const count = seriesMetric(item);
        const pct = item.percentage || 0;
        const total = validResponses.value;
        const meaning = getStatusMeaning(label);

        map[label] = {
            title: `Kilas Kategori · ${label}`,
            statusBadge: `${formatPercentage(pct)} (${formatNumber(count, 0)} Alumni)`,
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: `Sebanyak ${formatPercentage(pct)} atau ${formatNumber(count, 0)} dari ${formatNumber(total, 0)} alumni responden valid berstatus ${label}.`,
            detail: `${meaning} Klik pada segmen untuk melihat daftar rincian alumni pada kategori ini.`,
        };
    });
    return map;
});

// Menyusun konfigurasi daftar tab tampilan (views) untuk kontainer terpadu AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Kunci unik tab pertama (Proporsi Universitas).
        key: 'proportion',
        chartType: 'horizontal_bar',
        tabLabel: 'Proporsi Universitas',
        title: 'Proporsi status pekerjaan universitas',
        description: 'Distribusi status alumni (Bekerja, Melanjutkan Pendidikan, Wiraswasta, dan Mencari Kerja) tingkat universitas.',
        option: barOption.value,
        tableData: barTable.value,
        // Tinggi kanvas dinamis; ubah angka di baris ini untuk mengatur tinggi grafik Proporsi Universitas.
        height: Math.max(300, activeSeries.value.length * 48 + 60),
        analysis: {
            title: 'Kilas Capaian Keterserapan Alumni (IKU 1)',
            statusBadge: 'Keterserapan Utama',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: activeSeries.value[activeSeries.value.length - 1]?.label
                ? `Sebagian besar lulusan UKDW telah terserap di dunia kerja dengan status ${activeSeries.value[activeSeries.value.length - 1].label} sebesar ${formatPercentage(activeSeries.value[activeSeries.value.length - 1].percentage)} (${activeSeries.value[activeSeries.value.length - 1].count} alumni).`
                : 'Data status pekerjaan terdata lengkap.',
            detail: 'Kombinasi alumni yang berstatus bekerja, wiraswasta, dan melanjutkan studi pascasarjana menjadi pilar utama pemenuhan Indikator Kinerja Utama (IKU 1) Universitas Kristen Duta Wacana.',
        },
        // Peta narasi per kategori untuk pembaruan kartu ringkasan interaktif saat hover/klik.
        analysisMap: donutAnalysisMap.value,
    },
    {
        // Kunci unik tab kedua (Komposisi per Program Studi).
        key: 'stacked',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Komposisi Prodi',
        title: 'Komposisi status pekerjaan per program studi',
        description: 'Perbandingan distribusi persentase dan jumlah responden (n) status pekerjaan di setiap jurusan.',
        option: stackedOption.value,
        tableData: stackedTable.value,
        // Tinggi kanvas dinamis sesuai jumlah prodi; ubah angka di baris ini untuk mengubah tinggi grafik stacked bar.
        height: Math.max(380, prodis.value.length * 36 + 120),
        analysis: {
            title: 'Kilas Keterserapan Antarprogram Studi',
            statusBadge: 'Sebaran Jurusan',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: `Tercatat variasi komposisi serapan alumni pada ${prodis.value.length} program studi yang berpartisipasi.`,
            detail: (() => {
                // Mengagregasi data per prodi dari backend atau menghitung manual dari records.
                const rows = prodiSeries.value.length > 0
                    ? prodiSeries.value
                    : prodis.value.map((prodi) => {
                        const rList = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
                        return {
                            prodi,
                            total: rList.length,
                            items: [
                                { label: 'Bekerja', count: rList.filter((r) => recordCategory(r) === 'Bekerja').length },
                                { label: 'Wiraswasta', count: rList.filter((r) => recordCategory(r) === 'Wiraswasta').length },
                            ],
                        };
                    });
                if (rows.length === 0) return 'Data komposisi status pekerjaan per program studi sedang dimuat.';
                // Menghitung persentase bekerja dan wiraswasta tiap prodi untuk mencari capaian tertinggi.
                const withPct = rows.map((p) => {
                    const total = p.total || 1;
                    const bek = p.items?.find((i) => i.label === 'Bekerja')?.count || 0;
                    const wir = p.items?.find((i) => i.label === 'Wiraswasta')?.count || 0;
                    return { prodi: p.prodi, total, bekPct: (bek / total) * 100, wirPct: (wir / total) * 100 };
                });
                // Menentukan prodi dengan persentase bekerja tertinggi dan wiraswasta tertinggi.
                const highestBek = [...withPct].sort((a, b) => b.bekPct - a.bekPct)[0];
                const highestWir = [...withPct].sort((a, b) => b.wirPct - a.wirPct)[0];
                return `Sebaran memperlihatkan karakteristik serapan tiap program studi, dengan proporsi alumni bekerja tertinggi di ${highestBek?.prodi || '-'} (${formatPercentage(highestBek?.bekPct || 0)}) dan wirausaha tertinggi di ${highestWir?.prodi || '-'} (${formatPercentage(highestWir?.wirPct || 0)}). Klik segmen batang untuk meninjau rincian alumni.`;
            })(),
        },
    },
]);

// -----------------------------------------------------------------------------
// DRILL-DOWN CERDAS KONTEKSTUAL (Ketika Pengguna Mengeklik Kategori Tertentu)
// -----------------------------------------------------------------------------
// Menyaring daftar catatan responden sesuai label status pekerjaan yang sedang dipilih pengguna.
const activeFilteredRecords = computed(() => {
    if (!props.selectedLabel) return [];
    return records.value.filter((r) => recordCategory(r) === props.selectedLabel);
});

// Menentukan mode kolom tabel drill-down (pendidikan, wiraswasta, bekerja, atau umum) berdasarkan label kategori terpilih.
const drillDownType = computed(() => {
    const lbl = String(props.selectedLabel || '').toLowerCase();
    if (lbl.includes('pendidikan') || lbl.includes('studi')) return 'pendidikan';
    if (lbl.includes('wira')) return 'wiraswasta';
    if (lbl.includes('bekerja')) return 'bekerja';
    return 'umum';
});
</script>

<template>
    <!-- Pembungkus vertikal untuk kontainer grafik tab dan panel tabel drill-down di bawahnya -->
    <div class="space-y-6">
        <!-- Kontainer tab terpadu (AnalyticsTabbedContainer): merender header & switcher tab, kartu ringkasan Kilas Indikator, area grafik ECharts, dan tab Tabel Data -->
        <!-- Event @select meneruskan kategori yang diklik ke komponen induk sehingga selectedLabel aktif dan memunculkan panel drill-down -->
        <!-- Event @reset menghapus seleksi kategori aktif -->
        <AnalyticsTabbedContainer
            :views="views"
            :rows="records"
            :selected-label="selectedLabel"
            :loading="loading"
            indicator-badge="Indikator 10"
            @select="emit('select', $event)"
            @reset="emit('reset')"
        />

        <!-- Panel Drill-Down Kontekstual Kaya Data (Muncul Mulus Saat Kategori Diklik) -->
        <!-- Tampil hanya ketika selectedLabel terisi dan ada minimal 1 record alumni yang cocok -->
        <div
            v-if="selectedLabel && activeFilteredRecords.length > 0"
            class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs transition-all"
        >
            <!-- Header panel drill-down berisi lencana kategori aktif, jumlah alumni, deskripsi kontekstual, dan tombol Tutup Profil -->
            <div class="flex flex-col gap-2 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <!-- Lencana status terpilih berwarna hijau UKDW (#0D542B) -->
                        <span class="rounded bg-[#0D542B] px-2.5 py-0.5 text-xs font-bold text-white">
                            Profil Rincian: {{ selectedLabel }}
                        </span>
                        <!-- Jumlah total alumni pada kategori yang dipilih -->
                        <span class="text-xs font-semibold text-slate-500">
                            {{ activeFilteredRecords.length }} alumni terdata
                        </span>
                    </div>
                    <!-- Penjelasan isi tabel menyesuaikan mode drillDownType -->
                    <p class="mt-1 text-xs text-slate-600">
                        <template v-if="drillDownType === 'pendidikan'">
                            Daftar perguruan tinggi tujuan, program studi lanjutan, dan jenjang pendidikan alumni yang melanjutkan studi.
                        </template>
                        <template v-else-if="drillDownType === 'bekerja'">
                            Daftar sebaran perusahaan, posisi/jabatan, provinsi lokasi kerja, dan sektor instansi alumni bekerja.
                        </template>
                        <template v-else-if="drillDownType === 'wiraswasta'">
                            Daftar rincian unit bisnis, startup, usaha mandiri, dan jabatan yang dijalankan alumni wiraswasta.
                        </template>
                        <template v-else>
                            Daftar rincian alumni pada kategori {{ selectedLabel }}.
                        </template>
                    </p>
                </div>
                <!-- Tombol Tutup Profil memancarkan event @reset untuk menutup panel drill-down dan mengembalikan sorotan grafik -->
                <button
                    type="button"
                    class="rounded border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    @click="emit('reset')"
                >
                    Tutup Profil
                </button>
            </div>

            <!-- TABEL 1: DRILL-DOWN PENDIDIKAN LANJUT -->
            <!-- Ditampilkan ketika kategori terpilih adalah Melanjutkan pendidikan -->
            <div v-if="drillDownType === 'pendidikan'" class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5">Alumni</th>
                            <th class="px-3 py-2.5">Prodi Asal UKDW</th>
                            <th class="px-3 py-2.5">Perguruan Tinggi Lanjut</th>
                            <th class="px-3 py-2.5">Prodi Lanjut</th>
                            <th class="px-3 py-2.5 text-center">Jenjang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr v-for="r in activeFilteredRecords" :key="r.biodata_id" class="hover:bg-slate-50/80">
                            <td class="px-3 py-2 font-semibold">
                                {{ r.nama }}
                                <span class="block text-[10px] text-slate-400 font-normal">NIM: {{ r.nim }}</span>
                            </td>
                            <td class="px-3 py-2">{{ r.nama_prodi }}</td>
                            <td class="px-3 py-2 font-medium text-slate-900">{{ r.study_univ || 'UKDW / Perguruan Tinggi Mitra' }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ r.study_prodi || '-' }}</td>
                            <td class="px-3 py-2 text-center">
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700">
                                    {{ r.study_jenjang || '-' }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- TABEL 2: DRILL-DOWN BEKERJA (Perusahaan & Lokasi) -->
            <!-- Ditampilkan ketika kategori terpilih adalah Bekerja -->
            <div v-else-if="drillDownType === 'bekerja'" class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5">Alumni</th>
                            <th class="px-3 py-2.5">Prodi Asal</th>
                            <th class="px-3 py-2.5">Nama Perusahaan / Instansi</th>
                            <th class="px-3 py-2.5">Posisi / Jabatan</th>
                            <th class="px-3 py-2.5">Provinsi Penempatan</th>
                            <th class="px-3 py-2.5">Sektor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr v-for="r in activeFilteredRecords" :key="r.biodata_id" class="hover:bg-slate-50/80">
                            <td class="px-3 py-2 font-semibold">
                                {{ r.nama }}
                                <span class="block text-[10px] text-slate-400 font-normal">NIM: {{ r.nim }}</span>
                            </td>
                            <td class="px-3 py-2">{{ r.nama_prodi }}</td>
                            <td class="px-3 py-2 font-bold text-[#0D542B]">{{ r.nama_perusahaan || '-' }}</td>
                            <td class="px-3 py-2 text-slate-700">{{ r.posisi_jabatan || '-' }}</td>
                            <td class="px-3 py-2 text-slate-600">
                                <span class="rounded bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-[#0D542B]">
                                    {{ r.workplace_nama_provinsi || '-' }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-[11px] text-slate-500">{{ r.workplace_type || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- TABEL 3: DRILL-DOWN WIRASWASTA (Usaha & Peran) -->
            <!-- Ditampilkan ketika kategori terpilih adalah Wiraswasta -->
            <div v-else-if="drillDownType === 'wiraswasta'" class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5">Alumni</th>
                            <th class="px-3 py-2.5">Prodi Asal</th>
                            <th class="px-3 py-2.5">Nama Usaha / Startup</th>
                            <th class="px-3 py-2.5">Peran / Jabatan</th>
                            <th class="px-3 py-2.5">Provinsi Operasional</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr v-for="r in activeFilteredRecords" :key="r.biodata_id" class="hover:bg-slate-50/80">
                            <td class="px-3 py-2 font-semibold">
                                {{ r.nama }}
                                <span class="block text-[10px] text-slate-400 font-normal">NIM: {{ r.nim }}</span>
                            </td>
                            <td class="px-3 py-2">{{ r.nama_prodi }}</td>
                            <td class="px-3 py-2 font-bold text-amber-800">{{ r.nama_perusahaan || 'Usaha Mandiri Alumni' }}</td>
                            <td class="px-3 py-2">
                                <span class="rounded bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-900 border border-amber-200">
                                    {{ r.posisi_jabatan || 'Founder / Owner' }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-slate-600">{{ r.workplace_nama_provinsi || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- TABEL 4: DRILL-DOWN UMUM -->
            <!-- Ditampilkan untuk kategori status lainnya (misal Sedang mencari kerja atau Belum memungkinkan bekerja) -->
            <div v-else class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5">Alumni</th>
                            <th class="px-3 py-2.5">Prodi</th>
                            <th class="px-3 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr v-for="r in activeFilteredRecords" :key="r.biodata_id" class="hover:bg-slate-50/80">
                            <td class="px-3 py-2 font-semibold">{{ r.nama }} (NIM: {{ r.nim }})</td>
                            <td class="px-3 py-2">{{ r.nama_prodi }}</td>
                            <td class="px-3 py-2 font-medium">{{ r.status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
