<script setup>
/**
 * Komponen Grafik Universitas GU05 (Indikator 05): Penekanan Metode Pembelajaran (Instrumen F21-F27).
 *
 * Jenis visualisasi:
 * 1. Diagram Radar (Jaring Laba-laba): Profil keseimbangan penekanan 7 metode belajar pada skala Likert 1-5.
 * 2. Distribusi Skala (100% Horizontal Stacked Bar): Proporsi pilihan jawaban alumni dari skala 1 s.d. 5.
 * 3. Perbandingan Prodi (Heatmap Matriks): Intensitas skor penekanan 7 metode pada tiap program studi.
 *
 * Tab / mode yang tersedia:
 * - Switcher mode utama: `Grafik` dan `Data` (tabel ringkasan rerata skor & predikat).
 * - Switcher tab grafik: `Diagram Radar` (`radar`), `Distribusi Skala` (`stacked`), dan `Perbandingan Prodi` (`heatmap`).
 * - Dilengkapi pill selector Rincian Cepat dan panel Drill-Down Inline per metode.
 *
 * Inti perhitungan:
 * - Rerata keseluruhan dihitung dari rata-rata skor `average` seluruh metode aktif, lalu dibulatkan ke
 *   skor integer (`score_int`) 1-5 untuk penempatan simpul Radar dan warna sel Heatmap.
 * - Persentase distribusi skala 1-5 dan pengurutan metode/prodi tertinggi-terendah dihitung dinamis dari payload.
 */
// Mengimpor helper reaktif Vue (`computed`, `ref`, `watch`) untuk mengelola state tab, seleksi metode, dan data olahan grafik.
import { computed, ref, watch } from 'vue';
// Mengimpor komponen pembungkus kanvas ECharts yang menangani resize otomatis, event klik (`@select`), dan ekspor PNG.
import AnalyticsEChart from '../AnalyticsEChart.vue';
// Mengimpor kamus tipe grafik, opsi dasar ECharts, formatter, dan palet skala dari `analyticsChartOptions.js`.
import {
    analyticsChartTypeReasons, // Kamus teks alasan pemilihan tipe grafik (radar, stacked, heatmap).
    analyticsChartTypes, // Kamus nama tipe grafik standar aplikasi.
    baseOption, // Opsi dasar ECharts (font, grid default, animasi, tooltip dasar).
    escapeHtml, // Membersihkan karakter HTML agar tooltip aman dari XSS.
    formatNumber, // Memformat angka dengan pemisah ribuan/desimal Indonesia.
    formatPercentage, // Memformat angka persentase agar seragam.
    analyticsScalePalette, // Palet 5 warna skala Likert (1: Merah s.d. 5: Hijau Tua).
    seriesLabel, // Mengambil label utama item seri dari backend.
} from '../analyticsChartOptions';
// Mengimpor utilitas generator PDF untuk tombol "Laporan PDF".
import { generateAnalyticsPdf } from '@/utils/analyticsPdfExporter';

// Mendefinisikan props yang diterima komponen ini dari panel induk `AnalyticsChartsPanel.vue`.
const props = defineProps({
    chart: { type: Object, default: () => ({}) }, // Payload data F21-F27 dari backend (berisi `series`, `prodi_series`, `records`, dan `summary`).
    selectedLabel: { type: String, default: '' }, // Label metode pembelajaran yang sedang dipilih untuk cross-filter.
    heatmapMode: { type: String, default: 'count' }, // Mode tampilan heatmap dari induk ('count' atau 'percentage').
    loading: { type: Boolean, default: false }, // Status loading dari induk; jika true, grafik menampilkan indikator memuat.
});

// Mendefinisikan event yang dikirim komponen ini ke induk saat pengguna klik metode (`select`) atau reset filter (`reset`).
const emit = defineEmits(['select', 'reset']);

// State tab visualisasi aktif: `'radar'` (Diagram Radar), `'stacked'` (Distribusi Skala 100%), atau `'heatmap'` (Perbandingan Prodi).
const activeChartTab = ref('radar');

// Mengambil label tipe grafik aktif dari kamus `analyticsChartTypes` berdasarkan tab yang sedang dibuka.
const activeChartType = computed(() => ({
    radar: analyticsChartTypes.radar,
    stacked: analyticsChartTypes.stacked_horizontal_100,
    heatmap: analyticsChartTypes.heatmap,
}[activeChartTab.value] || analyticsChartTypes.table));
// Mengambil penjelasan alasan metodologis pemilihan tipe grafik aktif dari `analyticsChartTypeReasons`.
const activeChartReason = computed(() => ({
    radar: analyticsChartTypeReasons.radar,
    stacked: analyticsChartTypeReasons.stacked_horizontal_100,
    heatmap: analyticsChartTypeReasons.heatmap,
}[activeChartTab.value] || analyticsChartTypeReasons.table));

// State mode tampilan utama kartu: `'chart'` (Visualisasi Interaktif) atau `'table'` (Tabel Data Ringkasan).
const activeViewMode = ref('chart');

// Referensi komponen `AnalyticsEChart` aktif untuk mengambil gambar PNG atau base64 PDF.
const echartRef = ref(null);

// Fungsi handler tombol "Unduh Grafik" untuk mengekspor kanvas grafik aktif menjadi berkas PNG.
const handleDownloadChart = () => {
    if (activeViewMode.value !== 'chart') activeViewMode.value = 'chart'; // Pindah ke mode grafik terlebih dahulu jika sedang di mode tabel.
    // Menunggu 120ms agar kanvas ECharts selesai dirender sebelum diekspor ke PNG.
    setTimeout(() => {
        echartRef.value?.downloadPng(`grafik-penekanan-metode-pembelajaran-${activeChartTab.value}`);
    }, 120);
};

// Fungsi handler tombol "Laporan PDF" untuk menyusun dan mengunduh laporan analisis metode pembelajaran.
const handleDownloadPdf = () => {
    // Mengambil gambar grafik PNG base64 dari kanvas aktif via ref `echartRef`.
    const chartBase64 = echartRef.value?.getImageDataUrl ? echartRef.value.getImageDataUrl() : null;

    // Header kolom tabel ringkasan yang dicetak ke PDF.
    const headers = ['Kode', 'Metode Pembelajaran', 'Rata-rata', 'Skor INT', 'Kategori Penilaian', 'Responden (N)'];
    // Memetakan baris tabel ringkasan menjadi array string untuk PDF.
    const rows = (summaryTableData.value || []).map((row) => [
        row.key,
        row.name,
        formatNumber(row.average, 2),
        row.score,
        row.score_label,
        formatNumber(row.count, 0),
    ]);

    // Memilih objek narasi analisis yang sesuai dengan tab grafik aktif saat PDF diunduh.
    const activeAnalysisObj = activeChartTab.value === 'radar'
        ? radarAnalysis.value
        : activeChartTab.value === 'line'
            ? lineAnalysis.value
            : activeChartTab.value === 'stacked'
                ? stackedAnalysis.value
                : heatmapAnalysis.value;

    // Menggabungkan judul, kalimat utama, dan detail narasi menjadi paragraf ringkasan PDF.
    const summaryNarrative = [
        activeAnalysisObj?.title ? `${activeAnalysisObj.title}:` : '',
        activeAnalysisObj?.lead || '',
        activeAnalysisObj?.detail || '',
    ].filter(Boolean).join(' ');

    // Memanggil generator PDF resmi aplikasi (`analyticsPdfExporter.js`).
    generateAnalyticsPdf({
        title: '02. Penekanan Metode Pembelajaran',
        subtitle: 'Evaluasi Penekanan 7 Metode Pembelajaran Berdasarkan Persepsi Alumni',
        summaryText: summaryNarrative,
        chartImageBase64: chartBase64,
        tableHeaders: headers,
        tableRows: rows,
        fileName: 'Laporan_Analisis_Metode_Pembelajaran',
    });
};

// State untuk menyimpan kode metode pembelajaran yang sedang dipilih untuk drill-down inline (misal: `'F21'`).
const selectedMethodKey = ref('');

// Kamus predikat resmi skala Likert 1-5 instrumen Tracer Study UKDW F21-F27 (skor 5 = penekanan tertinggi).
const scaleDescriptions = {
    1: 'Tidak Sama Sekali',
    2: 'Kurang',
    3: 'Cukup Besar',
    4: 'Besar',
    5: 'Sangat Besar',
};

// Konfigurasi gaya dasar tooltip HTML yang bersih dan formal (latar putih, teks gelap, tanpa bayangan berlebih) untuk seluruh grafik di komponen ini.
const lightTooltipConfig = {
    trigger: 'item', // Default memicu tooltip pada item yang disentuh kursor.
    confine: true, // Memaksa kotak tooltip tetap berada di dalam batas kanvas grafik agar tidak terpotong di tepi layar.
    appendToBody: false, // Merender tooltip di dalam kontainer grafik.
    backgroundColor: '#FFFFFF', // Warna latar kotak tooltip: Putih.
    borderColor: 'transparent', // Tanpa warna garis tepi.
    borderWidth: 0, // Ketebalan garis tepi 0px.
    padding: [10, 14], // Jarak dalam kotak tooltip [atas-bawah, kiri-kanan] (px).
    textStyle: {
        color: '#0F172A', // Warna teks utama di dalam tooltip: Slate sangat gelap.
        fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif', // Jenis huruf tooltip.
        fontSize: 12, // Ukuran huruf dasar tooltip (px).
    },
    extraCssText: 'border:0;box-shadow:none;border-radius:6px;', // CSS tambahan untuk sudut membulat 6px.
};

// Mengambil array `series` (7 metode pembelajaran F21-F27 beserta rata-rata & distribusinya) dari `props.chart`.
const series = computed(() => props.chart?.series || []);
// Mengambil array `records` (daftar jawaban individu alumni) dari `props.chart` untuk tabel responden drill-down.
const records = computed(() => props.chart?.records || []);
// Mengambil objek `summary` (ringkasan statistik universitas) dari `props.chart`.
const summary = computed(() => props.chart?.summary || {});
// Mengambil jumlah total responden valid dari `summary.answered_count` (fallback ke panjang `records`).
const validResponses = computed(() => summary.value?.answered_count || records.value.length);

// Menyinkronkan `selectedMethodKey` jika `props.selectedLabel` diubah atau direset dari panel induk.
watch(() => props.selectedLabel, (newVal) => {
    if (!newVal) {
        selectedMethodKey.value = '';
        return;
    }
    const matched = series.value.find((item) => seriesLabel(item) === newVal || item.key === newVal);
    if (matched) {
        selectedMethodKey.value = matched.key;
    }
}, { immediate: true });

// Mengambil objek data lengkap metode pembelajaran yang sedang aktif dipilih (`selectedMethodKey`) untuk panel drill-down.
const selectedMethodItem = computed(() => {
    if (!selectedMethodKey.value) return null;
    return series.value.find((item) => item.key === selectedMethodKey.value) || null;
});

// Mengagregasi data `prodi_series` dari backend menjadi daftar datar ringkasan per program studi untuk analisis naratif heatmap.
const prodiSummaries = computed(() => {
    if (props.chart?.prodi_series && props.chart.prodi_series.length > 0) {
        return props.chart.prodi_series.flatMap((item) => item.methods || [])
            .filter((method) => Number(method.count || 0) > 0)
            .map((method) => ({
                prodi: method.prodi || '-',
                count: Number(method.count || 0),
                average: Number(method.average || 0),
                scoreInt: Number(method.score_int || 0),
                scoreLabel: method.score_label || '-',
            }));
    }

    return [];
});

// -----------------------------------------------------------------------------
// KARTU RINGKASAN ALAMI (Kilas Indikator - 100% DINAMIS BERDASARKAN DATA & TAB AKTIF)
// Tidak ada nilai, nama metode, atau angka yang di-hardcode.
// -----------------------------------------------------------------------------
// -----------------------------------------------------------------------------
// ANALISIS DATA DINAMIS & EKSPLISIT UNTUK SETIAP GRAFIK
// Masing-masing visualisasi (Radar, Line, Stacked, Heatmap, Tabel, Drill-down)
// memiliki analisis unik, data-driven, dan terpasang langsung di bawah grafiknya.
// -----------------------------------------------------------------------------
// Menghitung konteks statistik bersama (metode tertinggi, terendah, rata-rata keseluruhan) untuk seluruh kotak analisis dinamis.
const analysisContext = computed(() => {
    const totalAlumni = validResponses.value;
    const list = series.value.filter((s) => Number(s.count || 0) > 0);

    if (!totalAlumni || list.length === 0) {
        return null;
    }

    // Menghitung rata-rata skor keseluruhan dari seluruh metode pembelajaran aktif.
    const scores = list.map((s) => Number(s.average || s.score || 0)).filter((v) => v > 0);
    const overallAvgNum = scores.length > 0
        ? scores.reduce((a, b) => a + b, 0) / scores.length
        : Number(summary.value?.overall_average || 2);
    const overallInt = Math.round(overallAvgNum);
    const overallLabel = scaleDescriptions[overallInt] || 'Besar';

    // Mengurutkan metode pembelajaran dari skor rata-rata tertinggi ke terendah.
    const sorted = [...list].sort((a, b) => {
        const valA = Number(a.average ?? a.score ?? 5);
        const valB = Number(b.average ?? b.score ?? 5);
        return valB - valA;
    });

    const topMethod = sorted[0];
    const topScoreInt = topMethod ? Math.round(Number(topMethod.score ?? topMethod.average ?? 2)) : overallInt;
    const topScoreLabel = scaleDescriptions[topScoreInt] || '-';
    const topAvgStr = topMethod?.average ? formatNumber(topMethod.average, 2) : String(topScoreInt);

    const bottomMethod = sorted.length > 1 ? sorted[sorted.length - 1] : null;
    const bottomScoreInt = bottomMethod ? Math.round(Number(bottomMethod.score ?? bottomMethod.average ?? 3)) : 3;
    const bottomScoreLabel = scaleDescriptions[bottomScoreInt] || '-';
    const bottomAvgStr = bottomMethod?.average ? formatNumber(bottomMethod.average, 2) : String(bottomScoreInt);

    return {
        totalAlumni,
        list,
        overallAvgNum,
        overallInt,
        overallLabel,
        sorted,
        topMethod,
        topScoreInt,
        topScoreLabel,
        topAvgStr,
        bottomMethod,
        bottomScoreInt,
        bottomScoreLabel,
        bottomAvgStr,
    };
});

// 1. Narasi analisis otomatis khusus untuk tab Radar Chart (Jaring Laba-laba Profil 7 Dimensi).
const radarAnalysis = computed(() => {
    if (drilldownAnalysis.value) return drilldownAnalysis.value;
    const ctx = analysisContext.value;
    if (!ctx) {
        return {
            title: 'Analisis Profil Keseimbangan 7 Dimensi',
            statusBadge: 'Memuat...',
            badgeClass: 'bg-slate-100 text-slate-600 border border-slate-200',
            lead: 'Menunggu data respon alumni.',
            detail: '',
        };
    }

    return {
        title: 'Analisis Profil Keseimbangan 7 Dimensi',
        statusBadge: '7 Dimensi Pembelajaran',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Visualisasi jaring laba-laba memperlihatkan bentuk profil penekanan kurikulum dengan rata-rata tertinggi pada ${ctx.topMethod.label} (rata-rata ${ctx.topAvgStr} · skor ${ctx.topScoreInt}), sementara penekanan terendah tercatat pada ${ctx.bottomMethod?.label || 'metode pembelajaran'} (rata-rata ${ctx.bottomAvgStr} · skor ${ctx.bottomScoreInt}).`,
        detail: `Bentuk poligon mengindikasikan distribusi penekanan metode pembelajaran di UKDW. Sebanyak ${formatNumber(ctx.totalAlumni, 0)} alumni berkontribusi pada penilaian 7 dimensi ini.`,
    };
});

// 2. Narasi analisis otomatis khusus untuk tab Stacked Bar Chart (Distribusi Pilihan Skala Responden).
const stackedAnalysis = computed(() => {
    if (drilldownAnalysis.value) return drilldownAnalysis.value;
    const ctx = analysisContext.value;
    if (!ctx) {
        return {
            title: 'Analisis Konsensus Pilihan Skala Responden',
            statusBadge: 'Memuat...',
            badgeClass: 'bg-slate-100 text-slate-600 border border-slate-200',
            lead: 'Menunggu data respon alumni.',
            detail: '',
        };
    }

    // Menghitung metode dengan proporsi 'Sangat Besar' (skala 5) tertinggi dan rentang penilaian negatif (skala 1 dan 2).
    let maxSangatBesarMethod = null;
    let maxSangatBesarPct = 0;
    let maxSangatBesarCount = 0;
    let minNegPct = 100;
    let maxNegPct = 0;

    ctx.list.forEach((m) => {
        const dist = Array.isArray(m.distribution) ? m.distribution : [];
        const d5 = dist.find((d) => Number(d.score) === 5);
        const d1 = dist.find((d) => Number(d.score) === 1);
        const d2 = dist.find((d) => Number(d.score) === 2);
        const p5 = Number(d5?.percentage || 0);
        const c5 = Number(d5?.count || 0);
        const negPct = Number(d1?.percentage || 0) + Number(d2?.percentage || 0);

        if (p5 >= maxSangatBesarPct) {
            maxSangatBesarPct = p5;
            maxSangatBesarCount = c5;
            maxSangatBesarMethod = m;
        }
        if (negPct < minNegPct) minNegPct = negPct;
        if (negPct > maxNegPct) maxNegPct = negPct;
    });

    const targetMethodLabel = maxSangatBesarMethod?.label || ctx.topMethod.label;

    return {
        title: 'Analisis Konsensus Pilihan Skala Responden',
        statusBadge: 'Konsensus Respon Alumni',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Sebaran pilihan skala memperlihatkan proporsi "Sangat Besar" tertinggi berada pada metode ${targetMethodLabel} (${formatPercentage(maxSangatBesarPct)} atau ${formatNumber(maxSangatBesarCount, 0)} lulusan).`,
        detail: `Akumulasi penilaian skala 1 dan 2 (Tidak Sama Sekali dan Kurang) berkisar antara ${formatPercentage(minNegPct)} hingga ${formatPercentage(maxNegPct)} pada seluruh metode pembelajaran.`,
    };
});

// 4. Narasi analisis otomatis khusus untuk tab Heatmap (Perbandingan Metode per Program Studi).
const heatmapAnalysis = computed(() => {
    if (drilldownAnalysis.value) return drilldownAnalysis.value;
    const ctx = analysisContext.value;
    if (!ctx) {
        return {
            title: 'Analisis Perbandingan Metode per Program Studi',
            statusBadge: 'Memuat...',
            badgeClass: 'bg-slate-100 text-slate-600 border border-slate-200',
            lead: 'Menunggu data respon alumni.',
            detail: '',
        };
    }

    const prodiList = [...prodiSummaries.value].sort((a, b) => {
        const diff = Number(b.average || 0) - Number(a.average || 0);
        if (diff !== 0) return diff;
        return Number(b.score || 0) - Number(a.score || 0);
    });
    const topProdi = prodiList.length > 0 ? prodiList[0] : null;
    const bottomProdi = prodiList.length > 1 ? prodiList[prodiList.length - 1] : null;

    let prodiComparisonText = '';
    if (topProdi && bottomProdi && topProdi.prodi !== bottomProdi.prodi) {
        const topAvg = formatNumber(topProdi.average, 2);
        const botAvg = formatNumber(bottomProdi.average, 2);
        if (topAvg === botAvg) {
            prodiComparisonText = `Program studi menunjukkan capaian yang relatif homogen dan berada pada skor yang sama (${topProdi.scoreInt} · ${topProdi.scoreLabel}, rata-rata ${topAvg}).`;
        } else {
            prodiComparisonText = `Program studi dengan rata-rata penekanan metode pembelajaran tertinggi adalah ${topProdi.prodi} (rata-rata ${topAvg} · skor ${topProdi.scoreInt}), sedangkan terendah tercatat pada ${bottomProdi.prodi} (rata-rata ${botAvg} · skor ${bottomProdi.scoreInt}).`;
        }
    } else if (topProdi) {
        prodiComparisonText = `Program studi ${topProdi.prodi} mencatatkan rata-rata penekanan ${formatNumber(topProdi.average, 2)} (skor ${topProdi.scoreInt}).`;
    }

    return {
        title: 'Analisis Perbandingan Metode per Program Studi',
        statusBadge: `${prodis.value.length} Program Studi`,
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead: `Matriks perbandingan penekanan pembelajaran menunjukkan konsistensi mutu akademik di ${prodis.value.length} program studi UKDW dengan capaian kumulatif universitas berada di kategori ${ctx.overallLabel.toLowerCase()} (rata-rata ${formatNumber(ctx.overallAvgNum, 2)} · skor ${ctx.overallInt}).`,
        detail: `${prodiComparisonText} Klik salah satu sel matriks untuk membedah data rincian metode.`,
    };
});

// 5. Narasi analisis otomatis khusus untuk mode Tabulasi Data Ringkasan.
const tableAnalysis = computed(() => {
    const ctx = analysisContext.value;
    const total = ctx ? ctx.totalAlumni : validResponses.value;
    return {
        title: 'Analisis Tabulasi Data Penekanan Belajar',
        statusBadge: 'Tabel Komparasi',
        badgeClass: 'bg-slate-100 text-slate-700 border border-slate-200',
        lead: `Tabel merangkum perbandingan skor integer, predikat kategori, dan total responden valid untuk seluruh 7 metode pembelajaran yang dievaluasi.`,
        detail: `Sebanyak ${formatNumber(total, 0)} responden alumni tercatat dalam basis data tracer study indikator ini. Klik tombol "Lihat Rincian" pada baris metode yang diinginkan untuk membuka tabel perbandingan skor per program studi.`,
    };
});

// 6. Narasi analisis dinamis saat pengguna memilih salah satu metode pembelajaran (Drill-down Inline).
const drilldownAnalysis = computed(() => {
    const item = selectedMethodItem.value;
    if (!item) return null;

    const totalAlumni = validResponses.value;
    const dist = item.distribution || [];
    const topDist = [...dist].sort((a, b) => b.count - a.count)[0];
    const methodScores = prodiScoresForSelectedMethod.value;
    const topM = methodScores.length > 0 ? methodScores[0] : null;
    const botM = methodScores.length > 1 ? methodScores[methodScores.length - 1] : null;

    return {
        title: `Rincian Temuan: ${item.label}`,
        statusBadge: `Skor ${item.score} (${item.score_label})`,
        badgeClass: item.score >= 4 ? 'bg-emerald-50 text-[#0D542B] border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200',
        lead: `Metode pembelajaran ${item.label} memperoleh skor rata-rata bulat ${item.score} (${item.score_label}) dari ${formatNumber(item.count || totalAlumni, 0)} responden alumni.`,
        detail: topDist
            ? `Pilihan respon terbanyak dari alumni adalah skala "${topDist.label}" sebanyak ${formatNumber(topDist.count, 0)} alumni (${formatNumber(topDist.percentage, 1)}%)${topM ? `. Pada tingkat program studi, penekanan tertinggi tercatat pada ${topM.prodi} (Skor ${topM.score_int} · ${topM.score_label})${botM && botM.prodi !== topM.prodi ? ` dan terendah pada ${botM.prodi} (Skor ${botM.score_int} · ${botM.score_label})` : ''}` : ''}.`
            : `Sebanyak ${formatNumber(totalAlumni, 0)} alumni memberikan penilaian pada instrumen ini.`,
    };
});

// -----------------------------------------------------------------------------
// 1. RADAR CHART: Jaring Laba-laba Profil Penekanan Metode Belajar
// Visualisasi poligon 7 dimensi elegan dengan hijau institusi UKDW (#0D542B)
// Bersih, tanpa banner "cincin terluar" dan tanpa warna biru.
// -----------------------------------------------------------------------------
// Konfigurasi ECharts Radar Chart untuk memetakan 7 dimensi metode pembelajaran pada skala 1-5.
const methodsRadarOption = computed(() => {
    const list = series.value; // Sumber data 7 metode pembelajaran dari backend.
    // Membentuk 7 sumbu sudut poligon radar (skala 0 s.d. 5) untuk setiap metode belajar.
    const indicators = list.map((item, index) => ({
        name: seriesLabel(item), // Nama metode yang tampil di ujung luar setiap sudut poligon.
        max: 5, // Nilai skala maksimum (Sangat Besar = 5).
        min: 0, // Titik pusat radar bernilai 0.
        // Menampilkan angka skala 1-5 di setiap 5 garis cincin radar hanya pada sumbu pertama (indeks 0) agar tidak penuh.
        ...(index === 0 ? {
            axisLabel: {
                show: true,
                color: '#64748B', // Warna angka skala 1-5 pada garis cincin: Slate (#64748B).
                fontSize: 10,
                fontWeight: 600,
                formatter: (val) => val === 0 ? '' : String(val), // Sembunyikan angka 0 di titik pusat.
            },
        } : {}),
    }));

    // Memetakan skor bulat integer (INT) ke rentang 1..5 agar simpul poligon menempel tepat di atas garis cincin radar.
    const visualValues = list.map((item) => {
        const scoreInt = Number(item.score ?? Math.round(item.average ?? 3));
        return Math.max(1, Math.min(5, scoreInt));
    });

    const rawAverages = list.map((item) => Number(item.average ?? item.score ?? 3)); // Nilai rata-rata desimal untuk ditampilkan di tooltip.
    const rawScores = list.map((item) => Number(item.score ?? 3)); // Nilai skor bulat INT untuk ditampilkan di tooltip.

    return {
        ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts dari `analyticsChartOptions.js`.
        // Mengatur geometri jaring radar poligon 5 cincin.
        radar: {
            shape: 'polygon', // Bentuk jaring segi banyak (bukan lingkaran).
            indicator: indicators, // Daftar 7 sumbu metode pembelajaran.
            triggerEvent: true, // Mengaktifkan event klik pada label nama metode di sudut luar radar.
            splitNumber: 5, // Membagi jari-jari menjadi 5 cincin skala (1 sampai 5).
            radius: '78%', // Ukuran diameter poligon terhadap tinggi/lebar kanvas; ubah persentase ini untuk memperbesar/memperkecil radar.
            center: ['50%', '50%'], // Titik pusat radar berada tepat di tengah kanvas.
            axisName: {
                color: '#1E293B', // Warna label nama metode di ujung luar radar; ubah hex ini untuk ganti warna teks sudut.
                fontWeight: 600,
                fontSize: 12, // Ukuran huruf label sudut radar (px).
                nameGap: 14, // Jarak antara ujung luar poligon dan teks label metode (px).
                formatter: (name) => name,
            },
            splitLine: {
                lineStyle: { color: '#B9D8C3', width: 1 }, // Warna garis cincin jaring laba-laba: Hijau sage lembut; ubah `color` di sini.
            },
            splitArea: { show: false }, // Tanpa warna selang-seling area antar cincin agar tampilan tetap bersih.
            axisLine: {
                lineStyle: { color: '#B9D8C3' }, // Warna garis jari-jari dari pusat ke tiap sudut.
            },
        },
        // Mengatur tooltip HTML yang menampilkan daftar skor rata-rata dan skor INT semua 7 metode sekaligus.
        tooltip: {
            ...lightTooltipConfig, // Mewarisi gaya tooltip putih bersih dari `lightTooltipConfig`.
            formatter: () => {
                let html = `
                    <div style="min-width: 230px;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 6px; margin-bottom: 8px;">
                            Profil Penekanan Pembelajaran
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 4px;">
                `;
                list.forEach((item, idx) => {
                    const sc = rawScores[idx];
                    const avg = rawAverages[idx];
                    const label = seriesLabel(item);
                    html += `
                        <div style="font-size: 11px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                            <span style="color: #475569;">${escapeHtml(label)}</span>
                            <span style="font-weight: 700; color: #0D542B; font-family: monospace;">
                                ${formatNumber(avg, 2)} <span style="font-weight: 500; color: #64748B; font-family: sans-serif;">(INT: ${sc} · ${escapeHtml(scaleDescriptions[sc] || '-')})</span>
                            </span>
                        </div>
                    `;
                });
                html += `
                        </div>
                        <div style="margin-top: 8px; padding-top: 6px; border-top: 1px solid #F1F5F9; font-size: 10px; color: #64748B; text-align: center;">
                            Pilih metode di bawah untuk rincian data inline
                        </div>
                    </div>
                `;
                return html;
            },
        },
        // Mengatur seri poligon radar tunggal dengan titik simpul, garis tepi, dan arsiran hijau UKDW.
        series: [{
            name: 'Profil Penekanan Pembelajaran', // Nama seri ECharts.
            type: 'radar', // Jenis grafik radar.
            data: [{
                value: visualValues, // Nilai skor bulat 1-5 pada masing-masing dari 7 sumbu.
                name: 'Penekanan Metode Belajar',
                symbol: 'circle', // Bentuk titik simpul di setiap sudut nilai.
                symbolSize: 8, // Ukuran diameter titik simpul (px).
                itemStyle: {
                    color: '#0D542B', // Warna titik simpul: Hijau UKDW; ubah hex di sini untuk ubah warna titik.
                    borderColor: '#FFFFFF', // Pinggiran titik putih agar kontras terhadap garis poligon.
                    borderWidth: 2, // Ketebalan pinggiran titik (px).
                },
                lineStyle: { width: 2.5, color: '#0D542B' }, // Warna dan ketebalan garis tepi poligon; ubah `color` atau `width` di sini.
                areaStyle: {
                    color: 'rgba(13, 84, 43, 0.16)', // Warna arsiran isi area poligon (hijau UKDW transparansi 16%); ubah angka `0.16` untuk ubah kepekatan arsiran.
                },
                label: {
                    show: true, // Tampilkan angka skor bulat di atas setiap titik simpul.
                    color: '#0D542B', // Warna teks angka skor di simpul: Hijau UKDW.
                    fontWeight: 700,
                    fontSize: 12,
                    position: 'top', // Posisi angka di atas titik simpul.
                    distance: 6, // Jarak angka dari titik simpul (px).
                    formatter: (param) => {
                        const val = Number(param.value);
                        return Number.isFinite(val) ? String(Math.round(val)) : '';
                    },
                },
            }],
        }],
    };
});

// -----------------------------------------------------------------------------
// 2. STACKED BAR: Distribusi Pilihan Skala Responden (100% Horizontal Stacked)
// Sesuai desain standar visual: 5 warna skala bertumpuk 100% horizontal
// dengan Vertical Scale Bar di sisi kanan lengkap dengan angka dan label predikat.
// -----------------------------------------------------------------------------
// Konfigurasi ECharts Stacked Bar 100% Horizontal untuk distribusi skala Likert 1-5 tiap metode pembelajaran.
const methodsStackedOption = computed(() => {
    const list = [...series.value]; // Salinan daftar 7 metode dari backend.
    // Daftar label metode beserta jumlah responden valid per metode (n=...) untuk sumbu Y.
    const categories = list.map((item) => {
        const label = seriesLabel(item);
        const total = Number(
            item.count
            ?? (Array.isArray(item.distribution)
                ? item.distribution.reduce((sum, d) => sum + Number(d.count || 0), 0)
                : 0)
        ) || validResponses.value;
        return `${label} (n=${formatNumber(total, 0)})`;
    });

    // Pemetaan warna 5 skala penilaian dari `analyticsScalePalette` (1: Merah s.d. 5: Hijau Tua).
    const scaleColors = {
        1: analyticsScalePalette[0], // Merah (#B91C1C) - Tidak Sama Sekali
        2: analyticsScalePalette[1], // Oranye (#EA580C) - Kurang
        3: analyticsScalePalette[2], // Kuning Emas (#FACC15) - Cukup Besar
        4: analyticsScalePalette[3], // Hijau Muda (#5EBA7D) - Besar
        5: analyticsScalePalette[4], // Hijau Tua (#1E6B37) - Sangat Besar
    };

    // Mengidentifikasi 2 level skala dengan persentase terbesar per metode (metadata internal untuk referensi tampilan).
    const topTwoByMethod = {};
    list.forEach((item) => {
        const itemScores = [1, 2, 3, 4, 5].map((lvl) => {
            const distItem = Array.isArray(item.distribution)
                ? item.distribution.find((d) => Number(d.score) === lvl)
                : null;
            return {
                lvl,
                count: distItem?.count ?? 0,
                pct: Number(distItem?.percentage ?? 0),
            };
        });
        // Urutkan menurun berdasarkan persentase lalu jumlah responden.
        itemScores.sort((a, b) => {
            if (b.pct !== a.pct) {
                return b.pct - a.pct;
            }
            return b.count - a.count;
        });
        // Simpan maksimal 2 level skala terbesar yang memiliki nilai > 0.
        topTwoByMethod[item.key] = itemScores
            .filter((s) => s.pct > 0)
            .slice(0, 2)
            .map((s) => s.lvl);
    });

    // Membentuk 5 seri batang bertumpuk (skala 1 sampai 5) secara berurutan dari kiri ke kanan.
    const seriesData = [1, 2, 3, 4, 5].map((lvl) => {
        return {
            name: `${lvl} = ${scaleDescriptions[lvl]}`, // Nama seri untuk tooltip.
            type: 'bar', // Jenis grafik batang horizontal.
            stack: 'total', // Menumpuk ke-5 seri skala dalam satu batang penuh 100%.
            barMaxWidth: 26, // Ketebalan maksimal batang (px); ubah angka ini jika ingin batang lebih tebal/ramping.
            itemStyle: { color: scaleColors[lvl] }, // Warna segmen diambil dari `scaleColors`; ubah di `scaleColors` atau `analyticsScalePalette`.
            label: {
                show: true, // Tampilkan persentase di dalam segmen batang.
                position: 'inside', // Posisi label di tengah segmen.
                formatter: (param) => {
                    const val = Number(param.value ?? 0);
                    // Persentase < 10% disembunyikan agar teks tidak menumpuk di segmen sempit.
                    if (val < 10) {
                        return '';
                    }
                    return `${Math.round(val)}%`; // Dibulatkan ke bilangan bulat terdekat.
                },
                color: lvl === 3 ? '#1E293B' : '#FFFFFF', // Teks gelap di atas segmen kuning (skala 3), putih di atas segmen warna lain.
                fontSize: 11,
                fontWeight: 700,
            },
            data: list.map((item) => {
                const distItem = Array.isArray(item.distribution)
                    ? item.distribution.find((d) => Number(d.score) === lvl)
                    : null;
                const pct = distItem?.percentage ?? 0;
                const isTopTwo = topTwoByMethod[item.key]?.includes(lvl) ?? false;
                return {
                    name: seriesLabel(item),
                    value: Number(pct),
                    count: distItem?.count ?? 0,
                    scoreLevel: lvl,
                    methodKey: item.key, // Kunci metode untuk drill-down saat segmen batang diklik.
                    isTopTwo,
                };
            }),
        };
    });

    return {
        ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts.
        // Judul internal kanvas ECharts (ikut terekam saat tombol "Unduh Grafik" PNG ditekan).
        title: {
            text: 'Distribusi Skala Penilaian Alumni per Indikator',
            subtext: `Diagram batang bertumpuk 100% horizontal • N valid: ${formatNumber(validResponses.value, 0)}`,
            left: 20,
            top: 10,
            textStyle: {
                fontSize: 16,
                fontWeight: 'bold',
                color: '#0F172A',
            },
            subtextStyle: {
                fontSize: 11,
                color: '#64748B',
            },
        },
        legend: {
            show: false, // Legenda horizontal bawaan disembunyikan karena digantikan Vertical Scale Bar (`graphic`) di sisi kanan.
        },
        // Margin area plot; `right: 210` memberi ruang khusus bagi legenda vertikal (`graphic`) di sisi kanan kanvas.
        grid: { left: 24, right: 210, top: 72, bottom: 48, containLabel: true },
        // Sumbu X: skala proporsi 0% - 100%.
        xAxis: {
            type: 'value',
            min: 0,
            max: 100,
            name: 'Proporsi jawaban alumni',
            nameLocation: 'middle',
            nameGap: 30,
            axisLabel: { formatter: '{value}%', color: '#64748B', fontSize: 11 }, // Warna angka %: Slate (#64748B).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus.
        },
        // Sumbu Y: daftar 7 metode pembelajaran.
        yAxis: {
            type: 'category',
            inverse: true, // Urutan pertama tampil di paling atas.
            data: categories,
            axisLabel: {
                color: '#1E293B', // Warna teks metode pembelajaran: Slate tua.
                fontWeight: 500,
                fontSize: 12,
                width: 210, // Lebar maksimal teks metode + (n=...) sebelum dibungkus ke baris baru.
                overflow: 'break',
            },
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Elemen grafis kustom ECharts (`graphic`) untuk menggambar Vertical Scale Bar Legenda 5 warna di sisi kanan grafik.
        graphic: [
            // Vertical Scale Bar Legenda Skala Penilaian di sisi kanan (Urutan: 5 Hijau paling atas s/d 1 Merah paling bawah)
            {
                type: 'group',
                right: 18,
                top: 'middle',
                children: [
                    // Teks vertikal "Skala Penilaian" di paling kiri bar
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

                    // Segmen 5 (Paling Atas): Hijau Tua - Sangat Besar (Skala 5)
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
                        style: { text: 'Sangat Besar', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 4: Hijau Muda - Besar (Skala 4)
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
                        style: { text: 'Besar', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 3: Kuning - Cukup Besar (Skala 3)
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
                        style: { text: 'Cukup Besar', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 2: Oranye - Kurang (Skala 2)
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
                        style: { text: 'Kurang', fill: '#1E293B', font: '500 11px Inter, sans-serif' },
                    },

                    // Segmen 1 (Paling Bawah): Merah - Tidak Sama Sekali (Skala 1)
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
        // Mengatur tooltip HTML saat kursor menyentuh salah satu segmen skala pada batang metode.
        tooltip: {
            ...lightTooltipConfig,
            trigger: 'item', // Memicu tooltip hanya untuk segmen skala yang disentuh.
            formatter: (params) => {
                const d = params.data || {};
                return `
                    <div style="min-width: 170px;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;">
                            ${escapeHtml(d.name || params.name)}
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Skala: <strong style="color: #0F172A;">${escapeHtml(params.seriesName)}</strong>
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Proporsi: <strong style="color: #0D542B; font-size: 13px;">${formatNumber(d.value, 1)}%</strong>
                        </div>
                        <div style="font-size: 11px; color: #64748B;">
                            Jumlah Alumni: <strong style="color: #334155;">${formatNumber(d.count, 0)} responden</strong>
                        </div>
                    </div>
                `;
            },
        },
        series: seriesData, // Menggunakan 5 seri bertumpuk yang sudah dibangun di atas.
    };
});

// -----------------------------------------------------------------------------
// -----------------------------------------------------------------------------
// 4. HEATMAP: Matriks perbandingan metode per program studi.
// Palet hijau monokromatik yang bersih, formal, dan kontras tinggi.
// Setiap skor 1-5 memiliki warna sel dan teks terdedikasi agar angka selalu terbaca
// sempurna dan tidak pernah hilang saat kursor di-hover ke atas sel.
// -----------------------------------------------------------------------------
// Mengambil daftar nama program studi untuk label sumbu Y matriks heatmap.
const prodis = computed(() => {
    if (props.chart?.prodi_series) {
        return props.chart.prodi_series.map((item) => item.prodi);
    }

    const list = [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))];
    return list.sort();
});

// Kamus warna latar dan teks matriks per skor 1-5 (spektrum hijau institusional dengan highlight merah untuk skor 1-2).
const heatmapPalette = {
    1: { bg: '#B91C1C', text: '#FFFFFF', label: 'Tidak Sama Sekali' },
    2: { bg: '#EF4444', text: '#FFFFFF', label: 'Kurang' },
    3: { bg: '#E2F3E7', text: '#0F172A', label: 'Cukup Besar' },
    4: { bg: '#2F7D4A', text: '#FFFFFF', label: 'Besar' },
    5: { bg: '#0D542B', text: '#FFFFFF', label: 'Sangat Besar' },
};

// Menyusun koordinat sel matriks `[xIndex, yIndex, scoreInt]` untuk setiap pasangan prodi dan metode pembelajaran.
const heatmapData = computed(() => {
    if (props.chart?.prodi_series && props.chart.prodi_series.length > 0) {
        const listProdis = props.chart.prodi_series;
        const methodKeys = series.value.map((s) => s.key);
        const values = [];
        listProdis.forEach((prodiItem, yIndex) => {
            methodKeys.forEach((key, xIndex) => {
                const method = prodiItem.methods?.find((item) => item.key === key) || {};
                const scoreInt = Number(method.score_int || 0);
                values.push({
                    value: [xIndex, yIndex, scoreInt], // Format koordinat ECharts heatmap: [kolom, baris, nilai].
                    rawAvg: Number(method.average || 0),
                    scoreInt,
                    count: Number(method.count || 0),
                    prodi: prodiItem.prodi,
                    methodKey: key, // Kunci metode untuk drill-down saat sel diklik.
                    methodLabel: method.label || key,
                    label: { color: scoreInt === 3 ? '#0F172A' : '#FFFFFF' }, // Warna angka saat sel di-hover agar kontras.
                });
            });
        });
        return { values };
    }

    return { values: [] };
});

// Konfigurasi ECharts Heatmap untuk membandingkan skor penekanan 7 metode antar program studi.
const heatmapOption = computed(() => {
    const { values } = heatmapData.value; // Data sel matriks `[x, y, skor]`.
    const methodLabels = series.value.map(seriesLabel); // Daftar nama metode untuk sumbu X.

    return {
        ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts.
        // Margin area plot; `top: 75` untuk label metode miring di atas, `right: 150` untuk legenda warna `visualMap`.
        grid: { left: 20, right: 150, top: 75, bottom: 20, containLabel: true },
        // Sumbu X (atas): nama 7 metode pembelajaran dimiringkan -35 derajat.
        xAxis: {
            type: 'category',
            position: 'top', // Meletakkan label metode di bagian atas matriks seperti header tabel.
            data: methodLabels,
            axisLabel: {
                rotate: -35, // Miringkan label -35 derajat agar tidak bertabrakan.
                color: '#1E293B', // Warna teks header metode.
                fontSize: 11,
                fontWeight: 600,
                interval: 0, // Tampilkan semua 7 label metode tanpa ada yang disembunyikan.
                formatter: (val) => {
                    if (val.includes('Partisipasi')) {
                        return 'Partisipasi Riset'; // Persingkat label agar rapi.
                    }
                    return val;
                },
            },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Sumbu Y (kiri): daftar nama program studi dari atas ke bawah.
        yAxis: {
            type: 'category',
            inverse: true, // Prodi pertama tampil di baris paling atas.
            data: prodis.value,
            axisLabel: { color: '#1E293B', width: 170, fontSize: 11, fontWeight: 500 },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Pemetaan nilai skor 1-5 ke gradasi warna sel matriks dan legenda bar vertikal di sebelah kanan.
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
                color: [
                    '#B91C1C', // 1: Merah pekat (Highlight skor rendah). Ubah hex di sini untuk mengganti warna skala heatmap.
                    '#EF4444', // 2: Merah terang (Highlight skor kurang).
                    '#E2F3E7', // 3: Hijau pucat netral.
                    '#2F7D4A', // 4: Hijau sedang.
                    '#0D542B', // 5: Hijau tua institusi UKDW.
                ],
            },
            text: ['5 (Sangat Besar)', '1 (Tidak Sama Sekali)'],
            textGap: 10,
            textStyle: {
                color: '#1E293B',
                fontSize: 11,
                fontWeight: 600,
            },
        },
        // Tooltip HTML saat kursor menyentuh salah satu sel matriks.
        tooltip: {
            ...lightTooltipConfig,
            formatter: ({ data }) => {
                const score = data?.value?.[2] || data?.scoreInt || 0;
                return `
                    <div style="min-width: 180px;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;">
                            ${escapeHtml(data.prodi)}
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Metode: <strong style="color: #0F172A;">${escapeHtml(data.methodLabel)}</strong>
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Skor: <strong style="color: ${score <= 2 ? '#B91C1C' : '#0D542B'}; font-size: 13px;">${score}</strong> (${escapeHtml(scaleDescriptions[score] || '-')})
                        </div>
                        <div style="font-size: 11px; color: #64748B;">
                            Total Responden: <strong style="color: #334155;">${data.count} alumni</strong>
                        </div>
                    </div>
                `;
            },
        },
        // Seri matriks heatmap.
        series: [{
            name: 'Rata-rata Skor per Prodi',
            type: 'heatmap',
            data: values,
            itemStyle: {
                borderColor: '#FFFFFF', // Garis pemisah putih antarsel matriks.
                borderWidth: 1.5, // Ketebalan garis pemisah (px).
            },
            // Angka disembunyikan pada kondisi diam agar matriks warna terlihat bersih.
            label: {
                show: false,
            },
            // Saat sel disentuh kursor: warna sel dipertahankan dan angka skor bulat dimunculkan.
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
                    formatter: ({ value }) => (value[2] > 0 ? value[2] : '-'),
                },
            },
        }],
    };
});

// -----------------------------------------------------------------------------
// LOGIKA DRILL-DOWN INLINE ("Don't Make Me Think" - Tanpa Pindah Tab)
// -----------------------------------------------------------------------------

// Fungsi untuk memilih atau membatalkan pilihan metode pembelajaran (`selectedMethodKey`) sekaligus mengirim event ke induk.
const selectMethod = (key) => {
    if (selectedMethodKey.value === key) {
        selectedMethodKey.value = '';
        emit('reset');
    } else {
        selectedMethodKey.value = key;
        const item = series.value.find((s) => s.key === key);
        if (item) {
            const label = seriesLabel(item);
            emit('select', { name: label, category: label, key: item.key });
        }
    }
};

// Fungsi untuk mereset pilihan metode pembelajaran kembali ke analisis keseluruhan.
const resetMethodSelection = () => {
    selectedMethodKey.value = '';
    emit('reset');
};

// Fungsi handler event klik dari `AnalyticsEChart` (`@select`): mengekstrak `methodKey` atau mencocokkan nama metode yang diklik.
const handleChartClick = (params) => {
    const key = params?.data?.key || params?.data?.methodKey; // Ambil langsung jika elemen membawa `key` atau `methodKey` (misal Stacked Bar / Heatmap).
    if (key) {
        selectMethod(key);
        return;
    }
    // Fallback untuk Radar Chart: cocokkan teks `params.name` dengan label metode di `series`.
    const rawName = String(params?.name || '').replace(/\n+/g, ' ').trim();
    const matched = series.value.find((item) => {
        const lbl = seriesLabel(item);
        return lbl === rawName || lbl.toLowerCase().includes(rawName.toLowerCase()) || rawName.toLowerCase().includes(lbl.toLowerCase());
    });
    if (matched) {
        selectMethod(matched.key);
    }
};

// Mengambil rincian skor rata-rata per program studi khusus untuk metode yang sedang dipilih (`selectedMethodKey`).
const prodiScoresForSelectedMethod = computed(() => {
    if (!selectedMethodKey.value) return [];
    const key = selectedMethodKey.value;

    if (props.chart?.prodi_series && props.chart.prodi_series.length > 0) {
        return props.chart.prodi_series.map((prodiItem) => {
            const method = prodiItem.methods?.find((m) => m.key === key) || {};
            return {
                prodi: prodiItem.prodi,
                count: Number(method.count || 0),
                average: Number(method.average || 0),
                score_int: Number(method.score_int || 0),
                score_label: method.score_label || '-',
            };
        }).filter((p) => p.count > 0).sort((a, b) => b.average - a.average);
    }

    return [];
});

// -----------------------------------------------------------------------------
// TABEL DATA RINGKASAN UTAMA
// -----------------------------------------------------------------------------
// Menyusun baris data untuk mode tampilan tabel ringkasan (tombol "Data").
const summaryTableData = computed(() => {
    return series.value.map((item) => {
        const val = Number(item.score ?? 0);
        return {
            key: item.key,
            name: seriesLabel(item),
            score: val,
            average: item.average ?? val,
            score_label: item.score_label || scaleDescriptions[val] || '-',
            count: item.count || validResponses.value,
        };
    });
});

// State kata kunci pencarian pada tabel daftar jawaban responden individu di panel drill-down.
const respondentSearch = ref('');
// State nomor halaman aktif pada paginasi tabel jawaban responden individu.
const respondentPage = ref(1);
// Konstanta jumlah baris responden per halaman (10 baris).
const respondentPageSize = 10;

// Mereset pencarian dan kembali ke halaman 1 setiap kali metode pembelajaran yang dipilih berubah.
watch(selectedMethodKey, () => {
    respondentSearch.value = '';
    respondentPage.value = 1;
});

// Menyaring daftar `records` alumni berdasarkan kode pertanyaan metode pembelajaran yang dipilih (`selectedMethodKey`).
const methodRecords = computed(() => {
    if (!selectedMethodKey.value) return [];
    return records.value.filter((r) => r.kode_pertanyaan === selectedMethodKey.value);
});

// Menyaring `methodRecords` berdasarkan kata kunci pencarian (`respondentSearch`) pada NIM, nama, prodi, atau kategori skor.
const filteredMethodRecords = computed(() => {
    const q = respondentSearch.value.trim().toLowerCase();
    if (!q) return methodRecords.value;
    return methodRecords.value.filter((r) => {
        return String(r.nim || '').toLowerCase().includes(q)
            || String(r.nama || '').toLowerCase().includes(q)
            || String(r.nama_prodi || '').toLowerCase().includes(q)
            || String(r.score_label || '').toLowerCase().includes(q);
    });
});

// Menghitung jumlah total halaman paginasi untuk tabel jawaban responden individu.
const totalRespondentPages = computed(() => Math.max(1, Math.ceil(filteredMethodRecords.value.length / respondentPageSize)));

// Memotong data `filteredMethodRecords` sesuai halaman aktif (`respondentPage`).
const paginatedMethodRecords = computed(() => {
    const start = (respondentPage.value - 1) * respondentPageSize;
    return filteredMethodRecords.value.slice(start, start + respondentPageSize);
});


</script>

<template>
    <!-- Kontainer Khusus Terpadu: Menampung Tab Switcher, Grafik, dan Analisis Eksplisit di Setiap Grafik (Stay & Kokoh) -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
        <!-- Header Kartu & Switcher Tab Visualisasi (Tata Letak Kokoh & Stay Tanpa Layout Shift) -->
        <div class="flex flex-col justify-between gap-4 border-b border-slate-100 pb-4 lg:flex-row lg:items-start">
            <!-- Kolom Kiri: Judul & Subjudul dengan min-height tetap agar tidak mendorong tombol tab -->
            <div class="min-h-[50px] flex-1">
                <div class="flex items-center gap-2">
                    <span class="rounded bg-emerald-50 px-2 py-0.5 text-xs font-bold text-[#0D542B]">Indikator 05</span>
                    <h3 class="text-base font-extrabold text-slate-900">
                        <template v-if="activeViewMode === 'table'">Tabel Data Penekanan Metode Pembelajaran</template>
                        <template v-else-if="activeChartTab === 'radar'">{{ activeChartType }} Penekanan Metode Pembelajaran</template>
                        <template v-else-if="activeChartTab === 'stacked'">{{ activeChartType }} Distribusi Skala</template>
                        <template v-else>Perbandingan Metode per Program Studi</template>
                    </h3>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    <template v-if="activeViewMode === 'table'">
                        Tabel ringkasan rerata skor dan predikat skala Likert 1-5 untuk seluruh metode pembelajaran.
                    </template>
                    <template v-else-if="activeChartTab === 'radar'">
                        Visualisasi jaring laba-laba 7 dimensi metode belajar.
                    </template>
                    <template v-else-if="activeChartTab === 'stacked'">
                        Proporsi pilihan jawaban alumni dari Tidak Sama Sekali (1) hingga Sangat Besar (5).
                    </template>
                    <template v-else>
                        Matriks perbandingan skor rata-rata penekanan metode pembelajaran pada masing-masing program studi.
                    </template>
                </p>
            </div>

            <!-- Kolom Kanan: Switcher Tab Tetap (Stay di Kanan Atas, Bebas dari Layout Shift) -->
            <div class="shrink-0 flex flex-wrap items-center justify-end gap-2">
                <!-- Switcher Visualisasi Utama -->
                <div v-if="activeViewMode === 'chart'" class="flex items-center gap-1 rounded-lg bg-slate-100 p-1">
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-bold transition-all cursor-pointer whitespace-nowrap"
                        :class="activeChartTab === 'radar' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                        @click="activeChartTab = 'radar'"
                    >
                        Diagram Radar
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-bold transition-all cursor-pointer whitespace-nowrap"
                        :class="activeChartTab === 'stacked' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                        @click="activeChartTab = 'stacked'"
                    >
                        Distribusi Skala
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-bold transition-all cursor-pointer whitespace-nowrap"
                        :class="activeChartTab === 'heatmap' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                        @click="activeChartTab = 'heatmap'"
                    >
                        Perbandingan Prodi
                    </button>
                </div>

                <!-- Bilah Aksi Terpadu: Grafik | Data | Unduh Grafik | Laporan PDF -->
                <div class="flex flex-wrap items-center gap-1 rounded-lg bg-slate-100 p-1 border border-slate-200 no-print text-xs">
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
                </div>
            </div>
        </div>

        <!-- TAMPILAN 1: MODE GRAFIK (RADAR / LINE / STACKED / HEATMAP DENGAN ANALISIS SPESIFIK DI SETIAP GRAFIK) -->
        <div v-if="activeViewMode === 'chart'" class="mt-4">
            <!-- 1. Radar Chart (Jaring Laba-laba) -->
            <div v-if="activeChartTab === 'radar'" class="space-y-4">
                <AnalyticsEChart
                    :ref="el => { if (el) echartRef = el; }"
                    :option="methodsRadarOption"
                    :height="500"
                    :loading="loading"
                    @select="handleChartClick"
                />
                <p class="px-1 text-xs leading-relaxed text-slate-500">
                    <span class="font-semibold text-slate-700">Caption:</span>
                    Profil skor penekanan tujuh metode pembelajaran pada skala Likert 1-5.
                </p>

                <!-- Tombol Cepat Pilihan Metode untuk Rincian Inline (Pill Buttons) -->
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    <span class="text-xs font-semibold text-slate-500 mr-1">Rincian Cepat:</span>
                    <button
                        v-for="item in series"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-all cursor-pointer shadow-2xs"
                        :class="selectedMethodKey === item.key
                            ? 'bg-[#0D542B] text-white border-[#0D542B] shadow-xs'
                            : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300 hover:bg-slate-50'"
                        @click="selectMethod(item.key)"
                    >
                        <span>{{ item.label }}</span>
                        <span
                            class="inline-flex items-center justify-center rounded-full px-1.5 py-0.2 text-[10px] font-bold font-mono"
                            :class="selectedMethodKey === item.key ? 'bg-white/20 text-white' : 'bg-emerald-50 text-[#0D542B] border border-emerald-200'"
                        >
                            {{ item.score }}
                        </span>
                    </button>
                </div>

                <!-- Kotak Analisis Khusus Grafik Jaring Laba-laba -->
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                            {{ radarAnalysis.title }}
                        </span>
                        <div class="flex items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="radarAnalysis.badgeClass">
                                {{ radarAnalysis.statusBadge }}
                            </span>
                            <button
                                v-if="selectedMethodKey"
                                type="button"
                                class="rounded border border-slate-200 bg-white px-2.5 py-0.5 text-[11px] font-bold text-[#0D542B] hover:bg-emerald-50 cursor-pointer transition-colors"
                                @click="resetMethodSelection"
                            >
                                Kembali ke Analisis Keseluruhan
                            </button>
                        </div>
                    </div>
                    <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                        {{ radarAnalysis.lead }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                        {{ radarAnalysis.detail }}
                    </p>
                    <p class="mt-2 border-t border-slate-200/70 pt-2 text-xs text-slate-500 leading-relaxed">
                        <span class="font-semibold text-[#0D542B]">Alasan pemilihan ({{ activeChartType }}):</span>
                        {{ activeChartReason }}
                    </p>
                </div>

                <!-- Keterangan Footer Bersih & Minimalis -->
                <div class="flex flex-wrap items-center justify-between gap-2.5 rounded-lg border border-slate-200 bg-slate-50/80 px-3.5 py-2.5 text-xs">
                    <div class="text-slate-600">
                        Responden Valid: <strong class="text-slate-900 font-semibold">{{ formatNumber(validResponses, 0) }} alumni</strong>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-slate-700">
                        <span class="font-bold text-slate-500 mr-1">Skala Penilaian:</span>
                        <span class="rounded border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-800">1: Tidak Sama Sekali</span>
                        <span class="rounded border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-800">2: Kurang</span>
                        <span class="rounded border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-800">3: Cukup Besar</span>
                        <span class="rounded border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-800">4: Besar</span>
                        <span class="rounded border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-800">5: Sangat Besar</span>
                    </div>
                </div>
            </div>

            <!-- 2. Stacked Bar Chart Distribusi Skala -->
            <div v-else-if="activeChartTab === 'stacked'" class="space-y-4">
                <AnalyticsEChart
                    :ref="el => { if (el) echartRef = el; }"
                    :option="methodsStackedOption"
                    :height="480"
                    :loading="loading"
                    @select="handleChartClick"
                />
                <p class="px-1 text-xs leading-relaxed text-slate-500">
                    <span class="font-semibold text-slate-700">Caption:</span>
                    Distribusi persentase pilihan skala 1-5 pada setiap metode pembelajaran.
                </p>

                <!-- Kotak Analisis Khusus Distribusi Skala -->
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                            {{ stackedAnalysis.title }}
                        </span>
                        <div class="flex items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="stackedAnalysis.badgeClass">
                                {{ stackedAnalysis.statusBadge }}
                            </span>
                            <button
                                v-if="selectedMethodKey"
                                type="button"
                                class="rounded border border-slate-200 bg-white px-2.5 py-0.5 text-[11px] font-bold text-[#0D542B] hover:bg-emerald-50 cursor-pointer transition-colors"
                                @click="resetMethodSelection"
                            >
                                Kembali ke Analisis Keseluruhan
                            </button>
                        </div>
                    </div>
                    <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                        {{ stackedAnalysis.lead }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                        {{ stackedAnalysis.detail }}
                    </p>
                    <p class="mt-2 border-t border-slate-200/70 pt-2 text-xs text-slate-500 leading-relaxed">
                        <span class="font-semibold text-[#0D542B]">Alasan pemilihan ({{ activeChartType }}):</span>
                        {{ activeChartReason }}
                    </p>
                </div>

                <div class="flex items-center justify-between gap-2.5 rounded-lg border border-slate-200 bg-slate-50/80 px-3.5 py-2.5 text-xs">
                    <div class="text-slate-600">
                        Total Responden Valid: <strong class="text-slate-900 font-semibold">{{ formatNumber(validResponses, 0) }} alumni</strong>
                    </div>
                    <div class="text-slate-500">
                        Proporsi akumulatif 100% dari pilihan skala 1 (Tidak Sama Sekali) hingga 5 (Sangat Besar).
                    </div>
                </div>
            </div>

            <!-- 3. Heatmap Antar Program Studi -->
            <div v-else class="space-y-4">
                <AnalyticsEChart
                    :ref="el => { if (el) echartRef = el; }"
                    :option="heatmapOption"
                    :height="520"
                    :loading="loading"
                    @select="handleChartClick"
                />
                <p class="px-1 text-xs leading-relaxed text-slate-500">
                    <span class="font-semibold text-slate-700">Caption:</span>
                    Intensitas skor penekanan metode pembelajaran pada setiap program studi dengan gradasi hijau dan highlight merah untuk skor rendah (1–2).
                </p>

                <!-- Legenda Skala Penilaian Jelas & Kontras -->
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/80 p-3 text-xs">
                    <div class="text-slate-600">
                        Responden Valid: <strong class="text-slate-900 font-semibold">{{ formatNumber(validResponses, 0) }} alumni</strong>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-slate-500 mr-0.5">Skala Penilaian:</span>
                        <div class="flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 shadow-2xs">
                            <span class="inline-block h-3 w-3 rounded-xs" style="background-color: #B91C1C;" />
                            <span class="text-[11px] font-semibold text-slate-800">1: Tidak Sama Sekali (Highlight)</span>
                        </div>
                        <div class="flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 shadow-2xs">
                            <span class="inline-block h-3 w-3 rounded-xs" style="background-color: #EF4444;" />
                            <span class="text-[11px] font-semibold text-slate-800">2: Kurang (Highlight)</span>
                        </div>
                        <div class="flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 shadow-2xs">
                            <span class="inline-block h-3 w-3 rounded-xs" style="background-color: #E2F3E7;" />
                            <span class="text-[11px] font-semibold text-slate-800">3: Cukup Besar</span>
                        </div>
                        <div class="flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 shadow-2xs">
                            <span class="inline-block h-3 w-3 rounded-xs" style="background-color: #2F7D4A;" />
                            <span class="text-[11px] font-semibold text-slate-800">4: Besar</span>
                        </div>
                        <div class="flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-1 shadow-2xs">
                            <span class="inline-block h-3 w-3 rounded-xs" style="background-color: #0D542B;" />
                            <span class="text-[11px] font-semibold text-slate-800">5: Sangat Besar</span>
                        </div>
                    </div>
                </div>

                <!-- Kotak analisis khusus perbandingan program studi. -->
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                            {{ heatmapAnalysis.title }}
                        </span>
                        <div class="flex items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="heatmapAnalysis.badgeClass">
                                {{ heatmapAnalysis.statusBadge }}
                            </span>
                            <button
                                v-if="selectedMethodKey"
                                type="button"
                                class="rounded border border-slate-200 bg-white px-2.5 py-0.5 text-[11px] font-bold text-[#0D542B] hover:bg-emerald-50 cursor-pointer transition-colors"
                                @click="resetMethodSelection"
                            >
                                Kembali ke Analisis Keseluruhan
                            </button>
                        </div>
                    </div>
                    <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                        {{ heatmapAnalysis.lead }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                        {{ heatmapAnalysis.detail }}
                    </p>
                    <p class="mt-2 border-t border-slate-200/70 pt-2 text-xs text-slate-500 leading-relaxed">
                        <span class="font-semibold text-[#0D542B]">Alasan pemilihan (Matriks Perbandingan):</span>
                        {{ activeChartReason }}
                    </p>
                </div>
            </div>
        </div>

        <!-- TAMPILAN 2: TABEL DATA RINGKASAN UTAMA -->
        <div v-else class="mt-4 space-y-4">
            <!-- Kotak Analisis Khusus Tabulasi Data -->
            <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                        {{ tableAnalysis.title }}
                    </span>
                    <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="tableAnalysis.badgeClass">
                        {{ tableAnalysis.statusBadge }}
                    </span>
                </div>
                <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                    {{ tableAnalysis.lead }}
                </p>
                <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                    {{ tableAnalysis.detail }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border border-slate-200">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3">Kode</th>
                            <th class="px-4 py-3">Metode Pembelajaran</th>
                            <th class="px-4 py-3 text-center">Rata-rata Skor</th>
                            <th class="px-4 py-3 text-center">Skor INT</th>
                            <th class="px-4 py-3">Kategori Penilaian</th>
                            <th class="px-4 py-3 text-right">Responden (N)</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="row in summaryTableData"
                            :key="row.key"
                            class="hover:bg-slate-50/75 transition-colors"
                            :class="selectedMethodKey === row.key ? 'bg-emerald-50/40 font-semibold' : ''"
                        >
                            <td class="px-4 py-2.5 font-mono text-slate-500">{{ row.key }}</td>
                            <td class="px-4 py-2.5 font-medium text-slate-900">{{ row.name }}</td>
                            <td class="px-4 py-2.5 text-center font-mono font-semibold text-slate-700">
                                {{ formatNumber(row.average, 2) }}
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                <span class="inline-flex items-center justify-center rounded-md bg-emerald-50 border border-emerald-200 px-2 py-0.5 font-bold text-[#0D542B]">
                                    {{ row.score }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                    {{ row.score_label }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ formatNumber(row.count, 0) }}</td>
                            <td class="px-4 py-2.5 text-center">
                                <button
                                    type="button"
                                    class="rounded border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                    @click="selectMethod(row.key)"
                                >
                                    {{ selectedMethodKey === row.key ? 'Tutup Rincian' : 'Lihat Rincian' }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- DRILL-DOWN INLINE PANEL ("Don't Make Me Think" - Langsung Muncul di Bawah Grafik) -->
        <div
            v-if="selectedMethodItem && drilldownAnalysis"
            class="mt-6 border-t border-slate-200 pt-5 transition-all space-y-4"
        >
            <!-- Header Rincian Metode & Analisis Spesifik Metode Terpilih -->
            <div class="rounded-lg border border-slate-200 bg-emerald-50/40 p-4">
                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center border-b border-emerald-100 pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-[#0D542B] px-2 py-0.5 text-xs font-bold text-white font-mono">
                            {{ selectedMethodItem.key }}
                        </span>
                        <h4 class="text-sm font-extrabold text-slate-900">
                            {{ drilldownAnalysis.title }}
                        </h4>
                        <span class="rounded px-2 py-0.5 text-[11px] font-bold" :class="drilldownAnalysis.badgeClass">
                            {{ drilldownAnalysis.statusBadge }}
                        </span>
                    </div>

                    <div class="flex items-center gap-3">
                        <div class="text-right">
                            <div class="text-[10px] text-slate-500 uppercase tracking-wider font-semibold">Skala Penilaian</div>
                            <div class="text-sm font-extrabold text-[#0D542B]">
                                Skor {{ selectedMethodItem.score }} ({{ selectedMethodItem.score_label }})
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer transition-colors shadow-2xs"
                            @click="resetMethodSelection"
                        >
                            Kembali ke Analisis Keseluruhan
                        </button>
                    </div>
                </div>

                <p class="mt-2.5 text-xs sm:text-sm font-semibold text-slate-900 leading-relaxed">
                    {{ drilldownAnalysis.lead }}
                </p>
                <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                    {{ drilldownAnalysis.detail }}
                </p>
            </div>

            <!-- Panel Rincian Distribusi Skala dan Skor per Program Studi -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <!-- 1. Distribusi Pilihan Skala Responden (1 WARNA KONSISTEN HIJAU UKDW) -->
                <div class="rounded-lg border border-slate-200 p-4 bg-white">
                    <h5 class="text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-3">
                        Distribusi Jawaban Responden
                    </h5>

                    <div class="space-y-3">
                        <div
                            v-for="d in (selectedMethodItem.distribution || [])"
                            :key="d.score"
                            class="space-y-1 text-xs"
                        >
                            <div class="flex justify-between items-center text-slate-700">
                                <span class="font-medium">
                                    <strong class="text-slate-900 font-mono">{{ d.score }}.</strong> {{ d.label }}
                                </span>
                                <span class="font-mono text-slate-600">
                                    {{ formatNumber(d.count, 0) }} alumni ({{ formatNumber(d.percentage, 1) }}%)
                                </span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-slate-100 overflow-hidden">
                                <!-- 1 Warna Solid Konsisten Hijau UKDW (#0D542B) untuk 1 kategori yang sama -->
                                <div
                                    class="h-full rounded-full transition-all duration-500 bg-[#0D542B]"
                                    :style="{
                                        width: `${Math.min(100, Math.max(0, d.percentage))}%`
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Rincian Rata-rata per Program Studi -->
                <div class="rounded-lg border border-slate-200 p-4 bg-white">
                    <h5 class="text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-3">
                        Rata-rata Skor per Program Studi
                    </h5>

                    <div class="max-h-64 overflow-y-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600 sticky top-0 font-bold border-b border-slate-200">
                                <tr>
                                    <th class="px-3 py-2">Program Studi</th>
                                    <th class="px-3 py-2 text-center">Rata-rata</th>
                                    <th class="px-3 py-2 text-center">Skor INT</th>
                                    <th class="px-3 py-2 text-center">Kategori</th>
                                    <th class="px-3 py-2 text-right">Alumni</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-800">
                                <tr
                                    v-for="p in prodiScoresForSelectedMethod"
                                    :key="p.prodi"
                                    class="hover:bg-slate-50 transition-colors"
                                >
                                    <td class="px-3 py-2 font-medium">{{ p.prodi }}</td>
                                    <td class="px-3 py-2 text-center font-mono font-semibold text-slate-700">
                                        {{ formatNumber(p.average, 2) }}
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-bold bg-emerald-50 text-[#0D542B]">
                                            {{ p.score_int }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-center text-slate-700">
                                        {{ p.score_label }}
                                    </td>
                                    <td class="px-3 py-2 text-right font-mono text-slate-600">
                                        {{ formatNumber(p.count, 0) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 3. Rincian Data Responden Alumni Individu -->
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 pb-3 mb-3">
                    <div>
                        <h5 class="text-xs font-extrabold uppercase tracking-wider text-slate-700">
                            Daftar Jawaban Responden Alumni: {{ selectedMethodItem.label }}
                        </h5>
                        <p class="text-[11px] text-slate-500">
                            Menampilkan {{ filteredMethodRecords.length }} dari {{ methodRecords.length }} alumni yang telah mengisi instrumen ini.
                        </p>
                    </div>

                    <div class="w-full sm:w-64">
                        <input
                            v-model="respondentSearch"
                            type="text"
                            placeholder="Cari NIM, nama, prodi..."
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:border-[#0D542B] focus:outline-hidden focus:ring-1 focus:ring-[#0D542B]"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border border-slate-100">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                            <tr>
                                <th class="px-3 py-2 font-mono">NIM</th>
                                <th class="px-3 py-2">Nama Alumni</th>
                                <th class="px-3 py-2">Program Studi</th>
                                <th class="px-3 py-2 text-center">Skor Respon</th>
                                <th class="px-3 py-2">Kategori Jawaban</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-800">
                            <tr
                                v-for="rec in paginatedMethodRecords"
                                :key="`${rec.nim}-${rec.kode_pertanyaan}`"
                                class="hover:bg-slate-50/75 transition-colors"
                            >
                                <td class="px-3 py-2 font-mono font-medium text-slate-700">{{ rec.nim }}</td>
                                <td class="px-3 py-2 font-medium text-slate-900">{{ rec.nama }}</td>
                                <td class="px-3 py-2 text-slate-600">{{ rec.nama_prodi }}</td>
                                <td class="px-3 py-2 text-center font-bold font-mono text-[#0D542B]">
                                    {{ rec.score }}
                                </td>
                                <td class="px-3 py-2">
                                    <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                        {{ rec.score_label || scaleDescriptions[rec.score] }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="paginatedMethodRecords.length === 0">
                                <td colspan="5" class="px-3 py-6 text-center text-slate-400 text-xs">
                                    Tidak ada data responden yang cocok dengan pencarian.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginasi Responden Sederhana -->
                <div v-if="totalRespondentPages > 1" class="mt-3 flex items-center justify-between text-xs text-slate-600 pt-2 border-t border-slate-100">
                    <span>Halaman {{ respondentPage }} dari {{ totalRespondentPages }}</span>
                    <div class="flex gap-1">
                        <button
                            type="button"
                            :disabled="respondentPage <= 1"
                            class="rounded border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                            @click="respondentPage--"
                        >
                            Sebelumnya
                        </button>
                        <button
                            type="button"
                            :disabled="respondentPage >= totalRespondentPages"
                            class="rounded border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                            @click="respondentPage++"
                        >
                            Berikutnya
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
