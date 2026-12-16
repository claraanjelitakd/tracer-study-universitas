<script setup>
/**
 * Komponen Indikator GU16: Keselarasan Tingkat Pendidikan Sesuai Pekerjaan per Prodi (Vertical Match - F15).
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Tab "Vertical Match Garis": Grafik garis persentase keselarasan tingkat pendidikan yang sama per program studi.
 * 2. Tab "Komposisi Kualifikasi": Grafik batang bertumpuk 100% komposisi 4 kategori kualifikasi pendidikan per program studi.
 * (Tersedia pula konfigurasi pendukung matriks heatmap sebaran kualifikasi).
 *
 * Inti perhitungan:
 * - Rumus Vertical Match: (Jumlah alumni dengan tingkat pendidikan "Sama" atau "Setingkat" / Total Responden Prodi) x 100%.
 * - Proporsi sebaran 4 tingkat kualifikasi kerja (Setingkat lebih tinggi, Sama, Setingkat lebih rendah, Tidak perlu pendidikan tinggi).
 */
// Mengimpor helper computed dari Vue untuk menghitung properti turunan secara reaktif saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen kontainer tab yang membungkus grafik, tabel, dan kartu analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor palet warna skala, opsi dasar ECharts, dan helper pemformatan dari analyticsChartOptions.
import {
    analyticsScalePalette,
    baseOption,
    escapeHtml,
    formatNumber,
    formatPercentage,
    recordCategory,
    seriesLabel,
    seriesMetric,
} from '../analyticsChartOptions';

// Mendefinisikan props yang diterima dari komponen induk untuk indikator keselarasan tingkat pendidikan (F15).
const props = defineProps({
    // Objek data grafik dari backend (berisi series, prodi_series, records, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label kualifikasi yang sedang aktif dipilih user untuk menyorot segmen tertentu (cross-filtering).
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap (disiapkan untuk konsistensi antar-komponen kategori).
    heatmapMode: { type: String, default: 'count' },
    // Status loading boolean; jika true maka kontainer menampilkan skeleton pemuatan.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event emit ('select' saat elemen grafik diklik, 'reset' saat filter dikosongkan) ke induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array ringkasan kategori kualifikasi pendidikan tingkat universitas dari props.chart.series.
const series = computed(() => props.chart?.series || []);
// Mengambil array agregat per program studi yang sudah dihitung oleh backend pada props.chart.prodi_series.
const prodiSeries = computed(() => props.chart?.prodi_series || []);
// Mengambil daftar baris catatan responden individu dari props.chart.records untuk tabel detail atau fallback hitungan.
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah responden valid dari summary.answered_count atau panjang records.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// Mengambil daftar nama program studi unik dari prodiSeries backend, atau fallback dari records jika prodiSeries kosong.
const prodis = computed(() => (
    prodiSeries.value.length > 0
        ? prodiSeries.value.map((item) => item.prodi)
        : [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))]
));

// -----------------------------------------------------------------------------
// 1. BAR CHART: Vertical Match per Program Studi (Gambar 4.14 Laporan Resmi)
// -----------------------------------------------------------------------------
// Menghitung jumlah dan persentase alumni dengan tingkat pendidikan yang sama per prodi (dari backend atau fallback records).
const prodiVerticalMatchData = computed(() => {
    // Jika backend sudah mengirim prodi_series, langsung petakan metrik match_count, total, dan match_percentage.
    if (props.chart?.prodi_series) {
        return props.chart.prodi_series.map((item) => ({
            prodi: item.prodi,
            matches: Number(item.match_count || 0),
            total: Number(item.total || 0),
            percentage: Number(item.match_percentage || 0),
        }));
    }

    // Fallback: hitung manual di frontend dari records jika prodi_series tidak tersedia, lalu urutkan dari persentase tertinggi.
    return prodis.value.map((prodi) => {
        // Menyaring catatan alumni milik program studi ini.
        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        // Total responden di program studi ini.
        const total = rows.length;
        // Menghitung alumni yang menjawab tingkat pendidikan "sama" atau "setingkat" dengan pekerjaannya.
        const matches = rows.filter((r) => {
            const ans = String(recordCategory(r) || '').toLowerCase();
            return ans.includes('sama') || ans === 'setingkat';
        }).length;
        // Menghitung persentase dengan 1 angka desimal (hindari pembagian nol).
        const pct = total > 0 ? Number(((matches / total) * 100).toFixed(1)) : 0;

        // Mengembalikan objek ringkasan per program studi.
        return {
            prodi,
            matches,
            total,
            percentage: pct,
        };
    }).sort((a, b) => b.percentage - a.percentage);
});

// Konfigurasi ECharts untuk grafik garis persentase keselarasan tingkat pendidikan (Vertical Match) per program studi.
const verticalMatchOption = computed(() => {
    // Mengambil data persentase vertical match per prodi yang sudah disiapkan di atas.
    const list = prodiVerticalMatchData.value;
    // Menyusun label sumbu X dengan format 2 baris: nama prodi dan jumlah sampel (n=...).
    const labels = list.map((i) => `${i.prodi}\n(n=${i.total})`);

    // Mengembalikan objek konfigurasi ECharts untuk grafik garis.
    return {
        // Mewarisi konfigurasi dasar ECharts termasuk catatan total responden N.
        ...baseOption(validResponses.value),
        // Mengatur margin ruang kanvas grafik; bottom: 80 memberi ruang cukup untuk label prodi yang dimiringkan.
        grid: { left: 24, right: 36, top: 28, bottom: 80, containLabel: true },
        // Konfigurasi sumbu X (daftar program studi).
        xAxis: {
            // Tipe kategori untuk menampilkan nama-nama program studi.
            type: 'category',
            // Data label prodi beserta jumlah sampel (n=...).
            data: labels,
            // Gaya teks label prodi: dimiringkan 30 derajat agar tidak saling menumpuk.
            axisLabel: { color: '#334155', fontSize: 11, interval: 0, rotate: 30, lineHeight: 14 },
            // Warna garis sumbu X menggunakan slate terang (#CBD5E1).
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Konfigurasi sumbu Y (skala persentase 0% - 100%).
        yAxis: {
            // Tipe nilai numerik untuk persentase.
            type: 'value',
            // Judul sumbu Y.
            name: 'Persentase Tingkat Pendidikan Sama (%)',
            // Batas maksimal sumbu Y dikunci di 100% agar perbandingan antarprodi proporsional.
            max: 100,
            // Format angka sumbu Y ditambahkan simbol '%'.
            axisLabel: { formatter: '{value}%' },
            // Garis bantu horizontal putus-putus berwarna abu-abu lembut (#E2E8F0).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Konfigurasi tooltip saat kursor diarahkan ke titik prodi.
        tooltip: {
            // Mewarisi gaya dasar tooltip.
            ...baseOption().tooltip,
            // Pemicu berdasarkan sumbu ('axis') agar mudah memantau titik garis.
            trigger: 'axis',
            // Pemformat isi HTML tooltip dengan escapeHtml agar aman dari karakter HTML.
            formatter: (params) => {
                // Mengambil data prodi sesuai indeks titik yang disorot.
                const item = list[params[0]?.dataIndex ?? 0] || {};
                // Menampilkan nama prodi, persentase tingkat sama, dan rasio alumni.
                return `<strong>${escapeHtml(item.prodi)}</strong><br>Keselarasan Tingkat Sama: <strong>${item.percentage}%</strong><br>Jumlah alumni: <strong>${item.matches} dari ${item.total} responden</strong>`;
            },
        },
        // Seri grafik garis tunggal untuk tren persentase Tingkat Pendidikan Sama antarprodi.
        series: [{
            // Nama seri yang tampil di tooltip/internal ECharts.
            name: 'Tingkat Pendidikan Sama',
            // Tipe grafik garis ('line').
            type: 'line',
            // Array nilai persentase tiap prodi dari prodiVerticalMatchData.
            data: list.map((i) => i.percentage),
            // Warna titik simpul grafik: Hijau UKDW (#0D542B); ganti hex ini jika ingin mengubah warna titik.
            itemStyle: { color: '#0D542B' },
            // Gaya garis penghubung: tebal 3px dan berwarna Hijau UKDW (#0D542B); ubah width atau color di baris ini.
            lineStyle: { width: 3, color: '#0D542B' },
            // Bentuk penanda titik berupa lingkaran penuh.
            symbol: 'circle',
            // Ukuran diameter titik simpul (8px).
            symbolSize: 8,
            // Efek memperbesar titik 1.5x saat kursor diarahkan (hover).
            emphasis: { scale: 1.5 },
            // Label angka persentase yang tampil permanen di atas setiap titik garis.
            label: {
                // Aktifkan label angka di atas titik.
                show: true,
                // Posisi label tepat di atas titik simpul.
                position: 'top',
                // Warna teks label angka: Hijau UKDW (#0D542B).
                color: '#0D542B',
                // Cetak tebal agar persentase mudah terbaca.
                fontWeight: 'bold',
                // Ukuran huruf label angka (11px).
                fontSize: 11,
                // Tambahkan tanda '%' di belakang nilai angka.
                formatter: ({ value }) => `${value}%`,
            },
        }],
    };
});

// Data tabel ringkasan persentase dan jumlah alumni keselarasan vertikal per prodi.
const verticalMatchTable = computed(() => ({
    // Definisi kolom tabel: Program Studi, Persentase, dan Rasio Alumni Selaras.
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'percentageDisplay', label: 'Persentase Tingkat Sama (%)', align: 'right' },
        { key: 'countDisplay', label: 'Alumni Selaras / Total', align: 'right' },
    ],
    // Memetakan tiap prodi menjadi baris tabel yang sudah diformat.
    rows: prodiVerticalMatchData.value.map((i) => ({
        prodi: i.prodi,
        percentageDisplay: `${i.percentage}%`,
        countDisplay: `${i.matches} / ${i.total} alumni`,
    })),
}));

// -----------------------------------------------------------------------------
// 2. MATRIKS HEATMAP: Sebaran Kualifikasi per Program Studi (Mengadopsi Indikator 02)
// -----------------------------------------------------------------------------
// Mengambil daftar kategori kualifikasi pendidikan dari props.chart.series yang memiliki jumlah > 0.
const categories = computed(() => {
    // Prioritaskan kategori yang benar-benar memiliki responden agar kolom kosong tidak memenuhi grafik.
    const activeCats = series.value.filter((s) => seriesMetric(s) > 0).map((s) => s.label);
    // Jika semua 0, ambil daftar unik label kategori dari series.
    return activeCats.length > 0 ? activeCats : [...new Set(series.value.map((s) => s.label))];
});

// Mengolah data matriks 2 dimensi (prodi x kategori kualifikasi) untuk grafik heatmap dan tabelnya.
const heatmapData = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Daftar kategori kualifikasi untuk sumbu X.
    const cats = categories.value;
    // Peta total responden per prodi sebagai pembagi persentase.
    const prodiTotals = prodiSeries.value.length > 0
        ? Object.fromEntries(prodiSeries.value.map((p) => [p.prodi, p.total]))
        : Object.fromEntries(listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]));

    // Menyusun array sel koordinat [xIndex, yIndex, persentase] untuk seluruh kombinasi prodi dan kategori.
    const values = [];
    listProdis.forEach((prodi, yIndex) => {
        // Mencari data agregat backend untuk prodi ini jika tersedia.
        const backendProdi = prodiSeries.value.length > 0
            ? prodiSeries.value.find((item) => item.prodi === prodi)
            : null;

        // Iterasi setiap kategori kualifikasi pada sumbu X.
        cats.forEach((cat, xIndex) => {
            let count = 0;
            let total = 0;
            let pct = 0;

            if (backendProdi) {
                // Ambil jumlah dan persentase langsung dari hasil kalkulasi backend.
                const backendItem = backendProdi.items?.find((item) => item.label === cat);
                count = backendItem?.count || 0;
                pct = backendItem?.percentage || 0;
                total = backendProdi.total || 0;
            } else {
                // Hitung manual dari records jika agregat backend tidak ada.
                count = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
                total = Math.max(prodiTotals[prodi] || 0, 1);
                pct = Number(((count / total) * 100).toFixed(1));
            }

            // Simpan koordinat dan metadata sel untuk tooltip serta tabel.
            values.push({
                value: [xIndex, yIndex, pct],
                prodi,
                category: cat,
                count,
                total,
            });
        });
    });

    // Cari persentase tertinggi (minimal 10) untuk menentukan batas atas skala warna visualMap.
    const maxPct = Math.max(...values.map((v) => v.value[2]), 10);

    // Kembalikan array sel matriks, nilai maksimum, dan peta total prodi.
    return { values, maxPct, prodiTotals };
});

// Konfigurasi ECharts untuk grafik heatmap sebaran kualifikasi pendidikan antarprodi.
const heatmapOption = computed(() => {
    // Mengambil data matriks yang sudah dihitung pada heatmapData.
    const { values, maxPct, prodiTotals } = heatmapData.value;
    // Daftar kategori kualifikasi untuk label sumbu X di bagian atas.
    const cats = categories.value;
    // Daftar program studi untuk label sumbu Y.
    const listProdis = prodis.value;
    // Format label sumbu Y dengan tambahan jumlah sampel (n=...).
    const yLabels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Mengembalikan objek konfigurasi heatmap ECharts.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(records.value.length),
        // Mengatur margin kanvas: top: 75 memberi ruang label X di atas, right: 120 memberi ruang legenda visualMap di kanan.
        grid: { left: 24, right: 120, top: 75, bottom: 24, containLabel: true },
        // Sumbu X diletakkan di atas ('top') menampilkan kategori kualifikasi pendidikan.
        xAxis: {
            type: 'category',
            position: 'top',
            data: cats,
            // Memiringkan label -20 derajat agar nama kualifikasi panjang tidak bertabrakan.
            axisLabel: {
                rotate: -20,
                color: '#1E293B',
                fontSize: 11,
                fontWeight: 600,
                interval: 0,
            },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Sumbu Y menampilkan daftar program studi dari atas ke bawah (inverse: true).
        yAxis: {
            type: 'category',
            inverse: true,
            data: yLabels,
            axisLabel: { color: '#1E293B', fontSize: 11, fontWeight: 500 },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Legenda skala warna kontinu di sisi kanan grafik untuk membaca intensitas persentase.
        visualMap: {
            type: 'continuous',
            min: 0,
            max: Math.min(100, Math.ceil(maxPct / 10) * 10),
            orient: 'vertical',
            right: 14,
            top: 'middle',
            itemWidth: 16,
            itemHeight: 220,
            calculable: true,
            // Menggunakan palet warna skala bersama (analyticsScalePalette) dari warna terang ke hijau tua.
            inRange: {
                color: analyticsScalePalette,
            },
            text: ['Tinggi (%)', 'Rendah (%)'],
            textGap: 8,
            textStyle: { color: '#1E293B', fontSize: 11, fontWeight: 600 },
            formatter: (val) => `${Number(val).toFixed(0)}%`,
        },
        // Tooltip HTML saat kursor diarahkan ke kotak sel heatmap.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(data.prodi)}</div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Kualifikasi:</span> <strong>${escapeHtml(data.category)}</strong></div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Jumlah Alumni:</span> <strong>${formatNumber(data.count, 0)}</strong> (dari n=${data.total})</div>
                        <div class="text-slate-600"><span class="text-slate-500">Proporsi di Prodi:</span> <strong class="text-emerald-700 font-mono text-sm">${formatNumber(data.value[2], 1)}%</strong></div>
                    </div>
                `;
            },
        },
        // Seri tunggal bertipe 'heatmap' yang menggambar kotak-kotak matriks.
        series: [{
            name: 'Proporsi Kualifikasi Pendidikan',
            type: 'heatmap',
            data: values,
            // Garis pemisah putih 1.5px antar kotak sel heatmap.
            itemStyle: {
                borderColor: '#FFFFFF',
                borderWidth: 1.5,
            },
            // Label persentase di dalam kotak sel; teks berubah putih jika nilai >= 30% agar kontras dengan warna sel gelap.
            label: {
                show: true,
                formatter: ({ data }) => (data && data.value[2] > 0 ? `${formatNumber(data.value[2], 0)}%` : ''),
                fontSize: 10,
                fontWeight: 600,
                color: (param) => (param.data?.value[2] >= 30 ? '#FFFFFF' : '#1E293B'),
            },
            // Efek sorotan border hijau UKDW (#0D542B) saat kotak sel di-hover.
            emphasis: {
                itemStyle: {
                    shadowBlur: 8,
                    shadowColor: 'rgba(13, 84, 43, 0.25)',
                    borderColor: '#0D542B',
                    borderWidth: 2,
                },
            },
        }],
    };
});

// Data tabel matriks sebaran kualifikasi pendidikan per program studi.
const heatmapTable = computed(() => {
    const cats = categories.value;
    const { values, prodiTotals } = heatmapData.value;

    // Kolom tabel: Program Studi, Responden (n), dan kolom dinamis untuk tiap kategori kualifikasi.
    const columns = [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Responden (n)', align: 'right' },
        ...cats.map((cat, i) => ({
            key: `cat_${i}`,
            label: cat,
            align: 'right',
        })),
    ];

    // Baris tabel berisi jumlah dan persentase untuk masing-masing prodi dan kualifikasi.
    const rows = prodis.value.map((prodi) => {
        const row = {
            prodi,
            total: formatNumber(prodiTotals[prodi] || 0, 0),
        };
        cats.forEach((cat, i) => {
            const cell = values.find((v) => v.prodi === prodi && v.category === cat);
            const count = cell?.count ?? 0;
            const pct = cell?.value ? cell.value[2] : 0;
            row[`cat_${i}`] = `${formatNumber(count, 0)} (${pct}%)`;
        });
        return row;
    });

    return { columns, rows };
});

// -----------------------------------------------------------------------------
// 3. STACKED BAR: Komposisi Lengkap Kualifikasi Pendidikan per Prodi
// -----------------------------------------------------------------------------
// Fungsi pemetaan warna semantik berdasarkan label kategori kualifikasi pendidikan (ganti kode hex di sini untuk mengubah warna batang).
const getEducationAlignmentColor = (label) => {
    const normalized = String(label || '').toLowerCase().trim();
    // Hijau tua UKDW (#0D542B) untuk kualifikasi setingkat lebih tinggi.
    if (normalized.includes('lebih tinggi')) return '#0D542B';
    // Hijau sedang (#2F7D4A) untuk tingkat pendidikan yang sama.
    if (normalized.includes('sama')) return '#2F7D4A';
    // Merah terang (#EF4444) untuk kualifikasi setingkat lebih rendah.
    if (normalized.includes('lebih rendah')) return '#EF4444';
    // Merah tua (#B91C1C) untuk pekerjaan yang tidak memerlukan pendidikan tinggi.
    if (normalized.includes('tidak perlu')) return '#B91C1C';
    // Warna abu-abu fallback jika label tidak cocok dengan pola di atas.
    return '#64748B';
};

// Fungsi pengurutan posisi segmen batang bertumpuk dari kiri (kualifikasi paling rendah) ke kanan (paling tinggi).
const getEducationAlignmentOrder = (label) => {
    const normalized = String(label || '').toLowerCase().trim();
    if (normalized.includes('tidak perlu')) return 0;
    if (normalized.includes('lebih rendah')) return 1;
    if (normalized.includes('sama')) return 2;
    if (normalized.includes('lebih tinggi')) return 3;
    return 4;
};

// Konfigurasi ECharts untuk grafik batang bertumpuk 100% komposisi kualifikasi pendidikan per prodi.
const stackedOption = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Daftar kategori kualifikasi yang akan menjadi seri batang bertumpuk.
    const cats = categories.value;
    // Peta total responden per prodi sebagai pembagi persentase.
    const prodiTotals = prodiSeries.value.length > 0
        ? Object.fromEntries(prodiSeries.value.map((p) => [p.prodi, p.total]))
        : Object.fromEntries(listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]));

    // Menyusun array seri batang bertumpuk, satu seri per kategori kualifikasi.
    const seriesList = cats.map((cat) => {
        // Menyusun data persentase dan jumlah untuk kategori ini di setiap program studi.
        const catData = listProdis.map((prodi) => {
            if (prodiSeries.value.length > 0) {
                const backendProdi = prodiSeries.value.find((item) => item.prodi === prodi);
                const backendItem = backendProdi?.items?.find((item) => item.label === cat);
                return {
                    value: backendItem?.percentage || 0,
                    count: backendItem?.count || 0,
                    total: backendProdi?.total || 0,
                    prodi,
                    category: cat,
                };
            }

            const count = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            const total = Math.max(prodiTotals[prodi] || 0, 1);
            const pct = Number(((count / total) * 100).toFixed(1));
            return {
                value: pct,
                count,
                total,
                prodi,
                category: cat,
            };
        });

        // Mengecek apakah kategori ini sedang disorot oleh filter klik user.
        const selected = !props.selectedLabel || props.selectedLabel === cat;

        // Mengembalikan objek seri batang bertumpuk ECharts.
        return {
            // Nama kategori kualifikasi yang dipakai sebagai pengenal seri dan filter klik.
            name: cat,
            // Tipe grafik batang ('bar').
            type: 'bar',
            // Menggabungkan semua seri ke dalam satu tumpukan horizontal ('total') hingga 100%.
            stack: 'total',
            // Urutan tumpukan menggunakan getEducationAlignmentOrder agar konsisten kiri ke kanan.
            stackOrder: getEducationAlignmentOrder(cat),
            // Ketebalan maksimal batang horizontal (26px); ubah angka ini jika ingin batang lebih tebal/tipis.
            barMaxWidth: 26,
            // Gaya visual segmen batang.
            itemStyle: {
                // Memanggil getEducationAlignmentColor() dalam fungsi agar warna semantik tetap terjaga saat normalizer mengurutkan seri.
                color: () => getEducationAlignmentColor(cat),
                // Transparansi: 1 jika aktif/netral, 0.22 jika kategori lain sedang dipilih.
                opacity: selected ? 1 : 0.22,
                // Garis pemisah tipis putih antar segmen tumpukan.
                borderColor: '#FFFFFF',
                borderWidth: 1.5,
            },
            // Label persentase di dalam segmen batang (hanya muncul jika proporsi >= 10% agar tidak bertabrakan).
            label: {
                show: true,
                position: 'inside',
                formatter: ({ data }) => (data && data.value >= 10 ? `${data.value}%` : ''),
                fontSize: 10,
                color: '#FFFFFF',
                fontWeight: 'bold',
            },
            // Data segmen untuk semua prodi pada kategori ini.
            data: catData,
        };
    });

    // Label sumbu Y berisi nama prodi dan jumlah sampel (n=...).
    const labels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Daftar warna dan label untuk legenda skala vertikal kustom di sisi kanan grafik.
    const qualificationScale = [
        { label: 'Setingkat lebih tinggi', color: '#0D542B' },
        { label: 'Tingkat yang sama', color: '#2F7D4A' },
        { label: 'Setingkat lebih rendah', color: '#EF4444' },
        { label: 'Tidak perlu pendidikan tinggi', color: '#B91C1C' },
    ];
    // Membangun elemen grafis kotak warna dan teks untuk legenda vertikal menggunakan ECharts graphic.
    const qualificationScaleGraphic = qualificationScale.flatMap((item, index) => {
        const top = index * 42;
        return [
            {
                type: 'rect',
                left: 30,
                top,
                shape: { width: 22, height: 42 },
                style: { fill: item.color, stroke: '#1E293B', lineWidth: 1 },
            },
            {
                type: 'text',
                left: 60,
                top: top + 13,
                style: { text: item.label, fill: '#1E293B', font: '500 11px Inter, sans-serif' },
            },
        ];
    });

    // Mengembalikan objek konfigurasi lengkap grafik batang bertumpuk 100%.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(records.value.length),
        // Menonaktifkan legend bawaan karena digantikan oleh graphic legenda vertikal di kanan.
        legend: {
            show: false,
        },
        // right: 250 memberi ruang lebar di sebelah kanan untuk legenda vertikal 'Kualifikasi'.
        grid: { left: 24, right: 250, top: 20, bottom: 36, containLabel: true },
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
        // Elemen grafis kustom untuk legenda vertikal di sebelah kanan kanvas.
        graphic: [{
            type: 'group',
            right: 18,
            top: 'middle',
            children: [
                {
                    type: 'text',
                    left: 0,
                    top: 84,
                    rotation: -Math.PI / 2,
                    style: { text: 'Kualifikasi', fill: '#0F172A', font: 'bold 11px Inter, sans-serif', textAlign: 'center' },
                },
                ...qualificationScaleGraphic,
            ],
        }],
        // Tooltip HTML saat kursor menyentuh segmen batang tertentu.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.prodi)}</strong><br>${escapeHtml(data.category)}: <strong>${data.count} alumni (${data.value}%)</strong><br>Total alumni: n=${data.total}`;
            },
        },
        // Daftar seri batang bertumpuk yang sudah disusun di seriesList.
        series: seriesList,
    };
});

// Data tabel ringkasan sebaran kualifikasi pendidikan per program studi.
const stackedTable = computed(() => ({
    // Kolom tabel: Program Studi, Total Alumni, dan rincian teks sebaran kualifikasi.
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Total Alumni (n)', align: 'right' },
        { key: 'details', label: 'Sebaran Kualifikasi', align: 'left' },
    ],
    // Menggabungkan jumlah tiap kategori kualifikasi menjadi satu ringkasan teks per baris prodi.
    rows: prodis.value.map((prodi) => {
        if (prodiSeries.value.length > 0) {
            const backendProdi = prodiSeries.value.find((item) => item.prodi === prodi);
            const details = categories.value.map((cat) => {
                const item = backendProdi?.items?.find((it) => it.label === cat);
                return `${cat}: ${item?.count || 0}`;
            }).join(' · ');

            return {
                prodi,
                total: formatNumber(backendProdi?.total || 0, 0),
                details,
            };
        }

        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const details = categories.value.map((cat) => {
            const cnt = rows.filter((r) => recordCategory(r) === cat).length;
            return `${cat}: ${cnt}`;
        }).join(' · ');

        return {
            prodi,
            total: formatNumber(rows.length, 0),
            details,
        };
    }),
}));

// Narasi analisis dinamis keselarasan vertikal berdasarkan prodi dengan capaian tertinggi dan terendah.
const dynamicVerticalAnalysis = computed(() => {
    const list = prodiVerticalMatchData.value;
    // Fallback narasi sementara jika data belum selesai dimuat.
    if (list.length === 0) {
        return {
            title: 'Kilas Analisis Keselarasan Vertikal',
            statusBadge: 'Keselarasan Vertikal',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data keselarasan vertikal sedang dimuat.',
            detail: '',
        };
    }

    // Mengambil prodi peringkat tertinggi (index 0) dan terendah (index terakhir) karena sudah terurut menurun.
    const top = list[0];
    const bottom = list[list.length - 1];
    // Merangkai daftar peringkat seluruh prodi untuk bagian detail narasi.
    const rincian = list.map((i, idx) => `${idx + 1}. ${i.prodi}: ${i.percentage}%`).join(', ');

    return {
        title: 'Kilas Analisis Keselarasan Vertikal',
        statusBadge: 'Keselarasan Vertikal',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Data menunjukkan keselarasan tingkat pendidikan dengan pekerjaan (vertical match) per program studi. Capaian keselarasan tertinggi diraih oleh ${top.prodi} (${top.percentage}%), sedangkan capaian terendah tercatat pada ${bottom.prodi} (${bottom.percentage}%).`,
        detail: `Rincian persentase alumni yang bekerja pada tingkat pendidikan yang sama untuk seluruh program studi secara berurutan: ${rincian}.`,
    };
});

// Menyusun konfigurasi 2 tab visualisasi (Vertical Match Garis dan Komposisi Kualifikasi) untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Tab 1: Diagram garis keselarasan tingkat pendidikan yang sama per prodi.
        key: 'vertical_match',
        chartType: 'percentage_line',
        tabLabel: 'Vertical Match Garis',
        title: 'Keselarasan tingkat pendidikan sesuai pekerjaan per prodi (Diagram Garis)',
        description: 'Diagram garis respon alumni terhadap tingkat pendidikan sesuai pekerjaan per program studi.',
        option: verticalMatchOption.value,
        tableData: verticalMatchTable.value,
        // Tinggi kanvas grafik tab 1 (410px); ubah angka ini untuk menyesuaikan tinggi grafik garis.
        height: 410,
        analysis: dynamicVerticalAnalysis.value,
    },
    {
        // Tab 2: Grafik batang bertumpuk 100% komposisi kualifikasi pendidikan per prodi.
        key: 'stacked_kualifikasi',
        chartType: 'stacked_horizontal_100',
        tabLabel: 'Komposisi Kualifikasi',
        title: 'Komposisi kualifikasi pendidikan per program studi',
        description: 'Sebaran lengkap pilihan jawaban kuesioner: Setingkat Lebih Tinggi, Sama, Setingkat Lebih Rendah, dan Tidak Perlu Pendidikan Tinggi.',
        option: stackedOption.value,
        tableData: stackedTable.value,
        // Tinggi dinamis minimal 380px atau bertambah 36px per jumlah prodi agar batang tidak berdesakan.
        height: Math.max(380, prodis.value.length * 36 + 120),
        analysis: {
            title: 'Kilas Komposisi Kualifikasi Kerja',
            statusBadge: 'Distribusi Lengkap',
            badgeClass: 'bg-slate-100 text-slate-700',
            lead: 'Evaluasi kualifikasi pekerjaan sarjana secara proporsional di seluruh jurusan.',
            detail: 'Dominasi jawaban "Sama" dan "Setingkat Lebih Tinggi" menandakan bahwa profil pekerjaan alumni memerlukan bekal keilmuan perguruan tinggi.',
        },
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu (GU16): merender header & switcher tab, Kilas Indikator, area grafik ECharts, dan panel/tabel Data serta meneruskan event klik (@select) dan reset (@reset) ke induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 16"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
